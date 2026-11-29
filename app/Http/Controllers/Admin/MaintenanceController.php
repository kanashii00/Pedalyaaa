<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bicycle;
use App\Models\MaintenanceRecord;
use App\Services\MaintenanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MaintenanceController extends Controller
{
    public function __construct(private MaintenanceService $maintenanceService) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $this->maintenanceService->reconcileAccidentMaintenance();

        $statusFilter = $request->input('status');
        $activeStatuses = [MaintenanceRecord::STATUS_SCHEDULED, MaintenanceRecord::STATUS_IN_PROGRESS];
        $historyStatuses = [MaintenanceRecord::STATUS_COMPLETED, MaintenanceRecord::STATUS_CANCELLED];

        // Preserve old bookmarked history filters, but keep the active table
        // strictly limited to scheduled and in-progress work.
        if ($statusFilter && in_array($statusFilter, $historyStatuses, true)) {
            return redirect()->route('admin.maintenance.history', $request->query());
        }

        $activeQuery = $this->filteredMaintenanceQuery($request)->whereIn('status', $activeStatuses);
        if ($statusFilter && in_array($statusFilter, $activeStatuses, true)) {
            $activeQuery->where('status', $statusFilter);
        }

        $activeMaintenance = $activeQuery->latest()->paginate(20);
        $maintenance = $activeMaintenance;
        $maintenanceHistory = collect();
        $showHistory = false;

        return $this->maintenanceView($maintenance, $activeMaintenance, $maintenanceHistory, $showHistory);
    }

    /** Completed and cancelled records live in their own archive view. */
    public function history(Request $request): Response
    {
        $historyStatuses = [MaintenanceRecord::STATUS_COMPLETED, MaintenanceRecord::STATUS_CANCELLED];
        $historyQuery = $this->filteredMaintenanceQuery($request)->whereIn('status', $historyStatuses);

        if ($request->filled('status') && in_array($request->input('status'), $historyStatuses, true)) {
            $historyQuery->where('status', $request->input('status'));
        }

        $maintenanceHistory = $historyQuery->latest()->paginate(20);
        $maintenance = $maintenanceHistory;
        $activeMaintenance = collect();
        $showHistory = true;

        return $this->maintenanceView($maintenance, $activeMaintenance, $maintenanceHistory, $showHistory);
    }

    private function filteredMaintenanceQuery(Request $request)
    {
        $query = MaintenanceRecord::with('bicycle');

        if ($request->filled('bicycleId')) {
            $query->where('bicycleId', $request->input('bicycleId'));
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        return $query;
    }

    private function maintenanceView($maintenance, $activeMaintenance, $maintenanceHistory, bool $showHistory): Response
    {
        $bicycles = Bicycle::where('status', '!=', Bicycle::STATUS_REMOVED)->orderBy('name')->get();
        $maintenanceTabCounts = [
            'active' => MaintenanceRecord::whereIn('status', [
                MaintenanceRecord::STATUS_SCHEDULED,
                MaintenanceRecord::STATUS_IN_PROGRESS,
            ])->count(),
            'history' => MaintenanceRecord::whereIn('status', [
                MaintenanceRecord::STATUS_COMPLETED,
                MaintenanceRecord::STATUS_CANCELLED,
            ])->count(),
        ];

        return response()->view('admin.maintenance', compact(
            'maintenance',
            'activeMaintenance',
            'maintenanceHistory',
            'bicycles',
            'showHistory',
            'maintenanceTabCounts',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bicycleId' => ['required', 'exists:bicycles,id'],
            'description' => ['required', 'string', 'max:1000'],
            'type' => ['required', 'string', 'in:routine,repair,battery,lock_mechanism,gps_module,frame,other'],
            'severity' => ['nullable', 'string', 'in:low,medium,high,critical'],
            'scheduledDate' => ['nullable', 'date'],
            'estimatedCost' => ['nullable', 'numeric', 'min:0'],
            'technician' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $bicycle = Bicycle::find($validated['bicycleId']);

        $existing = MaintenanceRecord::where('bicycleId', $validated['bicycleId'])
            ->whereIn('status', [MaintenanceRecord::STATUS_SCHEDULED, MaintenanceRecord::STATUS_IN_PROGRESS])
            ->first();

        if ($existing) {
            return back()->withErrors(['bicycleId' => 'This bicycle already has an active maintenance record (#'.$existing->id.').']);
        }

        $maintenance = MaintenanceRecord::create([
            'bicycleId' => $validated['bicycleId'],
            'bicycleName' => $bicycle?->name ?? '',
            'description' => $validated['description'],
            'type' => $validated['type'],
            'severity' => $validated['severity'] ?? 'low',
            'scheduledDate' => $validated['scheduledDate'] ?? null,
            'estimatedCost' => $validated['estimatedCost'] ?? null,
            'technician' => $validated['technician'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => MaintenanceRecord::STATUS_SCHEDULED,
            'createdBy' => auth()->id(),
        ]);

        if ($bicycle && $bicycle->status !== Bicycle::STATUS_MAINTENANCE) {
            // Maintenance itself applies to every bicycle, in service or not. Only
            // the in-service unit has a smart lock to secure as part of it; a
            // parked bicycle keeps the lock state it is recorded in, because that
            // is the physical truth and there is no device to change it.
            $bicycle->update($bicycle->isInService()
                ? [
                    'status' => Bicycle::STATUS_MAINTENANCE,
                    'lockStatus' => Bicycle::LOCK_LOCKED,
                ]
                : ['status' => Bicycle::STATUS_MAINTENANCE]);
        }

        AuditLog::record('maintenance_created', auth()->id(), [
            'maintenanceId' => $maintenance->id,
            'bicycleId' => $validated['bicycleId'],
        ]);

        return back()->with('success', 'Maintenance record created.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        return $this->updateMaintenanceStatus($request, $id, 'maintenance_updated', 'Maintenance record updated.');
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        return $this->updateMaintenanceStatus($request, $id, 'maintenance_status_updated', 'Maintenance status updated.')
            // The shared admin layout still turns the success flash below into
            // its normal top-right toast. This flag suppresses only the
            // redundant in-page banner for Maintenance Schedule status edits.
            ->with('suppressSuccessBanner', true);
    }

    private function updateMaintenanceStatus(Request $request, int $id, string $auditAction, string $successMessage): RedirectResponse
    {
        $maintenance = MaintenanceRecord::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:scheduled,in_progress,completed,cancelled'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (in_array($maintenance->status, [MaintenanceRecord::STATUS_COMPLETED, MaintenanceRecord::STATUS_CANCELLED])) {
            return back()->withErrors(['status' => 'Cannot change the status of a completed or cancelled record.']);
        }

        if ($validated['status'] === 'completed') {
            $validated['completedDate'] = now();
        }

        $previousMaintenanceStatus = $maintenance->status;

        $maintenance->update($validated);

        AuditLog::record($auditAction, auth()->id(), [
            'maintenanceId' => $maintenance->id,
            'status' => $validated['status'],
            'outcome' => 'success',
            'changes' => [
                'status' => ['from' => $previousMaintenanceStatus, 'to' => $validated['status']],
            ],
        ]);

        return back()->with('success', $successMessage);
    }
}
