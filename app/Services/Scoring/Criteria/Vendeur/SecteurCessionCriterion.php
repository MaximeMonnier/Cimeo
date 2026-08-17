<?php

namespace App\Services\Scoring\Criteria\Vendeur;

use App\Services\NafService;

class SecteurCessionCriterion implements VendeurCriterionInterface
{
    use IsBaseCriterion;

    /**
     * ⚠️ Ces listes ne contenaient que 4 familles RÉELLES sur 9.
     *
     * Les 5 autres — « Commerce de détail », « Industrie manufacturière », « Commerce de gros »,
     * « Construction & BTP » (inversé), « Santé & Action sociale » — ne correspondaient à aucune
     * clé de `config/naf.php` : `in_array()` strict ne matchait jamais, donc commerce, industrie,
     * BTP et santé tombaient au plancher 3/10 au lieu de 10 ou 6.
     *
     * Traduites TELLES QUELLES en slugs, branches mortes supprimées : le score de chaque SIREN
     * est inchangé. **Rétablir ces 5 secteurs est une décision produit** — elle changerait le
     * score de dizaines de milliers de vendeurs et le classement de la page Vendeurs.
     */
    private const HIGH_CESSION_FAMILLES = [
        // ⚠️ Toute famille éclatée doit voir ses FILLES reprendre sa place ici, sinon le score de
        //    chaque SIREN concerné tombe de 10 à 3 sans que rien ne le signale — `in_array` strict
        //    ne lève pas sur une branche morte. C'est déjà arrivé cinq fois dans ce fichier.
        //    Éclatements repris : `restauration_chr` (→ hôtellerie + restauration), puis la
        //    division 56 (→ traditionnelle + rapide + débits de boissons + le résiduel).
        'restauration_traditionnelle',
        'restauration_rapide',
        'debits_boissons',
        'restauration',
        'hotellerie',
        'immobilier',
    ];

    private const MEDIUM_CESSION_FAMILLES = [
        'services_entreprises',
        'transport_logistique',
    ];

    public function __construct(
        protected NafService $nafService,
    ) {}

    public function getName(): string
    {
        return 'secteur_cession';
    }

    public function evaluate(array $data): array
    {
        $codeNaf = $data['code_naf'] ?? null;

        if (! $codeNaf) {
            return ['score' => 3, 'max' => 10, 'details' => 'Secteur NAF inconnu — score neutre'];
        }

        $slug   = $this->nafService->familleSlug($codeNaf);
        $nom    = $this->nafService->familleLabel($slug);

        if (in_array($slug, self::HIGH_CESSION_FAMILLES, true)) {
            return ['score' => 10, 'max' => 10, 'details' => "Secteur {$nom} — forte activité de cession historique"];
        }

        if (in_array($slug, self::MEDIUM_CESSION_FAMILLES, true)) {
            return ['score' => 6, 'max' => 10, 'details' => "Secteur {$nom} — activité de cession modérée"];
        }

        $label = $this->nafService->shortLabel($codeNaf);

        return ['score' => 3, 'max' => 10, 'details' => "Secteur {$label} — faible activité de cession historique"];
    }
}
