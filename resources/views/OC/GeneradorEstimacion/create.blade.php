@extends('adminlte::page')

@section('title', 'Generador de estimación')

@section('css')
<style>
    #tablaDetalles {
        min-width: 1450px;
    }

    #tablaDetalles .cell-dias {
        min-width: 220px;
    }

    .dias-columnas {
        display: flex;
        gap: 4px;
        max-width: 520px;
        overflow-x: auto;
        padding-bottom: 4px;
    }

    .dia-columna {
        display: flex;
        flex: 0 0 auto;
        flex-direction: column;
        gap: 2px;
        width: 64px;
    }

    .dia-fecha {
        color: #6c757d;
        font-size: 11px;
        white-space: nowrap;
    }

    .dia-input {
        min-width: 60px;
    }

    .dias-unidad {
        font-weight: 600;
    }

    #tablaDetalles .cell-dias {
        vertical-align: top;
    }

    .celda-vacia {
        display: block;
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

    .fila-division td {
        background-color: #f8f9fa;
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

                    @php
                        $detallesOld = old('detalles');

                        if (!is_array($detallesOld) || count($detallesOld) === 0) {
                            $detallesOld = [[]];
                            $detalleSiguiente = 1;
                        } else {
                            $detalleSiguiente = max(array_map('intval', array_keys($detallesOld))) + 1;
                        }
                    @endphp

                    <div class="table-responsive">
                        <table id="tablaDetalles" class="table table-bordered table-sm table-striped">
                            <thead class="thead-light">
                                <tr>
                                    <th>Partida</th>
                                    <th>Descripción de la partida</th>
                                    <th>Periodo de tiempo<br><small>Inicio / Fin</small></th>
                                    <th>Unidad</th>
                                    <th>Técnico</th>
                                    <th>Días</th>
                                    <th>No. de jornadas</th>
                                    <th>Metros lineales</th>
                                    <th>Eliminar</th>
                                </tr>
                            </thead>

                            @foreach ($detallesOld as $index => $detalle)
                                @include('OC.GeneradorEstimacion.partials.detalle_row', [
                                    'index' => $index,
                                    'detalle' => is_array($detalle) ? $detalle : [],
                                ])
                            @endforeach
                        </table>
                    </div>

                    <template id="detalleTemplate">
                        @include('OC.GeneradorEstimacion.partials.detalle_row', [
                            'index' => '__INDEX__',
                            'detalle' => [],
                        ])
                    </template>

                    <hr>

                    @php
                        $firmasSeleccionadas = (int) old('numFirmas', 1);
                        $firmasSeleccionadas = min(max($firmasSeleccionadas, 1), 5);
                    @endphp

                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="numFirmas">Número de firmas</label>
                                <select id="numFirmas" name="numFirmas" class="form-control">
                                    @for ($i = 1; $i <= 5; $i++)
                                        <option value="{{ $i }}" {{ $firmasSeleccionadas === $i ? 'selected' : '' }}>
                                            {{ $i }} {{ $i === 1 ? 'firma' : 'firmas' }}
                                        </option>
                                    @endfor
                                </select>
                            </div>
                        </div>
                    </div>

                    <div id="firmasContainer">
                        @for ($i = 1; $i <= 5; $i++)
                            <div class="firma-block"
                                data-firma="{{ $i }}"
                                style="{{ $i <= $firmasSeleccionadas ? '' : 'display: none;' }}">
                                <div class="card card-outline card-secondary mt-3">
                                    <div class="card-header py-2">
                                        <strong>Firma {{ $i }}</strong>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label>Etiqueta</label>
                                                    <input type="text"
                                                        class="form-control"
                                                        name="firmas[{{ $i }}][Etiqueta]"
                                                        value="{{ old("firmas.$i.Etiqueta", $i === 1 ? 'Realizó' : 'Vo.Bo.') }}"
                                                        placeholder="Ejemplo: Realizó">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label>Nombre</label>
                                                    <input type="text"
                                                        class="form-control"
                                                        name="firmas[{{ $i }}][Nombre]"
                                                        value="{{ old("firmas.$i.Nombre") }}"
                                                        placeholder="Nombre del firmante">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label>Cargo</label>
                                                    <input type="text"
                                                        class="form-control"
                                                        name="firmas[{{ $i }}][Cargo]"
                                                        value="{{ old("firmas.$i.Cargo") }}"
                                                        placeholder="Cargo del firmante">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endfor
                    </div>
                </div>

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
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tabla = document.getElementById('tablaDetalles');
        const template = document.getElementById('detalleTemplate');
        const btnAgregar = document.getElementById('btnAgregarDetalle');
        let detalleIndex = {{ $detalleSiguiente }};

        function leerValoresDias(contenedor) {
            const valores = {};

            if (!contenedor) {
                return valores;
            }

            contenedor.querySelectorAll('.dia-input').forEach(function (input) {
                valores[input.dataset.fecha] = input.value;
            });

            return valores;
        }

        function escribirValoresDias(contenedor, valores) {
            if (!contenedor) {
                return;
            }

            contenedor.querySelectorAll('.dia-input').forEach(function (input) {
                if (Object.prototype.hasOwnProperty.call(valores, input.dataset.fecha)) {
                    input.value = valores[input.dataset.fecha] ?? '';
                }
            });
        }

        function limpiarValoresDias(contenedor) {
            if (!contenedor) {
                return;
            }

            contenedor.querySelectorAll('.dia-input').forEach(function (input) {
                input.value = '';
            });
        }

        function actualizarNombresDias(grupo, esAmbas) {
            const index = grupo.dataset.index;

            if (!index) {
                return;
            }

            grupo.querySelectorAll('.dias-columnas-jornada .dia-input').forEach(function (input) {
                const fecha = input.dataset.fecha;
                input.name = 'detalles[' + index + '][' + (esAmbas ? 'DiasJornada' : 'Dias') + '][' + fecha + ']';
                input.disabled = false;
            });

            grupo.querySelectorAll('.dias-columnas-metros .dia-input').forEach(function (input) {
                const fecha = input.dataset.fecha;
                input.name = 'detalles[' + index + '][DiasMetros][' + fecha + ']';
                input.disabled = !esAmbas;
            });
        }

        function aplicarUnidad(grupo) {
            if (!grupo) {
                return;
            }

            const unidad = grupo.querySelector('.unidad-select');
            const jornadas = grupo.querySelector('.jornadas-input');
            const metros = grupo.querySelector('.metros-input');
            const cellMetros = grupo.querySelector('.cell-metros');
            const splitRow = grupo.querySelector('.fila-division');
            const cellMetrosDivision = grupo.querySelector('.cell-metros-division');
            const celdasCompartidas = grupo.querySelectorAll('.celda-compartida');
            const etiquetasUnidad = grupo.querySelectorAll('.dias-unidad');
            const placeholderMetros = grupo.querySelector('.cell-metros .celda-vacia');
            const contenedorDiasJornada = grupo.querySelector('.dias-columnas-jornada');
            const contenedorDiasMetros = grupo.querySelector('.dias-columnas-metros');

            if (!unidad || !jornadas || !metros || !cellMetros || !splitRow || !cellMetrosDivision) {
                return;
            }

            const unidadAnterior = grupo.dataset.unidad || '';
            const unidadActual = unidad.value;
            const esAmbas = unidadActual === 'Ambas';

            if (esAmbas) {
                cellMetrosDivision.appendChild(metros);

                if (placeholderMetros) {
                    placeholderMetros.style.display = '';
                }
            } else {
                cellMetros.appendChild(metros);

                if (placeholderMetros) {
                    placeholderMetros.style.display = 'none';
                }
            }

            celdasCompartidas.forEach(function (celda) {
                celda.rowSpan = esAmbas ? 2 : 1;
            });

            splitRow.style.display = esAmbas ? '' : 'none';

            etiquetasUnidad.forEach(function (etiqueta) {
                etiqueta.style.display = esAmbas ? '' : 'none';
            });

            if (unidadAnterior !== 'Ambas' && esAmbas && unidadAnterior === 'Metros lineales') {
                escribirValoresDias(contenedorDiasMetros, leerValoresDias(contenedorDiasJornada));
                limpiarValoresDias(contenedorDiasJornada);
            } else if (unidadAnterior === 'Ambas' && !esAmbas && unidadActual === 'Metros lineales') {
                escribirValoresDias(contenedorDiasJornada, leerValoresDias(contenedorDiasMetros));
            }

            jornadas.readOnly = unidadActual === 'Metros lineales';
            metros.readOnly = unidadActual === 'Jornada';

            if (jornadas.readOnly) {
                jornadas.value = '';
            }

            if (metros.readOnly) {
                metros.value = '';
            }

            actualizarNombresDias(grupo, esAmbas);
            grupo.dataset.unidad = unidadActual;
        }

        function parseFecha(fecha) {
            const [anio, mes, dia] = fecha.split('-').map(Number);
            return new Date(Date.UTC(anio, mes - 1, dia));
        }

        function formatearFecha(fecha) {
            const anio = fecha.getUTCFullYear();
            const mes = String(fecha.getUTCMonth() + 1).padStart(2, '0');
            const dia = String(fecha.getUTCDate()).padStart(2, '0');
            return anio + '-' + mes + '-' + dia;
        }

        function formatearFechaCorta(fecha) {
            const partes = fecha.split('-');
            return partes[2] + '/' + partes[1];
        }

        function renderContenedorDias(contenedor, resumen, fechas, index, nombreDias, valores, disabled) {
            if (!contenedor || !resumen) {
                return;
            }

            contenedor.innerHTML = '';
            resumen.textContent = fechas.length > 0
                ? fechas.length + (fechas.length === 1 ? ' día' : ' días')
                : '';

            if (fechas.length === 0) {
                const vacio = document.createElement('span');
                vacio.className = 'text-muted small dias-vacio';
                vacio.textContent = 'Selecciona el periodo';
                contenedor.appendChild(vacio);
                return;
            }

            fechas.forEach(function (fecha) {
                const columna = document.createElement('div');
                columna.className = 'dia-columna';

                const etiqueta = document.createElement('span');
                etiqueta.className = 'dia-fecha';
                etiqueta.textContent = formatearFechaCorta(fecha);

                const input = document.createElement('input');
                input.type = 'text';
                input.className = 'form-control form-control-sm dia-input';
                input.name = 'detalles[' + index + '][' + nombreDias + '][' + fecha + ']';
                input.value = valores[fecha] ?? '';
                input.dataset.fecha = fecha;
                input.placeholder = '—';
                input.disabled = disabled;

                columna.appendChild(etiqueta);
                columna.appendChild(input);
                contenedor.appendChild(columna);
            });
        }

        function renderDias(grupo) {
            if (!grupo) {
                return;
            }

            const inicio = grupo.querySelector('.periodo-inicio');
            const fin = grupo.querySelector('.periodo-fin');
            const unidad = grupo.querySelector('.unidad-select');
            const contenedorJornada = grupo.querySelector('.dias-columnas-jornada');
            const contenedorMetros = grupo.querySelector('.dias-columnas-metros');
            const resumenJornada = grupo.querySelector('.dias-resumen-jornada');
            const resumenMetros = grupo.querySelector('.dias-resumen-metros');
            const index = grupo.dataset.index;

            if (!inicio || !fin || !unidad
                || !contenedorJornada || !contenedorMetros
                || !resumenJornada || !resumenMetros || !index) {
                return;
            }

            const esAmbas = unidad.value === 'Ambas';
            const valoresJornada = leerValoresDias(contenedorJornada);
            const valoresMetros = leerValoresDias(contenedorMetros);
            const fechas = [];

            if (inicio.value && fin.value) {
                const fechaInicio = parseFecha(inicio.value);
                const fechaFin = parseFecha(fin.value);

                if (fechaInicio <= fechaFin) {
                    for (let cursor = new Date(fechaInicio); cursor <= fechaFin; cursor.setUTCDate(cursor.getUTCDate() + 1)) {
                        fechas.push(formatearFecha(cursor));
                    }
                }
            }

            renderContenedorDias(
                contenedorJornada,
                resumenJornada,
                fechas,
                index,
                esAmbas ? 'DiasJornada' : 'Dias',
                valoresJornada,
                false
            );

            renderContenedorDias(
                contenedorMetros,
                resumenMetros,
                fechas,
                index,
                'DiasMetros',
                valoresMetros,
                !esAmbas
            );
        }

        function limpiarGrupo(grupo) {
            grupo.querySelectorAll('input, textarea, select').forEach(function (campo) {
                if (campo.tagName === 'SELECT') {
                    campo.selectedIndex = 0;
                } else {
                    campo.value = '';
                }
            });

            aplicarUnidad(grupo);
            renderDias(grupo);
        }

        btnAgregar.addEventListener('click', function () {
            const html = template.innerHTML.replaceAll('__INDEX__', detalleIndex);
            detalleIndex += 1;

            tabla.insertAdjacentHTML('beforeend', html);
            const grupos = tabla.querySelectorAll('.partida-group');
            const grupoNuevo = grupos[grupos.length - 1];
            aplicarUnidad(grupoNuevo);
            renderDias(grupoNuevo);
        });

        tabla.addEventListener('click', function (event) {
            const boton = event.target.closest('.btnEliminarDetalle');

            if (!boton) {
                return;
            }

            const grupo = boton.closest('.partida-group');
            const grupos = tabla.querySelectorAll('.partida-group');

            if (grupos.length === 1) {
                limpiarGrupo(grupos[0]);
                return;
            }

            grupo.remove();
        });

        tabla.addEventListener('change', function (event) {
            const grupo = event.target.closest('.partida-group');

            if (!grupo) {
                return;
            }

            if (event.target.classList.contains('unidad-select')) {
                aplicarUnidad(grupo);
            }

            if (event.target.classList.contains('periodo-inicio')
                || event.target.classList.contains('periodo-fin')) {
                renderDias(grupo);
            }
        });

        tabla.querySelectorAll('.partida-group').forEach(function (grupo) {
            aplicarUnidad(grupo);
            renderDias(grupo);
        });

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
