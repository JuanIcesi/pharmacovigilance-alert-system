<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'purchase_date' => $this->purchase_date
                ->toDateString(),

            'customer' => new CustomerResource(
                $this->customer
            ),

            'items' => $this->items->map(function ($item) {
                return [
                    'id' => $item->id,

                    'quantity' => $item->quantity,

                    'medication' => [
                        'id' => $item->medication->id,
                        'name' => $item->medication->name,
                        'lot_number' => $item->medication->lot_number,
                    ],
                ];
            }),
        ];
    }
}