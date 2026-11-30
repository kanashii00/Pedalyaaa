<?php

namespace App\Services;

use App\Models\Accident;
use App\Models\Bicycle;
use App\Models\MaintenanceRecord;
use App\Models\Rental;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Suffix appended to an end-date filter so it covers the entire final day.
     */
    private const END_OF_DAY = ' 23:59:59';

    /**
     * True when the filter key is present and not empty.
     */
    private function hasFilter(array $filters, string $key): bool
    {
        return isset($filters[$key]) && $filters[$key] !== '';
    }

    /**
     * Rental statuses that represent completed/settled rides. Revenue and
     * return-count queries use this so both "completed" (legacy) and
     * "returned" (confirmed Returns) rentals stay in sync.
     */
    private function settledStatuses(): array
    {
        return [Rental::STATUS_COMPLETED, Rental::STATUS_RETURNED];
    }

    public function getDashboardStats(): array
    {
        $now = Carbon::now();
        $today = $now->copy()->startOfDay();
        $tomorrow = $today->copy()->addDay();
        $monthStart = $now->copy()->startOfMonth();
        $weekStart = $today->copy()->subDays(6);

        $bicycles = $this->dashboardBicycleStats($now);
        $rentalData = $this->dashboardRentalData($now, $today, $tomorrow, $monthStart, $weekStart);
        $rentals = $rentalData['stats'];
        $users = $this->userCounts();
        $incidentData = $this->dashboardIncidentData($now);
        $maintenanceRequests = MaintenanceRecord::whereIn('status', ['scheduled', 'in_progress'])->count();
        $peakHours = $this->peakHours($now);

        $utilization = ((int) ($bicycles->total ?? 0) > 0)
            ? round(((int) ($rentals->active_count ?? 0) / (int) $bicycles->total) * 100, 1)
            : 0;

        $theftActive = (int) ($incidentData['stats']->theft_active ?? 0);
        $unacknowledgedIncidents = (int) ($incidentData['stats']->unacknowledged_count ?? 0);

        return [
            'bicycles' => [
                'total' => (int) ($bicycles->total ?? 0),
                'available' => (int) ($bicycles->available_count ?? 0),
                'rented' => (int) ($bicycles->rented_count ?? 0),
                'maintenance' => (int) ($bicycles->maintenance_count ?? 0),
                'lowBattery' => (int) ($bicycles->low_battery_count ?? 0),
            ],
            'rentals' => [
                'active' => (int) ($rentals->active_count ?? 0),
                'todayTotal' => (int) ($rentals->today_total ?? 0),
                'totalCompleted' => (int) ($rentals->completed_count ?? 0),
                'reserved' => (int) ($rentals->reserved_count ?? 0),
                'returnedToday' => (int) ($rentals->returned_today ?? 0),
                'weekly' => (int) ($rentals->weekly_total ?? 0),
            ],
            'users' => [
                'total' => (int) ($users->total ?? 0),
                'verified' => (int) ($users->verified_count ?? 0),
                'pendingVerification' => (int) ($users->pending_count ?? 0),
            ],
            'devices' => [
                'iotOnline' => (int) ($bicycles->iot_online ?? 0),
                'gpsOnline' => (int) ($bicycles->gps_online ?? 0),
                'total' => (int) ($bicycles->total ?? 0),
            ],
            'alerts' => [
                'theftActive' => $theftActive,
                'accidentActive' => $unacknowledgedIncidents,
                'activeAlerts' => $theftActive + $unacknowledgedIncidents,
                'maintenanceRequests' => $maintenanceRequests,
            ],
            'revenue' => [
                'today' => (float) ($rentals->today_revenue ?? 0),
                'total' => (float) ($rentals->total_revenue ?? 0),
                'monthly' => (float) ($rentals->monthly_revenue ?? 0),
            ],
            'incidents' => [
                'unacknowledged' => $unacknowledgedIncidents,
            ],
            'monthlyRentals' => (int) ($rentals->monthly_rentals ?? 0),
            'monthlyRevenueLabels' => $rentalData['monthlyRevenueLabels'],
            'monthlyRevenueData' => $rentalData['monthlyRevenueData'],
            'monthlyRentalsLabels' => $rentalData['monthlyRentalsLabels'],
            'monthlyRentalsData' => $rentalData['monthlyRentalsData'],
            'weeklyLabels' => $rentalData['weeklyLabels'],
            'weeklyData' => $rentalData['weeklyData'],
            'peakLabels' => $peakHours['peakLabels'],
            'peakData' => $peakHours['peakData'],
            'battery' => [
                'low' => (int) ($bicycles->battery_low ?? 0),
                'mid' => (int) ($bicycles->battery_mid ?? 0),
                'good' => (int) ($bicycles->battery_good ?? 0),
                'full' => (int) ($bicycles->battery_full ?? 0),
            ],
            'utilization' => $utilization,
            'theftTrendData' => $incidentData['theftTrendData'],
            'accidentTrendData' => $incidentData['accidentTrendData'],
        ];
    }

    private function dashboardBicycleStats(Carbon $now): ?object
    {
        $grammar = DB::connection()->getQueryGrammar();
        $status = $grammar->wrap('status');
        $batteryLevel = $grammar->wrap('batteryLevel');
        $lastHeartbeat = $grammar->wrap('lastHeartbeat');
        $lastGpsUpdate = $grammar->wrap('lastGpsUpdate');

        return Bicycle::query()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN {$status} = ? THEN 1 ELSE 0 END) as available_count,
            SUM(CASE WHEN {$status} = ? THEN 1 ELSE 0 END) as rented_count,
            SUM(CASE WHEN {$status} = ? THEN 1 ELSE 0 END) as maintenance_count,
            SUM(CASE WHEN {$batteryLevel} < 20 THEN 1 ELSE 0 END) as low_battery_count,
            SUM(CASE WHEN {$batteryLevel} <= 20 THEN 1 ELSE 0 END) as battery_low,
            SUM(CASE WHEN {$batteryLevel} > 20 AND {$batteryLevel} <= 50 THEN 1 ELSE 0 END) as battery_mid,
            SUM(CASE WHEN {$batteryLevel} > 50 AND {$batteryLevel} <= 80 THEN 1 ELSE 0 END) as battery_good,
            SUM(CASE WHEN {$batteryLevel} > 80 THEN 1 ELSE 0 END) as battery_full,
            SUM(CASE WHEN {$lastHeartbeat} >= ? THEN 1 ELSE 0 END) as iot_online,
            SUM(CASE WHEN {$lastGpsUpdate} >= ? THEN 1 ELSE 0 END) as gps_online
        ", [
            Bicycle::STATUS_AVAILABLE,
            Bicycle::STATUS_RENTED,
            Bicycle::STATUS_MAINTENANCE,
            $now->copy()->subMinutes(5),
            $now->copy()->subMinutes(5),
        ])->first();
    }

    private function userCounts(): ?object
    {
        return User::selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN verified = true THEN 1 ELSE 0 END) as verified_count,
            SUM(CASE WHEN verified = false THEN 1 ELSE 0 END) as pending_count
        ')->first();
    }

    private function dashboardRentalData(
        Carbon $now,
        Carbon $today,
        Carbon $tomorrow,
        Carbon $monthStart,
        Carbon $weekStart
    ): array {
        $grammar = DB::connection()->getQueryGrammar();
        $status = $grammar->wrap('status');
        $createdAt = $grammar->wrap('created_at');
        $updatedAt = $grammar->wrap('updated_at');
        $totalFee = $grammar->wrap('totalFee');
        $settledStatuses = $this->settledStatuses();

        $selects = [
            "SUM(CASE WHEN {$status} = ? THEN 1 ELSE 0 END) as active_count",
            "SUM(CASE WHEN {$status} = ? THEN 1 ELSE 0 END) as completed_count",
            "SUM(CASE WHEN {$status} = ? THEN 1 ELSE 0 END) as reserved_count",
            "SUM(CASE WHEN {$createdAt} >= ? AND {$createdAt} < ? THEN 1 ELSE 0 END) as today_total",
            "SUM(CASE WHEN {$status} IN (?, ?) AND {$updatedAt} >= ? AND {$updatedAt} < ? THEN 1 ELSE 0 END) as returned_today",
            "SUM(CASE WHEN {$createdAt} >= ? THEN 1 ELSE 0 END) as weekly_total",
            "SUM(CASE WHEN {$status} IN (?, ?) AND {$updatedAt} >= ? AND {$updatedAt} < ? THEN {$totalFee} ELSE 0 END) as today_revenue",
            "SUM(CASE WHEN {$status} IN (?, ?) THEN {$totalFee} ELSE 0 END) as total_revenue",
            "SUM(CASE WHEN {$status} IN (?, ?) AND {$updatedAt} >= ? THEN {$totalFee} ELSE 0 END) as monthly_revenue",
            "SUM(CASE WHEN {$createdAt} >= ? THEN 1 ELSE 0 END) as monthly_rentals",
        ];
        $bindings = [
            Rental::STATUS_ACTIVE,
            Rental::STATUS_COMPLETED,
            Rental::STATUS_PENDING,
            $today,
            $tomorrow,
            ...$settledStatuses,
            $today,
            $tomorrow,
            $weekStart,
            ...$settledStatuses,
            $today,
            $tomorrow,
            ...$settledStatuses,
            ...$settledStatuses,
            $monthStart,
            $monthStart,
        ];

        $monthlyRevenueLabels = [];
        $monthlyRevenueData = [];
        $monthlyRentalsLabels = [];
        $monthlyRentalsData = [];
        $firstMonth = $monthStart->copy()->subMonths(11);

        for ($i = 0; $i < 12; $i++) {
            $month = $firstMonth->copy()->addMonths($i);
            $nextMonth = $month->copy()->addMonth();
            $monthlyRevenueLabels[] = $month->format('M');
            $monthlyRentalsLabels[] = $month->format('M');

            $selects[] = "SUM(CASE WHEN {$createdAt} >= ? AND {$createdAt} < ? THEN 1 ELSE 0 END) as chart_month_rentals_{$i}";
            $bindings[] = $month;
            $bindings[] = $nextMonth;
            $selects[] = "SUM(CASE WHEN {$status} IN (?, ?) AND {$updatedAt} >= ? AND {$updatedAt} < ? THEN {$totalFee} ELSE 0 END) as chart_month_revenue_{$i}";
            $bindings = array_merge($bindings, $settledStatuses, [$month, $nextMonth]);
        }

        $weeklyLabels = [];
        $weeklyData = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $nextDay = $day->copy()->addDay();
            $weeklyLabels[] = $day->format('D');
            $selects[] = "SUM(CASE WHEN {$createdAt} >= ? AND {$createdAt} < ? THEN 1 ELSE 0 END) as chart_week_{$i}";
            $bindings[] = $day;
            $bindings[] = $nextDay;
        }

        $stats = Rental::query()->selectRaw(implode(",\n", $selects), $bindings)->first();

        for ($i = 0; $i < 12; $i++) {
            $monthlyRentalsData[] = (int) ($stats->{'chart_month_rentals_'.$i} ?? 0);
            $monthlyRevenueData[] = (float) ($stats->{'chart_month_revenue_'.$i} ?? 0);
        }
        for ($i = 0; $i < 7; $i++) {
            $weeklyData[] = (int) ($stats->{'chart_week_'.$i} ?? 0);
        }

        return compact(
            'stats',
            'monthlyRevenueLabels',
            'monthlyRevenueData',
            'monthlyRentalsLabels',
            'monthlyRentalsData',
            'weeklyLabels',
            'weeklyData',
        );
    }

    private function peakHours(Carbon $now): array
    {
        $recentRentals = Rental::where('created_at', '>=', $now->copy()->subDays(7))
            ->get(['created_at']);

        $hourCounts = [];
        foreach ($recentRentals as $recentRental) {
            $hour = (int) $recentRental->created_at->format('H');
            $hourCounts[$hour] = ($hourCounts[$hour] ?? 0) + 1;
        }

        $peakLabels = [];
        $peakData = [];
        for ($h = 0; $h < 24; $h++) {
            $peakLabels[] = Carbon::createFromTime($h, 0)->format('gA');
            $peakData[] = (int) ($hourCounts[$h] ?? 0);
        }

        return compact('peakLabels', 'peakData');
    }

    private function dashboardIncidentData(Carbon $now): array
    {
        $grammar = DB::connection()->getQueryGrammar();
        $acknowledged = $grammar->wrap('acknowledged');
        $createdAt = $grammar->wrap('created_at');
        $type = $grammar->wrap('type');
        $selects = [
            "SUM(CASE WHEN {$acknowledged} = ? THEN 1 ELSE 0 END) as unacknowledged_count",
            "SUM(CASE WHEN {$type} = ? AND {$acknowledged} = ? THEN 1 ELSE 0 END) as theft_active",
        ];
        $bindings = [false, 'theft', false];
        $theftTrendData = [];
        $accidentTrendData = [];
        $firstMonth = $now->copy()->startOfMonth()->subMonths(11);

        for ($i = 0; $i < 12; $i++) {
            $month = $firstMonth->copy()->addMonths($i);
            $nextMonth = $month->copy()->addMonth();
            $selects[] = "SUM(CASE WHEN {$type} = ? AND {$createdAt} >= ? AND {$createdAt} < ? THEN 1 ELSE 0 END) as theft_trend_{$i}";
            array_push($bindings, 'theft', $month, $nextMonth);
            $selects[] = "SUM(CASE WHEN {$createdAt} >= ? AND {$createdAt} < ? THEN 1 ELSE 0 END) as incident_trend_{$i}";
            array_push($bindings, $month, $nextMonth);
        }

        $stats = Accident::query()->selectRaw(implode(",\n", $selects), $bindings)->first();

        for ($i = 0; $i < 12; $i++) {
            $theftTrendData[] = (int) ($stats->{'theft_trend_'.$i} ?? 0);
            $accidentTrendData[] = (int) ($stats->{'incident_trend_'.$i} ?? 0);
        }

        return compact('stats', 'theftTrendData', 'accidentTrendData');
    }

    public function getRentalReport(array $filters): array
    {
        $query = Rental::with(['rider', 'bicycle']);

        if (isset($filters['start_date']) && $filters['start_date'] !== '') {
            $query->where('created_at', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date']) && $filters['end_date'] !== '') {
            $query->where('created_at', '<=', $filters['end_date'] . self::END_OF_DAY);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['payment_status']) && $filters['payment_status'] !== '') {
            $query->where('paymentStatus', $filters['payment_status']);
        }
        if (isset($filters['riderId']) && $filters['riderId'] !== '') {
            $query->where('riderId', $filters['riderId']);
        }
        if (isset($filters['bicycleId']) && $filters['bicycleId'] !== '') {
            $query->where('bicycleId', $filters['bicycleId']);
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('rentalId', 'like', "%{$search}%")
                  ->orWhere('riderName', 'like', "%{$search}%")
                  ->orWhere('riderEmail', 'like', "%{$search}%")
                  ->orWhere('bicycleName', 'like', "%{$search}%");
            });
        }

        $rentals = $query->orderBy('created_at', 'desc')->get();

        $completed = $rentals->whereIn('status', $this->settledStatuses());

        $summary = [
            'total' => $rentals->count(),
            'active' => $rentals->where('status', 'active')->count(),
            'awaiting_return' => $rentals->where('status', Rental::STATUS_AWAITING_RETURN)->count(),
            'completed' => $completed->count(),
            'returned' => $rentals->where('status', Rental::STATUS_RETURNED)->count(),
            'cancelled' => $rentals->where('status', 'cancelled')->count(),
            'overdue' => $rentals->where('status', 'overdue')->count(),
            'pending' => $rentals->where('status', 'pending')->count(),
            'totalRevenue' => $completed->sum('totalFee'),
            'averageFee' => $completed->avg('totalFee') ?? 0,
        ];

        return [
            'reportId' => $this->generateReportId(),
            'summary' => $summary,
            'data' => $rentals,
        ];
    }

    public function getRevenueReport(array $filters, string $groupBy = 'month'): array
    {
        $query = Rental::whereIn('status', $this->settledStatuses());

        if (isset($filters['start_date'])) {
            $query->where('updated_at', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date'])) {
            $query->where('updated_at', '<=', $filters['end_date']);
        }

        $dateFormat = match ($groupBy) {
            'day' => 'Y-m-d',
            'week' => 'Y-W',
            'month' => 'Y-m',
            'year' => 'Y',
            default => 'Y-m',
        };

        $rentals = $query->get(['updated_at', 'totalFee', 'durationMinutes']);

        $grouped = [];
        foreach ($rentals as $rental) {
            $period = Carbon::parse($rental->updated_at)->format($dateFormat);
            if (!isset($grouped[$period])) {
                $grouped[$period] = ['total_rentals' => 0, 'total_revenue' => 0, 'total_duration_minutes' => 0];
            }
            $grouped[$period]['total_rentals']++;
            $grouped[$period]['total_revenue'] += (float) $rental->totalFee;
            $grouped[$period]['total_duration_minutes'] += (int) $rental->durationMinutes;
        }

        $data = collect($grouped)
            ->map(function (array $values, string $period) {
                $values['period'] = $period;
                $values['avg_revenue'] = $values['total_rentals'] > 0
                    ? $values['total_revenue'] / $values['total_rentals']
                    : 0;
                return (object) $values;
            })
            ->sortBy('period')
            ->values();

        $summary = [
            'totalRevenue' => $data->sum('total_revenue'),
            'totalRentals' => $data->sum('total_rentals'),
            'averageRevenue' => $data->avg('total_revenue') ?? 0,
            'periods' => $data->count(),
        ];

        return [
            'reportId' => $this->generateReportId(),
            'summary' => $summary,
            'data' => $data,
        ];
    }

    public function getIncidentReport(array $filters): array
    {
        $query = Accident::with(['bicycle', 'rider']);

        if (isset($filters['start_date'])) {
            $query->where('created_at', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date'])) {
            $query->where('created_at', '<=', $filters['end_date']);
        }
        if (isset($filters['severity']) && $filters['severity'] !== '') {
            $query->where('severity', $filters['severity']);
        }
        if (isset($filters['type']) && $filters['type'] !== '') {
            $query->where('type', $filters['type']);
        }

        $accidents = $query->orderBy('created_at', 'desc')->get();

        $theftIncidents = $accidents->where('type', 'theft');

        $summary = [
            'total' => $accidents->count(),
            'critical' => $accidents->where('severity', 'critical')->count(),
            'major' => $accidents->where('severity', 'major')->count(),
            'moderate' => $accidents->where('severity', 'moderate')->count(),
            'minor' => $accidents->where('severity', 'minor')->count(),
            'theftIncidents' => $theftIncidents->count(),
            'acknowledged' => $accidents->where('acknowledged', true)->count(),
            'unacknowledged' => $accidents->where('acknowledged', false)->count(),
        ];

        return [
            'reportId' => $this->generateReportId(),
            'summary' => $summary,
            'data' => $accidents,
        ];
    }

    public function getAccidentReport(array $filters): array
    {
        $query = Accident::with(['bicycle', 'rider']);

        // Sync with Accident Monitoring: only surface accident / impact-detected records.
        $query->whereIn('type', ['accident', 'impact_detected']);

        if ($this->hasFilter($filters, 'type')) {
            $query->where('type', $filters['type']);
        }

        if ($this->hasFilter($filters, 'start_date')) {
            $query->where('created_at', '>=', $filters['start_date']);
        }
        if ($this->hasFilter($filters, 'end_date')) {
            $query->where('created_at', '<=', $filters['end_date'] . self::END_OF_DAY);
        }
        if ($this->hasFilter($filters, 'severity')) {
            $query->where('severity', $filters['severity']);
        }
        if ($this->hasFilter($filters, 'status')) {
            $query->where('status', $filters['status']);
        }
        if ($this->hasFilter($filters, 'bicycleId')) {
            $query->where(function ($query) use ($filters) {
                $query->where('bicycleId', $filters['bicycleId'])
                    ->orWhere('bicycleIdSnapshot', $filters['bicycleId']);
            });
        }
        if ($this->hasFilter($filters, 'riderId')) {
            $query->where(function ($query) use ($filters) {
                $query->where('riderId', $filters['riderId'])
                    ->orWhere('riderIdSnapshot', $filters['riderId'])
                    ->orWhere('reportedBy', $filters['riderId']);
            });
        }
        if ($this->hasFilter($filters, 'search')) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('actionTaken', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%")
                  ->orWhere('bicycleName', 'like', "%{$search}%")
                  ->orWhere('bicycleSerial', 'like', "%{$search}%")
                  ->orWhere('riderName', 'like', "%{$search}%")
                  ->orWhere('rentalReference', 'like', "%{$search}%");
            });
        }

        $accidents = $query->orderBy('created_at', 'desc')->get();

        $summary = [
            'total' => $accidents->count(),
            'active' => $accidents->where('status', 'open')->count(),
            'resolved' => $accidents->where('status', 'resolved')->count(),
            'critical' => $accidents->where('severity', 'critical')->count(),
            'major' => $accidents->where('severity', 'major')->count(),
            'acknowledged' => $accidents->where('acknowledged', true)->count(),
        ];

        return [
            'reportId' => $this->generateReportId(),
            'summary' => $summary,
            'data' => $accidents,
        ];
    }

    public function getBicycleReport(array $filters): array
    {
        $query = Bicycle::with('rentals');

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%")
                  ->orWhere('serialNumber', 'like', "%{$search}%");
            });
        }

        $bicycles = $query->orderBy('totalRentals', 'desc')->get();

        $summary = [
            'total' => $bicycles->count(),
            'available' => $bicycles->where('status', Bicycle::STATUS_AVAILABLE)->count(),
            'rented' => $bicycles->where('status', Bicycle::STATUS_RENTED)->count(),
            'maintenance' => $bicycles->where('status', Bicycle::STATUS_MAINTENANCE)->count(),
            'lowBattery' => $bicycles->where('batteryLevel', '<', 20)->count(),
            'totalRentals' => $bicycles->sum('totalRentals'),
            'totalRevenue' => $bicycles->flatMap->rentals
                ->whereIn('status', $this->settledStatuses())
                ->sum('totalFee'),
        ];

        return [
            'reportId' => $this->generateReportId(),
            'summary' => $summary,
            'data' => $bicycles,
        ];
    }

    public function getTheftReport(array $filters): array
    {
        $query = Accident::with(['bicycle', 'rider'])->where('type', 'theft');

        if (isset($filters['start_date']) && $filters['start_date'] !== '') {
            $query->where('created_at', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date']) && $filters['end_date'] !== '') {
            $query->where('created_at', '<=', $filters['end_date'] . self::END_OF_DAY);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['bicycleId']) && $filters['bicycleId'] !== '') {
            $query->where(function ($query) use ($filters) {
                $query->where('bicycleId', $filters['bicycleId'])
                    ->orWhere('bicycleIdSnapshot', $filters['bicycleId']);
            });
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('actionTaken', 'like', "%{$search}%")
                    ->orWhere('bicycleName', 'like', "%{$search}%")
                    ->orWhere('bicycleSerial', 'like', "%{$search}%")
                    ->orWhere('riderName', 'like', "%{$search}%")
                    ->orWhere('rentalReference', 'like', "%{$search}%");
            });
        }

        $thefts = $query->orderBy('created_at', 'desc')->get();

        $summary = [
            'total' => $thefts->count(),
            'open' => $thefts->where('status', 'open')->count(),
            'resolved' => $thefts->whereIn('status', ['resolved', 'closed'])->count(),
            'critical' => $thefts->where('severity', 'critical')->count(),
            'major' => $thefts->where('severity', 'major')->count(),
            'moderate' => $thefts->where('severity', 'moderate')->count(),
            'minor' => $thefts->where('severity', 'minor')->count(),
            'acknowledged' => $thefts->where('acknowledged', true)->count(),
            'unacknowledged' => $thefts->where('acknowledged', false)->count(),
        ];

        return [
            'reportId' => $this->generateReportId(),
            'summary' => $summary,
            'data' => $thefts,
        ];
    }

    public function getCustomerReport(array $filters): array
    {
        $query = User::where('role', 'rider')->withCount('rentals');
        if (isset($filters['start_date']) && $filters['start_date'] !== '') {
            $query->where('created_at', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date']) && $filters['end_date'] !== '') {
            $query->where('created_at', '<=', $filters['end_date'] . self::END_OF_DAY);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['verified']) && $filters['verified'] !== '') {
            $query->where('verified', $filters['verified'] === '1');
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phoneNumber', 'like', "%{$search}%")
                  ->orWhere('studentId', 'like', "%{$search}%");
            });
        }

        $customers = $query->orderBy('created_at', 'desc')->get();

        $allRiders = User::where('role', 'rider');

        $totalCustomers = (clone $allRiders)->count();
        $verifiedCount = (clone $allRiders)->where('verified', true)->count();
        $pendingCount = (clone $allRiders)->where('verified', false)->count();
        $blacklistedCount = (clone $allRiders)->where('status', 'blacklisted')->count();
        $activeCount = (clone $allRiders)->where('status', 'active')->count();

        $summary = [
            'total' => $totalCustomers,
            'verified' => $verifiedCount,
            'pending' => $pendingCount,
            'blacklisted' => $blacklistedCount,
            'active' => $activeCount,
        ];

        return [
            'reportId' => $this->generateReportId(),
            'summary' => $summary,
            'data' => $customers,
        ];
    }

    public function generateReportId(): string
    {
        $date = Carbon::now()->format('Ymd');
        $random = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

        return "RPT-{$date}-{$random}";
    }
}
