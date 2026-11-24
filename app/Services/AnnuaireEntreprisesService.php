<?php

namespace App\Services;

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Services\Traits\LogsEnrichment;
use App\Support\TrancheEffectif;

/**
 * Enrichissement par la recherche d'entreprises d'api.gouv.fr, appelée par la porte (ADR-011) :
 * effectifs, établissements et dirigeants.
 *
 * Une panne du service (`EchecAppelExterne::estUnePanne()`) remonte à l'appelant, pour qu'une
 * tâche s'arrête au lieu de rappeler un service qui ne répond plus ; un autre échec rend faux.
 */
class AnnuaireEntreprisesService
{
    use LogsEnrichment;

    public function __construct(private readonly Porte $porte) {}

    protected function getEnrichmentSourceType(): string
    {
        return 'annuaire';
    }

    /**
     * Retourne le premier résultat brut de l'API pour un SIREN donné, ou null.
     * Utilisé pour la recherche ponctuelle sans modèle Company (ex: CompanyLookupController).
     *
     * @return array<string, mixed>|null
     *
     * @throws EchecAppelExterne panne du service
     */
    public function getFirstResultBySiren(string $siren): ?array
    {
        try {
            return ChercherEntreprises::resultats($this->porte, $siren, 1)[0] ?? null;
        } catch (EchecAppelExterne $echec) {
            EchecAppelExterne::arreterSurPanne($echec);

            return null;
        }
    }

    /**
     * Enrichit une entreprise avec les données de l'Annuaire
     *
     * @throws EchecAppelExterne panne du service
     */
    public function enrichCompany(Company $company): bool
    {
        $startTime = microtime(true);

        if (empty($company->siren) || strlen($company->siren) !== 9) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, 'Invalid or missing SIREN', $startTime);

            return false;
        }

        try {
            $resultats = ChercherEntreprises::resultats($this->porte, $company->siren, 1);
        } catch (EchecAppelExterne $echec) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, $echec->getMessage(), $startTime);
            EchecAppelExterne::arreterSurPanne($echec);

            return false;
        }

        if ($resultats === []) {
            $this->logEnrichment($company, 'failed', 0, 0, 0, "No results found for SIREN {$company->siren}", $startTime);

            return false;
        }

        $updated = $this->updateCompanyData($company, $resultats[0]);

        $this->logEnrichment($company, 'success', 0, $updated, 0, null, $startTime);

        return true;
    }

    /**
     * Met à jour les données de l'entreprise depuis un enregistrement Annuaire
     */
    protected function updateCompanyData(Company $company, array $data): int
    {
        $updates = 0;

        // Nom, adresse, NAF, forme juridique, date de création et état administratif appartiennent
        // au domaine de l'identité (ADR-013) : l'Annuaire n'écrit que effectifs, établissements et
        // dirigeants.

        // Effectifs (tranche d'effectifs INSEE)
        if (isset($data['tranche_effectif_salarie'])) {
            $company->effectifs = $this->mapEffectifTranche($data['tranche_effectif_salarie']);
            $updates++;
        }

        // Caractère employeur (N = non employeur → effectifs = 0 si pas de tranche)
        if (isset($data['caractere_employeur'])) {
            if ($data['caractere_employeur'] === 'N' && ! isset($data['tranche_effectif_salarie'])) {
                $company->effectifs = 0;
                $updates++;
            }
        }

        // Nombre d'établissements ouverts (colonne unsignedTinyInteger, max 255)
        if (isset($data['nombre_etablissements_ouverts'])) {
            $company->nb_etablissements = min(255, (int) $data['nombre_etablissements_ouverts']);
            $updates++;
        }

        if ($updates > 0) {
            $company->save();
        }

        // Dirigeants (personne physique, hors commissaires aux comptes)
        if (! empty($data['dirigeants']) && is_array($data['dirigeants'])) {
            $this->syncOfficers($company, $data['dirigeants']);
        }

        return $updates;
    }

    /**
     * Synchronise les dirigeants depuis l'Annuaire Entreprises.
     * Remplace les enregistrements source='annuaire' existants.
     */
    protected function syncOfficers(Company $company, array $dirigeants): void
    {
        $excluded = [
            'Commissaire aux comptes titulaire',
            'Commissaire aux comptes suppléant',
        ];

        $toInsert = [];

        foreach ($dirigeants as $d) {
            if (($d['type_dirigeant'] ?? '') !== 'personne physique') {
                continue;
            }
            if (in_array($d['qualite'] ?? '', $excluded, true)) {
                continue;
            }

            $prenoms = trim($d['prenoms'] ?? '');
            $nom = trim($d['nom'] ?? '');
            $fullName = trim($prenoms.' '.$nom);

            if (empty($fullName)) {
                continue;
            }

            $toInsert[] = [
                'company_id' => $company->id,
                'source' => 'annuaire',
                'name' => $fullName,
                'role' => $d['qualite'] ?? 'Dirigeant',
                'role_type' => 'executive',
                'type' => 'pp',
                'nationality' => $d['nationalite'] ?? null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (empty($toInsert)) {
            return;
        }

        // Remplace les dirigeants annuaire existants pour cette entreprise
        CompanyOfficer::where('company_id', $company->id)
            ->where('source', 'annuaire')
            ->delete();

        CompanyOfficer::insert($toInsert);
    }

    /**
     * Convertit la tranche d'effectifs INSEE en nombre approximatif de salariés.
     *
     * La table de correspondance vit désormais dans `App\Support\TrancheEffectif`
     * (elle était `protected` ici, donc inaccessible au reste de l'application —
     * le Module « Entreprises actives » en a besoin pour la même donnée).
     * Valeurs inchangées : aucun impact sur `companies.effectifs`.
     */
    protected function mapEffectifTranche(string $tranche): int
    {
        return TrancheEffectif::approxHeadcount($tranche);
    }
}
