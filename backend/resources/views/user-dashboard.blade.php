<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#080000">
    <title>User Dashboard | AERIS</title>
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v=8">
    <link rel="stylesheet" href="{{ asset('css/dashboard-fonts.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/user-dashboard.css') }}?v=7">
    <script src="{{ asset('js/home-navigation.js') }}?v=1"></script>
    <link rel="stylesheet" href="{{ asset('css/user-analysis.css') }}?v=2">
    <script src="{{ asset('js/user-analysis.js') }}?v=3" defer></script>
    <link rel="stylesheet" href="{{ asset('css/user-history.css') }}?v=1">
    <script src="{{ asset('js/user-history.js') }}?v=1" defer></script>
    <link rel="stylesheet" href="{{ asset('css/settings.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/user-settings.css') }}?v=1">
    <script src="{{ asset('js/user-settings.js') }}?v=1" defer></script>
    <script src="{{ asset('js/user-dashboard.js') }}?v=7" defer></script>
</head>
<body class="user-dashboard" data-login="{{ route('login') }}">
<svg class="icon-definitions" aria-hidden="true"><defs>
    <symbol id="icon-dashboard" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></symbol>
    <symbol id="icon-upload" viewBox="0 0 24 24"><path d="M12 16V3m-5 5 5-5 5 5M3 15v6h18v-6"/></symbol>
    <symbol id="icon-history" viewBox="0 0 24 24"><path d="M3 9a9 9 0 1 1 0 6M3 3v6h6m3-3v6l4 2"/></symbol>
    <symbol id="icon-settings" viewBox="0 0 24 24"><path d="M3 6h4m4 0h10M3 18h10m4 0h4"/><circle cx="9" cy="6" r="2"/><circle cx="15" cy="18" r="2"/></symbol>
    <symbol id="icon-home" viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v11H3V10Zm6 11v-8h6v8"/></symbol>
    <symbol id="icon-logout" viewBox="0 0 24 24"><path d="M10 3H3v18h7m4-14 5 5-5 5m-6-5h11"/></symbol>
    <symbol id="icon-download" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M3 16v5h18v-5"/></symbol>
    <symbol id="icon-arrow" viewBox="0 0 24 24"><path d="M4 12h16m-6-6 6 6-6 6"/></symbol>
    <symbol id="icon-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></symbol>
    <symbol id="icon-processing" viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-9-9"/></symbol>
    <symbol id="icon-analysis" viewBox="0 0 24 24"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m8 0h5v-5"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></symbol>
    <symbol id="icon-menu" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></symbol>
    <symbol id="icon-close" viewBox="0 0 24 24"><path d="m5 5 14 14M19 5 5 19"/></symbol>
    <symbol id="icon-search" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></symbol>
    <symbol id="icon-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M5 21v-3a7 7 0 0 1 14 0v3"/></symbol>
    <symbol id="icon-camera" viewBox="0 0 24 24"><path d="M3 6h5l2-3h4l2 3h5v15H3Z"/><circle cx="12" cy="13" r="4"/></symbol>
    <symbol id="icon-key" viewBox="0 0 24 24"><circle cx="16" cy="8" r="5"/><path d="m12 12-9 9v-5l3-3h3l3-3"/></symbol>
    <symbol id="icon-chip" viewBox="0 0 24 24"><rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 3v3m6-3v3m-6 12v3m6-3v3M3 9h3m-3 6h3m12-6h3m-3 6h3"/></symbol>
    <symbol id="icon-shield" viewBox="0 0 24 24"><path d="m12 3 8 4v6c0 5-8 8-8 8s-8-3-8-8V7Z"/><path d="M12 8v5m0 3h.01"/></symbol>
    <symbol id="icon-save" viewBox="0 0 24 24"><path d="M3 3h15l3 3v15H3Z"/><path d="M7 3v6h10V3M7 21v-8h10v8"/></symbol>
    <symbol id="icon-bell" viewBox="0 0 24 24"><path d="M5 9a7 7 0 0 1 14 0v6l2 3H3l2-3V9Zm5 12h4"/></symbol>
</defs></svg>
<aside class="sidebar" id="sidebar">
    <a class="sidebar-brand" href="{{ route('home') }}" aria-label="AERIS home"><span class="sr-only">AERIS</span></a>
    <p class="nav-label">USER WORKSPACE</p>
    <nav aria-label="Workspace navigation">
        <button class="nav-item active" data-section="overview" aria-current="page">@include('partials.dashboard-icon', ['name' => 'dashboard']) Dashboard</button>
        <button class="nav-item" data-section="analysis" data-upload>@include('partials.dashboard-icon', ['name' => 'upload']) New Analysis</button>
        <button class="nav-item" data-section="history">@include('partials.dashboard-icon', ['name' => 'history']) Analysis History</button>
    </nav>
    <p class="nav-label system-label">SYSTEM</p>
    <nav aria-label="System navigation">
        <button class="nav-item subtle" data-section="settings">@include('partials.dashboard-icon', ['name' => 'settings']) Settings</button>
        <a class="nav-item subtle" href="{{ route('home') }}">@include('partials.dashboard-icon', ['name' => 'home']) AERIS home</a>
    </nav>
    <button class="nav-item sign-out" id="sign-out">@include('partials.dashboard-icon', ['name' => 'logout']) Sign Out</button>
</aside>
<button class="sidebar-scrim" id="sidebar-scrim" aria-label="Close navigation" hidden></button>
<main class="dashboard-shell">
    <header class="dashboard-header">
        <div class="header-intro"><button class="menu-toggle icon-button" id="menu-toggle" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false">@include('partials.dashboard-icon', ['name' => 'menu'])</button><div><p class="welcome" id="welcome">Welcome!</p><h1 id="page-title">User Dashboard</h1><p class="header-description">Monitor AERIS activity and system performance across campus.</p></div></div>
        <div class="profile"><button class="icon-button" id="notifications" aria-label="Processing notifications">@include('partials.dashboard-icon', ['name' => 'bell'])</button><span class="avatar" id="avatar">—</span><div><strong id="profile-name">Loading profile…</strong><small id="profile-role">User workspace</small></div></div>
        <div class="filters"><label class="filter-control"><span>Date</span><input id="date-filter" type="date" aria-label="Filter by upload date"></label><label class="filter-control"><span>Monitoring area</span><select id="area-filter" aria-label="Filter by monitoring area"><option value="">All monitoring areas</option></select></label><button class="text-button" id="clear-filters" hidden>Clear filters</button></div>
        <button class="export-button" id="export-summary" disabled>@include('partials.dashboard-icon', ['name' => 'download']) Export Summary</button>
    </header>
    <div class="workspace-content">
        <p class="workspace-message" id="workspace-message" role="status" aria-live="polite">Loading your dashboard…</p>
        <div id="dashboard-content" hidden>
        <section class="workspace-section" id="section-overview">
            <article class="overview-card"><div class="overview-copy"><p class="eyebrow">AERIS SYSTEM OVERVIEW</p><h2>A clearer view. A smarter campus.</h2><p id="overview-description">Welcome back. Turn recorded aerial footage into a focused picture of pedestrian and vehicle activity.</p><button class="review-button text-button" id="review-latest" disabled>Review latest analysis @include('partials.dashboard-icon', ['name' => 'arrow'])</button></div><div class="overview-art" id="footage-art"><video id="footage-preview" muted playsinline preload="metadata" aria-label="Selected recording preview" hidden></video><span class="sample-caption">RECORDED FOOTAGE</span><div class="footage-content"><button class="secondary-button" id="view-recording" disabled>View recording @include('partials.dashboard-icon', ['name' => 'arrow'])</button><p id="recording-caption">Select a record to view your footage</p><p id="footage-message" role="status"></p></div></div></article>
            <div class="stat-grid">
                <article class="stat-card"><p>Total analyses</p><strong id="stat-total">—</strong><small>Your records · queued included</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'analysis'])</span></article>
                <article class="stat-card"><p>Completed</p><strong id="stat-completed">—</strong><small id="completed-note">Your personal analyses</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'check'])</span></article>
                <article class="stat-card"><p>Processing</p><strong id="stat-processing">—</strong><small>Results pending</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'processing'])</span></article>
                <article class="stat-card"><p>Matching analyses</p><strong id="stat-recent">—</strong><small id="recent-note">Selected filters · all statuses</small><span class="stat-icon">@include('partials.dashboard-icon', ['name' => 'history'])</span></article>
            </div>
            <div class="analytics-grid">
                <article class="panel traffic-panel"><div class="panel-heading"><div><h2>Detections over sampled frames</h2><p id="traffic-caption">Detections per sampled frame, not clip-wide tracks</p></div></div><div class="chart-legend"><span class="chip" id="chart-range">No analysis selected</span><span class="chip" id="chart-samples">Sampled frames</span></div><div class="line-chart" id="line-chart"></div></article>
                <article class="panel density-panel"><div class="panel-heading"><div><h2>Overall density summary</h2><p id="density-caption">Latest completed record</p></div></div><div class="density-headline"><strong id="overall-density">—</strong><span class="chip" id="density-frame">Sample frame</span></div><p class="density-explanation" id="density-explanation">Select a completed record to see its density.</p><div class="distribution-bar" id="distribution-bar"></div><div class="density-legend" id="distribution-legend"></div><p class="grid-note">Density uses configured detection thresholds per cell; counts are not people per m².</p></article>
                <article class="panel recent-panel"><div class="panel-heading"><div><h2>Recent Analysis</h2><p id="recent-caption">Your recorded uploads · unique tracks per clip</p></div><button class="text-button accent" data-section="history">View Analysis History @include('partials.dashboard-icon', ['name' => 'arrow'])</button></div><div class="table-scroll"><table><thead><tr><th>Analysis ID</th><th>Uploaded</th><th>Sampled frames</th><th>Pedestrians</th><th>Vehicles</th><th>Status</th><th><span class="sr-only">Review</span></th></tr></thead><tbody id="recent-rows"></tbody></table></div><p class="grid-note" id="recent-footer"></p></article>
                <article class="panel spatial-panel"><div class="panel-heading"><div><h2>Spatial density grid</h2><p id="spatial-caption">Selected record · sampled frame</p></div></div><div class="spatial-content"><div class="grid-preview"><div class="grid-column-labels" aria-hidden="true"><span></span>@foreach(range('A', 'H') as $column)<span>{{ $column }}</span>@endforeach</div><div class="density-grid" id="density-grid" aria-label="Detections across 64 cells"></div></div><div class="grid-summary"><strong id="grid-total">—</strong><p>detections in this frame</p><p id="grid-occupied">64 cells</p></div></div><p class="grid-note">Low · Medium · High: configured detections per cell</p><p class="clip-counts" id="clip-counts">Clip-wide tracks: not available</p></article>
            </div>
        </section>
        @include('partials.user-history')
        @include('partials.user-analysis')
        <section class="workspace-section" id="section-settings" hidden>@include('partials.user-settings')</section>
        </div>
    </div>
</main>
<dialog id="recording-dialog" aria-labelledby="recording-title"><div class="dialog-heading"><h2 id="recording-title">Your recording</h2><button class="icon-button" data-close="recording-dialog" aria-label="Close recording">@include('partials.dashboard-icon', ['name' => 'close'])</button></div><p class="muted" id="recording-message" role="status"></p><video id="recording-player" controls playsinline preload="metadata" hidden></video></dialog>

</body>
</html>
