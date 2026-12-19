document.addEventListener('DOMContentLoaded', () => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('create') === '1') openTryoutModal();
    if (params.get('edit')) {
        const btn = document.querySelector(`[data-edit-tryout="${params.get('edit')}"]`);
        if (btn) btn.click();
    }
});

function addCategoryRuleRow(rule = null) {
    const tbody = document.getElementById('category-rules-tbody');
    if (!tbody) return;
    const idx   = tbody.querySelectorAll('tr').length;
    const sort  = rule ? rule.sort_order : (idx + 1);
    const cat   = rule ? rule.category : (idx === 0 ? 'TWK' : (idx === 1 ? 'TIU' : 'TKP'));
    const pool  = rule ? rule.available_pool_count : 15;
    const quota = rule ? rule.display_quota : 10;
    const pg    = rule ? rule.passing_grade : 30;
    const rand  = rule ? (Number(rule.is_randomized) === 1) : true;

    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="number" name="rule_sort[]" class="adm-input" value="${sort}" min="1" required></td>
        <td>
            <select name="rule_category[]" class="adm-input" onchange="recalcTryoutTotals()">
                ${['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'].map(c => `<option value="${c}" ${c === cat ? 'selected' : ''}>${c}</option>`).join('')}
            </select>
        </td>
        <td><input type="number" name="rule_pool[]" class="adm-input rule-pool-input" value="${pool}" min="0" oninput="recalcTryoutTotals()" required></td>
        <td><input type="number" name="rule_quota[]" class="adm-input rule-quota-input" value="${quota}" min="1" oninput="recalcTryoutTotals()" required></td>
        <td><input type="number" name="rule_pg[]" class="adm-input" value="${pg}" min="0" required></td>
        <td>
            <select name="rule_random[]" class="adm-input">
                <option value="1" ${rand ? 'selected' : ''}>Ya (Acak)</option>
                <option value="0" ${!rand ? 'selected' : ''}>Urut</option>
            </select>
        </td>
        <td><button type="button" class="btn-xs btn-danger" onclick="this.closest('tr').remove(); recalcTryoutTotals();">✕</button></td>
    `;
    tbody.appendChild(tr);
    recalcTryoutTotals();
}

function recalcTryoutTotals() {
    let totalPool = 0, totalQuota = 0;
    document.querySelectorAll('.rule-pool-input').forEach(i => totalPool += parseInt(i.value || '0', 10));
    document.querySelectorAll('.rule-quota-input').forEach(i => totalQuota += parseInt(i.value || '0', 10));
    const poolEl  = document.getElementById('to_pool_total');
    const quotaEl = document.getElementById('to_total');
    if (poolEl && totalPool > 0) poolEl.value = totalPool;
    if (quotaEl && totalQuota > 0) quotaEl.value = totalQuota;
}

function filterPoolQuestions() {
    const cat = document.getElementById('pool-filter-cat').value;
    document.querySelectorAll('.pool-q-item').forEach(el => {
        el.style.display = (cat === 'ALL' || el.dataset.cat === cat) ? 'flex' : 'none';
    });
}

function toggleAllPoolQuestions(checked) {
    document.querySelectorAll('.pool-q-item').forEach(el => {
        if (el.style.display !== 'none') el.querySelector('.chk-pool-question').checked = checked;
    });
    recalcPoolFromCheckboxes();
}

function recalcPoolFromCheckboxes() {
    const counts = {};
    document.querySelectorAll('.chk-pool-question:checked').forEach(chk => {
        const cat = chk.closest('.pool-q-item')?.dataset.cat || 'TIU';
        counts[cat] = (counts[cat] || 0) + 1;
    });
    document.querySelectorAll('#category-rules-tbody tr').forEach(r => {
        const sel = r.querySelector('select[name="rule_category[]"]');
        const inp = r.querySelector('.rule-pool-input');
        if (sel && inp && counts[sel.value] !== undefined) inp.value = counts[sel.value];
    });
    recalcTryoutTotals();
}

function openTryoutModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-tryout',
        title: data ? `✏️ Edit Master Tryout: ${data.code}` : '➕ Tambah Master Paket Tryout Baru',
        width: 'min(1060px, 96vw)',
        confirmText: '💾 Simpan Tryout & Kuota',
        didOpen: () => {
            document.getElementById('to_id').value = data ? data.id : '';
            document.getElementById('to_code').value = data ? data.code : '';
            document.getElementById('to_prog').value = data ? data.program_id : 1;
            document.getElementById('to_title').value = data ? data.title : '';
            document.getElementById('to_type').value = data ? data.type : 'full_skd';
            document.getElementById('to_dur').value = data ? data.duration_minutes : 60;
            document.getElementById('to_inst').value = data ? (data.instruction || '') : '';
            document.getElementById('to_active').checked = data ? Boolean(data.is_active) : true;
            document.getElementById('to_rand_cat').checked = data ? Boolean(data.is_randomized_per_category ?? true) : true;

            const tbody = document.getElementById('category-rules-tbody');
            tbody.innerHTML = '';
            if (data && Array.isArray(data.category_rules) && data.category_rules.length > 0) {
                data.category_rules.forEach(r => addCategoryRuleRow(r));
            } else {
                addCategoryRuleRow({ sort_order: 1, category: 'TWK', available_pool_count: 15, display_quota: 10, passing_grade: 30, is_randomized: 1 });
                addCategoryRuleRow({ sort_order: 2, category: 'TIU', available_pool_count: 17, display_quota: 10, passing_grade: 35, is_randomized: 1 });
                addCategoryRuleRow({ sort_order: 3, category: 'TKP', available_pool_count: 13, display_quota: 10, passing_grade: 38, is_randomized: 1 });
            }

            const pivotIds = (data && Array.isArray(data.pivot_question_ids)) ? data.pivot_question_ids.map(Number) : [];
            document.querySelectorAll('.chk-pool-question').forEach(chk => {
                const qId = Number(chk.value), ownerId = Number(chk.dataset.tryoutOwner || 0);
                chk.checked = pivotIds.length > 0 ? pivotIds.includes(qId) : (data && ownerId === Number(data.id));
            });
            recalcTryoutTotals();
        }
    });
}