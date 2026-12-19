document.addEventListener('DOMContentLoaded', () => {
    const typeBtns = document.querySelectorAll('#to-filters .fp-filter-chip');
    const pkgBtns = document.querySelectorAll('#to-pkg-filters .fp-filter-chip');
    const groups = document.querySelectorAll('.to-pkg-group');
    const searchInput = document.querySelector('input[type="search"], #fp-global-search');

    let activeType = 'all';
    let activePkg = 'all';
    let searchQuery = '';

    function applyFilters() {
        groups.forEach(group => {
            const groupPkg = group.dataset.pkgGroup;
            const pkgMatches = (activePkg === 'all' || groupPkg === activePkg);

            if (!pkgMatches) {
                group.style.display = 'none';
                return;
            }

            const cards = group.querySelectorAll('.to-card');
            if (cards.length === 0) {
                // Paket tanpa tryout tetap tampil hanya jika tidak sedang filter tipe/cari
                group.style.display = (activeType === 'all' && searchQuery === '') ? '' : 'none';
                return;
            }

            let visibleCount = 0;
            cards.forEach(card => {
                const matchType = (activeType === 'all' || card.dataset.type === activeType);
                const matchSearch = (searchQuery === '' || (card.dataset.search || '').includes(searchQuery));
                const show = matchType && matchSearch;

                card.style.display = show ? '' : 'none';
                if (show) visibleCount++;
            });

            group.style.display = visibleCount > 0 ? '' : 'none';
        });
    }

    typeBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            typeBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            activeType = btn.dataset.type;
            applyFilters();
        });
    });

    pkgBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            pkgBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            activePkg = btn.dataset.pkg;
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', (e) => {
            searchQuery = e.target.value.trim().toLowerCase();
            applyFilters();
        });
    }
});