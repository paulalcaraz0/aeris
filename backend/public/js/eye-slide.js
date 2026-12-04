(() => {
    const key = 'aeris_account_eye_slide';
    const root = document.documentElement;
    const accountPaths = ['/signin', '/signup'];
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const supported = CSS.supports('view-transition-name', 'aeris-account-eye');
    let pending;

    // Run before the destination's first paint so both documents share the eye.
    if (accountPaths.includes(window.location.pathname)) {
        try {
            pending = JSON.parse(sessionStorage.getItem(key) || 'null');
            sessionStorage.removeItem(key);
            if (!reducedMotion && supported && pending?.source && pending.path === window.location.pathname && Date.now() - pending.time < 15000) {
                root.classList.add('eye-slide-arriving');
            }
        } catch (_) { /* Ordinary navigation remains available without storage. */ }
    }

    window.addEventListener('pagereveal', event => {
        if (!root.classList.contains('eye-slide-arriving')) return;
        const artwork = document.querySelector('.auth-artwork');
        if (!event.viewTransition || !artwork || !pending?.source) {
            root.classList.remove('eye-slide-arriving');
            event.viewTransition?.skipTransition();
            return;
        }
        const source = pending.source;
        const target = artwork.getBoundingClientRect();
        // The supplied auth artwork uses the landing eye at 92% size,
        // offset by (154, -40) within its 820 x 845 canvas.
        const targetRatio = target.width / 820;
        const targetCenterX = target.left + (729 * .92 + 154) * targetRatio;
        const targetCenterY = target.top + (454 * .92 - 40) * targetRatio;
        const properties = {
            'source-left': `${source.left}px`, 'source-top': `${source.top}px`,
            'source-width': `${source.width}px`, 'source-height': `${source.height}px`,
            'target-left': `${target.left}px`, 'target-top': `${target.top}px`,
            'target-width': `${target.width}px`, 'target-height': `${target.height}px`,
            'slide-x': `${targetCenterX - (source.left + source.width * 729 / 1440)}px`,
            'slide-y': `${targetCenterY - (source.top + source.height * 454 / 854)}px`,
            'slide-scale': String(1440 * .92 * targetRatio / source.width),
        };
        Object.entries(properties).forEach(([name, value]) => root.style.setProperty(`--eye-${name}`, value));
        const clear = () => root.classList.remove('eye-slide-arriving');
        event.viewTransition.finished.then(clear, clear);
    });

    document.addEventListener('click', event => {
        if (window.location.pathname !== '/' || reducedMotion || !supported) return;
        const trigger = event.target.closest('a[href], button[data-signup]');
        if (!trigger || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (trigger.matches('a') && (trigger.target === '_blank' || trigger.hasAttribute('download'))) return;
        const destination = new URL(trigger.matches('a') ? trigger.href : '/signup', window.location.href);
        if (destination.origin !== window.location.origin || !accountPaths.includes(destination.pathname)) return;
        // About/footer CTAs have no visible eye to slide from.
        const eye = document.querySelector('.artwork .eye');
        const bounds = eye?.getBoundingClientRect();
        if (!bounds || bounds.bottom <= 0 || bounds.top >= window.innerHeight) return;
        try {
            sessionStorage.setItem(key, JSON.stringify({ path: destination.pathname, time: Date.now(), source: { left: bounds.left, top: bounds.top, width: bounds.width, height: bounds.height } }));
            root.classList.add('eye-slide-leaving');
        } catch (_) { /* Leave the normal links and buttons working. */ }
    }, { capture: true });

    window.addEventListener('pageshow', event => {
        if (event.persisted) root.classList.remove('eye-slide-leaving', 'eye-slide-arriving');
    });
    window.addEventListener('pageswap', event => {
        if (!root.classList.contains('eye-slide-leaving')) event.viewTransition?.skipTransition();
    });
})();
