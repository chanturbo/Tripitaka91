(() => {
    const get = id => document.getElementById(`speech-community${id ? '-' + id : ''}`);
    const panel = get('');
    const status = get('status');
    const audio = get('audio');
    const dialog = get('dispute');
    const filterForm = get('filter');
    let page = 1;
    let requestId = 0;
    let selected;
    let filters = {status: get('state').value};

    async function request(action, fields, post = false) {
        const params = new URLSearchParams({action, ...fields});
        if (post) params.set('csrf_token', panel.dataset.csrf);
        const reply = await fetch('workspace/member_api.php' + (post ? '' : '?' + params),
            post ? {method: 'POST', body: params} : undefined);
        const result = await reply.json();
        if (!reply.ok || !result.success) throw new Error(result.message || 'ดำเนินการไม่สำเร็จ');
        return result;
    }

    function addButton(cell, label, action) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-default btn-xs';
        button.textContent = label;
        button.onclick = async () => {
            button.disabled = true;
            try { await action(); }
            catch (error) { status.textContent = error.message; }
            finally { button.disabled = false; }
        };
        cell.append(button, ' ');
    }

    async function load(targetPage = 1) {
        const id = ++requestId;
        status.textContent = 'กำลังโหลด...';
        try {
            const result = await request('editorial_speech_list', {
                page: targetPage, ...filters, ...window.tri91ListPager.sortParams('speech-community-rows'),
            });
            if (id !== requestId) return;
            page = result.page;
            get('rows').replaceChildren();
            for (const item of result.data) {
                const row = get('rows').insertRow();
                for (const value of [item.words, item.words_speak, item.username, item.comments]) row.insertCell().textContent = value ?? '';
                const actions = row.insertCell();
                addButton(actions, 'ทดลองฟัง', async () => {
                    const response = await request('editorial_speech_preview', {word: item.words}, true);
                    if (typeof response.message !== 'string' || !/^sounds\/[-a-zA-Z0-9/_]+\.mp3$/.test(response.message)) throw new Error('ไม่พบไฟล์เสียง');
                    audio.src = '/workspace/' + response.message;
                    audio.hidden = false;
                    await audio.play();
                });
                if (Number(item.speak_suscess) === 1) {
                    addButton(actions, 'โต้แย้งคำอ่าน', () => {
                        selected = item;
                        get('dispute-word').textContent = `${item.words} · ${item.words_speak}`;
                        get('reason').value = get('dispute-status').textContent = '';
                        dialog.showModal();
                        get('reason').focus();
                    });
                } else if (panel.dataset.canConfirm !== '1') {
                    actions.append(`ยืนยันแล้ว ${item.words_comfirm ?? 0} คน (ต้องได้รับสิทธิ์ยืนยันคำอ่าน)`);
                } else {
                    addButton(actions, 'ยืนยันคำอ่าน', async () => {
                        const response = await request('editorial_speech_confirm', {word: item.words, reading: item.words_speak}, true);
                        await load(page);
                        status.textContent = response.message;
                    });
                    actions.append(`ยืนยันแล้ว ${item.words_comfirm ?? 0} คน`);
                }
            }
            window.tri91ListPager.render('speech-community-pager', result, load);
            status.textContent = result.data.length ? '' : 'ไม่พบรายการตามตัวกรอง';
        } catch (error) {
            if (id === requestId) {
                get('rows').replaceChildren();
                get('pager').replaceChildren();
                status.textContent = error.message;
            }
        }
    }

    function applyFilters() {
        filters = {};
        new FormData(filterForm).forEach((value, name) => {
            if (value.trim()) filters[name] = value.trim();
        });
        load();
    }
    filterForm.onsubmit = event => { event.preventDefault(); applyFilters(); };
    filterForm.onreset = event => {
        event.preventDefault();
        for (const field of filterForm.elements) {
            if (field.name) field.value = field.name === 'status' ? 'pending' : '';
        }
        applyFilters();
    };
    get('state').onchange = applyFilters;
    window.tri91ListPager.bindSort('speech-community-rows', ['word', 'reading', 'reporter', 'note'], () => load(1));
    get('cancel').onclick = () => dialog.close();
    get('dispute-form').onsubmit = async event => {
        event.preventDefault();
        if (!selected) return;
        const button = get('submit');
        button.disabled = true;
        try {
            const result = await request('editorial_speech_dispute', {word: selected.words, reading: selected.words_speak, reason: get('reason').value}, true);
            dialog.close();
            status.textContent = result.message;
        } catch (error) {
            get('dispute-status').textContent = error.message;
        } finally {
            button.disabled = false;
        }
    };
    document.getElementById('member-main').addEventListener('panelchange', event => {
        if (event.detail.id === 'member-speech' && requestId === 0) load();
    });
    if (location.hash === '#member-speech' && requestId === 0) load();
})();
