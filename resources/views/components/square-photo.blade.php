{{-- A product photo shown whole inside a square: used by every listing card (catalogue, category
     pages, search, homepage, related products). The server's "square" rendition centres the whole
     photo and continues its own edges into the spare space (App\Images\ProtectedImages::squared), so
     any image dimensions work without changing the stored file. object-contain keeps SVG demo art
     whole too. Product detail pages do not use this; they show the photo in its own proportions. --}}
@props(['image', 'alt' => ''])
<span {{ $attributes->merge(['class' => 'square-photo']) }}>
    <img src="{{ $image->url('square') }}" alt="{{ $alt }}" loading="lazy" width="800" height="800" draggable="false" class="protected-img pm-photo motion-reduce:transition-none">
</span>
