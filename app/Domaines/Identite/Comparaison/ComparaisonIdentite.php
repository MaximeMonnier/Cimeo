<?php

namespace App\Domaines\Identite\Comparaison;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Insee\LireIdentite;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Domaines\Identite\Regles\IdentiteSirene;
use App\Domaines\Identite\Regles\ValeurDiffusee;
use App\Models\Company;
use Illuminate\Support\Facades\Date;

/**
 * Compare, entreprise par entreprise, l'identité que l'ancien code a écrite dans `companies` à
 * celle que le nouveau écrirait d'après l'API Sirene (ADR-011, ADR-013). Un écart voulu par
 * l'ADR-013 se compte sous sa colonne suivie de son étiquette (`legal_form · R22 …`) : l'étiquette
 * se lit sur l'ancienne valeur, la même pour l'ancien et le nouveau, pour que les deux se comparent.
 * Elle dit qu'un écart est attendu, pas que la nouvelle valeur est juste : ses exemples se relisent.
 */
final class ComparaisonIdentite implements Comparable
{
    private const COLONNES = [
        'name', 'legal_form', 'category', 'creation_date', 'naf_code',
        'ape_label', 'status', 'address', 'postal_code', 'city',
    ];

    /** Valeurs de `statutDiffusionUniteLegale` que l'ancien code écrivait dans `status`. */
    private const DIFFUSIONS = ['O', 'P'];

    /** Colonne qui compte, à part et sans écart, les SIREN introuvables à l'INSEE. */
    private const INTROUVABLE = 'sirene_introuvable';

    public function __construct(private readonly Porte $porte) {}

    /**
     * Le SIREN se valide ici, sa clé de Luhn ne s'exprimant pas en SQL portable. Un tirage par
     * manque à combler, sans les lignes déjà tirées : un SIREN mal formé est rare, le second
     * tirage aussi.
     *
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        $tirees = [];
        $retenues = [];

        do {
            $lot = Company::query()
                ->select(['id', 'siren'])
                ->where('siren', '<>', '')
                ->whereKeyNot($tirees)
                ->inRandomOrder()
                ->limit($echantillon - count($retenues))
                ->get();

            foreach ($lot as $entreprise) {
                $tirees[] = $entreprise->id;

                try {
                    Rattachement::valider((string) $entreprise->siren);
                    $retenues[] = $entreprise->id;
                } catch (SirenInvalide) {
                    continue;
                }
            }
        } while ($lot->isNotEmpty() && count($retenues) < $echantillon);

        return $retenues;
    }

    /**
     * @return array<string, string|null>
     */
    public function ancien(int|string $cle): array
    {
        $anciennes = $this->valeurs($cle);

        return $this->etiqueter($anciennes, $anciennes) + [self::INTROUVABLE => '0'];
    }

    /**
     * Les anciennes valeurs se relisent avant l'appel, qui peut attendre la limite de débit : les
     * étiquettes de `nouveau()` en viennent, comme celles d'`ancien()`, lu juste avant.
     *
     * @return array{anciennes: array<string, string|null>, variables: array<string, mixed>|null} variables INSEE à plat, null si le SIREN est introuvable
     *
     * @throws EchecAppelExterne
     * @throws SirenInvalide
     */
    public function preparer(int|string $cle): array
    {
        $anciennes = $this->valeurs($cle);
        $siren = Rattachement::valider((string) Company::query()->whereKey($cle)->valueOrFail('siren'));
        $identite = LireIdentite::lire($this->porte, $siren);

        return [
            'anciennes' => $anciennes,
            'variables' => $identite === null ? null : IdentiteSirene::depuisApi($identite['uniteLegale'], $identite['etablissement']),
        ];
    }

    /**
     * Écrit par la règle de mise à jour du nouveau code, puis relit la ligne : une colonne absente
     * de la réponse garde la valeur stockée, comme après la bascule.
     *
     * @param  array{anciennes: array<string, string|null>, variables: array<string, mixed>|null}  $prepare
     * @return array<string, string|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        if ($prepare['variables'] === null) {
            return $this->etiqueter($prepare['anciennes'], $prepare['anciennes']) + [self::INTROUVABLE => '1'];
        }

        $maintenant = Date::now();
        IdentiteEntreprise::mettreAJour(Company::query()->findOrFail($cle), IdentiteSirene::colonnes($prepare['variables'], $maintenant), $maintenant);

        return $this->etiqueter($prepare['anciennes'], $this->valeurs($cle)) + [self::INTROUVABLE => '0'];
    }

    /**
     * Valeurs telles qu'en base, sans les conversions du modèle.
     *
     * @return array<string, string|null>
     */
    private function valeurs(int|string $cle): array
    {
        $attributs = Company::query()->findOrFail($cle)->getAttributes();

        return array_map(
            fn (string $colonne): ?string => isset($attributs[$colonne]) ? (string) $attributs[$colonne] : null,
            array_combine(self::COLONNES, self::COLONNES),
        );
    }

    /**
     * @param  array<string, string|null>  $anciennes
     * @param  array<string, string|null>  $valeurs
     * @return array<string, string|null>
     */
    private function etiqueter(array $anciennes, array $valeurs): array
    {
        $etiquetees = [];

        foreach ($valeurs as $colonne => $valeur) {
            $etiquette = $this->etiquette($colonne, $anciennes[$colonne]);
            $etiquetees[$etiquette === null ? $colonne : "{$colonne} · {$etiquette}"] = $valeur;
        }

        return $etiquetees;
    }

    /**
     * La cause, dans l'ADR-013, de l'écart qu'une ancienne valeur doit montrer, s'il y en a une.
     */
    private function etiquette(string $colonne, ?string $ancienne): ?string
    {
        $vide = $ancienne === null || trim($ancienne) === '';

        if (! $vide && ValeurDiffusee::lire($ancienne) === null) {
            return 'R24 valeur non diffusée';
        }

        return match ($colonne) {
            'name' => $vide || mb_strtoupper(trim((string) $ancienne)) === 'N/A' ? 'R23 R1 nom vide ou N/A' : null,
            'legal_form' => ! $vide && preg_match('/^\d{4}$/', (string) $ancienne) !== 1 ? 'R22 libellé au lieu du code' : null,
            'status' => in_array($ancienne, self::DIFFUSIONS, true) ? 'R22 diffusion au lieu de l\'état' : null,
            'creation_date' => ! $vide && $this->dateRejetee((string) $ancienne) ? 'R25 date aberrante' : null,
            'address', 'postal_code', 'city' => $vide ? 'R21 vide' : null,
            'ape_label' => $vide ? 'libellé vide' : null,
            default => null,
        };
    }

    /**
     * Une date que `IdentiteSirene::colonnes()` viderait (avant sa borne `DATE_MIN`, ou après le jour de l'écriture).
     */
    private function dateRejetee(string $date): bool
    {
        return IdentiteSirene::colonnes(['dateCreationUniteLegale' => $date], Date::now())['creation_date'] === null;
    }
}
