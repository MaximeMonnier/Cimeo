<?php

namespace App\Domaines\Procedures\Regles;

use App\Models\BodaccAnnouncement;
use Carbon\CarbonInterface;

/**
 * Les raisons de difficulté que révèlent les annonces de procédure d'une entreprise, datées de la
 * parution de la première annonce qui les porte (ADR-012).
 */
final class RaisonsDifficulte
{
    private const SOURCE = 'bodacc_annonce';

    private const CONFIANCES = ['phrases' => 0.95, 'mots' => 0.75];

    private const LONGUEUR_EXTRAIT = 200;

    private const MARGE_AVANT_LE_MOT = 60;

    /**
     * « cessation des paiements », qui définit la procédure, ne donne pas `insolvency`.
     *
     * @var array<string, array{phrases: list<string>, mots: list<string>}>
     */
    private const MOTS = [
        'insolvency' => [
            'phrases' => [],
            'mots' => ['insolvabilité', 'insolvable'],
        ],
        'liquidity_crisis' => [
            'phrases' => [
                'difficultés de trésorerie',
                'tensions de trésorerie',
                'crise de liquidité',
                'difficultés financières graves',
            ],
            'mots' => ['trésorerie insuffisante', 'liquidités insuffisantes', 'besoin en fonds de roulement'],
        ],
        'debt_burden' => [
            'phrases' => [
                'passif exigible',
                "passif excède l'actif",
                'dettes exigibles',
                'endettement excessif',
                'surendettement',
            ],
            'mots' => ['endettement', 'passif supérieur'],
        ],
        'operational_failure' => [
            'phrases' => [
                'exploitation déficitaire',
                "perte d'exploitation",
                'résultat déficitaire',
                "pertes d'exploitation",
                "défaillance d'exploitation",
            ],
            'mots' => ["déficit d'exploitation", 'activité déficitaire', 'activité insuffisante'],
        ],
        'market_loss' => [
            'phrases' => [
                'perte de marchés',
                'perte de clients',
                "baisse du chiffre d'affaires",
                "chiffre d'affaires en baisse",
            ],
            'mots' => ['perte de marché', 'contraction du marché'],
        ],
        'fraud' => [
            'phrases' => ['abus de biens sociaux', 'détournement de fonds', 'malversation', 'abus de confiance'],
            'mots' => ['fraude', 'détournement', 'escroquerie'],
        ],
    ];

    /**
     * @param  iterable<BodaccAnnouncement>  $annonces
     * @return list<array{reason: string, confidence: float, source_type: string, source_excerpt: string, detected_date: CarbonInterface|null}>
     */
    public static function detecter(iterable $annonces): array
    {
        $raisons = [];

        foreach (EtatProcedure::annoncesDeLaFamille($annonces) as $annonce) {
            $texte = (string) $annonce->content;
            $texteCompare = NatureJugement::normaliser($texte);

            foreach (self::MOTS as $raison => $mots) {
                $trouve = self::chercher($texteCompare, $mots);

                if ($trouve === null) {
                    continue;
                }

                [$mot, $confiance] = $trouve;

                $raisons[$raison] ??= [
                    'reason' => $raison,
                    'confidence' => $confiance,
                    'source_type' => self::SOURCE,
                    'source_excerpt' => self::extrait($texte, $mot),
                    'detected_date' => $annonce->date,
                ];
                $raisons[$raison]['confidence'] = max($raisons[$raison]['confidence'], $confiance);
            }
        }

        return array_values($raisons);
    }

    /**
     * @param  array{phrases: list<string>, mots: list<string>}  $mots
     * @return array{string, float}|null le premier mot trouvé et sa confiance, phrases d'abord
     */
    private static function chercher(string $texteCompare, array $mots): ?array
    {
        foreach (self::CONFIANCES as $groupe => $confiance) {
            foreach ($mots[$groupe] as $mot) {
                if (str_contains($texteCompare, $mot)) {
                    return [$mot, $confiance];
                }
            }
        }

        return null;
    }

    private static function extrait(string $texte, string $mot): string
    {
        $position = (int) mb_stripos(str_replace('’', "'", $texte), $mot);
        $debut = max(0, $position - self::MARGE_AVANT_LE_MOT);
        $extrait = trim((string) preg_replace('/\s+/u', ' ', mb_substr($texte, $debut, self::LONGUEUR_EXTRAIT)));

        return ($debut > 0 ? '...' : '').$extrait.($debut + self::LONGUEUR_EXTRAIT < mb_strlen($texte) ? '...' : '');
    }
}
