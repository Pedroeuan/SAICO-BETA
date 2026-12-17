<?php

namespace App\Http\Controllers\OC;

use App\Models\detallesOC\detallesOC;
use App\Models\Firmantes_OC\Firmantes_OC;
use App\Models\Catalogo_OC\Catalogo_OC;
use App\Models\OC\OC;
use App\Models\OC\OCCambio;
use App\Models\OC\OCComentario;
use App\Models\Clientes\clientes;
use App\Models\Notificacion\Notificacion;
use App\Models\User;
use App\Notifications\OCComentarioNotification;
use App\Models\Reporte\reporte;
use Barryvdh\DomPDF\Facade\Pdf;
use setasign\Fpdi\Fpdi;
use Illuminate\Support\Str;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;

class GeneradorController extends Controller
{
    //

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // OC en revisión y ya revisadas (Revisión: V1, Revisado V1, V2, ...).
        $OC = OC::with('comentarios')->where('Estatus', 'like', 'Revis%')->get();

        //return view('OC.Revision.index_AD', compact('OC'));
        return view('OC.GeneradorEstimacion.index', compact('OC'));
    }
}
