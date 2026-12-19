document.addEventListener('DOMContentLoaded', () => {
    // Toggle lihat / sembunyikan password
    document.querySelectorAll('[data-toggle-pwd]').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.togglePwd);
            if (!input) return;
            const isPwd = input.type === 'password';
            input.type = isPwd ? 'text' : 'password';
            btn.textContent = isPwd ? '🙈' : '👁️';
        });
    });

    // Indikator kekuatan password & kecocokan konfirmasi
    const pwd = document.getElementById('new_password');
    const confirmPwd = document.getElementById('new_password_confirmation');
    const strengthBox = document.getElementById('st-strength');
    const strengthFill = document.getElementById('st-strength-fill');
    const strengthLbl = document.getElementById('st-strength-lbl');
    const matchMsg = document.getElementById('st-match-msg');

    pwd?.addEventListener('input', () => {
        const val = pwd.value;
        if (!val) {
            if (strengthBox) strengthBox.style.display = 'none';
            return;
        }
        if (strengthBox) strengthBox.style.display = 'block';

        let score = 0;
        if (val.length >= 6) score++;
        if (val.length >= 10) score++;
        if (/[A-Z]/.test(val) && /[0-9]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;

        const levels = [
            { w: '25%', c: '#EF4444', t: 'Terlalu Lemah' },
            { w: '50%', c: '#F59E0B', t: 'Cukup' },
            { w: '75%', c: '#0EA5E9', t: 'Kuat' },
            { w: '100%', c: '#10B981', t: 'Sangat Kuat' }
        ];
        const lv = levels[Math.max(0, score - 1)];
        strengthFill.style.width = lv.w;
        strengthFill.style.background = lv.c;
        strengthLbl.textContent = `Keamanan: ${lv.t}`;
        strengthLbl.style.color = lv.c;
        checkMatch();
    });

    function checkMatch() {
        if (!confirmPwd?.value) {
            if (matchMsg) matchMsg.textContent = '';
            return;
        }
        const same = pwd.value === confirmPwd.value;
        matchMsg.textContent = same ? '✅ Konfirmasi password cocok.' : '⚠️ Password belum cocok.';
        matchMsg.style.color = same ? '#10B981' : '#EF4444';
    }

    confirmPwd?.addEventListener('input', checkMatch);
});