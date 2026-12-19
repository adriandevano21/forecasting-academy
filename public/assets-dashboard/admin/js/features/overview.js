document.addEventListener('DOMContentLoaded', () => {
    // Animasi halus kartu KPI saat halaman dimuat
    document.querySelectorAll('.kpi-card').forEach((card, idx) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(8px)';
        setTimeout(() => {
            card.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            card.style.opacity = '1';
            card.style.transform = 'translateY(0)';
        }, idx * 60);
    });
});