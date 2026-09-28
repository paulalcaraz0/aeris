<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#000000">
    <title>{{ $signup ? 'Sign Up' : 'Sign In' }} | AERIS</title>
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/eye-slide.css') }}?v=3">
    <script src="{{ asset('js/home-navigation.js') }}?v=1"></script>
    <script src="{{ asset('js/eye-slide.js') }}?v=3"></script>
    <script src="{{ asset('js/auth.js') }}?v=5" defer></script>
</head>
<body>
<main class="auth-scene">
    <header class="auth-header">
        <a href="{{ route('home') }}" aria-label="Aeris home"><img class="logo" src="{{ asset('images/landing/aeris-logo.png') }}" alt="AERIS" width="214" height="44"></a>
        <a class="home-link" href="{{ route('home') }}"><img src="{{ asset('images/auth/home.png') }}" alt="Home" width="107" height="27"></a>
    </header>
    <section class="auth-panel {{ $signup ? 'signup-panel' : 'signin-panel' }}" aria-labelledby="auth-title">
        <p class="eyebrow">{{ $signup ? 'USER REGISTRATION' : 'USER LOGIN' }}</p>
        <h1 id="auth-title">{{ $signup ? 'Get Started' : 'Sign In to Aeris' }}</h1>
        <p class="intro">{{ $signup ? 'Create your Aeris account and see through Aeris.' : 'Enter your credentials to see through Aeris.' }}</p>
        <form id="auth-form" novalidate data-endpoint="{{ $signup ? url('/api/register') : url('/api/login') }}" data-dashboard="{{ route('dashboard') }}" data-user-dashboard="{{ route('user-dashboard') }}" data-home="{{ route('home') }}" data-signup="{{ $signup ? 'true' : 'false' }}">
            @if ($signup)
            <p class="step-label" id="step-label">Step 1 of 2: Account information</p>
            @endif
            <div id="account-step">
                <label for="email">Email</label>
                <div class="input-wrap"><span class="field-icon" aria-hidden="true">&#9993;</span><input id="email" name="email" type="email" autocomplete="email" placeholder="University email address"></div>
                @unless ($signup)
                <p id="email-error" class="field-error" aria-live="polite" hidden></p>
                @endunless
                @if ($signup)
                <label for="username">Username</label>
                <div class="input-wrap"><span class="field-icon" aria-hidden="true">@</span><input id="username" name="username" autocomplete="username" placeholder="Enter a username"></div>
                @endif
                <label for="password">Password</label>
                <div class="input-wrap"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V6a4 4 0 0 1 8 0v4"/><path d="M12 14v3"/></svg></span><input id="password" name="password" type="password" autocomplete="{{ $signup ? 'new-password' : 'current-password' }}" placeholder="Enter your password"><button class="password-toggle" type="button" data-password="password" aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><span>Show</span></button></div>
                @if ($signup)
                <label for="password-confirmation">Confirm Password</label>
                <div class="input-wrap"><span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V6a4 4 0 0 1 8 0v4"/><path d="M12 14v3"/></svg></span><input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" placeholder="Confirm your password"><button class="password-toggle" type="button" data-password="password-confirmation" aria-label="Show confirm password" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><span>Show</span></button></div>
                <fieldset class="account-type"><legend>Role</legend><label><input type="radio" name="account_type" value="student" checked> Student</label><label><input type="radio" name="account_type" value="employee"> Employee</label></fieldset>
                <button class="primary" id="continue-button" type="button">Continue <span aria-hidden="true">&#8594;</span></button>
                @else
                <p id="password-error" class="field-error" aria-live="polite" hidden></p>
                <div class="form-options"><label class="checkbox"><input type="checkbox" name="remember" id="remember"> Remember me</label></div>
                <button class="primary" type="submit">Sign in <span aria-hidden="true">&#8594;</span></button>
                @endif
            </div>
            @if ($signup)
            <div id="personal-step" hidden>
                <label for="first-name">First Name</label><div class="input-wrap plain"><input id="first-name" name="first_name" autocomplete="given-name" placeholder="First Name"></div>
                <label for="middle-name">Middle Name <span class="optional">(Optional)</span></label><div class="input-wrap plain"><input id="middle-name" name="middle_name" autocomplete="additional-name" placeholder="Middle Name"></div>
                <label for="last-name">Last Name</label><div class="input-wrap plain"><input id="last-name" name="last_name" autocomplete="family-name" placeholder="Last Name"></div>
                <div class="step-actions"><button id="back-button" class="secondary" type="button">&#8592; Back</button><button class="primary" type="submit">Create Account <span aria-hidden="true">&#8594;</span></button></div>
            </div>
            @endif
            <p id="auth-message" class="auth-message" role="status" aria-live="polite"></p>
        </form>
        <p class="switch-account">{{ $signup ? 'Already have an account?' : "Don't have an account?" }} <a href="{{ $signup ? route('login') : route('register') }}">{{ $signup ? 'Sign In' : 'Sign up' }}</a></p>
    </section>
    <section class="auth-presentation" aria-label="Aeris campus analysis">
        <h2><img src="{{ asset('images/auth/headline.png') }}" alt="See BatStateU in a Smarter View" width="576" height="110"></h2>
        <p>Secure aerial traffic density analysis built specifically<br class="desktop-break"> for Batangas State University &mdash; Alangilan Campus.</p>
    </section>
    <img class="auth-artwork" src="{{ asset('images/auth/eye-artwork.png') }}" alt="" aria-hidden="true" width="820" height="845">
</main>
</body>
</html>
