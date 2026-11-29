<?php

namespace App\Domaines\Dirigeants\Ecriture;

use App\Domaines\Commun\AppelsExternes\Annuaire\ChercherEntreprises;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Dirigeants\Regles\Mandat;
use App\Domaines\Dirigeants\Regles\RolesDirigeant;
use App\Models\CompanyOfficer;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Complète les dirigeants d'un SIREN sans mandat `rne` par la Recherche d'entreprises (ADR-015) :
 * des lignes entières, reconnues par `dirigeants_source` = `recherche_entreprises`, sans date
 * d'effet ; jamais une colonne d'une ligne `rne`. Un passage du RNE qui rend des mandats les remplace.
 */
final class ComplementDirigeants
{
    public const SOURCE = 'recherche_entreprises';

    private const PERSONNE_MORALE = 'personne morale';

    public function __construct(private readonly Porte $porte) {}

    /**
     * @return int|null le nombre de mandats lus (0 : aucun dirigeant, ou un SIREN qui a déjà un mandat rne) ;
     *                  null : la Recherche d'entreprises ne connaît pas ce SIREN. Un essai sans mandat est daté.
     *
     * @throws SirenInvalide
     * @throws EchecAppelExterne
     */
    public function completer(string $siren, CarbonInterface $le): ?int
    {
        $siren = Rattachement::valider($siren);

        if (CompanyOfficer::query()->where('siren', $siren)->where('dirigeants_source', EcritureDirigeants::SOURCE)->exists()) {
            return 0;
        }

        $resultat = $this->resultat($siren);

        if ($resultat === null) {
            EssaisDirigeants::annuaireEssaye($siren, $le);

            return null;
        }

        $mandats = $this->mandats($resultat['dirigeants'] ?? null);
        $entrepriseId = Rattachement::correspondances([$siren])[$siren] ?? null;

        DB::transaction(fn () => MandatsDuSiren::synchroniser($siren, $entrepriseId, self::SOURCE, $mandats, $le));

        if ($mandats === []) {
            EssaisDirigeants::annuaireEssaye($siren, $le);
        }

        return count($mandats);
    }

    /**
     * Le résultat dont le SIREN est celui demandé : une recherche plein texte peut en rendre un autre.
     *
     * @return array<string, mixed>|null
     *
     * @throws EchecAppelExterne
     */
    private function resultat(string $siren): ?array
    {
        foreach (ChercherEntreprises::resultats($this->porte, $siren, 1) as $resultat) {
            if (($resultat['siren'] ?? null) === $siren) {
                return $resultat;
            }
        }

        return null;
    }

    /**
     * @return list<Mandat>
     */
    private function mandats(mixed $dirigeants): array
    {
        $mandats = [];

        foreach (is_array($dirigeants) ? $dirigeants : [] as $dirigeant) {
            if (! is_array($dirigeant)) {
                continue;
            }

            $qualite = $this->texte($dirigeant['qualite'] ?? null) ?? RolesDirigeant::LIBELLE_INCONNU;
            $naissance = $this->texte($dirigeant['date_de_naissance'] ?? null);

            if (($dirigeant['type_dirigeant'] ?? null) === self::PERSONNE_MORALE) {
                $denomination = $this->texte($dirigeant['denomination'] ?? null);

                if ($denomination !== null) {
                    $mandats[] = Mandat::complement($denomination, [], $qualite, null, Mandat::PERSONNE_MORALE);
                }

                continue;
            }

            $nom = $this->texte($dirigeant['nom'] ?? null);
            $prenoms = $this->texte($dirigeant['prenoms'] ?? null);

            if ($nom !== null) {
                $mandats[] = Mandat::complement($nom, $prenoms === null ? [] : [$prenoms], $qualite, $naissance);
            }
        }

        return $mandats;
    }

    private function texte(mixed $valeur): ?string
    {
        return is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null;
    }
}
