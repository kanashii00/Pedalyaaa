@extends('layouts.admin')

@section('title', 'Accident Reports')

@section('styles')
<style>
    /* ============================================================
       ACCIDENT MONITORING TABLE & MODAL STYLES
       ============================================================ */

    /* Clickable bicycle name with subtle hover */
    .accident-bike-link,
    .accident-bike-link *,
    .theft-bike-link,
    .theft-bike-link * {
        cursor: pointer !important;
    }
    .accident-bike-link,
    .theft-bike-link {
        color: var(--text-1, #f8fafc);
        text-decoration: none;
        display: inline-block;
        transition: color 0.18s ease, text-decoration 0.18s ease;
        position: relative;
        z-index: 1;
    }
    .accident-bike-link:hover,
    .accident-bike-link:focus,
    .theft-bike-link:hover,
    .theft-bike-link:focus {
        color: var(--brand, #10b981) !important;
        text-decoration: underline;
        text-underline-offset: 3px;
    }
    .accident-bike-link:hover .fw-semibold,
    .accident-bike-link:focus .fw-semibold,
    .theft-bike-link:hover .fw-semibold,
    .theft-bike-link:focus .fw-semibold {
        color: var(--brand, #10b981) !important;
    }

    /* Modal Acknowledgment Card (Theft Detection styling) */
    .theft-modal-ack-card {
        background: rgba(16, 185, 129, 0.08);
        border: 1px solid rgba(16, 185, 129, 0.25);
        border-radius: 10px;
        transition: all 0.2s ease;
    }
    .theft-modal-ack-card.is-unacknowledged {
        background: rgba(245, 158, 11, 0.08);
        border-color: rgba(245, 158, 11, 0.3);
    }
    .acc-ack-icon {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    /* Consistent Badges */
    .theft-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        line-height: 1.25;
        white-space: nowrap;
    }
    .theft-badge--critical {
        background: rgba(220, 38, 38, 0.15);
        color: #ef4444;
        border: 1px solid rgba(220, 38, 38, 0.35);
    }
    .theft-badge--warning {
        background: rgba(217, 119, 6, 0.15);
        color: #f59e0b;
        border: 1px solid rgba(217, 119, 6, 0.35);
    }
    .theft-badge--info {
        background: rgba(14, 165, 233, 0.15);
        color: #38bdf8;
        border: 1px solid rgba(14, 165, 233, 0.35);
    }
    .theft-badge--success {
        background: rgba(22, 163, 74, 0.15);
        color: #22c55e;
        border: 1px solid rgba(22, 163, 74, 0.35);
    }
    .theft-badge--neutral {
        background: rgba(148, 163, 184, 0.12);
        color: #94a3b8;
        border: 1px solid rgba(148, 163, 184, 0.25);
    }

    /* Modal Dialog Fixed Header/Footer & Scrollable Body */
    #accidentDetailModal .admin-modal__dialog {
        max-width: 780px;
        width: 92vw;
        max-height: 88vh;
        display: flex;
        flex-direction: column;
    }
    #accidentDetailModal .admin-modal__head {
        flex-shrink: 0;
        padding: 16px 22px;
        border-bottom: 1px solid var(--border-subtle);
    }
    #accidentDetailModal .admin-modal__body {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: 18px 22px;
    }
    #accidentDetailModal .admin-modal__foot {
        flex-shrink: 0;
        padding: 14px 22px;
        border-top: 1px solid var(--border-subtle);
        background: var(--surface);
    }

    /* Summary Card (Section B) */
    .acc-summary-card {
        background: rgba(220, 38, 38, 0.06);
        border: 1px solid rgba(220, 38, 38, 0.2);
        border-radius: 10px;
        padding: 12px 18px;
        display: flex;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
    }
    .acc-summary-item {
        display: flex;
        flex-direction: column;
        gap: 3px;
    }
    .acc-meta-label {
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--text-3, #94a3b8);
    }
    .acc-summary-divider {
        width: 1px;
        height: 28px;
        background: rgba(255, 255, 255, 0.1);
    }

    /* Modal Cards (Sections C, D, E) */
    .theft-modal-section {
        background: var(--bg-surface-2, rgba(255, 255, 255, 0.03));
        border: 1px solid var(--border-subtle, rgba(255, 255, 255, 0.08));
        border-radius: 10px;
        padding: 14px 16px;
    }
    .theft-modal-section__title {
        font-size: 0.78rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--text-3, #94a3b8);
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .acc-card-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 12px 14px;
    }
    .acc-field-group {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }
    .acc-field-group--full {
        grid-column: 1 / -1;
    }
    .acc-field-label {
        font-size: 10.5px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-3, #94a3b8);
        line-height: 1.2;
    }
    .acc-field-value {
        font-size: 13.5px;
        font-weight: 600;
        color: var(--text-1, #f8fafc);
        word-break: break-word;
        line-height: 1.35;
    }

    /* Mobile adjustments */
    @media (max-width: 575.98px) {
        .acc-summary-card {
            flex-direction: column;
            align-items: flex-start;
            gap: 10px;
        }
        .acc-summary-divider {
            display: none;
        }
        .acc-card-grid {
            grid-template-columns: 1fr;
        }
        #accidentDetailModal .admin-modal__body {
            padding: 14px 16px;
        }
    }

    /* Spinner animation */
    .spin {
        animation: spin-animation 1s linear infinite;
    }
    @keyframes spin-animation {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
</style>
@endsection

@section('page-header')
    <h1>Accident Reports</h1>
    <p>View and manage safety incidents, bicycle reports, and administrator responses</p>
@endsection

@section('actions')
    <button class="btn-admin btn-admin--secondary" onclick="location.reload()">
        <i class="bi bi-arrow-clockwise me-1"></i>Refresh
    </button>
@endsection

@section('content')
<div class="admin-table-wrap">
    <div class="admin-table-toolbar">
        <div class="grow"><i class="bi bi-search"></i><input type="text" data-table-search placeholder="Search accident reports..."></div>
    </div>
    <div class="table-responsive">
    <table class="admin-table">
        <thead>
            <tr>
                <th class="sortable">Bicycle <span class="sort-ind"></span></th>
                <th class="sortable">Type <span class="sort-ind"></span></th>
                <th class="sortable">Severity <span class="sort-ind"></span></th>
                <th class="sortable">Rider <span class="sort-ind"></span></th>
                <th class="sortable">Rental <span class="sort-ind"></span></th>
                <th class="sortable">Description <span class="sort-ind"></span></th>
                <th class="sortable">Location <span class="sort-ind"></span></th>
                <th class="sortable">Timestamp <span class="sort-ind"></span></th>
                <th class="sortable">Acknowledged <span class="sort-ind"></span></th>
                <th class="col-actions">Actions</th>
            </tr>
        </thead>
        <tbody id="accidentReportsTableBody">
            @forelse($incidents as $accident)
            @php
                $hasGps = !empty($accident->gpsLocation['lat']) && !empty($accident->gpsLocation['lng']);
                $mapParams = ['bike' => $accident->bicycleId];
                if ($hasGps) {
                    $mapParams['lat'] = $accident->gpsLocation['lat'];
                    $mapParams['lng'] = $accident->gpsLocation['lng'];
                }
                $rentalRef = $accident->rentalId ? ('#' . $accident->rentalId) : ($accident->bicycle?->currentRental ? ('#' . $accident->bicycle->currentRental->id) : null);
                $classification = strtoupper((string) ($accident->sensorContext['classification'] ?? ''));
                $displayDescription = match ($classification) {
                    'POTENTIAL_FALL' => 'The bicycle may have fallen. Please review this incident.',
                    'IMPACT_DETECTED' => 'An impact was detected. Please review this incident.',
                    'POTENTIAL_ACCIDENT' => 'A possible accident was detected. Please review this incident.',
                    default => str_ireplace('MPU6050', 'motion sensor', $accident->description ?: 'Incident reported.'),
                };
            @endphp
            <tr data-accident-row="{{ $accident->id }}">
                <td data-label="Bicycle" class="cell-title">
                    <a href="javascript:void(0)"
                       role="button"
                       class="accident-bike-link"
                       data-view-accident="{{ $accident->id }}"
                       title="View accident #{{ $accident->id }} details">
                        <span class="fw-semibold">{{ $accident->bicycle->name ?? ('Bicycle #' . $accident->bicycleId) }}</span>
                        @if($accident->bicycle?->serialNumber)
                            <span class="text-muted small d-block font-monospace">{{ $accident->bicycle->serialNumber }}</span>
                        @endif
                    </a>
                </td>
                <td data-label="Type">{{ in_array($accident->type, ['accident', 'impact_detected'], true) ? 'Accident' : ucfirst(str_replace('_', ' ', $accident->type)) }}</td>
                <td data-label="Severity">
                    @switch($accident->severity)
                        @case('minor')
                            <span class="theft-badge theft-badge--info">Minor</span>
                            @break
                        @case('moderate')
                            <span class="theft-badge theft-badge--warning">Moderate</span>
                            @break
                        @case('major')
                            <span class="theft-badge theft-badge--critical">Major</span>
                            @break
                        @case('critical')
                            <span class="theft-badge theft-badge--critical">Critical</span>
                            @break
                        @default
                            <span class="theft-badge theft-badge--neutral">{{ ucfirst($accident->severity) }}</span>
                    @endswitch
                </td>
                <td data-label="Rider" class="text-truncate" style="max-width: 170px;" title="{{ $accident->riderDisplayName }}">
                    <span class="{{ $accident->riderDisplayName === 'No Active Rental' ? 'text-muted' : 'text-primary fw-medium' }}">
                        {{ $accident->riderDisplayName }}
                    </span>
                </td>
                <td data-label="Rental">
                    @if($rentalRef)
                        <span class="badge-admin badge-admin--neutral badge-admin--plain">{{ $rentalRef }}</span>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td data-label="Description" class="text-truncate" style="max-width: 200px;" title="{{ $displayDescription }}">
                    {{ $displayDescription }}
                </td>
                <td data-label="Location" class="text-truncate font-monospace" style="max-width: 150px;" title="{{ $hasGps ? $accident->gpsLocation['lat'] . ', ' . $accident->gpsLocation['lng'] : 'No GPS' }}">
                    @if($hasGps)
                        {{ $accident->gpsLocation['lat'] }}, {{ $accident->gpsLocation['lng'] }}
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td data-label="Timestamp"><small>{{ $accident->created_at->format('M d, Y H:i') }}</small></td>
                <td data-label="Acknowledged" data-accident-ack-cell="{{ $accident->id }}">
                    @if($accident->acknowledged)
                        <span class="theft-badge theft-badge--success" title="{{ $accident->acknowledger ? 'Acknowledged by ' . $accident->acknowledger->name : 'Acknowledged' }}">
                            <i class="bi bi-check-circle-fill"></i> Acknowledged
                        </span>
                    @else
                        <span class="theft-badge theft-badge--warning">
                            <i class="bi bi-clock-history"></i> Pending
                        </span>
                    @endif
                </td>
                <td data-label="Actions" class="col-actions">
                    <div class="actions-row">
                        <a href="{{ route('admin.monitoring.index', $mapParams) }}"
                           class="btn-admin btn-admin--ghost btn-admin--sm"
                           title="View on Live GPS Tracking Map"
                           aria-label="View on Map">
                            <i class="bi bi-geo-alt me-1"></i>Map
                        </a>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="10" class="text-center py-4">
                    <x-admin.empty-state icon="bi-activity" title="No accident reports found" />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    </div>

    <div id="accidentReportsPagination">
        @if($incidents->hasPages())
            <div class="p-3 border-top">
                @include('admin.partials.pagination', ['paginator' => $incidents, 'label' => 'Accident report pages'])
            </div>
        @endif
    </div>
</div>

{{-- Detail Modal: Redesigned with exact required hierarchy A -> B -> C -> D -> E -> F --}}
<div class="admin-modal" id="accidentDetailModal">
    <div class="admin-modal__backdrop" data-modal-close></div>
    <div class="admin-modal__dialog admin-modal__dialog--lg">
        {{-- A. Header --}}
        <div class="admin-modal__head d-flex align-items-center justify-content-between">
            <div>
                <h3 class="m-0" id="modalIncidentTitle"><i class="bi bi-activity text-danger me-2"></i>Incident Details</h3>
                <small class="text-muted" id="modalIncidentSubtitle">Review the incident, rider details, and response status.</small>
            </div>
            <button type="button" class="admin-icon-btn" data-modal-close aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>

        {{-- Scrollable Body --}}
        <div class="admin-modal__body">
            <div id="modalLoadingState" class="text-center py-4" style="display: none;">
                <div class="spinner-border text-primary" role="status"></div>
                <p class="text-muted mt-2">Loading incident details...</p>
            </div>

            <div id="modalContentState">
                {{-- B. Incident Summary (Single full-width card with horizontal alignment) --}}
                <div class="acc-summary-card mb-3">
                    <div class="acc-summary-item">
                        <span class="acc-meta-label">Incident ID</span>
                        <span class="theft-badge theft-badge--neutral" id="modalIncidentIdBadge">#—</span>
                    </div>
                    <div class="acc-summary-divider"></div>
                    <div class="acc-summary-item">
                        <span class="acc-meta-label">Incident Type</span>
                        <span class="theft-badge theft-badge--neutral" id="modalTypeBadge">Accident</span>
                    </div>
                    <div class="acc-summary-divider"></div>
                    <div class="acc-summary-item">
                        <span class="acc-meta-label">Severity</span>
                        <span id="modalSeverityBadge"><span class="theft-badge theft-badge--critical">Critical</span></span>
                    </div>
                    <div class="acc-summary-divider"></div>
                    <div class="acc-summary-item">
                        <span class="acc-meta-label">Incident Status</span>
                        <span id="modalStatusBadge"><span class="theft-badge theft-badge--neutral">Open</span></span>
                    </div>
                    <div class="acc-summary-divider"></div>
                    <div class="acc-summary-item text-md-end ms-md-auto">
                        <span class="acc-meta-label">Event timestamp</span>
                        <span class="fw-semibold text-1" id="modalDetectedTime">—</span>
                    </div>
                </div>

                {{-- C. Information cards – two-column grid --}}
                <div class="row g-3 mb-3">
                    {{-- Left card: Bicycle Information --}}
                    <div class="col-md-6">
                        <div class="theft-modal-section h-100 mb-0">
                            <div class="theft-modal-section__title"><i class="bi bi-bicycle text-success"></i> Bicycle Information</div>
                            <div class="acc-card-grid">
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Bicycle Name</span>
                                    <span class="acc-field-value" id="modalBikeName">—</span>
                                </div>
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Serial Number</span>
                                    <span class="acc-field-value font-monospace" id="modalBikeSerial">—</span>
                                </div>
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Impact Detection</span>
                                    <span class="acc-field-value text-danger fw-bold" id="modalImpactForce">—</span>
                                </div>
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Bicycle Speed</span>
                                    <span class="acc-field-value" id="modalHallSpeed">Speed not reported</span>
                                </div>
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Sensor Status</span>
                                    <span class="acc-field-value text-muted" id="modalSensorStatus">Not reported</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Right card: Rider & Rental Information --}}
                    <div class="col-md-6">
                        <div class="theft-modal-section h-100 mb-0">
                            <div class="theft-modal-section__title"><i class="bi bi-person-badge text-success"></i> Rider &amp; Rental Information</div>
                            <div class="acc-card-grid">
                                <div class="acc-field-group acc-field-group--full">
                                    <span class="acc-field-label">Registered Rider</span>
                                    <span class="acc-field-value text-primary fw-semibold" id="modalRiderName">—</span>
                                </div>
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Rental ID</span>
                                    <span class="acc-field-value" id="modalRentalId">—</span>
                                </div>
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Rental Status</span>
                                    <span class="acc-field-value" id="modalRentalStatus">Active</span>
                                </div>
                                <div class="acc-field-group acc-field-group--full">
                                    <span class="acc-field-label">Incident Association</span>
                                    <span class="acc-field-value text-muted" id="modalAccountType">Not reported</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="theft-modal-section mb-3">
                    <div class="theft-modal-section__title"><i class="bi bi-activity text-success"></i> Sensor Information at the Time</div>
                    <div class="acc-card-grid">
                        <div class="acc-field-group">
                            <span class="acc-field-label">How the Alert Was Triggered</span>
                            <span class="acc-field-value" id="modalDetectionReason">Alert details unavailable</span>
                        </div>
                        <div class="acc-field-group">
                            <span class="acc-field-label">Bicycle Movement</span>
                            <span class="acc-field-value" id="modalHallStatus">Not reported</span>
                        </div>
                        <div class="acc-field-group">
                            <span class="acc-field-label">Speed Before the Incident</span>
                            <span class="acc-field-value" id="modalHallSpeedBefore">Speed not reported</span>
                        </div>
                        <div class="acc-field-group">
                            <span class="acc-field-label">GPS Information</span>
                            <span class="acc-field-value" id="modalGpsSpeed">GPS location unavailable</span>
                        </div>
                        <div class="acc-field-group">
                            <span class="acc-field-label">Location Recorded At</span>
                            <span class="acc-field-value" id="modalGpsTimestamp">No location recorded</span>
                        </div>
                        <div class="acc-field-group">
                            <span class="acc-field-label">Wheel Sensor Information</span>
                            <span class="acc-field-value" id="modalHallConfiguration">Wheel movement not reported</span>
                        </div>
                        <div class="acc-field-group">
                            <span class="acc-field-label">Movement and Tilt</span>
                            <span class="acc-field-value" id="modalRotationTilt">Movement and tilt unavailable</span>
                        </div>
                        <div class="acc-field-group acc-field-group--full">
                            <span class="acc-field-label">Sensor Readings Before the Incident</span>
                            <span class="acc-field-value fw-normal" id="modalPreImpactSamples" style="white-space: pre-line;">No sample history recorded.</span>
                        </div>
                    </div>
                </div>

                {{-- D. Location & Telemetry – two-column grid --}}
                <div class="row g-3 mb-3">
                    {{-- Left card: Location Information --}}
                    <div class="col-md-6">
                        <div class="theft-modal-section h-100 mb-0">
                            <div class="theft-modal-section__title"><i class="bi bi-geo-alt text-success"></i> Location Information</div>
                            <div class="d-flex flex-column justify-content-between" style="min-height: 80px;">
                                <div class="acc-field-group mb-2">
                                    <span class="acc-field-label">Recorded Location</span>
                                    <span class="acc-field-value font-monospace" id="modalGpsCoords">Location unavailable</span>
                                </div>
                                <div>
                                    <a href="#" id="modalBtnMap" class="btn-admin btn-admin--soft btn-admin--sm text-info" target="_blank" rel="noopener">
                                        <i class="bi bi-geo-alt-fill me-1"></i>View on Map
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Right card: Sensor Status --}}
                    <div class="col-md-6">
                        <div class="theft-modal-section h-100 mb-0">
                            <div class="theft-modal-section__title"><i class="bi bi-broadcast text-success"></i> Sensor Status</div>
                            <div class="acc-card-grid">
                                <div class="acc-field-group">
                                    <span class="acc-field-label">GPS Status</span>
                                    <span class="acc-field-value text-success" id="modalLocationStatus">Location unavailable</span>
                                </div>
                                <div class="acc-field-group">
                                    <span class="acc-field-label">Motion Sensor</span>
                                    <span class="acc-field-value text-1" id="modalTelemetryImpact">Motion sensor unavailable</span>
                                </div>
                                <div class="acc-field-group acc-field-group--full">
                                    <span class="acc-field-label">Report Source</span>
                                    <span class="acc-field-value text-muted" id="modalTelemetryIngest">Not reported</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- E. Incident Description (Full-width card) --}}
                <div class="theft-modal-section mb-3">
                    <div class="theft-modal-section__title"><i class="bi bi-card-text text-success"></i> Incident Description</div>
                    <div class="acc-field-value fw-normal" id="modalDescription" style="line-height: 1.6; white-space: pre-wrap;">—</div>
                </div>

                {{-- F. Acknowledgment (Full-width card) --}}
                <div class="theft-modal-ack-card p-3 rounded" id="modalAckBanner">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div id="modalAckStatusIcon" class="acc-ack-icon">
                                <i class="bi bi-check-circle-fill text-success" style="font-size: 1.6rem;"></i>
                            </div>
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <strong class="text-1" id="modalAckHeadline" style="font-size: 13.5px;">Incident acknowledged</strong>
                                    <span id="modalAckBadge" class="theft-badge theft-badge--success">Acknowledged</span>
                                </div>
                                <div class="small text-muted mt-1" id="modalAckSubline" data-ack-meta>—</div>
                            </div>
                        </div>
                        <div id="modalAckActionWrap">
                            <button type="button" class="btn-admin btn-admin--primary" id="modalBtnAcknowledge" aria-label="Acknowledge">
                                <i class="bi bi-check-circle me-1"></i>Acknowledge Incident
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. Footer (Always visible, containing only Close button aligned to bottom-right) --}}
        <div class="admin-modal__foot d-flex justify-content-end align-items-center">
            <button type="button" class="btn-admin btn-admin--secondary" data-modal-close>Close</button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
@php
    $controller = app(\App\Http\Controllers\Admin\AccidentController::class);
    $initialAccidents = $incidents->getCollection()->mapWithKeys(function ($accident) use ($controller) {
        return [(string) $accident->id => $controller->formatIncidentPayload($accident)];
    });
    if ($selectedIncident && !$initialAccidents->has((string) $selectedIncident->id)) {
        $initialAccidents->put((string) $selectedIncident->id, $controller->formatIncidentPayload($selectedIncident));
    }
@endphp
<script>
(function () {
    var accidentsData = @json($initialAccidents);
    var accidentsLiveUrl = @json(route('admin.accidents.live', ['page' => $incidents->currentPage()]));
    var currentAccident = null;
    var isAcknowledging = false;
    var accidentFeedSignature = null;
    var accidentFeedInFlight = false;
    var accidentFeedErrorLogged = false;
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var modalEl = document.getElementById('accidentDetailModal');
    var accidentTableBody = document.getElementById('accidentReportsTableBody');

    function appendTextCell(row, label, value, className) {
        var cell = document.createElement('td');
        cell.setAttribute('data-label', label);
        if (className) cell.className = className;
        cell.textContent = value || '';
        row.appendChild(cell);
        return cell;
    }

    function incidentClassification(incident) {
        return String(incident.classification
            || (incident.sensorContext && incident.sensorContext.classification)
            || '').toUpperCase();
    }

    function humanizeClassification(classification) {
        return ({
            POTENTIAL_FALL: 'Possible Bicycle Fall',
            IMPACT_DETECTED: 'Impact Detected',
            POTENTIAL_ACCIDENT: 'Possible Accident'
        })[String(classification || '').toUpperCase()] || '';
    }

    function humanizeIncidentDescription(incident) {
        var classification = incidentClassification(incident);
        if (classification === 'POTENTIAL_FALL') {
            return 'The bicycle may have fallen. Please review this incident.';
        }
        if (classification === 'IMPACT_DETECTED') {
            return 'An impact was detected. Please review this incident.';
        }
        if (classification === 'POTENTIAL_ACCIDENT') {
            return 'A possible accident was detected. Please review this incident.';
        }
        return String(incident.description || 'Incident reported.')
            .replace(/MPU6050/gi, 'motion sensor')
            .replace(/POTENTIAL_FALL/g, 'possible bicycle fall')
            .replace(/POTENTIAL_ACCIDENT/g, 'possible accident')
            .replace(/IMPACT_DETECTED/g, 'impact detected');
    }

    function formatIncidentSpeed(speed) {
        if (speed === null || speed === undefined || !Number.isFinite(Number(speed))) {
            return 'Speed not reported';
        }
        var numericSpeed = Number(speed);
        return numericSpeed === 0
            ? '0 km/h (stationary)'
            : numericSpeed.toFixed(1) + ' km/h';
    }

    function humanizeMovement(movementStatus, sensorStatus) {
        var movement = String(movementStatus || '').toLowerCase().replace(/[\s-]+/g, '_');
        var sensor = String(sensorStatus || '').toLowerCase();
        if (movement === 'stationary' || movement === 'stopped' || sensor === 'stopped') {
            return 'Stationary · Bicycle was not moving when recorded';
        }
        if (movement === 'moving' || sensor === 'active') {
            return 'Moving · Bicycle was in motion when recorded';
        }
        if (movement === 'waiting' || sensor === 'waiting') {
            return 'Movement could not be determined; waiting for a wheel pulse';
        }
        return 'Bicycle movement could not be determined';
    }

    function humanizeDetection(incident) {
        var classification = incidentClassification(incident);
        var context = incident.sensorContext || {};
        var trigger = String(
            incident.detectionTrigger || context.detectionTrigger
            || incident.detectionReason || context.detectionReason || ''
        ).toLowerCase();
        var parts = [];
        var label = humanizeClassification(classification);
        if (label) parts.push(label === 'Possible Bicycle Fall' ? 'Possible fall detected' : label);

        if (trigger === 'sustained_tilt' || context.sustainedFallTilt === true) {
            parts.push('Bicycle remained tilted for over 1 second');
        } else if (trigger === 'impact_threshold' || trigger === 'impact' || trigger === 'hard_impact') {
            parts.push('Impact triggered the alert');
        } else if (trigger === 'rotation_and_tilt' || trigger === 'impact_and_rotation') {
            parts.push('Movement and tilt indicated a possible incident');
        } else if (trigger === 'impact_and_tilt') {
            parts.push('Impact and tilt indicated a possible incident');
        } else if (trigger === 'impact_rotation_and_tilt') {
            parts.push('Impact, movement, and tilt indicated a possible incident');
        } else if (trigger === 'sustained_tilt_with_impact') {
            parts.push('Sustained tilt and impact were recorded');
        } else if (trigger === 'sustained_tilt_with_rotation') {
            parts.push('Sustained tilt and movement were recorded');
        } else if (trigger === 'sustained_tilt_with_impact_and_rotation') {
            parts.push('Sustained tilt, impact, and movement were recorded');
        }

        parts.push(incident.impactDetected ? 'Impact recorded' : 'No impact recorded');
        return parts.join(' · ');
    }

    function incidentGpsStatus(incident) {
        var context = incident.sensorContext || {};
        var gps = context.gps || {};
        return String(incident.gpsFixStatus || gps.fixStatus || 'unavailable').toLowerCase();
    }

    function incidentHasGpsLocation(incident) {
        var context = incident.sensorContext || {};
        var gps = context.gps || {};
        return (incident.lat !== null && incident.lat !== undefined
                && incident.lng !== null && incident.lng !== undefined
                && Number.isFinite(Number(incident.lat)) && Number.isFinite(Number(incident.lng)))
            || (gps.available === true
                && gps.lat !== null && gps.lat !== undefined
                && gps.lng !== null && gps.lng !== undefined
                && Number.isFinite(Number(gps.lat)) && Number.isFinite(Number(gps.lng)));
    }

    function humanizeSensorStatus(incident, hall) {
        var mpuStatus = String(incident.mpuStatus || 'unavailable').toLowerCase();
        var hallStatus = String(incident.sensorStatus || hall.status || 'unavailable').toLowerCase();
        var hallFresh = incident.hallTelemetryFresh === true || hall.telemetryFresh === true;
        var movement = String(incident.movementStatus || hall.movementStatus || '').toLowerCase();
        var parts = [];

        if (mpuStatus === 'available' && hallFresh && hallStatus !== 'unavailable' && hallStatus !== 'unconfigured') {
            parts.push('Sensors available');
        } else if (mpuStatus === 'available') {
            parts.push('Motion sensor available');
        } else if (mpuStatus === 'reported') {
            parts.push('Motion sensor data reported');
        } else {
            parts.push('Motion sensor unavailable');
        }

        if (movement === 'stationary' || movement === 'stopped' || hallStatus === 'stopped') {
            parts.push(hallFresh ? 'Bicycle stopped' : 'Last recorded: bicycle stopped');
        } else if (movement === 'moving' || hallStatus === 'active') {
            parts.push(hallFresh ? 'Bicycle moving' : 'Last recorded: bicycle moving');
        } else if (hallStatus === 'waiting') {
            parts.push('Waiting for a wheel pulse');
        } else if (hallStatus === 'unconfigured') {
            parts.push('Wheel sensor not configured');
        } else if (!hallFresh) {
            parts.push('Bicycle speed status unavailable');
        }
        return parts.join(' · ');
    }

    function formatIncidentTimestamp(timestamp, fallback) {
        var date = timestamp ? new Date(timestamp) : null;
        return date && !Number.isNaN(date.getTime()) ? date.toLocaleString() : (fallback || 'Not recorded');
    }

    function humanizeIncidentSummary(incident) {
        var classification = incidentClassification(incident);
        var context = incident.sensorContext || {};
        var hall = context.hall || {};
        var trigger = String(incident.detectionTrigger || context.detectionTrigger || '').toLowerCase();
        var parts = [];

        if (trigger === 'sustained_tilt' || context.sustainedFallTilt === true) {
            parts.push('The bicycle tilted significantly and remained tilted for over a second, triggering a possible fall alert.');
        } else if (classification === 'POTENTIAL_FALL') {
            parts.push('The bicycle may have fallen, triggering a possible fall alert.');
        } else if (incident.impactDetected) {
            parts.push('An impact triggered this incident alert.');
        } else if (classification === 'POTENTIAL_ACCIDENT') {
            parts.push('Possible accident indicators triggered this incident alert.');
        } else {
            parts.push('An incident was reported by the bicycle device.');
        }

        parts.push(incident.impactDetected ? 'An impact was recorded.' : 'No impact was recorded.');

        var movement = String(incident.movementStatus || hall.movementStatus || '').toLowerCase();
        var speed = incident.speedKmh;
        if (movement === 'stationary' || movement === 'stopped' || hall.status === 'stopped') {
            parts.push('The bicycle was stationary when the alert occurred.');
        } else if (movement === 'moving' || hall.status === 'active') {
            parts.push(speed !== null && speed !== undefined
                && Number.isFinite(Number(speed)) && Number(speed) === 0
                ? 'The movement status was moving, but the recorded speed was 0 km/h.'
                : 'The bicycle was moving' + (
                    speed !== null && speed !== undefined && Number.isFinite(Number(speed))
                        ? ' at ' + formatIncidentSpeed(speed)
                        : ''
                ) + ' when the alert occurred.');
        } else if (speed !== null && speed !== undefined && Number.isFinite(Number(speed))) {
            parts.push('Recorded bicycle speed: ' + formatIncidentSpeed(speed) + '.');
        }

        var gpsStatus = incidentGpsStatus(incident);
        if (gpsStatus === 'fresh' && incidentHasGpsLocation(incident)) {
            parts.push('A GPS location was recorded.');
        } else if (gpsStatus === 'stale') {
            parts.push('Only a stale GPS location was available.');
        } else {
            parts.push('The location could not be recorded.');
        }

        if (!incident.rentalId && incident.riderName === 'No Active Rental') {
            parts.push('No active rental was associated with this incident.');
        }
        if (incident.acknowledged) {
            parts.push('This incident has been acknowledged by an administrator.');
        } else if (String(incident.status || 'open').toLowerCase() === 'open') {
            parts.push('This incident is awaiting administrator review.');
        }
        return parts.join(' ');
    }

    function formatRelativeIncidentAge(ageMs) {
        var seconds = Math.max(0, Math.round(Number(ageMs) / 1000));
        if (seconds === 0) return 'At the time of incident';
        var minutes = Math.floor(seconds / 60);
        var remainingSeconds = seconds % 60;
        var duration = minutes
            ? minutes + ' min' + (remainingSeconds ? ' ' + remainingSeconds + ' sec' : '')
            : seconds + ' sec';
        return duration + ' before incident';
    }

    function renderAccidentRow(incident) {
        var row = document.createElement('tr');
        row.setAttribute('data-accident-row', incident.id);

        var bicycleCell = document.createElement('td');
        bicycleCell.setAttribute('data-label', 'Bicycle');
        bicycleCell.className = 'cell-title';
        var bicycleLink = document.createElement('a');
        bicycleLink.href = 'javascript:void(0)';
        bicycleLink.setAttribute('role', 'button');
        bicycleLink.className = 'accident-bike-link';
        bicycleLink.setAttribute('data-view-accident', incident.id);
        bicycleLink.title = 'View accident #' + incident.id + ' details';
        var bicycleName = document.createElement('span');
        bicycleName.className = 'fw-semibold';
        bicycleName.textContent = incident.bicycleName || ('Bicycle #' + incident.bicycleId);
        bicycleLink.appendChild(bicycleName);
        if (incident.serialNumber && incident.serialNumber !== '—') {
            var serial = document.createElement('span');
            serial.className = 'text-muted small d-block font-monospace';
            serial.textContent = incident.serialNumber;
            bicycleLink.appendChild(serial);
        }
        bicycleCell.appendChild(bicycleLink);
        row.appendChild(bicycleCell);

        var primaryType = ['accident', 'impact_detected'].indexOf(String(incident.type || '').toLowerCase()) >= 0
            ? 'Accident'
            : (incident.typeLabel || incident.type || 'Incident');
        var typeCell = appendTextCell(row, 'Type', primaryType);
        var classificationLabel = humanizeClassification(incidentClassification(incident));
        if (classificationLabel) {
            var classification = document.createElement('small');
            classification.className = 'text-muted d-block';
            classification.textContent = classificationLabel;
            typeCell.appendChild(classification);
        }

        var severityCell = document.createElement('td');
        severityCell.setAttribute('data-label', 'Severity');
        var severityBadge = document.createElement('span');
        severityBadge.className = 'theft-badge ' + ({
            minor: 'theft-badge--info',
            moderate: 'theft-badge--warning',
            major: 'theft-badge--critical',
            critical: 'theft-badge--critical'
        }[incident.severity] || 'theft-badge--neutral');
        severityBadge.textContent = incident.severityLabel || 'Unknown';
        severityCell.appendChild(severityBadge);
        row.appendChild(severityCell);

        var riderCell = document.createElement('td');
        riderCell.setAttribute('data-label', 'Rider');
        riderCell.className = 'text-truncate';
        riderCell.style.maxWidth = '170px';
        riderCell.title = incident.riderName || '';
        var riderName = document.createElement('span');
        riderName.className = incident.riderName === 'No Active Rental'
            ? 'text-muted'
            : 'text-primary fw-medium';
        riderName.textContent = incident.riderName || 'No Active Rental';
        riderCell.appendChild(riderName);
        row.appendChild(riderCell);

        var rentalCell = document.createElement('td');
        rentalCell.setAttribute('data-label', 'Rental');
        if (incident.rentalId) {
            var rentalBadge = document.createElement('span');
            rentalBadge.className = 'badge-admin badge-admin--neutral badge-admin--plain';
            rentalBadge.textContent = incident.rentalId;
            rentalCell.appendChild(rentalBadge);
        } else {
            rentalCell.textContent = '—';
            rentalCell.className = 'text-muted';
        }
        row.appendChild(rentalCell);

        var description = humanizeIncidentDescription(incident);
        var descriptionCell = appendTextCell(row, 'Description', description, 'text-truncate');
        descriptionCell.style.maxWidth = '200px';
        descriptionCell.title = description;

        var location = incident.hasGps
            ? incident.lat + ', ' + incident.lng
            : (incident.locationText || '—');
        var locationCell = appendTextCell(row, 'Location', location, 'text-truncate font-monospace');
        locationCell.style.maxWidth = '150px';
        locationCell.title = location;

        var timestampCell = document.createElement('td');
        timestampCell.setAttribute('data-label', 'Timestamp');
        var timestamp = document.createElement('small');
        timestamp.textContent = incident.timestamp || '';
        timestampCell.appendChild(timestamp);
        row.appendChild(timestampCell);

        var acknowledgedCell = document.createElement('td');
        acknowledgedCell.setAttribute('data-label', 'Acknowledged');
        acknowledgedCell.setAttribute('data-accident-ack-cell', incident.id);
        var acknowledgedBadge = document.createElement('span');
        acknowledgedBadge.className = incident.acknowledged
            ? 'theft-badge theft-badge--success'
            : 'theft-badge theft-badge--warning';
        var acknowledgedIcon = document.createElement('i');
        acknowledgedIcon.className = incident.acknowledged
            ? 'bi bi-check-circle-fill'
            : 'bi bi-clock-history';
        acknowledgedBadge.appendChild(acknowledgedIcon);
        acknowledgedBadge.appendChild(document.createTextNode(
            incident.acknowledged ? ' Acknowledged' : ' Pending'
        ));
        acknowledgedCell.appendChild(acknowledgedBadge);
        row.appendChild(acknowledgedCell);

        var actionsCell = document.createElement('td');
        actionsCell.setAttribute('data-label', 'Actions');
        actionsCell.className = 'col-actions';
        var actions = document.createElement('div');
        actions.className = 'actions-row';
        var mapLink = document.createElement('a');
        mapLink.href = incident.mapUrl || '#';
        mapLink.className = 'btn-admin btn-admin--ghost btn-admin--sm';
        mapLink.title = 'View on Live GPS Tracking Map';
        mapLink.setAttribute('aria-label', 'View on Map');
        var mapIcon = document.createElement('i');
        mapIcon.className = 'bi bi-geo-alt me-1';
        mapLink.appendChild(mapIcon);
        mapLink.appendChild(document.createTextNode('Map'));
        actions.appendChild(mapLink);
        actionsCell.appendChild(actions);
        row.appendChild(actionsCell);

        return row;
    }

    function renderAccidentFeed(incidents) {
        if (!accidentTableBody) return;
        if (incidents.length === 0) {
            var emptyRow = document.createElement('tr');
            var emptyCell = document.createElement('td');
            emptyCell.colSpan = 10;
            emptyCell.className = 'text-center py-4';
            emptyCell.textContent = 'No accident reports found';
            emptyRow.appendChild(emptyCell);
            accidentTableBody.replaceChildren(emptyRow);
            return;
        }

        var rows = incidents.map(function (incident) {
            accidentsData[String(incident.id)] = incident;
            return renderAccidentRow(incident);
        });
        accidentTableBody.replaceChildren.apply(accidentTableBody, rows);

        var searchInput = document.querySelector('[data-table-search]');
        if (searchInput && searchInput.value) {
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function pollAccidentFeed() {
        if (accidentFeedInFlight || document.hidden) return;
        accidentFeedInFlight = true;
        fetch(accidentsLiveUrl, {
            cache: 'no-store',
            headers: { 'Accept': 'application/json' }
        })
        .then(function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        })
        .then(function (data) {
            if (!data || !data.success || !Array.isArray(data.incidents)) {
                throw new Error('Invalid accident feed response');
            }
            accidentFeedErrorLogged = false;
            var signature = JSON.stringify(data.incidents) + (data.paginationHtml || '');
            if (signature !== accidentFeedSignature) {
                accidentFeedSignature = signature;
                renderAccidentFeed(data.incidents);
                var pagination = document.getElementById('accidentReportsPagination');
                if (pagination) pagination.innerHTML = data.paginationHtml || '';
            }
        })
        .catch(function (error) {
            if (!accidentFeedErrorLogged) {
                console.error('Failed to refresh accident reports:', error);
                accidentFeedErrorLogged = true;
            }
        })
        .finally(function () {
            accidentFeedInFlight = false;
        });
    }

    pollAccidentFeed();
    window.setInterval(pollAccidentFeed, 3000);

    function openModal() {
        if (modalEl) {
            modalEl.classList.add('open');
        }
        if (window.PedalyaModal && typeof window.PedalyaModal.open === 'function') {
            try {
                window.PedalyaModal.open('accidentDetailModal');
            } catch (err) {
                console.warn('PedalyaModal.open warning:', err);
            }
        }
    }

    function closeModal() {
        if (modalEl) {
            modalEl.classList.remove('open');
        }
        if (window.PedalyaModal && typeof window.PedalyaModal.close === 'function') {
            try {
                window.PedalyaModal.close('accidentDetailModal');
            } catch (err) {
                console.warn('PedalyaModal.close warning:', err);
            }
        }
    }

    function formatSeverityBadge(severity) {
        var map = {
            'minor': '<span class="theft-badge theft-badge--info">Minor</span>',
            'moderate': '<span class="theft-badge theft-badge--warning">Moderate</span>',
            'major': '<span class="theft-badge theft-badge--critical">Major</span>',
            'critical': '<span class="theft-badge theft-badge--critical">Critical</span>'
        };
        return map[severity] || '<span class="theft-badge theft-badge--neutral">' + (severity || 'Unknown') + '</span>';
    }

    function updateAckState(acc) {
        var banner = document.getElementById('modalAckBanner');
        var icon = document.getElementById('modalAckStatusIcon');
        var headline = document.getElementById('modalAckHeadline');
        var subline = document.getElementById('modalAckSubline') || document.getElementById('modalAckMeta');
        var badge = document.getElementById('modalAckBadge');
        var btnAck = document.getElementById('modalBtnAcknowledge');

        if (acc.acknowledged) {
            if (banner) banner.className = 'theft-modal-ack-card p-3 rounded';
            if (icon) icon.innerHTML = '<i class="bi bi-check-circle-fill text-success" style="font-size: 1.6rem;"></i>';
            if (headline) {
                headline.textContent = 'Incident acknowledged';
                headline.className = 'text-1 fw-bold';
            }
            if (subline) {
                subline.textContent = 'Acknowledged by ' + (acc.acknowledgedBy || 'Administrator') + (acc.acknowledgedAt ? ' on ' + acc.acknowledgedAt : '');
            }
            if (badge) {
                badge.className = 'theft-badge theft-badge--success';
                badge.innerHTML = 'Acknowledged';
            }
            if (btnAck) btnAck.style.display = 'none';
        } else {
            if (banner) banner.className = 'theft-modal-ack-card is-unacknowledged p-3 rounded';
            if (icon) icon.innerHTML = '<i class="bi bi-exclamation-triangle-fill text-warning" style="font-size: 1.6rem;"></i>';
            if (headline) {
                headline.textContent = 'Pending Administrator Acknowledgment';
                headline.className = 'text-1 fw-bold';
            }
            if (subline) {
                subline.textContent = 'This safety incident is pending review and requires administrator acknowledgment.';
            }
            if (badge) {
                badge.className = 'theft-badge theft-badge--warning';
                badge.innerHTML = 'Pending Review';
            }
            if (btnAck) {
                btnAck.style.display = 'inline-flex';
                btnAck.disabled = false;
                btnAck.innerHTML = '<i class="bi bi-check-circle me-1"></i>Acknowledge Incident';
            }
        }
    }

    function renderModalContent(acc) {
        currentAccident = acc;

        var elId = document.getElementById('modalIncidentIdBadge');
        if (elId) elId.textContent = '#' + acc.id;

        var elType = document.getElementById('modalTypeBadge');
        if (elType) {
            elType.textContent = ['accident', 'impact_detected'].indexOf(String(acc.type || '').toLowerCase()) >= 0
                ? 'Accident'
                : (acc.typeLabel || acc.type || 'Incident');
        }

        var elSev = document.getElementById('modalSeverityBadge');
        if (elSev) elSev.innerHTML = formatSeverityBadge(acc.severity);

        var elTime = document.getElementById('modalDetectedTime');
        if (elTime) {
            elTime.textContent = acc.eventTimestamp
                ? new Date(acc.eventTimestamp).toLocaleString()
                : (acc.timestampFull || acc.timestamp || '—');
        }

        var elStatus = document.getElementById('modalStatusBadge');
        if (elStatus) {
            elStatus.innerHTML = '<span class="theft-badge theft-badge--neutral">' + (acc.statusLabel || 'Open') + '</span>';
        }

        // C. Bicycle & Telemetry
        var elBike = document.getElementById('modalBikeName');
        if (elBike) elBike.textContent = acc.bicycleName || ('Bicycle #' + acc.bicycleId);

        var elSerial = document.getElementById('modalBikeSerial');
        if (elSerial) elSerial.textContent = acc.serialNumber || '—';

        var elImpact = document.getElementById('modalImpactForce');
        if (elImpact) {
            elImpact.textContent = acc.impactDetected
                ? (acc.impactForce ? 'Impact recorded · ' + acc.impactForce : 'Impact recorded; magnitude unavailable')
                : 'No impact recorded';
        }

        var elHallSpeed = document.getElementById('modalHallSpeed');
        if (elHallSpeed) elHallSpeed.textContent = formatIncidentSpeed(acc.speedKmh);

        var sensorContext = acc.sensorContext || {};
        var hall = sensorContext.hall || {};
        var gps = sensorContext.gps || {};
        var elSensor = document.getElementById('modalSensorStatus');
        if (elSensor) elSensor.textContent = humanizeSensorStatus(acc, hall);

        var elDetection = document.getElementById('modalDetectionReason');
        if (elDetection) elDetection.textContent = humanizeDetection(acc) || 'Alert details unavailable';

        var elHallStatus = document.getElementById('modalHallStatus');
        if (elHallStatus) {
            elHallStatus.textContent = humanizeMovement(
                acc.movementStatus || hall.movementStatus,
                acc.sensorStatus || hall.status
            );
        }

        var hallBefore = acc.hallSpeedBeforeKmh !== null && acc.hallSpeedBeforeKmh !== undefined
            ? formatIncidentSpeed(acc.hallSpeedBeforeKmh)
            : 'Speed not reported';
        var elHallBefore = document.getElementById('modalHallSpeedBefore');
        if (elHallBefore) elHallBefore.textContent = hallBefore;

        var gpsStatus = incidentGpsStatus(acc);
        var gpsLocationAvailable = gpsStatus === 'fresh' && incidentHasGpsLocation(acc);
        var gpsParts = [];
        if (gpsLocationAvailable) {
            gpsParts.push('GPS location available');
        } else if (gpsStatus === 'stale') {
            gpsParts.push('Last GPS location is stale');
        } else {
            gpsParts.push('GPS location unavailable');
        }
        if (acc.gpsSpeedKmh !== null && acc.gpsSpeedKmh !== undefined
            && Number.isFinite(Number(acc.gpsSpeedKmh))) {
            gpsParts.push('GPS speed: ' + formatIncidentSpeed(acc.gpsSpeedKmh));
        }
        if (acc.gpsFixAgeMs !== null && acc.gpsFixAgeMs !== undefined
            && Number.isFinite(Number(acc.gpsFixAgeMs))) {
            gpsParts.push('Fix age: ' + formatRelativeIncidentAge(acc.gpsFixAgeMs));
        }
        var elGpsSpeed = document.getElementById('modalGpsSpeed');
        if (elGpsSpeed) elGpsSpeed.textContent = gpsParts.join(' · ');
        var elGpsTimestamp = document.getElementById('modalGpsTimestamp');
        if (elGpsTimestamp) {
            elGpsTimestamp.textContent = acc.gpsLocationTimestamp
                ? formatIncidentTimestamp(acc.gpsLocationTimestamp)
                : 'No location recorded';
        }

        var circumference = acc.wheelCircumferenceM || hall.wheelCircumferenceM;
        var pulseCount = acc.hallPulseCount !== null && acc.hallPulseCount !== undefined
            ? acc.hallPulseCount
            : hall.pulseCount;
        var pulseAge = acc.hallPulseAgeMs !== null && acc.hallPulseAgeMs !== undefined
            ? acc.hallPulseAgeMs
            : hall.lastPulseAgeMs;
        var elHallConfiguration = document.getElementById('modalHallConfiguration');
        if (elHallConfiguration) {
            var wheelParts = [];
            if (Number.isFinite(Number(circumference)) && Number(circumference) > 0) {
                wheelParts.push('Wheel size: ' + Number(circumference).toFixed(3) + ' m');
            }
            if (pulseCount !== null && pulseCount !== undefined && Number(pulseCount) === 0) {
                wheelParts.push('No wheel movement recorded');
            } else if (pulseCount !== null && pulseCount !== undefined) {
                wheelParts.push(Number(pulseCount).toLocaleString() + ' wheel pulses recorded');
            } else {
                wheelParts.push('Wheel movement not reported');
            }
            if (pulseAge !== null && pulseAge !== undefined && Number.isFinite(Number(pulseAge))) {
                wheelParts.push('Last pulse ' + formatRelativeIncidentAge(pulseAge));
            } else if (acc.hallLastPulseAt) {
                wheelParts.push('Last pulse recorded ' + formatIncidentTimestamp(acc.hallLastPulseAt, 'Pulse time unavailable'));
            }
            elHallConfiguration.textContent = wheelParts.join(' · ');
        }

        var rotation = acc.rotationDps !== null && acc.rotationDps !== undefined
            ? 'Rotation rate: ' + Number(acc.rotationDps).toFixed(1) + '°/s'
            : 'Rotation rate unavailable';
        var tilt = acc.tiltDegrees !== null && acc.tiltDegrees !== undefined
            ? 'Bicycle tilt: ' + Number(acc.tiltDegrees).toFixed(0) + '°'
            : 'Bicycle tilt unavailable';
        var elRotationTilt = document.getElementById('modalRotationTilt');
        if (elRotationTilt) elRotationTilt.textContent = rotation + ' · ' + tilt;

        var samples = Array.isArray(acc.preImpactSamples) ? acc.preImpactSamples : [];
        var elSamples = document.getElementById('modalPreImpactSamples');
        if (elSamples) {
            elSamples.textContent = samples.length
                ? samples.map(function (sample) {
                    var parts = [];
                    if (sample.ageMs !== undefined && Number.isFinite(Number(sample.ageMs))) {
                        parts.push(formatRelativeIncidentAge(sample.ageMs));
                    }
                    if (sample.hallSpeedKmh !== null && sample.hallSpeedKmh !== undefined
                        && Number.isFinite(Number(sample.hallSpeedKmh))) {
                        parts.push('Bicycle speed: ' + formatIncidentSpeed(sample.hallSpeedKmh));
                    } else if (String(sample.hallStatus || '').toLowerCase() === 'stopped') {
                        parts.push('Bicycle stopped');
                    } else if (String(sample.hallStatus || '').toLowerCase() === 'active') {
                        parts.push('Bicycle moving; speed unavailable');
                    } else if (String(sample.hallStatus || '').toLowerCase() === 'waiting') {
                        parts.push('Waiting for a wheel pulse');
                    } else if (String(sample.hallStatus || '').toLowerCase() === 'unconfigured') {
                        parts.push('Wheel sensor not configured');
                    } else {
                        parts.push('Bicycle speed unavailable');
                    }
                    if (sample.gpsFresh === true) {
                        parts.push(sample.gpsSpeedKmh !== null && sample.gpsSpeedKmh !== undefined
                            && Number.isFinite(Number(sample.gpsSpeedKmh))
                            ? 'GPS speed: ' + formatIncidentSpeed(sample.gpsSpeedKmh)
                            : 'GPS location recorded');
                    } else {
                        parts.push('GPS location unavailable');
                    }
                    parts.push(sample.magnitudeG !== undefined && Number.isFinite(Number(sample.magnitudeG))
                        ? 'Motion sensor: ' + Number(sample.magnitudeG).toFixed(2) + ' g'
                        : 'Motion sensor reading unavailable');
                    return parts.join(' · ');
                }).join('\n')
                : 'No sample history recorded.';
            elSamples.style.whiteSpace = 'pre-line';
        }

        // C. Rider & Rental Information
        var elRider = document.getElementById('modalRiderName');
        var noRental = !acc.rentalId && (!acc.riderName || acc.riderName === 'No Active Rental');
        var noRentalText = 'No active rental at the time of this incident';
        if (elRider) elRider.textContent = noRental ? noRentalText : (acc.riderName || 'Rider not reported');

        var elRental = document.getElementById('modalRentalId');
        if (elRental) elRental.textContent = acc.rentalId || noRentalText;

        var elRentalStatus = document.getElementById('modalRentalStatus');
        if (elRentalStatus) elRentalStatus.textContent = acc.rentalId
            ? (acc.rentalStatus || 'Status not reported')
            : noRentalText;

        var elAccountType = document.getElementById('modalAccountType');
        if (elAccountType) elAccountType.textContent = noRental
            ? noRentalText
            : (acc.accountType === 'Registered Account' ? 'Registered rider associated' : 'No rider associated with this incident');

        // D. Location & Recorded GPS
        var elCoords = document.getElementById('modalGpsCoords');
        if (elCoords) {
            var gpsLat = acc.lat !== null && acc.lat !== undefined ? acc.lat : gps.lat;
            var gpsLng = acc.lng !== null && acc.lng !== undefined ? acc.lng : gps.lng;
            if (gpsLocationAvailable) {
                elCoords.textContent = gpsLat + ', ' + gpsLng;
            } else if (gpsStatus === 'stale' && gps.lastKnownLat !== undefined && gps.lastKnownLng !== undefined) {
                elCoords.textContent = 'Last known location (stale): ' + gps.lastKnownLat + ', ' + gps.lastKnownLng;
            } else {
                elCoords.textContent = 'Location unavailable';
            }
        }

        var btnMap = document.getElementById('modalBtnMap');
        if (btnMap) {
            btnMap.href = acc.mapUrl || '#';
        }

        // E. Incident Description
        var elDesc = document.getElementById('modalDescription');
        if (elDesc) elDesc.textContent = humanizeIncidentSummary(acc);

        var gpsStatusLabel = document.getElementById('modalLocationStatus');
        if (gpsStatusLabel) {
            gpsStatusLabel.textContent = gpsLocationAvailable
                ? 'Location recorded'
                : (gpsStatus === 'stale' ? 'Last GPS location is stale' : 'Location unavailable');
        }
        var motionStatusLabel = document.getElementById('modalTelemetryImpact');
        if (motionStatusLabel) {
            motionStatusLabel.textContent = acc.mpuStatus === 'available'
                ? 'Motion sensor (accelerometer) available'
                : (acc.mpuStatus === 'reported'
                    ? 'Motion sensor data recorded'
                    : 'Motion sensor unavailable');
        }
        var reportSource = document.getElementById('modalTelemetryIngest');
        if (reportSource) {
            reportSource.textContent = acc.deviceEventId
                ? 'Recorded by bicycle device'
                : 'Incident report received';
        }

        // F. Acknowledgment Section
        updateAckState(acc);

        // Switch to content
        var loadingEl = document.getElementById('modalLoadingState');
        if (loadingEl) loadingEl.style.display = 'none';

        var contentEl = document.getElementById('modalContentState');
        if (contentEl) contentEl.style.display = 'block';
    }

    function openAccidentDetailsModal(id) {
        if (!id) return;
        var strId = String(id);

        // Always show the modal immediately
        openModal();

        if (accidentsData && accidentsData[strId]) {
            renderModalContent(accidentsData[strId]);
            return;
        }

        var loadingEl = document.getElementById('modalLoadingState');
        if (loadingEl) {
            loadingEl.style.display = 'block';
            loadingEl.innerHTML = '<div class="spinner-border text-primary" role="status"></div><p class="text-muted mt-2">Loading incident details...</p>';
        }
        var contentEl = document.getElementById('modalContentState');
        if (contentEl) contentEl.style.display = 'none';

        fetch('/admin/accidents/' + encodeURIComponent(id) + '/details', {
            headers: { 'Accept': 'application/json' }
        })
        .then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function (data) {
            if (data && data.success && data.incident) {
                if (!accidentsData) accidentsData = {};
                accidentsData[strId] = data.incident;
                renderModalContent(data.incident);
            } else {
                throw new Error(data && data.message ? data.message : 'Incident not found');
            }
        })
        .catch(function (err) {
            console.error('Failed to load incident details:', err);
            if (loadingEl) {
                loadingEl.innerHTML = '<div class="text-danger py-4"><i class="bi bi-exclamation-triangle me-2"></i>Failed to load incident details.</div>';
            }
        });
    }

    // Bind close triggers on modal
    if (modalEl) {
        var closeButtons = modalEl.querySelectorAll('[data-modal-close]');
        closeButtons.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                closeModal();
            });
        });
    }

    // Dismiss with Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modalEl && modalEl.classList.contains('open')) {
            closeModal();
        }
    });

    // Event delegation: Click handler for bicycle links
    document.addEventListener('click', function (e) {
        var link = e.target.closest('[data-view-accident]');
        if (link) {
            e.preventDefault();
            e.stopPropagation();
            var incidentId = link.getAttribute('data-view-accident');
            if (incidentId) {
                openAccidentDetailsModal(incidentId);
            }
        }
    });

    // Acknowledge Accident button handler
    var btnAck = document.getElementById('modalBtnAcknowledge');
    if (btnAck) {
        btnAck.addEventListener('click', function () {
            if (!currentAccident || currentAccident.acknowledged || isAcknowledging) return;

            var incidentId = currentAccident.id;
            var url = currentAccident.acknowledgeUrl || ('/admin/accidents/' + incidentId + '/acknowledge');

            isAcknowledging = true;
            btnAck.disabled = true;
            btnAck.innerHTML = '<i class="bi bi-hourglass-split me-1 spin"></i>Acknowledging...';

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(function (res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (data) {
                isAcknowledging = false;
                if (data && data.success) {
                    currentAccident.acknowledged = true;
                    currentAccident.acknowledgedBy = data.acknowledgedBy;
                    currentAccident.acknowledgedAt = data.acknowledgedAt;
                    if (!accidentsData) accidentsData = {};
                    accidentsData[String(incidentId)] = currentAccident;

                    updateAckState(currentAccident);

                    // Update row in table immediately
                    var rowCell = document.querySelector('[data-accident-ack-cell="' + incidentId + '"]');
                    if (rowCell) {
                        rowCell.innerHTML = '<span class="theft-badge theft-badge--success" title="Acknowledged by ' + (data.acknowledgedBy || 'Admin') + '"><i class="bi bi-check-circle-fill"></i> Acknowledged</span>';
                    }

                    // Decrement topbar notification badge if present
                    var notifBadge = document.getElementById('topbarNotifBadge');
                    if (notifBadge) {
                        var count = parseInt(notifBadge.textContent, 10);
                        if (!isNaN(count) && count > 0) {
                            var newCount = count - 1;
                            notifBadge.textContent = newCount > 99 ? '99+' : newCount;
                            if (newCount === 0) notifBadge.style.display = 'none';
                        }
                    }

                    // Trigger toast notification
                    if (window.PedalyaToast && typeof window.PedalyaToast.success === 'function') {
                        window.PedalyaToast.success('Incident acknowledged.');
                    }
                }
            })
            .catch(function (err) {
                isAcknowledging = false;
                btnAck.disabled = false;
                btnAck.innerHTML = '<i class="bi bi-check-circle me-1"></i>Acknowledge Incident';
                if (window.PedalyaToast && typeof window.PedalyaToast.error === 'function') {
                    window.PedalyaToast.error('Failed to acknowledge incident. Please try again.');
                }
            });
        });
    }

    // Auto-open incident if query param ?incident=ID is present
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('incident')) {
        var requestedId = urlParams.get('incident');
        if (requestedId) {
            openAccidentDetailsModal(requestedId);
        }
    }
})();
</script>
@endsection
