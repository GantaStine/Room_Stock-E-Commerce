<fieldset class="admin-product-categories">
    <legend>Kategori produk (pilih satu atau lebih)</legend>
    <div class="admin-category-options">
        @foreach($productCategories as $category)
            <label>
                <input type="checkbox" name="category_ids[]" value="{{ $category->id }}" @checked(in_array($category->id, $selectedCategoryIds, true))>
                <span>{{ $category->name }}</span>
            </label>
        @endforeach
    </div>
</fieldset>
