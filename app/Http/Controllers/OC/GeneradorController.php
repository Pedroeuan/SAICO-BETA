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
        $reglasFirmas = [];

        for ($i = 1; $i <= 5; $i++) {
            $reglasFirmas["Firmas_Reportes$i"] = 'nullable|array';
            $reglasFirmas["Firmas_Reportes$i.Realizo"] = 'nullable|string|max:255';

            for ($j = 1; $j < $i; $j++) {
                $reglasFirmas["Firmas_Reportes$i.Vobo$j"] = 'nullable|string|max:255';
            }

            for ($j = 1; $j <= $i; $j++) {
                $reglasFirmas["Firmas_Reportes$i.NOMBRE_ENCARGADO$j"] = 'nullable|string|max:255';
                $reglasFirmas["Firmas_Reportes$i.CARGO$j"] = 'nullable|string|max:255';
            }
        }

        $request->validate(array_merge([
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
            'detalles.*.Dias' => 'nullable|array',
            'detalles.*.Dias.*' => 'nullable|string|max:255',
            'detalles.*.DiasJornada' => 'nullable|array',
            'detalles.*.DiasJornada.*' => 'nullable|string|max:255',
            'detalles.*.DiasMetros' => 'nullable|array',
            'detalles.*.DiasMetros.*' => 'nullable|string|max:255',
            'detalles.*.NoJornadas' => 'nullable|numeric|min:0',
            'detalles.*.MetrosLineales' => 'nullable|numeric|min:0',
            'detalles.*.NoJornadasDivision' => 'nullable|numeric|min:0',
            'detalles.*.MetrosLinealesDivision' => 'nullable|numeric|min:0',
        ], $reglasFirmas), [
            'detalles.required' => 'Agrega al menos una partida a la estimación.',
            'detalles.min' => 'Agrega al menos una partida a la estimación.',
        ]);

        $OC = OC::findOrFail((int) $request->input('idOC'));
        $numFirmas = (int) $request->input('numFirmas');

        $tieneValor = function ($valor) use (&$tieneValor) {
            if (is_array($valor)) {
                foreach ($valor as $item) {
                    if ($tieneValor($item)) {
                        return true;
                    }
                }

                return false;
            }

            return trim((string) $valor) !== '';
        };

        $detalles = collect($request->input('detalles', []))
            ->filter(function ($detalle) use ($tieneValor) {
                return $tieneValor($detalle);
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

            if ($periodoInicio && $periodoFin && $periodoFin < $periodoInicio) {
                return back()
                    ->withErrors(["detalles.$indice.PeriodoFin" => 'La fecha final del periodo no puede ser menor a la inicial.'])
                    ->withInput();
            }
        }

        $datos = [];

        $construirDias = function ($diasSolicitados, $periodoInicio, $periodoFin) {
            $dias = [];

            if (!is_array($diasSolicitados)) {
                $diasSolicitados = [];
            }

            if ($periodoInicio && $periodoFin) {
                $inicioDias = \Carbon\Carbon::parse($periodoInicio);
                $finDias = \Carbon\Carbon::parse($periodoFin);

                for ($fechaDia = $inicioDias->copy(); $fechaDia->lte($finDias); $fechaDia->addDay()) {
                    $claveDia = $fechaDia->format('Y-m-d');
                    $valorDia = $diasSolicitados[$claveDia] ?? '';

                    $dias[] = [
                        'Fecha' => $claveDia,
                        'Valor' => is_scalar($valorDia) ? (string) $valorDia : '',
                    ];
                }
            }

            return $dias;
        };

        foreach ($detalles as $detalle) {
            $periodoInicio = $detalle['PeriodoInicio'] ?? null;
            $periodoFin = $detalle['PeriodoFin'] ?? null;

            $base = [
                'Partida' => $detalle['Partida'] ?? null,
                'Descripcion' => $detalle['Descripcion'] ?? null,
                'PeriodoInicio' => $periodoInicio,
                'PeriodoFin' => $periodoFin,
            ];

            $unidad = $detalle['Unidad'] ?? null;
            $tecnico = $detalle['Tecnico'] ?? null;
            $noJornadas = $detalle['NoJornadas'] ?? null;
            $metrosLineales = $detalle['MetrosLineales'] ?? null;
            $noJornadasDivision = $detalle['NoJornadasDivision'] ?? null;
            $metrosLinealesDivision = $detalle['MetrosLinealesDivision'] ?? null;

            if ($unidad === 'Ambas') {
                // Cada fila conserva sus propios días y sus propias cantidades.
                $diasJornada = $construirDias(
                    $detalle['DiasJornada'] ?? $detalle['Dias'] ?? [],
                    $periodoInicio,
                    $periodoFin
                );
                $diasMetros = $construirDias(
                    $detalle['DiasMetros'] ?? $detalle['Dias'] ?? [],
                    $periodoInicio,
                    $periodoFin
                );

                $datos[] = array_merge($base, [
                    'Unidad' => 'Jornada',
                    'Tecnico' => $tecnico,
                    'TotalDias' => count($diasJornada),
                    'Dias' => $diasJornada,
                    'NoJornadas' => $noJornadas,
                    'MetrosLineales' => $metrosLineales,
                ]);

                $datos[] = array_merge($base, [
                    'Unidad' => 'Metros lineales',
                    'Tecnico' => $tecnico,
                    'TotalDias' => count($diasMetros),
                    'Dias' => $diasMetros,
                    'NoJornadas' => $noJornadasDivision,
                    'MetrosLineales' => $metrosLinealesDivision,
                ]);
            } else {
                $dias = $construirDias($detalle['Dias'] ?? [], $periodoInicio, $periodoFin);

                $datos[] = array_merge($base, [
                    'Unidad' => $unidad,
                    'Tecnico' => $tecnico,
                    'TotalDias' => count($dias),
                    'Dias' => $dias,
                    'NoJornadas' => $unidad === 'Metros lineales' ? null : $noJornadas,
                    'MetrosLineales' => $unidad === 'Jornada' ? null : $metrosLineales,
                ]);
            }
        }

        // Se guarda el bloque de firmas seleccionado (Firmas_Reportes1..5).
        $firmasPorCantidad = [
            1 => $request->input('Firmas_Reportes1', []),
            2 => $request->input('Firmas_Reportes2', []),
            3 => $request->input('Firmas_Reportes3', []),
            4 => $request->input('Firmas_Reportes4', []),
            5 => $request->input('Firmas_Reportes5', []),
        ];

        $datosFirmas = $firmasPorCantidad[$numFirmas] ?? [];

        if (!is_array($datosFirmas)) {
            $datosFirmas = [];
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
