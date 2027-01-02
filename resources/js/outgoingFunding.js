const cents = value => Math.round((Number(value) || 0) * 100);
const money = value => (value / 100).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
function refreshFunding(panel, force = false) {
    const form = panel.closest('form');
    if (!form) return;
    if (panel.matches('[data-purchase-funding]')) {
        panel.dispatchEvent(new CustomEvent('funding-date-state', {detail: {state: panel.dataset.fundingDateState || 'loading'}}));
        return;
    }
    const fields = name => form.elements.namedItem(name);
    const total = cents((Number(fields(panel.dataset.amountName)?.value) || 0) * (panel.dataset.quantityName ? (Number(fields(panel.dataset.quantityName)?.value) || 0) : 1));
    const required = panel.dataset.optionalWhenZero !== '1' || total > 0;
    const rows = [...panel.querySelectorAll('[data-funding-row]')];
    const method = fields('payment_method')?.value || 'Cash';
    for (const [index, row] of rows.entries()) {
        const source = row.querySelector('[data-funding-source]');
        const amount = row.querySelector('[data-funding-amount]');
        source.required = amount.required = required;
        amount.disabled = !required;
        source.disabled = ['loading', 'error'].includes(panel.dataset.fundingDateState);
        source.name = `funding[${index}][source]`;
        amount.name = `funding[${index}][amount]`;
        for (const option of source.options) option.disabled = option.dataset.unavailable === '1' || (method !== 'Cash' && option.value !== 'bank');
        if (method !== 'Cash' && source.value !== 'bank') source.value = 'bank';
        if (panel.dataset.fundingDateState === 'ready' && source.selectedOptions[0]?.disabled) source.value = '';
        if (panel.dataset.syncSingleAmount === '1') amount.readOnly = rows.length === 1;
        if (rows.length === 1 && (force || !amount.dataset.edited || panel.dataset.syncSingleAmount === '1')) amount.value = (total / 100).toFixed(2);
        row.querySelector('[data-remove-funding]').hidden = rows.length === 1;
    }
    const first = (rows.find(row => cents(row.querySelector('[data-funding-amount]').value) > 0) || rows[0])?.querySelector('[data-funding-source]');
    panel.querySelector('[data-funding-account]').value = first?.selectedOptions[0]?.dataset.account || '';
    const allocated = rows.reduce((sum, row) => sum + cents(row.querySelector('[data-funding-amount]').value), 0);
    for (const destination of form.querySelectorAll('[data-funding-destination]')) {
        destination.disabled = ['loading', 'error'].includes(panel.dataset.fundingDateState);
        for (const option of destination.options) option.disabled = option.dataset.unavailable === '1';
        if (destination.selectedOptions[0]?.disabled) destination.value = '';
        const samePool = destination.value && rows.some(row => row.querySelector('[data-funding-source]').value === destination.value && cents(row.querySelector('[data-funding-amount]').value) > 0);
        destination.setCustomValidity(samePool ? 'Choose a different destination pool. Transfers between an account and its cashier are allowed.' : '');
    }
    const label = panel.querySelector('[data-funding-total]');
    label.textContent = required
        ? `Allocated: Rs. ${money(allocated)} / Total: Rs. ${money(total)}${allocated !== total ? ' — amounts must match' : ''}`
        : 'No payment — no funds will be deducted.';
    label.classList.toggle('text-red-600', required && allocated !== total);
    const breakdown = panel.querySelector('[data-main-breakdown]');
    if (breakdown) {
        const pill = (text, cls) => {
            const span = document.createElement('span');
            span.className = `inline-flex items-center rounded-md border px-2 py-0.5 ${cls}`;
            span.textContent = text;
            return span;
        };
        const sep = text => {
            const span = document.createElement('span');
            span.className = 'font-bold text-slate-400';
            span.textContent = text;
            return span;
        };
        const mainOption = rows[0]?.querySelector('[data-funding-source] option[value="main"]');
        const mainRows = rows.filter(row => ['main', 'main_cashier'].includes(row.querySelector('[data-funding-source]').value));
        const mainAmount = required ? mainRows.reduce((sum, row) => sum + cents(row.querySelector('[data-funding-amount]').value), 0) : 0;
        if (mainRows.length > 0 && mainOption) {
            const openingCap = Math.max(0, cents(mainOption.dataset.openingBalance));
            const cashierCap = Math.max(0, cents(mainOption.dataset.cashierBalance));
            const fromOpening = Math.min(mainAmount, openingCap);
            const fromCashier = Math.max(0, mainAmount - fromOpening);
            const totalCap = Math.max(0, cents(mainOption.dataset.totalBalance));
            breakdown.hidden = false;
            if (mainAmount === 0) {
                breakdown.replaceChildren(
                    pill('Main available', 'border-slate-200 bg-white font-semibold text-slate-700'),
                    pill(`Opening: Rs. ${money(openingCap)}`, 'border-blue-200 bg-blue-50 font-semibold text-blue-700'),
                    sep('+'),
                    pill(`Today’s cashier: Rs. ${money(cashierCap)}`, 'border-emerald-200 bg-emerald-50 font-semibold text-emerald-700'),
                    sep('='),
                    pill(`Total: Rs. ${money(totalCap)}`, 'border-slate-300 bg-slate-100 font-bold text-slate-900'),
                );
            } else if (mainAmount > totalCap) {
                breakdown.replaceChildren(
                    pill(`Main available: Rs. ${money(totalCap)} (Opening Rs. ${money(openingCap)} + Today’s cashier Rs. ${money(cashierCap)})`, 'border-red-200 bg-red-50 font-semibold text-red-700'),
                    pill(`Short by Rs. ${money(mainAmount - totalCap)}`, 'border-red-300 bg-red-100 font-bold text-red-800'),
                );
            } else {
                const parts = [
                    pill('Main deduction', 'border-slate-200 bg-white font-semibold text-slate-700'),
                    pill(`Opening balance: Rs. ${money(fromOpening)}`, 'border-blue-200 bg-blue-50 font-semibold text-blue-700'),
                ];
                if (fromCashier > 0) {
                    parts.push(
                        sep('+'),
                        pill(`Today’s cashier: Rs. ${money(fromCashier)}`, 'border-amber-200 bg-amber-50 font-semibold text-amber-800'),
                        pill(`Today cashier out: Rs. ${money(fromCashier)}`, 'border-rose-200 bg-rose-50 font-bold text-rose-700'),
                    );
                } else {
                    parts.push(
                        pill('Today cashier out: Rs. 0.00', 'border-emerald-200 bg-emerald-50 font-semibold text-emerald-700'),
                    );
                }
                breakdown.replaceChildren(...parts);
            }
        } else {
            breakdown.hidden = true;
            breakdown.replaceChildren();
        }
    }
    panel.dispatchEvent(new CustomEvent('outgoing-funding-change', {bubbles:true, detail:rows.map(row => ({source:row.querySelector('[data-funding-source]').value, amount:row.querySelector('[data-funding-amount]').value}))}));
}
function initializeFunding(root = document) {
    root.querySelectorAll('[data-outgoing-funding], [data-purchase-funding]').forEach(panel => {
        if (panel.dataset.ready) return;
        panel.dataset.ready = '1';
        const form = panel.closest('form');
        if (!panel.dataset.dateName) {
            panel.dataset.dateName = ['payment_date', 'expense_date', 'drawing_date', 'transfer_date', 'purchase_date']
                .find(name => form?.elements.namedItem(name)) || '';
        }
        const purchaseFunding = panel.matches('[data-purchase-funding]');
        let resetVersion = 0;
        let dateVersion = 0;
        let dateAbort;
        let dateTimer;
        let requestedDate;
        let loadedDate;
        const dateAware = Boolean(panel.dataset.optionsUrl);
        const dateValue = () => {
            const field = panel.dataset.dateName ? form?.elements.namedItem(panel.dataset.dateName) : null;
            return (field ? field.value : (panel.dataset.fundingDate || '')).slice(0, 10);
        };
        async function updateFundingDate(force = false) {
            if (!dateAware) return;
            const date = dateValue();
            if (!force && date === requestedDate) return;
            requestedDate = date;
            const version = ++dateVersion;
            dateAbort?.abort();
            const status = panel.querySelector('[data-funding-date-status]');
            panel.dataset.fundingDateState = 'loading';
            status.textContent = 'Loading balances and cashier status for the selected date…';
            refreshFunding(panel);
            if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) {
                panel.dataset.fundingDateState = 'error';
                status.textContent = 'Select a valid payment date to load payment sources.';
                refreshFunding(panel);
                return;
            }
            const controller = new AbortController();
            dateAbort = controller;
            try {
                const url = new URL(panel.dataset.optionsUrl, window.location.href);
                url.searchParams.set('date', date);
                const response = await fetch(url, {headers: {Accept: 'application/json'}, cache: 'no-store', signal: controller.signal});
                const data = await response.json();
                if (version !== dateVersion) return;
                if (!response.ok || !Array.isArray(data.options)) throw new Error(Object.values(data.errors || {}).flat().join(' ') || 'Could not load funding balances.');
                if (purchaseFunding) panel.dispatchEvent(new CustomEvent('funding-options-loaded', {detail: {options: data.options}}));
                [...panel.querySelectorAll('[data-funding-source]'), ...form.querySelectorAll('[data-funding-destination]')].forEach(select => {
                    const value = select.value === 'main_cashier' ? 'main' : select.value;
                    select.replaceChildren(new Option(select.matches('[data-funding-destination]') ? 'Select destination' : 'Select payment source', ''), ...data.options.map(item => {
                        const option = new Option(`${item.label} · Rs. ${money(cents(item.balance))}${item.disabled ? ' · ' + (item.disabled_reason || 'Cashier closed') : ''}`, item.value);
                        option.dataset.account = item.account_id;
                        option.dataset.cashier = item.value.endsWith('_cashier') ? '1' : '0';
                        option.dataset.unavailable = item.disabled ? '1' : '0';
                        option.dataset.openingBalance = item.opening_balance ?? item.balance;
                        option.dataset.cashierBalance = item.cashier_balance ?? 0;
                        option.dataset.totalBalance = item.balance;
                        option.classList.toggle('bg-slate-200', item.disabled);
                        option.classList.toggle('text-slate-400', item.disabled);
                        return option;
                    }));
                    select.value = value;
                });
                loadedDate = date;
                panel.dataset.fundingDateState = 'ready';
                status.textContent = data.message;
            } catch (error) {
                if (version !== dateVersion || error.name === 'AbortError') return;
                panel.dataset.fundingDateState = 'error';
                status.textContent = (error.message || 'Could not load funding balances.') + ' Use Refresh balances to retry.';
            }
            refreshFunding(panel);
        }
        const dateChanged = event => {
            if (dateAware && event.target.name === panel.dataset.dateName) {
                clearTimeout(dateTimer);
                // Invalidate pending responses immediately; only the latest date may populate options.
                dateVersion++;
                dateAbort?.abort();
                requestedDate = undefined;
                panel.dataset.fundingDateState = 'loading';
                refreshFunding(panel);
                dateTimer = setTimeout(() => updateFundingDate(), 150);
            }
        };
        form?.addEventListener('input', event => {
            if (event.target.matches('[data-funding-amount]')) event.target.dataset.edited = '1';
            dateChanged(event);
            refreshFunding(panel);
        });
        form?.addEventListener('change', event => { dateChanged(event); refreshFunding(panel); });
        form?.addEventListener('focusin', () => { updateFundingDate(); refreshFunding(panel); });
        form?.addEventListener('submit', event => {
            if (panel.closest('fieldset:disabled')) return;
            if (panel.dataset.optionalWhenZero === '1' && cents(form.elements.namedItem(panel.dataset.amountName)?.value) === 0) return;
            if (dateAware && (panel.dataset.fundingDateState !== 'ready' || loadedDate !== dateValue())) {
                event.preventDefault();
                updateFundingDate(true);
            }
            refreshFunding(panel);
        }, true);
        panel.addEventListener('click', event => {
            if (event.target.closest('[data-refresh-funding]')) updateFundingDate(true);
            if (event.target.closest('[data-add-funding]')) {
                const rows = panel.querySelector('[data-funding-rows]');
                if (rows.children.length >= 5) return;
                const copy = rows.firstElementChild.cloneNode(true);
                copy.querySelector('[data-funding-amount]').value = '0.00';
                copy.querySelector('[data-funding-amount]').dataset.edited = '1';
                rows.append(copy);
                refreshFunding(panel);
            }
            if (event.target.closest('[data-remove-funding]')) {
                event.target.closest('[data-funding-row]').remove();
                refreshFunding(panel);
            }
        });
        panel.addEventListener('funding-reset', event => {
            resetVersion++;
            if (purchaseFunding) { updateFundingDate(true); return; }
            const container = panel.querySelector('[data-funding-rows]');
            const template = container.firstElementChild.cloneNode(true);
            const selectedAccount = panel.querySelector('[data-funding-account]').value;
            const canonicalSource = src => src === 'main_cashier' ? 'main' : (src || 'main');
            const defaultSource = canonicalSource(event.detail === null
                ? ([...template.querySelector('[data-funding-source]').options].find(option => option.dataset.account === selectedAccount && !option.value.endsWith('_cashier'))?.value || panel.dataset.defaultSource)
                : panel.dataset.defaultSource);
            const allocations = event.detail?.length ? event.detail : [{source:defaultSource, amount:''}];
            container.replaceChildren(...allocations.map(allocation => {
                const row = template.cloneNode(true);
                row.querySelector('[data-funding-source]').value = canonicalSource(allocation.source);
                const amount = row.querySelector('[data-funding-amount]');
                amount.value = allocation.amount;
                delete amount.dataset.edited;
                if (allocations.length > 1) amount.dataset.edited = '1';
                return row;
            }));
            updateFundingDate(true);
            refreshFunding(panel);
        });
        form?.addEventListener('reset', () => {
            const version = resetVersion;
            queueMicrotask(() => {
                if (version === resetVersion) panel.dispatchEvent(new CustomEvent('funding-reset'));
                else updateFundingDate(true);
            });
        });
        updateFundingDate();
        refreshFunding(panel);
    });
}
initializeFunding();
new MutationObserver(() => initializeFunding()).observe(document.documentElement, { childList: true, subtree: true });
