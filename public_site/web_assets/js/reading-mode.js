(() => {
    const select = document.getElementById('reading-mode');
    const radios = select ? [] : document.querySelectorAll('input[name="reading-mode"]');
    const reader = document.getElementById('response');
    const mobile = window.matchMedia('(max-width: 600px)');
    const tablet = window.matchMedia('(max-width: 900px)');
    const preferences = new Map();

    function currentKey() {
        const screen = mobile.matches ? 'mobile' : tablet.matches ? 'tablet' : 'desktop';
        return 'tri91.readingMode.' + screen;
    }

    function applyMode() {
        const mode = preferences.get(currentKey()) || (mobile.matches ? 'flow' : 'original');
        if (select) select.value = mode;
        radios.forEach(radio => { radio.checked = radio.value === mode; });
        if (reader) reader.classList.toggle('reader-flow', mode === 'flow');
    }

    function restore() {
        const key = currentKey();
        try {
            const saved = localStorage.getItem(key);
            if (saved === 'flow' || saved === 'original') preferences.set(key, saved);
            else preferences.delete(key);
        } catch (_) { /* Private browsing may disable storage. */ }
        applyMode();
    }

    function choose(mode) {
        const key = currentKey();
        preferences.set(key, mode);
        applyMode();
        try { localStorage.setItem(key, mode); } catch (_) {}
    }
    if (select) select.addEventListener('change', () => choose(select.value));
    radios.forEach(radio => radio.addEventListener('change', () => choose(radio.value)));
    window.addEventListener('storage', event => {
        if (event.key === currentKey() || event.key === null) restore();
    });
    window.addEventListener('pageshow', restore);
    mobile.addEventListener('change', restore);
    tablet.addEventListener('change', restore);
    restore();
})();
