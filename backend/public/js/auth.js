const form = document.getElementById('auth-form');
const signup = form.dataset.signup === 'true';
const message = document.getElementById('auth-message');

function clearFieldErrors() {
    if (signup) return;
    ['email', 'password'].forEach(field => {
        const input = document.getElementById(field);
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-describedby');
        input.closest('.input-wrap').classList.remove('invalid');
        document.getElementById(`${field}-error`).hidden = true;
    });
}

function showFieldErrors(errors) {
    let firstInput;
    ['email', 'password'].forEach(field => {
        if (!errors[field]) return;
        const input = document.getElementById(field);
        const error = document.getElementById(`${field}-error`);
        error.textContent = errors[field].join(' ');
        error.hidden = false;
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', error.id);
        input.closest('.input-wrap').classList.add('invalid');
        firstInput ||= input;
    });
    firstInput?.focus();
}

document.querySelectorAll('[data-password]').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.password);
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.querySelector('span').textContent = visible ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', `${visible ? 'Hide' : 'Show'} ${input.name === 'password_confirmation' ? 'confirm password' : 'password'}`);
    });
});

function setStep(personal) {
    document.getElementById('account-step').hidden = personal;
    document.getElementById('personal-step').hidden = !personal;
    document.getElementById('step-label').textContent = personal ? 'Step 2 of 2: Personal information' : 'Step 1 of 2: Account information';
    document.getElementById(personal ? 'first-name' : 'email').focus();
}
if (signup) {
    document.getElementById('continue-button').addEventListener('click', () => setStep(true));
    document.getElementById('back-button').addEventListener('click', () => setStep(false));
}

form.addEventListener('submit', async event => {
    event.preventDefault();
    if (signup && !document.getElementById('account-step').hidden) { setStep(true); return; }
    const button = form.querySelector('[type="submit"]');
    const fields = Object.fromEntries(new FormData(form));
    if (!signup) fields.remember = document.getElementById('remember').checked;
    clearFieldErrors();
    if (signup) fields.name = [fields.first_name, fields.middle_name, fields.last_name].filter(Boolean).join(' ');
    button.disabled = true;
    message.textContent = signup ? 'Creating your account…' : 'Signing in…';
    try {
        const response = await fetch(form.dataset.endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(fields),
        });
        const data = await response.json();
        if (!response.ok) {
            if (!signup && data.errors && (data.errors.email || data.errors.password)) {
                message.textContent = '';
                showFieldErrors(data.errors);
                return;
            }
            if (signup && Object.keys(data.errors || {}).some(key => ['email', 'username', 'password', 'account_type'].includes(key))) setStep(false);
            throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Please try again.');
        }
        if (!data.token) throw new Error('Unable to start your session. Please try signing in.');
        localStorage.removeItem('traffic_api_token');
        sessionStorage.removeItem('traffic_api_token');
        const storage = !signup && document.getElementById('remember').checked ? localStorage : sessionStorage;
        storage.setItem('traffic_api_token', data.token);
        window.location.assign(data.user?.role === 'admin' ? form.dataset.dashboard : form.dataset.userDashboard);
    } catch (error) {
        message.textContent = error instanceof TypeError ? 'Unable to connect. Please try again.' : error.message;
    } finally {
        button.disabled = false;
    }
});
