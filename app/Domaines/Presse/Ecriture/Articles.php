<?php

namespace App\Domaines\Presse\Ecriture;

use App\Domaines\Presse\Regles\DatePublication;
use App\Domaines\Presse\Regles\ResultatAnalyse;
use App\Domaines\Presse\Regles\TitreNormalise;
use App\Models\MaNews;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Seul code qui écrit `ma_news` (ADR-010, règle 1 ; ADR-017) : les articles des flux, puis leur
 * analyse et leur SIREN, chacun par ses colonnes. Un article se reconnaît à `(source, external_id)` ;
 * un article nouveau dont le titre normalisé est celui d'un article déjà en base n'entre pas (R76).
 * L'identifiant est celui de l'entrée du flux (`guid`, sinon le lien), non plus `md5(lien)` de l'ancien
 * code : à la bascule (#629), un article déjà en base est reconnu par son titre, compté « déjà en base »
 * et non « mis à jour ».
 */
final class Articles
{
    /** Analyses ratées au bout desquelles un article n'est plus envoyé à Claude. */
    public const ESSAIS_MAX = 3;

    private const COLONNE_EXTERNAL_ID = 255;

    /** @var array<string, true> titres normalisés des articles en base */
    private array $titres = [];

    /**
     * À appeler au début d'un passage : les titres en base se lisent une fois, pas à chaque article.
     */
    public function nouvellePasse(): void
    {
        $this->titres = array_fill_keys(
            array_map(TitreNormalise::de(...), MaNews::query()->toBase()->pluck('titre')->all()),
            true,
        );
    }

    /**
     * Écrit les entrées d'un flux.
     *
     * @param  list<array{id: string, lien: string|null, titre: string|null, resume: string|null, publie_le: CarbonImmutable|null}>  $entrees
     * @return array{ajoutes: int, mis_a_jour: int, doublons: int, illisibles: int, anciens: int}
     */
    public function ecrireFlux(string $source, array $entrees, CarbonImmutable $collecteLe): array
    {
        $compte = ['ajoutes' => 0, 'mis_a_jour' => 0, 'doublons' => 0, 'illisibles' => 0, 'anciens' => 0];
        $identifiants = array_map(fn (array $entree): string => self::identifiant($entree['id']), $entrees);

        /** @var Collection<int, MaNews> $connus */
        $connus = MaNews::query()->where('source', $source)->whereIn('external_id', $identifiants)->get();
        $parIdentifiant = $connus->keyBy('external_id');

        foreach ($entrees as $rang => $entree) {
            if ($entree['titre'] === null || $entree['lien'] === null) {
                $compte['illisibles']++;

                continue;
            }

            $publieLe = DatePublication::choisir($entree['publie_le'], $collecteLe);
            $champs = [
                'url' => $entree['lien'],
                'titre' => mb_substr($entree['titre'], 0, 500),
                'resume' => $entree['resume'] === null ? null : mb_substr($entree['resume'], 0, 2000),
                'date_publication' => $publieLe->toDateString(),
                'fetched_at' => $collecteLe,
            ];
            $article = $parIdentifiant->get($identifiants[$rang]);

            if ($article === null) {
                $titre = TitreNormalise::de($champs['titre']);

                // Un titre sans lettre ni chiffre ne dit rien : il ne se compare pas.
                if ($titre !== '' && isset($this->titres[$titre])) {
                    $compte['doublons']++;

                    continue;
                }

                $article = MaNews::query()->create($champs + ['source' => $source, 'external_id' => $identifiants[$rang]]);
                $parIdentifiant->put($identifiants[$rang], $article);
                $compte['ajoutes']++;
                $compte['anciens'] += DatePublication::estAncien($publieLe, $collecteLe) ? 1 : 0;
            } else {
                // La date reste la plus ancienne vue : un flux sans date, ou qui en annonce une à venir,
                // ne la ferait avancer qu'au jour de chaque collecte (ADR-017, preuve de vente datée).
                $champs['date_publication'] = min($champs['date_publication'], $article->date_publication->toDateString());
                $article->update($champs);
                $compte['mis_a_jour']++;
            }

            $this->titres[TitreNormalise::de($champs['titre'])] = true;
        }

        return $compte;
    }

    /**
     * Pose le lot Claude de ces articles : ils attendent son résultat, et ne repartent dans aucun autre.
     *
     * @param  list<int>  $ids
     */
    public function poserLot(array $ids, string $lotId): void
    {
        MaNews::query()->whereKey($ids)->update(['lot_claude' => $lotId]);
    }

    /**
     * Écrit ce que Claude a lu : l'article est analysé et quitte son lot.
     */
    public function ecrireAnalyse(MaNews $article, ResultatAnalyse $resultat): void
    {
        $article->update([
            'is_relevant' => $resultat->pertinent,
            'type_operation' => $resultat->typeOperation,
            'montant_euros' => $resultat->montantEuros,
            'acheteur' => $resultat->acheteur,
            'cible' => $resultat->cible,
            'ville' => $resultat->ville,
            'secteur' => $resultat->secteur,
            'is_pme' => $resultat->pme,
            'pays_acheteur' => $resultat->paysAcheteur,
            'entreprises_raw' => $resultat->entreprises,
            'claude_processed' => true,
            'lot_claude' => null,
        ]);
    }

    /**
     * Compte une analyse ratée et libère l'article de son lot : il repart au lot suivant. Aucun
     * champ déjà écrit n'est touché (R75).
     *
     * @return bool vrai : c'était le dernier essai, l'article n'est plus envoyé
     */
    public function echecAnalyse(MaNews $article): bool
    {
        $article->update(['analyse_essais' => $article->analyse_essais + 1, 'lot_claude' => null]);

        return $article->analyse_essais >= self::ESSAIS_MAX;
    }

    /**
     * Écrit le SIREN trouvé par le nom de la cible. L'essai est daté aussi : un SIREN de l'ancien code
     * revu ne se reprend pas à chaque passage.
     *
     * @param  array{siren: string, methode: string, confiance: int}  $trouve
     */
    public function ecrireSiren(MaNews $article, array $trouve): void
    {
        $maintenant = CarbonImmutable::now('UTC');

        $article->update([
            'siren' => $trouve['siren'],
            'siren_confidence' => $trouve['confiance'],
            'siren_resolved_at' => $maintenant,
            'siren_essai_le' => $maintenant,
        ]);
    }

    /**
     * Date un essai qui n'a rien trouvé : l'article n'est pas repris avant `NouvelEssai::JOURS`.
     */
    public function dater(MaNews $article): void
    {
        $article->update(['siren_essai_le' => CarbonImmutable::now('UTC')]);
    }

    /**
     * Retire le SIREN d'un article que la règle actuelle ne retrouve pas, et date l'essai.
     */
    public function retirerSiren(MaNews $article): void
    {
        $article->update([
            'siren' => null,
            'siren_confidence' => null,
            'siren_resolved_at' => null,
            'siren_essai_le' => CarbonImmutable::now('UTC'),
        ]);
    }

    /**
     * L'identifiant d'une entrée de flux, tel quel s'il tient dans la colonne, sinon son empreinte.
     */
    private static function identifiant(string $id): string
    {
        return strlen($id) > self::COLONNE_EXTERNAL_ID ? md5($id) : $id;
    }
}
