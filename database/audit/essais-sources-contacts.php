<?php

/**
 * Essais du lot 6 (#472) : ce que les sources gratuites rendent comme coordonnées de la personne à
 * contacter (`METIER.md`, § Cible et § Vendeur) pour l'échantillon de
 * `database/audit/echantillon-sources.sql` ; en lecture seule, rien ne s'écrit en base.
 *
 * Au plus 100 SIREN par population, pris en tête de l'échantillon :
 *   vendeurs, dirigeants — réponses brutes de l'API Recherche d'entreprises gardées par #471
 *       (`reponses/annuaire/<siren>.json`), relues sans nouvel appel ;
 *   cibles, mandataires  — contact en cours de la base de dev (ADR-012 : les lignes
 *       `contacts_judiciaires` de la dernière annonce qui en nomme un), sa désignation BODACC
 *       relue, puis chaque nom distinct reconnu dans l'annuaire du CNAJMJ (son nom entier, sinon
 *       son étude), lu en une page, et la fiche de chaque professionnel reconnu.
 * Les sources payantes ne sont pas essayées (aucun compte d'essai, décision du 2026-11-25, #524) :
 * la sortie dit seulement les clés de `storage/app/audit/cles-essai.json`.
 *
 * Sortie (comptes seulement, aucun nom ni aucune coordonnée), colonnes séparées par des tabulations :
 *   EC1 à EC3 — une ligne par source et population de l'échantillon : entreprises essayées ;
 *       trouvées (un dirigeant personne physique, un contact en cours, un mandataire reconnu dans
 *       l'annuaire) ; avec un téléphone ; avec un e-mail ; en échec ; puis les comptes propres à la
 *       source, `nom=valeur`.
 *   EC4, EC5 — les mêmes comptes pour le BODACC et le CNAJMJ, en noms distincts du contact en
 *       cours de toutes les entreprises de la dev : l'échantillon tiré de la prod n'a que peu de
 *       cibles avec un contact dans la dev.
 * Hors du dépôt, à côté de l'échantillon : `reponses/cnajmj/<empreinte de la fiche>.json`, la seule
 * présence d'un téléphone et d'un e-mail (les mentions légales du CNAJMJ interdisent d'en copier les
 * données) ; une relance ne relit que les fiches qui manquent.
 *
 * Usage (environ 7 minutes, une lecture par seconde des quelque 330 fiches reconnues ; hors de 04:30
 * à 11:30 Paris), relancé tel quel tant qu'une ligne `en_echec` n'est pas nulle (EC1 compte les
 * réponses de #471 absentes, que seule une relance de ses essais rend) :
 *   docker compose exec -T app php database/audit/essais-sources-contacts.php storage/app/audit/echantillon-sources-prod.txt > database/audit/essais-sources-contacts.txt
 * Sortie de code 1 : un essai arrêté (pannes de suite, ou annuaire du CNAJMJ illisible).
 */

declare(strict_types=1);

use App\Models\Company;
use App\Models\ContactJudiciaire;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

require __DIR__.'/echantillon-sources.php';

/**
 * Comptes d'une source pour une population, en entreprises de l'échantillon.
 */
final class ComptesContact
{
    public int $essayes = 0;

    public int $trouves = 0;

    public int $telephone = 0;

    public int $email = 0;

    public int $enEchec = 0;

    /** @var array<string, int> */
    public array $autres = [];

    public function compter(string $nom, bool $vrai = true): void
    {
        $this->autres[$nom] = ($this->autres[$nom] ?? 0) + ($vrai ? 1 : 0);
    }

    /**
     * @return list<string>
     */
    public function ligne(): array
    {
        $autres = array_map(fn (string $nom, int $nombre): string => "{$nom}={$nombre}", array_keys($this->autres), $this->autres);

        return [(string) $this->essayes, (string) $this->trouves, (string) $this->telephone, (string) $this->email,
            (string) $this->enEchec, $autres === [] ? '-' : implode(' ', $autres)];
    }
}

/**
 * Un professionnel de l'annuaire du CNAJMJ : son nom et son étude, en mots normalisés, et sa fiche.
 */
final readonly class ProfessionnelCnajmj
{
    /**
     * @param  list<string>  $nom
     * @param  list<string>  $etude  sans la forme juridique ni les mots de liaison
     */
    public function __construct(public array $nom, public array $etude, public string $fiche) {}
}

final class EssaisSourcesContacts
{
    public const PAR_POPULATION = 100;

    /**
     * Aucun débit publié par le CNAJMJ : 1000 ms entre deux fiches, la valeur par défaut du ticket,
     * sans pause de paquet. `EchantillonSources::parcourir()` ne sert pas : il parcourt des SIREN.
     */
    public const ESPACEMENT_CNAJMJ_MS = 1000;

    public const ANNUAIRE_CNAJMJ = 'https://www.cnajmj.fr/annuaire/';

    /**
     * Téléphone français, fixe ou mobile, espacé ou non (`01 44 24 65 65`, `+33 1…`, `04.50.25.65.09`) ;
     * jamais au milieu d'un nombre décimal (`45.0612345678`, coordonnées GPS du siège) ni d'un
     * identifiant (`FR03123456789`, numéro de TVA).
     */
    public const TELEPHONE = '/(?<![\w.,])(?:\+33\s?|0)[1-9](?:[\s.-]?\d{2}){4}(?![\d.,]\d)/';

    public const EMAIL = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[a-z]{2,}/';

    /** Mots écartés d'un nom d'étude : formes juridiques et mots de liaison. */
    private const MOTS_VIDES = ['selarl', 'selas', 'selafa', 'scp', 'sas', 'sarl', 'sa', 'aarpi', 'snc', 'societe',
        'de', 'des', 'du', 'd', 'et', 'la', 'le', 'les', 'l', 'en', 'me', 'maitre'];

    /** Un nom d'étude réduit à moins de lettres que cela (« MJ ») reconnaîtrait trop de désignations. */
    private const ETUDE_LETTRES_MIN = 5;

    /** @var list<string> */
    public array $notes = [];

    private bool $arrete = false;

    public function __construct(private readonly string $dossier) {}

    public function arrete(): bool
    {
        return $this->arrete;
    }

    public function arreter(string $motif): void
    {
        $this->arrete = true;
        $this->notes[] = "# ESSAI ARRÊTÉ : {$motif} ; comptes partiels";
    }

    /**
     * Mots d'un texte, sans accent ni casse ni ponctuation.
     *
     * @return list<string>
     */
    public static function mots(string $texte): array
    {
        return array_values(array_filter(explode(' ', (string) preg_replace('/[^a-z]+/', ' ', Str::lower(Str::ascii($texte))))));
    }

    /**
     * Ce que la réponse gardée de l'Annuaire (#471) dit des dirigeants du SIREN ; null si l'entreprise
     * n'y est pas. Téléphone et e-mail sont cherchés dans toute la réponse : l'API n'en documente aucun.
     *
     * @param  array<array-key, mixed>  $corps
     * @return ?array{dirigeant: bool, telephone: bool, email: bool, adresse_siege: bool, opposition_diffusion_commerciale: bool, non_diffusible: bool}
     */
    public function classerAnnuaire(string $siren, array $corps): ?array
    {
        $entreprise = array_values(array_filter($corps['results'] ?? [], fn (mixed $r): bool => is_array($r) && ($r['siren'] ?? null) === $siren))[0] ?? null;

        if ($entreprise === null) {
            return null;
        }

        $texte = json_encode($entreprise, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $dirigeants = array_filter(is_array($entreprise['dirigeants'] ?? null) ? $entreprise['dirigeants'] : [],
            fn (mixed $d): bool => is_array($d) && ($d['type_dirigeant'] ?? null) === 'personne physique');

        return [
            'dirigeant' => $dirigeants !== [],
            'telephone' => preg_match(self::TELEPHONE, $texte) === 1,
            'email' => preg_match(self::EMAIL, $texte) === 1,
            'adresse_siege' => filled($entreprise['siege']['geo_adresse'] ?? $entreprise['siege']['adresse'] ?? null),
            'opposition_diffusion_commerciale' => ($entreprise['opposition_diffusion_commerciale'] ?? false) === true,
            'non_diffusible' => ($entreprise['statut_diffusion'] ?? 'O') !== 'O',
        ];
    }

    /**
     * Les professionnels de l'annuaire, lus dans sa page, qui les porte tous (la pagination est faite
     * dans le navigateur) ; null sur un échec.
     *
     * @return ?list<ProfessionnelCnajmj>
     */
    public function annuaireCnajmj(): ?array
    {
        $page = $this->lirePage(self::ANNUAIRE_CNAJMJ);

        if ($page === null) {
            return null;
        }

        // Une entrée par lien de fiche, lue seule : quelques-unes n'ont pas d'étude (`<h5>`).
        $professionnels = [];

        foreach (preg_split('#(?=<a href="https://www\.cnajmj\.fr/ajmj/)#', $page) ?: [] as $bloc) {
            if (preg_match('#^<a href="([^"]+)" class="item item-paginate#', $bloc, $lien) !== 1
                || preg_match('#<h4>(.*?)</h4>#s', $bloc, $nom) !== 1) {
                continue;
            }

            $etude = preg_match('#<h5>(.*?)</h5>#s', $bloc, $h5) === 1 ? $h5[1] : '';
            $professionnels[] = new ProfessionnelCnajmj(
                self::mots(html_entity_decode($nom[1])),
                array_values(array_diff(self::mots(html_entity_decode($etude)), self::MOTS_VIDES)),
                $lien[1],
            );
        }

        return $professionnels;
    }

    /**
     * Le professionnel que désigne un contact : son nom entier dans le nom ou la désignation du
     * contact, sinon son étude ; null si aucun.
     *
     * @param  list<ProfessionnelCnajmj>  $annuaire
     * @return ?array{0: ProfessionnelCnajmj, 1: string} le professionnel, et `personne` ou `etude`
     */
    public function reconnaitre(array $annuaire, string $nom, string $designation): ?array
    {
        $mots = array_flip(self::mots("{$nom} {$designation}"));
        $contient = fn (array $cherches): bool => $cherches !== [] && array_diff($cherches, array_keys($mots)) === [];

        foreach ($annuaire as $professionnel) {
            if (count($professionnel->nom) >= 2 && $contient($professionnel->nom)) {
                return [$professionnel, 'personne'];
            }
        }

        foreach ($annuaire as $professionnel) {
            if (strlen(implode('', $professionnel->etude)) >= self::ETUDE_LETTRES_MIN && $contient($professionnel->etude)) {
                return [$professionnel, 'etude'];
            }
        }

        return null;
    }

    public function cheminFiche(ProfessionnelCnajmj $professionnel): string
    {
        $dossier = "{$this->dossier}/reponses/cnajmj";

        if (! is_dir($dossier) && ! mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            throw new RuntimeException("Dossier impossible à créer : {$dossier}");
        }

        return "{$dossier}/".sha1($professionnel->fiche).'.json';
    }

    /**
     * Lit la fiche d'un professionnel et ne garde que la présence d'un téléphone et d'un e-mail :
     * les mentions légales du CNAJMJ interdisent d'en copier les données. Rend true sur une panne.
     */
    public function collecterFiche(ProfessionnelCnajmj $professionnel): bool
    {
        $page = $this->lirePage($professionnel->fiche);

        if ($page === null) {
            return true;
        }

        // Seules comptent les coordonnées de l'étude, de « Informations de contact » à ses implantations :
        // l'en-tête et le pied de chaque page portent celles du CNAJMJ. Une implantation sans
        // coordonnée s'affiche `mailto:-` et `tel:-`.
        $debut = strpos($page, 'Informations de contact');
        $fin = strpos($page, '<footer');
        $bloc = $debut === false ? '' : substr($page, $debut, $fin === false || $fin < $debut ? null : $fin - $debut);
        $presence = [
            'telephone' => preg_match('/href="tel:[^"-]/', $bloc) === 1,
            'email' => preg_match('/href="mailto:[^"-]/', $bloc) === 1,
        ];
        file_put_contents($this->cheminFiche($professionnel), json_encode($presence, JSON_THROW_ON_ERROR));

        return false;
    }

    /**
     * @return ?array{telephone: bool, email: bool} null si la fiche n'a pas été lue
     */
    public function fiche(ProfessionnelCnajmj $professionnel): ?array
    {
        $chemin = $this->cheminFiche($professionnel);

        return is_file($chemin) ? json_decode((string) file_get_contents($chemin), true, flags: JSON_THROW_ON_ERROR) : null;
    }

    private function lirePage(string $adresse): ?string
    {
        try {
            $reponse = Http::timeout(30)->withUserAgent('Mozilla/5.0 (compatible; audit-sources)')->get($adresse);
        } catch (Throwable $e) {
            fwrite(STDERR, "{$adresse} : aucune réponse (".$e::class.")\n");

            return null;
        }

        if (! $reponse->successful()) {
            fwrite(STDERR, "{$adresse} : échec, HTTP {$reponse->status()}\n");

            return null;
        }

        return $reponse->body();
    }
}

$cheminEchantillon = $argv[1] ?? '';
$echantillon = EchantillonSources::lire($cheminEchantillon);
$dossier = dirname($cheminEchantillon);
$essais = new EssaisSourcesContacts($dossier);
$debutUtc = now()->toDateTimeString();

// Les PAR_POPULATION premiers SIREN de chaque population, dans l'ordre de l'échantillon.
$retenus = ['cible' => [], 'vendeur' => []];

foreach ($echantillon->lignes() as [$population, $siren]) {
    if (count($retenus[$population]) < EssaisSourcesContacts::PAR_POPULATION) {
        $retenus[$population][] = $siren;
    }
}

// Vendeurs : dirigeants dans les réponses de l'Annuaire gardées par #471.
$annuaire = new ComptesContact;

foreach ($retenus['vendeur'] as $siren) {
    $annuaire->essayes++;
    $chemin = "{$dossier}/reponses/annuaire/{$siren}.json";

    if (! is_file($chemin)) {
        $annuaire->enEchec++;

        continue;
    }

    $gardee = json_decode((string) file_get_contents($chemin), true, flags: JSON_THROW_ON_ERROR);
    $classe = is_array($gardee['corps'] ?? null) ? $essais->classerAnnuaire($siren, $gardee['corps']) : null;

    if ($classe === null) {
        $annuaire->compter('absents_annuaire');

        continue;
    }

    $annuaire->trouves += $classe['dirigeant'] ? 1 : 0;
    $annuaire->telephone += $classe['telephone'] ? 1 : 0;
    $annuaire->email += $classe['email'] ? 1 : 0;

    foreach (['adresse_siege', 'opposition_diffusion_commerciale', 'non_diffusible'] as $nom) {
        $annuaire->compter($nom, $classe[$nom]);
    }
}

// Mandataires : contact en cours de chaque entreprise de la dev, les lignes de la dernière annonce
// qui en nomme un (ADR-012), celle de la ligne au plus grand `id`, qui suit l'ordre des annonces
// quand `date` peut s'en écarter (`Company::contactsJudiciaires()`) ; un contact par nom.
// L'échantillon n'en a que peu (EC2, EC3), d'où la mesure sur toute la dev, en noms distincts (EC4, EC5).
$enCours = ContactJudiciaire::query()->get(['id', 'company_id', 'bodacc_announcement_id', 'nom', 'designation'])->groupBy('company_id')
    ->map(function ($lignes) {
        $annonce = $lignes->sortByDesc('id')->first()->bodacc_announcement_id;

        return $lignes->where('bodacc_announcement_id', $annonce)
            ->unique(fn (ContactJudiciaire $c): string => implode(' ', EssaisSourcesContacts::mots($c->nom)))->values();
    });
$entreprises = Company::withTrashed()->whereIn('siren', $retenus['cible'])->pluck('id', 'siren');

$professionnels = $essais->annuaireCnajmj();

if ($professionnels === null || $professionnels === []) {
    $essais->arreter('annuaire du CNAJMJ illisible');
    $professionnels = [];
}

// Chaque nom distinct de la dev, ses désignations, et le professionnel de l'annuaire qu'il désigne.
$noms = [];

foreach ($enCours->flatten(1) as $contact) {
    $cle = implode(' ', EssaisSourcesContacts::mots($contact->nom));
    $noms[$cle]['designations'][] = $contact->designation;
    $noms[$cle]['reconnu'] ??= $essais->reconnaitre($professionnels, $contact->nom, $contact->designation);
}

// Une fiche par professionnel reconnu, lue une fois ; une relance ne lit que celles qui manquent.
$fiches = [];

foreach ($noms as $nom) {
    if ($nom['reconnu'] !== null && $essais->fiche($nom['reconnu'][0]) === null) {
        $fiches[$nom['reconnu'][0]->fiche] = $nom['reconnu'][0];
    }
}

fwrite(STDERR, count($fiches)." fiches du CNAJMJ à lire\n");
$pannesDeSuite = 0;

foreach (array_values($fiches) as $rang => $professionnel) {
    if ($rang > 0) {
        usleep(EssaisSourcesContacts::ESPACEMENT_CNAJMJ_MS * 1000);
    }

    $pannesDeSuite = $essais->collecterFiche($professionnel) ? $pannesDeSuite + 1 : 0;

    if ($pannesDeSuite >= EchantillonSources::PANNES_DE_SUITE_MAX) {
        $essais->arreter('CNAJMJ : '.EchantillonSources::PANNES_DE_SUITE_MAX.' pannes de suite');

        break;
    }
}

/**
 * Ajoute aux comptes BODACC et CNAJMJ une unité (une cible, ou un nom) et ses noms en cours.
 *
 * @param  list<string>  $cles  noms normalisés, clés de `$noms`
 * @param  array<string, array{designations: list<string>, reconnu: ?array{0: ProfessionnelCnajmj, 1: string}}>  $noms
 */
$compter = function (ComptesContact $bodacc, ComptesContact $cnajmj, array $cles, array $noms) use ($essais): void {
    $designations = implode("\n", array_merge(...array_map(fn (string $cle): array => $noms[$cle]['designations'], $cles)));
    $bodacc->trouves++;
    $bodacc->telephone += preg_match(EssaisSourcesContacts::TELEPHONE, $designations) === 1 ? 1 : 0;
    $bodacc->email += preg_match(EssaisSourcesContacts::EMAIL, $designations) === 1 ? 1 : 0;
    $bodacc->compter('avec_adresse', preg_match('/\b\d{5}\b/', $designations) === 1);

    $reconnus = array_values(array_filter(array_map(fn (string $cle): ?array => $noms[$cle]['reconnu'], $cles)));

    foreach ($reconnus as [, $par]) {
        $cnajmj->compter("reconnus_par_{$par}");
    }

    if ($reconnus === []) {
        return;
    }

    $presences = array_map(fn (array $r): ?array => $essais->fiche($r[0]), $reconnus);

    if (in_array(null, $presences, true)) {
        $cnajmj->enEchec++;

        return;
    }

    $cnajmj->trouves++;
    $cnajmj->telephone += array_filter(array_column($presences, 'telephone')) !== [] ? 1 : 0;
    $cnajmj->email += array_filter(array_column($presences, 'email')) !== [] ? 1 : 0;
};

// EC2, EC3 : les cibles de l'échantillon.
$bodacc = new ComptesContact;
$cnajmj = new ComptesContact;

foreach ($retenus['cible'] as $siren) {
    $bodacc->essayes++;
    $cnajmj->essayes++;
    $id = $entreprises->get($siren);

    if ($id === null || ! $enCours->has($id)) {
        foreach ([$bodacc, $cnajmj] as $comptes) {
            $comptes->compter($id === null ? 'absentes_dev' : 'sans_contact');
        }

        continue;
    }

    $compter($bodacc, $cnajmj, $enCours[$id]->map(fn (ContactJudiciaire $c): string => implode(' ', EssaisSourcesContacts::mots($c->nom)))->all(), $noms);
}

// EC4, EC5 : chaque nom distinct du contact en cours d'une entreprise de la dev.
$bodaccDev = new ComptesContact;
$cnajmjDev = new ComptesContact;

foreach (array_keys($noms) as $cle) {
    $bodaccDev->essayes++;
    $cnajmjDev->essayes++;
    $compter($bodaccDev, $cnajmjDev, [$cle], $noms);
}

$cnajmjDev->autres['entreprises_dev_avec_contact'] = $enCours->count();
$cnajmjDev->autres['professionnels_annuaire'] = count($professionnels);

$cles = array_keys(EchantillonSources::clesEssai());
$lignes = [
    "# Essais du lot 6 (#472) : database/audit/essais-sources-contacts.php {$cheminEchantillon}",
    "# dernière passe, début (UTC) : {$debutUtc} ; fin (UTC) : ".now()->toDateTimeString(),
    '# au plus '.EssaisSourcesContacts::PAR_POPULATION.' SIREN par population, en tête de l\'échantillon ; base lue : '.DB::connection()->getDatabaseName(),
    '# EC1 à EC3 en entreprises de l\'échantillon ; EC4 et EC5 en noms distincts du contact en cours des entreprises de la dev',
    '# clés d\'essai de storage/app/audit/cles-essai.json : '.($cles === [] ? 'aucune' : implode(', ', $cles)).' ; sources payantes non essayées',
    ...$essais->notes,
    implode("\t", ['mesure', 'source', 'population', 'essayes', 'trouves', 'avec_telephone', 'avec_email', 'en_echec', 'autres']),
    implode("\t", ['EC1', 'annuaire', 'vendeur', ...$annuaire->ligne()]),
    implode("\t", ['EC2', 'bodacc', 'cible', ...$bodacc->ligne()]),
    implode("\t", ['EC3', 'cnajmj', 'cible', ...$cnajmj->ligne()]),
    implode("\t", ['EC4', 'bodacc', 'mandataire_dev', ...$bodaccDev->ligne()]),
    implode("\t", ['EC5', 'cnajmj', 'mandataire_dev', ...$cnajmjDev->ligne()]),
];

fwrite(STDOUT, implode("\n", $lignes)."\n");

exit($essais->arrete() ? 1 : 0);
