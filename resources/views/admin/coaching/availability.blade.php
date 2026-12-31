@extends('layouts.app')
@section('pagewisestyle')
<style>
    .cal-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 6px;
    }
    .cal-head {
        text-align: center;
        font-size: 0.78rem;
        font-weight: 600;
        color: #6c757d;
        padding-bottom: 4px;
    }
    .cal-day {
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 8px 6px;
        min-height: 62px;
        cursor: pointer;
        transition: all 0.15s ease;
        background: #fff;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .cal-day.is-open {
        background-color: #eefbf3;
        border-color: #a3e4bc;
    }
    .cal-day.is-closed {
        background-color: #f1f3f5;
        border-color: #dee2e6;
        color: #868e96;
    }
    .cal-day.is-leave {
        background-color: #fff3cd;
        border-color: #ffda6a;
    }
    .cal-day.has-fixed {
        border-width: 2px;
        border-color: #0d6efd;
    }
    .cal-day.is-past {
        opacity: 0.5;
        cursor: not-allowed;
    }
    .cal-day:hover:not(.is-past) {
        transform: translateY(-1px);
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
    }
</style>
@endsection
@section('customjs')
<script>
    const activeCoachId = '{{ $selectedCoach?->id ?? '' }}';
    let activeDayCell = null;

    function openDaySlotModal(el) {
        if (el.dataset.past === '1' || !activeCoachId) return;
        activeDayCell = el;
        const date = el.dataset.date;
        document.getElementById('slotModalDate').value = date;
        document.getElementById('slotModalDateLabel').textContent = date;
        document.getElementById('slotModalList').innerHTML = '<div class="text-muted small py-3 text-center">Loading slots...</div>';

        new bootstrap.Modal(document.getElementById('daySlotManagerModal')).show();

        $.get('{{ route('admin.coaching.availability.day_details') }}', {
            coach_id: activeCoachId,
            date: date
        }, function(res) {
            if (!res.success) return;
            document.getElementById('slotModalDateLabel').textContent = res.formatted_date;
            document.getElementById('slotModalIsOpen').value = res.is_open ? '1' : '0';
            document.getElementById('slotModalStart').value = res.start_time || '10:00';
            document.getElementById('slotModalEnd').value = res.end_time || '17:00';
            document.getElementById('slotModalNote').value = res.note || '';
            renderSlotList(res.slots, res.is_open, res.reason);
        });
    }

    function renderSlotList(slots, isOpen, reason) {
        const container = document.getElementById('slotModalList');
        if (reason === 'leave') {
            container.innerHTML = '<div class="alert alert-warning mb-0 small">Coach is on leave on this date. Remove the leave entry to open slots.</div>';
            return;
        }
        if (!isOpen) {
            container.innerHTML = '<div class="alert alert-secondary mb-0 small">This day is currently closed. Switch Day Status to <strong>Open for requests</strong> and click <strong>Save Day</strong> to manage slots.</div>';
            return;
        }
        if (!slots || slots.length === 0) {
            container.innerHTML = '<div class="text-muted small py-3 text-center">No slots fit within the selected working hours.</div>';
            return;
        }

        container.innerHTML = '';
        slots.forEach(slot => {
            const row = document.createElement('div');
            row.className = 'list-group-item d-flex justify-content-between align-items-center';

            const left = document.createElement('div');
            const labelEl = document.createElement('strong');
            labelEl.className = 'me-2';
            labelEl.textContent = slot.label || '';
            left.appendChild(labelEl);

            const badge = document.createElement('span');
            let actionEl = null;

            if (slot.status === 'blocked') {
                badge.className = 'badge bg-secondary';
                badge.textContent = 'Blocked';
                actionEl = document.createElement('button');
                actionEl.type = 'button';
                actionEl.className = 'btn btn-sm btn-outline-success';
                actionEl.textContent = 'Unblock';
                actionEl.addEventListener('click', () => toggleSingleSlot(slot.time));
            } else if (slot.status === 'session') {
                badge.className = 'badge bg-primary';
                badge.textContent = 'Fixed session: ' + (slot.detail || '');
                actionEl = document.createElement('span');
                actionEl.className = 'text-muted small';
                actionEl.textContent = 'Auto-blocked';
            } else if (slot.status === 'booked') {
                badge.className = 'badge bg-info text-dark';
                badge.textContent = 'Booked: ' + (slot.detail || '');
                actionEl = document.createElement('span');
                actionEl.className = 'text-muted small';
                actionEl.textContent = 'Confirmed';
            } else if (slot.status === 'held') {
                badge.className = 'badge bg-warning text-dark';
                badge.textContent = 'Held (15m): ' + (slot.detail || '');
                actionEl = document.createElement('span');
                actionEl.className = 'text-muted small';
                actionEl.textContent = 'Payment pending';
            } else {
                badge.className = 'badge bg-success';
                badge.textContent = 'Available';
                actionEl = document.createElement('button');
                actionEl.type = 'button';
                actionEl.className = 'btn btn-sm btn-outline-danger';
                actionEl.textContent = 'Block slot';
                actionEl.addEventListener('click', () => toggleSingleSlot(slot.time));
            }

            left.appendChild(badge);
            const right = document.createElement('div');
            if (actionEl) {
                right.appendChild(actionEl);
            }

            row.appendChild(left);
            row.appendChild(right);
            container.appendChild(row);
        });
    }

    function saveDaySettings() {
        const date = document.getElementById('slotModalDate').value;
        const isOpen = document.getElementById('slotModalIsOpen').value;
        const startTime = document.getElementById('slotModalStart').value;
        const endTime = document.getElementById('slotModalEnd').value;
        const note = document.getElementById('slotModalNote').value;

        $.post('{{ route('admin.coaching.availability.day_settings') }}', {
            _token: '{{ csrf_token() }}',
            coach_id: activeCoachId,
            date: date,
            is_open: isOpen,
            custom_start_time: startTime,
            custom_end_time: endTime,
            note: note
        }, function(res) {
            if (res.success) {
                renderSlotList(res.slots, res.is_open, null);
                updateCellAndKpis(res.is_open, res.available_count, res.kpis);
                if (typeof NotifMsg === 'function') {
                    NotifMsg('Day settings saved', 'success', 'Updated');
                }
            }
        });
    }

    function toggleSingleSlot(slotTime) {
        const date = document.getElementById('slotModalDate').value;

        $.post('{{ route('admin.coaching.availability.toggle_slot') }}', {
            _token: '{{ csrf_token() }}',
            coach_id: activeCoachId,
            date: date,
            slot_time: slotTime
        }, function(res) {
            if (res.success) {
                renderSlotList(res.slots, true, null);
                updateCellAndKpis(true, res.available_count, res.kpis);
                if (typeof NotifMsg === 'function') {
                    NotifMsg(slotTime + (res.is_blocked ? ' blocked' : ' unblocked'), 'success', 'Slot Updated');
                }
            }
        });
    }

    function updateCellAndKpis(isOpen, availableCount, kpis) {
        if (activeDayCell) {
            activeDayCell.classList.toggle('is-open', isOpen);
            activeDayCell.classList.toggle('is-closed', !isOpen);
            const sub = activeDayCell.querySelector('.cal-day-sub');
            if (sub) {
                sub.textContent = isOpen ? (availableCount + ' slots') : 'Closed';
            }
        }
        if (kpis) {
            document.getElementById('kpi-open-days').textContent = kpis.open_days;
            document.getElementById('kpi-bookable-slots').textContent = kpis.bookable_slots;
        }
    }
</script>
@endsection
@include('partials.headerfiles')
@include('partials.footerfiles')
@section('content')
    @include('partials.navbar')
    @include('partials.sidebar')
    <main id="main" class="main">
        <div class="pagetitle mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1>Availability: next two months</h1>
                <p class="form-text text-muted mb-0">
                    Click any day to manage its open/closed state, custom hours, or block/unblock individual slots.
                </p>
            </div>
            @if($selectedCoach)
                <span class="badge bg-light text-dark border px-3 py-2">
                    Working hours {{ $selectedCoach->working_hours_start }}–{{ $selectedCoach->working_hours_end }}
                    · {{ $selectedCoach->slot_duration_minutes }} min slots
                    · {{ $selectedCoach->buffer_minutes }} min buffer
                </span>
            @endif
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <div class="card mb-3">
            <div class="card-body py-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <form method="GET" action="{{ route('admin.coaching.availability') }}" class="d-flex align-items-center gap-2">
                    <label class="fw-semibold mb-0">Coach:</label>
                    <select name="coach_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        @foreach($coaches as $coach)
                            <option value="{{ $coach->id }}" {{ $selectedCoach && $selectedCoach->id === $coach->id ? 'selected' : '' }}>
                                {{ $coach->name }} ({{ $coach->timezone }})
                            </option>
                        @endforeach
                    </select>
                    <input type="month" name="month" class="form-control form-control-sm" value="{{ $baseMonth->format('Y-m') }}" onchange="this.form.submit()">
                </form>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#scheduleRulesModal">
                        <i class="bi bi-sliders"></i> Schedule Rules
                    </button>
                    <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#leaveModal">
                        <i class="bi bi-calendar-x"></i> Add Coach Leave
                    </button>
                </div>
            </div>
        </div>

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">Open days (next 60d)</div>
                        <div class="fs-3 fw-bold" id="kpi-open-days">{{ $kpis['open_days'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">Bookable slots</div>
                        <div class="fs-3 fw-bold" id="kpi-bookable-slots">{{ $kpis['bookable_slots'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">Fixed sessions</div>
                        <div class="fs-3 fw-bold" id="kpi-fixed-sessions">{{ $kpis['fixed_sessions'] }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">Requests waiting</div>
                        <div class="fs-3 fw-bold" id="kpi-requests-waiting">{{ $kpis['requests_waiting'] }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Calendar Legend -->
        <div class="d-flex flex-wrap align-items-center gap-3 mb-3 small">
            <span><span class="d-inline-block rounded me-1" style="width:14px;height:14px;background:#eefbf3;border:1px solid #a3e4bc;vertical-align:middle;"></span> Open for requests</span>
            <span><span class="d-inline-block rounded me-1" style="width:14px;height:14px;background:#f1f3f5;border:1px solid #dee2e6;vertical-align:middle;"></span> Closed (weekend / holiday / manual)</span>
            <span><span class="d-inline-block rounded me-1" style="width:14px;height:14px;background:#fff3cd;border:1px solid #ffda6a;vertical-align:middle;"></span> Coach leave</span>
            <span><span class="d-inline-block rounded me-1" style="width:14px;height:14px;background:#fff;border:2px solid #0d6efd;vertical-align:middle;"></span> Fixed session booked</span>
        </div>

        <!-- 2-Month Calendar -->
        <div class="row g-4 mb-4">
            @foreach($calendars as $cal)
                <div class="col-lg-6">
                    <div class="card h-100">
                        <div class="card-body">
                            <h5 class="card-title">{{ $cal['label'] }}</h5>
                            <div class="cal-grid mb-2">
                                @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow)
                                    <div class="cal-head">{{ $dow }}</div>
                                @endforeach
                                @for($i = 0; $i < $cal['leading_empty_cells']; $i++)
                                    <div></div>
                                @endfor
                                @foreach($cal['days'] as $day)
                                    @php
                                        $classes = ['cal-day'];
                                        if ($day['is_past']) {
                                            $classes[] = 'is-past';
                                        }
                                        if ($day['reason'] === 'leave') {
                                            $classes[] = 'is-leave';
                                        } elseif ($day['is_open']) {
                                            $classes[] = 'is-open';
                                        } else {
                                            $classes[] = 'is-closed';
                                        }
                                        if ($day['has_fixed_session']) {
                                            $classes[] = 'has-fixed';
                                        }
                                    @endphp
                                    <div class="{{ implode(' ', $classes) }}"
                                         data-date="{{ $day['date'] }}"
                                         data-past="{{ $day['is_past'] ? '1' : '0' }}"
                                         onclick="openDaySlotModal(this)">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <strong class="small">{{ $day['day'] }}</strong>
                                            @if($day['has_fixed_session'])
                                                <span class="badge bg-primary" style="font-size: 0.65rem;">{{ $day['fixed_sessions_count'] }} fixed</span>
                                            @endif
                                        </div>
                                        <div class="small text-muted cal-day-sub" style="font-size: 0.7rem;">
                                            @if($day['reason'] === 'leave')
                                                Leave
                                            @elseif($day['is_open'])
                                                {{ $day['available_slots_count'] }} slots
                                            @else
                                                Closed
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Scheduling Rules & Coach Leave -->
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Rules the admin sets</h5>
                        <ul class="mb-0">
                            <li>Weekdays are open by default. Weekends and holidays stay closed unless opened.</li>
                            <li>Fixed sessions block their slot automatically. Requests cannot take it.</li>
                            <li>Availability rolls forward: a new day opens 60 days ahead each week.</li>
                            <li>Coach can be on leave; leave blocks all their slots for those days.</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Upcoming Coach Leave</h5>
                        @if($leaves->isEmpty())
                            <p class="text-muted mb-0">No upcoming leave scheduled.</p>
                        @else
                            <ul class="list-group list-group-flush">
                                @foreach($leaves as $leave)
                                    <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                        <div>
                                            <strong>{{ $leave->start_date->format('d M Y') }} – {{ $leave->end_date->format('d M Y') }}</strong>
                                            @if($leave->reason)
                                                <span class="text-muted small d-block">{{ $leave->reason }}</span>
                                            @endif
                                        </div>
                                        <form method="POST" action="{{ route('admin.coaching.availability.leave.delete', $leave->id) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </main>

    @if($selectedCoach)
    <!-- Day & Slot Manager Modal -->
    <div class="modal fade" id="daySlotManagerModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-0">Manage Day &amp; Slots: <span id="slotModalDateLabel"></span></h5>
                        <small class="text-muted">{{ $selectedCoach->name }} ({{ $selectedCoach->timezone }})</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="slotModalDate">
                    <div class="card bg-light border-0 mb-3">
                        <div class="card-body py-3">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold mb-1">Day Status</label>
                                    <select id="slotModalIsOpen" class="form-select form-select-sm">
                                        <option value="1">Open for requests</option>
                                        <option value="0">Closed</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold mb-1">Start</label>
                                    <input type="time" id="slotModalStart" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold mb-1">End</label>
                                    <input type="time" id="slotModalEnd" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold mb-1">Note</label>
                                    <input type="text" id="slotModalNote" class="form-control form-control-sm" placeholder="Optional note">
                                </div>
                                <div class="col-md-2">
                                    <button type="button" class="btn btn-sm btn-primary w-100" onclick="saveDaySettings()">Save Day</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-semibold mb-2">Individual Time Slots</h6>
                    <div id="slotModalList" class="list-group">
                        <div class="text-muted small py-3 text-center">Loading slots...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Schedule Rules Modal -->
    <div class="modal fade" id="scheduleRulesModal" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('admin.coaching.availability.config') }}" class="modal-content">
                @csrf
                <input type="hidden" name="coach_id" value="{{ $selectedCoach->id }}">
                <div class="modal-header">
                    <h5 class="modal-title">Schedule Rules ({{ $selectedCoach->name }})</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <div class="col-6">
                        <label class="form-label">Working hours start</label>
                        <input type="time" name="working_hours_start" class="form-control" value="{{ $selectedCoach->working_hours_start }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Working hours end</label>
                        <input type="time" name="working_hours_end" class="form-control" value="{{ $selectedCoach->working_hours_end }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Slot duration (min)</label>
                        <input type="number" name="slot_duration_minutes" class="form-control" value="{{ $selectedCoach->slot_duration_minutes }}" min="15" max="180" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Buffer (min)</label>
                        <input type="number" name="buffer_minutes" class="form-control" value="{{ $selectedCoach->buffer_minutes }}" min="0" max="60" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Save Rules</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Coach Leave Modal -->
    <div class="modal fade" id="leaveModal" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('admin.coaching.availability.leave.store') }}" class="modal-content">
                @csrf
                <input type="hidden" name="coach_id" value="{{ $selectedCoach->id }}">
                <div class="modal-header">
                    <h5 class="modal-title">Add Coach Leave ({{ $selectedCoach->name }})</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <div class="col-6">
                        <label class="form-label">Start Date</label>
                        <input type="date" name="start_date" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">End Date</label>
                        <input type="date" name="end_date" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Reason (optional)</label>
                        <input type="text" name="reason" class="form-control" placeholder="e.g. Annual leave">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-warning">Block Dates</button>
                </div>
            </form>
        </div>
    </div>
    @endif
@endsection

