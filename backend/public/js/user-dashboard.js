(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const token = () => sessionStorage.getItem('traffic_api_token') || localStorage.getItem('traffic_api_token');
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const num = value => Number(value || 0).toLocaleString();
    const padded = value => String(value || 0).padStart(2, '0');
    const pct = (part, total) => total ? `${Number((part / total * 100).toFixed(1))}%` : '0%';
    const date = value => value ? new Date(value).toLocaleString('en-GB', {day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}) : '—';
    const state = { summary: null, selected: null, section: 'overview', page: 1, lastPage: 1, areas: [], defaultRange: 'all' };
    let refreshVersion = 0, selectionVersion = 0, recordingVersion = 0, recordingUrl = null;
    let footageVersion = 0, footageUrl = null, footageId = null, footageBlob = null, footageAbort = null;
    function notice(message, error = false) { $('workspace-message').textContent = message; $('workspace-message').classList.toggle('error', error); }
    async function request(path, options = {}) {
        const response = await fetch(`/api${path}`, {...options, headers:{Accept:'application/json',Authorization:`Bearer ${token()}`, ...options.headers}});
        const data = await response.json();
        if (response.status === 401) { sessionStorage.removeItem('traffic_api_token'); localStorage.removeItem('traffic_api_token'); window.location.replace(document.body.dataset.login); throw new Error('Your session expired. Please sign in.'); }
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Unable to load your records.');
        return data;
    }
    function query(page) {
        const params = new URLSearchParams();
        if ($('date-filter').value) params.set('date', $('date-filter').value);
        else if(state.defaultRange !== 'all') {
            const today=new Date(), from=new Date(today);
            from.setDate(from.getDate()-(state.defaultRange==='today'?0:Number(state.defaultRange)-1));
            const day=d=>[d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0')].join('-');
            params.set('date_from',day(from));params.set('date_to',day(today));
        }
        if ($('area-filter').value) params.set('area_id', $('area-filter').value);
        if (page) params.set('page', page);
        return params;
    }
    const status = value => `<span class="status ${['uploaded','processing','completed','failed'].includes(value) ? value : ''}">${esc(value.charAt(0).toUpperCase() + value.slice(1))}</span>`;
    function rows(records) {
        $('recent-rows').innerHTML = records.length ? records.map(row => `<tr class="${state.selected?.upload.id === row.id ? 'selected' : ''}"><td>${esc(row.reference)}</td><td>${esc(date(row.submitted_at))}</td><td>${row.sampled_frames == null ? '—' : num(row.sampled_frames)}</td><td>${row.unique_pedestrians == null ? '—' : num(row.unique_pedestrians)}</td><td>${row.unique_vehicles == null ? '—' : num(row.unique_vehicles)}</td><td>${status(row.status)}</td><td><button class="text-button" data-review="${row.id}" aria-label="Review ${esc(row.reference)}">›</button></td></tr>`).join('') : '<tr><td colspan="7"><p class="empty-copy">No analyses match your filters. Start a new analysis to upload footage.</p></td></tr>';
        $('recent-footer').textContent = `Showing ${records.length} of ${num(state.summary.filtered_uploads)} analyses${state.selected ? ` · ${state.selected.upload.reference} selected for charts and spatial preview` : ''}`;
    }
    function renderSummary() {
        const summary = state.summary;
        $('stat-total').textContent = padded(summary.total_uploads);
        $('stat-completed').textContent = padded(summary.completed_analyses);
        $('stat-processing').textContent = padded(summary.processing_analyses);
        $('stat-recent').textContent = padded(summary.filtered_uploads);
        $('completed-note').textContent = `${num(summary.completed_analyses)} of ${num(summary.total_uploads)} personal analyses`;
        $('recent-note').textContent = `${$('date-filter').value || ({all:'All dates',today:'Today',7:'Last 7 days',30:'Last 30 days'}[state.defaultRange])} · All statuses`;
        $('recent-caption').textContent = `${$('area-filter').selectedOptions[0]?.textContent || 'All areas'} · Unique tracks per clip`;
        $('clear-filters').hidden = !query().size;
        $('export-summary').disabled = false;
        rows(summary.recent_analyses);
    }
    function chart(result) {
        const values = result?.series || [];
        if (!values.length) { $('line-chart').innerHTML = '<p class="empty-copy">Select a completed analysis to see its traffic pattern.</p>'; return; }
        const left = 44, right = 585, top = 15, bottom = 155;
        const max = Math.max(5, Math.ceil(Math.max(...values.map(p => Number(p.detections))) / 10) * 10);
        const x = i => values.length === 1 ? 310 : left + i / (values.length - 1) * (right-left);
        const y = n => bottom - n / max * (bottom-top);
        const line = values.map((p,i) => `${i ? 'L' : 'M'}${x(i)},${y(p.detections)}`).join(' ');
        const grid = Array.from({length:5}, (_,i) => `<line x1="${left}" x2="${right}" y1="${y(max*i/4)}" y2="${y(max*i/4)}" stroke="#ffffff12"/><text x="10" y="${y(max*i/4)+4}">${max*i/4}</text>`).join('');
        const indexes = [...new Set(Array.from({length:Math.min(7,values.length)},(_,i) => Math.round(i*(values.length-1)/Math.max(1,Math.min(7,values.length)-1))))];
        const labels = indexes.map(i => `<text x="${x(i)}" y="178" text-anchor="middle">${esc(values[i].label || `#${values[i].frame}`)}</text>`).join('');
        const peak = values.reduce((best,p,i) => p.detections > values[best].detections ? i : best, 0);
        $('line-chart').innerHTML = `<svg viewBox="0 0 620 200" role="img" aria-label="Detections per sampled frame"><defs><linearGradient id="density-fill" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#ff0909" stop-opacity=".24"/><stop offset="1" stop-color="#ff0909" stop-opacity="0"/></linearGradient></defs>${grid}<path d="${line} L${x(values.length-1)},${bottom} L${x(0)},${bottom}Z" fill="url(#density-fill)"/><path d="${line}" fill="none" stroke="#ff0909" stroke-width="2.5"/>${values.map((p,i) => `<circle cx="${x(i)}" cy="${y(p.detections)}" r="3" fill="#ff0909"><title>${esc(p.label || `Frame ${p.frame}`)}: ${p.detections} detections</title></circle>`).join('')}<text x="${Math.min(x(peak)+12,425)}" y="${Math.max(18,y(values[peak].detections)-12)}" style="fill:#ddd">${esc(values[peak].label || `#${values[peak].frame}`)} · ${values[peak].detections} detections</text>${labels}</svg>`;
    }
    function renderDetail(detail) {
        state.selected = detail;
        const result = detail?.analysis, snapshot = detail?.snapshot;
        const cells = snapshot?.grid_cells || [];
        const frameLabel = snapshot ? `Frame #${snapshot.frame}` : 'No sampled frame';
        const caption = detail ? `${detail.upload.reference} · ${detail.upload.area}` : 'No completed record selected';
        $('traffic-caption').textContent = `${detail?.upload.reference || 'Your footage'} · Detections per sampled frame, not clip-wide tracks`;
        $('density-caption').textContent = detail ? `Selected record · ${detail.upload.reference}` : 'Latest completed record';
        $('spatial-caption').textContent = `${caption} · ${frameLabel}`;
        $('density-frame').textContent = frameLabel;
        const classes = {Low:0,Medium:0,High:0};
        cells.forEach(cell => { if (Object.hasOwn(classes,cell.density_classification)) classes[cell.density_classification]++; });
        const dominant = Object.keys(classes).reduce((best,key) => classes[key] > classes[best] ? key : best, 'Low');
        $('overall-density').textContent = cells.length ? dominant : '—';
        $('density-explanation').textContent = cells.length ? `Sample classification uses the most frequent cell level: ${classes[dominant]} of ${cells.length} cells are ${dominant}.` : 'Select a completed record to see its density.';
        $('distribution-bar').innerHTML = Object.entries(classes).map(([key,count]) => `<span class="${key === 'High' ? 'red' : key.toLowerCase()}" style="width:${cells.length ? count/cells.length*100 : 0}%"></span>`).join('');
        $('distribution-legend').innerHTML = cells.length ? Object.entries(classes).map(([key,count]) => `<div><span><i class="legend-dot ${key === 'High' ? 'red' : key.toLowerCase()}"></i>${key}</span><span>${count} cells</span><span>${pct(count,cells.length)}</span></div>`).join('') : '';
        let grid = '';
        for (let r=0;r<8;r++) {
            grid += `<span class="row-label" aria-hidden="true">${r+1}</span>`;
            for (let c=0;c<8;c++) {
                const cell = cells.find(item => item.row === r && item.column === c);
                const density = ['Low','Medium','High'].includes(cell?.density_classification) ? cell.density_classification : 'Low';
                const description = cell ? `${String.fromCharCode(65+c)}${r+1}: ${cell.detection_count} detections, ${density}` : 'No sampled frame';
                grid += `<span class="density-cell ${density}" tabindex="0" title="${esc(description)}" aria-label="${esc(description)}">${cell ? cell.detection_count : '—'}</span>`;
            }
        }
        $('density-grid').innerHTML = grid;
        $('grid-total').textContent = snapshot ? num(snapshot.total_detections) : '—';
        $('grid-occupied').textContent = snapshot ? `${cells.length} cells · ${cells.filter(c => c.detection_count > 0).length} occupied` : '64 cells · no results';
        $('clip-counts').textContent = result?.unique_pedestrians != null && result?.unique_vehicles != null ? `Clip-wide tracks: ${num(result.unique_pedestrians)} pedestrians / ${num(result.unique_vehicles)} vehicles` : 'Clip-wide tracks: unavailable until tracking completes';
        $('chart-range').textContent = detail ? `Uploaded ${date(detail.upload.submitted_at)}` : 'No analysis selected';
        $('chart-samples').textContent = result ? `${num(result.total_frames_processed)} sampled frames` : 'No sampled frames';
        $('review-latest').disabled = !state.summary?.latest_completed_id;
        const latest = state.summary.recent_analyses.find(row => row.id === state.summary.latest_completed_id);
        $('review-latest').innerHTML = `Review ${esc(latest?.reference || 'latest analysis')} <svg class="icon" aria-hidden="true"><use href="#icon-arrow"/></svg>`;
        $('recording-caption').textContent = detail ? `${detail.upload.reference} · ${detail.upload.filename}` : 'Select a record to view your footage';
        $('view-recording').disabled = !detail;
        loadFootage(detail?.upload);
        chart(result);
        rows(state.summary.recent_analyses);
    }
    async function loadFootage(upload) {
        if (upload?.id === footageId) return;
        const version = ++footageVersion;
        footageAbort?.abort();
        footageId = upload?.id ?? null;
        footageBlob = null;
        const player = $('footage-preview');
        player.pause(); player.removeAttribute('src'); player.load(); player.hidden = true;
        $('footage-art').classList.toggle('has-footage', false);
        if (footageUrl) URL.revokeObjectURL(footageUrl);
        footageUrl = null;
        $('footage-message').textContent = upload ? 'Loading recording preview…' : '';
        if (!upload) return;
        footageAbort = new AbortController();
        try {
            const response = await fetch(`/api/videos/${upload.id}/recording`, {signal: footageAbort.signal, headers:{Authorization:`Bearer ${token()}`}});
            if (response.status === 401) { window.location.replace(document.body.dataset.login); return; }
            if (!response.ok) throw new Error('Recording preview is unavailable.');
            const blob = await response.blob();
            if (version !== footageVersion) return;
            footageBlob = blob;
            footageUrl = URL.createObjectURL(blob);
            player.src = footageUrl; player.hidden = false;
            $('footage-art').classList.toggle('has-footage', true);
            $('footage-message').textContent = '';
        } catch (error) {
            if (version === footageVersion && error.name !== 'AbortError') {
                footageId = null;
                $('footage-message').textContent = error.message;
            }
        }
    }
    async function select(id) {
        const version = ++selectionVersion;
        const detail = await request(`/user-dashboard/analyses/${id}`);
        if (version === selectionVersion) renderDetail(detail);
    }
    async function refresh() {
        const version = ++refreshVersion;
        ++selectionVersion;
        const summary = await request(`/user-dashboard/summary?${query()}`);
        if (version !== refreshVersion) return;
        state.summary = summary;
        renderSummary();
        $('dashboard-content').hidden = false;
        notice('');
        const selected = summary.recent_analyses.find(r => r.id === state.selected?.upload.id);
        const id = selected?.id || summary.latest_completed_id || summary.recent_analyses[0]?.id;
        if (id) await select(id); else renderDetail(null);
        if (state.section === 'history') await history();
    }
    async function history(page) { await window.AerisHistory.load(page); }
    function sidebar(open) { $('sidebar').classList.toggle('open',open); $('sidebar-scrim').hidden = !open; $('menu-toggle').setAttribute('aria-expanded',String(open)); }
    async function section(name) {
        state.section = name;
        document.querySelectorAll('.workspace-section').forEach(el => { el.hidden = el.id !== `section-${name}`; });
        document.querySelectorAll('.sidebar [data-section]').forEach(el => { const active = el.dataset.section === name; el.classList.toggle('active',active); if(active) el.setAttribute('aria-current','page'); else el.removeAttribute('aria-current'); });
        document.querySelector('.header-description').textContent = name === 'history' ? 'Monitor your AERIS video analysis history.' : name === 'analysis' ? 'Detect pedestrians and vehicles through AERIS video analysis.' : 'Monitor AERIS activity and system performance across campus.';
        $('page-title').textContent = {overview:'User Dashboard',history:'Analysis History',settings:'Settings',analysis:'New Analysis'}[name];
        sidebar(false);
        if(name === 'history') await history();
    }
    function safely(action) { Promise.resolve().then(action).catch(error => notice(error.message,true)); }
    document.addEventListener('click', event => {
        const nav = event.target.closest('[data-section]'), review = event.target.closest('[data-review]'), analyze = event.target.closest('[data-analyze]'), close = event.target.closest('[data-close]');
        if(nav) safely(() => section(nav.dataset.section));
        if(review) safely(async () => { await section('analysis'); await window.AerisAnalysis.openRecord(Number(review.dataset.review)); });
        if(close) $(close.dataset.close).close();
        if(event.target.closest('[data-upload]')) safely(async () => { await section('analysis'); window.AerisAnalysis.reset(); });
        if(analyze) safely(async () => { await section('analysis'); await window.AerisAnalysis.openRecord(Number(analyze.dataset.analyze)); });
    });
    $('menu-toggle').addEventListener('click', () => sidebar(!$('sidebar').classList.contains('open')));
    $('sidebar-scrim').addEventListener('click', () => sidebar(false));
    document.addEventListener('keydown', event => { if(event.key === 'Escape') sidebar(false); });
    ['date-filter','area-filter'].forEach(id => $(id).addEventListener('change', () => { state.selected = null; state.page = 1; safely(refresh); }));
    $('clear-filters').addEventListener('click', () => { $('date-filter').value = ''; $('area-filter').value = ''; state.selected = null; state.page = 1; state.defaultRange = 'all'; safely(refresh); });
    $('review-latest').addEventListener('click', () => { if(state.summary?.latest_completed_id) safely(async () => { await section('analysis'); await window.AerisAnalysis.openRecord(state.summary.latest_completed_id); }); });
    $('notifications').addEventListener('click', () => notice(state.summary?.processing_analyses ? `${state.summary.processing_analyses} analyses are processing. Results refresh automatically.` : 'You have no analyses processing.'));
    document.addEventListener('history-open', event => safely(async () => { await section('analysis'); await window.AerisAnalysis.openRecord(event.detail.id, false, event.detail.step); }));
    document.addEventListener('history-filters-reset', () => { state.defaultRange = 'all'; safely(refresh); });
    $('export-summary').addEventListener('click', () => {
        if(state.section === 'history') { window.AerisHistory.exportSummary(); return; }
        if(!state.summary) return;
        const csvCell = value => `"${String(value ?? '').replace(/^[=+@\-\t\r]/,'\'$&').replace(/"/g,'""')}"`;
        const lines = [['AERIS','Personal analysis summary'],['Total analyses',state.summary.total_uploads],['Completed',state.summary.completed_analyses],['Processing',state.summary.processing_analyses],['Matching filters',state.summary.filtered_uploads],[],['Most recent analyses (up to 5)'],['Analysis ID','Filename','Uploaded','Status','Unique pedestrians','Unique vehicles'],...state.summary.recent_analyses.map(r => [r.reference,r.filename,r.submitted_at,r.status,r.unique_pedestrians,r.unique_vehicles])];
        const url = URL.createObjectURL(new Blob(['\ufeff'+lines.map(row => row.map(csvCell).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'}));
        const link = document.createElement('a'); link.href = url; link.download = 'aeris-summary.csv'; link.click(); setTimeout(() => URL.revokeObjectURL(url),1000);
    });
    document.addEventListener('analysis-saved', () => safely(refresh));
    $('sign-out').addEventListener('click', () => safely(async () => { await request('/logout',{method:'POST'}); sessionStorage.removeItem('traffic_api_token'); localStorage.removeItem('traffic_api_token'); window.location.assign(document.body.dataset.login); }));
    $('view-recording').addEventListener('click', async () => {
        const upload = state.selected?.upload;
        if (!upload) return;
        const version = ++recordingVersion;
        $('recording-title').textContent = `${upload.reference} · ${upload.filename}`;
        $('recording-message').textContent = 'Loading your recording…';
        $('recording-player').hidden = true;
        $('recording-dialog').showModal();
        try {
            let blob = footageId === upload.id ? footageBlob : null;
            if (!blob) {
                const response = await fetch(`/api/videos/${upload.id}/recording`, {headers:{Authorization:`Bearer ${token()}`}});
                if (response.status === 401) { window.location.replace(document.body.dataset.login); return; }
                if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || 'Recording is unavailable.');
                blob = await response.blob();
            }
            if (version !== recordingVersion || !$('recording-dialog').open) return;
            recordingUrl = URL.createObjectURL(blob);
            $('recording-player').src = recordingUrl;
            $('recording-player').hidden = false;
            $('recording-message').textContent = '';
        } catch (error) { if (version === recordingVersion) $('recording-message').textContent = error.message; }
    });
    $('footage-preview').addEventListener('loadedmetadata', () => { $('footage-preview').currentTime = Math.min(.1, $('footage-preview').duration || 0); });
    $('footage-preview').addEventListener('error', () => {
        $('footage-preview').hidden = true;
        $('footage-art').classList.toggle('has-footage', false);
        $('footage-message').textContent = 'Preview unavailable for this video format.';
    });
    $('recording-player').addEventListener('error', () => { $('recording-message').textContent = 'Your browser could not play this video format. Try an MP4 recording.'; });
    $('recording-dialog').addEventListener('close', () => {
        ++recordingVersion;
        $('recording-player').pause();
        $('recording-player').removeAttribute('src');
        $('recording-player').load();
        if (recordingUrl) URL.revokeObjectURL(recordingUrl);
        recordingUrl = null;
    });
    async function initialize() {
        if(!token()) { window.location.replace(document.body.dataset.login); return; }
        try {
            const user = (await request('/me')).user;
            $('welcome').textContent = `Welcome, ${user.username || user.name.split(' ')[0]}!`;
            $('profile-name').textContent = user.name; $('profile-role').textContent = `User ${user.id}`;
            $('avatar').textContent = user.name.split(' ').slice(0,2).map(p=>p[0]).join('').toUpperCase();
            $('overview-description').textContent = `Welcome back, ${user.username || user.name.split(' ')[0]}. Turn recorded aerial footage into a focused picture of pedestrian and vehicle activity.`;
            state.areas = await request('/user-dashboard/monitoring-areas');
            $('area-filter').innerHTML += state.areas.map(a=>`<option value="${a.id}">${esc(a.name)}</option>`).join('');
            window.AerisAnalysis?.configure(state.areas, user);
            window.AerisHistory?.configure(state.areas, () => state.selected?.upload.id);
            await window.AerisUserSettings?.init(request, state.areas, person => {
                $('profile-name').textContent=person.name;
                $('welcome').textContent=`Welcome, ${person.username || person.name.split(' ')[0]}!`;
                $('avatar').textContent=person.name.split(' ').filter(Boolean).slice(0,2).map(p=>p[0]).join('').toUpperCase();
                $('overview-description').textContent=`Welcome back, ${person.username || person.name.split(' ')[0]}. Turn recorded aerial footage into a focused picture of pedestrian and vehicle activity.`;
                const uploadArea=$('upload-area').value;
                window.AerisAnalysis?.configure(state.areas,person);
                $('upload-area').value=uploadArea;
            }, prefs => {
                if(state.areas.some(a=>String(a.id)===String(prefs.default_area_id))) $('area-filter').value=String(prefs.default_area_id);
                state.defaultRange=prefs.date_range;
                if($('history-range')) $('history-range').value={all:'all',today:'today',7:'last7',30:'last30'}[prefs.date_range];
            });
            await refresh();
        } catch(error) { notice(error instanceof TypeError ? 'Unable to connect. Refresh to try again.' : error.message,true); }
    }
    setInterval(() => { if(!document.hidden && state.section !== 'analysis' && state.summary?.processing_analyses > 0) safely(async () => { const records = await request('/user-dashboard/analyses?status=processing'); await Promise.all(records.data.map(r=>request(`/videos/${r.id}/progress`))); await refresh(); }); },15000);
    initialize();
})();
