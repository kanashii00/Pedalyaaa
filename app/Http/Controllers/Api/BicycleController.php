<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BicycleResource;
use App\Models\Bicycle;
use App\Services\CacheRegistry;
use App\Services\GeofenceService;
use App\Services\GpsIngestService;
use App\Services\IoTService;
use App\Services\RiderCacheService;
use App\Services\TheftDetectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class BicycleController extends Controller
{
    private const BICYCLE_NOT_FOUND = 'Bicycle not found';

    public function __construct(
        private RiderCacheService $riderCacheService,
    ) {}

    public function nearby(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'radius' => 'nullable|numeric|min:100|max:10000',
        ]);

        $lat = $validated['lat'];
        $lng = $validated['lng'];
        $radiusMeters = $validated['radius'] ?? 1000;

        $latDelta = $radiusMeters / 111320;
        $lngDelta = $radiusMeters / (111320 * cos(deg2rad($lat)));

        $bicycles = Bicycle::rentable()
            ->where('currentLat', '>=', $lat - $latDelta)
            ->where('currentLat', '<=', $lat + $latDelta)
            ->where('currentLng', '>=', $lng - $lngDelta)
            ->where('currentLng', '<=', $lng + $lngDelta)
            ->get()
            ->map(function ($bicycle) use ($lat, $lng) {
                $bicycle->distance = $this->haversine($lat, $lng, $bicycle->currentLat, $bicycle->currentLng);

                return $bicycle;
            })
            ->sortBy('distance')
            ->values();

        return response()->json([
            'bicycles' => BicycleResource::collection($bicycles),
            'count' => $bicycles->count(),
            'radius' => $radiusMeters,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(Bicycle::STATUSES)],
            'model' => 'nullable|string',
            'search' => 'nullable|string',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);
        $status = $validated['status'] ?? 'all';

        $query = Bicycle::query();

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['model'])) {
            $query->where('model', $validated['model']);
        }

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('serialNumber', 'like', "%{$search}%");
            });
        }

        // Search/model filters produce unbounded keys, so only the bounded
        // catalog combinations (status + per_page) are cached. BicycleObserver
        // invalidates these keys whenever catalog data changes.
        $cacheable = empty($validated['model']) && empty($validated['search']);

        if ($cacheable) {
            $cacheKey = CacheRegistry::bicycleIndexKey($status, $perPage);
            $page = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();

            [$items, $total] = Cache::remember($cacheKey, CacheRegistry::TTL_AVAILABLE_BICYCLES, function () use ($query, $perPage) {
                $paginator = $query->orderByDesc('updated_at')->paginate($perPage);

                return [$paginator->items(), $paginator->total()];
            });

            $bicycles = new \Illuminate\Pagination\LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $page,
                [
                    'path' => \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPath(),
                    'query' => $request->query(),
                ]
            );

            return BicycleResource::collection($bicycles);
        }

        $bicycles = $query->orderByDesc('updated_at')->paginate($perPage);

        return BicycleResource::collection($bicycles);
    }

    public function show(int $id): BicycleResource|JsonResponse
    {
        // Cache the static catalog record; live telemetry / GPS / lock state
        // are loaded fresh so real-time consumers never see stale data.
        $bicycle = $this->riderCacheService->bicycleCatalog($id);

        if (! $bicycle) {
            return response()->json(['message' => self::BICYCLE_NOT_FOUND], 404);
        }

        $bicycle->load(['latestTelemetry', 'latestGpsLog']);

        return new BicycleResource($bicycle);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'serialNumber' => 'required|string|unique:bicycles,serialNumber',
            'model' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'hourlyRate' => 'nullable|numeric|min:0',
            'currentLat' => 'nullable|numeric|between:-90,90',
            'currentLng' => 'nullable|numeric|between:-180,180',
            'batteryLevel' => 'nullable|numeric|between:0,100',
        ]);

        $validated['status'] = 'available';
        $bicycle = Bicycle::create($validated);

        return response()->json([
            'message' => 'Bicycle created successfully',
            'bicycle' => new BicycleResource($bicycle),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $bicycle = Bicycle::find($id);

        if (! $bicycle) {
            return response()->json(['message' => self::BICYCLE_NOT_FOUND], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'serialNumber' => 'sometimes|string|unique:bicycles,serialNumber,'.$id,
            'model' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'hourlyRate' => 'nullable|numeric|min:0',
            'currentLat' => 'nullable|numeric|between:-90,90',
            'currentLng' => 'nullable|numeric|between:-180,180',
            'batteryLevel' => 'nullable|numeric|between:0,100',
            'status' => ['nullable', 'string', Rule::in(Bicycle::STATUSES)],
        ]);

        $bicycle->update($validated);

        if (array_key_exists('currentLat', $validated) || array_key_exists('currentLng', $validated)) {
            $this->reconcilePosition($bicycle);
        }

        return response()->json([
            'message' => 'Bicycle updated successfully',
            'bicycle' => new BicycleResource($bicycle->fresh()),
        ]);
    }

    /**
     * When a bicycle's coordinates are written directly (admin/API edit, seed,
     * etc.), evaluate the geofence so an outside position immediately gets a
     * single open theft alert and an inside position resolves it. This keeps the
     * red pins on the shared map and the Theft Alert Log in sync.
     */
    private function reconcilePosition(Bicycle $bicycle): void
    {
        $lat = $bicycle->currentLat;
        $lng = $bicycle->currentLng;
        if (
            $lat === null
            || $lng === null
            || ! GpsIngestService::hasFreshFix($bicycle->lastGpsUpdate)
        ) {
            return;
        }

        $geofenceService = app(GeofenceService::class);
        $theftService = app(TheftDetectionService::class);
        $result = $geofenceService->checkPointInGeofence((float) $lat, (float) $lng);

        Log::debug('[ApiBicycle] reconcile position', [
            'bicycleId' => $bicycle->id,
            'lat' => $lat,
            'lng' => $lng,
            'inside' => $result['inside'] ?? null,
            'level' => $result['level'] ?? null,
        ]);

        if (! ($result['inside'] ?? false)) {
            $theftService->ensureActiveAlertForOutside(
                $bicycle,
                (float) $lat,
                (float) $lng,
                $result['distanceOutside'] ?? null,
                $result
            );
        } elseif (! in_array($result['level'] ?? null, ['approaching', 'warning'], true)) {
            $theftService->resolveAlertOnReturn($bicycle);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        $bicycle = Bicycle::find($id);

        if (! $bicycle) {
            return response()->json(['message' => self::BICYCLE_NOT_FOUND], 404);
        }

        $bicycle->delete();

        return response()->json(['message' => 'Bicycle deleted successfully']);
    }

    public function lock(Request $request, int $id): JsonResponse
    {
        $bicycle = Bicycle::find($id);

        if (! $bicycle) {
            return response()->json(['message' => self::BICYCLE_NOT_FOUND], 404);
        }

        $validated = $request->validate([
            'locked' => 'required|boolean',
        ]);

        $command = app(IoTService::class)->sendCommand(
            $bicycle->id,
            $validated['locked'] ? 'lock' : 'unlock',
            [],
            $request->user()
        );

        return response()->json([
            'message' => $validated['locked'] ? 'Lock command queued' : 'Unlock command queued',
            'command' => $command,
            'bicycle' => new BicycleResource($bicycle->fresh()),
        ]);
    }

    public function telemetry(int $id): JsonResponse
    {
        $bicycle = Bicycle::with('latestTelemetry')->find($id);

        if (! $bicycle) {
            return response()->json(['message' => self::BICYCLE_NOT_FOUND], 404);
        }

        return response()->json([
            'telemetry' => $bicycle->latestTelemetry,
        ]);
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
