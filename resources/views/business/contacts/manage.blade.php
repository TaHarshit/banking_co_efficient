@extends('layouts.business')

@section('title', __('messages.contact_negomaster'))

@section('content')
    <div class="pagetitle">
        <h1>{{ __('messages.contact_negomaster') }}</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('business.dashboard') }}">{{ __('messages.dashboard') }}</a>
                </li>
                <li class="breadcrumb-item active">{{ __('messages.contact_negomaster') }}</li>
            </ol>
        </nav>
    </div>

    <section class="section">
        <div class="row">
            <div class="col-lg-12">
                @if (Session::has('message'))
                    <div class="alert alert-{{ Session::get('icon') == 'success' ? 'success' : 'danger' }} alert-dismissible fade show"
                        role="alert">
                        {{ Session::get('message') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"
                            aria-label="Close"></button>
                    </div>
                @endif

                <div class="card mb-4">
                    <div class="card-body">
                        <h5 class="card-title">{{ __('messages.contact_negomaster') }}</h5>

                        <form action="{{ route('business.contacts.send') }}" method="POST" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label for="subject" class="form-label fw-bold">{{ __('messages.subject') }} <span class="text-danger">*</span></label>
                                <input type="text" name="subject" id="subject"
                                    class="form-control @error('subject') is-invalid @enderror"
                                    value="{{ old('subject') }}" required>
                                @error('subject')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12">
                                <div class="alert alert-info py-2 small mb-2">
                                    <i class="bi bi-info-circle me-1"></i>
                                    {{ __('messages.business_contact_notice') }}
                                </div>
                                <label for="message" class="form-label fw-bold">{{ __('messages.message') }} <span class="text-danger">*</span></label>
                                <textarea name="message" id="message" rows="4"
                                    class="form-control @error('message') is-invalid @enderror" required>{{ old('message') }}</textarea>
                                @error('message')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-send me-1"></i> {{ __('messages.send_message') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">{{ __('messages.my_sent_messages') }}</h5>

                        <div class="table-responsive">
                            <table class="table datatable">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>{{ __('messages.subject') }}</th>
                                        <th>{{ __('messages.message') }}</th>
                                        <th>{{ __('messages.date') }}</th>
                                        <th>{{ __('messages.status') }}</th>
                                        <th>{{ __('messages.action') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($data as $key => $val)
                                        <tr>
                                            <td>{{ $key + 1 }}</td>
                                            <td>{{ $val->subject }}</td>
                                            <td title="{{ $val->message }}">
                                                {{ Str::limit($val->message, 60) }}
                                            </td>
                                            <td>{{ $val->created_at->format('d M Y, h:i A') }}</td>
                                            <td>
                                                @if ($val->status == 'replied')
                                                    <span class="badge bg-success">{{ __('messages.replied') }}</span>
                                                @else
                                                    <span class="badge bg-warning text-dark">{{ __('messages.pending') }}</span>
                                                @endif
                                            </td>
                                            <td>
                                                <a href="{{ route('business.contacts.view', $val->id) }}"
                                                    class="btn btn-sm btn-info" title="{{ __('messages.view_details') }}">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-3">
                                                {{ __('messages.no_records_found') }}
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
