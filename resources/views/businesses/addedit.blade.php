@extends('layouts.app')
@section('pagewisestyle')
    <link rel="stylesheet" href="{{ url('assets/vendor/dropify/dropify.min.css') }}">
@endsection
@section('pagewisescript')
    <script src="{{ url('assets/vendor/dropify/dropify.min.js') }}"></script>
@endsection
@section('customjs')
    <script type="text/javascript">
        $('.dropify').dropify();

        $('#logo').on('change', function() {
            if (this.files && this.files[0]) {
                var file = this.files[0];
                if (file.type.match('image.*')) {
                    var img = new Image();
                    img.src = window.URL.createObjectURL(file);
                    img.onload = function() {
                        var width = this.naturalWidth;
                        var height = this.naturalHeight;
                        window.URL.revokeObjectURL(this.src);
                        if (width !== 200 || height !== 200) {
                            alert(@json(__('messages.logo_dimensions')));
                            var dropifyInstance = $('#logo').data('dropify');
                            if (dropifyInstance) {
                                dropifyInstance.resetPreview();
                                dropifyInstance.clearElement();
                            }
                        }
                    };
                }
            }
        });

        // Auto-fill quota and end date when plan is selected
        $('#plan_id').on('change', function() {
            var selected = $(this).find(':selected');
            var quota = selected.data('quota');
            var analysesQuota = selected.data('analyses-quota');
            var questionsQuota = selected.data('questions-quota');
            var validity = selected.data('validity');
            var validityType = selected.data('validity-type') || 'month';

            if (quota && (!$('#user_quota').val() || $('#user_quota').val() == '0')) {
                $('#user_quota').val(quota);
            }
            if (analysesQuota !== undefined && analysesQuota !== '' && (!$('#analyses_quota').val() || $('#analyses_quota').val() == '0')) {
                $('#analyses_quota').val(analysesQuota);
            }
            if (questionsQuota !== undefined && questionsQuota !== '' && (!$('#questions_quota').val() || $('#questions_quota').val() == '0')) {
                $('#questions_quota').val(questionsQuota);
            }

            // If start date is set and end date is empty, compute end date
            var startDateVal = $('#subscription_start_date').val();
            if (startDateVal && validity && !$('#subscription_end_date').val()) {
                var d = new Date(startDateVal);
                if (validityType === 'year') {
                    d.setFullYear(d.getFullYear() + parseInt(validity));
                } else if (validityType === 'day') {
                    d.setDate(d.getDate() + parseInt(validity));
                } else {
                    d.setMonth(d.getMonth() + parseInt(validity));
                }
                var month = ('0' + (d.getMonth() + 1)).slice(-2);
                var day = ('0' + d.getDate()).slice(-2);
                $('#subscription_end_date').val(d.getFullYear() + '-' + month + '-' + day);
            }
        });
    </script>
@endsection
@include('partials.headerfiles')
@include('partials.footerfiles')
@section('content')
    @include('partials.navbar')
    @include('partials.sidebar')
    <main id="main" class="main">
        <div class="pagetitle mb-4">
            <h1>{{ isset($data) ? __('messages.edit_business') : __('messages.add_business') }}</h1>
            <nav>
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('messages.dashboard') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('managebusinesses') }}">{{ __('messages.manage_businesses') }}</a></li>
                    <li class="breadcrumb-item">{{ isset($data) ? __('messages.edit_business') : __('messages.add_business') }}</li>
                </ol>
            </nav>
        </div>
        <section class="section">
            <div class="row">
                <div class="col-lg-9">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">{{ isset($data) ? __('messages.edit_business') : __('messages.add_business') }}</h5>
                            <form class="row g-3 needs-validation" action="{{ route('storebusiness') }}" method="POST"
                                enctype="multipart/form-data" novalidate>
                                @csrf
                                <input type="hidden" name="id" value="{{ isset($data) ? $data->id : '0' }}">

                                <div class="col-12 position-relative">
                                    <label for="name" class="form-label">{{ __('messages.business_name') }} <span
                                            class="text-danger">*</span></label>
                                    <input type="text" name="name"
                                        class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}" id="name"
                                        value="{{ isset($data) ? $data->name : old('name') }}">
                                    @if ($errors->has('name'))
                                        <div class="invalid-feedback">{{ $errors->first('name') }}</div>
                                    @endif
                                </div>

                                <div class="col-12 position-relative">
                                    <label for="email" class="form-label">{{ __('messages.email') }} <span
                                            class="text-danger">*</span></label>
                                    <input type="email" name="email"
                                        class="form-control {{ $errors->has('email') ? 'is-invalid' : '' }}" id="email"
                                        value="{{ isset($data) ? $data->email : old('email') }}">
                                    @if ($errors->has('email'))
                                        <div class="invalid-feedback">{{ $errors->first('email') }}</div>
                                    @endif
                                    @if (!isset($data))
                                        <small class="text-muted">{{ __('messages.invitation_email_notice') }}</small>
                                    @endif
                                </div>

                                <div class="col-12 position-relative">
                                    <label for="contact_email" class="form-label">{{ __('messages.contact_email') }}</label>
                                    <input type="email" name="contact_email"
                                        class="form-control {{ $errors->has('contact_email') ? 'is-invalid' : '' }}" id="contact_email"
                                        value="{{ isset($data) ? $data->contact_email : old('contact_email') }}"
                                        placeholder="Optional support/inquiries email">
                                    <small class="text-muted">{{ __('messages.contact_email_hint') }}</small>
                                    @if ($errors->has('contact_email'))
                                        <div class="invalid-feedback">{{ $errors->first('contact_email') }}</div>
                                    @endif
                                </div>

                                <div class="col-12 position-relative">
                                    <label for="logo" class="form-label">{{ __('messages.logo') }}</label>
                                    <div class="{{ $errors->has('logo') ? 'is-invalid' : '' }}">
                                        <input type="file" name="logo"
                                            class="dropify {{ $errors->has('logo') ? 'is-invalid' : '' }}" id="logo"
                                            accept="image/png,image/jpeg,image/jpg"
                                            data-default-file="{{ isset($data) && $data->logo && Storage::exists('public/business_logos/' . $data->logo) ? asset('storage/business_logos/' . $data->logo) : '' }}">
                                    </div>
                                    <label class="pl-1 mt-1 col-md-12 col-lg-12">{{ __('messages.recommended_size') }}</label>
                                    @if ($errors->has('logo'))
                                        <div class="invalid-feedback d-block">{{ $errors->first('logo') }}</div>
                                    @endif
                                </div>

                                <div class="col-12 position-relative">
                                    <label for="address" class="form-label">{{ __('messages.address') }}</label>
                                    <textarea name="address" id="address" rows="3"
                                        class="form-control {{ $errors->has('address') ? 'is-invalid' : '' }}">{{ isset($data) ? $data->address : old('address') }}</textarea>
                                    @if ($errors->has('address'))
                                        <div class="invalid-feedback">{{ $errors->first('address') }}</div>
                                    @endif
                                </div>

                                <hr class="my-4">
                                <h5 class="card-title text-primary"><i class="bi bi-credit-card-2-front me-2"></i>{{ __('messages.cash_subscription_quota') }}</h5>

                                <div class="col-md-6 position-relative">
                                    <label for="plan_id" class="form-label">{{ __('messages.subscription_plan') }}</label>
                                    <select name="plan_id" id="plan_id" class="form-select {{ $errors->has('plan_id') ? 'is-invalid' : '' }}">
                                        <option value="">{{ __('messages.select_plan') }}</option>
                                        @if(isset($plans))
                                            @foreach($plans as $plan)
                                                <option value="{{ $plan->id }}" 
                                                    data-quota="{{ $plan->user_quota }}"
                                                    data-analyses-quota="{{ $plan->analyses_quota }}"
                                                    data-questions-quota="{{ $plan->questions_quota }}"
                                                    data-validity="{{ $plan->validity }}"
                                                    data-validity-type="{{ $plan->validity_type }}"
                                                    {{ (isset($data) && $data->plan_id == $plan->id) || old('plan_id') == $plan->id ? 'selected' : '' }}>
                                                    {{ $plan->name }} ({{ $plan->type == 1 ? __('messages.business') : __('messages.individual') }} - ${{ number_format($plan->price, 2) }})
                                                </option>
                                            @endforeach
                                        @endif
                                    </select>
                                    @if ($errors->has('plan_id'))
                                        <div class="invalid-feedback">{{ $errors->first('plan_id') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="user_quota" class="form-label">{{ __('messages.employee_quota_seats') }}</label>
                                    <input type="number" name="user_quota" id="user_quota" min="0" class="form-control {{ $errors->has('user_quota') ? 'is-invalid' : '' }}"
                                        value="{{ isset($data) ? $data->user_quota : old('user_quota', 0) }}" placeholder="{{ __('messages.max_employees_allowed') }}">
                                    <small class="text-muted">{{ __('messages.quota_desc') }}</small>
                                    @if ($errors->has('user_quota'))
                                        <div class="invalid-feedback">{{ $errors->first('user_quota') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="analyses_quota" class="form-label">Pooled AI Analyses Quota</label>
                                    <input type="number" name="analyses_quota" id="analyses_quota" min="0" class="form-control {{ $errors->has('analyses_quota') ? 'is-invalid' : '' }}"
                                        value="{{ isset($data) ? ($data->analyses_quota ?? 0) : old('analyses_quota', 0) }}" placeholder="e.g. 500">
                                    @if(isset($data))
                                        <small class="text-muted">Used so far: {{ (int) ($data->analyses_used ?? 0) }}</small>
                                    @else
                                        <small class="text-muted">Shared across all users in this business (0 = unlimited if questions also 0).</small>
                                    @endif
                                    @if ($errors->has('analyses_quota'))
                                        <div class="invalid-feedback">{{ $errors->first('analyses_quota') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="questions_quota" class="form-label">Pooled AI Questions Quota</label>
                                    <input type="number" name="questions_quota" id="questions_quota" min="0" class="form-control {{ $errors->has('questions_quota') ? 'is-invalid' : '' }}"
                                        value="{{ isset($data) ? ($data->questions_quota ?? 0) : old('questions_quota', 0) }}" placeholder="e.g. 2000">
                                    @if(isset($data))
                                        <small class="text-muted">Used so far: {{ (int) ($data->questions_used ?? 0) }}</small>
                                    @else
                                        <small class="text-muted">Shared AI Assistant questions across all business users.</small>
                                    @endif
                                    @if ($errors->has('questions_quota'))
                                        <div class="invalid-feedback">{{ $errors->first('questions_quota') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="recharge_analyses_total" class="form-label">Extra Recharge Analyses</label>
                                    <input type="number" name="recharge_analyses_total" id="recharge_analyses_total" min="0" class="form-control {{ $errors->has('recharge_analyses_total') ? 'is-invalid' : '' }}"
                                        value="{{ isset($data) ? ($data->recharge_analyses_total ?? 0) : old('recharge_analyses_total', 0) }}">
                                    @if ($errors->has('recharge_analyses_total'))
                                        <div class="invalid-feedback">{{ $errors->first('recharge_analyses_total') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="recharge_questions_total" class="form-label">Extra Recharge Questions</label>
                                    <input type="number" name="recharge_questions_total" id="recharge_questions_total" min="0" class="form-control {{ $errors->has('recharge_questions_total') ? 'is-invalid' : '' }}"
                                        value="{{ isset($data) ? ($data->recharge_questions_total ?? 0) : old('recharge_questions_total', 0) }}">
                                    @if ($errors->has('recharge_questions_total'))
                                        <div class="invalid-feedback">{{ $errors->first('recharge_questions_total') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative d-flex align-items-center gap-4 pt-2">
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input" id="is_pilot" name="is_pilot" value="1"
                                            {{ (isset($data) && $data->is_pilot) || old('is_pilot') ? 'checked' : '' }}>
                                        <label class="form-check-label" for="is_pilot">Pilot Organization</label>
                                    </div>
                                    @if(isset($data))
                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input" id="reset_usage" name="reset_usage" value="1">
                                            <label class="form-check-label text-warning" for="reset_usage">Reset used counters (for renewal)</label>
                                        </div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="subscription_start_date" class="form-label">{{ __('messages.subscription_start_date') }}</label>
                                    <input type="date" name="subscription_start_date" id="subscription_start_date" 
                                        class="form-control {{ $errors->has('subscription_start_date') ? 'is-invalid' : '' }}"
                                        value="{{ isset($data) && $data->subscription_start_date ? \Carbon\Carbon::parse($data->subscription_start_date)->format('Y-m-d') : old('subscription_start_date', date('Y-m-d')) }}">
                                    @if ($errors->has('subscription_start_date'))
                                        <div class="invalid-feedback">{{ $errors->first('subscription_start_date') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="subscription_end_date" class="form-label">{{ __('messages.subscription_end_date') }}</label>
                                    <input type="date" name="subscription_end_date" id="subscription_end_date" 
                                        class="form-control {{ $errors->has('subscription_end_date') ? 'is-invalid' : '' }}"
                                        value="{{ isset($data) && $data->subscription_end_date ? \Carbon\Carbon::parse($data->subscription_end_date)->format('Y-m-d') : old('subscription_end_date') }}">
                                    @if ($errors->has('subscription_end_date'))
                                        <div class="invalid-feedback">{{ $errors->first('subscription_end_date') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="payment_mode" class="form-label">{{ __('messages.payment_mode') }}</label>
                                    <select name="payment_mode" id="payment_mode" class="form-select {{ $errors->has('payment_mode') ? 'is-invalid' : '' }}">
                                        <option value="cash" {{ (isset($data) && $data->payment_mode == 'cash') || old('payment_mode') == 'cash' ? 'selected' : '' }}>{{ __('messages.cash') }}</option>
                                        <option value="bank_transfer" {{ (isset($data) && $data->payment_mode == 'bank_transfer') || old('payment_mode') == 'bank_transfer' ? 'selected' : '' }}>{{ __('messages.bank_transfer') }}</option>
                                        <option value="cheque" {{ (isset($data) && $data->payment_mode == 'cheque') || old('payment_mode') == 'cheque' ? 'selected' : '' }}>{{ __('messages.cheque') }}</option>
                                        <option value="other" {{ (isset($data) && $data->payment_mode == 'other') || old('payment_mode') == 'other' ? 'selected' : '' }}>{{ __('messages.other') }}</option>
                                    </select>
                                    @if ($errors->has('payment_mode'))
                                        <div class="invalid-feedback">{{ $errors->first('payment_mode') }}</div>
                                    @endif
                                </div>

                                <div class="col-md-6 position-relative">
                                    <label for="payment_notes" class="form-label">{{ __('messages.payment_notes_ref') }}</label>
                                    <textarea name="payment_notes" id="payment_notes" rows="2" class="form-control {{ $errors->has('payment_notes') ? 'is-invalid' : '' }}"
                                        placeholder="e.g. Cash collected by admin, receipt #1234">{{ isset($data) ? $data->payment_notes : old('payment_notes') }}</textarea>
                                    @if ($errors->has('payment_notes'))
                                        <div class="invalid-feedback">{{ $errors->first('payment_notes') }}</div>
                                    @endif
                                </div>

                                @if (isset($data))
                                    <div class="col-12 position-relative">
                                        <label for="status" class="form-label">{{ __('messages.status') }}</label>
                                        <select name="status" id="status"
                                            class="form-control {{ $errors->has('status') ? 'is-invalid' : '' }}">
                                            <option value="1"
                                                {{ isset($data) && $data->status == 1 ? 'selected' : '' }}>{{ __('messages.active') }}</option>
                                            <option value="0"
                                                {{ isset($data) && $data->status == 0 ? 'selected' : '' }}>{{ __('messages.inactive') }}
                                            </option>
                                        </select>
                                        @if ($errors->has('status'))
                                            <div class="invalid-feedback">{{ $errors->first('status') }}</div>
                                        @endif
                                    </div>
                                @endif

                                <div class="col-sm-10 mt-4">
                                    <button type="submit"
                                        class="btn btn-primary">{{ isset($data) ? __('messages.save_changes') : __('messages.add_business') }}</button>
                                    <a href="{{ route('managebusinesses') }}" class="btn btn-secondary ms-2">{{ __('messages.cancel') }}</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>
    @include('partials.footer')
@endsection
