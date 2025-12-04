<?php

namespace App\Services\Company;

use App\Models\Company;
use App\DTO\Bodacc\BodaccDto;

class CompanyQualifier
{
    /**
     * Mots-clés pour détecter les procédures collectives
     */
    private const LIQUIDATION_KEYWORDS = [
        'liquidation judiciaire',
        'liquidation',
        'clôture pour insuffisance d\'actif',
    ];

    private const JUDICIAL_RECOVERY_KEYWORDS = [
        'redressement judiciaire',
        'redressement',
        'continuation',
    ];

    private const SAFEGUARD_KEYWORDS = [
        'sauvegarde',
        'procédure de sauvegarde',
    ];

    /**
     * Qualifier une entreprise à partir de ses annonces BODACC
     */
    public function qualifyFromBodacc(BodaccDto $bodaccDto): array
    {
        $qualification = [
            'health_status' => 'unknown',
            'procedure_date' => null,
            'procedure_type' => null,
            'is_target' => false,
        ];

        if (empty($bodaccDto->announcements)) {
            $qualification['health_status'] = 'healthy';
            return $qualification;
        }

        // Analyser chaque annonce
        foreach ($bodaccDto->announcements as $announcement) {
            $type = strtolower($announcement->type);
            $typeLib = strtolower($announcement->typeLib ?? '');
            $famille = strtolower($announcement->famille ?? '');
            $familleLib = strtolower($announcement->familleLib ?? '');
            $content = strtolower($announcement->content ?? '');

            // Texte complet pour l'analyse
            $fullText = implode(' ', [$type, $typeLib, $famille, $familleLib, $content]);

            // Détection liquidation
            if ($this->containsKeywords($fullText, self::LIQUIDATION_KEYWORDS)) {
                $qualification['health_status'] = 'liquidation';
                $qualification['procedure_type'] = $announcement->typeLib ?? $announcement->type;
                $qualification['procedure_date'] = $announcement->date;
                $qualification['is_target'] = true;
                break; // Liquidation = priorité max
            }

            // Détection redressement judiciaire
            if ($this->containsKeywords($fullText, self::JUDICIAL_RECOVERY_KEYWORDS)) {
                $qualification['health_status'] = 'judicial_recovery';
                $qualification['procedure_type'] = $announcement->typeLib ?? $announcement->type;
                $qualification['procedure_date'] = $announcement->date;
                $qualification['is_target'] = true;
                continue;
            }

            // Détection sauvegarde
            if ($this->containsKeywords($fullText, self::SAFEGUARD_KEYWORDS)) {
                if ($qualification['health_status'] === 'unknown') {
                    $qualification['health_status'] = 'collective_procedure';
                    $qualification['procedure_type'] = $announcement->typeLib ?? $announcement->type;
                    $qualification['procedure_date'] = $announcement->date;
                    $qualification['is_target'] = true;
                }
            }
        }

        return $qualification;
    }

    /**
     * Qualifier la catégorie d'une annonce BODACC
     */
    public function qualifyAnnouncement(string $type, ?string $content, ?string $typeLib = null, ?string $familleLib = null): array
    {
        $type = strtolower($type);
        $content = strtolower($content ?? '');
        $typeLib = strtolower($typeLib ?? '');
        $familleLib = strtolower($familleLib ?? '');

        $fullText = implode(' ', [$type, $typeLib, $familleLib, $content]);

        $result = [
            'is_collective_procedure' => false,
            'category' => 'other',
        ];

        if ($this->containsKeywords($fullText, self::LIQUIDATION_KEYWORDS)) {
            $result['is_collective_procedure'] = true;
            $result['category'] = 'liquidation';
        } elseif ($this->containsKeywords($fullText, self::JUDICIAL_RECOVERY_KEYWORDS)) {
            $result['is_collective_procedure'] = true;
            $result['category'] = 'judicial_recovery';
        } elseif ($this->containsKeywords($fullText, self::SAFEGUARD_KEYWORDS)) {
            $result['is_collective_procedure'] = true;
            $result['category'] = 'safeguard';
        }

        return $result;
    }

    /**
     * Vérifier si un texte contient des mots-clés
     */
    private function containsKeywords(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Mettre à jour le statut d'une entreprise
     */
    public function updateCompanyStatus(Company $company, array $qualification): void
    {
        $company->update([
            'health_status' => $qualification['health_status'],
            'procedure_date' => $qualification['procedure_date'],
            'procedure_type' => $qualification['procedure_type'],
            'is_target' => $qualification['is_target'],
            'last_synced_at' => now(),
        ]);
    }
}
