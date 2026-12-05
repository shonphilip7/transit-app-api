<?php

namespace Tests\Feature;

use App\Services\RedisService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RouteKmlTest extends TestCase
{
    private array $sampleCalendar = [
        '20251231' => [
            'release_name' => 'KMRLOpenData',
            'service_id' => ['WK'],
        ],
    ];

    private string $sampleKml = <<<'XML'
    <?xml version="1.0" encoding="UTF-8"?>
    <kml xmlns="http://www.opengis.net/kml/2.2" xmlns:gx="http://www.google.com/kml/ext/2.2">
        <Document>
            <Placemark>
                <name>R1_0</name>
                <ExtendedData>
                    <Data name="direction_id">
                        <value>0</value>
                    </Data>
                    <Data name="trips_ids">
                        <value>WK_1,WK_2</value>
                    </Data>
                    <Data name="service_id">
                        <value>WK</value>
                    </Data>
                </ExtendedData>
                <LineString>
                    <coordinates>
                        76.351869,9.950794,0.0
                        76.348123,9.954321,0.0
                    </coordinates>
                </LineString>
            </Placemark>
            <Placemark>
                <name>R1_1</name>
                <ExtendedData>
                    <Data name="direction_id">
                        <value>1</value>
                    </Data>
                    <Data name="trips_ids">
                        <value>WK_3</value>
                    </Data>
                    <Data name="service_id">
                        <value>WK</value>
                    </Data>
                </ExtendedData>
                <LineString>
                    <coordinates>76.340000,9.960000,5.0</coordinates>
                </LineString>
            </Placemark>
        </Document>
    </kml>
    XML;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Redis::connection()->flushdb();

        $this->travelTo(Carbon::parse('2026-11-25 10:00:00', 'Asia/Kolkata'));
        Storage::disk('public')->put('calendar.json', json_encode($this->sampleCalendar));
    }

    public function test_it_parses_kml_coordinates_for_requested_direction_and_caches_in_redis(): void
    {
        Storage::disk('public')->put('KML/KMRLOpenData/R1.kml', $this->sampleKml);

        $response = $this->getJson('/api/kml/R1/0');

        $expected = [
            [
                'lat' => '9.950794',
                'lng' => '76.351869',
                'alt' => '0.0',
            ],
            [
                'lat' => '9.954321',
                'lng' => '76.348123',
                'alt' => '0.0',
            ],
        ];

        $response->assertOk()
            ->assertJsonMissingPath('data')
            ->assertExactJson($expected);
        
        $this->assertSame($expected, app(RedisService::class)->get('KMRLOpenData_R1_0_kml'));
    }

    public function test_it_filters_by_direction_one_independently(): void
    {
        Storage::disk('public')->put('KML/KMRLOpenData/R1.kml', $this->sampleKml);

        $response = $this->getJson('/api/kml/R1/1');

        $response->assertOk()
            ->assertExactJson([
                [
                    'lat' => '9.960000',
                    'lng' => '76.340000',
                    'alt' => '5.0',
                ]
            ]);
    }

    public function test_it_returns_coordinates_from_redis_cache_on_cache_hit(): void
    {
        $cachedCoordinates = [
            [
                'lat' => '9.999999',
                'lng' => '76.111111',
                'alt' => '0.0',
            ],
        ];

        app(RedisService::class)->set('KMRLOpenData_R1_0_kml', $cachedCoordinates, 3600);

        // KML file intentionally absent to prove Redis cache is used
        $response = $this->getJson('/api/kml/R1/0');

        $response->assertOk()
            ->assertExactJson($cachedCoordinates);
    }

    public function test_it_returns_empty_array_when_kml_file_is_empty(): void
    {
        Storage::disk('public')->put('KML/KMRLOpenData/R1.kml', '');
        $response = $this->getJson('/api/kml/R1/0');
        $response->assertOk()
            ->assertExactJson([]);
    }

    public function test_it_throws_runtime_exception_when_kml_file_is_missing(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('KML file not found at [KML/KMRLOpenData/UNKNOWN.kml].');

        $this->getJson('/api/kml/UNKNOWN/0');
    }

    public function test_it_rejects_invalid_direction_parameter(): void
    {
        $this->getJson('/api/kml/R1/2')
            ->assertNotFound();
    }
}
