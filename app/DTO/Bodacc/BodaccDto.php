<?php

namespace App\DTO\Bodacc;

class BodaccDto
{
    /**
     * @param BodaccAnnouncementDto[] $announcements
     */
    public function __construct(
        public string $siren,
        public array $announcements
    ) {
    }

    public static function fromApi(string $siren, array $apiResponse): self
    {
        $records = $apiResponse['records'] ?? [];

        $announcements = array_map(
            fn($rec) => BodaccAnnouncementDto::fromApi($rec),
            $records
        );

        return new self(
            siren: $siren,
            announcements: $announcements
        );
    }
}
