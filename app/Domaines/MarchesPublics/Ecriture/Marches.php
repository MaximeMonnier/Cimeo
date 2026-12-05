<?php

namespace App\Domaines\MarchesPublics\Ecriture;

use App\Domaines\Commun\Tables\EchangeDeTables;
use App\Domaines\MarchesPublics\Regles\LigneMarche;
use App\Domaines\MarchesPublics\Regles\MarcheParTitulaire;
use App\Models\PublicContract;
use RuntimeException;

/**
 * Seule écriture de `public_contracts` et de sa table jumelle (ADR-017) : les lignes du fichier se
 * fondent par `(uid, siren)` dans la jumelle, qui remplace ensuite la table. Rien ne touche
 * `public_contracts` avant l'échange.
 */
final class Marches
{
    /** Part des lignes de la table en place sous laquelle une jumelle est tenue pour un fichier tronqué. */
    private const PART_MINIMALE = 0.5;

    private const COLONNES_LUES = ['uid', 'siren', 'montant', 'duree_mois', 'date_notification', 'objet', 'acheteur_siret', 'modification_id'];

    private const COLONNES_MISES_A_JOUR = ['montant', 'duree_mois', 'date_notification', 'date_fin_estimee', 'objet', 'acheteur_siret', 'modification_id'];

    /** Vide la table jumelle. */
    public function vider(): void
    {
        PublicContract::chargement()->truncate();
    }

    /**
     * Fond les lignes dans la jumelle : un marché déjà écrit par un lot précédent se relit, puis se
     * remplace par sa version fondue. Une lecture et une écriture par lot.
     *
     * @param  list<LigneMarche>  $lot
     */
    public function ecrire(array $lot): void
    {
        if ($lot === []) {
            return;
        }

        $marches = [];
        $presents = PublicContract::chargement()
            ->toBase()
            ->whereIn('uid', array_values(array_unique(array_map(fn (LigneMarche $ligne): string => $ligne->uid, $lot))))
            ->get(self::COLONNES_LUES);

        foreach ($presents as $present) {
            $marches[self::cle($present->uid, $present->siren)] = [
                'montant' => $present->montant === null ? null : (float) $present->montant,
                'duree_mois' => $present->duree_mois === null ? null : (int) $present->duree_mois,
                'date_notification' => $present->date_notification,
                'objet' => $present->objet,
                'acheteur_siret' => $present->acheteur_siret,
                'modification_id' => (int) $present->modification_id,
            ];
        }

        $ecrits = [];

        foreach ($lot as $ligne) {
            $cle = self::cle($ligne->uid, $ligne->siren);
            $ecrits[$cle] = $marches[$cle] = MarcheParTitulaire::fondre($marches[$cle] ?? null, $ligne);
        }

        PublicContract::chargement()->upsert(array_values($ecrits), ['uid', 'siren'], self::COLONNES_MISES_A_JOUR);
    }

    /** Marchés écrits dans la jumelle. */
    public function ecrits(): int
    {
        return PublicContract::chargement()->count();
    }

    /**
     * Remplace la table par la jumelle, puis vide celle-ci. Une jumelle de moins de la moitié des
     * lignes de la table est un fichier tronqué : l'échange est refusé, la table reste.
     *
     * @param  bool  $controlerTaille  faux : la part minimale n'est pas contrôlée (table en place gonflée de doublons)
     *
     * @throws RuntimeException jumelle vide ou tronquée
     */
    public function echanger(bool $controlerTaille = true): void
    {
        $ecrits = $this->ecrits();
        $enPlace = PublicContract::query()->count();

        if ($controlerTaille && $ecrits < $enPlace * self::PART_MINIMALE) {
            throw new RuntimeException("Fichier tronqué ? {$ecrits} marchés lus pour {$enPlace} en place : échange refusé, table précédente gardée");
        }

        self::echange()->echanger();

        $this->vider();
    }

    /** Finit un échange coupé entre deux renommages. */
    public function reprendreEchange(): void
    {
        self::echange()->reprendreEchange();
    }

    private static function echange(): EchangeDeTables
    {
        return new EchangeDeTables((new PublicContract)->getTable(), PublicContract::TABLE_CHARGEMENT);
    }

    /** Clé d'un marché par titulaire, en minuscules : l'index unique compare sans tenir compte de la casse (collation de la colonne). */
    public static function cle(string $uid, string $siren): string
    {
        return mb_strtolower($uid)."|{$siren}";
    }
}
