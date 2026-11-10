<footer class="site-footer">
    <div class="footer-brand">
        <a href="#home" aria-label="Aeris home"><img src="{{ asset('images/footer/footer-logo.png') }}" alt="AERIS" width="256" height="56"></a>
        <p>Aerial Recognition and Spatial Intelligence System<br>for Batangas State University, Alangilan Campus.</p>
    </div>
    <nav class="footer-links" aria-label="Footer navigation">
        <h2>Navigate</h2>
        <a href="#home">Home</a>
        <a href="#about">About</a>
        <a href="#features">Features</a>
    </nav>
    <nav class="footer-links" aria-label="Account navigation">
        <h2>Account</h2>
        <a href="{{ route('login') }}">Sign In</a>
        <button type="button" data-signup>Get Started</button>
    </nav>
</footer>
