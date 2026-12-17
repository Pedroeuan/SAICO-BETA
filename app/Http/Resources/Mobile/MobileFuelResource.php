<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MobileFuelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vehiculo_id' => $this->vehiculo_id,
            'fecha_carga' => $this->fecha_carga?->format('Y-m-d'),
            'kilometraje' => $this->kilometraje,
            'litros' => $this->litros,
            'costo_total' => $this->costo_total,
            'precio_por_litro' => $this->precio_por_litro,
            'tipo_combustible' => $this->tipo_combustible,
            'proveedor' => $this->proveedor,
            'tanque_lleno' => $this->tanque_lleno,
            'observaciones' => $this->observaciones,
            'ticket_url' => $this->ticket_url ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->ticket_url) : null,
        ];
    }
}
