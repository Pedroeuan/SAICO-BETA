@php
    $unidadSeleccionada = $detalle['Unidad'] ?? '';
    $esAmbas = $unidadSeleccionada === 'Ambas';
    $bloquearJornadas = $unidadSeleccionada === 'Metros lineales';
    $bloquearMetros = $unidadSeleccionada === 'Jornada';

    $periodoInicio = $detalle['PeriodoInicio'] ?? '';
    $periodoFin = $detalle['PeriodoFin'] ?? '';

    $normalizarDias = function ($dias) {
        $mapa = [];

        if (is_array($dias)) {
            foreach ($dias as $clave => $valor) {
                if (is_array($valor) && isset($valor['Fecha'])) {
                    $mapa[$valor['Fecha']] = $valor['Valor'] ?? '';
                } elseif (is_string($clave)) {
                    $mapa[$clave] = $valor;
                }
            }
        }

        return $mapa;
    };

    $valoresDiasBase = $normalizarDias($detalle['Dias'] ?? []);
    $valoresDiasJornada = $esAmbas
        ? $normalizarDias($detalle['DiasJornada'] ?? [])
        : $valoresDiasBase;
    $valoresDiasMetros = $normalizarDias($detalle['DiasMetros'] ?? []);

    if ($esAmbas && empty($valoresDiasJornada) && !empty($valoresDiasBase)) {
        $valoresDiasJornada = $valoresDiasBase;
    }

    if ($esAmbas && empty($valoresDiasMetros) && !empty($valoresDiasBase)) {
        $valoresDiasMetros = $valoresDiasBase;
    }

    $fechasDias = [];

    if ($periodoInicio && $periodoFin) {
        try {
            $inicioDias = \Carbon\Carbon::parse($periodoInicio);
            $finDias = \Carbon\Carbon::parse($periodoFin);

            if ($finDias->gte($inicioDias)) {
                for ($fechaDia = $inicioDias->copy(); $fechaDia->lte($finDias); $fechaDia->addDay()) {
                    $fechasDias[] = $fechaDia->format('Y-m-d');
                }
            }
        } catch (\Throwable $e) {
            $fechasDias = [];
        }
    }

    $nombreDiasJornada = $esAmbas ? 'DiasJornada' : 'Dias';
    $nombreDiasMetros = 'DiasMetros';
    $rowspanCompartido = $esAmbas ? 2 : 1;
@endphp

<tbody class="partida-group" data-index="{{ $index }}" data-unidad="{{ $unidadSeleccionada }}">
    <tr class="detalle-row">
        <td class="celda-compartida" rowspan="{{ $rowspanCompartido }}">
            <input type="text"
                class="form-control form-control-sm"
                name="detalles[{{ $index }}][Partida]"
                value="{{ $detalle['Partida'] ?? '' }}"
                placeholder="Partida">
        </td>
        <td class="celda-compartida" rowspan="{{ $rowspanCompartido }}">
            <textarea class="form-control form-control-sm"
                name="detalles[{{ $index }}][Descripcion]"
                rows="2"
                placeholder="Descripción de la partida">{{ $detalle['Descripcion'] ?? '' }}</textarea>
        </td>
        <td class="celda-compartida" rowspan="{{ $rowspanCompartido }}">
            <input type="date"
                class="form-control form-control-sm mb-1 periodo-inicio"
                name="detalles[{{ $index }}][PeriodoInicio]"
                value="{{ $periodoInicio }}"
                title="Inicio del periodo">
            <input type="date"
                class="form-control form-control-sm periodo-fin"
                name="detalles[{{ $index }}][PeriodoFin]"
                value="{{ $periodoFin }}"
                title="Fin del periodo">
        </td>
        <td class="celda-compartida" rowspan="{{ $rowspanCompartido }}">
            <select class="form-control form-control-sm unidad-select"
                name="detalles[{{ $index }}][Unidad]">
                <option value="" {{ $unidadSeleccionada === '' ? 'selected' : '' }}>Seleccione</option>
                <option value="Jornada" {{ $unidadSeleccionada === 'Jornada' ? 'selected' : '' }}>Jornada</option>
                <option value="Metros lineales" {{ $unidadSeleccionada === 'Metros lineales' ? 'selected' : '' }}>Metros lineales</option>
                <option value="Ambas" {{ $esAmbas ? 'selected' : '' }}>Ambas</option>
            </select>
        </td>
        <td class="celda-compartida" rowspan="{{ $rowspanCompartido }}">
            <input type="text"
                class="form-control form-control-sm"
                name="detalles[{{ $index }}][Tecnico]"
                value="{{ $detalle['Tecnico'] ?? '' }}"
                placeholder="Técnico">
        </td>
        <td class="cell-dias cell-dias-jornada">
            <div class="dias-unidad small text-muted mb-1" style="{{ $esAmbas ? '' : 'display: none;' }}">
                Jornada
            </div>
            <div class="dias-resumen dias-resumen-jornada small text-muted mb-1">
                {{ count($fechasDias) > 0 ? count($fechasDias) . ' día(s)' : '' }}
            </div>

            <div class="dias-columnas dias-columnas-jornada">
                @forelse ($fechasDias as $fechaDia)
                    <div class="dia-columna">
                        <span class="dia-fecha">{{ \Carbon\Carbon::parse($fechaDia)->format('d/m') }}</span>
                        <input type="text"
                            class="form-control form-control-sm dia-input"
                            name="detalles[{{ $index }}][{{ $nombreDiasJornada }}][{{ $fechaDia }}]"
                            value="{{ $valoresDiasJornada[$fechaDia] ?? '' }}"
                            data-fecha="{{ $fechaDia }}"
                            placeholder="—">
                    </div>
                @empty
                    <span class="text-muted small dias-vacio">Selecciona el periodo</span>
                @endforelse
            </div>
        </td>
        <td class="cell-jornadas">
            <input type="number"
                class="form-control form-control-sm jornadas-input"
                name="detalles[{{ $index }}][NoJornadas]"
                value="{{ $detalle['NoJornadas'] ?? '' }}"
                min="0"
                step="0.01"
                placeholder="0"
                {{ $bloquearJornadas ? 'readonly' : '' }}>
        </td>
        <td class="cell-metros">
            <input type="number"
                class="form-control form-control-sm metros-input"
                name="detalles[{{ $index }}][MetrosLineales]"
                value="{{ $detalle['MetrosLineales'] ?? '' }}"
                min="0"
                step="0.01"
                placeholder="0"
                {{ $bloquearMetros ? 'readonly' : '' }}>
        </td>
        <td class="celda-compartida" rowspan="{{ $rowspanCompartido }}">
            <button type="button" class="btn btn-danger btn-sm btnEliminarDetalle" title="Eliminar partida">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </td>
    </tr>

    <tr class="fila-division" style="{{ $esAmbas ? '' : 'display: none;' }}">
        <td class="cell-dias cell-dias-metros">
            <div class="dias-unidad small text-muted mb-1" style="{{ $esAmbas ? '' : 'display: none;' }}">
                Metros lineales
            </div>
            <div class="dias-resumen dias-resumen-metros small text-muted mb-1">
                {{ count($fechasDias) > 0 ? count($fechasDias) . ' día(s)' : '' }}
            </div>

            <div class="dias-columnas dias-columnas-metros">
                @forelse ($fechasDias as $fechaDia)
                    <div class="dia-columna">
                        <span class="dia-fecha">{{ \Carbon\Carbon::parse($fechaDia)->format('d/m') }}</span>
                        <input type="text"
                            class="form-control form-control-sm dia-input"
                            name="detalles[{{ $index }}][{{ $nombreDiasMetros }}][{{ $fechaDia }}]"
                            value="{{ $valoresDiasMetros[$fechaDia] ?? '' }}"
                            data-fecha="{{ $fechaDia }}"
                            placeholder="—"
                            {{ $esAmbas ? '' : 'disabled' }}>
                    </div>
                @empty
                    <span class="text-muted small dias-vacio">Selecciona el periodo</span>
                @endforelse
            </div>
        </td>
        <td class="cell-jornadas-division">
            <input type="number"
                class="form-control form-control-sm jornadas-division-input"
                name="detalles[{{ $index }}][NoJornadasDivision]"
                value="{{ $detalle['NoJornadasDivision'] ?? '' }}"
                min="0"
                step="0.01"
                placeholder="0"
                {{ $esAmbas ? '' : 'disabled' }}>
        </td>
        <td class="cell-metros-division">
            <input type="number"
                class="form-control form-control-sm metros-division-input"
                name="detalles[{{ $index }}][MetrosLinealesDivision]"
                value="{{ $detalle['MetrosLinealesDivision'] ?? '' }}"
                min="0"
                step="0.01"
                placeholder="0"
                {{ $esAmbas ? '' : 'disabled' }}>
        </td>
    </tr>
</tbody>
