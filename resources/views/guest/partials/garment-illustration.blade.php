@php
    $name = strtolower($product->name);
    $illustration = str_contains($name, 'sneakers') ? 'sneakers' : (str_contains($name, 'cap') ? 'cap' : (str_contains($name, 'bag') ? 'bag' : 'shirt'));
@endphp
<svg class="garment-art garment-art-{{ $product->category->slug }} garment-art-{{ $illustration }}" viewBox="0 0 320 320" role="img" aria-label="{{ $product->name }}">
    <circle class="garment-orbit" cx="160" cy="158" r="115"/>
    @if($illustration === 'sneakers')
        <path class="garment-shape" d="M55 194c25-4 49-18 66-42l26-39c7-11 19-9 24 3l20 43c8 16 26 24 52 28l29 5c18 3 29 14 28 27-1 13-11 20-28 20H80c-20 0-32-8-31-22 0-8 2-16 6-23z"/>
        <path class="garment-detail" d="M123 157c20 12 40 20 68 25m-56-43 18 7m-28 7 19 8m-31 6 19 9M58 224h235m-38-42 7-14"/>
    @elseif($illustration === 'cap')
        <path class="garment-shape" d="M72 178c7-49 40-84 91-84 45 0 77 30 88 77l-92 14-87-7z"/>
        <path class="garment-detail" d="M160 96v80m-88 2c42 10 98 12 179-4m-132-64c-13 13-21 29-25 48"/>
    @elseif($illustration === 'bag')
        <path class="garment-shape" d="M93 134h134l13 105H80l13-105z"/>
        <path class="garment-detail" d="M117 136v-18c0-25 15-42 43-42s43 17 43 42v18m-109 25h132m-66 0v42m-23-21h46"/>
    @else
        <path class="garment-shape" d="m105 77 35-18h40l35 18 45 48-31 31-23-25v112H99V131l-23 25-31-31 60-48z"/>
        <path class="garment-detail" d="M139 60c4 21 38 21 42 0m-82 96 24-25m95 0 23 25M137 177h46"/>
    @endif
</svg>
