@extends('adminlte::page')

@section('title', 'Datos generales de los reportes')

@section('css')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css">

<style>
    #tablaDatosGenerales th,
    #tablaDatosGenerales td {
        text-align: center;
        vertical-align: middle;
    }

    #my-notification .dropdown-menu {
        max-height: 200px;
        overflow-y: auto;
    }

    #tablaDatosGenerales td.datos-generales-resumen {
        min-width: 260px;
        text-align: left;
        font-size: .88rem;
        line-height: 1.4;
    }

    .datos-generales-resumen b {
        color: #343a40;
    }

    .datos-generales-todos {
        max-height: 320px;
        overflow: auto;
        margin-top: .5rem;
        text-align: left;
    }

    .datos-generales-todos table {
        margin-bottom: 0;
    }

    #tablaDatosGenerales .datos-generales-todos th {
        width: 34%;
        text-align: left;
        background: #f4f6f9;
    }

    #tablaDatosGenerales .datos-generales-todos td {
        text-align: left;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }

    .datos-generales-todos pre {
        margin: 0;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }

    details > summary {
        cursor: pointer;
        list-style: none;
    }

    details > summary::-webkit-details-marker {
        display: none;
    }

    #actualizacion-masiva {
        scroll-margin-top: 90px;
    }

    .campo-masivo {
        padding: .65rem;
        border: 1px solid transparent;
        border-radius: .35rem;
        transition: opacity .15s ease, background-color .15s ease;
    }

    .campo-masivo.campo-no-disponible {
        opacity: .55;
        background-color: #f8f9fa;
        border-color: #e9ecef;
    }

    .campo-masivo.campo-no-disponible label,
    .campo-masivo.campo-no-disponible .campo-disponibilidad {
        color: #6c757d !important;
    }

    .campo-masivo .campo-valor[disabled] {
        background-color: #e9ecef;
    }

    .campo-masivo .campo-disponibilidad {
        display: block;
        min-height: 1.15rem;
        line-height: 1.2;
    }
</style>
@endsection

@section('content')
<br>
<br>
<br>

<div class="box">
    <div class="box-body">
        <h3 align="center">Reportes con datos generales</h3>

        <p class="text-center text-muted">
            @if($contratoSeleccionado !== '')
                Contrato: <strong>{{ $contratoSeleccionado }}</strong>
                @if($Proyecto !== '')
                    / Proyecto: <strong>{{ $Proyecto }}</strong>
                @endif
            @else
                Mostrando todos los reportes con datos generales registrados.
            @endif
            <br>
            Total: <strong>{{ $reportesConDatos->count() }}</strong> reporte(s).
        </p>

        <div class="mb-3">
            @if($contratoSeleccionado !== '')
                <a href="{{ route('indexINS2', ['contratoSeleccionado' => $contratoSeleccionado, 'Proyecto' => $Proyecto]) }}"
                    class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Volver a los reportes del contrato
                </a>
                {{-- <ahref="route('indexINS2.datosGenerales')" class="btn btn-info">
                    <i class="fas fa-list"></i> Ver todos los contratos
                </a>--}}
            @else
                <a href="{{ route('indexINS1') }}" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Volver a los contratos
                </a>
            @endif
        </div>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i> {{ session('success') }}
                <button type="button" class="close" data-dismiss="alert" data-bs-dismiss="alert" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-times-circle"></i> {{ session('error') }}
                <button type="button" class="close" data-dismiss="alert" data-bs-dismiss="alert" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($reportesConDatos->isEmpty())
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i>
                No se encontraron reportes con datos generales para el filtro seleccionado.
            </div>
        @else
            <form id="formActualizacionMasiva" method="POST"
                action="{{ route('indexINS2.datosGenerales.actualizar') }}">
                @csrf
                <input type="hidden" name="contratoSeleccionado" value="{{ $contratoSeleccionado }}">
                <input type="hidden" name="Proyecto" value="{{ $Proyecto }}">

                <div class="alert alert-info">
                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                        <div>
                            <i class="fas fa-info-circle"></i>
                            Selecciona los reportes con las casillas de la tabla.
                            El formulario de actualización masiva está al final de la tabla.
                            <strong id="resumenSeleccion">0 reportes seleccionados.</strong>
                        </div>
                        <a href="#actualizacion-masiva" class="btn btn-sm btn-primary mt-2 mt-md-0">
                            <i class="fas fa-arrow-down"></i> Ir al formulario
                        </a>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="tablaDatosGenerales" class="table table-bordered table-striped dt-responsive">
                        <thead>
                            <tr>
                                <th style="width: 36px;">
                                    <input type="checkbox" id="seleccionarTodosReportesTabla"
                                        title="Seleccionar todos los reportes filtrados"
                                        aria-label="Seleccionar todos los reportes filtrados">
                                </th>
                                <th>ID</th>
                                <th>Formato</th>
                                <th>Contrato</th>
                                <th>Proyecto</th>
                                <th>Cliente</th>
                                <th>Fecha</th>
                                <th>No. Reporte</th>
                                <th>Datos generales</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($reportesConDatos as $reporte)
                                @php
                                    $detalles = $reporte->detalles;
                                    $formato = $formatosPorReporte[$reporte->idReportes] ?? '';
                                    $proyecto = $detalles['Proyecto'] ?? '';
                                    if ($proyecto === '') {
                                        $proyecto = $detalles['Identificacion'] ?? '';
                                    }
                                    $noIsometrico = $detalles['Isometrico_Plano'] ?? '';
                                    if ($noIsometrico === '') {
                                        $noIsometrico = $detalles['No_Isometrico'] ?? '';
                                    }
                                    $nomPieza = $detalles['Nom_Pieza'] ?? '';
                                    if ($nomPieza === '') {
                                        $nomPieza = $detalles['Nombre_Pieza'] ?? '';
                                    }
                                    if ($nomPieza === '') {
                                        $nomPieza = $detalles['Pieza'] ?? '';
                                    }
                                    if ($nomPieza === '') {
                                        $nomPieza = $detalles['Nom_pz'] ?? '';
                                    }
                                    $lugar = $detalles['Lugar'] ?? '';
                                    if ($lugar === '') {
                                        $lugar = $detalles['Instalacion'] ?? '';
                                    }
                                    $criterio = $detalles['Criterio_Evaluacion'] ?? '';
                                    if ($criterio === '') {
                                        $criterio = $detalles['Criterio_aceptacion'] ?? '';
                                    }
                                    $contratoPdf = $detalles['Contrato_Reporte'] ?? '';
                                    $camposNoDisponibles = array_values(array_diff(array_keys($camposDatosGenerales), $reporte->campos_disponibles));
                                @endphp
                                <tr>
                                    <td>
                                        <input type="checkbox"
                                            class="reporte-checkbox"
                                            name="reportes[]"
                                            value="{{ $reporte->idReportes }}"
                                            data-campos="{{ implode(',', $reporte->campos_disponibles) }}"
                                            aria-label="Seleccionar reporte {{ $detalles['No_Reporte'] ?? $reporte->idReportes }} del contrato {{ $detalles['Contrato'] ?? 'N/A' }}">
                                    </td>
                                    <td>{{ $reporte->idReportes }}</td>
                                    <td>{{ $formato !== '' ? $formato : 'N/A' }}</td>
                                    <td>
                                        {{ $detalles['Contrato'] ?? 'N/A' }}
                                        @if($contratoPdf !== '')
                                            <div class="small text-muted">Contrato PDF: {{ $contratoPdf }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $proyecto !== '' ? $proyecto : 'N/A' }}</td>
                                    <td>{{ $detalles['Cliente'] ?? 'N/A' }}</td>
                                    <td>{{ $detalles['Fecha'] ?? 'N/A' }}</td>
                                    <td>{{ $detalles['No_Reporte'] ?? 'N/A' }}</td>
                                    <td class="datos-generales-resumen">
                                        @if($noIsometrico !== '')
                                            <div><b>No. Isométrico / Plano:</b> {{ $noIsometrico }}</div>
                                        @endif
                                        @if($detalles['No_Isometrico_Plano'] ?? '')
                                            <div><b>No. de isométrico y/o plano:</b> {{ $detalles['No_Isometrico_Plano'] }}</div>
                                        @endif
                                        @if($detalles['No_Junta'] ?? '')
                                            <div><b>No. Junta:</b> {{ $detalles['No_Junta'] }}</div>
                                        @endif
                                        @if($nomPieza !== '')
                                            <div><b>Pieza:</b> {{ $nomPieza }}</div>
                                        @endif
                                        @if($detalles['Material'] ?? '')
                                            <div><b>Material:</b> {{ $detalles['Material'] }}</div>
                                        @endif
                                        @if($detalles['Procedimiento'] ?? '')
                                            <div><b>Procedimiento:</b> {{ $detalles['Procedimiento'] }}</div>
                                        @endif
                                        @if($lugar !== '')
                                            <div><b>Lugar / Instalación:</b> {{ $lugar }}</div>
                                        @endif
                                        @if($criterio !== '')
                                            <div><b>Criterio de Evaluación:</b> {{ $criterio }}</div>
                                        @endif
                                        @if($detalles['Trazabilidad'] ?? '')
                                            <div><b>Trazabilidad:</b> {{ $detalles['Trazabilidad'] }}</div>
                                        @endif

                                        <div class="mt-2">
                                            <span class="badge badge-success bg-success">
                                                {{ count($reporte->campos_disponibles) }} campo(s) disponibles
                                            </span>
                                            @if(count($camposNoDisponibles) > 0)
                                                <span class="badge badge-secondary bg-secondary"
                                                    title="No aplican: {{ implode(', ', array_map(static fn ($campo) => $camposDatosGenerales[$campo]['label'], $camposNoDisponibles)) }}">
                                                    {{ count($camposNoDisponibles) }} no aplican
                                                </span>
                                            @endif
                                        </div>

                                        {{--<details class="mt-2">
                                            <summary class="btn btn-outline-info btn-sm">
                                                <i class="fas fa-eye"></i> Ver todos los campos
                                            </summary>
                                            <div class="datos-generales-todos">
                                                <table class="table table-sm table-bordered">
                                                    <tbody>
                                                        @foreach(collect($detalles)->sortKeys() as $campo => $valor)
                                                            <tr>
                                                                <th>{{ $campo }}</th>
                                                                <td>
                                                                    @if(is_array($valor))
                                                                        <pre>{{ json_encode($valor, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                                                    @else
                                                                        {{ $valor }}
                                                                    @endif
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </details>--}}
                                    </td>
                                    <td>
                                        <a href="{{ route('Editar.Reporte', ['id' => $reporte->idReportes]) }}"
                                            class="btn btn-warning btn-sm"
                                            title="Editar datos generales">
                                            <i class="fas fa-pencil-alt"></i>
                                        </a>
                                        <a href="{{ route('Obtener.RutaPDF', ['id' => $reporte->idReportes]) }}"
                                            class="btn btn-primary btn-sm"
                                            target="_blank"
                                            rel="noopener"
                                            title="Ver PDF">
                                            <i class="far fa-file-pdf"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="card card-outline card-primary mt-3" id="actualizacion-masiva">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-edit"></i> Actualización masiva de datos generales
                            <span id="resumenSeleccionFormulario" class="badge badge-info bg-info ml-2">0 reporte(s)</span>
                        </h3>
                    </div>
                    <div class="card-body">
                        <p class="text-muted">
                            Marca los campos que quieres sobrescribir. Los campos que no existan en un reporte
                            se omiten automáticamente y se muestran en gris cuando no aplican a ninguno de los
                            reportes seleccionados.
                        </p>

                        <div class="row">
                            @foreach($camposDatosGenerales as $campo => $config)
                                @php $tipo = $config['type'] ?? 'text'; @endphp
                                <div class="col-md-4 campo-masivo campo-no-disponible" data-campo="{{ $campo }}">
                                    <div class="mb-3">
                                        <div class="form-check">
                                            <input type="checkbox"
                                                class="form-check-input campo-actualizar"
                                                id="actualizar_{{ $campo }}"
                                                name="actualizar[{{ $campo }}]"
                                                value="1"
                                                disabled>
                                            <label class="form-check-label" for="actualizar_{{ $campo }}">
                                                Actualizar {{ $config['label'] }}
                                            </label>
                                        </div>

                                        @if($tipo === 'textarea')
                                            <textarea class="form-control campo-valor"
                                                name="valores[{{ $campo }}]"
                                                rows="2"
                                                placeholder="{{ $config['label'] }}"
                                                disabled></textarea>
                                        @else
                                            <input type="{{ $tipo }}"
                                                class="form-control campo-valor"
                                                name="valores[{{ $campo }}]"
                                                placeholder="{{ $config['label'] }}"
                                                disabled>
                                        @endif

                                        @if(!empty($config['help']))
                                            <small class="form-text text-muted">{{ $config['help'] }}</small>
                                        @endif

                                        <small class="form-text campo-disponibilidad text-muted">
                                            Selecciona al menos un reporte.
                                        </small>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="d-flex flex-wrap align-items-center" style="gap: 1rem;">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="seleccionarTodosReportes">
                                <label class="form-check-label" for="seleccionarTodosReportes">
                                    Seleccionar todos los reportes filtrados
                                </label>
                            </div>
                            <button type="submit" class="btn btn-success" id="btnActualizarMasivo" disabled>
                                <i class="fas fa-save"></i> Actualizar datos generales
                            </button>
                        </div>

                        <div class="alert alert-warning mt-3 mb-0">
                            <i class="fas fa-exclamation-triangle"></i>
                            Los campos marcados se sobrescribirán con el mismo valor en todos los reportes
                            seleccionados. Si dejas un campo vacío, también se guardará vacío. Los campos que
                            no existan en un reporte se omiten automáticamente. Cambiar <strong>Contrato</strong>
                            o <strong>No. Reporte</strong> no renombra archivos ya guardados; evita repetir el
                            mismo <strong>No. Reporte</strong> en varios reportes.
                        </div>
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>
@stop

@section('js')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>
<link href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/v/bs5/jqc-1.12.4/dt-2.1.4/datatables.min.css" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/v/bs5/jqc-1.12.4/dt-2.1.4/datatables.min.js"></script>

<script src="{{ asset('js/session-handler.js') }}"></script>
<script>
    const updateNotificationUrl = "{{ url('notificaciones/update') }}";
    const viewAllNotificationsUrl = "{{ url('notificacion/index') }}";
</script>
<script src="{{ asset('js/notificaciones.js') }}"></script>

<script>
    let tablaDatosGenerales = null;

    function checkboxesReportesVisibles() {
        if (tablaDatosGenerales) {
            const nodos = tablaDatosGenerales.rows({ search: 'applied' }).nodes().toArray();
            return $(nodos).find('.reporte-checkbox');
        }

        return $('.reporte-checkbox');
    }

    function actualizarResumenSeleccion() {
        const total = $('.reporte-checkbox:checked').length;
        const texto = total === 1 ? '1 reporte seleccionado.' : total + ' reportes seleccionados.';

        $('#resumenSeleccion').text(texto);
        $('#resumenSeleccionFormulario').text(total + ' reporte(s)');
    }

    function sincronizarSeleccionTodos() {
        const visibles = checkboxesReportesVisibles();
        const totalVisibles = visibles.length;
        const totalSeleccionados = visibles.filter(':checked').length;
        const todosSeleccionados = totalVisibles > 0 && totalSeleccionados === totalVisibles;

        $('#seleccionarTodosReportes, #seleccionarTodosReportesTabla').prop('checked', todosSeleccionados);
    }

    function actualizarBotonActualizar() {
        const hayReportes = $('.reporte-checkbox:checked').length > 0;
        const hayCampos = $('.campo-actualizar:checked').length > 0;

        $('#btnActualizarMasivo').prop('disabled', !(hayReportes && hayCampos));
    }

    function actualizarDisponibilidadCampos() {
        const seleccionados = $('.reporte-checkbox:checked');
        const total = seleccionados.length;

        sincronizarSeleccionTodos();
        actualizarResumenSeleccion();

        if (total === 0) {
            $('.campo-masivo').addClass('campo-no-disponible');
            $('.campo-masivo .campo-actualizar').prop('disabled', true).prop('checked', false);
            $('.campo-masivo .campo-valor').prop('disabled', true).val('');
            $('.campo-masivo .campo-disponibilidad').text('Selecciona al menos un reporte.');
            actualizarBotonActualizar();
            return;
        }

        const disponibilidad = {};

        seleccionados.each(function () {
            const campos = ($(this).attr('data-campos') || '').split(',').filter(Boolean);

            campos.forEach(function (campo) {
                disponibilidad[campo] = (disponibilidad[campo] || 0) + 1;
            });
        });

        $('.campo-masivo').each(function () {
            const $campo = $(this);
            const nombre = $campo.data('campo');
            const disponibles = disponibilidad[nombre] || 0;
            const aplica = disponibles > 0;
            const $check = $campo.find('.campo-actualizar');
            const $valor = $campo.find('.campo-valor');

            $campo.toggleClass('campo-no-disponible', !aplica);
            $check.prop('disabled', !aplica);

            if (!aplica) {
                $check.prop('checked', false);
                $valor.prop('disabled', true).val('');
                $campo.find('.campo-disponibilidad').text('No aplica para los reportes seleccionados.');
            } else {
                $valor.prop('disabled', !$check.is(':checked'));
                $campo.find('.campo-disponibilidad').text(
                    'Disponible en ' + disponibles + ' de ' + total + ' reporte(s) seleccionado(s).'
                );
            }
        });

        actualizarBotonActualizar();
    }

    $(document).on('change', '.reporte-checkbox', function () {
        actualizarDisponibilidadCampos();
    });

    $(document).on('change', '.campo-actualizar', function () {
        const $campo = $(this).closest('.campo-masivo');
        $campo.find('.campo-valor').prop('disabled', !this.checked);
        actualizarBotonActualizar();
    });

    $('#seleccionarTodosReportes, #seleccionarTodosReportesTabla').on('change', function () {
        const marcar = $(this).is(':checked');

        checkboxesReportesVisibles().prop('checked', marcar);
        $('#seleccionarTodosReportes, #seleccionarTodosReportesTabla').not(this).prop('checked', marcar);
        actualizarDisponibilidadCampos();
    });

    $(document).on('keydown', '#tablaDatosGenerales_filter input', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });

    $('#formActualizacionMasiva').on('submit', function (event) {
        const reportes = $('.reporte-checkbox:checked').length;
        const campos = $('.campo-actualizar:checked').length;
        const mensaje = '¿Actualizar ' + campos + ' campo(s) en ' + reportes +
            ' reporte(s)? Esta acción sobrescribirá los valores actuales.';

        if (reportes === 0 || campos === 0 || !window.confirm(mensaje)) {
            event.preventDefault();
        }
    });

    if (document.getElementById('tablaDatosGenerales')) {
        tablaDatosGenerales = new DataTable('#tablaDatosGenerales', {
            columnDefs: [
                { targets: [0, 9], orderable: false, searchable: false }
            ],
            language: {
                emptyTable: 'No hay datos disponibles en la tabla',
                info: 'Mostrando _START_ a _END_ de _TOTAL_ entradas',
                infoEmpty: 'Mostrando 0 a 0 de 0 entradas',
                infoFiltered: '(filtrado de _MAX_ entradas totales)',
                lengthMenu: 'Mostrar _MENU_ entradas',
                loadingRecords: 'Cargando...',
                processing: 'Procesando...',
                search: 'Buscar:',
                zeroRecords: 'No se encontraron registros coincidentes',
                paginate: {
                    first: 'Primero',
                    last: 'Último',
                    next: 'Siguiente',
                    previous: 'Anterior'
                },
                aria: {
                    sortAscending: ': activar para ordenar la columna ascendente',
                    sortDescending: ': activar para ordenar la columna descendente'
                }
            }
        });

        tablaDatosGenerales.on('draw', function () {
            actualizarDisponibilidadCampos();
        });
    }

    actualizarDisponibilidadCampos();
</script>
@stop
