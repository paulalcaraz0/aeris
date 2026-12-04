<section class="features-section" id="features" aria-labelledby="features-heading">
    <div class="features-effects" aria-hidden="true">
        <img class="features-glow-top" src="{{ asset('images/features/glow-top-left.png') }}" alt="" width="375" height="395">
        <img class="features-glow-bottom" src="{{ asset('images/features/glow-bottom-right.png') }}" alt="" width="391" height="379">
    </div>
    <h2 class="features-heading" id="features-heading"><img src="{{ asset('images/features/features-heading.png') }}" alt="Key Features" width="796" height="95"></h2>
    <h3 class="features-subtitle"><img src="{{ asset('images/features/features-subtitle.png') }}" alt="Everything needed to read a scene, zone by zone." width="658" height="101"></h3>
    <p class="features-copy">The result is a structured, repeatable way to study how people and vehicles move through campus spaces — useful for planning, safety reviews, and understanding congestion patterns over time.</p>
    <div class="features-cards">
        <article class="feature-card tracking-card" aria-label="People and vehicle tracking preview">
            <div class="tracking-scene" style="--tracking-image: url('{{ asset('images/dashboard/overview.png') }}')" role="img" aria-label="AERIS dashboard preview with aerial campus footage and detection markers"></div>
            <div class="feature-card-caption"><span>01 / TRACKING</span><strong>People &amp; vehicles</strong></div>
        </article>
        <article class="feature-card heatmap-card" aria-label="Campus density heatmap preview">
            <div class="heatmap" aria-hidden="true">
                @for ($row = 0; $row < 7; $row++)
                    @for ($col = 0; $col < 7; $col++)
                        @php($distance = abs($col - 3) + abs($row - 3))
                        <span style="--heat: {{ max(0.04, 0.92 - ($distance * 0.18)) }}"></span>
                    @endfor
                @endfor
            </div>
            <div class="heatmap-scale"><span>LOW DENSITY</span><i></i><span>HIGH</span></div>
            <div class="feature-card-caption"><span>02 / SPATIAL ANALYSIS</span><strong>Density by zone</strong></div>
        </article>
        <article class="feature-card insights-card" aria-label="Pedestrian and vehicle count trends preview">
            <div class="insight-stats" aria-label="Sample analysis counts: 240 pedestrians and 120 vehicles">
                <div><small>PEDESTRIANS</small><b>240</b><span>unique tracks</span></div>
                <div><small>VEHICLES</small><b>120</b><span>unique tracks</span></div>
            </div>
            <div class="trend-chart" aria-label="Illustrative activity trend chart">
                <div class="chart-label"><span>ACTIVITY TREND</span><span>SAMPLE DATA</span></div>
                <svg viewBox="0 0 360 118" preserveAspectRatio="none" aria-hidden="true"><path class="trend-area" d="M0 92 L60 76 L120 82 L180 48 L240 61 L300 28 L360 38 V118 H0Z"/><path class="trend-line" d="M0 92 L60 76 L120 82 L180 48 L240 61 L300 28 L360 38"/><circle cx="60" cy="76" r="3"/><circle cx="120" cy="82" r="3"/><circle cx="180" cy="48" r="3"/><circle cx="240" cy="61" r="3"/><circle cx="300" cy="28" r="3"/></svg>
                <div class="chart-days"><span>01</span><span>02</span><span>03</span><span>04</span><span>05</span><span>06</span><span>07</span></div>
            </div>
            <div class="feature-card-caption"><span>03 / REPORTING</span><strong>Clear, useful insights</strong></div>
        </article>
    </div>
</section>
