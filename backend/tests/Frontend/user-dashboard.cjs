const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const backend = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(backend, 'public/js/user-dashboard.js'), 'utf8');
const template = fs.readFileSync(path.join(backend, 'resources/views/user-dashboard.blade.php'), 'utf8') + fs.readFileSync(path.join(backend, 'resources/views/partials/user-analysis.blade.php'), 'utf8') + fs.readFileSync(path.join(backend, 'resources/views/partials/user-history.blade.php'), 'utf8');

async function run(summary, detail, signedIn = true, unauthorized = false) {
    const elements = new Map();
    for (const [, id] of template.matchAll(/\bid="([^"]+)"/g)) {
        elements.set(id, {value: '', textContent: '', innerHTML: '', hidden: false, disabled: false,
            checked: false, dataset: {}, selectedOptions: [{textContent: 'All monitoring areas'}],
            classList: {toggle() {}, contains() { return false; }}, listeners: {},
            addEventListener(event, fn) { this.listeners[event] = fn; },
            setAttribute() {}, removeAttribute() {}, pause() {}, load() {},
            showModal() { this.open = true; }, close() { this.open = false; }});
    }
    const requests = [], redirects = [];
    const storage = {getItem(key) { return key === 'traffic_api_token' && signedIn ? 'test-token' : null; }, setItem() {}, removeItem() {}};
    vm.runInNewContext(source, {
        document: {body: {dataset: {login: '/signin', preview: 'true'}}, hidden: false,
            getElementById(id) { assert.ok(elements.has(id), `Missing element: ${id}`); return elements.get(id); },
            querySelectorAll() { return []; }, addEventListener() {}},
        sessionStorage: storage, localStorage: storage, URLSearchParams, URL, Blob, AbortController,
        setInterval() {}, setTimeout, clearTimeout,
        window: {location: {replace(path) { redirects.push(path); }, assign(path) { redirects.push(path); }}},
        async fetch(path, options) {
            requests.push(path);
            assert.equal(options.headers.Authorization, 'Bearer test-token');
            const data = path === '/api/me' ? {user: {name: 'Maria Santos', username: 'maria', email: 'maria@example.test', id: 81, account_type: 'employee'}}
                : path.includes('monitoring-areas') ? [{id: 9, name: 'East gate', is_active: true}]
                : path.includes('/summary') ? summary : detail;
            return {status: unauthorized ? 401 : 200, ok: !unauthorized, async json() { return data; }, async blob() { return new Blob(['test recording']); }};
        },
    });
    await new Promise(resolve => setImmediate(resolve));
    return {elements, requests, redirects};
}

(async () => {
    const empty = {total_uploads: 0, completed_analyses: 0, processing_analyses: 0, filtered_uploads: 0, recent_analyses: [], latest_completed_id: null};
    const loggedOut = await run(empty, null, false);
    assert.deepEqual(loggedOut.redirects, ['/signin']);
    assert.equal(loggedOut.requests.length, 0);
    const blank = await run(empty, null);
    assert.equal(blank.elements.get('stat-total').textContent, '00');
    assert.equal(blank.elements.get('profile-name').textContent, 'Maria Santos');
    assert.equal(blank.elements.get('overall-density').textContent, '—');
    assert.equal(blank.elements.get('view-recording').disabled, true);
    assert.match(blank.elements.get('recent-rows').innerHTML, /No analyses match/);
    assert.equal(blank.elements.get('distribution-legend').innerHTML, '');
    const upload = {id: 92, reference: 'AER-092', filename: 'east-gate.mp4', status: 'completed', area: 'East gate', submitted_at: '2026-10-09T10:00:00Z', sampled_frames: 2, unique_pedestrians: 17, unique_vehicles: 6};
    const cells = Array.from({length: 64}, (_, i) => ({row: Math.floor(i / 8), column: i % 8, detection_count: i === 0 ? 12 : 0, density_classification: i === 0 ? 'High' : 'Low'}));
    const populated = await run({...empty, total_uploads: 8, completed_analyses: 6, processing_analyses: 2, filtered_uploads: 1, recent_analyses: [upload], latest_completed_id: 92},
        {upload, analysis: {total_frames_processed: 2, unique_pedestrians: 17, unique_vehicles: 6, series: [{frame: 0, detections: 12}, {frame: 10, detections: 0}]}, snapshot: {frame: 0, total_detections: 12, grid_cells: cells}});
    assert.equal(populated.elements.get('stat-total').textContent, '08');
    assert.equal(populated.elements.get('stat-processing').textContent, '02');
    assert.equal(populated.elements.get('grid-total').textContent, '12');
    assert.equal(populated.elements.get('overall-density').textContent, 'Low');
    assert.match(populated.elements.get('recording-caption').textContent, /AER-092.*east-gate/);
    assert.match(populated.elements.get('line-chart').innerHTML, /12 detections/);
    assert.match(populated.elements.get('clip-counts').textContent, /17 pedestrians \/ 6 vehicles/);
    assert.equal(populated.elements.get('view-recording').disabled, false);
    assert.ok(populated.requests.includes('/api/user-dashboard/analyses/92'));
    assert.equal(populated.elements.get('date-filter').value, '');
    const expired = await run(empty, null, true, true);
    assert.deepEqual(expired.redirects, ['/signin']);
    console.log('Dashboard browser-script checks passed: signed-out, empty, live results, and expired session.');
})().catch(error => { console.error(error); process.exitCode = 1; });
