document.addEventListener('DOMContentLoaded', () => {
    const cards = Array.from(document.querySelectorAll('.mt-card'));
    const sections = Array.from(document.querySelectorAll('.mt-pkg-section'));
    const subjChips = document.querySelectorAll('#mat-filters .fp-filter-chip');
    const typeBtns = document.querySelectorAll('#mt-type-filters .mt-type-btn');
    const searchInput = document.getElementById('fp-global-search');
    const emptyFilterEl = document.getElementById('mt-empty-filter');

    let selectedSubj = 'all';
    let selectedType = 'all';

    /* ======================================================================
       1. FILTERING PAKET, TIPE (VIDEO/PDF), MATA UJI & PENCARIAN
       ====================================================================== */
    function filterMaterials() {
        const kw = (searchInput?.value || '').trim().toLowerCase();
        let totalVisible = 0;

        sections.forEach(section => {
            const sectionCards = section.querySelectorAll('.mt-card');
            let sectionVisible = 0;

            sectionCards.forEach(card => {
                const matchSubj = selectedSubj === 'all' || card.dataset.subj === selectedSubj;
                const matchType = selectedType === 'all' || card.dataset.type === selectedType;
                const matchText = !kw || (card.dataset.search || '').includes(kw);
                const show = matchSubj && matchType && matchText;

                card.style.display = show ? '' : 'none';
                if (show) {
                    sectionVisible++;
                    totalVisible++;
                }
            });

            section.style.display = sectionVisible > 0 ? '' : 'none';
        });

        if (emptyFilterEl) {
            emptyFilterEl.style.display = totalVisible === 0 ? '' : 'none';
        }
    }

    subjChips.forEach(chip => {
        chip.addEventListener('click', () => {
            subjChips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            selectedSubj = chip.dataset.subj || 'all';
            filterMaterials();
        });
    });

    typeBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            typeBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            selectedType = btn.dataset.type || 'all';
            filterMaterials();
        });
    });

    searchInput?.addEventListener('input', filterMaterials);

    /* ======================================================================
       2. PLAYER TERPROTEKSI (VIDEO FULLSCREEN & PDF.JS CANVAS)
       ====================================================================== */
    const modal = document.getElementById('mt-secure-modal');
    const dialog = document.getElementById('mt-viewer-dialog');
    const stage = document.getElementById('mt-viewer-stage');
    const mount = document.getElementById('mt-media-mount');
    const loader = document.getElementById('mt-stage-loader');
    const curtain = document.getElementById('mt-privacy-curtain');
    const curtainMsg = document.getElementById('mt-curtain-msg');
    const watermarkTag = document.getElementById('mt-watermark-tag');

    const titleEl = document.getElementById('mt-v-title');
    const subEl = document.getElementById('mt-v-sub');
    const badgeEl = document.getElementById('mt-v-badge');
    const btnFullscreen = document.getElementById('mt-btn-fullscreen');
    const btnClose = document.getElementById('mt-btn-close');
    const btnResume = document.getElementById('mt-btn-resume');
    const btnMarkDone = document.getElementById('mt-btn-mark-done');

    const pdfToolbar = document.getElementById('mt-pdf-toolbar');
    const pdfPrevBtn = document.getElementById('mt-pdf-prev');
    const pdfNextBtn = document.getElementById('mt-pdf-next');
    const pdfCurrEl = document.getElementById('mt-pdf-curr');
    const pdfTotalEl = document.getElementById('mt-pdf-total');
    const pdfZoomIn = document.getElementById('mt-pdf-zoom-in');
    const pdfZoomOut = document.getElementById('mt-pdf-zoom-out');
    const pdfZoomLbl = document.getElementById('mt-pdf-zoom-lbl');

    let activeMaterial = null;
    let activeVideoEl = null;
    let watermarkTimer = null;
    let progressTimer = null;

    // State PDF.js
    let pdfDoc = null;
    let pdfPageNum = 1;
    let pdfScale = window.innerWidth <= 768 ? 1.0 : 1.25;
    let pdfRendering = false;
    let pdfCanvas = null;

    if (typeof pdfjsLib !== 'undefined' && window.MT_CONFIG?.pdfWorkerSrc) {
        pdfjsLib.GlobalWorkerOptions.workerSrc = window.MT_CONFIG.pdfWorkerSrc;
    }

    function isModalOpen() {
        return modal && modal.classList.contains('is-open');
    }

    function setLoading(show) {
        loader?.classList.toggle('is-active', show);
    }

    function triggerPrivacyCurtain(reason) {
        if (!isModalOpen()) return;
        if (activeVideoEl && !activeVideoEl.paused) {
            activeVideoEl.pause();
        }
        if (curtainMsg && reason) {
            curtainMsg.textContent = reason;
        }
        curtain?.classList.add('is-active');
    }

    function hidePrivacyCurtain() {
        curtain?.classList.remove('is-active');
    }

    function startDynamicWatermark(wm) {
        stopDynamicWatermark();
        if (!watermarkTag || !wm) return;

        const updatePosition = () => {
            const now = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
            watermarkTag.textContent = `${wm.name} • ${wm.email} • ${wm.uid} • ${now}`;
            const top = 12 + Math.floor(Math.random() * 64);
            const left = 8 + Math.floor(Math.random() * 52);
            watermarkTag.style.top = `${top}%`;
            watermarkTag.style.left = `${left}%`;
        };

        updatePosition();
        watermarkTimer = setInterval(updatePosition, 4500);
    }

    function stopDynamicWatermark() {
        if (watermarkTimer) {
            clearInterval(watermarkTimer);
            watermarkTimer = null;
        }
    }

    async function saveProgress(watchedSec, isCompleted = false) {
        if (!activeMaterial?.progress_url) return;
        try {
            const res = await fetch(activeMaterial.progress_url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': window.MT_CONFIG?.csrfToken || '',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    watched_second: Math.floor(watchedSec || 0),
                    is_completed: Boolean(isCompleted)
                })
            });
            if (!res.ok) return;
            const json = await res.json();
            if (json.status === 'success') {
                const card = document.querySelector(`.mt-card[data-id="${activeMaterial.id}"]`);
                if (card) {
                    const lbl = card.querySelector('.js-card-prog-val');
                    const bar = card.querySelector('.js-card-prog-bar');
                    if (lbl) lbl.textContent = `${json.progress_percent}%`;
                    if (bar) bar.style.width = `${json.progress_percent}%`;
                }
                if (json.is_completed && btnMarkDone) {
                    btnMarkDone.textContent = '✓ Selesai Dipelajari';
                    btnMarkDone.classList.add('is-done');
                }
            }
        } catch (_) { /* silent */ }
    }

    /* ======================================================================
       3. RENDER PDF KE CANVAS + TANAM WATERMARK LANGSUNG DI PIKSEL CANVAS
       ====================================================================== */
    async function renderPdfPage(num) {
        if (!pdfDoc || !pdfCanvas || pdfRendering) return;
        pdfRendering = true;

        try {
            const page = await pdfDoc.getPage(num);
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const viewport = page.getViewport({ scale: pdfScale });

            pdfCanvas.width = Math.floor(viewport.width * dpr);
            pdfCanvas.height = Math.floor(viewport.height * dpr);
            pdfCanvas.style.width = `${Math.floor(viewport.width)}px`;

            const ctx = pdfCanvas.getContext('2d');
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

            await page.render({ canvasContext: ctx, viewport }).promise;

            // Tanam watermark diagonal langsung ke piksel halaman PDF
            if (activeMaterial?.watermark) {
                const wm = activeMaterial.watermark;
                const wmText = `${wm.name} (${wm.uid}) • ${wm.email}`;
                ctx.save();
                ctx.font = 'bold 14px sans-serif';
                ctx.fillStyle = 'rgba(15, 23, 42, 0.14)';
                ctx.textAlign = 'center';
                ctx.translate(viewport.width / 2, viewport.height / 2);
                ctx.rotate(-Math.PI / 6);
                for (let y = -viewport.height; y <= viewport.height; y += 170) {
                    ctx.fillText(wmText, 0, y);
                }
                ctx.restore();
            }

            if (pdfCurrEl) pdfCurrEl.textContent = String(num);
            if (pdfPrevBtn) pdfPrevBtn.disabled = num <= 1;
            if (pdfNextBtn) pdfNextBtn.disabled = num >= pdfDoc.numPages;
            if (pdfZoomLbl) pdfZoomLbl.textContent = `${Math.round(pdfScale * 100)}%`;

            // Update progres baca halaman
            const approxSec = Math.round((num / Math.max(1, pdfDoc.numPages)) * Math.max(60, activeMaterial.duration || 60));
            saveProgress(approxSec, num >= pdfDoc.numPages);
        } finally {
            pdfRendering = false;
        }
    }

    async function loadPdfViewer(streamUrl) {
        if (typeof pdfjsLib === 'undefined') {
            mount.innerHTML = `<div style="padding:24px;text-align:center;color:#CBD5E1;">Library PDF Viewer gagal dimuat. Periksa koneksi internet Anda.</div>`;
            return;
        }

        const scrollWrap = document.createElement('div');
        scrollWrap.className = 'mt-pdf-scroll';
        pdfCanvas = document.createElement('canvas');
        pdfCanvas.className = 'mt-pdf-canvas';
        scrollWrap.appendChild(pdfCanvas);

        // Gestur swipe kiri/kanan di HP untuk pindah halaman PDF
        let touchStartX = 0;
        scrollWrap.addEventListener('touchstart', e => {
            if (e.touches.length === 1) touchStartX = e.touches[0].clientX;
        }, { passive: true });
        scrollWrap.addEventListener('touchend', e => {
            if (e.changedTouches.length !== 1 || !pdfDoc) return;
            const diff = e.changedTouches[0].clientX - touchStartX;
            if (Math.abs(diff) > 65) {
                if (diff < 0 && pdfPageNum < pdfDoc.numPages) {
                    pdfPageNum++;
                    renderPdfPage(pdfPageNum);
                } else if (diff > 0 && pdfPageNum > 1) {
                    pdfPageNum--;
                    renderPdfPage(pdfPageNum);
                }
            }
        }, { passive: true });

        mount.innerHTML = '';
        mount.appendChild(scrollWrap);

        const loadingTask = pdfjsLib.getDocument({
            url: streamUrl,
            withCredentials: true,
            disableStream: true,
            disableAutoFetch: true
        });

        pdfDoc = await loadingTask.promise;
        pdfPageNum = 1;
        pdfScale = window.innerWidth <= 768 ? 0.95 : 1.25;

        if (pdfTotalEl) pdfTotalEl.textContent = String(pdfDoc.numPages);
        if (pdfToolbar) pdfToolbar.style.display = 'flex';

        await renderPdfPage(pdfPageNum);
    }

    pdfPrevBtn?.addEventListener('click', () => {
        if (pdfDoc && pdfPageNum > 1) {
            pdfPageNum--;
            renderPdfPage(pdfPageNum);
        }
    });

    pdfNextBtn?.addEventListener('click', () => {
        if (pdfDoc && pdfPageNum < pdfDoc.numPages) {
            pdfPageNum++;
            renderPdfPage(pdfPageNum);
        }
    });

    pdfZoomIn?.addEventListener('click', () => {
        if (pdfDoc && pdfScale < 2.2) {
            pdfScale = Math.round((pdfScale + 0.2) * 100) / 100;
            renderPdfPage(pdfPageNum);
        }
    });

    pdfZoomOut?.addEventListener('click', () => {
        if (pdfDoc && pdfScale > 0.6) {
            pdfScale = Math.round((pdfScale - 0.2) * 100) / 100;
            renderPdfPage(pdfPageNum);
        }
    });

    /* ======================================================================
       4. BUKA MODAL MATERI DARI ENDPOINT TERAUTENTIKASI
       ====================================================================== */
    async function openMaterial(accessUrl) {
        if (!modal || !mount) return;

        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        hidePrivacyCurtain();
        setLoading(true);
        mount.innerHTML = '';
        if (pdfToolbar) pdfToolbar.style.display = 'none';

        try {
            const res = await fetch(accessUrl, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = await res.json();

            if (!res.ok || data.status !== 'success') {
                throw new Error(data.message || 'Gagal memuat materi.');
            }

            activeMaterial = data;
            if (titleEl) titleEl.textContent = data.title;
            if (subEl) subEl.textContent = `${data.subject}${data.topic ? ' • ' + data.topic : ''}`;
            if (badgeEl) badgeEl.textContent = data.mode === 'pdf' ? 'MODUL PDF' : 'VIDEO';

            if (btnMarkDone) {
                btnMarkDone.textContent = data.is_completed ? '✓ Selesai Dipelajari' : '✓ Tandai Selesai';
                btnMarkDone.classList.toggle('is-done', Boolean(data.is_completed));
            }

            startDynamicWatermark(data.watermark);

            if (data.mode === 'pdf') {
                await loadPdfViewer(data.src);
            } else if (data.mode === 'video_file') {
                const shell = document.createElement('div');
                shell.className = 'mt-video-shell';

                const video = document.createElement('video');
                video.src = data.src;
                video.controls = true;
                video.playsInline = true;
                video.setAttribute('webkit-playsinline', 'true');
                video.setAttribute('controlsList', 'nodownload noplaybackrate');
                video.setAttribute('disablePictureInPicture', 'true');
                video.preload = 'metadata';

                video.addEventListener('contextmenu', e => e.preventDefault());
                video.addEventListener('loadedmetadata', () => {
                    if (data.last_watched_second > 5 && data.last_watched_second < video.duration - 5) {
                        video.currentTime = data.last_watched_second;
                    }
                });
                video.addEventListener('ended', () => saveProgress(video.duration, true));

                shell.appendChild(video);
                mount.appendChild(shell);
                activeVideoEl = video;

                progressTimer = setInterval(() => {
                    if (activeVideoEl && !activeVideoEl.paused && activeVideoEl.currentTime > 0) {
                        saveProgress(activeVideoEl.currentTime, false);
                    }
                }, 15000);
            } else if (data.mode === 'youtube' || data.mode === 'vimeo' || data.mode === 'gdrive') {
                const shell = document.createElement('div');
                shell.className = 'mt-video-shell';

                const iframe = document.createElement('iframe');
                iframe.src = data.src;
                iframe.allow = 'autoplay; encrypted-media; fullscreen';
                iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
                iframe.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation');

                // Overlay transparan memblokir klik tombol Share / Copy Link / Pop-out di atas & pojok YouTube/Drive
                const topShield = document.createElement('div');
                topShield.className = 'mt-embed-shield-top';
                topShield.addEventListener('contextmenu', e => e.preventDefault());

                const cornerShield = document.createElement('div');
                cornerShield.className = 'mt-embed-shield-corner';
                cornerShield.addEventListener('contextmenu', e => e.preventDefault());

                shell.appendChild(iframe);
                shell.appendChild(topShield);
                shell.appendChild(cornerShield);
                mount.appendChild(shell);
            } else {
                mount.innerHTML = `<div style="padding:24px;color:#E2E8F0;max-width:680px;line-height:1.65;">${data.src || 'Materi tidak memiliki tautan.'}</div>`;
            }
        } catch (err) {
            mount.innerHTML = `<div style="padding:28px;text-align:center;color:#FCA5A5;">⚠️ ${err.message}</div>`;
        } finally {
            setLoading(false);
        }
    }

    function closeMaterial() {
        if (!modal) return;
        if (activeVideoEl && activeVideoEl.currentTime > 0) {
            saveProgress(activeVideoEl.currentTime, false);
            activeVideoEl.pause();
            activeVideoEl.removeAttribute('src');
            activeVideoEl.load();
        }
        if (document.fullscreenElement) {
            document.exitFullscreen().catch(() => {});
        }
        dialog?.classList.remove('is-pseudo-fs');
        stopDynamicWatermark();
        if (progressTimer) {
            clearInterval(progressTimer);
            progressTimer = null;
        }
        activeVideoEl = null;
        activeMaterial = null;
        pdfDoc = null;
        pdfCanvas = null;
        mount.innerHTML = '';
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    document.querySelectorAll('.js-open-material').forEach(btn => {
        btn.addEventListener('click', () => {
            const url = btn.dataset.accessUrl;
            if (url) openMaterial(url);
        });
    });

    btnClose?.addEventListener('click', closeMaterial);
    btnResume?.addEventListener('click', hidePrivacyCurtain);
    btnMarkDone?.addEventListener('click', () => {
        if (!activeMaterial) return;
        saveProgress(activeMaterial.duration || 60, true);
    });

    /* ======================================================================
       5. FULLSCREEN HANDLER (DESKTOP, ANDROID, & FALLBACK IPHONE/iOS)
       ====================================================================== */
    btnFullscreen?.addEventListener('click', async () => {
        if (!stage || !dialog) return;

        // Jika sedang native fullscreen -> keluar
        if (document.fullscreenElement) {
            await document.exitFullscreen().catch(() => {});
            return;
        }

        // Jika sedang pseudo-fullscreen (iOS) -> keluar
        if (dialog.classList.contains('is-pseudo-fs')) {
            dialog.classList.remove('is-pseudo-fs');
            return;
        }

        // Coba Native Fullscreen pada wrapper stage (agar Watermark tetap ikut tampil di layar penuh)
        if (stage.requestFullscreen) {
            try {
                await stage.requestFullscreen();
                if (screen.orientation?.lock) {
                    screen.orientation.lock('landscape').catch(() => {});
                }
                return;
            } catch (_) {
                // lanjut ke fallback pseudo-fullscreen
            }
        }

        dialog.classList.add('is-pseudo-fs');
    });

    /* ======================================================================
       6. PERISAI ANTI-DOWNLOAD, ANTI-SCREENSHOT, & ANTI-REKAM (DESKTOP & HP)
       ====================================================================== */
    // Blokir klik kanan, seret file, dan salin saat modal aktif
    modal?.addEventListener('contextmenu', e => e.preventDefault());
    modal?.addEventListener('dragstart', e => e.preventDefault());
    modal?.addEventListener('copy', e => e.preventDefault());

    // Deteksi pintasan Screenshot, Save, Print, & Inspect DevTools
    document.addEventListener('keydown', e => {
        if (!isModalOpen()) return;

        const key = (e.key || '').toLowerCase();
        const isPrintScreen = e.key === 'PrintScreen' || e.keyCode === 44;
        const isMacShot = e.metaKey && e.shiftKey && ['3', '4', '5'].includes(key);
        const isWinSnip = e.metaKey && e.shiftKey && key === 's';
        const isSavePrintSource = (e.ctrlKey || e.metaKey) && ['s', 'p', 'u', 'c'].includes(key);
        const isDevTools = key === 'f12' || ((e.ctrlKey || e.metaKey) && e.shiftKey && ['i', 'j', 'c'].includes(key));

        if (isPrintScreen || isMacShot || isWinSnip || isSavePrintSource || isDevTools) {
            e.preventDefault();
            e.stopPropagation();
            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText('Konten dilindungi hak cipta Forecasting Academy.').catch(() => {});
            }
            triggerPrivacyCurtain('Terdeteksi pintasan tangkapan layar / unduh / cetak yang tidak diizinkan.');
        }

        if (key === 'escape' && !document.fullscreenElement) {
            closeMaterial();
        }
    }, true);

    // Deteksi pindah tab / buka aplikasi perekam layar / tarik panel notifikasi di HP
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && isModalOpen()) {
            triggerPrivacyCurtain('Layar disembunyikan karena Anda berpindah tab atau aplikasi.');
        }
    });

    window.addEventListener('blur', () => {
        if (isModalOpen()) {
            // Abaikan blur yang dipicu klik di dalam iframe YouTube/Drive sendiri
            setTimeout(() => {
                if (document.activeElement?.tagName === 'IFRAME') return;
                triggerPrivacyCurtain('Jendela kehilangan fokus. Klik tombol di bawah untuk melanjutkan.');
            }, 120);
        }
    });

    // Deteksi gestur 3 jari (screenshot swipe umum di HP Android Xiaomi/Oppo/Vivo/Realme)
    modal?.addEventListener('touchstart', e => {
        if (e.touches && e.touches.length >= 3) {
            e.preventDefault();
            triggerPrivacyCurtain('Gestur multi-sentuh tangkapan layar terdeteksi.');
        }
    }, { passive: false });
});