<?php

namespace Tests\Feature;

use App\Models\Accident;
use App\Models\AuditLog;
use App\Models\Bicycle;
use App\Models\Geofence;
use App\Models\GeofenceBreach;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTestData;
use Tests\TestCase;

class AdminOpsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'log']);
    }

    private function adminAuth(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);
    }

    // ---- Admin Dashboard ----

    public function test_admin_dashboard_renders(): void
    {
        $this->adminAuth();
        $this->makeBicycle(['batteryLevel' => 10]);
        $this->makeBicycle(['status' => Bicycle::STATUS_MAINTENANCE]);

        $this->get(route('admin.dashboard'))->assertOk();
    }

    // ---- Settings ----

    public function test_settings_index_renders(): void
    {
        $this->adminAuth();
        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('rentalRatePerBlock')
            ->assertSee('Rental Rate Per 20-Minute Block')
            ->assertDontSee('lateReturnPenaltyPerHour');
    }

    public function test_settings_success_flash_uses_the_toast_without_an_inline_banner(): void
    {
        $this->adminAuth();

        $this->withSession(['success' => 'Settings updated successfully.'])
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertDontSee('alert alert-success alert-dismissible', false)
            ->assertSee('id="adminToasts"', false)
            ->assertSee('flashSuccess', false)
            ->assertSee('Settings updated successfully.', false);
    }

    public function test_settings_rejects_retired_late_penalty_rate(): void
    {
        $this->adminAuth();

        $this->putJson(route('admin.settings.update'), [
            'lateReturnPenaltyPerHour' => 35,
        ])->assertUnprocessable();

        $this->assertDatabaseMissing('system_settings', ['key' => 'lateReturnPenaltyPerHour']);
    }

    public function test_settings_cannot_override_the_fixed_five_minute_return_period(): void
    {
        $this->adminAuth();

        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertDontSee('name="returnGraceSeconds"', false)
            ->assertSee('Bike Return Period');

        $this->putJson(route('admin.settings.update'), [
            'returnGraceSeconds' => 0,
        ])->assertUnprocessable();
    }

    public function test_settings_update_stores_values_and_updates_geofence(): void
    {
        $this->adminAuth();

        $this->put(route('admin.settings.update'), [
            'companyName' => 'Pedalya Corp',
            'rentalRatePerBlock' => 25,
            'geofenceEnabled' => true,
            'geofenceCenterLat' => 7.0990,
            'geofenceCenterLng' => 125.6470,
            'geofenceRadius' => 500,
            'geofenceWarningThreshold' => 80,
        ])->assertOk()->assertJson(['message' => 'Settings updated successfully.']);

        $this->assertDatabaseHas('system_settings', ['key' => 'companyName']);
        $this->assertSame(
            '25',
            (string) \App\Models\SystemSetting::getValue('rentalRatePerBlock')
        );
        $this->assertDatabaseHas('geofences', ['isActive' => true, 'radius' => 500]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'system_settings_updated']);
    }

    public function test_settings_update_with_existing_geofence_deactivates_others(): void
    {
        $this->adminAuth();
        $g1 = Geofence::create(['name' => 'A', 'centerLat' => 7.0, 'centerLng' => 125.6, 'radius' => 400, 'isActive' => true, 'alertEnabled' => true]);
        $g2 = Geofence::create(['name' => 'B', 'centerLat' => 7.0, 'centerLng' => 125.6, 'radius' => 400, 'isActive' => true, 'alertEnabled' => true]);

        $this->put(route('admin.settings.update'), [
            'geofenceRadius' => 300,
            'geofenceEnabled' => true,
            'geofenceCenterLat' => 7.0,
            'geofenceCenterLng' => 125.6,
        ])->assertOk();

        $this->assertDatabaseHas('geofences', ['id' => $g1->id, 'isActive' => true, 'radius' => 300]);
        $this->assertDatabaseHas('geofences', ['id' => $g2->id, 'isActive' => false]);
    }

    public function test_settings_update_validation_error(): void
    {
        $this->adminAuth();

        $this->from(route('admin.settings.index'))
            ->put(route('admin.settings.update'), ['rentalRatePerBlock' => -5])
            ->assertSessionHasErrors('rentalRatePerBlock');
    }

    // ---- Accidents ----

    public function test_accidents_index_lists_incidents(): void
    {
        $this->adminAuth();
        $this->makeRider(['verified' => true]);
        $bike = $this->makeBicycle();
        Accident::create(['bicycleId' => $bike->id, 'type' => 'accident', 'severity' => 'major', 'description' => 'Collision']);

        $this->get(route('admin.accidents.index'))->assertOk();
    }

    public function test_accident_acknowledge(): void
    {
        $this->adminAuth();
        $bike = $this->makeBicycle();
        $inc = Accident::create(['bicycleId' => $bike->id, 'type' => 'impact_detected', 'severity' => 'moderate', 'acknowledged' => false]);

        // The structured payload preserves this action's custom top-right toast.
        $this->post(route('admin.accidents.acknowledge', $inc->id))
            ->assertRedirect()
            ->assertSessionHas('toast', fn ($toast) => $toast['type'] === 'success'
                && $toast['title'] === 'Success'
                && $toast['message'] === 'Accident report acknowledged.');

        $this->assertDatabaseHas('accidents', ['id' => $inc->id, 'acknowledged' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'accident_acknowledged']);

        // The follow-up page load carries the toast (message + flash script)
        // but no success banner, and the acknowledged row no longer offers
        // Acknowledge: the badge carries the state.
        $html = $this->get(route('admin.accidents.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('alert-pedalya alert-success', $html);
        $this->assertStringContainsString('Accident report acknowledged.', $html);
        $this->assertStringContainsString('flashToast', $html);
        $this->assertStringNotContainsString(
            route('admin.accidents.acknowledge', $inc->id),
            $html
        );
    }

    // ---- Theft ----

    public function test_theft_index_lists_only_open_alerts(): void
    {
        $this->adminAuth();
        $bike = $this->makeBicycle(['status' => Bicycle::STATUS_RENTED]);
        $bike->update(['name' => 'Thief Bike X']);
        Accident::create(['bicycleId' => $bike->id, 'type' => 'theft', 'severity' => 'major', 'status' => 'open', 'acknowledged' => false]);
        // A returned (resolved) alert must NOT appear in the theft log.
        Accident::create(['bicycleId' => $bike->id, 'type' => 'theft', 'severity' => 'major', 'status' => 'returned', 'acknowledged' => true]);
        GeofenceBreach::create(['bicycleId' => $bike->id, 'lat' => 14.5995, 'lng' => 120.9842, 'distance' => 500, 'acknowledged' => false]);

        $this->get(route('admin.theft-alerts.index'))
            ->assertOk()
            ->assertSee('Thief Bike X');
    }

    public function test_theft_map_legend_shows_only_its_own_theft_indicators(): void
    {
        $this->adminAuth();
        $this->makeBicycle(['status' => Bicycle::STATUS_RENTED]);

        $response = $this->get(route('admin.theft-alerts.index'))->assertOk();

        // Same legend box design as the Live GPS Tracking map.
        $response->assertSee('.map-legend {', false)
            ->assertSee('position: absolute;', false)
            ->assertSee('border-radius: 10px;', false)
            ->assertSee('.map-legend .dot {', false);

        // Only this module's theft-specific indicators.
        $response->assertSee('Theft Detection')
            ->assertSee('Inside Zone')
            ->assertSee('Near Boundary')
            ->assertSee('Outside Zone')
            ->assertSee('Has theft alert');

        // The GPS/geofence keys belong to the GPS page, not here.
        $response->assertDontSee('GPS / Geofence')
            ->assertDontSee('NEO-6M GPS fix available')
            ->assertDontSee('GPS fix unavailable / last known')
            ->assertDontSee('Geofence Boundary');

        // The live zone counts this module already owns keep working.
        $response->assertSee('data-count="safe"', false)
            ->assertSee('data-count="near"', false)
            ->assertSee('data-count="outside"', false);
    }

    public function test_theft_live_returns_only_open_alerts(): void
    {
        $this->adminAuth();
        $bike = $this->makeBicycle(['status' => Bicycle::STATUS_RENTED]);
        Accident::create([
            'bicycleId' => $bike->id,
            'type' => 'theft',
            'severity' => 'major',
            'acknowledged' => false,
            'status' => 'open',
            'gpsLocation' => ['lat' => 14.5995, 'lng' => 120.9842],
            'breachDistance' => 500,
        ]);
        // A returned alert should be excluded from the live red-pin log.
        Accident::create([
            'bicycleId' => $bike->id,
            'type' => 'theft',
            'severity' => 'major',
            'acknowledged' => true,
            'status' => 'returned',
        ]);
        GeofenceBreach::create(['bicycleId' => $bike->id, 'lat' => 14.5995, 'lng' => 120.9842, 'distance' => 500, 'acknowledged' => false]);

        $this->getJson(route('admin.theft-alerts.live'))
            ->assertOk()
            ->assertJsonPath('alerts.0.bicycleId', $bike->id)
            ->assertJsonPath('alerts.0.status', 'open')
            ->assertJsonMissingPath('alerts.1')
            ->assertJsonPath('unacknowledged', 1)
            ->assertJsonPath('openBreaches', 1)
            ->assertJsonPath('atRisk', 1)
            ->assertJsonStructure([
                'geofence' => ['centerLat', 'centerLng', 'radius', 'warningThreshold', 'shapeType'],
                'bicycles',
                'alerts',
            ]);
    }

    public function test_theft_alert_acknowledge(): void
    {
        $this->adminAuth();
        $bike = $this->makeBicycle();
        $alert = Accident::create(['bicycleId' => $bike->id, 'type' => 'theft', 'severity' => 'major', 'acknowledged' => false]);
        $breach = GeofenceBreach::create(['bicycleId' => $bike->id, 'lat' => 14.5995, 'lng' => 120.9842, 'distance' => 500, 'acknowledged' => false]);

        $this->post(route('admin.theft-alerts.acknowledge', $alert->id))
            ->assertRedirect();

        $this->assertDatabaseHas('accidents', ['id' => $alert->id, 'acknowledged' => true]);
        $this->assertDatabaseHas('geofence_breaches', ['id' => $breach->id, 'acknowledged' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'theft_alert_acknowledged']);
    }

    public function test_outside_red_pin_creates_alert_no_duplicate_and_return_resolves(): void
    {
        config(['services.device_api_key' => 'test-device-key']);
        $this->adminAuth();

        // Create an explicit active geofence so this test is deterministic and
        // independent of any config/DB state leaked by earlier tests in the suite.
        Geofence::query()->update(['isActive' => false]);
        Geofence::create([
            'name' => 'Test Riding Zone',
            'centerLat' => 7.0990,
            'centerLng' => 125.6470,
            'radius' => 500,
            'warningThreshold' => 100,
            'shapeType' => 'circle',
            'isActive' => true,
            'alertEnabled' => true,
        ]);

        // Bicycle placed OUTSIDE the active geofence (center 7.0990/125.6470, radius 500).
        $bike = $this->makeBicycle(['status' => Bicycle::STATUS_RENTED]);
        $bike->refresh();

        // 1) A red pin (zone_level=breach) must have a matching open theft alert
        //    auto-created on the read path and appear in the live theft log.
        $this->getJson(route('admin.theft-alerts.live'))
            ->assertOk()
            ->assertJsonPath('bicycles.0.id', $bike->id)
            ->assertJsonPath('bicycles.0.zone_level', 'breach')
            ->assertJsonPath('alerts.0.bicycleId', $bike->id)
            ->assertJsonPath('alerts.0.status', 'open');

        $this->assertDatabaseHas('accidents', [
            'bicycleId' => $bike->id,
            'type' => 'theft',
            'status' => 'open',
        ]);

        // 2) Repeated polling must NOT create duplicate open alerts for the same red pin.
        $this->getJson(route('admin.theft-alerts.live'))->assertOk();
        $this->getJson(route('admin.theft-alerts.live'))->assertOk();
        $this->getJson(route('admin.theft-alerts.live'))->assertOk();

        $this->assertSame(
            1,
            Accident::where('bicycleId', $bike->id)->where('type', 'theft')->where('status', 'open')->count()
        );

        // 3) Bicycle returns INSIDE via the live GPS ingestion path → the open
        //    alert is resolved (kept for history), not deleted, and drops off the log.
        $this->postJson('/api/gps/location', [
            'bicycle_id' => $bike->id,
            'lat' => 7.0990,
            'lng' => 125.6470,
        ], ['X-API-Key' => config('services.device_api_key')])
            ->assertOk();

        $this->assertDatabaseHas('accidents', [
            'bicycleId' => $bike->id,
            'type' => 'theft',
            'status' => 'returned',
        ]);
        $this->assertSame(
            0,
            Accident::where('bicycleId', $bike->id)->where('type', 'theft')->where('status', 'open')->count()
        );

        $this->getJson(route('admin.theft-alerts.live'))
            ->assertOk()
            ->assertJsonPath('bicycles.0.zone_level', 'safe')
            ->assertJsonMissingPath('alerts.0');
    }

    // ---- Audit ----

    public function test_audit_index_with_filters(): void
    {
        $this->adminAuth();
        $user = $this->makeRider();
        AuditLog::record('test_action', $user->id, ['k' => 'v']);

        $this->get(route('admin.audit-log.index'))
            ->assertOk();

        $this->get(route('admin.audit-log.index', ['action' => 'test_action', 'userId' => $user->id, 'date_from' => now()->subDay()->toDateString(), 'date_to' => now()->addDay()->toDateString()]))
            ->assertOk();
    }

    // ---- Admin Notifications ----

    public function test_admin_notifications_index_renders(): void
    {
        $this->adminAuth();
        $this->makeRider();
        $this->get(route('admin.notifications.index'))->assertOk();
    }

    public function test_admin_notification_broadcast(): void
    {
        $this->adminAuth();
        $rider = $this->makeRider();
        $anotherRider = $this->makeRider();

        $this->postJson(route('admin.notifications.store'), [
            'title' => 'Hello',
            'message' => 'World',
            'type' => 'info',
            'recipientType' => 'broadcast',
        ])->assertOk()->assertJson(['message' => 'Notification sent successfully.']);

        $this->assertDatabaseHas('notifications', ['userId' => $rider->id, 'title' => 'Hello']);
        $this->assertDatabaseHas('notifications', ['userId' => $anotherRider->id, 'title' => 'Hello']);
    }

    public function test_admin_notification_single(): void
    {
        $this->adminAuth();
        $rider = $this->makeRider();
        $otherRider = $this->makeRider();

        $this->postJson(route('admin.notifications.store'), [
            'title' => 'Single',
            'message' => 'Msg',
            'type' => 'info',
            'recipientType' => 'single',
            'user_id' => $rider->id,
        ])->assertOk();

        $this->assertDatabaseHas('notifications', ['userId' => $rider->id, 'title' => 'Single']);
        $this->assertDatabaseMissing('notifications', ['userId' => $otherRider->id, 'title' => 'Single']);
    }

    public function test_admin_notification_multi(): void
    {
        $this->adminAuth();
        $r1 = $this->makeRider();
        $r2 = $this->makeRider();
        $r3 = $this->makeRider();

        $this->postJson(route('admin.notifications.store'), [
            'title' => 'Multi',
            'message' => 'Msg',
            'type' => 'warning',
            'recipientType' => 'multi',
            'user_ids' => [$r1->id, $r2->id],
        ])->assertOk();

        $this->assertDatabaseHas('notifications', ['userId' => $r1->id, 'title' => 'Multi']);
        $this->assertDatabaseHas('notifications', ['userId' => $r2->id, 'title' => 'Multi']);
        $this->assertDatabaseMissing('notifications', ['userId' => $r3->id, 'title' => 'Multi']);
    }

    public function test_admin_notification_store_form_post_redirects_instead_of_raw_json(): void
    {
        $this->adminAuth();
        $rider = $this->makeRider();

        // A plain (non-AJAX) form post must redirect with a flash message and
        // must NOT dump a raw JSON body to the browser.
        $this->post(route('admin.notifications.store'), [
            'title' => 'Plain',
            'message' => 'Form',
            'type' => 'info',
            'recipientType' => 'single',
            'user_id' => $rider->id,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('notifications', ['userId' => $rider->id, 'title' => 'Plain']);
    }

    public function test_admin_notification_validation_error(): void
    {
        $this->adminAuth();
        $this->post(route('admin.notifications.store'), ['title' => '', 'recipientType' => 'broadcast'])
            ->assertSessionHasErrors(['title', 'message', 'type']);
    }

    // ---- API Notifications ----

    public function test_api_notifications_index_with_filters(): void
    {
        $rider = $this->makeRider();
        Notification::create(['userId' => $rider->id, 'title' => 'A', 'message' => 'm', 'type' => 'general', 'read' => false]);

        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/notifications?type=general&read=0&per_page=5')
            ->assertOk();
    }

    public function test_api_notifications_unread_count(): void
    {
        $rider = $this->makeRider();
        Notification::create(['userId' => $rider->id, 'title' => 'A', 'message' => 'm', 'read' => false]);
        Notification::create(['userId' => $rider->id, 'title' => 'B', 'message' => 'm', 'read' => true]);

        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/notifications/unread-count')
            ->assertOk()
            ->assertJson(['unread_count' => 1]);
    }

    public function test_api_notifications_mark_read(): void
    {
        $rider = $this->makeRider();
        $n = Notification::create(['userId' => $rider->id, 'title' => 'A', 'message' => 'm', 'read' => false]);

        $this->actingAs($rider, 'sanctum')
            ->putJson("/api/notifications/{$n->id}/read")
            ->assertOk();

        $this->assertDatabaseHas('notifications', ['id' => $n->id, 'read' => true]);
    }

    public function test_api_notifications_mark_read_own_only(): void
    {
        $rider = $this->makeRider();
        $other = $this->makeRider();
        $n = Notification::create(['userId' => $other->id, 'title' => 'A', 'message' => 'm', 'read' => false]);

        $this->actingAs($rider, 'sanctum')
            ->putJson("/api/notifications/{$n->id}/read")
            ->assertStatus(404);
    }

    public function test_api_notifications_mark_all_read(): void
    {
        $rider = $this->makeRider();
        Notification::create(['userId' => $rider->id, 'title' => 'A', 'message' => 'm', 'read' => false]);
        Notification::create(['userId' => $rider->id, 'title' => 'B', 'message' => 'm', 'read' => false]);

        $this->actingAs($rider, 'sanctum')
            ->putJson('/api/notifications/read-all')
            ->assertOk();

        $this->assertSame(0, Notification::where('userId', $rider->id)->where('read', false)->count());
    }
}
