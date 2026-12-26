<?php

namespace App\Http\Controllers;

use App\Models\CustomerType;
use App\Models\Project;
use App\Models\SaleTransaction;
use App\Models\Service;
use App\Services\LayananCatalogService;
use App\Services\LayananCheckoutService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ServicesController extends Controller
{
    public function index(LayananCatalogService $catalogService)
    {
        $services = Service::active()->ordered()->get();
        $customerTypes = CustomerType::with('category')->orderBy('name')->get();
        $catalog = $catalogService->catalog();

        return view('public.services', compact('services', 'catalog', 'customerTypes'));
    }

    public function showProduk(SaleTransaction $saleTransaction, LayananCatalogService $catalogService)
    {
        $detail = $catalogService->productDetail($saleTransaction->id);

        return view('public.services-show', [
            'detail' => $detail,
            'seo' => $catalogService->seoPayload($detail),
            'jsonLd' => $catalogService->jsonLd($detail),
        ]);
    }

    public function showJasa(Project $project, LayananCatalogService $catalogService)
    {
        $detail = $catalogService->jasaDetail($project->id);

        return view('public.services-show', [
            'detail' => $detail,
            'seo' => $catalogService->seoPayload($detail),
            'jsonLd' => $catalogService->jsonLd($detail),
        ]);
    }

    public function thumbnailProduk(SaleTransaction $saleTransaction, LayananCatalogService $catalogService)
    {
        return $catalogService->thumbnailResponse(
            $catalogService->productDetail($saleTransaction->id)
        );
    }

    public function thumbnailJasa(Project $project, LayananCatalogService $catalogService)
    {
        return $catalogService->thumbnailResponse(
            $catalogService->jasaDetail($project->id)
        );
    }

    public function ogProduk(SaleTransaction $saleTransaction, string $ext, LayananCatalogService $catalogService)
    {
        return $catalogService->thumbnailResponse(
            $catalogService->productDetail($saleTransaction->id)
        );
    }

    public function ogJasa(Project $project, string $ext, LayananCatalogService $catalogService)
    {
        return $catalogService->thumbnailResponse(
            $catalogService->jasaDetail($project->id)
        );
    }

    public function checkout(Request $request, LayananCheckoutService $checkout)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:32',
            'address' => 'required|string|max:2000',
            'customer_type_id' => 'required|exists:customer_types,id',
            'company_name' => 'nullable|string|max:255',
            'payment_method' => 'nullable|in:transfer,cod',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|string',
            'items.*.qty' => 'required|integer|min:1',
        ]);

        try {
            $result = $checkout->checkout([
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'customer_type_id' => (int) $validated['customer_type_id'],
                'company_name' => $validated['company_name'] ?? null,
                'payment_method' => $validated['payment_method'] ?? 'transfer',
            ], $validated['items']);
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesanan tersimpan. Membuka WhatsApp…',
            'whatsapp_url' => $result['whatsapp_url'],
            'sale_invoice' => $result['sale']?->invoice_number,
            'project_codes' => collect($result['projects'])->pluck('code')->values(),
        ]);
    }
}
