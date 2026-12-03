<x-layouts::app title="Add Product">
<div class="product-workspace space-y-5">
    <div><p class="text-xs font-extrabold uppercase tracking-[.18em] text-red-600">Products / Stock</p><h1 class="page-title">Add Product</h1><p class="page-subtitle">Add a spare part and its opening stock.</p></div>
    <x-flash/>
    <form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data" class="space-y-5">
        @csrf <x-submission-token/>
        @include('products.partials.fields')
        <div class="product-form-actions flex flex-wrap justify-end gap-2"><a href="{{ route('products.index') }}" class="btn-secondary">Cancel</a><button name="save_new" value="1" class="btn-secondary">Save & New</button><button class="btn-primary">Save Product</button></div>
    </form>
    @include('products.partials.quick-add')
</div>
</x-layouts::app>
