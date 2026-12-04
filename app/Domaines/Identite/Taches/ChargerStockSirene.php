<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\AppelsExternes\DataGouv\FichiersSirene;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Domaines\Identite\Ecriture\IdentiteRegistre;
use App\Domaines\Identite\Ecriture\StockEntreprisesActives;
use App\Domaines\Identite\Regles\FichierSirene;
use App\Domaines\Identite\Regles\IdentiteSirene;
use App\Domaines\Identite\Regles\ValeurDiffusee;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\RattachementEnAttente;
use App\Models\SireneSiege;
use App\Support\CacheKeys;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Reconstruit chaque mois, depuis le fichier complet de l'INSEE, le stock des entreprises
 * actives (ADR-013) : fichiers du mois téléchargés, chargés dans une table jumelle, échangée avec
 * le stock à la fin. Un mois déjà chargé n'est pas relu ; un chargement interrompu laisse le stock
 * précédent intact. Un seul chargement à la fois, tous conteneurs confondus (store `database`).
 *
 * La même lecture des unités légales écrit, datée du mois du fichier, l'identité de chaque SIREN
 * de `companies` (retirées comprises, sans les restaurer), crée l'entreprise de chaque SIREN en
 * attente, et écrit les colonnes SIRENE de chaque SIREN de `bodacc_scan`.
 */
final class ChargerStockSirene extends Tache
{
    private const VERROU = 'identite:charger-stock-sirene';

    /** 12 h : au-delà, un chargement est tenu pour mort et le verrou libéré. */
    private const VERROU_SECONDES = 43200;

    private const DOSSIER = 'app/sirene';

    /** SIREN lus par requête pour l'identité : borne la mémoire et la longueur d'un `IN`. */
    private const LOT = 1000;

    /** Variables que l'identité lit en plus du stock : sans `dateDebut`, `fermee_le` serait vide sans erreur. */
    private const COLONNES_IDENTITE = ['dateDebut'];

    /** Colonne sans source depuis l'ADR-013 : chaque mise à jour la vide. */
    private const ACTIVITE = 'activity';

    private int $misesAJour = 0;

    private int $creees = 0;

    private int $sirensDuRegistre = 0;

    protected $signature = 'identite:charger-stock-sirene';

    protected $description = 'Reconstruit le stock des entreprises actives depuis le fichier mensuel de l\'INSEE';

    public function __construct(
        private readonly Porte $porte,
        private readonly StockEntreprisesActives $stock,
    ) {
        parent::__construct();
    }

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la requalification des procédures (ADR-013, chaîne) : un échec du BODACC qui n'a lu
     * aucune annonce saute l'identité cette nuit-là ; aucune dépendance entre les tâches de l'identité.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
    }

    /**
     * Un chargement en échec, catalogue injoignable compris, laisse en place le stock précédent : la
     * jumelle ne devient le stock qu'une fois remplie (`StockEntreprisesActives::echanger()`). Les
     * tâches qui lisent le stock passent donc sur celui du mois précédent.
     */
    public function echecBloquant(): bool
    {
        return false;
    }

    protected function executer(): void
    {
        $this->sousVerrou(self::VERROU, self::VERROU_SECONDES, $this->charger(...));
    }

    private function charger(): void
    {
        $this->misesAJour = 0;
        $this->creees = 0;
        $this->sirensDuRegistre = 0;
        $this->stock->reprendreEchange();

        $fichiers = FichiersSirene::duMois($this->porte);
        $mois = $fichiers['StockUniteLegale']['mois'];

        if ($fichiers['StockEtablissement']['mois'] !== $mois) {
            throw new RuntimeException("Fichiers de mois différents : unités légales {$mois}, établissements {$fichiers['StockEtablissement']['mois']}");
        }

        if ($this->position() === $mois) {
            $this->info("Fichier du {$mois} déjà chargé.");

            return;
        }

        $dossier = storage_path(self::DOSSIER.'/'.substr($mois, 0, 7));
        $archives = [];

        foreach ($fichiers as $nom => $fichier) {
            $archives[$nom] = "{$dossier}/{$nom}.zip";
            if (! FichiersSirene::telecharger($this->porte, $fichier['adresse'], $fichier['taille'], $archives[$nom])) {
                $this->info("{$nom} du {$mois} déjà téléchargé.");
            }
        }

        $duFichier = Date::parse($mois);
        $this->stock->vider();
        $this->traite($this->stock->chargerSieges(FichierSirene::lignes($archives['StockEtablissement'], StockEntreprisesActives::COLONNES_ETABLISSEMENT)));
        $unites = FichierSirene::lignes($archives['StockUniteLegale'], [...StockEntreprisesActives::COLONNES_UNITE_LEGALE, ...self::COLONNES_IDENTITE]);
        $this->traite($this->stock->chargerUnites($this->avecIdentites($unites, $duFichier)));
        $this->bilanIdentites($duFichier);
        $this->stock->remplirJumelle($mois);
        $this->stock->echanger();

        CacheKeys::changerGenerationStock();
        $this->avancer($mois);
        $this->supprimerMoisAnterieurs(substr($mois, 0, 7));
    }

    /**
     * Rend chaque ligne telle quelle, après avoir écrit, lot par lot, l'identité des SIREN connus
     * du lot : les sièges sont déjà chargés, et le stock n'est échangé qu'après la dernière ligne.
     *
     * @param  iterable<array<string, string>>  $lignes  lignes de `StockUniteLegale`
     * @return Generator<int, array<string, string>>
     */
    private function avecIdentites(iterable $lignes, CarbonInterface $le): Generator
    {
        $lot = [];

        foreach ($lignes as $ligne) {
            $lot[] = $ligne;

            if (count($lot) === self::LOT) {
                $this->ecrireIdentites($lot, $le);

                yield from $lot;
                $lot = [];
            }
        }

        if ($lot !== []) {
            $this->ecrireIdentites($lot, $le);

            yield from $lot;
        }
    }

    /**
     * Toute unité connue, quels que soient sa catégorie et son état : entreprise de `companies`,
     * retirée comprise, mise à jour ; SIREN en attente créé ; lignes du registre écrites. Lectures
     * par lot, une requête par table ; une écriture par SIREN connu.
     *
     * @param  list<array<string, string>>  $lot
     */
    private function ecrireIdentites(array $lot, CarbonInterface $le): void
    {
        $lignes = [];

        foreach ($lot as $ligne) {
            $siren = ValeurDiffusee::lire($ligne['siren']);

            if ($siren !== null) {
                $lignes[$siren] = $ligne;
            }
        }

        // Clés numériques d'un tableau PHP : rendues en texte, sans quoi `siren` serait comparé
        // comme un nombre et son index ne servirait plus.
        $sirens = array_map(strval(...), array_keys($lignes));
        $entreprises = Company::withTrashed()->whereIn('siren', $sirens)->get()->keyBy('siren');
        $enAttente = array_flip(RattachementEnAttente::query()->whereIn('siren', $sirens)->distinct()->pluck('siren')->all());
        $registre = array_flip(BodaccScan::query()->whereIn('siren', $sirens)->distinct()->pluck('siren')->all());
        $connus = array_values(array_filter($sirens, fn (string $siren): bool => $entreprises->has($siren) || isset($enAttente[$siren]) || isset($registre[$siren])));
        $sieges = SireneSiege::query()->whereIn('siren', $connus)->get()->keyBy('siren');

        foreach ($connus as $siren) {
            $entreprise = $entreprises->get($siren);
            $colonnes = fn (): array => IdentiteSirene::colonnes($lignes[$siren]) + self::adresse($sieges->get($siren));

            if ($entreprise !== null) {
                IdentiteEntreprise::mettreAJour($entreprise, $colonnes() + [self::ACTIVITE => null], $le);
                $this->misesAJour++;
                $this->traite();
            } elseif (isset($enAttente[$siren])) {
                $this->creer($siren, $colonnes(), $le);
                $this->creees++;
                $this->traite();
            }

            if (isset($registre[$siren])) {
                IdentiteRegistre::ecrire($siren, $lignes[$siren], $le);
                $this->sirensDuRegistre++;
                $this->traite();
            }
        }
    }

    /**
     * Adresse du siège telle que le chargement l'a rangée ; sans siège, l'adresse stockée reste.
     *
     * @return array<string, string|null>
     */
    private static function adresse(?SireneSiege $siege): array
    {
        if ($siege === null) {
            return [];
        }

        return [
            'address' => $siege->getAttribute('adresse'),
            'postal_code' => $siege->getAttribute('code_postal'),
            'city' => $siege->getAttribute('ville'),
            'code_commune' => $siege->getAttribute('code_commune'),
            'departement' => $siege->getAttribute('departement'),
        ];
    }

    /**
     * @param  array<string, string|null>  $colonnes
     */
    private function creer(string $siren, array $colonnes, CarbonInterface $le): void
    {
        // Null : créée entre-temps par l'API (fiche consultée, tâche des entreprises en attente).
        if (IdentiteEntreprise::creerSiAbsente($siren, $colonnes, IdentiteEntreprise::SOURCE_CREATION, $le) === null) {
            IdentiteEntreprise::mettreAJour(Company::withTrashed()->where('siren', $siren)->sole(), $colonnes + [self::ACTIVITE => null], $le);
        }
    }

    /**
     * Une entreprise absente du fichier (unité purgée par l'INSEE) n'a pas été touchée : son
     * identité est antérieure au fichier.
     */
    private function bilanIdentites(CarbonInterface $le): void
    {
        $absentes = Company::withTrashed()
            ->where(fn (Builder $identite): Builder => $identite->whereNull('identite_maj_le')->orWhere('identite_maj_le', '<', $le))
            ->count();

        $this->info("entreprises mises à jour : {$this->misesAJour}, créées : {$this->creees}, SIREN du registre : {$this->sirensDuRegistre}, entreprises absentes du fichier : {$absentes}");
    }

    private function supprimerMoisAnterieurs(string $mois): void
    {
        foreach (File::directories(storage_path(self::DOSSIER)) as $dossier) {
            $nom = basename($dossier);

            if (preg_match('/^\d{4}-\d{2}$/', $nom) === 1 && $nom < $mois) {
                File::deleteDirectory($dossier);
            }
        }
    }
}
