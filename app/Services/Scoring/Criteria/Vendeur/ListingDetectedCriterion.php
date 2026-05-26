<?php

namespace App\Services\Scoring\Criteria\Vendeur;

use Illuminate\Support\Facades\DB;

/**
 * Critère : Annonce de cession confirmée dans la table `listings`
 *
 * Un SIREN présent dans `listings` (source JAL ou Greffe, confiance ≥ 70) représente
 * une confirmation explicite de mise en vente — signal le plus fort du VendeurScorer.
 *
 * Sources :
 *   - 'jal'    : annonces-legales.fr — SIREN extrait du texte légal (confiance 100%)
 *   - 'greffe' : lelegaliste.fr — SIREN du cédant dans l'acte officiel (confiance 100%)
 *   - autres sources (ex: presse) : bonus réduit
 *
 * Max : 20 pts
 */
class ListingDetectedCriterion implements VendeurCriterionInterface
{
    /** Sources officielles avec SIREN fiable (≥97% extraction directe) */
    private const HIGH_CONFIDENCE_SOURCES = ['jal', 'greffe'];

    /** Seuil de confiance minimum pour déclencher le bonus maximum */
    private const CONFIDENCE_THRESHOLD = 70;

    public function getName(): string
    {
        return 'listing_detected';
    }

    /**
     * Critère bonus : s'ajoute directement au score normalisé sans gonfler le dénominateur.
     * Évite de pénaliser les 184k entreprises qui n'ont pas d'annonce officielle.
     */
    public function isBonus(): bool
    {
        return true;
    }

    public function evaluate(array $data): array
    {
        $siren = $data['siren'] ?? null;

        if (! $siren) {
            return ['score' => 0, 'max' => 20, 'details' => 'SIREN indisponible'];
        }

        // Cherche la meilleure annonce active pour ce SIREN
        $listing = DB::table('listings')
            ->where('siren', $siren)
            ->where('is_active', true)
            ->orderByRaw("
                CASE
                    WHEN source = 'greffe' THEN 2
                    WHEN source = 'jal' THEN 1
                    ELSE 0
                END DESC
            ")
            ->orderByDesc('siren_confidence')
            ->select(['source', 'siren_confidence', 'titre', 'date_publication', 'prix_demande'])
            ->first();

        if (! $listing) {
            return ['score' => 0, 'max' => 20, 'details' => 'Aucune annonce de cession officielle trouvée'];
        }

        $source     = $listing->source;
        $confidence = (int) ($listing->siren_confidence ?? 0);
        $titre      = $listing->titre ?? '';
        $date       = $listing->date_publication ? substr($listing->date_publication, 0, 10) : '';
        $prix       = $listing->prix_demande ? number_format((float) $listing->prix_demande, 0, ',', ' ') . ' €' : null;

        $sourceLabel = match ($source) {
            'jal'    => 'JAL (Journal d\'Annonces Légales)',
            'greffe' => 'Greffe du tribunal de commerce',
            default  => ucfirst($source),
        };

        $prixStr  = $prix ? " — Prix demandé : {$prix}" : '';
        $dateStr  = $date ? " (publiée le {$date})" : '';

        // Bonus maximum : source officielle + confiance élevée
        if (in_array($source, self::HIGH_CONFIDENCE_SOURCES, true) && $confidence >= self::CONFIDENCE_THRESHOLD) {
            $detail = "Annonce de cession publiée dans {$sourceLabel}{$dateStr}{$prixStr}";

            return ['score' => 20, 'max' => 20, 'details' => $detail];
        }

        // Bonus partiel : annonce trouvée mais source moins fiable ou confiance plus faible
        $detail = "Annonce de cession détectée (source : {$sourceLabel}, confiance {$confidence}%){$dateStr}";

        return ['score' => 10, 'max' => 20, 'details' => $detail];
    }
}
