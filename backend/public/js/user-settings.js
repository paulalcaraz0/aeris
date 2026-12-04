(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    let api, user, onUser, photoUrl, mode, initialized=false;
    const json = body => ({headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});
    function message(text) { $('settings-message').textContent=text; }
    function applyDisplay(p) {
        document.body.classList.toggle('compact-rows',p.compact_rows);
        document.body.classList.toggle('hide-spatial-grid',!p.show_grid);
        document.body.classList.toggle('reduced-motion',p.reduced_motion);
    }
    function profile(person) {
        user=person; $('settings-name').value=user.name; $('settings-email').value=user.email;
        $('settings-role').value=user.role==='admin'?'Administrator':'User';
        $('settings-email-password-label').hidden=true; $('settings-email-password').value='';
        if(!photoUrl) $('settings-avatar').textContent=user.name.split(' ').filter(Boolean).slice(0,2).map(p=>p[0]).join('').toUpperCase();
        onUser(user);
    }
    async function refreshPhoto() {
        const token=sessionStorage.getItem('traffic_api_token')||localStorage.getItem('traffic_api_token');
        const response=await fetch('/api/user-dashboard/settings/photo',{headers:{Authorization:`Bearer ${token}`,Accept:'image/*'}});
        if(!response.ok)throw new Error('Unable to load your profile photo.');
        const next=URL.createObjectURL(await response.blob());
        ['settings-avatar','avatar'].forEach(id=>{const img=document.createElement('img');img.src=next;img.alt='';$(id).replaceChildren(img);});
        if(photoUrl) URL.revokeObjectURL(photoUrl);photoUrl=next;
    }
    async function init(request,areas,updateUser,preferences) {
        api=request;onUser=updateUser;
        try {
            const data=await api('/user-dashboard/settings');profile(data.user);
            $('settings-default-area').replaceChildren(new Option('All monitoring areas',''),...areas.filter(a=>a.is_active).map(a=>new Option(a.name,String(a.id))));
            const p=data.preferences;
            $('settings-default-area').value=p.default_area_id||'';$('settings-date-range').value=p.date_range;
            $('settings-compact').checked=p.compact_rows;$('settings-grid').checked=p.show_grid;$('settings-motion').checked=p.reduced_motion;
            applyDisplay(p);preferences(p);
            const labels={version:'AERIS version',model:'Detection model',processing:'Video processing',database:'Database'};
            $('settings-system-info').replaceChildren(...Object.entries(data.system).map(([key,value])=>{const row=document.createElement('div'),dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=labels[key]||key;dd.textContent=value;row.append(dt,dd);return row;}));
            initialized=true;$('settings-save').disabled=false;
            if(data.has_photo)try{await refreshPhoto();}catch(error){message(error.message);}
        }catch(error){message(error.message+' Reload to try again.');}
    }
    $('settings-email').addEventListener('input',()=>{if(user)$('settings-email-password-label').hidden=$('settings-email').value===user.email;});
    $('settings-save').addEventListener('click',async()=>{
        if(!initialized)return;
        const fields=['settings-name','settings-email'];if($('settings-email').value!==user.email)fields.push('settings-email-password');
        $('settings-email-password').required=fields.includes('settings-email-password');
        for(const id of fields)if(!$(id).reportValidity())return;
        $('settings-save').disabled=true;message('Saving…');
        const preferences={default_area_id:$('settings-default-area').value?Number($('settings-default-area').value):null,date_range:$('settings-date-range').value,compact_rows:$('settings-compact').checked,show_grid:$('settings-grid').checked,reduced_motion:$('settings-motion').checked};
        try {
            const result=await api('/user-dashboard/settings',{method:'PATCH',...json({name:$('settings-name').value,email:$('settings-email').value,current_password:$('settings-email-password').value,preferences})});
            profile(result.user);applyDisplay(result.preferences);message(result.message);
            if(photoUrl){const img=document.createElement('img');img.src=photoUrl;img.alt='';$('avatar').replaceChildren(img);}
        }catch(error){message(error.message);}finally{$('settings-save').disabled=false;}
    });
    $('settings-photo-button').addEventListener('click',()=>{if(initialized)$('settings-photo-file').click();});
    $('settings-photo-file').addEventListener('change',async event=>{
        const file=event.target.files[0];if(!file||!initialized)return;
        if(!['image/jpeg','image/png'].includes(file.type)||file.size>2*1024*1024){message('Choose a JPG or PNG photo up to 2 MB.');event.target.value='';return;}
        $('settings-photo-button').disabled=true;
        try{const body=new FormData();body.append('photo',file);await api('/user-dashboard/settings/photo',{method:'POST',body});await refreshPhoto();message('Profile photo saved.');}
        catch(error){message(error.message);}finally{$('settings-photo-button').disabled=false;event.target.value='';}
    });
    function openSecurity(nextMode) {
        if(!initialized)return;mode=nextMode;$('settings-security-form').reset();$('settings-security-message').textContent='';
        const password=mode==='password';$('settings-security-title').textContent=password?'Change Password':'Deactivate account?';$('settings-security-save').textContent=password?'Change Password':'Deactivate account';
        $('settings-security-description').textContent=password?'Enter your current password and a new password of at least 8 characters. Other sessions will be signed out.':'This suspends your access and signs out all sessions. Your recordings are kept. An administrator can reactivate your account.';
        $('settings-new-password-fields').hidden=!password;
        ['settings-new-password','settings-confirm-password'].forEach(id=>{$(id).required=password;$(id).disabled=!password;});$('settings-security-dialog').showModal();
    }
    $('settings-password-button').addEventListener('click',()=>openSecurity('password'));$('settings-deactivate-button').addEventListener('click',()=>openSecurity('deactivate'));
    ['settings-security-close','settings-security-cancel'].forEach(id=>$(id).addEventListener('click',()=>$('settings-security-dialog').close()));
    $('settings-security-dialog').addEventListener('close',()=>$('settings-security-form').reset());
    $('settings-security-form').addEventListener('submit',async event=>{
        event.preventDefault();$('settings-security-save').disabled=true;
        try {
            const body={current_password:$('settings-current-password').value};
            if(mode==='password'){body.password=$('settings-new-password').value;body.password_confirmation=$('settings-confirm-password').value;}
            const result=await api(`/user-dashboard/settings/${mode}`,{method:'POST',...json(body)});
            if(mode==='deactivate'){sessionStorage.removeItem('traffic_api_token');localStorage.removeItem('traffic_api_token');window.location.replace(document.body.dataset.login);return;}
            $('settings-security-dialog').close();message(result.message);
        }catch(error){$('settings-security-message').textContent=error.message;}finally{$('settings-security-save').disabled=false;}
    });
    $('settings-sign-out').addEventListener('click',()=>$('sign-out').click());
    window.addEventListener('pagehide',()=>{if(photoUrl)URL.revokeObjectURL(photoUrl);});
    window.AerisUserSettings={init};
})();
