<?php

namespace App\Repository;

use App\DTO\Listing\ScrapedListingDto;
use App\Services\SirenResolverService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Persistence partagée pour la table `listings`.
 * Utilisé par RssWatcherService (Transentreprise) et JalScraperService (JAL).
 */
class ListingRepository
{
    public function __construct(
        protected SirenResolverService $sirenResolver,
    ) {}

    /**
     * Upsert un listing. Retourne true si nouvelle insertion, false si mise à jour.
     */
    public function upsertListing(ScrapedListingDto $dto): bool
    {
        $exists = DB::table('listings')
            ->where('source', $dto->source)
            ->where('external_id', $dto->externalId)
            ->exists();

        if ($exists) {
            DB::table('listings')
                ->where('source', $dto->source)
                ->where('external_id', $dto->externalId)
                ->update(array_merge($dto->toArray(), [
                    'is_active'  => true,
                    'updated_at' => now(),
                ]));

            return false;
        }

        DB::table('listings')->insert(array_merge($dto->toArray(), [
            'is_active'  => true,
            'scraped_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return true;
    }

    /**
     * Upsert un listing avec un SIREN déjà connu (JAL — extraction directe depuis le texte).
     * Met aussi à jour la company liée si elle existe.
     *
     * @return bool true si nouvelle insertion
     */
    public function upsertListingWithSiren(ScrapedListingDto $dto, string $siren): bool
    {
        $isNew = $this->upsertListing($dto);

        DB::table('listings')
            ->where('source', $dto->source)
            ->where('external_id', $dto->externalId)
            ->update([
                'siren'             => $siren,
                'siren_confidence'  => 100,
                'siren_resolved_at' => now(),
                'updated_at'        => now(),
            ]);

        $this->updateCompanyListing($dto, $siren);

        return $isNew;
    }

    /**
     * Tente de résoudre le SIREN via l'Annuaire Entreprises.
     * Pour JAL : utilise le titre (nom réel d'entreprise).
     * Pour Transentreprise : utilise secteurRaw (nom = secteur/région, pas le vrai nom).
     */
    public function tryResolveSiren(ScrapedListingDto $dto): bool
    {
        // JAL et Greffe : le titre = nom réel du cédant → bonne résolution
        // Transentreprise : le titre = secteur + région → utiliser secteurRaw comme fallback
        $nom = in_array($dto->source, ['jal', 'greffe'], true)
            ? $dto->titre
            : ($dto->secteurRaw ?? $dto->titre);

        if (empty($nom) && empty($dto->commune)) {
            return false;
        }

        $result = $this->sirenResolver->resolve(
            $nom,
            $dto->commune,
            $dto->departement,
        );

        if ($result === null) {
            return false;
        }

        DB::table('listings')
            ->where('source', $dto->source)
            ->where('external_id', $dto->externalId)
            ->update([
                'siren'             => $result['siren'],
                'siren_confidence'  => $result['confidence'],
                'siren_resolved_at' => now(),
                'updated_at'        => now(),
            ]);

        $this->updateCompanyListing($dto, $result['siren']);

        return true;
    }

    /**
     * Marque un listing comme inactif (annonce retirée / 404).
     */
    public function markInactive(string $source, string $externalId): void
    {
        DB::table('listings')
            ->where('source', $source)
            ->where('external_id', $externalId)
            ->update([
                'is_active'  => false,
                'updated_at' => now(),
            ]);
    }

    /**
     * Retourne les listings actifs sans SIREN pour une résolution différée.
     */
    public function getUnresolved(string $source = 'all', int $limit = 200): Collection
    {
        return DB::table('listings')
            ->whereNull('siren')
            ->where('is_active', true)
            ->when($source !== 'all', fn ($q) => $q->where('source', $source))
            ->limit($limit)
            ->get();
    }

    /**
     * Retourne les listings actifs avec leur URL pour vérification de disponibilité.
     */
    public function getActiveUrls(string $source = 'all', int $limit = 500): Collection
    {
        return DB::table('listings')
            ->where('is_active', true)
            ->select(['source', 'external_id', 'url'])
            ->when($source !== 'all', fn ($q) => $q->where('source', $source))
            ->limit($limit)
            ->get();
    }

    // ─── Private ──────────────────────────────────────────────────────────────

    private function updateCompanyListing(ScrapedListingDto $dto, string $siren): void
    {
        DB::table('companies')
            ->where('siren', $siren)
            ->whereNull('deleted_at')
            ->update([
                'listing_source'       => $dto->source,
                'listing_url'          => $dto->url,
                'listing_detected_at'  => now(),
                'listing_prix_demande' => $dto->prixDemande,
                'listing_motif'        => $dto->motifCession,
                'updated_at'           => now(),
            ]);
    }
}
