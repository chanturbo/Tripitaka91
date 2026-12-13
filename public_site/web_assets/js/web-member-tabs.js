(() => {
    const menu = document.getElementById('member-sidebar');
    const toggle = document.getElementById('menu-toggle');
    const links = Array.from(document.querySelectorAll('#member-tabs a'));
    const main = document.getElementById('member-main');
    const search = document.querySelector('.menu-search');
    const query = document.getElementById('menu-query');
    const results = document.getElementById('menu-results');

    function setMenu(open) {
        menu.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
    }

    function showPanel(hash, source) {
        const active = links.find(link => link.hash === hash) || links[0];
        links.forEach(link => {
            if (link === active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
            document.getElementById(link.hash.slice(1)).hidden = link !== active;
        });
        setMenu(false);
        results.hidden = true;
        query.value = '';
        main.dispatchEvent(new CustomEvent('panelchange', {
            detail: { id: active.hash.slice(1), source }
        }));
        window.scrollTo(0, 0);
    }

    toggle.addEventListener('click', () => setMenu(!menu.classList.contains('open')));
    document.addEventListener('click', event => {
        if (!menu.contains(event.target) && !toggle.contains(event.target)) setMenu(false);
        if (!search.contains(event.target)) results.hidden = true;
        const link = event.target.closest('a[href^="#"]');
        if (!link || !links.some(item => item.hash === link.hash) ||
            event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (link.closest('#my-summary-cards') && link.hash === '#member-reports') {
            const status = link.classList.contains('pending') ? 'pending' :
                link.classList.contains('confirmed') ? 'confirmed' : 'all';
            document.querySelector('#status-tabs [data-status="' + status + '"] a').click();
        }
        if (location.hash !== link.hash) history.pushState(null, '', link.hash);
        showPanel(link.hash, link);
        main.focus({preventScroll: true});
    });

    function filterMenu() {
        const term = query.value.trim().toLowerCase();
        results.replaceChildren();
        links.filter(link => link.textContent.toLowerCase().includes(term)).forEach(link => {
            const result = link.cloneNode(true);
            result.removeAttribute('aria-current');
            results.appendChild(result);
        });
        if (!results.childElementCount) results.textContent = 'ไม่พบเมนู';
        results.hidden = false;
        setMenu(false);
    }

    query.addEventListener('focus', filterMenu);
    query.addEventListener('input', filterMenu);
    query.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            results.querySelector('a')?.click();
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (results.hidden) filterMenu();
            results.querySelector('a')?.focus();
        }
    });
    search.addEventListener('focusout', event => {
        if (!search.contains(event.relatedTarget)) results.hidden = true;
    });
    document.addEventListener('keydown', event => {
        if (document.body.classList.contains('modal-open')) return;
        if ((event.ctrlKey || event.metaKey) && event.code === 'KeyK') {
            event.preventDefault();
            query.focus();
            query.select();
            filterMenu();
        } else if (event.key === 'Escape') {
            if (menu.classList.contains('open')) toggle.focus();
            setMenu(false);
            if (!results.hidden) query.focus();
            results.hidden = true;
        }
    });

    showPanel(location.hash);
    window.addEventListener('hashchange', () => {
        if (location.hash !== '#member-main') showPanel(location.hash);
    });
})();
