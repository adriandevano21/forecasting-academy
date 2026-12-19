document.addEventListener('DOMContentLoaded', () => {
    const ring = document.querySelector('.ov-ring');
    if (ring) {
        const valEl = ring.querySelector('.ov-ring-val');
        const target = parseFloat(ring.dataset.accuracy || '0');
        if (target > 0 && valEl) {
            let current = 0;
            const step = Math.max(1, target / 24);
            const timer = setInterval(() => {
                current = Math.min(target, current + step);
                valEl.textContent = `${Number.isInteger(target) ? Math.round(current) : current.toFixed(1)}%`;
                if (current >= target) clearInterval(timer);
            }, 18);
        }
    }
});