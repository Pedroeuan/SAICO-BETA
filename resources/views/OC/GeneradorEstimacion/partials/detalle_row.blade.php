@php
    $unidadSeleccionada = $detalle['Unidad'] ?? '';
    $esAmbas = $unidadSeleccionada === 'Ambas';
    $bloquearJornadas = $unidadSeleccionada === 'Metros lineales';
    $bloquearMetros = $unidadSeleccionada === 'Jornada';

    $periodoInicio = $detalle['PeriodoInicio'] ?? '';
    $periodoFin = $detalle['PeriodoFin'] ?? '';
    $diasOld = $detalle['Dias'] ?? [];
    $valoresDias = [];

    if (is_array($diasOld)) {
        foreach ($diasOld as $clave => $valor) {
            if (is_array($valor) && isset($valor['Fecha'])) {
                $valoresDias[$valor['Fecha']] = $valor['Valor'] ?? '';
            } elseif (is_string($clave)) {
                $valoresDias[$clave] = $valor;
            }
        }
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
@endphp

<tbody class="partida-group" data-index="{{ $index }}">
    <tr class="detalle-row">
        <td>
            <input type="text"
                class="form-control form-control-sm"
                name="detalles[{{ $index }}][Partida]"
                value="{{ $detalle['Partida'] ?? '' }}"
                placeholder="Partida">
        </td>
        <td>
            <textarea class="form-control form-control-sm"
                name="detalles[{{ $index }}][Descripcion]"
                rows="2"
                placeholder="Descripción de la partida">{{ $detalle['Descripcion'] ?? '' }}</textarea>
        </td>
        <td>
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
        <td>
            <select class="form-control form-control-sm unidad-select"
                name="detalles[{{ $index }}][Unidad]">
                <option value="" {{ $unidadSeleccionada === '' ? 'selected' : '' }}>Seleccione</option>
                <option value="Jornada" {{ $unidadSeleccionada === 'Jornada' ? 'selected' : '' }}>Jornada</option>
                <option value="Metros lineales" {{ $unidadSeleccionada === 'Metros lineales' ? 'selected' : '' }}>Metros lineales</option>
                <option value="Ambas" {{ $esAmbas ? 'selected' : '' }}>Ambas</option>
            </select>
        </td>
        <td>
            <input type="text"
                class="form-control form-control-sm"
                name="detalles[{{ $index }}][Tecnico]"
                value="{{ $detalle['Tecnico'] ?? '' }}"
                placeholder="Técnico">
        </td>
        <td class="cell-dias">
            <div class="dias-resumen small text-muted mb-1">
                {{ count($fechasDias) > 0 ? count($fechasDias) . ' día(s)' : '' }}
            </div>

            <div class="dias-columnas">
                @forelse ($fechasDias as $fechaDia)
                    <div class="dia-columna">
                        <span class="dia-fecha">{{ \Carbon\Carbon::parse($fechaDia)->format('d/m') }}</span>
                        <input type="text"
                            class="form-control form-control-sm dia-input"
                            name="detalles[{{ $index }}][Dias][{{ $fechaDia }}]"
                            value="{{ $valoresDias[$fechaDia] ?? '' }}"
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
        <td>
            <button type="button" class="btn btn-danger btn-sm btnEliminarDetalle" title="Eliminar partida">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </td>
    </tr>

    <tr class="fila-division" style="{{ $esAmbas ? '' : 'display: none;' }}">
        <td colspan="7" class="text-right text-muted small">
            Metros lineales
        </td>
        <td class="cell-metros-division"></td>
        <td></td>
    </tr>
</tbody>
