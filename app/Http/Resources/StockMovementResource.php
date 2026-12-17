<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'quantity' => $this->quantity,
            'reason' => $this->reason,
            'occurred_at' => $this->occurred_at?->toDateTimeString(),
            'product' => new ProductResource($this->whenLoaded('product')),
        ];
    }
}
