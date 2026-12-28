<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>{{ __('messages.setup_password') }} - {{ config('app.name') }}</title>
    <link href="{{ url('assets/img/favicon.png') }}" rel="icon">
    <link href="{{ url('assets/vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ url('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
    <link href="{{ url('assets/css/style.css') }}" rel="stylesheet">
</head>

<body>
    <main>
        <div class="container">
            <section class="section register min-vh-100 d-flex flex-column align-items-center justify-content-center py-4">
                <div class="container">
                    <div class="row justify-content-center">
                        <div class="col-lg-5 col-md-6 d-flex flex-column align-items-center justify-content-center">
                            <div class="card mb-3 w-100">
                                <div class="card-body">
                                    <div class="pt-4 pb-2">
                                        <h5 class="card-title text-center pb-0 fs-4">{{ __('messages.welcome') }}, {{ $manager->name }}!</h5>
                                        <p class="text-center small">{{ __('messages.setup_password_subtitle') ?? 'Set your password (minimum 12 characters).' }}</p>
                                    </div>

                                    @if (Session::has('message'))
                                        <div class="alert alert-{{ Session::get('icon') == 'success' ? 'success' : 'danger' }} alert-dismissible fade show" role="alert">
                                            {{ Session::get('message') }}
                                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                        </div>
                                    @endif

                                    <form class="row g-3" method="POST" action="{{ route('business.manager.password.setup.submit') }}">
                                        @csrf
                                        <input type="hidden" name="token" value="{{ $token }}">

                                        <div class="col-12">
                                            <label class="form-label">{{ __('messages.email') }}</label>
                                            <input type="email" class="form-control" value="{{ $manager->email }}" disabled>
                                        </div>

                                        <div class="col-12">
                                            <label for="password" class="form-label">{{ __('messages.password') }} {{ __('messages.password_min_12_chars') }}</label>
                                            <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror" required minlength="12">
                                            @error('password')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <div class="col-12">
                                            <label for="password_confirmation" class="form-label">{{ __('messages.confirm_password') ?? 'Confirm Password' }}</label>
                                            <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" required minlength="12">
                                        </div>

                                        <div class="col-12">
                                            <button class="btn btn-primary w-100" type="submit">{{ __('messages.save') ?? 'Set Password' }}</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>
    <script src="{{ url('assets/vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
</body>

</html>

