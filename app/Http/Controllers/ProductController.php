<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->when($request->boolean('low_stock'), fn ($query) => $query->whereColumn('quantity', '<=', 'reorder_level'))
            ->orderBy('name')
            ->paginate(25);

        return ProductResource::collection($products)->additional([
            'summary' => ['low_stock_count' => Product::whereColumn('quantity', '<=', 'reorder_level')->count()],
        ]);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        return (new ProductResource(Product::create($request->validated())))->response()->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());

        return new ProductResource($product->fresh());
    }

    public function adjustStock(AdjustStockRequest $request, Product $product): ProductResource|JsonResponse
    {
        $updated = DB::transaction(function () use ($request, $product): Product|false {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $nextQuantity = $locked->quantity + $request->integer('change');

            if ($nextQuantity < 0) {
                return false;
            }

            $locked->update(['quantity' => $nextQuantity]);
            StockMovement::create([
                'product_id' => $locked->id,
                'change' => $request->integer('change'),
                'reason' => $request->string('reason')->toString(),
                'resulting_quantity' => $nextQuantity,
            ]);

            return $locked->fresh();
        });

        if ($updated === false) {
            return response()->json(['message' => 'Stock cannot be reduced below zero.'], 409);
        }

        return new ProductResource($updated);
    }
}
