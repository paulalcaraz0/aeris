<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#080808">
    <title>Dashboard | AERIS</title>
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v=8">
    <link rel="stylesheet" href="{{ asset('css/dashboard-fonts.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/areas.css') }}?v=2">
    <script src="{{ asset('js/home-navigation.js') }}?v=1"></script>
    <link rel="stylesheet" href="{{ asset('css/users.css') }}?v=1">
    <script src="{{ asset('js/users.js') }}?v=1" defer></script>
    <link rel="stylesheet" href="{{ asset('css/settings.css') }}?v=5">
    <link rel="stylesheet" href="{{ asset('css/admin-dashboard.css') }}?v=5">
    <script src="{{ asset('js/settings.js') }}?v=2" defer></script>
    <script src="{{ asset('js/dashboard.js') }}?v=12" defer></script>
</head>
<body class="admin-dashboard" data-login="{{ route('login') }}">
<svg class="icon-definitions" aria-hidden="true"><defs>
    <symbol id="icon-dashboard" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></symbol>
    <symbol id="icon-analysis" viewBox="0 0 24 24"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m8 0h5v-5"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></symbol>
    <symbol id="icon-map" viewBox="0 0 24 24"><path d="m3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2V5Zm6-2v16m6-14v16"/></symbol>
    <symbol id="icon-users" viewBox="0 0 24 24"><circle cx="9" cy="7" r="3"/><path d="M3 21v-5a6 6 0 0 1 12 0v5m1-17a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5v3"/></symbol>
    <symbol id="icon-chart" viewBox="0 0 24 24"><path d="M3 21V11m5 10V8m5 13V5m5 16V9M2 8l6-4 6 2 7-5"/></symbol>
    <symbol id="icon-settings" viewBox="0 0 24 24"><path d="M3 6h4m4 0h10M3 18h10m4 0h4"/><circle cx="9" cy="6" r="2"/><circle cx="15" cy="18" r="2"/></symbol>
    <symbol id="icon-home" viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v11H3V10Zm6 11v-8h6v8"/></symbol>
    <symbol id="icon-logout" viewBox="0 0 24 24"><path d="M10 3H3v18h7m4-14 5 5-5 5m-6-5h11"/></symbol>
    <symbol id="icon-download" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M3 16v5h18v-5"/></symbol>
    <symbol id="icon-arrow" viewBox="0 0 24 24"><path d="M4 12h16m-6-6 6 6-6 6"/></symbol>
    <symbol id="icon-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></symbol>
    <symbol id="icon-processing" viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-9-9"/></symbol>
    <symbol id="icon-plus" viewBox="0 0 24 24"><path d="M12 4v16M4 12h16"/></symbol>
    <symbol id="icon-menu" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></symbol>
    <symbol id="icon-close" viewBox="0 0 24 24"><path d="m5 5 14 14M19 5 5 19"/></symbol>
    <symbol id="icon-bell" viewBox="0 0 24 24"><path d="M5 9a7 7 0 0 1 14 0v6l2 3H3l2-3V9Zm5 12h4"/></symbol>
</defs></svg>

<aside class="sidebar" id="sidebar">
    <a class="sidebar-brand" href="{{ route('home') }}" aria-label="Aeris home"><span class="sr-only">AERIS</span></a>
    <p class="nav-label">ADMIN WORKSPACE</p>
    <nav aria-label="Workspace navigation">
        <button class="nav-item active" data-section="overview" aria-current="page">@include('partials.dashboard-icon', ['name' => 'dashboard'])<span>Dashboard</span></button>
        <button class="nav-item" data-section="analyses">@include('partials.dashboard-icon', ['name' => 'analysis'])<span>Analyses</span><span class="nav-count" id="nav-analysis-count">0</span></button>
        <button class="nav-item" data-section="areas">@include('partials.dashboard-icon', ['name' => 'map'])<span>Monitoring areas</span></button>
        <button class="nav-item" data-section="users">@include('partials.dashboard-icon', ['name' => 'users'])<span>User management</span></button>
        <button class="nav-item" data-section="thresholds">@include('partials.dashboard-icon', ['name' => 'chart'])<span>Density Threshold</span></button>
    </nav>
    <p class="nav-label system-label">SYSTEM</p>
    <nav aria-label="System navigation">
        <button class="nav-item subtle" data-section="settings">@include('partials.dashboard-icon', ['name' => 'settings'])<span>Settings</span></button>
        <a class="nav-item subtle" href="{{ route('home') }}">@include('partials.dashboard-icon', ['name' => 'home'])<span>AERIS home</span></a>
    </nav>
    <button class="nav-item sign-out" id="sign-out">@include('partials.dashboard-icon', ['name' => 'logout'])<span>Sign Out</span></button>
</aside>
<button class="sidebar-scrim" id="sidebar-scrim" aria-label="Close navigation" hidden></button>

<main class="dashboard-shell">
    <header class="dashboard-header">
        <div class="header-intro"><button class="menu-toggle icon-button" id="menu-toggle" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">@include('partials.dashboard-icon', ['name' => 'menu'])</button><div><p class="welcome" id="welcome">Welcome to AERIS</p><h1 id="page-title">Dashboard</h1><p class="header-description" id="header-description">Monitor AERIS activity and system performance across campus.</p></div></div>
        <div class="profile"><button class="icon-button" id="notifications" aria-label="Processing notifications">@include('partials.dashboard-icon', ['name' => 'bell'])</button><span class="avatar" id="avatar">AE</span><div><strong id="profile-name">Checking your session…</strong><small id="profile-role">AERIS workspace</small></div></div>
        <div class="filters" id="filters"><label class="filter-control"><span>Date</span><input id="date-filter" type="date" aria-label="Filter by upload date"></label><label class="filter-control"><span>Monitoring area</span><select id="area-filter" aria-label="Filter by monitoring area"><option value="">All monitoring areas</option></select></label><span id="default-range-label" class="chip" hidden></span><button class="text-button" id="clear-filters" hidden>Clear filters</button></div>
        <button class="export-button" id="export-summary" disabled>@include('partials.dashboard-icon', ['name' => 'download'])<span>Export Summary</span></button>
    </header>
    <div class="workspace-content">
        <p id="workspace-message" class="workspace-message" role="status" aria-live="polite">Loading your dashboard…</p>
        <div id="dashboard-content" hidden>
        <section id="section-overview" class="workspace-section">
            <article class="overview-card">
                <div class="overview-copy"><p class="eyebrow">AERIS SYSTEM OVERVIEW</p><h2>A clearer view. A smarter campus.</h2><p>Turn recorded aerial footage into a focused picture of pedestrian and vehicle activity.</p><button class="text-button review-button" id="review-latest">Review latest analysis @include('partials.dashboard-icon', ['name' => 'arrow'])</button></div>
                <div class="overview-art" aria-label="Illustrative recorded aerial footage"><svg viewBox="656 26 504 174" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><image href="{{ asset('images/dashboard/overview.png') }}" width="1188" height="232"/></svg><span class="sample-caption">ILLUSTRATIVE FOOTAGE · SAMPLE</span></div>
            </article>
            <div class="stat-grid">
                <article class="stat-card"><p>Total Users</p><strong id="stat-users">—</strong><small>Registered · workspace total</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'users'])</span></article>
                <article class="stat-card"><p>Total Analyses</p><strong id="stat-analyses">—</strong><small id="stat-scope">Selected date &amp; area</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'analysis'])</span></article>
                <article class="stat-card"><p>Processing</p><strong id="stat-processing">—</strong><small id="processing-note">Recorded uploads in progress</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'processing'])</span></article>
                <article class="stat-card"><p>Completed Analyses</p><strong id="stat-completed">—</strong><small id="completion-rate">Of selected analyses</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'check'])</span></article>
            </div>
            <div class="analytics-grid" id="analytics-grid">
                <article class="panel traffic-panel"><div class="panel-heading"><div><h2>Traffic Density Overview</h2><p class="selected-caption">Select a completed analysis</p></div><span class="chip">Sampled frames</span></div><div class="chart-legend"><span>Detections / sampled frame</span><span><i class="legend-dot red"></i>Pedestrians + vehicles</span></div><div class="line-chart" id="line-chart"><p class="empty-copy">Upload and analyze a video to see its traffic pattern.</p></div></article>
                <article class="panel count-panel"><div class="panel-heading"><div><h2>Pedestrian vs Vehicle Count</h2><p class="selected-caption">Track IDs counted once per clip</p></div></div><div class="count-comparison"><div class="donut" id="count-donut"><div><strong id="count-total">0</strong><small>unique tracks</small></div></div><div class="count-legend"><div><span><i class="legend-dot red"></i>Pedestrians</span><strong id="pedestrian-total">0 / 0%</strong></div><div><span><i class="legend-dot white"></i>Vehicles</span><strong id="vehicle-total">0 / 0%</strong></div></div></div><p id="tracking-note" class="grid-note">Reprocess older analyses for unique counts.</p><div class="distribution"><div class="distribution-heading"><strong>Spatial density distribution</strong><span id="distribution-caption">Across stored grid cells</span></div><div class="distribution-bar" id="distribution-bar"></div><div class="distribution-legend" id="distribution-legend"><span>Low —</span><span>Medium —</span><span>High —</span></div></div></article>
                <article class="panel recent-panel"><div class="panel-heading"><div><h2>Recent Analysis</h2><p id="recent-caption">Your recorded uploads</p></div><button class="text-button accent" data-section="analyses">View all <span id="view-all-count">0</span> @include('partials.dashboard-icon', ['name' => 'arrow'])</button></div><div class="table-scroll"><table><thead><tr><th>Analysis ID</th><th>Uploaded</th><th>Sampled frames</th><th>Pedestrians</th><th>Vehicles</th><th>Status</th><th><span class="sr-only">Open</span></th></tr></thead><tbody id="recent-rows"></tbody></table></div><div class="table-footer"><span id="recent-footer">No analyses yet.</span><button class="text-button accent" data-upload>@include('partials.dashboard-icon', ['name' => 'plus']) Upload footage</button></div></article>
                <article class="panel spatial-panel"><div class="panel-heading"><div><h2>Spatial Density Grid</h2><p class="selected-caption">Detections across sampled frames</p></div><span class="chip">8 × 8</span></div><div class="spatial-content"><div class="grid-preview"><div class="grid-column-labels" aria-hidden="true"><span></span><span>A</span><span>B</span><span>C</span><span>D</span><span>E</span><span>F</span><span>G</span><span>H</span></div><div class="density-grid" id="density-grid" aria-label="Traffic density across 64 cells"></div></div><div class="grid-summary"><strong id="grid-total">0</strong><p>detections in this clip</p><hr><p id="grid-breakdown">No analysis selected</p></div></div><div class="grid-legend"><span><i class="legend-dot low"></i>Low</span><span><i class="legend-dot medium"></i>Medium</span><span><i class="legend-dot red"></i>High</span></div><p class="grid-note">Detection counts per cell; repeated observations are not unique people or m².</p></article>
            </div>
        </section>

        <section id="section-analyses" class="workspace-section" hidden>
            <div class="stat-grid monitoring-stats">
                <article class="stat-card"><p>Total Analyses</p><strong id="monitor-total">—</strong><small>Selected date &amp; area</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'analysis'])</span></article>
                <article class="stat-card"><p>Processing</p><strong id="monitor-processing">—</strong><small>Recorded uploads in progress</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'processing'])</span></article>
                <article class="stat-card"><p>Completed Analyses</p><strong id="monitor-completed">—</strong><small id="monitor-rate">Of selected analyses</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'check'])</span></article>
                <article class="stat-card"><p>Failed Analyses</p><strong id="monitor-failed">—</strong><small>Recorded processing failures</small><span class="stat-icon">!</span></article>
            </div>
            <article class="panel queue-panel"><div class="panel-heading"><div><h2>Processing queue</h2><p id="queue-caption">Results become available after processing.</p></div></div><div id="processing-queue" class="processing-queue"></div></article>
            <div class="monitoring-layout">
                <article class="panel records-panel"><div class="panel-heading"><div><h2>Uploaded video records</h2><p id="records-caption">Recorded footage only</p></div><button class="secondary-button" data-upload>@include('partials.dashboard-icon', ['name' => 'plus']) New Analysis</button></div>
                    <div class="record-filters"><label class="record-search"><span class="sr-only">Search by ID or filename</span><input id="record-search" type="search" placeholder="Search ID or filename" maxlength="150"></label><label class="record-status">Status <select id="record-status"><option value="">All statuses</option><option value="uploaded">Uploaded</option><option value="processing">Processing</option><option value="completed">Completed</option><option value="failed">Failed</option></select></label></div>
                    <div class="table-scroll"><table><thead><tr><th>Analysis / uploaded video</th><th>Uploaded</th><th>Sampled frames</th><th>Status</th><th><span class="sr-only">Select analysis</span></th></tr></thead><tbody id="analysis-rows"></tbody></table></div><div class="pagination"><span id="pagination-label">Page 1</span><button class="secondary-button" id="previous-page" aria-label="Previous records page" disabled>‹</button><button class="secondary-button" id="next-page" aria-label="Next records page" disabled>›</button></div>
                </article>
                <article class="panel selected-analysis-panel"><div class="panel-heading"><div><h2 id="monitor-selected-title">Selected analysis</h2><p id="monitor-selected-caption">Select a recorded upload</p></div></div>
                    <div class="recording-preview"><svg viewBox="702 98 402 145" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><image href="{{ asset('images/dashboard/monitoring-reference.png') }}" width="1128" height="918"/></svg><span class="sample-caption">ILLUSTRATIVE FOOTAGE · SAMPLE</span><button class="play-recording" id="preview-recording" aria-label="Play selected recording" disabled>▶</button></div>
                    <div class="selected-record-meta" id="selected-record-meta"><p class="muted">No analysis selected.</p></div>
                    <div class="selected-counts"><div><small>Unique pedestrians</small><strong id="monitor-pedestrians">—</strong></div><div><small>Unique vehicles</small><strong id="monitor-vehicles">—</strong></div><div><small>Total detections</small><strong id="monitor-detections">—</strong></div></div><p class="grid-note" id="monitor-tracking-note">Unique counts become available after tracking completes.</p>
                    <div class="distribution monitor-distribution"><div class="distribution-heading"><strong>Spatial density distribution</strong><span id="monitor-cell-count">No stored cells</span></div><div class="distribution-bar" id="monitor-distribution-bar"></div><div id="monitor-distribution-legend"></div></div>
                    <div class="selected-actions"><button class="primary-button" id="view-recording" disabled>▶ View recording</button><button class="secondary-button" id="export-analysis" disabled>@include('partials.dashboard-icon', ['name' => 'download']) Export CSV</button></div><div class="record-management"><button class="text-button" id="reprocess-analysis" disabled>Reprocess analysis</button><button class="text-button accent" id="remove-analysis" disabled>Remove record</button></div>
                </article>
                <article class="panel monitor-spatial-panel"><div class="panel-heading"><div><h2>Selected spatial snapshot</h2><p id="monitor-grid-caption">Stored 8 × 8 grid · totals across sampled frames</p></div></div><div class="spatial-content"><div class="grid-preview"><div class="grid-column-labels" aria-hidden="true"><span></span><span>A</span><span>B</span><span>C</span><span>D</span><span>E</span><span>F</span><span>G</span><span>H</span></div><div class="density-grid" id="monitor-density-grid" aria-label="Selected analysis spatial density grid"></div></div><div class="grid-summary"><strong id="monitor-grid-total">—</strong><p>detections across sampled frames</p><hr><p id="monitor-grid-breakdown">No analysis selected</p><p class="grid-note">Spatial activity proxy; not calibrated people per m² or verified congestion.</p></div></div><div class="grid-legend"><span><i class="legend-dot low"></i>Low</span><span><i class="legend-dot medium"></i>Medium</span><span><i class="legend-dot red"></i>High</span></div></article>
            </div>
        </section>
        <section id="section-areas" class="workspace-section" hidden>
            <div class="stat-grid monitoring-stats">
                <article class="stat-card"><p>Configured Areas</p><strong id="areas-total">0</strong><small>Stored campus-area labels</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'map'])</span></article>
                <article class="stat-card"><p>Active Areas</p><strong id="areas-active">0</strong><small>Available for recorded uploads</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'check'])</span></article>
                <article class="stat-card"><p>Paused Areas</p><strong id="areas-paused">0</strong><small>Not accepting new uploads</small><span class="stat-icon">Ⅱ</span></article>
                <article class="stat-card"><p>Selected Area Analyses</p><strong id="areas-selected-count">0</strong><small id="areas-selected-note">Select a configured area</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'analysis'])</span></article>
            </div>
            <div class="area-overview-layout">
                <article class="panel area-map-panel"><div class="panel-heading"><div><h2>Campus monitoring area overview</h2><p>Generic workspace schematic · Not a verified campus map</p></div></div>
                    <div class="area-schematic"><svg viewBox="0 0 640 270" preserveAspectRatio="none" aria-hidden="true"><defs><pattern id="area-map-grid" width="30" height="30" patternUnits="userSpaceOnUse"><path d="M30 0H0V30" fill="none" stroke="#ffffff04"/></pattern></defs><rect width="640" height="270" fill="url(#area-map-grid)"/><path d="M24 218H164L252 138H378L514 46M252 138V44M378 138L479 252H610" fill="none" stroke="#34343c" stroke-width="14"/><g fill="#1d1d21" stroke="#303037"><rect x="34" y="12" width="115" height="65" rx="7"/><rect x="174" y="6" width="100" height="55" rx="7"/><rect x="321" y="37" width="94" height="66" rx="7"/><rect x="500" y="104" width="95" height="55" rx="7"/><rect x="332" y="187" width="98" height="59" rx="7"/></g></svg><div id="area-map-markers"></div><span class="schematic-note">ILLUSTRATIVE LAYOUT · NOT TO SCALE</span></div>
                    <div class="area-map-footer"><span>Numbered markers correspond to the area cards below</span><strong id="area-map-selected">No area selected</strong></div>
                </article>
                <article class="panel area-editor-panel"><div class="panel-heading"><div><h2 id="area-editor-title">Selected area</h2><p id="area-editor-caption">Select a configured area</p></div></div><form id="area-editor-form">
                    <label class="area-field"><span>Area name</span><input id="area-name" name="name" maxlength="255" required placeholder="Campus area name"></label>
                    <label class="area-field"><span>Status</span><select id="area-status" name="is_active"><option value="1">Active</option><option value="0">Paused</option></select></label>
                    <label class="area-description-field"><span>Description</span><textarea id="area-description" name="description" rows="3" placeholder="Describe the recorded footage grouped in this area"></textarea></label>
                    <p id="area-editor-counts" class="grid-note"></p><p id="area-editor-message" role="status" aria-live="polite"></p>
                    <div class="area-editor-actions" data-admin-only hidden><button class="secondary-button" id="area-reset" type="button">Reset</button><button class="primary-button" id="area-save" type="submit">Save area</button></div>
                    <p class="grid-note" id="area-permission-note">Administrators can configure areas. Pausing preserves previous analyses.</p>
                </form></article>
            </div>
            <div class="area-directory-heading"><div><h2>Configured areas</h2><p id="area-directory-caption">Active areas accept recorded uploads, not a live camera feed.</p></div><div class="area-directory-filters"><label><span class="sr-only">Search area name</span><input id="area-search" type="search" placeholder="Search area name"></label><label>Status <select id="area-directory-status"><option value="">All statuses</option><option value="active">Active</option><option value="paused">Paused</option></select></label><button class="secondary-button" id="area-new" data-admin-only hidden>@include('partials.dashboard-icon', ['name' => 'plus']) New area</button></div></div>
            <div class="resource-grid area-directory" id="area-cards"></div>
        </section>
        <section id="section-users" class="workspace-section" hidden>
            <div id="users-workspace" hidden>@include('partials.user-management')</div>
        </section>
        <section id="section-thresholds" class="workspace-section" hidden><article class="panel"><div class="panel-heading"><div><h2>Density thresholds</h2><p>Active count ranges used to classify each grid cell.</p></div></div><div class="table-scroll"><table><thead><tr><th>Monitoring area</th><th>Classification</th><th>Minimum count</th><th>Maximum count</th><th>Status</th></tr></thead><tbody id="threshold-rows"></tbody></table></div></article></section>
        <section id="section-settings" class="workspace-section" hidden>@include('partials.admin-settings')</section>
        </div>
    </div>
</main>

<dialog id="upload-dialog" aria-labelledby="upload-title"><div class="dialog-heading"><h2 id="upload-title">Upload aerial footage</h2><button class="icon-button" data-close aria-label="Close upload dialog">@include('partials.dashboard-icon', ['name' => 'close'])</button></div><p class="muted">Add a recorded video to your workspace, then run an analysis.</p><form id="upload-form"><label for="video-file">Video file</label><input id="video-file" name="video" type="file" accept=".mp4,.mov,.avi,.mkv,.webm" required><label for="upload-area">Monitoring area</label><select id="upload-area" name="monitoring_area_id"><option value="">Unassigned area</option></select><div class="form-two-columns"><div><label for="sample-rate">Sample every N frames</label><input id="sample-rate" name="frame_sample_rate" type="number" min="1" max="120" value="10" required></div><div><label for="confidence">Confidence threshold</label><input id="confidence" name="confidence_threshold" type="number" min="0" max="1" step="0.05" value="0.35" required></div></div><p id="upload-message" role="status" aria-live="polite"></p><button class="primary-button" id="upload-submit" type="submit">Upload video</button></form></dialog>
<dialog id="analysis-dialog" aria-labelledby="analysis-title"><div class="dialog-heading"><h2 id="analysis-title">Analysis details</h2><button class="icon-button" data-close aria-label="Close analysis details">@include('partials.dashboard-icon', ['name' => 'close'])</button></div><div id="analysis-details"></div></dialog>
<dialog id="recording-dialog" aria-labelledby="recording-title"><div class="dialog-heading"><h2 id="recording-title">Recorded footage</h2><button class="icon-button" data-close aria-label="Close recording">@include('partials.dashboard-icon', ['name' => 'close'])</button></div><p id="recording-message" role="status"></p><video id="recording-player" controls playsinline preload="metadata"></video></dialog>
<dialog id="remove-dialog" aria-labelledby="remove-title"><div class="dialog-heading"><h2 id="remove-title">Remove recorded analysis?</h2><button class="icon-button" data-close aria-label="Cancel removal">@include('partials.dashboard-icon', ['name' => 'close'])</button></div><p class="muted">This removes the video and its stored results. This action cannot be undone.</p><button class="primary-button" id="confirm-remove">Remove record</button></dialog>
<dialog id="remove-area-dialog" aria-labelledby="remove-area-title"><div class="dialog-heading"><h2 id="remove-area-title">Remove monitoring area?</h2><button class="icon-button" data-close aria-label="Cancel area removal">@include('partials.dashboard-icon', ['name' => 'close'])</button></div><p class="muted" id="remove-area-copy">Existing recordings and analyses will be kept and become unassigned. Area-specific density thresholds will be removed.</p><button class="primary-button" id="confirm-remove-area">Remove area</button></dialog>
</body>
</html>
