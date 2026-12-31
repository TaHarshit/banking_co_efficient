<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>{{ __('messages.mfa_setup_title') }} - {{ config('app.name') }}</title>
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
    </style>
</head>

<body>
    <main>
        <div class="container">
            <section class="section register min-vh-100 d-flex flex-column align-items-center justify-content-center py-4">
                <div class="container">
                    <div class="row justify-content-center">
                        <div class="col-lg-5 col-md-7 d-flex flex-column align-items-center justify-content-center">
                            <div class="card mb-3 w-100">
                                <div class="card-body p-4">
                                    <div class="text-center mb-3">
                                        <i class="bi bi-shield-lock-fill text-primary fs-1"></i>
                                        <h5 class="card-title text-center pb-0 fs-4 mt-2">{{ __('messages.mfa_setup_title') }}</h5>
                                        <p class="text-muted small mb-0">{{ __('messages.mfa_setup_subtitle') }}</p>
                                        <small class="text-secondary">{{ $accountLabel }}</small>
                                    </div>

                                    <div class="text-center my-3">
                                        <div id="qrcode" class="d-inline-block p-2 bg-white border rounded"></div>
                                    </div>

                                    <div class="alert alert-light border text-center py-2">
                                        <small class="text-muted d-block">{{ __('messages.mfa_manual_key_label') }}</small>
                                        <code class="fs-6 user-select-all">{{ $secret }}</code>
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
                                                maxlength="6" pattern="\d{6}" class="form-control text-center fs-5 tracking-widest"
                                                placeholder="000000" required autofocus>
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="bi bi-check-circle me-1"></i> {{ __('messages.mfa_enable_button') }}
                                            </button>
                                        </div>
                                    </form>

                                    <form method="POST" action="{{ $skipRoute }}" class="mt-2">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-secondary w-100">
                                            <i class="bi bi-skip-forward me-1"></i> {{ __('messages.mfa_skip_button') }}
                                        </button>
                                    </form>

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
    <script src="{{ url('assets/vendor/qrcodejs/qrcode.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            new QRCode(document.getElementById('qrcode'), {
                text: @json($otpAuthUri),
                width: 180,
                height: 180,
                correctLevel: QRCode.CorrectLevel.M
            });
        });
    </script>
</body>

</html>

