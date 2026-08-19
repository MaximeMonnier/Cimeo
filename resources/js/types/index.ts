// Types partagés pour l'application

// Augmentation des types Inertia
// Déclare auth comme prop globale partagée par HandleInertiaRequests middleware
declare module '@inertiajs/core' {
    interface PageProps {
        auth: {
            user: { name: string; email: string } | null;
        };
    }
}

// Réponses API standardisées (trait ApiResponds côté PHP)
export type ApiResponse<
    T extends Record<string, unknown> = Record<string, never>,
> = {
    success: boolean;
    message: string;
    code?: string | null;
    // Les propriétés additionnelles de T sont fusionnées dans la réponse
} & T;

export type ScoreLevel = 'excellent' | 'good' | 'medium' | 'low';

export type HealthStatus =
    | 'liquidation'
    | 'judicial_recovery'
    | 'collective_procedure'
    | 'in_difficulty'
    | 'healthy'
    | 'unknown';

export interface BodaccAnnouncement {
    id: number;
    title: string | null;
    content: string | null;
    date: string | null;
    is_collective_procedure?: boolean;
    announcement_type?: string | null;
    category?: string | null;
}

export interface OpportunityScore {
    id: number;
    company_id: number;
    score: number;
    level: string;
    confidence: string;
    criteria_details: Record<
        string,
        {
            score: number;
            max: number;
            details: string;
        }
    >;
    recommendation: string;
    calculated_at: string;
}

export interface Valuation {
    valuation_min: number;
    valuation_median: number;
    valuation_max: number;
    confidence: string;
}

export interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

export interface Company {
    id: number;
    siren: string;
    name: string;
    activity: string | null;
    category: string | null;
    effectifs: number;
    creation_date: string | null;
    address: string | null;
    city: string;
    postal_code: string;
    naf_code: string;
    status: string | null;
    ape_label: string | null;
    health_status: HealthStatus;
    is_target: boolean;
    has_plan_cession?: boolean; // plan de cession judiciaire ouvert (vente active)
    is_favorite?: boolean;
    favorite_note?: string | null;
    procedure_date?: string | null;
    procedure_type?: string | null;
    last_synced_at?: string | null;
    bodacc_announcements?: BodaccAnnouncement[];
    bodacc_announcements_count?: number;
    opportunity_score?: OpportunityScore | null;
    valuation?: Valuation;
    financial_data_count?: number;
}

// Analytics

export interface AnalyticsStats {
    total_companies: number; // is_target=true (cibles)
    total_scored: number;
    excellent_count: number;
    good_count: number;
    medium_count: number;
    low_count: number;
    avg_score: number;
    high_confidence_count: number;
}

export interface GeographicDataPoint {
    department: string;
    count: number;
    excellent: number;
    good: number;
    avg_score: number;
}

export interface TimelineDataPoint {
    month: string;
    count: number;
}

// Dashboard

export interface DashboardStats {
    total_companies: number;
    total_targets: number;
    total_scored: number;
    total_valuations: number;
    avg_score: number;
    excellent_count: number;
    good_count: number;
    liquidations: number;
    recent_scans: Array<{
        id: number;
        created_at: string;
        total_siren_detected: number;
        companies_synchronized: number;
        status: 'success' | 'partial' | 'failed';
    }>;
}

export interface DashboardOpportunity {
    id: number;
    siren: string;
    name: string;
    city: string;
    naf_code: string;
    ape_label: string;
    effectifs: number;
    is_favorite: boolean;
    opportunity_score?: {
        score: number;
        level: string;
        level_label: string;
    };
}

export interface OpportunityStats {
    total: number;
    by_level: {
        excellent: number;
        good: number;
        medium: number;
        low: number;
    };
    with_valuation: number;
    with_financial_data: number;
    avg_score: number;
    recent_3months: number;
}

export interface Stats {
    total: number;
    targets: number;
    by_status: {
        healthy: number;
        liquidation: number;
        judicial_recovery: number;
        collective_procedure: number;
        in_difficulty: number;
        unknown: number;
    };
    recent_scans: Company[];
    announcements: {
        total: number;
        collective_procedures: number;
    };
}

// Carte d'accueil (/) — props de CarteController
// Les 3 couches superposées de la carte d'accueil. Agrégées par (département × famille)
// côté backend (caches chauds) → filtrage secteur/département 100 % côté client.

export type CarteLayer = 'opportunites' | 'vendeurs' | 'annonces';

/**
 * Sources listables par le TABLEAU : les 3 couches de la carte + le marché (`actives`).
 *
 * ⚠️ `actives` n'est PAS une `CarteLayer`, et ce n'est pas un oubli : elle n'a ni cercles, ni
 * agrégat par département, ni date de fraîcheur — elle n'existe que dans le tableau. L'ajouter à
 * `CarteLayer` obligerait `layers`, `freshness` et `LAYER_PILLS` (typés `Record<CarteLayer, …>`) à
 * porter une entrée qui n'a aucun sens côté carte.
 *
 * ⚠️ Elle est EXCLUSIVE des trois autres : le backend ne la fusionne jamais (volume 23× supérieur,
 * recoupement possible avec les vendeurs, et sa seule date est la CRÉATION de l'entreprise, pas un
 * événement). Cf. `CarteController::MARKET_LAYER`.
 */
export type CarteTableSource = CarteLayer | 'actives';

// Compteurs par tranche de fraîcheur (filtre période côté front, pré-calculés backend) :
// count = total (« Tout »), count_7d/30d/90d/365d = entités dont la date de fraîcheur ≥ N jours.
// Reprises → procedure_date · Vendeurs → dernier_signal · Annonces → date_publication.
export interface CarteFreshnessCounts {
    count: number;
    count_7d: number;
    count_30d: number;
    count_90d: number;
    count_365d: number;
}

// Couches Reprises + Vendeurs : un point par (département × famille).
export interface CarteDeptFamillePoint extends CarteFreshnessCounts {
    department: string;
    famille: string;
}

// Couche Annonces : par département (pas de famille — listings sans code NAF fiable).
export interface CarteAnnoncePoint extends CarteFreshnessCounts {
    department: string;
    jal: number;
    greffe: number;
    transentreprise: number;
}

// Période de fraîcheur sélectionnable (segmented control). 'all' = aucun filtre.
export type CartePeriod = 'all' | '7' | '30' | '90' | '365';

// Item individuel d'annonce officielle (markers de la couche Annonces au zoom ≥ 8).
export interface CarteListingItem {
    id: number;
    siren: string | null;
    titre: string;
    source: string;
    commune: string | null;
    departement: string;
    url: string;
    prix_demande: number | null;
    motif_cession: string | null;
    date_publication: string | null;
    lat: number | null; // coords précises (entreprise géocodée via SIREN) — sinon préfecture côté front
    lng: number | null;
}

// Point individuel géocodé d'une entreprise (markers au zoom ≥ 8 des couches Reprises/Vendeurs).
// Réponse des endpoints /api/analytics/companies-map (getCompaniesMap) et
// /api/module-vendeur/companies-map (getVendeurCompaniesMap) — shape identique.
export interface CompanyMapItem {
    siren: string;
    name: string;
    city: string | null;
    postal_code: string | null; // → code département (repli de localisation quand `city` est absente)
    health_status: HealthStatus;
    effectifs: number | null;
    score: number | null;
    level: string | null;
    latitude: number;
    longitude: number;
}

// Ligne normalisée du tableau (toggle Carte/Tableau) — shape uniforme entre les 3 couches.
export interface CarteTableRow {
    /** Catégorie de la ligne — renseignée en vue fusionnée (colonne « Type »), absente en mono. */
    layer?: CarteLayer;
    siren: string | null;
    name: string;
    location: string | null;
    score: number | null;
    level: string | null;
    url: string;
    external?: boolean; // true si url externe (annonce sans SIREN résolu)
    badge?: string | null; // ex. source de l'annonce (jal/greffe/transentreprise)
    lat?: number | null; // coordonnées géocodées → clic = zoom sur l'emplacement précis
    lng?: number | null;
    dept?: string | null; // code département (fallback localisation préfecture si non géocodé)
    // Code postal réel — reprises et Marché seulement : `vendeur_potentiels.code_postal` est un
    // code DÉPARTEMENT (char(2)) et `listings` n'a pas de CP. Sert à l'export CSV, pas à l'affichage.
    postal_code?: string | null;
    // Enrichissement optionnel selon la couche (déjà chargé côté back, aucune requête en plus) :
    valuation?: number | null; // reprises + vendeurs : valorisation médiane (€)
    effectifs?: number | null; // reprises + vendeurs
    health_status?: HealthStatus | null; // reprises : statut de procédure
    has_plan_cession?: boolean; // reprises : plan de cession judiciaire ouvert (vente active)
    signals?: number | null; // vendeurs : nombre de signaux pré-cession
    // Âge du dirigeant. Vendeurs : figé au rebuild nocturne (`vendeur_potentiels.age_dirigeant`).
    // Reprises : dérivé de `company_officers.birth_date` par `CarteController::attachDirigeants()`
    // (une requête par page, couverture 89 %). Annonces : quasi toujours null (3 lignes sur 501).
    age?: number | null;
    price?: number | null; // annonces : prix demandé (€)
    motif?: string | null; // annonces : motif de cession
    // Date de référence de la ligne — la nature dépend de la couche, comme le filtre « Fraîcheur » :
    // reprises = entrée en procédure, vendeurs = dernier signal, annonces = date de publication.
    date?: string | null;
    // Secteur d'activité — SLUG de famille NAF (reprises + vendeurs, renseigné à 100 %) ou libellé brut
    // du portail d'annonces (`secteur_raw`, 25 % des annonces).
    sector?: string | null;
    naf_code?: string | null; // reprises + vendeurs : code NAF détaillé (info-bulle du secteur)
    // CA du dernier exercice déposé (`financial_data`) + son millésime — attaché par page côté
    // back, donc NON triable (cf. CarteController::attachFinancials).
    revenue?: number | null;
    fiscal_year?: number | null;
    legal_form?: string | null; // reprises : forme juridique (null si la source ne donne qu'un code)
    signal_types?: string | null; // vendeurs : nature des signaux (« capital,direction »)
    dirigeant?: string | null; // vendeurs : nom du dirigeant
    dirigeant_role?: string | null; // vendeurs : fonction du dirigeant
    en_dissolution?: boolean; // vendeurs : dissolution en cours
    has_listing?: boolean; // vendeurs : annonce de cession active rattachée
    ca_min?: number | null; // annonces : fourchette de CA annoncée par le cédant
    ca_max?: number | null;
    listing_url?: string | null; // annonces : URL du portail d'origine (même si SIREN résolu)
    // Marché (source `actives`) — libellé de la TRANCHE d'effectif INSEE (« 20 à 49 salariés »).
    // ⚠️ À afficher à la place de `effectifs` sur cette source : SIRENE ne publie pas un décompte
    // mais une tranche, et `effectif_approx` n'en est qu'une approximation destinée au tri.
    effectif_label?: string | null;
    categorie?: string | null; // marché : catégorie INSEE (PME / ETI / GE) — NULL sur 37,9 % du stock
}

export interface CarteTableData {
    /**
     * Catégories effectivement incluses. Une seule → vue détaillée (colonnes propres à la couche) ;
     * plusieurs → liste fusionnée (colonnes communes, chaque ligne portant son `layer`).
     */
    tabs: CarteTableSource[];
    rows: CarteTableRow[];
    total: number;
    current_page: number;
    last_page: number;
    /** Taille de page servie par le backend (`CarteController::TABLE_PER_PAGE`). */
    per_page: number;
    /**
     * Vue fusionnée uniquement : la pagination est bornée par un budget de lignes remontées par
     * couche (`CarteController::MERGE_MAX_ROWS`), le coût de la fusion croissant avec la profondeur
     * ET avec la taille de page. `true` = des résultats existent au-delà de la dernière page
     * atteignable, l'utilisateur doit affiner ses filtres.
     */
    depth_capped?: boolean;
    /**
     * Nombre de résultats de CHAQUE catégorie pour les filtres courants — y compris les catégories
     * décochées, pour que les cases à cocher annoncent ce qu'elles apporteraient.
     * ⚠️ Différent des compteurs des chips en vue carte : celle-ci ne compte que les entités
     * localisables et n'applique ni la recherche texte ni les codes NAF.
     *
     * ⚠️ `Partial` : une catégorie dont le comptage coûterait trop cher est **absente** plutôt que
     * fausse — aujourd'hui le Marché sous recherche texte (`COUNT … LIKE '%…%'` sur 4,3 M de
     * lignes, ~1,2 s, et un cache inutile puisque chaque préfixe frappé est une clé neuve). Le
     * front n'affiche alors aucun nombre, exactement comme avant la première réponse du serveur.
     */
    counts?: Partial<Record<CarteTableSource, number>>;
    // Tri effectivement appliqué (colonne générique, cf. CarteController::SORTABLE).
    // null = tri par défaut de la couche — le front n'affiche alors aucun indicateur ▲▼.
    sort: CarteSortColumn | null;
    dir: 'asc' | 'desc';
}

/** Colonnes triables du tableau de la carte d'accueil (miroir de `CarteController::SORTABLE`). */
export type CarteSortColumn =
    | 'name'
    | 'location'
    | 'sector'
    | 'staff'
    | 'value'
    | 'signals'
    | 'date'
    | 'score';
/**
 * Recherche sauvegardée de la carte d'accueil — un jeu de filtres nommé (backend :
 * `SavedSearchController`).
 *
 * ⚠️ `query` est une QUERY STRING (`tabs[]=…&familles[]=…`), jamais une URL : elle est
 * rejouée comme `route('home') + '?' + query`. Le composant qui l'affiche n'a donc à
 * connaître aucun des filtres — en ajouter un plus tard ne le touche pas.
 */
export interface SavedSearch {
    id: number;
    name: string;
    query: string;
    updated_at: string;
}

export interface CartePageProps {
    layers: {
        opportunites: CarteDeptFamillePoint[];
        vendeurs: CarteDeptFamillePoint[];
        annonces: CarteAnnoncePoint[];
    };
    familles: string[];
    /**
     * Date (YYYY-MM-DD) de la donnée la plus récente de chaque couche, ou null si la couche est
     * vide. Affichée sous le filtre « Fraîcheur » : les trois couches n'avancent pas au même rythme
     * (annonces scrapées quotidiennement, reprises tributaires du scan BODACC, vendeurs reconstruits
     * chaque nuit), donc « 7 derniers jours » peut légitimement ne rien renvoyer sur l'une d'elles.
     */
    freshness?: Record<CarteLayer, string | null>;
    /**
     * Recherches enregistrées du visiteur (barre de filtres). Donnée per-visiteur, servie hors
     * cache ; absente tant qu'aucun cookie visiteur n'existe — d'où l'optionalité.
     */
    savedSearches?: SavedSearch[];
    tableData?: CarteTableData | null; // Inertia::optional — présent seulement en mode tableau
    annoncesItems?: CarteListingItem[] | null; // Inertia::optional — items annonces (markers zoom ≥ 8)
    planCessionByDept?: Record<string, number>; // reprises : nb plans de cession ouverts par dept
}

// Module « Entreprises actives »
// Marché actif publié par l'INSEE (stock SIRENE) : sociétés commerciales en
// activité. Ce module ne qualifie rien — ni score, ni signal, ni statut de santé.
// Ne pas y ajouter de champ dérivé du scoring : ce serait un autre module.

export interface EntrepriseActive {
    siren: string;
    raison_sociale: string | null;
    sigle: string | null;
    forme_juridique: string | null; // abréviation (SARL, SAS…) ou libellé INSEE
    code_naf: string | null;
    famille: string | null; // SLUG de famille NAF, figé à l'import — libellé via familleLabel()
    date_creation: string | null;
    tranche_effectif: string | null; // code INSEE brut (« 12 » = 20 à 49 salariés)
    effectif_label: string | null; // libellé lisible de la tranche
    effectif_approx: number | null; // valeur numérique — sert au tri, pas à l'affichage
    categorie_entreprise: string | null; // PME | ETI | GE
    adresse: string | null;
    code_postal: string | null;
    ville: string | null;
    departement: string | null;
    enseigne: string | null;
    economie_sociale: boolean;
    societe_mission: boolean;
}

export interface EntreprisesActivesFilters {
    search?: string | null;
    famille?: string[];
    departement?: string[];
    naf?: string[];
    categorie_entreprise?: string[];
    effectif_min?: number | string | null;
    effectif_max?: number | string | null;
    creee_apres?: string | null;
    sort_by?: string;
    sort_dir?: 'asc' | 'desc';
}

export type EntrepriseActiveSortColumn =
    | 'raison_sociale'
    | 'date_creation'
    | 'effectif_approx'
    | 'ville'
    | 'famille'
    | 'forme_juridique';

/**
 * Fiche de détail — les colonnes que la liste n'affiche pas s'ajoutent ici.
 * Toutes viennent de `sirene_entreprises` : la fiche ne coûte qu'une lecture sur clé unique.
 */
export interface EntrepriseActiveDetail extends EntrepriseActive {
    categorie_juridique: string | null; // code INSEE brut (4 chiffres) — `forme_juridique` en est le libellé
    code_naf_25: string | null; // nomenclature NAF 2025
    annee_effectif: number | null; // ⚠️ millésime de la tranche — à afficher AVEC l'effectif
    est_employeur: boolean;
    siret: string | null; // SIRET du siège
    nic_siege: string | null;
    code_commune: string | null;
    date_derniere_maj: string | null; // dernière mise à jour côté INSEE
    imported_at: string | null; // date de notre import du stock
}

/**
 * Ce SIREN est-il déjà connu des modules qui qualifient ?
 *
 * ⚠️ Des booléens et un nom, jamais un score, un niveau ni un `health_status` : la fiche du
 * marché actif signale qu'une qualification existe ailleurs et y renvoie — elle ne la reproduit
 * pas. La nature de la procédure se lit sur la fiche Reprise, au bout du lien.
 * ⚠️ `is_known` conditionne l'affichage du lien : `/entreprise/{siren}` synchronise via l'API
 * SIRENE tout SIREN absent de `companies`, un lien affiché « au cas où » créerait des lignes.
 */
export interface EntrepriseActivePresence {
    is_known: boolean;
    /**
     * ⚠️ Distinct d'`is_known` : un SIREN peut n'être connu que par une annonce de cession ou
     * par `vendeur_potentiels`, sans ligne `companies`. Seul ce booléen autorise un lien vers
     * `/entreprise/{siren}` — cette route synchronise via l'API SIRENE tout SIREN qu'elle ne
     * trouve pas, un lien posé sur `is_known` créerait des lignes.
     */
    in_companies: boolean;
    name: string | null;
    is_target: boolean;
    is_vendeur: boolean;
    has_active_listing: boolean;
}
