<?php

namespace App\Services;

use App\Models\Project;
use App\Models\SaleItem;
use App\Models\SaleTransaction;
use App\Support\SeoMeta;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class LayananCatalogService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function catalog(): Collection
    {
        $allocations = SaleTransaction::layananPublic()
            ->with(['service', 'purchase'])
            ->orderByDesc('updated_at')
            ->get();

        $allocStats = $this->allocationCatalogStats($allocations->pluck('id'));

        $productItems = $allocations->map(
            fn (SaleTransaction $item) => $this->productCard($item, $allocStats[$item->id] ?? [])
        );

        $projects = Project::layananPublic()
            ->with('service')
            ->withAvg('publishedReviews', 'rating')
            ->withCount([
                'layananOrders as sold_count' => fn ($q) => $q
                    ->where('is_layanan_pending', false)
                    ->where('status', '!=', 'cancelled'),
            ])
            ->orderByDesc('updated_at')
            ->get();

        $serviceItems = $projects->map(fn (Project $project) => $this->jasaCard($project));

        return $productItems->concat($serviceItems)->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function productDetail(int $id): array
    {
        $item = SaleTransaction::layananPublic()
            ->with(['service', 'purchase'])
            ->findOrFail($id);

        $stats = $this->allocationCatalogStats(collect([$item->id]))[$item->id] ?? [];
        $card = $this->productCard($item, $stats);
        $reviews = $this->productReviews($item->id);
        $body = trim((string) ($item->notes ?: ''));
        if ($body === '') {
            $body = trim((string) ($item->purchase?->description ?: ''));
        }
        if ($body === '') {
            $body = 'Produk siap jual dari etalase Layanan Kami.';
        }

        $images = $reviews
            ->flatMap(fn ($review) => $review->media ?? collect())
            ->filter(fn ($media) => method_exists($media, 'isImage') ? $media->isImage() : false)
            ->map(fn ($media) => $media->url())
            ->filter()
            ->unique()
            ->values()
            ->all();

        $image = $images[0] ?? null;

        return $card + [
            'body' => $body,
            'stock_label' => 'Stok '.number_format((int) $item->quantity, 0, ',', '.').' '.$card['unit'],
            'challenge' => null,
            'solution' => null,
            'outcome' => null,
            'demo_url' => null,
            'images' => $images,
            'image' => $image,
            'share_image' => $this->versionedImage($image, $item->updated_at),
            'reviews' => $reviews,
            'updated_at' => $item->updated_at,
            'related' => $this->related($card['id'], $card['service_id']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jasaDetail(int $id): array
    {
        $project = Project::layananPublic()
            ->with(['service', 'publishedReviews.media', 'portfolioMedia'])
            ->withAvg('publishedReviews', 'rating')
            ->withCount([
                'layananOrders as sold_count' => fn ($q) => $q
                    ->where('is_layanan_pending', false)
                    ->where('status', '!=', 'cancelled'),
            ])
            ->findOrFail($id);

        $card = $this->jasaCard($project);
        $body = trim(strip_tags((string) ($project->description ?: $project->portfolio_excerpt ?: '')));
        if ($body === '') {
            $body = $project->portfolioExcerptText() ?: 'Jasa pada etalase Layanan Kami.';
        }

        $images = [];
        $cover = $project->portfolioCoverUrl();
        if ($cover) {
            $images[] = $cover;
        }
        foreach ($project->portfolioGalleryItems() as $galleryItem) {
            if (($galleryItem['type'] ?? '') === 'image' && ! empty($galleryItem['url'])) {
                $images[] = $galleryItem['url'];
            }
        }
        foreach ($project->publishedReviews as $review) {
            foreach ($review->media ?? [] as $media) {
                if (method_exists($media, 'isImage') && $media->isImage()) {
                    $images[] = $media->url();
                }
            }
        }
        $images = array_values(array_unique(array_filter($images)));
        $image = $images[0] ?? null;

        return $card + [
            'body' => $body,
            'stock_label' => 'Paket jasa',
            'challenge' => $project->portfolio_challenge,
            'solution' => $project->portfolio_solution,
            'outcome' => $project->portfolio_outcome,
            'demo_url' => $project->resultUrl(),
            'images' => $images,
            'image' => $image,
            'share_image' => $this->versionedImage($image, $project->updated_at),
            'reviews' => $project->publishedReviews,
            'updated_at' => $project->updated_at,
            'related' => $this->related($card['id'], $card['service_id']),
        ];
    }

    /**
     * @param  array{rating?:?float,sold?:?int}  $stats
     * @return array<string, mixed>
     */
    public function productCard(SaleTransaction $item, array $stats = []): array
    {
        return [
            'id' => 'alloc-'.$item->id,
            'source_type' => 'produk',
            'source_id' => $item->id,
            'url' => route('services.produk', $item->id),
            'service_id' => $item->service_id,
            'service_title' => $item->service?->title ?? 'Umum',
            'service_icon' => $item->service?->icon,
            'name' => $item->description,
            'description' => $item->notes ?: ('Stok siap jual · qty '.$item->quantity),
            'price' => (float) $item->unit_price,
            'unit' => 'pcs',
            'max_qty' => (int) $item->quantity,
            'rating' => $stats['rating'] ?? null,
            'sold' => $stats['sold'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jasaCard(Project $project): array
    {
        return [
            'id' => 'project-'.$project->id,
            'source_type' => 'jasa',
            'source_id' => $project->id,
            'url' => route('services.jasa', $project->id),
            'service_id' => $project->service_id,
            'service_title' => $project->service?->title ?? 'Umum',
            'service_icon' => $project->service?->icon,
            'name' => $project->title,
            'description' => Str::limit(
                trim(strip_tags((string) ($project->portfolio_excerpt ?: $project->description))) ?: $project->code,
                120
            ),
            'price' => (float) $project->total,
            'unit' => 'paket',
            'max_qty' => 1,
            'rating' => $project->published_reviews_avg_rating !== null
                ? round((float) $project->published_reviews_avg_rating, 1)
                : null,
            'sold' => (int) ($project->sold_count ?? 0) ?: null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function seoPayload(array $detail): array
    {
        $appName = \App\Models\Setting::appName();
        $price = 'Rp '.number_format((float) $detail['price'], 0, ',', '.');
        $description = SeoMeta::limitDescription(
            $detail['name'].' — '.$price.' / '.$detail['unit'].'. '.$detail['body']
        );

        $sourceImage = $detail['image'] ?? SeoMeta::fallbackImage();
        $imageMeta = SeoMeta::imageFileMeta($sourceImage);

        $payload = [
            'title' => $detail['name'].' - '.$appName,
            'description' => $description,
            'keywords' => collect([
                $detail['name'],
                $detail['service_title'],
                $detail['source_type'],
                $appName,
            ])->filter()->unique()->implode(', '),
            'url' => $detail['url'],
            'image' => $this->shareThumbnailUrl($detail) ?: ($detail['share_image'] ?: ($detail['image'] ?? null)),
            'type' => 'website',
            'published_time' => optional($detail['updated_at'] ?? null)?->toIso8601String(),
        ];

        if (! empty($imageMeta['width']) && ! empty($imageMeta['height'])) {
            $payload['image_width'] = $imageMeta['width'];
            $payload['image_height'] = $imageMeta['height'];
        }

        return $payload;
    }

    public function thumbnailResponse(array $detail)
    {
        $source = $detail['image'] ?? null;
        $local = SeoMeta::localPathFromUrl($source) ?: SeoMeta::localPathFromUrl(SeoMeta::fallbackImage());

        abort_unless($local && is_file($local), 404);

        $info = @getimagesize($local);
        $mime = $info['mime'] ?? (mime_content_type($local) ?: 'image/jpeg');

        return response()->file($local, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="thumbnail"',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonLd(array $detail): array
    {
        $availability = ($detail['source_type'] === 'produk' && (int) $detail['max_qty'] < 1)
            ? 'https://schema.org/OutOfStock'
            : 'https://schema.org/InStock';

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $detail['name'],
            'description' => SeoMeta::limitDescription($detail['body'], 300),
            'sku' => $detail['id'],
            'category' => $detail['service_title'],
            'url' => $detail['url'],
            'offers' => [
                '@type' => 'Offer',
                'url' => $detail['url'],
                'priceCurrency' => 'IDR',
                'price' => number_format((float) $detail['price'], 2, '.', ''),
                'availability' => $availability,
            ],
        ];

        $image = $detail['share_image'] ?: ($detail['image'] ?? SeoMeta::fallbackImage());
        if ($image) {
            $data['image'] = [$image];
        }

        if ($detail['rating'] !== null && $detail['reviews'] instanceof Collection && $detail['reviews']->count() > 0) {
            $data['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => (string) $detail['rating'],
                'reviewCount' => $detail['reviews']->count(),
            ];
        }

        return $data;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function related(string $excludeId, mixed $serviceId, int $limit = 4): Collection
    {
        return $this->catalog()
            ->filter(fn (array $item) => $item['id'] !== $excludeId)
            ->sortByDesc(fn (array $item) => (string) $item['service_id'] === (string) $serviceId ? 1 : 0)
            ->take($limit)
            ->values();
    }

    /**
     * Rating/sold untuk kartu produk etalase.
     *
     * @param  Collection<int, int|string>  $allocIds
     * @return array<int, array{rating:?float,sold:?int}>
     */
    public function allocationCatalogStats(Collection $allocIds): array
    {
        $ids = $allocIds->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $items = SaleItem::query()
            ->where(function ($q) use ($ids) {
                $q->whereIn('sale_transaction_id', $ids->all());
                foreach ($ids as $id) {
                    $q->orWhere('notes', 'like', '%layanan_alloc:'.$id.'%')
                        ->orWhere('notes', 'like', '%split_from_alloc:'.$id.'%');
                }
            })
            ->with(['sale.publishedReviews'])
            ->get();

        $stats = [];
        foreach ($ids as $id) {
            $stats[$id] = ['rating' => null, 'sold' => null, '_ratings' => [], '_sold' => 0];
        }

        foreach ($items as $item) {
            $sale = $item->sale;
            if (! $sale || $sale->is_layanan_pending) {
                continue;
            }

            $matchedIds = $this->matchedAllocIds($item, $ids);
            if ($matchedIds === []) {
                continue;
            }

            foreach ($matchedIds as $aid) {
                $stats[$aid]['_sold'] += (int) $item->quantity;
                foreach ($sale->publishedReviews as $review) {
                    $stats[$aid]['_ratings'][] = (float) $review->rating;
                }
            }
        }

        $out = [];
        foreach ($stats as $id => $row) {
            $rating = null;
            if (count($row['_ratings']) > 0) {
                $rating = round(array_sum($row['_ratings']) / count($row['_ratings']), 1);
            }
            $out[$id] = [
                'rating' => $rating,
                'sold' => $row['_sold'] > 0 ? $row['_sold'] : null,
            ];
        }

        return $out;
    }

    /**
     * @return Collection<int, \App\Models\SaleReview>
     */
    private function productReviews(int $allocId): Collection
    {
        $ids = collect([$allocId]);
        $items = SaleItem::query()
            ->where(function ($q) use ($allocId) {
                $q->where('sale_transaction_id', $allocId)
                    ->orWhere('notes', 'like', '%layanan_alloc:'.$allocId.'%')
                    ->orWhere('notes', 'like', '%split_from_alloc:'.$allocId.'%');
            })
            ->with(['sale.publishedReviews.media'])
            ->get();

        $reviews = collect();
        foreach ($items as $item) {
            $sale = $item->sale;
            if (! $sale || $sale->is_layanan_pending) {
                continue;
            }
            if ($this->matchedAllocIds($item, $ids) === []) {
                continue;
            }
            foreach ($sale->publishedReviews as $review) {
                $reviews->put($review->id, $review);
            }
        }

        return $reviews->sortByDesc(fn ($review) => optional($review->submitted_at)->timestamp ?? 0)->values();
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return list<int>
     */
    private function matchedAllocIds(SaleItem $item, Collection $ids): array
    {
        $matchedIds = [];
        if ($item->sale_transaction_id && $ids->contains((int) $item->sale_transaction_id)) {
            $matchedIds[] = (int) $item->sale_transaction_id;
        }
        if (preg_match_all('/(?:layanan_alloc|split_from_alloc):(\d+)/', (string) $item->notes, $m)) {
            foreach ($m[1] as $rawId) {
                $aid = (int) $rawId;
                if ($ids->contains($aid)) {
                    $matchedIds[] = $aid;
                }
            }
        }

        return array_values(array_unique($matchedIds));
    }

    private function versionedImage(?string $url, mixed $updatedAt): ?string
    {
        $absolute = SeoMeta::absoluteImage($url) ?? SeoMeta::fallbackImage();
        if (! $absolute) {
            return null;
        }

        $version = optional($updatedAt)->timestamp ?: time();
        $separator = str_contains($absolute, '?') ? '&' : '?';

        return $absolute.$separator.'v='.$version;
    }

    public function shareThumbnailUrl(array $detail): ?string
    {
        $version = optional($detail['updated_at'] ?? null)?->timestamp ?: time();
        $route = ($detail['source_type'] ?? '') === 'produk'
            ? route('services.produk.thumbnail', $detail['source_id'])
            : route('services.jasa.thumbnail', $detail['source_id']);

        return $route.'?v='.$version;
    }
}
