<?php

namespace App\Http\Controllers\Reporte\IM;

use App\Http\Controllers\Controller;
use App\Models\Admin\Usuario;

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
use App\Models\OrdenServicio\Firmantes_OS;
use App\Models\PruebaAplica\Prueba_Aplica;
use App\Models\OrdenServicio\Orden_Servicio;
use App\Models\EquiposyConsumibles\devolucion;
use App\Models\Solicitudes\detalles_solicitud;
use App\Models\EquiposyConsumibles\general_eyc;
use App\Models\EquiposyConsumibles\certificados;
use App\Models\Reporte\Grupo_Juntas_Detalles_Re;
use App\Models\OrdenServicio\Orden_Servicio_Prueba;
use App\Models\OrdenServicio\Grupo_Juntas_Detalles_OS;
use App\Models\Normas_IM\Normas_IM;
use App\Models\Procedimientos\Procedimiento;
use App\Services\ServicioAnalisisPdfXrf;
use App\Services\ServicioImagenesPdfXrf;
use App\Services\ServicioAnalisisColumnasPdfXrf;
use App\Services\ServicioCapturaColumnasPdfXrf;
use App\Services\ServicioJuntasReporteIM;
use App\Services\ServicioRegistrosFotos;
use App\Services\ServicioAnalisisImagenImageJ;
use App\Services\ServicioPatronGranoReporte;
use App\Services\ServicioMetalografiaReporte;
use Illuminate\Http\UploadedFile;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*PDF */
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Barryvdh\DomPDF\Facade\Pdf;

class FOR_PIMP_04_02Controller extends Controller
{
    /** Mantiene separado el contrato interno del contrato visible en el informe. */
    private function contratoReporteCaracterizacion(array $detalles): array
    {
        $contrato = trim((string) ($detalles['Contrato'] ?? ''));
        $contratoReporte = trim((string) ($detalles['Contrato_Reporte'] ?? ''));

        $detalles['Contrato_Reporte'] = $contratoReporte !== ''
            ? $contratoReporte
            : (str_starts_with($contrato, 'AICO-INT-') ? 'N/A' : $contrato);

        return $detalles;
    }

    /** Devuelve las rutas posibles de un PDF guardado en BD sin asumir un solo prefijo. */
    private function getPdfCandidatePaths($rutaDb)
    {
        if (empty($rutaDb)) {
            return [];
        }

        $ruta = trim(str_replace('\\', '/', $rutaDb));
        if ($ruta === '') {
            return [];
        }

        $ruta = preg_replace('#^/?storage/#', '', $ruta);
        $ruta = preg_replace('#^/?public/#', '', $ruta);
        $ruta = ltrim($ruta, '/');

        $candidates = [];

        if (preg_match('#^([A-Za-z]:[\\/]|/)#', $rutaDb)) {
            $candidates[] = $rutaDb;
        }

        $candidates[] = storage_path('app/public/' . $ruta);
        $candidates[] = storage_path($ruta);
        $candidates[] = public_path($ruta);
        $candidates[] = public_path('storage/' . $ruta);
        $candidates[] = public_path('public/' . $ruta);

        return array_values(array_unique($candidates));
    }

    /** Resuelve el archivo real para facturas, certificados y procedimientos anexados al QR. */
    private function resolvePdfPath($rutaDb)
    {
        foreach ($this->getPdfCandidatePaths($rutaDb) as $candidate) {
            if ($candidate && is_file($candidate)) {
                return $candidate;
            }
        }

        $ruta = trim(str_replace('\\', '/', $rutaDb));
        $ruta = preg_replace('#^/?storage/#', '', $ruta);
        $ruta = preg_replace('#^/?public/#', '', $ruta);
        $ruta = ltrim($ruta, '/');

        $storagePublicDisk = Storage::disk('public');
        if ($storagePublicDisk->exists($ruta)) {
            return $storagePublicDisk->path($ruta);
        }

        return null;
    }

    /** Busca Ghostscript por variable de entorno, rutas comunes o PATH antes de compatibilizar PDFs. */
    private function detectGhostscriptBinary()
    {
        $candidates = [];

        foreach ([getenv('GHOSTSCRIPT_BIN'), getenv('GS_BIN'), getenv('GS_PATH')] as $envCandidate) {
            if (!empty($envCandidate)) {
                $candidates[] = $envCandidate;
            }
        }

        $candidates = array_merge($candidates, [
            'C:\\Program Files\\gs\\gs10.07.1\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.07.1\\bin\\gswin64c',
            'C:\\Program Files\\gs\\gs10.03.1\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.03.1\\bin\\gswin64c',
            'C:\\Program Files\\gs\\gs10.02.1\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.02.1\\bin\\gswin64c',
            'C:\\Program Files\\gs\\gs9.56.1\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs9.56.1\\bin\\gswin64c',
            'C:\\Program Files\\gs\\gs9.55.0\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs9.55.0\\bin\\gswin64c',
        ]);

        if (is_dir('C:\\Program Files\\gs')) {
            foreach (glob('C:\\Program Files\\gs\\*\\bin\\gswin64c*') ?: [] as $path) {
                $candidates[] = $path;
            }
            foreach (glob('C:\\Program Files\\gs\\*\\bin\\gswin32c*') ?: [] as $path) {
                $candidates[] = $path;
            }
            foreach (glob('C:\\Program Files\\gs\\*\\bin\\gs*') ?: [] as $path) {
                $candidates[] = $path;
            }
        }

        foreach (['gswin64c.exe', 'gswin64c', 'gswin32c.exe', 'gswin32c', 'gs.exe', 'gs'] as $name) {
            $candidates[] = $name;
        }

        foreach (array_unique($candidates) as $candidate) {
            if (empty($candidate)) {
                continue;
            }

            if (is_string($candidate) && is_file($candidate)) {
                return $candidate;
            }

            if (PHP_OS_FAMILY === 'Windows') {
                $command = 'where.exe ' . escapeshellarg($candidate) . ' 2>nul';
                exec($command, $output, $exitCode);

                if ($exitCode === 0 && !empty($output[0])) {
                    return trim($output[0]);
                }
            } else {
                $command = 'command -v ' . escapeshellarg($candidate) . ' 2>/dev/null';
                exec($command, $output, $exitCode);

                if ($exitCode === 0 && !empty($output[0])) {
                    return trim($output[0]);
                }
            }
        }

        return null;
    }

    /**
     * Normaliza el conteo lineal enviado por el lienzo del navegador.
     *
     * Regla acordada con el técnico:
     * - Cada grano completo entre cruces vale 1.
     * - El grano de cada extremo vale 0.5 (1.0 entre ambos extremos).
     * - El servidor vuelve a calcular conteos, suma y promedio; no confía en totales del cliente.
     */
    private function normalizarConteoGranos(?string $json): ?array
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        $datos = json_decode($json, true);
        if (!is_array($datos) || !isset($datos['lineas']) || !is_array($datos['lineas'])) {
            return null;
        }

        // Se limita el volumen de información para evitar cargas desproporcionadas en el JSON del reporte.
        $lineas = [];
        foreach (array_slice($datos['lineas'], 0, 50) as $indice => $linea) {
            if (!is_array($linea)) {
                continue;
            }
            $coordenadas = [];
            foreach (['x1', 'y1', 'x2', 'y2'] as $campo) {
                if (!isset($linea[$campo]) || !is_numeric($linea[$campo])) {
                    continue 2;
                }
                $coordenadas[$campo] = max(0, min(1, (float) $linea[$campo]));
            }
            if (hypot($coordenadas['x2'] - $coordenadas['x1'], $coordenadas['y2'] - $coordenadas['y1']) < 0.001) {
                continue;
            }

            // Cada marcador es una posición normalizada (0-1) sobre la trayectoria de la línea.
            $marcadores = array_values(array_unique(array_map(
                static fn ($valor) => round((float) $valor, 6),
                array_filter(
                    array_slice(is_array($linea['marcadores'] ?? null) ? $linea['marcadores'] : [], 0, 500),
                    static fn ($valor) => is_numeric($valor) && (float) $valor > 0.02 && (float) $valor < 0.98
                )
            )));
            sort($marcadores, SORT_NUMERIC);
            // Con N cruces existen N-1 granos completos entre límites, más los dos medios extremos.
            $cruces = count($marcadores);
            $completos = max(0, $cruces - 1);

            $lineas[] = array_merge([
                'id' => (int) ($linea['id'] ?? ($indice + 1)),
            ], $coordenadas, [
                'marcadores' => $marcadores,
                'cruces' => $cruces,
                'granos_completos' => $completos,
                'extremos_parciales' => 1.0,
                'conteo' => $completos + 1.0,
            ]);
        }

        // El resumen se deriva nuevamente de las líneas normalizadas.
        $suma = array_sum(array_column($lineas, 'conteo'));

        return [
            'version' => 1,
            'regla' => 'extremos_0.5_completos_1',
            'lineas' => $lineas,
            'resumen' => [
                'numero_lineas' => count($lineas),
                'suma' => round($suma, 3),
                'promedio' => count($lineas) > 0 ? round($suma / count($lineas), 3) : 0.0,
            ],
        ];
    }

    /**
     * Construye el texto compacto que ocupará el segundo espacio del anexo fotográfico.
     *
     * Se usa como respaldo para reportes antiguos que todavía no contienen una descripción
     * revisada desde Create/Edit; los reportes nuevos conservan el texto aprobado por el técnico.
     */
    private function construirTextoResultadosMetalograficos(array $analisis, array $conteo): string
    {
        $fase = ($analisis['fase_seleccionada'] ?? 'perlita') === 'ferrita'
            ? 'Ferrita / fase clara'
            : 'Perlita / fase oscura';

        $lineas = [
            'RESULTADOS DEL ANÁLISIS METALOGRÁFICO',
            'Archivo: ' . ($analisis['archivo_original'] ?? 'Sin nombre'),
            'Conversión: 8 bits',
            'Umbral: ' . ($analisis['umbral_minimo'] ?? 0) . '–' . ($analisis['umbral_maximo'] ?? 0),
            'Fase revisada: ' . $fase,
            'Perlita / fase oscura: ' . number_format((float) ($analisis['porcentaje_perlita'] ?? 0), 3) . ' %',
            'Ferrita / fase clara: ' . number_format((float) ($analisis['porcentaje_ferrita'] ?? 0), 3) . ' %',
            'Total verificado: 100.000 %',
            'Método: ' . ($analisis['metodo_medicion'] ?? 'ImageJ Area Fraction / Measure'),
        ];

        $lineasConteo = is_array($conteo['lineas'] ?? null) ? $conteo['lineas'] : [];
        if ($lineasConteo !== []) {
            $lineas[] = '';
            $lineas[] = 'CONTEO LINEAL DE GRANOS';
            $lineas[] = 'Regla: cada grano completo = 1; cada extremo = 0.5.';

            // Cada renglón conserva los datos auditables que el técnico confirmó en el contador.
            foreach ($lineasConteo as $indice => $linea) {
                $numero = (int) ($linea['id'] ?? ($indice + 1));
                $lineas[] = sprintf(
                    'L%d: cruces %d; completos %d; extremos 0.5 + 0.5; conteo %.1f.',
                    $numero,
                    (int) ($linea['cruces'] ?? 0),
                    (int) ($linea['granos_completos'] ?? 0),
                    (float) ($linea['conteo'] ?? 0)
                );
            }

            $resumen = is_array($conteo['resumen'] ?? null) ? $conteo['resumen'] : [];
            $lineas[] = sprintf(
                'Resumen: %d líneas; suma %.1f; promedio %.3f granos por línea.',
                (int) ($resumen['numero_lineas'] ?? count($lineasConteo)),
                (float) ($resumen['suma'] ?? 0),
                (float) ($resumen['promedio'] ?? 0)
            );
        } else {
            $lineas[] = '';
            $lineas[] = 'Conteo lineal de granos: sin líneas registradas.';
        }

        return implode("\n", $lineas);
    }

    /**
     * Agrega al PDF la micrografía y el cuadro de resultados sin duplicarlos en Fotos_Reporte.
     * Los espacios inferiores quedan libres para la futura imagen maestra y la foto de la pieza.
     */
    private function agregarAnalisisSeleccionadoAlPdf(array &$fotos, array $detallesGenerales): void
    {
        $analisis = $detallesGenerales['ANALISIS_IMAGEN'] ?? null;
        if (!is_array($analisis) || empty($analisis['usar_en_reporte'])) {
            return;
        }
        $layout = app(ServicioMetalografiaReporte::class)->normalizarLayoutAnalisis(
            $analisis['layout_reporte'] ?? []
        );

        $rutaPublica = (string) ($analisis['rutas']['original'] ?? '');
        $rutaFisica = $rutaPublica !== ''
            ? storage_path('app/public/' . ltrim(str_replace('storage/', '', $rutaPublica), '/'))
            : '';

        // Espacio 1: se reutiliza el archivo original conservado por Fiji; no se crea otra copia.
        if ($rutaFisica !== '' && File::exists($rutaFisica)) {
            $fotos[] = [
                'path' => $rutaFisica,
                'comment' => trim((string) ($analisis['comentario_imagen_reporte'] ?? '')) !== ''
                    ? (string) $analisis['comentario_imagen_reporte']
                    : 'FOTOMICROGRAFÍA ANALIZADA',
                'es_cuadro_texto' => 0,
                'una_hoja' => $layout['imagen']['posicion'] === 'pagina_completa' ? 1 : 0,
                'pagina' => $layout['imagen']['pagina'],
                'posicion' => $layout['imagen']['posicion'],
                'origen_automatico' => 'analisis_imagen_original',
            ];
        }

        // Espacio 2: muestra la redacción revisada; solo reportes antiguos recurren al generador.
        $fotos[] = [
            'path' => null,
            // El texto revisado en Create/Edit tiene prioridad; el generador queda como respaldo histórico.
            'comment' => app(ServicioMetalografiaReporte::class)->sinDescripcionConteoLineal(
                trim((string) ($analisis['descripcion_reporte'] ?? '')) !== ''
                ? (string) $analisis['descripcion_reporte']
                : $this->construirTextoResultadosMetalograficos(
                    $analisis,
                    is_array($detallesGenerales['CONTEO_GRANOS'] ?? null)
                        ? $detallesGenerales['CONTEO_GRANOS']
                        : []
                )
            ),
            'es_cuadro_texto' => 1,
            'una_hoja' => $layout['resultados']['posicion'] === 'pagina_completa' ? 1 : 0,
            'pagina' => $layout['resultados']['pagina'],
            'posicion' => $layout['resultados']['posicion'],
            'origen_automatico' => 'resultados_analisis_imagen',
        ];
    }

    /** Normaliza la página y el cuadrante de una foto para que el PDF reciba una distribución válida. */
    private function normalizeFotoLayout($pagina, $posicion, $index): array
    {
        $posicionesPermitidas = [
            'arriba_izquierda',
            'arriba_derecha',
            'abajo_izquierda',
            'abajo_derecha',
            'pagina_completa',
        ];
        $posicionesPredeterminadas = array_slice($posicionesPermitidas, 0, 4);
        $indice = max(0, (int) $index);
        $paginaNormalizada = max(1, (int) ($pagina ?: (intdiv($indice, 4) + 1)));
        $posicionNormalizada = in_array($posicion, $posicionesPermitidas, true)
            ? $posicion
            : $posicionesPredeterminadas[$indice % 4];

        return [
            'pagina' => $paginaNormalizada,
            'posicion' => $posicionNormalizada,
            'una_hoja' => $posicionNormalizada === 'pagina_completa' ? 1 : 0,
        ];
    }

    /** Stores the selected PDF slot when no grain pattern is available. */
    private function actualizarEspacioSinPatron(Request $request, array &$datosEquipo): void
    {
        $tieneControlSinPatron = $request->has('Patron_Grano.sin_patron');
        $tieneControlActivo = $request->has('Patron_Grano.activo');
        if (!$tieneControlSinPatron && !$tieneControlActivo) {
            return;
        }

        $sinPatron = $tieneControlSinPatron
            ? $request->boolean('Patron_Grano.sin_patron')
            : !$request->boolean('Patron_Grano.activo');

        if (!$sinPatron) {
            unset($datosEquipo['ESPACIO_SIN_PATRON']);
            return;
        }

        $layout = $this->normalizeFotoLayout(
            $request->input('Patron_Grano.layout.pagina', 1),
            $request->input('Patron_Grano.layout.posicion', 'abajo_izquierda'),
            2
        );
        $datosEquipo['ESPACIO_SIN_PATRON'] = [
            'pagina' => $layout['pagina'],
            'posicion' => $layout['posicion'],
            'comment' => (string) $request->input('Patron_Grano.descripcion', ''),
        ];
    }

    /** Conserva únicamente disparos existentes y permite trabajar con uno, dos o tres. */
    private function normalizarColumnasXrf(array $analysis, array $requestedColumns): array
    {
        $available = array_values(array_unique(array_map('intval', $analysis['columnas'] ?? [])));
        $requested = array_values(array_unique(array_map('intval', $requestedColumns)));
        $selected = array_values(array_intersect($requested, $available));

        if ($selected === []) {
            $selected = array_slice($available, 0, 3);
        }

        return array_slice($selected, 0, 3);
    }

    /** Procesa un solo PDF y calcula las tres columnas elegidas por el usuario. */
    public function extraerAnalisisPdf(
        Request $request,
        ServicioAnalisisColumnasPdfXrf $service,
        ServicioCapturaColumnasPdfXrf $captureService
    ) {
        $validated = $request->validate([
            'idnormas_im' => 'required|integer|exists:Normas_IM,idnormas_im',
            'Analisis_PDF' => 'required|file|mimes:pdf|max:10240',
            'XRF_Columnas' => 'nullable|array|min:1|max:3',
            'XRF_Columnas.*' => 'required_with:XRF_Columnas|integer|distinct|between:1,20',
        ]);
        $file = $request->file('Analisis_PDF');
        try {
            $analysis = $service->parseUploadedFile($file);
            if (empty($validated['XRF_Columnas'])) {
                return response()->json([
                    'archivo' => $file->getClientOriginalName(),
                    'paginas' => $analysis['paginas'] ?? null,
                    'columnas_disponibles' => $analysis['columnas'] ?? [],
                    'solo_deteccion' => true,
                ]);
            }
            $columnasSeleccionadas = $this->normalizarColumnasXrf($analysis, $validated['XRF_Columnas']);
            $results = $service->calculateForColumns($analysis, $columnasSeleccionadas);
            $capture = $captureService->generate(
                $file,
                $columnasSeleccionadas,
                true
            );
        } catch (\Throwable $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Analisis_PDF' => $exception->getMessage(),
            ]);
        }
        return response()->json([
            'archivo' => $file->getClientOriginalName(),
            'paginas' => $analysis['paginas'] ?? null,
            'columnas_disponibles' => $analysis['columnas'] ?? [],
            'columnas_seleccionadas' => $columnasSeleccionadas,
            'resultados' => $results,
            'captura' => $capture,
        ]);
    }

    /** Traduce los errores técnicos de lectura en errores de validación asociados al archivo correcto. */
    private function analizarPdfsXrf(array $archivos, ServicioAnalisisPdfXrf $service): array
    {
        $analisis = [];
        foreach ($archivos as $index => $archivo) {
            try {
                $analisis[] = $service->parseUploadedFile($archivo);
            } catch (\Throwable $exception) {
                Log::warning('No se pudo extraer el PDF XRF.', [
                    'archivo' => $archivo->getClientOriginalName(),
                    'error' => $exception->getMessage(),
                ]);

                throw \Illuminate\Validation\ValidationException::withMessages([
                    "Analisis_PDF.{$index}" => "No se pudo leer {$archivo->getClientOriginalName()}: {$exception->getMessage()}",
                ]);
            }
        }

        return $analisis;
    }

    /** Convierte una incompatibilidad de grado/norma en un mensaje visible junto al selector. */
    private function validarCompatibilidadXrf(
        array $analisis,
        string $nombreEspecificacion,
        string $variable,
        ServicioAnalisisPdfXrf $service
    ): void {
        try {
            $service->assertCompatibleWithNorm($analisis, $nombreEspecificacion, $variable);
        } catch (\RuntimeException $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Norma_IM.idnormas_im' => $exception->getMessage(),
            ]);
        }
    }

    /** Guarda los PDF originales y agrega su ruta pública a la copia histórica del análisis. */
    private function guardarPdfsXrf(
        array $archivos,
        array &$analisis,
        string $contrato,
        string $numeroReporte
    ): void {
        $contratoSeguro = Str::slug($contrato ?: 'sin-contrato');
        $reporteSeguro = Str::slug($numeroReporte ?: 'sin-reporte');
        $directorio = "public/Reportes/FOR_PIMP_04_02/{$contratoSeguro}/{$reporteSeguro}/Analisis_XRF";

        foreach ($archivos as $index => $archivo) {
            $base = Str::slug(pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'analisis-xrf';
            $nombre = $base . '-' . Str::lower(Str::random(8)) . '.pdf';
            $archivo->storeAs($directorio, $nombre);

            if (isset($analisis[$index])) {
                $analisis[$index]['ruta'] = str_replace('public/', 'storage/', $directorio) . '/' . $nombre;
            }
        }
    }

    /** Guarda el PDF único y su captura de tres columnas. */
    private function guardarArchivosColumnasXrf(
        UploadedFile $archivo,
        array &$normaIM,
        string $contrato,
        string $numeroReporte
    ): void {
        $contratoSeguro = Str::slug($contrato ?: 'sin-contrato');
        $reporteSeguro = Str::slug($numeroReporte ?: 'sin-reporte');
        $directorio = "public/Reportes/FOR_PIMP_04_02/{$contratoSeguro}/{$reporteSeguro}/Analisis_XRF";
        $base = Str::slug(pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'analisis-xrf';
        $nombrePdf = $base . '-' . Str::lower(Str::random(8)) . '.pdf';
        $dataUrl = (string) ($normaIM['Captura_XRF']['data_url'] ?? '');
        $binary = base64_decode((string) preg_replace('/^data:image\/png;base64,/', '', $dataUrl), true);
        if (!is_string($binary) || $binary === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Analisis_PDF' => 'No fue posible guardar la captura XRF.',
            ]);
        }

        $archivo->storeAs(substr($directorio, strlen('public/')), $nombrePdf, 'public');
        $normaIM['Analisis_PDF'][0]['ruta'] = str_replace('public/', 'storage/', $directorio) . '/' . $nombrePdf;
        $nombreCaptura = 'captura-columnas-' . implode('-', $normaIM['Columnas_Seleccionadas']) . '-' . Str::lower(Str::random(8)) . '.png';
        if (!Storage::disk('public')->put(substr($directorio, strlen('public/')) . "/{$nombreCaptura}", $binary)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Analisis_PDF' => 'No fue posible conservar el recorte XRF en el almacenamiento del reporte.',
            ]);
        }
        $normaIM['Captura_XRF']['ruta'] = str_replace('public/', 'storage/', $directorio) . '/' . $nombreCaptura;
        unset($normaIM['Captura_XRF']['data_url']);
    }

    /** Verifica la regla de dos imágenes por cada disparo marcado manualmente. */
    private function validarFotosDeDisparos(array $imagenes): void
    {
        $conteo = [1 => 0, 2 => 0, 3 => 0];
        foreach ($imagenes as $imagen) {
            if (empty($imagen['es_disparo'])) {
                continue;
            }

            $numero = (int) ($imagen['numero_disparo'] ?? 0);
            if (!isset($conteo[$numero])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'numero_disparo' => 'Selecciona a qué disparo pertenece cada imagen.',
                ]);
            }
            $conteo[$numero]++;
        }

        foreach ($conteo as $numero => $cantidad) {
            if ($cantidad !== 0 && $cantidad !== 2) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'numero_disparo' => "El {$numero}° disparo debe tener exactamente dos imágenes.",
                ]);
            }
        }
    }

    /** Combina imágenes nuevas y existentes antes de validar disparos durante Create y Edit. */
    private function validarDisparosDelRequest(Request $request): void
    {
        $imagesBase64 = $request->input('images_base64', []);
        $existingImages = $request->input('existing_images', []);
        $deletedImages = array_filter($request->input('deleted_images', []), static fn ($index) => $index !== '');
        $esDisparo = $request->input('es_disparo', []);
        $numeroDisparo = $request->input('numero_disparo', []);
        $imagenes = [];

        $indices = array_unique(array_merge(array_keys($imagesBase64), array_keys($existingImages)));
        foreach ($indices as $index) {
            if (in_array((string) $index, array_map('strval', $deletedImages), true)) {
                continue;
            }

            if (empty($imagesBase64[$index]) && empty($existingImages[$index])) {
                continue;
            }

            $imagenes[] = [
                'es_disparo' => !empty($esDisparo[$index]),
                'numero_disparo' => $numeroDisparo[$index] ?? null,
            ];
        }

        $this->validarFotosDeDisparos($imagenes);
    }

    /**
     * Valida en servidor que imágenes automáticas y fotografías manuales no
     * terminen en la misma celda aunque se manipule el formulario del navegador.
     */
    private function validarDistribucionFotosDelRequest(Request $request): void
    {
        $imagesBase64 = $request->input('images_base64', []);
        $existingImages = $request->input('existing_images', []);
        $fotoEsTexto = $request->input('foto_es_texto', []);
        $fotoPaginas = $request->input('foto_pagina', []);
        $fotoPosiciones = $request->input('foto_posicion', []);
        $esDisparo = $request->input('es_disparo', []);
        $eliminadas = array_map(
            'strval',
            array_filter($request->input('deleted_images', []), static fn ($indice) => $indice !== '')
        );

        $automaticas = [];
        if ($request->boolean('Analisis_Imagen_Usar_Reporte')
            && trim((string) $request->input('Analisis_Imagen_Token', '')) !== '') {
            $layoutAnalisis = app(ServicioMetalografiaReporte::class)->normalizarLayoutAnalisis(
                $request->input('Analisis_Reporte_Layout')
            );
            $automaticas[] = array_merge($layoutAnalisis['imagen'], ['etiqueta' => 'Imagen 1 — Micrografía']);
            $automaticas[] = array_merge($layoutAnalisis['resultados'], ['etiqueta' => 'Imagen 2 — Resultados']);
        }
        if ($request->boolean('Patron_Grano.activo') && (int) $request->input('Patron_Grano.id', 0) > 0) {
            $layoutPatron = $this->normalizeFotoLayout(
                $request->input('Patron_Grano.layout.pagina', 1),
                $request->input('Patron_Grano.layout.posicion', 'abajo_izquierda'),
                2
            );
            $automaticas[] = array_merge($layoutPatron, ['etiqueta' => 'Imagen de tamaño de grano']);
        } elseif (!$request->boolean('Patron_Grano.activo')) {
            $layoutSinPatron = $this->normalizeFotoLayout(
                $request->input('Patron_Grano.layout.pagina', 1),
                $request->input('Patron_Grano.layout.posicion', 'abajo_izquierda'),
                2
            );
            $automaticas[] = array_merge($layoutSinPatron, ['etiqueta' => 'Espacio sin patron de grano']);
        }

        $ocupadas = [];
        foreach ($automaticas as $automatica) {
            $pagina = (int) $automatica['pagina'];
            $posicion = (string) $automatica['posicion'];
            $ocupadas[$pagina] = $ocupadas[$pagina] ?? [];
            if (($posicion === 'pagina_completa' && $ocupadas[$pagina] !== [])
                || in_array('pagina_completa', $ocupadas[$pagina], true)
                || in_array($posicion, $ocupadas[$pagina], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'foto_posicion' => ($automatica['etiqueta'] ?? 'Un elemento automático') .
                        " repite una posición ocupada en la hoja {$pagina}.",
                ]);
            }
            $ocupadas[$pagina][] = $posicion;
        }

        $indices = array_unique(array_merge(
            array_keys($imagesBase64),
            array_keys($existingImages),
            array_keys($fotoEsTexto)
        ));
        foreach ($indices as $index) {
            if (in_array((string) $index, $eliminadas, true) || !empty($esDisparo[$index])) continue;

            $esExistente = array_key_exists($index, $existingImages);
            if (empty($imagesBase64[$index]) && !$esExistente && empty($fotoEsTexto[$index])) continue;

            $distribucion = $this->normalizeFotoLayout(
                $fotoPaginas[$index] ?? null,
                $fotoPosiciones[$index] ?? null,
                (int) $index
            );
            $pagina = $distribucion['pagina'];
            $posicion = $distribucion['posicion'];
            $ocupadas[$pagina] = $ocupadas[$pagina] ?? [];

            if (($posicion === 'pagina_completa' && $ocupadas[$pagina] !== [])
                || in_array('pagina_completa', $ocupadas[$pagina], true)
                || in_array($posicion, $ocupadas[$pagina], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'foto_posicion' => "La hoja {$pagina} ya tiene ocupada la posición " .
                        str_replace('_', ' ', $posicion) . '.',
                ]);
            }
            $ocupadas[$pagina][] = $posicion;
        }
    }

    /** Construye la copia histórica de norma, composición, promedios y PDF que conserva el reporte. */
    private function construirNormaIM(Request $request, ?array $normaHistorica = null): ?array
    {
        $referenciasQuimicas = $request->attributes->get('referencias_quimicas_0402', []);
        $idNorma = (int) $request->input('Norma_IM.idnormas_im', 0);
        if ($referenciasQuimicas) $idNorma = (int) $referenciasQuimicas[0]['idnormas_im'];
        if ($idNorma <= 0) {
            // La evidencia pertenece a la pieza, aunque se retiren las referencias del catálogo.
            return $normaHistorica ? array_intersect_key($normaHistorica, array_flip([
                'Analisis_PDF', 'Columnas_Seleccionadas', 'Captura_XRF', 'Resultados_XRF',
            ])) + ['Tabla' => []] : null;
        }

        $norma = Normas_IM::find($idNorma);
        if ($norma) {
            $nombreEspecificacion = $norma->Nombre_Espe;
            $variable = $norma->Variable;
            $observaciones = $norma->Observaciones;
            $seleccion = \App\Services\SeleccionComposicionIM::resolver($norma, $request, $normaHistorica);
            $variable = $seleccion['Variable'];
            $observaciones = $seleccion['Observaciones'];
            $filasCatalogo = $seleccion['Tabla'];
        } elseif (is_array($normaHistorica)
            && (int) ($normaHistorica['idnormas_im'] ?? 0) === $idNorma) {
            $nombreEspecificacion = $normaHistorica['Nombre_Espe'] ?? '';
            $variable = $normaHistorica['Variable'] ?? '';
            $observaciones = $normaHistorica['Observaciones'] ?? '';
            $filasCatalogo = $normaHistorica['Tabla'] ?? [];
        } else {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Norma_IM.idnormas_im' => 'La norma seleccionada ya no está disponible.',
            ]);
        }

        if ($request->attributes->has('referencias_quimicas_0402')) {
            $filasCatalogo = \App\Services\ComposicionesReferencias0402::filas($referenciasQuimicas);
        }
        $filasCatalogo = is_array($filasCatalogo) ? $filasCatalogo : [];
        $request->validate(['Norma_IM.Valores_Elementos' => 'nullable|array|max:200', 'Norma_IM.Valores_Elementos.*' => 'nullable|string|max:255']);
        $request->validate(['Norma_IM.Sumas_Manuales' => 'nullable|array|max:200', 'Norma_IM.Sumas_Manuales.*' => 'boolean']);
        $sumasManuales = (array) $request->input('Norma_IM.Sumas_Manuales', $normaHistorica['Sumas_Manuales'] ?? []);
        $valoresElementos = array_change_key_case((array) $request->input('Norma_IM.Valores_Elementos', $normaHistorica['Valores_Elementos'] ?? []), CASE_LOWER);
        $promedios = $request->input('Norma_IM.Promedio', []);
        $analisisPdf = is_array($normaHistorica['Analisis_PDF'] ?? null)
            ? $normaHistorica['Analisis_PDF'] : [];
        $columnasSeleccionadas = $normaHistorica['Columnas_Seleccionadas'] ?? [];
        $capturaXrf = $normaHistorica['Captura_XRF'] ?? [];
        $resultadosExtraidos = is_array($normaHistorica['Resultados_XRF'] ?? null) ? $normaHistorica['Resultados_XRF'] : [];
        $nuevoPdf = $request->hasFile('Analisis_PDF');
        $serviceColumnas = app(ServicioAnalisisColumnasPdfXrf::class);

        if ($nuevoPdf) {
            $columnasSolicitadas = array_values(array_unique(array_map('intval', $request->input('XRF_Columnas', []))));
            if (count($columnasSolicitadas) < 1 || count($columnasSolicitadas) > 3) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'XRF_Columnas' => 'Seleccione entre uno y tres disparos diferentes.',
                ]);
            }
            try {
                $archivo = $request->file('Analisis_PDF');
                $analisis = $serviceColumnas->parseUploadedFile($archivo);
                $columnasSeleccionadas = $this->normalizarColumnasXrf($analisis, $columnasSolicitadas);
                $resultadosExtraidos = $serviceColumnas->calculateForColumns($analisis, $columnasSeleccionadas);
                $capturaXrf = app(\App\Services\Procesamiento\ServicioArchivosProcesamiento::class)
                    ->capturaColumnasXrf($request, $archivo, $columnasSeleccionadas)
                    ?? app(ServicioCapturaColumnasPdfXrf::class)->generate(
                    $archivo,
                    $columnasSeleccionadas,
                    true
                );
                $analisisPdf = [$analisis];
            } catch (\Throwable $exception) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'Analisis_PDF' => $exception->getMessage(),
                ]);
            }
        }

        $historicas = [];
        foreach (($normaHistorica['Tabla'] ?? []) as $filaHistorica) {
            if (is_array($filaHistorica)) {
                $historicas[strtolower((string) ($filaHistorica['Elemento'] ?? ''))] = $filaHistorica;
            }
        }

        $filas = [];
        foreach ($filasCatalogo as $indice => $filaCatalogo) {
            if (!is_array($filaCatalogo)) {
                continue;
            }
            $elemento = (string) ($filaCatalogo['Elemento'] ?? '');
            $historica = $historicas[strtolower($elemento)] ?? [];
            $resultado = $resultadosExtraidos[$serviceColumnas->canonicalElement($elemento)] ?? null;
            if ($nuevoPdf) {
                $resuelto = $serviceColumnas->resolveAverage($resultado, (string) ($promedios[$indice] ?? ''));
                $promedio = $resuelto['promedio'];
                $origen = $resuelto['origen'];
            } elseif ($resultado !== null) {
                $resuelto = $serviceColumnas->resolveAverage($resultado, (string) ($promedios[$indice] ?? $historica['Promedio'] ?? ''));
                $promedio = $resuelto['promedio'];
                $origen = $resuelto['origen'];
            } elseif (($historica['Origen'] ?? '') === 'calculado' && empty($sumasManuales[trim($elemento)])) {
                $promedio = (string) ($historica['Promedio'] ?? '');
                $origen = 'calculado';
            } else {
                $promedio = trim((string) ($promedios[$indice] ?? ($historica['Promedio'] ?? ($filaCatalogo['Promedio'] ?? ''))));
                $origen = $promedio === '' ? 'pendiente_manual' : 'manual';
            }
            $filas[] = [
                'Elemento' => $elemento,
                'Promedio' => $promedio,
                'Composicion' => (string) ($filaCatalogo['Composicion'] ?? ''),
                'Referencias' => $filaCatalogo['Referencias'] ?? [],
                'Origen' => $origen,
                'Valores_Seleccionados' => $resultado['valores'] ?? ($historica['Valores_Seleccionados'] ?? []),
            ];
        }

        $filas = \App\Services\SumaElementos0402::completar($filas, $resultadosExtraidos, $valoresElementos, $sumasManuales);
        foreach ($filas as $fila) {
            if (preg_match('/^[A-Za-z]{1,2}$/', trim($fila['Elemento']))) $valoresElementos[strtolower(trim($fila['Elemento']))] = $fila['Promedio'];
        }

        return [
            'idnormas_im' => $idNorma,
            'configuracion' => $request->input('Norma_IM.configuracion') !== null && $request->input('Norma_IM.configuracion') !== '' ? (int) $request->input('Norma_IM.configuracion') : null,
            'Nombre_Espe' => $nombreEspecificacion,
            'Variable' => $variable,
            'Observaciones' => $observaciones,
            'Notas_Composicion' => $request->attributes->has('referencias_quimicas_0402')
                ? \App\Services\ComposicionesReferencias0402::notas($referenciasQuimicas) : ($normaHistorica['Notas_Composicion'] ?? []),
            'Tabla' => $filas,
            'Resultados_XRF' => $resultadosExtraidos,
            'Valores_Elementos' => $valoresElementos,
            'Sumas_Manuales' => $sumasManuales,
            'Analisis_PDF' => $analisisPdf,
            'Columnas_Seleccionadas' => array_values(array_map('intval', $columnasSeleccionadas)),
            'Captura_XRF' => is_array($capturaXrf) ? $capturaXrf : [],
        ];
    }

    /** Valida hasta diez lecturas y recalcula el promedio en servidor para no confiar en JavaScript. */
    /**
     * Detalles_Generales conserva solo lo administrativo. La técnica de 04_02 (norma con su PDF
     * único y recorte por columnas, patrón de grano, micrografía de Fiji y conteo lineal) viaja
     * en Juntas_Grupo_Re, igual que en el 06.
     */
    private function quitarTecnicaDeDetalles(array &$detalles): void
    {
        unset(
            $detalles['Norma_IM'],
            $detalles['PATRON_GRANO'],
            $detalles['ANALISIS_IMAGEN'],
            $detalles['CONTEO_GRANOS']
        );
    }

    private function guardarPromedioDureza(Request $request, array &$datosEquipo): void
    {
        $valoresRecibidos = $request->input('Datos_Equipo.VALORES_DUREZA', []);
        $valoresRecibidos = is_array($valoresRecibidos)
            ? array_slice(array_values($valoresRecibidos), 0, 10)
            : [];
        $valoresGuardados = [];
        $valoresNumericos = [];
        $todosSonGuiones = true;

        for ($index = 0; $index < 10; $index++) {
            $valor = trim((string) ($valoresRecibidos[$index] ?? ''));
            $valoresGuardados[] = $valor;
            $todosSonGuiones = $todosSonGuiones && preg_match('/^-+$/', $valor);

            // Vacio o guiones significa que la medicion no fue realizada.
            if ($valor === '' || preg_match('/^-+$/', $valor)) {
                continue;
            }

            $valorNormalizado = str_replace(',', '.', $valor);
            if (!preg_match('/^(?:\d+(?:\.\d*)?|\.\d+)$/', $valorNormalizado)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "Datos_Equipo.VALORES_DUREZA.{$index}" => 'Capture un valor numerico mayor o igual a cero, deje el campo vacio o utilice guiones.',
                ]);
            }

            $valoresNumericos[] = (float) $valorNormalizado;
        }

        $datosEquipo['VALORES_DUREZA'] = $valoresGuardados;
        $datosEquipo['PROMEDIO_DUREZA'] = empty($valoresNumericos)
            ? ($todosSonGuiones ? '---' : '')
            : (string) round(array_sum($valoresNumericos) / count($valoresNumericos), 0, PHP_ROUND_HALF_UP);
        $escala = strtoupper(trim((string) $request->input('Datos_Equipo.ESCALA_DUREZA', 'HBW')));
        $escala = $escala === '' ? 'HBW' : $escala;
        if ($valoresNumericos && !in_array($escala, ['HB', 'HBW'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Datos_Equipo.ESCALA_DUREZA' => 'En el formato 04_02 las lecturas deben estar en HB o HBW. No se convierten automáticamente otras escalas.',
            ]);
        }
        $datosEquipo['ESCALA_DUREZA'] = $escala;
        $datosEquipo['DUREZA_BRINELL'] = $datosEquipo['PROMEDIO_DUREZA'];
        app(\App\Services\ReferenciasMecanicasIM::class)->guardarConversionDureza($request, $datosEquipo);
        $datosEquipo['DESCRIPCION_MATERIAL'] = trim((string) $request->input('Detalles_Generales.Nombre_Pieza', ''));
    }

    public function coincidenciasMecanicas(Request $request)
    {
        return response()->json(['coincidencias' => app(\App\Services\CoincidenciasMecanicas0402::class)->catalogo(Normas_IM::all())]);
    }

    private function guardarReferenciasMecanicas(Request $request, array &$equipo): void
    {
        $request->validate(['Modo_Referencias_0402' => 'nullable|in:automatico,manual']);
        // Normaliza la opcion que controla las dos subcolumnas del PDF, incluso en edicion.
        $equipo['SEPARAR_NORMA_MTR'] = $request->boolean('Datos_Equipo.SEPARAR_NORMA_MTR');
        $request->validate([
            'Datos_Equipo.ETIQUETA_MTR_PDF' => 'nullable|string|max:60',
            'Datos_Equipo.ETIQUETA_NORMA_PDF' => 'nullable|string|max:60',
        ]);
        $equipo['ETIQUETA_MTR_PDF'] = trim((string) $request->input('Datos_Equipo.ETIQUETA_MTR_PDF', $equipo['ETIQUETA_MTR_PDF'] ?? 'MTR')) ?: 'MTR';
        $equipo['ETIQUETA_NORMA_PDF'] = trim((string) $request->input('Datos_Equipo.ETIQUETA_NORMA_PDF', $equipo['ETIQUETA_NORMA_PDF'] ?? 'Norma')) ?: 'Norma';
        $request->validate(['ETIQUETAS_REFERENCIAS_0402_JSON' => 'nullable|string|json|max:10000']);
        $etiquetasPdf = json_decode((string) $request->input('ETIQUETAS_REFERENCIAS_0402_JSON', '{}'), true) ?? [];
        if (!is_array($etiquetasPdf)) $etiquetasPdf = [];
        foreach ($etiquetasPdf as $etiquetaPdf) {
            if (!is_string($etiquetaPdf) || mb_strlen($etiquetaPdf) > 60) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ETIQUETAS_REFERENCIAS_0402_JSON' => 'Cada etiqueta de norma debe tener como máximo 60 caracteres.',
                ]);
            }
        }
        $equipo['ETIQUETAS_NORMAS_PDF'] = $etiquetasPdf;
        $equipo['MODO_REFERENCIAS_0402'] = $request->input('Modo_Referencias_0402', 'automatico');
        if ($equipo['MODO_REFERENCIAS_0402'] === 'manual') {
            $request->validate(['Referencias_Manuales_0402' => 'required|string|max:100000']);
            $equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] = app(\App\Services\ReferenciasManuales0402::class)->validar($request->input('Referencias_Manuales_0402'));
            foreach ($equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] as $referenciaManual) {
                $colorManual = strtolower((string) ($referenciaManual['color_referencia'] ?? ''));
                if ($colorManual !== '' && !preg_match('/^#[0-9a-f]{6}$/i', $colorManual)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'Referencias_Manuales_0402' => 'Elige un color disponible para cada norma del formato 04_02.',
                    ]);
                }
            }
            foreach ($equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] as $indice => &$referencia) {
                $referencia['etiqueta_pdf'] = trim((string) ($etiquetasPdf['manual:'.$indice] ?? '')) ?: ($indice === 0 ? $equipo['ETIQUETA_MTR_PDF'] : $equipo['ETIQUETA_NORMA_PDF']);
            }
            unset($referencia);
            foreach (['NORMA_REFERENCIA', 'DUREZA_BRINELL_MAX', 'RESISTENCIA_TENSION_MIN', 'RESISTENCIA_CEDENCIA_ESPECIFICADA', 'RESISTENCIA_TENSION_MAX'] as $campo) $equipo[$campo] = '';
            return;
        }
        $request->validate([
            'Referencias_Seleccionadas_0402' => 'nullable|string|max:10000',
            'Escalas_Referencias_0402' => 'nullable|array|max:100',
            'Escalas_Referencias_0402.*' => 'nullable|in:HB,HBW,HRC,HRB,HV',
            'Composiciones_Referencias_0402' => 'nullable|array|max:100',
            'Composiciones_Referencias_0402.*' => 'nullable|string|max:30',
            'Colores_Referencias_0402_JSON' => 'nullable|string|json|max:10000',
        ]);
        $equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] = \App\Services\SeleccionReferencias0402::filtrar(
            app(\App\Services\CoincidenciasMecanicas0402::class)->catalogo(Normas_IM::all()),
            $request->input('Referencias_Seleccionadas_0402', '[]') ?? '[]'
        );
        $paletaReferencias = ['#1565c0', '#283593', '#6a1b9a', '#8e24aa', '#111111', '#455a64', '#0277bd', '#1a237e', '#3949ab', '#9575cd', '#039be5'];
        $coloresSolicitados = json_decode((string) $request->input('Colores_Referencias_0402_JSON', '{}'), true) ?? [];
        if (!is_array($coloresSolicitados)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'Colores_Referencias_0402_JSON' => 'No se pudo leer la selección de colores de las normas.',
            ]);
        }
        foreach ($coloresSolicitados as $colorSolicitado) {
            if (!preg_match('/^#[0-9a-f]{6}$/i', (string) $colorSolicitado)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'Colores_Referencias_0402_JSON' => 'Elige un color disponible para cada norma seleccionada.',
                ]);
            }
        }
        foreach ($equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] as $indiceReferencia => &$referencia) {
            $clave = $referencia['idnormas_im'].':'.$referencia['fila'];
            $referencia['etiqueta_pdf'] = trim((string) ($etiquetasPdf[$clave] ?? '')) ?: ($indiceReferencia === 0 ? $equipo['ETIQUETA_MTR_PDF'] : $equipo['ETIQUETA_NORMA_PDF']);
            $referencia['color_referencia'] = $coloresSolicitados[$clave] ?? ($referencia['color_referencia'] ?? $paletaReferencias[$indiceReferencia % count($paletaReferencias)]);
            $escala = $request->input('Escalas_Referencias_0402', [])[$clave] ?? '';
            $referencia['escala_dureza'] = $escala;
            if ($escala && ($referencia['dureza_max'] ?? '') !== '') {
                $referencia['dureza_max'] = trim(preg_replace('/\b(?:HBW|HB|HRC|HRB|HV)\b/i', '', (string) $referencia['dureza_max'])).' '.$escala;
            }
        }
        unset($referencia);
        $equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] = \App\Services\ComposicionesReferencias0402::seleccionar(
            $equipo['NORMAS_REFERENCIA_COINCIDENCIAS'], $request->input('Composiciones_Referencias_0402', [])
        );
        $request->attributes->set('referencias_quimicas_0402', $equipo['NORMAS_REFERENCIA_COINCIDENCIAS']);
        foreach (['NORMA_REFERENCIA', 'DUREZA_BRINELL_MAX', 'RESISTENCIA_TENSION_MIN', 'RESISTENCIA_CEDENCIA_ESPECIFICADA', 'RESISTENCIA_TENSION_MAX'] as $campo) $equipo[$campo] = '';
    }

    /** El técnico del QR debe coincidir con el bloque de firmas realmente guardado. */
    private function tecnicoQrSeleccionado(Request $request): ?string
    {
        $numero = (int) $request->input('numFirmas', 1);
        $id = trim((string) $request->input("Firmas_Reportes{$numero}.ID_TECNICO", ''));
        return $id !== '' ? $id : null;
    }

    public function Datos_QR($datosParaCrearQR)
    {
        $Contrato = $datosParaCrearQR['Contrato'] ?? 'SinContrato';
        $No_Reporte = $datosParaCrearQR['No_Reporte'] ?? 'SinReporte';
        $token = $datosParaCrearQR['qr_token'] ?? null;
        $idProcedimiento = $datosParaCrearQR['idProcedimiento'] ?? null;
        $idTecnico = $datosParaCrearQR['ID_TECNICO'] ?? null;

        $idsConsumibles = array_filter([
            $datosParaCrearQR['idEquipo'] ?? null,
            $datosParaCrearQR['idEquipo1'] ?? null,
            $datosParaCrearQR['idSonda'] ?? null,
            $datosParaCrearQR['idBlock'] ?? null
        ]);

        /*
        |--------------------------------------------------------------------------
        | OBTENER FACTURAS Y CERTIFICADOS
        |--------------------------------------------------------------------------
        */

        $facturas = general_eyc::whereIn('idGeneral_EyC', $idsConsumibles)
            ->whereNotNull('Factura')
            ->pluck('Factura')
            ->toArray();

        $certificados = certificados::whereIn('idGeneral_EyC', $idsConsumibles)
            ->whereNotNull('Certificado_Actual')
            ->pluck('Certificado_Actual')
            ->toArray();

        // El QR de IM debe anexar los documentos de equipos y, cuando exista, el procedimiento usado.
        $procedimientos = $idProcedimiento
            ? Procedimiento::where('idProcedimiento', $idProcedimiento)
                ->whereNotNull('PDF')
                ->pluck('PDF')
                ->toArray()
            : [];

        // Adjuntar la documentación del técnico elegida para este servicio y procedimiento.
        $tecnicos = app(\App\Services\DocumentosUsuarioReporte::class)->rutas(
            $idTecnico ? Usuario::find($idTecnico) : null,
            $datosParaCrearQR['Documentos_Usuario'] ?? null,
            'FOR-PIMP-04/02',
            $idProcedimiento ? (int) $idProcedimiento : null
        );

        $todasLasRutas = array_values(array_merge($facturas, $certificados, $procedimientos, $tecnicos));

        /*
        |--------------------------------------------------------------------------
        | FILTRAR RUTAS INVALIDAS
        |--------------------------------------------------------------------------
        */

        $rutasInvalidas = ['EN ESPERA DE DATOS', 'ESPERA DE DATO', 'N/A'];

        $rutasValidas = array_filter($todasLasRutas, function ($ruta) use ($rutasInvalidas) {
            if (!$ruta) {
                return false;
            }

            return !in_array(trim(strtoupper($ruta)), $rutasInvalidas);
        });

        /*
        |--------------------------------------------------------------------------
        | DIRECTORIO TEMPORAL
        |--------------------------------------------------------------------------
        */

        // Los anexos del QR se reutilizan al corregir texto. Un cambio de equipo,
        // técnico, procedimiento o contenido de sus documentos genera otra firma.
        $cacheQr = app(\App\Services\CacheDocumentosQr0402::class);
        $documentosQr = array_map(fn ($ruta) => $this->resolvePdfPath($ruta) ?: (string) $ruta, array_values($rutasValidas));
        $firmaQr = $cacheQr->firma([$datosParaCrearQR, route('qr.reporte', ['token' => $token])], $documentosQr);
        if ($resultadoAnterior = $cacheQr->obtener($firmaQr)) return $resultadoAnterior;

        $directorioTemporal = storage_path("app/temp_pdfs/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}");

        if (!File::exists($directorioTemporal)) {
            File::makeDirectory($directorioTemporal, 0777, true);
        }

        $pdfsTemporales = [];

        /*
        |--------------------------------------------------------------------------
        | COPIAR PDFs TEMPORALES
        |--------------------------------------------------------------------------
        */

        foreach ($rutasValidas as $rutaPdf) {
            $rutaOriginal = $this->resolvePdfPath($rutaPdf);

            if (!$rutaOriginal || !File::exists($rutaOriginal)) {
                Log::warning('PDF no encontrado para anexar en QR 04_02', [
                    'rutaDb' => $rutaPdf,
                    'rutaOriginal' => $rutaOriginal,
                    'rutasProbadas' => $this->getPdfCandidatePaths($rutaPdf),
                ]);
                continue;
            }

            $nombreArchivo = basename($rutaOriginal);
            $rutaTemporal = $directorioTemporal . DIRECTORY_SEPARATOR . $nombreArchivo;

            File::copy($rutaOriginal, $rutaTemporal);
            $pdfsTemporales[] = $rutaTemporal;
        }

        /*
        |--------------------------------------------------------------------------
        | GENERAR TOKEN QR PUBLICO
        |--------------------------------------------------------------------------
        */

        $rutaPublicaPdf = route('qr.reporte', ['token' => $token]);
        $nombreQR = "QR_{$Contrato}_{$No_Reporte}.svg";
        $directorioQR = storage_path("app/public/Reportes/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}/QR_REPORTES");

        if (!File::exists($directorioQR)) {
            File::makeDirectory($directorioQR, 0777, true);
        }

        $rutaQrCompleta = $directorioQR . DIRECTORY_SEPARATOR . $nombreQR;

        \QrCode::format('svg')
            ->size(300)
            ->margin(0)
            ->generate($rutaPublicaPdf, $rutaQrCompleta);

        $rutaQrPublica = "storage/Reportes/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}/QR_REPORTES/" . $nombreQR;

        /*
        |--------------------------------------------------------------------------
        | VALIDAR PDFs
        |--------------------------------------------------------------------------
        */

        if (empty($pdfsTemporales)) {
            Log::warning('No hay PDFs válidos para unir.');

            return [
                'pdf' => null,
                'qr' => $rutaQrPublica
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | UNIR PDFs
        |--------------------------------------------------------------------------
        */

        $pdf = new Fpdi();
        $ghostscript = $this->detectGhostscriptBinary();
        $anexosCompletos = count($pdfsTemporales) === count($rutasValidas);

        foreach ($pdfsTemporales as $archivoPdf) {
            try {
                /*
                |--------------------------------------------------------------------------
                | HACER PDF COMPATIBLE CON FPDI
                |--------------------------------------------------------------------------
                */

                $archivoCompatible = str_replace('.pdf', '_compatible.pdf', $archivoPdf);
                $archivoParaImportar = $archivoPdf;

                if ($ghostscript) {
                    $comando =
                        escapeshellarg($ghostscript) . ' -sDEVICE=pdfwrite '
                        . '-dCompatibilityLevel=1.4 '
                        . '-dNOPAUSE '
                        . '-dQUIET '
                        . '-dBATCH '
                        . '-sOutputFile=' . escapeshellarg($archivoCompatible) . ' '
                        . escapeshellarg($archivoPdf);

                    exec($comando, $salidaGhostscript, $codigoGhostscript);

                    if ($codigoGhostscript === 0 && File::exists($archivoCompatible)) {
                        $archivoParaImportar = $archivoCompatible;
                    } else {
                        Log::warning('Ghostscript no pudo compatibilizar PDF 04_02; se intentara leer original.', [
                            'archivo' => $archivoPdf,
                            'codigo' => $codigoGhostscript,
                        ]);
                    }
                }

                $cantidadPaginas = $pdf->setSourceFile($archivoParaImportar);

                for ($pagina = 1; $pagina <= $cantidadPaginas; $pagina++) {
                    $template = $pdf->importPage($pagina);
                    $size = $pdf->getTemplateSize($template);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($template);
                }
            } catch (\Exception $e) {
                $anexosCompletos = false;
                Log::error('Error procesando PDF', [
                    'archivo' => $archivoPdf,
                    'error' => $e->getMessage()
                ]);
                continue;
            }
        }

        $directorioFinal = "Reportes/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}/";
        $rutaDirectorioFinal = storage_path("app/public/" . $directorioFinal);

        if (!File::exists($rutaDirectorioFinal)) {
            File::makeDirectory($rutaDirectorioFinal, 0777, true);
        }

        $nombreArchivoFinal = "QR_FOR_PIMP_04_02_{$Contrato}_{$No_Reporte}.pdf";
        $rutaPdfFinal = $rutaDirectorioFinal . $nombreArchivoFinal;

        $pdf->Output($rutaPdfFinal, 'F');

        File::deleteDirectory($directorioTemporal);

        $resultado = [
            'pdf' => "storage/" . $directorioFinal . $nombreArchivoFinal,
            'qr' => $rutaQrPublica
        ];
        // No conserva como vigente una unión que haya omitido anexos por error.
        if ($anexosCompletos) $cacheQr->guardar($firmaQr, $resultado);
        return $resultado;
    }


    public function OS_OC($datosParaCrearOS_OC)
    {
        $idPrueba_Aplica = $datosParaCrearOS_OC['idPrueba_Aplica'];
        $Cliente = $datosParaCrearOS_OC['Cliente'];
        $Lugar = $datosParaCrearOS_OC['Lugar'] ?? $datosParaCrearOS_OC['Instalacion'] ?? 'ESPERA DE DATOS';
        $Contrato= $datosParaCrearOS_OC['Contrato'];
        //$Contrato = trim(strtoupper($datosParaCrearOS_OC['Contrato']));
        $Proyecto = $datosParaCrearOS_OC['Proyecto'];
        $Material = $datosParaCrearOS_OC['Material'];
        $Isometrico_Plano = $datosParaCrearOS_OC['Isometrico_Plano'] ?? $datosParaCrearOS_OC['No_Isometrico'] ?? 'ESPERA DE DATOS';
        $ResultadosJuntas = $datosParaCrearOS_OC['ResultadosJuntas'];
        $idSolicitud = $datosParaCrearOS_OC['idSolicitud'];
        $idReportes = $datosParaCrearOS_OC['idReportes'];
        $EsperaDato = "ESPERA DE DATOS";

        $Orden_Servicio = new Orden_Servicio;
        $Orden_Servicio_Prueba = new Orden_Servicio_Prueba;
        $Firmantes_OS = new Firmantes_OS;
        $Grupo_Juntas_Detalles_OS = new Grupo_Juntas_Detalles_OS;
        $OC = new OC;
        $Detalles_OC = new detallesOC;
        $Lineal_Ideal = new Lineal_Ideal;

        $BusquedaCliente = clientes::where('Cliente', 'like', '%' . $Cliente . '%')->first();

        if ($BusquedaCliente) {
            $idCliente = $BusquedaCliente->idClientes; // O el campo que sea clave primaria
            //$nombreReal = $BusquedaCliente->Cliente; // Nombre exacto encontrado
            $BusquedaContratoOS = Orden_Servicio::where('Contrato', $Contrato)->first();

            if($BusquedaContratoOS)
            {
                $idOrdenServicio = $BusquedaContratoOS->idOrden_Servicio;
            } else{
            $Orden_Servicio->idClientes = $idCliente;
            $Orden_Servicio->Fecha = '2001/01/01';
            $Orden_Servicio->Lugar = $Lugar;
            $Orden_Servicio->Contrato = $Contrato;
            $Orden_Servicio->Proyecto_actividad = $Proyecto;
            $Orden_Servicio->Material = $Material;
            $Orden_Servicio->Plano_isometrico = $Isometrico_Plano;
            $Orden_Servicio->save();

            // Obtén el ID del registro recién creado
            $idOrdenServicio = $Orden_Servicio->idOrden_Servicio;

            $Orden_Servicio_Prueba->idOrden_Servicio = $idOrdenServicio;
            $Orden_Servicio_Prueba->idPrueba_Aplica = $idPrueba_Aplica;
            $Orden_Servicio_Prueba->save();

            $Firmantes_OS->idOrden_Servicio = $idOrdenServicio;
            $Firmantes_OS->Nombre_Cargo = '[]';
            $Firmantes_OS->save();

            $Grupo_Juntas_Detalles_OS->idOrden_Servicio = $idOrdenServicio;
            $Grupo_Juntas_Detalles_OS->Juntas_grupo = '[]';
            $Grupo_Juntas_Detalles_OS->save();

            }

            $BusquedaContratoOC = OC::where('Contrato', $Contrato)->first();

            if($BusquedaContratoOC)
            {
                $idOC = $BusquedaContratoOC->idOC;
            } else{
            $OC->Contrato = $Contrato;
            $OC->Num_OC = $EsperaDato;
            $OC->Requisicion = $EsperaDato;
            $OC->Proyecto = $Proyecto;
            $OC->idClientes = $idCliente;
            $OC->Lugar_trabajo = $EsperaDato;
            $OC->Fecha_Solicitud = '2001/01/01';
            $OC->Tipo_Servicio = $EsperaDato;
            $OC->Estatus = 'OC';
            $OC->OC_archivo = $EsperaDato;
            $OC->save();

            $idOC = $OC->idOC;
            $Detalles_OC->idOC = $idOC;
            $Detalles_OC->Detalles = '[]';
            $Detalles_OC->NumCotizacion = $EsperaDato;
            $Detalles_OC->SolicitudCliente = $EsperaDato;
            $Detalles_OC->Contacto = $EsperaDato;
            $Detalles_OC->Puesto = $EsperaDato;
            $Detalles_OC->Ciudad = $EsperaDato;
            $Detalles_OC->Telefono = $EsperaDato;
            $Detalles_OC->Correo = $EsperaDato;
            $Detalles_OC->Vigencia = $EsperaDato;
            $Detalles_OC->Notas = $EsperaDato;
            $Detalles_OC->Condiciones_pago = $EsperaDato;
            $Detalles_OC->Condiciones_generales = $EsperaDato;
 	        $Detalles_OC->save();
            }
            
            $Lineal_Ideal->idOC = $idOC;
            $Lineal_Ideal->idOrden_Servicio = $idOrdenServicio;
            $Lineal_Ideal->idSolicitud = $idSolicitud;
            $Lineal_Ideal->idReportes = $idReportes;
            $Lineal_Ideal->idEncuesta = null;
            $Lineal_Ideal->Estatus = 'CREADO';
            $Lineal_Ideal->save();

        } else {
            // Cliente no encontrado
            //$Cliente = "POR DEFINIR";
            //$Busqueda2Cliente = clientes::where('Cliente', $Cliente)->first();
            // Si no existe, crea el cliente "POR DEFINIR"
            //if (!$Busqueda2Cliente) {
                $NewCliente = new clientes();
                $NewCliente->Cliente = $Cliente;
                $NewCliente->RFC = $EsperaDato;
                $NewCliente->Telefono = $EsperaDato;
                $NewCliente->Correo = $EsperaDato;
                $NewCliente->Logo = $EsperaDato;
                $NewCliente->portal_token = (string) Str::uuid();
                $NewCliente->save();
            //}

            $BusquedaContratoOS = Orden_Servicio::where('Contrato', $Contrato)->first();

            if($BusquedaContratoOS)
            {
                $idOrdenServicio = $BusquedaContratoOS->idOrden_Servicio;
            } else{
            // Obtén el ID del cliente que se creo recientemente
            $idClientes = $NewCliente->idClientes;
            $Orden_Servicio->idClientes = $idClientes;
            $Orden_Servicio->Fecha = '2001/01/01';
            $Orden_Servicio->Lugar = $Lugar;
            $Orden_Servicio->Contrato = $Contrato;
            $Orden_Servicio->Proyecto_actividad = $Proyecto;
            $Orden_Servicio->Material = $Material;
            $Orden_Servicio->Plano_isometrico = $Isometrico_Plano;
            $Orden_Servicio->save();

            // Obtén el ID del registro recién creado
            $idOrdenServicio = $Orden_Servicio->idOrden_Servicio;

            $Orden_Servicio_Prueba->idOrden_Servicio = $idOrdenServicio;
            $Orden_Servicio_Prueba->idPrueba_Aplica = $idPrueba_Aplica;
            $Orden_Servicio_Prueba->save();

            $Firmantes_OS->idOrden_Servicio = $idOrdenServicio;
            $Firmantes_OS->Nombre_Cargo = '[]';
            $Firmantes_OS->save();

            $Grupo_Juntas_Detalles_OS->idOrden_Servicio = $idOrdenServicio;
            $Grupo_Juntas_Detalles_OS->Juntas_grupo = '[]';
            $Grupo_Juntas_Detalles_OS->save();

            }

            $BusquedaContratoOC = OC::where('Contrato', $Contrato)->first();

            if($BusquedaContratoOC)
            {
                $idOC = $BusquedaContratoOC->idOC;
            } else{
            $OC->Contrato = $Contrato;
            $OC->Num_OC = $EsperaDato;
            $OC->Requisicion = $EsperaDato;
            $OC->Proyecto = $Proyecto;
            $OC->idClientes = $idClientes;
            $OC->Lugar_trabajo = $EsperaDato;
            $OC->Fecha_Solicitud = '2001/01/01';
            $OC->Tipo_Servicio = $EsperaDato;
            $OC->Estatus = 'OC';
            $OC->OC_archivo = $EsperaDato;
            $OC->save();

            $idOC = $OC->idOC;
            $Detalles_OC->idOC = $idOC;
            $Detalles_OC->Detalles = '[]';
            $Detalles_OC->NumCotizacion = $EsperaDato;
            $Detalles_OC->SolicitudCliente = $EsperaDato;
            $Detalles_OC->Contacto = $EsperaDato;
            $Detalles_OC->Puesto = $EsperaDato;
            $Detalles_OC->Ciudad = $EsperaDato;
            $Detalles_OC->Telefono = $EsperaDato;
            $Detalles_OC->Correo = $EsperaDato;
            $Detalles_OC->Vigencia = $EsperaDato;
            $Detalles_OC->Notas = $EsperaDato;
            $Detalles_OC->Condiciones_pago = $EsperaDato;
            $Detalles_OC->Condiciones_generales = $EsperaDato;
 	        $Detalles_OC->save();
            }

            $Lineal_Ideal->idOC = $idOC;
            $Lineal_Ideal->idOrden_Servicio = $idOrdenServicio;
            $Lineal_Ideal->idSolicitud = $idSolicitud;
            $Lineal_Ideal->idReportes = $idReportes;
            $Lineal_Ideal->idEncuesta = null;
            $Lineal_Ideal->Estatus = 'CREADO';
            $Lineal_Ideal->save();
        }

    }

    public function FOR_PIMP_04_02_store(Request $request, ServicioAnalisisImagenImageJ $servicioImagen)
    {
        $request->validate(['Serie_Reportes.cantidad_planificada' => 'required|integer|min:1|max:999']);
        // Restaura el PDF de columnas procesado en cola cuando el FileList se perdio.
        app(\App\Services\Procesamiento\ServicioArchivosProcesamiento::class)->restaurarXrf($request);
        $Estatus = "CREADO";
        // Validar los Detalles_Generales
        $validatedData = $request->validate([
            /*DETALLES GENERALES */
            'Detalles_Generales' => 'required|array',  // Asegura que es un array
            'Detalles_Generales.Fecha' => 'nullable|date',
            'Detalles_Generales.No_Reporte' => 'nullable|string',
            'Detalles_Generales.Cliente' => 'nullable|string',
            'Detalles_Generales.Contrato' => 'nullable|string',
            'Detalles_Generales.Contrato_Reporte' => 'nullable|string|max:255',
            'Detalles_Generales.Proyecto' => 'nullable|string',
            'Detalles_Generales.Orden_Trabajo' => 'nullable|string',
            'Detalles_Generales.Folio' => 'nullable|string',
            'Detalles_Generales.Partida' => 'nullable|string',
            'Detalles_Generales.Instalacion' => 'nullable|string',
            'Detalles_Generales.No_Isometrico' => 'nullable|string',
            'Detalles_Generales.Nombre_Pieza' => 'nullable|string',
            'Detalles_Generales.Criterio_Evaluacion' => 'nullable|string',
            'Detalles_Generales.Accesorio' => 'nullable|string',
            'Detalles_Generales.Tuberia' => 'nullable|string',
            'Detalles_Generales.Estructural' => 'nullable|string',
            'Detalles_Generales.No_Isometrico_Plano' => 'nullable|string',
            'Detalles_Generales.Observaciones_Notas' => 'nullable|string',
            'Detalles_Generales.Material' => 'nullable|string',
            'Detalles_Generales.Trazabilidad' => 'nullable|string',
            'Detalles_Generales.Procedimiento' => 'nullable|string',
            'Detalles_Generales.idProcedimiento' => 'nullable|integer',
            'Detalles_Generales.idSolicitud' => 'nullable|string',
            'Detalles_Generales.Reporte_Firmado' => 'nullable|file|mimes:pdf|max:20480',
            'TieneCliente' => 'required|in:si,no',
            'ClienteSelect' => 'nullable|required_if:TieneCliente,si|string|max:255',
            'ClienteInput' => 'nullable|required_if:TieneCliente,no|string|max:255',
            'TieneContrato' => 'required|in:si,no',
            // Datos generados por los dos componentes de análisis de imagen.
            'Analisis_Imagen_Token' => 'nullable|uuid',
            'Analisis_Imagen_Usar_Reporte' => 'nullable|boolean',
            'Analisis_Reporte_Comentario_Imagen' => 'nullable|string|max:500',
            'Analisis_Reporte_Descripcion' => 'nullable|string|max:20000',
            'Analisis_Reporte_Layout' => 'nullable|array',
            'Analisis_Reporte_Layout.*.pagina' => 'nullable|integer|min:1|max:999',
            'Analisis_Reporte_Layout.*.posicion' => 'nullable|in:arriba_izquierda,arriba_derecha,abajo_izquierda,abajo_derecha,pagina_completa',
            'Conteo_Granos_JSON' => 'nullable|json|max:100000',
            
            /*DATOS DEL EQUIPO Y OBSERVACIONES*/
            'Datos_Equipo' => 'required|array',  // Asegura que es un array
            'Datos_Equipo.MARCA_EQUIPO' => 'nullable|string',
            'Datos_Equipo.MODELO_EQUIPO' => 'nullable|string',
            'Datos_Equipo.NS_EQUIPO' => 'nullable|string',
            'Datos_Equipo.ID_EQUIPO' => 'nullable|string',

            'Datos_Equipo.MARCA_EQUIPO1' => 'nullable|string',
            'Datos_Equipo.MODELO_EQUIPO1' => 'nullable|string',
            'Datos_Equipo.NS_EQUIPO1' => 'nullable|string',
            'Datos_Equipo.ID_EQUIPO1' => 'nullable|string',

            'Datos_Equipo.Observaciones' => 'nullable|string',
            'Datos_Equipo.ESCALA_DUREZA' => 'nullable|string|max:50',
            'Datos_Equipo.VALORES_DUREZA' => 'nullable|array|max:10',
            'Datos_Equipo.VALORES_DUREZA.*' => 'nullable|string|max:30',
            'Datos_Equipo.PROMEDIO_DUREZA' => 'nullable|string|max:30',
            'Datos_Equipo.DESCRIPCION_MATERIAL' => 'nullable|string|max:255',
            'Datos_Equipo.DUREZA_BRINELL' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_TENSION' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_CEDENCIA' => 'nullable|string|max:100',
            'Datos_Equipo.TAMANO_GRANO' => 'nullable|string|max:100',
            'Datos_Equipo.NORMA_REFERENCIA' => 'nullable|string|max:255',
            'Datos_Equipo.SEPARAR_NORMA_MTR' => 'nullable|boolean',
            'Datos_Equipo.MTR_REFERENCIA' => 'nullable|string|max:2000',
            'Datos_Equipo.NORMA_REFERENCIA_SPLIT' => 'nullable|string|max:2000',
            'Datos_Equipo.ETIQUETA_MTR_PDF' => 'nullable|string|max:60',
            'Datos_Equipo.ETIQUETA_NORMA_PDF' => 'nullable|string|max:60',
            'Datos_Equipo.DUREZA_BRINELL_MAX' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_TENSION_MIN' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_CEDENCIA_ESPECIFICADA' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_TENSION_MAX' => 'nullable|string|max:100',
            'Datos_Equipo.MATERIAL_PANO' => 'nullable|string|max:255',
            'Datos_Equipo.LIJAS_DESBASTE' => 'nullable|array|max:6',
            'Datos_Equipo.LIJAS_DESBASTE.*' => 'nullable|string|max:50',
            'Datos_Equipo.MATERIAL_ABRASIVO' => 'nullable|string|max:255',
            'Datos_Equipo.REACTIVO' => 'nullable|string|max:255',
            'Datos_Equipo.TIEMPO_ATAQUE' => 'nullable|string|max:100',
            'Datos_Equipo.FASES_PRESENTES' => 'nullable|string|max:1000',
            'Datos_Equipo.ESPECIFICACION_MATERIAL' => 'nullable|string|max:1000',
            'Datos_Equipo.Documentos_Usuario' => 'sometimes|array:cv_completo,cv_reporte,tipo_cv_reporte,certificados',
            'Datos_Equipo.Documentos_Usuario.cv_completo' => 'required_with:Datos_Equipo.Documentos_Usuario|boolean',
            'Datos_Equipo.Documentos_Usuario.cv_reporte' => 'required_with:Datos_Equipo.Documentos_Usuario|boolean',
            'Datos_Equipo.Documentos_Usuario.certificados' => 'required_with:Datos_Equipo.Documentos_Usuario|boolean',
            'Datos_Equipo.Documentos_Usuario.tipo_cv_reporte' => 'required_with:Datos_Equipo.Documentos_Usuario|in:general,servicio',
            'Datos_Equipo.QR_TOKEN' => 'nullable|string',
            'Datos_Equipo.QR_PDF' => 'nullable|string',
            'Datos_Equipo.PDF_UNIFICADO' => 'nullable|string',

            'Norma_IM' => 'nullable|array',
            'Norma_IM.idnormas_im' => 'nullable|required_with:Analisis_PDF|integer|exists:Normas_IM,idnormas_im',
            'Norma_IM.Promedio' => 'nullable|array',
            'Norma_IM.Promedio.*' => 'nullable|string|max:255',
            'Analisis_PDF' => 'nullable|file|mimes:pdf|max:10240',
            'XRF_Columnas' => 'nullable|required_with:Analisis_PDF|array|min:1|max:3',
            'XRF_Columnas.*' => 'required_with:Analisis_PDF|integer|distinct|between:1,20',
            'Patron_Grano' => 'nullable|array',
            'Patron_Grano.id' => 'nullable|required_if:Patron_Grano.activo,1|integer|min:1',
            'Patron_Grano.descripcion' => 'nullable|required_with:Patron_Grano.id|string|max:500',
            'Patron_Grano.activo' => 'nullable|boolean',
            'Patron_Grano.sin_patron' => 'nullable|boolean',
            'Patron_Grano.usar_version_catalogo' => 'nullable|boolean',
            'Patron_Grano.layout' => 'nullable|array',
            'Patron_Grano.layout.pagina' => 'nullable|integer|min:1|max:999',
            'Patron_Grano.layout.posicion' => 'nullable|in:arriba_izquierda,arriba_derecha,abajo_izquierda,abajo_derecha,pagina_completa',

            //Validar el campo NumFirmas
            'comments' => 'nullable|array',
            'comments.*' => 'nullable|string|max:5000',
            'foto_es_texto' => 'nullable|array',
            'foto_es_texto.*' => 'nullable|boolean',
            'foto_pagina' => 'nullable|array',
            'foto_pagina.*' => 'nullable|integer|min:1',
            'foto_posicion' => 'nullable|array',
            'foto_posicion.*' => 'nullable|in:arriba_izquierda,arriba_derecha,abajo_izquierda,abajo_derecha,pagina_completa',
            'es_disparo' => 'nullable|array',
            'es_disparo.*' => 'nullable|boolean',
            'numero_disparo' => 'nullable|array',
            'numero_disparo.*' => 'nullable|in:1,2,3',
            'numFirmas' => 'required|integer|in:1,2,3,4',

            /*1 FIRMAS */
            'Firmas_Reportes1' => 'required|array',  // Asegura que es un array

            'Firmas_Reportes1.Realizo' => 'nullable|string',
            'Firmas_Reportes1.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes1.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes1.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes1.EMPRESA_TECNICO' => 'nullable|string',

            /*2 FIRMAS */
            'Firmas_Reportes2' => 'required|array',  // Asegura que es un array
            'Firmas_Reportes2.Realizo' => 'nullable|string',
            'Firmas_Reportes2.Vobo1' => 'nullable|string',

            'Firmas_Reportes2.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.NOMBRE_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes2.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.PUESTO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes2.EMPRESA_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.EMPRESA_ENCARGADO' => 'nullable|string',

            /*3 FIRMAS */
            'Firmas_Reportes3' => 'required|array',  // Asegura que es un array
            'Firmas_Reportes3.Realizo' => 'nullable|string',
            'Firmas_Reportes3.Vobo1' => 'nullable|string',
            'Firmas_Reportes3.Vobo2' => 'nullable|string',

            'Firmas_Reportes3.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.NOMBRE_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.NOMBRE_2DO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes3.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.PUESTO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.PUESTO_2DO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes3.EMPRESA_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.EMPRESA_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.EMPRESA_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.NUMERO_FICHA' => 'nullable|string',

            /*4 FIRMAS */
            'Firmas_Reportes4' => 'required|array',  // Asegura que es un array
            'Firmas_Reportes4.Realizo' => 'nullable|string',
            'Firmas_Reportes4.Vobo1' => 'nullable|string',
            'Firmas_Reportes4.Vobo2' => 'nullable|string',
            'Firmas_Reportes4.Vobo3' => 'nullable|string',

            'Firmas_Reportes4.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_3RO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes4.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.PUESTO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.PUESTO_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.PUESTO_3RO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes4.EMPRESA_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.EMPRESA_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.EMPRESA_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.EMPRESA_3RO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.NUMERO_FICHA' => 'nullable|string',
        ]);

        // La validación considera juntas las imágenes automáticas y las fotografías manuales.
        $this->validarDistribucionFotosDelRequest($request);
        /*Detalles Generales y Datos del Equipo */
        $Reportes = new reporte();  // Modelo de la tabla donde guardas los datos
        $Grupo_Juntas_Detalles_Re = new Grupo_Juntas_Detalles_Re();  // Modelo de la tabla donde guardas los datos
        $Firmas_Reportes = new Firma_Reporte();  // Modelo de la tabla donde guardas los datos
        $Fotos_Reportes = new Fotos_Reporte();  // Modelo de la tabla donde guardas los datos
        $idPrueba_Aplica = $request->input('idPrueba_Aplica');

        $Reportes->idPrueba_Aplica = $idPrueba_Aplica;
        
        // ==========================
        // Lógica para manejar Cliente
        // ==========================
        if ($request->TieneCliente === 'si') {
            $validatedData['Detalles_Generales']['Cliente'] = $request->ClienteSelect;
        } else {
            $validatedData['Detalles_Generales']['Cliente'] = $request->ClienteInput;
        }
        // ==========================
        // Lógica para manejar Contrato
        // ==========================
        // Lógica para manejar el campo Contrato
        if ($request->TieneContrato === "no") {

            // Si el usuario alteró el valor o no llegó, se recalcula en backend
            $actual = $request->Detalles_Generales['Contrato'] ?? null;

            // Verificar que realmente tenga el formato correcto
            if (!$actual || !preg_match('/^AICO-INT-\d{4}$/', $actual)) {

                // Seguridad: volver a calcular el consecutivo
                $registros = reporte::orderBy('idReportes', 'DESC')->get();
                $ultimoNumero = 0;

                foreach ($registros as $r) {
                    $json = json_decode($r->Detalles_Generales, true);

                    if (!empty($json['Contrato']) && str_starts_with($json['Contrato'], 'AICO-INT-')) {
                        $n = intval(str_replace('AICO-INT-', '', $json['Contrato']));
                        if ($n > $ultimoNumero) $ultimoNumero = $n;
                        break;
                    }
                }

                $nuevo = "AICO-INT-" . str_pad($ultimoNumero + 1, 4, '0', STR_PAD_LEFT);

                $validatedData['Detalles_Generales']['Contrato'] = $nuevo;

            } else {
                // Si el frontend envió un contrato válido, se utiliza ese
                $validatedData['Detalles_Generales']['Contrato'] = $actual;
            }
        }

        $validatedData['Detalles_Generales'] = $this->contratoReporteCaracterizacion(
            $validatedData['Detalles_Generales']
        );

        // El servidor recalcula dureza y congela la norma/XRF dentro del JSON del reporte.
        $this->guardarPromedioDureza($request, $validatedData['Datos_Equipo']);
        $this->guardarReferenciasMecanicas($request, $validatedData['Datos_Equipo']);

        $normaIM = $this->construirNormaIM($request);
        if ($normaIM !== null) {
            // El PDF único alimenta el recorte por columnas elegido por el técnico.
            if ($request->hasFile('Analisis_PDF')) {
                $this->guardarArchivosColumnasXrf(
                    $request->file('Analisis_PDF'),
                    $normaIM,
                    (string) ($validatedData['Detalles_Generales']['Contrato'] ?? ''),
                    (string) ($validatedData['Detalles_Generales']['No_Reporte'] ?? '')
                );
            }
        }

        // La imagen 3 se copia al expediente antes de guardar para aislarla de futuras ediciones del catálogo.
        $servicioPatronGrano = app(ServicioPatronGranoReporte::class);
        $patronGrano = $servicioPatronGrano->construirHistorico(
            $request,
            'FOR_PIMP_04_02',
            (string) ($validatedData['Detalles_Generales']['Contrato'] ?? ''),
            (string) ($validatedData['Detalles_Generales']['No_Reporte'] ?? '')
        );

        if ($patronGrano !== null) {
            $validatedData['Datos_Equipo']['TAMANO_GRANO'] = $servicioPatronGrano->tamanoParaMaterial($patronGrano);
        }
        $this->actualizarEspacioSinPatron($request, $validatedData['Datos_Equipo']);

        // Adjunta únicamente un análisis previamente generado por el mismo usuario autenticado.
        $analisisImagen = null;
        if (!empty($validatedData['Analisis_Imagen_Token'])) {
            $analisisImagen = $servicioImagen->resolverParaReporte(
                $validatedData['Analisis_Imagen_Token'],
                (int) Auth::id()
            );
            // La decisión de incluirlo en el PDF pertenece al reporte, no al resultado global de Fiji.
            $analisisImagen['usar_en_reporte'] =
                !empty($validatedData['Analisis_Imagen_Usar_Reporte']);
            // Guarda el pie de fotografía de la Imagen 1 sin mezclarlo con los resultados de la Imagen 2.
            $analisisImagen['comentario_imagen_reporte'] =
                trim((string) ($validatedData['Analisis_Reporte_Comentario_Imagen'] ?? ''));
            // Se conserva exactamente el texto que el técnico revisó en la sección FOTOS.
            $analisisImagen['descripcion_reporte'] =
                trim((string) ($validatedData['Analisis_Reporte_Descripcion'] ?? ''));
            // Imagen 1 e Imagen 2 conservan la celda que el técnico eligió en FOTOS.
            $analisisImagen['layout_reporte'] =
                app(ServicioMetalografiaReporte::class)->normalizarLayoutAnalisis(
                    $validatedData['Analisis_Reporte_Layout'] ?? []
                );
        }

        // Líneas, cruces y resumen recalculado por el servidor.
        $conteoGranos = $this->normalizarConteoGranos($validatedData['Conteo_Granos_JSON'] ?? null);

        // La técnica no vive en Detalles_Generales: viaja en Juntas_Grupo_Re igual que en el 06.
        $this->quitarTecnicaDeDetalles($validatedData['Detalles_Generales']);

        // Guardar Detalles_Generales como JSON en la base de datos
        $Reportes->Detalles_Generales = json_encode($validatedData['Detalles_Generales']);
        // Guardar Datos_Equipo como JSON en la base de datos
        $Reportes->Datos_Equipo = json_encode($validatedData['Datos_Equipo']);

        $Reportes->Estatus = $Estatus; // Asignar el estatus

        // Guardar el registro en la base de datos   
        $Reportes->save();
        app(\App\Services\ServicioSerieReportes::class)->iniciar((int) $Reportes->idReportes, (int) $request->input('Serie_Reportes.cantidad_planificada'), \App\Services\ServicioSerieReportes::FORMATO_04_02);

        /*
        |--------------------------------------------------------------------------
        | DATOS PARA CREAR PDF + QR
        |--------------------------------------------------------------------------
        */

        $validatedData['Datos_Equipo']['QR_TOKEN'] = $validatedData['Datos_Equipo']['QR_TOKEN'] ?? (string) Str::uuid();

        $datosParaCrearQR = [
            'Contrato' => $validatedData['Detalles_Generales']['Contrato'] ?? null,
            'No_Reporte' => $validatedData['Detalles_Generales']['No_Reporte'] ?? null,
            'Documentos_Usuario' => $validatedData['Datos_Equipo']['Documentos_Usuario'] ?? null,
            'qr_token' => $validatedData['Datos_Equipo']['QR_TOKEN'],
            'idEquipo' => $validatedData['Datos_Equipo']['ID_EQUIPO'] ?? null,
            'idEquipo1' => $validatedData['Datos_Equipo']['ID_EQUIPO1'] ?? null,
            'idSonda' => $validatedData['Datos_Equipo']['ID_SONDA'] ?? null,
            'idBlock' => $validatedData['Datos_Equipo']['ID_BLOCK'] ?? null,
            // El técnico seleccionado permite anexar su CV al QR, igual que en PINS.
            'ID_TECNICO' => $this->tecnicoQrSeleccionado($request),
            'idProcedimiento' => $validatedData['Detalles_Generales']['idProcedimiento'] ?? null,
        ];

        /*
        |--------------------------------------------------------------------------
        | GENERAR PDF + QR
        |--------------------------------------------------------------------------
        */

        $resultadoQR = $this->Datos_QR($datosParaCrearQR);
        $validatedData['Datos_Equipo']['QR_PDF'] = $resultadoQR['qr'] ?? null;
        $validatedData['Datos_Equipo']['PDF_UNIFICADO'] = $resultadoQR['pdf'] ?? null;

        /*
        |--------------------------------------------------------------------------
        | GUARDAR RUTAS EN DATOS_EQUIPO
        |--------------------------------------------------------------------------
        */

        $Reportes->Datos_Equipo = json_encode($validatedData['Datos_Equipo']);
        $Reportes->save();
        
        // Obtener el idReportes del registro recién creado
        $idReportes = $Reportes->idReportes;
        $Grupo_Juntas_Detalles_Re->idReportes = $idReportes;

        $titulos_json = $request->input('titulos_data', '[]');
        $titulos = json_decode($titulos_json, true); // array asociativo
        $datosAgrupados = [];
        
        // 1. Procesar filas SIN título (si existen)
        $sinTituloKey = 'sin_titulo';
        $filasSinTitulo = $request->input("no.$sinTituloKey", []);
        //$longitudesSin = $request->input("Long_Inspecc.$sinTituloKey", []);
        $numFilasSin = count($filasSinTitulo);//agregar

        // cuántas filas debe tener cada bloque
        $maxFilasPorBloque = 21; //Agregar 1 + que en create y edit para que la longitud entre en el mismo bloque

        $bloques = []; //agregar
        $bloqueActual = [];//agregar
        $contador = 0;//agregar
        /*//agregar
        |--------------------------------------------------------------------------
        | FUNCIONES AUXILIARES
        |--------------------------------------------------------------------------
        */
        $cerrarBloque = function () use (&$bloques, &$bloqueActual, &$contador) {
            if (!empty($bloqueActual)) {
                $bloques[] = $bloqueActual;
                $bloqueActual = [];
                $contador = 0;
            }
        };

        $agregarElemento = function ($elemento) use (&$bloques, &$bloqueActual, &$contador, $maxFilasPorBloque) {
            if ($contador >= $maxFilasPorBloque) {
                $bloques[] = $bloqueActual;
                $bloqueActual = [];
                $contador = 0;
            }

            $bloqueActual[] = $elemento;
            $contador++;
        };


        /*Firmas */
        // Guardar las firmas
        $numFirmas = $request->input('numFirmas'); // Obtener el número de firmas seleccionadas
        
        if ($numFirmas == 1) {
            $validatedData['Firmas_Reportes1']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas_Reportes->Firmas = json_encode($validatedData['Firmas_Reportes1']);
        }
        else if ($numFirmas == 2) {
            $validatedData['Firmas_Reportes2']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas_Reportes->Firmas = json_encode($validatedData['Firmas_Reportes2']);
        }
        else if ($numFirmas == 3) {
            $validatedData['Firmas_Reportes3']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas_Reportes->Firmas = json_encode($validatedData['Firmas_Reportes3']);
        }
        else{
            $validatedData['Firmas_Reportes4']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas_Reportes->Firmas = json_encode($validatedData['Firmas_Reportes4']);
        }

        $Firmas_Reportes->idReportes = $idReportes;
        $Firmas_Reportes->save();

        /* Fotos, cuadros de texto, distribución manual y pares de imágenes de disparos. */
        $imagesBase64 = $request->input('images_base64', []);
        $esDisparo = $request->input('es_disparo', []);
        $numeroDisparo = $request->input('numero_disparo', []);
        $fotoPaginas = $request->input('foto_pagina', []);
        $fotoPosiciones = $request->input('foto_posicion', []);
        $fotoEsTexto = $request->input('foto_es_texto', []);
        $comentariosFoto = $request->input('comments', []);
        $hayElementosFoto = !empty(array_filter($imagesBase64)) || !empty(array_filter($fotoEsTexto));
        if($hayElementosFoto)
        {
        $imagenesGuardadas = []; // Para almacenar rutas de imágenes guardadas

        foreach ($imagesBase64 as $index => $base64Image) {
            $esCuadroTexto = !empty($fotoEsTexto[$index]);
            if (empty($base64Image) && !$esCuadroTexto) {
                continue;
            }

            $No_Reporte = $validatedData['Detalles_Generales']['No_Reporte'];
            $Contrato = $validatedData['Detalles_Generales']['Contrato'];

            // Decodificar Base64
            $rutaPublicaFoto = null;
            if (!$esCuadroTexto) {
            $image = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $base64Image));

            // Nombre único
            $imageName = 'imagen_' . time() . '_' . $index . '.png';

            $rutaCarpeta = "public/Reportes/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}/Fotos";

            Storage::put("{$rutaCarpeta}/{$imageName}", $image);
            $rutaPublicaFoto = "storage/Reportes/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}/Fotos/{$imageName}";
            }

            // Los disparos ignoran página completa; las fotos normales respetan el cuadrante elegido.
            $distribucionFoto = $this->normalizeFotoLayout(
                $fotoPaginas[$index] ?? null,
                $fotoPosiciones[$index] ?? null,
                $index
            );

            //Detalles Junta activado
            $detallesJunta = isset($request->detalles_junta_check[$index]) 
                                ? (bool)$request->detalles_junta_check[$index] 
                                : false;

            // Si detalles junta está activo, guardar datos
            $datosJunta = null;

            if ($detallesJunta) {
                $datosJunta = [
                    'junta' => $request->junta[$index] ?? null,
                    'no_indicacion' => $request->no_indicacion[$index] ?? null,
                    'tipo_indicacion' => $request->tipo_indicacion[$index] ?? null,
                    'longitud' => $request->longitud[$index] ?? null,
                    'profundidad' => $request->profundidad[$index] ?? null,
                    'nivel_referencia' => $request->nivel_referencia[$index] ?? null,
                    'distancia_nivel' => $request->distancia_nivel[$index] ?? null,
                    'direccion_sonda' => $request->direccion_sonda[$index] ?? null,
                    'recubrimiento' => $request->recubrimiento[$index] ?? null,
                ];
            }

            $imagenesGuardadas[] = [
                'ruta' => $rutaPublicaFoto,
                'comentario' => $comentariosFoto[$index] ?? null,
                'sin_fotografia' => $request->boolean("foto_sin_imagen.$index"),
                'es_cuadro_texto' => $esCuadroTexto ? 1 : 0,
                'una_hoja' => !empty($esDisparo[$index]) ? 0 : $distribucionFoto['una_hoja'],
                'pagina' => $distribucionFoto['pagina'],
                'posicion' => $distribucionFoto['posicion'],
                'es_disparo' => !empty($esDisparo[$index]) ? 1 : 0,
                'numero_disparo' => !empty($esDisparo[$index]) ? ($numeroDisparo[$index] ?? null) : null,
                'detalles_junta' => $detallesJunta,
                'datos_junta' => $datosJunta
            ];
        }

        $imagenesGuardadas = ServicioRegistrosFotos::deduplicar($imagenesGuardadas);

        // Convertir el array de fotos a JSON
        $Fotos = json_encode($imagenesGuardadas); 

        // Guardar en la base de datos
        $Fotos_Reportes->idReportes = $idReportes;
        $Fotos_Reportes->Fotos_Reportes = $Fotos;
        $Fotos_Reportes->save();
    }else{
        $imagenesGuardadas = [];
        $Fotos = json_encode($imagenesGuardadas);
        $Fotos = json_encode($imagenesGuardadas); 
        $Fotos_Reportes->idReportes = $idReportes;
        $Fotos_Reportes->Fotos_Reportes = $Fotos;
        $Fotos_Reportes->save();
    }

        // El grupo es la casa de la técnica del reporte (norma con su PDF único y recorte
        // por columnas, patrón de grano, micrografía y conteo). Debe existir antes de OS_OC
        // porque la orden de servicio copia su contenido.
        $Grupo_Juntas_Detalles_Re->Juntas_Grupo_Re = app(ServicioJuntasReporteIM::class)->armar(
            $bloques,
            $normaIM,
            $patronGrano,
            [
                'ANALISIS_IMAGEN' => $analisisImagen,
                'CONTEO_GRANOS' => $conteoGranos,
            ]
        );
        $Grupo_Juntas_Detalles_Re->save();

        $Cliente = $validatedData['Detalles_Generales']['Cliente'];
        $Instalacion = $validatedData['Detalles_Generales']['Instalacion'];
        $Contrato = $validatedData['Detalles_Generales']['Contrato'];
        $Proyecto = $validatedData['Detalles_Generales']['Proyecto'];
        $Material = $validatedData['Detalles_Generales']['Material'];
        $idSolicitud = $validatedData['Detalles_Generales']['idSolicitud'];
        $No_Isometrico = ($validatedData['Detalles_Generales']['No_Isometrico_Plano'] ?? '')
            ?: ($validatedData['Detalles_Generales']['No_Isometrico'] ?? '');

        $datosParaCrearOS_OC = [
            'idPrueba_Aplica' => $idPrueba_Aplica,
            'Cliente' => $Cliente,
            'Lugar' => $Instalacion,
            'Contrato' => $Contrato,
            'Proyecto' => $Proyecto,
            'Material' => $Material,
            'Isometrico_Plano' => $No_Isometrico,
            'ResultadosJuntas' => $Grupo_Juntas_Detalles_Re->Juntas_Grupo_Re,
            'idSolicitud' => $idSolicitud,
            'idReportes' => $idReportes,
            
        ];

        $this->OS_OC($datosParaCrearOS_OC);

        // Obtener el valor de 'Detalles_Generales.Contrato'
        $contratoSeleccionado = $validatedData['Detalles_Generales']['Contrato'];
        

        return redirect()->route('indexINS2', ['contratoSeleccionado' => $contratoSeleccionado, 'Proyecto' => $Proyecto]);
    }

    public function FOR_PIMP_04_02_update(Request $request, $id, ServicioAnalisisImagenImageJ $servicioImagen)
    {
        // El servicio valida UUID, propietario y estado antes de reconstruir el archivo.
        app(\App\Services\Procesamiento\ServicioArchivosProcesamiento::class)->restaurarXrf($request);
        $Estatus = "ACTUALIZADO";
        // Validar los Detalles_Generales
        $validatedData = $request->validate([
                        /*DETALLES GENERALES */
            'Detalles_Generales' => 'required|array',  // Asegura que es un array
            'Detalles_Generales.Fecha' => 'nullable|date',
            'Detalles_Generales.No_Reporte' => 'nullable|string',
            'Detalles_Generales.Cliente' => 'nullable|string',
            'Detalles_Generales.Contrato' => 'nullable|string',
            'Detalles_Generales.Contrato_Reporte' => 'nullable|string|max:255',
            'Detalles_Generales.Proyecto' => 'nullable|string',
            'Detalles_Generales.Orden_Trabajo' => 'nullable|string',
            'Detalles_Generales.Folio' => 'nullable|string',
            'Detalles_Generales.Partida' => 'nullable|string',
            'Detalles_Generales.Instalacion' => 'nullable|string',
            'Detalles_Generales.No_Isometrico' => 'nullable|string',
            'Detalles_Generales.Nombre_Pieza' => 'nullable|string',
            'Detalles_Generales.Criterio_Evaluacion' => 'nullable|string',
            'Detalles_Generales.Accesorio' => 'nullable|string',
            'Detalles_Generales.Tuberia' => 'nullable|string',
            'Detalles_Generales.Estructural' => 'nullable|string',
            'Detalles_Generales.No_Isometrico_Plano' => 'nullable|string',
            'Detalles_Generales.Observaciones_Notas' => 'nullable|string',
            'Detalles_Generales.Material' => 'nullable|string',
            'Detalles_Generales.Trazabilidad' => 'nullable|string',
            'Detalles_Generales.Procedimiento' => 'nullable|string',
            'Detalles_Generales.idProcedimiento' => 'nullable|integer',
            'Detalles_Generales.idSolicitud' => 'nullable|string',
            'Detalles_Generales.Reporte_Firmado' => 'nullable|file|mimes:pdf|max:20480',
            // Datos generados por los dos componentes de análisis de imagen.
            'Analisis_Imagen_Token' => 'nullable|uuid',
            'Analisis_Imagen_Usar_Reporte' => 'nullable|boolean',
            'Analisis_Reporte_Comentario_Imagen' => 'nullable|string|max:500',
            'Analisis_Reporte_Descripcion' => 'nullable|string|max:20000',
            'Analisis_Reporte_Layout' => 'nullable|array',
            'Analisis_Reporte_Layout.*.pagina' => 'nullable|integer|min:1|max:999',
            'Analisis_Reporte_Layout.*.posicion' => 'nullable|in:arriba_izquierda,arriba_derecha,abajo_izquierda,abajo_derecha,pagina_completa',
            'Conteo_Granos_JSON' => 'nullable|json|max:100000',
            
            /*DATOS DEL EQUIPO Y OBSERVACIONES*/
            'Datos_Equipo' => 'required|array',  // Asegura que es un array
            'Datos_Equipo.MARCA_EQUIPO' => 'nullable|string',
            'Datos_Equipo.MODELO_EQUIPO' => 'nullable|string',
            'Datos_Equipo.NS_EQUIPO' => 'nullable|string',
            'Datos_Equipo.ID_EQUIPO' => 'nullable|string',

            'Datos_Equipo.MARCA_EQUIPO1' => 'nullable|string',
            'Datos_Equipo.MODELO_EQUIPO1' => 'nullable|string',
            'Datos_Equipo.NS_EQUIPO1' => 'nullable|string',
            'Datos_Equipo.ID_EQUIPO1' => 'nullable|string',

            'Datos_Equipo.Observaciones' => 'nullable|string',
            'Datos_Equipo.ESCALA_DUREZA' => 'nullable|string|max:50',
            'Datos_Equipo.VALORES_DUREZA' => 'nullable|array|max:10',
            'Datos_Equipo.VALORES_DUREZA.*' => 'nullable|string|max:30',
            'Datos_Equipo.PROMEDIO_DUREZA' => 'nullable|string|max:30',
            'Datos_Equipo.DESCRIPCION_MATERIAL' => 'nullable|string|max:255',
            'Datos_Equipo.DUREZA_BRINELL' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_TENSION' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_CEDENCIA' => 'nullable|string|max:100',
            'Datos_Equipo.TAMANO_GRANO' => 'nullable|string|max:100',
            'Datos_Equipo.NORMA_REFERENCIA' => 'nullable|string|max:255',
            'Datos_Equipo.SEPARAR_NORMA_MTR' => 'nullable|boolean',
            'Datos_Equipo.MTR_REFERENCIA' => 'nullable|string|max:2000',
            'Datos_Equipo.NORMA_REFERENCIA_SPLIT' => 'nullable|string|max:2000',
            'Datos_Equipo.ETIQUETA_MTR_PDF' => 'nullable|string|max:60',
            'Datos_Equipo.ETIQUETA_NORMA_PDF' => 'nullable|string|max:60',
            'Datos_Equipo.DUREZA_BRINELL_MAX' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_TENSION_MIN' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_CEDENCIA_ESPECIFICADA' => 'nullable|string|max:100',
            'Datos_Equipo.RESISTENCIA_TENSION_MAX' => 'nullable|string|max:100',
            'Datos_Equipo.MATERIAL_PANO' => 'nullable|string|max:255',
            'Datos_Equipo.LIJAS_DESBASTE' => 'nullable|array|max:6',
            'Datos_Equipo.LIJAS_DESBASTE.*' => 'nullable|string|max:50',
            'Datos_Equipo.MATERIAL_ABRASIVO' => 'nullable|string|max:255',
            'Datos_Equipo.REACTIVO' => 'nullable|string|max:255',
            'Datos_Equipo.TIEMPO_ATAQUE' => 'nullable|string|max:100',
            'Datos_Equipo.FASES_PRESENTES' => 'nullable|string|max:1000',
            'Datos_Equipo.ESPECIFICACION_MATERIAL' => 'nullable|string|max:1000',
            'Datos_Equipo.Documentos_Usuario' => 'sometimes|array:cv_completo,cv_reporte,tipo_cv_reporte,certificados',
            'Datos_Equipo.Documentos_Usuario.cv_completo' => 'required_with:Datos_Equipo.Documentos_Usuario|boolean',
            'Datos_Equipo.Documentos_Usuario.cv_reporte' => 'required_with:Datos_Equipo.Documentos_Usuario|boolean',
            'Datos_Equipo.Documentos_Usuario.certificados' => 'required_with:Datos_Equipo.Documentos_Usuario|boolean',
            'Datos_Equipo.Documentos_Usuario.tipo_cv_reporte' => 'required_with:Datos_Equipo.Documentos_Usuario|in:general,servicio',
            'Datos_Equipo.QR_TOKEN' => 'nullable|string',
            'Datos_Equipo.QR_PDF' => 'nullable|string',
            'Datos_Equipo.PDF_UNIFICADO' => 'nullable|string',

            'Norma_IM' => 'nullable|array',
            'Norma_IM.idnormas_im' => 'nullable|required_with:Analisis_PDF|integer',
            'Norma_IM.Promedio' => 'nullable|array',
            'Norma_IM.Promedio.*' => 'nullable|string|max:255',
            'Analisis_PDF' => 'nullable|file|mimes:pdf|max:10240',
            'XRF_Columnas' => 'nullable|required_with:Analisis_PDF|array|min:1|max:3',
            'XRF_Columnas.*' => 'required_with:Analisis_PDF|integer|distinct|between:1,20',
            'Patron_Grano' => 'nullable|array',
            'Patron_Grano.id' => 'nullable|required_if:Patron_Grano.activo,1|integer|min:1',
            'Patron_Grano.descripcion' => 'nullable|required_with:Patron_Grano.id|string|max:500',
            'Patron_Grano.activo' => 'nullable|boolean',
            'Patron_Grano.sin_patron' => 'nullable|boolean',
            'Patron_Grano.usar_version_catalogo' => 'nullable|boolean',
            'Patron_Grano.layout' => 'nullable|array',
            'Patron_Grano.layout.pagina' => 'nullable|integer|min:1|max:999',
            'Patron_Grano.layout.posicion' => 'nullable|in:arriba_izquierda,arriba_derecha,abajo_izquierda,abajo_derecha,pagina_completa',
            //Validar el campo NumFirmas
            'comments' => 'nullable|array',
            'comments.*' => 'nullable|string|max:5000',
            'foto_es_texto' => 'nullable|array',
            'foto_es_texto.*' => 'nullable|boolean',
            'foto_pagina' => 'nullable|array',
            'foto_pagina.*' => 'nullable|integer|min:1',
            'foto_posicion' => 'nullable|array',
            'foto_posicion.*' => 'nullable|in:arriba_izquierda,arriba_derecha,abajo_izquierda,abajo_derecha,pagina_completa',
            'es_disparo' => 'nullable|array',
            'es_disparo.*' => 'nullable|boolean',
            'numero_disparo' => 'nullable|array',
            'numero_disparo.*' => 'nullable|in:1,2,3',
            'numFirmas' => 'required|integer|in:1,2,3,4',

            /*1 FIRMAS */
            'Firmas_Reportes1' => 'required|array',  // Asegura que es un array

            'Firmas_Reportes1.Realizo' => 'nullable|string',
            'Firmas_Reportes1.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes1.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes1.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes1.EMPRESA_TECNICO' => 'nullable|string',

            /*2 FIRMAS */
            'Firmas_Reportes2' => 'required|array',  // Asegura que es un array
            'Firmas_Reportes2.Realizo' => 'nullable|string',
            'Firmas_Reportes2.Vobo1' => 'nullable|string',

            'Firmas_Reportes2.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.NOMBRE_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes2.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.PUESTO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes2.EMPRESA_TECNICO' => 'nullable|string',
            'Firmas_Reportes2.EMPRESA_ENCARGADO' => 'nullable|string',

            /*3 FIRMAS */
            'Firmas_Reportes3' => 'required|array',  // Asegura que es un array
            'Firmas_Reportes3.Realizo' => 'nullable|string',
            'Firmas_Reportes3.Vobo1' => 'nullable|string',
            'Firmas_Reportes3.Vobo2' => 'nullable|string',

            'Firmas_Reportes3.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.NOMBRE_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.NOMBRE_2DO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes3.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.PUESTO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.PUESTO_2DO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes3.EMPRESA_TECNICO' => 'nullable|string',
            'Firmas_Reportes3.EMPRESA_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.EMPRESA_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes3.NUMERO_FICHA' => 'nullable|string',

            /*4 FIRMAS */
            'Firmas_Reportes4' => 'required|array',  // Asegura que es un array
            'Firmas_Reportes4.Realizo' => 'nullable|string',
            'Firmas_Reportes4.Vobo1' => 'nullable|string',
            'Firmas_Reportes4.Vobo2' => 'nullable|string',
            'Firmas_Reportes4.Vobo3' => 'nullable|string',

            'Firmas_Reportes4.ID_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.NOMBRE_3RO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes4.CARGO_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.PUESTO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.PUESTO_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.PUESTO_3RO_ENCARGADO' => 'nullable|string',

            'Firmas_Reportes4.EMPRESA_TECNICO' => 'nullable|string',
            'Firmas_Reportes4.EMPRESA_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.EMPRESA_2DO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.EMPRESA_3RO_ENCARGADO' => 'nullable|string',
            'Firmas_Reportes4.NUMERO_FICHA' => 'nullable|string',
        ]);

        // Valida el resultado final antes de eliminar o reemplazar archivos existentes.
        $this->validarDistribucionFotosDelRequest($request);
        $detallesRequest = $request->input('Detalles_Generales', []);
        $validatedData['Detalles_Generales']['Codigo_Diseno'] = $validatedData['Detalles_Generales']['Codigo_Diseno']
            ?? $detallesRequest['Codigo_Diseno']
            ?? null;
        // Encontrar el Reporte, Fotos_Reportes, Firmas_Reportes, Grupo_Juntas_Detalles_Re para actualizar los datos en la base de datos
        $Reporte = reporte::where('idReportes',$id)->first();
        $Grupo_Juntas_Detalles_Re = Grupo_Juntas_Detalles_Re::where('idReportes',$id)->first();
        $Firmas = Firma_Reporte::firstOrNew(['idReportes' => $id]);
        $Fotos_Reportes = Fotos_Reporte::where('idReportes',$id)->first();

        // Obtener el valor de 'Detalles_Generales.Contrato'
        $Contrato = $validatedData['Detalles_Generales']['Contrato'];
        $No_Reporte = $validatedData['Detalles_Generales']['No_Reporte'];
        // 1. Obtener los detalles actuales que ya están en la base de datos
        $request->validate(['Serie_Reportes.cantidad_planificada' => 'nullable|integer|min:1|max:999', 'Serie_Reportes.nueva_cantidad' => 'nullable|integer|min:1|max:999']);
        $series = app(\App\Services\ServicioSerieReportes::class);
        $serie = $series->obtener((int) $id);
        if (!$serie) {
            $series->iniciar((int) $id, (int) $request->input('Serie_Reportes.cantidad_planificada', 1), \App\Services\ServicioSerieReportes::FORMATO_04_02);
        } elseif ($request->filled('Serie_Reportes.nueva_cantidad')) {
            $cantidad = (int) $request->input('Serie_Reportes.nueva_cantidad');
            if ($cantidad <= $serie->cantidad_planificada) throw \Illuminate\Validation\ValidationException::withMessages(['Serie_Reportes.nueva_cantidad' => 'El nuevo total debe ser mayor que el actual.']);
            $series->actualizarCantidad((int) $id, $cantidad);
        }
        $Reporte->refresh();
        $detallesActuales = json_decode($Reporte->Detalles_Generales, true) ?? [];
        $datosEquipoActuales = json_decode($Reporte->Datos_Equipo, true) ?? [];
        // La técnica guardada vive en Juntas_Grupo_Re; Detalles_Generales solo sirve de respaldo
        // para los reportes anteriores a la separación.
        $servicioJuntas = app(ServicioJuntasReporteIM::class);
        $juntasActuales = $servicioJuntas->normalizar(
            $Grupo_Juntas_Detalles_Re?->Juntas_Grupo_Re,
            $detallesActuales
        );
        $normaHistorica = $juntasActuales['Norma_IM'];
        $patronHistorico = $juntasActuales['Patron_Grano'];
        $analisisImagen = $juntasActuales['ANALISIS_IMAGEN'];
        $conteoGranos = $juntasActuales['CONTEO_GRANOS'];

        if ($request->hasFile('Detalles_Generales.Reporte_Firmado')) {
            
            // 1. ELIMINAR ARCHIVO ANTERIOR (si existe)
            if (!empty($detallesActuales['Reporte_Firmado'])) {
                // Convertimos la ruta de la base de datos (storage/...) de vuelta a la ruta del disco (public/...)
                $archivoViejo = str_replace('storage/', 'public/', $detallesActuales['Reporte_Firmado']);
                
                if (Storage::exists($archivoViejo)) {
                    Storage::delete($archivoViejo);
                }
            }

            // 2. PROCESAR NUEVO ARCHIVO
            $file = $request->file('Detalles_Generales.Reporte_Firmado');
            $rutaBase = "public/Reportes/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}/Reporte_Firmado";
            $nombreArchivo = 'Reporte_Firmado_' . $No_Reporte . '_' . time() . '.pdf';
            
            $file->storeAs($rutaBase, $nombreArchivo);

            $rutaPublica = str_replace('public/', 'storage/', $rutaBase) . '/' . $nombreArchivo;
            $validatedData['Detalles_Generales']['Reporte_Firmado'] = $rutaPublica;

        } else {
            $validatedData['Detalles_Generales']['Reporte_Firmado'] = $detallesActuales['Reporte_Firmado'] ?? null;
        }

        // Conservar cualquier informacion previa que no venga en el formulario de edicion.
        $validatedData['Detalles_Generales'] = array_merge($detallesActuales, $validatedData['Detalles_Generales']);
        $validatedData['Detalles_Generales'] = $this->contratoReporteCaracterizacion(
            $validatedData['Detalles_Generales']
        );
        $validatedData['Datos_Equipo'] = array_merge($datosEquipoActuales, $validatedData['Datos_Equipo']);

        // Recalcula valores derivados y actualiza la copia histórica seleccionada por el usuario.
        $this->guardarPromedioDureza($request, $validatedData['Datos_Equipo']);
        $this->guardarReferenciasMecanicas($request, $validatedData['Datos_Equipo']);

        $normaIM = $this->construirNormaIM($request, $normaHistorica) ?? $normaHistorica;
        if ($normaIM !== null) {
            if ($request->hasFile('Analisis_PDF')) {
                $this->guardarArchivosColumnasXrf(
                    $request->file('Analisis_PDF'),
                    $normaIM,
                    (string) ($validatedData['Detalles_Generales']['Contrato'] ?? ''),
                    (string) ($validatedData['Detalles_Generales']['No_Reporte'] ?? '')
                );
            }
        }

        $rutaPatronAnterior = (string) ($patronHistorico['ruta_imagen'] ?? '');
        // Mantiene la copia anterior si el usuario no cambia de patrón; una selección diferente genera otra copia.
        $servicioPatronGrano = app(ServicioPatronGranoReporte::class);
        $patronGrano = $servicioPatronGrano->construirHistorico(
            $request,
            'FOR_PIMP_04_02',
            (string) ($validatedData['Detalles_Generales']['Contrato'] ?? ''),
            (string) ($validatedData['Detalles_Generales']['No_Reporte'] ?? ''),
            $patronHistorico
        );
        // Una baja explicita no debe recuperar el patron anterior. Formularios antiguos
        // que no envian este control conservan su historico.
        if (!$request->has('Patron_Grano.activo')) {
            $patronGrano = $patronHistorico;
        }
        if ($patronGrano !== null) {
            $validatedData['Datos_Equipo']['TAMANO_GRANO'] = $servicioPatronGrano->tamanoParaMaterial($patronGrano);
        } elseif ($patronHistorico !== null && $request->has('Patron_Grano.activo')) {
            $validatedData['Datos_Equipo']['TAMANO_GRANO'] = '---';
        }
        $this->actualizarEspacioSinPatron($request, $validatedData['Datos_Equipo']);

        // Un token nuevo reemplaza el análisis anterior; si no llega, se conserva el histórico.
        if (!empty($validatedData['Analisis_Imagen_Token'])) {
            $analisisImagen = $servicioImagen->resolverParaReporte(
                $validatedData['Analisis_Imagen_Token'],
                (int) Auth::id(),
                is_array($analisisImagen) ? $analisisImagen : null
            );
        }
        // En Edit también se permite activar o retirar del PDF el análisis previamente guardado.
        if (is_array($analisisImagen)) {
            $analisisImagen['usar_en_reporte'] =
                !empty($validatedData['Analisis_Imagen_Usar_Reporte']);
            // Edit conserva o corrige el pie de fotografía sin volver a ejecutar Fiji.
            $analisisImagen['comentario_imagen_reporte'] =
                trim((string) ($validatedData['Analisis_Reporte_Comentario_Imagen'] ?? ''));
            // Edit permite corregir la redacción sin volver a ejecutar Fiji ni subir la micrografía.
            $analisisImagen['descripcion_reporte'] =
                trim((string) ($validatedData['Analisis_Reporte_Descripcion'] ?? ''));
            // Edit actualiza solamente la distribución seleccionada, sin volver a ejecutar Fiji.
            $analisisImagen['layout_reporte'] =
                app(ServicioMetalografiaReporte::class)->normalizarLayoutAnalisis(
                    $validatedData['Analisis_Reporte_Layout'] ?? []
                );
        }
        // Recalcula y sustituye el conteo solamente cuando el componente envía JSON válido.
        $conteoGranos = $this->normalizarConteoGranos($validatedData['Conteo_Granos_JSON'] ?? null)
            ?? $conteoGranos;

        // array_merge reinyectó la técnica del reporte anterior: vuelve a salir de Detalles_Generales.
        $this->quitarTecnicaDeDetalles($validatedData['Detalles_Generales']);
        
        $validatedData['Datos_Equipo']['ID_EQUIPO'] = $validatedData['Datos_Equipo']['ID_EQUIPO'] ?? ($datosEquipoActuales['ID_EQUIPO'] ?? null);
        $validatedData['Datos_Equipo']['ID_EQUIPO1'] = $validatedData['Datos_Equipo']['ID_EQUIPO1'] ?? ($datosEquipoActuales['ID_EQUIPO1'] ?? null);
        $validatedData['Datos_Equipo']['ID_SONDA'] = $validatedData['Datos_Equipo']['ID_SONDA'] ?? ($datosEquipoActuales['ID_SONDA'] ?? null);
        $validatedData['Datos_Equipo']['ID_BLOCK'] = $validatedData['Datos_Equipo']['ID_BLOCK'] ?? ($datosEquipoActuales['ID_BLOCK'] ?? null);
        $validatedData['Datos_Equipo']['QR_TOKEN'] = $validatedData['Datos_Equipo']['QR_TOKEN'] ?? ($datosEquipoActuales['QR_TOKEN'] ?? (string) Str::uuid());

        $datosParaCrearQR = [
            'Contrato' => $validatedData['Detalles_Generales']['Contrato'] ?? null,
            'No_Reporte' => $validatedData['Detalles_Generales']['No_Reporte'] ?? null,
            'Documentos_Usuario' => $validatedData['Datos_Equipo']['Documentos_Usuario'] ?? null,
            'qr_token' => $validatedData['Datos_Equipo']['QR_TOKEN'],
            'idEquipo' => $validatedData['Datos_Equipo']['ID_EQUIPO'] ?? null,
            'idEquipo1' => $validatedData['Datos_Equipo']['ID_EQUIPO1'] ?? null,
            'idSonda' => $validatedData['Datos_Equipo']['ID_SONDA'] ?? null,
            'idBlock' => $validatedData['Datos_Equipo']['ID_BLOCK'] ?? null,
            // El técnico seleccionado permite anexar su CV al QR, igual que en PINS.
            'ID_TECNICO' => $this->tecnicoQrSeleccionado($request),
            'idProcedimiento' => $validatedData['Detalles_Generales']['idProcedimiento'] ?? null,
        ];

        $resultadoQR = $this->Datos_QR($datosParaCrearQR);
        $validatedData['Datos_Equipo']['QR_PDF'] = $resultadoQR['qr'] ?? ($datosEquipoActuales['QR_PDF'] ?? null);
        // Un resultado null significa que ya no hay anexos; no debe revivir el PDF anterior.
        $validatedData['Datos_Equipo']['PDF_UNIFICADO'] = $resultadoQR['pdf'] ?? null;

        // Actualiza los detalles generales como JSON en la base de datos
        $Reporte->update([
            'Detalles_Generales' => json_encode($validatedData['Detalles_Generales']),
            'Datos_Equipo' => json_encode($validatedData['Datos_Equipo']) 
        ]);

        // La baja de la copia sustituida ocurre después de confirmar la actualización del reporte.
        $rutaPatronNueva = (string) ($patronGrano['ruta_imagen'] ?? '');
        $servicioPatronGrano->eliminarCopiaSustituida($rutaPatronAnterior, $rutaPatronNueva);

        $titulos_json = $request->input('titulos_data', '[]');
        //dd($titulos_json);
        $titulos = json_decode($titulos_json, true); // array asociativo
        $datosAgrupados = [];
        
        // 1. Procesar filas SIN título (si existen)
        $sinTituloKey = 'sin_titulo';
        $filasSinTitulo = $request->input("no.$sinTituloKey", []);
        //$longitudesSin = $request->input("Long_Inspecc.$sinTituloKey", []);
        $numFilasSin = count($filasSinTitulo);//agregar

        //  cuántas filas debe tener cada bloque
        $maxFilasPorBloque = 21; //Agregar 1 + que en create y edit para que la longitud entre en el mismo bloque

        $bloques = []; //agregar
        $bloqueActual = [];//agregar
        $contador = 0;//agregar
        /*//agregar
        |--------------------------------------------------------------------------
        | FUNCIONES AUXILIARES
        |--------------------------------------------------------------------------
        */
        $cerrarBloque = function () use (&$bloques, &$bloqueActual, &$contador) {
            if (!empty($bloqueActual)) {
                $bloques[] = $bloqueActual;
                $bloqueActual = [];
                $contador = 0;
            }
        };

        $agregarElemento = function ($elemento) use (&$bloques, &$bloqueActual, &$contador, $maxFilasPorBloque) {
            if ($contador >= $maxFilasPorBloque) {
                $bloques[] = $bloqueActual;
                $bloqueActual = [];
                $contador = 0;
            }

            $bloqueActual[] = $elemento;
            $contador++;
        };

        /*
        |--------------------------------------------------------------------------
        | 1. BLOQUE SIN TITULO
        |--------------------------------------------------------------------------
        */
                $longitudesSin = $request->input("Long_Inspecc.$sinTituloKey", []);
                // Debe coincidir con verificarYAgregarLongitud() del JS: inserta una longitud cada 15 filas
                $filasPorLongitud = 20;
                for ($i = 0; $i < $numFilasSin; $i++) {
                $agregarElemento([
                    'tipo' => 'fila',
                    'grupo' => $sinTituloKey,
                    'data' => [
                        'no' => $request->input("no.$sinTituloKey.$i"),
                        'junta' => $request->input("junta.$sinTituloKey.$i"),
                        'lado' => $request->input("lado.$sinTituloKey.$i"),
                        'no_ind' => $request->input("no_ind.$sinTituloKey.$i"),
                        'tipo_ind' => $request->input("tipo_ind.$sinTituloKey.$i"),
                        'long' => $request->input("long.$sinTituloKey.$i"),
                        'prof' => $request->input("prof.$sinTituloKey.$i"),
                        'NR' => $request->input("NR.$sinTituloKey.$i"),
                        'dnr' => $request->input("dnr.$sinTituloKey.$i"),
                        'evaluacion' => $request->input("evaluacion.$sinTituloKey.$i"),
                        'archivo' => $request->input("archivo.$sinTituloKey.$i"),
                        'long_ins' => $request->input("long_ins.$sinTituloKey.$i"),
                    ]
                    ]);

                    // Cada 15 filas, intercalar la longitud correspondiente (replica el orden del DOM)
                    if (($i + 1) % $filasPorLongitud === 0) {
                        $idxLong = intdiv($i, $filasPorLongitud);
                        if (isset($longitudesSin[$idxLong])) {
                            $agregarElemento([
                                'tipo' => 'longitud',
                                'grupo' => $sinTituloKey,
                                'valor' => $longitudesSin[$idxLong]
                            ]);
                            $cerrarBloque();
                        }
                    }
                }

                // Longitudes restantes (si el usuario agregó longitudes manuales extra o el último bloque tiene <15 filas)
                $longsUsadas = intdiv($numFilasSin, $filasPorLongitud);
                $totalLongs = count($longitudesSin);
                for ($j = $longsUsadas; $j < $totalLongs; $j++) {
                    $agregarElemento([
                        'tipo' => 'longitud',
                        'grupo' => $sinTituloKey,
                        'valor' => $longitudesSin[$j]
                    ]);
                    $cerrarBloque();
                }

        /*
        |--------------------------------------------------------------------------
        | 2. TITULOS + FILAS + LONGITUDES
        |--------------------------------------------------------------------------
        */

        foreach ($titulos as $tituloObj) {
            $tituloKey = $tituloObj['id'];   // ej. "titulo_1"
            $tituloText = $tituloObj['text']; // texto real

            // agregar título
            $agregarElemento([
                'tipo' => 'titulo',
                'grupo' => $tituloKey,
                'texto' => $tituloText
            ]);

            $filas = $request->input("no.$tituloKey", []);
            $numFilas = count($filas);
        
            //$resultados = [];
        
            for ($i = 0; $i < $numFilas; $i++) {
                $agregarElemento([
                    'tipo' => 'fila',
                    'grupo' => $tituloKey,
                    'data' => [
                    'no' => $request->input("no.$tituloKey.$i"),
                    'junta' => $request->input("junta.$tituloKey.$i"),
                    'lado' => $request->input("lado.$tituloKey.$i"),
                    'no_ind' => $request->input("no_ind.$tituloKey.$i"),
                    'tipo_ind' => $request->input("tipo_ind.$tituloKey.$i"),
                    'long' => $request->input("long.$tituloKey.$i"),
                    'prof' => $request->input("prof.$tituloKey.$i"),
                    'NR' => $request->input("NR.$tituloKey.$i"),
                    'dnr' => $request->input("dnr.$tituloKey.$i"),
                    'evaluacion' => $request->input("evaluacion.$tituloKey.$i"),
                    'archivo' => $request->input("archivo.$tituloKey.$i"),
                    'long_ins' => $request->input("long_ins.$tituloKey.$i"),
                    ]
                ]);
            }

            // Obtener longitud inspeccionada asociada a este título (si existe)
            $longitudes = $request->input("Long_Inspecc.$tituloKey", []); //Agregar

                foreach ($longitudes as $long) {
                    $agregarElemento([
                        'tipo' => 'longitud',
                        'grupo' => $tituloKey,
                        'valor' => $long
                    ]);

                    // cerrar bloque al encontrar longitud
                    $cerrarBloque();
                }
        }
        /*
        |--------------------------------------------------------------------------
        | 3. CERRAR SI QUEDAN ELEMENTOS
        |--------------------------------------------------------------------------
        */
        $cerrarBloque();
        /*
        |--------------------------------------------------------------------------
        | 4. GUARDAR
        |--------------------------------------------------------------------------
        */
        // Actualizar o crear el campo en la base de datos. El grupo es la casa de la técnica:
        // norma con su PDF único y recorte por columnas, patrón, micrografía y conteo.
        $Juntas_Grupo_Re = $servicioJuntas->armar(
            $bloques,
            $normaIM,
            $patronGrano,
            [
                'ANALISIS_IMAGEN' => $analisisImagen,
                'CONTEO_GRANOS' => $conteoGranos,
            ]
        );

        if ($Grupo_Juntas_Detalles_Re) {
            $Grupo_Juntas_Detalles_Re->update(['Juntas_Grupo_Re' => $Juntas_Grupo_Re]);
        } else {
            $Grupo_Juntas_Detalles_Re = new Grupo_Juntas_Detalles_Re();
            $Grupo_Juntas_Detalles_Re->idReportes = $id;
            $Grupo_Juntas_Detalles_Re->Juntas_Grupo_Re = $Juntas_Grupo_Re;
            $Grupo_Juntas_Detalles_Re->save();
        }

        /*Firmas */
        // Guardar las firmas
        $numFirmas = $request->input('numFirmas'); // Obtener el número de firmas seleccionadas
        
        if ($numFirmas == 1) {
            $validatedData['Firmas_Reportes1']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas1 = json_encode($validatedData['Firmas_Reportes1']);
            $Firmas->Firmas = $Firmas1;
            $Firmas->save();
        }
        else if ($numFirmas == 2) {
            $validatedData['Firmas_Reportes2']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas2 = json_encode($validatedData['Firmas_Reportes2']);
            $Firmas->Firmas = $Firmas2;
            $Firmas->save();
        }
        else if ($numFirmas == 3) {
            $validatedData['Firmas_Reportes3']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas3 = json_encode($validatedData['Firmas_Reportes3']);
            $Firmas->Firmas = $Firmas3;
            $Firmas->save();
        }
        else{
            $validatedData['Firmas_Reportes4']['numFirmas'] = $validatedData['numFirmas'];
            $Firmas4 = json_encode($validatedData['Firmas_Reportes4']);
            $Firmas->Firmas = $Firmas4;
            $Firmas->save();
        } 

        /* Fotos y Comentarios */
        // Obtener los valores necesarios para la ruta personalizada
        $No_Reporte = $validatedData['Detalles_Generales']['No_Reporte'];
        $Contrato = $validatedData['Detalles_Generales']['Contrato'] ?? ''; // Asegurar que Contrato está definido

        // Ruta base para guardar las imágenes
        $rutaCarpeta = "public/Reportes/FOR_PIMP_04_02/{$Contrato}/{$No_Reporte}/Fotos";

        // Reúne estado existente, altas, bajas y opciones de presentación en los mismos índices.
        $existingImages = $request->input('existing_images', []);
        $comments = $request->input('comments', []);
        $imagesBase64 = $request->input('images_base64', []);
        $fotoEsTexto = $request->input('foto_es_texto', []);
        $deletedImages = $request->input('deleted_images', []);
        $esDisparo = $request->input('es_disparo', []);
        $numeroDisparo = $request->input('numero_disparo', []);
        $fotoPaginas = $request->input('foto_pagina', []);
        $fotoPosiciones = $request->input('foto_posicion', []);
        //Log::info('Imágenes eliminadas recibidas:', ['deletedImages' => $deletedImages]);
        $detallesJuntaCheck = $request->input('detalles_junta_check', []);

        $junta = $request->input('junta', []);
        $noIndicacion = $request->input('no_indicacion', []);
        $tipoIndicacion = $request->input('tipo_indicacion', []);
        $longitud = $request->input('longitud', []);
        $profundidad = $request->input('profundidad', []);
        $nivelReferencia = $request->input('nivel_referencia', []);
        $distanciaNivel = $request->input('distancia_nivel', []);
        $direccionSonda = $request->input('direccion_sonda', []);
        $recubrimiento = $request->input('recubrimiento', []);
        

        // Centraliza la forma JSON de los detalles para fotos existentes y nuevas.
        $getDetallesJunta = function ($index) use (
            $detallesJuntaCheck,
            $junta,
            $noIndicacion,
            $tipoIndicacion,
            $longitud,
            $profundidad,
            $nivelReferencia,
            $distanciaNivel,
            $direccionSonda,
            $recubrimiento,
        ) {
            $activo = $detallesJuntaCheck[$index] ?? 0;

            if (!$activo) {
                return [
                    'detalles_junta' => 0,
                    'datos_junta' => null
                ];
            }

            return [
                'detalles_junta' => 1,
                'datos_junta' => [
                    'junta' => $junta[$index] ?? null,
                    'no_indicacion' => $noIndicacion[$index] ?? null,
                    'tipo_indicacion' => $tipoIndicacion[$index] ?? null,
                    'longitud' => $longitud[$index] ?? null,
                    'profundidad' => $profundidad[$index] ?? null,
                    'nivel_referencia' => $nivelReferencia[$index] ?? null,
                    'distancia_nivel' => $distanciaNivel[$index] ?? null,
                    'direccion_sonda' => $direccionSonda[$index] ?? null,
                    'recubrimiento' => $recubrimiento[$index] ?? null,
                ]
            ];
        };

        // Evita que cada rama de actualización interprete de forma distinta página y posición.
        $getDistribucionFoto = function ($index) use ($fotoPaginas, $fotoPosiciones) {
            return $this->normalizeFotoLayout(
                $fotoPaginas[$index] ?? null,
                $fotoPosiciones[$index] ?? null,
                $index
            );
        };
        // Construye el registro completo tanto para una imagen como para un cuadro de texto sin archivo.
        $crearRegistroFoto = function ($index, $ruta) use (
            $request,
            $comments,
            $esDisparo,
            $numeroDisparo,
            $fotoEsTexto,
            $getDetallesJunta,
            $getDistribucionFoto,
        ) {
            $detalles = $getDetallesJunta($index);
            $distribucionFoto = $getDistribucionFoto($index);
            $esCuadroTexto = !empty($fotoEsTexto[$index]);

            return [
                'ruta' => $ruta ?: null,
                'comentario' => $comments[$index] ?? '',
                'sin_fotografia' => $request->boolean("foto_sin_imagen.$index"),
                'es_cuadro_texto' => $esCuadroTexto ? 1 : 0,
                'una_hoja' => !empty($esDisparo[$index]) ? 0 : $distribucionFoto['una_hoja'],
                'pagina' => $distribucionFoto['pagina'],
                'posicion' => $distribucionFoto['posicion'],
                'es_disparo' => !empty($esDisparo[$index]) ? 1 : 0,
                'numero_disparo' => !empty($esDisparo[$index]) ? ($numeroDisparo[$index] ?? null) : null,
                'detalles_junta' => $detalles['detalles_junta'],
                'datos_junta' => $detalles['datos_junta'],
            ];
        };
        // **Eliminar imágenes marcadas para borrar**
        foreach ($deletedImages as $index) {
            $rutaExistente = trim((string) ($existingImages[$index] ?? ''));

            // Solo las fotografías tienen archivo físico; un cuadro de texto utiliza una ruta vacía.
            if ($rutaExistente !== '') {
                $rutaImagen = str_replace('storage/', 'public/', $rutaExistente);
                if (Storage::exists($rutaImagen)) {
                    Storage::delete($rutaImagen);
                }
            }

            // La baja se aplica por índice incluso si no existe ruta, corrigiendo cuadros de texto eliminados.
            unset(
                $existingImages[$index],
                $fotoEsTexto[$index],
                $imagesBase64[$index],
                $comments[$index],
                $fotoPaginas[$index],
                $fotoPosiciones[$index],
                $esDisparo[$index],
                $numeroDisparo[$index]
            );
        }

        // **Reiniciar el array antes de procesar imágenes**
        $imagenesGuardadas = [];

        // **Evitar duplicados en las rutas ya guardadas**
        $rutasGuardadas = [];

        // **Procesar imágenes existentes**
        foreach ($existingImages as $index => $ruta) {
            if (!empty($fotoEsTexto[$index])) {
                $imagenesGuardadas[] = $crearRegistroFoto($index, $ruta);
                if (!empty($ruta)) {
                    $rutasGuardadas[] = $ruta;
                }
                continue;
            }

            if ($request->hasFile("replace_images.$index") && empty($imagesBase64[$index])) {
                // **Reemplazo de imagen existente**
                $newImage = $request->file("replace_images.$index");

                // Eliminar imagen anterior si existe
                $rutaImagenPublic = str_replace('storage/', 'public/', $ruta);
                if (Storage::exists($rutaImagenPublic)) {
                    Storage::delete($rutaImagenPublic);
                }

                // Guardar la nueva imagen
                $imageName = 'imagen_' . time() . '_' . $index . '.' . $newImage->getClientOriginalExtension();
                $path = $newImage->storeAs($rutaCarpeta, $imageName);
                $rutaNueva = str_replace('public/', 'storage/', $path);

                // Verificar si ya existe en el array
                if (!in_array($rutaNueva, $rutasGuardadas)) {
                $detalles = $getDetallesJunta($index);
                $distribucionFoto = $getDistribucionFoto($index);

                $imagenesGuardadas[] = [
                    'ruta' => $rutaNueva,
                    'comentario' => $comments[$index] ?? '',
                'sin_fotografia' => $request->boolean("foto_sin_imagen.$index"),
                    'una_hoja' => !empty($esDisparo[$index]) ? 0 : $distribucionFoto['una_hoja'],
                    'pagina' => $distribucionFoto['pagina'],
                    'posicion' => $distribucionFoto['posicion'],
                    'es_disparo' => !empty($esDisparo[$index]) ? 1 : 0,
                    'numero_disparo' => !empty($esDisparo[$index]) ? ($numeroDisparo[$index] ?? null) : null,
                    'detalles_junta' => $detalles['detalles_junta'],
                    'datos_junta' => $detalles['datos_junta'],
                ];
                    $rutasGuardadas[] = $rutaNueva; // Guardar ruta para evitar duplicados
                }
            } elseif (!empty($imagesBase64[$index])) {
                // **Procesar imágenes en Base64**
                $image = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $imagesBase64[$index]));
                $imageName = 'imagen_' . time() . '_' . $index . '.png';
                $path = "{$rutaCarpeta}/{$imageName}";

                // Guardar la imagen
                Storage::put($path, $image);
                $rutaNueva = str_replace('public/', 'storage/', $path);

                // Verificar si ya existe en el array
                if (!in_array($rutaNueva, $rutasGuardadas)) {
                $detalles = $getDetallesJunta($index);
                $distribucionFoto = $getDistribucionFoto($index);

                $imagenesGuardadas[] = [
                    'ruta' => $rutaNueva,
                    'comentario' => $comments[$index] ?? '',
                'sin_fotografia' => $request->boolean("foto_sin_imagen.$index"),
                    'una_hoja' => !empty($esDisparo[$index]) ? 0 : $distribucionFoto['una_hoja'],
                    'pagina' => $distribucionFoto['pagina'],
                    'posicion' => $distribucionFoto['posicion'],
                    'es_disparo' => !empty($esDisparo[$index]) ? 1 : 0,
                    'numero_disparo' => !empty($esDisparo[$index]) ? ($numeroDisparo[$index] ?? null) : null,
                    'detalles_junta' => $detalles['detalles_junta'],
                    'datos_junta' => $detalles['datos_junta'],
                ];
                    $rutasGuardadas[] = $rutaNueva;
                }
            } else {
                // **Mantener la imagen existente**
                if (!empty($ruta) && !in_array($ruta, $rutasGuardadas)) {
                $detalles = $getDetallesJunta($index);
                $distribucionFoto = $getDistribucionFoto($index);

                $imagenesGuardadas[] = [
                    'ruta' => $ruta,
                    'comentario' => $comments[$index] ?? '',
                'sin_fotografia' => $request->boolean("foto_sin_imagen.$index"),
                    'una_hoja' => !empty($esDisparo[$index]) ? 0 : $distribucionFoto['una_hoja'],
                    'pagina' => $distribucionFoto['pagina'],
                    'posicion' => $distribucionFoto['posicion'],
                    'es_disparo' => !empty($esDisparo[$index]) ? 1 : 0,
                    'numero_disparo' => !empty($esDisparo[$index]) ? ($numeroDisparo[$index] ?? null) : null,
                    'detalles_junta' => $detalles['detalles_junta'],
                    'datos_junta' => $detalles['datos_junta'],
                ];
                    $rutasGuardadas[] = $ruta;
                }
            }
        }

        // **Procesar nuevas imágenes Base64**
        foreach ($imagesBase64 as $index => $base64Image) {
            if (isset($existingImages[$index])) {
                continue; //ya fue procesada arriba
            }

            if (!empty($fotoEsTexto[$index])) {
                $imagenesGuardadas[] = $crearRegistroFoto($index, null);
                continue;
            }

            if (!empty($base64Image)) {
                $image = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $base64Image));
                $imageName = 'imagen_' . time() . '_' . $index . '.png';
                $path = "{$rutaCarpeta}/{$imageName}";

                // Guardar la imagen en el almacenamiento
                Storage::put($path, $image);
                $rutaNueva = str_replace('public/', 'storage/', $path);

                if (!in_array($rutaNueva, $rutasGuardadas)) {
                $detalles = $getDetallesJunta($index);
                $distribucionFoto = $getDistribucionFoto($index);

                $imagenesGuardadas[] = [
                    'ruta' => $rutaNueva,
                    'comentario' => $comments[$index] ?? '',
                'sin_fotografia' => $request->boolean("foto_sin_imagen.$index"),
                    'una_hoja' => !empty($esDisparo[$index]) ? 0 : $distribucionFoto['una_hoja'],
                    'pagina' => $distribucionFoto['pagina'],
                    'posicion' => $distribucionFoto['posicion'],
                    'es_disparo' => !empty($esDisparo[$index]) ? 1 : 0,
                    'numero_disparo' => !empty($esDisparo[$index]) ? ($numeroDisparo[$index] ?? null) : null,
                    'detalles_junta' => $detalles['detalles_junta'],
                    'datos_junta' => $detalles['datos_junta'],
                ];
                    $rutasGuardadas[] = $rutaNueva;
                }
            }
        }

        $imagenesGuardadas = ServicioRegistrosFotos::deduplicar($imagenesGuardadas);

        // **Guardar las imágenes actualizadas en la BD**
        if ($Fotos_Reportes) {
            $Fotos_Reportes->update([
                'Fotos_Reportes' => json_encode(array_values($imagenesGuardadas)), // Se usa array reindexado
            ]);
        } else {
            $Fotos_Reportes = new Fotos_Reporte();
            $Fotos_Reportes->idReportes = $id;
            $Fotos_Reportes->Fotos_Reportes = json_encode(array_values($imagenesGuardadas));
            $Fotos_Reportes->save();
        }

        //Log::info('Imágenes finales guardadas en BD:', ['imagenesGuardadas' => $imagenesGuardadas]);

        // Obtener el valor de 'Detalles_Generales.Contrato'
        $contratoSeleccionado = $validatedData['Detalles_Generales']['Contrato'];
        $Proyecto = $validatedData['Detalles_Generales']['Proyecto'];

        // Conserva los archivos XRF anteriores como evidencia histórica. Una sustitución
        // guarda archivos con nombres únicos sin borrar el recorte de versiones previas.

        return redirect()->route('indexINS2', ['contratoSeleccionado' => $contratoSeleccionado, 'Proyecto' => $Proyecto]);
    }

    public function FOR_PIMP_04_02($id)
    {

        // Encontrar el Reporte, Fotos_Reportes, Firmas_Reportes, Grupo_Juntas_Detalles_Re para actualizar los datos en la base de datos
        $Reporte = reporte::where('idReportes', $id)->first();
        $Grupo_Juntas_Detalles_Re_Model = Grupo_Juntas_Detalles_Re::where('idReportes', $id)->first();
        $Firmas_Reportes = Firma_Reporte::where('idReportes', $id)->first();
        $Fotos_Reportes = Fotos_Reporte::where('idReportes', $id)->first();

        // Decodificar el campo Detalles_Generales para obtener el nombre del proyecto
        $Detalles_Generales = json_decode($Reporte->Detalles_Generales, true) ?? [];
        // Decodificar el campo Datos_Equipo para obtener el nombre del proyecto
        $Datos_Equipo = json_decode($Reporte->Datos_Equipo, true) ?? [];

        // La técnica vive en Juntas_Grupo_Re; se reinyecta aquí para que las vistas no cambien.
        $juntasIM = app(ServicioJuntasReporteIM::class)->normalizar(
            $Grupo_Juntas_Detalles_Re_Model?->Juntas_Grupo_Re,
            $Detalles_Generales
        );
        $NormaIM = is_array($juntasIM['Norma_IM']) ? $juntasIM['Norma_IM'] : [];
        $Detalles_Generales['Norma_IM'] = $juntasIM['Norma_IM'];
        $Detalles_Generales['PATRON_GRANO'] = $juntasIM['Patron_Grano'];
        $Detalles_Generales['ANALISIS_IMAGEN'] = $juntasIM['ANALISIS_IMAGEN'];
        $Detalles_Generales['CONTEO_GRANOS'] = $juntasIM['CONTEO_GRANOS'];
        // Las vistas y el PDF siguen recibiendo la lista de bloques como antes.
        $Grupo_Juntas_Detalles_Re = $juntasIM['bloques'];

        $totalTitulos = 0;
        $totalFilas = 0;

        foreach ($Grupo_Juntas_Detalles_Re as $bloque) {
            if (!is_array($bloque)) continue;

            foreach ($bloque as $item) {
                if (($item['tipo'] ?? '') === 'titulo') {
                    $totalTitulos++;
                }

                if (($item['tipo'] ?? '') === 'fila') {
                    $totalFilas++;
                }
            }
        }

        $totalTitulosYFilas = $totalTitulos + $totalFilas;

        $Firmas_Reportes = $Firmas_Reportes
            ? (json_decode($Firmas_Reportes->Firmas, true) ?? [])
            : [];
        $numFirmas = (int) ($Firmas_Reportes['numFirmas'] ?? 1);

        $Logo = public_path('images/Logo_AICO_R.jpg');
        // Dompdf 3.1 no incrusta SVG con PHP 8.5; el servicio entrega el QR como PNG.
        $qrPdf = app(\App\Services\QrParaPdf::class)->rutaParaDompdf($Datos_Equipo['QR_PDF'] ?? null);
        $CapturaXrf = null;
        if (!empty($NormaIM['Captura_XRF']['ruta'])) {
            $rutaCaptura = storage_path('app/public/' . str_replace('storage/', '', $NormaIM['Captura_XRF']['ruta']));
            // Compatibilidad con archivos antiguos guardados cuando el disco predeterminado era public.
            if (!File::exists($rutaCaptura)) {
                $rutaCaptura = storage_path('app/public/public/' . str_replace('storage/', '', $NormaIM['Captura_XRF']['ruta']));
            }
            $CapturaXrf = File::exists($rutaCaptura) ? $rutaCaptura : null;
        }
        $Fotos = [];
        $Disparos = [];
        $totalFotos = 0;
        // Obtener las fotos con su comentario
        if ($Fotos_Reportes) {
            $fotos = ServicioRegistrosFotos::deduplicar(
                json_decode($Fotos_Reportes->Fotos_Reportes, true) ?? []
            );

            foreach ($fotos as $indiceFoto => $foto) {
                $esCuadroTexto = !empty($foto['es_cuadro_texto']);
                $rutaFoto = null;
                if (!$esCuadroTexto && empty($foto['sin_fotografia'])) {
                    $rutaFoto = storage_path('app/public/' . str_replace('storage/', '', $foto['ruta'] ?? ''));

                    if (!File::exists($rutaFoto)) {
                        continue;
                    }
                }

                $detallesActivo = $foto['detalles_junta'] ?? 0;
                $datosJunta = $foto['datos_junta'] ?? null;
                $distribucionFoto = $this->normalizeFotoLayout(
                    $foto['pagina'] ?? null,
                    $foto['posicion'] ?? (!empty($foto['una_hoja']) ? 'pagina_completa' : null),
                    $indiceFoto
                );

                $Fotos[] = [
                    'path' => $rutaFoto,
                    'sin_fotografia' => !empty($foto['sin_fotografia']),
                    'comment' => $foto['comentario'] ?? '',
                    'es_cuadro_texto' => $esCuadroTexto ? 1 : 0,
                    'una_hoja' => $distribucionFoto['una_hoja'],
                    'pagina' => $distribucionFoto['pagina'],
                    'posicion' => $distribucionFoto['posicion'],

                    //NUEVO
                    'detalles_junta' => $detallesActivo,
                    'datos_junta' => $datosJunta,
                ];
            }
            $totalFotos = count($Fotos);
        }

        // Los tres formatos Fiji comparten una sola construcción del texto y de sus dos espacios automáticos.
        $espacioSinPatron = $Datos_Equipo['ESPACIO_SIN_PATRON'] ?? null;
        $tamanoGrano = strtoupper(trim((string) ($Datos_Equipo['TAMANO_GRANO'] ?? '')));
        $sinPatronIndicado = in_array($tamanoGrano, ['', '---', 'N/A', 'NA', 'N/D'], true);
        // Reportes anteriores pueden conservar el patrón histórico aunque el campo actual diga que no hay grano.
        if (!is_array($espacioSinPatron)
            && $sinPatronIndicado
            && !empty($Detalles_Generales['ANALISIS_IMAGEN'])) {
            $espacioSinPatron = ['pagina' => 1, 'posicion' => 'abajo_izquierda', 'comment' => ''];
        }
        if (is_array($espacioSinPatron)) {
            $Detalles_Generales['PATRON_GRANO'] = null;
        }

        app(ServicioMetalografiaReporte::class)->agregarAnalisisAlPdf($Fotos, $Detalles_Generales, $Datos_Equipo);
        // La copia histórica del patrón ocupa el tercer espacio y reemplaza cualquier asignación manual antigua.
        app(ServicioPatronGranoReporte::class)->agregarAlPdf($Fotos, $Detalles_Generales);
        if (is_array($espacioSinPatron) && empty($Detalles_Generales['PATRON_GRANO'])) {
            $paginaSinPatron = max(1, (int) ($espacioSinPatron['pagina'] ?? 1));
            $posicionSinPatron = (string) ($espacioSinPatron['posicion'] ?? 'abajo_izquierda');
            $posicionesDisponibles = [
                $posicionSinPatron,
                'abajo_izquierda',
                'abajo_derecha',
                'arriba_izquierda',
                'arriba_derecha',
            ];
            $posicionesDisponibles = array_values(array_unique(array_filter(
                $posicionesDisponibles,
                static fn ($posicion) => in_array($posicion, [
                    'arriba_izquierda', 'arriba_derecha', 'abajo_izquierda', 'abajo_derecha',
                ], true)
            )));

            $posicionOcupada = static fn (string $posicion, int $pagina) => collect($Fotos)->contains(fn ($foto) =>
                (int) ($foto['pagina'] ?? 1) === $pagina
                && in_array((string) ($foto['posicion'] ?? ''), ['pagina_completa', $posicion], true));

            $posicionFinal = collect($posicionesDisponibles)->first(
                fn ($posicion) => !$posicionOcupada($posicion, $paginaSinPatron)
            );

            // Si la hoja ya está llena, conserva la equis en una hoja nueva en vez de ocultarla.
            if ($posicionFinal === null) {
                $paginaSinPatron = max(array_map(
                    static fn ($foto) => (int) ($foto['pagina'] ?? 1),
                    $Fotos ?: [['pagina' => 1]]
                )) + 1;
                $posicionFinal = $posicionesDisponibles[0] ?? 'abajo_izquierda';
            }

            $layoutSinPatron = $this->normalizeFotoLayout(
                $paginaSinPatron,
                $posicionFinal,
                2
            );
            $Fotos[] = array_merge($espacioSinPatron, [
                'path' => null,
                'sin_fotografia' => 1,
                'comment' => '',
                'es_cuadro_texto' => 0,
                'una_hoja' => $layoutSinPatron['una_hoja'],
                'pagina' => $layoutSinPatron['pagina'],
                'posicion' => $layoutSinPatron['posicion'],
                'origen_automatico' => 'patron_grano_sin_patron',
            ]);
        }
        $totalFotos = count($Fotos);

        $data = [
            'title' => 'Reporte_FOR-PIMP-04-02.PDF',
            'Logo' => $Logo,
            //Detalles_Generales
            'Detalles_Generales' => $Detalles_Generales,
            //Datos_Equipo
            'Datos_Equipo' => $Datos_Equipo,
            'NormaIM' => $NormaIM,
            'CapturaXrf' => $CapturaXrf,
            'QR_PDF' => $qrPdf,
            //Grupo_Juntas_Detalles_Re
            'Grupo_Juntas_Detalles_Re' => $Grupo_Juntas_Detalles_Re,
            //Total de Juntas
            /*'totalTitulos' => $totalTitulos,
            'totalFilas' => $totalFilas,*/
            'totalTitulosYFilas' => $totalTitulosYFilas,
            //Fotos_Reportes
            'Fotos' => $Fotos,
            'Disparos' => $Disparos,
            //Total de Fotos
            'totalFotos' => $totalFotos,
            //Numero de Firmas
            'numFirmas' => $numFirmas,
            //Firmas
            'Firmas_Reportes' => $Firmas_Reportes,
        ];

        // Generar el PDF principal en orientación horizontal
        // Optimización exclusiva del 04_02: reutiliza cada sección si su texto,
        // estilos e imágenes siguen iguales. Los análisis ya vienen guardados.
        $secciones = app(\App\Services\PdfSecciones0402::class);
        $htmlDatos = view('Reportes.ReportesPDFIM.Reporte_FOR_PIMP_04_02_PDF', $data)->render();
        $pdf1Content = $secciones->obtener((int) $id, 'datos', $htmlDatos,
            fn () => PDF::loadHTML($htmlDatos)->setPaper('letter', 'portrait')->output());
        $pdf2Content = null;
        $pageCount2 = 0;

        if (!empty($Fotos)) {
            // Un cambio exclusivo de datos técnicos puede reutilizar este anexo.
            // Si cambia un dato general visible en ambos, se regeneran ambos PDFs.
            $htmlFotos = view('Reportes.ReportesFotosPDFIM.Reporte_FOTOS_FOR_PIMP_04_02_PDF', $data)->render();
            $pdf2Content = $secciones->obtener((int) $id, 'fotos', $htmlFotos,
                function () use ($htmlFotos) {
                    $pdf = PDF::loadHTML($htmlFotos)->setPaper('letter', 'portrait');
                    // Traza la equis y su unico marco con vectores del PDF, sin usar la imagen PNG.
                    $pdf->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => function ($frame, $canvas) {
                        $nodo = $frame->get_node();
                        if (!$nodo instanceof \DOMElement || $nodo->getAttribute('data-photo-cross') !== '1') return;
                        $caja = $frame->get_border_box();
                        $x = $caja['x']; $y = $caja['y']; $w = $caja['w']; $h = $caja['h'];
                        $canvas->rectangle($x, $y, $w, $h, [0, 0, 0], 0.75);
                        $canvas->line($x, $y, $x + $w, $y + $h, [0, 0, 0], 1.25);
                        $canvas->line($x + $w, $y, $x, $y + $h, [0, 0, 0], 1.25);
                    }]]);
                    return $pdf->output();
                });
        }

        // Generar el PDF adicional en orientación vertical

        // Combinar los PDFs

       // Crear objetos FPDI independientes para contar páginas
        $tempPdf1 = new Fpdi();
        $pageCount1 = $tempPdf1->setSourceFile(StreamReader::createByString($pdf1Content));

        if ($pdf2Content) {
            $tempPdf2 = new Fpdi();
            $pageCount2 = $tempPdf2->setSourceFile(StreamReader::createByString($pdf2Content));
        }


        // Ahora si­ combinamos
        $combinedPdf = new Fpdi();
        $totalPageCount = $pageCount1 + $pageCount2;
        $paginacionSerie = app(\App\Services\ServicioSerieReportes::class)->registrarPaginas((int) $id, $totalPageCount);
        $paginaInicialSerie = $paginacionSerie['pagina_inicial'];
        $totalSerie = $paginacionSerie['total_estimado'];

        // Añadir páginas del primer PDF
        $combinedPdf->setSourceFile(StreamReader::createByString($pdf1Content));
        for ($i = 1; $i <= $pageCount1; $i++) {
            $tplId = $combinedPdf->importPage($i);
            $tamanoPagina = $combinedPdf->getTemplateSize($tplId);
            $orientacion = $tamanoPagina['width'] > $tamanoPagina['height'] ? 'L' : 'P';
            $combinedPdf->AddPage($orientacion, [$tamanoPagina['width'], $tamanoPagina['height']]);
            $combinedPdf->useTemplate($tplId, 0, 0, $tamanoPagina['width'], $tamanoPagina['height']);
            $combinedPdf->SetFont('Arial', 'B', 7);
            // El encabezado 04_02 ahora incluye QR; esta coordenada alinea la paginacion con la celda PAGINA.
            $combinedPdf->SetXY(155.5, 21.5);
            $paginaActualSerie = $paginaInicialSerie + $i - 1;
            $combinedPdf->MultiCell(24, 2.5, "$paginaActualSerie DE $totalSerie\n$paginaActualSerie of $totalSerie", 0, 'C');
        }

        // Añadir páginas del segundo PDF

        if ($pdf2Content) {
            $combinedPdf->setSourceFile(StreamReader::createByString($pdf2Content));
            for ($i = 1; $i <= $pageCount2; $i++) {
                $tplId = $combinedPdf->importPage($i);
                $tamanoPagina = $combinedPdf->getTemplateSize($tplId);
                $orientacion = $tamanoPagina['width'] > $tamanoPagina['height'] ? 'L' : 'P';
                $combinedPdf->AddPage($orientacion, [$tamanoPagina['width'], $tamanoPagina['height']]);
                $combinedPdf->useTemplate($tplId, 0, 0, $tamanoPagina['width'], $tamanoPagina['height']);
                $combinedPdf->SetFont('Arial', 'B', 7);
                $paginaActual = $paginaInicialSerie + $i + $pageCount1 - 1;
                // Mantiene la misma posicion de paginacion en las paginas del anexo fotografico.
                $combinedPdf->SetXY(156, 23.5);
                $combinedPdf->MultiCell(24, 2.5, "$paginaActual DE $totalSerie\n$paginaActual of $totalSerie", 0, 'C');
            }
        }

        return response($combinedPdf->Output('Reporte_FOR_PIMP_04_02.PDF', 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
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

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(reporte $reporte)
    {
        //
    }
}
