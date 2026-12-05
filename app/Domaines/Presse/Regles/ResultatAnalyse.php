<?php

namespace App\Domaines\Presse\Regles;

/**
 * Ce que Claude a lu d'un article (R75, ADR-017) : un résultat qui n'est pas un objet JSON à la
 * pertinence booléenne est illisible, et n'écrit rien. Une valeur d'un autre champ qui n'a pas la
 * forme attendue est vide, comme une information que l'article ne donne pas.
 */
final readonly class ResultatAnalyse
{
    public const TYPES_OPERATION = ['acquisition', 'fusion', 'cession', 'rachat', 'prise_participation', 'reprise', 'levee_fonds'];

    private const ENTREPRISES_MAX = 20;

    /**
     * @param  string|null  $entreprises  les noms cités, en JSON
     */
    private function __construct(
        public bool $pertinent,
        public ?string $typeOperation,
        public ?int $montantEuros,
        public ?string $acheteur,
        public ?string $cible,
        public ?string $ville,
        public ?string $secteur,
        public ?bool $pme,
        public ?string $paysAcheteur,
        public ?string $entreprises,
    ) {}

    /**
     * @param  array<array-key, mixed>  $message  le champ `result.message` d'une ligne de résultats réussie
     * @return self|null null : aucun texte, ou un texte qui n'est pas l'objet attendu
     */
    public static function lire(array $message): ?self
    {
        $lu = self::objet(self::texte($message));

        if ($lu === null || ! is_bool($lu['is_relevant'] ?? null)) {
            return null;
        }

        $type = $lu['type_operation'] ?? null;
        $pme = $lu['is_pme'] ?? null;

        return new self(
            $lu['is_relevant'],
            is_string($type) && in_array($type, self::TYPES_OPERATION, true) ? $type : null,
            self::montant($lu['montant_euros'] ?? null),
            self::borner($lu['acheteur'] ?? null, 200),
            self::borner($lu['cible'] ?? null, 200),
            self::borner($lu['ville'] ?? null, 100),
            self::borner($lu['secteur'] ?? null, 100),
            is_bool($pme) ? $pme : null,
            self::borner($lu['pays_acheteur'] ?? null, 50),
            self::entreprises($lu['entreprises'] ?? null),
        );
    }

    /**
     * @param  array<array-key, mixed>  $message
     */
    private static function texte(array $message): ?string
    {
        $contenu = $message['content'] ?? null;

        foreach (is_array($contenu) ? $contenu : [] as $bloc) {
            if (is_array($bloc) && ($bloc['type'] ?? null) === 'text' && is_string($bloc['text'] ?? null)) {
                return $bloc['text'];
            }
        }

        return null;
    }

    /**
     * Claude entoure parfois le JSON de balises markdown : elles se retirent avant la lecture.
     *
     * @return array<string, mixed>|null
     */
    private static function objet(?string $texte): ?array
    {
        if ($texte === null) {
            return null;
        }

        $texte = trim($texte);

        if (str_starts_with($texte, '```')) {
            $texte = trim((string) preg_replace(['/^```\w*\s*/', '/\s*```$/'], '', $texte));
        }

        $lu = json_decode($texte, true);

        return is_array($lu) && ! array_is_list($lu) ? $lu : null;
    }

    private static function montant(mixed $valeur): ?int
    {
        if (is_float($valeur) && is_finite($valeur) && $valeur >= 0 && $valeur < PHP_INT_MAX) {
            return (int) round($valeur);
        }

        return is_int($valeur) && $valeur >= 0 ? $valeur : null;
    }

    private static function borner(mixed $valeur, int $longueur): ?string
    {
        $texte = is_string($valeur) ? trim($valeur) : '';

        return $texte === '' ? null : mb_substr($texte, 0, $longueur);
    }

    private static function entreprises(mixed $valeur): ?string
    {
        if (! is_array($valeur)) {
            return null;
        }

        $noms = [];

        foreach ($valeur as $nom) {
            $nom = self::borner($nom, 200);

            if ($nom !== null) {
                $noms[] = $nom;
            }
        }

        $noms = array_slice(array_values(array_unique($noms)), 0, self::ENTREPRISES_MAX);

        return $noms === [] ? null : (string) json_encode($noms, JSON_UNESCAPED_UNICODE);
    }
}
