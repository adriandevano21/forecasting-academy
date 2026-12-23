/* ==========================================================================
   MATH FORMATTER — AUTO-RENDER PECAHAN BIASA, PECAHAN CAMPURAN & PANGKAT
   ========================================================================== */
(function () {
    function escapeHtmlSafe(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /**
     * Mengubah teks mentah menjadi HTML dengan pecahan susun atas-bawah.
     * Contoh:
     *   "3/4"     -> pecahan atas-bawah 3 per 4
     *   "1 1/2"   -> pecahan campuran 1 diikuti 1 per 2
     *   "2^3"     -> 2 pangkat 3
     */
    function formatMathHtml(rawText) {
        if (rawText === null || rawText === undefined) return '';

        let html = escapeHtmlSafe(rawText);
        const tokens = [];
        const protect = (match) => {
            const key = `__MF_TOKEN_${tokens.length}__`;
            tokens.push(match);
            return key;
        };

        // 1. Lindungi URL, tanggal (17/08/1945), dan angka beruntun (1/2/3)
        html = html.replace(/https?:\/\/[^\s<]+/gi, protect);
        html = html.replace(/\b\d{1,2}\/\d{1,2}\/\d{2,4}\b/g, protect);
        html = html.replace(/\b\d+\/\d+\/\d+\b/g, protect);

        // 2. Pecahan Campuran (contoh: "1 1/2", "12 3/4") — batas bulat 1-3 digit agar tahun (2026) tidak ikut tergabung
        html = html.replace(
            /(^|[\s(+\-×÷=:,;])(\d{1,3})\s+(\d+)\/(\d+)(?=[\s)+\-×÷=.,;:!?]|$)/g,
            '$1<span class="mf-mixed"><span class="mf-whole">$2</span><span class="mf-frac"><span class="mf-num">$3</span><span class="mf-den">$4</span></span></span>'
        );

        // 3. Pecahan Biasa (contoh: "3/4", "2/5", "(2/3")
        html = html.replace(
            /(^|[\s(+\-×÷=:,;])(\d+)\/(\d+)(?=[\s)+\-×÷=.,;:!?]|$)/g,
            '$1<span class="mf-frac"><span class="mf-num">$2</span><span class="mf-den">$3</span></span>'
        );

        // 4. Pangkat angka sederhana (contoh: "2^3", "x^2", "(a+b)^2")
        html = html.replace(
            /([a-zA-Z0-9)])\^(-?\d+)/g,
            '$1<sup class="mf-sup">$2</sup>'
        );

        // 5. Kembalikan token yang dilindungi & ubah newline jadi <br>
        html = html.replace(/__MF_TOKEN_(\d+)__/g, (_, i) => tokens[Number(i)] || '');
        html = html.replace(/\r\n|\r|\n/g, '<br>');

        return html;
    }

    /**
     * Format seluruh elemen HTML yang diberi class ".js-math-render"
     */
    function renderMathElements(root = document) {
        root.querySelectorAll('.js-math-render').forEach((el) => {
            if (el.dataset.mathRendered === '1') return;
            const raw = el.getAttribute('data-raw-text') ?? el.textContent;
            const formatted = formatMathHtml(raw);
            el.innerHTML = formatted;
            if (formatted.includes('mf-frac')) {
                el.classList.add('mf-has-math');
            }
            el.dataset.mathRendered = '1';
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        renderMathElements(document);
    });

    window.formatMathHtml = formatMathHtml;
    window.renderMathElements = renderMathElements;
})();