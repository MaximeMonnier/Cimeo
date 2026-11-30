<?php

/**
 * Essais du lot 6 (#471) : ce que les sources gratuites des données d'entreprise rendent pour
 * l'échantillon de `database/audit/echantillon-sources.sql`, et la lecture par Claude des comptes
 * déposés en PDF ; en lecture seule, rien ne s'écrit en base.
 *
 * Sources essayées, au plus 100 SIREN par population pris en tête de l'échantillon :
 *   annuaire — API Recherche d'entreprises, par la porte (`ChercherEntreprises`) ;
 *   bodacc   — annonces du SIREN, toutes familles, par la porte (service `bodacc`) ;
 *   ratios   — jeu « Ratios financiers BCE / INPI » de data.economie.gouv.fr, par `Http` ;
 *   inpi     — fiche du RNE (`GET /api/companies/{siren}`), `InpiConnector` ; la présence des
 *              comptes n'est pas réessayée (`database/audit/mesure-comptes-inpi.txt`) ;
 *   sirene   — tranche d'effectif de `sirene_entreprises`, lue dans la base de dev.
 * Les sources payantes ne sont pas essayées (aucun compte d'essai, décision du 2026-11-25) : la
 * sortie dit seulement le solde de jetons Pappers et les clés de `storage/app/audit/cles-essai.json`.
 *
 * Sortie (comptes seulement), colonnes séparées par des tabulations :
 *   ES1 à ES10 — une ligne par source et population : SIREN essayés ; trouvés ; avec un compte de
 *       résultat récent (exercice clos dans les 24 mois ; pour l'Annuaire, qui ne rend que l'année,
 *       année d'exercice au moins égale à celle du seuil) ; avec un bilan récent ; avec des
 *       actionnaires ; avec un dirigeant dont la date de naissance est donnée ; avec un effectif ;
 *       avec un signal de risque (BODACC : une annonce de procédure collective) ; en échec ; puis
 *       les comptes propres à la source, `nom=valeur`. `-` : la source ne rend pas cette donnée.
 *       BODACC, `depot_en_retard` : dernier dépôt de comptes clos depuis plus de 19 mois (dépôt dû
 *       dans les 7 mois après la clôture, un exercice dure 12 mois) ;
 *       `changements_dirigeant_36_mois_2_ou_plus` : au moins deux annonces de modification de
 *       l'administration, du gérant ou du représentant dans les 36 mois ; `cession_comme_cedant` :
 *       une annonce de vente dont le précédent propriétaire est le SIREN (le SIREN d'une annonce de
 *       vente est souvent l'acquéreur) ; `annonce_vente_ou_achat` : toute annonce de vente.
 *   PDF1 à PDF4 — au plus 25 cibles et 25 vendeurs pris en tête de `bilans-pdf-<base>.txt` (#470) :
 *       PDF téléchargés par l'API du RNE (`GET /api/bilans/{id}/download`) ; lus par Claude, avec
 *       texte ou scannés d'après sa réponse, contrôlée par le nombre de PDF sans police ; montants
 *       lus (CA, résultat net, total du bilan, capitaux propres) et justes à 1 % près, à exercice
 *       égal, contre DataInfogreffe
 *       (`financial_data`) et contre le jeu des ratios ; jetons et coût moyen par PDF.
 * Hors du dépôt, à côté de l'échantillon : `reponses/<source>/<siren>.json` (réponses brutes
 * réussies ou introuvables, relues par #472 ; une relance ne redemande que ce qui manque),
 * `pdf/<siren>-<bilan>.pdf` et `reponses/claude-pdf/<siren>-<bilan>.json`.
 *
 * Usage (environ 1 h 30, hors de 04:30 à 11:30 Paris, `scheduler` de dev arrêté), relancé tel quel
 * tant qu'une ligne `en_echec` n'est pas nulle :
 *   docker compose exec -T app php database/audit/essais-sources-entreprise.php storage/app/audit/echantillon-sources-prod.txt > database/audit/essais-sources-entreprise.txt
 * Sortie de code 1 : un essai arrêté (pannes de suite, accès refusé, budget atteint).
 */

declare(strict_types=1);

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\Bodacc\BodaccConnecteur;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Http\Integrations\Claude\ClaudeConnector;
use App\Http\Integrations\Inpi\InpiConnector;
use App\Http\Integrations\Inpi\Requests\GetCompanyRequest;
use App\Http\Integrations\Pappers\PappersConnector;
use App\Models\Company;
use App\Models\FinancialData;
use App\Models\SireneEntreprise;
use Illuminate\Support\Facades\Http;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;

require __DIR__.'/echantillon-sources.php';

/**
 * Comptes d'une source pour une population ; une colonne à null est une donnée que la source ne rend pas.
 */
final class ComptesSource
{
    public const COLONNES = ['compte_resultat_24_mois', 'bilan_24_mois', 'actionnaires', 'dirigeant_date', 'effectif', 'signal_risque'];

    public int $essayes = 0;

    public int $trouves = 0;

    public int $enEchec = 0;

    /** @var array<string, ?int> */
    public array $colonnes;

    /** @var array<string, int> */
    public array $autres = [];

    public function __construct()
    {
        $this->colonnes = array_fill_keys(self::COLONNES, null);
    }

    /**
     * @param  array<string, ?bool>  $donnees  colonnes de COLONNES et comptes propres à la source
     */
    public function ajouter(array $donnees): void
    {
        $this->trouves++;

        foreach ($donnees as $nom => $vrai) {
            if (array_key_exists($nom, $this->colonnes)) {
                $this->colonnes[$nom] = $vrai === null ? $this->colonnes[$nom] : ($this->colonnes[$nom] ?? 0) + ($vrai ? 1 : 0);
            } elseif ($vrai !== null) {
                $this->autres[$nom] = ($this->autres[$nom] ?? 0) + ($vrai ? 1 : 0);
            }
        }
    }

    /**
     * @return list<string>
     */
    public function ligne(): array
    {
        $autres = array_map(fn (string $nom, int $nombre): string => "{$nom}={$nombre}", array_keys($this->autres), $this->autres);

        return [(string) $this->essayes, (string) $this->trouves,
            ...array_map(fn (?int $nombre): string => $nombre === null ? '-' : (string) $nombre, array_values($this->colonnes)),
            (string) $this->enEchec, $autres === [] ? '-' : implode(' ', $autres)];
    }
}

final class EssaisSourcesEntreprise
{
    public const PAR_POPULATION = 100;

    public const PDF_PAR_POPULATION = 25;

    /** 300 ms, paquets de 45, pause de 600 s : rythme de l'INPI de #470 (`database/audit/mesure-comptes-inpi.php`). */
    public const INPI = [300, 45, 600];

    /** 7 appels par seconde publiés ; la porte borne déjà à 240 par minute. */
    public const ANNUAIRE = [250, PHP_INT_MAX, 0];

    /** Aucun débit publié pour l'API opendatasoft du BODACC ni pour data.economie.gouv.fr : 1000 ms par défaut. */
    public const PAR_DEFAUT = [1000, PHP_INT_MAX, 0];

    public const MODELE = 'claude-sonnet-5-5';

    /** Dollars par million de jetons, entrée et sortie, https://platform.claude.com/docs/en/about-claude/pricing (lu le 2026-11-25). */
    public const PRIX_ENTREE = 2.0;

    public const PRIX_SORTIE = 10.0;

    public const BUDGET_USD = 20.0;

    public const RATIOS = 'https://data.economie.gouv.fr/api/explore/v2.1/catalog/datasets/ratios_inpi_bce/records';

    /** @var list<string> */
    public array $notes = [];

    private bool $arrete = false;

    private bool $inpiArrete = false;

    private readonly string $seuil24;

    private readonly string $seuilRetard;

    private readonly string $seuil36;

    private float $coutUsd = 0.0;

    public function __construct(
        private readonly Porte $porte,
        private readonly InpiConnector $inpi,
        private readonly string $dossier,
    ) {
        $this->seuil24 = now()->subMonths(24)->toDateString();
        $this->seuilRetard = now()->subMonths(19)->toDateString();
        $this->seuil36 = now()->subMonths(36)->toDateString();
    }

    public function arrete(): bool
    {
        return $this->arrete;
    }

    /**
     * L'INPI a refusé l'accès : ses appels s'arrêtent, les autres sources continuent.
     */
    public function inpiArrete(): bool
    {
        return $this->inpiArrete;
    }

    public function seuil24(): string
    {
        return $this->seuil24;
    }

    public function arreter(string $motif): void
    {
        $this->arrete = true;
        $this->notes[] = "# ESSAI ARRÊTÉ : {$motif} ; comptes partiels";
    }

    public function chemin(string $source, string $nom): string
    {
        $dossier = "{$this->dossier}/reponses/{$source}";

        if (! is_dir($dossier) && ! mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            throw new RuntimeException("Dossier impossible à créer : {$dossier}");
        }

        return "{$dossier}/{$nom}.json";
    }

    /**
     * Demande un SIREN à une source et garde sa réponse ; rend true sur une panne, null pour arrêter.
     */
    public function collecter(string $source, string $siren): ?bool
    {
        try {
            $reponse = match ($source) {
                'annuaire' => ['statut' => 200, 'corps' => ['results' => ChercherEntreprises::resultats($this->porte, $siren, 1)]],
                'bodacc' => $this->bodacc($siren),
                'ratios' => $this->ratios($siren),
                'inpi' => $this->inpiEntreprise($siren),
            };
        } catch (EchecAppelExterne $e) {
            fwrite(STDERR, "{$source} {$siren} : échec, {$e->getMessage()}\n");

            return $e->estUnePanne();
        }

        if ($reponse === null) {
            return $source === 'inpi' && $this->inpiArrete ? null : true;
        }

        file_put_contents($this->chemin($source, $siren), json_encode($reponse, JSON_THROW_ON_ERROR));

        return false;
    }

    /**
     * @return ?array<string, ?bool> null si la source ne connaît pas le SIREN
     */
    public function classer(string $source, string $siren, array $corps): ?array
    {
        return match ($source) {
            'annuaire' => $this->classerAnnuaire($siren, $corps),
            'bodacc' => $this->classerBodacc($siren, $corps),
            'ratios' => $this->classerRatios($corps),
            'inpi' => ['dirigeant_date' => $this->porteCle($corps, 'dateDeNaissance'), 'capital' => $this->porteCle($corps, 'montantCapital')],
        };
    }

    /**
     * @return ?array<string, ?bool> null si le SIREN manque à `sirene_entreprises`
     */
    public function classerSirene(?SireneEntreprise $ligne): ?array
    {
        if ($ligne === null) {
            return null;
        }

        $tranche = $ligne->tranche_effectif;

        return ['effectif' => $tranche !== null && $tranche !== 'NN', 'annee_effectif_2024_ou_apres' => (int) $ligne->annee_effectif >= 2024];
    }

    /**
     * Télécharge le PDF d'un bilan ; rend true sur une panne, null pour arrêter.
     */
    public function telechargerPdf(string $chemin, string $bilan): ?bool
    {
        $requete = new class($bilan) extends Request
        {
            protected Method $method = Method::GET;

            public function __construct(private readonly string $bilan) {}

            public function resolveEndpoint(): string
            {
                return "/api/bilans/{$this->bilan}/download";
            }

            /**
             * @return array<string, int>
             */
            protected function defaultConfig(): array
            {
                return ['timeout' => 120];
            }
        };

        $reponse = $this->envoyerInpi($requete);

        if ($reponse === null || ! $reponse->successful() || ! str_starts_with($reponse->body(), '%PDF')) {
            fwrite(STDERR, "PDF {$bilan} : échec, HTTP ".($reponse?->status() ?? 'aucune réponse')."\n");

            return $this->inpiArrete ? null : $reponse === null || (new EchecAppelExterne('inpi', $reponse->status(), 'PDF'))->estUnePanne();
        }

        file_put_contents($chemin, $reponse->body());

        return false;
    }

    /**
     * Fait lire un PDF par Claude et garde la réponse ; rend true sur une panne, null pour arrêter.
     */
    public function lirePdf(string $pdf, string $chemin): ?bool
    {
        if ($this->coutUsd >= self::BUDGET_USD) {
            $this->arreter(sprintf('budget de lecture atteint (%.2f $)', $this->coutUsd));

            return null;
        }

        try {
            $reponse = (new ClaudeConnector)->send(new LireComptesPdf(base64_encode((string) file_get_contents($pdf))));
        } catch (Throwable $e) {
            fwrite(STDERR, "Claude {$pdf} : aucune réponse (".$e::class.")\n");

            return true;
        }

        if (! $reponse->successful()) {
            $statut = $reponse->status();
            fwrite(STDERR, "Claude {$pdf} : échec, HTTP {$statut} ".mb_substr($reponse->body(), 0, 200)."\n");

            // Compte refusé (clé en 401 ou 403, crédit épuisé en 400) : chaque PDF suivant aurait le
            // même refus. Tout autre 4xx ne vise que ce document.
            $message = (string) $reponse->json('error.message');

            if (in_array($statut, [401, 403], true) || ($statut === 400 && str_contains(strtolower($message), 'credit'))) {
                $this->arreter("Claude : HTTP {$statut}, ".mb_substr($message, 0, 80));

                return null;
            }

            return (new EchecAppelExterne('claude', $statut, 'PDF'))->estUnePanne();
        }

        $corps = $reponse->json();
        $this->coutUsd += $this->cout(is_array($corps) ? $corps : []);
        file_put_contents($chemin, json_encode($corps, JSON_THROW_ON_ERROR));

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $corps
     */
    public function cout(array $corps): float
    {
        return ((int) ($corps['usage']['input_tokens'] ?? 0) * self::PRIX_ENTREE
            + (int) ($corps['usage']['output_tokens'] ?? 0) * self::PRIX_SORTIE) / 1_000_000;
    }

    /**
     * Montants de référence, à exercice égal : DataInfogreffe dans `financial_data`, et le jeu des
     * ratios (comptes sociaux seulement) ; null pour DataInfogreffe si l'entreprise manque à la dev.
     * `$entreprise` porte ses lignes DataInfogreffe, chargées avant la boucle.
     *
     * @return array{datainfogreffe: ?array{ca: ?int, resultat: ?int}, ratios: ?array{ca: ?int, resultat: ?int}}
     */
    public function references(?Company $entreprise, string $siren, string $cloture): array
    {
        $datainfogreffe = null;

        if ($entreprise !== null) {
            $ligne = $entreprise->financialData->first(fn (FinancialData $f): bool => $f->fiscal_year_end?->toDateString() === $cloture);
            $datainfogreffe = ['ca' => $ligne?->revenue, 'resultat' => $ligne?->profit];
        }

        $ratios = null;
        $gardee = is_file($this->chemin('ratios', $siren)) ? json_decode((string) file_get_contents($this->chemin('ratios', $siren)), true, flags: JSON_THROW_ON_ERROR) : null;

        foreach ($gardee['corps']['results'] ?? [] as $ligne) {
            if (($ligne['date_cloture_exercice'] ?? null) === $cloture && in_array($ligne['type_bilan'] ?? null, ['C', 'S'], true)) {
                $ratios = ['ca' => $this->entier($ligne['chiffre_d_affaires'] ?? null), 'resultat' => $this->entier($ligne['resultat_net'] ?? null)];
            }
        }

        return ['datainfogreffe' => $datainfogreffe, 'ratios' => $ratios];
    }

    public function entier(mixed $valeur): ?int
    {
        return is_int($valeur) || is_float($valeur) ? (int) round($valeur) : null;
    }

    public function jetonsPappers(): string
    {
        $requete = new class extends Request
        {
            protected Method $method = Method::GET;

            public function resolveEndpoint(): string
            {
                return '/suivi-jetons';
            }
        };

        try {
            $reponse = (new PappersConnector)->send($requete);
        } catch (Throwable $e) {
            return 'aucune réponse ('.$e::class.')';
        }

        if (! $reponse->successful()) {
            return "HTTP {$reponse->status()}";
        }

        $solde = $reponse->json();

        return sprintf('jetons d\'abonnement restants %d, jetons à l\'unité %d',
            (int) ($solde['jetons_abonnement'] ?? 0) - (int) ($solde['jetons_abonnement_utilises'] ?? 0),
            (int) ($solde['jetons_pay_as_you_go_restants'] ?? 0));
    }

    /**
     * @return array{statut: int, corps: array<array-key, mixed>}
     */
    private function bodacc(string $siren): array
    {
        $requete = new class($siren) extends Request
        {
            protected Method $method = Method::GET;

            public function __construct(private readonly string $siren) {}

            public function resolveEndpoint(): string
            {
                return '/records/1.0/search/';
            }

            /**
             * @return array<string, int|string>
             */
            protected function defaultQuery(): array
            {
                // Les 100 plus récentes, et le nombre d'annonces de chaque famille sur toute la période.
                return ['dataset' => 'annonces-commerciales', 'q' => "registre:{$this->siren}", 'rows' => 100,
                    'sort' => 'dateparution', 'facet' => 'familleavis'];
            }
        };

        $reponse = $this->porte->envoyer('bodacc', new BodaccConnecteur, $requete, ['nhits'], []);

        return ['statut' => $reponse->statut, 'corps' => $reponse->corps];
    }

    /**
     * @return ?array{statut: int, corps: array<array-key, mixed>} null sur un échec
     */
    private function ratios(string $siren): ?array
    {
        try {
            $reponse = Http::timeout(30)->acceptJson()->get(self::RATIOS, [
                'where' => "siren=\"{$siren}\"", 'limit' => 100, 'order_by' => 'date_cloture_exercice desc',
            ]);
        } catch (Throwable $e) {
            fwrite(STDERR, "ratios {$siren} : aucune réponse (".$e::class.")\n");

            return null;
        }

        if (! $reponse->successful() || ! is_array($reponse->json('results'))) {
            fwrite(STDERR, "ratios {$siren} : échec, HTTP {$reponse->status()}\n");

            return null;
        }

        return ['statut' => $reponse->status(), 'corps' => $reponse->json()];
    }

    /**
     * @return ?array{statut: int, corps: mixed} null sur un échec
     */
    private function inpiEntreprise(string $siren): ?array
    {
        $reponse = $this->envoyerInpi(new GetCompanyRequest($siren));

        if ($reponse === null || ($reponse->status() !== 404 && ! $reponse->successful())) {
            fwrite(STDERR, "inpi {$siren} : échec, HTTP ".($reponse?->status() ?? 'aucune réponse')."\n");

            return null;
        }

        try {
            return ['statut' => $reponse->status(), 'corps' => $reponse->status() === 404 ? null : $reponse->json()];
        } catch (JsonException) {
            fwrite(STDERR, "inpi {$siren} : échec, réponse qui n'est pas du JSON\n");

            return null;
        }
    }

    /**
     * Jeton expiré : une reconnexion ; refusé encore juste après, l'accès lui-même est refusé et
     * l'essai s'arrête, au lieu de se reconnecter à chaque appel, que Cloudflare bloque (429).
     */
    private function envoyerInpi(Request $requete): ?Response
    {
        try {
            $reponse = $this->inpi->send($requete);

            if ($reponse->status() === 401) {
                $this->inpi->invalidateToken();
                $reponse = $this->inpi->send($requete);

                if ($reponse->status() === 401) {
                    $this->inpiArrete = true;
                    $this->arreter('INPI : accès refusé (HTTP 401) juste après une reconnexion');
                }
            }

            return $reponse;
        } catch (Throwable $e) {
            fwrite(STDERR, 'inpi : aucune réponse ('.$e::class.' : '.mb_substr($e->getMessage(), 0, 200).")\n");

            return null;
        }
    }

    /**
     * @param  array<array-key, mixed>  $corps
     * @return ?array<string, ?bool>
     */
    private function classerAnnuaire(string $siren, array $corps): ?array
    {
        $entreprise = array_values(array_filter($corps['results'] ?? [], fn (mixed $r): bool => is_array($r) && ($r['siren'] ?? null) === $siren))[0] ?? null;

        if ($entreprise === null) {
            return null;
        }

        $anneeSeuil = (int) substr($this->seuil24, 0, 4);
        $finances = array_filter(is_array($entreprise['finances'] ?? null) ? $entreprise['finances'] : [],
            fn (mixed $annee, int|string $cle): bool => (int) $cle >= $anneeSeuil && is_array($annee) && (($annee['ca'] ?? null) !== null || ($annee['resultat_net'] ?? null) !== null),
            ARRAY_FILTER_USE_BOTH);
        $dirigeants = array_filter(is_array($entreprise['dirigeants'] ?? null) ? $entreprise['dirigeants'] : [],
            fn (mixed $d): bool => is_array($d) && ($d['type_dirigeant'] ?? null) === 'personne physique' && filled($d['date_de_naissance'] ?? null));
        $tranche = $entreprise['tranche_effectif_salarie'] ?? null;

        return ['compte_resultat_24_mois' => $finances !== [], 'dirigeant_date' => $dirigeants !== [],
            'effectif' => $tranche !== null && $tranche !== 'NN'];
    }

    /**
     * @param  array<array-key, mixed>  $corps
     * @return ?array<string, ?bool>
     */
    private function classerBodacc(string $siren, array $corps): ?array
    {
        if ((int) ($corps['nhits'] ?? 0) === 0) {
            return null;
        }

        $familles = [];

        foreach ($corps['facet_groups'] ?? [] as $groupe) {
            foreach (($groupe['name'] ?? null) === 'familleavis' ? $groupe['facets'] ?? [] : [] as $facette) {
                $familles[(string) ($facette['name'] ?? '')] = (int) ($facette['count'] ?? 0);
            }
        }

        $champsDesAnnonces = array_map(fn (mixed $r): ?array => is_array($r) ? $r['fields'] ?? null : null, $corps['records'] ?? []);
        $depots = array_values(array_filter($champsDesAnnonces, fn (?array $champs): bool => ($champs['familleavis'] ?? null) === 'dpc'));
        $clotures = array_filter(array_map(function (array $champs): ?string {
            $depot = is_string($champs['depot'] ?? null) ? json_decode($champs['depot'], true) : null;

            return is_array($depot) && is_string($depot['dateCloture'] ?? null) ? $depot['dateCloture'] : null;
        }, $depots));

        // Changement de dirigeant : annonce de modification qui touche l'administration, le gérant ou
        // le représentant, parmi les 100 plus récentes, dans les 36 mois.
        $changements = array_filter($champsDesAnnonces, function (?array $champs): bool {
            $modification = is_string($champs['modificationsgenerales'] ?? null) ? json_decode($champs['modificationsgenerales'], true) : null;

            return ($champs['familleavis'] ?? null) === 'modification' && ($champs['dateparution'] ?? '') >= $this->seuil36
                && preg_match('/administration|g[ée]ran|repr[ée]sentant|dirigeant|pr[ée]sident/iu', (string) ($modification['descriptif'] ?? '')) === 1;
        });

        return [
            'signal_risque' => ($familles['collective'] ?? 0) > 0,
            'changements_dirigeant_36_mois_2_ou_plus' => count($changements) >= 2,
            'depot_comptes_24_mois' => array_filter($depots, fn (array $champs): bool => ($champs['dateparution'] ?? '') >= $this->seuil24) !== [],
            'depot_en_retard' => $clotures === [] ? null : max($clotures) < $this->seuilRetard,
            // Le SIREN d'une annonce de vente est souvent celui de l'acquéreur : seule compte celle
            // dont le précédent propriétaire porte le SIREN, parmi les 100 plus récentes (plancher).
            'cession_comme_cedant' => array_filter($champsDesAnnonces, fn (?array $champs): bool => ($champs['familleavis'] ?? null) === 'vente'
                && str_contains(preg_replace('/(?<=\d) (?=\d)/', '', (string) ($champs['listeprecedentproprietaire'] ?? '')) ?? '', $siren)) !== [],
            'annonce_vente_ou_achat' => ($familles['vente'] ?? 0) > 0,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $corps
     * @return ?array<string, ?bool>
     */
    private function classerRatios(array $corps): ?array
    {
        $lignes = array_values(array_filter($corps['results'] ?? [], is_array(...)));

        if ($lignes === []) {
            return null;
        }

        return [
            'compte_resultat_24_mois' => array_filter($lignes, fn (array $l): bool => ($l['date_cloture_exercice'] ?? '') >= $this->seuil24
                && (($l['chiffre_d_affaires'] ?? null) !== null || ($l['resultat_net'] ?? null) !== null)) !== [],
            'dernier_non_public' => ($lignes[0]['confidentiality'] ?? 'Public') !== 'Public',
            'ebe_24_mois' => array_filter($lignes, fn (array $l): bool => ($l['date_cloture_exercice'] ?? '') >= $this->seuil24 && ($l['ebe'] ?? null) !== null) !== [],
        ];
    }

    private function porteCle(mixed $valeur, string $cle): bool
    {
        if (! is_array($valeur)) {
            return false;
        }

        if (filled($valeur[$cle] ?? null)) {
            return true;
        }

        foreach ($valeur as $enfant) {
            if ($this->porteCle($enfant, $cle)) {
                return true;
            }
        }

        return false;
    }
}

/**
 * `POST /v1/messages` : le PDF joint en document base64, les montants rendus par un outil.
 */
final class LireComptesPdf extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(private readonly string $pdfBase64) {}

    public function resolveEndpoint(): string
    {
        return '/v1/messages';
    }

    /**
     * @return array<string, int>
     */
    protected function defaultConfig(): array
    {
        return ['timeout' => 180];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        $montant = ['type' => ['number', 'null'], 'description' => 'En euros, null si absent ou illisible'];

        return [
            'model' => EssaisSourcesEntreprise::MODELE,
            'max_tokens' => 1024,
            'tools' => [[
                'name' => 'enregistrer_comptes',
                'description' => 'Enregistre les montants de l\'exercice le plus récent des comptes annuels.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'scanne' => ['type' => 'boolean', 'description' => 'true si les pages sont des images numérisées sans texte'],
                    'date_cloture' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-JJ'],
                    'chiffre_affaires' => $montant, 'resultat_net' => $montant, 'total_bilan' => $montant, 'capitaux_propres' => $montant,
                ], 'required' => ['scanne', 'date_cloture', 'chiffre_affaires', 'resultat_net', 'total_bilan', 'capitaux_propres']],
            ]],
            // `tool` et `any` sont refusés par ce modèle (HTTP 400, essai du 2026-11-25) : le texte demande l'outil.
            'tool_choice' => ['type' => 'auto'],
            'messages' => [['role' => 'user', 'content' => [
                ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $this->pdfBase64]],
                ['type' => 'text', 'text' => 'Ce document contient les comptes annuels déposés d\'une entreprise française. Relève, '
                    .'pour l\'exercice le plus récent (colonne N), le chiffre d\'affaires net, le résultat net (bénéfice ou perte, '
                    .'négatif si perte), le total du bilan et les capitaux propres, en euros, et rends-les par l\'outil enregistrer_comptes. '
                    .'N\'invente rien : null pour un montant absent.'],
            ]]],
        ];
    }
}

$cheminEchantillon = $argv[1] ?? '';
$echantillon = EchantillonSources::lire($cheminEchantillon);
$dossier = dirname($cheminEchantillon);
$base = basename($cheminEchantillon, '.txt');
$essais = new EssaisSourcesEntreprise(app(Porte::class), new InpiConnector, $dossier);
$debutUtc = now()->toDateTimeString();

// Les PAR_POPULATION premiers SIREN de chaque population, dans l'ordre de l'échantillon.
$retenus = [];
$parPopulation = [];

foreach ($echantillon->lignes() as [$population, $siren]) {
    $parPopulation[$population] = ($parPopulation[$population] ?? 0) + 1;

    if ($parPopulation[$population] <= EssaisSourcesEntreprise::PAR_POPULATION) {
        $retenus["{$population}\t{$siren}"] = true;
    }
}

$hors = fn (string $population, string $siren): bool => ! isset($retenus["{$population}\t{$siren}"]);

// L'INPI d'abord : les autres sources séparent sa collecte du téléchargement des PDF.
$rythmes = ['inpi' => EssaisSourcesEntreprise::INPI, 'annuaire' => EssaisSourcesEntreprise::ANNUAIRE,
    'bodacc' => EssaisSourcesEntreprise::PAR_DEFAUT, 'ratios' => EssaisSourcesEntreprise::PAR_DEFAUT];

foreach ($rythmes as $source => [$espacement, $paquet, $pause]) {
    fwrite(STDERR, "Source {$source}\n");
    $complet = $echantillon
        ->sauf(fn (string $population, string $siren): bool => $hors($population, $siren) || is_file($essais->chemin($source, $siren)))
        ->parcourir($espacement, $paquet, $pause, fn (string $population, string $siren): ?bool => $essais->collecter($source, $siren));

    if (! $complet) {
        $essais->arreter("{$source} : ".EchantillonSources::PANNES_DE_SUITE_MAX.' pannes de suite');
    }
}

$sirene = SireneEntreprise::query()->whereIn('siren', array_map(fn (string $cle): string => explode("\t", $cle)[1], array_keys($retenus)))
    ->get(['siren', 'tranche_effectif', 'annee_effectif'])->keyBy('siren');

$sorties = [];

foreach ([...array_keys($rythmes), 'sirene'] as $source) {
    foreach (['cible', 'vendeur'] as $population) {
        $sorties[$source][$population] = new ComptesSource;
    }
}

foreach ($echantillon->lignes() as [$population, $siren]) {
    if ($hors($population, $siren)) {
        continue;
    }

    foreach ($sorties as $source => $comptes) {
        $compte = $comptes[$population];
        $compte->essayes++;

        if ($source === 'sirene') {
            $donnees = $essais->classerSirene($sirene->get($siren));
        } elseif (is_file($essais->chemin($source, $siren))) {
            $gardee = json_decode((string) file_get_contents($essais->chemin($source, $siren)), true, flags: JSON_THROW_ON_ERROR);
            $donnees = ($gardee['statut'] ?? null) === 404 || ! is_array($gardee['corps'] ?? null) ? null : $essais->classer($source, $siren, $gardee['corps']);
        } else {
            $compte->enEchec++;

            continue;
        }

        if ($donnees !== null) {
            $compte->ajouter($donnees);
        }
    }
}

// Comptes en PDF : les PDF_PAR_POPULATION premiers bilans de chaque population (#470).
$cheminBilans = "{$dossier}/".str_replace('echantillon-sources', 'bilans-pdf', $base).'.txt';
$bilans = [];
$parPopulation = [];

foreach (is_file($cheminBilans) ? file($cheminBilans, FILE_IGNORE_NEW_LINES) ?: [] : [] as $ligne) {
    [$population, $siren, $bilan, $cloture] = array_pad(explode("\t", $ligne), 4, '');
    $parPopulation[$population] = ($parPopulation[$population] ?? 0) + 1;

    if ($parPopulation[$population] <= EssaisSourcesEntreprise::PDF_PAR_POPULATION && ! isset($bilans["{$population}\t{$siren}"])) {
        $bilans["{$population}\t{$siren}"] = ['siren' => $siren, 'bilan' => $bilan, 'cloture' => $cloture];
    }
}

if ($bilans === []) {
    $essais->arreter("aucun bilan lu dans {$cheminBilans}");
}

$dossierPdf = "{$dossier}/pdf";

if (! is_dir($dossierPdf) && ! mkdir($dossierPdf, 0775) && ! is_dir($dossierPdf)) {
    throw new RuntimeException("Dossier impossible à créer : {$dossierPdf}");
}

$pdf = fn (array $b): string => "{$dossierPdf}/{$b['siren']}-{$b['bilan']}.pdf";
$lecture = fn (array $b): string => $essais->chemin('claude-pdf', "{$b['siren']}-{$b['bilan']}");
$horsPdf = fn (string $population, string $siren): bool => ! isset($bilans["{$population}\t{$siren}"]);

$etapesPdf = [
    'téléchargement' => [EssaisSourcesEntreprise::INPI, fn (array $b): bool => is_file($pdf($b)),
        fn (array $b): ?bool => $essais->telechargerPdf($pdf($b), $b['bilan'])],
    'lecture' => [EssaisSourcesEntreprise::PAR_DEFAUT, fn (array $b): bool => ! is_file($pdf($b)) || is_file($lecture($b)),
        fn (array $b): ?bool => $essais->lirePdf($pdf($b), $lecture($b))],
    'ratios' => [EssaisSourcesEntreprise::PAR_DEFAUT, fn (array $b): bool => is_file($essais->chemin('ratios', $b['siren'])),
        fn (array $b): ?bool => $essais->collecter('ratios', $b['siren'])],
];

foreach ($etapesPdf as $etape => [[$espacement, $paquet, $pause], $fait, $faire]) {
    // L'INPI a refusé l'accès : seuls les PDF déjà téléchargés se lisent.
    if ($etape === 'téléchargement' && $essais->inpiArrete()) {
        continue;
    }

    fwrite(STDERR, "PDF : {$etape}\n");
    $complet = $echantillon
        ->sauf(fn (string $population, string $siren): bool => $horsPdf($population, $siren) || $fait($bilans["{$population}\t{$siren}"]))
        ->parcourir($espacement, $paquet, $pause, fn (string $population, string $siren): ?bool => $faire($bilans["{$population}\t{$siren}"]));

    if (! $complet) {
        $essais->arreter("PDF, {$etape} : ".EchantillonSources::PANNES_DE_SUITE_MAX.' pannes de suite');
    }
}

$pdfComptes = array_fill_keys(['essayes', 'telecharges', 'en_echec', 'sans_police', 'lus', 'avec_texte', 'scannes', 'non_lus', 'montants_lus',
    'comparables_datainfogreffe', 'justes_datainfogreffe', 'comparables_ratios', 'justes_ratios', 'absents_dev'], 0);
$jetons = ['entree' => 0, 'sortie' => 0];
$coutTotal = 0.0;
$juste = fn (int $lu, int $reference): bool => abs($lu - $reference) <= abs($reference) / 100;

$entreprises = Company::query()->whereIn('siren', array_column($bilans, 'siren'))
    ->with(['financialData' => fn ($requete) => $requete->where('source', 'datainfogreffe')])
    ->get(['id', 'siren'])->keyBy('siren');

foreach ($bilans as $b) {
    $pdfComptes['essayes']++;

    if (! is_file($pdf($b))) {
        $pdfComptes['en_echec']++;

        continue;
    }

    $pdfComptes['telecharges']++;
    // Contrôle de la réponse de Claude : un PDF sans aucune police n'a pas de couche texte (un objet
    // compressé peut cacher la sienne : le compte est un plancher).
    $pdfComptes['sans_police'] += str_contains((string) file_get_contents($pdf($b)), '/Font') ? 0 : 1;
    $corps = is_file($lecture($b)) ? json_decode((string) file_get_contents($lecture($b)), true, flags: JSON_THROW_ON_ERROR) : null;
    $outil = array_values(array_filter($corps['content'] ?? [], fn (mixed $bloc): bool => is_array($bloc) && ($bloc['type'] ?? null) === 'tool_use'))[0]['input'] ?? null;

    if (! is_array($outil)) {
        $pdfComptes['non_lus']++;

        continue;
    }

    $pdfComptes['lus']++;
    $pdfComptes[($outil['scanne'] ?? false) === true ? 'scannes' : 'avec_texte']++;
    $jetons['entree'] += (int) ($corps['usage']['input_tokens'] ?? 0);
    $jetons['sortie'] += (int) ($corps['usage']['output_tokens'] ?? 0);
    $coutTotal += $essais->cout($corps);

    $lus = ['ca' => $essais->entier($outil['chiffre_affaires'] ?? null), 'resultat' => $essais->entier($outil['resultat_net'] ?? null)];
    $pdfComptes['montants_lus'] += count(array_filter([$lus['ca'], $lus['resultat'],
        $essais->entier($outil['total_bilan'] ?? null), $essais->entier($outil['capitaux_propres'] ?? null)], fn (?int $m): bool => $m !== null));

    $references = $essais->references($entreprises->get($b['siren']), $b['siren'], $b['cloture']);
    $pdfComptes['absents_dev'] += $references['datainfogreffe'] === null ? 1 : 0;

    foreach (['datainfogreffe', 'ratios'] as $reference) {
        foreach (['ca', 'resultat'] as $montant) {
            $attendu = $references[$reference][$montant] ?? null;

            if ($attendu !== null && $lus[$montant] !== null) {
                $pdfComptes["comparables_{$reference}"]++;
                $pdfComptes["justes_{$reference}"] += $juste($lus[$montant], $attendu) ? 1 : 0;
            }
        }
    }
}

$cles = array_keys(EchantillonSources::clesEssai());
$lignes = [
    "# Essais du lot 6 (#471) : database/audit/essais-sources-entreprise.php {$cheminEchantillon}",
    "# dernière passe, début (UTC) : {$debutUtc} ; fin (UTC) : ".now()->toDateTimeString(),
    '# au plus '.EssaisSourcesEntreprise::PAR_POPULATION.' SIREN par population, en tête de l\'échantillon ; exercices clos depuis le '.$essais->seuil24().' (24 mois)',
    '# Pappers : '.$essais->jetonsPappers().' ; non essayé',
    '# clés d\'essai de storage/app/audit/cles-essai.json : '.($cles === [] ? 'aucune' : implode(', ', $cles)).' ; sources payantes non essayées',
    ...$essais->notes,
    implode("\t", ['mesure', 'source', 'population', 'essayes', 'trouves', ...ComptesSource::COLONNES, 'en_echec', 'autres']),
];
$rang = 0;

foreach ($sorties as $source => $comptes) {
    foreach ($comptes as $population => $compte) {
        $lignes[] = implode("\t", ['ES'.++$rang, $source, $population, ...$compte->ligne()]);
    }
}

$lus = max(1, $pdfComptes['lus']);
$lignes[] = implode("\t", ['mesure', 'valeurs']);
$lignes[] = "PDF1\tessayes={$pdfComptes['essayes']} telecharges={$pdfComptes['telecharges']} en_echec={$pdfComptes['en_echec']}";
$lignes[] = "PDF2\tlus={$pdfComptes['lus']} avec_texte={$pdfComptes['avec_texte']} scannes={$pdfComptes['scannes']} non_lus={$pdfComptes['non_lus']} telecharges_sans_police={$pdfComptes['sans_police']}";
$lignes[] = "PDF3\tmontants_lus={$pdfComptes['montants_lus']}/".(4 * $pdfComptes['lus'])
    ." comparables_datainfogreffe={$pdfComptes['comparables_datainfogreffe']} justes_datainfogreffe={$pdfComptes['justes_datainfogreffe']}"
    ." comparables_ratios={$pdfComptes['comparables_ratios']} justes_ratios={$pdfComptes['justes_ratios']} absents_dev={$pdfComptes['absents_dev']}";
$lignes[] = sprintf("PDF4\tmodele=%s jetons_entree_moyens=%d jetons_sortie_moyens=%d cout_moyen_usd=%.4f cout_total_usd=%.2f",
    EssaisSourcesEntreprise::MODELE, intdiv($jetons['entree'], $lus), intdiv($jetons['sortie'], $lus), $coutTotal / $lus, $coutTotal);

fwrite(STDOUT, implode("\n", $lignes)."\n");

exit($essais->arrete() ? 1 : 0);
