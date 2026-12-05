<?php

/**
 * Essais de #628 : ce que les rubriques des deux sites d'annonces légales déjà lus pour les ventes de
 * fonds (annonces-legales.fr et lelegaliste.fr) publient d'autre, et ce que leurs annonces apportent
 * que le BODACC ne publie pas, pour une cible de PME entières (pas des fonds de commerce). Lecture
 * seule : rien ne s'écrit en base.
 *
 * Sortie (comptes seulement, aucun nom ni SIREN), colonnes séparées par des tabulations :
 *   RU1 — une ligne par site et rubrique : pages de liste lues (PAGES du site) ; en échec ; annonces distinctes ;
 *       datées des 30 derniers jours ; plus ancienne et plus récente date de publication lues.
 *   RU2 — une ligne par site et rubrique, sur ECHANTILLON annonces publiées depuis au moins
 *       RECUL_JOURS jours (les plus récentes d'abord ; à défaut, les plus récentes) : lues ; en
 *       échec ; avec un SIREN valide lu dans le texte ; présents dans `sirene_entreprises` ; dont
 *       PME de 10 à 249 salariés, très petites (moins de 10), sans effectif déclaré, grandes (250
 *       et plus), d'après la tranche SIRENE ; présents dans `companies` ; en procédure collective
 *       connue de `bodacc_announcements` ; avec une modification du BODACC (`bodacc_scan`,
 *       `type_annonce = 'modification'`) publiée de 30 jours avant à 90 jours après l'annonce ;
 *       délai médian en jours de l'annonce à la première modification du BODACC qui la suit ;
 *       textes qui parlent d'offres de reprise ; de fonds de commerce ; de parts ou d'actions cédées.
 * Pages publiques seulement, sans compte, une requête toutes les PAUSE_MS ; `robots.txt` des deux
 * sites lu le 2026-12-05 avant l'essai : celui de lelegaliste.fr interdit les pages
 * `/annonces-publiees/<rubrique>/…`, donc la seule première page de chaque liste y est lue.
 *
 * Usage (environ 12 minutes) :
 *   docker compose exec -T app php database/audit/essais-sources-annonces.php > database/audit/essais-sources-annonces.txt
 */

declare(strict_types=1);

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Models\BodaccAnnouncement;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\SireneEntreprise;
use App\Support\TrancheEffectif;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

final class EssaisSourcesAnnonces
{
    public const ECHANTILLON = 10;

    public const RECUL_JOURS = 20;

    public const PAUSE_MS = 2000;

    private const AGENT = 'Mozilla/5.0 (compatible; etude-sources/1.0)';

    /**
     * Site → [adresse d'une page de liste (`{rubrique}`, `{page}`), pages lues, motif d'un lien d'annonce, rubriques].
     * La vente de fonds de commerce, déjà relevée, sert de point de comparaison.
     *
     * @var array<string, array{liste: string, pages: int, lien: string, rubriques: list<string>}>
     */
    private const SITES = [
        'annonces-legales.fr' => [
            'liste' => 'https://www.annonces-legales.fr/consultation/{rubrique}?page={page}',
            'pages' => 3,
            'lien' => '#href="(/consultation/[a-z0-9-]+/[a-z0-9-]+/[a-z0-9-]+-\d+)"#',
            'rubriques' => ['cession-de-fonds-de-commerce', 'cession-de-parts-snc-scs-scp-mouvement-dassocies', 'changement-de-dirigeant',
                'vente-aux-encheres', 'redaction-libre', 'texte-libre', 'mise-en-location-gerance', 'radiation-anticipee',
                'rl-dissolution-anticipee', 'dissolution-par-tup', 'fusion', 'declaration-de-creances',
                'continuation-malgre-les-pertes', 'modification-capital-social'],
        ],
        'lelegaliste.fr' => [
            'liste' => 'https://www.lelegaliste.fr/annonces-publiees/{rubrique}',
            'pages' => 1,
            'lien' => '#href="(/annonce/[a-z-]+/[a-z0-9-]+/\d+)"#',
            'rubriques' => ['cession-de-fonds-de-commerce', 'changement-de-gerant', 'dissolution', 'liquidation', 'location-gerance',
                'continuation-d-activite-malgre-pertes', 'modification-du-capital', 'dissolution-par-tup', 'modifications-multiples'],
        ],
    ];

    /** Motifs cherchés dans le texte d'une annonce, dans l'ordre des dernières colonnes de RU2. */
    private const MOTIFS = [
        'offres_reprise' => '/appel d.offres|offres de reprise|d[ée]p[ôo]t des offres|candidats? (?:à la |au )?repr|plan de cession/iu',
        'fonds_commerce' => '/fonds de commerce|fonds artisanal|droit au bail/iu',
        'parts_actions' => '/cession (?:de|des) (?:\d+ )?(?:parts|actions)|parts sociales c[ée]d[ée]es|actions c[ée]d[ée]es/iu',
    ];

    /** @var list<list<string>> */
    private array $lignes = [];

    public function lancer(): int
    {
        $this->ecrire(['# lu_utc', Carbon::now('UTC')->toDateTimeString(), 'base', (string) config('database.connections.'.config('database.default').'.database')]);
        $enEchec = false;

        foreach (self::SITES as $site => $definition) {
            foreach ($definition['rubriques'] as $rubrique) {
                $enEchec = $this->rubrique($site, $definition, $rubrique) || $enEchec;
            }
        }

        foreach ($this->lignes as $ligne) {
            echo implode("\t", $ligne), "\n";
        }

        return $enEchec ? 1 : 0;
    }

    /**
     * @param  array{liste: string, pages: int, lien: string, rubriques: list<string>}  $definition
     * @return bool true si une page de liste n'a pas pu être lue
     */
    private function rubrique(string $site, array $definition, string $rubrique): bool
    {
        /** @var array<string, string> $annonces date de publication (Y-m-d), par adresse */
        $annonces = [];
        $echecs = 0;

        for ($page = 1; $page <= $definition['pages']; $page++) {
            $html = $this->lire(str_replace(['{rubrique}', '{page}'], [$rubrique, (string) $page], $definition['liste']));

            if ($html === null) {
                $echecs++;

                continue;
            }

            $annonces += $this->lignesDeListe($html, $definition['lien'], $site);
        }

        $aujourdhui = Carbon::now('Europe/Paris')->startOfDay();
        $recentes = array_filter($annonces, fn (string $date): bool => Carbon::parse($date, 'Europe/Paris')->gte($aujourdhui->copy()->subDays(30)));
        $dates = array_values($annonces);
        sort($dates);
        $this->ecrire(['RU1', $site, $rubrique, (string) ($definition['pages'] - $echecs), (string) $echecs, (string) count($annonces),
            (string) count($recentes), $dates[0] ?? '-', $dates[count($dates) - 1] ?? '-']);

        arsort($annonces);
        $borne = $aujourdhui->copy()->subDays(self::RECUL_JOURS)->toDateString();
        $anciennes = array_filter($annonces, fn (string $date): bool => $date <= $borne);
        $echantillon = array_slice($anciennes !== [] ? $anciennes : $annonces, 0, self::ECHANTILLON, true);
        $this->echantillon($site, $rubrique, $echantillon);

        return $echecs > 0;
    }

    /**
     * Les lignes `<tr>` d'une page de liste qui portent une date de publication et un lien d'annonce.
     *
     * @return array<string, string> date de publication (Y-m-d), par adresse absolue
     */
    private function lignesDeListe(string $html, string $motifLien, string $site): array
    {
        $trouvees = [];
        preg_match_all('#<tr[^>]*>(.*?)</tr>#si', $html, $lignes);

        foreach ($lignes[1] as $ligne) {
            if (preg_match('#(\d{2})/(\d{2})/(\d{4})#', strip_tags($ligne), $date) !== 1 || preg_match($motifLien, $ligne, $lien) !== 1) {
                continue;
            }

            $trouvees['https://www.'.$site.$lien[1]] = "{$date[3]}-{$date[2]}-{$date[1]}";
        }

        return $trouvees;
    }

    /**
     * @param  array<string, string>  $annonces  date de publication, par adresse
     */
    private function echantillon(string $site, string $rubrique, array $annonces): void
    {
        $comptes = array_fill_keys(['lues', 'en_echec', 'avec_siren', 'dans_sirene', 'pme_10_249', 'moins_de_10', 'sans_effectif',
            'grandes', 'dans_companies', 'en_procedure', 'bodacc_proche'], 0);
        $motifs = array_fill_keys(array_keys(self::MOTIFS), 0);
        /** @var array<string, string> $sirens date de publication, par SIREN */
        $sirens = [];

        foreach ($annonces as $url => $date) {
            $html = $this->lire($url);

            if ($html === null) {
                $comptes['en_echec']++;

                continue;
            }

            $comptes['lues']++;
            $texte = $this->texte($html);

            foreach (self::MOTIFS as $cle => $motif) {
                $motifs[$cle] += preg_match($motif, $texte) === 1 ? 1 : 0;
            }

            $siren = $this->siren($texte);

            if ($siren !== null) {
                $sirens[$siren] = $date;
            }
        }

        $comptes['avec_siren'] = count($sirens);
        $delais = [];

        if ($sirens !== []) {
            $liste = array_map('strval', array_keys($sirens));
            $tranches = SireneEntreprise::query()->whereIn('siren', $liste)->pluck('tranche_effectif', 'siren');
            $comptes['dans_sirene'] = $tranches->count();

            foreach ($tranches as $tranche) {
                $bornes = TrancheEffectif::bornes($tranche);
                $cle = match (true) {
                    $bornes === null => 'sans_effectif',
                    $bornes[0] >= 250 => 'grandes',
                    $bornes[0] >= 10 => 'pme_10_249',
                    default => 'moins_de_10',
                };
                $comptes[$cle]++;
            }

            $comptes['dans_companies'] = Company::withTrashed()->whereIn('siren', $liste)->count();
            $comptes['en_procedure'] = BodaccAnnouncement::query()->where('is_collective_procedure', true)->whereIn('siren', $liste)
                ->distinct()->count('siren');
            $modifications = BodaccScan::query()->where('type_annonce', 'modification')->whereIn('siren', $liste)
                ->orderBy('date_publication')->get(['siren', 'date_publication'])->groupBy('siren');

            foreach ($sirens as $siren => $date) {
                $publiee = Carbon::parse($date);
                $dates = $modifications->get((string) $siren, collect())->map(fn (BodaccScan $annonce): Carbon => Carbon::parse($annonce->date_publication));
                $comptes['bodacc_proche'] += $dates->contains(fn (Carbon $jour): bool => $jour->betweenIncluded($publiee->copy()->subDays(30), $publiee->copy()->addDays(90))) ? 1 : 0;
                $suivante = $dates->first(fn (Carbon $jour): bool => $jour->gte($publiee) && $jour->lte($publiee->copy()->addDays(90)));

                if ($suivante !== null) {
                    $delais[] = (int) $publiee->diffInDays($suivante);
                }
            }
        }

        sort($delais);
        $mediane = $delais === [] ? '-' : (string) $delais[intdiv(count($delais), 2)];
        $this->ecrire(['RU2', $site, $rubrique, ...array_map(fn (string $cle, int $nombre): string => "{$cle}={$nombre}", array_keys($comptes), $comptes),
            "delai_median_bodacc={$mediane}", ...array_map(fn (string $cle, int $nombre): string => "{$cle}={$nombre}", array_keys($motifs), $motifs)]);
    }

    /**
     * Le premier SIREN valide écrit près de « RCS », « SIREN », « immatriculée » ou « numéro ».
     */
    private function siren(string $texte): ?string
    {
        preg_match_all('/(?:R\.?\s?C\.?\s?S\.?|SIREN|immatricul\w*|num[ée]ro)[^0-9]{0,40}(\d{3}\s?\d{3}\s?\d{3})(?!\d)|(\d{3}\s?\d{3}\s?\d{3})\s*R\.?\s?C\.?\s?S/iu', $texte, $trouves, PREG_SET_ORDER);

        foreach ($trouves as $trouve) {
            try {
                return Rattachement::valider(($trouve[1] ?? '') !== '' ? $trouve[1] : ($trouve[2] ?? ''));
            } catch (SirenInvalide) {
                continue;
            }
        }

        return null;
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

    /**
     * @param  list<string>  $colonnes
     */
    private function ecrire(array $colonnes): void
    {
        $this->lignes[] = $colonnes;
    }
}

exit((new EssaisSourcesAnnonces)->lancer());
