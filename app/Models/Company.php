<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\BodaccAnnouncement;

class Company extends Model
{
    protected $fillable = [
        'siren',
        'name',
        'activity',
        'category',
        'effectifs',
        'employees_count',
        'creation_date',
        'address',
        'postal_code',
        'city',
        'status',
        'ape_label',
        'naf_code',
        'legal_form',
        'capital',
        'health_status',
        'procedure_date',
        'procedure_type',
        'is_target',
        'last_synced_at',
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
        'is_target' => 'boolean',
        'last_synced_at' => 'datetime',
        // Casts INPI
        'inpi_raw'            => 'array',
        'inpi_has_bilans_pdf' => 'boolean',
        'inpi_enriched_at'    => 'datetime',
    ];

    public function annonces()
    {
        return $this->hasMany(BodaccAnnouncement::class);
    }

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
     * Documents associés
     */
    public function documents()
    {
        return $this->hasMany(CompanyDocument::class);
    }

    /**
     * Valorisations
     */
    public function valuationInputs()
    {
        return $this->hasMany(ValuationInput::class);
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

    /**
     * Alias BODACC announcements
     */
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
}
