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
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // OC en revisión y ya revisadas (Revisión: V1, Revisado V1, V2, ...).
        $OC = OC::with('comentarios')->where('Estatus', 'like', 'Revis%')->get();

        return view('OC.GeneradorEstimacion.index', compact('OC'));
    }

    /**
     * Muestra el formulario de estimación para la cotización seleccionada.
     */
    public function create(Request $request)
    {
        $request->validate([
            'idOC' => 'required|integer|exists:OC,idOC',
        ], [
            'idOC.required' => 'Selecciona una cotización para continuar.',
            'idOC.exists' => 'La cotización seleccionada ya no existe.',
        ]);

        $OC = OC::findOrFail((int) $request->input('idOC'));

        return view('OC.GeneradorEstimacion.create', compact('OC'));
    }

    /**
     * Guarda la estimación, sus partidas y las firmas seleccionadas.
     */
    public function store(Request $request)
    {
        $request->validate([
            'idOC' => 'required|integer|exists:OC,idOC',
            'Obra' => 'nullable|string',
            'Generadorpor' => 'nullable|string|max:255',
            'Estimacion' => 'nullable|string|max:255',
            'numFirmas' => 'required|integer|min:1|max:5',
            'detalles' => 'required|array|min:1',
            'detalles.*.Partida' => 'nullable|string|max:255',
            'detalles.*.Descripcion' => 'nullable|string',
            'detalles.*.PeriodoInicio' => 'nullable|date',
            'detalles.*.PeriodoFin' => 'nullable|date',
            'detalles.*.Unidad' => 'nullable|in:Jornada,Metros lineales,Ambas',
            'detalles.*.Tecnico' => 'nullable|string|max:255',
            'detalles.*.RangoDiasInicio' => 'nullable|date',
            'detalles.*.RangoDiasFin' => 'nullable|date',
            'detalles.*.NoJornadas' => 'nullable|numeric|min:0',
            'detalles.*.MetrosLineales' => 'nullable|numeric|min:0',
            'firmas' => 'required|array',
            'firmas.*.Etiqueta' => 'nullable|string|max:100',
            'firmas.*.Nombre' => 'nullable|string|max:255',
            'firmas.*.Cargo' => 'nullable|string|max:255',
        ], [
            'detalles.required' => 'Agrega al menos una partida a la estimación.',
            'detalles.min' => 'Agrega al menos una partida a la estimación.',
        ]);

        $OC = OC::findOrFail((int) $request->input('idOC'));
        $numFirmas = (int) $request->input('numFirmas');

        $detalles = collect($request->input('detalles', []))
            ->filter(function ($detalle) {
                return collect($detalle)->contains(function ($valor) {
                    return trim((string) $valor) !== '';
                });
            })
            ->values();

        if ($detalles->isEmpty()) {
            return back()
                ->withErrors(['detalles' => 'Agrega al menos una partida con información.'])
                ->withInput();
        }

        foreach ($detalles as $indice => $detalle) {
            $periodoInicio = $detalle['PeriodoInicio'] ?? null;
            $periodoFin = $detalle['PeriodoFin'] ?? null;
            $rangoInicio = $detalle['RangoDiasInicio'] ?? null;
            $rangoFin = $detalle['RangoDiasFin'] ?? null;

            if ($periodoInicio && $periodoFin && $periodoFin < $periodoInicio) {
                return back()
                    ->withErrors(["detalles.$indice.PeriodoFin" => 'La fecha final del periodo no puede ser menor a la inicial.'])
                    ->withInput();
            }

            if ($rangoInicio && $rangoFin && $rangoFin < $rangoInicio) {
                return back()
                    ->withErrors(["detalles.$indice.RangoDiasFin" => 'La fecha final del rango por días no puede ser menor a la inicial.'])
                    ->withInput();
            }
        }

        $datos = $detalles->map(function ($detalle) {
            return [
                'Partida' => $detalle['Partida'] ?? null,
                'Descripcion' => $detalle['Descripcion'] ?? null,
                'PeriodoInicio' => $detalle['PeriodoInicio'] ?? null,
                'PeriodoFin' => $detalle['PeriodoFin'] ?? null,
                'Unidad' => $detalle['Unidad'] ?? null,
                'Tecnico' => $detalle['Tecnico'] ?? null,
                'RangoDiasInicio' => $detalle['RangoDiasInicio'] ?? null,
                'RangoDiasFin' => $detalle['RangoDiasFin'] ?? null,
                'NoJornadas' => $detalle['NoJornadas'] ?? null,
                'MetrosLineales' => $detalle['MetrosLineales'] ?? null,
            ];
        })->values()->all();

        // Se guarda con la misma estructura que Firmantes_OC.Nombre_Cargo.
        $etiquetasPorOrden = [
            1 => 'Realizo',
            2 => 'Vobo1',
            3 => 'Vobo2',
            4 => 'Vobo3',
            5 => 'Vobo4',
        ];

        $datosFirmas = [];

        for ($i = 1; $i <= $numFirmas; $i++) {
            $firma = $request->input("firmas.$i", []);
            $datosFirmas[$etiquetasPorOrden[$i]] = $firma['Etiqueta'] ?? '';
            $datosFirmas['NOMBRE_ENCARGADO' . $i] = $firma['Nombre'] ?? '';
            $datosFirmas['CARGO' . $i] = $firma['Cargo'] ?? '';
        }

        $datosFirmas['numFirmas'] = $numFirmas;

        DB::beginTransaction();

        try {
            $ahora = now();

            $idEstimacion = DB::table('estimaciones')->insertGetId([
                'idOC' => $OC->idOC,
                'Contrato' => $OC->Contrato,
                'Obra' => $request->input('Obra'),
                'Generadorpor' => $request->input('Generadorpor'),
                'Estimacion' => $request->input('Estimacion'),
                'Datos' => json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            DB::table('Firmantes_estimaciones')->insert([
                'idEstimacion' => $idEstimacion,
                'Nombre_Cargo' => json_encode($datosFirmas, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al guardar la estimación de la OC ' . $OC->idOC . ': ' . $e->getMessage());

            return back()
                ->withErrors(['general' => 'No se pudo guardar la estimación. Intenta nuevamente.'])
                ->withInput();
        }

        return redirect()
            ->route('OC.GeneradorindexOC')
            ->with('success', 'La estimación se guardó correctamente.');
    }
}
