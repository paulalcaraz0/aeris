(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const root = $('section-analysis');
    if (!root) return;
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const token = () => sessionStorage.getItem('traffic_api_token') || localStorage.getItem('traffic_api_token');
    const number = value => value == null ? '—' : Number(value).toLocaleString();
    const when = value => value ? new Date(value).toLocaleString('en-GB', {day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}) : 'Not supplied';
    const time = seconds => Number.isFinite(Number(seconds)) && seconds != null ? `${Math.floor(seconds/60)}:${String(Math.floor(seconds%60)).padStart(2,'0')}` : 'Unavailable';
    const size = bytes => bytes == null ? 'Unavailable' : `${(bytes/1048576).toFixed(1)} MB`;
    let areas = [], user = null, file = null, localUrl = null, recordUrl = null, recordId = null, mediaAbort = null;
    let detail = null, step = 'upload', busy = false, generation = 0, mediaVersion = 0, pollTimer = null, frameVersion = 0;
    let metadata = {}, duration = null, width = null, height = null;
    const facts = entries => entries.map(([label,value]) => `<div><dt>${esc(label)}</dt><dd>${esc(value ?? 'Unavailable')}</dd></div>`).join('');
    function message(value = '') { $('analysis-message').textContent = value; $('analysis-message').hidden = !value; }
    function sessionExpired() { sessionStorage.removeItem('traffic_api_token'); localStorage.removeItem('traffic_api_token'); window.location.replace(document.body.dataset.login); }
    async function api(path, options = {}) {
        const response = await fetch(`/api${path}`, {...options, headers:{Accept:'application/json',Authorization:`Bearer ${token()}`,...options.headers}});
        const data = await response.json();
        if (response.status === 401) { sessionExpired(); throw new Error('Your session expired. Please sign in.'); }
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Unable to load this analysis.');
        return data;
    }
    function show(next) {
        step = next;
        $('analysis-upload').hidden = next !== 'upload';
        $('analysis-processing').hidden = next !== 'processing';
        $('analysis-completed').hidden = !['results','details'].includes(next);
        $('analysis-results').hidden = next === 'details';
        root.querySelector('.analysis-record-heading').hidden = next === 'details';
        $('analysis-details-meta').hidden = next !== 'details';
        $('detection-audit').hidden = next !== 'details';
        $('result-activity').hidden = next === 'details';
        $('view-analysis-details').hidden = next === 'details';
        $('result-density-facts').hidden = next !== 'details';
        $('evidence-title').textContent = next === 'details' ? 'Detection details and visualization' : 'Detection visualization';
        const order = ['upload','processing','results','details'];
        root.querySelectorAll('[data-analysis-step]').forEach(button => {
            const target = button.dataset.analysisStep;
            button.classList.toggle('current',target === next);
            button.classList.toggle('complete',order.indexOf(target) < order.indexOf(next));
            button.disabled = busy || (target !== 'upload' && (!detail || (target === 'processing' && detail.upload.status === 'completed') || (['results','details'].includes(target) && detail.upload.status !== 'completed')));
            if (target === next) button.setAttribute('aria-current','step'); else button.removeAttribute('aria-current');
        });
    }
    function releaseLocal() { $('staged-video').pause(); $('staged-video').removeAttribute('src'); $('staged-video').load(); if(localUrl) URL.revokeObjectURL(localUrl); localUrl = null; }
    function releaseRecord() {
        ++mediaVersion; mediaAbort?.abort(); recordId = null;
        ['evidence-video','processing-video'].forEach(id => { $(id).pause(); $(id).removeAttribute('src'); $(id).load(); });
        if(recordUrl) URL.revokeObjectURL(recordUrl); recordUrl = null;
    }
    function reset() {
        if(busy) { message('Your upload is still in progress. Please wait before choosing another recording.'); return; }
        ++generation; ++frameVersion; clearTimeout(pollTimer); releaseLocal(); releaseRecord();
        detail = null; file = null; metadata = {}; duration = width = height = null;
        $('upload-form').reset(); $('upload-submit').disabled = true;
        $('staged-video').hidden = true; $('staged-placeholder').hidden = false;
        $('staged-name').textContent = 'No video selected'; $('staged-meta').textContent = '';
        $('staged-caption').textContent = 'Select footage to preview before processing.';
        $('upload-message').textContent = 'Choose a video to upload and process.';
        const selectedArea = $('area-filter').value;
        if(areas.some(area => area.is_active && String(area.id) === selectedArea)) $('upload-area').value = selectedArea;
        message(); show('upload');
    }
    function chooseFile(selected) {
        if(busy || !selected) return;
        if (!/\.(mp4|mov|avi|mkv|webm)$/i.test(selected.name) || selected.size > 512000*1024 || !selected.size) {
            message('Choose an MP4, MOV, AVI, MKV, or WebM video up to 500 MB.'); $('upload-video').value = ''; file = null; releaseLocal(); $('staged-video').hidden = true; $('staged-placeholder').hidden = false; $('upload-submit').disabled = true; return;
        }
        releaseLocal(); file = selected; metadata = {}; duration = width = height = null;
        $('staged-duration').value = ''; localUrl = URL.createObjectURL(file);
        $('staged-video').src = localUrl; $('staged-video').hidden = false; $('staged-placeholder').hidden = true;
        $('staged-name').textContent = file.name; $('staged-meta').textContent = size(file.size);
        $('staged-caption').textContent = 'Staged footage · processing has not started.';
        $('upload-submit').disabled = false; $('upload-message').textContent = 'Footage selected. Start Analysis will upload and process this recording.'; message();
    }
    $('upload-video').addEventListener('change', event => chooseFile(event.target.files[0]));
    $('staged-video').addEventListener('loadedmetadata', () => {
        const player = $('staged-video'); duration = Number.isFinite(player.duration) ? player.duration : null;
        width = player.videoWidth || null; height = player.videoHeight || null;
        $('staged-duration').value = time(duration);
        $('staged-meta').textContent = `${size(file?.size)}${width && height ? ` · ${width} × ${height}` : ''}${duration != null ? ` · ${time(duration)}` : ''}`;
    });
    $('staged-video').addEventListener('error', () => { $('staged-caption').textContent = 'This browser cannot preview this format. You can still upload it for analysis.'; });
    const dropzone = $('analysis-dropzone');
    ['dragenter','dragover'].forEach(type => dropzone.addEventListener(type, event => { event.preventDefault(); dropzone.classList.add('dragging'); }));
    ['dragleave','drop'].forEach(type => dropzone.addEventListener(type, event => { event.preventDefault(); dropzone.classList.remove('dragging'); }));
    dropzone.addEventListener('drop', event => {
        if(busy) return; const selected = event.dataTransfer.files[0];
        if(selected) { const transfer = new DataTransfer(); transfer.items.add(selected); $('upload-video').files = transfer.files; chooseFile(selected); }
    });
    function upload(body) {
        return new Promise((resolve,reject) => {
            const xhr = new XMLHttpRequest(); xhr.open('POST','/api/videos'); xhr.setRequestHeader('Authorization',`Bearer ${token()}`); xhr.setRequestHeader('Accept','application/json');
            xhr.upload.addEventListener('progress', event => { $('upload-message').textContent = event.lengthComputable ? `Uploading footage · ${Math.round(event.loaded/event.total*100)}%` : 'Uploading footage…'; });
            xhr.addEventListener('load', () => { let data; try { data = JSON.parse(xhr.responseText); } catch { reject(new Error('The upload server returned an invalid response.')); return; }
                if(xhr.status === 401) sessionExpired();
                if(xhr.status >= 200 && xhr.status < 300) resolve(data); else reject(new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Upload failed. Your local recording is still selected.'));
            });
            xhr.addEventListener('error', () => reject(new Error('Upload could not connect. Your local recording is still selected; try again.'))); xhr.send(body);
        });
    }
    $('upload-form').addEventListener('submit', async event => {
        event.preventDefault(); if(busy || !file) return; busy = true; $('upload-submit').disabled = true; $('upload-video').disabled = true; show('upload'); message();
        let uploaded;
        try {
            const body = new FormData(event.currentTarget); body.set('video',file); if(!body.get('monitoring_area_id')) body.delete('monitoring_area_id');
            if(duration != null) body.set('duration_seconds',duration); if(width) body.set('width',width); if(height) body.set('height',height);
            uploaded = await upload(body); recordId = null;
            $('upload-message').textContent = 'Upload complete. Starting analysis…';
            try { await api(`/videos/${uploaded.id}/analyze`,{method:'POST'}); }
            catch(error) { message(error.message); }
            busy = false; await openRecord(uploaded.id, true); document.dispatchEvent(new CustomEvent('analysis-saved'));
        } catch(error) { message(error.message); $('upload-message').textContent = uploaded ? 'Your recording was saved. Open it in Analysis History to continue.' : 'Upload failed. Try again when ready.'; }
        finally { busy = false; $('upload-video').disabled = false; $('upload-submit').disabled = !file; show(step); }
    });
    async function loadRecording(id) {
        if(recordId === id && recordUrl) { positionEvidence(); return; }
        releaseRecord(); recordId = id; const version = mediaVersion; mediaAbort = new AbortController();
        $('evidence-unavailable').hidden = false; $('evidence-unavailable').textContent = 'Loading recording…';
        try {
            const response = await fetch(`/api/videos/${id}/recording`,{signal:mediaAbort.signal,headers:{Authorization:`Bearer ${token()}`}});
            if(response.status === 401) sessionExpired(); if(!response.ok) throw new Error('Recording is unavailable. The saved detection data is still shown.');
            const blob = await response.blob(); if(version !== mediaVersion) return;
            recordUrl = URL.createObjectURL(blob); $('processing-video').src = recordUrl; $('evidence-video').src = recordUrl;
        } catch(error) { if(version === mediaVersion && error.name !== 'AbortError') { recordId = null; $('evidence-unavailable').textContent = error.message; } }
    }
    function info() {
        const u = detail.upload, m = u.recording_metadata || {}, media = detail.media || {};
        return [['Filename',u.filename],['Monitoring area',u.area],['Recording date',m.recording_date || 'Not supplied'],['Recording start',m.recording_time || 'Not supplied'],['Uploaded',when(u.submitted_at)],['Analyzed at',u.processed_at ? when(u.processed_at) : 'Pending'],['Uploaded by',u.uploaded_by || user?.name],['Duration / size',`${time(media.duration_seconds ?? m.duration_seconds)} / ${size(u.file_size)}`],['Resolution',media.width && media.height ? `${media.width} × ${media.height}` : m.width && m.height ? `${m.width} × ${m.height}` : 'Unavailable'],['Frame rate',media.fps ? `${Number(media.fps).toFixed(2)} fps` : 'Unavailable'],['Detection model',detail.analysis?.model_name || 'Pending'],['Notes',m.notes || 'None']];
    }
    function renderProcessing(progress = {}) {
        const u = detail.upload, failed = progress.status === 'failed' || u.status === 'failed', uploaded = u.status === 'uploaded';
        const stage = progress.stage || (uploaded ? 'Ready to process' : failed ? 'Analysis failed' : 'Waiting for worker progress');
        const percent = Number.isFinite(progress.percent) ? Math.max(0,Math.min(100,progress.percent)) : null;
        $('processing-reference').textContent = `${failed ? 'FAILED' : uploaded ? 'UPLOADED' : 'PROCESSING'} · ${u.reference}`;
        $('processing-title').textContent = failed ? 'Your analysis could not be completed.' : uploaded ? 'Your uploaded footage is ready to analyze.' : 'AERIS is processing your uploaded footage.';
        $('processing-description').textContent = failed ? (progress.message || u.error_message || 'Your recording is kept. Retry when the worker is available.') : 'Final counts and density classifications will be available when processing is complete.';
        $('processing-stage').textContent = stage; $('processing-percent').textContent = percent == null ? '—' : `${percent}%`;
        if(percent == null) $('analysis-progress').removeAttribute('value'); else $('analysis-progress').value = percent;
        $('processing-note').textContent = progress.message || (failed ? 'No final results · recording retained' : 'Upload complete · no final results yet');
        $('analysis-retry').hidden = !failed && !uploaded; $('analysis-retry').textContent = uploaded ? 'Start analysis' : 'Retry analysis';
        $('processing-video-caption').textContent = `${u.reference} · ${u.filename}`;
        $('processing-facts').innerHTML = facts([...info().filter(([key]) => ['Monitoring area','Recording date','Recording start','Uploaded','Duration / size'].includes(key)), ['Pedestrians / vehicles','Pending'], ['Density classification','Pending']]);
        const index = /Preparing results|complete/i.test(stage) ? 4 : /Tracking|Detect/i.test(stage) && !/Loading/i.test(stage) ? 2 : /Loading/i.test(stage) ? 1 : 0;
        const stages = [['Upload received','Recorded footage uploaded successfully.'],['Prepare detector','Open the video and load the detection model.'],['Detect and track objects','Detect pedestrians and vehicles; assign detections to grid cells.'],['Map 8 × 8 grid','Assign sampled detections to spatial cells during detection.'],['Generate results','Save counts, classifications, and visualizations.']];
        $('processing-stages').innerHTML = stages.map(([title,description],i) => `<li class="${(i === index || (index === 2 && i === 3)) && !failed ? 'current' : ''}"><span class="stage-mark">${i === 0 || i < index ? '✓' : i === index && !failed ? '◌' : '○'}</span><div>${esc(title)}<small>${esc(description)}</small></div><span class="status ${i === 0 || i < index ? 'completed' : (i === index || (index === 2 && i === 3)) ? 'processing' : 'pending'}">${i === 0 || i < index ? 'Complete' : failed ? 'Stopped' : (i === index || (index === 2 && i === 3)) ? 'In progress' : 'Pending'}</span></li>`).join('');
    }
    function renderChart(series) {
        if(!series?.length) { $('result-chart').innerHTML = '<p class="analysis-muted">No sampled activity is available.</p>'; return; }
        const left=38,right=576,top=18,bottom=150,max=Math.max(5,Math.ceil(Math.max(...series.map(p=>Number(p.detections)))/5)*5);
        const x=i=>series.length===1?307:left+i/(series.length-1)*(right-left), y=n=>bottom-n/max*(bottom-top);
        const line=series.map((p,i)=>`${i?'L':'M'}${x(i)},${y(p.detections)}`).join(' ');
        const grid=Array.from({length:5},(_,i)=>`<line x1="${left}" x2="${right}" y1="${y(i*max/4)}" y2="${y(i*max/4)}" stroke="#ffffff15"/><text x="5" y="${y(i*max/4)+4}">${i*max/4}</text>`).join('');
        const labels=[...new Set(Array.from({length:Math.min(6,series.length)},(_,i)=>Math.round(i*(series.length-1)/Math.max(1,Math.min(6,series.length)-1))))].map(i=>`<text x="${x(i)}" y="177" text-anchor="middle">#${Number(series[i].frame)}</text>`).join('');
        $('result-chart').innerHTML=`<svg viewBox="0 0 620 195" role="img" aria-label="Mean detections per sampled frame"><defs><linearGradient id="result-fill" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#f00" stop-opacity=".25"/><stop offset="1" stop-color="#f00" stop-opacity="0"/></linearGradient></defs>${grid}<path d="${line} L${x(series.length-1)},${bottom} L${x(0)},${bottom}Z" fill="url(#result-fill)"/><path d="${line}" fill="none" stroke="#f00" stroke-width="2"/>${series.map((p,i)=>`<circle cx="${x(i)}" cy="${y(p.detections)}" r="2.5" fill="#f00"><title>Frame ${Number(p.frame)}: ${Number(p.detections)} detections</title></circle>`).join('')}${labels}</svg>`;
    }
    function renderCompleted() {
        const u=detail.upload,a=detail.analysis,s=detail.snapshot,m=u.recording_metadata||{},cells=s?.grid_cells||[];
        const counts={Low:0,Medium:0,High:0}; cells.forEach(c=>{if(Object.hasOwn(counts,c.density_classification)) counts[c.density_classification]++;});
        const dominant=Object.keys(counts).reduce((best,key)=>counts[key]>counts[best]?key:best,'Low');
        const classification=cells.length?`${dominant} is the most frequent cell level: ${counts[dominant]} of ${cells.length} cells. This describes the selected frame.`:'No sampled frame data is available.';
        $('analysis-record-title').textContent=m.title||u.area; $('analysis-record-caption').textContent=`${u.reference} · ${u.filename} · Uploaded ${when(u.submitted_at)}`;
        $('result-density').textContent=cells.length?dominant:'—'; $('result-pedestrians').textContent=number(a?.unique_pedestrians); $('result-vehicles').textContent=number(a?.unique_vehicles); $('result-detections').textContent=number(s?.total_detections);
        $('result-frame-label').textContent=s?`Frame #${s.frame} · ${cells.length} cells`:'No sampled frame';
        $('details-reference').textContent=`${u.reference} · Completed personal record`; $('details-title').textContent=m.title||u.area; $('details-filename').textContent=u.filename; $('details-facts').innerHTML=facts(info().filter(([key])=>!['Filename','Monitoring area','Uploaded'].includes(key)));
        $('details-pedestrians').textContent=number(a?.unique_pedestrians); $('details-vehicles').textContent=number(a?.unique_vehicles); $('details-density').textContent=cells.length?dominant:'—'; $('details-classification').textContent=classification;
        $('evidence-caption').textContent=`${u.reference} · Sample frame #${s?.frame ?? '—'}`;
        $('result-grid-caption').textContent=`${u.reference} · Sample frame #${s?.frame ?? '—'}`;
        $('result-grid-labels').innerHTML='<span></span>'+Array.from({length:8},(_,i)=>`<span>${String.fromCharCode(65+i)}</span>`).join('');
        let grid=''; for(let r=0;r<8;r++){grid+=`<span class="row-label" aria-hidden="true">${r+1}</span>`;for(let c=0;c<8;c++){const cell=cells.find(item=>item.row===r&&item.column===c);const density=['Low','Medium','High'].includes(cell?.density_classification)?cell.density_classification:'Low';grid+=`<span class="density-cell ${density}" tabindex="0" title="${String.fromCharCode(65+c)}${r+1}: ${number(cell?.detection_count)} detections, ${density}">${number(cell?.detection_count)}</span>`;}}
        $('result-grid').innerHTML=grid; $('result-grid-total').textContent=number(s?.total_detections); $('result-grid-occupied').textContent=number(cells.filter(c=>c.detection_count>0).length);
        $('previous-sample').disabled=s?.previous_frame==null; $('next-sample').disabled=s?.next_frame==null; $('sample-frame').textContent=`Frame #${s?.frame ?? '—'}`;
        $('result-distribution-caption').textContent=`${cells.length} cells · Frame #${s?.frame ?? '—'}`;
        $('result-distribution').innerHTML=Object.entries(counts).map(([key,n])=>`<span class="${key==='High'?'red':key.toLowerCase()}" style="width:${cells.length?n/cells.length*100:0}%"></span>`).join('');
        $('result-legend').innerHTML=Object.entries(counts).map(([key,n])=>`<div><span><i class="legend-dot ${key==='High'?'red':key.toLowerCase()}"></i>${key}</span><span>${n} cells</span><span>${cells.length?Number((n/cells.length*100).toFixed(1)):0}%</span></div>`).join('');
        $('result-classification').textContent=classification; $('result-density-facts').innerHTML=facts([['Highest cell count',`${Math.max(0,...cells.map(c=>c.detection_count))} detections`],['High-density cells',`${counts.High} of ${cells.length}`]]);
        const detections=s?.detections||[]; $('audit-caption').textContent=`${detections.length} saved detections · Frame #${s?.frame ?? '—'}`;
        $('detection-rows').innerHTML=detections.length?detections.map(d=>`<tr><td>${d.track_id==null?'Untracked':esc(d.track_id)}</td><td>${esc(d.object_class)}</td><td>${String.fromCharCode(65+Number(d.grid_column))}${Number(d.grid_row)+1}</td><td>${Number(d.confidence).toFixed(2)}</td><td>#${s.frame}</td></tr>`).join(''):'<tr><td colspan="5">No detections in this frame.</td></tr>';
        renderChart(a?.series); positionEvidence();
    }
    function positionEvidence() {
        const player=$('evidence-video'),s=detail?.snapshot; if(!s || !player.videoWidth) return;
        const media=detail.media||{}; const fps=Number(media.fps)|| (media.total_frames && Number.isFinite(player.duration) && player.duration>0 ? media.total_frames/player.duration : 0);
        if(s.frame>0&&!fps) { $('evidence-overlay').innerHTML=''; $('evidence-unavailable').hidden=false; $('evidence-unavailable').textContent='Exact frame timing is unavailable for this recording. Saved grid and detection records are shown below.'; return; }
        const seconds=fps?s.frame/fps:0; player.pause(); $('evidence-overlay').innerHTML = ''; $('evidence-unavailable').hidden = false; $('evidence-unavailable').textContent = 'Loading selected frame…';
        if(Math.abs(player.currentTime-seconds)>.001) player.currentTime=Math.min(seconds,Math.max(0,player.duration-.001)); else drawEvidence();
    }
    function drawEvidence() {
        const s=detail?.snapshot,player=$('evidence-video'); if(!s||!player.videoWidth) return;
        const w=player.videoWidth,h=player.videoHeight, overlay=$('evidence-overlay');
        // The same aspect ratio keeps detector pixel coordinates aligned with the decoded frame.
        player.parentElement.style.aspectRatio=`${w} / ${h}`; overlay.setAttribute('viewBox',`0 0 ${w} ${h}`);
        const boxes=(s.detections||[]).filter(d=>Array.isArray(d.bounding_box)&&d.bounding_box.length===4&&d.bounding_box.every(Number.isFinite));
        const lines=Array.from({length:7},(_,i)=>`<path d="M${(i+1)*w/8} 0V${h}M0 ${(i+1)*h/8}H${w}" fill="none" stroke="#ffffff30" stroke-width="${w/1600}"/>`).join('');
        overlay.innerHTML=lines+boxes.map(d=>{const [x1,y1,x2,y2]=d.bounding_box;return `<g><rect x="${x1}" y="${y1}" width="${Math.max(0,x2-x1)}" height="${Math.max(0,y2-y1)}" fill="#ff000018" stroke="#ff4545" stroke-width="${w/900}"/><text x="${x1}" y="${Math.max(h/50,y1-h/150)}" font-size="${w/95}" fill="white" stroke="#000" stroke-width="${w/1800}" paint-order="stroke">${esc(d.object_class)}${d.track_id==null?'':` · ${esc(d.track_id)}`} · ${Number(d.confidence).toFixed(2)}</text></g>`;}).join('');
        $('evidence-unavailable').hidden=true;
        $('evidence-note').textContent=`${boxes.length} stored bounding boxes · ${s.total_detections} detections in this frame · ${detail.analysis?.model_name || 'Detector'}.`;
    }
    $('evidence-video').addEventListener('loadedmetadata',positionEvidence); $('evidence-video').addEventListener('seeked',drawEvidence);
    $('evidence-video').addEventListener('error',()=>{$('evidence-overlay').innerHTML='';$('evidence-unavailable').hidden=false;$('evidence-unavailable').textContent='Your browser cannot decode this recording. The saved detection records and density grid remain available.';});
    async function openRecord(id, keepMessage = false, requestedStep = 'results') {
        if(busy) return; const version=++generation; ++frameVersion; clearTimeout(pollTimer); if(!keepMessage) message();
        const data=await api(`/user-dashboard/analyses/${id}`); if(version!==generation) return; detail=data;
        if(data.upload.status==='completed'&&data.analysis){renderCompleted();show(requestedStep === 'details' ? 'details' : 'results');} else {renderProcessing();show('processing');if(data.upload.status==='processing') poll(version);}
        loadRecording(id);
    }
    async function poll(version) {
        clearTimeout(pollTimer);
        if(version!==generation || detail?.upload.status!=='processing') return;
        try {
            if(!document.hidden) {
                const progress=await api(`/videos/${detail.upload.id}/progress`); if(version!==generation) return;
                if(['completed','failed'].includes(progress.status)) { const data=await api(`/user-dashboard/analyses/${detail.upload.id}`);if(version!==generation)return;detail=data;
                    if(progress.status==='completed'&&data.analysis){message();renderCompleted();show('results');}else{renderProcessing(progress);show('processing');}
                    document.dispatchEvent(new CustomEvent('analysis-saved'));return;
                }
                renderProcessing(progress);
            }
        } catch(error) { if(version===generation) message(error.message); }
        if(version===generation) pollTimer=setTimeout(()=>poll(version),3000);
    }
    async function changeFrame(frame) {
        if(frame==null||!detail)return; const version=++frameVersion,id=detail.upload.id;
        $('previous-sample').disabled=$('next-sample').disabled=true; message();
        try {const data=await api(`/user-dashboard/analyses/${id}?frame=${frame}`);if(version!==frameVersion||id!==detail?.upload.id)return;detail=data;renderCompleted();show(step);}
        catch(error){if(version===frameVersion){message(error.message);$('previous-sample').disabled=detail.snapshot?.previous_frame==null;$('next-sample').disabled=detail.snapshot?.next_frame==null;}}
    }
    $('previous-sample').addEventListener('click',()=>changeFrame(detail?.snapshot?.previous_frame)); $('next-sample').addEventListener('click',()=>changeFrame(detail?.snapshot?.next_frame));
    $('view-analysis-details').addEventListener('click',()=>show('details'));
    root.querySelectorAll('[data-analysis-step]').forEach(button=>button.addEventListener('click',()=>{const next=button.dataset.analysisStep;if(next==='upload')reset();else show(next);}));
    $('analysis-retry').addEventListener('click',async()=>{if(busy||!detail)return;busy=true;$('analysis-retry').disabled=true;message();const id=detail.upload.id;try{await api(`/videos/${id}/analyze`,{method:'POST'});}catch(error){message(error.message);}finally{busy=false;$('analysis-retry').disabled=false;try{await openRecord(id,true);document.dispatchEvent(new CustomEvent('analysis-saved'));}catch(error){message(error.message);}}});
    window.AerisAnalysis={reset,openRecord,configure(list,profile){areas=list;user=profile;$('analysis-uploader').textContent=profile.name;$('upload-area').innerHTML='<option value="">Unassigned area</option>'+areas.filter(a=>a.is_active).map(a=>`<option value="${Number(a.id)}">${esc(a.name)}</option>`).join('');}};
    show('upload');
})();
