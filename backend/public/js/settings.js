(() => {
    const $ = id => document.getElementById(id);
    let api, user, data, onUser, onPreferences, csv, securityMode, photoUrl, thresholdVersion=0;
    let ready=false, saving=false, thresholdLoading=false, thresholdSaving=false, loadedScope='';
    const json = body => ({headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});
    function applyDisplay(prefs) {
        document.body.classList.toggle('compact-rows',prefs.compact_rows);
        document.body.classList.toggle('hide-spatial-grid',!prefs.show_grid);
        document.body.classList.toggle('reduced-motion',prefs.reduced_motion);
    }
    function profile(person) {
        user=person; $('settings-name').value=user.name; $('settings-email').value=user.email;
        $('settings-email-password-label').hidden=true; $('settings-email-password').value='';
        $('settings-email-password').required=false;
        $('settings-avatar').textContent=user.name.split(' ').filter(Boolean).slice(0,2).map(p=>p[0]).join('').toUpperCase();
        onUser(user);
    }
    function previewRanges() {
        const medium=Number($('threshold-medium-min').value), high=Number($('threshold-high-min').value);
        const valid=Number.isInteger(medium)&&Number.isInteger(high)&&medium>=1&&medium<=1000000&&high>medium&&high<=1000001;
        const ranges={low:medium===1?'0':`0–${medium-1}`,medium:high===medium+1?`${medium}`:`${medium}–${high-1}`,high:`${high}+`};
        Object.entries(ranges).forEach(([key,value])=>{ $(`threshold-${key}-value`).textContent=valid?value:'—'; $(`threshold-${key}-badge`).textContent=valid?value:'—'; });
        $('threshold-low-max').value=valid?`${medium-1} · calculated`:'—'; $('threshold-medium-max').value=valid?`${high-1} · calculated`:'—';
        $('settings-threshold-validity').textContent=valid?'Valid contiguous ranges · No gaps or overlaps':'Enter whole numbers with 0 < Medium < High.';
        const blocked=!ready||thresholdLoading||thresholdSaving||$('settings-threshold-area').value!==loadedScope;
        $('settings-threshold-validity').classList.toggle('invalid',!valid); $('settings-threshold-save').disabled=blocked||!valid;
        ['threshold-medium-min','threshold-high-min','settings-threshold-reset'].forEach(id=>$(id).disabled=blocked);
        $('settings-threshold-area').disabled=!ready||thresholdSaving;
        $('settings-threshold-form').setAttribute('aria-busy',String(thresholdLoading||thresholdSaving));
        return valid;
    }
    function renderThresholds(t) {
        data.thresholds=t; $('threshold-medium-min').value=t.medium_min; $('threshold-high-min').value=t.high_min; previewRanges();
        $('settings-threshold-updated').textContent=t.updated_at?new Date(t.updated_at).toLocaleString():'Default ranges';
        $('settings-threshold-author').textContent=t.updated_by || 'Not recorded';
        $('settings-threshold-message').textContent=t.inherited?'Using inherited global defaults. Save to customize this area.':'';
    }
    async function refreshPhoto() {
        const token=sessionStorage.getItem('traffic_api_token')||localStorage.getItem('traffic_api_token');
        const response=await fetch('/api/admin/settings/photo',{headers:{Authorization:`Bearer ${token}`,Accept:'image/*'}});
        if(!response.ok) throw new Error('Unable to load your profile photo.');
        const blob=await response.blob(); const next=URL.createObjectURL(blob);
        ['settings-avatar','avatar'].forEach(id=>{ const img=document.createElement('img'); img.src=next;img.alt='';$(id).replaceChildren(img); });
        if(photoUrl) URL.revokeObjectURL(photoUrl); photoUrl=next;
    }
    async function init(request,currentUser,areas,updateUser,preferences,download) {
        api=request; user=currentUser;onUser=updateUser;onPreferences=preferences;csv=download;
        data=await api('/admin/settings'); profile(data.user);
        const options=areas.map(area=>{const option=document.createElement('option');option.value=area.id;option.textContent=area.name;return option;});
        $('settings-default-area').replaceChildren(new Option('All monitoring areas',''),...options);
        $('settings-threshold-area').replaceChildren(new Option('Global defaults',''),...options.map(option=>option.cloneNode(true)));
        const p=data.preferences;
        $('settings-default-area').value=p.default_area_id || ''; $('settings-date-range').value=p.date_range;
        $('settings-compact').checked=p.compact_rows; $('settings-grid').checked=p.show_grid; $('settings-motion').checked=p.reduced_motion;
        ready=true; $('settings-save').disabled=false;
        applyDisplay(p); onPreferences(p,true); renderThresholds(data.thresholds);
        const labels={version:'AERIS version',model:'Detection model',processing:'Video processing',database:'Database'};
        const dl=$('settings-system-info');dl.replaceChildren();Object.entries(data.system).forEach(([key,value])=>{const row=document.createElement('div'),dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=labels[key];dd.textContent=value;row.append(dt,dd);dl.append(row);});
        if(data.has_photo) await refreshPhoto();
    }
    $('settings-email').addEventListener('input',()=>{if(!user)return; const changed=$('settings-email').value!==user.email; $('settings-email-password-label').hidden=!changed; $('settings-email-password').required=changed;});
    async function saveSettings(event) {
        event.preventDefault();if(!ready||saving)return;
        if(!$('settings-profile-form').reportValidity()||!$('settings-preferences-form').reportValidity())return;
        const prefs={default_area_id:$('settings-default-area').value?Number($('settings-default-area').value):null,date_range:$('settings-date-range').value,compact_rows:$('settings-compact').checked,show_grid:$('settings-grid').checked,reduced_motion:$('settings-motion').checked};
        const payload={name:$('settings-name').value,email:$('settings-email').value,current_password:$('settings-email-password').value,preferences:prefs};
        saving=true; $('settings-save').disabled=true; $('settings-save-message').textContent='Saving profile and preferences…';
        const fields=[...document.querySelectorAll('#settings-profile-form input:not([readonly]),#settings-preferences-form input,#settings-preferences-form select')];
        fields.forEach(field=>field.disabled=true);
        try{const result=await api('/admin/settings',{method:'PATCH',...json(payload)});data.user=result.user;data.preferences=result.preferences;profile(result.user);applyDisplay(result.preferences);onPreferences(result.preferences,false);$('settings-save-message').textContent=result.message;
            if(data.has_photo) {try{await refreshPhoto();}catch{$('settings-profile-message').textContent='Settings saved. Your photo could not be refreshed.';}}
        }catch(error){$('settings-save-message').textContent=error.message;}finally{saving=false;fields.forEach(field=>field.disabled=false);$('settings-save').disabled=false;}
    }
    $('settings-save').addEventListener('click',saveSettings);
    ['settings-profile-form','settings-preferences-form'].forEach(id=>$(id).addEventListener('submit',saveSettings));
    ['threshold-medium-min','threshold-high-min'].forEach(id=>$(id).addEventListener('input',previewRanges));
    $('settings-threshold-area').addEventListener('change',async()=>{
        if(!ready||thresholdSaving)return;
        const ticket=++thresholdVersion, scope=$('settings-threshold-area').value;
        thresholdLoading=true;previewRanges();$('settings-threshold-message').textContent='Loading density thresholds…';
        try{const result=await api(`/admin/settings${scope?`?area_id=${scope}`:''}`);if(ticket===thresholdVersion){loadedScope=scope;renderThresholds(result.thresholds);}}
        catch(error){if(ticket===thresholdVersion){$('settings-threshold-area').value=loadedScope;$('settings-threshold-message').textContent=error.message+' Previous threshold scope restored.';}}
        finally{if(ticket===thresholdVersion){thresholdLoading=false;previewRanges();}}
    });
    $('settings-threshold-reset').addEventListener('click',()=>{if(!ready||thresholdLoading||thresholdSaving)return;$('threshold-medium-min').value=5;$('threshold-high-min').value=10;previewRanges();$('settings-threshold-message').textContent='Defaults restored in this form. Select Update to apply.';});
    $('settings-threshold-form').addEventListener('submit',async event=>{
        event.preventDefault();if(!ready||thresholdLoading||thresholdSaving||$('settings-threshold-area').value!==loadedScope||!previewRanges())return;const ticket=++thresholdVersion;const area=loadedScope;
        thresholdSaving=true;previewRanges();$('settings-threshold-message').textContent='Updating density thresholds…';
        try{const result=await api('/admin/settings/thresholds',{method:'PUT',...json({area_id:area?Number(area):null,medium_min:Number($('threshold-medium-min').value),high_min:Number($('threshold-high-min').value)})});if(ticket===thresholdVersion){renderThresholds(result.thresholds);$('settings-threshold-message').textContent=result.message;}}
        catch(error){$('settings-threshold-message').textContent=error.message;}finally{thresholdSaving=false;previewRanges();}
    });
    $('settings-photo-button').addEventListener('click',()=>$('settings-photo-file').click());
    $('settings-photo-file').addEventListener('change',async event=>{
        const file=event.target.files[0];if(!file)return;$('settings-photo-button').disabled=true;
        try{const form=new FormData();form.append('photo',file);await api('/admin/settings/photo',{method:'POST',body:form});data.has_photo=true;await refreshPhoto();$('settings-profile-message').textContent='Photo saved.';}
        catch(error){$('settings-profile-message').textContent=error.message;}finally{$('settings-photo-button').disabled=false;event.target.value='';}
    });
    function openSecurity(mode) {
        securityMode=mode; $('settings-security-form').reset();$('settings-security-message').textContent='';const password=mode==='password';
        $('settings-security-title').textContent=password?'Change Password':'Deactivate account?';$('settings-security-save').textContent=password?'Change Password':'Deactivate account';
        $('settings-security-description').textContent=password?'Enter your current password and a new password of at least 8 characters. Other sessions will be signed out.':'Your access will be suspended and all sessions signed out. Recordings are kept. Another active administrator is required.';
        $('settings-new-password-fields').hidden=!password;['settings-new-password','settings-confirm-password'].forEach(id=>{$(id).required=password;$(id).disabled=!password;});$('settings-security-dialog').showModal();
    }
    $('settings-password-button').addEventListener('click',()=>openSecurity('password'));$('settings-deactivate-button').addEventListener('click',()=>openSecurity('deactivate'));
    ['settings-security-close','settings-security-cancel'].forEach(id=>$(id).addEventListener('click',()=>$('settings-security-dialog').close()));
    $('settings-security-dialog').addEventListener('close',()=>$('settings-security-form').reset());
    $('settings-security-form').addEventListener('submit',async event=>{
        event.preventDefault();$('settings-security-save').disabled=true;
        try{const body={current_password:$('settings-current-password').value};if(securityMode==='password'){body.password=$('settings-new-password').value;body.password_confirmation=$('settings-confirm-password').value;}
            const result=await api(`/admin/settings/${securityMode==='password'?'password':'deactivate'}`,{method:'POST',...json(body)});
            if(securityMode==='deactivate'){sessionStorage.removeItem('traffic_api_token');localStorage.removeItem('traffic_api_token');window.location.replace(document.body.dataset.login);return;}
            $('settings-security-dialog').close();$('settings-profile-message').textContent=result.message;
        }catch(error){$('settings-security-message').textContent=error.message;}finally{$('settings-security-save').disabled=false;}
    });
    $('settings-sign-out').addEventListener('click',()=>$('sign-out').click());
    function exportSettings(){if(!data)return;csv([['AERIS admin settings'],['Name',user.name],['Email',user.email],['Role','Administrator'],[],['Preference','Value'],...Object.entries(data.preferences),[],['Threshold scope',$('settings-threshold-area').selectedOptions[0].textContent],['Medium minimum',data.thresholds.medium_min],['High minimum',data.thresholds.high_min],[],['System','Value'],...Object.entries(data.system)],'aeris-settings.csv');}
    window.AerisSettings={init,export:exportSettings};
    previewRanges();
})();
