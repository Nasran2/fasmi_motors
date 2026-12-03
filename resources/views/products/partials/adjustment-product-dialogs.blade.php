@if(auth()->user()->canAccess('product.add'))
<dialog id="adjustment-new-product-dialog" aria-labelledby="new-product-title" class="product-dialog product-dialog-wide">
    <div class="product-dialog-header"><div><h2 id="new-product-title" class="text-xl font-extrabold">Add New Product</h2><p class="mt-1 text-sm text-slate-500">Save a new product, then add it to this adjustment.</p></div><button type="button" class="btn-secondary !px-3" aria-label="Close new product" onclick="this.closest('dialog').close()">✕</button></div>
    <form id="adjustment-new-product-form" action="{{ route('products.store') }}" method="POST" enctype="multipart/form-data" class="p-4 sm:p-6 space-y-4">
        @csrf <x-submission-token/>
        <div data-product-error role="alert" hidden class="rounded-xl bg-red-50 p-3 text-sm text-red-700"></div>
        @include('products.partials.fields', ['prefix' => 'adjustment-new', 'useOld' => false])
        <div class="product-form-actions flex flex-wrap justify-end gap-2"><button type="button" class="btn-secondary" onclick="this.closest('dialog').close()">Cancel</button><button data-save-product class="btn-primary">Save Product</button></div>
    </form>
</dialog>
@endif
<dialog id="adjustment-product-details" aria-labelledby="product-details-title" class="product-dialog">
    <div class="product-dialog-header"><div><h2 id="product-details-title" class="text-xl font-extrabold">Edit Product Details</h2><p class="mt-1 text-sm text-slate-500">Changes are saved when you save the adjustment.</p></div><button type="button" class="btn-secondary !px-3" aria-label="Close product details" onclick="this.closest('dialog').close()">✕</button></div>
    <form id="adjustment-product-details-form" class="p-4 sm:p-6">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="sm:col-span-2"><span class="label">Product Name *</span><input name="name" class="field" maxlength="150" required></label>
            <div><label for="adjustment-edit-brand" class="label">Brand *</label><select id="adjustment-edit-brand" name="brand" class="field tom-select" data-search-filter data-placeholder="Search brand…" aria-label="Brand" required><option value="">Select brand</option>@foreach($brands as $brand)<option value="{{ $brand->name }}">{{ $brand->name }}</option>@endforeach</select></div>
            <label><span class="label">Unit *</span><select name="unit" class="field" required>@foreach($units->pluck('name')->push('Piece')->unique()->sort() as $unit)<option>{{ $unit }}</option>@endforeach</select></label>
            <div class="sm:col-span-2"><label for="adjustment-edit-supplier" class="label">Supplier</label><select id="adjustment-edit-supplier" name="supplier_id" class="field tom-select" data-search-filter data-placeholder="Search supplier…" aria-label="Supplier"><option value="">No supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</select></div>
            <label><span class="label">Bike / Model Compatibility</span><input name="model_compatibility" maxlength="255" class="field"></label>
            <label><span class="label">Part Number</span><input name="barcode" maxlength="100" class="field"></label>
            <label><span class="label">Rack No</span><input name="rack_number" maxlength="100" class="field"></label>
            <label><span class="label">Reorder Level</span><input name="reorder_level" type="number" min="0" step=".01" class="field"></label>
            <label><span class="label">Minimum Stock *</span><input name="minimum_stock" type="number" min="0" step=".01" class="field" required></label>
        </div>
        <div class="product-form-actions mt-5 flex flex-wrap justify-end gap-2"><button type="button" class="btn-secondary" onclick="this.closest('dialog').close()">Cancel</button><button class="btn-primary">Apply Details</button></div>
    </form>
</dialog>
