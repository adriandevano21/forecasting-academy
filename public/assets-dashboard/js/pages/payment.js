/* ==========================================================================
   JS HALAMAN PEMBAYARAN QRIS & KONFIRMASI WA PESERTA
   Lokasi: public/assets-dashboard/js/pages/payment.js
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    const toast = document.getElementById('pay-toast');
    let toastTimer = null;

    function showToast(message) {
        if (!toast) return;
        toast.textContent = message;
        toast.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => toast.classList.remove('show'), 2200);
    }

    async function copyToClipboard(text, successMsg) {
        try {
            await navigator.clipboard.writeText(text);
            showToast(successMsg);
        } catch {
            // Fallback untuk browser lama / non-HTTPS lokal
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
            showToast(successMsg);
        }
    }

    /* 1. TOMBOL SALIN INVOICE, NOMINAL, & NOMOR WA */
    document.querySelectorAll('[data-copy-text]').forEach(btn => {
        btn.addEventListener('click', () => {
            const val = btn.getAttribute('data-copy-text') || '';
            copyToClipboard(val, `✅ "${val}" berhasil disalin!`);
        });
    });

    /* 2. SALIN FORMAT PESAN KONFIRMASI WHATSAPP */
    const btnCopyWa = document.getElementById('btn-copy-wa-msg');
    btnCopyWa?.addEventListener('click', () => {
        const msg = btnCopyWa.getAttribute('data-wa-msg') || '';
        copyToClipboard(msg, '✅ Format pesan konfirmasi WA disalin!');
    });

    /* 3. LIGHTBOX PERBESAR QRIS */
    const lightbox = document.getElementById('pay-qris-lightbox');
    const btnZoom = document.getElementById('btn-zoom-qris');
    const qrisImg = document.getElementById('qris-image-preview');
    const btnCloseLb = document.getElementById('pay-lb-close');

    function openLightbox() {
        lightbox?.classList.add('open');
    }
    function closeLightbox() {
        lightbox?.classList.remove('open');
    }

    btnZoom?.addEventListener('click', openLightbox);
    qrisImg?.addEventListener('click', openLightbox);
    btnCloseLb?.addEventListener('click', closeLightbox);
    lightbox?.addEventListener('click', (e) => {
        if (e.target === lightbox) closeLightbox();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeLightbox();
    });
});