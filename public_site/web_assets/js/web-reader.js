$(function () {
    const reader = document.querySelector('.reader-main');
    const response = document.getElementById('response');
    const previousButton = document.getElementById('more-data-back');
    const nextButton = document.getElementById('more-data-next');
    const retryButton = document.getElementById('reader-retry');
    const bottomControls = document.getElementById('reader-after');
    const topStatus = document.getElementById('reader-top-status');
    const bottomStatus = document.getElementById('reader-bottom-status');
    const lineButton = document.getElementById('hide_line');
    const { book, pageSub, line, keyword } = reader.dataset;
    const startingPage = Number(reader.dataset.page);
    const pageLimit = Number(reader.dataset.lastPage);
    const batchSize = Number(reader.dataset.pageCount);
    let firstPage = startingPage;
    let lastPage = 0;
    let hasIntroduction = false;
    let isLoading = false;
    // จำนวนหน้าที่ tripitaka91.php ส่งมากับ HTML แล้ว (layout จอกว้าง)
    const serverPages = Number(reader.dataset.initialPages) || 0;

    function updateControls() {
        previousButton.hidden = lastPage === 0 || hasIntroduction;
        previousButton.textContent = firstPage === 1
            ? 'แสดงคำนำ'
            : 'แสดงเพิ่มเติม หน้าที่ ' + (firstPage - 1);
        bottomControls.hidden = lastPage === 0;
        nextButton.hidden = lastPage >= pageLimit;

        const nextPage = lastPage + 1;
        const endPage = Math.min(lastPage + batchSize, pageLimit);
        nextButton.textContent = 'อ่านต่อ หน้าที่ ' + (nextPage === endPage ? nextPage : nextPage + '–' + endPage);
    }

    function announce(status, message, visible, isError = false) {
        status.classList.toggle('sr-only', !visible);
        status.classList.toggle('reader-status-error', isError);
        status.textContent = message;
    }

    function jumpToReferencedLine() {
        if (Number(line) > 0 && response.classList.contains('reader-flow')) {
            const match = response.querySelector('.reading-block > .badge-warning1');
            if (match) {
                match.scrollIntoView({ block: 'center' });
                return;
            }
        }
        const lineAnchor = Number(line) > 18 ? 'bottom' : Number(line) > 8 ? 'middle' : '';
        const urlAnchor = window.location.hash.slice(1);
        const anchor = ['middle', 'bottom'].includes(urlAnchor) ? urlAnchor : lineAnchor;
        if (!anchor) {
            return;
        }
        const target = response.querySelector('#' + anchor);
        if (target) {
            history.replaceState(null, '', '#' + anchor);
            target.scrollIntoView({ block: 'start' });
        }
    }

    function requestPages(page, count, referenced) {
        return $.ajax({
            url: '/tri91_process.php', method: 'POST', dataType: 'text', timeout: 30000,
            data: {
                book_id: book, book_page: page, book_page_sub: referenced ? pageSub : '',
                book_line: referenced ? line : 0, book_pageMax: pageLimit, row_count: count,
                keyword, screen: window.innerWidth <= 600 ? 1 : 0, screen_width: window.innerWidth
            }
        });
    }

    function loadPages(direction) {
        const initial = direction === 'initial';
        const previous = direction === 'previous';
        const page = initial ? startingPage : previous ? firstPage - 1 : lastPage + 1;
        if (isLoading || pageLimit < 1 || page > pageLimit || (previous && hasIntroduction)) {
            return;
        }

        const status = initial || previous ? topStatus : bottomStatus;
        const activeButton = initial ? null : previous ? previousButton : nextButton;
        const count = previous ? 1 : Math.min(batchSize, pageLimit - page + 1);
        let succeeded = false;
        let scrollPosition = null;

        function showError() {
            // จอแคบโหลด layout มือถือไม่สำเร็จ: ใช้เนื้อความจาก HTML ต่อไปแทนการแสดงหน้าว่าง
            if (initial && serverPages > 0 && lastPage === 0) {
                lastPage = startingPage + serverPages - 1;
                succeeded = true; // ให้ .always() เลื่อนไปบรรทัดที่อ้างเหมือนโหลดสำเร็จ
                announce(status, '', false);
                return;
            }
            announce(status, 'โหลดเนื้อหาไม่สำเร็จ กรุณาลองใหม่', true, true);
            retryButton.hidden = !initial;
        }

        isLoading = true;
        retryButton.hidden = true;
        response.setAttribute('aria-busy', 'true');
        [previousButton, nextButton].forEach(button => button.setAttribute('aria-disabled', 'true'));
        if (activeButton) {
            activeButton.textContent = 'กำลังโหลด…';
        }
        announce(status, 'กำลังโหลด…', initial);

        requestPages(page, count, initial).done(function (html) {
            if (!html.trim()) {
                showError();
                return;
            }

            if (initial) {
                response.innerHTML = html;
                lastPage = page + count - 1;
            } else if (previous) {
                response.insertAdjacentHTML('afterbegin', html);
                firstPage = page;
                hasIntroduction = page === 0;
            } else {
                scrollPosition = window.scrollY;
                response.insertAdjacentHTML('beforeend', html);
                lastPage = page + count - 1;
            }
            succeeded = true;
            announce(status, previous && page === 0 ? 'โหลดคำนำแล้ว' : 'โหลดเนื้อหาแล้ว', false);
        }).fail(showError).always(function () {
            isLoading = false;
            response.removeAttribute('aria-busy');
            [previousButton, nextButton].forEach(button => button.removeAttribute('aria-disabled'));
            updateControls();

            if (succeeded && initial) {
                jumpToReferencedLine();
            } else if (succeeded && previous) {
                reader.scrollIntoView({ block: 'start' });
            } else if (scrollPosition !== null) {
                window.scrollTo(window.scrollX, scrollPosition);
            }
        });
    }

    // หน้าที่อัปเดตแล้วหลังผู้ใช้แจ้งคำผิด — ผล loadServerPageReports ที่มาช้ากว่า (ข้อมูลเก่ากว่า) ต้องไม่ทับ
    const refreshedPages = new Set();

    function caretAt(x, y) {
        if (document.caretPositionFromPoint) {
            const position = document.caretPositionFromPoint(x, y);
            return position && { node: position.offsetNode, offset: position.offset };
        }
        const range = document.caretRangeFromPoint && document.caretRangeFromPoint(x, y);
        return range && { node: range.startContainer, offset: range.startOffset };
    }

    function textTop(node, offset) {
        const range = document.createRange();
        range.setStart(node, offset);
        range.setEnd(node, Math.min(offset + 1, node.length));
        const rect = range.getClientRects()[0] || range.getBoundingClientRect();
        return rect.top;
    }

    // จำตำแหน่งตัวอักษรที่อยู่ขอบบนจอ (นับเป็นลำดับตัวอักษรในเนื้อหาของหน้านั้น) ไว้ก่อนแทนเนื้อหา
    // ไอคอนรายงานไม่มีข้อความ ลำดับตัวอักษรจึงตรงกันทั้งก่อนและหลังแทน
    function anchorFor(node, offset) {
        let container = node.parentElement;
        while (container && container.parentElement !== response) container = container.parentElement;
        const title = container && container.previousElementSibling;
        const page = title && title.classList.contains('reader-page-title')
            ? title.querySelector('.page-actions')?.dataset.page : null;
        if (!page) return null;
        const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
        let index = 0;
        while (walker.nextNode() && walker.currentNode !== node) index += walker.currentNode.length;
        return { page, index: index + offset, top: textTop(node, offset) };
    }

    function captureTextAnchor() {
        // บรรทัดที่ลิงก์อ้างถึง (ไฮไลต์) ถ้าอยู่บนจอ คือสิ่งที่ผู้ใช้กำลังดู จึงตรึงไว้ก่อน
        const highlight = response.querySelector('.badge-warning1');
        const highlightText = highlight && document.createTreeWalker(highlight, NodeFilter.SHOW_TEXT).nextNode();
        if (highlightText) {
            const top = textTop(highlightText, 0);
            if (top >= 0 && top < window.innerHeight) {
                const anchor = anchorFor(highlightText, 0);
                if (anchor) return anchor;
            }
        }
        const rect = response.getBoundingClientRect();
        // เริ่มใต้แถบเมนู (.site-nav ติดขอบบน) ไม่อย่างนั้นจุดที่หาเจอเป็นเมนู ไม่ใช่เนื้อความ
        const navBottom = Math.max(0, document.querySelector('.site-nav')?.getBoundingClientRect().bottom || 0);
        const y = Math.min(Math.max(rect.top + 2, navBottom + 8), window.innerHeight - 2);
        for (let x = rect.left + 8; x < rect.right; x += 16) {
            const caret = caretAt(x, y);
            if (!caret || caret.node.nodeType !== Node.TEXT_NODE || !response.contains(caret.node)) continue;
            const anchor = anchorFor(caret.node, caret.offset);
            if (anchor) return anchor;
        }
        return null;
    }

    function restoreTextAnchor(anchor) {
        const title = response.querySelector('.reader-page-title .page-actions[data-page="' + anchor.page + '"]')
            ?.closest('.reader-page-title');
        const container = title && title.nextElementSibling;
        if (!container) return;
        const walker = document.createTreeWalker(container, NodeFilter.SHOW_TEXT);
        let remaining = anchor.index;
        // < (ไม่ใช่ <=): ตำแหน่งที่ตรงกับรอยต่อระหว่าง text node ต้องได้ต้น node ถัดไป ไม่ใช่ท้าย node ก่อนหน้า
        // ซึ่งอาจอยู่คนละบรรทัด (เช่นก่อนไอคอนที่เพิ่งแทรกหน้าบรรทัดที่ไฮไลต์)
        while (walker.nextNode()) {
            const node = walker.currentNode;
            if (remaining < node.length) {
                window.scrollBy(0, textTop(node, remaining) - anchor.top);
                return;
            }
            remaining -= node.length;
        }
    }

    // หน้าที่ tripitaka91.php ส่งมากับ HTML ไม่มีรายงานคำผิด (มีชื่อจริงผู้แจ้ง ไม่ให้ bot เก็บ)
    // ดึงหน้าเดิมผ่าน AJAX แล้วแทนเฉพาะเนื้อหาของแต่ละหน้า (หัวกล่องและหน้าที่ผู้ใช้โหลดเพิ่มไม่ถูกแตะ)
    // โหมดต้นฉบับไอคอนอยู่ที่ขอบ (position:absolute) หน้าไม่ขยับ แต่โหมดอ่านสบายไอคอนอยู่ในบรรทัด
    // ข้อความจึงไหลใหม่ — ตรึงตัวอักษรที่ขอบบนจอไว้ที่ตำแหน่งเดิม (ปิด scroll anchoring ของเบราว์เซอร์
    // ระหว่างนี้ ไม่ให้ชดเชยซ้ำ)
    function loadServerPageReports() {
        requestPages(startingPage, serverPages, true).done(html => {
            const fragment = new DOMParser().parseFromString(html, 'text/html');
            const swaps = [];
            fragment.querySelectorAll('.reader-page-title').forEach(title => {
                const page = title.querySelector('.page-actions')?.dataset.page;
                const fresh = title.nextElementSibling;
                const current = response.querySelector('.reader-page-title .page-actions[data-page="' + page + '"]')
                    ?.closest('.reader-page-title')?.nextElementSibling;
                if (page && fresh && current && !current.classList.contains('reader-page-title') && !refreshedPages.has(page)) {
                    swaps.push([current, fresh]);
                }
            });
            if (!swaps.length) return;
            const anchor = response.classList.contains('reader-flow') ? captureTextAnchor() : null;
            response.style.overflowAnchor = 'none';
            swaps.forEach(([current, fresh]) => current.replaceWith(fresh));
            if (anchor) restoreTextAnchor(anchor);
            requestAnimationFrame(() => { response.style.overflowAnchor = ''; });
        });
    }

    reader.addEventListener('reader-reported', event => {
        const { trigger, done } = event.detail;
        const page = Number(trigger.dataset.page);
        requestPages(page, 1, page === startingPage).done(html => {
            const fragment = new DOMParser().parseFromString(html, 'text/html');
            const content = fragment.querySelector('.reader-page-title')?.nextElementSibling;
            const old = trigger.closest('.reader-page-title').nextElementSibling;
            if (!content || !old || !content.querySelector('.showCorrect')) return done(false);
            old.replaceWith(content);
            refreshedPages.add(String(page));
            done(true);
        }).fail(() => done(false));
    });

    if (pageLimit > 0) {
        // ลิงก์หน้าก่อน/ถัดไปใน HTML มีไว้ให้ bot และกรณี JavaScript ไม่ทำงาน ปุ่มด้านบนทำหน้าที่แทนแล้ว
        document.querySelectorAll('.reader-page-links').forEach(nav => { nav.hidden = true; });
        lineButton.addEventListener('click', function () {
            const visible = response.classList.toggle('reader-show-lines');
            lineButton.setAttribute('aria-pressed', String(visible));
            lineButton.title = visible ? 'ซ่อนเลขบรรทัด' : 'แสดงเลขบรรทัด';
            lineButton.setAttribute('aria-label', lineButton.title);
        });
        previousButton.addEventListener('click', () => loadPages('previous'));
        nextButton.addEventListener('click', () => loadPages('next'));
        retryButton.addEventListener('click', () => loadPages('initial'));
        // tripitaka91.php ส่งหน้าแรกมากับ HTML แล้วด้วย layout จอกว้าง (screen=0) ใช้ต่อได้เลย
        // ถ้าจอกว้างกว่า 600px (ขนาดตัวอักษร 25px ช่วง 601-767px ทำด้วย CSS ใน web-reader.css)
        // จอ ≤600px ใช้ layout มือถือ (screen=1) ที่ต่างกันจริง จึงโหลดใหม่
        if (serverPages > 0 && window.innerWidth > 600) {
            lastPage = startingPage + serverPages - 1;
            updateControls();
            jumpToReferencedLine();
            loadServerPageReports();
        } else {
            loadPages('initial');
        }
    }

    $.ajax({
        url: '/hitstats.php',
        method: 'POST',
        dataType: 'text'
    }).done(function (result) {
        $('#showHitStats').html(result);
    });
});
