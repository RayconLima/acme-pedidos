<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $priceCents = (int) $this->price_cents;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'price' => intdiv($priceCents, 100) . '.' . str_pad((string) ($priceCents % 100), 2, '0', STR_PAD_LEFT),
            'stock' => (float) ($this->stock ?? 0),
        ];
    }
}
