<x-layouts::app title="Edit Product">
<div class="product-workspace space-y-5">
    <div><p class="text-xs font-extrabold uppercase tracking-[.18em] text-red-600">Products / Stock</p><h1 class="page-title">Edit Product</h1><p class="page-subtitle">Update product details and pricing.</p></div>
    <x-flash/>
    <form method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data" class="space-y-5">
        @csrf @method('PUT')
        @include('products.partials.fields')
        <div class="product-form-actions flex flex-wrap justify-end gap-2"><a href="{{ route('products.index') }}" class="btn-secondary">Cancel</a><button class="btn-primary">Update Product</button></div>
    </form>
    @include('products.partials.quick-add')
</div>
</x-layouts::app>
