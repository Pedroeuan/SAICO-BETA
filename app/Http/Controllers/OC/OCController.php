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
use App\Models\Lineal_Ideal\Lineal_Ideal;
use Barryvdh\DomPDF\Facade\Pdf;
use setasign\Fpdi\Fpdi;
use Illuminate\Support\Str;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;

class OCController extends Controller
{
    /**
     * Recopila los datos que necesita la vista para editar una OC durante la
     * revisión.
     */
    private function datosEdicionOC(int $id): array
    {
        $OC = OC::where('idOC', $id)->first();

        if (!$OC) {
            abort(404, 'Orden de compra no encontrada.');
        }

        $detallesOCM = detallesOC::where('idOC', $OC->idOC)->first();
        $catalogo = DB::table('Catalogo_OC')->get();
        $Condiciones_Pago = DB::table('Condiciones_Pago')->get();
        $Condiciones_Generales = DB::table('Condiciones_Generales')->get();

        $idCliente = $OC->idClientes;
        $Cliente = clientes::where('idClientes', $idCliente)->first();
        $Nombre_Cliente = $Cliente->Cliente ?? 'POR DEFINIR';
        $Clientes = clientes::where('Cliente', '!=', 'POR DEFINIR')
            ->orWhere('idClientes', $idCliente)
            ->get();

        $datosGuardados = $detallesOCM ? json_decode($detallesOCM->Detalles, true) : [];
        $detallesOC = $datosGuardados['detallesOC'] ?? $datosGuardados;
        $detallesOC = is_array($detallesOC) ? array_values($detallesOC) : [];
        $totales = $datosGuardados['totales'] ?? [];

        if (empty($totales) && !empty($detallesOC)) {
            $subtotalCentavos = 0;
            foreach ($detallesOC as $detalle) {
                $cantidad = (float) ($detalle['cantidad'] ?? 0);
                $valorUnitario = (float) ($detalle['valor_unitario'] ?? 0);
                $subtotalCentavos += (int) round($cantidad * $valorUnitario * 100);
            }

            $ivaCentavos = (int) round($subtotalCentavos * 0.16);
            $totales = [
                'subtotal' => $subtotalCentavos / 100,
                'iva' => $ivaCentavos / 100,
                'total' => ($subtotalCentavos + $ivaCentavos) / 100,
            ];
        }

        $totales = array_merge([
            'subtotal' => 0,
            'iva' => 0,
            'total' => 0,
        ], is_array($totales) ? $totales : []);

        $Firmantes = Firmantes_OC::where('idOC', $OC->idOC)->first();
        $Firmas = $Firmantes ? json_decode($Firmantes->Nombre_Cargo, true) : [];
        $numFirmas = $Firmas['numFirmas'] ?? 1;

        $marcas = [];
        if (!empty($OC->Revision_Marcas)) {
            $marcasDecodificadas = json_decode($OC->Revision_Marcas, true);
            if (is_array($marcasDecodificadas)) {
                $marcas = $marcasDecodificadas;
            }
        }

        $comentarios = $this->comentariosDeOC($OC->idOC);

        return [
            'id' => $id,
            'OC' => $OC,
            'detallesOC' => $detallesOC,
            'catalogo' => $catalogo,
            'detallesOCM' => $detallesOCM,
            'Nombre_Cliente' => $Nombre_Cliente,
            'Clientes' => $Clientes,
            'totales' => $totales,
            'Condiciones_Pago' => $Condiciones_Pago,
            'Condiciones_Generales' => $Condiciones_Generales,
            'Firmas' => $Firmas,
            'numFirmas' => $numFirmas,
            'marcas' => $marcas,
            'comentariosRevision' => $comentarios['revision'],
            'comentariosVentas' => $comentarios['ventas'],
        ];
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit_revisar($id)
    {
        $OC = OC::where('idOC', $id)->first();
        $detallesOCM = detallesOC::where('idOC',$OC->idOC)->first();
        $catalogo = DB::table('Catalogo_OC')->get();
        $Condiciones_Pago = DB::table('Condiciones_Pago')->get();
        $Condiciones_Generales = DB::table('Condiciones_Generales')->get();
        $idCliente = $OC->idClientes;
        // Obtener todos los clientes excepto el cliente "POR DEFINIR"
        $Cliente = clientes::where('idClientes', $idCliente)->first(); 
        $Nombre_Cliente = $Cliente->Cliente ?? 'POR DEFINIR';
        // Se excluye el cliente "POR DEFINIR", pero se conserva el cliente
        // actual si la OC ya estaba asignada a ese registro.
        $Clientes = clientes::where('Cliente', '!=', 'POR DEFINIR')
            ->orWhere('idClientes', $idCliente)
            ->get();
        // Soporta tanto el formato anterior (lista de detalles) como el formato
        // actual que guarda los detalles junto con sus totales.
        $datosGuardados = $detallesOCM ? json_decode($detallesOCM->Detalles, true) : [];
        $detallesOC = $datosGuardados['detallesOC'] ?? $datosGuardados;
        $detallesOC = is_array($detallesOC) ? array_values($detallesOC) : [];
        $totales = $datosGuardados['totales'] ?? [];

        if (empty($totales) && !empty($detallesOC)) {
            $subtotalCentavos = 0;
            foreach ($detallesOC as $detalle) {
                $cantidad = (float) ($detalle['cantidad'] ?? 0);
                $valorUnitario = (float) ($detalle['valor_unitario'] ?? 0);
                $subtotalCentavos += (int) round($cantidad * $valorUnitario * 100);
            }

            $ivaCentavos = (int) round($subtotalCentavos * 0.16);
            $totales = [
                'subtotal' => $subtotalCentavos / 100,
                'iva' => $ivaCentavos / 100,
                'total' => ($subtotalCentavos + $ivaCentavos) / 100,
            ];
        }

        $totales = array_merge([
            'subtotal' => 0,
            'iva' => 0,
            'total' => 0,
        ], is_array($totales) ? $totales : []);

    $Firmantes = Firmantes_OC::where('idOC',$OC->idOC)->first();
    // Decodificar JSON de la columna 'Detalles'
        $Firmas = $Firmantes ? json_decode($Firmantes->Nombre_Cargo, true) : [];
        // Obtener el numero de firmas
        $numFirmas = $Firmas['numFirmas'] ?? 1;

        // Marcas (anotaciones) guardadas previamente sobre el PDF.
        $marcas = [];
        if (!empty($OC->Revision_Marcas)) {
            $marcasDecodificadas = json_decode($OC->Revision_Marcas, true);
            if (is_array($marcasDecodificadas)) {
                $marcas = $marcasDecodificadas;
            }
        }

        $comentarios = $this->comentariosDeOC($OC->idOC);
        $comentariosRevision = $comentarios['revision'];
        $comentariosVentas = $comentarios['ventas'];

        return view('OC.Revision.edit_revisar', compact('id','OC','detallesOC','catalogo','detallesOCM','Nombre_Cliente','Clientes','totales','Condiciones_Pago','Condiciones_Generales','Firmas','numFirmas','marcas','comentariosRevision','comentariosVentas'));
    }

    /**
     * Display a listing of the resource.
     */
    public function index_AD()
    {
        // OC en revisión y ya revisadas (Revisión: V1, Revisado V1, V2, ...).
        $OC = OC::with('comentarios')->where('Estatus', 'like', 'Revis%')->get();

        return view('OC.Revision.index_AD', compact('OC'));
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $OC = OC::with('comentarios')
            ->withCount([
                'cambios',
                'cambios as cambios_sin_ver' => function ($query) {
                    $query->where('visto_por_ventas', 0);
                },
            ])
            ->get();

        return view('OC.index', compact('OC'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        // Obtener todos los clientes excepto el cliente "POR DEFINIR"
        $Clientes = clientes::where('Cliente', '!=', 'POR DEFINIR')->get();
        $catalogo = DB::table('Catalogo_OC')->get();
        $Condiciones_Pago = DB::table('Condiciones_Pago')->get();
        $Condiciones_Generales = DB::table('Condiciones_Generales')->get();
        return view('OC.create', compact('Clientes', 'catalogo', 'Condiciones_Pago', 'Condiciones_Generales'));
    }

    /**
     * Indica si un contrato no sirve para buscar reportes (vacio o placeholder).
     */
    private function esContratoPlaceholder(string $contrato): bool
    {
        $normalizado = strtoupper(trim($contrato));

        return $normalizado === '' || in_array($normalizado, [
            'N/A',
            'ESPERA DE DATO',
            'ESPERA DE DATOS',
            'POR DEFINIR',
        ], true);
    }

    /**
     * Una OC automatica/temporal es la que se crea desde un reporte y aun no
     * tiene detalles capturados. Las OC con JSON valido en Detalles se
     * consideran cotizaciones reales y no deben reasignarse automaticamente.
     */
    private function esOCTemporal(?int $idOC): bool
    {
        if (!$idOC) {
            return true;
        }

        $OC = OC::find($idOC);

        if (!$OC) {
            return true;
        }

        if ($this->esContratoPlaceholder((string) ($OC->Contrato ?? ''))) {
            return true;
        }

        $detalle = detallesOC::where('idOC', $OC->idOC)->first();

        if (!$detalle) {
            return false;
        }

        $detalles = json_decode((string) $detalle->Detalles, true);

        return !is_array($detalles);
    }

    /**
     * Busca reportes cuyo contrato coincida con el de la OC y, si existen
     * registros de lineal_ideal que aun no apunten a esta OC, deja preparada
     * la confirmacion para actualizarlos.
     */
    private function prepararConfirmacionLinealIdeal(OC $OC): void
    {
        // Cada guardado reemplaza cualquier confirmación pendiente anterior.
        session()->forget('oc_lineal_ideal_pendiente');

        $contrato = trim((string) ($OC->Contrato ?? ''));

        if ($this->esContratoPlaceholder($contrato)) {
            return;
        }

        // Si la OC actual aun es un registro automatico, no se ofrece reasignar.
        if ($this->esOCTemporal((int) $OC->idOC)) {
            return;
        }

        $reportesCoincidentes = reporte::select('idReportes', 'Detalles_Generales')
            ->get()
            ->map(function ($reporte) use ($contrato) {
                $detalles = json_decode((string) $reporte->Detalles_Generales, true);

                if (!is_array($detalles)) {
                    return null;
                }

                $contratoReporte = trim((string) ($detalles['Contrato'] ?? ''));
                if ($this->esContratoPlaceholder($contratoReporte)) {
                    $contratoReporte = trim((string) ($detalles['Contrato_Reporte'] ?? ''));
                }

                if ($this->esContratoPlaceholder($contratoReporte)
                    || $contratoReporte !== $contrato) {
                    return null;
                }

                return [
                    'idReportes' => (int) $reporte->idReportes,
                    'No_Reporte' => trim((string) ($detalles['No_Reporte'] ?? '')),
                    'Cliente' => trim((string) ($detalles['Cliente'] ?? '')),
                ];
            })
            ->filter()
            ->unique('idReportes')
            ->values();

        if ($reportesCoincidentes->isEmpty()) {
            return;
        }

        $lineales = Lineal_Ideal::whereIn(
            'idReportes',
            $reportesCoincidentes->pluck('idReportes')->all()
        )->get();

        if ($lineales->isEmpty()) {
            return;
        }

        $linealesPendientes = $lineales
            ->filter(function ($lineal) use ($OC) {
                // Si ya apunta a esta OC, no hay nada que hacer.
                if ((int) $lineal->idOC === (int) $OC->idOC) {
                    return false;
                }

                // No se reasignan reportes que ya estan vinculados a una OC real.
                // Solo se reemplazan vinculaciones a OC automaticas/inexistentes.
                return $this->esOCTemporal((int) $lineal->idOC);
            })
            ->values();

        // Si todos los registros ya apuntan a esta OC o a otra OC real, no se pregunta.
        if ($linealesPendientes->isEmpty()) {
            return;
        }

        $idsReportesPendientes = $linealesPendientes
            ->pluck('idReportes')
            ->unique()
            ->values()
            ->all();

        $reportesPendientes = $reportesCoincidentes
            ->whereIn('idReportes', $idsReportesPendientes)
            ->map(function ($reporte) {
                return [
                    'idReportes' => $reporte['idReportes'],
                    'No_Reporte' => $reporte['No_Reporte'] !== ''
                        ? $reporte['No_Reporte']
                        : 'Reporte #' . $reporte['idReportes'],
                    'Cliente' => $reporte['Cliente'],
                ];
            })
            ->values();

        $idOCActuales = $linealesPendientes
            ->pluck('idOC')
            ->filter()
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values()
            ->all();

        session()->put('oc_lineal_ideal_pendiente', [
            'idOC' => (int) $OC->idOC,
            'contrato' => $contrato,
            'reportes' => $reportesPendientes->all(),
            'total' => $linealesPendientes->count(),
            'lineal_ids' => $linealesPendientes
                ->pluck('idLineal_Ideal')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->all(),
            'idOC_actuales' => $idOCActuales,
        ]);
    }

    /**
     * Aplica o descarta la actualizacion pendiente de lineal_ideal para la OC.
     */
    public function resolverLinealIdeal(Request $request)
    {
        $request->validate([
            'decision' => 'required|in:si,no',
        ]);

        $pendiente = session('oc_lineal_ideal_pendiente');

        if (!is_array($pendiente) || empty($pendiente['idOC'])) {
            return back()->with('error', 'No hay una actualización pendiente de Cotización.');
        }

        if ($request->input('decision') === 'no') {
            session()->forget('oc_lineal_ideal_pendiente');
            return back();
        }

        $OC = OC::find((int) $pendiente['idOC']);

        if (!$OC) {
            session()->forget('oc_lineal_ideal_pendiente');
            return back()->with('error', 'La cotización ya no existe; no se vinculo a los reportes .');
        }

        $contratoPendiente = trim((string) ($pendiente['contrato'] ?? ''));
        if (trim((string) $OC->Contrato) !== $contratoPendiente) {
            session()->forget('oc_lineal_ideal_pendiente');
            return back()->with('error', 'El contrato de la cotización cambió; vuelve a guardarla para buscar los reportes nuevamente.');
        }

        $ids = array_values(array_filter(array_map(
            'intval',
            (array) ($pendiente['lineal_ids'] ?? [])
        )));

        if (empty($ids)) {
            session()->forget('oc_lineal_ideal_pendiente');
            return back()->with('error', 'No hay registros de cotización por actualizar.');
        }

        try {
            $actualizados = DB::transaction(function () use ($ids, $OC) {
                $lineales = Lineal_Ideal::whereIn('idLineal_Ideal', $ids)->get();
                $contador = 0;

                foreach ($lineales as $lineal) {
                    if ((int) $lineal->idOC === (int) $OC->idOC) {
                        continue;
                    }

                    $lineal->idOC = $OC->idOC;
                    $lineal->save();
                    $contador++;
                }

                return $contador;
            });
        } catch (\Throwable $e) {
            Log::error('No se pudo actualizar los registros desde la Cotización.', [
                'idOC' => $OC->idOC,
                'idsLinealIdeal' => $ids,
                'exception' => $e,
            ]);

            return back()->with('error', 'No se pudo actualizar los registros. Consultar al Administrador.');
        }

        session()->forget('oc_lineal_ideal_pendiente');

        if ($actualizados === 0) {
            return back()->with('success', 'Los registros de cotización ya estaban actualizados o ya no existen.');
        }

        return back()->with(
            'success',
            'Se actualizaron ' . $actualizados . ' registro(s) de cotización con el contrato #' . $OC->Contrato . '.'
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function storeOC(Request $request)
    {
        //
        //$request->all();
        $request->validate([
            //'Contrato' => 'required|string',
            'TieneCliente' => 'required|in:si,no,n/a',
            //'Numero_OC' => 'required|string',
            //'Requisicion' => 'required|string',
            //'Proyecto' => 'required|string',
            //'Lugar_trabajo' => 'required|string',
        ]);

        /*Modelos para registro*/
        $OC = new OC;
        $detallesOCModel = new detallesOC;

        $EsperaDato ='ESPERA DE DATO';
        // ==========================
        // Logica para manejar Contrato
        // ==========================
        // Logica para manejar el campo Contrato
        if ($request->input('TieneContrato') === "no") {

            // Si el usuario altera el value o no llegue, se recalcula en backend
            $actual = $request->input('Contrato');
            /*if($actual === 'N/A' || $actual === 'n/a' || $actual === null || $actual === '') {
                $actual = 'N/A';
                $OC->Contrato = $actual;
            }*/
            // Verificar que realmente tenga el formato correcto
            if (!$actual || !preg_match('/^AICO-INT-[0-9]{4}$/', $actual)) {

                $registros = OC::where('Contrato', 'LIKE', 'AICO-INT-%')
                            ->orderBy('Contrato', 'DESC')
                            ->value('Contrato');
                $ultimoNumero = $registros ? intval(substr($registros, strrpos($registros, '-') + 1)) : 0;
                $nuevo = "AICO-INT-" . str_pad($ultimoNumero + 1, 4, '0', STR_PAD_LEFT);

                $OC->Contrato = $nuevo;

            } else {
                // Si el frontend envia un contrato valido, se utiliza ese
                $OC->Contrato = $actual;
            }
        } elseif ($request->input('TieneContrato') === "si") {
            $OC->Contrato = $request->input('Contrato');
        } else {
            $OC->Contrato = $request->input('Contrato', 'N/A');
            
        }

        /* NumCotizacion*/
        if($request->input('NumCotizacion')==null)
        {
            $detallesOCModel->NumCotizacion = $EsperaDato;
        }else{
            $detallesOCModel->NumCotizacion = $request->input('NumCotizacion');
        }
        /* SolicitudCliente*/
        if($request->input('SolicitudCliente')==null)
        {
            $detallesOCModel->SolicitudCliente = $EsperaDato;
        }else{
            $detallesOCModel->SolicitudCliente = $request->input('SolicitudCliente');
        }
        /* Tipo_servicio*/
        if($request->input('Tipo_servicio')==null)
        {
            $OC->Tipo_servicio = $EsperaDato;
        }else{
            $OC->Tipo_servicio = $request->input('Tipo_servicio');
        }
         // ==========================
        // Logica para manejar Cliente
        // ==========================
        $clienteNombre = $request->input('TieneCliente') === 'si'
            ? $request->input('ClienteSelect')
            : $request->input('ClienteInput');

        if (!empty($clienteNombre)) {
            $cliente = clientes::where('Cliente', trim($clienteNombre))->first();
            //Log::info('cliente: ', ['cliente' => $cliente]);
            if ($cliente) {
                $OC->idClientes = $cliente->idClientes;
            }else {
                $NewCliente = new clientes();
                $NewCliente->Cliente = $clienteNombre;
                $NewCliente->RFC = $EsperaDato;
                $NewCliente->Telefono = $EsperaDato;
                $NewCliente->Correo = $EsperaDato;
                $NewCliente->Logo = $EsperaDato;
                $NewCliente->portal_token = (string) Str::uuid();
                $NewCliente->save();

                $OC->idClientes = $NewCliente->idClientes;
            }
        }/*elseif($request->input('TieneCliente') === 'N/A') {
            // Si el usuario seleccionó "si" pero no proporcionó un cliente válido
            return back()->withErrors([
                'ClienteSelect' => 'Por favor, selecciona un cliente válido.',
            ])->withInput();

        }*/

        /* Tipo_servicio*/
        if($request->input('Contacto')==null)
        {
            $detallesOCModel->Contacto = $EsperaDato;
        }else{
            $detallesOCModel->Contacto = $request->input('Contacto');
        }

        /* Puesto*/
        if($request->input('Puesto')==null)
        {
            $detallesOCModel->Puesto = $EsperaDato;
        }else{
            $detallesOCModel->Puesto = $request->input('Puesto');
        }
        /* Fecha_solicitud*/
        if($request->input('Fecha_solicitud')==null)
        {
            $OC->Fecha_solicitud = '2001-01-01';
        }else{
            $OC->Fecha_solicitud = $request->input('Fecha_solicitud');
        }

        /* Ciudad*/
        if($request->input('Ciudad')==null)
        {
            $detallesOCModel->Ciudad = $EsperaDato;
        }else{
            $detallesOCModel->Ciudad = $request->input('Ciudad');
        }

        /* Telefono*/
        if($request->input('Telefono')==null)
        {
            $detallesOCModel->Telefono = $EsperaDato;
        }else{
            $detallesOCModel->Telefono = $request->input('Telefono');
        }

        /* Correo*/
        if($request->input('Correo')==null)
        {
            $detallesOCModel->Correo = $EsperaDato;
        }else{
            $detallesOCModel->Correo = $request->input('Correo');
        }
        /* Lugar_trabajo*/
        if($request->input('Lugar_trabajo')==null)
        {
            $OC->Lugar_trabajo = $EsperaDato;
        }else{
            $OC->Lugar_trabajo = $request->input('Lugar_trabajo');
        }

        /* Vigencia*/
        if($request->input('Vigencia')==null)
        {
            $detallesOCModel->Vigencia = $EsperaDato;
        }else{
            $detallesOCModel->Vigencia = $request->input('Vigencia');
        }
        /* Numero_OC */
        // ==========================
        // Logica para manejar OC
        // ==========================
        // Los dos campos de la vista se llaman Numero_OC; el JS deshabilita
        // el que no está activo. Si se eligió "N/A", se guarda ese valor.
        $ocNombre = $request->input('TieneOC') === 'n/a'
            ? 'N/A'
            : trim((string) $request->input('Numero_OC'));

        if ($ocNombre === '') {
            $OC->Num_OC = $EsperaDato;
        } else {
            $OC->Num_OC = $ocNombre;
        }

        /* Requisicion*/
        if($request->input('Requisicion')==null)
        {
            $OC->Requisicion = $EsperaDato;
        }else{
            $OC->Requisicion = $request->input('Requisicion');
        }

        if($request->input('Proyecto')==null)
        {
            $OC->Proyecto = $EsperaDato;
        }else{
            $OC->Proyecto = $request->input('Proyecto');
        }

        $OC->Estatus = $request->input('Estatus');

        // Validar que se ha enviado el archivo de factura
        if ($request->hasFile('OC_archivo') && $request->file('OC_archivo')->isValid()) {
            $pdf = $request->file('OC_archivo');
            // Obtener el numero consecutivo
            $lastFile = collect(Storage::disk('public')->files('Ventas/OC'))
                ->filter(function ($file) {
                    return preg_match('/^\d+_/', basename($file));
                })
                ->sort()
                ->last();
            $lastNumber = 0;
            if ($lastFile) {
                $lastNumber = (int)explode('_', basename($lastFile))[0];
            }
            // Incrementar el numero consecutivo
            $newNumber = $lastNumber + 1;
            $newFileNameOC = $newNumber . '_' . $pdf->getClientOriginalName();
            // Guardar el archivo PDF en la carpeta "public/Ventas/OC"
            $pdfPath = $pdf->storeAs('Ventas/OC', $newFileNameOC, 'public');
            // Guardar la ruta en la base de datos
            $OC->OC_archivo = $pdfPath;
        } else {
            // Sin archivo (o seleccion N/A) se guarda el valor que las vistas
            // reconocen como "sin archivo", no el texto N/A.
            $OC->OC_archivo = $EsperaDato;
        }

        // Asignar un cliente por defecto si no se captura ningun cliente
        if (empty($OC->idClientes)) {
            $clientePorDefecto = clientes::first();
            $OC->idClientes = $clientePorDefecto ? $clientePorDefecto->idClientes : 1;
        }

        $OC->save();

        /*Notas */
        if($request->input('Notas')==null)
        {
            $detallesOCModel->Notas = $EsperaDato;
        }else{
            $detallesOCModel->Notas = $request->input('Notas');
        }
        /*Condiciones_pago */
        if($request->input('Condiciones_pago')==null)
        {
            $detallesOCModel->Condiciones_pago = $EsperaDato;
        }else{
            $detallesOCModel->Condiciones_pago = $request->input('Condiciones_pago');
        }
        /*Condiciones_generales */
        if($request->input('Condiciones_generales')==null)
        {
            $detallesOCModel->Condiciones_generales = $EsperaDato;
        }else{
            $detallesOCModel->Condiciones_generales = $request->input('Condiciones_generales');
        }
        // Decodificar el input JSON en un arreglo
        $detallesOC = json_decode((string) $request->input('dynamicTableData'), true);
        $detallesOC = is_array($detallesOC) ? $detallesOC : [];

        $subtotalCentavos = 0;

        foreach ($detallesOC as $detalle) {
            $cantidad = (float) ($detalle['cantidad'] ?? 0);
            $valorUnitario = (float) ($detalle['valor_unitario'] ?? 0);

            $subtotalCentavos += (int) round($cantidad * $valorUnitario * 100);
        }

        $ivaCentavos = (int) round($subtotalCentavos * 0.16);

        $datosOrden = [
            'detallesOC' => $detallesOC,
            'totales' => [
                'subtotal' => $subtotalCentavos / 100,
                'iva' => $ivaCentavos / 100,
                'total' => ($subtotalCentavos + $ivaCentavos) / 100,
            ],
        ];

        // Guardar siempre los datos generales de la OC, aunque no tenga partidas.
        $detallesOCModel->idOC = $OC->idOC;
        $detallesOCModel->Detalles = json_encode($datosOrden, JSON_THROW_ON_ERROR);
        $detallesOCModel->save();

        // Crear un nuevo registro en la firmantes_OS
            $firmantes_OC = new Firmantes_OC;

            /* Firmas */
            $numFirmas = (int) $request->input('numFirmas', 1);
            $firmasPorCantidad = [
                1 => $request->input('Firmas_Reportes1', []),
                2 => $request->input('Firmas_Reportes2', []),
                3 => $request->input('Firmas_Reportes3', []),
                4 => $request->input('Firmas_Reportes4', []),
            ];

            $datosFirmas = $firmasPorCantidad[$numFirmas] ?? [];
            $datosFirmas['numFirmas'] = $numFirmas;
            $firmantes_OC->Nombre_Cargo = json_encode($datosFirmas);
            $firmantes_OC->idOC = $OC->idOC;
            $firmantes_OC->save();

        $this->prepararConfirmacionLinealIdeal($OC);

        return redirect()->route('OC.indexOC');
    }

    /**
     * Display the specified resource.
     */
    public function show(OC $oC)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $OC = OC::where('idOC', $id)->first();
        $detallesOCM = detallesOC::where('idOC',$OC->idOC)->first();
        $catalogo = DB::table('Catalogo_OC')->get();
        $Condiciones_Pago = DB::table('Condiciones_Pago')->get();
        $Condiciones_Generales = DB::table('Condiciones_Generales')->get();
        $idCliente = $OC->idClientes;
        // Obtener todos los clientes excepto el cliente "POR DEFINIR"
        $Cliente = clientes::where('idClientes', $idCliente)->first(); 
        $Nombre_Cliente = $Cliente->Cliente ?? 'POR DEFINIR';
        // Se excluye el cliente "POR DEFINIR", pero se conserva el cliente
        // actual si la OC ya estaba asignada a ese registro.
        $Clientes = clientes::where('Cliente', '!=', 'POR DEFINIR')
            ->orWhere('idClientes', $idCliente)
            ->get();
        // Soporta tanto el formato anterior (lista de detalles) como el formato
        // actual que guarda los detalles junto con sus totales.
        $datosGuardados = $detallesOCM ? json_decode($detallesOCM->Detalles, true) : [];
        $detallesOC = $datosGuardados['detallesOC'] ?? $datosGuardados;
        $detallesOC = is_array($detallesOC) ? array_values($detallesOC) : [];
        $totales = $datosGuardados['totales'] ?? [];

        if (empty($totales) && !empty($detallesOC)) {
            $subtotalCentavos = 0;
            foreach ($detallesOC as $detalle) {
                $cantidad = (float) ($detalle['cantidad'] ?? 0);
                $valorUnitario = (float) ($detalle['valor_unitario'] ?? 0);
                $subtotalCentavos += (int) round($cantidad * $valorUnitario * 100);
            }

            $ivaCentavos = (int) round($subtotalCentavos * 0.16);
            $totales = [
                'subtotal' => $subtotalCentavos / 100,
                'iva' => $ivaCentavos / 100,
                'total' => ($subtotalCentavos + $ivaCentavos) / 100,
            ];
        }

        $totales = array_merge([
            'subtotal' => 0,
            'iva' => 0,
            'total' => 0,
        ], is_array($totales) ? $totales : []);

    $Firmantes = Firmantes_OC::where('idOC',$OC->idOC)->first();
    // Decodificar JSON de la columna 'Detalles'
        $Firmas = $Firmantes ? json_decode($Firmantes->Nombre_Cargo, true) : [];
        // Obtener el numero de firmas
        $numFirmas = $Firmas['numFirmas'] ?? 1;

        $comentarios = $this->comentariosDeOC($OC->idOC);
        $comentariosRevision = $comentarios['revision'];
        $comentariosVentas = $comentarios['ventas'];

        return view('OC.edit', compact('id','OC','detallesOC','catalogo','detallesOCM','Nombre_Cliente','Clientes','totales','Condiciones_Pago','Condiciones_Generales','Firmas','numFirmas','comentariosRevision','comentariosVentas'));
    }

    /**
     * Duplica una cotización y devuelve la ruta de edición de la copia.
     */
    public function copiarOC($id)
    {
        $original = OC::find($id);

        if (!$original) {
            return response()->json([
                'success' => false,
                'message' => 'La cotización original no existe.',
            ], 404);
        }

        DB::beginTransaction();
        $archivoCopiaCreado = null;

        try {
            // Copia los datos generales de la cotización.
            $copia = $original->replicate();
            $copia->Estatus = 'OC';
            $copia->Revision_OC = null;
            $copia->Revision_Marcas = null;
            $copia->Revision_Autor = null;
            $copia->Revision_At = null;

            // Duplica el archivo de la OC para que ambas cotizaciones tengan
            // su propio archivo y eliminar una no afecte a la otra.
            $archivoCopia = $original->OC_archivo;
            if ($archivoCopia && Storage::disk('public')->exists($archivoCopia)) {
                Storage::disk('public')->makeDirectory('Ventas/OC');
                $nombreOriginal = preg_replace('/^\d+_/', '', basename($archivoCopia));
                $ultimoArchivo = collect(Storage::disk('public')->files('Ventas/OC'))
                    ->filter(function ($file) {
                        return preg_match('/^\d+_/', basename($file));
                    })
                    ->sort()
                    ->last();
                $ultimoNumero = $ultimoArchivo ? (int) explode('_', basename($ultimoArchivo))[0] : 0;

                do {
                    $ultimoNumero++;
                    $nuevoArchivo = 'Ventas/OC/' . $ultimoNumero . '_' . $nombreOriginal;
                } while (Storage::disk('public')->exists($nuevoArchivo));

                if (!Storage::disk('public')->copy($archivoCopia, $nuevoArchivo)) {
                    throw new \RuntimeException('No se pudo copiar el archivo de la cotización.');
                }

                $archivoCopia = $nuevoArchivo;
                $archivoCopiaCreado = $nuevoArchivo;
            }
            $copia->OC_archivo = $archivoCopia;
            $copia->save();

            // Copia los datos de contacto, conceptos, totales y condiciones.
            foreach (detallesOC::where('idOC', $original->idOC)->get() as $detalleOriginal) {
                $detalleCopia = $detalleOriginal->replicate();
                $detalleCopia->idOC = $copia->idOC;
                $detalleCopia->Revision_dOC = null;
                $detalleCopia->save();
            }

            // Copia los firmantes configurados.
            foreach (Firmantes_OC::where('idOC', $original->idOC)->get() as $firmanteOriginal) {
                $firmanteCopia = $firmanteOriginal->replicate();
                $firmanteCopia->idOC = $copia->idOC;
                $firmanteCopia->save();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cotización copiada correctamente.',
                'redirect' => route('OC.edit', ['id' => $copia->idOC]),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($archivoCopiaCreado && Storage::disk('public')->exists($archivoCopiaCreado)) {
                Storage::disk('public')->delete($archivoCopiaCreado);
            }

            Log::error('Error al copiar la OC ' . $id . ': ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo copiar la cotización. Consultar al Administrador.',
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function updateOC(Request $request, $id)
    {
        //dd($request->all());
        /*$request->validate([
            'Numero_OC' => 'required|string',
            'Requisicion' => 'required|string',
            'Proyecto' => 'required|string',
            'Lugar_trabajo' => 'required|string',
        ]);*/

        $OC = OC::find($id);

        if (!$OC) {
            return back()->withErrors([
                'OC' => 'La Cotización no existe.',
            ]);
        }

        // El id de la ruta es el de la OC, no el de detalles_OC.
        $detallesOCModel = detallesOC::firstOrNew(['idOC' => $OC->idOC]);
	    // ==========================
        // Logica para manejar Contrato
        // ==========================
        // Logica para manejar el campo Contrato
        if ($request->input('TieneContrato') === "no") {

            // Si el usuario altera el value o no llegue, se recalcula en backend
            $actual = $request->input('Contrato');
            /*if($actual === 'N/A' || $actual === 'n/a' || $actual === null || $actual === '') {
                $actual = 'N/A';
                $OC->Contrato = $actual;
            }*/
            // Verificar que realmente tenga el formato correcto
            if (!$actual || !preg_match('/^AICO-INT-[0-9]{4}$/', $actual)) {

                $registros = OC::where('Contrato', 'LIKE', 'AICO-INT-%')
                            ->orderBy('Contrato', 'DESC')
                            ->value('Contrato');
                $ultimoNumero = $registros ? intval(substr($registros, strrpos($registros, '-') + 1)) : 0;
                $nuevo = "AICO-INT-" . str_pad($ultimoNumero + 1, 4, '0', STR_PAD_LEFT);

                $OC->Contrato = $nuevo;

            } else {
                // Si el frontend envia un contrato valido, se utiliza ese
                $OC->Contrato = $actual;
            }
        } elseif ($request->input('TieneContrato') === "si") {
            $OC->Contrato = $request->input('Contrato');
        } else {
            $OC->Contrato = $request->input('Contrato', 'N/A');
            
        }

        // Cliente: puede ser uno existente (select) o uno nuevo (input).
        $clienteNombre = $request->input('TieneCliente') === 'si'
            ? $request->input('ClienteSelect')
            : $request->input('ClienteInput');

        if ($clienteNombre !== null && trim((string) $clienteNombre) !== '') {
            $clienteNombre = trim((string) $clienteNombre);
            $cliente = clientes::where('Cliente', $clienteNombre)->first();

            if (!$cliente) {
                $cliente = new clientes();
                $cliente->Cliente = $clienteNombre;
                $cliente->RFC = 'ESPERA DE DATO';
                $cliente->Telefono = 'ESPERA DE DATO';
                $cliente->Correo = 'ESPERA DE DATO';
                $cliente->Logo = 'ESPERA DE DATO';
                $cliente->portal_token = (string) Str::uuid();
                $cliente->save();
            }

            $OC->idClientes = $cliente->idClientes;
        }

        // Numero de OC: "N/A" o el numero capturado.
        $numeroOC = trim((string) $request->input('Numero_OC'));

        if ($request->input('TieneOC') === 'n/a' || strtoupper($numeroOC) === 'N/A') {
            $numeroOC = 'N/A';
        } elseif ($numeroOC === '') {
            $numeroOC = 'ESPERA DE DATO';
        }

        // Actualizar los datos de la OC
        $OC->update([
            // Se usa el valor ya calculado por la logica de Contrato.
            'Contrato' => $OC->Contrato,
            'idClientes' => $OC->idClientes,
            'Num_OC' => $numeroOC,
            'Requisicion' => $request->input('Requisicion'),
            'Proyecto' => $request->input('Proyecto'),
            'Lugar_trabajo' => $request->input('Lugar_trabajo'),
            'Fecha_solicitud' => $request->input('Fecha_solicitud'),
            'Tipo_servicio' => $request->input('Tipo_servicio'),
        ]);

        $detallesOCModel->update([
            'NumCotizacion' => $request->input('NumCotizacion'),
            'SolicitudCliente' => $request->input('SolicitudCliente'),
            'Contacto' => $request->input('Contacto'),
            'Puesto' => $request->input('Puesto'),
            'Ciudad' => $request->input('Ciudad'),
            'Telefono' => $request->input('Telefono'),
            'Correo' => $request->input('Correo'),
            'Vigencia' => $request->input('Vigencia'),
            'Notas' => $request->input('Notas'),
            'Condiciones_pago' => $request->input('Condiciones_pago'),
            'Condiciones_generales' => $request->input('Condiciones_generales'),
        ]);
        // Eliminar el archivo PDF anterior si existe y se proporciona uno nuevo
        if ($request->hasFile('OC_archivo') && $request->file('OC_archivo')->isValid()) {
            // Obtener la ruta del archivo anterior desde la base de datos
            $rutaAnterior = $OC->OC_archivo;
            // Verificar si existe una ruta anterior y eliminar el archivo correspondiente
            if ($rutaAnterior && Storage::disk('public')->exists($rutaAnterior)) {
                Storage::disk('public')->delete($rutaAnterior);
            }
            // Guardar el nuevo archivo PDF
            $pdf = $request->file('OC_archivo');
            // Obtener el numero consecutivo
            $lastFile = collect(Storage::disk('public')->files('Ventas/OC'))
                ->filter(function ($file) {
                    return preg_match('/^\d+_/', basename($file));
                })
                ->sort()
                ->last();
            $lastNumber = 0;
            if ($lastFile) {
                $lastNumber = (int)explode('_', basename($lastFile))[0];
            }
            // Incrementar el numero consecutivo
            $newNumber = $lastNumber + 1;
            $newFileNameOC = $newNumber . '_' . $pdf->getClientOriginalName();
            
            $pdfPath = $pdf->storeAs('Ventas/OC', $newFileNameOC, 'public');
            // Actualizar la ruta de la OC_archivo en la base de datos
            $OC->OC_archivo = $pdfPath;
            $OC->save();
        }

        // Decodificar el input JSON en un arreglo
        $request->validate([
            'dynamicTableData' => 'required|json',
        ]);

        $detallesOC = json_decode($request->input('dynamicTableData'), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($detallesOC) || !array_is_list($detallesOC)) {
            return back()->withErrors([
                'dynamicTableData' => 'Los detalles de la orden tienen un formato inválido.',
            ])->withInput();
        }

        $subtotalCentavos = 0;
        foreach ($detallesOC as $detalle) {
            $cantidad = is_array($detalle) && is_numeric($detalle['cantidad'] ?? null)
                ? (float) $detalle['cantidad']
                : 0;
            $valorUnitario = is_array($detalle) && is_numeric($detalle['valor_unitario'] ?? null)
                ? (float) $detalle['valor_unitario']
                : 0;

            $subtotalCentavos += (int) round($cantidad * $valorUnitario * 100);
        }

        $ivaCentavos = (int) round($subtotalCentavos * 0.16);
        $detallesJSON = json_encode([
            'detallesOC' => $detallesOC,
            'totales' => [
                'subtotal' => $subtotalCentavos / 100,
                'iva' => $ivaCentavos / 100,
                'total' => ($subtotalCentavos + $ivaCentavos) / 100,
            ],
        ], JSON_THROW_ON_ERROR);

        $detallesOCModel = detallesOC::firstOrNew(['idOC' => $OC->idOC]);
        $detallesOCModel->Detalles = $detallesJSON;
        $detallesOCModel->save();

        // Buscar las firmas por la orden de servicio; $id no es la clave primaria de Firmantes_OS.
        $firmantes_OS = Firmantes_OC::firstOrNew([
            'idOC' => $OC->idOC,
        ]);

        /* Firmas */
        $numFirmas = (int) $request->input('numFirmas', 1);
        $firmasPorCantidad = [
            1 => $request->input('Firmas_Reportes1', []),
            2 => $request->input('Firmas_Reportes2', []),
            3 => $request->input('Firmas_Reportes3', []),
            4 => $request->input('Firmas_Reportes4', []),
        ];

        $datosFirmas = $firmasPorCantidad[$numFirmas] ?? [];
        $datosFirmas['numFirmas'] = $numFirmas;
        $firmantes_OS->Nombre_Cargo = json_encode($datosFirmas);
        $firmantes_OS->save();

        $OC->refresh();
        $this->prepararConfirmacionLinealIdeal($OC);

        return redirect()->route('OC.indexOC');
    }

    /**
     * Guarda los cambios realizados durante la revision de la OC:
     * marcas del PDF, estatus, autor/fecha y el nuevo comentario del historial.
     */
    public function updateOC_Revision(Request $request, $id)
    {
        $OC = OC::find($id);

        if (!$OC) {
            abort(404, 'Orden de compra no encontrada.');
        }

        // Solo un administrador o super administrador puede finalizar la revisión.
        $usuario = auth()->user();
        $rol = $usuario ? trim((string) $usuario->rol) : '';

        if (!in_array($rol, ['Administrador', 'Super Administrador', 'Ventas'], true)) {
            abort(403, 'No tiene permisos para finalizar una orden de compra en revisión.');
        }

        // Validar el detalle dinamico antes de guardar para no dejar cambios a medias.
        $detallesPayload = json_decode((string) $request->input('dynamicTableData'), true);
        if (!is_array($detallesPayload) || !array_is_list($detallesPayload)) {
            return back()->withErrors([
                'dynamicTableData' => 'Los detalles de la orden tienen un formato inválido.',
            ])->withInput();
        }

        $cambiosAntes = $this->snapshotCambiosOC($OC);

        // Reutiliza la misma logica del formulario de edicion de la OC.
        $this->updateOC($request, $id);
        $OC->refresh();

        $cambiosDespues = $this->snapshotCambiosOC($OC);
        $this->registrarCambiosOC($OC, $cambiosAntes, $cambiosDespues);

        // La version se toma del estatus actual (por ejemplo "Revision: V2").
        $revision = '';

        if (preg_match('/V\s*(\d+)/i', (string) $OC->Estatus, $coincidencias)) {
            $revision = 'V' . (int) $coincidencias[1];
        } else {
            $revision = 'V1';
        }

        // Solo se guardan las marcas si el JSON recibido es valido y no es vacio.
        $marcasGuardadas = null;
        $marcasInput = $request->input('Revision_Marcas');

        if (is_string($marcasInput)) {
            $marcasDecodificadas = json_decode($marcasInput, true);
            if (is_array($marcasDecodificadas) && !empty($marcasDecodificadas)) {
                $marcasGuardadas = $marcasInput;
            }
        }

        $comentarioRevision = trim((string) $request->input('Revision_OC'));

        $datosRevision = [
            'Revision_Marcas' => $marcasGuardadas,
            'Estatus' => 'Revisado ' . $revision,
            'Revision_Autor' => auth()->user()->name ?? null,
            'Revision_At' => now(),
        ];

        $OC->update($datosRevision);

        if ($comentarioRevision !== '') {
            OCComentario::create([
                'idOC' => $OC->idOC,
                'tipo' => 'revision',
                'revision' => $revision,
                'comentario' => $comentarioRevision,
                'autor' => auth()->user()->name ?? null,
                'idUsers' => auth()->id(),
            ]);

            try {
                $this->notificarComentarioOC(
                    $OC,
                    'revision',
                    $comentarioRevision,
                    auth()->user()->name ?? null
                );
            } catch (\Throwable $e) {
                Log::error('No se pudieron enviar las notificaciones del comentario de revisión de OC.', [
                    'idOC' => $OC->idOC,
                    'exception' => $e,
                ]);
            }
        }

        return redirect()->route('OC.indexOC_AD')
            ->with('success', 'La revisión de Cotización se guardó correctamente.');
    }

    /**
     * Guarda el comentario que agrega ventas después de revisar una OC.
     * Cada envío se agrega al historial de OC_Comentarios.
     */
    public function guardarComentarioVentas(Request $request, $id)
    {
        $request->validate([
            'Comentario_Ventas' => 'required|string|max:4000',
        ], [
            'Comentario_Ventas.required' => 'Escribe un comentario antes de guardarlo.',
            'Comentario_Ventas.max' => 'El comentario no puede superar los 4000 caracteres.',
        ]);

        $OC = OC::where('idOC', $id)->first();

        if (!$OC) {
            abort(404, 'Orden de compra no encontrada.');
        }

        $comentarioVentas = trim((string) $request->input('Comentario_Ventas'));

        $revisionActual = '';
        if (preg_match('/V\s*(\d+)/i', (string) $OC->Estatus, $coincidencias)) {
            $revisionActual = 'V' . (int) $coincidencias[1];
        }

        // Cada envio se agrega al historial de OC_Comentarios.
        OCComentario::create([
            'idOC' => $OC->idOC,
            'tipo' => 'ventas',
            'revision' => $revisionActual ?: null,
            'comentario' => $comentarioVentas,
            'autor' => auth()->user()->name ?? null,
            'idUsers' => auth()->id(),
        ]);

        try {
            $this->notificarComentarioOC(
                $OC,
                'ventas',
                $comentarioVentas,
                auth()->user()->name ?? null
            );
        } catch (\Throwable $e) {
            Log::error('No se pudieron enviar las notificaciones del comentario de ventas de OC.', [
                'idOC' => $OC->idOC,
                'exception' => $e,
            ]);
        }

        return redirect()
            ->route('OC.revisionPDF', ['id' => $OC->idOC])
            ->with('success', 'Tu comentario se guardó correctamente.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $OC = OC::find($id);

        if (!$OC) {
            return response()->json([
                'success' => false,
                'message' => 'Orden de compra no encontrada',
            ], 404);
        }

        try {
            // Primero se eliminan todos los registros que dependen de la OC.
            // Si queda alguno, MySQL bloquea el DELETE por las llaves foraneas.
            DB::transaction(function () use ($OC) {
                DB::table('lineal_ideal')->where('idOC', $OC->idOC)->delete();
                DB::table('firmantes_oc')->where('idOC', $OC->idOC)->delete();
                OCComentario::where('idOC', $OC->idOC)->delete();
                OCCambio::where('idOC', $OC->idOC)->delete();
                detallesOC::where('idOC', $OC->idOC)->delete();

                $OC->delete();
            });
        } catch (\Throwable $e) {
            Log::error('Error al eliminar la OC ' . $OC->idOC . ': ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No se pudo eliminar la OC. Puede que siga relacionada con otro registro.',
            ], 500);
        }

        // El archivo se elimina despues de que la transaccion haya confirmado.
        if ($OC->OC_archivo && Storage::disk('public')->exists($OC->OC_archivo)) {
            Storage::disk('public')->delete($OC->OC_archivo);
        }

        return response()->json([
            'success' => true,
            'message' => 'Orden de compra eliminada exitosamente',
        ]);
    }

    /**
     * Envi­a Cotización a revision.
     *
     * Si es la primera vez usa "V1". Si la OC ya fue revisada
     * ("Revisado V1", "Revisado V2", ...) el nuevo envío crea la
     * siguiente version ("V2", "V3", ...). Si ya está en revisión,
     * conserva la version actual.
     */
    public function enviarRevision($id)
    {
        $OC = OC::find($id);

        if (!$OC) {
            return response()->json([
                'success' => false,
                'message' => 'Orden de compra no encontrada',
            ], 404);
        }

        $estatusActual = trim((string) $OC->Estatus);
        $revision = '';

        if (preg_match('/V\s*(\d+)/i', $estatusActual, $coincidencias)) {
            $revision = 'V' . (int) $coincidencias[1];
        }

        if ($revision === '') {
            $revision = 'V1';
        }

        // Si la revision anterior ya termina, este envio inicia la siguiente.
        if (stripos($estatusActual, 'Revisado') === 0) {
            $revision = $this->siguienteRevision($revision);
        }

        $OC->Estatus = 'Revision: ' . $revision;
        $OC->Revision_Autor = null;
        $OC->Revision_At = null;
        $OC->save();

        $autorEnvio = auth()->user()->name ?? 'Ventas';
        $numeroOCEnvio = trim((string) ($OC->Num_OC ?? ''));
        $numeroOCEnvio = $numeroOCEnvio !== '' ? $numeroOCEnvio : ('#' . $OC->idOC);
        $numeroOCEnvio = Str::limit($numeroOCEnvio, 40);
        $asuntoEnvio = 'Orden de compra enviada a revision: ' . $numeroOCEnvio;
        $mensajeCortoEnvio = Str::limit($asuntoEnvio, 120);
        $mensajeLargoEnvio = Str::limit($autorEnvio . ' envio la OC ' . $numeroOCEnvio . ' a revision.', 250);
        $mensajeEmailEnvio = '<strong>' . e($autorEnvio) . '</strong><br>'
            . 'envio la Cotización <strong>' . e($numeroOCEnvio) . '</strong> a revision.';
        $urlEnvio = route('OC.revisionPDF', ['id' => $OC->idOC]);

        try {
            $this->enviarNotificacionesOC(
                $OC,
                $asuntoEnvio,
                $mensajeCortoEnvio,
                $mensajeLargoEnvio,
                $mensajeEmailEnvio,
                'revision',
                $urlEnvio
            );
        } catch (\Throwable $e) {
            Log::error('No se pudieron enviar las notificaciones de envio a revision de OC.', [
                'idOC' => $OC->idOC,
                'exception' => $e,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'La Cotización fue enviada a revision.',
            'estatus' => $OC->Estatus,
            'revision' => $revision,
        ]);
    }

    /**
     * Toma una fotografia de los datos editables de la OC para detectar
     * los cambios que realiza el revisor.
     */
    private function snapshotCambiosOC(OC $OC): array
    {
        $detalle = detallesOC::where('idOC', $OC->idOC)->first();

        return [
            'oc' => $OC->getAttributes(),
            'detalle' => $detalle ? $detalle->getAttributes() : [],
            'items' => $this->itemsDetalleOC($detalle),
        ];
    }

    private function itemsDetalleOC(?detallesOC $detalle): array
    {
        if (!$detalle || empty($detalle->Detalles)) {
            return [];
        }

        $datos = json_decode($detalle->Detalles, true);
        if (!is_array($datos)) {
            return [];
        }

        $items = $datos['detallesOC'] ?? $datos;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * Registra en oc_cambios los campos que modifico un administrador o
     * super administrador durante la revision de la OC.
     */
    private function registrarCambiosOC(OC $OC, array $antes, array $despues): void
    {
        $usuario = auth()->user();
        $rol = $usuario ? trim((string) $usuario->rol) : '';

        if (!in_array($rol, ['Administrador', 'Super Administrador'], true)) {
            return;
        }

        $idDetalle = $despues['detalle']['idDetalles_OC']
            ?? $antes['detalle']['idDetalles_OC']
            ?? null;

        $clientes = clientes::pluck('Cliente', 'idClientes');
        $catalogos = DB::table('Catalogo_OC')->pluck('Nombre', 'idCatalogo_OC');

        $valorCliente = function ($id) use ($clientes) {
            if ($id === null || $id === '') {
                return '';
            }

            return $clientes[$id] ?? (string) $id;
        };

        $valorCatalogo = function ($id) use ($catalogos) {
            if ($id === null || $id === '') {
                return '';
            }

            return $catalogos[$id] ?? (string) $id;
        };

        $valorArchivo = function ($ruta) {
            $ruta = trim((string) $ruta);

            if ($ruta === '' || in_array(strtoupper($ruta), ['ESPERA DE DATO', 'ESPERA DE DATOS', 'N/A'], true)) {
                return '';
            }

            return basename($ruta);
        };

        $cambios = [];
        $registradoEn = now();

        $registrar = function (
            string $tabla,
            string $ambito,
            ?int $fila,
            string $campo,
            $anterior,
            $nuevo
        ) use (&$cambios, $OC, $idDetalle, $usuario, $registradoEn) {
            $anterior = $this->normalizarValorAuditoria($anterior);
            $nuevo = $this->normalizarValorAuditoria($nuevo);

            if ($anterior === $nuevo) {
                return;
            }

            $cambios[] = [
                'idOC' => $OC->idOC,
                'idDetalles_OC' => $idDetalle,
                'tabla' => $tabla,
                'ambito' => $ambito,
                'fila' => $fila,
                'campo' => $campo,
                'valor_anterior' => $anterior,
                'valor_nuevo' => $nuevo,
                'modificado_por' => $usuario->name ?? null,
                'modificado_at' => $registradoEn,
                'visto_por_ventas' => 0,
            ];
        };

        $camposOC = [
            'Contrato' => 'Contrato',
            'idClientes' => 'Cliente',
            'Num_OC' => 'Número de OC',
            'Requisicion' => 'Requisición',
            'Proyecto' => 'Proyecto',
            'Lugar_trabajo' => 'Lugar de trabajo',
            'Fecha_solicitud' => 'Fecha de solicitud',
            'Tipo_servicio' => 'Tipo de servicio',
            'OC_archivo' => 'Orden de compra original',
        ];

        foreach ($camposOC as $campo => $etiqueta) {
            $anterior = $antes['oc'][$campo] ?? null;
            $nuevo = $despues['oc'][$campo] ?? null;

            if ($campo === 'idClientes') {
                $anterior = $valorCliente($anterior);
                $nuevo = $valorCliente($nuevo);
            } elseif ($campo === 'OC_archivo') {
                $anterior = $valorArchivo($anterior);
                $nuevo = $valorArchivo($nuevo);
            }

            $registrar('OC', 'oc', null, $etiqueta, $anterior, $nuevo);
        }

        $camposDetalle = [
            'NumCotizacion' => 'Número de cotización',
            'SolicitudCliente' => 'Solicitud del cliente',
            'Contacto' => 'Contacto',
            'Puesto' => 'Puesto',
            'Ciudad' => 'Ciudad',
            'Telefono' => 'Teléfono',
            'Correo' => 'Correo',
            'Vigencia' => 'Vigencia',
            'Notas' => 'Notas',
            'Condiciones_pago' => 'Condiciones de pago',
            'Condiciones_generales' => 'Condiciones generales',
        ];

        foreach ($camposDetalle as $campo => $etiqueta) {
            $registrar(
                'detalles_OC',
                'detalle',
                null,
                $etiqueta,
                $antes['detalle'][$campo] ?? null,
                $despues['detalle'][$campo] ?? null
            );
        }

        $camposDinamicos = [
            'item' => 'Ítem',
            'catalogo_id' => 'Catálogo',
            'descripcion' => 'Descripción',
            'cantidad' => 'Cantidad',
            'unidad' => 'Unidad',
            'valor_unitario' => 'Valor unitario',
            'valor_total' => 'Valor total',
        ];

        $itemsAntes = $antes['items'];
        $itemsDespues = $despues['items'];
        $totalFilas = max(count($itemsAntes), count($itemsDespues));

        for ($i = 0; $i < $totalFilas; $i++) {
            $anterior = $itemsAntes[$i] ?? null;
            $nuevo = $itemsDespues[$i] ?? null;
            $fila = $i + 1;

            if ($anterior === null || $nuevo === null) {
                $esAgregada = $anterior === null;

                $registrar(
                    'detalles_OC',
                    'detalle_dinamico',
                    $fila,
                    'Fila ' . $fila . ($esAgregada ? ' (agregada)' : ' (eliminada)'),
                    $esAgregada ? '' : 'Detalle eliminado',
                    $esAgregada ? 'Detalle agregado' : ''
                );
                continue;
            }

            if (!is_array($anterior) || !is_array($nuevo)) {
                continue;
            }

            foreach ($camposDinamicos as $campo => $etiqueta) {
                $valorAnterior = $anterior[$campo] ?? null;
                $valorNuevo = $nuevo[$campo] ?? null;

                if ($campo === 'catalogo_id') {
                    $valorAnterior = $valorCatalogo($valorAnterior);
                    $valorNuevo = $valorCatalogo($valorNuevo);
                }

                $registrar(
                    'detalles_OC',
                    'detalle_dinamico',
                    $fila,
                    'Fila ' . $fila . ' - ' . $etiqueta,
                    $valorAnterior,
                    $valorNuevo
                );
            }
        }

        if (empty($cambios)) {
            return;
        }

        OCCambio::insert($cambios);
    }

    private function normalizarValorAuditoria($valor): string
    {
        if ($valor === null) {
            return '';
        }

        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        if (is_array($valor) || is_object($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE) ?: '';
        }

        return trim((string) $valor);
    }

    /**
     * Devuelve la siguiente version a partir de una cadena tipo "V1".
     */
    private function siguienteRevision(string $revision): string
    {
        if (preg_match('/^V\s*(\d+)$/i', trim($revision), $coincidencias)) {
            return 'V' . ((int) $coincidencias[1] + 1);
        }

        return 'V1';
    }

    /**
     * Construye los datos que necesita la plantilla OC_PDF.
     */
    private function datosPDFOC($id): array
    {
        $OC = OC::find($id);
        $cliente = clientes::find($OC->idClientes);
        $OC->cliente = $cliente; // Agregar el cliente al objeto OC
        $detallesRegistro = detallesOC::where('idOC', $id)->first();

        $notas = trim((string) ($detallesRegistro?->Notas ?? ''));
        if (in_array(strtoupper($notas), ['', 'ESPERA DE DATO', 'ESPERA DE DATOS'], true)) {
            $notas = '';
        }

        // El JSON se guarda como {detallesOC:[...], totales:{...}}.
        // Se soporta tambien el formato anterior (lista plana de detalles).
        $datosGuardados = $detallesRegistro ? json_decode($detallesRegistro->Detalles, true) : [];
        $detallesOC = $datosGuardados['detallesOC'] ?? $datosGuardados;
        $detallesOC = is_array($detallesOC) ? array_values($detallesOC) : [];
        $detallesOC = collect($detallesOC)->map(fn ($detalle) => (object) $detalle);
        $totales = $datosGuardados['totales'] ?? [];
        $totales = array_merge([
            'subtotal' => 0,
            'iva' => 0,
            'total' => 0,
        ], is_array($totales) ? $totales : []);
        $firmantes = Firmantes_OC::where('idOC', $id)->first();
        $Firmas_Reportes = $firmantes ? json_decode($firmantes->Nombre_Cargo, true) : [];
        $numFirmas = (int) ($Firmas_Reportes['numFirmas'] ?? 1);

        $Logo = public_path('images/Logo_AICO_R.jpg');

        return [
            'title' => 'Manifiesto PDF',
            'OC' => $OC,
            'detallesOC' => $detallesOC,
            'notas' => $notas,
            'totales' => $totales,
            'detallesRegistro' => $detallesRegistro,
            'numFirmas' => $numFirmas,
            'Firmas_Reportes' => $Firmas_Reportes,
            'Logo' => $Logo,
        ];
    }

    public function OC_PDF($id)
    {
        $pdf = PDF::loadView('OC.OC_PDF', $this->datosPDFOC($id));

        return $pdf->stream('OC.PDF');
    }

    /**
     * Devuelve las marcas guardadas de una OC como arreglo.
     */
    private function marcasDeOC(OC $OC): array
    {
        if (empty($OC->Revision_Marcas)) {
            return [];
        }

        $marcasDecodificadas = json_decode($OC->Revision_Marcas, true);

        return is_array($marcasDecodificadas) ? $marcasDecodificadas : [];
    }

    /**
     * Devuelve el historial de comentarios de una OC separado por tipo.
     */
    private function comentariosDeOC($id): array
    {
        $comentarios = OCComentario::where('idOC', $id)
            ->orderBy('created_at')
            ->orderBy('idComentario')
            ->get();

        return [
            'revision' => $comentarios->where('tipo', 'revision')->values(),
            'ventas' => $comentarios->where('tipo', 'ventas')->values(),
        ];
    }

    /**
     * Genera una copia del PDF de la OC con las marcas de revision ya
     * incrustadas, para descargarla o imprimirla.
     */
    public function OC_PDF_Marcas($id)
    {
        $OC = OC::where('idOC', $id)->first();

        if (!$OC) {
            abort(404, 'Orden de compra no encontrada.');
        }

        $marcas = $this->marcasDeOC($OC);
        $pdfBase = PDF::loadView('OC.OC_PDF', $this->datosPDFOC($id))->output();

        if (empty($marcas)) {
            return response($pdfBase, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="OC_' . $id . '_marcas.pdf"',
                'Content-Length' => strlen($pdfBase),
            ]);
        }

        $archivoTemporal = tempnam(sys_get_temp_dir(), 'oc_pdf_');
        file_put_contents($archivoTemporal, $pdfBase);

        try {
            $pdf = new Fpdi();
            $totalPaginas = $pdf->setSourceFile($archivoTemporal);

            $marcasPorPagina = [];
            foreach ($marcas as $marca) {
                if (!is_array($marca) || !isset($marca['page'], $marca['strokes']) || !is_array($marca['strokes'])) {
                    continue;
                }

                $pagina = (int) $marca['page'];

                if ($pagina < 1) {
                    continue;
                }

                $marcasPorPagina[$pagina] = array_merge(
                    $marcasPorPagina[$pagina] ?? [],
                    $marca['strokes']
                );
            }

            for ($numeroPagina = 1; $numeroPagina <= $totalPaginas; $numeroPagina++) {
                $plantilla = $pdf->importPage($numeroPagina);
                $tamano = $pdf->getTemplateSize($plantilla);

                $pdf->AddPage($tamano['orientation'], [$tamano['width'], $tamano['height']]);
                $pdf->useTemplate($plantilla, 0, 0, $tamano['width'], $tamano['height']);

                if (!empty($marcasPorPagina[$numeroPagina])) {
                    $this->dibujarMarcasEnPDF(
                        $pdf,
                        $marcasPorPagina[$numeroPagina],
                        $tamano['width'],
                        $tamano['height']
                    );
                }
            }

            $pdfConMarcas = $pdf->Output('S');
        } finally {
            @unlink($archivoTemporal);
        }

        return response($pdfConMarcas, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="OC_' . $id . '_marcas.pdf"',
            'Content-Length' => strlen($pdfConMarcas),
        ]);
    }

    /**
     * Dibuja las marcas (mano alzada, rectangulos y elipses) sobre una pagina
     * del PDF. Las coordenadas guardadas estan normalizadas de 0 a 1.
     */
    private function dibujarMarcasEnPDF(Fpdi $pdf, array $marcas, float $ancho, float $alto): void
    {
        foreach ($marcas as $marca) {
            if (!is_array($marca)) {
                continue;
            }

            $tipo = $marca['type'] ?? 'free';
            [$r, $g, $b] = $this->colorRGB($marca['color'] ?? '#e00000');

            $pdf->SetDrawColor($r, $g, $b);
            $pdf->SetLineWidth(max(0.1, ((float) ($marca['width'] ?? 0.003)) * $ancho));

            if ($tipo === 'free') {
                $puntos = $marca['points'] ?? [];

                if (!is_array($puntos) || empty($puntos)) {
                    continue;
                }

                $coordenadas = [];
                foreach ($puntos as $punto) {
                    if (!is_array($punto) || count($punto) < 2) {
                        continue;
                    }

                    $coordenadas[] = [
                        ((float) $punto[0]) * $ancho,
                        ((float) $punto[1]) * $alto,
                    ];
                }

                if (count($coordenadas) === 1) {
                    $pdf->Line($coordenadas[0][0], $coordenadas[0][1], $coordenadas[0][0] + 0.1, $coordenadas[0][1]);
                    continue;
                }

                for ($i = 1; $i < count($coordenadas); $i++) {
                    $pdf->Line(
                        $coordenadas[$i - 1][0],
                        $coordenadas[$i - 1][1],
                        $coordenadas[$i][0],
                        $coordenadas[$i][1]
                    );
                }

                continue;
            }

            $x1 = ((float) ($marca['x1'] ?? 0)) * $ancho;
            $y1 = ((float) ($marca['y1'] ?? 0)) * $alto;
            $x2 = ((float) ($marca['x2'] ?? 0)) * $ancho;
            $y2 = ((float) ($marca['y2'] ?? 0)) * $alto;

            if ($tipo === 'rect') {
                $pdf->Rect(min($x1, $x2), min($y1, $y2), abs($x2 - $x1), abs($y2 - $y1));
            } elseif ($tipo === 'ellipse') {
                $this->dibujarElipsePDF(
                    $pdf,
                    ($x1 + $x2) / 2,
                    ($y1 + $y2) / 2,
                    abs($x2 - $x1) / 2,
                    abs($y2 - $y1) / 2
                );
            }
        }
    }

    /**
     * Aproxima una elipse con segmentos de recta (FPDF no trae Ellipse).
     */
    private function dibujarElipsePDF(Fpdi $pdf, float $cx, float $cy, float $rx, float $ry): void
    {
        $segmentos = 72;
        $anterior = null;

        for ($i = 0; $i <= $segmentos; $i++) {
            $angulo = (2 * M_PI * $i) / $segmentos;
            $x = $cx + $rx * cos($angulo);
            $y = $cy + $ry * sin($angulo);

            if ($anterior !== null) {
                $pdf->Line($anterior[0], $anterior[1], $x, $y);
            }

            $anterior = [$x, $y];
        }
    }

    /**
     * Convierte un color hexadecimal (#rrggbb) a componentes RGB.
     */
    private function colorRGB(string $color): array
    {
        $hex = ltrim(trim($color), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            $hex = 'e00000';
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * Muestra la OC generada junto con las marcas guardadas durante la
     * revision. Es una vista de solo lectura para que el editor pueda ver
     * que se marco y corregir la orden.
     */
    public function revisionPDF($id)
    {
        $datos = $this->datosEdicionOC($id);
        $OC = $datos['OC'];

        $cambios = OCCambio::where('idOC', $OC->idOC)
            ->orderBy('modificado_at')
            ->orderBy('idOC_Cambios')
            ->get();

        // Ventas ve por primera vez los cambios del revisor y se marcan como vistos.
        if (auth()->check() && trim((string) auth()->user()->rol) === 'Ventas') {
            OCCambio::where('idOC', $OC->idOC)
                ->where('visto_por_ventas', 0)
                ->update(['visto_por_ventas' => 1]);
        }

        return view('OC.Revision.ver_marcas', array_merge($datos, [
            'cambios' => $cambios,
        ]));
    }

    /**
     * Crea la notificación del sistema y envía el correo a los roles
     * involucrados en la revision/venta de una OC. Se excluye al autor.
     */
    private function enviarNotificacionesOC(OC $OC, string $asunto, string $mensajeCorto, string $mensajeLargo, string $mensajeEmail, string $tipoLabel, string $url, string $prioridad = 'alta'): void
    {
        $roles = ['Ventas', 'Administrador', 'Super Administrador'];

        $destinatarios = User::query()
            ->where('Estatus', 'ALTA')
            ->whereIn('rol', $roles)
            ->when(auth()->id(), function ($query, $idUsuario) {
                $query->where('id', '!=', $idUsuario);
            })
            ->get();

        foreach ($destinatarios as $destinatario) {
            Notificacion::create([
                'users_id' => $destinatario->id,
                'Mensaje_Corto' => $mensajeCorto,
                'Mensaje_Largo' => $mensajeLargo,
                'url' => $url,
                'leida' => false,
                'prioridad' => $prioridad,
            ]);

            $email = trim((string) $destinatario->email);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            try {
                $destinatario->notify(new OCComentarioNotification(
                    $asunto,
                    $mensajeLargo,
                    $mensajeEmail,
                    $url,
                    $destinatario->name,
                    $tipoLabel,
                    trim((string) ($OC->Num_OC ?? ('#' . $OC->idOC)))
                ));
            } catch (\Throwable $e) {
                Log::error('No se pudo enviar el correo de OC.', [
                    'idOC' => $OC->idOC,
                    'usuario_id' => $destinatario->id,
                    'email' => $email,
                    'exception' => $e,
                ]);
            }
        }

        $correoRemitente = trim((string) config('mail.from.address'));
        $emailsDestinatarios = $destinatarios
            ->pluck('email')
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->all();

        if (
            filter_var($correoRemitente, FILTER_VALIDATE_EMAIL)
            && !in_array(strtolower($correoRemitente), $emailsDestinatarios, true)
        ) {
            $usuarioRemitente = User::where('email', $correoRemitente)->first();

            if ($usuarioRemitente) {
                Notificacion::create([
                    'users_id' => $usuarioRemitente->id,
                    'Mensaje_Corto' => $mensajeCorto,
                    'Mensaje_Largo' => $mensajeLargo,
                    'url' => $url,
                    'leida' => false,
                    'prioridad' => $prioridad,
                ]);
            }

            try {
                if ($usuarioRemitente) {
                    $usuarioRemitente->notify(new OCComentarioNotification(
                        $asunto,
                        $mensajeLargo,
                        $mensajeEmail,
                        $url,
                        $usuarioRemitente->name ?: 'Buzon remitente',
                        $tipoLabel,
                        trim((string) ($OC->Num_OC ?? ('#' . $OC->idOC)))
                    ));
                } else {
                    \Illuminate\Support\Facades\Notification::route('mail', $correoRemitente)
                        ->notify(new OCComentarioNotification(
                            $asunto,
                            $mensajeLargo,
                            $mensajeEmail,
                            $url,
                            'Buzon remitente',
                            $tipoLabel,
                            trim((string) ($OC->Num_OC ?? ('#' . $OC->idOC)))
                        ));
                }
            } catch (\Throwable $e) {
                Log::error('No se pudo enviar la copia de la notificacion de OC al buzón remitente.', [
                    'idOC' => $OC->idOC,
                    'email' => $correoRemitente,
                    'exception' => $e,
                ]);
            }
        }
    }

    private function notificarComentarioOC(OC $OC, string $tipo, string $comentario, ?string $autor): void
    {
        $roles = ['Ventas', 'Administrador', 'Super Administrador'];
        $autor = trim((string) $autor) ?: 'Un usuario';
        $numeroOC = trim((string) ($OC->Num_OC ?? ''));
        $numeroOC = $numeroOC !== '' ? $numeroOC : ('#' . $OC->idOC);
        $numeroOC = Str::limit($numeroOC, 40);
        $tipoLabel = $tipo === 'revision' ? 'revision' : 'ventas';

        $destinatarios = User::query()
            ->where('Estatus', 'ALTA')
            ->whereIn('rol', $roles)
            ->when(auth()->id(), function ($query, $idUsuario) {
                $query->where('id', '!=', $idUsuario);
            })
            ->get();

        $asunto = 'Nuevo comentario de ' . $tipoLabel . ' en la OC ' . $numeroOC;
        $mensajeCorto = Str::limit($asunto, 120);
        $mensajeLargo = Str::limit(
            $autor . ' agregó un comentario de ' . $tipoLabel . ' a la OC ' . $numeroOC . ': ' . $comentario,
            250
        );
        $mensajeEmail = '<strong>' . e($autor) . '</strong><br>'
            . 'agregó un comentario de <strong>' . e($tipoLabel) . '</strong> a la Cotización <strong>' . e($numeroOC) . '</strong>.<br><br>'
            . nl2br(e($comentario));
        $url = route('OC.revisionPDF', ['id' => $OC->idOC]);

        $this->enviarNotificacionesOC($OC, $asunto, $mensajeCorto, $mensajeLargo, $mensajeEmail, $tipoLabel, $url);
    }

    /**
     * Devuelve el historial de comentarios renderizado para actualizar la vista
     * sin recargar toda la pagina.
     */
    public function comentariosOC($id)
    {
        $OC = OC::where('idOC', $id)->first();

        if (!$OC) {
            abort(404, 'Orden de compra no encontrada.');
        }

        $comentarios = $this->comentariosDeOC($OC->idOC);

        return response()->json([
            'html' => view('OC.Revision.partials.comentarios', [
                'comentariosRevision' => $comentarios['revision'],
                'comentariosVentas' => $comentarios['ventas'],
            ])->render(),
        ]);
    }
}
