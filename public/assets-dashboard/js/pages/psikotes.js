document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.js-psiko-start').forEach(btn => {
        btn.addEventListener('click', () => {
            window.openFpModal({
                icon: '🧠',
                title: btn.dataset.title,
                body: btn.dataset.msg,
                okText: 'Siap Mulai!'
            });
        });
    });
});