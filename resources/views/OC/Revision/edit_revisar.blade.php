
@extends('adminlte::page')

@section('title', 'Cotización')

@section('css')
<!--datatable -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css">

<style>
        table {
            width: 100%; /* Opcional: Para que ocupe todo el ancho disponible */
            border-collapse: collapse; /* Elimina los espacios entre bordes */
        }

        table th, table td {
            text-align: center; /* Centra el texto horizontalmente */
            vertical-align: middle; /* Centra el texto verticalmente */
            padding: 8px; /* Espaciado interno para mayor claridad */
        }

        table input {
            text-align: center; /* Centra el texto dentro de los inputs */
            box-sizing: border-box; /* Garantiza que los inputs respeten los bordes */
        }
        #addRowBtn {
            display: block;
            margin: 20px auto;
            padding: 10px 20px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
        #addRowBtn:hover {
            background-color: #0056b3;
        }
    #my-notification .dropdown-menu {
    max-height: 200px; /* Ajusta la altura según sea necesario */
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
    #marcasToolbar .btn.active {
        background-color: #dc3545;
        border-color: #dc3545;
        color: #fff;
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

    </style>
@endsection

@section('content')
<br>
<br>
<br>
<br>
<h3 align="center">Revisión de la Cotización</h3>
@if (!empty($OC->Revision_Autor) || stripos((string) $OC->Estatus, 'Revisado') === 0)
    <div class="text-center text-muted">
        <i class="fas fa-user-check"></i>
        Última revisión por: {{ $OC->Revision_Autor ?: 'No registrado' }}
        @if (!empty($OC->Revision_At))
            · {{ \Carbon\Carbon::parse($OC->Revision_At)->format('d/m/Y H:i') }}
        @endif
    </div>
@endif
@php
    $errors = $errors ?? new \Illuminate\Support\ViewErrorBag();
@endphp
<br>

<form id="OC" action="{{ route('OC.updateOC_Revision', ['id' => $id]) }}" method="post" enctype="multipart/form-data">
@csrf
<input type="hidden" id="Revision_Marcas" name="Revision_Marcas" value="{{ old('Revision_Marcas', $OC->Revision_Marcas) }}">

<div class="card card-outline card-primary mb-3">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="fas fa-edit"></i> Editar datos de la Cotización
        </h3>
    </div>
    <div class="card-body">
        @include('OC.partials.edit_form', [
            'id' => $id,
            'OC' => $OC,
            'detallesOC' => $detallesOC,
            'catalogo' => $catalogo,
            'detallesOCM' => $detallesOCM,
            'Nombre_Cliente' => $Nombre_Cliente,
            'totales' => $totales,
            'Condiciones_Pago' => $Condiciones_Pago,
            'Condiciones_Generales' => $Condiciones_Generales,
            'Firmas' => $Firmas,
            'numFirmas' => $numFirmas,
            'sinFormulario' => true,
        ])
    </div>
</div>

<div id="oc-comentarios-historial" data-id="{{ $id }}">
@include('OC.Revision.partials.comentarios', [
    'comentariosRevision' => $comentariosRevision ?? collect(),
    'comentariosVentas' => $comentariosVentas ?? collect(),
])
</div>
<br>

    <div class="card">
        <div class="card-body row">
                <section class="content">
                    <div class="row">
                        <div class="col-lg-8">
                            <!-- VISTA PREVIA DE LA OC AICO (PDF GENERADO) -->
                            <div class="card card-outline card-primary h-100">
                                <div class="card-header">
                                    <h3 class="card-title mb-0"><i class="far fa-file-pdf"></i> Vista previa OC AICO</h3>
                                    <div class="card-tools">
                                        <a href="{{ route('OC.PDF', ['id' => $id]) }}" target="_blank" class="btn btn-sm btn-primary">
                                            <i class="fas fa-external-link-alt"></i> Abrir en nueva pestaña
                                        </a>
                                        <button type="button" class="btn btn-sm btn-secondary" id="togglePreviewOC">
                                            <i class="fas fa-compress"></i> Mostrar/Ocultar
                                        </button>
                                    </div>
                                </div>
                                <div id="previewOCAico" class="collapse show">
                                    <div class="card-body p-0">
                                        <div id="marcasToolbar" class="d-flex flex-wrap align-items-center p-2 border-bottom" style="gap: 6px;">
                                            <button type="button" class="btn btn-sm btn-outline-danger active" data-marca-tool="free" title="Mano alzada">
                                                <i class="fas fa-pencil-alt"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-marca-tool="ellipse" title="Círculo">
                                                <i class="far fa-circle"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-marca-tool="rect" title="Rectángulo">
                                                <i class="far fa-square"></i>
                                            </button>
                                            <input type="color" id="marcaColor" value="#e00000" title="Color de la marca"
                                                style="width: 38px; height: 31px; padding: 2px; border: 1px solid #ced4da; border-radius: 4px;">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="marcaDeshacer" title="Deshacer">
                                                <i class="fas fa-undo"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="marcaLimpiar" title="Limpiar todas las marcas">
                                                <i class="fas fa-trash"></i>
                                            </button>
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
                                            <span id="marcaEstado" class="text-muted small ml-2"></span>
                                        </div>
                                        <div id="pdfMarcasContenedor">
                                            <div id="pdfMarcasMensaje">Cargando vista previa...</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-4">
                            <!-- TEXTO LARGO DE LA REVISIÓN -->
                            <div class="card card-outline card-primary h-100">
                                <div class="card-header">
                                    <h3 class="card-title mb-0"><i class="fas fa-pen"></i> Nueva observación de revisión</h3>
                                </div>
                                <div class="card-body p-2">
                                    <label for="Revision_OC" class="mb-1">Escribe una nueva observación</label>
                                    <textarea form="OC"
                                            name="Revision_OC"
                                            id="Revision_OC"
                                            class="form-control @error('Revision_OC') is-invalid @enderror"
                                            placeholder="Escribe aquí una nueva observación de la revisión..."
                                            style="height: 72vh; resize: vertical;">{{ old('Revision_OC') }}</textarea>
                                    @error('Revision_OC')
                                        <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                    @enderror
                                    <small class="text-muted d-block mt-1">
                                        Cada observación se guarda por separado en el historial.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>

                                    <div class="container">
                                        <div class="float-right">
                                            <button type="submit" class="btn btn-info bg-primary">Finalizar</button>
                                        </div>

                                        <div class="float-left">
                                            <!--<button type="button" class="btn btn-info bg-success" id="guardarContinuarOC">Guardar y continuar</button>-->
                                        </div>
                                    </div>

                                </div>
                        </div>
                    </div>
                </section>
</form>
@stop


@section('js')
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
<script>
    const catalogo = @json($catalogo);
</script>
<script src="{{ asset('js/OC_edit.js') }}"></script>
<!-- Visor de PDF con marcas (anotaciones) -->
<script src="{{ asset('js/pdfjs/pdf.min.js') }}"></script>
<script>
    window.OCRevisionMarcas = {
        pdfUrl: @json(route('OC.PDF', ['id' => $id])),
        workerSrc: @json(asset('js/pdfjs/pdf.worker.min.js')),
        standardFontDataUrl: @json(asset('js/pdfjs/standard_fonts/')),
        marcas: @json($marcas ?? []),
    };
</script>
<script src="{{ asset('js/OC_revision_marcas.js') }}"></script>
<script>
    // Mostrar u ocultar la vista previa de la OC AICO.
    $('#togglePreviewOC').on('click', function () {
        $('#previewOCAico').slideToggle();
    });
</script>
@endsection

