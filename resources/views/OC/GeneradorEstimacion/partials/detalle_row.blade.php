@php
    $unidadSeleccionada = $detalle['Unidad'] ?? '';
    $bloquearJornadas = $unidadSeleccionada === 'Metros lineales';
    $bloquearMetros = $unidadSeleccionada === 'Jornada';
@endphp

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
            class="form-control form-control-sm mb-1"
            name="detalles[{{ $index }}][PeriodoInicio]"
            value="{{ $detalle['PeriodoInicio'] ?? '' }}"
            title="Inicio del periodo">
        <input type="date"
            class="form-control form-control-sm"
            name="detalles[{{ $index }}][PeriodoFin]"
            value="{{ $detalle['PeriodoFin'] ?? '' }}"
            title="Fin del periodo">
    </td>
    <td>
        <select class="form-control form-control-sm unidad-select"
            name="detalles[{{ $index }}][Unidad]">
            <option value="" {{ $unidadSeleccionada === '' ? 'selected' : '' }}>Seleccione</option>
            <option value="Jornada" {{ $unidadSeleccionada === 'Jornada' ? 'selected' : '' }}>Jornada</option>
            <option value="Metros lineales" {{ $unidadSeleccionada === 'Metros lineales' ? 'selected' : '' }}>Metros lineales</option>
            <option value="Ambas" {{ $unidadSeleccionada === 'Ambas' ? 'selected' : '' }}>Ambas</option>
        </select>
    </td>
    <td>
        <input type="text"
            class="form-control form-control-sm"
            name="detalles[{{ $index }}][Tecnico]"
            value="{{ $detalle['Tecnico'] ?? '' }}"
            placeholder="Técnico">
    </td>
    <td>
        <input type="date"
            class="form-control form-control-sm mb-1"
            name="detalles[{{ $index }}][RangoDiasInicio]"
            value="{{ $detalle['RangoDiasInicio'] ?? '' }}"
            title="Inicio del rango por días">
        <input type="date"
            class="form-control form-control-sm"
            name="detalles[{{ $index }}][RangoDiasFin]"
            value="{{ $detalle['RangoDiasFin'] ?? '' }}"
            title="Fin del rango por días">
    </td>
    <td>
        <input type="number"
            class="form-control form-control-sm jornadas-input"
            name="detalles[{{ $index }}][NoJornadas]"
            value="{{ $detalle['NoJornadas'] ?? '' }}"
            min="0"
            step="0.01"
            placeholder="0"
            {{ $bloquearJornadas ? 'readonly' : '' }}>
    </td>
    <td>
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
