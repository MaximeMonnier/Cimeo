<?php

namespace App\DTO\Bodacc;

class BodaccAnnouncementDto
{
    public function __construct(
        public string $type,
        public string $date,
        public ?string $content,
        public ?string $journal,
    ) {
    }

    public static function fromApi(array $record): self
    {
        $fields = $record['fields'] ?? [];

        return new self(
            type: $fields['typeavis'] ?? 'Inconnu',
            date: $fields['dateparution'] ?? 'N/A',
            content: $fields['texte'] ?? null,
            journal: $fields['journal'] ?? null,
        );
    }
}
