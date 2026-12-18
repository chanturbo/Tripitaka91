(() => {
    const get = id => document.getElementById(id);
    const panel = get('panel-editorial');
    const status = get('editorial-status');
    const form = get('editorial-text-form');
    let started = false;

    async function request(action, fields = {}, post = false, member = false) {
        const params = new URLSearchParams({action, ...fields});
        if (post) params.set('csrf_token', panel.dataset.csrf);
        const path = member ? 'workspace/member_api.php' : 'workspace/admin_api.php';
        const response = await fetch(path + (post ? '' : '?' + params), post ? {method: 'POST', body: params} : undefined);
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'ดำเนินการไม่สำเร็จ');
        return result;
    }

    function append(parent, tag, content) {
        const item = document.createElement(tag);
        item.textContent = content;
        parent.appendChild(item);
        return item;
    }
    function button(parent, label, action) {
        const control = append(parent, 'button', label);
        control.type = 'button';
        control.className = 'btn btn-default btn-sm';
        control.onclick = async () => {
            control.disabled = true;
            try { await action(); }
            catch (error) { status.textContent = error.message; }
            finally { control.disabled = false; }
        };
        parent.append(' ');
    }

    function showImpact(parent, impact = {}) {
        const format = rules => Object.entries(rules || {}).map(([word, reading]) => `${word} → ${reading}`).join(', ');
        if (format(impact.lost)) append(parent, 'p', 'กฎคำอ่านที่ใช้ลดลง: ' + format(impact.lost));
        if (format(impact.added)) append(parent, 'p', 'กฎคำอ่านที่ใช้เพิ่มขึ้น: ' + format(impact.added));
        if (impact.unknown?.length) append(parent, 'p', 'คำที่เสนอและยังไม่มีกฎคำอ่านตรงคำ: ' + impact.unknown.join(', '));
    }

    const expertActions = get('review-expert-actions');
    const communityOn = panel.dataset.community === '1';
    if (expertActions) {
        for (const [mode,label] of Object.entries({list:'ดูรายชื่อ',grant:'มอบสิทธิ์',revoke:'ถอนสิทธิ์'})) {
            button(expertActions,label,async()=>{
                const account = get('review-expert-name').value.trim();
                if (mode!=='list' && (!account || !confirm(label+'ผู้เชี่ยวชาญให้บัญชี '+account+'?'))) return;
                const result=await request('review_expert_role',{mode,account,specialty:get('review-specialty').value,expiry:get('review-expiry').value},true);
                get('review-expert-result').textContent='ผู้เชี่ยวชาญปัจจุบัน · '+(result.accounts.join(', ')||'ยังไม่มี');
            });
        }
    }
    form.onsubmit = async event => {
        event.preventDefault();
        status.textContent = 'กำลังโหลด...';
        const result = get('editorial-text-result');
        const isCurrent = window.tri91ListPager.begin('editorial-text-pager');
        result.replaceChildren();
        get('editorial-text-pager').replaceChildren();
        const position = Object.fromEntries(new FormData(form));
        try {
            const {data} = await request('editorial_text_detail', position);
            if (!isCurrent()) return;
            status.textContent = data.proposals.length ? '' : 'ยังไม่มีข้อเสนอแก้เต็มบรรทัด';
            append(result, 'p', 'ตัวบทปัจจุบัน: ' + data.current_text);
            let review,reason;
            if (communityOn) {
            const link=append(result,'a','ดูประวัติ หลักฐาน และผลตรวจของผู้เชี่ยวชาญ');
            link.href='/member?'+new URLSearchParams(position)+'#member-community';
            link.target='_blank';
            link.rel='noopener';
            reason=append(result,'textarea','');
            reason.className='form-control';
            reason.placeholder='เหตุผลการอนุมัติที่สมาชิกจะเห็น (ถ้ามี)';
            reason.maxLength=2000;
            try {
                review = await request('community',{...position,op:'line'},true,true);
            } catch (error) {
                if (!isCurrent()) return;
                append(result,'p','โหลดประวัติไม่ได้ กรุณาตรวจสอบระบบตรวจชำระก่อนดำเนินการ');
            }
            if (!isCurrent()) return;
            }
            const events=review?.events || [];
            const pending=events.some(e=>e.kind==='request' && e.status==='pending');
            if(pending) append(result,'p','ยังมีคำขอตรวจที่ผู้เชี่ยวชาญไม่ได้ตอบ กรุณาตรวจหลักฐานก่อนอนุมัติ');
            for(const e of events.filter(e=>['verdict','reference'].includes(e.kind))) {
                append(result,'p',(e.kind==='reference'?'หลักฐาน · ':'ความเห็นผู้เชี่ยวชาญ · ')+e.body);
            }
            const proposals = append(result, 'div', '');
            window.tri91ListPager.local('editorial-text-pager', Array.from(data.proposals.entries()), rows => {
                proposals.replaceChildren();
                for (const [index, proposal] of rows) {
                    append(proposals, 'p', 'ข้อเสนอ: ' + proposal);
                    showImpact(proposals, data.audio_impact?.[index]);
                    if (data.reports.some(row => row.book_detail_new === proposal && Number(row.book_confirm) >= 1)) {
                        button(proposals, 'อนุมัติข้อเสนอนี้', async () => {
                            if (communityOn && !review && !confirm('โหลดประวัติไม่ได้ ต้องการดำเนินการต่อหรือไม่')) return;
                            if (pending && !confirm('ยังมีคำขอตรวจค้างอยู่ ตรวจสอบหลักฐานแล้วและต้องการอนุมัติหรือไม่')) return;
                            const reply = await request('editorial_text_apply', {...position, proposal, revision: data.revision,reason:reason?.value||''}, true);
                            if (isCurrent()) {
                                result.replaceChildren();
                                get('editorial-text-pager').replaceChildren();
                                status.textContent = reply.message;
                            }
                            await loadAudio();
                        });
                    } else append(proposals, 'p', 'รอสมาชิกยืนยันข้อเสนอนี้');
                }
            });
        } catch (error) { if (isCurrent()) status.textContent = error.message; }
    };

    async function preview(id, version) {
        const result = await request('editorial_speech_preview', {history_id: id, version}, true, true);
        if (typeof result.message !== 'string' || !/^sounds\/[-a-zA-Z0-9/_]+\.mp3$/.test(result.message)) throw new Error('ไม่พบไฟล์เสียง');
        const audio = get('editorial-audio');
        audio.src = '/workspace/' + result.message;
        audio.hidden = false;
        await audio.play();
    }

    async function loadAudio(page = 1) {
        const list = get('editorial-audio-list');
        const isCurrent = window.tri91ListPager.begin('editorial-audio-list-pager');
        try {
            const result = await request('editorial_audio_review_list', {
                page, ...window.tri91ListPager.sortParams('editorial-audio-sort'),
            });
            if (!isCurrent()) return;
            const {data} = result;
            list.replaceChildren();
            window.tri91ListPager.render('editorial-audio-list-pager', result, loadAudio);
            if (!data.length) append(list, 'p', 'ไม่มีรายการรอตรวจเสียง');
            for (const row of data) {
                const entry = append(list, 'section', '');
                entry.className = 'well';
                append(entry, 'h3', `เล่ม ${row.book} หน้า ${row.page}${row.page_sub} บรรทัด ${row.line}`);
                append(entry, 'p', 'ก่อนแก้: ' + row.before_text);
                append(entry, 'p', 'หลังแก้: ' + row.after_text);
                showImpact(entry, row.impact);
                button(entry, 'ฟังก่อนแก้', () => preview(row.id, 'before'));
                button(entry, 'ฟังหลังแก้', () => preview(row.id, 'after'));
                const note = append(entry, 'input', '');
                note.className = 'form-control';
                note.placeholder = 'ผลตรวจเสียง หรือคำที่ยังต้องปรับ';
                note.value = row.review_note || '';
                note.setAttribute('aria-label', 'ผลตรวจเสียง');
                const saveAudioReview = async decision => {
                    if (!note.value.trim()) { note.focus(); throw new Error('กรุณาระบุผลตรวจเสียง'); }
                    const reply = await request('editorial_audio_review_done', {id: row.id, note: note.value, result: decision}, true);
                    status.textContent = reply.message;
                    await loadAudio(result.page);
                };
                button(entry, 'เก็บไว้รอแก้คำอ่าน', () => saveAudioReview('needs_work'));
                button(entry, 'ตรวจเสียงแล้ว', () => saveAudioReview('passed'));
            }
        } catch (error) { if (isCurrent()) list.textContent = error.message; }
    }

    async function loadDisputes(page = 1) {
        const list = get('editorial-speech-disputes');
        const isCurrent = window.tri91ListPager.begin('editorial-speech-disputes-pager');
        try {
            const result = await request('editorial_speech_disputes', {
                page, ...window.tri91ListPager.sortParams('editorial-dispute-sort'),
            });
            if (!isCurrent()) return;
            const {data} = result;
            list.replaceChildren();
            window.tri91ListPager.render('editorial-speech-disputes-pager', result, loadDisputes);
            if (!data.length) append(list, 'p', 'ไม่มีข้อโต้แย้งที่รอตรวจ');
            for (const row of data) {
                const entry = append(list, 'section', '');
                entry.className = 'well';
                append(entry, 'h3', row.words);
                append(entry, 'p', 'คำอ่านที่โต้แย้ง: ' + row.reading);
                append(entry, 'p', `${row.username}: ${row.reason}`);
                const resolve = async decision => {
                    const reply = await request('editorial_speech_resolve', {id: row.id, decision}, true);
                    status.textContent = reply.message;
                    await loadDisputes(result.page);
                };
                if (row.history_id != null && row.applied_before != null) {
                    append(entry, 'p', Number(row.applied_before) ? 'คำอ่านก่อนแก้: ' + row.reading_before : 'ก่อนแก้ใช้คำอ่านปกติของระบบ');
                    button(entry, 'ย้อนคำอ่าน', () => resolve('revert'));
                } else append(entry, 'p', 'ไม่มีประวัติสำหรับย้อนอัตโนมัติ');
                button(entry, 'ปิดข้อโต้แย้ง', () => resolve('reject'));
            }
        } catch (error) { if (isCurrent()) list.textContent = error.message; }
    }

    window.tri91ListPager.bindSortPicker('editorial-audio-sort', () => loadAudio(1), {direction: 'asc'});
    window.tri91ListPager.bindSortPicker('editorial-dispute-sort', () => loadDisputes(1), {direction: 'asc'});

    function start() {
        if (started) return;
        started = true;
        const params = new URLSearchParams(location.search);
        for (const input of form.elements) if (input.name && params.has(input.name)) input.value = params.get(input.name);
        if (params.has('book') && form.checkValidity()) form.requestSubmit();
        loadAudio();
        loadDisputes();
    }
    get('member-main').addEventListener('panelchange', event => { if (event.detail.id === 'panel-editorial') start(); });
    if (location.hash === '#panel-editorial') start();
})();
