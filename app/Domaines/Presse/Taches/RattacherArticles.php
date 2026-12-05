<?php

namespace App\Domaines\Presse\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Rattachement\SirenParLeNom;
use App\Domaines\Commun\Regles\NouvelEssai;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Regles\Departement;
use App\Domaines\Presse\Ecriture\Articles;
use App\Models\MaNews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Cherche le SIREN de la cible des articles pertinents, par son nom (R86, #521, ADR-017), sans rien
 * demander à Claude : le nom et la ville sont déjà écrits par l'analyse. Sont repris, les plus récemment
 * publiés d'abord, les articles sans SIREN dont l'essai est absent ou date de plus de `NouvelEssai::JOURS`
 * jours, et ceux dont le SIREN, écrit par l'ancien code, est au seuil de confiance de la recherche et
 * n'a pas encore été revu. Une panne arrête le passage : les articles non essayés ne sont pas datés et
 * reviennent au passage suivant.
 */
final class RattacherArticles extends Tache
{
    public const NOM = 'presse:rattacher';

    protected $signature = self::NOM.' {--limite=200 : nombre d\'articles essayés au plus par passage}';

    protected $description = 'Cherche le SIREN de la cible des articles de presse pertinents, par son nom';

    public function __construct(
        private readonly SirenParLeNom $siren,
        private readonly Articles $articles,
    ) {
        parent::__construct();
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $comptes = ['trouves' => 0, 'sans_siren' => 0, 'revus_trouves' => 0, 'revus_retires' => 0];
        $echecsDeSuite = 0;

        foreach ($this->aEssayer()->limit($limite)->get() as $article) {
            $revu = $article->siren !== null;

            try {
                $trouve = $this->siren->chercher((string) $article->cible, null, Departement::duTexte($article->ville));
            } catch (EchecAppelExterne $panne) {
                // `chercher()` ne lève que pour une panne du service : insister ne ferait que la prolonger.
                $this->echec($panne, ['article' => $article->id]);
                $this->warn('Arrêt : service en panne.');

                break;
            } catch (Throwable $erreur) {
                $this->echec($erreur, ['article' => $article->id]);

                if (++$echecsDeSuite >= self::ECHECS_DE_SUITE_MAX) {
                    $this->warn('Arrêt après '.self::ECHECS_DE_SUITE_MAX.' échecs de suite.');

                    break;
                }

                continue;
            }

            $echecsDeSuite = 0;

            if ($trouve !== null) {
                $this->articles->ecrireSiren($article, $trouve);
                $comptes[$revu ? 'revus_trouves' : 'trouves']++;
            } elseif ($revu) {
                $this->articles->retirerSiren($article);
                $comptes['revus_retires']++;
            } else {
                $this->articles->dater($article);
                $comptes['sans_siren']++;
            }

            $this->traite();
        }

        $this->line("SIREN trouvés : {$comptes['trouves']}");
        $this->line("cibles sans SIREN, essai daté : {$comptes['sans_siren']}");
        $this->line("SIREN de l'ancien code au seuil, confirmés ou changés : {$comptes['revus_trouves']}");
        $this->line("SIREN de l'ancien code au seuil, retirés : {$comptes['revus_retires']}");
    }

    /**
     * @return Builder<MaNews> les plus récemment publiés d'abord, `id` en départage
     */
    private function aEssayer(): Builder
    {
        $nouvelEssaiDepuis = NouvelEssai::depuis(Date::now('UTC'));

        return MaNews::query()
            ->where('is_relevant', true)
            ->where('cible', '<>', '')
            ->where(fn (Builder $articles): Builder => $articles
                ->where(fn (Builder $sansSiren): Builder => $sansSiren
                    ->whereNull('siren')
                    ->where(fn (Builder $essai): Builder => $essai->whereNull('siren_essai_le')->orWhere('siren_essai_le', '<', $nouvelEssaiDepuis)))
                ->orWhere(fn (Builder $auSeuil): Builder => $auSeuil
                    ->where('siren_confidence', '<=', SirenParLeNom::CONFIANCE_RECHERCHE)
                    ->whereNull('siren_essai_le')))
            ->orderByDesc('date_publication')
            ->orderByDesc('id');
    }
}
