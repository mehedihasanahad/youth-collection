@php
    $dLocale = app()->getLocale();
    $dT      = $product->getTranslation($dLocale) ?? $product->getTranslation('en');
    $dName   = $dT?->name ?? $product->sku;
    $dSlug   = $dT?->slug ?? ($product->getTranslation('en')?->slug ?? $product->sku);
    $dPct    = $product->price > 0
        ? round((($product->price - $product->sale_price) / $product->price) * 100)
        : 0;
    $dIsWl   = auth()->check()
        ? auth()->user()->wishlist()->where('product_id', $product->id)->exists()
        : false;
@endphp
<div class="best-deals-card group border border-gray-100 rounded-xl overflow-hidden bg-white">
    {{-- Image --}}
    <a href="{{ route('product.show', $dSlug) }}" class="block relative overflow-hidden" style="aspect-ratio:1/1;">
        @if($product->primaryImage)
            <img src="{{ asset('storage/' . $product->primaryImage->path) }}"
                 alt="{{ $dName }}"
                 loading="lazy"
                 class="absolute inset-0 w-full h-full object-cover object-center">
        @else
            <div class="absolute inset-0 flex items-center justify-center bg-gray-100">
                <svg class="w-10 h-10 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
            </div>
        @endif
        <span class="absolute top-2.5 left-2.5 bg-red-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">-{{ $dPct }}%</span>
    </a>
    {{-- Info --}}
    <div class="p-3">
        <a href="{{ route('product.show', $dSlug) }}" class="block">
            <h4 class="text-[13px] font-semibold text-gray-800 leading-snug mb-1.5"
                style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.4rem;">
                {{ $dName }}
            </h4>
        </a>
        <div class="flex items-center justify-between gap-1">
            <div>
                <span class="text-sm font-bold text-gray-900">৳{{ number_format($product->sale_price, 0) }}</span>
                <span class="text-xs text-gray-400 line-through ml-1">৳{{ number_format($product->price, 0) }}</span>
            </div>
            @auth
                <button type="button"
                        onclick="toggleWishlist(this, {{ $product->id }})"
                        data-product-id="{{ $product->id }}"
                        data-wishlisted="{{ $dIsWl ? 'true' : 'false' }}"
                        data-store-url="{{ route('wishlist.store') }}"
                        data-destroy-url="{{ route('wishlist.destroy', $product->id) }}"
                        class="shrink-0 w-7 h-7 flex items-center justify-center rounded-full border border-gray-200 hover:border-red-400 transition-colors {{ $dIsWl ? 'text-red-500 border-red-300' : 'text-gray-400' }}">
                    <svg class="w-3.5 h-3.5" fill="{{ $dIsWl ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                    </svg>
                </button>
            @else
                <a href="{{ route('login') }}"
                   class="shrink-0 w-7 h-7 flex items-center justify-center rounded-full border border-gray-200 text-gray-400 hover:text-red-500 hover:border-red-400 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                    </svg>
                </a>
            @endauth
        </div>
    </div>
</div>
