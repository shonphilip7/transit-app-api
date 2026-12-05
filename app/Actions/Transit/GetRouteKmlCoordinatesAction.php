<?php

namespace App\Actions\Transit;

use App\DTOs\CoordinateData;
use App\Services\RedisService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GetRouteKmlCoordinatesAction
{
    private const CACHE_TTL_SECONDS = 86400;

    private const KML_NAMESPACE = 'http://www.opengis.net/kml/2.2';

    public function __construct(
        private readonly RedisService $redis,
        private readonly GetActiveCalendarEntryAction $getActiveCalendarEntry,
    ) {}

    /**
     * @return Collection<int, CoordinateData>
     */
    public function execute(string $routeId, string $direction): Collection
    {
        $calendarEntry = $this->getActiveCalendarEntry->execute();
        $releaseName = $calendarEntry->releaseName;

        $cacheKey = "{$releaseName}_{$routeId}_{$direction}_kml";
        $cached = $this->redis->get($cacheKey);

        if ($cached !== null) {
            $decoded = is_string($cached)
                ? json_decode($cached, true, 512, JSON_THROW_ON_ERROR)
                : $cached;

            return collect($decoded)
                ->map(fn (array $item): CoordinateData => CoordinateData::fromArray($item));
        }

        $kmlContent = $this->fetchKmlContent($releaseName, $routeId);
        $coordinates = $this->parseCoordinatesFromKml($kmlContent, $direction);

        $this->redis->set(
            $cacheKey,
            $coordinates->map(fn (CoordinateData $coord): array => $coord->toArray())->all(),
            self::CACHE_TTL_SECONDS
        );

        return $coordinates;
    }

    private function fetchKmlContent(string $releaseName, string $routeId): string
    {
        $filePath = "KML/{$releaseName}/{$routeId}.kml";
        $contents = Storage::disk('public')->get($filePath);

        if ($contents === null) {
            throw new RuntimeException("KML file not found at [{$filePath}].");
        }

        return $contents;
    }

    private function parseCoordinatesFromKml(string $kmlContent, string $direction): Collection
    {
        if (trim($kmlContent) === '') {
            return collect();
        }
        $previousErrorSetting = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument;
            if (! $dom->loadXML($kmlContent)) {
                throw new RuntimeException('Failed to parse KML XML content.');
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('kml', self::KML_NAMESPACE);

            $query = sprintf(
                "//kml:Placemark[kml:ExtendedData/kml:Data[@name='direction_id']/kml:value='%s']//kml:LineString/kml:coordinates",
                $direction
            );

            $coordinateNodes = $xpath->query($query);

            if ($coordinateNodes === false || $coordinateNodes->length === 0) {
                return collect();
            }

            $coordinates = collect();

            foreach ($coordinateNodes as $node) {
                $rawText = trim((string) $node->textContent);
                if ($rawText === '') {
                    continue;
                }

                // Split on any whitespace (spaces, newlines, tabs) separating coordinate tuples
                $tuples = preg_split('/\s+/', $rawText) ?: [];

                foreach ($tuples as $tuple) {
                    if ($tuple !== '') {
                        $coordinates->push(CoordinateData::fromKmlTuple($tuple));
                    }
                }
            }

            return $coordinates;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }
    }
}
