<?php

namespace App\Services;

use App\Models\Accident;
use App\Models\Bicycle;
use App\Models\DeviceCommand;
use App\Models\DeviceStatus;
use App\Models\Rental;
use App\Models\User;
use Carbon\Carbon;

class IoTService
{
    protected NotificationService $notificationService;

    protected GeofenceService $geofenceService;

    protected DeviceCommandService $deviceCommands;

    public function __construct(NotificationService $notificationService, GeofenceService $geofenceService, DeviceCommandService $deviceCommands)
    {
        $this->notificationService = $notificationService;
        $this->geofenceService = $geofenceService;
        $this->deviceCommands = $deviceCommands;
    }

    /**
     * Queue a command for a bicycle's device, or null when the bicycle is not
     * in service. See DeviceCommandService::sendCommand() for why that gate
     * lives there.
     */
    public function sendCommand(int $bicycleId, string $command, array $params, ?User $user = null): ?DeviceCommand
    {
        return $this->deviceCommands->sendCommand($bicycleId, $command, $params, $user);
    }

    public function acknowledgeDeviceCommand(
        int $deviceCommandId,
        ?string $result = null,
        string $status = 'executed'
    ): bool {
        return $this->deviceCommands->acknowledgeDeviceCommand($deviceCommandId, $result, $status);
    }

    public function getPendingCommands(int $bicycleId): array
    {
        return $this->deviceCommands->getPendingCommands($bicycleId);
    }

    public function processHeartbeat(array $data): array
    {
        $timestamp = Carbon::now();

        $bicycleId = $this->bicycleIdFrom($data);
        $bicycle = $bicycleId ? Bicycle::find($bicycleId) : null;

        if ($bicycle) {
            $this->handleHeartbeatForBicycle($bicycle, $data, $timestamp);
        }

        return [
            'received' => true,
            'timestamp' => $timestamp->toIso8601String(),
            'commands' => $this->getPendingCommands((int) $bicycleId),
        ];
    }

    private function bicycleIdFrom(array $data): mixed
    {
        return $data['bicycleId'] ?? $data['bicycle_id'] ?? $data['bicycle'] ?? null;
    }

    private function handleHeartbeatForBicycle(Bicycle $bicycle, array $data, Carbon $timestamp): void
    {
        $previousLockStatus = $bicycle->lockStatus;

        $bicycle->update($this->buildHeartbeatUpdateData($bicycle, $data, $timestamp));

        DeviceStatus::create([
            'bicycleId' => $bicycle->id,
            'gps' => $this->gpsPayload($data),
            ...$this->speedSensorPayload($bicycle, $data),
            'battery' => $this->batteryPayload($data),
            'lockStatus' => $bicycle->lockStatus,
            'deviceVersion' => $data['firmware'] ?? null,
            'uptime' => $data['uptime'] ?? null,
            'type' => 'heartbeat',
            'eventTimestamp' => $timestamp,
        ]);

        $this->detectParkedReturn($bicycle, $previousLockStatus, $timestamp);

        $impact = HelperService::valueOf($data, ['impact', 'impact_force', 'impactForce']);
        if ($impact !== null && (float) $impact > 0) {
            $this->handleImpactDetection($bicycle, (float) $impact, $data);
        }

    }

    /**
     * Open the automatic return-grace window as soon as the bicycle reports
     * itself parked.
     *
     * While a rental is running the firmware holds the servo released, so a
     * heartbeat that reports locked=true means the rider has physically
     * re-engaged the lock - the signal that they are back. The unlock -> lock
     * transition is what is required for a running rental, because a bicycle
     * still carrying its parked lock state when the rental starts would look
     * identical and would end a ride that has not begun yet.
     *
     * Rentals already in the return flow accept the level alone: markRideEnded()
     * records the lock on the server before the device ever confirms it, so no
     * transition is observable from here.
     *
     * RentalService is resolved lazily rather than injected: RentalService
     * itself depends on IoTService, and a constructor cycle would never finish
     * building either of them.
     */
    private function detectParkedReturn(Bicycle $bicycle, ?string $previousLockStatus, Carbon $timestamp): void
    {
        if ($bicycle->lockStatus !== Bicycle::LOCK_LOCKED || ! $bicycle->isInService()) {
            return;
        }

        $rental = Rental::query()
            ->where('bicycleId', $bicycle->id)
            ->whereIn('status', [
                Rental::STATUS_ACTIVE,
                Rental::STATUS_OVERDUE,
                Rental::STATUS_EXPIRED,
                Rental::STATUS_AWAITING_RETURN,
            ])
            ->whereNull('returnDeadline')
            ->latest('id')
            ->first();

        if ($rental === null) {
            return;
        }

        $alreadyReturning = in_array($rental->status, [
            Rental::STATUS_EXPIRED,
            Rental::STATUS_AWAITING_RETURN,
        ], true);

        if (! $alreadyReturning && $previousLockStatus !== Bicycle::LOCK_UNLOCKED) {
            return;
        }

        app(RentalService::class)->startAutomaticReturnGrace($rental, $timestamp);
    }

    private function buildHeartbeatUpdateData(Bicycle $bicycle, array $data, Carbon $timestamp): array
    {
        $updateData = ['lastHeartbeat' => $timestamp];

        $battery = HelperService::valueOf($data, ['batteryLevel', 'battery_level', 'battery']);
        if ($battery !== null) {
            $updateData['batteryLevel'] = (int) max(0, min(100, (float) $battery));
        }

        // Only a unit with hardware owns its lock state. A parked bicycle has no
        // servo to move, so a heartbeat claiming "unlocked" (or locked) for it is
        // noise from a device that should not be reporting at all, and must not
        // overwrite the recorded physical position. Battery telemetry is still
        // accepted, but heartbeat GPS may be only a cached fix and is not treated
        // as a current position; fresh fixes arrive through GpsIngestService.
        if (array_key_exists('locked', $data) && $bicycle->isInService()) {
            $updateData['lockStatus'] = $data['locked']
                ? Bicycle::LOCK_LOCKED
                : Bicycle::LOCK_UNLOCKED;
        }

        return $updateData;
    }

    private function gpsPayload(array $data): ?array
    {
        if (! isset($data['lat'], $data['lng'])) {
            return null;
        }

        return [
            'lat' => $data['lat'],
            'lng' => $data['lng'],
            'speed' => $data['speed'] ?? $data['velocity'] ?? 0,
        ];
    }

    private function speedSensorPayload(Bicycle $bicycle, array $data): array
    {
        return HallSpeedTelemetry::attributesFor($bicycle, $data);
    }

    private function batteryPayload(array $data): ?array
    {
        $battery = HelperService::valueOf($data, ['batteryLevel', 'battery_level', 'battery']);

        return $battery !== null ? ['level' => (float) $battery] : null;
    }

    public function processAccidentReport(array $data): array
    {
        $bicycleId = $data['bicycleId'] ?? $data['bicycle_id'] ?? null;
        $bicycle = $bicycleId ? Bicycle::find($bicycleId) : null;
        $classification = strtoupper((string) (
            $data['classification']
                ?? $data['sensor_context']['classification']
                ?? 'POTENTIAL_ACCIDENT'
        ));
        if (! in_array($classification, ['POTENTIAL_FALL', 'IMPACT_DETECTED', 'POTENTIAL_ACCIDENT'], true)) {
            $classification = 'POTENTIAL_ACCIDENT';
        }
        $hasImpactValue = array_key_exists('impact', $data)
            || array_key_exists('impact_force', $data)
            || array_key_exists('impactForce', $data);
        $impactDetected = array_key_exists('impact_detected', $data)
            ? (bool) $data['impact_detected']
            : $hasImpactValue;
        $impact = $impactDetected
            ? (float) ($data['impact'] ?? $data['impact_force'] ?? $data['impactForce'] ?? 0)
            : null;
        $severity = $this->determineSeverity($impact ?? 0.0);

        $sensorContext = $data['sensor_context'] ?? [];
        $sensorContext['classification'] = $classification;
        $sensorContext['detectionSource'] = $data['detection_source'] ?? 'mpu6050';
        $sensorContext['detectionTrigger'] = $data['detection_trigger']
            ?? ($sensorContext['detectionTrigger'] ?? null);
        $sensorContext['detectionReason'] = $data['detection_reason'] ?? null;
        $sensorContext['impactDetected'] = $impactDetected;
        $sensorContext['gpsSpeedKmh'] = $data['gps_speed_kmh'] ?? null;
        $sensorContext['gpsFixAgeMs'] = $data['gps_fix_age_ms'] ?? null;
        $sensorContext['rotationDps'] = $data['rotation_dps'] ?? null;
        $sensorContext['tiltDegrees'] = $data['tilt_degrees'] ?? null;
        $eventTimestamp = $data['timestamp'] ?? ($sensorContext['eventTimestamp'] ?? null);
        $sensorContext['eventTimestamp'] = $eventTimestamp;
        $sensorContext['bicycleSerial'] = $bicycle?->serialNumber;

        $gps = $sensorContext['gps'] ?? [];
        $gpsStatus = $data['gps_fix_status'] ?? ($gps['fixStatus'] ?? null);
        if ($gpsStatus === null) {
            $gpsStatus = isset($data['lat'], $data['lng']) ? 'fresh' : 'unavailable';
        }
        $gps['fixStatus'] = $gpsStatus;
        $gps['available'] = $gpsStatus === 'fresh' && isset($data['lat'], $data['lng']);
        if (array_key_exists('gps_speed_kmh', $data)) {
            $gps['speedKmh'] = $data['gps_speed_kmh'];
        }
        $gpsFixAgeMs = $data['gps_fix_age_ms'] ?? ($gps['fixAgeMs'] ?? ($gps['lastKnownFixAgeMs'] ?? null));
        if ($gpsFixAgeMs !== null && $eventTimestamp !== null) {
            $eventTime = \Illuminate\Support\Carbon::parse($eventTimestamp);
            $gps['locationTimestamp'] = $eventTime->copy()
                ->subMilliseconds((int) $gpsFixAgeMs)
                ->toIso8601String();
        }
        $sensorContext['gps'] = $gps;

        $hall = $sensorContext['hall'] ?? [];
        if (array_key_exists('speedKmh', $data)) {
            $hall['speedKmh'] = $data['speedKmh'];
        }
        if (array_key_exists('hall_speed_before_kmh', $data)) {
            $hall['speedBeforeKmh'] = $data['hall_speed_before_kmh'];
        }
        if (array_key_exists('speedSensorStatus', $data)) {
            $hall['status'] = $data['speedSensorStatus'];
        }
        if (array_key_exists('hallPulseCount', $data)) {
            $hall['pulseCount'] = $data['hallPulseCount'];
        }
        $hallPulseAgeMs = $data['hallPulseAgeMs'] ?? ($hall['lastPulseAgeMs'] ?? null);
        if ($hallPulseAgeMs !== null) {
            $hall['lastPulseAgeMs'] = $hallPulseAgeMs;
            if ($eventTimestamp !== null) {
                $hall['lastPulseAt'] = \Illuminate\Support\Carbon::parse($eventTimestamp)
                    ->subMilliseconds((int) $hallPulseAgeMs)
                    ->toIso8601String();
            }
        }
        $sensorContext['hall'] = $hall;

        $attributes = [
            'bicycleId' => $bicycleId,
            'type' => $data['type'] ?? 'accident',
            'severity' => $severity,
            'gpsLocation' => $gpsStatus === 'fresh' && isset($data['lat'], $data['lng'])
                ? ['lat' => $data['lat'], 'lng' => $data['lng']]
                : null,
            'accelerometerData' => $data['accelerometer'] ?? $data['accelerometerData'] ?? null,
            'impactForce' => $impact,
            'speedKmh' => $bicycle ? $this->hallSpeedForAccident($bicycle, $data) : null,
            'sensorContext' => $sensorContext,
            'description' => $data['description'] ?? match ($classification) {
                'POTENTIAL_FALL' => 'Potential fall detected by MPU6050; awaiting administrator review.',
                'IMPACT_DETECTED' => 'Impact detected by MPU6050; awaiting administrator review.',
                default => 'Potential accident detected by MPU6050; awaiting administrator review.',
            },
            'status' => 'open',
            'acknowledged' => false,
            'alertSent' => true,
            'reportedBy' => $data['device_id'] ?? 'iot_device',
        ];
        $eventId = $data['event_id'] ?? null;
        $accident = $eventId !== null
            ? Accident::firstOrCreate(['deviceEventId' => $eventId], [
                ...$attributes,
                'deviceEventId' => $eventId,
            ])
            : Accident::create($attributes);

        if ($accident->wasRecentlyCreated && $bicycle) {
            app(MaintenanceService::class)->placeBicycleInMaintenance(
                $bicycle,
                'Maintenance required following a reported bicycle incident.',
                null,
                $accident,
            );
        } elseif ($bicycle && $bicycle->status === Bicycle::STATUS_MAINTENANCE) {
            app(MaintenanceService::class)->ensureAccidentMaintenanceRecord($bicycle, $accident);
        }

        if ($accident->wasRecentlyCreated) {
            $this->notifyAccident($accident, $severity);
        }

        return [
            'accidentId' => $accident->id,
            'severity' => $severity,
            'status' => 'reported',
            'duplicate' => ! $accident->wasRecentlyCreated,
        ];
    }

    public function processGeofenceAlert(array $data): array
    {
        $bicycleId = $data['bicycleId'] ?? $data['bicycle_id'] ?? null;
        $bicycle = Bicycle::findOrFail($bicycleId);
        $lat = $bicycle->currentLat;
        $lng = $bicycle->currentLng;

        if ($lat === null || $lng === null || ! GpsIngestService::hasFreshFix($bicycle->lastGpsUpdate)) {
            return ['status' => 'ignored', 'reason' => 'No fresh GPS fix is available.'];
        }

        $geofenceResult = $this->geofenceService->checkPointInGeofence((float) $lat, (float) $lng);
        $gpsLog = $bicycle->latestGpsLog;
        $accuracy = $gpsLog
            && (float) $gpsLog->lat === (float) $lat
            && (float) $gpsLog->lng === (float) $lng
                ? ($gpsLog->accuracy !== null ? (float) $gpsLog->accuracy : null)
                : null;
        $theftService = app(TheftDetectionService::class);

        if (! $theftService->isReliableOutsideFix($geofenceResult, $accuracy)) {
            return ['status' => 'ignored', 'reason' => 'The current GPS fix does not confirm a geofence breach.'];
        }

        $incident = $theftService->openOrUpdateTheftAlert(
            $bicycle,
            (float) $lat,
            (float) $lng,
            $geofenceResult['distanceOutside'] ?? null,
            $geofenceResult
        );

        if (! $incident) {
            return ['status' => 'ignored', 'reason' => 'The incident was already resolved and the bicycle has not re-entered the zone.'];
        }

        return [
            'alertId' => $incident->id,
            'status' => 'logged',
        ];
    }

    public function getDeviceStatus(int $bicycleId): ?DeviceStatus
    {
        return DeviceStatus::where('bicycleId', $bicycleId)
            ->latest('eventTimestamp')
            ->first();
    }

    private function handleImpactDetection(Bicycle $bicycle, float $impact, array $data): void
    {
        if ($impact < 2.0) {
            return;
        }

        $severity = $this->determineSeverity($impact);

        Accident::create([
            'bicycleId' => $bicycle->id,
            'type' => 'impact_detected',
            'severity' => $severity,
            'gpsLocation' => isset($data['lat'], $data['lng']) ? ['lat' => $data['lat'], 'lng' => $data['lng']] : null,
            'accelerometerData' => $data['accelerometer'] ?? null,
            'impactForce' => $impact,
            'speedKmh' => $this->hallSpeedForAccident($bicycle, $data),
            'description' => 'Impact detected with force: '.$impact.'g',
            'status' => 'open',
            'acknowledged' => false,
            'reportedBy' => $data['device_id'] ?? 'iot_device',
        ]);

        $this->notifyAdmins(
            'Impact / Accident Detected',
            "Abnormal movement or impact detected on bicycle {$bicycle->id} (force: {$impact}g, severity: {$severity})."
        );
    }

    private function hallSpeedForAccident(Bicycle $bicycle, array $data): ?float
    {
        $telemetry = HallSpeedTelemetry::attributesFor($bicycle, $data);
        if (! in_array($telemetry['speedSensorStatus'], ['active', 'stopped'], true)
            || $telemetry['speedKmh'] === null) {
            return null;
        }

        return (float) $telemetry['speedKmh'];
    }

    private function determineSeverity(float $impact): string
    {
        return match (true) {
            $impact >= 8.0 => 'critical',
            $impact >= 5.0 => 'major',
            $impact >= 2.0 => 'moderate',
            default => 'minor',
        };
    }

    private function notifyAccident(Accident $accident, string $severity): void
    {
        $classification = $accident->sensorContext['classification'] ?? 'POTENTIAL_ACCIDENT';
        $title = match ($classification) {
            'POTENTIAL_FALL' => 'Potential Fall Detected',
            'IMPACT_DETECTED' => 'Impact Detected',
            default => 'Potential Accident Detected',
        };
        $this->notifyAdmins(
            $title,
            "{$classification} on bicycle {$accident->bicycleId}. Severity: {$severity}. Administrator review required."
        );
    }

    private function notifyAdmins(string $title, string $message): void
    {
        $admins = User::where('role', User::ROLE_ADMIN)->pluck('id')->all();

        if (! empty($admins)) {
            $this->notificationService->createForUsers($admins, $title, $message, 'system');
        }
    }
}
