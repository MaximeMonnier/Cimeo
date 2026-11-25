<?php

/**
 * Mesure INPI du lot 6 (#470) : sur l'échantillon de `database/audit/echantillon-sources.sql`, la
 * part des entreprises dont l'INPI publie des comptes récents, la part confidentielle et la part sans
 * dépôt ; en lecture seule, rien ne s'écrit en base.
 *
 * Par SIREN, un appel `GET /api/companies/{siren}/attachments` (`CheckBilansRequest`) ; sa réponse
 * porte `bilans` (comptes déposés, en PDF) et `bilansSaisis` (comptes saisis), absents quand ils sont
 * vides. Aucun code du dépôt ne lit la date de clôture ni la confidentialité d'un bilan : leurs noms
 * se relèvent sur le premier bilan lu, PDF ou saisi, et s'écrivent en tête de la sortie ; un bilan sans l'un d'eux
 * arrête la mesure. Un bilan marqué `deleted` est écarté. Un bilan est « saisi » si `bilansSaisis`
 * porte la même date de clôture ; sinon il n'existe qu'en PDF.
 *
 * Sortie (comptes seulement), une ligne par mesure, colonnes séparées par des tabulations :
 *   MI1 (cibles), MI2 (vendeurs) — SIREN lus ; introuvables (404) ; en échec ; avec au moins un
 *       bilan clos dans les 24 mois avant la mesure ; dans les 36 mois ; parmi ces derniers, dont
 *       tous les bilans des 36 mois sont publics ; dont au moins un n'est pas public (confidentiel ou
 *       partiellement) ; dont tous n'existent qu'en PDF ; sans aucun bilan PDF dans les 36 mois ;
 *       parmi ces derniers, dont des comptes saisis (`bilansSaisis`) sont clos dans les 36 mois.
 *   MI3 — une ligne par valeur brute du champ de confidentialité (tous les bilans lus), avec son
 *       compte ; `(absent)` pour un bilan sans valeur.
 *   MI4 — une ligne par nom de champ d'un élément de `bilans` et de `bilansSaisis`, et par clé de
 *       la réponse, avec le nombre d'éléments (de réponses) qui le portent.
 * Hors du dépôt, à côté de l'échantillon (`<base>` : son suffixe, `prod` pour
 * `echantillon-sources-prod.txt`) :
 *   `reponses-inpi-<base>/<siren>.json` — chaque réponse 200 ou 404, gardée telle quelle : une
 *       relance ne redemande que les SIREN sans réponse gardée (l'INPI refuse l'accès, en 401, après
 *       quelques centaines d'appels, puis le rend) ; ces réponses servent aussi à #471 ;
 *   `bilans-pdf-<base>.txt`, pour #471 — une ligne
 *       `<population>\t<siren>\t<identifiant du bilan>\t<date de clôture>` par entreprise qui a un
 *       bilan dans les 36 mois (le plus récent), public ou non.
 *
 * Usage (environ 3 h pour 800 SIREN, hors de 04:30 à 11:30 Paris, `scheduler` de dev arrêté), relancé
 * tel quel jusqu'à ce que `en_echec` soit nul :
 *   docker compose exec -T app php database/audit/mesure-comptes-inpi.php storage/app/audit/echantillon-sources-prod.txt > database/audit/mesure-comptes-inpi.txt
 * Sortie de code 1 : collecte arrêtée (pannes de suite, accès refusé, champ absent) ; les comptes
 * portent sur les réponses gardées, les autres comptent `en_echec`.
 */

declare(strict_types=1);

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Http\Integrations\Inpi\InpiConnector;
use App\Http\Integrations\Inpi\Requests\CheckBilansRequest;
use Saloon\Http\Response;

require __DIR__.'/echantillon-sources.php';

final class MesureComptesInpi
{
    /** 300 ms conseillées entre deux appels (`InpiConnector`). */
    public const ESPACEMENT_MS = 300;

    /**
     * Seuil de coupure de l'INPI, 45 SIREN par session :
     * `git grep -n -A6 'coupure nette' -- app/Console/Commands/EnrichBodaccInpiCommand.php`
     * (un appel par SIREN ici, deux là-bas).
     */
    public const PAQUET = 45;

    public const PAUSE_S = 600;

    private const COLONNES = ['lus', 'introuvables', 'en_echec', 'avec_bilan_24_mois', 'avec_bilan_36_mois',
        'dont_tous_publics', 'dont_un_non_public', 'dont_tous_pdf_seul', 'sans_bilan_36_mois', 'dont_saisi_sans_pdf'];

    /** @var array<string, array<string, int>> */
    private array $comptes = [];

    /** @var array<string, int> */
    private array $confidentialites = [];

    /** @var array<string, int> */
    private array $champs = [];

    /** @var list<string> */
    private array $bilansPdf = [];

    private ?string $champDate = null;

    private ?string $champConfidentialite = null;

    private int $supprimes = 0;

    private ?string $arret = null;

    private readonly string $seuil24;

    private readonly string $seuil36;

    public function __construct(private readonly InpiConnector $connecteur, private readonly string $dossierReponses)
    {
        foreach (['cible', 'vendeur'] as $population) {
            $this->comptes[$population] = array_fill_keys(self::COLONNES, 0);
        }

        $this->seuil24 = now()->subMonths(24)->toDateString();
        $this->seuil36 = now()->subMonths(36)->toDateString();
    }

    public function dejaLu(string $siren): bool
    {
        return is_file($this->cheminReponse($siren));
    }

    /**
     * Demande un SIREN à l'INPI et garde la réponse si elle est 200 ou 404 ; rend true sur une panne.
     */
    public function collecter(string $siren): bool
    {
        $reponse = $this->envoyer($siren);
        $statut = $reponse?->status();

        if ($reponse !== null && ($statut === 404 || $reponse->successful())) {
            try {
                $corps = $statut === 404 ? null : $reponse->json();
            } catch (JsonException) {
                // Une page HTML (Cloudflare) en 200 : ce SIREN reste en échec, sans panne.
                fwrite(STDERR, "SIREN {$siren} : échec, réponse {$statut} qui n'est pas du JSON\n");

                return false;
            }

            file_put_contents($this->cheminReponse($siren), json_encode(['statut' => $statut, 'corps' => $corps], JSON_THROW_ON_ERROR));

            return false;
        }

        fwrite(STDERR, "SIREN {$siren} : échec, HTTP ".($statut ?? 'aucune réponse')."\n");

        return (new EchecAppelExterne('inpi', $statut, 'mesure #470'))->estUnePanne();
    }

    /**
     * Compte un SIREN d'après sa réponse gardée ; sans réponse gardée, il est en échec.
     */
    public function compter(string $population, string $siren): void
    {
        $this->comptes[$population]['lus']++;

        if (! $this->dejaLu($siren)) {
            $this->comptes[$population]['en_echec']++;

            return;
        }

        $gardee = json_decode((string) file_get_contents($this->cheminReponse($siren)), true, flags: JSON_THROW_ON_ERROR);

        if (($gardee['statut'] ?? null) === 404) {
            $this->comptes[$population]['introuvables']++;

            return;
        }

        $this->classer($population, $siren, is_array($gardee['corps'] ?? null) ? $gardee['corps'] : []);
    }

    public function arreter(string $motif): void
    {
        $this->arret ??= $motif;
    }

    public function arret(): ?string
    {
        return $this->arret;
    }

    public function champTrouve(): bool
    {
        return $this->champDate !== null;
    }

    public function ecrireSortie(string $debutUtc, string $echantillon, int $sirenDistincts): string
    {
        $lignes = [
            "# Mesure INPI du lot 6 (#470) : database/audit/mesure-comptes-inpi.php {$echantillon}",
            "# dernière passe, début (UTC) : {$debutUtc} ; fin (UTC) : ".now()->toDateTimeString(),
            $this->reponsesGardees($sirenDistincts),
            "# bilans clos depuis le {$this->seuil24} (24 mois) et depuis le {$this->seuil36} (36 mois)",
            '# champ de la date de clôture : '.($this->champDate ?? '(aucun bilan lu)'),
            '# champ de la confidentialité : '.($this->champConfidentialite ?? '(aucun bilan lu)'),
            "# bilans marqués `deleted` écartés : {$this->supprimes}",
        ];

        if ($this->arret !== null) {
            $lignes[] = "# MESURE ARRÊTÉE : {$this->arret} ; comptes partiels";
        }

        $lignes[] = implode("\t", ['mesure', 'population', ...self::COLONNES]);

        foreach (['MI1' => 'cible', 'MI2' => 'vendeur'] as $mesure => $population) {
            $lignes[] = implode("\t", [$mesure, $population, ...array_values($this->comptes[$population])]);
        }

        $lignes[] = implode("\t", ['mesure', 'valeur', 'bilans']);
        ksort($this->confidentialites);

        foreach ($this->confidentialites as $valeur => $nombre) {
            $lignes[] = "MI3\t{$valeur}\t{$nombre}";
        }

        $lignes[] = implode("\t", ['mesure', 'champ', 'elements']);
        ksort($this->champs);

        foreach ($this->champs as $champ => $nombre) {
            $lignes[] = "MI4\t{$champ}\t{$nombre}";
        }

        return implode("\n", $lignes)."\n";
    }

    /**
     * @return list<string>
     */
    public function bilansPdf(): array
    {
        return $this->bilansPdf;
    }

    /**
     * Les réponses viennent de plusieurs passes : leur nombre et la date de la plus ancienne. Une
     * réponse par SIREN : un SIREN tiré dans les deux populations compte dans MI1 et dans MI2.
     */
    private function reponsesGardees(int $sirenDistincts): string
    {
        $dates = array_map(filemtime(...), glob("{$this->dossierReponses}/*.json") ?: []);
        $tete = sprintf('# réponses gardées : %d, pour %d SIREN distincts dans l\'échantillon (un SIREN cible et vendeur compte dans MI1 et MI2)', count($dates), $sirenDistincts);

        return $dates === [] ? $tete : $tete.sprintf(' ; la plus ancienne du %s (UTC)', gmdate('Y-m-d H:i:s', min($dates)));
    }

    private function cheminReponse(string $siren): string
    {
        return "{$this->dossierReponses}/{$siren}.json";
    }

    private function envoyer(string $siren): ?Response
    {
        try {
            $reponse = $this->connecteur->send(new CheckBilansRequest($siren));

            // Jeton expiré : une reconnexion. Refusé encore juste après, l'accès lui-même est refusé :
            // la mesure s'arrête au lieu de se reconnecter à chaque SIREN, que Cloudflare bloque (429).
            if ($reponse->status() === 401) {
                $this->connecteur->invalidateToken();
                $reponse = $this->connecteur->send(new CheckBilansRequest($siren));

                if ($reponse->status() === 401) {
                    $this->arret = 'accès refusé (HTTP 401) juste après une reconnexion';
                }
            }

            return $reponse;
        } catch (Throwable $e) {
            fwrite(STDERR, "SIREN {$siren} : aucune réponse (".$e::class.' : '.mb_substr($e->getMessage(), 0, 200).")\n");

            return null;
        }
    }

    /**
     * @param  array<array-key, mixed>  $donnees
     */
    private function classer(string $population, string $siren, array $donnees): void
    {
        foreach (array_keys($donnees) as $cle) {
            $this->compterChamp("reponse.{$cle}");
        }

        $bilans = $this->elements($donnees['bilans'] ?? [], 'bilans');
        $saisis = $this->elements($donnees['bilansSaisis'] ?? [], 'bilansSaisis');

        // Les champs se relèvent sur le premier élément lu, PDF ou saisi : une réponse qui n'a que des
        // comptes saisis passe parfois avant la première qui a des bilans PDF.
        $premier = $bilans[0] ?? $saisis[0] ?? null;

        if ($premier !== null && $this->champDate === null) {
            $this->releverChamps($premier);
        }

        if ($premier !== null && ($this->champDate === null || $this->champConfidentialite === null)) {
            return;
        }

        $datesSaisies = [];

        foreach ($saisis as $saisi) {
            $datesSaisies[(string) ($saisi[$this->champDate ?? ''] ?? '')] = true;
        }

        $recents = [];

        foreach ($bilans as $bilan) {
            $valeur = $bilan[$this->champConfidentialite] ?? null;
            $cle = is_scalar($valeur) && (string) $valeur !== '' ? (string) $valeur : '(absent)';
            $this->confidentialites[$cle] = ($this->confidentialites[$cle] ?? 0) + 1;

            $date = $bilan[$this->champDate] ?? null;

            if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && $date >= $this->seuil36) {
                $recents[] = ['date' => $date, 'public' => $cle === 'Public', 'absent' => $cle === '(absent)',
                    'saisi' => isset($datesSaisies[$date]), 'id' => (string) ($bilan['id'] ?? '-')];
            }
        }

        $compte = &$this->comptes[$population];

        if ($recents === []) {
            $compte['sans_bilan_36_mois']++;
            $compte['dont_saisi_sans_pdf'] += array_filter(
                array_keys($datesSaisies),
                fn (string|int $date): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) === 1 && (string) $date >= $this->seuil36,
            ) !== [] ? 1 : 0;

            return;
        }

        usort($recents, fn (array $a, array $b): int => strcmp($b['date'], $a['date']));
        $compte['avec_bilan_36_mois']++;
        $compte['avec_bilan_24_mois'] += $recents[0]['date'] >= $this->seuil24 ? 1 : 0;
        $compte['dont_tous_publics'] += array_filter($recents, fn (array $r): bool => ! $r['public']) === [] ? 1 : 0;
        $compte['dont_un_non_public'] += array_filter($recents, fn (array $r): bool => ! $r['public'] && ! $r['absent']) !== [] ? 1 : 0;
        $compte['dont_tous_pdf_seul'] += array_filter($recents, fn (array $r): bool => $r['saisi']) === [] ? 1 : 0;

        $this->bilansPdf[] = "{$population}\t{$siren}\t{$recents[0]['id']}\t{$recents[0]['date']}";
    }

    /**
     * Éléments d'une liste de la réponse, ceux marqués `deleted` écartés ; compte leurs champs.
     *
     * @return list<array<string, mixed>>
     */
    private function elements(mixed $liste, string $nom): array
    {
        $elements = [];

        foreach (is_array($liste) ? $liste : [] as $element) {
            if (! is_array($element)) {
                continue;
            }

            foreach (array_keys($element) as $champ) {
                $this->compterChamp("{$nom}.{$champ}");
            }

            if (($element['deleted'] ?? false) === true) {
                $this->supprimes++;

                continue;
            }

            $elements[] = $element;
        }

        return $elements;
    }

    /**
     * @param  array<string, mixed>  $bilan
     */
    private function releverChamps(array $bilan): void
    {
        foreach (array_keys($bilan) as $champ) {
            if ($this->champDate === null && preg_match('/clotur/i', $champ) === 1) {
                $this->champDate = $champ;
            }

            if ($this->champConfidentialite === null && preg_match('/confidential/i', $champ) === 1) {
                $this->champConfidentialite = $champ;
            }
        }

        if ($this->champDate === null || $this->champConfidentialite === null) {
            $this->arret ??= 'premier bilan lu sans champ de date de clôture ou de confidentialité (champs : '
                .implode(', ', array_keys($bilan)).')';
        }
    }

    private function compterChamp(string $champ): void
    {
        $this->champs[$champ] = ($this->champs[$champ] ?? 0) + 1;
    }
}

$cheminEchantillon = $argv[1] ?? '';
$echantillon = EchantillonSources::lire($cheminEchantillon);
$base = basename($cheminEchantillon, '.txt');
$dossierReponses = dirname($cheminEchantillon).'/'.str_replace('echantillon-sources', 'reponses-inpi', $base);

if (! is_dir($dossierReponses) && ! mkdir($dossierReponses, 0775) && ! is_dir($dossierReponses)) {
    throw new RuntimeException("Dossier des réponses impossible à créer : {$dossierReponses}");
}

$mesure = new MesureComptesInpi(new InpiConnector, $dossierReponses);
$debutUtc = now()->toDateTimeString();

$complet = $echantillon
    ->sauf(fn (string $population, string $siren): bool => $mesure->dejaLu($siren))
    ->parcourir(
        MesureComptesInpi::ESPACEMENT_MS,
        MesureComptesInpi::PAQUET,
        MesureComptesInpi::PAUSE_S,
        function (string $population, string $siren) use ($mesure): ?bool {
            $panne = $mesure->collecter($siren);

            return $mesure->arret() === null ? $panne : null;
        },
    );

if (! $complet) {
    $mesure->arreter(EchantillonSources::PANNES_DE_SUITE_MAX.' pannes de suite');
}

$arretCollecte = $mesure->arret();

foreach ($echantillon->lignes() as [$population, $siren]) {
    $mesure->compter($population, $siren);
}

if ($arretCollecte === null && $mesure->arret() === null && ! $mesure->champTrouve()) {
    $mesure->arreter('aucun bilan dans aucune réponse : champs de date et de confidentialité non relevés');
}

$sirenDistincts = count(array_unique(array_column($echantillon->lignes(), 1)));
fwrite(STDOUT, $mesure->ecrireSortie($debutUtc, $cheminEchantillon, $sirenDistincts));

$cheminPdf = dirname($cheminEchantillon).'/'.str_replace('echantillon-sources', 'bilans-pdf', $base).'.txt';
file_put_contents($cheminPdf, $mesure->bilansPdf() === [] ? '' : implode("\n", $mesure->bilansPdf())."\n");

exit($mesure->arret() === null ? 0 : 1);
