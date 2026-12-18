(() => {
    const reader = document.querySelector('.reader-main');
    if (!reader) return;
    const book = reader.dataset.book;
    const menu = document.getElementById('report-options');
    const dialog = document.getElementById('reader-report');
    const form = dialog.querySelector('form');
    const submit = form.querySelector('[type=submit]');
    const fields = document.getElementById('report-fields');
    const hint = document.getElementById('report-hint');
    const feedback = document.getElementById('report-feedback');
    const count = document.getElementById('report-count');
    const toast = document.getElementById('report-toast');
    const api = '/workspace/member_api.php?action=';
    let trigger, page, speech, csrf, saving, timer, request;

    function closeMenu() {
        menu.hidden = true;
        trigger?.setAttribute('aria-expanded', 'false');
    }

    document.addEventListener('click', e => {
        const button = e.target.closest('.page-actions');
        if (menu.contains(e.target)) return;
        const toggleOff = trigger === button && !menu.hidden;
        closeMenu();
        if (!button || toggleOff) return;
        trigger = button;
        trigger.setAttribute('aria-expanded', 'true');
        menu.hidden = false;
        const rect = button.getBoundingClientRect();
        menu.style.left = Math.max(8, rect.right - menu.offsetWidth) + 'px';
        const above = rect.bottom + menu.offsetHeight + 12 > innerHeight;
        menu.style.top = Math.max(6, above ? rect.top - menu.offsetHeight - 6 : rect.bottom + 6) + 'px';
        menu.querySelector('button').focus({preventScroll: true});
    });
    document.addEventListener('keydown', e => {
        if (!menu.hidden && e.key === 'Escape') {
            closeMenu();
            trigger.focus();
        }
    });
    document.addEventListener('focusin', e => {
        if (!menu.hidden && !menu.contains(e.target) && e.target !== trigger) closeMenu();
    });
    window.addEventListener('resize', closeMenu);
    window.addEventListener('scroll', closeMenu, {passive: true});

    function add(parent, tag, text) {
        const node = document.createElement(tag);
        node.textContent = text;
        parent.append(node);
        return node;
    }

    function input(parent, name, title, max = 100) {
        const field = add(add(parent, 'label', title), 'input', '');
        field.name = name;
        field.maxLength = max;
        field.autocomplete = 'off';
        field.addEventListener('input', () => field.setCustomValidity(''));
        return field;
    }

    let communityEnabled=false;
    function renderLine(row) {
        const card = add(fields, 'details', '');
        const summary = add(card, 'summary', '');
        const title = row.sub ? 'หน้า ' + page + row.sub + ' · ' : '';
        add(summary, 'strong', title + 'บรรทัดที่ ' + row.line);
        const status = add(summary, 'small', row.reports.length ? (row.fixed ? 'แก้ไขแล้ว' : 'แจ้งแล้ว') : '');
        add(summary, 'span', row.text);
        if (communityEnabled) {
            const historyLink = add(card, 'a', 'ประวัติ · อภิปราย · หลักฐาน');
            historyLink.href = '/member?' + new URLSearchParams({book, page, page_sub: row.sub, line: row.line}) + '#member-community';
            historyLink.target = '_blank';
            historyLink.rel = 'noopener';
            add(card, 'br', '');
        }
        if (row.reports.length) {
            row.reports.forEach(pair => add(card, 'p', pair.join(' → ')));
            const params = new URLSearchParams({dispute_book: book, dispute_page: page,
                dispute_page_sub: row.sub, dispute_line: row.line, proposal: row.fixed ? 0 : 1});
            const link = add(card, 'a', row.fixed ? 'แจ้งข้อโต้แย้งการแก้ไข' : 'ตรวจและเสนอคำแก้');
            link.href = '/member?' + params + (row.fixed ? '#member-applied' : '#member-proposal-queue');
            link.target = '_blank';
            link.rel = 'noopener';
            return;
        }
        const pair = add(card, 'div', '');
        const incorrect = input(pair, 'incorrect', 'คำที่น่าจะผิด');
        const correct = input(pair, 'correct', 'คำที่น่าจะถูก');
        const comment = input(card, 'comment', 'หมายเหตุ (ถ้ามี)', 250);
        card.entry = {row, incorrect, correct, comment};
        card.addEventListener('input', () => {
            incorrect.setCustomValidity('');
            correct.setCustomValidity('');
            const active = [incorrect, correct, comment].some(field => field.value.trim());
            card.classList.toggle('has-report', active);
            status.textContent = active ? 'เลือกแล้ว' : '';
            const size = fields.querySelectorAll('.has-report').length;
            count.textContent = size ? size + ' บรรทัด' : '';
            submit.disabled = !size || saving;
        });
    }

    async function call(action, options) {
        const response = await fetch(api + action, options);
        if (response.status === 401) {
            feedback.textContent = 'กรุณาเข้าสู่ระบบสมาชิกก่อนส่งคำแจ้ง ';
            const login = add(feedback, 'a', 'เข้าสู่ระบบ');
            login.href = '/login';
            login.target = '_blank';
            login.rel = 'noopener';
            const retry = add(feedback, 'button', 'เข้าสู่ระบบแล้ว');
            retry.type = 'button';
            retry.onclick = () => load(true);
            return null;
        }
        if (!response.ok) throw Error();
        const data = await response.json();
        if (!data.success) {
            feedback.textContent = data.message || 'ส่งคำแจ้งไม่สำเร็จ';
            return null;
        }
        return data;
    }

    async function load(retry = false) {
        request?.abort();
        request = new AbortController();
        const {signal} = request;
        const keep = retry && fields.childElementCount > 0;
        feedback.textContent = 'กำลังโหลด…';
        submit.hidden = true;
        try {
            const query = speech || keep ? '' : '&book=' + book + '&page=' + page;
            const data = await call('reader_reports' + query, {signal});
            if (signal.aborted) return;
            if (!data) {
                hint.textContent = 'หลังเข้าสู่ระบบในแท็บใหม่ ให้กลับมาที่หน้านี้';
                return;
            }
            csrf = data.csrf;
            communityEnabled=data.community===true;
            feedback.textContent = '';
            hint.textContent = speech ? 'ระบุคำต้นฉบับและวิธีอ่านที่ต้องการเสนอ' : 'เลือกบรรทัดเพื่อแจ้งคำผิด เลือกได้มากกว่าหนึ่งบรรทัด';
            if (!keep && speech) {
                input(fields, 'words', 'คำต้นฉบับ').required = true;
                input(fields, 'words_speak', 'คำอ่านที่เสนอ').required = true;
                input(fields, 'comments', 'หมายเหตุ', 250).value = 'เล่ม ' + book + ' หน้า ' + page;
            } else if (!keep) {
                data.lines.forEach(renderLine);
                if (!data.lines.length) hint.textContent = 'หน้านี้ไม่มีบรรทัดที่แจ้งได้';
            }
            submit.hidden = !speech && !fields.querySelector('input');
            submit.disabled = !speech && !fields.querySelector('.has-report');
        } catch (error) {
            if (!signal.aborted) feedback.textContent = 'โหลดข้อมูลไม่สำเร็จ กรุณาปิดแล้วลองใหม่';
        }
    }

    menu.addEventListener('click', e => {
        const option = e.target.closest('button');
        if (!option) return;
        closeMenu();
        trigger.focus({preventScroll: true});
        page = trigger.dataset.page;
        speech = option.dataset.report === 'speech';
        dialog.querySelector('header > i').className = option.querySelector('i').className;
        document.getElementById('report-title').textContent = option.textContent;
        document.getElementById('report-position').textContent = 'เล่ม ' + book + '  ·  หน้าที่ ' + page;
        hint.textContent = count.textContent = '';
        fields.replaceChildren();
        dialog.showModal();
        dialog.querySelector('.report-scroll').scrollTop = 0;
        load();
    });

    dialog.addEventListener('cancel', e => { if (saving) e.preventDefault(); });
    dialog.addEventListener('close', () => request?.abort());
    dialog.querySelectorAll('.report-close').forEach(button => button.onclick = () => dialog.close());

    function notify(text) {
        clearTimeout(timer);
        toast.textContent = text;
        toast.hidden = false;
        timer = setTimeout(() => toast.hidden = true, 4500);
    }

    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (saving || submit.hidden || submit.disabled) return;
        const body = new URLSearchParams({book, page, csrf_token: csrf});
        if (speech) {
            new FormData(form).forEach((value, key) => body.set(key, value.trim()));
        } else {
            const items = [];
            for (const card of fields.querySelectorAll('.has-report')) {
                const {row, incorrect, correct, comment} = card.entry;
                const from = incorrect.value.trim(), to = correct.value.trim();
                if (!from || !row.text.includes(from) || !to || from === to) {
                    card.open = true;
                    const field = !from || !row.text.includes(from) ? incorrect : correct;
                    field.setCustomValidity(field === incorrect ? 'กรอกคำตามต้นฉบับในบรรทัดนี้' : 'กรอกคำที่ต่างจากคำเดิม');
                    field.reportValidity();
                    return;
                }
                items.push({line: row.line, sub: row.sub, revision: row.revision, incorrect: from,
                    correct: to, comment: comment.value.trim()});
            }
            body.set('items', JSON.stringify(items));
        }
        feedback.textContent = 'กำลังส่งคำแจ้ง…';
        fields.inert = true;
        saving = true;
        form.querySelectorAll('button').forEach(button => button.disabled = true);
        try {
            const result = await call(speech ? 'submit_speech' : 'submit_reader_reports', {
                method: 'POST', body, signal: AbortSignal.timeout(30000)
            });
            if (!result) return;
            dialog.close();
            notify(speech ? 'ส่งคำอ่านให้ตรวจสอบแล้ว' : 'ส่งคำแจ้งให้ตรวจสอบแล้ว');
            if (!speech) reader.dispatchEvent(new CustomEvent('reader-reported', {detail: {
                trigger, done: ok => { if (!ok) notify('บันทึกแล้ว กรุณาโหลดหน้าใหม่เพื่อดูสถานะ'); }
            }}));
        } catch {
            feedback.textContent = 'ไม่สามารถยืนยันผลการส่งได้ กรุณาตรวจสอบรายการอีกครั้ง';
        } finally {
            fields.inert = false;
            saving = false;
            form.querySelectorAll('button').forEach(button => button.disabled = false);
        }
    });
})();
