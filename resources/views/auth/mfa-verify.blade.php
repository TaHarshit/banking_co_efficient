<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>{{ __('messages.mfa_verify_title') }} - {{ config('app.name') }}</title>
    <link href="{{ url('assets/img/favicon.png') }}" rel="icon">
    <link href="{{ url('assets/vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ url('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
    <link href="{{ url('assets/css/style.css') }}" rel="stylesheet">
    <style>
        .btn-primary {
            background-color: #4154f1 !important;
            border-color: #4154f1 !important;
            color: #ffffff !important;
            font-weight: 600;
            padding: 0.6rem 1rem;
        }

        .btn-primary:hover,
        .btn-primary:focus {
            background-color: #3145d9 !important;
            border-color: #3145d9 !important;
            color: #ffffff !important;
        }

        .btn-outline-secondary {
            color: #475569 !important;
            border-color: #cbd5e1 !important;
            background-color: #ffffff !important;
            font-weight: 500;
        }

        .btn-outline-secondary:hover,
        .btn-outline-secondary:focus {
            color: #0f172a !important;
            background-color: #f1f5f9 !important;
            border-color: #94a3b8 !important;
        }
    </style>
</head>

<body>
    <main>
        <div class="container">
            <section class="section register min-vh-100 d-flex flex-column align-items-center justify-content-center py-4">
                <div class="container">
                    <div class="row justify-content-center">
                        <div class="col-lg-4 col-md-6 d-flex flex-column align-items-center justify-content-center">
                            <div class="card mb-3 w-100">
                                <div class="card-body p-4">
                                    <div class="text-center mb-3">
                                        <i class="bi bi-shield-check text-primary fs-1"></i>
                                        <h5 class="card-title text-center pb-0 fs-4 mt-2">{{ __('messages.mfa_verify_title') }}</h5>
                                        <p class="text-muted small mb-0">{{ __('messages.mfa_verify_subtitle') }}</p>
                                        <small class="text-secondary">{{ $accountLabel }}</small>
                                    </div>

                                    @if (session('mfa_status'))
                                        <div class="alert alert-success py-2 small">
                                            {{ session('mfa_status') }}
                                        </div>
                                    @endif

                                    @if ($errors->any())
                                        <div class="alert alert-danger py-2 small">
                                            {{ $errors->first() }}
                                        </div>
                                    @endif

                                    <form method="POST" action="{{ $submitRoute }}" class="row g-3">
                                        @csrf
                                        <div class="col-12">
                                            <label for="code" class="form-label fw-bold">{{ __('messages.mfa_enter_code') }}</label>
                                            <input type="text" name="code" id="code" inputmode="numeric" autocomplete="one-time-code"
                                                maxlength="6" pattern="\d{6}" class="form-control text-center fs-5"
                                                placeholder="000000" required autofocus>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="reset_mfa" value="1" id="reset_mfa">
                                                <label class="form-check-label small text-muted" for="reset_mfa">
                                                    {{ __('messages.mfa_reset_checkbox') }}
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="bi bi-unlock me-1"></i> {{ __('messages.mfa_verify_button') }}
                                            </button>
                                        </div>
                                    </form>

                                    <hr class="my-3">

                                    <div class="text-center">
                                        <p class="small text-muted mb-2">{{ __('messages.mfa_backup_prompt') }}</p>
                                        <form method="POST" action="{{ $emailOtpRoute }}">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-secondary btn-sm w-100">
                                                <i class="bi bi-envelope me-1"></i> {{ __('messages.mfa_send_email_otp') }}
                                            </button>
                                        </form>
                                    </div>

                                    <div class="text-center mt-3">
                                        <form method="POST" action="{{ $logoutRoute }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-link btn-sm text-muted p-0">{{ __('messages.logout') ?? 'Logout' }}</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>
</body>

</html>
