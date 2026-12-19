document.addEventListener('DOMContentLoaded', () => {
    const cards = document.querySelectorAll('.mt-card');
    const chips = document.querySelectorAll('#mat-filters .fp-filter-chip');
    const searchInput = document.getElementById('fp-global-search');
    let selectedSubj = 'all';

    function filterMaterials() {
        const kw = (searchInput?.value || '').trim().toLowerCase();
        cards.forEach(card => {
            const matchSubj = selectedSubj === 'all' || card.dataset.subj === selectedSubj;
            const matchText = !kw || (card.dataset.search || '').includes(kw);
            card.style.display = (matchSubj && matchText) ? '' : 'none';
        });
    }

    chips.forEach(chip => {
        chip.addEventListener('click', () => {
            chips.forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            selectedSubj = chip.dataset.subj;
            filterMaterials();
        });
    });

    searchInput?.addEventListener('input', filterMaterials);

    document.querySelectorAll('.js-play-video').forEach(btn => {
        btn.addEventListener('click', () => {
            const title = btn.dataset.title || 'Video Materi';
            const rawUrl = (btn.dataset.url || '').trim();
            let embedHtml = '';

            if (rawUrl.includes('youtube.com/watch?v=')) {
                const vidId = new URL(rawUrl).searchParams.get('v');
                embedHtml = `<div class="mt-embed-wrap"><iframe src="https://www.youtube.com/embed/${vidId}" allowfullscreen></iframe></div>`;
            } else if (rawUrl.includes('youtu.be/')) {
                const vidId = rawUrl.split('youtu.be/')[1].split('?')[0];
                embedHtml = `<div class="mt-embed-wrap"><iframe src="https://www.youtube.com/embed/${vidId}" allowfullscreen></iframe></div>`;
            }

            window.openFpModal({
                icon: '🎬',
                title: title,
                body: embedHtml ? 'Selamat menyimak materi pembelajaran!' : 'Player video LMS siap memuat rekaman materi beserta pelacak progres otomatis.',
                extraHtml: embedHtml,
                okText: 'Tutup Player'
            });
        });
    });
});