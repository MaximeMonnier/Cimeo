<?php

namespace App\DTO\Bodacc;

class BodaccAnnouncementDto
{
    public function __construct(
        public string $type,
        public string $date,
        public ?string $content,
        public ?string $journal,
        public ?string $typeLib,
        public ?string $famille,
        public ?string $familleLib,
    ) {
    }

    public static function fromApi(array $record): self
    {
        $fields = $record['fields'] ?? [];

        // Construire un contenu à partir des infos disponibles
        $content = [];
        if (isset($fields['typeavis_lib'])) {
            $content[] = $fields['typeavis_lib'];
        }
        if (isset($fields['familleavis_lib'])) {
            $content[] = $fields['familleavis_lib'];
        }
        if (isset($fields['jugement'])) {
            $content[] = $fields['jugement'];
        }
        if (isset($fields['listepersonnes'])) {
            $content[] = $fields['listepersonnes'];
        }

        return new self(
            type: $fields['typeavis'] ?? 'Inconnu',
            date: $fields['dateparution'] ?? 'N/A',
            content: !empty($content) ? implode(' | ', $content) : null,
            journal: $fields['parution'] ?? null,
            typeLib: $fields['typeavis_lib'] ?? null,
            famille: $fields['familleavis'] ?? null,
            familleLib: $fields['familleavis_lib'] ?? null,
        );
    }
}
