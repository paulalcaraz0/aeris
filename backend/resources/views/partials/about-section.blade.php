<section class="about-page" id="about" aria-label="About Aeris">
    <div class="campus-artwork">
        <img src="{{ asset('images/about/campus-artwork.png') }}" alt="Batangas State University campus building surrounded by red light trails" width="1050" height="781">
        <svg class="campus-trails-shade" viewBox="0 0 1050 781" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <filter id="about-trails-colour" color-interpolation-filters="sRGB">
                    <!-- Only the red trails contribute to the highlight; grayscale buildings have zero alpha. -->
                    <feColorMatrix type="matrix" values="0 0 0 0 1  0 0 0 0 .35  0 0 0 0 .4  1 -1 0 0 0" />
                    <feComposite in2="SourceAlpha" operator="in" />
                </filter>
                <filter id="about-trails-shade" color-interpolation-filters="sRGB">
                    <feColorMatrix type="matrix" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  1 -1 0 0 0" />
                    <feComposite in2="SourceAlpha" operator="in" />
                </filter>
            </defs>
            <image href="{{ asset('images/about/campus-artwork.png') }}" width="1050" height="781" filter="url(#about-trails-shade)" />
        </svg>
        <svg class="campus-light-flow" viewBox="0 0 1050 781" preserveAspectRatio="none" aria-hidden="true">
            <image href="{{ asset('images/about/campus-artwork.png') }}" width="1050" height="781" filter="url(#about-trails-colour)" />
        </svg>
    </div>
    <h2 class="about-heading"><a href="{{ route('home') }}" aria-label="About Aeris — return to home"><img src="{{ asset('images/about/about-heading.png') }}" alt="About Aeris" width="705" height="89"></a></h2>
    <h3 class="about-subtitle"><img src="{{ asset('images/about/about-subtitle.png') }}" alt="A New Perspective on Campus Mobility." width="534" height="101"></h3>
    <p class="about-copy">AERIS is a web-based system developed for Batangas State University – Alangilan Campus transforms aerial footage into meaningful insights through AI-powered pedestrian and vehicle detection, counting, and spatial density analysis. At its core is a pretrained YOLOv8 object detection model, which automatically locates and classifies pedestrians and vehicles frame by frame.</p>
    <button class="about-cta image-button" type="button" data-signup aria-label="Create Aeris Account">
        <svg viewBox="0 0 592 92" width="592" height="92" aria-hidden="true">
            <defs>
                <filter id="account-button-lettering" color-interpolation-filters="sRGB">
                    <!-- Keep the original white lettering and arrow, with a transparent red background. -->
                    <feColorMatrix type="matrix" values="0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0 1 0 0 0" />
                    <feComposite in2="SourceAlpha" operator="in" />
                </filter>
            </defs>
            <image href="{{ asset('images/about/create-account.png') }}" width="592" height="92" filter="url(#account-button-lettering)" />
        </svg>
    </button>
</section>
