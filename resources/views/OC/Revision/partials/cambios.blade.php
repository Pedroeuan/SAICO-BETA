@php
    $cambios = $cambios ?? collect();
    $etiquetasAmbito = [
        'oc' => 'Datos de la OC',
        'detalle' => 'Datos de cotización',
        'detalle_dinamico' => 'Detalle de partidas',
    ];
@endphp

@if ($cambios->isNotEmpty())
    <style>
        .oc-cambio-valor {
            min-width: 140px;
            max-width: 360px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
    </style>

    <div class="card card-outline card-warning">
        <div class="card-header">
            <h3 class="card-title mb-0">
                <i class="fas fa-user-edit"></i>
                Campos modificados por el revisor
            </h3>
            <div class="card-tools">
                <span class="badge badge-warning">{{ $cambios->count() }} cambio(s)</span>
            </div>
        </div>
        <div class="card-body">
            <p class="text-muted mb-2">
                Estos son los campos que modificó el Administrador o Super Administrador durante la revisión de la Cotización.
            </p>

            <div class="table-responsive">
                <table class="table table-sm table-bordered table-striped mb-0">
                    <thead>
                        <tr>
                            <th>Campo</th>
                            <th>Antes</th>
                            <th>Después</th>
                            {{--<th>Sección</th>--}}
                            <th>Modificado por</th>
                            <th>Fecha</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cambios as $cambio)
                            <tr class="{{ $cambio->visto_por_ventas ? '' : 'table-warning' }}">
                                <td>
                                    {{ $cambio->campo }}
                                    @if (!$cambio->visto_por_ventas)
                                        <span class="badge badge-warning ml-1">Nuevo</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="oc-cambio-valor">{{ $cambio->valor_anterior !== '' ? $cambio->valor_anterior : '—' }}</div>
                                </td>
                                <td>
                                    <div class="oc-cambio-valor">{{ $cambio->valor_nuevo !== '' ? $cambio->valor_nuevo : '—' }}</div>
                                </td>
                                {{-- <td>$etiquetasAmbito[$cambio->ambito]??$cambio->ambito </td>--}}
                                <td>{{ $cambio->modificado_por ?: 'No registrado' }}</td>
                                <td class="text-nowrap">
                                {{-- {{ $cambio->modificado_at ? $cambio->modificado_at->format('d/m/Y H:i') : '—' }}--}}
                                {{ $cambio->modificado_at ? $cambio->modificado_at->format('d/m/Y') : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
