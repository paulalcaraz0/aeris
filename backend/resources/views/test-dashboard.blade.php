<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aerial Traffic Monitor</title>
    <style>
        :root { font-family: Inter, ui-sans-serif, system-ui, sans-serif; color: #172033; background: #eef3f8; }
        * { box-sizing: border-box; } body { margin: 0; } .shell { max-width: 1120px; margin: auto; padding: 28px 18px 60px; }
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; } h1 { margin: 0; font-size: 28px; } .muted { color: #68758a; }
        .badge { background: #dceafe; color: #1459a6; border-radius: 999px; padding: 7px 12px; font-size: 12px; font-weight: 700; }
        .card { background: white; border-radius: 16px; padding: 22px; box-shadow: 0 8px 28px #21365412; margin-bottom: 18px; } .grid { display: grid; grid-template-columns: 1fr 1.3fr; gap: 18px; }
        label { display: block; font-size: 13px; font-weight: 700; margin: 14px 0 7px; } input { width: 100%; padding: 12px; border: 1px solid #d4dce8; border-radius: 9px; font: inherit; }
        button { border: 0; border-radius: 9px; padding: 12px 16px; color: white; background: #1459a6; font-weight: 700; cursor: pointer; margin-top: 16px; } button.secondary { background: #607086; }
        button:disabled { opacity: .55; cursor: wait; } .hidden { display: none; } .message { margin-top: 12px; padding: 11px; border-radius: 8px; background: #f1f5f9; font-size: 13px; white-space: pre-wrap; }
        .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 18px 0; } .stat { background: #f7f9fc; padding: 15px; border-radius: 12px; } .stat strong { display: block; font-size: 24px; margin-top: 4px; }
        .cells { display: grid; grid-template-columns: repeat(8, 1fr); gap: 4px; margin-top: 14px; } .cell { aspect-ratio: 1; border-radius: 4px; display: grid; place-items: center; font-size: 11px; color: white; background: #77b77c; } .cell.Medium { background: #e1a83b; } .cell.High { background: #dc5b57; }
        @media (max-width: 760px) { .grid { grid-template-columns: 1fr; } header { display: block; } .badge { display: inline-block; margin-top: 10px; } }
    </style>
</head>
<body>
<main class="shell">
    <header><div><h1>Aerial Traffic Monitor</h1><div class="muted">Temporary backend testing dashboard</div></div><span class="badge">API + YOLOv8</span></header>
    <section id="sessionCard" class="card"><p id="sessionMessage" role="status">Checking your session…</p><a href="{{ route('login') }}">Sign in to Aeris</a></section>
    <section id="appCard" class="hidden">
        <div class="card"><header><div><h2>Upload an aerial video</h2><div class="muted">YOLOv8 detects people and common vehicle classes from sampled frames.</div></div><button id="logout" class="secondary">Log out</button></header>
            <form id="uploadForm"><label>Video file</label><input id="video" type="file" accept="video/*" required><button id="uploadButton">Upload video</button></form><div id="uploadMessage" class="message hidden"></div>
        </div>
        <div id="resultCard" class="card hidden"><h2>Analysis result</h2><div class="stats"><div class="stat">Overall density<strong id="density">-</strong></div><div class="stat">Detections<strong id="detections">-</strong></div><div class="stat">Grid cells<strong id="cellCount">-</strong></div></div><div class="muted">8x8 traffic density grid</div><div id="cells" class="cells"></div></div>
    </section>
</main>
<script>
const api = '/api'; const tokenKey = 'traffic_api_token';
const token = () => sessionStorage.getItem(tokenKey) || localStorage.getItem(tokenKey);
const clearToken = () => { sessionStorage.removeItem(tokenKey); localStorage.removeItem(tokenKey); };
const $ = id => document.getElementById(id); const show = (id, yes = true) => $(id).classList.toggle('hidden', !yes);
function message(id, text) { $(id).textContent = text; show(id); }
function headers(json = false) { const h = { Accept: 'application/json', Authorization: `Bearer ${token()}` }; if (json) h['Content-Type'] = 'application/json'; return h; }
async function request(url, options = {}) { const response = await fetch(api + url, options); const data = await response.json().catch(() => ({})); if (response.status === 401) { clearToken(); window.location.replace(@json(route('login'))); } if (!response.ok) throw new Error(data.message || JSON.stringify(data)); return data; }
async function loggedIn() { if (!token()) { window.location.replace(@json(route('login'))); return; } try { await request('/me', { headers: headers() }); show('sessionCard', false); show('appCard'); } catch (error) { $('sessionMessage').textContent = error.message; } }
async function upload(event) { event.preventDefault(); const button = $('uploadButton'); button.disabled = true; message('uploadMessage', 'Uploading and analyzing...'); try { const form = new FormData(); form.append('video', $('video').files[0]); const uploadData = await request('/videos', { method: 'POST', headers: headers(), body: form }); const result = await request(`/videos/${uploadData.id}/analyze`, { method: 'POST', headers: headers(true), body: '{}' }); render(result.analysis_result || result.analysisResult); message('uploadMessage', 'Analysis completed successfully.'); } catch (error) { message('uploadMessage', error.message); } finally { button.disabled = false; } }
function render(result) { if (!result) return; show('resultCard'); $('density').textContent = result.overall_density; $('detections').textContent = result.total_detections; const cells = result.grid_cells || result.gridCells || []; $('cellCount').textContent = cells.length; $('cells').innerHTML = cells.map(cell => `<div class="cell ${cell.density_classification}" title="Row ${cell.row + 1}, column ${cell.column + 1}">${cell.detection_count}</div>`).join(''); }
$('uploadForm').addEventListener('submit', upload); $('logout').addEventListener('click', async () => { $('logout').disabled = true; try { await request('/logout', { method: 'POST', headers: headers() }); clearToken(); window.location.assign(@json(route('login'))); } catch (error) { message('uploadMessage', error.message); $('logout').disabled = false; } }); loggedIn();
</script>
</body>
</html>
