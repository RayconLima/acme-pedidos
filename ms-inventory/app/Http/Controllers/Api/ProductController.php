<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function index(): JsonResponse
    {
        $products = Product::query()
            ->withSum('stockItems as stock', 'quantity_available')
            ->orderBy('name')
            ->get();

        return ProductResource::collection($products)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name'),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'stock' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ]);

        [$whole, $fraction] = array_pad(explode('.', (string) $validated['price'], 2), 2, '0');
        $priceCents = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
        $productId = (string) Str::uuid();

        $product = DB::transaction(function () use ($validated, $priceCents, $productId): Product {
            Product::create([
                'id' => $productId,
                'name' => $validated['name'],
                'sku' => 'PRD-' . strtoupper(str_replace('-', '', $productId)),
                'price_cents' => $priceCents,
            ]);

            DB::table('stock_items')->insert([
                'id_product' => $productId,
                'quantity_available' => $validated['stock'],
                'quantity_reserved' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return Product::query()
                ->withSum('stockItems as stock', 'quantity_available')
                ->findOrFail($productId);
        });

        return ProductResource::make($product)->response()->setStatusCode(201);
    }
}
