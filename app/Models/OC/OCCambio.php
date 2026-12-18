<?php

namespace App\Models\OC;

use App\Models\detallesOC\detallesOC;
use Illuminate\Database\Eloquent\Model;

class OCCambio extends Model
{
    protected $table = 'oc_cambios';
    protected $primaryKey = 'idOC_Cambios';
    public $timestamps = false;

    protected $fillable = [
        'idOC',
        'idDetalles_OC',
        'tabla',
        'ambito',
        'fila',
        'campo',
        'valor_anterior',
        'valor_nuevo',
        'modificado_por',
        'modificado_at',
        'visto_por_ventas',
    ];

    protected $casts = [
        'fila' => 'integer',
        'visto_por_ventas' => 'boolean',
        'modificado_at' => 'datetime',
    ];

    public function oc()
    {
        return $this->belongsTo(OC::class, 'idOC', 'idOC');
    }

    public function detalle()
    {
        return $this->belongsTo(detallesOC::class, 'idDetalles_OC', 'idDetalles_OC');
    }
}
