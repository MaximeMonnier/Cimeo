<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\AppelsExternes\DataGouv\FichiersSirene;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\StockEntreprisesActives;
use App\Domaines\Identite\Regles\FichierSirene;
use App\Support\CacheKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Reconstruit chaque mois, depuis le fichier complet de l'INSEE, le stock des entreprises
 * actives (ADR-013) : fichiers du mois téléchargés, chargés dans une table jumelle, échangée avec
 * le stock à la fin. Un mois déjà chargé n'est pas relu ; un chargement interrompu laisse le stock
 * précédent intact. Un seul chargement à la fois, tous conteneurs confondus (store `database`).
 */
final class ChargerStockSirene extends Tache
{
    private const VERROU = 'identite:charger-stock-sirene';

    /** 12 h : au-delà, un chargement est tenu pour mort et le verrou libéré. */
    private const VERROU_SECONDES = 43200;

    private const DOSSIER = 'app/sirene';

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
        return 'identite';
    }

    protected function executer(): void
    {
        $verrou = Cache::lock(self::VERROU, self::VERROU_SECONDES);

        if (! $verrou->get()) {
            $this->echec('chargement déjà en cours');

            return;
        }

        try {
            $this->charger();
        } finally {
            $verrou->release();
        }
    }

    private function charger(): void
    {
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
            FichiersSirene::telecharger($this->porte, $fichier['adresse'], $archives[$nom]);
        }

        $le = Date::now();
        $this->stock->vider();
        $this->traite($this->stock->chargerSieges(FichierSirene::lignes($archives['StockEtablissement'], StockEntreprisesActives::COLONNES_ETABLISSEMENT), $le));
        $this->traite($this->stock->chargerUnites(FichierSirene::lignes($archives['StockUniteLegale'], StockEntreprisesActives::COLONNES_UNITE_LEGALE), $le));
        $this->stock->remplirJumelle($mois);
        $this->stock->echanger();

        CacheKeys::changerGenerationStock();
        $this->avancer($mois);
        $this->supprimerMoisAnterieurs(substr($mois, 0, 7));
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
