@extends('layouts.app')
@section('pagewisestyle')
@endsection
@section('pagewisescript')
@endsection
@section('customjs')
    <script type="text/javascript">
        function update_status(el) {
            if (el.checked) {
                var status = 1;
            } else {
                var status = 0;
            }
            $.post('{{ route('changebusinessstatus') }}', {
                _token: '{{ csrf_token() }}',
                id: el.value,
                status: status
            }, function(data) {
                if (data == 1) {
                    NotifMsg('{{ __('messages.business_status_updated') }}', 'success',
                        '{{ __('messages.success') }}');
                } else {
                    NotifMsg('{{ __('messages.something_went_wrong') }}', 'danger', '{{ __('messages.danger') }}');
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
        <div class="pagetitle mb-4">
            <h1>{{ __('messages.manage_businesses') }}</h1>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('messages.dashboard') }}</a></li>
                    <li class="breadcrumb-item">{{ __('messages.manage_businesses') }}</li>
                </ol>
            </nav>
        </div>
        <section class="section">
            <div class="row">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">{{ __('messages.manage_businesses') }}
                                <a href="{{ route('createbusiness') }}" class="btn btn-primary"
                                    style="float: right;"><i class="bi bi-plus"></i> {{ __('messages.add_new') }} {{ __('messages.business') }}</a>
                            </h5>
                            <div class="row">
                                <div class="col-12">
                                    <div class="table-responsive">
                                        <table class="table datatable align-middle">
                                            <thead>
                                                <tr>
                                                    <th>#</th>
                                                    <th>{{ __('messages.logo') }}</th>
                                                    <th>{{ __('messages.name') }}</th>
                                                    <th style="white-space: nowrap;">{{ __('messages.business_code') }}</th>
                                                    <th>{{ __('messages.email') }}</th>
                                                    <th>{{ __('messages.address') }}</th>
                                                    <th style="min-width: 110px;">{{ __('messages.plan_status') }}</th>
                                                    <th style="min-width: 150px; white-space: nowrap;">{{ __('messages.validity_period') }}</th>
                                                    <th style="min-width: 120px; white-space: nowrap;">{{ __('messages.quota_seats') }}</th>
                                                    <th>{{ __('messages.status') }}</th>
                                                    <th style="min-width: 160px; width: 160px; text-align: center; white-space: nowrap;">{{ __('messages.action') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @php
                                                    $i = 1;
                                                @endphp
                                                @foreach ($businesses as $val)
                                                    <tr>
                                                        <td>{{ $i }}</td>
                                                        <td>
                                                            @if ($val->logo && Storage::exists('public/business_logos/' . $val->logo))
                                                                <img src="{{ url('storage/business_logos/' . $val->logo) }}"
                                                                    height="40" width="40"
                                                                    style="object-fit: cover; border-radius: 4px;">
                                                            @else
                                                                <div
                                                                    style="width: 40px; height: 40px; background: #e0e0e0; border-radius: 4px; display: flex; align-items: center; justify-content: center;">
                                                                    <i class="bi bi-building"></i>
                                                                </div>
                                                            @endif
                                                        </td>
                                                        <td><strong>{{ $val->name }}</strong></td>
                                                        <td class="text-nowrap">
                                                            <code
                                                                class="text-primary">{{ $val->business_code ?? __('messages.na') }}</code>
                                                        </td>
                                                        <td>{{ $val->email }}</td>
                                                        <td>{{ $val->address ?? __('messages.na') }}</td>
                                                        <td>
                                                            @if($val->plan)
                                                                <span class="badge bg-primary mb-1">{{ $val->plan->name }}</span><br>
                                                            @endif
                                                            @php
                                                                $statusText = $val->getSubscriptionStatusText();
                                                                $badgeClass = $statusText === 'Active' ? 'bg-success' : ($statusText === 'Expired' ? 'bg-danger' : 'bg-secondary');
                                                            @endphp
                                                            <span class="badge {{ $badgeClass }}">{{ $statusText }}</span>
                                                        </td>
                                                        <td class="text-nowrap">
                                                            @if($val->subscription_start_date && $val->subscription_end_date)
                                                                <small class="d-block text-muted">
                                                                    {{ \Carbon\Carbon::parse($val->subscription_start_date)->format('M d, Y') }} -
                                                                    {{ \Carbon\Carbon::parse($val->subscription_end_date)->format('M d, Y') }}
                                                                </small>
                                                            @else
                                                                <span class="text-muted small">{{ __('messages.not_set') }}</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-nowrap">
                                                            @php
                                                                $usedQuota = $val->getUsedQuota();
                                                                $totalQuota = (int)($val->user_quota ?? 0);
                                                            @endphp
                                                            <span class="badge {{ $usedQuota >= $totalQuota && $totalQuota > 0 ? 'bg-warning text-dark' : 'bg-info text-dark' }}">
                                                                {{ $usedQuota }} / {{ $totalQuota }} {{ __('messages.seats') }}
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <div class="form-check form-switch">
                                                                <input class="form-check-input"
                                                                    onchange="update_status(this)" type="checkbox"
                                                                    {{ $val->status == 1 ? 'checked' : '' }}
                                                                    value="{{ $val->id }}">
                                                            </div>
                                                        </td>
                                                        <td class="text-nowrap" style="min-width: 160px; text-align: left;">
                                                            <div class="d-inline-flex align-items-center justify-content-center gap-2">
                                                                @if ($val->status == 1)
                                                                    <form method="POST" action="{{ route('loginasbusiness', ['id' => $val->id]) }}" class="d-inline">
                                                                        @csrf
                                                                        <button type="submit"
                                                                            style="font-size: 20px; color:#28a745 !important; border: none; background: transparent; padding: 0;"
                                                                            class="text-success" title="{{ __('messages.login_as_bank') }}">
                                                                            <i class="bi bi-box-arrow-in-right"></i>
                                                                        </button>
                                                                    </form>
                                                                @else
                                                                    <span style="font-size: 20px; color:#c0c0c0; cursor: not-allowed;"
                                                                        title="{{ __('messages.bank_inactive_cannot_login') }}">
                                                                        <i class="bi bi-box-arrow-in-right"></i>
                                                                    </span>
                                                                @endif
                                                                <a href="{{ route('updatebusiness', ['id' => $val->id]) }}"
                                                                    style="font-size: 20px; color:#00ACEF !important"
                                                                    class="text-primary" title="{{ __('messages.edit') }}">
                                                                    <i class="bi bi-pencil-fill"></i>
                                                                </a>
                                                                @if (empty($val->password))
                                                                    <form method="POST" action="{{ route('resendbusinessinvitation', ['id' => $val->id]) }}" class="d-inline">
                                                                        @csrf
                                                                        <button type="submit"
                                                                            class="btn btn-link p-0 border-0 text-warning"
                                                                            style="font-size: 20px; color:#FFA500 !important"
                                                                            title="{{ __('messages.resend_invitation') }}">
                                                                            <i class="bi bi-envelope-fill"></i>
                                                                        </button>
                                                                    </form>
                                                                @endif
                                                                <a href="javascript:void(0);"
                                                                    style="font-size: 20px; color:#EE6C4D !important;"
                                                                    onclick="return showConfirmToast('{{ route('deletebusiness', ['id' => $val->id]) }}')"
                                                                    class="text-danger" title="{{ __('messages.delete') }}"><i
                                                                        class="bi bi-trash-fill"></i></a>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    @php
                                                        $i++;
                                                    @endphp
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>
    @include('partials.footer')
@endsection
