<section class="footer-callout" aria-labelledby="footer-callout-title">
    <div class="footer-artwork" aria-hidden="true">
        <img src="{{ asset('images/footer/footer-artwork.png') }}" alt="" width="1319" height="757">
        <svg class="footer-trails-shade" viewBox="0 0 1319 757" preserveAspectRatio="none">
            <defs>
                <filter id="footer-trails-shade" color-interpolation-filters="sRGB">
                    <feColorMatrix type="matrix" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  1 -1 0 0 0" />
                    <feComposite in2="SourceAlpha" operator="in" />
                </filter>
                <filter id="footer-trails-light" color-interpolation-filters="sRGB">
                    <feColorMatrix type="matrix" values="0 0 0 0 1  0 0 0 0 .35  0 0 0 0 .4  1 -1 0 0 0" />
                    <feComposite in2="SourceAlpha" operator="in" />
                </filter>
            </defs>
            <image href="{{ asset('images/footer/footer-artwork.png') }}" width="1319" height="757" filter="url(#footer-trails-shade)" />
        </svg>
        <svg class="footer-light-flow" viewBox="0 0 1319 757" preserveAspectRatio="none">
            <image href="{{ asset('images/footer/footer-artwork.png') }}" width="1319" height="757" filter="url(#footer-trails-light)" />
        </svg>
    </div>
    <div class="footer-callout-content">
        <h2 id="footer-callout-title"><img src="{{ asset('images/footer/footer-heading.png') }}" alt="Ready to analyze your footage?" width="679" height="144"></h2>
        <p>Upload aerial footage and let AERIS deliver a zone-by-zone density breakdown of pedestrians and vehicles through AI-powered detection and spatial analysis.</p>
        <div class="footer-callout-actions">
            <a class="image-button" href="#about"><img src="{{ asset('images/footer/about-aeris.png') }}" alt="About Aeris" width="288" height="81"></a>
            <a class="image-button" href="{{ route('dashboard') }}"><img src="{{ asset('images/footer/start-analysis.png') }}" alt="Start Analysis" width="288" height="81"></a>
        </div>
    </div>
</section>
