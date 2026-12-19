document.addEventListener('DOMContentLoaded', () => {
    // 1. Filter & Pencarian Kartu Tryout Nilai Tertinggi
    const cards = Array.from(document.querySelectorAll('.dg-card'));
    const chips = document.querySelectorAll('#diag-filters .fp-filter-chip');
    const searchInput = document.getElementById('fp-global-search');
    const emptyState = document.getElementById('dg-filter-empty');
    const resetBtn = document.getElementById('dg-reset-filter');

    let activeFilter = 'all';

    function applyTryoutFilter() {
        const keyword = (searchInput?.value || '').trim().toLowerCase();
        let visibleCount = 0;

        cards.forEach(card => {
            const matchStatus = activeFilter === 'all' || card.dataset.status === activeFilter;
            const matchText = !keyword || (card.dataset.search || '').includes(keyword);
            const show = matchStatus && matchText;

            card.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        if (emptyState && cards.length > 0) {
            emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    chips.forEach(chip => {
        chip.addEventListener('click', () => {
            chips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            activeFilter = chip.dataset.filter || 'all';
            applyTryoutFilter();
        });
    });

    searchInput?.addEventListener('input', applyTryoutFilter);

    resetBtn?.addEventListener('click', () => {
        activeFilter = 'all';
        if (searchInput) searchInput.value = '';
        chips.forEach(c => c.classList.toggle('active', c.dataset.filter === 'all'));
        applyTryoutFilter();
    });

    // 2. Filter Status Akumulasi Peta Kompetensi Sub-Topik
    const topicChips = document.querySelectorAll('#topic-filters .fp-filter-chip');
    const topicCards = document.querySelectorAll('#dg-topic-grid .dg-topic-card');

    topicChips.forEach(chip => {
        chip.addEventListener('click', () => {
            topicChips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            const target = chip.dataset.topicFilter || 'all';

            topicCards.forEach(card => {
                const status = card.dataset.topicStatus || '';
                card.style.display = (target === 'all' || status === target) ? '' : 'none';
            });
        });
    });
});