(() => {
    const overlay = document.getElementById('eye-transition');
    if (!overlay) return;
    const eye = overlay.querySelector('.transition-eye');
    let fallback;
    let blocked = [];

    function revealLanding() {
        clearTimeout(fallback);
        overlay.hidden = true;
        overlay.classList.remove('is-running');
        document.body.removeAttribute('aria-busy');
        blocked.forEach(element => { element.inert = false; });
        blocked = [];
    }

    if (document.documentElement.classList.contains('skip-eye-intro') || window.matchMedia('(prefers-reduced-motion: reduce)').matches || getComputedStyle(overlay).visibility === 'hidden') {
        revealLanding();
        return;
    }

    document.body.setAttribute('aria-busy', 'true');
    blocked = Array.from(document.body.children).filter(element => element !== overlay && !element.inert && !['SCRIPT', 'LINK', 'STYLE'].includes(element.tagName));
    blocked.forEach(element => { element.inert = true; });
    overlay.addEventListener('animationend', event => {
        if (event.target === eye && event.animationName === 'eye-focus') revealLanding();
    });
    // The CSS also dismisses the intro if JavaScript is unavailable.
    fallback = setTimeout(revealLanding, 1100);
    window.addEventListener('pageshow', event => {
        if (event.persisted) revealLanding();
    });
})();
