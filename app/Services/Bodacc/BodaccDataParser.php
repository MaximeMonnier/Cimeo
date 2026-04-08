<?php

namespace App\Services\Bodacc;

/**
 * Service pour parser et structurer les données BODACC
 * Extrait les informations des annonces brutes (JSON, texte, etc.)
 */
class BodaccDataParser
{
    /**
     * Parser le contenu brut d'une annonce BODACC
     * Retourne une structure propre et lisible
     */
    public function parseAnnouncementContent(?string $content): array
    {
        if (!$content) {
            return [
                'type' => 'empty',
                'raw_content' => null,
                'structured_data' => [],
                'persons' => [],
                'administration' => null,
            ];
        }

        $parsed = [
            'type' => $this->detectContentType($content),
            'raw_content' => $content,
            'structured_data' => [],
            'persons' => [],
            'administration' => null,
        ];

        // Essayer de parser comme JSON d'abord
        $jsonData = $this->parseAsJson($content);
        if ($jsonData) {
            $parsed['structured_data'] = $jsonData;
            $parsed['persons'] = $this->extractPersons($jsonData);
            $parsed['administration'] = $this->extractAdministration($jsonData);
            return $parsed;
        }

        // Si ce n'est pas du JSON, essayer d'extraire les informations du texte
        $parsed['structured_data'] = $this->parseAsText($content);

        return $parsed;
    }

    /**
     * Détecter le type de contenu
     */
    private function detectContentType(string $content): string
    {
        $content = trim($content);

        // Vérifier si c'est du JSON
        if ((str_starts_with($content, '{') || str_starts_with($content, '[')) &&
            json_decode($content) !== null) {
            return 'json';
        }

        // Vérifier des patterns de texte communs
        if (str_contains(strtolower($content), 'liquidat')) {
            return 'liquidation';
        }
        if (str_contains(strtolower($content), 'redressement')) {
            return 'judicial_recovery';
        }
        if (str_contains(strtolower($content), 'sauvegarde')) {
            return 'safeguard';
        }

        return 'mixed_text';
    }

    /**
     * Parser comme JSON
     */
    private function parseAsJson(string $content): ?array
    {
        try {
            // Essayer de décoder le contenu complet
            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                return $decoded;
            }

            // Essayer d'extraire du JSON depuis le texte
            if (preg_match('/\{.*\}/s', $content, $matches)) {
                $extracted = json_decode($matches[0], true);
                if (is_array($extracted)) {
                    return $extracted;
                }
            }
        } catch (\Throwable $e) {
            // Continuer si JSON invalide
        }

        return null;
    }

    /**
     * Parser comme texte brut
     */
    private function parseAsText(string $content): array
    {
        $data = [];
        $lines = explode("\n", $content);

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || $line === '|') {
                continue;
            }

            // Parser les lignes "clé: valeur"
            if (str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $data[trim($key)] = trim($value);
            } else {
                $data[] = $line;
            }
        }

        return $data;
    }

    /**
     * Extraire les personnes (physiques ou morales) depuis JSON
     */
    private function extractPersons(array $jsonData): array
    {
        $persons = [];

        // Vérifier le champ personne (singulier ou pluriel)
        $personneData = $jsonData['personne'] ?? $jsonData['personnes'] ?? $jsonData['listepersonnes'] ?? null;

        if (!$personneData) {
            return $persons;
        }

        // Si c'est un tableau de personnes
        if (is_array($personneData) && isset($personneData[0]) && is_array($personneData[0])) {
            foreach ($personneData as $person) {
                $persons[] = $this->formatPerson($person);
            }
        } elseif (is_array($personneData)) {
            // Si c'est une seule personne
            $persons[] = $this->formatPerson($personneData);
        } elseif (is_string($personneData)) {
            // Si c'est du texte, essayer de le parser comme JSON
            $decoded = json_decode($personneData, true);
            if (is_array($decoded)) {
                if (isset($decoded[0])) {
                    foreach ($decoded as $person) {
                        $persons[] = $this->formatPerson($person);
                    }
                } else {
                    $persons[] = $this->formatPerson($decoded);
                }
            }
        }

        return $persons;
    }

    /**
     * Formater une personne de manière lisible
     */
    private function formatPerson(array $person): array
    {
        $type = strtolower($person['typePersonne'] ?? '');
        $isPM = $type === 'pm' || $type === 'personne morale';

        $formatted = [
            'type' => $isPM ? 'Personne morale' : 'Personne physique',
            'denomination' => $person['denomination'] ?? $person['nomPrenomPP'] ?? null,
            'address' => $this->formatAddress($person),
            'registration' => $this->formatRegistration($person),
            'role' => $person['qualite'] ?? $person['fonction'] ?? null,
        ];

        // Ajouter les champs spécifiques selon le type
        if ($isPM) {
            $formatted['activity'] = $person['activite'] ?? null;
            $formatted['legal_form'] = $person['formeJuridique'] ?? null;
        }

        return array_filter($formatted);
    }

    /**
     * Formater l'adresse
     */
    private function formatAddress(array $person): ?string
    {
        $siege = $person['adresseSiegeSocial'] ?? $person['adresse'] ?? null;

        if (!is_array($siege)) {
            return $siege;
        }

        $parts = [
            $siege['numeroVoie'] ?? '',
            $siege['typeVoie'] ?? '',
            $siege['nomVoie'] ?? '',
            $siege['codePostal'] ?? '',
            $siege['ville'] ?? '',
        ];

        $address = implode(' ', array_filter($parts));
        return !empty($address) ? $address : null;
    }

    /**
     * Formater les informations d'immatriculation
     */
    private function formatRegistration(array $person): ?string
    {
        $numImmat = $person['numeroImmatriculation'] ?? null;

        if (!is_array($numImmat)) {
            return $numImmat;
        }

        $numero = $numImmat['numeroIdentification'] ?? '';
        $code = $numImmat['codeRCS'] ?? 'RCS';
        $greffe = $numImmat['nomGreffeImmat'] ?? '';

        return "$numero ($code - $greffe)";
    }

    /**
     * Extraire l'administration (liquidateurs, syndics, etc.)
     */
    private function extractAdministration(array $jsonData): ?array
    {
        $adminData = $jsonData['administration'] ?? null;

        if (!$adminData) {
            return null;
        }

        if (is_string($adminData)) {
            return $this->parseAdministrationText($adminData);
        }

        if (is_array($adminData)) {
            return $adminData;
        }

        return null;
    }

    /**
     * Parser le texte d'administration (ex: "Liquidateur : RONGEOT Jean André")
     */
    private function parseAdministrationText(string $text): array
    {
        $result = [];
        $lines = explode("\n", $text);

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }

            if (str_contains($line, ':')) {
                [$role, $name] = explode(':', $line, 2);
                $result[] = [
                    'role' => ucfirst(trim($role)),
                    'name' => trim($name),
                ];
            }
        }

        return $result;
    }

    /**
     * Générer un résumé lisible de l'annonce
     */
    public function generateSummary(array $parsed): array
    {
        $summary = [
            'persons_count' => count($parsed['persons']),
            'has_administration' => !empty($parsed['administration']),
            'main_person' => isset($parsed['persons'][0]) ? $parsed['persons'][0]['denomination'] ?? $parsed['persons'][0]['registration'] : null,
            'administrators' => $parsed['administration'] ?? [],
            'content_type' => $parsed['type'],
        ];

        return array_filter($summary);
    }
}
