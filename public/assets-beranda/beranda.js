document.addEventListener('DOMContentLoaded', () => {
    const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /* ======================================================================
       0. ANTI-BFCACHE (SAFARI iOS / CHROME MOBILE BACK-FORWARD CACHE)
       ====================================================================== */
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    /* ======================================================================
       1. MENU HAMBURGER NAVIGASI HANDPHONE
       ====================================================================== */
    const mobileMenuToggle = document.getElementById('mobile-menu-toggle');
    const navLinks = document.getElementById('nav-links');

    if (mobileMenuToggle && navLinks) {
        mobileMenuToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            mobileMenuToggle.classList.toggle('active');
            navLinks.classList.toggle('active');
        });

        navLinks.querySelectorAll('a, button').forEach((item) => {
            item.addEventListener('click', () => {
                mobileMenuToggle.classList.remove('active');
                navLinks.classList.remove('active');
            });
        });

        document.addEventListener('click', (e) => {
            if (!navLinks.contains(e.target) && !mobileMenuToggle.contains(e.target)) {
                mobileMenuToggle.classList.remove('active');
                navLinks.classList.remove('active');
            }
        });
    }

    /* ======================================================================
       2. ANIMASI BACKGROUND CANVAS HALUS & EFEK KLIK RIPPLE MINIMALIS
       ====================================================================== */
    const canvas = document.getElementById('bg-canvas');
    if (canvas && canvas.getContext && !prefersReducedMotion) {
        const ctx = canvas.getContext('2d');
        let width = (canvas.width = window.innerWidth);
        let height = (canvas.height = window.innerHeight);

        window.addEventListener('resize', () => {
            width = canvas.width = window.innerWidth;
            height = canvas.height = window.innerHeight;
        });

        const particleCount = window.innerWidth < 768 ? 14 : 30;
        const particles = Array.from({ length: particleCount }, () => ({
            x: Math.random() * width,
            y: Math.random() * height,
            vx: (Math.random() - 0.5) * 0.35,
            vy: (Math.random() - 0.5) * 0.35,
            radius: Math.random() * 1.8 + 1,
        }));

        function drawBackground() {
            ctx.clearRect(0, 0, width, height);

            particles.forEach((p, i) => {
                p.x += p.vx;
                p.y += p.vy;

                if (p.x < 0 || p.x > width) p.vx *= -1;
                if (p.y < 0 || p.y > height) p.vy *= -1;

                ctx.beginPath();
                ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(37, 99, 235, 0.14)';
                ctx.fill();

                for (let j = i + 1; j < particles.length; j++) {
                    const p2 = particles[j];
                    const dist = Math.hypot(p.x - p2.x, p.y - p2.y);
                    if (dist < 135) {
                        ctx.beginPath();
                        ctx.moveTo(p.x, p.y);
                        ctx.lineTo(p2.x, p2.y);
                        ctx.strokeStyle = `rgba(37, 99, 235, ${0.075 * (1 - dist / 135)})`;
                        ctx.lineWidth = 1;
                        ctx.stroke();
                    }
                }
            });

            requestAnimationFrame(drawBackground);
        }
        drawBackground();
    }

    if (!prefersReducedMotion) {
        window.addEventListener('pointerdown', (e) => {
            const ripple = document.createElement('div');
            ripple.className = 'click-ripple';
            ripple.style.left = `${e.clientX}px`;
            ripple.style.top = `${e.clientY}px`;
            document.body.appendChild(ripple);
            setTimeout(() => ripple.remove(), 550);
        });
    }

    /* ======================================================================
       3. FILTER KATEGORI PAKET (DEFAULT: PROMO🔥)
          Tab: Semua Paket | Promo🔥 | TryOut | Per Materi | Exclusive Class
       ====================================================================== */
    const packageSection = document.getElementById('paket');
    const filterButtons = document.querySelectorAll('.package-filters .filter-btn');
    const packageCards = document.querySelectorAll('#packages-grid .package-card');
    const emptyStateEl = document.getElementById('pkg-empty-state');
    const emptyTitleEl = document.getElementById('pkg-empty-title');
    const emptyDescEl = document.getElementById('pkg-empty-desc');
    const btnEmptyShowAll = document.getElementById('btn-empty-show-all');

    const emptyCopyMap = {
        promo: {
            title: 'Promo spesial sedang diperbarui 🔥',
            desc: 'Saat ini belum ada paket promo aktif. Lihat semua paket reguler kami untuk tetap mulai belajar hari ini.',
        },
        tryout: {
            title: 'Belum ada paket TryOut aktif',
            desc: 'Cek kategori lain atau lihat seluruh katalog paket belajar Forecasting Academy.',
        },
        per_materi: {
            title: 'Belum ada paket Per Materi aktif',
            desc: 'Kamu bisa memilih paket Bundling atau TryOut lengkap melalui tombol di bawah.',
        },
        exclusive: {
            title: 'Belum ada Exclusive Class yang dibuka',
            desc: 'Hubungi Admin via WhatsApp untuk info gelombang Exclusive Class & Mentoring 1-on-1 berikutnya.',
        },
        all: {
            title: 'Katalog paket belum tersedia',
            desc: 'Silakan hubungi Admin Forecasting Academy melalui WhatsApp untuk informasi pendaftaran.',
        },
    };

    function applyPackageFilter(filterValue, animate = true) {
        let visibleCount = 0;

        filterButtons.forEach((btn) => {
            const isMatch = btn.getAttribute('data-filter') === filterValue;
            btn.classList.toggle('active', isMatch);
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');

            if (isMatch && animate && window.innerWidth <= 768) {
                btn.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
            }
        });

        packageCards.forEach((card) => {
            const tags = (card.getAttribute('data-filters') || 'all').trim().split(/\s+/);
            const shouldShow = filterValue === 'all' || tags.includes(filterValue);

            card.classList.remove('pkg-pop-in');

            if (shouldShow) {
                card.classList.remove('pkg-hidden');
                // Pastikan kartu tidak pernah tertahan animasi reveal saat pindah tab
                card.classList.add('visible');
                if (animate && !prefersReducedMotion) {
                    void card.offsetWidth;
                    card.classList.add('pkg-pop-in');
                }
                visibleCount++;
            } else {
                card.classList.add('pkg-hidden');
            }
        });

        if (emptyStateEl) {
            if (visibleCount === 0) {
                const copy = emptyCopyMap[filterValue] || emptyCopyMap.all;
                if (emptyTitleEl) emptyTitleEl.textContent = copy.title;
                if (emptyDescEl) emptyDescEl.textContent = copy.desc;
                if (btnEmptyShowAll) {
                    btnEmptyShowAll.style.display = filterValue === 'all' ? 'none' : 'inline-flex';
                }
                emptyStateEl.style.display = 'block';
            } else {
                emptyStateEl.style.display = 'none';
            }
        }
    }

    if (filterButtons.length > 0) {
        filterButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetFilter = btn.getAttribute('data-filter') || 'all';
                applyPackageFilter(targetFilter, true);
            });
        });

        btnEmptyShowAll?.addEventListener('click', () => {
            applyPackageFilter('all', true);
        });

        // Terapkan filter default dari Blade (default: 'promo')
        const defaultFilter = packageSection?.getAttribute('data-default-filter') || 'promo';
        applyPackageFilter(defaultFilter, false);
    }

    /* ======================================================================
       4. POPUP MODAL LOGIN BERANIMASI & SHOW/HIDE PASSWORD
       ====================================================================== */
    const loginModal = document.getElementById('login-modal');
    const btnLoginTrigger = document.getElementById('btn-login-trigger');
    const modalClose = document.getElementById('modal-close');
    const modalSelectedPkg = document.getElementById('modal-selected-pkg');
    const pkgTriggers = document.querySelectorAll('.login-modal-trigger');
    const togglePassBtn = document.getElementById('toggle-pass-btn');
    const loginPasswordInput = document.getElementById('login-password');
    const waTooltip = document.getElementById('wa-tooltip');

    function openModal(pkgName = null) {
        if (!loginModal) return;

        if (pkgName && modalSelectedPkg) {
            modalSelectedPkg.innerHTML = `Anda memilih <strong>${escapeHtml(pkgName)}</strong>. Masuk atau daftar untuk melanjutkan.`;
        } else if (modalSelectedPkg) {
            modalSelectedPkg.innerHTML = `Akses materi pembelajaran, simulasi CBT, dan laporan kompetensi Anda.`;
        }

        // Sembunyikan tooltip WA saat modal terbuka agar tampilan fokus
        waTooltip?.classList.remove('is-visible');

        loginModal.classList.remove('active');
        void loginModal.offsetWidth;
        loginModal.classList.add('active');
        document.body.classList.add('modal-open');
    }

    function closeModal() {
        if (!loginModal) return;
        loginModal.classList.remove('active');
        document.body.classList.remove('modal-open');
    }

    if (loginModal?.classList.contains('active')) {
        document.body.classList.add('modal-open');
    }

    btnLoginTrigger?.addEventListener('click', () => openModal());
    pkgTriggers.forEach((btn) => {
        btn.addEventListener('click', () => openModal(btn.getAttribute('data-package')));
    });

    modalClose?.addEventListener('click', closeModal);
    loginModal?.addEventListener('click', (e) => {
        if (e.target === loginModal) closeModal();
    });

    window.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && loginModal?.classList.contains('active')) {
            closeModal();
        }
    });

    togglePassBtn?.addEventListener('click', () => {
        if (!loginPasswordInput) return;
        const isPassword = loginPasswordInput.type === 'password';
        loginPasswordInput.type = isPassword ? 'text' : 'password';
        togglePassBtn.classList.toggle('showing', isPassword);

        const eyeOpen = togglePassBtn.querySelector('.eye-open');
        const eyeClosed = togglePassBtn.querySelector('.eye-closed');
        if (eyeOpen && eyeClosed) {
            eyeOpen.style.display = isPassword ? 'none' : 'block';
            eyeClosed.style.display = isPassword ? 'block' : 'none';
        }
    });

    /* ======================================================================
       5. FLOATING WHATSAPP TOOLTIP CONTROLLER (0822-8599-3357)
       ====================================================================== */
    const waTooltipClose = document.getElementById('wa-tooltip-close');
    const WA_TOOLTIP_STORAGE_KEY = 'fac_wa_tooltip_dismissed';

    if (waTooltip) {
        let isDismissed = false;
        try {
            isDismissed = sessionStorage.getItem(WA_TOOLTIP_STORAGE_KEY) === '1';
        } catch (_) {}

        if (!isDismissed) {
            setTimeout(() => {
                if (!loginModal?.classList.contains('active')) {
                    waTooltip.classList.add('is-visible');
                }
            }, 2200);
        }

        waTooltipClose?.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            waTooltip.classList.remove('is-visible');
            try {
                sessionStorage.setItem(WA_TOOLTIP_STORAGE_KEY, '1');
            } catch (_) {}
        });
    }

    /* ======================================================================
       6. AUTO-FALLBACK THUMBNAIL GOOGLE DRIVE PADA KARTU PAKET BERANDA
       ====================================================================== */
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

    document.querySelectorAll('.pkg-cover-img').forEach((img) => {
        const rawSrc = (img.getAttribute('data-raw-src') || img.getAttribute('src') || '').trim();
        const driveId = extractGoogleDriveFileId(rawSrc);
        if (!driveId) return;

        const candidates = [
            `https://drive.google.com/thumbnail?id=${driveId}&sz=w1600`,
            `https://lh3.googleusercontent.com/d/${driveId}=w1600`,
            `https://drive.google.com/uc?export=view&id=${driveId}`,
        ];

        let idx = 0;
        img.referrerPolicy = 'no-referrer';

        const tryNextCandidate = () => {
            idx++;
            if (idx < candidates.length) {
                img.src = candidates[idx];
            }
        };

        img.addEventListener('error', tryNextCandidate);

        // Tangani jika gambar sempat gagal dimuat sebelum DOMContentLoaded selesai
        if (img.complete && img.naturalWidth === 0) {
            tryNextCandidate();
        }
    });

    /* ======================================================================
       7. NAVBAR SCROLL & REVEAL ANIMATION (AMAN DI SEMUA DEVICE)
       ====================================================================== */
    const navbar = document.getElementById('navbar');
    window.addEventListener('scroll', () => {
        if (window.scrollY > 16) {
            navbar?.classList.add('scrolled');
        } else {
            navbar?.classList.remove('scrolled');
        }
    });

    const revealItems = document.querySelectorAll('.reveal-up');
    if ('IntersectionObserver' in window && revealItems.length > 0 && !prefersReducedMotion) {
        document.documentElement.classList.add('js-reveal-enabled');

        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                        observer.unobserve(entry.target);
                    }
                });
            },
            { threshold: 0.05 }
        );

        revealItems.forEach((el) => {
            const rect = el.getBoundingClientRect();
            if (rect.top < window.innerHeight * 0.95) {
                el.classList.add('visible');
            } else {
                observer.observe(el);
            }
        });
    } else {
        revealItems.forEach((el) => el.classList.add('visible'));
    }
});