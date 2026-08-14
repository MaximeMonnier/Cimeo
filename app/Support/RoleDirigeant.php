<?php

namespace App\Support;

/**
 * Fonction d'un dirigeant — correspondance code INPI → libellé, et règle d'affichage.
 *
 * ⚠️ `company_officers.role` est **hétérogène selon la source d'enrichissement** : libellé en clair
 *    via Pappers (« Gérant », « Entrepreneur individuel »), code catégorie INPI via l'import RNE
 *    (« 30 », « 73 »…). Mesuré en base : sur les 43 391 dirigeants datés, les valeurs les plus
 *    fréquentes sont des CODES (30 → 14 048, 73 → 12 999, 40 → 8 897).
 *
 * La table de correspondance vivait en `protected`-adjacent dans `InpiEnrichmentService`, donc
 * inaccessible sans instancier un service qui construit un connecteur Saloon vers l'API INPI.
 * `CarteController` en avait besoin pour une simple traduction à l'affichage : coupler le
 * contrôleur de la page d'accueil à un service d'enrichissement pour cela n'avait pas de sens.
 * Même intention que `TrancheEffectif`, qui a sorti `mapEffectifTranche()` d'`AnnuaireEntreprisesService`.
 */
final class RoleDirigeant
{
    /**
     * Codes de rôle INPI connus.
     *
     * ⚠️ Volontairement partielle. Les codes 73, 29, 53, 75, 99, 72, 71 sont fréquents en base mais
     *    leur signification n'est pas documentée de façon fiable — les deviner produirait un libellé
     *    faux, pire qu'une absence. `label()` les masque plutôt que d'inventer.
     */
    private const CODES = [
        '30' => 'Président',
        '40' => 'Directeur Général',
        '50' => 'Gérant',
        '60' => 'Administrateur',
        '66' => 'Président du CA',
        '67' => 'Gérant',
    ];

    /** Repli des codes inconnus — fourre-tout, sans valeur informative sous un nom de dirigeant. */
    public const FALLBACK = 'Dirigeant';

    /**
     * Code INPI → libellé, avec repli sur « Dirigeant ».
     * Conserve le contrat historique d'`InpiEnrichmentService::mapRoleCode()`, qui persiste cette
     * valeur dans `bodacc_scan.fonction_dirigeant` : ne jamais lui faire renvoyer `null`.
     */
    public static function fromCode(string $code): string
    {
        return self::CODES[$code] ?? self::FALLBACK;
    }

    /**
     * Libellé destiné à l'AFFICHAGE, ou null quand il n'apprendrait rien.
     *
     * Trois cas : vide → null ; déjà un libellé (source Pappers) → tel quel ; code numérique →
     * traduit s'il est connu, **masqué sinon** (un « 73 » nu sous un nom de dirigeant est du bruit,
     * et « Dirigeant » n'en dit pas davantage). Même parti pris que `legal_form` sur les reprises,
     * où un code catégorie juridique INSEE brut est remplacé par `null`.
     */
    public static function label(?string $role): ?string
    {
        $role = trim((string) $role);

        if ($role === '') {
            return null;
        }

        if (! ctype_digit($role)) {
            return $role;
        }

        $label = self::fromCode($role);

        return $label === self::FALLBACK ? null : $label;
    }
}
