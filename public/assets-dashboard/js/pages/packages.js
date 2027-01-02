/* ==========================================================================
   INTERAKSI HALAMAN KATALOG PAKET, THUMBNAIL GDRIVE, KUOTA & HAPUS TRANSAKSI
   Lokasi: public/assets-dashboard/js/pages/packages.js
   ========================================================================== */

(function () {
    'use strict';

    const CHECK_ICON_SVG =
        '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true">' +
        '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />' +
        '</svg>';

    const COPIED_ICON_SVG =
        '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true">' +
        '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />' +
        '</svg>';

    let toastTimer = null;
    let lastModalTrigger = null;
    let currentModalPkg = null;
    let currentModalTab = 'all';

    // ----------------------------------------------------------------------
    // 1. HELPER UTILITAS & AUTO-FALLBACK THUMBNAIL GOOGLE DRIVE
    // ----------------------------------------------------------------------
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function safeUrl(rawUrl) {
        const val = String(rawUrl ?? '').trim();
        if (!val) return '#';
        if (
            val.startsWith('/') ||
            val.startsWith('./') ||
            val.startsWith('../') ||
            val.startsWith('#') ||
            /^https?:\/\//i.test(val)
        ) {
            return val;
        }
        return '#';
    }

    function formatRupiah(amount) {
        const num = Math.round(Number(amount) || 0);
        return 'Rp ' + num.toLocaleString('id-ID');
    }

    function extractGoogleDriveFileId(rawUrl) {
        if (!rawUrl || typeof rawUrl !== 'string') return null;
        const url = rawUrl.trim();
        if (!/(drive\.google\.com|docs\.google\.com|lh3\.googleusercontent\.com)/i.test(url)) {
            return null;
        }
        const patterns = [
            /\/file\/d\/([a-zA-Z0-9_-]+)/,
            /\/d\/([a-zA-Z0-9_-]+)/,
            /[?&]id=([a-zA-Z0-9_-]+)/,
        ];
        for (const regex of patterns) {
            const match = url.match(regex);
            if (match && match[1]) return match[1];
        }
        return null;
    }

    function buildImageCandidates(rawUrl, primaryUrl) {
        const raw = String(rawUrl || '').trim();
        const primary = String(primaryUrl || '').trim();
        const driveId = extractGoogleDriveFileId(raw) || extractGoogleDriveFileId(primary);

        if (driveId) {
            return [
                `https://drive.google.com/thumbnail?id=${driveId}&sz=w1600`,
                `https://lh3.googleusercontent.com/d/${driveId}=w1600`,
                `https://drive.google.com/uc?export=view&id=${driveId}`,
            ];
        }

        const list = [];
        if (primary) list.push(primary);
        if (raw && raw !== primary) list.push(raw);
        return list;
    }

    function attachDriveFallback(imgEl, rawUrl, primaryUrl, onAllFailed = null) {
        if (!imgEl) return;
        const candidates = buildImageCandidates(rawUrl, primaryUrl);
        if (candidates.length === 0) {
            if (typeof onAllFailed === 'function') onAllFailed();
            return;
        }

        let idx = 0;
        imgEl.referrerPolicy = 'no-referrer';

        const handleErr = () => {
            idx++;
            if (idx < candidates.length) {
                imgEl.src = candidates[idx];
            } else {
                imgEl.removeEventListener('error', handleErr);
                if (typeof onAllFailed === 'function') onAllFailed();
            }
        };

        imgEl.addEventListener('error', handleErr);

        if (imgEl.getAttribute('src') !== candidates[0]) {
            imgEl.src = candidates[0];
        } else if (imgEl.complete && imgEl.naturalWidth === 0) {
            handleErr();
        }
    }

    function hydrateCardThumbnails() {
        document.querySelectorAll('img.js-gdrive-thumb').forEach((img) => {
            const rawSrc = img.getAttribute('data-raw-src') || '';
            const curSrc = img.getAttribute('src') || '';
            attachDriveFallback(img, rawSrc, curSrc, () => {
                const wrap = img.closest('.pkg-cover-wrap');
                if (wrap) {
                    img.style.display = 'none';
                    wrap.classList.add('is-placeholder');
                }
            });
        });
    }

    function showToast(message, isError = false) {
        const toast = document.getElementById('pkg-toast');
        if (!toast) return;

        if (toastTimer) {
            clearTimeout(toastTimer);
            toastTimer = null;
        }

        toast.textContent = message;
        toast.classList.toggle('is-error', Boolean(isError));
        toast.classList.add('is-show');

        toastTimer = setTimeout(() => {
            toast.classList.remove('is-show');
            toastTimer = null;
        }, 2400);
    }

    function fallbackCopyText(text) {
        return new Promise((resolve, reject) => {
            const tmp = document.createElement('textarea');
            tmp.value = text;
            tmp.setAttribute('readonly', '');
            tmp.style.position = 'fixed';
            tmp.style.top = '-9999px';
            tmp.style.left = '-9999px';
            tmp.style.opacity = '0';
            document.body.appendChild(tmp);
            tmp.select();

            try {
                const ok = document.execCommand('copy');
                ok ? resolve() : reject(new Error('execCommand failed'));
            } catch (err) {
                reject(err);
            } finally {
                document.body.removeChild(tmp);
            }
        });
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).catch(() => fallbackCopyText(text));
        }
        return fallbackCopyText(text);
    }

    function buildPaketkuUrl(pkgId) {
        const base = window.__PAKETKU_BASE_URL__;
        if (!base) return null;
        const sep = String(base).includes('?') ? '&' : '?';
        return `${base}${sep}package_id=${encodeURIComponent(pkgId)}`;
    }

    // ----------------------------------------------------------------------
    // 2. SUSUN DATA KONTEN PAKET UNTUK MODAL
    // ----------------------------------------------------------------------
    function normalizePackageItems(pkg) {
        const contents = pkg && pkg.contents ? pkg.contents : {};
        const tryouts = Array.isArray(contents.tryouts) ? contents.tryouts : [];
        const materials = Array.isArray(contents.materials) ? contents.materials : [];
        const mentors = Array.isArray(contents.mentors) ? contents.mentors : [];

        const normalized = [];

        tryouts.forEach((to) => {
            normalized.push({
                kind: 'tryout',
                iconClass: 'is-tryout',
                iconEmoji: '📝',
                title: to.title || 'Tryout CBT',
                badge: to.type_label || 'Tryout',
                meta: [
                    to.code ? to.code : '',
                    to.program_name ? to.program_name : '',
                    Number(to.duration_minutes) > 0 ? `${to.duration_minutes} menit` : '',
                    Number(to.total_questions) > 0 ? `${to.total_questions} soal` : '',
                ].filter(Boolean),
                isOwned: Boolean(to.is_owned),
                ownedVia: Array.isArray(to.owned_via_packages) ? to.owned_via_packages : [],
                isFreePreview: false,
            });
        });

        materials.forEach((mat) => {
            const type = String(mat.type || 'video').toLowerCase();
            const isVideo = type === 'video';
            normalized.push({
                kind: isVideo ? 'video' : 'pdf',
                iconClass: isVideo ? 'is-video' : 'is-pdf',
                iconEmoji: isVideo ? '🎬' : (type === 'pdf' ? '📄' : '📘'),
                title: mat.title || 'Materi Belajar',
                badge: mat.type_label || (isVideo ? 'Video' : 'Modul'),
                meta: [
                    mat.category ? mat.category : '',
                    mat.topic_name ? mat.topic_name : '',
                    Number(mat.duration_minutes) > 0 ? `${mat.duration_minutes} menit` : '',
                    mat.instructor_name ? mat.instructor_name : '',
                ].filter(Boolean),
                isOwned: Boolean(mat.is_owned),
                ownedVia: Array.isArray(mat.owned_via_packages) ? mat.owned_via_packages : [],
                isFreePreview: Boolean(mat.is_free_preview),
            });
        });

        mentors.forEach((mn) => {
            normalized.push({
                kind: 'mentor',
                iconClass: 'is-mentor',
                iconEmoji: '👨‍🏫',
                title: mn.name || 'Mentor Private',
                badge: 'Private 1-on-1',
                meta: [mn.custom_note || 'Sesi Mentoring Private 1-on-1'],
                isOwned: Boolean(mn.is_owned),
                ownedVia: Array.isArray(mn.owned_via_packages) ? mn.owned_via_packages : [],
                isFreePreview: false,
            });
        });

        return normalized;
    }

    function filterModalItems(items, tabKey) {
        switch (tabKey) {
            case 'tryouts':
                return items.filter((item) => item.kind === 'tryout');
            case 'videos':
                return items.filter((item) => item.kind === 'video');
            case 'pdfs':
                return items.filter((item) => item.kind === 'pdf');
            case 'mentors':
                return items.filter((item) => item.kind === 'mentor');
            case 'owned':
                return items.filter((item) => item.isOwned);
            case 'new':
                return items.filter((item) => !item.isOwned);
            case 'all':
            default:
                return items;
        }
    }

    function buildContentSummaryText(pkg) {
        const counts = pkg.counts || {};
        const parts = [];
        if (Number(counts.tryouts) > 0) parts.push(`${counts.tryouts} Tryout`);
        if (Number(counts.videos) > 0) parts.push(`${counts.videos} Video`);
        if (Number(counts.pdfs) > 0) parts.push(`${counts.pdfs} Modul`);
        const privateQty = Math.max(Number(counts.mentors) || 0, Number(pkg.private_sessions_count) || 0);
        if (privateQty > 0) parts.push(`${privateQty} Sesi Private`);
        return parts.length > 0 ? parts.join(' • ') : 'Rincian sesuai fasilitas paket';
    }

    function buildAvailabilityHtml(pkg) {
        if (pkg.is_owned) return '';

        const hasInfo = Boolean(
            pkg.max_quota ||
            pkg.is_full ||
            pkg.full_note ||
            pkg.registration_open_label ||
            pkg.registration_close_label
        );
        if (!hasInfo) return '';

        const state = pkg.availability_state || 'available';
        let statusLabel = '✅ Kuota Tersedia';
        if (state === 'full') statusLabel = '🔴 Kuota Penuh';
        else if (state === 'upcoming') statusLabel = '🕒 Pendaftaran Segera Dibuka';
        else if (state === 'closed') statusLabel = '⛔ Pendaftaran Ditutup';
        else if (state === 'nearly_full') statusLabel = `⚡ Sisa ${pkg.remaining_quota ?? 0} Kursi!`;

        const countHtml = pkg.max_quota
            ? `<span class="pkg-avail-count">${escapeHtml(pkg.enrolled_count ?? 0)}/${escapeHtml(pkg.max_quota)} peserta</span>`
            : '';

        const barHtml = pkg.max_quota
            ? `<div class="pkg-avail-bar"><div class="pkg-avail-fill" style="width: ${Number(pkg.quota_pct || 0)}%"></div></div>`
            : '';

        const noteHtml = pkg.full_note
            ? `<p class="pkg-avail-note">💬 ${escapeHtml(pkg.full_note)}</p>`
            : '';

        let schedHtml = '';
        if (state === 'upcoming' && pkg.registration_open_label) {
            schedHtml = `<p class="pkg-avail-sched">Mulai dibuka: <strong>${escapeHtml(pkg.registration_open_label)}</strong></p>`;
        } else if (pkg.registration_open_label || pkg.registration_close_label) {
            const parts = [];
            if (pkg.registration_open_label) parts.push(`Buka: <strong>${escapeHtml(pkg.registration_open_label)}</strong>`);
            if (pkg.registration_close_label) parts.push(`Tutup: <strong>${escapeHtml(pkg.registration_close_label)}</strong>`);
            schedHtml = `<p class="pkg-avail-sched">${parts.join(' &bull; ')}</p>`;
        }

        return `
            <div class="pkg-avail-box state-${escapeHtml(state)}">
                <div class="pkg-avail-top">
                    <span class="pkg-avail-status">${statusLabel}</span>
                    ${countHtml}
                </div>
                ${barHtml}
                ${noteHtml}
                ${schedHtml}
            </div>
        `;
    }

    function renderModalItemsList(pkg, items, tabKey) {
        const listEl = document.getElementById('pkg-modal-items-list');
        if (!listEl) return;

        if (items.length === 0) {
            const extraPrivate = Number(pkg.private_sessions_count) > 0
                ? ` Paket ini mencakup kuota ${escapeHtml(pkg.private_sessions_count)} sesi Private 1-on-1.`
                : '';
            listEl.innerHTML =
                `<div class="pkg-modal-empty-items">` +
                `Belum ada daftar konten terlampir untuk kategori ini.${extraPrivate}` +
                `</div>`;
            return;
        }

        const filtered = filterModalItems(items, tabKey);
        if (filtered.length === 0) {
            listEl.innerHTML =
                `<div class="pkg-modal-empty-items">` +
                `Tidak ada item pada tab filter ini.` +
                `</div>`;
            return;
        }

        listEl.innerHTML = filtered.map((item) => {
            const rowClass = item.isOwned ? 'pkg-item-row is-item-owned' : 'pkg-item-row';

            let statusBadge = '';
            if (item.isOwned) {
                statusBadge = '<span class="pkg-owned-tag">✅ Sudah Dimiliki</span>';
            } else if (!pkg.is_owned && pkg.has_overlap) {
                statusBadge = '<span class="pkg-new-tag">✨ Konten Baru</span>';
            } else if (item.isFreePreview) {
                statusBadge = '<span class="pkg-new-tag">🎁 Free Preview</span>';
            }

            const metaHtml = [
                `<span class="pkg-item-badge">${escapeHtml(item.badge)}</span>`,
                ...item.meta.map((m) => `<span>${escapeHtml(m)}</span>`),
            ].join('');

            let ownedViaHtml = '';
            if (item.isOwned) {
                if (item.ownedVia.length > 0) {
                    const sourceText = item.ownedVia.map(escapeHtml).join(', ');
                    ownedViaHtml = `<div class="pkg-owned-via">Sudah aktif melalui paket: <b>${sourceText}</b></div>`;
                } else if (pkg.is_owned) {
                    ownedViaHtml = `<div class="pkg-owned-via">Termasuk dalam paket aktif ini.</div>`;
                }
            }

            return `
                <div class="${rowClass}">
                    <div class="pkg-item-ic ${escapeHtml(item.iconClass)}" aria-hidden="true">${item.iconEmoji}</div>
                    <div class="pkg-item-main">
                        <div class="pkg-item-title-row">
                            <div class="pkg-item-title">${escapeHtml(item.title)}</div>
                            ${statusBadge}
                        </div>
                        <div class="pkg-item-meta">${metaHtml}</div>
                        ${ownedViaHtml}
                    </div>
                </div>
            `;
        }).join('');
    }

    function renderModalTabs(pkg, items) {
        const tabsEl = document.getElementById('pkg-modal-tabs');
        if (!tabsEl) return;

        const counts = pkg.counts || {};
        const tabs = [{ key: 'all', label: 'Semua', count: items.length }];

        if (Number(counts.tryouts) > 0) {
            tabs.push({ key: 'tryouts', label: '📝 Tryout', count: Number(counts.tryouts) });
        }
        if (Number(counts.videos) > 0) {
            tabs.push({ key: 'videos', label: '🎬 Video', count: Number(counts.videos) });
        }
        if (Number(counts.pdfs) > 0) {
            tabs.push({ key: 'pdfs', label: '📄 Modul', count: Number(counts.pdfs) });
        }
        if (Number(counts.mentors) > 0) {
            tabs.push({ key: 'mentors', label: '👨‍🏫 Private', count: Number(counts.mentors) });
        }

        const ownedCount = Number(counts.owned_items) || 0;
        const newCount = Number(counts.new_items) || 0;
        if (!pkg.is_owned && ownedCount > 0) {
            tabs.push({ key: 'owned', label: '✅ Dimiliki', count: ownedCount });
            if (newCount > 0) {
                tabs.push({ key: 'new', label: '✨ Baru', count: newCount });
            }
        }

        tabsEl.style.display = tabs.length > 1 ? 'flex' : 'none';

        tabsEl.innerHTML = tabs.map((t) => {
            const isActive = t.key === currentModalTab;
            return `
                <button type="button"
                    class="pkg-modal-tab ${isActive ? 'active' : ''}"
                    role="tab"
                    aria-selected="${isActive ? 'true' : 'false'}"
                    data-modal-tab="${escapeHtml(t.key)}">
                    <span>${escapeHtml(t.label)}</span>
                    <span class="pkg-mtab-cnt">${escapeHtml(t.count)}</span>
                </button>
            `;
        }).join('');
    }

    // ----------------------------------------------------------------------
    // 3. BUKA & TUTUP MODAL DETAIL PAKET
    // ----------------------------------------------------------------------
    function openPackageModal(pkgId, triggerEl = null) {
        const payload = window.__PACKAGES_MODAL_DATA__ || {};
        const pkg = payload[pkgId] || payload[String(pkgId)];
        const modal = document.getElementById('pkg-detail-modal');
        if (!pkg || !modal) return;

        lastModalTrigger = triggerEl || document.activeElement;
        currentModalPkg = pkg;
        currentModalTab = 'all';

        const badgesEl = document.getElementById('pkg-modal-badges');
        const titleEl = document.getElementById('pkg-modal-title');
        const descEl = document.getElementById('pkg-modal-desc');
        const coverEl = document.getElementById('pkg-modal-cover');
        const priceCardEl = document.getElementById('pkg-modal-price-card');
        const availBoxEl = document.getElementById('pkg-modal-avail-box');
        const overlapEl = document.getElementById('pkg-modal-overlap-banner');
        const pendingEl = document.getElementById('pkg-modal-pending-box');
        const featsSectionEl = document.getElementById('pkg-modal-features-section');
        const featsListEl = document.getElementById('pkg-modal-features-list');
        const totalItemsEl = document.getElementById('pkg-modal-total-items');
        const footLabelEl = document.getElementById('pkg-modal-foot-label');
        const footAmountEl = document.getElementById('pkg-modal-foot-amount');
        const footActionsEl = document.getElementById('pkg-modal-foot-actions');
        const modalBodyEl = modal.querySelector('.pkg-modal-body');

        const isBlocked = !pkg.is_owned && Boolean(pkg.is_unavailable);

        // Header Badges
        if (badgesEl) {
            const badges = [`<span class="pkg-type-pill">${escapeHtml(pkg.type_label || 'Paket')}</span>`];
            if (pkg.badge_text) {
                badges.push(`<span class="pkg-tag-pill">${escapeHtml(pkg.badge_text)}</span>`);
            }
            if (pkg.has_discount && Number(pkg.discount_percent) > 0) {
                badges.push(`<span class="pkg-disc-badge">🔥 Hemat ${escapeHtml(pkg.discount_percent)}%</span>`);
            }
            if (pkg.is_owned) {
                badges.push(`<span class="pkg-owned-tag">✅ Aktif di Akun</span>`);
            }
            badgesEl.innerHTML = badges.join('');
        }

        if (titleEl) {
            titleEl.textContent = pkg.name || 'Detail Paket';
        }

        if (descEl) {
            const desc = String(pkg.short_description || '').trim();
            descEl.textContent = desc;
            descEl.style.display = desc ? '' : 'none';
        }

        // Cover Thumbnail di Modal (dengan auto-fallback Google Drive)
        if (coverEl) {
            if (pkg.thumbnail_url || pkg.thumbnail) {
                coverEl.innerHTML = '';
                const img = document.createElement('img');
                img.alt = pkg.name || 'Thumbnail Paket';
                img.referrerPolicy = 'no-referrer';
                coverEl.appendChild(img);
                coverEl.style.display = 'block';

                attachDriveFallback(img, pkg.thumbnail, pkg.thumbnail_url, () => {
                    coverEl.style.display = 'none';
                    coverEl.innerHTML = '';
                });
            } else {
                coverEl.innerHTML = '';
                coverEl.style.display = 'none';
            }
        }

        // Ringkasan Harga (Tanpa label "Masa aktif 365 hari")
        if (priceCardEl) {
            const oldRowHtml = pkg.has_discount
                ? `
                    <div class="pkg-mpc-old-row">
                        <span class="pkg-mpc-old">${formatRupiah(pkg.price)}</span>
                        <span class="pkg-mpc-save">Hemat ${formatRupiah(pkg.savings_amount)}</span>
                    </div>
                `
                : '';

            const totalContents = Number((pkg.counts || {}).total_items) || 0;
            const rightBadge = totalContents > 0
                ? `<span class="pkg-mpc-pill">📦 ${escapeHtml(totalContents)} Konten Belajar</span>`
                : `<span class="pkg-mpc-pill">✨ ${escapeHtml(pkg.type_label || 'Paket Belajar')}</span>`;

            priceCardEl.innerHTML = `
                <div class="pkg-mpc-left">
                    ${oldRowHtml}
                    <div class="pkg-mpc-now">${formatRupiah(pkg.effective_price)}</div>
                </div>
                <div class="pkg-mpc-right">
                    ${rightBadge}
                    <span class="pkg-mpc-summary">${escapeHtml(buildContentSummaryText(pkg))}</span>
                </div>
            `;
        }

        // Panel Kuota, Full Note & Jadwal Pendaftaran
        if (availBoxEl) {
            const availHtml = buildAvailabilityHtml(pkg);
            if (availHtml) {
                availBoxEl.innerHTML = availHtml;
                availBoxEl.style.display = 'block';
            } else {
                availBoxEl.innerHTML = '';
                availBoxEl.style.display = 'none';
            }
        }

        // Banner Irisan Konten
        if (overlapEl) {
            if (!pkg.is_owned && pkg.has_overlap) {
                const counts = pkg.counts || {};
                const srcList = Array.isArray(pkg.overlap_source_names) && pkg.overlap_source_names.length > 0
                    ? pkg.overlap_source_names.map(escapeHtml).join(', ')
                    : 'paket aktif Anda lainnya';

                const isFull = Boolean(pkg.all_items_owned);
                const heading = isFull
                    ? `Seluruh isi paket ini (${counts.owned_items}/${counts.total_items}) sudah Anda miliki`
                    : `${counts.owned_items} dari ${counts.total_items} isi paket sudah dimiliki (+${counts.new_items} konten baru)`;
                const subText = isFull
                    ? `Semua konten sudah aktif melalui: ${srcList}. Periksa kembali sebelum membeli ulang agar tidak terjadi pembelian ganda.`
                    : `Konten berlabel hijau sudah aktif melalui: ${srcList}. Anda akan mendapatkan ${counts.new_items} konten baru tambahan dari paket ini.`;

                overlapEl.innerHTML = `
                    <div class="pkg-modal-overlap ${isFull ? 'is-full' : ''}">
                        <span class="pkg-mo-ic" aria-hidden="true">${isFull ? 'ℹ️' : '🔄'}</span>
                        <div class="pkg-mo-body">
                            <strong>${escapeHtml(heading)}</strong>
                            <p>${subText}</p>
                        </div>
                    </div>
                `;
                overlapEl.style.display = 'block';
            } else {
                overlapEl.innerHTML = '';
                overlapEl.style.display = 'none';
            }
        }

        // Banner Status Aktif / Invoice Pending
        if (pendingEl) {
            if (pkg.is_owned) {
                pendingEl.innerHTML = `
                    <div class="pkg-owned-status">
                        <span>✅ Paket ini sudah aktif di akun Anda</span>
                        <small>${escapeHtml(pkg.owned_expires_label || 'Seluruh isi paket sudah siap diakses.')}</small>
                    </div>
                `;
                pendingEl.style.display = 'block';
            } else if (!isBlocked && pkg.pending_invoice_url) {
                pendingEl.innerHTML = `
                    <div class="pkg-modal-pending">
                        <div class="pkg-mp-info">
                            <strong>⏳ Anda memiliki tagihan pending untuk paket ini</strong>
                            <span>Invoice <b>${escapeHtml(pkg.pending_invoice_code || '')}</b> belum dibayar. Selesaikan sekarang tanpa checkout ulang.</span>
                        </div>
                        <a href="${escapeHtml(safeUrl(pkg.pending_invoice_url))}" class="pkg-btn-pay pkg-btn-sm">
                            💳 Bayar Invoice &rarr;
                        </a>
                    </div>
                `;
                pendingEl.style.display = 'block';
            } else {
                pendingEl.innerHTML = '';
                pendingEl.style.display = 'none';
            }
        }

        // Fasilitas Utama
        const features = Array.isArray(pkg.features) ? pkg.features.filter((f) => String(f || '').trim() !== '') : [];
        if (featsSectionEl && featsListEl) {
            if (features.length > 0) {
                featsListEl.innerHTML = features
                    .map((f) => `<li>${CHECK_ICON_SVG}<span>${escapeHtml(f)}</span></li>`)
                    .join('');
                featsSectionEl.style.display = '';
            } else {
                featsListEl.innerHTML = '';
                featsSectionEl.style.display = 'none';
            }
        }

        // Rincian Isi Paket & Tabs
        const normalizedItems = normalizePackageItems(pkg);
        if (totalItemsEl) {
            const ownedCount = Number((pkg.counts || {}).owned_items) || 0;
            if (!pkg.is_owned && ownedCount > 0) {
                totalItemsEl.textContent = `${normalizedItems.length} item • ${ownedCount} dimiliki`;
            } else {
                totalItemsEl.textContent = `${normalizedItems.length} item`;
            }
        }

        renderModalTabs(pkg, normalizedItems);
        renderModalItemsList(pkg, normalizedItems, currentModalTab);

        // Footer Harga & Tombol Aksi
        if (footLabelEl && footAmountEl) {
            footAmountEl.classList.remove('is-blocked');
            if (pkg.is_owned) {
                footLabelEl.textContent = 'Status Paket';
                footAmountEl.textContent = 'Aktif di Akun';
            } else if (isBlocked) {
                footLabelEl.textContent = 'Status Pendaftaran';
                footAmountEl.classList.add('is-blocked');
                if (pkg.availability_state === 'full') footAmountEl.textContent = 'Kuota Penuh';
                else if (pkg.availability_state === 'upcoming') footAmountEl.textContent = 'Segera Dibuka';
                else footAmountEl.textContent = 'Pendaftaran Ditutup';
            } else {
                footLabelEl.textContent = 'Total Pembayaran';
                footAmountEl.textContent = formatRupiah(pkg.effective_price);
            }
        }

        if (footActionsEl) {
            if (pkg.is_owned) {
                const paketkuUrl = buildPaketkuUrl(pkg.id);
                const actionBtn = paketkuUrl
                    ? `<a href="${escapeHtml(safeUrl(paketkuUrl))}" class="pkg-btn pkg-btn-primary">📦 Buka Paketku &rarr;</a>`
                    : `<button type="button" class="pkg-btn pkg-btn-owned" disabled>✅ Sudah Aktif</button>`;
                footActionsEl.innerHTML =
                    `<button type="button" class="pkg-btn pkg-btn-outline" data-modal-close>Tutup</button>` +
                    actionBtn;
            } else if (isBlocked) {
                const waLabel = pkg.availability_state === 'full'
                    ? '💬 Daftar Waitlist WA'
                    : (pkg.availability_state === 'upcoming' ? '🔔 Ingatkan via WA' : '💬 Tanya Batch Berikutnya');
                footActionsEl.innerHTML =
                    `<button type="button" class="pkg-btn pkg-btn-outline" data-modal-close>Tutup</button>` +
                    `<a href="${escapeHtml(safeUrl(pkg.wa_inquiry_url))}" target="_blank" rel="noopener noreferrer" class="pkg-btn pkg-btn-waitlist">${waLabel}</a>`;
            } else {
                const ctaLabel = pkg.pending_invoice_url
                    ? 'Checkout Baru →'
                    : (pkg.all_items_owned ? 'Tetap Checkout →' : '💳 Lanjut Checkout →');
                footActionsEl.innerHTML =
                    `<button type="button" class="pkg-btn pkg-btn-outline" data-modal-close>Tutup</button>` +
                    `<a href="${escapeHtml(safeUrl(pkg.checkout_url))}" class="pkg-btn pkg-btn-primary">${ctaLabel}</a>`;
            }
        }

        if (modalBodyEl) {
            modalBodyEl.scrollTop = 0;
        }

        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('pkg-modal-open');

        const closeBtn = document.getElementById('pkg-modal-close-btn');
        if (closeBtn) {
            setTimeout(() => closeBtn.focus(), 20);
        }
    }

    function closePackageModal() {
        const modal = document.getElementById('pkg-detail-modal');
        if (!modal || !modal.classList.contains('is-open')) return;

        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('pkg-modal-open');

        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
            lastModalTrigger = null;
        }
    }

    // Ekspos helper global bila dibutuhkan script lain
    window.openPackageDetailModal = openPackageModal;
    window.closePackageDetailModal = closePackageModal;

    // ----------------------------------------------------------------------
    // 4. INISIALISASI INTERAKSI SAAT DOM SIAP
    // ----------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', () => {
        hydrateCardThumbnails();

        const grid = document.getElementById('pkg-grid');
        const cards = Array.from(document.querySelectorAll('.pkg-card'));
        const typeChips = document.querySelectorAll('#pkg-filters .pkg-chip');
        const ownedBtns = document.querySelectorAll('#pkg-owned-filters .pkg-seg-btn');
        const localSearch = document.getElementById('pkg-live-search');
        const clearSearchBtn = document.getElementById('pkg-clear-search');
        const globalSearch = document.getElementById('fp-global-search');
        const resultCountEl = document.getElementById('pkg-result-count');
        const emptyFilterEl = document.getElementById('pkg-filter-empty');
        const resetFilterBtn = document.getElementById('pkg-reset-filters');

        let selectedType = 'all';
        let selectedOwned = 'all';

        function syncClearBtn() {
            if (!clearSearchBtn || !localSearch) return;
            clearSearchBtn.style.display = localSearch.value.trim() ? 'inline-flex' : 'none';
        }

        function applyPackageFilters() {
            const kw = (localSearch?.value || '').trim().toLowerCase();
            const hasActiveFilter = Boolean(kw) || selectedType !== 'all' || selectedOwned !== 'all';
            let visibleCount = 0;

            cards.forEach((card) => {
                const matchType =
                    selectedType === 'all' ||
                    (selectedType === 'promo' ? card.dataset.promo === '1' : card.dataset.type === selectedType);

                const matchOwned =
                    selectedOwned === 'all' ||
                    (selectedOwned === 'available'
                        ? card.dataset.owned === 'available' && card.dataset.unavailable !== '1'
                        : card.dataset.owned === selectedOwned);

                const matchText = !kw || (card.dataset.search || '').includes(kw);
                const visible = matchType && matchOwned && matchText;

                card.style.display = visible ? '' : 'none';
                if (visible) visibleCount++;
            });

            if (resultCountEl) {
                resultCountEl.textContent = hasActiveFilter
                    ? `${visibleCount} dari ${cards.length} paket`
                    : `${cards.length} paket`;
            }

            if (emptyFilterEl) {
                const showEmpty = cards.length > 0 && visibleCount === 0;
                emptyFilterEl.style.display = showEmpty ? 'block' : 'none';
                if (grid) grid.style.display = showEmpty ? 'none' : '';
            }

            syncClearBtn();
        }

        // Filter Tipe Paket & Promo
        typeChips.forEach((chip) => {
            chip.addEventListener('click', () => {
                typeChips.forEach((c) => c.classList.remove('active'));
                chip.classList.add('active');
                selectedType = chip.dataset.type || 'all';
                applyPackageFilters();
            });
        });

        // Filter Status Kepemilikan (Semua / Tersedia / Aktif)
        ownedBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                ownedBtns.forEach((b) => b.classList.remove('active'));
                btn.classList.add('active');
                selectedOwned = btn.dataset.owned || 'all';
                applyPackageFilters();
            });
        });

        // Sinkronisasi Pencarian Lokal & Global Topbar
        localSearch?.addEventListener('input', () => {
            if (globalSearch && globalSearch.value !== localSearch.value) {
                globalSearch.value = localSearch.value;
            }
            applyPackageFilters();
        });

        globalSearch?.addEventListener('input', () => {
            if (localSearch && localSearch.value !== globalSearch.value) {
                localSearch.value = globalSearch.value;
            }
            applyPackageFilters();
        });

        clearSearchBtn?.addEventListener('click', () => {
            if (localSearch) localSearch.value = '';
            if (globalSearch) globalSearch.value = '';
            applyPackageFilters();
            localSearch?.focus();
        });

        resetFilterBtn?.addEventListener('click', () => {
            selectedType = 'all';
            selectedOwned = 'all';

            if (localSearch) localSearch.value = '';
            if (globalSearch) globalSearch.value = '';

            typeChips.forEach((c) => c.classList.toggle('active', c.dataset.type === 'all'));
            ownedBtns.forEach((b) => b.classList.toggle('active', b.dataset.owned === 'all'));

            applyPackageFilters();
        });

        syncClearBtn();

        // Filter Status Riwayat Transaksi (Desktop Table + Mobile Cards)
        const trxChips = document.querySelectorAll('#pkg-trx-filters .pkg-chip');
        const trxTableRows = Array.from(document.querySelectorAll('.pkg-trx-table tbody .js-trx-item'));
        const trxMobileCards = Array.from(document.querySelectorAll('.pkg-trx-mobile-list .js-trx-item'));
        const trxEmptyFilter = document.getElementById('pkg-trx-filter-empty');

        function applyTransactionFilter(status) {
            const target = status || 'all';

            trxChips.forEach((chip) => {
                chip.classList.toggle('active', chip.dataset.trxStatus === target);
            });

            let visibleTable = 0;
            trxTableRows.forEach((row) => {
                const match = target === 'all' || row.dataset.trxStatus === target;
                row.style.display = match ? '' : 'none';
                if (match) visibleTable++;
            });

            let visibleMobile = 0;
            trxMobileCards.forEach((card) => {
                const match = target === 'all' || card.dataset.trxStatus === target;
                card.style.display = match ? '' : 'none';
                if (match) visibleMobile++;
            });

            if (trxEmptyFilter) {
                const totalItems = trxTableRows.length > 0 ? trxTableRows.length : trxMobileCards.length;
                const shownItems = trxTableRows.length > 0 ? visibleTable : visibleMobile;
                trxEmptyFilter.style.display = totalItems > 0 && shownItems === 0 ? 'block' : 'none';
            }
        }

        trxChips.forEach((chip) => {
            chip.addEventListener('click', () => {
                applyTransactionFilter(chip.dataset.trxStatus || 'all');
            });
        });

        // Smooth Scroll + Auto-Filter Transaksi jika tombol memiliki data-trx-jump
        document.querySelectorAll('.js-scroll-to').forEach((link) => {
            link.addEventListener('click', (e) => {
                const href = link.getAttribute('href') || '';
                if (!href.startsWith('#') || href.length < 2) return;

                const targetEl = document.querySelector(href);
                if (!targetEl) return;

                e.preventDefault();
                if (link.dataset.trxJump) {
                    applyTransactionFilter(link.dataset.trxJump);
                }
                targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });

        // Salin Kode Invoice
        document.querySelectorAll('.js-copy-invoice').forEach((btn) => {
            btn.addEventListener('click', () => {
                const code = btn.dataset.copy || '';
                if (!code) return;

                if (!btn.dataset.origHtml) {
                    btn.dataset.origHtml = btn.innerHTML;
                }

                copyText(code)
                    .then(() => {
                        btn.classList.add('is-copied');
                        btn.innerHTML = COPIED_ICON_SVG;
                        showToast(`Kode invoice ${code} berhasil disalin`);

                        setTimeout(() => {
                            btn.classList.remove('is-copied');
                            if (btn.dataset.origHtml) {
                                btn.innerHTML = btn.dataset.origHtml;
                            }
                        }, 1800);
                    })
                    .catch(() => {
                        showToast('Gagal menyalin kode invoice', true);
                    });
            });
        });

        // Trigger Modal Detail Paket (Tombol & Cover Thumbnail + Aksesibilitas Keyboard)
        document.querySelectorAll('.js-open-pkg-modal').forEach((trigger) => {
            trigger.addEventListener('click', () => {
                const pkgId = trigger.dataset.pkgId;
                if (pkgId) {
                    openPackageModal(pkgId, trigger);
                }
            });

            if (trigger.getAttribute('role') === 'button') {
                trigger.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        const pkgId = trigger.dataset.pkgId;
                        if (pkgId) {
                            openPackageModal(pkgId, trigger);
                        }
                    }
                });
            }
        });

        // Event Delegation di dalam Modal Detail Paket (Tabs & Tombol Tutup)
        const modal = document.getElementById('pkg-detail-modal');
        const closeBtn = document.getElementById('pkg-modal-close-btn');

        closeBtn?.addEventListener('click', closePackageModal);

        modal?.addEventListener('click', (e) => {
            if (e.target === modal) {
                closePackageModal();
                return;
            }

            if (e.target.closest('[data-modal-close]')) {
                closePackageModal();
                return;
            }

            const tabBtn = e.target.closest('.pkg-modal-tab');
            if (tabBtn && currentModalPkg) {
                const nextTab = tabBtn.dataset.modalTab || 'all';
                if (nextTab === currentModalTab) return;

                currentModalTab = nextTab;
                modal.querySelectorAll('.pkg-modal-tab').forEach((t) => {
                    const active = t.dataset.modalTab === currentModalTab;
                    t.classList.toggle('active', active);
                    t.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                renderModalItemsList(
                    currentModalPkg,
                    normalizePackageItems(currentModalPkg),
                    currentModalTab
                );
            }
        });

        // Modal Konfirmasi Hapus Riwayat Transaksi
        const delModal = document.getElementById('pkg-delete-trx-modal');
        const delForm = document.getElementById('pkg-delete-trx-form');
        const delInvoiceEl = document.getElementById('pkg-del-trx-invoice');
        const delPkgEl = document.getElementById('pkg-del-trx-package');
        const delAmtEl = document.getElementById('pkg-del-trx-amount');
        const delSubmitBtn = document.getElementById('pkg-del-trx-submit');
        let lastDelTrigger = null;

        function openDeleteTrxModal(btn) {
            if (!delModal || !delForm) return;
            lastDelTrigger = btn;

            delForm.setAttribute('action', safeUrl(btn.dataset.deleteUrl));
            if (delInvoiceEl) delInvoiceEl.textContent = btn.dataset.invoice || '-';
            if (delPkgEl) delPkgEl.textContent = btn.dataset.package || 'Paket Belajar';
            if (delAmtEl) delAmtEl.textContent = btn.dataset.amount || 'Rp 0';
            if (delSubmitBtn) {
                delSubmitBtn.disabled = false;
                delSubmitBtn.textContent = '🗑️ Ya, Hapus Transaksi';
            }

            delModal.classList.add('is-open');
            delModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('pkg-modal-open');
        }

        function closeDeleteTrxModal() {
            if (!delModal || !delModal.classList.contains('is-open')) return;
            delModal.classList.remove('is-open');
            delModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('pkg-modal-open');

            if (lastDelTrigger && typeof lastDelTrigger.focus === 'function') {
                lastDelTrigger.focus();
                lastDelTrigger = null;
            }
        }

        document.querySelectorAll('.js-delete-trx').forEach((btn) => {
            btn.addEventListener('click', () => openDeleteTrxModal(btn));
        });

        delModal?.addEventListener('click', (e) => {
            if (e.target === delModal || e.target.closest('[data-del-modal-close]')) {
                closeDeleteTrxModal();
            }
        });

        delForm?.addEventListener('submit', () => {
            if (delSubmitBtn) {
                delSubmitBtn.disabled = true;
                delSubmitBtn.textContent = 'Menghapus...';
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            if (delModal?.classList.contains('is-open')) {
                closeDeleteTrxModal();
            } else if (modal?.classList.contains('is-open')) {
                closePackageModal();
            }
        });
    });
})();