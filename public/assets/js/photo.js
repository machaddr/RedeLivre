/** A separate viewport per attachment. All zooming and panning stays inside its card. */
export function bindPhoto(root) {
    const stage = root.querySelector('.photo-stage');
    const image = stage.querySelector('img');
    const minus = root.querySelector('[data-step="-1"]');
    const plus = root.querySelector('[data-step="1"]');
    const fitButton = root.querySelector('[data-fit]');
    const actual = root.querySelector('[data-actual]');
    const percent = root.querySelector('output');
    let scale = 1, fit = 1, lastWidth = 0, drag = null;
    const minScale = () => Math.min(.25, fit);
    function show(value, pointer) {
        if (!image.naturalWidth || !stage.clientWidth) return;
        const before = image.getBoundingClientRect();
        const frame = stage.getBoundingClientRect();
        const x = pointer?.clientX ?? frame.left + frame.width / 2;
        const y = pointer?.clientY ?? frame.top + frame.height / 2;
        scale = Math.max(minScale(), Math.min(5, value));
        image.width = Math.max(1, Math.round(image.naturalWidth * scale));
        stage.classList.toggle('is-zoomed', scale > fit + .001);
        percent.value = Math.max(1, Math.round(scale * 100)) + '%';
        minus.disabled = scale <= minScale();
        plus.disabled = scale >= 5;
        actual.disabled = scale === 1;
        fitButton.disabled = Math.abs(fit - scale) < .001;
        if (before.width && before.height) {
            stage.scrollLeft = (x - before.left) / before.width * image.width - (x - frame.left);
            stage.scrollTop = (y - before.top) / before.height * image.height - (y - frame.top);
        }
    }

    function measure() {
        if (!stage.clientWidth || !image.naturalWidth) return;
        lastWidth = root.clientWidth;
        const height = parseFloat(getComputedStyle(stage).maxHeight) || window.innerHeight * .6;
        fit = Math.min(1, root.clientWidth / image.naturalWidth, height / image.naturalHeight);
        stage.style.height = Math.min(height, Math.max(100, Math.round(image.naturalHeight * fit))) + 'px';
        show(fit);
    }

    function failed() {
        stage.hidden = true;
        root.querySelector('.photo-tools').hidden = true;
        root.querySelector('[role="status"]').hidden = false;
    }

    const zoom = step => show(scale * Math.pow(1.4, step));
    minus.addEventListener('click', () => zoom(-1));
    plus.addEventListener('click', () => zoom(1));
    actual.addEventListener('click', () => show(1));
    fitButton.addEventListener('click', measure);
    stage.addEventListener('keydown', event => {
        if (event.ctrlKey || event.metaKey || event.altKey) return;
        if (event.key === '+' || event.key === '=') zoom(1);
        else if (event.key === '-') zoom(-1);
        else if (event.key === '0') measure();
        else if (event.key === '1') show(1);
        else return;
        event.preventDefault();
    });
    image.addEventListener('pointerdown', event => {
        drag = null;
        if (event.pointerType !== 'mouse' || event.button !== 0 || scale <= fit) return;
        image.setPointerCapture(event.pointerId);
        drag = {x: event.clientX, y: event.clientY, left: stage.scrollLeft, top: stage.scrollTop};
    });
    image.addEventListener('pointermove', event => {
        if (!drag || !image.hasPointerCapture(event.pointerId)) return;
        const dx = event.clientX - drag.x, dy = event.clientY - drag.y;
        if (Math.abs(dx) + Math.abs(dy) > 4) drag.moved = true;
        stage.scrollLeft = drag.left - dx;
        stage.scrollTop = drag.top - dy;
    });
    image.addEventListener('click', event => {
        if (!drag?.moved) show(scale > fit ? fit : Math.max(1, fit * 2), event);
        drag = null;
    });
    const observer = new ResizeObserver(() => {
        if (lastWidth !== root.clientWidth) measure();
    });
    observer.observe(root);
    image.addEventListener('load', measure);
    image.addEventListener('error', failed);
    if (image.complete) image.naturalWidth ? measure() : failed();
    return () => observer.disconnect();
}
