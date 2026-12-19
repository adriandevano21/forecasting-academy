document.addEventListener('DOMContentLoaded', () => {
    const cards = document.querySelectorAll('.pk-card');
    const chips = document.querySelectorAll('#pkg-filters .fp-filter-chip');
    const searchInput = document.getElementById('fp-global-search');
    let selectedType = 'all';

    function filterPackages() {
        const kw = (searchInput?.value || '').trim().toLowerCase();
        cards.forEach(card => {
            const matchType = selectedType === 'all' || card.dataset.type === selectedType;
            const matchText = !kw || (card.dataset.search || '').includes(kw);
            card.style.display = (matchType && matchText) ? '' : 'none';
        });
    }

    chips.forEach(chip => {
        chip.addEventListener('click', () => {
            chips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            selectedType = chip.dataset.type;
            filterPackages();
        });
    });

    searchInput?.addEventListener('input', filterPackages);

    document.querySelectorAll('.js-buy-pkg').forEach(btn => {
        btn.addEventListener('click', () => {
            window.openFpModal({
                icon: '💳',
                title: `Checkout: ${btn.dataset.name}`,
                body: `Total tagihan ${btn.dataset.price}. Pembayaran mendukung QRIS dan Virtual Account aktif otomatis.`,
                okText: 'Lanjutkan nanti'
            });
        });
    });
});