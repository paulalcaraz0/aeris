(() => {
    const $ = id => document.getElementById(id);
    const tokenKey = 'traffic_api_token';
    const token = () => sessionStorage.getItem(tokenKey) || localStorage.getItem(tokenKey);
    const clearToken = () => { sessionStorage.removeItem(tokenKey); localStorage.removeItem(tokenKey); };
    const state = { user: null, summary: null, areas: [], selected: null, records: [], section: 'overview', page: 1, lastPage: 1, usersPage: 1, usersLastPage: 1, jobs: new Set() };
    let recordingUrl = null;
    let recordingVersion = 0;
    let searchTimer;
    let dashboardVersion = 0;
    let selectionVersion = 0;
    let listVersion = 0;
    const jobProgress = new Map();
    let selectedAreaId = null;
    let areaCreating = false;
    let areaFormReady = false;
    let removingAreaId = null;
    let areasVersion = 0;
    let defaultDateRange = 'all';
    const number = value => Number(value || 0).toLocaleString();
    const percent = (part, whole) => whole ? `${(part / whole * 100).toFixed(1)}%` : '0%';
    const dateCaption = () => $('date-filter').value || (defaultDateRange === 'today' ? 'Today' : defaultDateRange === 'all' ? 'All dates' : `Last ${defaultDateRange} days`);
    const esc = value => String(value ?? '—').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
    const date = value => value ? new Date(value).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—';
    const label = value => ({ uploaded: 'Uploaded', processing: 'Processing', completed: 'Completed', failed: 'Failed' }[value] || 'Unknown');
    const status = value => `<span class="status ${['uploaded', 'processing', 'completed', 'failed'].includes(value) ? value : ''}">${label(value)}</span>`;
    function notify(text, error = false) { $('workspace-message').textContent = text; $('workspace-message').classList.toggle('error', error); }
    function query(page) {
        const parameters = new URLSearchParams();
        if ($('date-filter').value) parameters.set('date', $('date-filter').value);
        else if (defaultDateRange !== 'all') {
            const end = new Date(), start = new Date();
            start.setDate(start.getDate() - (defaultDateRange === 'today' ? 0 : Number(defaultDateRange) - 1));
            const day = date => `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
            parameters.set('date_from', day(start)); parameters.set('date_to', day(end));
        }
        if ($('area-filter').value) parameters.set('area_id', $('area-filter').value);
        if (page) parameters.set('page', page);
        return parameters.size ? `?${parameters}` : '';
    }
    async function request(path, options = {}) {
        const response = await fetch(`/api${path}`, { ...options, headers: { Accept: 'application/json', Authorization: `Bearer ${token()}`, ...options.headers } });
        const data = await response.json().catch(() => ({}));
        if (response.status === 401) { clearToken(); window.location.replace(document.body.dataset.login); throw new Error('Your session has expired. Please sign in.'); }
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Unable to load data. Please try again.');
        return data;
    }
    function setSidebar(open) {
        $('sidebar').classList.toggle('open', open);
        $('sidebar-scrim').hidden = !open;
        $('menu-toggle').setAttribute('aria-expanded', String(open));
    }
    function title() {
        if (state.section !== 'overview') return { analyses: 'Analysis Monitoring', areas: 'Monitoring Areas', users: 'User management', thresholds: 'Density Thresholds', settings: 'Settings' }[state.section];
        return 'Admin Dashboard';
    }
    async function switchSection(section) {
        state.section = section;
        document.querySelectorAll('.workspace-section').forEach(element => { element.hidden = element.id !== `section-${section}`; });
        document.querySelectorAll('.sidebar [data-section]').forEach(button => {
            const active = button.dataset.section === section;
            button.classList.toggle('active', active);
            if (active) button.setAttribute('aria-current', 'page'); else button.removeAttribute('aria-current');
        });
        $('page-title').textContent = title();
        $('header-description').textContent = section === 'analyses' ? 'Track current and recent video processing inputs.' : 'Monitor AERIS activity across campus.';
        $('filters').hidden = !['overview', 'analyses', 'areas', 'settings'].includes(section);
        if (section === 'settings') $('header-description').textContent = 'Customize AERIS System and Account Profile';
        if (section === 'areas') $('header-description').textContent = 'Configure campus locations available for aerial analysis.';
        setSidebar(false);
        try {
            if (section === 'analyses') await loadAnalyses(1);
            if (section === 'areas') await loadAreas();
            if (section === 'users') {
                $('users-workspace').hidden = false;
                $('header-description').textContent = 'Manage access and roles for the AERIS platform.';
                if (state.user?.role === 'admin') await loadUsers(1);
            }
            if (section === 'thresholds') await loadThresholds();
        } catch (error) { notify(error.message, true); }
    }
    function fillAreas() {
        const selected = $('area-filter').value;
        $('area-filter').innerHTML = '<option value="">All monitoring areas</option>' + state.areas.map(area => `<option value="${area.id}">${esc(area.name)}${area.is_active ? '' : ' (inactive)'}</option>`).join('');
        $('area-filter').value = selected;
        $('upload-area').innerHTML = '<option value="">Unassigned area</option>' + state.areas.filter(area => area.is_active).map(area => `<option value="${area.id}">${esc(area.name)}</option>`).join('');
        const previous = selectedAreaId;
        if (!areaCreating && !state.areas.some(area => area.id === selectedAreaId)) selectedAreaId = Number(selected) || state.areas[0]?.id || null;
        if (!areaCreating && (previous !== selectedAreaId || !areaFormReady)) fillAreaEditor();
        renderAreas();
    }
    async function loadAreas() {
        const version = ++areasVersion;
        const areas = await request(`/dashboard/monitoring-areas${query()}`);
        if (version !== areasVersion) return;
        state.areas = areas;
        fillAreas();
    }
    function selectArea(id) {
        selectedAreaId = id; areaCreating = false;
        fillAreaEditor(); renderAreas();
    }
    function fillAreaEditor() {
        const area = state.areas.find(area => area.id === selectedAreaId);
        $('area-editor-title').textContent = areaCreating ? 'New monitoring area' : area ? `Selected area · AREA-${String(area.id).padStart(2, '0')}` : 'Selected area';
        $('area-editor-caption').textContent = areaCreating ? 'Create a campus location for recorded uploads' : area?.name || 'Select a configured area';
        $('area-name').value = area?.name || '';
        $('area-status').value = area ? String(Number(area.is_active)) : '1';
        $('area-description').value = area?.description || '';
        const canEdit = state.user?.role === 'admin' && (area || areaCreating);
        ['area-name', 'area-status', 'area-description', 'area-save', 'area-reset'].forEach(id => { $(id).disabled = !canEdit; });
        $('area-save').textContent = areaCreating ? 'Create area' : 'Save area';
        $('area-editor-message').textContent = '';
        $('area-permission-note').textContent = 'Pausing preserves previous analyses. Remove is available from each area card.';
        areaFormReady = true;
    }
    function renderAreas() {
        const selected = state.areas.find(area => area.id === selectedAreaId);
        $('areas-total').textContent = number(state.areas.length);
        $('areas-active').textContent = number(state.areas.filter(area => area.is_active).length);
        $('areas-paused').textContent = number(state.areas.filter(area => !area.is_active).length);
        $('areas-selected-count').textContent = number(selected?.video_uploads_count);
        $('areas-selected-note').textContent = selected ? `${selected.name} · ${dateCaption()}` : 'Select a configured area';
        $('area-editor-counts').textContent = selected ? `${number(selected.video_uploads_count)} analyses · ${number(selected.completed_count)} completed · ${number(selected.processing_count)} processing · ${number(selected.failed_count)} failed` : 'No area selected';
        const slots = [[15,76],[35,28],[59,65],[78,25],[15,20],[80,87]];
        $('area-map-markers').innerHTML = state.areas.map((area, index) => { const point = slots[index] || [12 + ((index-6)%6)*15, 44 + Math.floor((index-6)/6)*9 % 30]; return `<button class="area-marker ${area.is_active ? '' : 'paused'} ${area.id === selectedAreaId ? 'selected' : ''}" style="left:${point[0]}%;top:${point[1]}%" data-select-area="${area.id}" aria-label="Select ${esc(area.name)}" aria-pressed="${area.id === selectedAreaId}" title="${esc(area.name)}">${String(area.id).padStart(2,'0')}</button>`; }).join('');
        $('area-map-selected').textContent = selected ? `${String(selected.id).padStart(2,'0')} selected` : 'No area selected';
        const search = $('area-search').value.trim().toLowerCase(), filter = $('area-directory-status').value;
        const visible = state.areas.filter(area => area.name.toLowerCase().includes(search) && (!filter || area.is_active === (filter === 'active')));
        $('area-directory-caption').textContent = `${visible.length} of ${state.areas.length} areas · Active = upload grouping enabled, not a live camera feed`;
        $('area-cards').innerHTML = visible.length ? visible.map(area => `<article class="resource-card ${area.id === selectedAreaId ? 'selected' : ''}"><div class="area-card-top"><span class="area-number">${String(area.id).padStart(2,'0')}</span><span class="area-pill ${area.is_active ? '' : 'paused'}">● ${area.is_active ? 'Active' : 'Paused'}</span></div><h3>${esc(area.name)}</h3><p class="area-card-description">AREA-${String(area.id).padStart(2,'0')} · ${esc(area.description || 'No description provided.')}</p><p>${number(area.video_uploads_count)} uploads · ${dateCaption()}</p><div class="area-card-actions"><button class="text-button" data-select-area="${area.id}">${area.id === selectedAreaId ? 'Selected' : 'View details →'}</button>${state.user?.role === 'admin' ? `<button class="text-button" data-edit-area="${area.id}">Edit</button><button class="text-button accent" data-remove-area="${area.id}">Remove</button>` : ''}</div><button class="text-button accent" data-filter-area="${area.id}" style="margin-top:14px">View analyses →</button></article>`).join('') : '<p class="empty-copy">No configured areas match these filters.</p>';
    }
    function recentRows(rows) {
        $('recent-rows').innerHTML = rows.length ? rows.map(row => `<tr data-analysis="${row.id}" class="${state.selected?.upload.id === row.id ? 'selected' : ''}"><td>${esc(row.reference)}</td><td>${esc(date(row.submitted_at))}</td><td>${row.sampled_frames == null ? '—' : number(row.sampled_frames)}</td><td>${row.unique_pedestrians == null ? '—' : number(row.unique_pedestrians)}</td><td>${row.unique_vehicles == null ? '—' : number(row.unique_vehicles)}</td><td>${status(row.status)}</td><td><button class="text-button" data-review="${row.id}" aria-label="Review ${esc(row.reference)}">›</button></td></tr>`).join('') : '<tr><td colspan="7"><p class="empty-copy">No analyses match these filters. Upload your first video to get started.</p></td></tr>';
        $('recent-footer').textContent = `Showing ${rows.length} of ${number(state.summary.total_uploads)} analyses${state.selected ? ` · ${state.selected.upload.reference} selected` : ''}`;
    }
    function renderSummary() {
        const summary = state.summary;
        $('stat-users').textContent = number(summary.total_users);
        $('stat-analyses').textContent = number(summary.total_uploads);
        $('stat-processing').textContent = number(summary.processing_analyses);
        $('stat-completed').textContent = number(summary.completed_analyses);
        $('stat-scope').textContent = 'Workspace · selected date & area';
        $('completion-rate').textContent = `${percent(summary.completed_analyses, summary.total_uploads)} of selected analyses`;
        $('processing-note').textContent = summary.pending_analyses ? `${number(summary.pending_analyses)} uploads waiting for analysis` : `${number(summary.failed_analyses)} failed · recorded uploads`;
        $('nav-analysis-count').textContent = number(summary.total_uploads_unfiltered);
        $('view-all-count').textContent = number(summary.total_uploads);
        $('recent-caption').textContent = $('area-filter').selectedOptions[0]?.textContent || 'Recorded uploads';
        $('clear-filters').hidden = !$('date-filter').value && !$('area-filter').value && defaultDateRange === 'all';
        $('default-range-label').hidden = !!$('date-filter').value || defaultDateRange === 'all';
        $('default-range-label').textContent = dateCaption();
        $('export-summary').disabled = false;
        renderSettings();
        recentRows(summary.recent_analyses);
        renderMonitoringSummary();
    }
    async function loadDashboard() {
        const version = ++dashboardVersion;
        ++selectionVersion;
        const summary = await request(`/dashboard/summary${query()}`);
        if (version !== dashboardVersion) return;
        state.summary = summary;
        const next = summary.recent_analyses.find(row => row.id === state.selected?.upload.id) || summary.recent_analyses.find(row => row.status === 'completed') || summary.recent_analyses[0];
        state.selected = null;
        renderSummary();
        $('dashboard-content').hidden = false;
        notify('');
        if (next) await selectAnalysis(next.id); else renderAnalysis(null);
        if (state.section === 'analyses') await loadAnalyses(state.page);
        if (state.section === 'areas') {
            const filterId = Number($('area-filter').value);
            if (filterId && filterId !== selectedAreaId) { selectedAreaId = filterId; areaFormReady = false; areaCreating = false; }
            await loadAreas();
        }
        resumeProcessing();
    }
    async function selectAnalysis(id) {
        const version = ++selectionVersion;
        const detail = await request(`/dashboard/analyses/${id}`);
        if (version !== selectionVersion) return;
        state.selected = detail;
        renderAnalysis(detail);
        recentRows(state.summary.recent_analyses);
        renderMonitoringSelection(detail);
        highlightRecords();
    }
    function renderLineChart(result) {
        const values = result?.series || [];
        if (!values.length) { $('line-chart').innerHTML = '<p class="empty-copy">Upload and analyze a video to see its traffic pattern.</p>'; return; }
        const width = Math.max(240, $('line-chart').clientWidth), height = 180;
        const left = 40, right = width - 24, top = 12, bottom = height - 30;
        const max = Math.max(1, Math.ceil(Math.max(...values.map(point => Number(point.detections))) / 5) * 5);
        const x = index => values.length === 1 ? (left + right) / 2 : left + index / (values.length - 1) * (right - left);
        const y = value => bottom - value / max * (bottom - top);
        const line = values.map((point, index) => `${index ? 'L' : 'M'}${x(index).toFixed(2)},${y(point.detections).toFixed(2)}`).join(' ');
        const grids = Array.from({ length: 5 }, (_, index) => { const value = max * index / 4; return `<line x1="${left}" x2="${right}" y1="${y(value)}" y2="${y(value)}" stroke="#ffffff12"/><text x="${left - 12}" y="${y(value) + 4}" text-anchor="end">${Number(value.toFixed(1))}</text>`; }).join('');
        const labels = [...new Set(Array.from({ length: Math.min(6, values.length) }, (_, index) => Math.round(index * (values.length - 1) / Math.max(1, Math.min(6, values.length) - 1))))].map(index => `<text x="${x(index)}" y="${height - 8}" text-anchor="middle">#${values[index].frame}</text>`).join('');
        const dots = values.map((point, index) => `<circle cx="${x(index)}" cy="${y(point.detections)}" r="3" fill="#ff0808" stroke="#151515"><title>Frame ${point.frame}: ${point.detections} detections per sampled frame</title></circle>`).join('');
        $('line-chart').innerHTML = `<svg viewBox="0 0 ${width} ${height}" role="img" aria-label="Traffic detections per sampled video frame"><defs><linearGradient id="traffic-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff0909" stop-opacity=".22"/><stop offset="1" stop-color="#ff0909" stop-opacity="0"/></linearGradient></defs>${grids}<path d="${line} L${x(values.length - 1)},${bottom} L${x(0)},${bottom} Z" fill="url(#traffic-fill)"/><path d="${line}" fill="none" stroke="#ff0909" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>${dots}${labels}</svg>`;
    }
    function renderAnalysis(detail) {
        const result = detail?.analysis;
        const tracked = result?.unique_pedestrians != null && result?.unique_vehicles != null;
        const pedestrians = Number(result?.unique_pedestrians || 0), vehicles = Number(result?.unique_vehicles || 0), total = pedestrians + vehicles;
        const demo = result?.model_name?.toLowerCase().includes('demo');
        const caption = detail ? `${detail.upload.reference} · ${detail.upload.area}${demo ? ' · Demo analysis' : ''}` : 'Select a completed analysis';
        document.querySelectorAll('.selected-caption').forEach(element => { element.textContent = caption; });
        $('count-total').textContent = tracked ? number(total) : '—';
        $('pedestrian-total').textContent = tracked ? `${number(pedestrians)} / ${percent(pedestrians, total)}` : '—';
        $('vehicle-total').textContent = tracked ? `${number(vehicles)} / ${percent(vehicles, total)}` : '—';
        $('tracking-note').textContent = tracked ? `${result.tracking_method} · Each confirmed track ID counted once per clip. Counts are estimates.` : result ? 'Reprocess this analysis to calculate unique pedestrian and vehicle counts.' : 'Select a completed tracked analysis to see unique counts.';
        $('count-donut').style.background = total ? `conic-gradient(#ff0909 0 ${pedestrians / total * 100}%, #eee ${pedestrians / total * 100}% 100%)` : '#3d3d43';
        $('count-donut').setAttribute('aria-label', tracked ? `${pedestrians} unique pedestrian tracks and ${vehicles} unique vehicle tracks` : 'Unique counts are not available yet');
        const cells = result?.grid_cells || [];
        const classifications = { Low: 0, Medium: 0, High: 0 };
        cells.forEach(cell => { if (Object.hasOwn(classifications, cell.density_classification)) classifications[cell.density_classification]++; });
        $('distribution-bar').innerHTML = Object.entries(classifications).map(([key, count]) => `<span class="${key.toLowerCase() === 'high' ? 'red' : key.toLowerCase()}" style="width:${cells.length ? count / cells.length * 100 : 0}%" title="${key}: ${count} cells"></span>`).join('');
        $('distribution-legend').innerHTML = Object.entries(classifications).map(([key, count]) => `<span><i class="legend-dot ${key === 'High' ? 'red' : key.toLowerCase()}"></i>${key} ${percent(count, cells.length)}</span>`).join('');
        $('distribution-caption').textContent = `${cells.length} stored cells · clip totals`;
        let grid = '';
        for (let row = 0; row < 8; row++) {
            grid += `<span class="row-label" aria-hidden="true">${row + 1}</span>`;
            for (let column = 0; column < 8; column++) {
                const cell = cells.find(item => item.row === row && item.column === column);
                const classification = cell && ['Low', 'Medium', 'High'].includes(cell.density_classification) ? cell.density_classification : 'Low';
                const count = cell?.detection_count || 0;
                const description = result ? `${String.fromCharCode(65 + column)}${row + 1}: ${count} detections, ${classification} density` : 'No analysis selected';
                grid += `<span class="density-cell ${classification}" title="${esc(description)}" aria-label="${esc(description)}">${result ? count : '—'}</span>`;
            }
        }
        $('density-grid').innerHTML = grid;
        $('grid-total').textContent = result ? number(result.total_detections) : '—';
        $('grid-breakdown').textContent = result ? `${classifications.Low} low · ${classifications.Medium} medium · ${classifications.High} high cells` : detail ? `This upload is ${label(detail.upload.status).toLowerCase()}.` : 'No analysis selected';
        renderLineChart(result);
        if (!detail) renderMonitoringSelection(null);
    }
    async function loadAnalyses(page) {
        const version = ++listVersion;
        const parameters = new URLSearchParams(query(page));
        if ($('record-search').value.trim()) parameters.set('search', $('record-search').value.trim());
        if ($('record-status').value) parameters.set('status', $('record-status').value);
        const data = await request(`/dashboard/analyses?${parameters}`);
        if (version !== listVersion) return;
        state.page = data.current_page; state.lastPage = data.last_page;
        state.records = data.data;
        $('analysis-rows').innerHTML = data.data.length ? data.data.map(row => `<tr data-analysis="${row.id}"><td>${esc(row.reference)}<small title="${esc(row.filename)}">${esc(row.filename)}</small></td><td>${esc(date(row.submitted_at))}</td><td>${row.sampled_frames == null ? '—' : number(row.sampled_frames)}</td><td>${status(state.jobs.has(row.id) ? 'processing' : row.status)}</td><td><button class="text-button accent" data-review="${row.id}" aria-label="Select ${esc(row.reference)}">›</button></td></tr>`).join('') : '<tr><td colspan="5"><p class="empty-copy">No recorded uploads match these filters.</p></td></tr>';
        $('pagination-label').textContent = `Showing ${data.from || 0}–${data.to || 0} of ${number(data.total)} analyses · Page ${data.current_page} of ${data.last_page}`;
        $('previous-page').disabled = state.page <= 1;
        $('next-page').disabled = state.page >= state.lastPage;
        if (data.data.length && !data.data.some(row => row.id === state.selected?.upload.id)) await selectAnalysis(data.data.find(row => row.status === 'completed')?.id || data.data[0].id);
        else if (!data.data.length) { ++selectionVersion; state.selected = null; renderAnalysis(null); }
        highlightRecords();
    }
    function highlightRecords() {
        document.querySelectorAll('#analysis-rows tr[data-analysis]').forEach(row => row.classList.toggle('selected', Number(row.dataset.analysis) === state.selected?.upload.id));
    }
    function renderMonitoringSummary() {
        const summary = state.summary;
        [['monitor-total', summary.total_uploads], ['monitor-processing', summary.processing_analyses], ['monitor-completed', summary.completed_analyses], ['monitor-failed', summary.failed_analyses]].forEach(([id, value]) => { $(id).textContent = number(value); });
        $('monitor-rate').textContent = `${percent(summary.completed_analyses, summary.total_uploads)} of selected analyses`;
        const queue = summary.processing_queue || [];
        $('queue-caption').textContent = `${number(queue.length)} recorded clips in progress · Results become available after processing`;
        $('processing-queue').innerHTML = queue.length ? queue.map(row => { const progress = jobProgress.get(row.id); const value = Number.isFinite(progress?.percent) ? Math.max(0, Math.min(100, progress.percent)) : null; return `<div class="queue-job"><div><strong>${esc(row.reference)}</strong><span>${esc(progress?.stage || 'Starting analysis')}${value == null ? ' · In progress' : ` · ${value}%`}</span></div><progress ${value == null ? '' : `value="${value}" max="100"`} aria-label="${esc(row.reference)} processing"></progress><small>${esc(row.filename)} · ${esc(row.area)}${progress?.total_frames ? ` · ${number(progress.frames_processed)} / ${number(progress.total_frames)} frames` : ''}</small></div>`; }).join('') : '<p class="empty-copy">No videos are currently processing.</p>';
        $('records-caption').textContent = `${dateCaption()} · ${$('area-filter').selectedOptions[0]?.textContent || 'All areas'} · Recorded footage only`;
    }
    function renderMonitoringSelection(detail) {
        const upload = detail?.upload, result = detail?.analysis;
        $('monitor-selected-title').textContent = upload ? `Selected analysis · ${upload.reference}` : 'Selected analysis';
        const progress = upload ? jobProgress.get(upload.id) : null;
        $('monitor-selected-caption').textContent = upload ? `${label(upload.status)}${upload.status === 'processing' && progress ? ` · ${progress.stage}${Number.isFinite(progress.percent) ? ` · ${progress.percent}%` : ''}` : ''}${result?.model_name?.toLowerCase().includes('demo') ? ' · Demo analysis' : ''}` : 'Select a recorded upload';
        $('selected-record-meta').innerHTML = upload ? `<strong>${esc(upload.filename)}</strong><p>${esc(upload.area)}</p><p>Uploaded ${esc(date(upload.submitted_at))}${upload.file_size ? ` · ${(upload.file_size / 1048576).toFixed(1)} MB` : ''}</p>${result ? `<p>${number(result.total_frames_processed)} sampled frames · ${esc(result.model_name || 'Model not recorded')}</p>` : '<p>No results available yet.</p>'}${upload.error_message ? `<p class="accent">${esc(upload.error_message)}</p>` : ''}` : '<p class="muted">No analysis selected.</p>';
        [['monitor-pedestrians', result?.unique_pedestrians], ['monitor-vehicles', result?.unique_vehicles], ['monitor-detections', result?.total_detections]].forEach(([id, value]) => { $(id).textContent = value == null ? '—' : number(value); });
        $('monitor-tracking-note').textContent = result?.tracking_method ? `${result.tracking_method} · Unique counts estimate confirmed tracks across the whole clip. Detections are repeated sampled observations.` : result ? 'Reprocess this analysis to calculate unique counts. Density uses the existing sampled detections.' : 'Unique counts become available after tracking completes.';
        if (result && upload?.status === 'processing') $('monitor-tracking-note').textContent = 'Previous results are shown while reprocessing. New counts and density will appear when analysis finishes.';
        const cells = result?.grid_cells || [], classes = { Low: 0, Medium: 0, High: 0 };
        cells.forEach(cell => { if (Object.hasOwn(classes, cell.density_classification)) classes[cell.density_classification]++; });
        $('monitor-cell-count').textContent = `${cells.length} stored cells`;
        $('monitor-distribution-bar').innerHTML = Object.entries(classes).map(([key, count]) => `<span class="${key === 'High' ? 'red' : key.toLowerCase()}" style="width:${cells.length ? count / cells.length * 100 : 0}%"></span>`).join('');
        $('monitor-distribution-legend').innerHTML = Object.entries(classes).map(([key, count]) => `<div><span><i class="legend-dot ${key === 'High' ? 'red' : key.toLowerCase()}"></i>${key}</span><span>${number(count)} cells</span><strong>${percent(count, cells.length)}</strong></div>`).join('');
        $('monitor-density-grid').innerHTML = $('density-grid').innerHTML;
        $('monitor-grid-total').textContent = result ? number(result.total_detections) : '—';
        $('monitor-grid-breakdown').textContent = result ? `${classes.Low} low · ${classes.Medium} medium · ${classes.High} high cells` : 'No stored grid available';
        $('monitor-grid-caption').textContent = upload ? `${upload.reference} · Stored 8 × 8 grid · clip totals` : 'Stored 8 × 8 grid · totals across sampled frames';
        ['preview-recording', 'view-recording'].forEach(id => { $(id).disabled = !upload; });
        $('export-analysis').disabled = !result;
        $('reprocess-analysis').disabled = !upload || upload.status === 'processing' || state.jobs.has(upload.id);
        $('reprocess-analysis').textContent = upload?.status === 'processing' || (upload && state.jobs.has(upload.id)) ? 'Processing…' : result ? 'Reprocess analysis' : upload?.status === 'failed' ? 'Retry analysis' : 'Run analysis';
        $('remove-analysis').disabled = !upload || upload.status === 'processing' || state.jobs.has(upload.id);
    }
    function downloadCsv(rows, filename) {
        const csv = rows.map(row => row.map(value => { let text = String(value ?? ''); if (/^[=+\-@\t\r]/.test(text)) text = `'${text}`; return `"${text.replace(/"/g, '""')}"`; }).join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a'); link.href = url; link.download = filename; link.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    function exportAnalysis() {
        const { upload, analysis } = state.selected || {};
        if (!analysis) return;
        downloadCsv([['Analysis', upload.reference], ['File', upload.filename], ['Area', upload.area], ['Uploaded', upload.submitted_at], ['Model', analysis.model_name], ['Tracking method', analysis.tracking_method || 'Not tracked; reprocess'], ['Unique pedestrian tracks', analysis.unique_pedestrians], ['Unique vehicle tracks', analysis.unique_vehicles], ['Frames tracked', analysis.total_frames_tracked], ['Pedestrian detections', analysis.pedestrians], ['Vehicle detections', analysis.vehicles], ['Total detections', analysis.total_detections], ['Sampled frames', analysis.total_frames_processed], ['Overall density', analysis.overall_density], [], ['Grid row', 'Grid column', 'Detections', 'Classification'], ...analysis.grid_cells.map(cell => [cell.row + 1, String.fromCharCode(65 + cell.column), cell.detection_count, cell.density_classification]), [], ['Frame', 'Mean detections per sampled frame', 'Bin total detections'], ...analysis.series.map(point => [point.frame, point.detections, point.total])], `${upload.reference}-analysis.csv`);
    }
    async function viewRecording() {
        const upload = state.selected?.upload;
        if (!upload) return;
        const version = ++recordingVersion;
        $('recording-title').textContent = `${upload.reference} · ${upload.filename}`;
        $('recording-message').textContent = 'Loading the stored recording…';
        $('recording-player').hidden = true;
        $('recording-dialog').showModal();
        try {
            const response = await fetch(`/api/videos/${upload.id}/recording`, { headers: { Authorization: `Bearer ${token()}` } });
            if (response.status === 401) { clearToken(); window.location.replace(document.body.dataset.login); return; }
            if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || 'Recording is unavailable.');
            const blob = await response.blob();
            if (version !== recordingVersion || !$('recording-dialog').open) return;
            if (recordingUrl) URL.revokeObjectURL(recordingUrl);
            recordingUrl = URL.createObjectURL(blob);
            $('recording-player').src = recordingUrl; $('recording-player').hidden = false;
            $('recording-message').textContent = '';
        } catch (error) { if (version === recordingVersion) $('recording-message').textContent = error.message; }
    }
    async function loadUsers(page) {
        if (state.user.role !== 'admin') return;
        window.AerisUsers.configure(request, state.user, downloadCsv);
        await window.AerisUsers.load(page);
    }
    async function loadThresholds() {
        const rows = await request('/dashboard/density-thresholds');
        $('threshold-rows').innerHTML = rows.length ? rows.map(row => `<tr><td>${esc(row.monitoring_area?.name || 'Global default')}</td><td>${esc(row.classification)}</td><td>${number(row.minimum_count)}</td><td>${row.maximum_count == null ? 'No upper limit' : number(row.maximum_count)}</td><td>${row.is_active ? 'Active' : 'Inactive'}</td></tr>`).join('') : '<tr><td colspan="5"><p class="empty-copy">Default classification: Low 0–4, Medium 5–9, High 10 or more detections per cell.</p></td></tr>';
    }
    function renderSettings() {
        $('header-description').textContent = `Monitor AERIS activity across campus.${state.summary.processor_mode === 'demo' ? ' · Demo analysis mode' : ''}`;
        if (state.section === 'analyses') $('header-description').textContent = 'Track current and recent video processing inputs.';
        if (state.section === 'areas') $('header-description').textContent = 'Configure campus locations available for aerial analysis.';
        if (state.section === 'users') $('header-description').textContent = 'Manage access and roles for the AERIS platform.';
        if (state.section === 'settings') $('header-description').textContent = 'Customize AERIS System and Account Profile';
    }
    async function showDetail(id) {
        const detail = await request(`/dashboard/analyses/${id}`);
        $('analysis-title').textContent = `${detail.upload.reference} · Analysis details`;
        const result = detail.analysis;
        $('analysis-details').innerHTML = `<p class="muted">${esc(detail.upload.filename)}</p><dl class="settings-list"><dt>Monitoring area</dt><dd>${esc(detail.upload.area)}</dd><dt>Status</dt><dd>${label(detail.upload.status)}</dd><dt>Uploaded</dt><dd>${esc(date(detail.upload.submitted_at))}</dd>${result ? `<dt>Detections</dt><dd>${number(result.total_detections)}</dd><dt>Sampled frames</dt><dd>${number(result.total_frames_processed)}</dd><dt>Overall density</dt><dd>${esc(result.overall_density)}</dd><dt>Average confidence</dt><dd>${result.average_confidence == null ? '—' : percent(result.average_confidence, 1)}</dd><dt>Model</dt><dd>${esc(result.model_name || 'Not recorded')}</dd>` : ''}</dl>${result ? `<button class="primary-button" data-open-overview="${id}">View charts and density grid</button>` : ['uploaded', 'failed'].includes(detail.upload.status) ? `<button class="primary-button" data-run="${id}">Run analysis</button>` : '<p class="muted">This video is being processed. Refresh the dashboard to check its status.</p>'}`;
        $('analysis-dialog').showModal();
    }
    async function runAnalysis(id, button) {
        if (state.jobs.has(id)) return;
        state.jobs.add(id);
        markProcessing(id);
        if (button) { button.disabled = true; button.textContent = 'Processing…'; }
        notify(`Analyzing AER-${String(id).padStart(3, '0')}…${state.summary.processor_mode === 'demo' ? ' Demo mode produces simulated detections.' : ''}`);
        try {
            const started = await request(`/videos/${id}/analyze`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
            if (started.status === 'processing') await watchJob(id);
            state.jobs.delete(id);
            jobProgress.delete(id);
            await loadDashboard();
            if (!['overview', 'analyses'].includes(state.section)) await switchSection('analyses');
            await selectAnalysis(id);
            notify('Analysis completed. Charts and density grid now show the stored results.');
        } catch (error) {
            state.jobs.delete(id);
            jobProgress.delete(id);
            try { await loadDashboard(); } catch (_) { /* Keep the original failure visible. */ }
            notify(error.message, true);
        } finally { if (button?.isConnected) { button.disabled = false; button.textContent = 'Run analysis'; } renderMonitoringSelection(state.selected); }
    }
    function markProcessing(id) {
        const row = state.records.find(row => row.id === id) || state.summary.recent_analyses.find(row => row.id === id) || (state.selected?.upload.id === id ? state.selected.upload : null);
        if (!row) return;
        const old = row.status;
        if (old !== 'processing') {
            const key = {completed:'completed_analyses', uploaded:'pending_analyses', failed:'failed_analyses'}[old];
            if (key) state.summary[key] = Math.max(0, state.summary[key] - 1);
            state.summary.processing_analyses++;
        }
        row.status = 'processing';
        if (!state.summary.processing_queue.some(item => item.id === id)) state.summary.processing_queue.push({...row});
        state.records.filter(item => item.id === id).forEach(item => { item.status = 'processing'; });
        state.summary.recent_analyses.filter(item => item.id === id).forEach(item => { item.status = 'processing'; });
        document.querySelectorAll(`#analysis-rows tr[data-analysis="${id}"] .status`).forEach(element => { element.className = 'status processing'; element.textContent = 'Processing'; });
        jobProgress.set(id, {stage:'Starting analysis',percent:null});
        if (state.selected?.upload.id === id) state.selected.upload.status = 'processing';
        renderSummary(); renderMonitoringSelection(state.selected);
    }
    async function watchJob(id) {
        while (true) {
            const progress = await request(`/videos/${id}/progress`);
            jobProgress.set(id, progress);
            renderMonitoringSummary();
            if (state.selected?.upload.id === id) renderMonitoringSelection(state.selected);
            if (progress.status === 'completed') return;
            if (progress.status === 'failed') throw new Error(progress.message || 'Analysis failed. Please retry.');
            await new Promise(resolve => setTimeout(resolve, 2000));
        }
    }
    function resumeProcessing() {
        for (const row of state.summary.processing_queue || []) {
            if (state.jobs.has(row.id)) continue;
            state.jobs.add(row.id);
            (async () => {
                let message = `${row.reference} completed.`, failed = false;
                try { await watchJob(row.id); }
                catch (error) { message = error.message; failed = true; }
                finally {
                    state.jobs.delete(row.id); jobProgress.delete(row.id);
                    try { await loadDashboard(); } catch (error) { message = error.message; failed = true; }
                    notify(message, failed);
                }
            })();
        }
    }
    function exportSummary() {
        if (state.section === 'settings') { window.AerisSettings.export(); return; }
        if (state.section === 'users') { if (state.user?.role === 'admin') window.AerisUsers.export(); return; }
        const summary = state.summary;
        if (!summary) return;
        if (state.section === 'areas') {
            downloadCsv([['AERIS monitoring areas'], ['Scope', summary.scope], ['Upload date filter', dateCaption()], ['Configured areas', state.areas.length], ['Active areas', state.areas.filter(area => area.is_active).length], ['Paused areas', state.areas.filter(area => !area.is_active).length], ['Selected area', state.areas.find(area => area.id === selectedAreaId)?.name || 'None'], [], ['Area ID', 'Name', 'Status', 'Description', 'Uploads', 'Completed', 'Processing', 'Failed'], ...state.areas.map(area => [area.id, area.name, area.is_active ? 'Active' : 'Paused', area.description, area.video_uploads_count, area.completed_count, area.processing_count, area.failed_count])], 'aeris-monitoring-areas.csv');
            return;
        }
        const rows = [['AERIS dashboard summary'], ['Scope', summary.scope], ['Date filter', dateCaption()], ['Area filter', $('area-filter').selectedOptions[0].textContent], ['Analysis mode', summary.processor_mode], [], ['Metric', 'Value'], ...Object.entries({ 'Registered users': summary.total_users, 'Total analyses': summary.total_uploads, Processing: summary.processing_analyses, Completed: summary.completed_analyses, Failed: summary.failed_analyses, 'Waiting for analysis': summary.pending_analyses }), [], ['Most recent analyses (up to 5)'], ['Analysis ID', 'File', 'Area', 'Uploaded', 'Status', 'Unique pedestrian tracks', 'Unique vehicle tracks', 'Pedestrian detections', 'Vehicle detections', 'Sampled frames'], ...summary.recent_analyses.map(row => [row.reference, row.filename, row.area, row.submitted_at, row.status, row.unique_pedestrians, row.unique_vehicles, row.pedestrians, row.vehicles, row.sampled_frames])];
        if (state.selected?.analysis) rows.push([], ['Selected analysis', state.selected.upload.reference], ['Overall density', state.selected.analysis.overall_density], ['Total detections', state.selected.analysis.total_detections]);
        const csv = rows.map(row => row.map(value => { let text = String(value ?? ''); if (/^[=+\-@\t\r]/.test(text)) text = `'${text}`; return `"${text.replace(/"/g, '""')}"`; }).join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a'); link.href = url; link.download = `aeris-summary-${new Date().toISOString().slice(0, 10)}.csv`; link.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    document.addEventListener('click', async event => {
        const button = event.target.closest('button');
        const row = event.target.closest('tr[data-analysis]');
        try {
            if (button?.dataset.section) await switchSection(button.dataset.section);
            else if (button?.dataset.selectArea || button?.dataset.editArea) {
                selectArea(Number(button.dataset.selectArea || button.dataset.editArea));
                if (button.dataset.editArea) { $('area-editor-form').scrollIntoView({behavior:'smooth',block:'center'}); $('area-name').focus(); }
            }
            else if (button?.dataset.removeArea && state.user.role === 'admin') { removingAreaId = Number(button.dataset.removeArea); $('remove-area-title').textContent = `Remove ${state.areas.find(area => area.id === removingAreaId)?.name || 'monitoring area'}?`; $('remove-area-dialog').showModal(); }
            else if (button?.hasAttribute('data-upload')) { $('upload-message').textContent = ''; $('upload-dialog').showModal(); }
            else if (button?.hasAttribute('data-close')) button.closest('dialog').close();
            else if (button?.dataset.run) { $('analysis-dialog').close(); await runAnalysis(Number(button.dataset.run), button); }
            else if (button?.dataset.openOverview) { $('analysis-dialog').close(); await switchSection('overview'); await selectAnalysis(Number(button.dataset.openOverview)); $('analytics-grid').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            else if (button?.dataset.filterArea) { $('area-filter').value = button.dataset.filterArea; await switchSection('analyses'); await loadDashboard(); }
            else if (button?.dataset.review || row) {
                const id = Number(button?.dataset.review || row.dataset.analysis);
                if (['overview', 'analyses'].includes(state.section)) await selectAnalysis(id); else await showDetail(id);
            }
        } catch (error) { notify(error.message, true); }
    });
    $('menu-toggle').addEventListener('click', () => setSidebar(!$('sidebar').classList.contains('open')));
    $('sidebar-scrim').addEventListener('click', () => setSidebar(false));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') setSidebar(false); });
    $('review-latest').addEventListener('click', () => { if (state.selected?.analysis) $('analytics-grid').scrollIntoView({ behavior: 'smooth', block: 'start' }); else $('upload-dialog').showModal(); });
    ['date-filter', 'area-filter'].forEach(id => $(id).addEventListener('change', () => { state.selected = null; loadDashboard().catch(error => notify(error.message, true)); }));
    $('clear-filters').addEventListener('click', () => { defaultDateRange = 'all'; $('date-filter').value = ''; $('area-filter').value = ''; state.selected = null; loadDashboard().catch(error => notify(error.message, true)); });
    $('previous-page').addEventListener('click', () => loadAnalyses(state.page - 1).catch(error => notify(error.message, true)));
    $('next-page').addEventListener('click', () => loadAnalyses(state.page + 1).catch(error => notify(error.message, true)));
    $('refresh-dashboard').addEventListener('click', () => loadDashboard().catch(error => notify(error.message, true)));
    $('export-summary').addEventListener('click', exportSummary);
    $('area-search').addEventListener('input', renderAreas);
    $('area-directory-status').addEventListener('change', renderAreas);
    $('area-reset').addEventListener('click', () => { if (areaCreating) { areaCreating = false; selectedAreaId = state.areas[0]?.id || null; } fillAreaEditor(); renderAreas(); });
    $('area-new').addEventListener('click', () => { if (state.user?.role !== 'admin') return; areaCreating = true; selectedAreaId = null; fillAreaEditor(); renderAreas(); $('area-name').focus(); });
    $('area-editor-form').addEventListener('submit', async event => {
        event.preventDefault();
        if (state.user?.role !== 'admin' || (!selectedAreaId && !areaCreating)) return;
        const wasCreating = areaCreating, id = selectedAreaId;
        $('area-save').disabled = true; $('area-editor-message').textContent = 'Saving…';
        try {
            const saved = await request(`/admin/monitoring-areas${wasCreating ? '' : `/${id}`}`, {method:wasCreating ? 'POST' : 'PUT',headers:{'Content-Type':'application/json'},body:JSON.stringify({name:$('area-name').value.trim(),description:$('area-description').value.trim(),is_active:$('area-status').value === '1'})});
            areaCreating = false; selectedAreaId = saved.id; areaFormReady = false;
            await loadAreas(); $('area-editor-message').textContent = wasCreating ? 'Area created.' : 'Area saved.';
        } catch (error) { $('area-editor-message').textContent = error.message; }
        finally { $('area-save').disabled = false; }
    });
    $('confirm-remove-area').addEventListener('click', async () => {
        if (!removingAreaId || state.user?.role !== 'admin') return;
        $('confirm-remove-area').disabled = true;
        try {
            await request(`/admin/monitoring-areas/${removingAreaId}`, {method:'DELETE'});
            $('remove-area-dialog').close();
            if (Number($('area-filter').value) === removingAreaId) $('area-filter').value = '';
            if (selectedAreaId === removingAreaId) { selectedAreaId = null; areaFormReady = false; }
            removingAreaId = null;
            await loadAreas(); await loadDashboard(); notify('Area removed. Existing recordings and analyses were kept.');
        } catch (error) { $('remove-area-dialog').close(); notify(error.message, true); }
        finally { $('confirm-remove-area').disabled = false; }
    });
    $('export-analysis').addEventListener('click', exportAnalysis);
    ['view-recording', 'preview-recording'].forEach(id => $(id).addEventListener('click', viewRecording));
    $('recording-player').addEventListener('error', () => { $('recording-message').textContent = 'Your browser could not play this video format. Try an MP4 recording.'; });
    $('recording-dialog').addEventListener('close', () => { ++recordingVersion; $('recording-player').pause(); $('recording-player').removeAttribute('src'); $('recording-player').load(); if (recordingUrl) URL.revokeObjectURL(recordingUrl); recordingUrl = null; });
    $('record-search').addEventListener('input', () => { ++listVersion; clearTimeout(searchTimer); searchTimer = setTimeout(() => loadAnalyses(1).catch(error => notify(error.message, true)), 250); });
    $('record-status').addEventListener('change', () => loadAnalyses(1).catch(error => notify(error.message, true)));
    $('reprocess-analysis').addEventListener('click', event => { if (state.selected) runAnalysis(state.selected.upload.id, event.currentTarget); });
    let removalId = null;
    $('remove-analysis').addEventListener('click', () => { if (state.selected) { removalId = state.selected.upload.id; $('remove-dialog').showModal(); } });
    $('confirm-remove').addEventListener('click', async () => {
        if (!removalId) return;
        $('confirm-remove').disabled = true;
        try { await request(`/videos/${removalId}`, { method: 'DELETE' }); $('remove-dialog').close(); removalId = null; state.selected = null; state.page = 1; await loadDashboard(); state.areas = await request('/dashboard/monitoring-areas'); fillAreas(); notify('Recording and its stored results removed.'); }
        catch (error) { $('remove-dialog').close(); notify(error.message, true); }
        finally { $('confirm-remove').disabled = false; }
    });
    $('upload-form').addEventListener('submit', async event => {
        event.preventDefault();
        const uploadForm = event.currentTarget;
        const button = $('upload-submit'); button.disabled = true; $('upload-message').textContent = 'Uploading footage…';
        try {
            const form = new FormData(uploadForm);
            if (!form.get('monitoring_area_id')) form.delete('monitoring_area_id');
            const upload = await request('/videos', { method: 'POST', body: form });
            uploadForm.reset(); $('upload-dialog').close();
            defaultDateRange = 'all'; $('date-filter').value = ''; $('area-filter').value = ''; state.selected = null;
            state.areas = await request('/dashboard/monitoring-areas'); fillAreas();
            await switchSection('analyses'); await loadDashboard();
            notify(`AER-${String(upload.id).padStart(3, '0')} uploaded. Select Analyze to process this video.`);
        } catch (error) { $('upload-message').textContent = error.message; }
        finally { button.disabled = false; }
    });
    $('sign-out').addEventListener('click', async () => {
        $('sign-out').disabled = true;
        try { await request('/logout', { method: 'POST' }); clearToken(); window.location.assign(document.body.dataset.login); }
        catch (error) { notify(error.message, true); $('sign-out').disabled = false; }
    });
    let chartWidth = 0;
    new ResizeObserver(([entry]) => {
        if (entry.contentRect.width > 0 && Math.abs(entry.contentRect.width - chartWidth) >= 1) {
            chartWidth = entry.contentRect.width;
            renderLineChart(state.selected?.analysis);
        }
    }).observe($('line-chart'));
    $('notifications').addEventListener('click', () => notify(state.summary?.processing_analyses ? `${number(state.summary.processing_analyses)} recorded analyses are processing.` : 'No recorded analyses are processing.'));
    async function initialize() {
        if (!token()) { window.location.replace(document.body.dataset.login); return; }
        try {
            state.user = (await request('/me')).user;
            if (state.user.role !== 'admin' || state.user.account_status !== 'active') { window.location.replace('/'); return; }
            $('welcome').textContent = `Welcome, ${state.user.name.split(' ')[0]}!`;
            $('profile-name').textContent = state.user.name;
            $('avatar').textContent = state.user.name.split(' ').filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase();
            $('profile-role').textContent = 'Administrator';
            document.querySelector('.nav-label').textContent = 'ADMIN WORKSPACE';
            document.querySelectorAll('[data-admin-only]').forEach(element => { element.hidden = state.user.role !== 'admin'; });
            $('page-title').textContent = title();
            state.areas = await request('/dashboard/monitoring-areas'); fillAreas();
            await window.AerisSettings.init(request, state.user, state.areas, user => {
                state.user = user; $('profile-name').textContent = user.name;
                $('welcome').textContent = `Welcome, ${user.name.split(' ')[0]}!`;
                $('avatar').textContent = user.name.split(' ').filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase();
            }, (prefs, initial) => {
                if (initial) { defaultDateRange = prefs.date_range; $('area-filter').value = prefs.default_area_id || ''; }
            }, downloadCsv);
            await loadDashboard();
        } catch (error) { notify(error instanceof TypeError ? 'Unable to connect. Please refresh to try again.' : error.message, true); }
    }
    setInterval(() => {
        if (!document.hidden && state.summary?.processing_analyses > 0 && state.jobs.size === 0) loadDashboard().catch(error => notify(error.message, true));
    }, 15000);
    initialize();
})();
