document.addEventListener('DOMContentLoaded', () => {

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
    if (canvas && canvas.getContext) {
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
            radius: Math.random() * 1.8 + 1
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

    // Efek ripple lembut saat klik
    window.addEventListener('pointerdown', (e) => {
        const ripple = document.createElement('div');
        ripple.className = 'click-ripple';
        ripple.style.left = `${e.clientX}px`;
        ripple.style.top = `${e.clientY}px`;
        document.body.appendChild(ripple);
        setTimeout(() => ripple.remove(), 550);
    });

    /* ======================================================================
       3. FILTER KATEGORI PAKET PEMBELAJARAN
       ====================================================================== */
    const filterButtons = document.querySelectorAll('.filter-btn');
    const packageCards = document.querySelectorAll('.package-card');

    filterButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            filterButtons.forEach((b) => b.classList.remove('active'));
            btn.classList.add('active');

            const filterValue = btn.getAttribute('data-filter');
            packageCards.forEach((card) => {
                const category = card.getAttribute('data-category');
                const matchPrivateCustom =
                    filterValue === 'private_1on1' &&
                    (category === 'private_1on1' || category === 'custom');

                if (filterValue === 'all' || category === filterValue || matchPrivateCustom) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    });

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

    function openModal(pkgName = null) {
        if (!loginModal) return;

        if (pkgName && modalSelectedPkg) {
            modalSelectedPkg.innerHTML = `Anda memilih <strong>${pkgName}</strong>. Masuk atau daftar untuk melanjutkan.`;
        } else if (modalSelectedPkg) {
            modalSelectedPkg.innerHTML = `Akses materi pembelajaran, simulasi CBT, dan laporan kompetensi Anda.`;
        }

        // Reset singkat agar animasi masuk & stagger selalu halus setiap dibuka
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
       5. NAVBAR SCROLL & REVEAL ANIMATION (AMAN DI SEMUA DEVICE)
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
    if ('IntersectionObserver' in window && revealItems.length > 0) {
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