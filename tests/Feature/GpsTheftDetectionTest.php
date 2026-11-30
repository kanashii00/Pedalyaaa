<?php

namespace Tests\Feature;

use App\Models\Accident;
use App\Models\Bicycle;
use App\Models\Geofence;
use App\Models\GpsLog;
use App\Models\Rental;
use App\Services\IoTService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\CreatesTestData;
use Tests\TestCase;

class GpsTheftDetectionTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.device_api_key' => 'test-device-key',
            'broadcasting.default' => 'log',
        ]);

        Geofence::create([
            'name' => 'Test Riding Zone',
            'centerLat' => 7.0990,
            'centerLng' => 125.6470,
            'radius' => 500,
            'shapeType' => 'circle',
            'isActive' => true,
            'alertEnabled' => true,
        ]);

        $iot = Mockery::mock(IoTService::class);
        $iot->shouldReceive('sendCommand')->byDefault();
        $this->app->instance(IoTService::class, $iot);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_fresh_rented_bicycle_breach_creates_one_live_admin_incident(): void
    {
        $admin = $this->makeAdmin();
        [$bike, $rental, $deviceKey] = $this->makeActiveRental();

        $this->postGps($bike, 7.0990, 125.6470, $deviceKey)->assertOk();
        $this->assertDatabaseCount('accidents', 0);

        $this->postGps($bike, 7.1100, 125.6470, $deviceKey, ['accuracy' => 5])->assertOk();
        $incident = Accident::where('bicycleId', $bike->id)->where('type', 'theft')->firstOrFail();

        $this->assertSame($rental->id, $incident->rentalId);
        $this->assertSame($rental->riderId, $incident->riderId);
        $this->assertSame(7.11, (float) $incident->gpsLocation['lat']);
        $this->assertDatabaseHas('geofence_breaches', [
            'bicycleId' => $bike->id,
            'geofenceId' => Geofence::value('id'),
        ]);

        $this->postGps($bike, 7.1110, 125.6470, $deviceKey, ['accuracy' => 5])->assertOk();
        $this->assertDatabaseCount('accidents', 1);
        $this->assertSame(7.111, (float) $incident->fresh()->gpsLocation['lat']);

        $this->actingAs($admin)
            ->getJson(route('admin.theft-alerts.live'))
            ->assertOk()
            ->assertJsonPath('alerts.0.id', $incident->id)
            ->assertJsonPath('alerts.0.rentalId', $rental->id);

        $this->postGps($bike, 7.0990, 125.6470, $deviceKey)->assertOk();
        $this->assertSame('returned', $incident->fresh()->status);
        $this->assertDatabaseCount('accidents', 1);
    }

    public function test_stale_gps_and_stale_saved_positions_do_not_create_incidents(): void
    {
        $admin = $this->makeAdmin();
        [$bike, , $deviceKey] = $this->makeActiveRental();

        $this->postGps($bike, 7.1100, 125.6470, $deviceKey, [
            'timestamp' => now()->subSeconds(61)->toIso8601String(),
        ])->assertUnprocessable();
        $this->postGps($bike, 7.1100, 125.6470, $deviceKey, [
            'timestamp' => now()->addSecond()->toIso8601String(),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('gps_logs', 0);
        $this->assertDatabaseCount('accidents', 0);

        $bike->update([
            'currentLat' => 7.1100,
            'currentLng' => 125.6470,
            'lastGpsUpdate' => now()->subMinutes(2),
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.theft-alerts.live'))
            ->assertOk()
            ->assertJsonPath('bicycles.0.zone_level', 'unknown')
            ->assertJsonPath('bicycles.0.gps_status', 'last_known');

        $this->assertDatabaseCount('accidents', 0);
    }

    public function test_reported_accuracy_must_confirm_the_breach_and_unrented_alerts_keep_existing_behavior(): void
    {
        [$rentedBike, , $rentedKey] = $this->makeActiveRental();

        $this->postGps($rentedBike, 7.1100, 125.6470, $rentedKey, ['accuracy' => 2000])->assertOk();
        $this->assertDatabaseCount('accidents', 0);

        $this->postGps($rentedBike, 7.1100, 125.6470, $rentedKey, ['accuracy' => 5])->assertOk();
        $this->assertDatabaseCount('accidents', 1);

        $unrentedBike = $this->makeBicycle([
            'status' => Bicycle::STATUS_AVAILABLE,
            'currentRentalId' => null,
            'currentRider' => null,
        ]);

        $this->postJson('/api/gps/location', [
            'bicycle_id' => $unrentedBike->id,
            'lat' => 7.1100,
            'lng' => 125.6470,
        ], ['X-API-Key' => 'test-device-key'])->assertOk();

        $unrentedIncident = Accident::where('bicycleId', $unrentedBike->id)
            ->where('type', 'theft')
            ->firstOrFail();
        $this->assertNull($unrentedIncident->rentalId);
        $this->assertDatabaseCount('accidents', 2);
    }

    public function test_resolved_incident_rearms_only_after_a_fresh_inside_fix(): void
    {
        $admin = $this->makeAdmin();
        [$bike, , $deviceKey] = $this->makeActiveRental();

        $this->postGps($bike, 7.1100, 125.6470, $deviceKey)->assertOk();
        $incident = Accident::where('bicycleId', $bike->id)->where('type', 'theft')->firstOrFail();

        $this->actingAs($admin)
            ->postJson(route('admin.theft-alerts.resolve', $incident->id), [
                'resolution_notes' => 'Reviewed location and secured the bicycle.',
            ])
            ->assertOk();

        $this->postGps($bike, 7.1110, 125.6470, $deviceKey)->assertOk();
        $this->assertDatabaseCount('accidents', 1);

        $this->postGps($bike, 7.0990, 125.6470, $deviceKey)->assertOk();
        $this->postGps($bike, 7.1100, 125.6470, $deviceKey)->assertOk();

        $this->assertDatabaseCount('accidents', 2);
        $this->assertSame('resolved', $incident->fresh()->status);
    }

    /**
     * @return array{Bicycle, Rental, string}
     */
    private function makeActiveRental(): array
    {
        $rider = $this->makeRider();
        $bike = $this->makeBicycle([
            'status' => Bicycle::STATUS_RENTED,
            'currentRider' => $rider->id,
        ]);
        $rental = Rental::create([
            'rentalId' => 'R-GPS-'.$bike->id,
            'bicycleId' => $bike->id,
            'riderId' => $rider->id,
            'riderName' => $rider->name,
            'status' => Rental::STATUS_ACTIVE,
            'startTime' => now(),
            'ratePerHour' => 15.00,
        ]);
        $bike->update(['currentRentalId' => $rental->id]);

        return [$bike, $rental, $bike->issueDeviceKey()];
    }

    private function postGps(Bicycle $bike, float $lat, float $lng, string $deviceKey, array $extra = [])
    {
        return $this->postJson("/api/iot/bicycle/{$bike->id}/gps", [
            'lat' => $lat,
            'lng' => $lng,
            ...$extra,
        ], ['X-API-Key' => $deviceKey]);
    }
}
