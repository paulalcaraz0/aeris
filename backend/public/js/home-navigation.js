(() => {
    const key = 'aeris_home_navigation';
    // Runs in the head so returning Home never flashes the intro overlay.
    if (window.location.pathname === '/') {
        try {
            const clickedAt = Number(sessionStorage.getItem(key));
            sessionStorage.removeItem(key);
            if (clickedAt > 0 && Date.now() - clickedAt < 15000) {
                document.documentElement.classList.add('skip-eye-intro');
            }
        } catch (_) { /* Storage may be disabled; normal navigation still works. */ }
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target === '_blank' || link.hasAttribute('download')) return;
        const destination = new URL(link.href);
        if (destination.origin !== window.location.origin || destination.pathname !== '/') return;
        if (destination.hash && destination.pathname === window.location.pathname && destination.search === window.location.search) return;
        try { sessionStorage.setItem(key, String(Date.now())); } catch (_) { /* Keep links usable. */ }
    });
})();
