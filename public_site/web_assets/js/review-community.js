(() => {
    const panel = document.getElementById('member-community');
    const root = document.getElementById('review-community');
    const types = {"apply":"อนุมัติ","revert":"ย้อนกลับ","report":"แจ้งคำผิด","proposal":"เสนอคำแก้","confirm":"ยืนยัน","dispute":"เปิดข้อโต้แย้ง","accepted":"รับข้อโต้แย้ง","rejected":"ปิดข้อโต้แย้ง","comment":"อภิปราย","request":"ขอผู้เชี่ยวชาญตรวจ","reference":"หลักฐาน","verdict":"ความเห็นผู้เชี่ยวชาญ","withdraw":"ถอนคำขอตรวจ"};
    const categories = {"ocr":"อักษรตกจาก OCR","marks":"สระหรือวรรณยุกต์","space":"เว้นวรรค","old":"สะกดแบบเดิม","pali":"ศัพท์บาลี","missing":"ข้อความตกหล่น","meaning":"อาจเปลี่ยนความหมาย","other":"ทั่วไป"};
    const params = new URLSearchParams(location.search);
    const position = e => ({book:e.book, page:e.page, page_sub:e.page_sub, line:e.line});
    const label = e => 'เล่ม ' + e.book + ' หน้า ' + e.page + e.page_sub + (Number(e.line) ? ' บรรทัด ' + e.line : '');
    function add(parent, tag, text='') {
        const el = document.createElement(tag);
        el.textContent = text;
        parent.append(el);
        return el;
    }
    function button(parent, text, action) {
        const el = add(parent,'button',text);
        el.type = 'button';
        el.className = 'btn btn-default';
        el.onclick = action;
        return el;
    }
    function select(parent, title, choices) {
        const el = add(add(parent,'label',title),'select');
        for (const [key,value] of Object.entries(choices)) add(el,'option',value).value = key;
        return el;
    }
    const nav = add(root,'nav');
    nav.setAttribute('aria-label','การตรวจชำระ');
    const inbox=button(nav,'แจ้งเตือนและติดตาม',()=>load('inbox'));
    const queue=button(nav,'รอผู้เชี่ยวชาญ',()=>load('queue'));
    const form = add(root,'form');
    for (const [name,title] of Object.entries({book:'เล่ม',page:'หน้า',page_sub:'หน้าย่อย',line:'บรรทัด'})) {
        const field = add(add(form,'label',title),'input');
        field.name = name;
        field.value = params.get(name) || '';
        field.size = 4;
        field.maxLength = name==='page_sub' ? 1 : 5;
        field.required = name!=='page_sub';
        if (field.required) field.inputMode='numeric';
    }
    const submit = add(form,'button','เปิดประวัติ');
    submit.className='btn btn-primary';
    form.onsubmit = e => { e.preventDefault(); load('line', Object.fromEntries(new FormData(form))); };
    const status = add(root,'p');
    status.setAttribute('role','status');
    const view = add(root,'div');
    let busy=false, started=false;
    async function api(data) {
        const response = await fetch('/workspace/member_api.php', {method:'POST',
            body:new URLSearchParams({...data,action:'community',csrf_token:panel.dataset.csrf})});
        const json = await response.json();
        if (!json.success) throw Error(json.message || 'โหลดข้อมูลไม่สำเร็จ');
        return json;
    }
    async function load(op, p={}, mutation=null, offset=0) {
        if (busy) return;
        busy=true;
        started=true;
        status.textContent='กำลังโหลด…';
        try {
            if (mutation) await api(mutation);
            const data = await api({op,...p,offset});
            view.replaceChildren();
            inbox.setAttribute('aria-pressed',op==='inbox');
            queue.setAttribute('aria-pressed',op==='queue');
            status.textContent='';
            if (op==='line') {
                for (const [name,value] of Object.entries(p)) form.elements.namedItem(name).value=value;
                lineView(p,data);
            } else {
                if (op==='inbox') {
                    add(view,'h3','การมีส่วนร่วมของฉัน');
                    const stats=add(view,'div');
                    stats.className='review-stats';
                    for (const [k,v] of Object.entries(data.stats)) {
                        const item=add(stats,'span',types[k]);
                        add(item,'strong',v);
                    }
                    if(!stats.childElementCount) add(view,'p','ยังไม่มีข้อมูลการมีส่วนร่วม').className='review-empty';
                    add(view,'h3','กำลังติดตาม');
                    if(!data.watches.length) add(view,'p','เปิดประวัติด้านบนเพื่อเลือกติดตามบรรทัดหรือหน้า').className='review-empty';
                    for (const w of data.watches) {
                        const row=add(view,'div');
                        row.className='review-watch';
                        add(row,'span',label(w));
                        if (Number(w.line)) button(row,'เปิด',()=>load('line',position(w)));
                        button(row,'เลิกติดตาม',()=>load(op,{}, {...position(w),op:'unwatch',scope:Number(w.line)?'line':'page'}));
                    }
                }
                add(view,'h3',op==='inbox'?'แจ้งเตือนที่ยังไม่ได้อ่าน':'รอผู้เชี่ยวชาญ');
                for (const e of data.events) {
                    const row=add(view,'article');
                    button(row,label(e),()=>load('line',position(e),op==='inbox'?{op:'seen',id:e.id}:null));
                    add(row,'p',e.happened+' · '+types[e.kind]+' '+(e.body||''));
                }
                if (!data.events.length) add(view,'p',op==='inbox'?'อ่านการแจ้งเตือนครบแล้ว':'ไม่มีคำขอที่รอตรวจ').className='review-empty';
                if (offset) button(view,'ก่อนหน้า',()=>load(op,{},null,offset-40));
                if (data.more) button(view,'ถัดไป',()=>load(op,{},null,offset+40));
            }
        } catch (e) {status.textContent=e.message;}
        finally {busy=false;}
    }
    function compare(parent, versions) {
        if (versions.length<2) return;
        const box=add(parent,'details');
        add(box,'summary','เปรียบเทียบเวอร์ชัน');
        const options=Object.fromEntries(versions.map(([name],i)=>[i,name]));
        const from=select(box,'จาก ',options), to=select(box,'ถึง ',options);
        from.value='2';
        const output=add(box,'div');
        function render() {
            output.replaceChildren();
            const split=s=>Intl.Segmenter ? Array.from(new Intl.Segmenter('th',{granularity:'grapheme'}).segment(s),v=>v.segment) : Array.from(s);
            const a=split(versions[from.value][1]), b=split(versions[to.value][1]);
            let i=0,j=0;
            while(i<a.length && a[i]===b[i]) i++;
            while(j<Math.min(a.length,b.length)-i && a.at(-j-1)===b.at(-j-1)) j++;
            for (const [parts,tag] of [[a,'del'],[b,'ins']]) {
                const row=add(output,'p',parts.slice(0,i).join(''));
                add(row,tag,parts.slice(i,parts.length-j).join(''));
                row.append(parts.slice(parts.length-j).join(''));
            }
            if(i===a.length && i===b.length) add(output,'small','ข้อความเหมือนกัน');
        }
        from.onchange=to.onchange=render;
        box.ontoggle=()=>{if(box.open) render();};
    }
    function lineView(p,data) {
        const save=changes=>load('line',p,{...p,...changes});
        const passage=add(view,'section');
        passage.className='review-passage';
        add(passage,'h3',label(p));
        add(passage,'blockquote',data.text);
        const tools=add(passage,'div');
        for (const [scope,title,on] of [['line','บรรทัด',data.watchLine],['page','หน้า',data.watchPage]]) {
            button(tools,(on?'เลิกติดตาม':'ติดตาม')+title,()=>save({op:on?'unwatch':'watch',scope})).setAttribute('aria-pressed',on);
        }
        const versions=[['ปัจจุบัน',data.text]];
        for(const e of data.events) if(['apply','revert'].includes(e.kind)) {
            versions.push(['หลัง #'+e.id,e.body],['ก่อน #'+e.id,e.previous_text]);
        }
        compare(view,versions);
        const editor=add(view,'details');
        editor.className='review-editor';
        add(editor,'summary','อภิปรายหรือเพิ่มหลักฐาน');
        const compose=add(editor,'div');
        const reply=add(compose,'strong');
        const kind=select(compose,'รายการ ',{comment:types.comment,reference:types.reference,request:types.request});
        const category=select(compose,'ประเภท ',{other:'ทั่วไป',...categories});
        const body=add(compose,'textarea');
        body.setAttribute('aria-label','ข้อความอภิปรายหรือหลักฐาน');
        body.placeholder='เหตุผลหรือแหล่งอ้างอิงที่สมาชิกทุกคนอ่านได้ ระบุฉบับ เล่ม หน้า และบรรทัด';
        body.maxLength=2000;
        body.className='form-control';
        const url=add(compose,'input');
        url.setAttribute('aria-label','ลิงก์หลักฐาน');
        url.placeholder='https://… ลิงก์หลักฐาน (ถ้ามี)';
        url.className='form-control';
        url.hidden=true;
        const sources=add(compose,'div');
        sources.hidden=true;
        const fields={};
        for(const [name,title] of Object.entries({title:'ชื่อหนังสือ',edition:'ฉบับ',publisher:'สำนักพิมพ์',published_year:'ปีพิมพ์',citation:'เล่ม หน้า บรรทัด',excerpt:'ข้อความจากต้นฉบับ'})) {
            const field=add(sources,'input');
            field.className='form-control';
            field.placeholder=title+' (ถ้ามี)';
            field.setAttribute('aria-label',title);
            field.maxLength=({edition:150,publisher:200,published_year:30,excerpt:2000})[name]||250;
            fields[name]=field;
        }
        kind.onchange=()=>sources.hidden=url.hidden=kind.value!=='reference';
        let id='',verdict=false;
        button(compose,'ส่ง',()=>{
            const extra=sources.hidden?{}:Object.fromEntries(Object.entries(fields).map(([k,f])=>[k,f.value]));
            save({op:verdict?'verdict':kind.value,category:category.value,body:body.value,url:url.hidden?'':url.value,id,...extra});
        }).className='btn btn-primary';
        const cancel=button(compose,'ยกเลิกการตอบ',()=>target(null));
        cancel.hidden=true;
        function target(e,review=false) {
            verdict=review;
            id=e?.id||'';
            reply.textContent=e?(review?'ความเห็นผู้เชี่ยวชาญ #':'ตอบ #')+id+' ':'';
            cancel.hidden=!e;
            kind.disabled=review;
            kind.value='comment';
            kind.onchange();
            category.value=e?.category||'other';
            editor.open=true;
            body.focus();
        }
        const header=add(view,'div');
        header.className='review-heading';
        const heading=add(header,'h3');
        const filter=select(header,'แสดง ',{all:'ทุกเหตุการณ์',history:'ประวัติตัวบท',talk:'อภิปรายและขอตรวจ',reference:'หลักฐาน'});
        const list=add(view,'div');
        list.className='review-timeline';
        filter.onchange=()=>{
            list.replaceChildren();
            for (const e of data.events) {
                const group=e.kind==='reference'?'reference':['request','verdict','comment','withdraw'].includes(e.kind)?'talk':'history';
                if(filter.value!=='all' && filter.value!==group) continue;
                const card=add(list,'article');
                card.dataset.group=group;
                const title=add(card,'header');
                add(title,'strong',types[e.kind]+(e.kind==='request'?({reviewed:' · ตรวจแล้ว',withdrawn:' · ถอนแล้ว'})[e.status]||'':''));
                add(title,'span','#'+e.id+(e.parent_id?' ↳ #'+e.parent_id:''));
                add(title,'time',e.happened);
                add(card,'small',(e.alias_id?'สมาชิก '+e.alias_id:'ระบบ/ไม่ระบุ')+(e.category?' · '+categories[e.category]:''));
                if(e.previous_text!=null) add(card,'del',e.previous_text);
                if(e.body) add(card,'p',e.body);
                if(e.revision_no) add(card,'small','รุ่น '+e.revision_no+' · '+e.source);
                if(e.reason) add(card,'p','เหตุผล · '+e.reason);
                if(e.bibliography) add(card,'p',e.bibliography);
                if(e.url) {
                    const a=add(card,'a',e.url);
                    a.href=e.url; a.target='_blank'; a.rel='noopener noreferrer';
                    if(/\.(jpe?g|png|webp)$/i.test(new URL(e.url).pathname)) {
                        button(card,'เทียบภาพต้นฉบับ',()=>{
                            const pair=add(card,'div',data.text);
                            const img=add(pair,'img');
                            img.referrerPolicy='no-referrer'; img.alt='ภาพจากลิงก์ของสมาชิก'; img.src=e.url;
                        }).addEventListener('click',ev=>ev.target.disabled=true);
                    }
                }
                const actions=add(card,'div');
                actions.className='review-actions';
                button(actions,'ตอบกลับ',()=>target(e));
                for (const [value,title,n] of [[1,'เห็นด้วย',e.agree],[-1,'ไม่เห็นด้วย',e.disagree]]) {
                    const selected=Number(e.mine)===value;
                    button(actions,(selected?'✓ ':'')+title+' '+n,()=>save({op:'vote',id:e.id,value:selected?0:value})).setAttribute('aria-pressed',selected);
                }
                const pending=e.kind==='request' && e.status==='pending';
                if(data.expert && pending) button(actions,'บันทึกผลตรวจ',()=>target(e,true));
                if(pending && (Number(e.own) || data.admin)) button(actions,'ถอนคำขอ',()=>{
                    if(confirm('ถอนคำขอตรวจ #'+e.id+'? ถอนเฉพาะคำขอนี้ หากมีคำขออื่นค้างอยู่ บรรทัดนี้จะยังรอผลตรวจจากผู้เชี่ยวชาญ')) save({op:'withdraw',id:e.id});
                });
            }
            heading.textContent='กิจกรรม · '+list.childElementCount;
            if(!list.childElementCount) add(list,'p','ยังไม่มีรายการในหมวดนี้').className='review-empty';
        };
        filter.onchange();
    }
    document.getElementById('member-main').addEventListener('panelchange',e=>{
        if(e.detail.id==='member-community' && !started) {
            if(params.has('line')) form.requestSubmit();
            else load('inbox');
        }
    });
})();
