<dialog style="max-height:90dvh;overflow-y:auto" aria-labelledby="quick-add-title" id="quick-add-dialog" class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-3xl border-0 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/55 backdrop:backdrop-blur-sm">
    <form id="quick-add-form" class="p-5 sm:p-6"><div class="flex items-start justify-between gap-4"><div><p class="text-xs font-extrabold uppercase tracking-[.16em] text-red-600">Quick Setup</p><h2 id="quick-add-title" class="mt-1 text-2xl font-black">Add New</h2><p class="mt-1 text-sm text-slate-500">It will be selected in this product immediately.</p></div><button type="button" data-dialog-close class="grid size-9 place-items-center rounded-xl bg-slate-100 text-xl text-slate-500 hover:bg-slate-200">×</button></div><div id="quick-add-error" class="mt-4 hidden rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700"></div><div class="mt-5 space-y-4"><label><span class="label">Name *</span><input name="name" class="field" required autocomplete="off"></label><label data-description-field><span class="label">Description</span><textarea name="description" class="field" rows="3"></textarea></label><label data-unit-field class="hidden"><span class="label">Unit Type *</span><select name="type" class="field"><option>Quantity</option><option>Volume</option><option>Weight</option><option>Length</option></select></label><div data-supplier-fields class="hidden grid gap-4 sm:grid-cols-2"><label><span class="label">Phone</span><input name="phone" class="field"></label><label><span class="label">Address</span><input name="address" class="field"></label></div></div><div class="mt-6 flex justify-end gap-2"><button type="button" data-dialog-close class="btn-secondary">Cancel</button><button id="quick-add-submit" class="btn-primary">Save</button></div></form>
</dialog>

<script>
(() => {
    const dialog = document.getElementById('quick-add-dialog');
    if (!dialog || dialog.dataset.ready) return;
    dialog.dataset.ready = 'true';
    const form = document.getElementById('quick-add-form');
    const title = document.getElementById('quick-add-title');
    const error = document.getElementById('quick-add-error');
    const submit = document.getElementById('quick-add-submit');
    const endpoints = {{ Js::from([
        'categories' => route('products.references.store', 'categories'),
        'brands' => route('products.references.store', 'brands'),
        'units' => route('products.references.store', 'units'),
        'suppliers' => route('products.suppliers.store'),
    ]) }};
    const labels = {categories: 'Category', brands: 'Brand', units: 'Unit', suppliers: 'Supplier'};
    let currentType = null;
    let targetId = null;

    document.querySelectorAll('[data-quick-add]').forEach(button => button.addEventListener('click', () => {
        currentType = button.dataset.quickAdd;
        targetId = button.dataset.target;
        form.reset();
        error.classList.add('hidden');
        title.textContent = `Add New ${labels[currentType]}`;
        form.querySelector('[data-description-field]').classList.toggle('hidden', currentType === 'units' || currentType === 'suppliers');
        form.querySelector('[data-unit-field]').classList.toggle('hidden', currentType !== 'units');
        form.querySelector('[data-supplier-fields]').classList.toggle('hidden', currentType !== 'suppliers');
        dialog.showModal();
        requestAnimationFrame(() => form.elements.name.focus());
    }));
    dialog.querySelectorAll('[data-dialog-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        submit.disabled = true;
        submit.textContent = 'Saving…';
        error.classList.add('hidden');
        try {
            const response = await fetch(endpoints[currentType], {method: 'POST', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}'}, body: new FormData(form)});
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || Object.values(result.errors || {}).flat().join(' '));
            const select = document.getElementById(targetId);
            const value = currentType === 'categories' || currentType === 'suppliers' ? result.id : result.name;
            document.querySelectorAll(`select[name="${select.name}"]`).forEach(other => {
                if (other === select) return;
                if (other.tomselect) other.tomselect.addOption({value: String(value), text: result.name});
                else if (!Array.from(other.options).some(option => option.value === String(value))) other.add(new Option(result.name, value));
            });
            if (select.tomselect) {
                select.tomselect.addOption({value: String(value), text: result.name});
                select.tomselect.setValue(String(value));
            } else {
                select.add(new Option(result.name, value, true, true));
            }
            select.dispatchEvent(new Event('change', {bubbles: true}));
            dialog.close();
        } catch (exception) {
            error.textContent = exception.message || 'Unable to save. Please check the details.';
            error.classList.remove('hidden');
        } finally {
            submit.disabled = false;
            submit.textContent = 'Save';
        }
    });
})();
</script>
