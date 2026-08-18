/**
 * Familles M&A — lecture du fichier PARTAGÉ avec le backend.
 *
 * `resources/naf/familles.json` est aussi lu par `config/naf.php`. C'est la fin de la
 * synchronisation manuelle : il n'y a plus deux listes à tenir alignées, donc plus de dérive
 * possible entre ce que PHP classe et ce que le front affiche.
 *
 * ⚠️ Les modules JSON arrivent avec des types élargis (`string[]`). Ce fichier est le SEUL
 *    endroit qui rétablit le typage strict — les composants importent depuis `nafUtils`.
 */

import familles from '../../naf/familles.json';

export interface FamilleNaf {
    slug: string;
    label: string;
    color: string;
    naf_filter: string;
    /** Indexés par millésime de nomenclature : { "2008": [...] }. Le front ne les lit pas. */
    prefixes: Record<string, string[]>;
    legacy_labels?: string[];
    /** Slug historique dont cette famille est issue — sert à étendre les filtres enregistrés. */
    expands_from?: string[];
    /**
     * Teinte de base partagée par les familles sœurs.
     *
     * ⚠️ Deux violets ou deux ambres ne sont PAS une collision : ce sont des familles issues du
     *    même split, et la parenté doit se lire. En revanche, ne jamais afficher les 22 séries
     *    sur un support dense — top 6-8 par volume, le reste agrégé en « Autres ».
     */
    hue_group: string;
}

/** Dans l'ordre du fichier — c'est l'ordre des listes déroulantes. */
export const FAMILLES: FamilleNaf[] = familles.familles as FamilleNaf[];

export const FAMILLE_LABELS: Record<string, string> = Object.fromEntries(
    FAMILLES.map((f) => [f.slug, f.label]),
);

export const FAMILLE_COLORS: Record<string, string> = Object.fromEntries(
    FAMILLES.map((f) => [f.slug, f.color]),
);

/**
 * Familles ÉTEINTES → leur ancien libellé.
 *
 * ⚠️ Un slug disparu circule encore (signets, recherches enregistrées, URLs partagées) : sans lui,
 *    `familleLabel()` rendrait « tech_numerique » à l'écran. Miroir de `NafService::familleLabel()`.
 */
export const FAMILLE_LABELS_HISTORIQUES: Record<string, string> =
    (familles.familles_historiques ?? {}) as Record<string, string>;
