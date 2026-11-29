<?php

namespace App\Domaines\Dirigeants\Comparaison;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Rne\ClientRne;
use App\Domaines\Commun\AppelsExternes\Rne\CoupureRne;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Domaines\Dirigeants\Regles\DirigeantPrincipal;
use App\Domaines\Dirigeants\Regles\FicheMalFormee;
use App\Domaines\Dirigeants\Regles\FicheRne;
use App\Models\Company;
use App\Models\CompanyOfficer;
use Illuminate\Support\Facades\Date;

/**
 * Compare, cible par cible, le dirigeant que l'ancien code a écrit à celui que le nouveau écrirait
 * d'après la fiche du RNE (ADR-011, ADR-015). L'échantillon est pris parmi les cibles dont un
 * mandat vient des anciennes sources, et plafonné sous la coupure de l'INPI (vers 250 appels,
 * #470) : `domaines:comparer dirigeants` lit au plus 200 fiches, quel que soit `--echantillon`.
 * Les écarts attendus sont ceux des réparations R31, R34 et R35 : le liquidateur ou le plus âgé
 * retenu à la place du dirigeant principal, une fonction en code, une date de naissance implausible.
 */
final class ComparaisonDirigeants implements Comparable
{
    private const ECHANTILLON_MAX = 200;

    /** Sources de l'ancien code dont un mandat fait entrer une cible dans l'échantillon. */
    private const SOURCES_ANCIENNES = ['annuaire', 'inpi', 'inpi_formalites'];

    /** Colonne qui compte, à part et sans écart, les SIREN que le RNE ignore. */
    private const INTROUVABLE = 'rne_introuvable';

    public function __construct(private readonly ClientRne $client) {}

    /**
     * Le SIREN se valide ici : sa clé de Luhn ne s'exprime pas en SQL portable.
     *
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        $cibles = Company::query()
            ->select(['id', 'siren'])
            ->where('is_target', true)
            ->where('siren', '<>', '')
            ->whereIn('siren', CompanyOfficer::query()->select('siren')->whereNotNull('siren')->whereIn('source', self::SOURCES_ANCIENNES))
            ->inRandomOrder()
            ->cursor();

        $cles = [];

        foreach ($cibles as $cible) {
            try {
                Rattachement::valider((string) $cible->siren);
            } catch (SirenInvalide) {
                continue;
            }

            $cles[] = $cible->id;

            if (count($cles) >= min($echantillon, self::ECHANTILLON_MAX)) {
                break;
            }
        }

        return $cles;
    }

    /**
     * Le dirigeant que retenait l'ancien code : le plus âgé des mandats actifs datés.
     *
     * @return array<string, string|null>
     */
    public function ancien(int|string $cle): array
    {
        $entreprise = Company::query()->findOrFail($cle);
        $plusAge = CompanyOfficer::query()
            ->where('siren', $entreprise->siren)
            ->where('is_active', true)
            ->whereNotNull('birth_date')
            ->orderBy('birth_date')
            ->orderBy('id')
            ->first();

        return $this->valeurs($plusAge, $entreprise->capital) + [self::INTROUVABLE => '0'];
    }

    /**
     * @return FicheRne|null null : le RNE ignore ce SIREN
     *
     * @throws EchecAppelExterne
     * @throws FicheMalFormee
     */
    public function preparer(int|string $cle): ?FicheRne
    {
        $siren = Rattachement::valider((string) Company::query()->whereKey($cle)->valueOrFail('siren'));

        try {
            $reponse = $this->client->fiche($siren);
        } catch (CoupureRne $coupure) {
            // Le banc s'arrête après trois pannes de suite d'un service : une coupure en est une.
            throw new EchecAppelExterne(ClientRne::SERVICE, null, 'coupure du RNE', $coupure);
        }

        return $reponse === null ? null : FicheRne::depuis($reponse);
    }

    /**
     * @param  FicheRne|null  $prepare
     * @return array<string, string|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        if ($prepare === null) {
            return [...$this->ancien($cle), self::INTROUVABLE => '1'];
        }

        $entreprise = Company::query()->findOrFail($cle);

        EcritureDirigeants::ecrire((string) $entreprise->siren, $prepare, Date::now());

        $mandats = CompanyOfficer::query()->where('siren', $entreprise->siren)->where('is_active', true);

        return $this->valeurs(
            DirigeantPrincipal::parmi($mandats->get()),
            Company::query()->whereKey($cle)->value('capital'),
        ) + [self::INTROUVABLE => '0'];
    }

    /**
     * @return array<string, string|null>
     */
    private function valeurs(?CompanyOfficer $dirigeant, ?int $capital): array
    {
        return [
            'dirigeant_nom' => $dirigeant?->name,
            'dirigeant_fonction' => $dirigeant?->role,
            'dirigeant_naissance' => $dirigeant?->birth_date?->format('Y-m'),
            'capital' => $capital === null ? null : (string) $capital,
        ];
    }
}
