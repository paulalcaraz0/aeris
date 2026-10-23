<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Discover pedestrian and vehicle density through aerial video analysis at Batangas State University–Alangilan Campus with Aeris.">
    <meta name="theme-color" content="#000000">
    <title>AERIS — Where Vision Finds Its Focus</title>
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v=10">
    <link rel="stylesheet" href="{{ asset('css/about.css') }}?v=6">
    <link rel="stylesheet" href="{{ asset('css/features.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/footer.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/eye-transition.css') }}?v=7">
    <link rel="stylesheet" href="{{ asset('css/eye-slide.css') }}?v=3">
    <link rel="preload" as="image" href="{{ asset('images/landing/aeris-eye.png') }}">
    <script src="{{ asset('js/home-navigation.js') }}?v=1"></script>
    <script src="{{ asset('js/eye-slide.js') }}?v=3"></script>
    <script src="{{ asset('js/eye-transition.js') }}?v=7" defer></script>
    <script src="{{ asset('js/landing.js') }}?v=10" defer></script>
</head>
<body>
@include('partials.eye-transition')
<main>
<section class="landing" id="home" aria-label="Aeris home">
    <div class="scene">
    <div class="artwork" aria-hidden="true">
        <img class="glow" src="{{ asset('images/landing/red-glow.png') }}" alt="">
        <img class="eye" src="{{ asset('images/landing/aeris-eye.png') }}" alt="">
        <div class="trails"><img src="{{ asset('images/landing/light-trails.png') }}" alt=""></div>
    </div>
    <header class="header">
        <a class="brand" href="{{ route('home') }}" aria-label="Aeris home"><img src="{{ asset('images/landing/aeris-logo.png') }}" alt="AERIS" width="214" height="44"></a>
        <nav class="navigation" aria-label="Main navigation">
            <a href="#home" aria-current="page">Home</a>
            <a href="#about">About</a>
            <a href="#features">Features</a>
            <a href="#how-it-works" data-info="how-it-works">How it works</a>
        </nav>
        <div class="account-actions">
            <a class="image-button" href="{{ route('login') }}"><img src="{{ asset('images/landing/sign-in.png') }}" alt="Sign In" width="143" height="42"></a>
            <button class="image-button" type="button" data-signup><img src="{{ asset('images/landing/sign-up.png') }}" alt="Sign Up" width="143" height="42"></button>
        </div>
    </header>
    <h1 class="headline"><img src="{{ asset('images/landing/headline.png') }}" alt="Where Vision Finds Its Focus." width="602" height="128"></h1>
    <p class="description">
        <span>Discover how aerial video analysis can reveal pedestrian and vehicle density across selected areas of Batangas State University–Alangilan Campus.</span>
    </p>
    <a class="cta image-button" href="{{ route('dashboard') }}"><img src="{{ asset('images/landing/see-through-aeris.png') }}" alt="See Through Aeris" width="548" height="66"></a>
    </div>
</section>
@include('partials.about-section')
@include('partials.features-section')
@include('partials.footer-callout')
</main>
@include('partials.site-footer')
<dialog id="info-dialog" aria-labelledby="info-title">
    <button class="close-dialog" type="button" aria-label="Close dialog">×</button>
    <h2 id="info-title"></h2><div id="info-content"></div>
</dialog>
</body>
</html>
