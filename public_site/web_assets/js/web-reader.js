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

    reader.addEventListener('reader-reported', event => {
        const { trigger, done } = event.detail;
        const page = Number(trigger.dataset.page);
        requestPages(page, 1, page === startingPage).done(html => {
            const fragment = new DOMParser().parseFromString(html, 'text/html');
            const content = fragment.querySelector('.reader-page-title')?.nextElementSibling;
            const old = trigger.closest('.reader-page-title').nextElementSibling;
            if (!content || !old || !content.querySelector('.showCorrect')) return done(false);
            old.replaceWith(content);
            done(true);
        }).fail(() => done(false));
    });

    if (pageLimit > 0) {
        lineButton.addEventListener('click', function () {
            const visible = response.classList.toggle('reader-show-lines');
            lineButton.setAttribute('aria-pressed', String(visible));
            lineButton.title = visible ? 'ซ่อนเลขบรรทัด' : 'แสดงเลขบรรทัด';
            lineButton.setAttribute('aria-label', lineButton.title);
        });
        previousButton.addEventListener('click', () => loadPages('previous'));
        nextButton.addEventListener('click', () => loadPages('next'));
        retryButton.addEventListener('click', () => loadPages('initial'));
        loadPages('initial');
    }

    $.ajax({
        url: '/hitstats.php',
        method: 'POST',
        dataType: 'text'
    }).done(function (result) {
        $('#showHitStats').html(result);
    });
});
