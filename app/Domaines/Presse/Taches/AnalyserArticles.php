<?php

namespace App\Domaines\Presse\Taches;

use App\Domaines\Commun\AppelsExternes\Claude\ClientClaude;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Presse\Ecriture\Articles;
use App\Domaines\Presse\Regles\DemandeAnalyse;
use App\Domaines\Presse\Regles\ResultatAnalyse;
use App\Models\MaNews;
use Illuminate\Support\Collection;

/**
 * Fait analyser les articles par Claude, par lots (API Batch, moitié prix ; R75, ADR-017). Un passage
 * relève d'abord le lot en cours, dont l'identifiant est écrit sur ses articles (`ma_news.lot_claude`) :
 * terminé, chaque article reçoit son résultat ; en cours, rien ne se fait. Puis, sans lot en cours, il
 * envoie un lot pour au plus 100 articles non analysés. Un résultat en échec ou illisible laisse
 * l'article non analysé, qui repart au lot suivant ; au troisième échec il n'est plus envoyé, et la
 * tâche le compte comme abandonné. Un échec n'efface aucun champ déjà écrit.
 */
final class AnalyserArticles extends Tache
{
    public const NOM = 'presse:analyser';

    /** Articles d'un lot. */
    private const LOT = 100;

    protected $signature = self::NOM;

    protected $description = 'Relève le lot d\'analyse des articles de presse, écrit ses résultats, puis envoie le lot suivant';

    private int $envoyes = 0;

    private int $analyses = 0;

    private int $rates = 0;

    private int $abandonnes = 0;

    private int $ignores = 0;

    private int $illisibles = 0;

    public function __construct(
        private readonly ClientClaude $claude,
        private readonly Articles $articles,
    ) {
        parent::__construct();
    }

    protected function executer(): void
    {
        $this->envoyes = $this->analyses = $this->rates = $this->abandonnes = $this->ignores = $this->illisibles = 0;
        $enCours = false;

        $enAttente = MaNews::query()
            ->where('claude_processed', false)
            ->whereNotNull('lot_claude')
            ->orderBy('id')
            ->get()
            ->groupBy('lot_claude');

        foreach ($enAttente as $lotId => $articles) {
            $enCours = ! $this->relever((string) $lotId, $articles) || $enCours;
        }

        if (! $enCours) {
            $this->envoyer();
        }

        $this->line("articles envoyés à analyser : {$this->envoyes}");
        $this->line("articles analysés : {$this->analyses}");
        $this->line("analyses en échec, à reprendre : {$this->rates}");
        $this->line('analyse abandonnée après '.Articles::ESSAIS_MAX." échecs : {$this->abandonnes}");
        $this->line("résultats ignorés (article inconnu ou déjà analysé) : {$this->ignores}");
        $this->line("lignes de résultats illisibles : {$this->illisibles}");
    }

    /**
     * @param  Collection<int, MaNews>  $articles  ceux du lot
     * @return bool vrai : le lot est clos (lu, ou perdu pour l'API), un nouveau peut partir
     */
    private function relever(string $lotId, Collection $articles): bool
    {
        $lot = $this->claude->lot($lotId);

        if ($lot === null) {
            $this->echec("lot {$lotId} inconnu de l'API : ses articles repartent au lot suivant");
            $this->rendre($articles);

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
        $sansArticle = 0;

        try {
            $illisibles = $this->claude->lireLesResultats($lotId, $lot['resultats'], function (array $ligne) use (&$resultats, &$sansArticle): void {
                $cle = $ligne['custom_id'] ?? null;

                // Une ligne sans identifiant d'article ne se rattache à rien : illisible, comme une ligne mal formée.
                if (! is_string($cle) || ! ctype_digit($cle)) {
                    $sansArticle++;

                    return;
                }

                $resultats[(int) $cle] = is_array($ligne['result'] ?? null) ? $ligne['result'] : [];
            });
        } catch (EchecAppelExterne $erreur) {
            if ($erreur->statut !== 404) {
                throw $erreur;
            }

            // Résultats retirés par l'API : le lot est perdu, ses articles repartent.
            $this->echec("lot {$lotId} : résultats retirés par l'API, ses articles repartent au lot suivant");
            $this->rendre($articles);

            return true;
        }

        $this->illisibles = $illisibles + $sansArticle;

        if ($this->illisibles > 0) {
            // Un article dont la ligne est perdue repart au lot suivant, payé une seconde fois : à signaler.
            $this->echec("lot {$lotId} : {$this->illisibles} ligne(s) de résultats illisible(s)");
        }

        $this->ecrire($articles, $resultats);

        return true;
    }

    /**
     * @param  Collection<int, MaNews>  $articles
     * @param  array<int, array<array-key, mixed>>  $resultats  par identifiant d'article
     */
    private function ecrire(Collection $articles, array $resultats): void
    {
        $ids = $articles->pluck('id')->flip();
        $this->ignores += count(array_diff_key($resultats, $ids->all()));

        foreach ($articles as $article) {
            $resultat = $resultats[$article->id] ?? null;
            $message = is_array($resultat) && ($resultat['type'] ?? null) === 'succeeded' && is_array($resultat['message'] ?? null)
                ? ResultatAnalyse::lire($resultat['message'])
                : null;

            if ($message === null) {
                $this->rater($article, match (true) {
                    $resultat === null => 'aucun résultat',
                    ($resultat['type'] ?? null) === 'succeeded' => 'réponse illisible',
                    default => (string) ($resultat['type'] ?? 'illisible'),
                });

                continue;
            }

            $this->articles->ecrireAnalyse($article, $message);
            $this->analyses++;
            $this->traite();
        }
    }

    /**
     * Le lot est perdu : chaque article y compte un essai raté.
     *
     * @param  Collection<int, MaNews>  $articles
     */
    private function rendre(Collection $articles): void
    {
        foreach ($articles as $article) {
            $this->rater($article, 'lot perdu');
        }
    }

    private function rater(MaNews $article, string $motif): void
    {
        $this->rates++;

        if ($this->articles->echecAnalyse($article)) {
            $this->abandonnes++;
        }

        $this->echec("analyse de l'article en échec ({$motif})", ['article' => $article->id, 'essais' => $article->analyse_essais]);
    }

    private function envoyer(): void
    {
        $aEnvoyer = MaNews::query()
            ->where('claude_processed', false)
            ->whereNull('lot_claude')
            ->where('analyse_essais', '<', Articles::ESSAIS_MAX)
            ->orderByDesc('date_publication')
            ->orderByDesc('id')
            ->limit(self::LOT)
            ->get(['id', 'titre', 'resume']);

        if ($aEnvoyer->isEmpty()) {
            $this->info('Aucun article à analyser.');

            return;
        }

        $lotId = $this->claude->creerLot(
            $aEnvoyer->map(fn (MaNews $article): array => DemandeAnalyse::pour($article->id, $article->titre, $article->resume))->all(),
        );
        $this->articles->poserLot($aEnvoyer->pluck('id')->all(), $lotId);
        $this->envoyes = $aEnvoyer->count();
    }
}
