<?php

namespace App\Http\Controllers\Reporte;

use App\Http\Controllers\Controller;

use App\Models\OC\OC;
use App\Models\Prueba\prueba;
use App\Models\Formato\formato;
use App\Models\Reporte\reporte;
use App\Models\Clientes\clientes;
use App\Models\detallesOC\detallesOC;
use App\Models\Manifiesto\manifiesto;
use App\Models\Reporte\Firma_Reporte;
use App\Models\Reporte\Fotos_Reporte;
use App\Models\Solicitudes\Solicitudes;
use App\Models\Lineal_Ideal\Lineal_Ideal;
use App\Models\Norma_Codigo\norma_codigo;
use App\Models\Normas_IM\Normas_IM;
use App\Models\OrdenServicio\Firmantes_OS;
use App\Models\PruebaAplica\Prueba_Aplica;
use App\Models\Procedimientos\Procedimiento;
use App\Models\OrdenServicio\Orden_Servicio;
use App\Models\EquiposyConsumibles\devolucion;
use App\Models\Solicitudes\detalles_solicitud;
use App\Models\EquiposyConsumibles\general_eyc;
use App\Models\Reporte\Grupo_Juntas_Detalles_Re;
use App\Models\OrdenServicio\Orden_Servicio_Prueba;
use App\Models\OrdenServicio\Grupo_Juntas_Detalles_OS;
use App\Models\Admin\Usuario;
use App\Services\ServicioRegistrosFotos;
use App\Services\ServicioPatronGranoReporte;
use App\Services\ServicioSerieReportes;
use App\Services\PaginacionReportesPnd;
use App\Services\ServicioJuntasReporteIM;


use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/*PDF */
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Barryvdh\DomPDF\Facade\Pdf;


class ReporteController extends Controller
{
    /** Carga el catálogo visual solo para los formatos IM que realmente lo consumen. */
    private function catalogoPatronesGranoIM(?string $nombreFormato): \Illuminate\Support\Collection
    {
        if (!in_array($nombreFormato, ['FOR-PIMP-03_B/01', 'FOR-PIMP-04/02', 'FOR-PIMP-04/03', 'FOR-PIMP-06_B/01'], true)) {
            return collect();
        }

        return app(ServicioPatronGranoReporte::class)->catalogoParaVista();
    }

    /**
     * Reutiliza materiales y escalas guardados en reportes 02_B_04.
     * Cada reporte conserva su texto historico y los valores nuevos alimentan ambos catalogos.
     */
    private function catalogosDureza0204(?string $nombreFormato, ?int $idFormato): array
    {
        if ($nombreFormato !== 'FOR-PIMP-02_B/04' || !$idFormato) {
            return ['materiales' => collect(), 'escalas' => collect()];
        }

        $idsPruebaAplica = Prueba_Aplica::where('idFormato', $idFormato)->pluck('idPrueba_Aplica');
        $materiales = collect(['Base Metal']);
        $escalas = collect(['HB', 'HV', 'HL', 'HRC', 'HRB']);

        reporte::whereIn('idPrueba_Aplica', $idsPruebaAplica)
            ->whereNotNull('Datos_Equipo')
            ->pluck('Datos_Equipo')
            ->each(function ($datosEquipo) use ($materiales, $escalas) {
                $datos = json_decode($datosEquipo, true) ?: [];

                foreach (['ETIQUETA_MATERIAL_A', 'ETIQUETA_MATERIAL_A1'] as $campo) {
                    $nombre = trim((string) ($datos[$campo] ?? ''));
                    if ($nombre !== '') {
                        $materiales->push($nombre);
                    }
                }

                $escala = trim((string) ($datos['ESCALA_DUREZA'] ?? ''));
                if ($escala !== '') {
                    $escalas->push($escala);
                }
            });

        $normalizarCatalogo = static fn ($valores) => $valores
            ->unique(fn ($valor) => mb_strtolower($valor, 'UTF-8'))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return [
            'materiales' => $normalizarCatalogo($materiales),
            'escalas' => $normalizarCatalogo($escalas),
        ];
    }

    /**
     * Reutiliza la preparación metalográfica capturada en 03_B/01, 04_02 y 04_03.
     * No impone opciones iniciales: el catálogo se forma con los valores realmente guardados.
     */
    private function catalogosMetalografiaIM(?string $nombreFormato): array
    {
        $formatosCompatibles = ['FOR-PIMP-03_B/01', 'FOR-PIMP-04/02', 'FOR-PIMP-04/03'];
        $catalogos = [
            'lijas' => collect(),
            'abrasivos' => collect(),
            'reactivos' => collect(),
            'fases' => collect(),
        ];

        if (!in_array($nombreFormato, $formatosCompatibles, true)) {
            return $catalogos;
        }

        $idsFormato = formato::whereIn('Nombre', $formatosCompatibles)->pluck('idFormato');
        $idsPruebaAplica = Prueba_Aplica::whereIn('idFormato', $idsFormato)->pluck('idPrueba_Aplica');

        reporte::whereIn('idPrueba_Aplica', $idsPruebaAplica)
            ->whereNotNull('Datos_Equipo')
            ->pluck('Datos_Equipo')
            ->each(function ($datosEquipo) use (&$catalogos) {
                $datos = json_decode($datosEquipo, true) ?: [];

                foreach (is_array($datos['LIJAS_DESBASTE'] ?? null) ? $datos['LIJAS_DESBASTE'] : [] as $lija) {
                    $catalogos['lijas']->push(trim((string) $lija));
                }

                foreach ([
                    'MATERIAL_ABRASIVO' => 'abrasivos',
                    'REACTIVO' => 'reactivos',
                    'FASES_PRESENTES' => 'fases',
                ] as $campo => $catalogo) {
                    $catalogos[$catalogo]->push(trim((string) ($datos[$campo] ?? '')));
                }
            });

        foreach ($catalogos as $nombre => $valores) {
            $catalogos[$nombre] = $valores
                ->filter()
                ->unique(fn ($valor) => mb_strtolower($valor, 'UTF-8'))
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        return $catalogos;
    }


    public function FOR_01_PRO_INS_02()
    {
        return view('Reportes.INS.Create.FOR-01-PRO-INS-02');
    }
    public function FOR_PINS_04_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-04_01');
    }
    public function FOR_PINS_05_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-05_01');
    }
    public function FOR_PINS_05_02()
    {
        return view('Reportes.PINS.Create.FOR-PINS-05_02');
    }
    public function FOR_PINS_06_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-06_01');
    }
    public function FOR_PINS_07_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-07_01');
    }
    public function FOR_PINS_08_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-08_01');
    }
    public function FOR_PINS_09_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-09_01');
    }
    public function FOR_PINS_10_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-10_01');
    }
    public function FOR_PINS_11_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-11_01');
    }
    public function FOR_PINS_11_02()
    {
        return view('Reportes.PINS.Create.FOR-PINS-11_02');
    }
    public function FOR_PINS_12_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-12_01');
    }
    public function FOR_PINS_13_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-13_01');
    }
    public function FOR_PINS_14_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-14_01');
    }
    
    public function FOR_PINS_15_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-15_01');
    }
    public function FOR_PINS_16_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-16_01');
    }
    public function FOR_PINS_17_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-17_01');
    }
    public function FOR_PINS_17_01_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-17-01_01');
    }
    public function FOR_PINS_18_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-18_01');
    }
    public function FOR_PINS_19_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-19_01');
    }
    public function FOR_PINS_20_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-20_01');
    }
    public function FOR_PINS_21_01 ()
    {
        return view('Reportes.PINS.Create.FOR-PINS-21_01');
    }
    public function FOR_PINS_22_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-22_01');
    }
    public function FOR_PINS_23_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-23_01');
    }
    public function FOR_PINS_24_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-24_01');
    }
    public function FOR_PINS_25_01()
    {
        return view('Reportes.PINS.Create.FOR-PINS-25_01');
    }

    /*public function FOR_PIMP_07_B_01()
    {
        return view('Reportes.IM.Create.FOR-PIMP-07_B_01');
    }*/
    
    public function obtenerSiguienteContratoInterno()
    {
        $ultimoNumero = 0;

            /*
            |--------------------------------------------------------------------------
            | 1. Buscar contratos en REPORTE
            |    El contrato está dentro de Detalles_Generales -> Contrato
            |--------------------------------------------------------------------------
            */

            $registrosReporte = reporte::get();

            foreach ($registrosReporte as $r) {

                $json = json_decode($r->Detalles_Generales, true);

                if (!empty($json['Contrato'])) {

                    $contrato = trim($json['Contrato']);

                    if (str_starts_with($contrato, 'AICO-INT-')) {

                        $n = intval(str_replace('AICO-INT-', '', $contrato));

                        if ($n > $ultimoNumero) {
                            $ultimoNumero = $n;
                        }
                    }
                }
            }


            /*
            |--------------------------------------------------------------------------
            | 2. Buscar contratos en ORDEN_SERVICIO
            |--------------------------------------------------------------------------
            */

            $contratosOrdenServicio = orden_servicio::pluck('Contrato');

            foreach ($contratosOrdenServicio as $contrato) {

                if (!empty($contrato)) {

                    $contrato = trim($contrato);

                    if (str_starts_with($contrato, 'AICO-INT-')) {

                        $n = intval(str_replace('AICO-INT-', '', $contrato));

                        if ($n > $ultimoNumero) {
                            $ultimoNumero = $n;
                        }
                    }
                }
            }


            /*
            |--------------------------------------------------------------------------
            | 3. Buscar contratos en OC
            |--------------------------------------------------------------------------
            */

            $contratosOC = OC::pluck('Contrato');

            foreach ($contratosOC as $contrato) {

                if (!empty($contrato)) {

                    $contrato = trim($contrato);

                    if (str_starts_with($contrato, 'AICO-INT-')) {

                        $n = intval(str_replace('AICO-INT-', '', $contrato));

                        if ($n > $ultimoNumero) {
                            $ultimoNumero = $n;
                        }
                    }
                }
            }


            /*
            |--------------------------------------------------------------------------
            | 4. Generar siguiente contrato
            |--------------------------------------------------------------------------
            */

            $nuevoNumero = $ultimoNumero + 1;

            $siguiente = 'AICO-INT-' .
                str_pad($nuevoNumero, 4, '0', STR_PAD_LEFT);


            return response()->json([
                'siguiente' => $siguiente
            ]);
    }

    /*Para evitar el reenvio de formulario*/
    public function indexContratoProyecto()
    {
        return redirect()->route('indexINS1');
    }

    public function indexINS1(Request $request)
    {
        $Reportes = reporte::all();
        $reportesDetalles_Generales = [];
        foreach ($Reportes as $reporte) {
            $detalles = json_decode($reporte->Detalles_Generales, true) ?? [];
            $reportesDetalles_Generales[] = [
                'Contrato' => $detalles['Contrato'] ?? '',
                'Proyecto' => $detalles['Proyecto'] ?? $detalles['Identificacion'] ?? '',
                'Cliente' => $detalles['Cliente'] ?? '',
                'Fecha' => $detalles['Fecha'] ?? '',
                'No_Reporte' => $detalles['No_Reporte'] ?? '',
                'idReportes' => $reporte->idReportes
            ];
        }
        // Filtrar elementos únicos por 'Contrato' y 'Proyecto'
        $reportesDetalles_Generales = collect($reportesDetalles_Generales)->unique(function ($item) {
            //return $item['Contrato'] . $item['Proyecto'];
            return $item['Contrato']; //Solo contrato si se agrega poryecto, genera repeticoones, por no pones el proyecto de la misma manera (Usuarios Â¬Â¬).
        })->values()->all();

        return view('Reportes.INS.Index.indexINS1', compact('reportesDetalles_Generales'));
    }

    public function indexReporteProyectoContrato(Request $request)
    {
            // Obtener el valor seleccionado
            $contratoSeleccionado = $request->input('selectedContrato_Proyecto');

            // Obtener todos los reportes que coincidan con el contrato seleccionado
            // MariaDB puede tratar de forma distinta los caracteres Unicode y sus
            // escapes JSON (por ejemplo, "–" y "\u2013") al usar JSON_CONTAINS.
            // Decodificamos el contrato y comparamos exactamente sus bytes, sin
            // modificar el valor guardado ni confundir guiones o mayúsculas.
            // JSON_TYPE conserva la búsqueda solo para contratos de tipo texto.
            $reportesEncontrados = reporte::whereRaw(
                "JSON_TYPE(JSON_EXTRACT(Detalles_Generales, '$.Contrato')) = 'STRING' AND BINARY JSON_UNQUOTE(JSON_EXTRACT(Detalles_Generales, '$.Contrato')) = BINARY ?",
                [$contratoSeleccionado]
            )->get();

            // Decodificar el campo Detalles_Generales para cada reporte encontrado
            foreach ($reportesEncontrados as $reporte) {
                $detalles = json_decode($reporte->Detalles_Generales, true);
                $reporte->detalles = $detalles; // Añadir los detalles decodificados al objeto reporte
            }
            $Proyecto = $reportesEncontrados[0]->detalles['Proyecto'] ?? $reportesEncontrados[0]->detalles['Identificacion'] ?? '';

        return redirect()->route('indexINS2', ['contratoSeleccionado' => $contratoSeleccionado, 'Proyecto' => $Proyecto, 'reportesEncontrados' => $reportesEncontrados]);
    }


    public function ObtenerNormas($id)
    {
        $normas = norma_codigo::where('idPrueba', $id)->whereHas('formato', function ($query) {
            $query->where('Nombre', request('categoria') === '17025' ? 'like' : 'not like', 'F-SGLE-708-%');
        })->get(); // Ajusta según tu estructura de base de datos
        return response()->json($normas); // Devuelve las normas como JSON
    }

    public function ObtenerFormatos($id)
    {
        //$formatos = formato::where('idPrueba', $id)->get();
        $formatos = formato::where('idNorma_codigo', $id)
            ->where('Nombre', request('categoria') === '17025' ? 'like' : 'not like', 'F-SGLE-708-%')->get();
        return response()->json($formatos);
    }

    public function indexMenuServicios()
    {
        return view('Pruebas.Pruebas');
    }

    public function Servicios_Pruebas(Request $request)
    {
        // Obtener el valor de 'service' del cuerpo de la solicitud
        $service = $request->input('service');

        return redirect()->route('Seleccion.Servicios.Pruebas', ['service' => $service, 'categoria' => $request->input('categoria') === 'im' ? 'im' : 'general']);
    }   

    public function Seleccion_Servicios_Pruebas(Request $request)
    {
        $service = $request->query('service');
        $categoria = in_array($request->query('categoria'), ['im', '17025'], true) ? $request->query('categoria') : 'general';
        $ultrasonido17025 = $categoria === '17025' && $request->query('servicio17025') === 'ULTRASONIDO';
        if ($categoria === '17025' && !$request->filled('formato17025') && !$ultrasonido17025) {
            return redirect()->route('Menu.Servicios', ['categoria' => '17025']);
        }
        $formatoSeleccionado17025 = null;
        if ($ultrasonido17025) {
            $service = 'ULTRASONIDO';
        } elseif ($categoria === '17025') {
            $formatoSeleccionado17025 = formato::where('Nombre', $request->query('formato17025'))
                ->whereIn('Nombre', ['F-SGLE-708-02-PT', 'F-SGLE-708-04-PAUT', 'F-SGLE-708-06-MT', 'F-SGLE-708-08-UT-HR', 'F-SGLE-708-10-UT-HA'])
                ->firstOrFail();
            $service = prueba::where('idPrueba', $formatoSeleccionado17025->idPrueba)->value('Nombre');
        }
        $Pruebas = prueba::with('norma_codigo.formato')->whereHas('norma_codigo.formato', function ($query) use ($categoria) {
            $query->where('Nombre', $categoria === '17025' ? 'like' : 'not like', 'F-SGLE-708-%');
        })->get();

        return view('Reportes.Servicios', compact('service', 'Pruebas', 'categoria', 'formatoSeleccionado17025'));
    }

    public function Edicion_Reportes($id)
    {
        /*Obtener datos del Reporte */
        $Reporte = reporte::where('idReportes',$id)->first();
        /*Obtener datos Firmas del Reporte */
        $Firmas_Reportes = Firma_Reporte::where('idReportes',$id)->first();
        /*Obtener datos Fotos y Comentarios del Reporte */
        $Fotos_Reporte = Fotos_Reporte::where('idReportes',$id)->first();
        /*Obtener datos Juntas del Reporte */
        $Grupo_Juntas_Detalles_Re = Grupo_Juntas_Detalles_Re::where('idReportes',$id)->first();
        // Decodificar el JSON de Detalles_Generales
        $Detalles_Generales = json_decode($Reporte->Detalles_Generales, true);
        // Decodificar el JSON de Datos_Equipo
        $Datos_Equipo = json_decode($Reporte->Datos_Equipo, true);
        // Decodificar el JSON de Datos_Equipo
        $Firmas = $Firmas_Reportes ? json_decode($Firmas_Reportes->Firmas, true) : [];
        $Firmas = is_array($Firmas) ? $Firmas : [];
        // Decodificar el JSON de Datos_Equipo
        $Fotos_Comentarios = $Fotos_Reporte
            ? json_decode($Fotos_Reporte->Fotos_Reportes, true)
            : [];
        $Fotos_Comentarios = ServicioRegistrosFotos::deduplicar(
            is_array($Fotos_Comentarios) ? $Fotos_Comentarios : []
        );
        // Decodificar el JSON de Grupo_Juntas_Detalles_Re
        $Grupo_Juntas_Re = $Grupo_Juntas_Detalles_Re
            ? json_decode($Grupo_Juntas_Detalles_Re->Juntas_Grupo_Re, true)
            : [];
        
        $imagenes = [];
        if ($Fotos_Reporte && $Fotos_Reporte->Fotos_Reportes) {
            $imagenes = json_decode($Fotos_Reporte->Fotos_Reportes, true);
        }


        // Obtener el numero de firmas
        $numFirmas = $Firmas['numFirmas'] ?? 1;
        // Obtener el idSolicitud
        $idSolicitud = $Detalles_Generales['idSolicitud'];
        $Solicitud = Solicitudes::findOrFail($idSolicitud);
        $DetallesSolicitud = detalles_solicitud::where('idSolicitud', $idSolicitud)->get();

        // ==========================
        // Obtener todos los folios relacionados a la solicitud
        // ==========================
        // El folio vive en la tabla Manifiestos (no en Solicitudes)
        $manifiesto = manifiesto::where('idSolicitud', $idSolicitud)->first();
        $folioBase = $manifiesto ? $manifiesto->Folio : null;

        $foliosSimilares = collect();
        $idsSolicitudRelacionados = [];
        $foliosManifiestos = collect();
        $detallesSolicitudAgrupados = collect();
        $idsGeneralEyC = [];

        if ($folioBase) {
            // Extraer el patrón del folio (ej: "P-001", "AB-001", "PROP-001")
            preg_match('/^(.+?\d+)([A-Z]?)\/(\d{2})$/', $folioBase, $matches);

            if (count($matches) > 0) {
                $folioPattern = $matches[1]; // Ej: "P-001", "AB-001", "PROP-001"
                $anioPattern = substr($folioBase, -2); // Año como "24"

                // Usar expresión regular para buscar folios similares
                $foliosSimilares = manifiesto::where('Folio', 'REGEXP', '^' . $folioPattern . '[A-Z]?\/' . $anioPattern . '$')->get();

                // Obtener todos los idSolicitud de los folios similares
                $idsSolicitudRelacionados = $foliosSimilares->pluck('idSolicitud')->toArray();

                // Obtener los Folios asociados a cada idSolicitud desde la tabla manifiesto
                $foliosManifiestos = manifiesto::whereIn('idSolicitud', $idsSolicitudRelacionados)
                    ->get(['idSolicitud', 'Folio'])
                    ->keyBy('idSolicitud'); // Indexar por idSolicitud para fácil acceso

                // Buscar esos idSolicitud en la tabla detalles_solicitud y contar idGeneral_EyC
                $detallesSolicitudAgrupados = detalles_solicitud::whereIn('idSolicitud', $idsSolicitudRelacionados)
                    ->select('idSolicitud', 'idGeneral_EyC', DB::raw('SUM(Cantidad) as cantidad'))
                    ->groupBy('idGeneral_EyC', 'idSolicitud')
                    ->get();

                // Obtener los idGeneral_EyC de los resultados obtenidos
                $idsGeneralEyC = $detallesSolicitudAgrupados->pluck('idGeneral_EyC')->toArray();
            }
        }

        // Buscar el idGeneral_EyC de cada detalle
        $idGeneral_EyCs = [];
        foreach ($DetallesSolicitud as $detalle) {
            $idGeneral_EyCs[] = $detalle->idGeneral_EyC;
        }

        // ==========================
        // Combinar los ids de la solicitud actual con los de los folios relacionados
        // Esto permite que Equipos, Herramientas, etc. incluyan todos los folios similares
        // Ej: "MICO-040A/26" también incluye los ids de "MICO-040/26"
        // ==========================
        $todosLosIdGeneral_EyCs = array_values(array_unique(array_merge($idGeneral_EyCs, $idsGeneralEyC)));

        //Equipos
        $idsGeneral_EyCs_Equipos = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','EQUIPOS')->get();
        //Herramientas
        $idsGeneral_EyCs_Herramientas = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','HERRAMIENTAS')->get();
        //Accesorios
        $idsGeneral_EyCs_Accesorios = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','ACCESORIOS')->get();
        //Block y Probeta
        $idsGeneral_EyCs_BlockyProbeta = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','BLOCK Y PROBETA')->get();
        //Consumibles
        $idsGeneral_EyCs_Consumibles = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','CONSUMIBLES')->get();

        /*Obtener id de Prueba_Aplica */
        $idPrueba_Aplica = $Reporte->idPrueba_Aplica;
        /*Obtener datos de Prueba_Aplica */
        $Prueba_Aplica = Prueba_Aplica::where('idPrueba_Aplica',$idPrueba_Aplica)->first();
        /*Obtener id de Prueba */
        $Obtener_idPrueba = $Prueba_Aplica->idPrueba;
        /*Obtener datos del id del Prueba */
        $Buscar_idFormato = prueba::where('idPrueba',$Obtener_idPrueba)->first();
        /*Obtener Nombre de Prueba */
        $Prueba = $Buscar_idFormato->Nombre;
        /*Obtener id de Formato */
        $Obtener_idFormato = $Prueba_Aplica->idFormato;
        /*Obtener datos del id del Formato */
        $Buscar_idFormato = formato::where('idFormato',$Obtener_idFormato)->first();
        /*Obtener el Nombre del Formato */
        $Nombre_Formato = $Buscar_idFormato->Nombre;
        $idProcedimiento = $Buscar_idFormato->idProcedimiento;
        if ($Nombre_Formato === 'FOR-PIMP-06_B/01') {
            // Respetar el procedimiento guardado en el reporte (incluye cambios
            // hechos desde la actualización masiva). El catálogo solo se usa
            // como respaldo cuando el reporte no trae el dato.
            $procedimiento = Procedimiento::find($idProcedimiento);
            if (trim((string) ($Detalles_Generales['idProcedimiento'] ?? '')) === '') {
                $Detalles_Generales['idProcedimiento'] = $procedimiento?->idProcedimiento;
            }
            if (trim((string) ($Detalles_Generales['Procedimiento'] ?? '')) === '') {
                $Detalles_Generales['Procedimiento'] = $procedimiento?->Nombre ?? '';
            }
        }
        if ($Nombre_Formato === 'FOR-PINS-16-01') {
            $procedimiento16 = Procedimiento::find($idProcedimiento);
            $Detalles_Generales['idProcedimiento'] = $procedimiento16?->idProcedimiento;
            $Detalles_Generales['Procedimiento'] = $procedimiento16?->Nombre ?? '';
        }
        //$Procedimiento = Procedimiento::where('idProcedimiento', $idProcedimiento)->first();
        /* Llamar a la función formatoNombrePersonalizado */
        $formatoNombrePersonalizado = $this->formatoNombrePersonalizado($Nombre_Formato);
        $Clientes = clientes::where('Cliente', '!=', 'POR DEFINIR')->get();
        // Obtén todos los usuario que tengan el rol Técnico
        $Tecnicos = Usuario::where('rol', 'Técnicos')->where('Estatus', 'Alta')->get();

        $NormasIM = Normas_IM::orderBy('Nombre_Espe')->orderBy('Variable')->get()->map(function ($norma) use ($Nombre_Formato) {
            return [
                'idnormas_im' => $norma->idnormas_im,
                'Nombre_Espe' => $norma->Nombre_Espe,
                'Variable' => $norma->Variable,
                'Tabla' => json_decode($norma->Tabla, true) ?: [],
                'Observaciones' => $norma->Observaciones,
                'Configuraciones' => $Nombre_Formato === 'FOR-PIMP-04/02' ? \App\Services\SeleccionComposicionIM::opciones($norma) : [],
            ];
        })->values();

        // Catálogo independiente: el reporte recibe solo datos seguros para construir el select y su vista previa.
        $PatronesGranoIM = $this->catalogoPatronesGranoIM($Nombre_Formato);
        $CatalogosDureza0204 = $this->catalogosDureza0204($Nombre_Formato, (int) $Obtener_idFormato);
        $MaterialesDureza0204 = $CatalogosDureza0204['materiales'];
        $EscalasDureza0204 = $CatalogosDureza0204['escalas'];
        $CatalogosMetalografiaIM = $this->catalogosMetalografiaIM($Nombre_Formato);
        // Solo 06_B_01 consume este control; los demas formatos reciben null.
        $SerieReporte = PaginacionReportesPnd::admite($Nombre_Formato) || in_array($Nombre_Formato, [ServicioSerieReportes::FORMATO_06_B_01, ServicioSerieReportes::FORMATO_04_02, ServicioSerieReportes::FORMATO_04_03, ServicioSerieReportes::FORMATO_03_B_01, ServicioSerieReportes::FORMATO_05_B_01, ServicioSerieReportes::FORMATO_02_B_03, ServicioSerieReportes::FORMATO_02_B_04], true)
            ? app(ServicioSerieReportes::class)->obtener((int) $id)
            : null;
        
        // 02_B/04 guarda la tabla de juntas y los resultados de dureza en el mismo grupo. Las
        // vistas y el formulario siguen leyéndolos de Datos_Equipo, asi que se reinyectan.
        if ($Nombre_Formato === ServicioSerieReportes::FORMATO_02_B_04) {
            $juntasDureza = app(ServicioJuntasReporteIM::class)->normalizarDureza(
                $Grupo_Juntas_Detalles_Re?->Juntas_Grupo_Re,
                is_array($Datos_Equipo) ? $Datos_Equipo : []
            );

            foreach (ServicioJuntasReporteIM::CLAVES_DUREZA as $clave) {
                if ($juntasDureza[$clave] !== null) {
                    $Datos_Equipo[$clave] = $juntasDureza[$clave];
                }
            }

            $Grupo_Juntas_Re = $juntasDureza['bloques'];
        }

        // Norma_IM, Patron_Grano y bloques viven en Juntas_Grupo_Re (o en Detalles_Generales si el
        // reporte es anterior). Se reinyectan para que las vistas no cambien. Los formatos 04_02 y
        // 04_03 suman ademas el analisis de Fiji y el conteo lineal, propios de esos modulos.
        // El 05_B/01 también guarda su selección química y evidencia XRF en el grupo.
        // Restaurarla aquí permite que Editar reciba los mismos datos que utiliza su PDF.
        if (in_array($Nombre_Formato, ServicioSerieReportes::FORMATOS_TECNICA_EN_JUNTAS, true)) {
            $juntasIM = app(ServicioJuntasReporteIM::class)->normalizar(
                $Grupo_Juntas_Detalles_Re?->Juntas_Grupo_Re,
                is_array($Detalles_Generales) ? $Detalles_Generales : []
            );

            $clavesTecnicas = ['Norma_IM', 'Patron_Grano'];
            if ($Nombre_Formato !== ServicioSerieReportes::FORMATO_06_B_01) {
                $clavesTecnicas[] = 'ANALISIS_IMAGEN';
                $clavesTecnicas[] = 'CONTEO_GRANOS';
            }

            foreach ($clavesTecnicas as $clave) {
                $destino = $clave === 'Patron_Grano' ? 'PATRON_GRANO' : $clave;

                if ($juntasIM[$clave] !== null) {
                    $Detalles_Generales[$destino] = $juntasIM[$clave];
                } else {
                    unset($Detalles_Generales[$destino]);
                }
            }

            // Misma forma que antes: lista de bloques.
            $Grupo_Juntas_Re = $juntasIM['bloques'];
        }

        return view("Reportes.Principal.editMaster", compact('id','idSolicitud','Nombre_Formato','Prueba','formatoNombrePersonalizado','idPrueba_Aplica','idsGeneral_EyCs_Equipos','idsGeneral_EyCs_Herramientas','idsGeneral_EyCs_Accesorios','idsGeneral_EyCs_BlockyProbeta','idsGeneral_EyCs_Consumibles', 'idPrueba_Aplica', 'Detalles_Generales', 'Datos_Equipo','Firmas','Fotos_Comentarios','imagenes','numFirmas','Grupo_Juntas_Re','Clientes','Tecnicos','idProcedimiento','NormasIM','PatronesGranoIM','MaterialesDureza0204','EscalasDureza0204','CatalogosMetalografiaIM','SerieReporte','folioBase','foliosSimilares','idsSolicitudRelacionados','foliosManifiestos','detallesSolicitudAgrupados','idsGeneralEyC'));

    }

    public function formatoNombrePersonalizado ($Nombre_Formato)
    {
        $nombresPersonalizados = [
            'F-SGLE-708-02-PT' => 'LÍQUIDOS PENETRANTES',
            'F-SGLE-708-04-PAUT' => 'ENSAYO DE ULTRASONIDO CON ARREGLO DE FASES',
            'F-SGLE-708-06-MT' => 'PARTÍCULAS MAGNÉTICAS',
            'F-SGLE-708-08-UT-HR' => 'ENSAYO DE ULTRASONIDO CON HAZ RECTO',
            'F-SGLE-708-10-UT-HA' => 'ENSAYO DE ULTRASONIDO CON HAZ ANGULAR',
            "FOR-PINS-03-02" => "INFORME DE INSPECCIÓN CON PARTÍCULAS MAGNÉTICAS",
            "FOR-PINS-04-01" => "INFORME DE INSPECCIÓN CON LÍQUIDOS PENETRANTES",
            "FOR-PINS-05-01" => "INFORME DE INSPECCIÓN DE SOLDADURAS CON ULTRASONIDO DE ACUERDO CON AWS D1.1 PARA COMPONENTES NO TUBULARES",
            "FOR-PINS-05-02" => "INFORME DE INSPECCIÓN DE SOLDADURAS CON ULTRASONIDO DE ACUERDO CON AWS D1.1 PARA COMPONENTES TUBULARES",
            "FOR-PINS-06-01" => "INFORME DE INSPECCIÓN CON ULTRASONIDO DE ACUERDO CON API RP 2X",
            "FOR-PINS-07-01" => "INFORME DE MEDICIÓN DE ESPESORES DE PARED EN LA TUBERÍA Y ELEMENTOS ESTRUCTURALES",
            "FOR-PINS-08-01" => "INFORME DE INSPECCIÓN CON ULTRASONIDO POR ARREGLO DE FASES Y TOFD",
            "FOR-PINS-09-01" => "INFORME DE INSPECCIÓN ULTRASÓNICA CON HAZ ANGULAR",
            "FOR-PINS-10-01" => "INFORME DE INSPECCIÓN DE SOLDADURAS CON ULTRASONIDO, DE ACUERDO CON API 1104",
            "FOR-PINS-11-01" => "INFORME DE INSPECCIÓN ULTRASÓNICA CON HAZ RECTO PARA METAL BASE",
            "FOR-PINS-11-02" => "INFORME DE INSPECCIÓN ULTRASÓNICA CON HAZ RECTO EN BOCA DE TUBERIA",
            "FOR-PINS-12-01" => "REGISTRO DE EXAMINACIÓN AGUDEZA VISUAL Y DIFERENCIACIÓN DEL CONTRASTE DE COLOR",
            "FOR-PINS-13-01" => "INFORME DE INSPECCIÓN CON CORRIENTES EDDY",
            "FOR-PINS-14-01" => "INFORME DE INSPECCIÓN CON ULTRASONIDO POR ARREGLO DE FASES CON EL CODIGO AWS D1.1",
            "FOR-PINS-15-01" => "INFORME DE INSPECCIÓN CON ULTRASONIDO POR ARREGLO DE FASES Y TOFD",
            "FOR-PINS-16-01" => "INFORME DE INSPECCIÓN VISUAL A ELEMENTOS DE TUBERÍAS DE PROCESO",
            "FOR-PINS-17-01" => "INSPECCIÓN CON TERMOGRAFÍA INFRARROJA",
            "FOR-PINS-17-01_01" => "INSPECCIÓN CON TERMOGRAFÍA INFRARROJA A TABLEROS",
            "FOR-PINS-18-01" => "INFORME DE DETECCIÓN DE DISCONTINUIDADES CON CORRIENTES DE EDDY",
            "FOR-PINS-19-01" => "INFORME DE INSPECCIÓN CON ACFM",
            "FOR-PINS-20-01" => "INFORME DE ANÁLISIS MEDIANTE CORRIENTE EDDY PULSADA (PECT).",
            "FOR-PINS-21-01" => "INFORME DE INSPECCIÓN CON ULTRASONIDO POR ARREGLO DE FASES CON EL CODIGO API 1104",
            "FOR-PINS-22-01" => "INFORME DE  INSPECCIÓN DE TUBERIA POR CORREINTES EDDY.", //NUEVO FORMATO
            "FOR-PINS-23-01" => "INFORME DE INSPECCIÓN CON EL MÉTODO DE ONDAS GUIADAS",
            "FOR-PINS-24-01" => "INFORME DE INSPECCIÓN CON ULTRASONIDO POR ARREGLO DE FASES y TOFD", //MISMO FORMATO QUE EL 15-01 
            "FOR-PINS-25-01" => "INSPECCIÓN VISUAL EN RSP",
            "FOR-03-PRO-INS-15" => "LISTADO DE COMPONENTES", //Mantiene su mismo formato pero con un nombre personalizado
            "FOR-PIMP-07_B/01" => "TRATAMIENTO TÉRMICO DE PWHT (INFORME DE RELEVADO DE ESFUERZOS)",
            "FOR-PIMP-02_B/03"=> "INFORME DE ENSAYO DE DUREZAS EN METALES BASE HARDNESS TEST REPORT ON BASE METALS",
            "FOR-PIMP-02_B/04"=> "INFORME DE ENSAYO DE DUREZAS EN SOLDADURAS TEST REPORT ON WELDING HARDNESS",
            "FOR-PIMP-03_B/01"=> "INFORME DE ANÁLISIS METALÓGRFICO METALLOGRAPHIC ANALYSIS REPORT",
            "FOR-PIMP-04/02"=> "INFORME DE CARACTERIZACIÓN DE MATERIALES MEDIANTE LA TÉCNICA DE ESPECTROMETRÍA DE EMISIÓN ÓPTICA (OES)",
            "FOR-PIMP-04/03"=> "INFORME DE CARACTERIZACIÓN DE MATERIALES MEDIANTE LA TÉCNICA DE FLUORESCENCIA DE RX (XRF)",
            "FOR-PIMP-05/01"=> "INFORME DE ANÁLISIS QUÍMICO MEDIANTE LA TÉCNICA DE ESPECTROMETRÍA DE EMISIÓN ÓPTICA (OES)",
            "FOR-PIMP-05_B/01"=> "INFORME DE ANÁLISIS QUÍMICO MEDIANTE LA TÉCNICA DE ESPECTROMETRÍA DE EMISIÓN ÓPTICA (OES)/CHEMICAL ANALYSIS REPORT USING THE OPTICAL EMISSION SPECTROMETRY TECHNIQUE (OES)",
            "FOR-PIMP-06_B/01"=> "INFORME DE ANÁLISIS QUÍMICO MEDIANTE LA TÉCNICA DE FLUORESCENCIA DE RAYOS X (XRF)/CHEMICALS ANALYSIS REPORT USING THE X-RAY FLUORESCENSE TECHNIQUE (XRF)",
        ];
    
        return $nombresPersonalizados[$Nombre_Formato] ?? $Nombre_Formato;
    }

    /**
     * Display a listing of the resource.
     */
    public function indexManifiesto(Request $request)
    {
        return redirect()->route('ReportesindexManifiesto', [
            'Prueba' => $request->input('Prueba'),
            'NormaCodigo' => $request->input('NormaCodigo'),
            'Formato' => $request->input('Formato'),
            'formatoNombrePersonalizado' => $request->input('formatoNombrePersonalizado'),
        ]);
        
    }

    public function ReportesindexManifiesto(Request $request)
    {
        $idPrueba = $request->input('Prueba');
        $idNorma_Codigo = $request->input('NormaCodigo');
        $idFormato = $request->input('Formato');
        $formatoNombrePersonalizado = $request->input('formatoNombrePersonalizado');

        //$Solicitudes = Solicitudes::with(['detalles_solicitud.manifiesto.devolucion'])->get();
        $Solicitudes = Solicitudes::with(['detalles_solicitud.manifiesto.devolucion'])
        ->whereIn('Estatus', [
            'MANIFIESTO',
            'PRE-CONCLUIDO',
            'CONCLUIDO'
        ])
        ->get();

        // Crear un array para almacenar el último folio encontrado para cada grupo
        $ultimoFolioPorGrupo = [];

        // Procesar cada solicitud
        foreach ($Solicitudes as $solicitud) 
        {
            $manifiesto = manifiesto::where('idSolicitud', $solicitud->idSolicitud)->first();
            $devolucion = devolucion::where('idSolicitud', $solicitud->idSolicitud)->first();  

            if ($manifiesto) 
            {
                
                $solicitud->folio = $manifiesto->Folio;
                $solicitud->pdf = $manifiesto->ScanPDF; // Guardar la ruta del PDF
                
                if($devolucion)
                {
                    //$devolucion->pdf = $devolucion->ScanPDF;
                    $solicitud->devolucion_pdf = $devolucion->ScanPDF;
                }else {
                $solicitud->devolucion_pdf = null;
                }
                
                // Verificar si la expresión regular coincide
                if (preg_match('/^([A-Z]+-\d+)/', $solicitud->folio, $matches)) {
                    $folioBase = $matches[1];
                } else {
                    // Si no coincide, asignar un valor predeterminado o manejar el caso
                    $folioBase = '';
                }
        
                // Extraer la letra al final del folio si existe (después del número antes de la "/")
                if (preg_match('/([A-Z]?)\/\d{2}$/', $solicitud->folio, $matches)) {
                    $folioLetra = $matches[1] ?? ''; // Si no hay letra, asigna una cadena vacía
                } else {
                    $folioLetra = '';
                }
        
                // Verificar si este folio es el último en su grupo (mayor en orden lexicográfico)
                if (!isset($ultimoFolioPorGrupo[$folioBase]) || strcmp($folioLetra, $ultimoFolioPorGrupo[$folioBase]) > 0) {
                    $ultimoFolioPorGrupo[$folioBase] = $folioLetra;
                }
            } 
            else 
            {
                $solicitud->folio = "No Asignado";
                $solicitud->pdf = null; // No hay PDF disponible
                $solicitud->devolucion_pdf = null;
            }
        }
        
        return view("Reportes.indexManifiesto", compact('Solicitudes','idPrueba','idNorma_Codigo','idFormato','formatoNombrePersonalizado'));
    }

    public function CreateReporte(Request $request)
    {
        return redirect()->route('ReportesPrincipalMaster', [
            'idPrueba' => $request->input('idPrueba'),
            'idNorma_Codigo' => $request->input('idNorma_Codigo'),
            'idFormato' => $request->input('idFormato'),
            'selectedSolicitud' => $request->input('selectedSolicitud'),
            'formatoNombrePersonalizado' => $request->input('formatoNombrePersonalizado'),
        ]);
    }

    public function ReportesPrincipalMaster(Request $request)
    {
        // Obtener los valores de los campos ocultos de indexManifiesto
        $idPrueba = $request->input('idPrueba');
        $idNorma_Codigo = $request->input('idNorma_Codigo');
        $idFormato = $request->input('idFormato');
        $idSolicitud = $request->input('selectedSolicitud');
        $formatoNombrePersonalizado = $request->input('formatoNombrePersonalizado');

        $Solicitud = Solicitudes::findOrFail($idSolicitud);
        $DetallesSolicitud = detalles_solicitud::where('idSolicitud', $idSolicitud)->get();

        // ==========================
        // Obtener todos los folios relacionados a la solicitud
        // ==========================
        // El folio vive en la tabla Manifiestos (no en Solicitudes)
        $manifiesto = manifiesto::where('idSolicitud', $idSolicitud)->first();
        $folioBase = $manifiesto ? $manifiesto->Folio : null;

        $foliosSimilares = collect();
        $idsSolicitudRelacionados = [];
        $foliosManifiestos = collect();
        $detallesSolicitudAgrupados = collect();
        $idsGeneralEyC = [];

        if ($folioBase) {
            // Extraer el patrón del folio (ej: "P-001", "AB-001", "PROP-001")
            preg_match('/^(.+?\d+)([A-Z]?)\/(\d{2})$/', $folioBase, $matches);

            if (count($matches) > 0) {
                $folioPattern = $matches[1]; // Ej: "P-001", "AB-001", "PROP-001"
                $anioPattern = substr($folioBase, -2); // Año como "24"

                // Usar expresión regular para buscar folios similares
                $foliosSimilares = manifiesto::where('Folio', 'REGEXP', '^' . $folioPattern . '[A-Z]?\/' . $anioPattern . '$')->get();

                // Obtener todos los idSolicitud de los folios similares
                $idsSolicitudRelacionados = $foliosSimilares->pluck('idSolicitud')->toArray();

                // Obtener los Folios asociados a cada idSolicitud desde la tabla manifiesto
                $foliosManifiestos = manifiesto::whereIn('idSolicitud', $idsSolicitudRelacionados)
                    ->get(['idSolicitud', 'Folio'])
                    ->keyBy('idSolicitud'); // Indexar por idSolicitud para fácil acceso

                // Buscar esos idSolicitud en la tabla detalles_solicitud y contar idGeneral_EyC
                $detallesSolicitudAgrupados = detalles_solicitud::whereIn('idSolicitud', $idsSolicitudRelacionados)
                    ->select('idSolicitud', 'idGeneral_EyC', DB::raw('SUM(Cantidad) as cantidad'))
                    ->groupBy('idGeneral_EyC', 'idSolicitud')
                    ->get();

                // Obtener los idGeneral_EyC de los resultados obtenidos
                $idsGeneralEyC = $detallesSolicitudAgrupados->pluck('idGeneral_EyC')->toArray();
            }
        }

        // Buscar el idGeneral_EyC de cada detalle
        $idGeneral_EyCs = [];
        foreach ($DetallesSolicitud as $detalle) {
            $idGeneral_EyCs[] = $detalle->idGeneral_EyC;
        }

        // ==========================
        // Combinar los ids de la solicitud actual con los de los folios relacionados
        // Esto permite que Equipos, Herramientas, etc. incluyan todos los folios similares
        // Ej: "MICO-040A/26" también incluye los ids de "MICO-040/26"
        // ==========================
        $todosLosIdGeneral_EyCs = array_values(array_unique(array_merge($idGeneral_EyCs, $idsGeneralEyC)));

        //Equipos
        $idsGeneral_EyCs_Equipos = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','EQUIPOS')->get();
        //Herramientas
        $idsGeneral_EyCs_Herramientas = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','HERRAMIENTAS')->get();
        //Accesorios
        $idsGeneral_EyCs_Accesorios = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','ACCESORIOS')->get();
        //Block y Probeta
        $idsGeneral_EyCs_BlockyProbeta = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','BLOCK Y PROBETA')->get();
        //Consumibles
        $idsGeneral_EyCs_Consumibles = general_eyc::with('almacen')->whereIn('idGeneral_EyC', $todosLosIdGeneral_EyCs)->where('Tipo','CONSUMIBLES')->get();

        // Verificar si el registro ya existe
        $existeRegistro = Prueba_Aplica::where('idPrueba', $idPrueba)
        ->where('idNorma_Codigo', $idNorma_Codigo)
        ->where('idFormato', $idFormato)
        ->exists();

        $ObteneridRegistroExistente = Prueba_Aplica::where('idPrueba', $idPrueba)
        ->where('idNorma_Codigo', $idNorma_Codigo)
        ->where('idFormato', $idFormato)->first();

        if (!$existeRegistro) 
        {
        $Prueba_Aplica = new Prueba_Aplica;
        $Prueba_Aplica->idPrueba = $idPrueba;
        $Prueba_Aplica->idNorma_Codigo = $idNorma_Codigo;
        $Prueba_Aplica->idFormato = $idFormato;
        $Prueba_Aplica->save();

        // Obtener el idPrueba_Aplica del registro recién creado
        $idPrueba_Aplica = $Prueba_Aplica->idPrueba_Aplica;
        }
        else
        {
        $idPrueba_Aplica = $ObteneridRegistroExistente->idPrueba_Aplica;
        }
    
        $Prueba = prueba::where('idPrueba', $idPrueba)->first();
        $formato = formato::where('idFormato', $idFormato)->first();
        $Nombre_Formato = $formato ? $formato->Nombre : null; // Obtener el nombre del formato como string
        $idProcedimiento = $formato->idProcedimiento;
        $Procedimiento = Procedimiento::where('idProcedimiento', $idProcedimiento)->first();

        // Obtén todos los clientes excepto el cliente "POR DEFINIR"
        $Clientes = clientes::where('Cliente', '!=', 'POR DEFINIR')->get();

        // Obtén todos los usuario que tengan el rol Técnico
        $Tecnicos = Usuario::where('rol', 'Técnicos')->where('Estatus', 'Alta')->get();
        
        $NormasIM = Normas_IM::orderBy('Nombre_Espe')->orderBy('Variable')->get()->map(function ($norma) use ($Nombre_Formato) {
            return [
                'idnormas_im' => $norma->idnormas_im,
                'Nombre_Espe' => $norma->Nombre_Espe,
                'Variable' => $norma->Variable,
                'Tabla' => json_decode($norma->Tabla, true) ?: [],
                'Observaciones' => $norma->Observaciones,
                'Configuraciones' => $Nombre_Formato === 'FOR-PIMP-04/02' ? \App\Services\SeleccionComposicionIM::opciones($norma) : [],
            ];
        })->values();

        // Las rutas públicas se usan solo en la vista previa; el servidor vuelve a resolver el ID al guardar.
        $PatronesGranoIM = $this->catalogoPatronesGranoIM($Nombre_Formato);
        $CatalogosDureza0204 = $this->catalogosDureza0204($Nombre_Formato, (int) $idFormato);
        $MaterialesDureza0204 = $CatalogosDureza0204['materiales'];
        $EscalasDureza0204 = $CatalogosDureza0204['escalas'];
        $CatalogosMetalografiaIM = $this->catalogosMetalografiaIM($Nombre_Formato);

        // Create inicia una serie nueva; Edit recibe el registro real correspondiente.
        $SerieReporte = null;
        return view("Reportes.Principal.Master", compact('Nombre_Formato','idPrueba_Aplica','Prueba','formatoNombrePersonalizado','idSolicitud','Solicitud','DetallesSolicitud','idsGeneral_EyCs_Equipos','idsGeneral_EyCs_Herramientas','idsGeneral_EyCs_Accesorios','idsGeneral_EyCs_BlockyProbeta','idsGeneral_EyCs_Consumibles','Clientes','Tecnicos','Procedimiento','NormasIM','PatronesGranoIM','MaterialesDureza0204','EscalasDureza0204','CatalogosMetalografiaIM','SerieReporte','folioBase','foliosSimilares','idsSolicitudRelacionados','foliosManifiestos','detallesSolicitudAgrupados','idsGeneralEyC'));
    }

    /**
     * Obtiene el nombre del formato para cada reporte de la colección.
     */
    private function obtenerFormatosPorReporte($reportes): array
    {
        if ($reportes->isEmpty()) {
            return [];
        }

        $pruebasAplican = Prueba_Aplica::whereIn(
            'idPrueba_Aplica',
            $reportes->pluck('idPrueba_Aplica')->filter()->unique()
        )->get(['idPrueba_Aplica', 'idFormato']);

        $nombresFormato = formato::whereIn(
            'idFormato',
            $pruebasAplican->pluck('idFormato')->filter()->unique()
        )->pluck('Nombre', 'idFormato');

        $formatoPorPruebaAplica = $pruebasAplican->mapWithKeys(function ($pruebaAplica) use ($nombresFormato) {
            return [
                $pruebaAplica->idPrueba_Aplica => $nombresFormato[$pruebaAplica->idFormato] ?? '',
            ];
        });

        return $reportes->mapWithKeys(function ($reporte) use ($formatoPorPruebaAplica) {
            return [
                $reporte->idReportes => $formatoPorPruebaAplica[$reporte->idPrueba_Aplica] ?? '',
            ];
        })->all();
    }

    /**
     * Campos comunes que se pueden actualizar de forma masiva.
     * Cada campo puede existir con distintas llaves segun el formato del reporte.
     */
    private function camposDatosGenerales(): array
    {
        return [
            'Fecha' => [
                'label' => 'Fecha',
                'type' => 'date',
                'keys' => ['Fecha'],
            ],
            'No_Reporte' => [
                'label' => 'No. Reporte',
                'type' => 'text',
                'keys' => ['No_Reporte'],
            ],
            'Cliente' => [
                'label' => 'Cliente',
                'type' => 'text',
                'keys' => ['Cliente'],
            ],
            'Contrato' => [
                'label' => 'Contrato',
                'type' => 'text',
                'keys' => ['Contrato'],
                'help' => 'En algunos formatos el PDF usa "Contrato para PDF"; actualízalo también si corresponde.',
            ],
            'Contrato_Reporte' => [
                'label' => 'Contrato para PDF',
                'type' => 'text',
                'keys' => ['Contrato_Reporte'],
            ],
            'Proyecto' => [
                'label' => 'Proyecto',
                'type' => 'textarea',
                'keys' => ['Proyecto', 'Identificacion'],
            ],
            'Orden_Trabajo' => [
                'label' => 'Orden de Trabajo',
                'type' => 'textarea',
                'keys' => ['Orden_Trabajo'],
            ],
            'OT_AICO' => [
                'label' => 'Orden de Trabajo AICO',
                'type' => 'text',
                'keys' => ['OT_AICO'],
            ],
            'Folio' => [
                'label' => 'Folio',
                'type' => 'text',
                'keys' => ['Folio'],
            ],
            'Partida' => [
                'label' => 'Partida',
                'type' => 'text',
                'keys' => ['Partida'],
            ],
            'Lugar' => [
                'label' => 'Lugar / Instalación',
                'type' => 'text',
                'keys' => ['Lugar', 'Instalacion'],
            ],
            'Isometrico' => [
                'label' => 'No. Isométrico / Plano',
                'type' => 'text',
                'keys' => ['Isometrico_Plano', 'No_Isometrico'],
                'help' => 'Se aplica a Isométrico/Plano o No. Isométrico según el formato.',
            ],
            'No_Isometrico_Plano' => [
                'label' => 'No. de isométrico y/o plano',
                'type' => 'text',
                'keys' => ['No_Isometrico_Plano'],
                'help' => 'Campo adicional de algunos formatos IM.',
            ],
            'Pieza' => [
                'label' => 'Pieza',
                'type' => 'text',
                'keys' => ['Nom_Pieza', 'Nombre_Pieza', 'Pieza', 'Nom_pz'],
            ],
            'No_Junta' => [
                'label' => 'No. Junta',
                'type' => 'text',
                'keys' => ['No_Junta'],
            ],
            'Material' => [
                'label' => 'Material',
                'type' => 'text',
                'keys' => ['Material'],
            ],
            'Procedimiento' => [
                'label' => 'Procedimiento',
                'type' => 'text',
                'keys' => ['Procedimiento'],
            ],
            'Criterio_Evaluacion' => [
                'label' => 'Criterio de Evaluación',
                'type' => 'textarea',
                'keys' => ['Criterio_Evaluacion', 'Criterio_aceptacion'],
            ],
            'Trazabilidad' => [
                'label' => 'Trazabilidad',
                'type' => 'text',
                'keys' => ['Trazabilidad'],
            ],
        ];
    }

    public function indexINS2(Request $request)
    {
        $contratoSeleccionado = $request->input('contratoSeleccionado');
        $Proyecto = $request->input('Proyecto');

        // Repetir la misma comparación del paso de selección: esta vista vuelve
        // a consultar los reportes y debe encontrar también contratos con Unicode.
        $reportesEncontrados = reporte::whereRaw(
            "JSON_TYPE(JSON_EXTRACT(Detalles_Generales, '$.Contrato')) = 'STRING' AND BINARY JSON_UNQUOTE(JSON_EXTRACT(Detalles_Generales, '$.Contrato')) = BINARY ?",
            [$contratoSeleccionado]
        )->get();
        // Obtener solo las rutas de los archivos firmados
        /*$Rerpote_Firmado = $reportesEncontrados->map(function ($reporte) {
            $detalles = json_decode($reporte->Detalles_Generales, true);
            return $detalles['Reporte_Firmado'] ?? null;
        })->filter(); // filter() elimina los valores nulos*/

        if ($reportesEncontrados->isNotEmpty()) {
            // El indice necesita conocer el formato para mostrar el selector de idioma
            // exclusivamente en FOR-PIMP-04/03, sin alterar los demas botones PDF.
            $formatosPorReporte = $this->obtenerFormatosPorReporte($reportesEncontrados);

            // La serie ya viaja dentro de Detalles_Generales; no requiere otra tabla.
            $seriesPorReporte = app(ServicioSerieReportes::class)
                ->obtenerVarios($reportesEncontrados);

            return view('Reportes.INS.Index.indexINS2', compact(
                'reportesEncontrados',
                'contratoSeleccionado',
                'Proyecto',
                'formatosPorReporte',
                'seriesPorReporte'
            ));
        } else {
            return redirect()->route('indexINS1');
        }
    }

    /**
     * Lista los reportes que tienen datos generales registrados.
     * Si se recibe un contrato, limita la consulta a ese contrato.
     */
    public function indexDatosGenerales(Request $request)
    {
        $contratoSeleccionado = trim((string) $request->input('contratoSeleccionado', ''));
        $Proyecto = trim((string) $request->input('Proyecto', ''));

        $query = reporte::query()->whereNotNull('Detalles_Generales');

        if ($contratoSeleccionado !== '') {
            $query->whereRaw(
                "JSON_TYPE(JSON_EXTRACT(Detalles_Generales, '$.Contrato')) = 'STRING' AND BINARY JSON_UNQUOTE(JSON_EXTRACT(Detalles_Generales, '$.Contrato')) = BINARY ?",
                [$contratoSeleccionado]
            );
        }

        $camposDatosGenerales = $this->camposDatosGenerales();

        $reportesConDatos = $query->get()
            ->map(function ($reporte) use ($camposDatosGenerales) {
                $detalles = json_decode($reporte->Detalles_Generales, true);

                if (!is_array($detalles) || empty($detalles)) {
                    return null;
                }

                $reporte->detalles = $detalles;
                $camposDisponibles = [];

                foreach ($camposDatosGenerales as $campo => $config) {
                    foreach ($config['keys'] as $llave) {
                        if (array_key_exists($llave, $detalles)) {
                            $camposDisponibles[] = $campo;
                            break;
                        }
                    }
                }

                $reporte->campos_disponibles = $camposDisponibles;

                return $reporte;
            })
            ->filter()
            ->values();

        $formatosPorReporte = $this->obtenerFormatosPorReporte($reportesConDatos);

        return view('Reportes.INS.Index.datosGenerales', compact(
            'reportesConDatos',
            'contratoSeleccionado',
            'Proyecto',
            'formatosPorReporte',
            'camposDatosGenerales'
        ));
    }

    /**
     * Actualiza los campos seleccionados solo en los reportes que tengan la llave.
     * Los campos ajenos al formato se omiten en lugar de agregarse al JSON.
     */
    public function actualizarDatosGenerales(Request $request)
    {
        $request->validate([
            'reportes' => ['required', 'array', 'min:1'],
            'reportes.*' => ['integer', 'min:1'],
            'actualizar' => ['required', 'array', 'min:1'],
            'valores' => ['array'],
            'valores.*' => ['nullable', 'string'],
        ]);

        $camposDatosGenerales = $this->camposDatosGenerales();

        $camposSeleccionados = collect(array_keys((array) $request->input('actualizar', [])))
            ->filter(static fn ($campo) => array_key_exists($campo, $camposDatosGenerales))
            ->values();

        if ($camposSeleccionados->isEmpty()) {
            return back()->with('error', 'Selecciona al menos un campo válido para actualizar.');
        }

        $idsReportes = collect($request->input('reportes', []))
            ->map(static fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $reportes = reporte::whereIn('idReportes', $idsReportes)->get();
        $valores = (array) $request->input('valores', []);
        $actualizados = 0;
        $omitidos = 0;
        $contratoAplicado = false;

        DB::beginTransaction();

        try {
            foreach ($reportes as $reporte) {
                $detalles = json_decode($reporte->Detalles_Generales, true);

                if (!is_array($detalles)) {
                    continue;
                }

                $cambio = false;

                foreach ($camposSeleccionados as $campo) {
                    $aplicado = false;
                    $nuevoValor = $valores[$campo] ?? '';

                    if (is_string($nuevoValor)) {
                        $nuevoValor = trim($nuevoValor);
                    }

                    foreach ($camposDatosGenerales[$campo]['keys'] as $llave) {
                        if (array_key_exists($llave, $detalles)) {
                            $detalles[$llave] = $nuevoValor;
                            $aplicado = true;
                        }
                    }

                    if ($aplicado) {
                        $cambio = true;

                        if ($campo === 'Contrato') {
                            $contratoAplicado = true;
                        }
                    } else {
                        $omitidos++;
                    }
                }

                if ($cambio) {
                    $json = json_encode(
                        $detalles,
                        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                    );

                    if ($json !== false) {
                        $reporte->Detalles_Generales = $json;
                        $reporte->save();
                        $actualizados++;
                    }
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $mensaje = "Se actualizaron {$actualizados} reporte(s).";
        if ($omitidos > 0) {
            $mensaje .= " Se omitieron {$omitidos} campo(s) que no existen en los reportes seleccionados.";
        }

        $parametros = array_filter([
            'contratoSeleccionado' => $request->input('contratoSeleccionado'),
            'Proyecto' => $request->input('Proyecto'),
        ], static fn ($valor) => $valor !== null && $valor !== '');

        // Si se cambió el contrato, conviene mostrar los reportes con el nuevo
        // contrato en lugar de dejar el filtro anterior, que ya no los incluye.
        if ($contratoAplicado) {
            $nuevoContrato = trim((string) ($valores['Contrato'] ?? ''));
            $parametros = $nuevoContrato !== ''
                ? ['contratoSeleccionado' => $nuevoContrato]
                : [];
        }

        return redirect()->route('indexINS2.datosGenerales', $parametros)->with('success', $mensaje);
    }

    public function subirReporteFirmado(Request $request, int $id)
    {
        $request->validate([
            'Reporte_Firmado' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $reporte = reporte::findOrFail($id);
        $detalles = json_decode($reporte->Detalles_Generales, true) ?: [];
        $contrato = $detalles['Contrato'] ?? 'sin-contrato';
        $noReporte = $detalles['No_Reporte'] ?? (string) $id;
        $directorioFormato = $this->directorioReporteFirmado($reporte);

        if (!empty($detalles['Reporte_Firmado'])) {
            $rutaAnterior = ltrim(str_replace(['storage/', 'public/'], '', $detalles['Reporte_Firmado']), '/');

            if (Storage::disk('public')->exists($rutaAnterior)) {
                Storage::disk('public')->delete($rutaAnterior);
            }
        }

        $directorio = 'Reportes/' . $directorioFormato . '/' . $contrato . '/' . $noReporte . '/Reporte_Firmado';
        $nombreArchivo = 'Reporte_Firmado_' . $noReporte . '_' . time() . '.pdf';
        $ruta = $request->file('Reporte_Firmado')->storeAs($directorio, $nombreArchivo, 'public');

        $detalles['Reporte_Firmado'] = 'storage/' . $ruta;
        $reporte->update([
            'Detalles_Generales' => json_encode($detalles, JSON_UNESCAPED_UNICODE),
        ]);

        return response()->json([
            'success' => true,
            'ruta' => $detalles['Reporte_Firmado'],
            'mensaje' => 'Reporte firmado actualizado correctamente.',
        ]);
    }

    private function directorioReporteFirmado(reporte $reporte): string
    {
        $idFormato = Prueba_Aplica::where('idPrueba_Aplica', $reporte->idPrueba_Aplica)
            ->value('idFormato');

        $nombreFormato = $idFormato
            ? formato::where('idFormato', $idFormato)->value('Nombre')
            : null;

        return match ($nombreFormato) {
            'FOR-PINS-03-02' => 'FOR_PINS_03_02',
            'FOR-PINS-04-01' => 'FOR_PINS_04_01',
            'FOR-PINS-05-01' => 'FOR_PINS_05_01',
            'FOR-PINS-05-02' => 'FOR_PINS_05_02',
            'FOR-PINS-06-01' => 'FOR_PINS_06_01',
            'FOR-PINS-07-01' => 'FOR_PINS_07_01',
            'FOR-PIMP-02_B/03' => 'FOR_PIMP_02_B_03',
            'FOR-PIMP-02_B/04' => 'FOR_PIMP_02_B_04',
            default => str_replace(['-', '/'], '_', (string) $nombreFormato ?: 'SIN_FORMATO'),
        };
    }

    public function VerPdfQR($token)
    {
        // Buscar todos los reportes
        $reportes = reporte::all();

        $datosEquipoEncontrado = null;
        $reporteEncontrado = null;

        foreach ($reportes as $reporte) {

            $datosEquipo = json_decode(
                $reporte->Datos_Equipo,
                true
            );

            // Comparar token
            if (
                !empty($datosEquipo['QR_TOKEN']) &&
                $datosEquipo['QR_TOKEN'] === $token
            ) {

                $datosEquipoEncontrado = $datosEquipo;
                $reporteEncontrado = $reporte;
                break;
            }
        }

        // Si no existe
        if (!$datosEquipoEncontrado) {
            abort(404, 'Reporte no encontrado');
        }

        if (
            !empty($reporteEncontrado) &&
            (
                empty($datosEquipoEncontrado['PDF_UNIFICADO']) ||
                // Los QR antiguos del 25 apuntaban al cache del reporte principal.
                (
                    str_contains($datosEquipoEncontrado['PDF_UNIFICADO'] ?? '', '/FOR_PINS_25_01/') &&
                    str_contains($datosEquipoEncontrado['PDF_UNIFICADO'] ?? '', '/PDF_CACHE/')
                ) ||
                !file_exists(
                    storage_path(
                        'app/public/' .
                        str_replace('storage/', '', $datosEquipoEncontrado['PDF_UNIFICADO'])
                    )
                )
            )
        ) {
            $pruebaAplica = Prueba_Aplica::where('idPrueba_Aplica', $reporteEncontrado->idPrueba_Aplica)->first();
            $formatoActual = $pruebaAplica
                ? formato::where('idFormato', $pruebaAplica->idFormato)->value('Nombre')
                : null;

            if ($formatoActual === 'FOR-PINS-25-01') {
                app(\App\Http\Controllers\Reporte\PINS\FOR_PINS_25_01Controller::class)->regenerarDocumentosQr25($reporteEncontrado->idReportes);
            }

            $datosEquipoEncontrado = json_decode($reporteEncontrado->fresh()->Datos_Equipo, true) ?: [];
        }

        // Validar PDF
        if (empty($datosEquipoEncontrado['PDF_UNIFICADO'])) {
            abort(404, 'PDF no encontrado');
        }

        /*
        |--------------------------------------------------------------------------
        | RUTA REAL DEL PDF
        |--------------------------------------------------------------------------
        */

        $rutaPdf = storage_path(
            'app/public/' .
            str_replace(
                'storage/',
                '',
                $datosEquipoEncontrado['PDF_UNIFICADO']
            )
        );

        // Verificar existencia
        if (!file_exists($rutaPdf)) {
            abort(404, 'Archivo no existe');
        }

        /*
        |--------------------------------------------------------------------------
        | MOSTRAR PDF
        |--------------------------------------------------------------------------
        */

        return response()->file(
            $rutaPdf,
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]
        );
    }
    
    public function ObtenerRutaPDF(Request $request, $id)
    {
        $Reporte = reporte::where('idReportes',$id)->first();
        $idPrueba_Aplica = $Reporte->idPrueba_Aplica;

        $Prueba_Aplica = Prueba_Aplica::where('idPrueba_Aplica',$idPrueba_Aplica)->first();
        $idFormato = $Prueba_Aplica->idFormato;

        $Formato = formato::where('idFormato',$idFormato)->first();
        $Nombre_Formato = $Formato->Nombre;

        if ($Nombre_Formato === 'F-SGLE-708-02-PT') {
            return redirect()->route('Reporte_F_SGLE_708_02_PT.PDF', ['id' => $id]);
        }
        if ($Nombre_Formato === 'F-SGLE-708-04-PAUT') {
            return redirect()->route('Reporte_F_SGLE_708_04_PAUT.PDF', ['id' => $id]);
        }
        if ($Nombre_Formato === 'F-SGLE-708-06-MT') {
            return redirect()->route('Reporte_F_SGLE_708_06_MT.PDF', ['id' => $id]);
        }
        if ($Nombre_Formato === 'F-SGLE-708-08-UT-HR') {
            return redirect()->route('Reporte_F_SGLE_708_08_UT_HR.PDF', ['id' => $id]);
        }
        if ($Nombre_Formato === 'F-SGLE-708-10-UT-HA') {
            return redirect()->route('Reporte_F_SGLE_708_10_UT_HA.PDF', ['id' => $id]);
        }
        if($Nombre_Formato == "FOR-PINS-04-01")
        {
            return redirect()->route('Reporte_FOR_PINS_04_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-05-01")
        {
            return redirect()->route('Reporte_FOR_PINS_05_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-06-01")
        {
            return redirect()->route('Reporte_FOR_PINS_06_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-07-01")
        {
            return redirect()->route('Reporte_FOR_PINS_07_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-08-01")
        {
            return redirect()->route('Reporte_FOR_PINS_08_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-09-01")
        {
            return redirect()->route('Reporte_FOR_PINS_09_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-10-01")
        {
            return redirect()->route('Reporte_FOR_PINS_10_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-11-01")
        {
            return redirect()->route('Reporte_FOR_PINS_11_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-12-01")
        {
            return redirect()->route('Reporte_FOR_PINS_12_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-13-01")
        {
            return redirect()->route('Reporte_FOR_PINS_13_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-14-01")
        {
            return redirect()->route('Reporte_FOR_PINS_14_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-15-01")
        {
            return redirect()->route('Reporte_FOR_PINS_15_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-16-01")
        {
            return redirect()->route('Reporte_FOR_PINS_16_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-17-01")
        {
            return redirect()->route('Reporte_FOR_PINS_17_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-18-01")
        {
            return redirect()->route('Reporte_FOR_PINS_18_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-19-01")
        {
            return redirect()->route('Reporte_FOR_PINS_19_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-20-01")
        {
            return redirect()->route('Reporte_FOR_PINS_20_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-21-01")
        {
            return redirect()->route('Reporte_FOR_PINS_21_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-22-01")
        {
            return redirect()->route('Reporte_FOR_PINS_22_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-23-01")
        {
            return redirect()->route('Reporte_FOR_PINS_23_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-24-01")
        {
            return redirect()->route('Reporte_FOR_PINS_24_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-25-01")
        {
            return redirect()->route('Reporte_FOR_PINS_25_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-03-02")
        {
            return redirect()->route('Reporte_FOR_PINS_03_02.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-05-02")
        {
            return redirect()->route('Reporte_FOR_PINS_05_02.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-11-02")
        {
            return redirect()->route('Reporte_FOR_PINS_11_02.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PINS-17-01_01")
        {
            return redirect()->route('Reporte_FOR_PINS_17_01_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-03-PRO-INS-15")
        {
            return redirect()->route('Reporte_FOR_03_INS_15.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PIMP-02_B/03")
        {
            return redirect()->route('Reporte_FOR_PIMP_02_B_03.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PIMP-02_B/04")
        {
            return redirect()->route('Reporte_FOR_PIMP_02_B_04.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PIMP-03_B/01")
        {
            return redirect()->route('procesamientos.pdf.pagina', ['reporte' => $id, 'formato' => '03_B_01', 'download' => $request->boolean('download') ? 1 : null]);
        }
        elseif($Nombre_Formato == "FOR-PIMP-04/02")
        {
            return redirect()->route('procesamientos.pdf.pagina', [
                'reporte' => $id, 'formato' => '04_02',
                'v' => app(\App\Services\ServicioPdfGenerado::class)->firma((int) $id, '04_02'),
                'download' => $request->boolean('download') ? 1 : null,
            ])->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
        }
        elseif($Nombre_Formato == "FOR-PIMP-04/03")
        {
            // Solo este formato cuenta con plantillas completas en espanol e ingles.
            $idioma = strtolower((string) $request->query('idioma', 'es'));
            $idioma = in_array($idioma, ['es', 'en'], true) ? $idioma : 'es';

            return redirect()->route('procesamientos.pdf.pagina', [
                'reporte' => $id,
                'formato' => '04_03',
                'idioma' => $idioma,
                'download' => $request->boolean('download') ? 1 : null,
            ]);
        }
        elseif($Nombre_Formato == "FOR-PIMP-05/01")
        {
            return redirect()->route('Reporte_FOR_PIMP_05_01.PDF', ['id' => $id]);
        }
        elseif($Nombre_Formato == "FOR-PIMP-05_B/01")
        {
            // Cambia la URL cuando cambian los datos para evitar reutilizar el visor de un PDF anterior.
            return redirect()->route('procesamientos.pdf.pagina', [
                'reporte' => $id, 'formato' => '05_B_01',
                'v' => app(\App\Services\ServicioPdfGenerado::class)->firma((int) $id, '05_B_01'),
                'download' => $request->boolean('download') ? 1 : null,
            ])->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
        }
        elseif($Nombre_Formato == "FOR-PIMP-06_B/01")
        {
            return redirect()->route('procesamientos.pdf.pagina', ['reporte' => $id, 'formato' => '06_B_01', 'download' => $request->boolean('download') ? 1 : null]);
        }
        elseif($Nombre_Formato == "FOR-PIMP-07_B/01")
        {
            return redirect()->route('Reporte_FOR_PIMP_07_B_01.PDF', ['id' => $id]);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroyReportes($id)
    {
        // Elimina primero la membresia para conservar correlativos y rangos de
        // pagina validos en los demas integrantes de la serie.
        app(ServicioSerieReportes::class)->eliminarReporte((int) $id);

        //Primero Eliminar el registro de la tabla 'lineal_ideal'
        $Lineal_Ideal  = Lineal_Ideal::where('idReportes', $id)->first();
        if ($Lineal_Ideal) {
            $Lineal_Ideal->delete();
        }

        //Segundo Eliminar el registro de la tabla 'Firma_Reporte'
        $Firma_Reporte  = Firma_Reporte::where('idReportes', $id)->first();
        if ($Firma_Reporte) {
            $Firma_Reporte->delete();
        }

        //Tercero Eliminar el registro de la tabla 'Fotos_Reporte'
        $Fotos_Reporte = Fotos_Reporte::where('idReportes', $id)->first();

        if ($Fotos_Reporte) {

            // Convertir JSON a array
            $fotos = json_decode($Fotos_Reporte->Fotos_Reportes, true);

            if (is_array($fotos)) {

                foreach ($fotos as $foto) {

                    if (!empty($foto['ruta'])) {

                        // Quitar "storage/" porque Storage trabaja desde "public"
                        $ruta = str_replace('storage/', '', $foto['ruta']);

                        if (Storage::disk('public')->exists($ruta)) {
                            Storage::disk('public')->delete($ruta);
                        }
                    }
                }
            }

            // Eliminar registro de la BD
            $Fotos_Reporte->delete();
        }

        //Cuarto Eliminar el registro de la tabla 'Grupo_Juntas_Detalles_Re'
        $Grupo_Juntas_Detalles_Re  = Grupo_Juntas_Detalles_Re::where('idReportes', $id)->first();
        if ($Grupo_Juntas_Detalles_Re) {
            $Grupo_Juntas_Detalles_Re->delete();
        }

        //Cuarto y ultimo Eliminar el registro de la tabla 'reporte'
        $reporte  = reporte::where('idReportes', $id)->first();
        if ($reporte) {
            $reporte->delete();
        }

        
        // âœ… Retornar respuesta JSON para el AJAX
        return response()->json([
            'success' => true,
            'message' => 'Reporte eliminado correctamente.'
        ]);

    }

    /** Resuelve el nombre del formato asociado al reporte para decidir cómo clonar su grupo. */
    protected function formatoDelReporte(int $idReporte): ?string
    {
        $idPruebaAplica = reporte::where('idReportes', $idReporte)->value('idPrueba_Aplica');

        if (!$idPruebaAplica) {
            return null;
        }

        $idFormato = Prueba_Aplica::where('idPrueba_Aplica', $idPruebaAplica)->value('idFormato');

        return $idFormato ? formato::where('idFormato', $idFormato)->value('Nombre') : null;
    }

    /**
     * Copia el grupo de juntas de un reporte a otro conservando la técnica elegida y
     * descartando las evidencias que deben volver a cargarse: disparos XRF, promedios,
     * micrografía de Fiji, conteo lineal y patrón de grano.
     * El reporte de origen puede ser anterior a la separación y traer la técnica en
     * Detalles_Generales, por eso se pasa como respaldo.
     */
    protected function clonarJuntasParaNuevoReporte(?string $juntasJson, array $detallesGenerales): string
    {
        $servicioJuntas = app(ServicioJuntasReporteIM::class);
        $juntas = $servicioJuntas->normalizar($juntasJson, $detallesGenerales);

        $norma = $juntas['Norma_IM'];
        if (is_array($norma)) {
            $norma['Analisis_PDF'] = [];

            foreach (($norma['Tabla'] ?? []) as $indice => $filaNorma) {
                if (is_array($filaNorma)) {
                    $norma['Tabla'][$indice]['Promedio'] = '';
                }
            }
        }

        return $servicioJuntas->armar($juntas['bloques'], $norma, null, [
            'ANALISIS_IMAGEN' => null,
            'CONTEO_GRANOS' => null,
        ]);
    }

    protected function generarNuevoNoReporte($numeroActual)
    {
        if (empty($numeroActual)) {
            return '001';
        }

        preg_match('/^(\d{3})-(.*)$/', $numeroActual, $matches);

        if ($matches) {
            $nuevoNumero = str_pad(((int)$matches[1]) + 1, 3, '0', STR_PAD_LEFT);
            return $nuevoNumero . '-' . $matches[2];
        }

        return '001-' . trim($numeroActual);
    }

    public function CrearNuevoReporteDesdeModal(Request $request, $id)
    {
        $request->validate([
            'Prueba' => 'required|integer',
            'NormaCodigo' => 'required|integer',
            'Formato' => 'required|integer',
        ]);

        $nuevoId = null;

        DB::transaction(function () use ($request, $id, &$nuevoId) {
            $ReporteOriginal = reporte::where('idReportes', $id)->firstOrFail();
            $NuevoReporte = $ReporteOriginal->replicate();

            $Detalles_Generales = json_decode($ReporteOriginal->Detalles_Generales, true) ?? [];
            $Detalles_Generales['No_Reporte'] = $this->generarNuevoNoReporte($Detalles_Generales['No_Reporte'] ?? '');
            $Detalles_Generales['Fecha'] = now()->format('Y-m-d');
            // Un reporte nuevo e independiente no debe heredar la serie del original.
            unset($Detalles_Generales['SERIE_REPORTES']);

            $idPrueba = (int)$request->input('Prueba');
            $idNorma = (int)$request->input('NormaCodigo');
            $idFormato = (int)$request->input('Formato');

            $Prueba_Aplica = Prueba_Aplica::firstOrCreate([
                'idPrueba' => $idPrueba,
                'idNorma_Codigo' => $idNorma,
                'idFormato' => $idFormato,
            ], [
                'idPrueba' => $idPrueba,
                'idNorma_Codigo' => $idNorma,
                'idFormato' => $idFormato,
            ]);

            $NuevoReporte->idPrueba_Aplica = $Prueba_Aplica->idPrueba_Aplica;
            $formatoDestino = formato::where('idFormato', $idFormato)->value('Nombre');
            if (PaginacionReportesPnd::admite($formatoDestino)) {
                $procedimientoDestinoId = formato::where('idFormato', $idFormato)->value('idProcedimiento');
                $procedimientoDestino = $procedimientoDestinoId ? Procedimiento::find($procedimientoDestinoId) : null;
                $Detalles_Generales['idProcedimiento'] = $procedimientoDestino?->idProcedimiento;
                $Detalles_Generales['Procedimiento'] = $procedimientoDestino?->Nombre ?? '';
                // El nuevo 16 no comparte rutas de QR ni caché con el reporte de origen.
                $equipoNuevo = json_decode($NuevoReporte->Datos_Equipo, true) ?: [];
                unset($equipoNuevo['QR_TOKEN'], $equipoNuevo['QR_PDF'], $equipoNuevo['PDF_UNIFICADO'],
                    $equipoNuevo['PDF_REPORTE_CACHE'], $equipoNuevo['PDF_REPORTE_VERSION'], $equipoNuevo['PDF_SERIE_VERSION'], $equipoNuevo['DOCUMENTOS_QR_FIRMA']);
                $NuevoReporte->Datos_Equipo = json_encode($equipoNuevo);
            }
            $NuevoReporte->Detalles_Generales = json_encode($Detalles_Generales);
            $NuevoReporte->Estatus = 'CREADO';
            $NuevoReporte->save();

            $nuevoId = $NuevoReporte->idReportes;

            $linealIdealOriginal = Lineal_Ideal::where('idReportes', $id)->first();
            if ($linealIdealOriginal) {
                Lineal_Ideal::create([
                    'idOC' => $linealIdealOriginal->idOC,
                    'idOrden_Servicio' => $linealIdealOriginal->idOrden_Servicio,
                    'idSolicitud' => $linealIdealOriginal->idSolicitud,
                    'idReportes' => $nuevoId,
                    'Estatus' => 'CREADO',
                ]);
            }

            $FirmaOriginal = Firma_Reporte::where('idReportes', $id)->first();
            if ($FirmaOriginal) {
                $NuevaFirma = $FirmaOriginal->replicate();
                $NuevaFirma->idReportes = $nuevoId;
                $NuevaFirma->save();
            }

            Fotos_Reporte::create([
                'idReportes' => $nuevoId,
                'Fotos_Reportes' => json_encode([]),
            ]);

            $nuevoId = $NuevoReporte->idReportes;

            $grupoOriginal = Grupo_Juntas_Detalles_Re::where('idReportes', $id)->first();
            $formatoOriginal = $this->formatoDelReporte((int) $id);

            if ($formatoDestino === 'FOR-PINS-16-01') {
                Grupo_Juntas_Detalles_Re::create([
                    'idReportes' => $nuevoId,
                    'Juntas_Grupo_Re' => json_encode(['componentes' => [], 'inspeccion' => []]),
                ]);
                return;
            }

            if ($formatoOriginal === ServicioSerieReportes::FORMATO_02_B_04) {
                // El duplicado conserva su captura de dureza, pero ya dentro del grupo.
                $servicioJuntas = app(ServicioJuntasReporteIM::class);
                $datosEquipoCopia = json_decode($NuevoReporte->Datos_Equipo, true) ?? [];
                $durezaCopia = $servicioJuntas->normalizarDureza($grupoOriginal?->Juntas_Grupo_Re, $datosEquipoCopia);
                $durezaParaGrupo = [];

                foreach (ServicioJuntasReporteIM::CLAVES_DUREZA as $clave) {
                    $durezaParaGrupo[$clave] = $durezaCopia[$clave];
                    unset($datosEquipoCopia[$clave]);
                }

                $NuevoReporte->Datos_Equipo = json_encode($datosEquipoCopia);
                $NuevoReporte->save();

                Grupo_Juntas_Detalles_Re::create([
                    'idReportes' => $nuevoId,
                    'Juntas_Grupo_Re' => $servicioJuntas->armarDureza($durezaCopia['bloques'], $durezaParaGrupo),
                ]);

                return redirect()->route('Editar.Reporte', ['id' => $nuevoId]);
            }

            Grupo_Juntas_Detalles_Re::create([
                'idReportes' => $nuevoId,
                // La técnica se hereda del grupo original; en el resto basta la lista vacía.
                'Juntas_Grupo_Re' => in_array($formatoOriginal, ServicioSerieReportes::FORMATOS_TECNICA_EN_JUNTAS, true)
                    ? $this->clonarJuntasParaNuevoReporte($grupoOriginal?->Juntas_Grupo_Re, $Detalles_Generales)
                    : json_encode([]),
            ]);
        });

        return redirect()->route('Editar.Reporte', ['id' => $nuevoId]);
    }

    public function Next_Reporte($id)
    {
        $nuevoId = null;

        try {
            DB::transaction(function () use ($id, &$nuevoId) {

            // Obtener reporte original
            $ReporteOriginal = reporte::where('idReportes', $id)->lockForUpdate()->firstOrFail();

            // Clonar reporte
            $NuevoReporte = $ReporteOriginal->replicate();

            // Decodificar JSON
            $Detalles_Generales = json_decode($ReporteOriginal->Detalles_Generales, true) ?? [];

            $nuevoNoReporte = $this->generarNuevoNoReporte($Detalles_Generales['No_Reporte'] ?? '');

            // Reemplazar valores
            $Detalles_Generales['No_Reporte'] = $nuevoNoReporte;
            $Detalles_Generales['Fecha'] = now()->format('Y-m-d');

            $NuevoReporte->Detalles_Generales = json_encode($Detalles_Generales);

            // En el consecutivo de durezas se conservan los promedios previos,
            // pero las mediciones posteriores deben iniciar en blanco.
            $pruebaAplicaOriginal = Prueba_Aplica::find($ReporteOriginal->idPrueba_Aplica);
            $nombreFormato = $pruebaAplicaOriginal
                ? formato::where('idFormato', $pruebaAplicaOriginal->idFormato)->value('Nombre')
                : null;

            $servicioSeries = app(ServicioSerieReportes::class);
            $juntasSiguiente = null;
            if (PaginacionReportesPnd::admite($nombreFormato) || in_array($nombreFormato, [ServicioSerieReportes::FORMATO_06_B_01, ServicioSerieReportes::FORMATO_04_02, ServicioSerieReportes::FORMATO_04_03, ServicioSerieReportes::FORMATO_03_B_01, ServicioSerieReportes::FORMATO_05_B_01, ServicioSerieReportes::FORMATO_02_B_03], true)) {
                $serie = $servicioSeries->obtener((int) $id);
                if (!$serie) {
                    throw new \RuntimeException('Este reporte anterior no tiene una serie configurada. Abra Editar y guarde la cantidad de reportes antes de continuar.');
                }
                if (!$servicioSeries->esUltimo((int) $id)) {
                    throw new \RuntimeException('Seleccione el ultimo reporte de la serie para crear el siguiente consecutivo.');
                }
                if (!$servicioSeries->puedeCrearSiguiente((int) $id)) {
                    throw new \RuntimeException('La serie ya alcanzo la cantidad planificada. Amplie la cantidad desde Editar para continuar.');
                }
            }

            // Los formatos con técnica en el grupo la heredan sin las evidencias ya procesadas.
            if (in_array($nombreFormato, ServicioSerieReportes::FORMATOS_TECNICA_EN_JUNTAS, true)) {
                $juntasSiguiente = $this->clonarJuntasParaNuevoReporte(
                    Grupo_Juntas_Detalles_Re::where('idReportes', $id)->value('Juntas_Grupo_Re'),
                    $Detalles_Generales
                );
                if (in_array($nombreFormato, [ServicioSerieReportes::FORMATO_04_02, ServicioSerieReportes::FORMATO_04_03, ServicioSerieReportes::FORMATO_03_B_01, ServicioSerieReportes::FORMATO_05_B_01, ServicioSerieReportes::FORMATO_02_B_03], true)) {
                    $grupoLimpio = json_decode($juntasSiguiente, true);
                    if (is_array($grupoLimpio['Norma_IM'] ?? null)) {
                        $grupoLimpio['Norma_IM']['Captura_XRF'] = [];
                        $grupoLimpio['Norma_IM']['Columnas_Seleccionadas'] = [];
                        $grupoLimpio['Norma_IM']['Resultados_XRF'] = [];
                        $grupoLimpio['Norma_IM']['Valores_Elementos'] = [];
                        $grupoLimpio['Norma_IM']['Sumas_Manuales'] = [];
                        foreach ($grupoLimpio['Norma_IM']['Tabla'] ?? [] as $indice => $fila) {
                            unset($grupoLimpio['Norma_IM']['Tabla'][$indice]['Origen'], $grupoLimpio['Norma_IM']['Tabla'][$indice]['Valores_Seleccionados']);
                        }
                    }
                    $juntasSiguiente = json_encode($grupoLimpio);
                }
                unset(
                    $Detalles_Generales['Norma_IM'],
                    $Detalles_Generales['ANALISIS_IMAGEN'],
                    $Detalles_Generales['CONTEO_GRANOS'],
                    $Detalles_Generales['PATRON_GRANO']
                );
                // La copia no debe conservar la copia anterior de la técnica.
                $NuevoReporte->Detalles_Generales = json_encode($Detalles_Generales);
            }

            if (PaginacionReportesPnd::admite($nombreFormato) || in_array($nombreFormato, [ServicioSerieReportes::FORMATO_06_B_01, ServicioSerieReportes::FORMATO_04_02, ServicioSerieReportes::FORMATO_04_03, ServicioSerieReportes::FORMATO_03_B_01, ServicioSerieReportes::FORMATO_05_B_01, ServicioSerieReportes::FORMATO_02_B_03], true)) {
                unset($Detalles_Generales['SERIE_REPORTES'], $Detalles_Generales['Reporte_Firmado']);
                $NuevoReporte->Detalles_Generales = json_encode($Detalles_Generales);

                $datosEquipo = json_decode($ReporteOriginal->Datos_Equipo, true) ?? [];
                unset($datosEquipo['QR_TOKEN'], $datosEquipo['QR_PDF'], $datosEquipo['PDF_UNIFICADO'],
                    $datosEquipo['PDF_REPORTE_CACHE'], $datosEquipo['PDF_REPORTE_VERSION'], $datosEquipo['PDF_SERIE_VERSION']);
                if (in_array($nombreFormato, [ServicioSerieReportes::FORMATO_04_02, ServicioSerieReportes::FORMATO_04_03, ServicioSerieReportes::FORMATO_03_B_01, ServicioSerieReportes::FORMATO_05_B_01, ServicioSerieReportes::FORMATO_02_B_03], true)) {
                    foreach (['VALORES_DUREZA', 'PROMEDIO_DUREZA', 'DUREZA_BRINELL', 'DESCRIPCION_MATERIAL', 'RESISTENCIA_TENSION', 'RESISTENCIA_CEDENCIA', 'TAMANO_GRANO'] as $campo) unset($datosEquipo[$campo]);
                }
                if ($nombreFormato === ServicioSerieReportes::FORMATO_02_B_03) unset($datosEquipo['DUREZA_PROMEDIO_MEDIDO']);
                $NuevoReporte->Datos_Equipo = json_encode($datosEquipo);
            }

            if ($nombreFormato === ServicioSerieReportes::FORMATO_02_B_04) {
                // La copia conserva la logica Antes/Despues; la serie se vincula despues de guardarla.
                unset($Detalles_Generales['SERIE_REPORTES']);
                $NuevoReporte->Detalles_Generales = json_encode($Detalles_Generales);
                // Los resultados de dureza ahora viven en el grupo, no en Datos_Equipo.
                $servicioJuntas = app(ServicioJuntasReporteIM::class);
                $grupoOriginal = Grupo_Juntas_Detalles_Re::where('idReportes', $id)->value('Juntas_Grupo_Re');
                $datosEquipo = json_decode($ReporteOriginal->Datos_Equipo, true) ?? [];
                $durezaGrupo = $servicioJuntas->normalizarDureza($grupoOriginal, $datosEquipo);

                $juntasSiguiente = $servicioJuntas->armarDureza(
                    $durezaGrupo['bloques'],
                    [
                        'DUREZA_PROMEDIO' => $servicioJuntas->reiniciarDurezaSegundaEtapa(
                            $durezaGrupo['DUREZA_PROMEDIO'] ?? null
                        ),
                        'DUREZA_ROWS' => [],
                        'DUREZA_MERGE_CONFIG' => [],
                        'DUREZA_ETAPA' => 'DESPUES',
                    ]
                );

                foreach (ServicioJuntasReporteIM::CLAVES_DUREZA as $clave) {
                    unset($datosEquipo[$clave]);
                }
                $NuevoReporte->Datos_Equipo = json_encode($datosEquipo);
            }

            $NuevoReporte->Estatus = 'CREADO';

            // Guardar nuevo reporte
            $NuevoReporte->save();

            $nuevoId = $NuevoReporte->idReportes;

            if ($nombreFormato === ServicioSerieReportes::FORMATO_02_B_04) {
                $servicioSeries->vincularConsecutivo0204((int) $id, (int) $nuevoId);
            }

            if (PaginacionReportesPnd::admite($nombreFormato) || in_array($nombreFormato, [ServicioSerieReportes::FORMATO_06_B_01, ServicioSerieReportes::FORMATO_04_02, ServicioSerieReportes::FORMATO_04_03, ServicioSerieReportes::FORMATO_03_B_01, ServicioSerieReportes::FORMATO_05_B_01, ServicioSerieReportes::FORMATO_02_B_03], true)) {
                $servicioSeries->registrarConsecutivo((int) $id, (int) $nuevoId);
            }

            // =====================================
            // BUSCAR RELACIÓN EN LINEAL_IDEAL
            // =====================================

            $linealIdealOriginal = Lineal_Ideal::where('idReportes', $id)->first();

            if ($linealIdealOriginal) {
                Lineal_Ideal::create([
                    'idOC' => $linealIdealOriginal->idOC,
                    'idOrden_Servicio' => $linealIdealOriginal->idOrden_Servicio,
                    'idSolicitud' => $linealIdealOriginal->idSolicitud,
                    'idReportes' => $nuevoId,
                    'Estatus' => 'CREADO',
                ]);
            }

            // =====================================
            // CLONAR FIRMAS
            // =====================================

            $FirmaOriginal = Firma_Reporte::where('idReportes', $id)->first();

            if ($FirmaOriginal) {
                $NuevaFirma = $FirmaOriginal->replicate();
                $NuevaFirma->idReportes = $nuevoId;
                $NuevaFirma->save();
            }

            // =====================================
            //  CREAR FOTOS VACÍAS
            // =====================================

            Fotos_Reporte::create([
                'idReportes' => $nuevoId,
                'Fotos_Reportes' => json_encode([]),
            ]);

            // =====================================
            //  CREAR JUNTAS VACÍAS
            // =====================================

            Grupo_Juntas_Detalles_Re::create([
                'idReportes' => $nuevoId,
                'Juntas_Grupo_Re' => $juntasSiguiente ?? json_encode([]),
            ]);
            });
        } catch (\RuntimeException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        return redirect()->route('Editar.Reporte', ['id' => $nuevoId]);
    }

    /**
     * Display the specified resource.
     */
    public function show(reporte $reporte)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(reporte $reporte)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, reporte $reporte)
    {
        //
    }


}
