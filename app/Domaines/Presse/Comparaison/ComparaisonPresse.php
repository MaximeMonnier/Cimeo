<?php

namespace App\Domaines\Presse\Comparaison;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Commun\Rattachement\SirenParLeNom;
use App\Domaines\Identite\Regles\Departement;
use App\Models\MaNews;

/**
 * Compare, article par article, le SIREN que l'ancien code a écrit à celui que `SirenParLeNom`
 * trouverait sur la cible et la ville déjà stockées (ADR-011, ADR-017). Seul le SIREN se compare :
 * la pertinence et l'opération viennent de lots asynchrones, dont la consigne et le modèle sont
 * repris tels quels. L'ancien code ne gardait un SIREN qu'à 70 de confiance ou plus et sans
 * département ; les écarts attendus sont ceux de cette différence, et des cibles que l'ancien code
 * n'avait jamais essayées.
 */
final class ComparaisonPresse implements Comparable
{
    public function __construct(private readonly SirenParLeNom $siren) {}

    /**
     * Des articles pertinents déjà analysés, à cible nommée. Chaque clé coûte une recherche : la
     * taille de l'échantillon suffit à la borner.
     *
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        return MaNews::query()
            ->where('is_relevant', true)
            ->where('claude_processed', true)
            ->where('cible', '<>', '')
            ->inRandomOrder()
            ->limit($echantillon)
            ->pluck('id')
            ->all();
    }

    /**
     * @return array<string, string|null>
     */
    public function ancien(int|string $cle): array
    {
        return ['siren' => MaNews::query()->findOrFail($cle)->siren];
    }

    /**
     * @return array{siren: string, methode: string, confiance: int}|null null : aucun SIREN trouvé
     *
     * @throws EchecAppelExterne
     */
    public function preparer(int|string $cle): ?array
    {
        $article = MaNews::query()->findOrFail($cle);

        return $this->siren->chercher((string) $article->cible, null, Departement::duTexte($article->ville));
    }

    /**
     * @param  array{siren: string, methode: string, confiance: int}|null  $prepare
     * @return array<string, string|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        return ['siren' => $prepare['siren'] ?? null];
    }
}
