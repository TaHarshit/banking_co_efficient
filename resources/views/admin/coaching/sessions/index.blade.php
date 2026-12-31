@extends('layouts.app')
@section('customjs')
<script>
    function toggleSessionVisibility(id, visible) {
        $.post('{{ route('admin.coaching.sessions.toggle_visibility') }}', {
            _token: '{{ csrf_token() }}',
            id: id,
            visible: visible ? 1 : 0
        }, function(res) {
            if (res.success && typeof NotifMsg === 'function') {
                NotifMsg('Session visibility updated', 'success', 'Saved');
            }
        });
    }
</script>
@endsection
@include('partials.headerfiles')
@include('partials.footerfiles')
@section('content')
    @include('partials.navbar')
    @include('partials.sidebar')
    <main id="main" class="main">
        <div class="pagetitle mb-4 d-flex justify-content-between align-items-center">
            <div>
                <h1>Sessions &amp; seminars</h1>
                <p class="form-text text-muted mb-0">
                    Pre-scheduled sessions, free or paid. Show or hide each one in the app. Attendee count updates from registrations.
                </p>
            </div>
            <a href="{{ route('admin.coaching.sessions.create') }}" class="btn btn-primary">
                <i class="bi bi-plus"></i> New session or seminar
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <div class="card">
            <div class="card-body pt-3">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Session</th>
                                <th>Type</th>
                                <th>Coach</th>
                                <th>Price</th>
                                <th>Date (CET)</th>
                                <th>Attendees</th>
                                <th>Show in app</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($sessions as $session)
                                <tr>
                                    <td>
                                        <strong>{{ $session->title }}</strong>
                                        @if($session->visibility_rule === 'below_score_3_5')
                                            <span class="badge bg-info text-dark ms-1">Score &lt; 3.5</span>
                                        @endif
                                    </td>
                                    <td>{{ ucfirst(str_replace('_', ' ', $session->type)) }} · max {{ $session->capacity }}</td>
                                    <td>{{ $session->coach?->name ?? '—' }}</td>
                                    <td>
                                        @if($session->is_paid && $session->price_chf > 0)
                                            CHF {{ number_format((float) $session->price_chf, 0) }}
                                        @else
                                            <span class="badge bg-success">Free</span>
                                        @endif
                                    </td>
                                    <td>{{ $session->starts_at->copy()->timezone('Europe/Zurich')->format('d M Y, H:i') }}</td>
                                    <td>{{ $session->taken_seats }} / {{ $session->capacity }}</td>
                                    <td>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox"
                                                {{ $session->status === 'published' || $session->status === 'full' ? 'checked' : '' }}
                                                onchange="toggleSessionVisibility({{ $session->id }}, this.checked)">
                                        </div>
                                    </td>
                                    <td>
                                        @if($session->status === 'full')
                                            <span class="badge bg-warning text-dark">Full · waitlist {{ $session->waitlist_count }}</span>
                                        @elseif($session->status === 'published')
                                            <span class="badge bg-success">Published</span>
                                        @else
                                            <span class="badge bg-secondary">{{ ucfirst($session->status) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('admin.coaching.sessions.edit', $session->id) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                        <a href="{{ route('admin.coaching.attendees.index', ['session_id' => $session->id]) }}" class="btn btn-sm btn-outline-secondary">Attendees</a>
                                        <form method="POST" action="{{ route('admin.coaching.sessions.destroy', $session->id) }}" class="d-inline" onsubmit="return confirm('Delete this session?')">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">No sessions or seminars created yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
@endsection

