<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'price' => (float) $this->price,
            'current_stock' => $this->current_stock,
            'minimum_stock' => $this->minimum_stock,
            'active' => $this->active,
            'category' => new CategoryResource($this->whenLoaded('category')),
        ];
    }
}
