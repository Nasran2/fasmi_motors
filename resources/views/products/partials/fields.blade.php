@php
    $editing = isset($product);
    $prefix = $prefix ?? 'product';
    $useOld = $useOld ?? true;
    $product = $product ?? null;
    $value = fn ($field, $default = '') => $useOld ? old($field, $product?->$field ?? $default) : ($product?->$field ?? $default);
    $unitNames = $units->pluck('name')->push('Piece')->push($value('unit', 'Piece'))->filter()->unique()->sort();
@endphp
<div class="product-fields grid min-w-0 gap-5 lg:grid-cols-[minmax(0,1fr)_240px]">
    <div class="min-w-0 space-y-4">
        <section class="panel">
            <h2 class="mb-4 text-lg font-extrabold">Basic Information</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="sm:col-span-2"><span class="label">Product Name *</span><input name="name" value="{{ $value('name') }}" maxlength="150" class="field" required></label>
                <label><span class="label">SKU {{ $editing ? '*' : '(optional)' }}</span><input name="code" value="{{ $value('code') }}" maxlength="50" class="field" placeholder="{{ $nextSku ?? '' }}" @required($editing)><span class="mt-1 block text-xs text-slate-500">{{ $editing ? 'Unique inventory code.' : 'Leave blank to generate the next SKU when saved.' }}</span></label>
                <label><span class="label">Part Number</span><input name="barcode" value="{{ $value('barcode') }}" maxlength="100" class="field" placeholder="Manufacturer part number (optional)"></label>
                <div>
                    <label for="{{ $prefix }}-brand" class="label">Brand *</label>
                    <div class="flex flex-nowrap items-center gap-2">
                        <div class="min-w-0 flex-1">
                            <select id="{{ $prefix }}-brand" name="brand" class="field tom-select" data-search-filter data-placeholder="Search brand…" aria-label="Brand" required><option value="">Select brand</option>@foreach($brands->pluck('name')->push($value('brand'))->filter()->unique()->sort() as $brand)<option value="{{ $brand }}" @selected($value('brand') === $brand)>{{ $brand }}</option>@endforeach</select>
                        </div>
                        <button type="button" data-quick-add="brands" data-target="{{ $prefix }}-brand" title="Add new brand" aria-label="Add new brand" class="inline-flex h-[46px] shrink-0 items-center justify-center whitespace-nowrap rounded-xl border border-red-200 bg-red-50 px-3 text-xs font-extrabold text-red-600 transition hover:bg-red-100">＋ Add new</button>
                    </div>
                </div>
                <div>
                    <label for="{{ $prefix }}-unit" class="label">Unit *</label>
                    <div class="flex flex-nowrap items-center gap-2">
                        <select id="{{ $prefix }}-unit" name="unit" class="field min-w-0 flex-1" required>@foreach($unitNames as $unit)<option value="{{ $unit }}" @selected($value('unit', 'Piece') === $unit)>{{ $unit }}</option>@endforeach</select>
                        <button type="button" data-quick-add="units" data-target="{{ $prefix }}-unit" title="Add new unit" aria-label="Add new unit" class="inline-flex h-[46px] shrink-0 items-center justify-center whitespace-nowrap rounded-xl border border-red-200 bg-red-50 px-3 text-xs font-extrabold text-red-600 transition hover:bg-red-100">＋ Add new</button>
                    </div>
                </div>
                <label><span class="label">Rack No</span><input name="rack_number" value="{{ $value('rack_number') }}" maxlength="100" class="field" placeholder="e.g. A1"></label>
                <label><span class="label">Bike / Model Compatibility</span><input name="model_compatibility" value="{{ $value('model_compatibility') }}" maxlength="255" class="field" placeholder="e.g. Yamaha FZ-S V3"></label>
            </div>
        </section>
        <section class="panel">
            <h2 class="mb-4 text-lg font-extrabold">Pricing & Supplier</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <label><span class="label">Cost Price (Rs.) *</span><input type="number" step=".01" min="0" name="cost_price" value="{{ $value('cost_price') }}" class="field" required></label>
                <label><span class="label">Sell Price (Rs.) *</span><input type="number" step=".01" min="0" name="selling_price" value="{{ $value('selling_price') }}" class="field" required></label>
                <div class="sm:col-span-2">
                    <label for="{{ $prefix }}-supplier" class="label">Supplier</label>
                    <div class="flex flex-nowrap items-center gap-2">
                        <div class="min-w-0 flex-1">
                            <select id="{{ $prefix }}-supplier" name="supplier_id" class="field tom-select" data-search-filter data-placeholder="Search supplier…" aria-label="Supplier"><option value="">Select supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected($value('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select>
                        </div>
                        <button type="button" data-quick-add="suppliers" data-target="{{ $prefix }}-supplier" title="Add new supplier" aria-label="Add new supplier" class="inline-flex h-[46px] shrink-0 items-center justify-center whitespace-nowrap rounded-xl border border-red-200 bg-red-50 px-3 text-xs font-extrabold text-red-600 transition hover:bg-red-100">＋ Add new</button>
                    </div>
                </div>
            </div>
        </section>
        <section class="panel">
            <h2 class="mb-4 text-lg font-extrabold">{{ $editing ? 'Inventory Rules' : 'Inventory & Store' }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <label><span class="label">Minimum Stock *</span><input type="number" step=".01" min="0" name="minimum_stock" value="{{ $value('minimum_stock', 0) }}" class="field" required></label>
                <label><span class="label">Reorder Level</span><input type="number" step=".01" min="0" name="reorder_level" value="{{ $value('reorder_level') }}" class="field"></label>
                @unless($editing)
                    <label><span class="label">Opening Qty *</span><input type="number" step=".01" min="0" name="opening_quantity" value="{{ $value('opening_quantity', 0) }}" class="field" required></label>
                    <div><span class="label">Opening Store</span><div class="field flex items-center gap-2 font-bold"><span class="text-red-600">⌂</span>{{ $mainStore?->name ?? 'Main Store not configured' }}</div><p class="mt-1 text-xs text-slate-500">Opening stock is assigned to Main Store immediately.</p></div>
                @endunless
            </div>
        </section>
    </div>
    <aside class="panel h-fit min-w-0">
        <h2 class="text-lg font-extrabold">Product Image</h2><p class="mt-1 text-sm text-slate-500">JPG, PNG or WEBP, maximum 2MB.</p>
        @if($product?->image_path)<img src="{{ asset('storage/'.$product->image_path) }}" alt="{{ $product->name }}" class="mt-4 w-full rounded-xl border object-cover"><label class="mt-3 block text-sm"><input type="checkbox" name="remove_image" value="1"> Remove current image</label>@endif
        <label class="mt-4 block rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 p-4"><span class="mb-3 block text-sm font-bold">Choose product image</span><input type="file" name="image" accept="image/*" class="block w-full min-w-0 text-sm" aria-label="Product image"></label>
    </aside>
</div>
