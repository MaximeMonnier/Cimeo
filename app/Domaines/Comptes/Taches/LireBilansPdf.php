<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\AppelsExternes\Claude\ClientClaude;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\ComptesPdf;
use App\Domaines\Comptes\Ecriture\MontantsPdf;
use App\Domaines\Comptes\Regles\DemandeLecture;
use App\Domaines\Comptes\Regles\MontantsLus;
use App\Models\ComptePdf;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fait lire par Claude, par lots (API Batch, moitié prix), les bilans en PDF des cibles gardés par
 * `comptes:telecharger-bilans-pdf` (ADR-014, ADR-015). Un passage relève d'abord le lot ouvert, dont
 * l'identifiant est la position de la tâche : terminé, ses résultats sont contrôlés et écrits en
 * complément `pdf` de `financial_data` ; en cours, rien ne se fait. Puis, sans lot ouvert, il envoie
 * un nouveau lot des bilans `a_lire`. Un bilan reste `a_lire` tant que son résultat n'est pas lu :
 * un lot perdu ou expiré renvoie ses bilans au lot suivant. `--depuis-le-debut` efface la position,
 * donc le lot ouvert : ses bilans repartent, et le lot déjà payé n'est pas relevé.
 */
final class LireBilansPdf extends Tache
{
    /** Taille d'un lot, base64 compris : l'API refuse plus de 256 Mo par lot. */
    private const OCTETS_MAX_LOT = 200 * 1024 * 1024;

    /** Un PDF plus lourd est refusé : ni l'API ni le lot ne le prendraient. */
    private const OCTETS_MAX_PDF = 20 * 1024 * 1024;

    /** Erreurs de l'API qui ne disent rien du bilan : il repart au lot suivant. */
    private const ERREURS_DE_SERVEUR = ['api_error', 'overloaded_error', 'rate_limit_error'];

    protected $signature = 'comptes:lire-bilans-pdf';

    protected $description = 'Relève le lot de lecture des bilans en PDF, écrit ses montants, puis envoie le lot suivant';

    private int $envoyes = 0;

    private int $ignores = 0;

    private int $sorties = 0;

    private int $sansEcriture = 0;

    private int $illisibles = 0;

    public function __construct(private readonly ClientClaude $claude)
    {
        parent::__construct();
    }

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification (#534) : un échec de Claude n'empêche ni les autres comptes ni les effectifs.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
    }

    protected function executer(): void
    {
        $this->envoyes = 0;
        $this->ignores = 0;
        $this->sorties = 0;
        $this->sansEcriture = 0;
        $this->illisibles = 0;

        $lotOuvert = $this->position();

        if ($lotOuvert === null || $this->relever($lotOuvert)) {
            $this->envoyer();
        }

        $this->line("bilans envoyés à lire : {$this->envoyes}");
        $this->line("résultats ignorés (bilan inconnu, déjà traité ou à reprendre) : {$this->ignores}");
        $this->line("bilans de non-cibles, fichier supprimé : {$this->sorties}");
        $this->line("exercices dont l'année est tenue par une clôture plus tardive : {$this->sansEcriture}");
        $this->line("lignes de résultats illisibles : {$this->illisibles}");
    }

    /**
     * @return bool vrai : le lot est clos (lu, ou perdu pour l'API), un nouveau peut partir
     */
    private function relever(string $lotId): bool
    {
        $lot = $this->claude->lot($lotId);

        if ($lot === null) {
            $this->echec("lot {$lotId} inconnu de l'API : ses bilans repartent au lot suivant");
            $this->avancer(null);

            return true;
        }

        if ($lot['statut'] !== 'ended') {
            $this->info("Lot {$lotId} en cours ({$lot['statut']}).");

            return false;
        }

        if ($lot['resultats'] === null) {
            $this->echec("lot {$lotId} terminé sans adresse de résultats");

            return false;
        }

        $resultats = [];
        $sansBilan = 0;

        try {
            $this->illisibles = $this->claude->lireLesResultats($lotId, $lot['resultats'], function (array $ligne) use (&$resultats, &$sansBilan): void {
                $cle = $ligne['custom_id'] ?? null;

                // Une ligne sans identifiant de bilan ne se rattache à rien : illisible, comme une ligne mal formée.
                if (! is_string($cle) || ! ctype_digit($cle)) {
                    $sansBilan++;

                    return;
                }

                $resultats[(int) $cle] = is_array($ligne['result'] ?? null) ? $ligne['result'] : [];
            });
            $this->illisibles += $sansBilan;
        } catch (EchecAppelExterne $erreur) {
            if ($erreur->statut !== 404) {
                throw $erreur;
            }

            // Résultats retirés par l'API (conservés 29 jours, supposé) : le lot est perdu, ses bilans repartent.
            $this->echec("lot {$lotId} : résultats retirés par l'API, ses bilans repartent au lot suivant");
            $this->avancer(null);

            return true;
        }

        if ($this->illisibles > 0) {
            // Un bilan dont la ligne est perdue repart au lot suivant, payé une seconde fois : à signaler.
            $this->echec("lot {$lotId} : {$this->illisibles} ligne(s) de résultats illisible(s)");
        }

        $this->ecrire($resultats);
        $this->avancer(null);

        return true;
    }

    /**
     * Un résultat se traite une fois : une ligne n'est écrite que depuis l'état `a_lire`, et l'état
     * change dans la même transaction que les montants. Un passage interrompu relit le même lot et
     * ne refait que ce qui reste.
     *
     * @param  array<int, array<array-key, mixed>>  $resultats  par identifiant de `comptes_pdf`
     */
    private function ecrire(array $resultats): void
    {
        $pdfs = ComptePdf::query()->whereIn('id', array_keys($resultats))->get()->keyBy('id');
        $cibles = ComptesPdf::parmiLesCibles($pdfs->pluck('company_id')->filter()->unique()->values()->all());
        $erreurCommune = $this->erreurCommune($resultats);

        if ($erreurCommune !== null) {
            // La demande elle-même est refusée (ainsi le 2026-12-02 : `tool_choice` imposé, que le modèle
            // n'accepte pas) : aucun PDF n'est en cause, aucun bilan n'est refusé.
            $this->echec('lot entier en erreur, bilans gardés à lire : '.$erreurCommune, ['resultats' => count($resultats)]);
        }

        foreach ($resultats as $id => $resultat) {
            $pdf = $pdfs->get($id);
            $type = $resultat['type'] ?? null;
            $erreur = $this->erreur($resultat);

            // Expiré, annulé, en erreur de serveur ou d'une erreur commune au lot : l'API n'a rien lu, le
            // bilan repart au lot suivant.
            if ($pdf === null || $pdf->etat !== ComptesPdf::A_LIRE || $erreurCommune !== null || $this->repartira($resultat, $erreur)) {
                $this->ignores++;

                continue;
            }

            // Une erreur propre à ce bilan (PDF illisible, trop de pages) : refusé, avec sa raison.
            if ($erreur !== null) {
                ComptesPdf::refuser($pdf);
                $this->echec('résultat en erreur : '.$this->raison($erreur), ['compte_pdf' => $id]);

                continue;
            }

            // Une écriture ne touche que des cibles ; ce que l'entreprise a déjà reçu reste.
            if (! isset($cibles[$pdf->company_id])) {
                ComptesPdf::supprimerLeFichier($pdf);
                ComptesPdf::marquer($pdf, ComptesPdf::SUPPRIME);
                $this->sorties++;

                continue;
            }

            $montants = $this->montants($resultat, $pdf);

            if ($montants === null) {
                ComptesPdf::refuser($pdf);
                // `stop_reason` dit une réponse coupée (`max_tokens`) ou un refus du modèle (`refusal`).
                $this->echec('résultat de lecture refusé', ['compte_pdf' => $id, 'type' => $type, 'stop_reason' => $resultat['message']['stop_reason'] ?? null]);

                continue;
            }

            try {
                DB::transaction(function () use ($pdf, $montants): void {
                    if (MontantsPdf::ecrire($pdf, $montants, Date::now()) === null) {
                        $this->sansEcriture++;
                    }

                    ComptesPdf::marquer($pdf, ComptesPdf::LU);
                });
                $this->traite();
            } catch (QueryException $erreur) {
                // Une écriture refusée par la base ne doit pas bloquer les autres résultats du lot ni
                // laisser le lot ouvert : ce bilan est refusé, comme tout résultat inutilisable.
                ComptesPdf::refuser($pdf);
                $this->echec($erreur, ['compte_pdf' => $id]);
            }
        }
    }

    /**
     * L'erreur d'un résultat `errored`, type et message (vides s'ils manquent).
     *
     * @param  array<array-key, mixed>  $resultat
     * @return array{type: string, message: string}|null null : le résultat n'est pas en erreur
     */
    private function erreur(array $resultat): ?array
    {
        if (($resultat['type'] ?? null) !== 'errored') {
            return null;
        }

        // L'API enveloppe l'erreur : `result.error.error` ; la forme sans enveloppe est admise.
        $erreur = $resultat['error'] ?? null;
        $erreur = is_array($erreur) && is_array($erreur['error'] ?? null) ? $erreur['error'] : $erreur;
        $type = is_array($erreur) ? ($erreur['type'] ?? null) : null;
        $message = is_array($erreur) ? ($erreur['message'] ?? null) : null;

        return ['type' => is_string($type) ? $type : '', 'message' => is_string($message) ? $message : ''];
    }

    /**
     * Expiré, annulé ou en erreur de serveur : l'API n'a rien jugé du bilan, il repart au lot suivant.
     *
     * @param  array<array-key, mixed>  $resultat
     * @param  array{type: string, message: string}|null  $erreur  rendue par `erreur()`
     */
    private function repartira(array $resultat, ?array $erreur): bool
    {
        return in_array($resultat['type'] ?? null, ['expired', 'canceled'], true) || in_array($erreur['type'] ?? null, self::ERREURS_DE_SERVEUR, true);
    }

    /**
     * @param  array{type: string, message: string}  $erreur
     */
    private function raison(array $erreur): string
    {
        return ($erreur['type'] === '' ? 'type inconnu' : $erreur['type']).' : '.($erreur['message'] === '' ? 'sans message' : $erreur['message']);
    }

    /**
     * Une demande refusée par l'API pour une raison qui ne tient pas au PDF (paramètre refusé, compte,
     * crédit) rend la même erreur sur chaque ligne du lot : l'API ne distingue pas autrement une
     * demande fausse d'un PDF illisible, tous deux `invalid_request_error`.
     *
     * Les lignes qui repartent de toute façon (expirées, annulées, erreur de serveur) ne comptent pas :
     * une seule d'entre elles ne doit pas faire refuser le reste du lot. Il faut deux lignes au moins :
     * une erreur seule ne se distingue pas d'un PDF illisible. Limite admise : des PDF illisibles de
     * même message, seuls dans la file, repartent chaque nuit, échec compté, jusqu'à ce qu'un autre
     * bilan rejoigne leur lot et rompe l'unanimité.
     *
     * @param  array<int, array<array-key, mixed>>  $resultats
     * @return string|null la raison commune, null si une ligne lue ou en erreur diffère, ou s'il en reste moins de deux
     */
    private function erreurCommune(array $resultats): ?string
    {
        $raisons = [];
        $lignes = 0;

        foreach ($resultats as $resultat) {
            $erreur = $this->erreur($resultat);

            if ($this->repartira($resultat, $erreur)) {
                continue;
            }

            if ($erreur === null) {
                return null;
            }

            $raisons[$this->raison($erreur)] = true;
            $lignes++;
        }

        return $lignes >= 2 && count($raisons) === 1 ? (string) array_key_first($raisons) : null;
    }

    /**
     * @param  array<array-key, mixed>  $resultat
     */
    private function montants(array $resultat, ComptePdf $pdf): ?MontantsLus
    {
        $message = $resultat['message'] ?? null;
        $entree = ($resultat['type'] ?? null) === 'succeeded' && is_array($message) ? DemandeLecture::lecture($message) : null;

        return $entree === null || $pdf->date_cloture === null ? null : MontantsLus::lire($entree, $pdf->date_cloture);
    }

    private function envoyer(): void
    {
        $disque = Storage::disk(ComptesPdf::DISQUE);
        $demandes = [];
        $octets = 0;
        $this->sorties += ComptesPdf::sortirLesNonCibles();

        $aLire = ComptePdf::query()
            ->where('etat', ComptesPdf::A_LIRE)
            ->whereIn('company_id', ComptesPdf::cibles())
            ->orderBy('id')
            ->limit(max(1, (int) config('services.anthropic.pdf_par_lot')))
            ->get();

        foreach ($aLire as $pdf) {
            $chemin = ComptesPdf::chemin($pdf->siren, $pdf->bilan_id);
            $taille = $disque->exists($chemin) ? $disque->size($chemin) : null;

            if ($taille === null || $taille > self::OCTETS_MAX_PDF) {
                ComptesPdf::refuser($pdf);
                $this->echec($taille === null ? 'fichier du bilan absent' : 'fichier du bilan trop lourd', ['compte_pdf' => $pdf->id]);

                continue;
            }

            $encode = intdiv($taille + 2, 3) * 4;

            // Le reste part au lot suivant.
            if ($octets + $encode > self::OCTETS_MAX_LOT) {
                break;
            }

            $contenu = $disque->get($chemin);

            if ($contenu === null) {
                ComptesPdf::refuser($pdf);
                $this->echec('fichier du bilan illisible', ['compte_pdf' => $pdf->id]);

                continue;
            }

            $octets += $encode;
            $demandes[] = DemandeLecture::pour($pdf->id, base64_encode($contenu));
        }

        if ($demandes === []) {
            $this->info('Aucun bilan à lire.');

            return;
        }

        $this->avancer($this->claude->creerLot($demandes));
        $this->envoyes = count($demandes);
    }
}
