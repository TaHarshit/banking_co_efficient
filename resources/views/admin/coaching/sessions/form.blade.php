@extends('layouts.app')
@section('customjs')
<script>
    function togglePriceInput() {
        const isPaid = document.getElementById('is_paid_select').value === '1';
        document.getElementById('price_input_wrap').style.display = isPaid ? 'block' : 'none';
    }
    document.addEventListener('DOMContentLoaded', togglePriceInput);
</script>
@endsection
@include('partials.headerfiles')
@include('partials.footerfiles')
@section('content')
    @include('partials.navbar')
    @include('partials.sidebar')
    <main id="main" class="main">
        <div class="pagetitle mb-4">
            <h1>{{ $session->exists ? 'Edit session or seminar' : 'New session or seminar' }}</h1>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('admin.coaching.sessions.index') }}">Sessions &amp; seminars</a></li>
                    <li class="breadcrumb-item active">{{ $session->exists ? 'Edit' : 'Create' }}</li>
                </ol>
            </nav>
        </div>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card">
            <div class="card-body pt-4">
                <form method="POST" action="{{ $session->exists ? route('admin.coaching.sessions.update', $session->id) : route('admin.coaching.sessions.store') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Title</label>
                            <input type="text" name="title" class="form-control" value="{{ old('title', $session->title) }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Type</label>
                            <select name="type" class="form-select" required>
                                <option value="one_to_one" {{ old('type', $session->type) === 'one_to_one' ? 'selected' : '' }}>1-to-1 (fixed time)</option>
                                <option value="group" {{ old('type', $session->type) === 'group' ? 'selected' : '' }}>Group session</option>
                                <option value="seminar" {{ old('type', $session->type) === 'seminar' ? 'selected' : '' }}>Seminar / webinar</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Coach</label>
                            <select name="coach_id" class="form-select" required>
                                @foreach($coaches as $coach)
                                    <option value="{{ $coach->id }}" {{ (int) old('coach_id', $session->coach_id) === $coach->id ? 'selected' : '' }}>{{ $coach->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="2">{{ old('description', $session->description) }}</textarea>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Price</label>
                            <select name="is_paid" id="is_paid_select" class="form-select" onchange="togglePriceInput()">
                                <option value="0" {{ ! old('is_paid', $session->is_paid) ? 'selected' : '' }}>Free</option>
                                <option value="1" {{ old('is_paid', $session->is_paid) ? 'selected' : '' }}>Paid (web checkout)</option>
                            </select>
                        </div>
                        <div class="col-md-3" id="price_input_wrap">
                            <label class="form-label">Price per seat (CHF)</label>
                            <input type="number" step="0.01" min="0" name="price_chf" class="form-control" value="{{ old('price_chf', $session->price_chf) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Capacity (seats)</label>
                            <input type="number" min="1" name="capacity" class="form-control" value="{{ old('capacity', $session->capacity) }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Duration</label>
                            <select name="duration_minutes" class="form-select">
                                @foreach([45, 60, 90] as $dur)
                                    <option value="{{ $dur }}" {{ (int) old('duration_minutes', $session->duration_minutes) === $dur ? 'selected' : '' }}>{{ $dur }} min</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Start (CET / Europe/Zurich)</label>
                            <input type="datetime-local" name="starts_at" class="form-control"
                                value="{{ old('starts_at', $session->starts_at ? $session->starts_at->copy()->timezone('Europe/Zurich')->format('Y-m-d\TH:i') : '') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Repeat</label>
                            <select name="repeat_rule" class="form-select">
                                <option value="once" {{ old('repeat_rule', $session->repeat_rule) === 'once' ? 'selected' : '' }}>Once</option>
                                <option value="bi_monthly" {{ old('repeat_rule', $session->repeat_rule) === 'bi_monthly' ? 'selected' : '' }}>Every 2 months</option>
                                <option value="quarterly" {{ old('repeat_rule', $session->repeat_rule) === 'quarterly' ? 'selected' : '' }}>4 times a year</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Who can see it</label>
                            <select name="visibility_rule" class="form-select">
                                <option value="all_members" {{ old('visibility_rule', $session->visibility_rule) === 'all_members' ? 'selected' : '' }}>All members</option>
                                <option value="below_score_3_5" {{ old('visibility_rule', $session->visibility_rule) === 'below_score_3_5' ? 'selected' : '' }}>Members below score 3.5</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Show in app from</label>
                            <input type="datetime-local" name="show_in_app_from" class="form-control"
                                value="{{ old('show_in_app_from', $session->show_in_app_from ? $session->show_in_app_from->copy()->timezone('Europe/Zurich')->format('Y-m-d\TH:i') : '') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Registration closes</label>
                            <input type="datetime-local" name="registration_closes_at" class="form-control"
                                value="{{ old('registration_closes_at', $session->registration_closes_at ? $session->registration_closes_at->copy()->timezone('Europe/Zurich')->format('Y-m-d\TH:i') : '') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Joining link (released 24h before)</label>
                            <input type="url" name="meeting_url" class="form-control" placeholder="https://..." value="{{ old('meeting_url', $session->meeting_url) }}">
                        </div>
                    </div>

                    <div class="alert alert-info mt-3 mb-3">
                        <strong>Paid:</strong> members pay on the web via Stripe Checkout after they reserve. The seat is held 15 minutes.
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" name="action" value="publish" class="btn btn-primary">Save and publish</button>
                        <button type="submit" name="action" value="draft" class="btn btn-outline-secondary">Save as draft</button>
                        <a href="{{ route('admin.coaching.sessions.index') }}" class="btn btn-link">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </main>
@endsection

