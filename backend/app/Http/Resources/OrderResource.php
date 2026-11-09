<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'kode_pesanan' => $this->kode_pesanan,
            'aes_key' => $this->aes_key ?? 'Qwertyui87651234',
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'alamat' => $this->alamat,
            'catatan' => $this->catatan,
            'tanggal_ambil' => $this->tanggal_ambil?->format('Y-m-d'),
            'total_price' => (float) $this->total_price,
            'status' => $this->status,
            'payment_status' => $this->payment_status ?? 'unpaid',
            'paid_amount' => (float) ($this->paid_amount ?? 0),
            'sisa_pembayaran' => max(0, (float) $this->total_price - (float) ($this->paid_amount ?? 0)),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'items_count' => $this->whenCounted('items'),
            'encryption_info' => $this->encryption_info,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
