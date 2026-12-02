<?php

/**
 * Essais de #569 : limites des sources actuelles de ventes et de mises en vente, mesurées dans la
 * base où le script tourne, puis ce que rendent les pages publiques des autres sources gratuites ;
 * en lecture seule, rien ne s'écrit en base.
 *
 * Sortie (comptes seulement, aucun nom ni SIREN), colonnes séparées par des tabulations :
 *   SA1 — une ligne par source de `listings` : lignes ; actives ; avec SIREN ; SIREN de confiance
 *       100 (lu dans le texte) ; avec secteur ; avec chiffre d'affaires ; avec prix ; avec motif ;
 *       créées dans les 90 jours ; première et dernière création ; plus grand `ca_max`.
 *   SA2 — une ligne par opération de `ma_news` jugée pertinente : articles ; avec SIREN.
 *   SA3 — une ligne par année de `bodacc_scan` à `type_annonce = 'cession_fonds'` : annonces ;
 *       dernière publication.
 *   SA4 — jugements arrêtant un plan de cession, sélection de l'ADR-016
 *       (`Ventes::requete(Vente::TRIBUNAL)`), avant le retrait des SIREN mal formés et des plans
 *       résolus que fait `Ventes::ecrire()` : annonces ; SIREN distincts ; annonces rattachées à
 *       une ligne de `companies` ; première et dernière date ; dans les 365 jours.
 *   SA5 — une ligne par source de `listings` et par mois de création : annonces créées.
 *   AC1 — Actify (CNAJMJ), sitemaps des fiches d'entreprise : fiches ; une ligne par année de
 *       dernière modification ; dernière modification.
 *   AC2 — Actify, les ECHANTILLON fiches de dernière modification la plus récente, puis les
 *       ECHANTILLON plus anciennes : fiches lues ; en échec ; « En commercialisation » ; avec date
 *       limite des offres ; avec chiffre d'affaires ; avec nombre de salariés ; avec code postal ;
 *       rapprochées d'un seul SIREN de `sirene_entreprises` (dénomination, sigle ou enseigne
 *       normalisés, au même code postal) ; de plusieurs ; d'aucun ; SIREN présents dans `companies` ;
 *       titres qui portent une forme juridique (entreprise nommée, pas un intitulé d'activité).
 * Pages publiques seulement, sans compte, une requête toutes les PAUSE_MS, `robots.txt` du site
 * lu le 2026-12-02 (seuls les PDF y sont interdits).
 *   BO1 — BODACC, annonces de procédures collectives parues dans les 365 jours, par la porte
 *       (service `bodacc`), recherche plein texte dans `jugement`, donc approchée : toutes ; dont
 *       « ouverture d'une procédure de redressement judiciaire » ; « maintien de l'activité » ;
 *       « dépôt des offres ».
 *
 * Usage (environ 3 minutes) :
 *   docker compose exec -T app php database/audit/essais-sources-cessions.php > database/audit/essais-sources-cessions.txt
 */

declare(strict_types=1);

use App\Domaines\Commun\AppelsExternes\Bodacc\BodaccConnecteur;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Identite\Regles\Departement;
use App\Domaines\Scores\Ecriture\Ventes;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\MaNews;
use App\Models\SireneEntreprise;
use App\Models\Vente;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Saloon\Enums\Method;
use Saloon\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

final class EssaisSourcesCessions
{
    public const ACTIFY = 'https://actify.fr';

    public const ECHANTILLON = 30;

    public const PAUSE_MS = 2000;

    private const AGENT = 'Mozilla/5.0 (compatible; etude-sources/1.0)';

    /** Formes juridiques retirées du nom avant comparaison. */
    private const FORMES = ['SARL', 'SAS', 'SASU', 'EURL', 'SA', 'SCI', 'SNC', 'SELARL', 'SELAS', 'SCOP', 'SCEA', 'EARL', 'GAEC', 'SCP', 'SEL', 'SCM', 'STE', 'SOCIETE', 'ETS', 'ETABLISSEMENTS'];

    /** Motifs cherchés dans `jugement`, dans l'ordre des colonnes de BO1. */
    private const MOTIFS_BODACC = ['ouverture_rj' => "ouverture d'une procédure de redressement judiciaire",
        'maintien_activite' => "maintien de l'activité", 'depot_offres' => 'dépôt des offres'];

    /** @var list<list<string>> */
    private array $lignes = [];

    public function __construct(private readonly Porte $porte) {}

    public function lancer(): int
    {
        $this->ecrire(['# lu_utc', Carbon::now('UTC')->toDateTimeString(), 'base', (string) config('database.connections.'.config('database.default').'.database')]);
        $this->sourcesActuelles();
        $enEchec = $this->actify();
        $enEchec = $this->bodacc() || $enEchec;

        foreach ($this->lignes as $ligne) {
            echo implode("\t", $ligne), "\n";
        }

        return $enEchec ? 1 : 0;
    }

    /**
     * @return bool true si un comptage a échoué
     */
    private function bodacc(): bool
    {
        $depuis = Carbon::now('UTC')->subDays(365)->toDateString();
        $base = "familleavis='collective' AND dateparution >= date'{$depuis}'";
        $colonnes = ['toutes' => $this->compterBodacc($base)];

        foreach (self::MOTIFS_BODACC as $cle => $motif) {
            $colonnes[$cle] = $this->compterBodacc("{$base} AND search(jugement, \"{$motif}\")");
        }

        $this->ecrire(['BO1', $depuis, ...array_map(fn (string $cle, ?int $nombre): string => $cle.'='.($nombre ?? 'echec'), array_keys($colonnes), $colonnes)]);

        return in_array(null, $colonnes, true);
    }

    private function compterBodacc(string $filtre): ?int
    {
        $requete = new class($filtre) extends Request
        {
            protected Method $method = Method::GET;

            public function __construct(private readonly string $filtre) {}

            public function resolveEndpoint(): string
            {
                return '/explore/v2.1/catalog/datasets/annonces-commerciales/records';
            }

            /**
             * @return array<string, int|string>
             */
            protected function defaultQuery(): array
            {
                return ['limit' => 0, 'where' => $this->filtre];
            }
        };

        try {
            $reponse = $this->porte->envoyer('bodacc', new BodaccConnecteur, $requete, ['total_count']);
        } catch (EchecAppelExterne) {
            return null;
        }

        $total = $reponse->corps['total_count'] ?? null;

        return is_int($total) ? $total : null;
    }

    /**
     * @return bool true si un sitemap n'a pas pu être lu
     */
    private function actify(): bool
    {
        $index = $this->lire(self::ACTIFY.'/sitemap_index.xml');

        if ($index === null) {
            $this->ecrire(['AC1', 'echec', 'sitemap_index.xml']);

            return true;
        }

        preg_match_all('#<loc>(https://actify\.fr/entreprises-sitemap\d*\.xml)</loc>#', $index, $sitemaps);
        $fiches = [];

        foreach ($sitemaps[1] as $sitemap) {
            $contenu = $this->lire($sitemap);

            if ($contenu === null) {
                $this->ecrire(['AC1', 'echec', basename($sitemap)]);

                return true;
            }

            preg_match_all('#<url>\s*<loc>([^<]+)</loc>\s*<lastmod>([^<]+)</lastmod>#', $contenu, $urls, PREG_SET_ORDER);

            foreach ($urls as $url) {
                $fiches[$url[1]] = $url[2];
            }
        }

        asort($fiches);
        $parAnnee = [];

        foreach ($fiches as $modifiee) {
            $annee = substr($modifiee, 0, 4);
            $parAnnee[$annee] = ($parAnnee[$annee] ?? 0) + 1;
        }

        $this->ecrire(['AC1', 'fiches', (string) count($fiches)]);

        foreach ($parAnnee as $annee => $nombre) {
            $this->ecrire(['AC1', (string) $annee, (string) $nombre]);
        }

        $this->ecrire(['AC1', 'derniere_modification', (string) (end($fiches) ?: '-')]);

        $urls = array_keys($fiches);
        $this->echantillon('recentes', array_reverse(array_slice($urls, -self::ECHANTILLON)));
        $this->echantillon('anciennes', array_slice($urls, 0, self::ECHANTILLON));

        return false;
    }

    /**
     * @param  list<string>  $urls
     */
    private function echantillon(string $nom, array $urls): void
    {
        $comptes = array_fill_keys(['lues', 'en_echec', 'en_commercialisation', 'date_limite', 'chiffre_affaires', 'salaries', 'code_postal',
            'un_siren', 'plusieurs_siren', 'aucun_siren', 'dans_companies', 'titre_nomme'], 0);
        $sirens = [];

        foreach ($urls as $url) {
            $page = $this->lire($url);

            if ($page === null) {
                $comptes['en_echec']++;

                continue;
            }

            $comptes['lues']++;
            $texte = $this->texte($page);
            $nomEntreprise = preg_match('#<h1[^>]*>(.*?)</h1>#s', $page, $titre) ? trim(html_entity_decode(strip_tags($titre[1]))) : '';
            $codePostal = preg_match('#,\s*(\d{5})\s*Description#u', $texte, $cp) ? $cp[1] : null;
            $comptes['en_commercialisation'] += str_contains($texte, 'En commercialisation') ? 1 : 0;
            $comptes['date_limite'] += preg_match('#Date limite de dépôt des offres\s*:\s*\d{2}/\d{2}/\d{4}#u', $texte) === 1 ? 1 : 0;
            $comptes['chiffre_affaires'] += preg_match('#Chiffre d.affaires\s+\S#u', $texte) === 1 ? 1 : 0;
            $comptes['salaries'] += preg_match('#Nombre de salariés\s+\S#u', $texte) === 1 ? 1 : 0;
            $motsDuTitre = preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii($nomEntreprise)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $comptes['titre_nomme'] += array_intersect($motsDuTitre, self::FORMES) === [] ? 0 : 1;

            if ($codePostal === null || $nomEntreprise === '') {
                $comptes['aucun_siren']++;

                continue;
            }

            $comptes['code_postal']++;
            $trouves = $this->rapprocher($nomEntreprise, $codePostal);
            $cle = match (count($trouves)) {
                0 => 'aucun_siren',
                1 => 'un_siren',
                default => 'plusieurs_siren',
            };
            $comptes[$cle]++;

            if (count($trouves) === 1) {
                $sirens[] = $trouves[0];
            }
        }

        $comptes['dans_companies'] = Company::query()->whereIn('siren', $sirens)->count();
        $this->ecrire(['AC2', $nom, ...array_map(fn (string $cle, int $nombre): string => "{$cle}={$nombre}", array_keys($comptes), $comptes)]);
    }

    /**
     * SIREN de `sirene_entreprises` au même code postal dont la dénomination, le sigle ou
     * l'enseigne normalisés égalent le nom de la fiche normalisé.
     *
     * @return list<string>
     */
    private function rapprocher(string $nom, string $codePostal): array
    {
        $cherche = $this->normaliser($nom);

        if ($cherche === '') {
            return [];
        }
        $departement = Departement::de(null, $codePostal);

        if ($departement === null) {
            return [];
        }

        return SireneEntreprise::query()
            ->where('departement', $departement)
            ->where('code_postal', $codePostal)
            ->get(['siren', 'raison_sociale', 'sigle', 'enseigne'])
            ->filter(fn (SireneEntreprise $entreprise): bool => in_array($cherche, array_map(
                fn (?string $valeur): string => $this->normaliser((string) $valeur),
                [$entreprise->raison_sociale, $entreprise->sigle, $entreprise->enseigne],
            ), true))
            ->pluck('siren')
            ->unique()
            ->values()
            ->all();
    }

    private function normaliser(string $nom): string
    {
        $mots = preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii($nom)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_diff($mots, self::FORMES));
    }

    private function texte(string $page): string
    {
        $sansCode = preg_replace('#<(script|style)\b.*?</\1>#s', ' ', $page) ?? $page;

        return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($sansCode), ENT_QUOTES | ENT_HTML5)) ?? '';
    }

    private function lire(string $url): ?string
    {
        usleep(self::PAUSE_MS * 1000);

        try {
            $reponse = Http::withUserAgent(self::AGENT)->timeout(20)->get($url);
        } catch (Throwable) {
            return null;
        }

        return $reponse->successful() ? $reponse->body() : null;
    }

    private function sourcesActuelles(): void
    {
        $recent = Carbon::now('UTC')->subDays(90);

        // `listings` n'a pas de modèle : le constructeur de requêtes la lit. Les `selectRaw` de cette
        // méthode comptent plusieurs conditions en une seule lecture, ce qu'Eloquent n'exprime pas ; SQL
        // standard (CASE, COUNT, SUM), sans fonction propre à MySQL.
        $annonces = DB::table('listings')
            ->select('source')
            ->selectRaw('COUNT(*) AS lignes')
            ->selectRaw('SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) AS actives', [true])
            ->selectRaw("SUM(CASE WHEN siren IS NOT NULL AND siren <> '' THEN 1 ELSE 0 END) AS avec_siren")
            ->selectRaw('SUM(CASE WHEN siren_confidence = 100 THEN 1 ELSE 0 END) AS siren_lu')
            ->selectRaw("SUM(CASE WHEN secteur_raw IS NOT NULL AND secteur_raw <> '' THEN 1 ELSE 0 END) AS avec_secteur")
            ->selectRaw('SUM(CASE WHEN ca_min IS NOT NULL OR ca_max IS NOT NULL THEN 1 ELSE 0 END) AS avec_ca')
            ->selectRaw('SUM(CASE WHEN prix_demande IS NOT NULL THEN 1 ELSE 0 END) AS avec_prix')
            ->selectRaw("SUM(CASE WHEN motif_cession IS NOT NULL AND motif_cession <> '' THEN 1 ELSE 0 END) AS avec_motif")
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS recentes', [$recent])
            ->selectRaw('MIN(created_at) AS premiere, MAX(created_at) AS derniere, MAX(ca_max) AS ca_max')
            ->groupBy('source')
            ->orderBy('source')
            ->get();

        foreach ($annonces as $source) {
            $this->ecrire(['SA1', (string) $source->source, ...array_map('strval', [$source->lignes, $source->actives, $source->avec_siren,
                $source->siren_lu, $source->avec_secteur, $source->avec_ca, $source->avec_prix, $source->avec_motif, $source->recentes,
                $source->premiere, $source->derniere, $source->ca_max ?? '-'])]);
        }

        $articles = MaNews::query()
            ->where('is_relevant', true)
            ->select('type_operation')
            ->selectRaw('COUNT(*) AS articles')
            ->selectRaw("SUM(CASE WHEN siren IS NOT NULL AND siren <> '' THEN 1 ELSE 0 END) AS avec_siren")
            ->groupBy('type_operation')
            ->orderBy('type_operation')
            ->get();

        foreach ($articles as $operation) {
            $this->ecrire(['SA2', (string) ($operation->type_operation ?? 'NULL'), (string) $operation->articles, (string) $operation->avec_siren]);
        }

        $fonds = BodaccScan::query()
            ->where('type_annonce', 'cession_fonds')
            ->select('scan_year')
            ->selectRaw('COUNT(*) AS annonces, MAX(date_publication) AS derniere')
            ->groupBy('scan_year')
            ->orderBy('scan_year')
            ->get();

        foreach ($fonds as $annee) {
            $this->ecrire(['SA3', (string) $annee->scan_year, (string) $annee->annonces, (string) $annee->derniere]);
        }

        $plans = Ventes::requete(Vente::TRIBUNAL)
            ->selectRaw('COUNT(*) AS annonces, COUNT(DISTINCT siren) AS sirens, COUNT(company_id) AS dans_companies, MIN(date) AS premiere, MAX(date) AS derniere')
            ->selectRaw('SUM(CASE WHEN date >= ? THEN 1 ELSE 0 END) AS dans_l_annee', [Carbon::now('UTC')->subDays(365)->toDateString()])
            ->toBase()
            ->first();

        $this->ecrire(['SA4', ...array_map('strval', [$plans?->annonces, $plans?->sirens, $plans?->dans_companies, $plans?->premiere, $plans?->derniere, $plans?->dans_l_annee])]);

        // Mois de création compté en PHP : aucune fonction de date portable entre MySQL et PostgreSQL (#323).
        DB::table('listings')
            ->orderBy('id')
            ->get(['source', 'created_at'])
            ->groupBy(fn (object $annonce): string => $annonce->source.' '.substr((string) $annonce->created_at, 0, 7))
            ->each(function (Collection $groupe, string $cle): void {
                $this->ecrire(['SA5', ...explode(' ', $cle), (string) $groupe->count()]);
            });
    }

    /**
     * @param  list<string>  $colonnes
     */
    private function ecrire(array $colonnes): void
    {
        $this->lignes[] = $colonnes;
    }
}

exit((new EssaisSourcesCessions(app(Porte::class)))->lancer());
