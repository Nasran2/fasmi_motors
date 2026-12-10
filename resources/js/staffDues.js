import {advanceAccountDebit} from './staffAdvanceAccount.js';

const cents = value => Math.round((Number(value) || 0) * 100);
const money = value => 'Rs. ' + (value / 100).toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2});

function initializeStaffDues(root = document) {
    root.querySelectorAll('[data-staff-due-allocation]').forEach(panel => {
        if (panel.dataset.ready) return;
        panel.dataset.ready = '1';
        const form = panel.closest('form');
        const staff = form.elements.namedItem('technician_id');
        const date = form.elements.namedItem('payment_date');
        const gross = form.elements.namedItem('amount');
        const net = panel.querySelector('[name=net_amount_preview]');
        const status = panel.querySelector('[data-staff-due-status]');
        let choices = JSON.parse(panel.dataset.choices || '{}');
        let rows = [], requestVersion = 0, controller, busy = false, failed = false, loadedStaff = '', loadedDate = '';
        const advance = panel.dataset.mode === 'advance';
        const accountMode = form.querySelector('[data-advance-account-mode]');
        const update = () => {
            let recovery = 0;
            for (const row of rows) {
                const amount = row.input.disabled ? 0 : cents(row.input.value);
                recovery += amount;
                row.after.textContent = 'Due left: ' + money(Math.max(0, cents(row.item.remaining) - amount));
                row.input.setCustomValidity(amount > cents(row.item.remaining) ? 'This amount exceeds the live due. Refresh the balances.' : '');
            }
            const total = rows.reduce((sum, row) => sum + cents(row.item.remaining), 0);
            const netAmount = advance ? Math.max(0, cents(gross?.value) - recovery) : recovery;
            const invalid = advance && recovery > cents(gross?.value);
            if (gross) gross.setCustomValidity(invalid ? 'Dues deducted cannot exceed the advance amount.' : '');
            panel.querySelector('[data-total-staff-dues]').textContent = money(total);
            panel.querySelector('[data-total-staff-recovery]').textContent = money(recovery);
            panel.querySelector('[data-staff-dues-left]').textContent = 'Total due left: ' + money(Math.max(0, total - recovery));
            if (advance) panel.querySelector('[data-net-staff-advance]').textContent = money(netAmount);
            net.value = (netAmount / 100).toFixed(2);
            net.dispatchEvent(new Event('input', {bubbles: true}));
            if (advance && accountMode) {
                const debit = advanceAccountDebit({gross: gross.value, net: netAmount / 100, paymentDate: date.value,
                    originalDate: accountMode.dataset.originalDate, ruleStart: accountMode.dataset.ruleStart,
                    mode: accountMode.querySelector('[name=account_debit_mode]:checked')?.value || 'full'});
                accountMode.hidden = !debit.eligible;
                accountMode.querySelectorAll('[name=account_debit_mode]').forEach(input => { input.disabled = !debit.eligible; });
                form.querySelector('[data-advance-legacy-note]').hidden = debit.eligible;
                accountMode.querySelector('[data-full-advance-debit]').textContent = money(cents(gross.value));
                accountMode.querySelector('[data-net-advance-debit]').textContent = money(netAmount);
                accountMode.querySelector('[data-selected-advance-debit]').textContent = money(debit.cents);
                const debitInput = form.elements.namedItem('account_debit_amount_preview');
                debitInput.value = (debit.cents / 100).toFixed(2);
                debitInput.dispatchEvent(new Event('input', {bubbles: true}));
            }
            form.querySelectorAll('button[type=submit], button:not([type])').forEach(button => { button.disabled = busy || failed; });
        };
        const load = async (preserve = true) => {
            if (preserve) choices = Object.fromEntries(rows.filter(row => !row.input.disabled).map(row => [row.item.key, row.input.value]));
            controller?.abort(); controller = new AbortController();
            const version = ++requestVersion;
            if (!staff.value || !date.value) { rows = []; panel.querySelector('[data-staff-due-rows]').replaceChildren(); busy = false; failed = false; status.textContent = 'Select staff and a payment date to see dues.'; update(); return; }
            busy = true; failed = false; status.textContent = 'Loading live dues…'; update();
            try {
                const url = new URL(panel.dataset.url, window.location.origin);
                url.searchParams.set('technician_id', staff.value); url.searchParams.set('date', date.value);
                if (panel.dataset.advanceId) url.searchParams.set('advance_id', panel.dataset.advanceId);
                const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: controller.signal});
                if (!response.ok) throw new Error('Could not load staff dues. Refresh dues before saving.');
                const data = await response.json();
                if (version !== requestVersion) return;
                loadedStaff = staff.value; loadedDate = date.value;
                const container = panel.querySelector('[data-staff-due-rows]'); container.replaceChildren(); rows = [];
                for (const item of data.items) {
                    const row = panel.querySelector('[data-staff-due-template]').content.firstElementChild.cloneNode(true);
                    row.querySelector('[data-due-title]').textContent = item.label;
                    row.querySelector('[data-due-reference]').textContent = [item.type, item.reference].filter(Boolean).join(' · ');
                    row.querySelector('[data-due-date]').textContent = item.date || '';
                    row.querySelector('[data-due-note]').textContent = item.note || '';
                    row.querySelector('[data-due-before]').textContent = money(cents(item.remaining));
                    const check = row.querySelector('[data-due-choose]'), input = row.querySelector('[data-due-amount]'), label = row.querySelector('[data-due-amount-label]');
                    check.setAttribute('aria-label', 'Deduct ' + item.label + ' ' + item.reference);
                    input.name = `due_allocations[${item.key}]`; input.max = item.remaining;
                    input.setAttribute('aria-label', 'Amount for ' + item.reference);
                    check.disabled = !item.recoverable;
                    check.checked = item.recoverable && cents(choices[item.key]) > 0;
                    input.value = choices[item.key] || ''; input.disabled = !check.checked; label.hidden = !check.checked;
                    check.addEventListener('change', () => { input.disabled = !check.checked; label.hidden = !check.checked; if (check.checked) input.focus(); update(); });
                    rows.push({item, input, after: row.querySelector('[data-due-after]')}); container.append(row);
                }
                status.textContent = data.items.length ? 'Balances available on ' + date.value + '. Enter only the amounts to recover now.' : 'No outstanding dues on this date.';
                busy = false; update();
            } catch (error) {
                if (error.name === 'AbortError' || version !== requestVersion) return;
                busy = false; failed = true; status.textContent = error.message; update();
            }
        };
        panel.querySelector('[data-refresh-staff-dues]').addEventListener('click', () => load());
        form.addEventListener('input', event => {
            if (event.target === gross || event.target.matches('[data-due-amount], [name=account_debit_mode]')) update();
        }, true);
        form.addEventListener('change', event => {
            if (event.target === staff) { choices = {}; load(false); }
            else if (event.target === date) load(true);
        });
        form.addEventListener('staff-due-reset', event => { choices = event.detail.choices || {}; panel.dataset.advanceId = event.detail.advanceId || ''; load(false); });
        form.addEventListener('submit', event => {
            if (busy || failed || loadedStaff !== staff.value || loadedDate !== date.value) { event.preventDefault(); status.textContent = 'Wait for the live dues, or refresh before saving.'; }
        });
        load(false);
    });
}

document.addEventListener('DOMContentLoaded', () => initializeStaffDues());
document.addEventListener('livewire:navigated', () => initializeStaffDues());
