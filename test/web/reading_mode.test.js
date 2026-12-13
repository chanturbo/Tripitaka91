const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const script = fs.readFileSync(require.resolve('../../public_site/web_assets/js/reading-mode.js'), 'utf8');

function setup(width, saved = new Map(), blocked = false, readerPage = false) {
    const events = () => ({ addEventListener(name, callback) { this[name] = callback; } });
    const mobile = events();
    const tablet = events();
    const select = events();
    const reader = { classList: { toggle(name, value) { reader[name] = value; } } };
    const window = {
        ...events(),
        matchMedia(query) {
            const limit = Number(query.match(/\d+/)[0]);
            const media = limit === 600 ? mobile : tablet;
            media.matches = width <= limit;
            return media;
        }
    };
    const localStorage = {
        getItem(key) { if (blocked) throw Error(); return saved.get(key); },
        setItem(key, value) { if (blocked) throw Error(); saved.set(key, value); }
    };
    const radios = ['flow', 'original'].map(value => ({ ...events(), value }));
    const document = {
        getElementById: id => id === 'reading-mode' ? (readerPage ? null : select) : reader,
        querySelectorAll: () => radios,
    };
    vm.runInNewContext(script, { document, window, localStorage });
    function resize(w) {
        mobile.matches = w <= 600;
        tablet.matches = w <= 900;
        mobile.change();
        tablet.change();
    }
    return { select, reader, mobile, window, localStorage, resize, radios };
}

test('Reader buttons and home select share the same per-screen preference', () => {
    const saved = new Map();
    const home = setup(390, saved);
    home.select.value = 'original';
    home.select.change();
    const { radios, reader, resize } = setup(390, saved, false, true);
    assert.deepEqual(radios.map(r => r.checked), [false, true]);
    radios[0].change();
    assert.equal(reader['reader-flow'], true);
    assert.equal(setup(390, saved).select.value, 'flow');
    resize(1024);
    assert.deepEqual(radios.map(r => r.checked), [false, true]);
    resize(390);
    assert.deepEqual(radios.map(r => r.checked), [true, false]);
});

test('Mobile defaults through 600px and follows rotation before a selection', () => {
    const { select, reader, mobile } = setup(600);
    assert.equal(select.value, 'flow');
    assert.equal(reader['reader-flow'], true);
    mobile.matches = false;
    mobile.change();
    assert.equal(select.value, 'original');
    assert.equal(setup(601).select.value, 'original');
});

test('Changing modes persists until another tab removes or clears storage', () => {
    const { select, window, localStorage } = setup(320);
    const mobileKey = 'tri91.readingMode.mobile';
    for (const key of [mobileKey, null]) {
        select.value = 'original';
        select.change();
        assert.equal(localStorage.getItem(mobileKey), 'original');
        localStorage.setItem(mobileKey, null);
        window.storage({ key });
        assert.equal(select.value, 'flow');
    }
});

test('Storage unavailable still allows switching modes', () => {
    const { select, reader, resize } = setup(1000, undefined, true);
    select.value = 'flow';
    select.change();
    assert.equal(reader['reader-flow'], true);
    resize(768);
    assert.equal(select.value, 'original');
    resize(1000);
    assert.equal(select.value, 'flow');
});

test('Choices survive resizing and reloads without leaking to other layouts', () => {
    const saved = new Map([['tri91.readingMode', 'original']]);
    const { select, resize } = setup(390, saved);
    assert.equal(select.value, 'flow');
    select.value = 'original';
    select.change();
    resize(900);
    select.value = 'flow';
    select.change();
    resize(901);
    assert.equal(select.value, 'original');
    resize(600);
    assert.equal(select.value, 'original');
    resize(601);
    assert.equal(select.value, 'flow');
    assert.equal(setup(375, saved).select.value, 'original');
    assert.equal(setup(768, saved).select.value, 'flow');
    assert.equal(setup(1280, saved).select.value, 'original');
});
