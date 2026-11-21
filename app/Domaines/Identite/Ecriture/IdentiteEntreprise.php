<?php

namespace App\Domaines\Identite\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Models\Company;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Seul code qui écrit l'identité de `companies`, sa source, son retrait, sa restauration et sa
 * suppression définitive (règle 1 de l'ADR-010, ADR-013), seule règle de création d'une entreprise. Une mise
 * à jour ne restaure jamais une entreprise retirée.
 */
final class IdentiteEntreprise
{
    public const GROUPE = 'identite';

    public const SOURCE = 'sirene';

    /** `companies.source` d'une entreprise ajoutée au suivi par l'utilisateur. */
    public const SOURCE_AJOUT = 'manual';

    /** `companies.source` d'une entreprise créée sans ajout de l'utilisateur : SIREN en attente, fiche consultée. */
    public const SOURCE_CREATION = 'bodacc';

    /**
     * Crée l'entreprise si aucune, retirées comprises, ne porte déjà ce SIREN : celle qu'une autre
     * requête crée pendant l'appel ou le chargement n'est pas un échec. Sous un point de
     * sauvegarde, sans lequel PostgreSQL refuserait toute requête de l'appelant après le doublon (#323).
     *
     * @param  string  $siren  neuf chiffres, déjà validé
     * @param  array<string, string|null>  $colonnes  `IdentiteSirene::colonnes()`
     * @param  string  $source  `source` de l'entreprise : `bodacc` ou `manual`
     * @return Company|null null : une entreprise porte déjà ce SIREN, rien n'est écrit
     */
    public static function creerSiAbsente(string $siren, array $colonnes, string $source, CarbonInterface $le): ?Company
    {
        try {
            return DB::transaction(fn (): Company => self::creer($siren, $colonnes, $source, $le));
        } catch (UniqueConstraintViolationException $doublon) {
            if (Company::withTrashed()->where('siren', $siren)->doesntExist()) {
                throw $doublon;
            }

            return null;
        }
    }

    /**
     * Suppression définitive d'une entreprise retirée, ou de la ligne au SIREN vide ; les lignes filles suivent par les clés
     * étrangères en cascade, et par le modèle pour celles qu'il supprime lui-même : d'un bloc.
     */
    public static function supprimerDefinitivement(Company $entreprise): void
    {
        DB::transaction(fn () => $entreprise->forceDelete());
    }

    /**
     * @param  array<string, string|null>  $colonnes
     */
    private static function creer(string $siren, array $colonnes, string $source, CarbonInterface $le): Company
    {
        $entreprise = new Company;
        $entreprise->setAttribute('siren', $siren);
        $entreprise->setAttribute('source', $source);

        Provenance::ecrire($entreprise, self::GROUPE, $colonnes, self::SOURCE, $le);

        return $entreprise->refresh();
    }

    /**
     * @param  array<string, string|null>  $colonnes  `IdentiteSirene::colonnes()`
     */
    public static function mettreAJour(Company $entreprise, array $colonnes, CarbonInterface $le): void
    {
        Geocodage::oublierSiAdresseChangee($entreprise, $colonnes);
        Provenance::ecrire($entreprise, self::GROUPE, $colonnes, self::SOURCE, $le);
    }

    /**
     * Ajout au suivi par l'utilisateur : seule écriture qui restaure une entreprise retirée.
     */
    public static function ajouterAuSuivi(Company $entreprise): void
    {
        if ($entreprise->trashed()) {
            $entreprise->restore();
        }

        if ($entreprise->getAttribute('source') !== self::SOURCE_AJOUT) {
            $entreprise->setAttribute('source', self::SOURCE_AJOUT);
            $entreprise->save();
        }
    }

    /**
     * Retrait du suivi par l'utilisateur, d'une entreprise `manual` seulement (une autre n'est pas
     * suivie : rien n'est écrit) : une cible (`is_target`) repasse en `bodacc`, gardée pour ses
     * procédures ; une autre entreprise est retirée, puis purgée après 90 jours.
     */
    public static function retirerDuSuivi(Company $entreprise): void
    {
        if ($entreprise->getAttribute('source') !== self::SOURCE_AJOUT) {
            return;
        }

        if ($entreprise->getAttribute('is_target')) {
            $entreprise->setAttribute('source', self::SOURCE_CREATION);
            $entreprise->save();

            return;
        }

        $entreprise->delete();
    }
}
