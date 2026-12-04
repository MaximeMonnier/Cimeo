<?php

namespace App\Domaines\Commun\AppelsExternes\InpiFichiers;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\LimiteDebit;
use Closure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Le serveur de fichiers de l'INPI (ADR-015, § Fichiers de l'INPI) : le stock le plus récent d'un
 * jeu, et son téléchargement. Le FTP n'a pas de statut HTTP : un refus (identifiants, fichier
 * absent) est rendu en 403, refus d'une demande précise qui n'arrête pas une tâche bornée ; une
 * coupure sans statut, comme une panne (`EchecAppelExterne::estUnePanne()`).
 */
final class ClientInpiFichiers
{
    public const SERVICE = 'inpi_fichiers';

    private const STATUT_REFUS = 403;

    public function __construct(
        private readonly LimiteDebit $limite,
        private readonly TransportFtp $transport,
    ) {}

    /**
     * @param  string  $prefixe  `StockInpi::FORMALITES` ou `StockInpi::COMPTES_ANNUELS`
     *
     * @throws EchecAppelExterne
     */
    public function plusRecent(string $prefixe): StockInpi
    {
        $listage = $this->echanger(fn (string $utilisateur, string $motDePasse): string => $this->transport->lister($this->adresse(''), $utilisateur, $motDePasse));
        $stock = StockInpi::plusRecent($listage, $prefixe);

        if ($stock === null) {
            throw $this->echec(self::STATUT_REFUS, "aucun stock {$prefixe} dans le listage");
        }

        return $stock;
    }

    /**
     * Écrit l'archive dans `$chemin` : d'abord dans `$chemin.partiel`, renommé seulement si sa
     * taille égale celle du listage. Une archive déjà présente à la bonne taille n'est pas
     * retéléchargée : un chargement interrompu la relit au passage suivant.
     *
     * @return bool vrai : téléchargée ; faux : déjà présente et complète
     *
     * @throws EchecAppelExterne
     */
    public function telecharger(StockInpi $stock, string $chemin): bool
    {
        if (is_file($chemin) && filesize($chemin) === $stock->taille) {
            return false;
        }

        $partiel = $chemin.'.partiel';
        File::ensureDirectoryExists(dirname($chemin));

        try {
            $this->echanger(fn (string $utilisateur, string $motDePasse) => $this->transport->telecharger($this->adresse($stock->nom), $utilisateur, $motDePasse, $partiel));
        } catch (EchecAppelExterne $echec) {
            File::delete($partiel);

            throw $echec;
        }

        clearstatcache(true, $partiel);
        $taille = is_file($partiel) ? filesize($partiel) : 0;

        if ($taille !== $stock->taille) {
            File::delete($partiel);

            throw $this->echec(null, "incomplète : {$taille} octets reçus sur {$stock->taille}");
        }

        File::move($partiel, $chemin);

        return true;
    }

    /**
     * Chaque envoi passe par la limite du service ; une coupure est relancée, pause doublée à
     * chaque essai, jusqu'à `envois` ; un refus ne l'est pas.
     *
     * @template T
     *
     * @param  Closure(string, string): T  $echange  reçoit l'utilisateur et le mot de passe
     * @return T
     *
     * @throws EchecAppelExterne
     */
    private function echanger(Closure $echange): mixed
    {
        $declaration = config('appels_externes.services.'.self::SERVICE);
        $utilisateur = config('services.inpi_fichiers.utilisateur');
        $motDePasse = config('services.inpi_fichiers.mot_de_passe');

        if (! LimiteDebit::appelsActifs()) {
            throw $this->echec(null, LimiteDebit::MOTIF_APPELS_COUPES);
        }

        if (! is_string($utilisateur) || $utilisateur === '' || ! is_string($motDePasse) || $motDePasse === '') {
            throw $this->echec(self::STATUT_REFUS, 'identifiants absents (INPI_FICHIERS_UTILISATEUR, INPI_FICHIERS_MOT_DE_PASSE)');
        }

        for ($essai = 1; ; $essai++) {
            if (! $this->limite->attendre(LimiteDebit::limites(self::SERVICE, $declaration))) {
                throw $this->echec(null, 'limite de débit atteinte');
            }

            try {
                return $echange($utilisateur, $motDePasse);
            } catch (TransportEnEchec $erreur) {
                if ($erreur->refus || $essai >= (int) $declaration['envois']) {
                    throw $this->echec($erreur->refus ? self::STATUT_REFUS : null, $erreur->getMessage(), $erreur);
                }
            }

            Sleep::for((int) $declaration['pause_ms'] * 2 ** ($essai - 1))->milliseconds();
        }
    }

    private function adresse(string $nom): string
    {
        return rtrim((string) config('services.inpi_fichiers.adresse'), '/').'/'.$nom;
    }

    private function echec(?int $statut, string $motif, ?TransportEnEchec $precedente = null): EchecAppelExterne
    {
        Log::warning('Appel externe en échec', ['service' => self::SERVICE, 'statut' => $statut, 'motif' => $motif]);

        return new EchecAppelExterne(self::SERVICE, $statut, $motif, $precedente);
    }
}
