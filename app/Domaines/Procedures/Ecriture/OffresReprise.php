<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Identite\Regles\Departement;
use App\Domaines\Procedures\Regles\OffreReprise;
use App\Domaines\Procedures\Regles\RattachementOffre;
use App\Models\Company;
use App\Models\OffreReprise as LigneOffre;
use App\Models\SireneEntreprise;
use Carbon\CarbonImmutable;

/**
 * Seul code qui écrit `offres_reprise` (règle 1 de l'ADR-010) : une ligne par fiche d'Actify,
 * réécrite entière à chaque lecture, rattachement compris.
 */
final class OffresReprise
{
    /**
     * @return string|null méthode du rattachement ; null : offre non rattachée
     */
    public static function ecrire(OffreReprise $offre, CarbonImmutable $modifieeLe): ?string
    {
        $rattachement = self::rattacher($offre->titre, $offre->codePostal);

        // Textes bornés à leur colonne : en mode strict, un texte trop long refuserait la ligne, et la
        // fiche, en tête des plus récentes, serait refusée à chaque passage.
        LigneOffre::query()->updateOrCreate(['adresse' => $offre->adresse], [
            'reference' => self::borner($offre->reference, 60),
            'titre' => self::borner($offre->titre, 255),
            'statut' => self::borner($offre->statut, 60),
            'publiee_le' => $offre->publieeLe,
            'offres_avant_le' => $offre->offresAvantLe,
            'chiffre_affaires' => self::borner($offre->chiffreAffaires, 60),
            'effectif' => self::borner($offre->effectif, 60),
            'code_postal' => $offre->codePostal,
            'commune' => self::borner($offre->commune, 100),
            'siren' => $rattachement['siren'] ?? null,
            'rattachement' => $rattachement['methode'] ?? null,
            'modifiee_le' => $modifieeLe,
            'lue_le' => CarbonImmutable::now('UTC'),
        ]);

        return $rattachement['methode'] ?? null;
    }

    /**
     * Refait le rattachement d'une offre déjà lue, sans relire sa fiche : les entreprises en
     * procédure et le stock SIRENE changent après la lecture.
     *
     * @return bool vrai si le rattachement a changé
     */
    public static function rattacherDeNouveau(LigneOffre $ligne): bool
    {
        $rattachement = self::rattacher($ligne->titre, $ligne->code_postal);

        $ligne->siren = $rattachement['siren'] ?? null;
        $ligne->rattachement = $rattachement['methode'] ?? null;

        if (! $ligne->isDirty()) {
            return false;
        }

        $ligne->save();

        return true;
    }

    /**
     * @return ($texte is null ? null : string)
     */
    private static function borner(?string $texte, int $longueur): ?string
    {
        return $texte === null ? null : mb_substr($texte, 0, $longueur);
    }

    /**
     * @return array{siren: string, methode: string}|null
     */
    private static function rattacher(string $titre, ?string $codePostal): ?array
    {
        $departement = Departement::de(null, $codePostal);

        if ($codePostal === null || $departement === null) {
            return null;
        }

        return RattachementOffre::rattacher(
            $titre,
            // Le département borne la lecture par l'index `(departement, famille)` ; aucun index ne porte le code postal.
            fn (): iterable => SireneEntreprise::query()
                ->where('departement', $departement)
                ->where('code_postal', $codePostal)
                ->toBase()
                ->select(['siren', 'raison_sociale', 'sigle', 'enseigne'])
                ->cursor()
                ->map(fn (object $ligne): array => [
                    'siren' => (string) $ligne->siren,
                    'noms' => [$ligne->raison_sociale, $ligne->sigle, $ligne->enseigne],
                ]),
            fn (): iterable => Company::query()
                ->where('is_target', true)
                ->where('departement', $departement)
                ->toBase()
                ->select(['siren', 'name'])
                ->cursor()
                ->map(fn (object $ligne): array => ['siren' => (string) $ligne->siren, 'noms' => [$ligne->name]]),
        );
    }
}
