<fieldset class="admin-product-gallery">
    <legend>Foto produk — maksimal 3 gambar</legend>
    @if($galleryProduct && $galleryProduct->gallery_urls)
        <div class="admin-gallery-preview">
            @foreach($galleryProduct->gallery_urls as $index => $image)
                <figure>
                    <img src="{{ $image['url'] }}" alt="Foto {{ $index + 1 }} {{ $galleryProduct->name }}">
                    <figcaption>Foto {{ $index + 1 }}</figcaption>
                </figure>
            @endforeach
        </div>
    @endif
    <p class="field-hint">Unggah 1–3 foto produk. Foto baru akan mengganti galeri yang tersimpan. Pilihan warna pelanggan tidak mengubah galeri.</p>
    <div class="admin-gallery-fields">
        @for($index = 0; $index < 3; $index++)
            <div class="admin-gallery-field">
                <label class="field">
                    <span>Foto {{ $index + 1 }} (JPG/PNG/WebP, maks 5 MB)</span>
                    <input type="file" name="images[{{ $index }}]" accept="image/jpeg,image/png,image/webp">
                </label>
            </div>
        @endfor
    </div>
    @if($galleryProduct)
        <label class="admin-gallery-remove"><input type="checkbox" name="remove_gallery" value="1"> Hapus semua foto produk tersimpan</label>
    @endif
</fieldset>
