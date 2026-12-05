<?php

namespace App\DTOs;

class CoordinateData
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        public string $lat,
        public string $lng,
        public string $alt,
    ) {}

    /**
     * Parses a KML coordinate tuple formatted as "lng,lat,alt".
     */
    public static function fromKmlTuple(string $tuple): self
    {
        $parts = explode(',', trim($tuple));

        return new self(
            lat: (string) ($parts[1] ?? '0.0'),
            lng: (string) ($parts[0] ?? '0.0'),
            alt: (string) ($parts[2] ?? '0.0'),
        );
    }

    public static function fromArray(array $data): self
    {
        return new self(
            lat: (string) ($data['lat'] ?? '0.0'),
            lng: (string) ($data['lng'] ?? '0.0'),
            alt: (string) ($data['alt'] ?? '0.0'),
        );
    }

    /**
     * The structure for the extracted coordinates before
     * storing into Redis
     */
    public function toArray(): array
    {
        return [
            'lat' => $this->lat,
            'lng' => $this->lng,
            'alt' => $this->alt,
        ];
    }
}
