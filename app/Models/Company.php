<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Relations qui suivent l'entreprise à la corbeille, au rétablissement et à la purge.
     * Ni financialData, ni officers, ni bodaccAnnouncements : gardées pour l'audit.
     */
    private const LIGNES_FILLES = ['difficultyReasons', 'procedureTimeline'];

    protected static function booted(): void
    {
        static::deleting(function (Company $company): void {
            foreach (self::LIGNES_FILLES as $relation) {
                if ($company->isForceDeleting()) {
                    $company->{$relation}()->withTrashed()->forceDelete();
                } else {
                    $company->{$relation}()->delete();
                }
            }
        });

        static::restoring(function (Company $company): void {
            foreach (self::LIGNES_FILLES as $relation) {
                $company->{$relation}()->withTrashed()->restore();
            }
        });
    }

    /**
     * Met à la corbeille les lignes filles qu'un écrivain vient de recréer pour une entreprise
     * retirée, comme son retrait l'a fait des précédentes.
     */
    public function suivreSaCorbeille(HasMany $lignes): void
    {
        if ($this->trashed()) {
            $lignes->delete();
        }
    }

    protected $fillable = [
        'siren',
        'name',
        'activity',
        'category',
        'effectifs',
        'creation_date',
        'address',
        'postal_code',
        'city',
        'latitude',
        'longitude',
        'status',
        'ape_label',
        'naf_code',
        'legal_form',
        'capital',
        'health_status',
        'procedure_date',
        'procedure_type',
        'procedure_etat',
        'procedure_maintien_jusqu_au',
        'procedure_offres_avant_le',
        'procedure_source',
        'procedure_maj_le',
        'is_target',
        'last_synced_at',
        'source',
        // Identité SIRENE (ADR-013)
        'naf_nomenclature',
        'diffusion',
        'fermee_le',
        'code_commune',
        'departement',
        'identite_source',
        'identite_maj_le',
        // Géocodage BAN (ADR-013)
        'geocodage_source',
        'geocodage_maj_le',
        'geocodage_echec_le',
        'geocodage_adresse',
        // Scores (ADR-016)
        'scores_source',
        'scores_maj_le',
        // Effectifs SIRENE et capital du RNE (ADR-015)
        'tranche_effectif',
        'annee_effectif',
        'effectifs_source',
        'effectifs_maj_le',
        'rne_source',
        'rne_maj_le',
        // Colonnes INPI
        'forme_juridique_inpi',
        'nb_etablissements',
        'nb_representants',
        'inpi_has_bilans_pdf',
        'inpi_raw',
        'inpi_enriched_at',
    ];

    protected $casts = [
        'creation_date' => 'date',
        'procedure_date' => 'date',
        'procedure_maintien_jusqu_au' => 'date',
        'procedure_offres_avant_le' => 'date',
        'procedure_maj_le' => 'datetime',
        'is_target' => 'boolean',
        'last_synced_at' => 'datetime',
        'fermee_le' => 'date',
        'identite_maj_le' => 'datetime',
        'geocodage_maj_le' => 'datetime',
        'geocodage_echec_le' => 'datetime',
        'scores_maj_le' => 'datetime',
        'effectifs_maj_le' => 'datetime',
        'rne_maj_le' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        // Casts INPI
        'inpi_raw' => 'array',
        'inpi_has_bilans_pdf' => 'boolean',
        'inpi_enriched_at' => 'datetime',
    ];

    /**
     * Données financières
     */
    public function financialData()
    {
        return $this->hasMany(FinancialData::class);
    }

    /**
     * Dirigeants et mandataires
     */
    public function officers()
    {
        return $this->hasMany(CompanyOfficer::class);
    }

    /**
     * Raisons des difficultés
     */
    public function difficultyReasons()
    {
        return $this->hasMany(DifficultyReason::class);
    }

    /**
     * Timeline des procédures
     */
    public function procedureTimeline()
    {
        return $this->hasMany(ProcedureTimeline::class);
    }

    /**
     * Personnes nommées par les jugements, celle de la dernière annonce d'abord. L'écrivain les
     * insère dans l'ordre des annonces de l'état de procédure (parution, jugement, id) : `id` le
     * suit, alors que `date` (le jugement, sinon la parution) peut s'en écarter.
     */
    public function contactsJudiciaires(): HasMany
    {
        return $this->hasMany(ContactJudiciaire::class)->orderByDesc('id');
    }

    /**
     * Logs d'enrichissement
     */
    public function enrichmentLogs()
    {
        return $this->hasMany(EnrichmentLog::class);
    }

    /**
     * Score d'opportunité M&A
     */
    public function opportunityScore()
    {
        return $this->hasOne(OpportunityScore::class);
    }

    public function bodaccAnnouncements()
    {
        return $this->hasMany(BodaccAnnouncement::class);
    }

    /**
     * Valorisation calculée
     */
    public function valuation()
    {
        return $this->hasOne(CompanyValuation::class);
    }

    /**
     * Favoris
     */
    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * Marchés publics DECP (jointure sur siren)
     */
    public function publicContracts()
    {
        return $this->hasMany(PublicContract::class, 'siren', 'siren');
    }
}
