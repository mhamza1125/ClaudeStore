<div class="grid gap-10 lg:grid-cols-12 lg:gap-14">
    {{-- Gallery --}}
    <div class="min-w-0 lg:col-span-7" wire:key="gallery-{{ $variant?->id ?? 'all' }}">
        @if ($images->isNotEmpty())
            {{-- Images come from the protected media route; the centred watermark is either in the
                 served copy or laid over it by <x-image-watermark> (App\Images\ProtectedImages::mode()). --}}
            {{-- Layout: the main image is the uploaded photo in its own proportions (no square frame, no
                 added background), as large as the column allows and at most ~78% of the screen height; the
                 frame shrinks to the photo so the controls sit on it. On sm+ the thumbnail rail is filled into
                 its grid cell, so it is exactly as tall as the photo and scrolls on its own; on phones it is a
                 horizontal strip under the image. Listing cards use <x-square-photo> instead. --}}
            <div x-data="gallery({{ $images->count() }})" @keydown.arrow-right.prevent="go(active + 1)" @keydown.arrow-left.prevent="go(active - 1)" @keydown.escape.window="zoom = false"
                 class="flex min-w-0 flex-col-reverse gap-3 sm:grid sm:grid-cols-[4.5rem_minmax(0,1fr)] sm:gap-4" data-protected data-testid="product-gallery">
                <div class="relative min-w-0">
                    <div x-ref="rail" class="flex gap-2 overflow-x-auto overscroll-contain pb-1 sm:absolute sm:inset-0 sm:flex-col sm:overflow-y-auto sm:overflow-x-hidden sm:pb-0 sm:pr-1" role="tablist" aria-label="Product images" data-testid="gallery-thumbs">
                        @foreach ($images as $i => $img)
                            <button type="button" role="tab" :aria-selected="active === {{ $i }}" @click="go({{ $i }})" data-index="{{ $i }}"
                                    class="relative h-16 w-16 shrink-0 overflow-hidden rounded-md border-2 bg-surface transition sm:h-[4.25rem] sm:w-full" :class="active === {{ $i }} ? 'border-accent' : 'border-border opacity-70 hover:opacity-100'">
                                <img src="{{ $img->url('thumb') }}" alt="{{ $img->view_type?->label() ?? 'Image '.($i + 1) }}" class="protected-img h-full w-full object-contain" loading="lazy" draggable="false">
                                <x-image-watermark size="xs"/>
                            </button>
                        @endforeach
                    </div>
                </div>
                <div class="min-w-0">
                @php $ratios = $images->map(fn ($img) => $img->width && $img->height ? round($img->width / $img->height, 4) : 1)->values(); @endphp
                {{-- The frame takes the active photo's width: the full column, or less for a tall photo so it
                     is never taller than 78% of the screen. --}}
                <div class="relative mx-auto max-w-full overflow-hidden rounded-xl" tabindex="0" aria-roledescription="carousel" aria-label="Product images, use arrow keys"
                     style="width: min(100%, calc(78vh * {{ $ratios[0] }}))" :style="{ width: 'min(100%, calc(78vh * ' + @js($ratios)[active] + '))' }">
                    @foreach ($images as $i => $img)
                        <figure x-show="active === {{ $i }}" @if ($i > 0) x-cloak @endif>
                            <img src="{{ $img->url('card') }}" srcset="{{ $img->url('card') }} 800w, {{ $img->url('large') }} 1600w" sizes="(min-width: 1024px) 50vw, 100vw"
                                 alt="{{ $img->alt ?: $product->name.($img->view_type ? ' — '.$img->view_type->label() : '') }}" class="protected-img block h-auto w-full cursor-zoom-in" draggable="false"
                                 @click="open({{ $i }})" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif width="{{ $img->width ?: 800 }}" height="{{ $img->height ?: 800 }}">
                            @if ($img->view_type)<figcaption class="absolute bottom-4 left-4 z-[2]"><x-badge class="bg-surface/95 shadow-sm backdrop-blur">{{ $img->view_type->label() }}</x-badge></figcaption>@endif
                        </figure>
                    @endforeach
                    <x-image-watermark size="lg"/>
                    <button type="button" @click="open(active)" class="absolute right-4 top-4 z-[2] flex h-10 w-10 items-center justify-center rounded-full bg-surface/95 shadow-md backdrop-blur transition hover:text-accent" aria-label="Zoom image"><x-icon name="search" class="h-4 w-4"/></button>
                    @if ($images->count() > 1)
                        <button type="button" @click="go(active - 1)" class="absolute left-3 top-1/2 z-[2] flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-surface/95 shadow-md backdrop-blur transition hover:text-accent" aria-label="Previous image"><x-icon name="chevron-left" class="h-5 w-5"/></button>
                        <button type="button" @click="go(active + 1)" class="absolute right-3 top-1/2 z-[2] flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-surface/95 shadow-md backdrop-blur transition hover:text-accent" aria-label="Next image"><x-icon name="chevron-right" class="h-5 w-5"/></button>
                        <span class="absolute bottom-4 right-4 z-[2] rounded-full bg-surface/95 px-2.5 py-1 text-xs font-medium tabular-nums shadow-sm backdrop-blur" aria-live="polite"><span x-text="active + 1">1</span> / {{ $images->count() }}</span>
                    @endif
                </div>
                </div>

                {{-- Zoom view: the large watermarked rendition, loaded only when opened. --}}
                <template x-teleport="body">
                    <div x-show="zoom" x-cloak x-transition.opacity class="fixed inset-0 z-[70] flex items-center justify-center bg-overlay p-4" role="dialog" aria-modal="true" aria-label="Zoomed product image" @click.self="zoom = false" data-protected>
                        @foreach ($images as $i => $img)
                            <div x-show="zoom && active === {{ $i }}" class="relative">
                                <img :src="zoom && active === {{ $i }} ? @js($img->url('large')) : ''" alt="{{ $img->alt ?: $product->name }}"
                                     class="protected-img max-h-[90vh] max-w-full rounded-sm object-contain shadow-xl" draggable="false">
                                <x-image-watermark size="lg"/>
                            </div>
                        @endforeach
                        <button type="button" @click="zoom = false" class="absolute right-4 top-4 rounded-full bg-surface p-2 shadow" aria-label="Close zoom"><x-icon name="x" class="h-5 w-5"/></button>
                        @if ($images->count() > 1)
                            <button type="button" @click="go(active - 1)" class="absolute left-4 top-1/2 -translate-y-1/2 rounded-full bg-surface p-2 shadow" aria-label="Previous image"><x-icon name="chevron-left" class="h-5 w-5"/></button>
                            <button type="button" @click="go(active + 1)" class="absolute right-4 top-1/2 -translate-y-1/2 rounded-full bg-surface p-2 shadow" aria-label="Next image"><x-icon name="chevron-right" class="h-5 w-5"/></button>
                        @endif
                    </div>
                </template>
            </div>
        @else
            <div class="flex aspect-[4/3] items-center justify-center rounded-xl bg-elevated text-muted"><x-icon name="image" class="h-12 w-12"/><span class="sr-only">No image available</span></div>
        @endif
    </div>

    {{-- Purchase panel --}}
    <div class="min-w-0 lg:col-span-5">
        <div class="lg:sticky lg:top-28">
            @if ($product->category)<p class="eyebrow mb-4"><a href="{{ route('catalog.category', $product->category) }}" class="hover:underline">{{ $product->category->name }}</a></p>@endif
            <h1 class="text-[2.25rem] leading-[1.04] sm:text-5xl" style="letter-spacing:-0.03em">{{ $product->name }}</h1>
            <p class="mt-3 text-sm text-muted tabular-nums">SKU <span class="font-medium text-text" data-testid="sku">{{ $variant?->sku ?? $product->sku }}</span>@if ($product->product_code) · Code {{ $product->product_code }}@endif</p>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <x-badge :tone="($variant?->effectiveAvailability() ?? $product->availability)->tone()">{{ ($variant?->effectiveAvailability() ?? $product->availability)->label() }}</x-badge>
                @if ($product->is_custom)<x-badge tone="accent">Custom / made to order</x-badge>@endif
                @if ($product->is_demo)<x-badge>Demo product</x-badge>@endif
            </div>
            @if ($product->short_description)<p class="mt-5 text-muted">{{ $product->short_description }}</p>@endif

            <form wire:submit="addToQuote" class="mt-8 space-y-6 border-t border-border pt-8">
                @if ($product->activeVariants->isNotEmpty())
                    <fieldset>
                        <legend class="field-label">Option <span class="font-normal text-muted">({{ $product->activeVariants->count() }} available)</span></legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($product->activeVariants as $v)
                                <label class="cursor-pointer">
                                    <input type="radio" class="peer sr-only" wire:model.live="variantId" value="{{ $v->id }}" name="variant">
                                    <span class="inline-block rounded-full border border-border-strong bg-surface px-4 py-2 text-sm font-medium transition hover:border-text peer-checked:border-accent peer-checked:bg-accent-soft peer-checked:text-accent peer-focus-visible:outline-2 peer-focus-visible:outline-focus">{{ $v->name }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('variant')<p class="field-error">{{ $message }}</p>@enderror
                    </fieldset>
                @endif

                <p class="flex items-center justify-between border-b border-border pb-3 text-sm"><span class="text-muted">Minimum order quantity</span><span class="font-medium">{{ $price->moq }} units @if ($price->orderMultiple > 1) <span class="font-normal text-muted">(multiples of {{ $price->orderMultiple }})</span>@endif</span></p>

                {{-- Live price --}}
                <div class="rounded-lg border border-border bg-surface p-5 shadow-sm sm:p-6" aria-live="polite">
                    @if ($price->source === \App\Pricing\PriceSource::OnRequest)
                        <p class="font-serif text-3xl">Price on request</p>
                        <p class="mt-1 text-sm text-muted">Add to your quote list with the quantity and specification you need — we will quote within one business day.</p>
                    @elseif (! $access->allowed)
                        <x-price-locked :access="$access"/>
                    @elseif (! $price->visible)
                        <p class="font-serif text-3xl">Trade pricing</p>
                        <p class="mt-1 text-sm text-muted">
                            @auth Wholesale prices for this product are shown once your trade account is approved. <a href="{{ route('account.company') }}" class="link">Request access</a>.
                            @else <a href="{{ route('login') }}" class="link">Sign in</a> or <a href="{{ route('register') }}" class="link">open a trade account</a> to see wholesale prices. You can still request a quote. @endauth
                        </p>
                    @elseif ($price->hasPrice())
                        <div class="flex flex-wrap items-end justify-between gap-4">
                            <div>
                                <p class="text-xs uppercase tracking-wider text-muted">Unit price</p>
                                <p class="font-serif text-[2.5rem] leading-tight tabular-nums" data-testid="unit-price">{{ money($price->unitCents) }}</p>
                                <p class="mt-1 text-xs font-medium text-accent" data-testid="price-source">{{ $price->source->label() }}@if ($price->groupDiscountBps) · includes {{ \App\Support\Money::bpsToPercentString($price->groupDiscountBps) }}% account discount @endif</p>
                            </div>
                            <div class="text-right">
                                <p class="text-xs uppercase tracking-wider text-muted">Line total</p>
                                <p class="font-serif text-2xl tabular-nums" data-testid="line-total">{{ $price->isValidQuantity() ? money($price->lineTotalCents()) : '—' }}</p>
                            </div>
                        </div>
                        @if ($next = $price->nextTier())
                            <p class="mt-3 border-t border-border pt-3 text-xs text-muted">Order {{ $next['min'] - (int) $quantity }} more ({{ $next['min'] }}+) for {{ money($next['unit_cents']) }} per unit.</p>
                        @endif
                    @else
                        <p class="font-serif text-3xl">Price on request</p>
                    @endif
                </div>

                @if ($price->visible && count($price->ladder) > 1)
                    <div class="card overflow-hidden"><table class="table text-sm" aria-label="Quantity price breaks">
                        <thead><tr><th>Quantity</th><th class="text-right">Unit price</th></tr></thead>
                        <tbody>
                        @foreach ($price->ladder as $row)
                            <tr class="{{ $row['active'] && ! $price->source->isCustomerSpecific() ? 'font-semibold text-accent' : '' }}" @if ($row['active']) aria-current="true" @endif>
                                <td>{{ number_format($row['min']) }}{{ $row['max'] ? '–'.number_format($row['max']) : '+' }} units</td>
                                <td class="text-right">{{ money($row['unit_cents']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endif

                <div>
                    <label for="qty" class="field-label">Quantity <span class="font-normal text-muted">· MOQ {{ $price->moq }}@if ($price->orderMultiple > 1), multiples of {{ $price->orderMultiple }}@endif</span></label>
                    <div class="flex items-stretch gap-2">
                        <button type="button" wire:click="increment(-1)" class="btn btn-secondary btn-icon !min-h-11 !min-w-11" aria-label="Decrease quantity"><x-icon name="minus" class="h-4 w-4"/></button>
                        <input id="qty" type="number" inputmode="numeric" min="{{ $price->orderMultiple }}" step="{{ $price->orderMultiple }}" wire:model.live.debounce.300ms="quantity" class="input w-28 rounded-full text-center text-base tabular-nums" aria-describedby="qty-help">
                        <button type="button" wire:click="increment(1)" class="btn btn-secondary btn-icon !min-h-11 !min-w-11" aria-label="Increase quantity"><x-icon name="plus" class="h-4 w-4"/></button>
                    </div>
                    <p id="qty-help" class="sr-only">Prices update automatically when the quantity changes.</p>
                    @foreach ($price->errors as $err)<p class="field-error">{{ $err }}</p>@endforeach
                    @error('quantity')@if (! in_array($message, $price->errors))<p class="field-error">{{ $message }}</p>@endif @enderror
                </div>

                @if ($product->customizable || $product->is_custom)
                    <div>
                        <button type="button" wire:click="$toggle('showCustomization')" class="link text-sm" aria-expanded="{{ $showCustomization ? 'true' : 'false' }}"><x-icon name="scissors" class="inline h-4 w-4"/> Request customisation</button>
                        @if ($showCustomization)
                            <div class="mt-3 space-y-3">
                                <x-textarea-field name="customization" model="customization" label="Customisation details" rows="3" placeholder="e.g. blind-embossed logo, 30 mm, front centre; custom colour"/>
                                <x-textarea-field name="notes" model="notes" label="Notes" rows="2"/>
                                <p class="field-help">You can attach artwork when you submit the quote request.</p>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($product->quote_enabled && $product->isPublished())
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="submit" class="btn btn-primary btn-lg flex-1" wire:loading.attr="disabled" wire:target="addToQuote">
                            <span wire:loading.remove wire:target="addToQuote">Add to Quote</span>
                            <span wire:loading wire:target="addToQuote">Adding…</span>
                        </button>
                        @if ($added)
                            <a href="{{ route('quote.basket') }}" class="btn btn-secondary btn-lg">View quote list</a>
                        @endif
                    </div>
                    @if ($added)<p class="text-sm text-success" role="status">{{ $added }}</p>@endif
                @else
                    <p class="text-sm text-muted">This product is not currently available for quotation.</p>
                @endif
            </form>

            <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                @auth
                    <form method="POST" action="{{ $isFavorite ? route('account.favorites.destroy', $product) : route('account.favorites.store', $product) }}">
                        @csrf @if ($isFavorite) @method('DELETE') @endif
                        <button class="inline-flex items-center gap-1.5 hover:text-accent"><x-icon name="heart" class="h-4 w-4 {{ $isFavorite ? 'fill-current text-accent' : '' }}"/> {{ $isFavorite ? 'Saved' : 'Save product' }}</button>
                    </form>
                @endauth
                @if ($product->lead_time)<span class="inline-flex items-center gap-1.5 text-muted"><x-icon name="clock" class="h-4 w-4 text-clay"/>{{ $product->lead_time }}</span>@endif
            </div>
            <p class="mt-4 text-xs text-muted">Indicative prices in {{ config('store.currency') }}, excluding tax and shipping. Final prices are confirmed in your formal quotation.</p>
        </div>
    </div>
</div>
