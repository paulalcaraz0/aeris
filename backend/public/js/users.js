(() => {
    const $ = id => document.getElementById(id);
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const cap = value => value ? value[0].toUpperCase() + value.slice(1) : 'Not specified';
    let request, currentUser, csv, page = 1, rows = [], version = 0, timer, editing = null, mode, statusTarget;
    const selected = new Set();
    const parameters = targetPage => new URLSearchParams({ page:targetPage, search:$('users-search').value, account_type:$('users-type').value, account_status:$('users-status').value });
    const message = error => { $('users-message').textContent = error.message; };
    async function load(targetPage = 1) {
        const ticket = ++version;
        $('users-message').textContent = 'Loading accounts…';
        const data = await request(`/admin/users?${parameters(targetPage)}`);
        if (ticket !== version) return;
        page = data.current_page; rows = data.data;
        if (!rows.length && page > data.last_page) return load(data.last_page);
        const m = data.metrics;
        ['registered','active','pending','suspended'].forEach(key => { $(`users-${key}`).textContent = m[key].toLocaleString(); });
        $('users-classifications').textContent = `${m.students} Student · ${m.employees} Employee`;
        $('users-active-percent').textContent = `${m.registered ? (m.active / m.registered * 100).toFixed(1) : 0}% of registered accounts`;
        $('user-rows').innerHTML = rows.length ? rows.map(user => {
            const initials = user.name.split(' ').filter(Boolean).slice(0,2).map(part=>part[0]).join('').toUpperCase();
            const own = user.id === currentUser.id;
            const status = ['active','pending','suspended'].includes(user.account_status) ? user.account_status : 'active';
            return `<tr><td><input type="checkbox" data-select-user="${user.id}" aria-label="Select ${esc(user.name)}" ${selected.has(user.id) ? 'checked' : ''}></td><td><div class="user-identity"><span class="avatar">${esc(initials)}</span><div><strong>${esc(user.name)}</strong><small>${esc(user.email)}</small>${user.role === 'admin' ? '<small>Administrator access</small>' : ''}</div></div></td><td>${cap(user.account_type)}</td><td><span class="status user-status-${status}">${cap(status)}</span></td><td>${new Date(user.created_at).toLocaleDateString('en-GB',{day:'2-digit',month:'short',year:'numeric'})}</td><td><div class="user-actions"><button data-user-action="edit" data-user-id="${user.id}">Edit</button><button data-user-action="password" data-user-id="${user.id}" ${own?'disabled':''}>Reset password</button><button data-user-action="status" data-user-id="${user.id}" ${own?'disabled':''}>${status === 'active' ? 'Suspend' : status === 'pending' ? 'Activate' : 'Reactivate'}</button></div></td></tr>`;
        }).join('') : '<tr><td colspan="6"><p class="empty-copy">No accounts match these filters.</p></td></tr>';
        $('users-page-label').textContent = `Showing ${data.from || 0}–${data.to || 0} of ${data.total} users · Page ${page} of ${data.last_page}`;
        $('users-page-number').textContent = page;
        $('users-previous').disabled = page <= 1;
        $('users-next').disabled = page >= data.last_page;
        $('users-select-all').checked = rows.length > 0 && rows.every(row=>selected.has(row.id));
        $('users-message').textContent = '';
    }
    function openEditor(action, user = null) {
        mode = action; editing = user;
        $('user-form').reset(); $('user-form-message').textContent = '';
        const profile = action !== 'password', password = action !== 'edit';
        $('user-profile-fields').hidden = !profile; $('user-password-fields').hidden = !password;
        ['user-name','user-email','user-type','user-status'].forEach(id=>{ $(id).disabled = !profile; });
        ['user-password','user-password-confirmation'].forEach(id=>{ $(id).disabled = !password; $(id).required = password; });
        $('user-editor-title').textContent = action === 'add' ? 'Add User' : action === 'edit' ? 'Edit user' : `Reset password · ${user.name}`;
        $('user-save').textContent = action === 'password' ? 'Reset password' : 'Save user';
        $('user-admin-note').hidden = user?.role !== 'admin';
        if (user) { $('user-name').value=user.name; $('user-email').value=user.email; $('user-type').value=user.account_type || 'student'; $('user-status').value=user.account_status; }
        $('user-status').disabled = !profile || user?.id === currentUser.id;
        $('user-editor').showModal();
    }
    $('users-add').addEventListener('click',()=>openEditor('add'));
    document.querySelectorAll('[data-close-user]').forEach(button=>button.addEventListener('click',()=>$('user-editor').close()));
    $('user-editor').addEventListener('close',()=>{ $('user-form').reset(); });
    $('user-rows').addEventListener('click',event=>{
        const button = event.target.closest('[data-user-action]'); if (!button) return;
        const user=rows.find(row=>row.id===Number(button.dataset.userId)); if (!user) return;
        if (button.dataset.userAction !== 'status') return openEditor(button.dataset.userAction,user);
        statusTarget=user; const suspend=user.account_status==='active';
        $('user-status-title').textContent = `${suspend ? 'Suspend' : 'Activate'} ${user.name}?`;
        $('user-status-description').textContent = suspend ? 'The account will be signed out and cannot sign in until reactivated. Existing recordings are kept.' : 'The account will be allowed to sign in.';
        $('user-status-message').textContent=''; $('user-status-dialog').showModal();
    });
    $('user-form').addEventListener('submit',async event=>{
        event.preventDefault(); $('user-save').disabled=true; $('user-form-message').textContent='Saving…';
        try {
            const data= mode==='password' ? {} : {name:$('user-name').value,email:$('user-email').value,account_type:$('user-type').value,account_status:$('user-status').value};
            if(mode!=='edit') { data.password=$('user-password').value; data.password_confirmation=$('user-password-confirmation').value; }
            const path=mode==='add' ? '/admin/users' : `/admin/users/${editing.id}${mode==='password'?'/reset-password':''}`;
            const result=await request(path,{method:mode==='edit'?'PATCH':'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
            if (editing?.id===currentUser.id) { currentUser.name=result.name; currentUser.email=result.email; $('profile-name').textContent=result.name; $('welcome').textContent=`Welcome, ${result.name.split(' ')[0]}!`; $('avatar').textContent=result.name.split(' ').filter(Boolean).slice(0,2).map(p=>p[0]).join('').toUpperCase(); }
            $('user-editor').close(); await load(page); $('users-message').textContent=mode==='password'?'Password updated. Existing sessions signed out.':'Account saved.';
        } catch(error) { $('user-form-message').textContent=error.message; } finally { $('user-save').disabled=false; }
    });
    $('user-status-cancel').addEventListener('click',()=>$('user-status-dialog').close());
    $('user-status-form').addEventListener('submit',async event=>{
        event.preventDefault(); $('user-status-confirm').disabled=true;
        try { const u=statusTarget; await request(`/admin/users/${u.id}`,{method:'PATCH',headers:{'Content-Type':'application/json'},body:JSON.stringify({account_status:u.account_status==='active'?'suspended':'active'})}); $('user-status-dialog').close(); await load(page); }
        catch(error){$('user-status-message').textContent=error.message;} finally{$('user-status-confirm').disabled=false;}
    });
    $('users-search').addEventListener('input',()=>{++version;clearTimeout(timer);timer=setTimeout(()=>load(1).catch(message),250);});
    ['users-type','users-status'].forEach(id=>$(id).addEventListener('change',()=>load(1).catch(message)));
    $('users-reset').addEventListener('click',()=>{ clearTimeout(timer); ['users-search','users-type','users-status'].forEach(id=>$(id).value=''); selected.clear(); load(1).catch(message); });
    $('users-previous').addEventListener('click',()=>load(page-1).catch(message));
    $('users-next').addEventListener('click',()=>load(page+1).catch(message));
    $('user-rows').addEventListener('change',event=>{const id=Number(event.target.dataset.selectUser);if(!id)return;event.target.checked?selected.add(id):selected.delete(id);$('users-select-all').checked=rows.every(row=>selected.has(row.id));});
    $('users-select-all').addEventListener('change',event=>{rows.forEach(row=>event.target.checked?selected.add(row.id):selected.delete(row.id));document.querySelectorAll('[data-select-user]').forEach(box=>box.checked=event.target.checked);});
    async function exportUsers() {
        $('users-export').disabled=true;
        try { let all=[], result, p=1; const filters=parameters(1); do {filters.set('page',p);result=await request(`/admin/users?${filters}`);all.push(...result.data);p++;} while(p<=result.last_page);
            if(selected.size) all=all.filter(user=>selected.has(user.id));
            csv([['Name','Email','Classification','Account status','Access role','Registered'],...all.map(u=>[u.name,u.email,u.account_type,u.account_status,u.role,u.created_at])],'aeris-users.csv');
        }catch(error){message(error);}finally{$('users-export').disabled=false;}
    }
    $('users-export').addEventListener('click',exportUsers);
    window.AerisUsers={configure:(api,user,download)=>{request=api;currentUser=user;csv=download;},load,export:exportUsers};
})();
