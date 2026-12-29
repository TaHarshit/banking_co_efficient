@extends('layouts.app')
@section('customjs')
<script>
    function openProposeModal(id, topic, coachId, startsAt, isPaid, priceChf) {
        const form = document.getElementById('proposeSlotForm');
        form.action = '/admin/coaching/requests/' + id + '/propose';
        document.getElementById('modal_topic_title').textContent = topic;
        if (coachId) document.getElementById('modal_coach_id').value = coachId;
        document.getElementById('modal_starts_at').value = startsAt || '';
        document.getElementById('modal_is_paid').value = isPaid ? '1' : '0';
        document.getElementById('modal_price_chf').value = priceChf || 150;
        new bootstrap.Modal(document.getElementById('proposeSlotModal')).show();
    }
</script>
@endsection
@include('partials.headerfiles')
@include('partials.footerfiles')
@section('content')
    @include('partials.navbar')
    @include('partials.sidebar')
    <main id="main" class="main">
        <div class="pagetitle mb-4">
            <h1>Coaching requests</h1>
            <p class="form-text text-muted mb-0">
                Requests from members. The system proposes open slots from availability. The admin confirms, offers others, or declines.
            </p>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <div class="card mb-3">
            <div class="card-body py-2">
                <div class="small text-muted">
                    <strong>Request flow:</strong>
                    <span class="badge bg-secondary">New</span> &rarr;
                    <span class="badge bg-primary">Slot offered</span> &rarr;
                    <span class="badge bg-info text-dark">Accepted by member</span> &rarr;
                    <span class="badge bg-warning text-dark">Paid on web (or free)</span> &rarr;
                    <span class="badge bg-success">Confirmed</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body pt-3">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th>Topic</th>
                                <th>Format</th>
                                <th>Preferred</th>
                                <th>Proposed / Suggested Slot</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($requests as $req)
                                <tr>
                                    <td>
                                        <strong>{{ $req->user?->name }} {{ $req->user?->surname }}</strong>
                                        <span class="d-block small text-muted">{{ $req->user?->email }}</span>
                                    </td>
                                    <td>{{ $req->topic_title }}</td>
                                    <td>{{ $req->format === 'one_to_one' ? '1-to-1' : 'Group' }}</td>
                                    <td class="small">
                                        @foreach($req->preferred_slots ?? [] as $pref)
                                            <span class="badge bg-light text-dark border">{{ $pref['date'] ?? '' }} {{ $pref['window'] ?? 'any' }}</span>
                                        @endforeach
                                    </td>
                                    <td class="small">
                                        @if($req->proposed_starts_at)
                                            <strong>{{ $req->proposed_starts_at->copy()->timezone('Europe/Zurich')->format('d M Y, H:i') }}</strong>
                                            <span class="d-block text-muted">{{ $req->coach?->name }}</span>
                                        @elseif(count($req->suggested_slots ?? []) > 0)
                                            @foreach($req->suggested_slots as $slot)
                                                <span class="badge bg-light text-primary border d-inline-block mb-1">{{ $slot['label'] }}</span>
                                            @endforeach
                                        @else
                                            <span class="text-danger">No open slot</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($req->is_paid && $req->price_chf > 0)
                                            CHF {{ number_format((float) $req->price_chf, 0) }}
                                        @else
                                            <span class="badge bg-success">Free</span>
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $badge = match($req->status) {
                                                'confirmed' => 'bg-success',
                                                'slot_offered' => 'bg-primary',
                                                'accepted_by_member', 'payment_pending' => 'bg-warning text-dark',
                                                'no_fit', 'declined' => 'bg-danger',
                                                default => 'bg-secondary',
                                            };
                                        @endphp
                                        <span class="badge {{ $badge }}">{{ ucfirst(str_replace('_', ' ', $req->status)) }}</span>
                                    </td>
                                    <td>
                                        <button class="btn btn-sm btn-outline-primary"
                                            onclick="openProposeModal({{ $req->id }}, '{{ addslashes($req->topic_title) }}', {{ $req->coach_id ?? ($coaches->first()?->id ?? 0) }}, '{{ $req->proposed_starts_at ? $req->proposed_starts_at->copy()->timezone('Europe/Zurich')->format('Y-m-d\TH:i') : '' }}', {{ $req->is_paid ? 1 : 0 }}, {{ (float) $req->price_chf }})">
                                            {{ $req->proposed_starts_at ? 'Change slot' : 'Propose slot' }}
                                        </button>
                                        @if($req->status === 'no_fit')
                                            <a href="{{ route('admin.coaching.availability') }}" class="btn btn-sm btn-outline-warning">Open a day</a>
                                        @endif
                                        @if(! in_array($req->status, ['confirmed', 'declined']))
                                            <form method="POST" action="{{ route('admin.coaching.requests.decline', $req->id) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Decline this request?')">Decline</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No coaching requests yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Propose / Change Slot Modal -->
    <div class="modal fade" id="proposeSlotModal" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" id="proposeSlotForm" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Propose Slot: <span id="modal_topic_title"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <div class="col-12">
                        <label class="form-label">Coach</label>
                        <select name="coach_id" id="modal_coach_id" class="form-select" required>
                            @foreach($coaches as $coach)
                                <option value="{{ $coach->id }}">{{ $coach->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-8">
                        <label class="form-label">Date &amp; Time (CET)</label>
                        <input type="datetime-local" name="proposed_starts_at" id="modal_starts_at" class="form-control" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">Duration</label>
                        <select name="duration_minutes" class="form-select">
                            <option value="45" selected>45 min</option>
                            <option value="60">60 min</option>
                            <option value="90">90 min</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Payment</label>
                        <select name="is_paid" id="modal_is_paid" class="form-select">
                            <option value="1">Paid (Stripe Checkout)</option>
                            <option value="0">Free</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Price (CHF)</label>
                        <input type="number" step="0.01" min="0" name="price_chf" id="modal_price_chf" class="form-control" value="150">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Admin note (optional)</label>
                        <textarea name="admin_notes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Send Slot Offer</button>
                </div>
            </form>
        </div>
    </div>
@endsection

