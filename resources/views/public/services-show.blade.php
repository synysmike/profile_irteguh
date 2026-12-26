@extends('public.layouts.app')

@php
    $appName = \App\Models\Setting::appName();
    $shareUrl = $detail['url'];
    $waShare = 'https://wa.me/?text='.rawurlencode($detail['name'].' — '.$shareUrl);
    $galleryImages = collect($detail['images'] ?? [])->filter()->unique()->values();
    if ($galleryImages->isEmpty() && !empty($detail['image'])) {
        $galleryImages = collect([$detail['image']]);
    }
    $reviewCount = ($detail['reviews'] ?? collect())->count();
    $maxQty = max(1, (int) ($detail['max_qty'] ?? 1));
@endphp

@section('title', $seo['title'])

@push('meta')
@include('public.partials.seo-meta', ['seo' => $seo])
<meta property="product:price:amount" content="{{ number_format((float) $detail['price'], 2, '.', '') }}">
<meta property="product:price:currency" content="IDR">
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) !!}</script>
@endpush

@push('styles')
<style>
    .pd-wrap { max-width: 1120px; }
    .pd-top {
        display: grid;
        grid-template-columns: 1fr;
        gap: 24px;
    }
    .pd-gallery { width: 100%; max-width: 450px; }
    @media (min-width: 1024px) {
        .pd-top { grid-template-columns: 450px minmax(0, 1fr); align-items: start; }
        .pd-gallery { max-width: none; }
    }
    .pd-gallery-main {
        position: relative;
        width: 100%;
        height: min(450px, 92vw);
        background: rgba(8, 10, 24, 0.55);
        overflow: hidden;
        cursor: zoom-in;
    }
    .pd-gallery-main img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        object-position: center;
        display: block;
        background: rgba(8, 10, 24, 0.55);
    }
    .pd-nav {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        width: 36px;
        height: 36px;
        border-radius: 999px;
        background: rgba(0,0,0,.45);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(255,255,255,.15);
        z-index: 2;
    }
    .pd-nav:hover { background: rgba(0,0,0,.7); }
    .pd-nav.prev { left: 10px; }
    .pd-nav.next { right: 10px; }
    .pd-thumbs {
        display: flex;
        gap: 8px;
        overflow-x: auto;
        padding: 10px 0 2px;
        scrollbar-width: thin;
    }
    .pd-thumb {
        flex: 0 0 68px;
        width: 68px;
        height: 68px;
        border-radius: 8px;
        overflow: hidden;
        border: 2px solid transparent;
        background: rgba(255,255,255,.06);
        padding: 0;
    }
    .pd-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .pd-thumb.is-active { border-color: #c084fc; }
    .pd-pricebar {
        background: linear-gradient(90deg, rgba(147,51,234,.28), rgba(255,255,255,.04));
        border: 1px solid rgba(255,255,255,.08);
        border-radius: 10px;
        padding: 14px 16px;
    }
    .pd-qty {
        display: inline-flex;
        align-items: center;
        border: 1px solid rgba(255,255,255,.18);
        border-radius: 8px;
        overflow: hidden;
    }
    .pd-qty button { width: 36px; height: 36px; color: #fff; }
    .pd-qty input {
        width: 48px;
        height: 36px;
        text-align: center;
        background: transparent;
        color: #fff;
        border-left: 1px solid rgba(255,255,255,.12);
        border-right: 1px solid rgba(255,255,255,.12);
    }
    .pd-info { min-width: 0; }
    .pd-actions {
        display: grid;
        grid-template-columns: 1fr;
        gap: 8px;
        margin-bottom: 12px;
    }
    @media (min-width: 640px) {
        .pd-actions { grid-template-columns: 1fr 1fr; }
    }
    .pd-actions a, .pd-actions button {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 46px;
        border-radius: 8px;
        font-weight: 600;
        text-align: center;
    }
    .pd-lightbox {
        position: fixed;
        inset: 0;
        z-index: 200;
        background: rgba(0,0,0,.88);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 24px;
    }
    .pd-lightbox.is-open { display: flex; }
    .pd-lightbox img {
        max-width: min(96vw, 1100px);
        max-height: 86vh;
        object-fit: contain;
        border-radius: 8px;
    }
    .pd-lightbox-close {
        position: absolute;
        top: 80px;
        right: 16px;
        width: 40px;
        height: 40px;
        border-radius: 999px;
        background: rgba(255,255,255,.12);
        color: #fff;
        font-size: 22px;
    }
</style>
@endpush

@section('content')
<section class="py-8 md:py-12">
    <div class="container mx-auto px-4">
        <div class="pd-wrap mx-auto">
            <nav class="mb-4 text-white/55 text-sm">
                <a href="{{ route('home') }}" class="hover:text-white transition">Beranda</a>
                <span class="mx-1">/</span>
                <a href="{{ route('services') }}" class="hover:text-white transition">Layanan Kami</a>
                <span class="mx-1">/</span>
                <span class="text-white">{{ $detail['name'] }}</span>
            </nav>

            <div class="glass-card rounded-2xl p-4 md:p-6 mb-5">
                <div class="pd-top">
                    <div class="pd-gallery">
                        <div class="pd-gallery-main rounded-xl" id="pd-main" role="button" tabindex="0" aria-label="Lihat gambar ukuran penuh">
                            @if($galleryImages->isNotEmpty())
                            <img id="pd-main-img" src="{{ $galleryImages->first() }}" alt="{{ $detail['name'] }}">
                            @elseif($detail['service_icon'])
                            <div class="w-full h-full flex items-center justify-center text-7xl select-none">{{ $detail['service_icon'] }}</div>
                            @else
                            <div class="w-full h-full flex items-center justify-center">
                                <div class="w-24 h-24 rounded-3xl bg-white/10 border border-white/15 flex items-center justify-center text-white/70 text-3xl font-bold">
                                    {{ strtoupper(mb_substr($detail['name'], 0, 1)) }}
                                </div>
                            </div>
                            @endif
                            <span class="absolute top-3 left-3 text-[11px] uppercase tracking-wide px-2.5 py-1 rounded-md bg-black/45 text-white/90 border border-white/10">
                                {{ $detail['source_type'] }}
                            </span>
                            @if($galleryImages->count() > 1)
                            <button type="button" class="pd-nav prev" id="pd-prev" aria-label="Gambar sebelumnya">‹</button>
                            <button type="button" class="pd-nav next" id="pd-next" aria-label="Gambar berikutnya">›</button>
                            <div class="absolute bottom-3 right-3 text-[11px] px-2 py-1 rounded-md bg-black/50 text-white/90" id="pd-counter">1/{{ $galleryImages->count() }}</div>
                            @endif
                        </div>
                        @if($galleryImages->count() > 1)
                        <div class="pd-thumbs" id="pd-thumbs">
                            @foreach($galleryImages as $index => $thumb)
                            <button type="button" class="pd-thumb {{ $index === 0 ? 'is-active' : '' }}" data-index="{{ $index }}" aria-label="Gambar {{ $index + 1 }}">
                                <img src="{{ $thumb }}" alt="">
                            </button>
                            @endforeach
                        </div>
                        @endif
                    </div>

                    <div class="pd-info flex flex-col min-w-0"
                         id="detail-cart-box"
                         data-id="{{ $detail['id'] }}"
                         data-name="{{ $detail['name'] }}"
                         data-price="{{ $detail['price'] }}"
                         data-unit="{{ $detail['unit'] }}"
                         data-type="{{ $detail['source_type'] }}"
                         data-max-qty="{{ $maxQty }}"
                         data-service-id="{{ $detail['service_id'] }}"
                         data-service-title="{{ $detail['service_title'] }}">
                        <div class="text-xs text-purple-200/80 mb-2">
                            @if($detail['service_icon'])<span class="mr-1">{{ $detail['service_icon'] }}</span>@endif
                            {{ $detail['service_title'] }}
                        </div>
                        <h1 class="text-xl md:text-2xl font-semibold text-white leading-snug mb-3">{{ $detail['name'] }}</h1>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-white/60 mb-4">
                            @if($detail['rating'] !== null)
                            <span class="text-yellow-300 tabular-nums">★ {{ number_format((float) $detail['rating'], 1) }}</span>
                            @endif
                            @if($reviewCount > 0)
                            <span>{{ $reviewCount }} ulasan</span>
                            @endif
                            @if($detail['sold'] !== null)
                            <span>{{ number_format((int) $detail['sold'], 0, ',', '.') }} terjual</span>
                            @endif
                        </div>

                        <div class="pd-pricebar mb-5">
                            <div class="text-2xl md:text-3xl font-bold text-purple-100 tabular-nums">
                                Rp {{ number_format($detail['price'], 0, ',', '.') }}
                            </div>
                            <div class="text-xs text-white/50 mt-1">/ {{ $detail['unit'] }}</div>
                        </div>

                        <div class="space-y-3 text-sm mb-6">
                            <div class="grid grid-cols-[88px_1fr] gap-2">
                                <div class="text-white/45">Stok</div>
                                <div class="text-white/85">{{ $detail['stock_label'] }}</div>
                            </div>
                            <div class="grid grid-cols-[88px_1fr] gap-2 items-center">
                                <div class="text-white/45">Kuantitas</div>
                                <div class="flex items-center gap-3">
                                    <div class="pd-qty">
                                        <button type="button" id="pd-qty-dec" aria-label="Kurangi">−</button>
                                        <input type="number" id="pd-qty" min="1" max="{{ $maxQty }}" value="1">
                                        <button type="button" id="pd-qty-inc" aria-label="Tambah">+</button>
                                    </div>
                                    <span class="text-white/40 text-xs">Maks. {{ $maxQty }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="pd-actions">
                            <button type="button" id="btn-detail-add" class="bg-purple-600/90 hover:bg-purple-500 text-white transition border border-purple-300/20">
                                + Keranjang
                            </button>
                            <a href="{{ route('services', ['cart' => 1]) }}" id="btn-detail-checkout"
                               class="bg-orange-500 hover:bg-orange-400 text-white transition">
                                Beli Sekarang
                            </a>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ $waShare }}" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-emerald-600/90 hover:bg-emerald-500 text-white text-sm font-medium transition">
                                Bagikan ke WhatsApp
                            </a>
                            <button type="button" id="btn-copy-link" class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white/10 hover:bg-white/15 border border-white/15 text-white text-sm transition">
                                Salin tautan
                            </button>
                            @if(!empty($detail['demo_url']))
                            <a href="{{ $detail['demo_url'] }}" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-3 py-2 rounded-lg theme-accent-bg text-white text-sm font-medium transition">
                                Demo Project
                            </a>
                            @endif
                        </div>
                        <p id="detail-cart-msg" class="hidden text-sm text-emerald-300 mt-3"></p>
                    </div>
                </div>
            </div>

            <div class="glass-card rounded-2xl overflow-hidden mb-5">
                <div class="px-5 md:px-6 py-4 border-b border-white/10 bg-white/5">
                    <h2 class="text-base font-semibold text-white">Deskripsi Produk</h2>
                </div>
                <div class="p-5 md:p-6">
                    <div class="text-white/80 leading-relaxed whitespace-pre-line">{{ $detail['body'] }}</div>
                    @if(!empty($detail['challenge']))
                    <h3 class="text-sm font-semibold text-white mt-6 mb-2">Tantangan</h3>
                    <div class="text-white/75 leading-relaxed whitespace-pre-line">{{ $detail['challenge'] }}</div>
                    @endif
                    @if(!empty($detail['solution']))
                    <h3 class="text-sm font-semibold text-white mt-6 mb-2">Solusi</h3>
                    <div class="text-white/75 leading-relaxed whitespace-pre-line">{{ $detail['solution'] }}</div>
                    @endif
                    @if(!empty($detail['outcome']))
                    <h3 class="text-sm font-semibold text-white mt-6 mb-2">Hasil</h3>
                    <div class="text-white/75 leading-relaxed whitespace-pre-line">{{ $detail['outcome'] }}</div>
                    @endif
                </div>
            </div>

            @if($reviewCount > 0)
            <div class="glass-card rounded-2xl overflow-hidden mb-5">
                <div class="px-5 md:px-6 py-4 border-b border-white/10 bg-white/5 flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-white">Penilaian Produk</h2>
                    @if($detail['rating'] !== null)
                    <div class="text-yellow-300 text-sm tabular-nums">★ {{ number_format((float) $detail['rating'], 1) }} / 5</div>
                    @endif
                </div>
                <div class="p-5 md:p-6 space-y-4">
                    @foreach($detail['reviews'] as $review)
                    <div class="border-b border-white/10 last:border-0 pb-4 last:pb-0">
                        <div class="flex items-center justify-between gap-3 mb-1">
                            <div class="font-medium text-white text-sm">{{ method_exists($review, 'displayName') ? $review->displayName() : ($review->customer_name ?? 'Pelanggan') }}</div>
                            <div class="text-yellow-300 text-sm tabular-nums">★ {{ number_format((float) $review->rating, 1) }}</div>
                        </div>
                        @if($review->comment)
                        <p class="text-white/75 text-sm leading-relaxed whitespace-pre-wrap">{{ $review->comment }}</p>
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            @if(($detail['related'] ?? collect())->count() > 0)
            <div class="mb-4">
                <h2 class="text-base font-semibold text-white mb-3">Produk Lainnya</h2>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    @foreach($detail['related'] as $item)
                    <a href="{{ $item['url'] }}" class="glass-card rounded-xl overflow-hidden hover:bg-white/10 transition">
                        <div class="aspect-square bg-white/5 flex items-center justify-center text-3xl">
                            {{ $item['service_icon'] ?: '📦' }}
                        </div>
                        <div class="p-3">
                            <div class="text-sm text-white line-clamp-2 min-h-[2.5rem]">{{ $item['name'] }}</div>
                            <div class="text-purple-200 font-bold mt-2 tabular-nums text-sm">Rp {{ number_format($item['price'], 0, ',', '.') }}</div>
                        </div>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>
</section>

<div class="pd-lightbox" id="pd-lightbox" aria-hidden="true">
    <button type="button" class="pd-lightbox-close" id="pd-lightbox-close" aria-label="Tutup preview">×</button>
    @if($galleryImages->count() > 1)
    <button type="button" class="pd-nav prev" id="pd-lightbox-prev" aria-label="Sebelumnya">‹</button>
    <button type="button" class="pd-nav next" id="pd-lightbox-next" aria-label="Berikutnya">›</button>
    @endif
    <img id="pd-lightbox-img" src="" alt="{{ $detail['name'] }}">
</div>
@endsection

@push('scripts')
<script>
(function () {
    const STORAGE_KEY = 'layanan_kami_cart_v1';
    const box = document.getElementById('detail-cart-box');
    const msg = document.getElementById('detail-cart-msg');
    const shareUrl = @json($shareUrl);
    const images = @json($galleryImages->values());
    let index = 0;

    const mainImg = document.getElementById('pd-main-img');
    const counter = document.getElementById('pd-counter');
    const thumbs = Array.from(document.querySelectorAll('.pd-thumb'));
    const lightbox = document.getElementById('pd-lightbox');
    const lightboxImg = document.getElementById('pd-lightbox-img');
    const qtyInput = document.getElementById('pd-qty');
    const maxQty = parseInt(box?.dataset.maxQty || '1', 10) || 1;

    function setSlide(next) {
        if (!images.length || !mainImg) return;
        index = (next + images.length) % images.length;
        mainImg.src = images[index];
        if (lightboxImg && lightbox.classList.contains('is-open')) lightboxImg.src = images[index];
        if (counter) counter.textContent = (index + 1) + '/' + images.length;
        thumbs.forEach(function (thumb, i) {
            thumb.classList.toggle('is-active', i === index);
        });
        const active = thumbs[index];
        if (active && active.scrollIntoView) active.scrollIntoView({ inline: 'nearest', block: 'nearest', behavior: 'smooth' });
    }

    function openLightbox() {
        if (!images.length || !lightbox || !lightboxImg) return;
        lightboxImg.src = images[index];
        lightbox.classList.add('is-open');
        lightbox.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    function closeLightbox() {
        if (!lightbox) return;
        lightbox.classList.remove('is-open');
        lightbox.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    function clampQty(value) {
        const n = parseInt(value, 10);
        if (isNaN(n) || n < 1) return 1;
        return Math.min(n, maxQty);
    }

    function currentQty() {
        return clampQty(qtyInput ? qtyInput.value : 1);
    }

    document.getElementById('pd-prev')?.addEventListener('click', function (e) {
        e.stopPropagation();
        setSlide(index - 1);
    });
    document.getElementById('pd-next')?.addEventListener('click', function (e) {
        e.stopPropagation();
        setSlide(index + 1);
    });
    thumbs.forEach(function (thumb) {
        thumb.addEventListener('click', function () {
            setSlide(parseInt(thumb.dataset.index, 10) || 0);
        });
    });
    document.getElementById('pd-main')?.addEventListener('click', function (e) {
        if (e.target.closest('.pd-nav')) return;
        openLightbox();
    });
    document.getElementById('pd-main')?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            openLightbox();
        }
    });
    document.getElementById('pd-lightbox-close')?.addEventListener('click', closeLightbox);
    document.getElementById('pd-lightbox-prev')?.addEventListener('click', function (e) {
        e.stopPropagation();
        setSlide(index - 1);
    });
    document.getElementById('pd-lightbox-next')?.addEventListener('click', function (e) {
        e.stopPropagation();
        setSlide(index + 1);
    });
    lightbox?.addEventListener('click', function (e) {
        if (e.target === lightbox) closeLightbox();
    });
    document.addEventListener('keydown', function (e) {
        if (!lightbox?.classList.contains('is-open')) return;
        if (e.key === 'Escape') closeLightbox();
        if (e.key === 'ArrowLeft') setSlide(index - 1);
        if (e.key === 'ArrowRight') setSlide(index + 1);
    });

    let touchX = null;
    document.getElementById('pd-main')?.addEventListener('touchstart', function (e) {
        touchX = e.changedTouches[0].clientX;
    }, { passive: true });
    document.getElementById('pd-main')?.addEventListener('touchend', function (e) {
        if (touchX === null) return;
        const dx = e.changedTouches[0].clientX - touchX;
        if (Math.abs(dx) > 40) setSlide(index + (dx < 0 ? 1 : -1));
        touchX = null;
    });

    document.getElementById('pd-qty-dec')?.addEventListener('click', function () {
        if (qtyInput) qtyInput.value = clampQty(currentQty() - 1);
    });
    document.getElementById('pd-qty-inc')?.addEventListener('click', function () {
        if (qtyInput) qtyInput.value = clampQty(currentQty() + 1);
    });
    qtyInput?.addEventListener('change', function () {
        qtyInput.value = currentQty();
    });

    function loadCart() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            const cart = raw ? JSON.parse(raw) : [];
            return Array.isArray(cart) ? cart : [];
        } catch (e) { return []; }
    }

    function saveCart(cart) {
        try { localStorage.setItem(STORAGE_KEY, JSON.stringify(cart)); } catch (e) {}
    }

    function addCurrent() {
        if (!box) return;
        const id = box.dataset.id;
        const qty = currentQty();
        const cart = loadCart();
        const existing = cart.find(function (i) { return i.id === id; });
        if (existing) {
            existing.qty = Math.min((existing.qty || 0) + qty, maxQty || (existing.qty + qty));
            existing.maxQty = maxQty || existing.maxQty;
        } else {
            cart.push({
                id: id,
                name: box.dataset.name,
                price: parseFloat(box.dataset.price) || 0,
                unit: box.dataset.unit || '',
                type: box.dataset.type || '',
                serviceId: box.dataset.serviceId || '',
                serviceTitle: box.dataset.serviceTitle || '',
                maxQty: maxQty || null,
                qty: qty
            });
        }
        saveCart(cart);
        if (msg) {
            msg.textContent = 'Ditambahkan ke keranjang.';
            msg.classList.remove('hidden');
        }
    }

    document.getElementById('btn-detail-add')?.addEventListener('click', addCurrent);
    document.getElementById('btn-detail-checkout')?.addEventListener('click', function () {
        addCurrent();
    });
    document.getElementById('btn-copy-link')?.addEventListener('click', function () {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(shareUrl).then(function () {
                if (msg) {
                    msg.textContent = 'Tautan disalin. Tempel di WhatsApp untuk preview.';
                    msg.classList.remove('hidden');
                }
            });
        } else {
            window.prompt('Salin tautan ini:', shareUrl);
        }
    });
})();
</script>
@endpush
