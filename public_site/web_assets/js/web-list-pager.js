(() => {
    const number = new Intl.NumberFormat('th-TH');
    const requests = new Map();
    const sorting = new Map();

    function sortParams(id) {
        return sorting.get(id) ?? {};
    }

    function sortQuery(id) {
        const query = new URLSearchParams(sortParams(id)).toString();
        return query ? '&' + query : '';
    }

    function bindSort(id, columns, reload, initial = {}) {
        const head = document.getElementById(id)?.closest('table')?.tHead;
        if (!head) return;
        const headers = Array.from(head.rows[0].cells);
        const buttons = columns.map((key, index) => {
            if (!key) return null;
            const cell = headers[index];
            const button = document.createElement('button');
            const mark = document.createElement('span');
            button.type = 'button';
            button.className = 'proposal-queue-sort';
            mark.setAttribute('aria-hidden', 'true');
            button.append(...Array.from(cell.childNodes), mark);
            cell.append(button);
            button.onclick = () => {
                const current = sorting.get(id) ?? initial;
                const direction = key === current.sort && current.direction === 'asc'
                    ? 'desc'
                    : key === 'date' && key !== current.sort ? 'desc' : 'asc';
                sorting.set(id, {sort: key, direction});
                draw();
                reload();
            };
            return {key, cell, mark};
        }).filter(Boolean);

        function draw() {
            const active = sorting.get(id) ?? initial;
            for (const {key, cell, mark} of buttons) {
                const selected = active.sort === key;
                const ascending = active.direction === 'asc';
                if (selected) cell.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                else cell.removeAttribute('aria-sort');
                mark.textContent = selected ? (ascending ? '↑' : '↓') : '↕';
            }
        }
        draw();
    }

    function bindSortPicker(id, reload, initial) {
        const controls = document.getElementById(id);
        const field = controls.querySelector('select');
        const button = controls.querySelector('button');
        let direction = initial.direction;

        function draw() {
            const ascending = direction === 'asc';
            button.textContent = ascending ? '↑' : '↓';
            button.setAttribute('aria-label', ascending ? 'สลับเป็นเรียงลง' : 'สลับเป็นเรียงขึ้น');
        }
        function apply() {
            sorting.set(id, {sort: field.value, direction});
            draw();
            reload();
        }
        field.onchange = () => {
            direction = field.value === 'date' ? 'desc' : 'asc';
            apply();
        };
        button.onclick = () => {
            direction = direction === 'asc' ? 'desc' : 'asc';
            apply();
        };
        draw();
    }

    function begin(id) {
        const request = Symbol();
        requests.set(id, request);
        return () => requests.get(id) === request;
    }

    function render(id, result, goToPage) {
        const pager = document.getElementById(id);
        if (!pager) return;
        const {page, total_pages: pages, total} = result;
        const restoreFocus = pager.contains(document.activeElement);
        pager.replaceChildren();

        function button(label, target, disabled, ariaLabel = label) {
            const node = document.createElement('button');
            node.type = 'button';
            node.textContent = label;
            node.setAttribute('aria-label', ariaLabel);
            node.disabled = disabled;
            if (target !== page && !disabled) node.onclick = () => goToPage(target);
            return node;
        }

        const status = document.createElement('span');
        status.className = 'page-count';
        status.setAttribute('role', 'status');
        status.textContent = `ทั้งหมด ${number.format(total)} รายการ · หน้า ${number.format(page)} / ${number.format(pages)}`;
        const previous = button('‹ ก่อนหน้า', page - 1, page <= 1);
        const next = button('ถัดไป ›', page + 1, page >= pages);
        previous.className = next.className = 'btn btn-default btn-sm';
        pager.append(previous, status, next);

        const numbers = document.createElement('div');
        numbers.className = 'page-numbers';
        pager.append(numbers);
        const visible = pages <= 7
            ? Array.from({length: pages}, (_, index) => index + 1)
            : [...new Set([1, page - 2, page - 1, page, page + 1, page + 2, pages])]
                .filter(value => value >= 1 && value <= pages);
        let last = 0;
        let current;
        for (const value of visible) {
            if (value - last > 1) {
                const gap = document.createElement('span');
                gap.className = 'ellipsis';
                gap.setAttribute('aria-hidden', 'true');
                gap.textContent = '…';
                numbers.append(gap);
            }
            const item = button(number.format(value), value, false, `หน้า ${number.format(value)}`);
            if (value === page) {
                item.className = 'active';
                item.setAttribute('aria-current', 'page');
                current = item;
            }
            numbers.append(item);
            last = value;
        }
        if (pages > 7) {
            const jump = document.createElement('div');
            jump.className = 'page-jump';
            const label = document.createElement('label');
            label.textContent = 'ไปหน้า ';
            const input = document.createElement('input');
            input.type = 'text';
            input.inputMode = 'numeric';
            label.append(input);
            const submit = document.createElement('button');
            submit.className = 'btn btn-default btn-sm';
            submit.type = 'button';
            submit.textContent = 'ไป';
            function go() {
                const target = Number(input.value);
                if (Number.isInteger(target) && target >= 1 && target <= pages && target !== page) goToPage(target);
            }
            submit.onclick = go;
            input.onkeydown = event => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                go();
            };
            jump.append(label, submit);
            pager.append(jump);
        }
        if (restoreFocus && current) current.focus();
    }

    function local(id, rows, draw, page = 1) {
        const size = 50;
        const pages = Math.max(1, Math.ceil(rows.length / size));
        const start = (page - 1) * size;
        draw(rows.slice(start, start + size));
        render(id, {page, total_pages: pages, total: rows.length}, target => local(id, rows, draw, target));
    }

    window.tri91ListPager = {render, local, begin, sortParams, sortQuery, bindSort, bindSortPicker};
})();
