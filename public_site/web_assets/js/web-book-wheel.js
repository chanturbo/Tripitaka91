const bookWheel = document.querySelector('.hero-books');
const stage = bookWheel.querySelector('.book-wheel-stage');
const covers = Array.from(stage.querySelectorAll('.hero-cover'));
const controls = bookWheel.querySelector('.book-wheel-controls');
const picker = controls.querySelector('select');
const status = controls.querySelector('.book-wheel-status');
let selected = 0;
let pointerStart = null;
let suppressClick = false;

function showVolume(index, announce = true) {
    const count = covers.length;
    selected = (index + count) % count;
    covers.forEach((cover, position) => {
        const middle = Math.floor(count / 2);
        const offset = (position - selected + count + middle) % count - middle;
        cover.hidden = Math.abs(offset) > 2;
        if (cover.hidden) return;

        const angle = offset * Math.PI / 5;
        cover.style.setProperty('--wheel-x', Math.sin(angle) * 95 + '%');
        cover.style.setProperty('--wheel-y', (1 - Math.cos(angle)) * 24 + 'px');
        cover.style.setProperty('--wheel-z', (Math.cos(angle) - 1) * 250 + 'px');
        cover.style.setProperty('--wheel-angle', -offset * 23 + 'deg');
        cover.style.setProperty('--wheel-layer', 3 - Math.abs(offset));
        const image = cover.querySelector('img[data-src]');
        if (image) {
            image.src = image.dataset.src;
            image.removeAttribute('data-src');
        }
    });
    picker.value = selected + 1;
    if (announce) status.textContent = picker.selectedOptions[0].textContent;
}

controls.querySelector('.book-wheel-prev').addEventListener('click', () => showVolume(selected - 1));
controls.querySelector('.book-wheel-next').addEventListener('click', () => showVolume(selected + 1));
picker.addEventListener('change', () => showVolume(Number(picker.value) - 1));

stage.addEventListener('dragstart', event => event.preventDefault());
stage.addEventListener('pointerdown', event => {
    suppressClick = false;
    if (event.isPrimary && event.button === 0) {
        pointerStart = { id: event.pointerId, x: event.clientX, y: event.clientY };
    }
});
stage.addEventListener('pointermove', event => {
    if (event.pointerType !== 'mouse' || pointerStart?.id !== event.pointerId) return;
    const distance = pointerStart.x - event.clientX;
    const steps = Math.trunc(distance / 48);
    if (!steps) return;
    stage.setPointerCapture(event.pointerId);
    suppressClick = true;
    pointerStart.x -= steps * 48;
    showVolume(selected + steps);
});
window.addEventListener('pointerup', event => {
    if (pointerStart?.id !== event.pointerId) return;
    const horizontal = pointerStart.x - event.clientX;
    const vertical = pointerStart.y - event.clientY;
    pointerStart = null;
    if (!suppressClick && Math.abs(horizontal) > 35 && Math.abs(horizontal) > Math.abs(vertical)) {
        suppressClick = true;
        showVolume(selected + (horizontal > 0 ? 1 : -1));
    }
});
window.addEventListener('pointercancel', () => { pointerStart = null; });
stage.addEventListener('click', event => {
    if (suppressClick && event.detail !== 0) event.preventDefault();
    suppressClick = false;
}, true);

showVolume(0);
controls.hidden = false;

const playButton = controls.querySelector('.book-wheel-play');
let timer;
function setPlaying(playing) {
    clearInterval(timer);
    timer = playing ? setInterval(() => {
        if (!document.hidden && !pointerStart) showVolume(selected + 1, false);
    }, 3000) : null;
    playButton.textContent = playing ? 'หยุดหมุน' : 'หมุนอัตโนมัติ';
}
bookWheel.addEventListener('pointerdown', event => {
    if (!playButton.contains(event.target)) setPlaying(false);
});
bookWheel.addEventListener('focusin', event => {
    if (event.target !== playButton) setPlaying(false);
});
playButton.addEventListener('click', () => setPlaying(!timer));
setPlaying(!window.matchMedia('(prefers-reduced-motion: reduce)').matches);
