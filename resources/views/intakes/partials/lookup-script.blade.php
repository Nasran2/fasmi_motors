    <script>
        let timer;
        const inputs = ['bike_number', 'customer_name', 'phone'].map(id => document.getElementById(id));

        const setFieldValue = (id, value) => {
            const el = document.getElementById(id);
            if (el) {
                el.value = value ?? '';
            }
        };

        inputs.forEach(input => {
            if (!input) return;
            input.addEventListener('input', event => {
                clearTimeout(timer);
                timer = setTimeout(async () => {
                    const term = event.target.value.trim();
                    const empty = document.getElementById('lookup-empty');
                    const container = document.getElementById('lookup-results-container');
                    const statusText = document.getElementById('lookup-status') || document.querySelector('#lookup-heading p');

                    if (term.length < 1) {
                        empty.classList.remove('hidden');
                        container.classList.add('hidden');
                        document.getElementById('lookup-empty-text').textContent = 'Enter a bike number, name, or phone.';
                        if (statusText) statusText.textContent = 'Waiting for input';
                        return;
                    }

                    if (statusText) statusText.textContent = 'Searching...';
                    const response = await fetch(@json(url('/bike-intakes/lookup')) + '/' + encodeURIComponent(term));
                    if (!response.ok) {
                        if (statusText) statusText.textContent = 'Error fetching results';
                        return;
                    }
                    const data = await response.json();

                    if (statusText) statusText.textContent = 'Results found';
                    renderLookupResults(data.bikes, data.customers);
                }, 450);
            });
        });

        window.populateForm = function(item, type) {
            if (type === 'bike') {
                setFieldValue('bike_number', item.number || '');
                setFieldValue('bike_model', item.model || '');
                setFieldValue('brand', item.brand || '');
                setFieldValue('color', item.color || '');
                setFieldValue('chassis_number', item.chassis_number || '');
                setFieldValue('current_mileage', item.last_mileage !== null && item.last_mileage !== undefined ? item.last_mileage : '');
                const staffCheck = document.getElementById('is_technician_bike');
                const techSelect = document.getElementById('tech-field');
                if (staffCheck && techSelect) {
                    const isStaff = Boolean(item.is_technician_bike);
                    staffCheck.checked = isStaff;
                    techSelect.classList.toggle('hidden', !isStaff);
                    techSelect.value = isStaff && item.technician_id ? String(item.technician_id) : '';
                }
                if (item.customer) {
                    setFieldValue('phone', item.customer.phone || '');
                    setFieldValue('customer_name', item.customer.name || '');
                    setFieldValue('address', item.customer.address || '');
                    setFieldValue('nic', item.customer.nic || '');
                } else {
                    setFieldValue('phone', '');
                    setFieldValue('customer_name', '');
                    setFieldValue('address', '');
                    setFieldValue('nic', '');
                }
            } else if (type === 'customer') {
                setFieldValue('phone', item.phone || '');
                setFieldValue('customer_name', item.name || '');
                setFieldValue('address', item.address || '');
                setFieldValue('nic', item.nic || '');
            }

            const container = document.getElementById('lookup-results-container');
            let dueHtml = '';
            if (type === 'bike' && item.total_due && parseFloat(item.total_due) > 0) {
                dueHtml = `<div class="mt-4 inline-flex items-center gap-2 rounded-xl bg-red-50 px-4 py-2 text-sm font-bold text-red-600 ring-1 ring-inset ring-red-500/20"><svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg> Outstanding Due: Rs. ${parseFloat(item.total_due).toFixed(2)}</div>`;
            }

            container.innerHTML = `
                <div class="p-5 text-center">
                    <div class="mx-auto grid size-12 place-items-center rounded-full bg-emerald-100 text-emerald-600 mb-3"><svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></div>
                    <p class="font-bold text-slate-800 text-sm">Bike details populated!</p>
                    <p class="text-xs text-slate-500 mt-1">You can continue editing the details.</p>
                    ${dueHtml}
                </div>
            `;
        };

        function renderLookupResults(bikesData, customersData) {
            try {
                const empty = document.getElementById('lookup-empty');
                const container = document.getElementById('lookup-results-container');
                const list = document.getElementById('lookup-results');

                const bikes = Array.isArray(bikesData) ? bikesData : Object.values(bikesData || {});
                const customers = Array.isArray(customersData) ? customersData : Object.values(customersData || {});

                if (bikes.length === 0 && customers.length === 0) {
                    empty.classList.remove('hidden');
                    if (container) container.classList.add('hidden');
                    document.getElementById('lookup-empty-text').textContent = 'No matching records found.';
                    return;
                }

                empty.classList.add('hidden');
                if (container) container.classList.remove('hidden');

                let html = '';
                if (bikes.length > 0) {
                    html += `<div class="px-5 py-2 bg-slate-50 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-y border-slate-100">Matching Bikes</div>`;
                    bikes.forEach(bike => {
                        const cname = (bike.customer && bike.customer.name) ? bike.customer.name : 'Walk-in';
                        const cphone = (bike.customer && bike.customer.phone) ? bike.customer.phone : '';
                        const bikenumber = bike.number || '';
                        const bikemodel = bike.model || '';
                        const bikeMeta = [bike.brand, bike.color].filter(Boolean).join(' · ');

                        let dueBadge = '';
                        if (bike.is_technician_bike) {
                            const techName = (bike.technician && bike.technician.name) ? ` (${bike.technician.name})` : '';
                            dueBadge += `<div class="mt-1 mr-1 inline-flex items-center rounded-md bg-violet-50 px-2 py-0.5 text-[10px] font-bold text-violet-700 ring-1 ring-inset ring-violet-500/20">Staff bike${techName}</div>`;
                        }
                        if (bike.total_due && parseFloat(bike.total_due) > 0) {
                            dueBadge += `<div class="mt-1 inline-flex items-center gap-1 rounded-md bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-600 ring-1 ring-inset ring-red-500/10"><svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg> Due: Rs ${parseFloat(bike.total_due).toFixed(2)}</div>`;
                        }

                        html += `
                            <div class="p-4 border-b border-slate-100 hover:bg-emerald-50 cursor-pointer transition flex justify-between items-center group" onclick='populateForm(${JSON.stringify(bike).replace(/'/g, "&#39;")}, "bike")'>
                                <div>
                                    <div class="font-bold text-slate-800 text-sm group-hover:text-emerald-700">${bikenumber} <span class="text-xs text-slate-500 font-normal ml-1">${bikemodel}</span></div>
                                    <div class="text-xs text-slate-500 mt-0.5">${cname} ${cphone ? '· ' + cphone : ''}</div>
                                    ${bikeMeta ? `<div class="text-[11px] text-slate-400 mt-0.5">${bikeMeta}</div>` : ''}
                                    ${dueBadge}
                                </div>
                                <button type="button" class="text-xs font-bold text-emerald-600 bg-emerald-100 px-3 py-1.5 rounded-lg opacity-0 group-hover:opacity-100 transition">Select</button>
                            </div>
                        `;
                    });
                }
                if (customers.length > 0) {
                    html += `<div class="px-5 py-2 bg-slate-50 text-[10px] font-bold text-slate-500 uppercase tracking-wider border-y border-slate-100">Matching Customers</div>`;
                    customers.forEach(customer => {
                        const cname = customer.name || '';
                        const cphone = customer.phone || 'No phone';
                        html += `
                            <div class="p-4 border-b border-slate-100 hover:bg-blue-50 cursor-pointer transition flex justify-between items-center group" onclick='populateForm(${JSON.stringify(customer).replace(/'/g, "&#39;")}, "customer")'>
                                <div>
                                    <div class="font-bold text-slate-800 text-sm group-hover:text-blue-700">${cname}</div>
                                    <div class="text-xs text-slate-500 mt-0.5">${cphone}</div>
                                </div>
                                <button type="button" class="text-xs font-bold text-blue-600 bg-blue-100 px-3 py-1.5 rounded-lg opacity-0 group-hover:opacity-100 transition">Select</button>
                            </div>
                        `;
                    });
                }

                if (list) {
                    list.innerHTML = html;
                } else if (container) {
                    container.innerHTML = `<div id="lookup-results" class="max-h-[500px] overflow-y-auto">${html}</div>`;
                }
            } catch (e) {
                console.error('Lookup render error', e);
                document.getElementById('lookup-empty').classList.remove('hidden');
                if (document.getElementById('lookup-results-container')) {
                    document.getElementById('lookup-results-container').classList.add('hidden');
                }
                document.getElementById('lookup-empty-text').textContent = 'Error rendering: ' + e.message;
            }
        }
    </script>
