(() => {
    'use strict';
    const $ = id => document.getElementById(id), root = $('section-history');
    if(!root) return;
    const esc = value => String(value ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const token = () => sessionStorage.getItem('traffic_api_token') || localStorage.getItem('traffic_api_token');
    const number = value => value == null ? '—' : Number(value).toLocaleString();
    const padded = value => String(value ?? 0).padStart(2,'0');
    const date = value => value ? new Date(value).toLocaleDateString('en-GB',{day:'2-digit',month:'short',year:'numeric'}) : '—';
    let page = 1, lastPage = 1, version = 0, timer, current = null, currentQuery = '', headerArea = '', reviewedId = null, selectedId = () => null;
    function message(value='') { $('history-message').textContent=value; $('history-message').hidden=!value; }
    function params(targetPage) {
        const query=new URLSearchParams({page:String(targetPage)});
        if($('date-filter').value) query.set('date',$('date-filter').value);
        if($('history-area').value) query.set('area_id',$('history-area').value);
        if($('history-search').value.trim()) query.set('search',$('history-search').value.trim());
        if($('history-status').value) query.set('status',$('history-status').value);
        if($('history-density').value) query.set('density',$('history-density').value);
        const range=$('history-range').value;
        if(range==='custom') { if($('history-from').value)query.set('date_from',$('history-from').value);if($('history-to').value)query.set('date_to',$('history-to').value); }
        else if(range!=='all') query.set('date_range',range);
        return query;
    }
    async function request(query) {
        const response=await fetch(`/api/user-dashboard/analyses?${query}`,{headers:{Accept:'application/json',Authorization:`Bearer ${token()}`}});
        const data=await response.json();
        if(response.status===401){sessionStorage.removeItem('traffic_api_token');localStorage.removeItem('traffic_api_token');window.location.replace(document.body.dataset.login);throw new Error('Your session expired. Please sign in.');}
        if(!response.ok)throw new Error(Object.values(data.errors||{}).flat().join(' ')||data.message||'Unable to load analysis history.');
        return data;
    }
    function render(data) {
        current=data;page=data.current_page;lastPage=data.last_page;
        const stats=data.statistics;
        if(stats){$('history-total').textContent=padded(stats.total);$('history-completed').textContent=padded(stats.completed);$('history-processing').textContent=padded(stats.processing);$('history-queued').textContent=padded(stats.queued);$('history-completed-note').textContent=`${number(stats.completed)} of ${number(stats.total)} personal analyses`;}
        $('history-records-caption').textContent=`${number(data.total)} matching records · sorted by upload date, newest first`;
        $('history-match-count').textContent=`● ${number(data.total)} analyses`;
        $('history-rows').innerHTML=data.data.length?data.data.map(row=>{
            const complete=row.status==='completed',safeStatus=['completed','processing','uploaded','failed'].includes(row.status)?row.status:'uploaded';
            const label=safeStatus==='uploaded'?'Pending':safeStatus.charAt(0).toUpperCase()+safeStatus.slice(1);
            const action=complete?`<button class="text-button" data-history-id="${Number(row.id)}" data-history-step="results" aria-label="Results for ${esc(row.reference)}">Results</button><span>/</span><button class="text-button" data-history-id="${Number(row.id)}" data-history-step="details" aria-label="Details for ${esc(row.reference)}">Details</button>`:`<button class="text-button" data-history-id="${Number(row.id)}" data-history-step="processing">${safeStatus==='processing'?'View progress':safeStatus==='failed'?'View error / Retry':'View queue'}</button>`;
            return `<tr class="${(reviewedId ?? selectedId())===row.id?'selected':''}"><td title="${esc(row.title||row.filename)}">${esc(row.reference)}</td><td>${esc(date(row.submitted_at))}</td><td>${esc(row.area)}</td><td><span class="status ${safeStatus}">${label}</span></td><td>${complete?esc(row.density||'Unavailable'):safeStatus==='failed'?'Unavailable':'Pending'}</td><td>${complete?number(row.unique_pedestrians):'—'}</td><td>${complete?number(row.unique_vehicles):'—'}</td><td><div class="history-actions">${action}</div></td></tr>`;
        }).join(''):'<tr><td colspan="8"><p class="empty-copy">No analyses match these filters. Reset filters or start a new analysis to upload footage.</p><button class="secondary-button" data-upload>New Analysis</button></td></tr>';
        $('pagination-label').textContent=`Showing ${number(data.from??0)}–${number(data.to??0)} of ${number(data.total)} analyses`;
        $('history-current-page').textContent=String(page);
        $('previous-page').disabled=page<=1;$('next-page').disabled=page>=lastPage;
    }
    async function load(targetPage=page) {
        if($('area-filter').value!==headerArea){headerArea=$('area-filter').value;$('history-area').value=headerArea;targetPage=1;}
        const currentVersion=++version;clearTimeout(timer);message();root.setAttribute('aria-busy','true');$('previous-page').disabled=$('next-page').disabled=true;
        try {
            const query=params(targetPage);const data=await request(query);if(currentVersion!==version)return;currentQuery=query.toString();
            if(targetPage>data.last_page&&data.total>0){await load(data.last_page);return;}
            render(data);
        }catch(error){if(currentVersion===version){message(error.message);$('previous-page').disabled=page<=1;$('next-page').disabled=page>=lastPage;}}
        finally{if(currentVersion===version)root.setAttribute('aria-busy','false');}
    }
    function changed(){page=1;load();}
    $('history-search').addEventListener('input',()=>{++version;clearTimeout(timer);timer=setTimeout(changed,250);});
    ['history-range','history-status','history-density','history-from','history-to'].forEach(id=>$(id).addEventListener('change',()=>{$('history-custom-range').hidden=$('history-range').value!=='custom';changed();}));
    $('history-area').addEventListener('change',()=>{$('area-filter').value=$('history-area').value;$('area-filter').dispatchEvent(new Event('change'));});
    $('area-filter').addEventListener('change',()=>{$('history-area').value=$('area-filter').value;page=1;});
    $('date-filter').addEventListener('change',()=>{page=1;});
    $('history-reset').addEventListener('click',()=>{++version;clearTimeout(timer);['history-search','history-area','history-status','history-density','history-from','history-to','date-filter','area-filter'].forEach(id=>{$(id).value='';});$('history-range').value='all';$('history-custom-range').hidden=true;page=1;document.dispatchEvent(new CustomEvent('history-filters-reset'));});
    $('previous-page').addEventListener('click',()=>{if(page>1)load(page-1);});$('next-page').addEventListener('click',()=>{if(page<lastPage)load(page+1);});
    root.addEventListener('click',event=>{const button=event.target.closest('[data-history-id]');if(button){reviewedId=Number(button.dataset.historyId);document.dispatchEvent(new CustomEvent('history-open',{detail:{id:Number(button.dataset.historyId),step:button.dataset.historyStep}}));}});
    document.addEventListener('keydown',event=>{if(!root.hidden&&(event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){event.preventDefault();$('history-search').focus();}});
    async function exportSummary(){
        if(!current){message('Load your history before exporting.');return;}
        const cell=value=>`"${String(value??'').replace(/^[=+@\-\t\r]/,"'$&").replace(/"/g,'""')}"`;
        const stats=current.statistics||{};
        const lines=[['AERIS','Personal analysis history summary'],['Total records',stats.total],['Completed',stats.completed],['Processing',stats.processing],['Queued',stats.queued],['Matching records',current.total],['Visible page',`${page} of ${lastPage}`],['Filters',currentQuery],[],['Analysis','Uploaded','Monitoring area','Status','Sample density','Unique pedestrians','Unique vehicles'],...current.data.map(r=>[r.reference,r.submitted_at,r.area,r.status,r.density,r.unique_pedestrians,r.unique_vehicles])];
        const url=URL.createObjectURL(new Blob(['\ufeff'+lines.map(row=>row.map(cell).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'}));const link=document.createElement('a');link.href=url;link.download='aeris-history-summary.csv';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
    }
    window.AerisHistory={load,exportSummary,configure(areas,selection){selectedId=selection;headerArea=$('area-filter').value;$('history-area').innerHTML='<option value="">All areas</option>'+areas.map(a=>`<option value="${Number(a.id)}">${esc(a.name)}</option>`).join('');$('history-area').value=$('area-filter').value;}};
})();
