@extends('adminlte::page')

@section('title', 'Generador de estimación')

@section('css')
<style>
    #tablaDetalles {
        min-width: 1500px;
    }

    #tablaDetalles th,
    #tablaDetalles td {
        text-align: center;
        vertical-align: middle;
    }

    #tablaDetalles input,
    #tablaDetalles textarea,
    #tablaDetalles select {
        text-align: center;
    }

    #tablaDetalles textarea {
        resize: vertical;
    }

    .firma-block .card {
        border-top: 3px solid #007bff;
    }

    .firma-block label {
        font-weight: 600;
    }

    .firma-block input {
        text-align: center;
    }
</style>
@endsection

@section('content')
<br>
<br>
<br>

<section class="content-header">
    <div class="container-fluid">
        <h1>Generador de estimación</h1>
        <small class="text-muted">
            Cotización #{{ $OC->idOC }} · Contrato {{ $OC->Contrato ?: 'N/A' }}
        </small>
    </div>
</section>

<section class="content">
    <div class="container-fluid">
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Datos de la estimación</h3>
            </div>

            <form id="formEstimacion" action="{{ route('OC.Generadorstore') }}" method="POST">
                @csrf
                <input type="hidden" name="idOC" value="{{ $OC->idOC }}">

                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <strong>Revisa la información:</strong>
                            <ul class="mb-0 mt-2">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="Contrato">Contrato</label>
                                <input type="text"
                                    id="Contrato"
                                    class="form-control"
                                    value="{{ old('Contrato', $OC->Contrato) }}"
                                    readonly>
                            </div>
                        </div>

                        <div class="col-md-8">
                            <div class="form-group">
                                <label for="Obra">Obra</label>
                                <textarea id="Obra"
                                    name="Obra"
                                    class="form-control @error('Obra') is-invalid @enderror"
                                    rows="2"
                                    placeholder="Obra o proyecto">{{ old('Obra', $OC->Proyecto) }}</textarea>
                                @error('Obra')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="Generadorpor">Generado por</label>
                                <input type="text"
                                    id="Generadorpor"
                                    name="Generadorpor"
                                    class="form-control @error('Generadorpor') is-invalid @enderror"
                                    value="{{ old('Generadorpor') }}"
                                    placeholder="Nombre de quien genera">
                                @error('Generadorpor')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="Estimacion">Estimación</label>
                                <input type="text"
                                    id="Estimacion"
                                    name="Estimacion"
                                    class="form-control @error('Estimacion') is-invalid @enderror"
                                    value="{{ old('Estimacion') }}"
                                    placeholder="Número o referencia de la estimación">
                                @error('Estimacion')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">Partidas de la estimación</h5>
                        <button type="button" id="btnAgregarDetalle" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus" aria-hidden="true"></i> Agregar partida
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table id="tablaDetalles" class="table table-bordered table-sm table-striped">
                            <thead class="thead-light">
                                <tr>
                                    <th>Partida</th>
                                    <th>Descripción de la partida</th>
                                    <th>Periodo de tiempo<br><small>Inicio / Fin</small></th>
                                    <th>Unidad</th>
                                    <th>Técnico</th>
                                    <th>Rango de fechas por días<br><small>Inicio / Fin</small></th>
                                    <th>No. de jornadas</th>
                                    <th>Metros lineales</th>
                                    <th>Eliminar</th>
                                </tr>
                            </thead>
                            <tbody id="detallesBody">
                                @php
                                    $detallesOld = old('detalles');

                                    if (!is_array($detallesOld) || count($detallesOld) === 0) {
                                        $detallesOld = [[]];
                                        $detalleSiguiente = 1;
                                    } else {
                                        $detalleSiguiente = max(array_map('intval', array_keys($detallesOld))) + 1;
                                    }
                                @endphp

                                @foreach ($detallesOld as $index => $detalle)
                                    @include('OC.GeneradorEstimacion.partials.detalle_row', [
                                        'index' => $index,
                                        'detalle' => is_array($detalle) ? $detalle : [],
                                    ])
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <template id="detalleTemplate">
                        @include('OC.GeneradorEstimacion.partials.detalle_row', [
                            'index' => '__INDEX__',
                            'detalle' => [],
                        ])
                    </template>

                    <hr>

                                    <p>
                                    <p>
                                        <!-- Select para elegir el número de firmas -->
                                        <div class="d-flex justify-content-center align-items-center p-2 bg-primary text-white rounded">Número de Firmas:</div>
                                        <div class="col-sm-12">
                                            <div class="form-group">
                                                <select class="form-select text-center" id="numFirmas" name="numFirmas">
                                                    <option value="1">1 Firma</option>
                                                    <option value="2">2 Firmas</option>
                                                    <option value="3">3 Firmas</option>
                                                    <option value="4">4 Firmas</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- 1 UNA FIRMA-->
                                        <div id="firmas1" class="col-12">
                                            <table class="table table-bordered table-striped dt-responsive tablas">
                                                <thead>
                                                    <tr>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes1[Realizo]" placeholder="Ejemplo: Realizó" value=""></th>
                                                    </tr>

                                                    <tr>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                    </tr>

                                                    <tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes1[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="{{old('NOMBRE_ENCARGADO1')}}"></td>
                                                    </tr>

                                                    <tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes1[CARGO1]" placeholder="Ejemplo: CARGO" value="{{old('CARGO1')}}"></td>
                                                    </tr>

                                                    {{--<tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes1[EMPRESA_TECNICO]" placeholder="" value="Asesoría e Inspección en Construcción Costa Fuera, S.C." readonly></td>
                                                    </tr>--}}
                                                </thead>
                                            </table>
                                        </div>

                                        <!-- 2 DOS FIRMAS-->
                                        <div id="firmas2" class="col-12">
                                            <table class="table table-bordered table-striped dt-responsive tablas">
                                                <thead>
                                                    <tr>

                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[Realizo]" placeholder="Ejemplo: Realizó" value="Aprobó"></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[Vobo1]" placeholder="Ejemplo: Vo.Bo." value="Elaboró"></th>

                                                    </tr>

                                                    <tr>

                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>

                                                    </tr>

                                                    <tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="ING. . . ."></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[NOMBRE_ENCARGADO2]" placeholder="Ejemplo: NOMBRE DEL ENCARGADO" value="Ing. Stephani De La Torre Camacho"></td>
                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[CARGO1]" placeholder="Ejemplo: CARGO" value="Responsable de . . ."></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[CARGO2]" placeholder="Ejemplo: CARGO" value="Encargada de Ventas"></td>
                                                    </tr>

                                                    {{--<tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[EMPRESA_TECNICO]" placeholder="" value="Asesoría e Inspección en Construcción Costa Fuera, S.C." readonly></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[EMPRESA_ENCARGADO]" placeholder="Ejemplo: EMPRESA DEL ENCARGADO" value="{{old('EMPRESA_ENCARGADO')}}"></td>
                                                    </tr>--}}
                                                    
                                                </thead>                            
                                            </table>
                                        </div>

                                        <!-- 3 TRES FIRMAS-->
                                        <div id="firmas3" class="col-12">
                                            <table class="table table-bordered table-striped dt-responsive tablas">
                                                <thead>
                                                    <tr>

                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[Realizo]" placeholder="Ejemplo: Realizó" value=""></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[Vobo1]" placeholder="Ejemplo: Vo.Bo." value=""></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[Vobo2]" placeholder="Ejemplo: Vo.Bo." value=""></th>

                                                    </tr>

                                                    <tr>

                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>

                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="{{old('NOMBRE_ENCARGADO1')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[NOMBRE_ENCARGADO2]" placeholder="Ejemplo: NOMBRE DEL ENCARGADO" value="{{old('NOMBRE_ENCARGADO2')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[NOMBRE_ENCARGADO3]" placeholder="Ejemplo: NOMBRE DEL SEGUNDO ENCARGADO" value="{{old('NOMBRE_ENCARGADO3')}}"></td>

                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[CARGO1]" placeholder="Ejemplo: CARGO" value="{{old('CARGO1')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[CARGO2]" placeholder="Ejemplo: CARGO" value="{{old('CARGO2')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[CARGO3]" placeholder="Ejemplo: CARGO" value="{{old('CARGO3')}}"></td>

                                                    </tr>

                                                    {{--<tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[EMPRESA_TECNICO]" placeholder="" value="Asesoría e Inspección en Construcción Costa Fuera, S.C." readonly></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[EMPRESA_ENCARGADO]" placeholder="Ejemplo: EMPRESA DEL ENCARGADO" value="{{old('EMPRESA_ENCARGADO')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[EMPRESA_2DO_ENCARGADO]" placeholder="Ejemplo: EMPRESA DEL SEGUNDO ENCARGADO" value="{{old('EMPRESA_2DO_ENCARGADO')}}"></td>
                                                    </tr>--}}
                                                    
                                                </thead>                            
                                            </table>
                                        </div>

                                        <!-- 4 CUATRO FIRMAS-->
                                        <div id="firmas4" class="col-12" style="display: none;">
                                            <table class="table table-bordered table-striped dt-responsive tablas">
                                                <thead>
                                                    <tr>

                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Realizo]" placeholder="Ejemplo: Realizó" value=""></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Vobo1]" placeholder="Ejemplo: Vo.Bo." value=""></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Vobo2]" placeholder="Ejemplo: Vo.Bo." value=""></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Vobo3]" placeholder="Ejemplo: Vo.Bo." value=""></th>

                                                    </tr>

                                                    <tr>

                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>

                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="{{old('NOMBRE_ENCARGADO1')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO2]" placeholder="NOMBRE DEL ENCARGADO" value="{{old('NOMBRE_ENCARGADO2')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO3]" placeholder="NOMBRE DEL SEGUNDO ENCARGADO" value="{{old('NOMBRE_ENCARGADO3')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO4]" placeholder="NOMBRE DEL TERCER ENCARGADO" value="{{old('NOMBRE_ENCARGADO4')}}"></td>

                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO1]" placeholder="CARGO" value="{{old('CARGO1')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO2]" placeholder="CARGO" value="{{old('CARGO2')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO3]" placeholder="CARGO" value="{{old('CARGO3')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO4]" placeholder="CARGO" value="{{old('CARGO4')}}"></td>

                                                    </tr>

                                                    {{--<tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[EMPRESA_TECNICO]" placeholder="" value="Asesoría e Inspección en Construcción Costa Fuera, S.C." readonly></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[EMPRESA_ENCARGADO]" placeholder="EMPRESA DEL ENCARGADO" value="{{old('EMPRESA_ENCARGADO')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[EMPRESA_2DO_ENCARGADO]" placeholder="EMPRESA DEL SEGUNDO ENCARGADO" value="{{old('EMPRESA_2DO_ENCARGADO')}}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[EMPRESA_3RO_ENCARGADO]" placeholder="EMPRESA DEL TERCER ENCARGADO" value="{{old('EMPRESA_3RO_ENCARGADO')}}"></td>
                                                    </tr>--}}
                                                    
                                                </thead>                            
                                            </table>

                <div class="card-footer">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save" aria-hidden="true"></i> Guardar estimación
                    </button>
                    <a href="{{ route('OC.GeneradorindexOC') }}" class="btn btn-secondary">
                        Cancelar
                    </a>
                </div>
            </form>
        </div>
    </div>
</section>
@endsection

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
    var catalogo = @json($catalogo ?? []);
</script>
<script src="{{ asset('js/OC.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tbody = document.getElementById('detallesBody');
        const template = document.getElementById('detalleTemplate');
        const btnAgregar = document.getElementById('btnAgregarDetalle');
        let detalleIndex = {{ $detalleSiguiente }};

        function aplicarUnidad(fila) {
            if (!fila) {
                return;
            }

            const unidad = fila.querySelector('.unidad-select');
            const jornadas = fila.querySelector('.jornadas-input');
            const metros = fila.querySelector('.metros-input');

            if (!unidad || !jornadas || !metros) {
                return;
            }

            jornadas.readOnly = unidad.value === 'Metros lineales';
            metros.readOnly = unidad.value === 'Jornada';

            if (jornadas.readOnly) {
                jornadas.value = '';
            }

            if (metros.readOnly) {
                metros.value = '';
            }
        }

        function limpiarFila(fila) {
            fila.querySelectorAll('input, textarea, select').forEach(function (campo) {
                if (campo.tagName === 'SELECT') {
                    campo.selectedIndex = 0;
                } else {
                    campo.value = '';
                }
            });

            aplicarUnidad(fila);
        }

        btnAgregar.addEventListener('click', function () {
            const html = template.innerHTML.replaceAll('__INDEX__', detalleIndex);
            detalleIndex += 1;

            tbody.insertAdjacentHTML('beforeend', html);
            aplicarUnidad(tbody.lastElementChild);
        });

        tbody.addEventListener('click', function (event) {
            const boton = event.target.closest('.btnEliminarDetalle');

            if (!boton) {
                return;
            }

            const filas = tbody.querySelectorAll('.detalle-row');

            if (filas.length === 1) {
                limpiarFila(filas[0]);
                return;
            }

            boton.closest('tr').remove();
        });

        tbody.addEventListener('change', function (event) {
            if (event.target.classList.contains('unidad-select')) {
                aplicarUnidad(event.target.closest('tr'));
            }
        });

        tbody.querySelectorAll('.detalle-row').forEach(aplicarUnidad);

        const numFirmas = document.getElementById('numFirmas');
        const bloquesFirma = document.querySelectorAll('.firma-block');

        function actualizarFirmas() {
            const total = parseInt(numFirmas.value, 10) || 1;

            bloquesFirma.forEach(function (bloque) {
                bloque.style.display = parseInt(bloque.dataset.firma, 10) <= total ? '' : 'none';
            });
        }

        numFirmas.addEventListener('change', actualizarFirmas);
        actualizarFirmas();
    });
</script>
@endsection
