
@extends('adminlte::page')

@section('title', 'Marcas de revisión')

@section('css')
<style>
    #my-notification .dropdown-menu {
        max-height: 200px;
        overflow-y: auto;
    }

    /* Visor de PDF con marcas */
    #pdfMarcasContenedor {
        height: 80vh;
        overflow: auto;
        background: #525659;
        padding: 10px;
        position: relative;
    }
    .pdf-marca-pagina {
        position: relative;
        margin: 0 auto 12px;
        background: #fff;
        box-shadow: 0 0 6px rgba(0, 0, 0, .45);
    }
    .pdf-marca-pagina canvas {
        display: block;
    }
    .pdf-marca-dibujo {
        position: absolute;
        top: 0;
        left: 0;
        cursor: crosshair;
        touch-action: none;
    }
    /* En esta vista el PDF es de solo lectura. */
    #pdfMarcasContenedor.readonly .pdf-marca-dibujo {
        cursor: default;
        pointer-events: none;
    }
    #pdfMarcasMensaje {
        color: #fff;
        padding: 20px;
        text-align: center;
    }
    .comentarios-revision {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        word-break: break-word;
        margin: 0;
        font-family: inherit;
        font-size: 0.95rem;
    }
    #pdfMarcasContenedor {
        height: 80vh;
        overflow: auto;
    }
    .oc-detalles-scroll {
        overflow-x: auto;
    }
    .oc-detalles-scroll #dynamicTable th:last-child,
    .oc-detalles-scroll #dynamicTable td:last-child {
        position: sticky;
        right: 0;
        background: #fff;
        z-index: 2;
        box-shadow: -2px 0 4px rgba(0, 0, 0, .08);
    }
    .oc-detalles-scroll #dynamicTable thead th:last-child {
        background: #f4f6f9;
    }
    .campo-modificado {
        border-color: #ffc107 !important;
        background-color: #fff8e1 !important;
        box-shadow: 0 0 0 0.15rem rgba(255, 193, 7, .20);
    }
    .campo-modificado-grupo {
        outline: 2px solid rgba(255, 193, 7, .85);
        outline-offset: 4px;
        border-radius: 4px;
    }
    .badge-cambio-campo {
        font-size: .7rem;
        vertical-align: middle;
    }
    #dynamicTable tbody tr.fila-modificada > td {
        background-color: #fff8e1 !important;
    }
</style>
@endsection

@section('content')
<br>
<br>
<br>
<br>
<h3 align="center">Cotización con marcas de revisión</h3>
<br>

@if (session('success'))
    <div class="alert alert-success">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
@endif

<form id="OC" action="{{ route('OC.updateOC_Revision', ['id' => $id]) }}" method="post" enctype="multipart/form-data">
    @csrf
    <input type="hidden" id="Revision_Marcas" name="Revision_Marcas" value="{{ old('Revision_Marcas', $OC->Revision_Marcas) }}">

    <!-- LADO IZQUIERDO: Edición -->
    <div class="row">
        <div class="col-md-6">
                @can('ventas-access')
                    <div class="card card-outline card-primary mb-3">
                        <!-- Contenido del formulario -->
                        <div class="card-header">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-edit"></i>
                                Editar datos de la Cotización
                            </h3>
                        </div>
                        <div class="card-body">
                            @if (($cambios ?? collect())->isNotEmpty())
                                <div class="alert alert-warning py-2 mb-3">
                                    <i class="fas fa-highlighter"></i>
                                    Los campos resaltados en amarillo fueron modificados durante la revisión.
                                </div>
                            @endif

                            @include('OC.partials.edit_form', [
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
                            'sinFormulario' => true,
                            'esRevision' => true,
                            ])
                        </div>
                    </div>
                @endcan
        </div>
    </div>

    <!-- LADO DERECHO: Visor PDF -->
        <div class="col-md-6">
            <div class="card card-outline card-danger">
                <!-- Contenido del visor PDF -->
                <div class="card-header">
                    <h3 class="card-title mb-0">
                        <i class="far fa-file-pdf"></i> Cotización
                        @if (!empty($OC->Estatus))
                            <span class="badge badge-secondary ml-1">{{ $OC->Estatus }}</span>
                        @endif
                        @if (stripos((string) $OC->Estatus, 'Revisado') === 0)
                            <span class="badge badge-info ml-1"
                                title="{{ !empty($OC->Revision_At) ? 'Fecha de revisión: ' . \Carbon\Carbon::parse($OC->Revision_At)->format('d/m/Y H:i') : '' }}">
                                <i class="fas fa-user-check"></i>
                                Revisado por: {{ $OC->Revision_Autor ?: 'No registrado' }}
                            </span>
                        @endif
                    </h3>
                    <div class="card-tools">
                        <a href="{{ route('OC.PDFMarcas', ['id' => $id]) }}" class="btn btn-sm btn-danger" download="OC_{{ $id }}_marcas.pdf">
                            <i class="fas fa-download"></i> Descargar PDF con marcas
                        </a>
                        <a href="{{ route('OC.PDF', ['id' => $id]) }}" target="_blank" class="btn btn-sm btn-primary">
                            <i class="fas fa-file-pdf"></i> Abrir PDF sin marcas
                        </a>
                        <a href="{{ route('OC.edit', ['id' => $id]) }}" class="btn btn-sm btn-secondary">
                            <i class="fas fa-edit"></i> Volver a edición
                        </a>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-light">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Zoom del PDF">
                            <button type="button" class="btn btn-outline-secondary" id="pdfZoomOut" title="Alejar PDF" aria-label="Alejar PDF">
                                <i class="fas fa-minus"></i>
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="pdfZoomReset" title="Restablecer zoom" aria-label="Restablecer zoom">
                                <span id="pdfZoomLevel">100%</span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="pdfZoomIn" title="Acercar PDF" aria-label="Acercar PDF">
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                        <small class="text-muted">Zoom del PDF</small>
                    </div>

                    @if (empty($marcas))
                        <div class="alert alert-warning m-3 mb-0">
                            <i class="fas fa-exclamation-triangle"></i>
                            Esta Cotización no tiene marcas de revisión guardadas.
                        </div>
                    @endif

                    <div id="pdfMarcasContenedor" class="readonly">
                        <div id="pdfMarcasMensaje">Cargando vista previa...</div>
                    </div>
                </div>
                @include('OC.Revision.partials.cambios', ['cambios' => $cambios ?? collect()])
            </div>
        </div>
</form>



<div id="oc-comentarios-historial" data-id="{{ $id }}">
@include('OC.Revision.partials.comentarios', [
    'comentariosRevision' => $comentariosRevision ?? collect(),
    'comentariosVentas' => $comentariosVentas ?? collect(),
])
</div>

@can('ventas-access')
    <div class="card card-outline card-primary">
        <div class="card-header">
            <h3 class="card-title mb-0"><i class="fas fa-comment"></i> Agregar comentario de ventas</h3>
        </div>
        <div class="card-body">
            <form action="{{ route('OC.comentarioVentas', ['id' => $id]) }}" method="POST">
                @csrf
                <div class="form-group mb-2">
                    <label for="Comentario_Ventas">Escribe un nuevo comentario sobre esta revisión</label>
                    <textarea
                        name="Comentario_Ventas"
                        id="Comentario_Ventas"
                        class="form-control @error('Comentario_Ventas') is-invalid @enderror"
                        rows="4"
                        maxlength="4000"
                        required
                        placeholder="Ejemplo: Ya corregí los puntos marcados; favor de revisar...">{{ old('Comentario_Ventas') }}</textarea>
                    @error('Comentario_Ventas')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Agregar comentario
                </button>
                <small class="text-muted ml-2">
                    Cada comentario se guarda por separado y el revisor podrá verlo.
                </small>
            </form>
        </div>
    </div>
@endcan
@stop

@section('js')
<script src="{{ asset('js/pdfjs/pdf.min.js') }}"></script>
<script>
    window.OCRevisionMarcas = {
        pdfUrl: @json(route('OC.PDF', ['id' => $id])),
        workerSrc: @json(asset('js/pdfjs/pdf.worker.min.js')),
        standardFontDataUrl: @json(asset('js/pdfjs/standard_fonts/')),
        marcas: @json($marcas ?? []),
        readonly: true
    };
</script>
<script src="{{ asset('js/OC_revision_marcas.js') }}"></script>

<!-- Incluye jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!--datatable -->
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>
<!--<script src="https://cdn.datatables.net/2.0.8/js/jquery.dataTables.min.js"></script>-->
<link href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/v/bs5/jqc-1.12.4/dt-2.1.4/datatables.min.css" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/v/bs5/jqc-1.12.4/dt-2.1.4/datatables.min.js"></script>
<!--sweet alert -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script src="{{ asset('js/session-handler.js') }}"></script>
<script>
    const updateNotificationUrl = "{{ url('notificaciones/update') }}";
    const viewAllNotificationsUrl = "{{ url('notificacion/index') }}";
</script>
<script src="{{ asset('js/notificaciones.js') }}"></script>
<script>
    const catalogo = @json($catalogo ?? []);
</script>
<script src="{{ asset('js/OC_edit.js') }}"></script>
@php
    $cambiosParaMarcar = ($cambios ?? collect())->map(function ($cambio) {
        return [
            'campo' => (string) ($cambio->campo ?? ''),
            'anterior' => (string) ($cambio->valor_anterior ?? ''),
            'nuevo' => (string) ($cambio->valor_nuevo ?? ''),
            'fila' => $cambio->fila,
        ];
    })->values();
@endphp
<script>
    window.OCRevisionCamposCambiados = @json($cambiosParaMarcar);
</script>
<script>
(function () {
    var cambios = Array.isArray(window.OCRevisionCamposCambiados) ? window.OCRevisionCamposCambiados : [];
    if (!cambios.length) return;

    var mapaCampos = {
        'Contrato': ['[name="Contrato"]', '[name="TieneContrato"]'],
        'Cliente': ['[name="TieneCliente"]', '#campoClienteSelect', '#campoClienteInput'],
        'Número de OC': ['[name="TieneOC"]', '#campoOCInput', '#campoOCInputNA'],
        'Requisición': ['[name="Requisicion"]'],
        'Proyecto': ['[name="Proyecto"]'],
        'Lugar de trabajo': ['[name="Lugar_trabajo"]'],
        'Fecha de solicitud': ['[name="Fecha_solicitud"]'],
        'Tipo de servicio': ['[name="Tipo_servicio"]'],
        'Orden de compra original': ['[name="OC_archivo"]'],
        'Número de cotización': ['[name="NumCotizacion"]'],
        'Solicitud del cliente': ['[name="SolicitudCliente"]'],
        'Contacto': ['[name="Contacto"]'],
        'Puesto': ['[name="Puesto"]'],
        'Ciudad': ['[name="Ciudad"]'],
        'Teléfono': ['[name="Telefono"]'],
        'Correo': ['[name="Correo"]'],
        'Vigencia': ['[name="Vigencia"]'],
        'Notas': ['[name="Notas"]'],
        'Condiciones de pago': ['[name="CP"]', '[name="Condiciones_pago"]'],
        'Condiciones generales': ['[name="CG"]', '[name="Condiciones_generales"]']
    };

    var mapaDetalle = {
        'Ítem': '.item-input',
        'Catálogo': '.catalogo-select',
        'Descripción': '.descripcion-input',
        'Cantidad': '.cantidad-input',
        'Unidad': '.unidad-input',
        'Valor unitario': '.valor-unitario-input',
        'Valor total': '.valor-total-input'
    };

    function tituloCambio(cambio) {
        var anterior = cambio.anterior !== '' ? cambio.anterior : '(vacío)';
        var nuevo = cambio.nuevo !== '' ? cambio.nuevo : '(vacío)';
        return 'Modificado durante la revisión. Antes: ' + anterior + ' | Ahora: ' + nuevo;
    }

    function agregarBadge(contenedor, cambio) {
        if (!contenedor || contenedor.querySelector('.badge-cambio-campo')) {
            return;
        }

        var badge = document.createElement('span');
        badge.className = 'badge badge-warning ml-2 badge-cambio-campo';
        badge.textContent = 'Modificado';
        badge.title = tituloCambio(cambio);

        var etiqueta = contenedor.querySelector('.col-form-label') || contenedor.querySelector('label');
        if (etiqueta) {
            etiqueta.appendChild(badge);
        } else {
            contenedor.insertBefore(badge, contenedor.firstChild);
        }
    }

    function marcarCampo(elemento, cambio) {
        if (!elemento) {
            return;
        }

        if (elemento.type !== 'radio' && elemento.type !== 'checkbox') {
            elemento.classList.add('campo-modificado');
            elemento.setAttribute('title', tituloCambio(cambio));
        }

        var grupo = elemento.closest('.form-group');
        if (grupo) {
            grupo.classList.add('campo-modificado-grupo');
            agregarBadge(grupo, cambio);
        }
    }

    function marcarFila(fila, cambio) {
        var row = document.querySelector('#dynamicTable tbody tr:nth-child(' + fila + ')');
        if (!row) {
            return null;
        }

        row.classList.add('fila-modificada');

        var primeraCelda = row.cells[0];
        if (primeraCelda && !primeraCelda.querySelector('.badge-cambio-campo')) {
            var badge = document.createElement('span');
            badge.className = 'badge badge-warning ml-1 badge-cambio-campo';
            badge.textContent = 'Modificada';
            badge.title = tituloCambio(cambio);
            primeraCelda.appendChild(badge);
        }

        return row;
    }

    cambios.forEach(function (cambio) {
        var campo = String(cambio.campo || '').trim();

        var coincidenciaFila = campo.match(/^Fila\s+(\d+)\s*-\s*(.+)$/i);
        if (coincidenciaFila) {
            var fila = parseInt(coincidenciaFila[1], 10);
            var etiqueta = coincidenciaFila[2].trim();
            var row = marcarFila(fila, cambio);
            var selector = mapaDetalle[etiqueta];

            if (row && selector) {
                marcarCampo(row.querySelector(selector), cambio);
            }
            return;
        }

        var coincidenciaFilaCompleta = campo.match(/^Fila\s+(\d+)\s+\((agregada|eliminada)\)$/i);
        if (coincidenciaFilaCompleta) {
            marcarFila(parseInt(coincidenciaFilaCompleta[1], 10), cambio);
            return;
        }

        (mapaCampos[campo] || []).forEach(function (selector) {
            document.querySelectorAll(selector).forEach(function (elemento) {
                marcarCampo(elemento, cambio);
            });
        });
    });
})();
</script>
<script>
(function () {
    const contenedor = document.getElementById('oc-comentarios-historial');
    if (!contenedor) return;
    const url = @json(route('OC.comentariosOC', ['id' => $id]));
    let timer = null;
    async function actualizarComentarios() {
        if (document.hidden) return;
        const activo = document.activeElement;
        if (activo && (activo.tagName === 'TEXTAREA' || activo.tagName === 'INPUT')) return;
        try {
            const respuesta = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!respuesta.ok) return;
            const datos = await respuesta.json();
            if (datos.html && datos.html !== contenedor.innerHTML) {
                contenedor.innerHTML = datos.html;
            }
        } catch (e) {}
    }
    timer = setInterval(actualizarComentarios, 30000);
    window.addEventListener('beforeunload', function () { clearInterval(timer); });
})();
</script>
@endsection
