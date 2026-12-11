$(function () {
    var $searchForm = $('.hero-search');
    var $categoryInputs = $searchForm.find('input[name="cat[]"]');
    var $categoryToggle = $('#searchCategoryToggle');
    var $categoryError = $('#search-category-error');

    function refreshSearchCategories() {
        var selected = $categoryInputs.filter(':checked').length;
        $categoryToggle.text(selected === $categoryInputs.length ? 'ล้างการเลือก' : 'เลือกทั้งหมด');
        if (selected) {
            $categoryError.prop('hidden', true);
        }
    }

    $categoryToggle.prop('hidden', false).on('click', function () {
        $categoryInputs.prop('checked', $categoryInputs.not(':checked').length > 0);
        refreshSearchCategories();
    });
    $categoryInputs.on('change', refreshSearchCategories);
    $(window).on('pageshow', refreshSearchCategories);
    refreshSearchCategories();

    const historyData = document.getElementById('guest-keywords');
    if (historyData) {
        const input = document.getElementById('keyword');
        const form = input.form;
        const panel = document.createElement('div');
        panel.className = 'keyword-suggestions';
        panel.hidden = true;
        form.querySelector('.hero-search-row').after(panel);
        input.autocomplete = 'off';
        const guest = JSON.parse(historyData.textContent);
        let recent = [];
        try { recent = JSON.parse(localStorage.getItem('tri91-recent') || '[]'); } catch (_) {}
        if (!Array.isArray(recent)) recent = [];
        let words = [];
        const dialog = document.createElement('dialog');
        dialog.className = 'keyword-history-dialog';
        dialog.setAttribute('aria-label', 'ประวัติการค้นหา');
        dialog.innerHTML = '<header><strong>ประวัติการค้นหา</strong><button type="button" autofocus>ปิด</button></header><div class="keyword-history-list"></div>';
        form.append(dialog);
        dialog.querySelector('button').onclick = () => dialog.close();
        dialog.addEventListener('close', () => {
            if (document.activeElement === document.body) input.focus();
        });
        function render() {
            const query = input.value.trim();
            const items = query ? words.filter(word => word.startsWith(query)) : [...recent, ...guest]
                .filter(word => typeof word === 'string')
                .map(word => word.replace(/%/g, ' ').replace(/\s+/g, ' ').trim());
            panel.replaceChildren();
            const unique = [...new Set(items.filter(Boolean))];
            const matches = unique.slice(0, 12);
            panel.hidden = !matches.length;
            if (panel.hidden) return;
            const label = document.createElement('strong');
            label.textContent = query ? 'คำแนะนำ' : 'ประวัติการค้นหา';
            panel.append(label);
            matches.forEach(word => {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = word;
                button.onclick = () => { input.value = word; panel.hidden = true; form.requestSubmit(); };
                panel.append(button);
            });
            if (!query && unique.length > 12) {
                const more = document.createElement('button');
                more.type = 'button';
                more.textContent = 'ดูประวัติทั้งหมด (' + unique.length + ')';
                more.onclick = () => {
                    const list = dialog.querySelector('.keyword-history-list');
                    list.replaceChildren();
                    unique.forEach(word => {
                        const choice = document.createElement('button');
                        choice.type = 'button';
                        choice.textContent = word;
                        choice.onclick = () => {
                            dialog.close();
                            input.value = word;
                            panel.hidden = true;
                            form.requestSubmit();
                        };
                        list.append(choice);
                    });
                    dialog.showModal();
                };
                panel.append(more);
            }
        }
        input.addEventListener('focus', render);
        input.addEventListener('input', render);
        fetch('/web_assets/data/web-search-words.json').then(r => r.json()).then(data => {
            words = data;
            if (document.activeElement === input) render();
        }).catch(() => {});
        form.addEventListener('focusout', e => {
            if (e.relatedTarget !== input && !panel.contains(e.relatedTarget) && !dialog.contains(e.relatedTarget)) panel.hidden = true;
        });
        form.addEventListener('keydown', e => {
            if (e.key === 'Escape' && !dialog.open) { input.focus(); panel.hidden = true; }
        });
        form.addEventListener('submit', () => {
            const word = input.value.trim();
            if (!word || !$categoryInputs.is(':checked')) return;
            recent = [word, ...recent.filter(item => item !== word)].slice(0, 30);
            try { localStorage.setItem('tri91-recent', JSON.stringify(recent)); } catch (_) {}
        });
    }

    const $progress = $('.search-progress');
    function showProgress(message) {
        $progress.addClass('is-visible').find('span').text(message);
    }
    $(window).on('pageshow', () => $progress.removeClass('is-visible').find('span').empty());
    $('.search-page').on('click', '.search-category-link, .pagination a, .tab-pane .dropdown-menu a, a[href*="topk="].btn', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.isDefaultPrevented()) return;
        if ($(this).closest('.pagination .disabled, .pagination .active').length) {
            e.preventDefault();
            return;
        }
        showProgress('กำลังโหลดผลการค้นหา…');
    });
    $searchForm.on('submit', function (e) {
        var $input = $(this).find('#keyword');
        if ($.trim($input.val()) === '') {
            e.preventDefault();
            alert('ป้อนข้อความสำหรับค้นหาก่อน...');
            $input.focus();
            return;
        }
        if (!$categoryInputs.is(':checked')) {
            e.preventDefault();
            $categoryError.closest('details').prop('open', true);
            $categoryError.prop('hidden', false);
            $categoryInputs.first().trigger('focus');
        } else {
            showProgress('กำลังค้นหาข้อมูล…');
        }
    });

    $('#bs-navbar-collapse a[href^="#"]').on('click', function () {
        if ($('.site-nav .navbar-toggle').is(':visible')) {
            $('#bs-navbar-collapse').collapse('hide');
        }
    });
});
