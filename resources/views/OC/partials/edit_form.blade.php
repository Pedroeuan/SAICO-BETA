@php
    $errors = $errors ?? new \Illuminate\Support\ViewErrorBag();
    $comentariosRevision = $comentariosRevision ?? collect();
    $comentariosVentas = $comentariosVentas ?? collect();
    $ultimoComentarioRevision = $ultimoComentarioRevision ?? $comentariosRevision->last();
    $ultimoComentarioVentas = $ultimoComentarioVentas ?? $comentariosVentas->last();

    $clientesDisponibles = $Clientes ?? collect();
    $clienteActual = trim((string) ($Nombre_Cliente ?? ''));
    $tieneClienteSeleccionado = old('TieneCliente', strtoupper($clienteActual) === 'N/A' ? 'n/a' : 'si');
    $clienteSeleccionado = old('ClienteSelect', $clienteActual);
    $clienteInput = old('ClienteInput', strtoupper($clienteActual) === 'N/A' ? 'N/A' : '');

    $numeroOCActual = trim((string) ($OC->Num_OC ?? ''));
    $numeroOCEsNA = strtoupper($numeroOCActual) === 'N/A';
    $tieneOCSeleccionado = old('TieneOC', $numeroOCEsNA ? 'n/a' : 'si');
    $numeroOCValor = old(
        'Numero_OC',
        $numeroOCEsNA
            ? 'N/A'
            : (in_array(strtoupper($numeroOCActual), ['', 'ESPERA DE DATO', 'ESPERA DE DATOS'], true) ? '' : $numeroOCActual)
    );
    $esRevision = $esRevision ?? false;
    $rolActual = trim((string) (auth()->user()->rol ?? ''));
    $puedeVerAvisoMarcas = in_array($rolActual, ['Super Administrador', 'Ventas'], true);
@endphp
                            @if (empty($sinFormulario))
                            <form id="OC" action="{{ route('OC.updateOC', ['id' => $id]) }}" method="post" enctype="multipart/form-data">
                                @csrf
                            @endif
                                <div class="row">

                                    {{--@if ($puedeVerAvisoMarcas && !empty($OC->Revision_Marcas) && $OC->Revision_Marcas !== '[]')
                                        <div class="col-sm-12">
                                            <div class="alert alert-warning">
                                                <i class="fas fa-highlighter"></i>
                                                Esta Cotización tiene marcas de revisión.
                                                <a href="{{ route('OC.revisionPDF', ['id' => $id]) }}" target="_blank" class="alert-link">
                                                    Ver el PDF con marcas
                                                </a>
                                                para revisar las observaciones, corregir la orden y agregar un comentario de ventas.
                                            </div>
                                        </div>
                                    @elseif ($comentariosRevision->isNotEmpty() || $comentariosVentas->isNotEmpty() || str_starts_with((string) $OC->Estatus, 'Revisado'))
                                        <div class="col-sm-12">
                                            <div class="alert alert-info">
                                                <i class="fas fa-comment-dots"></i>
                                                Esta Cotización ya fue revisada.
                                                <a href="{{ route('OC.revisionPDF', ['id' => $id]) }}" target="_blank" class="alert-link">
                                                    Ver la revisión y agregar un comentario
                                                </a>.
                                            </div>
                                        </div>
                                    @endif

                                    @if (stripos((string) $OC->Estatus, 'Revisado') === 0)
                                        <div class="col-sm-12">
                                            <p class="text-muted mb-2">
                                                <i class="fas fa-user-check"></i>
                                                Revisado por: {{ $OC->Revision_Autor ?: 'No registrado' }}
                                                @if (!empty($OC->Revision_At))
                                                    · {{ \Carbon\Carbon::parse($OC->Revision_At)->format('d/m/Y H:i') }}
                                                @endif
                                            </p>
                                        </div>
                                    @endif--}}

                                    @if ($ultimoComentarioVentas)
                                        <div class="col-sm-12">
                                            <div class="alert alert-info">
                                                <strong><i class="fas fa-comment-dots"></i> Último comentario de ventas:</strong>
                                                <div style="white-space: pre-wrap;">{{ $ultimoComentarioVentas->comentario }}</div>
                                                <div class="small text-muted mt-1">
                                                    {{ $ultimoComentarioVentas->autor ?: 'Ventas' }}
                                                    @if (!empty($ultimoComentarioVentas->created_at))
                                                        · {{ $ultimoComentarioVentas->created_at->format('d/m/Y H:i') }}
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label">
                                                ¿Contrato existente?
                                            </label>

                                            <div class="ml-3 d-inline-block align-middle">
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="TieneContrato" id="contrato_si" value="si" checked>
                                                    <label class="form-check-label" for="contrato_si">Sí</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="TieneContrato" id="contrato_no" value="no">
                                                    <label class="form-check-label" for="contrato_no">No</label>
                                                </div>

                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="radio" name="TieneContrato" id="contrato_n_a" value="n/a">
                                                    <label class="form-check-label" for="contrato_n_a">N/A</label>
                                                </div>
                                            </div>

                                            <!-- Input visible solo si es "SI" -->
                                            <input type="text"
                                                id="campoContrato"
                                                class="form-control inputForm"
                                                name="Contrato"
                                                placeholder="Ejemplo: 640853841"
                                                value="{{ old('Contrato', $OC->Contrato) }}"
                                                required>
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Num. De Cotizacion</label>
                                            <input type="text" class="form-control inputForm @error('NumCotizacion') is-invalid @enderror" name="NumCotizacion"  placeholder="Ejemplo: 12345" value="{{ $detallesOCM->NumCotizacion}}">
                                            @error('NumCotizacion')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Solicitud del cliente</label>
                                            <input type="text" class="form-control inputForm @error('SolicitudCliente') is-invalid @enderror" name="SolicitudCliente"  placeholder="Ejemplo: 12345" value="{{ $detallesOCM->SolicitudCliente }}">
                                            @error('SolicitudCliente')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-12">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Objetivo del servicio:</label>
                                            <textarea class="form-control  is-waning" id="inputSuccess" name="Tipo_servicio" placeholder="Ejemplo: Patio de fabricación" value="Muelle, Ciudad del Carmen">{{old('Tipo_servicio', $OC->Tipo_servicio)}}</textarea>
                                            @error('Tipo_servicio')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>


                                    {{--<div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label">Cliente</label>
                                            <input type="text" class="form-control inputForm" name="Cliente" placeholder="Ejemplo: 640853841" value="{{ $Nombre_Cliente}}" readonly>
                                        </div>
                                    </div>--}}

                                    <div class="row">
                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <div class="col-form-label">¿Cliente existente?</div>
                                            <span class="ml-3">
                                                    <label class="mr-2">
                                                        <input type="radio" name="TieneCliente" value="si" @if($tieneClienteSeleccionado === 'si') checked @endif> Sí
                                                    </label>
                                                    <label>
                                                        <input type="radio" name="TieneCliente" value="no" @if($tieneClienteSeleccionado === 'no') checked @endif> No
                                                    </label>
                                                    <label>
                                                        <input type="radio" name="TieneCliente" value="n/a" @if($tieneClienteSeleccionado === 'n/a') checked @endif> N/A
                                                    </label>
                                            </span>

                                            <!-- SELECT cuando es SI -->
                                            <select id="campoClienteSelect"
                                                    class="form-select"
                                                    name="ClienteSelect"
                                                    @if($tieneClienteSeleccionado !== 'si') disabled @endif
                                                    style="{{ $tieneClienteSeleccionado === 'si' ? '' : 'display:none;' }}">
                                                <option value="" disabled>Seleccione un Cliente</option>
                                                @foreach($clientesDisponibles as $Cliente)
                                                    <option value="{{ $Cliente->Cliente }}" @if($clienteSeleccionado === $Cliente->Cliente) selected @endif>
                                                        {{ $Cliente->Cliente }}
                                                    </option>
                                                @endforeach
                                            </select>

                                            <!-- INPUT cuando es NO -->
                                            <input type="text"
                                                id="campoClienteInput"
                                                class="form-control inputForm mt-2"
                                                name="ClienteInput"
                                                placeholder="Ingrese nombre del cliente"
                                                value="{{ $clienteInput }}"
                                                @if($tieneClienteSeleccionado === 'si') disabled @endif
                                                @if($tieneClienteSeleccionado === 'n/a') readonly @endif
                                                style="{{ $tieneClienteSeleccionado === 'si' ? 'display:none;' : '' }}">
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Contacto</label>
                                            <input type="text" class="form-control inputForm @error('Contacto') is-invalid @enderror" name="Contacto"  placeholder="Ejemplo: Juan Pérez" value="{{$detallesOCM->Contacto}}">
                                            @error('Contacto')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Puesto</label>
                                            <input type="text" class="form-control inputForm @error('Puesto') is-invalid @enderror" name="Puesto"  placeholder="Ejemplo: Ingeniero de Software" value="{{ $detallesOCM->Puesto }}">
                                            @error('Puesto')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Fecha</label>
                                            @if($OC->Fecha_solicitud == '2001-01-01')
                                                    <input type="date" class="form-control inputForm" name="Fecha_solicitud">
                                                @else
                                                    <input type="date" class="form-control inputForm" name="Fecha_solicitud" value="{{ $OC->Fecha_solicitud }}">
                                            @endif
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Ciudad</label>
                                            <input type="text" class="form-control inputForm @error('Ciudad') is-invalid @enderror" name="Ciudad"  placeholder="Ejemplo: Ciudad de México" value="{{ $detallesOCM->Ciudad }}">
                                            @error('Ciudad')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Teléfono</label>
                                            <input type="text" class="form-control inputForm @error('Telefono') is-invalid @enderror" name="Telefono"  placeholder="Ejemplo: 555-1234" value="{{ $detallesOCM->Telefono }}">
                                            @error('Telefono')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">

                                            <label class="col-form-label">
                                                Correo
                                            </label>

                                            <input type="email"
                                                class="form-control inputForm @error('Correo') is-invalid @enderror"
                                                value="{{ $detallesOCM->Correo }}"
                                                name="Correo"
                                                placeholder="Ejemplo: hola@protexa.mx">

                                            @error('Correo')
                                                <div class="invalid-feedback">
                                                    {{ $message }}
                                                </div>
                                            @enderror

                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Lugar/Trabajo</label>
                                            <input type="text" class="form-control inputForm @error('Lugar_trabajo') is-invalid @enderror" name="Lugar_trabajo" placeholder="Ejemplo: OT-03 INGENIERÍA, PROCURA, CONSTRUCCIÓN DE UN OLEOGASODUCTO . . . " value="{{ $OC->Lugar_trabajo }}">
                                            @error('Lugar_trabajo')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Vigencia</label>
                                            <input type="text" class="form-control inputForm @error('Vigencia') is-invalid @enderror" name="Vigencia"  placeholder="Ejemplo: 1 año" value="{{ $detallesOCM->Vigencia }}">
                                            @error('Vigencia')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Número de Cotización</label>
                                            <span class="ml-3">
                                                    <label class="mr-2">
                                                        <input type="radio" name="TieneOC" value="si" @if($tieneOCSeleccionado === 'si') checked @endif> Sí
                                                    </label>
                                                    <label>
                                                        <input type="radio" name="TieneOC" value="n/a" @if($tieneOCSeleccionado === 'n/a') checked @endif> N/A
                                                    </label>
                                                </span>
                                                <input id="campoOCInput" type="text" class="form-control inputForm @error('Numero_OC') is-invalid @enderror" name="Numero_OC" placeholder="Ejemplo: 76810" value="{{ $tieneOCSeleccionado === 'si' ? $numeroOCValor : '' }}" @if($tieneOCSeleccionado !== 'si') disabled @endif style="{{ $tieneOCSeleccionado === 'si' ? '' : 'display:none;' }}">
                                                <input id="campoOCInputNA" type="text" class="form-control inputForm @error('Numero_OC') is-invalid @enderror" name="Numero_OC" placeholder="Ejemplo: 76810" value="{{ $tieneOCSeleccionado === 'n/a' ? 'N/A' : '' }}" @if($tieneOCSeleccionado !== 'n/a') disabled @endif readonly style="{{ $tieneOCSeleccionado === 'n/a' ? '' : 'display:none;' }}">
                                            @error('Numero_OC')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Requisición</label>
                                            <input type="text" class="form-control inputForm @error('Proyecto') is-invalid @enderror" name="Requisicion" placeholder="Ejemplo: 107068-2" value="{{$OC->Requisicion}}">
                                            @error('Requisicion')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Proyecto</label>
                                            <textarea class="form-control  is-waning" id="inputSuccess" name="Proyecto" placeholder="Ejemplo: Patio de fabricación" value="Muelle, Ciudad del Carmen">{{$OC->Proyecto}}</textarea>
                                            @error('Proyecto')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>
                                    
                                    <div class="col-sm-4">
                                        <div class="form-group">

                                            @if (!empty($OC->Revision_Marcas) && $OC->Revision_Marcas !== '[]')
                                                <label class="col-form-label" for="inputSuccess">Revisión con marcas</label>
                                                <div>
                                                    <a href="{{ route('OC.revisionPDF', ['id' => $id]) }}" target="_blank" class="btn btn-danger long-button" role="button" title="Ver el PDF con las marcas de la revisión">
                                                        <i class="fas fa-highlighter" aria-hidden="true"></i>
                                                    </a>
                                                    <a href="{{ route('OC.PDFMarcas', ['id' => $id]) }}" class="btn btn-outline-danger long-button" role="button" title="Descargar el PDF con las marcas incrustadas" download="OC_{{ $id }}_marcas.pdf">
                                                        <i class="fas fa-download" aria-hidden="true"></i>
                                                    </a>
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">Actualizar Orden de Compra Actual</label>
                                            <input type="file" class="form-control inputForm @if ($errors->any()) is-invalid @endif" name="OC_archivo" placeholder="">
                                            @if ($errors->any())
                                                <div class="invalid-feedback">Por favor, vuelva a cargar el archivo de ser necesario.</div>
                                            @endif
                                        </div>
                                    </div>
                                    
                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            @if ($OC->OC_archivo === 'ESPERA DE DATOS' || $OC->OC_archivo === 'ESPERA DE DATO')
                                            <label class="col-form-label" for="inputSuccess">No se encontro Orden de Compra</label>                                              
                                                <a target="_blank" role="button" class="btn btn-secondary long-button"><i class="fa fa-ban" aria-hidden="true"></i></a>                                                 
                                            @else
                                            
                                                <label class="col-form-label" for="inputSuccess">Ver Orden de Compra Actual</label>  
                                                <div>                                            
                                                    <a href="{{ asset('storage/' . $OC->OC_archivo) }}" target="_blank" class="btn btn-primary long-button" role="button"><i class="fa fa-eye" aria-hidden="true"></i></a>                                                                                     
                                                </div>
                                            @endif 
                                        </div>
                                    </div>

                                    @if (!empty($OC->Revision_Marcas) && $OC->Revision_Marcas !== '[]')
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label class="col-form-label" for="inputSuccess">Último comentario de revisión</label>
                                                <textarea class="form-control  is-waning" id="inputSuccess" placeholder="Sin comentarios de revisión" readonly>{{ $ultimoComentarioRevision->comentario ?? '' }}</textarea>
                                            </div>
                                        </div>
                                    @endif
                                    
                                    <div class="col-sm-4">
                                        <div class="form-group">
                                        <!--<label class="col-form-label" for="inputSuccess">Tipo</label>-->
                                            <input type="hidden" class="form-control inputForm" placeholder="" name="Estatus" value="OC">
                                        </div>
                                    </div>

                                    <input type="hidden" id="dynamicTableData" name="dynamicTableData">

                                    <button id="addRowBtn" type="button" class="btn-redondo">Agregar Detalles</button>
                                    <div class="table-responsive oc-detalles-scroll">
                                    <table id="dynamicTable" class="table table-bordered table-striped dt-responsive tablas">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Item</th>
                                                <th>Catalogo</th>
                                                <th>Descripción</th>
                                                <th>Imagen</th>
                                                <th>Cantidad</th>
                                                <th>Unidad/Medida</th>
                                                <th>Valor Unitario</th>
                                                <th>Valor Total</th>
                                                <th>Eliminar</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($detallesOC ?? [] as $indice => $detalle)
                                                <tr>
                                                    <td>{{ $indice + 1 }}</td>
                                                    <td><input type="text" class="form-control item-input" name="item[]" placeholder="1,2,2 . . . 5.4" value="{{ $detalle['item'] ?? '' }}"></td>
                                                    <td>
                                                        <select class="form-control catalogo-select" name="catalogo[]">
                                                            <option value="">-- Seleccionar --</option>
                                                            @foreach($catalogo as $item)
                                                                <option value="{{ $item->idCatalogo_OC }}" data-descripcion="{{ $item->Descripcion }}" data-unidad="{{ $item->Unidad }}" data-imagen="{{ $item->Imagen ?? '' }}" @selected(($detalle['catalogo_id'] ?? '') == $item->idCatalogo_OC)>{{ $item->Nombre }}</option>
                                                            @endforeach
                                                        </select>
                                                    </td>
                                                    <td><textarea class="form-control descripcion-input" name="descripcion[]" placeholder="Descripción">{{ $detalle['descripcion'] ?? '' }}</textarea></td>
                                                    <td class="text-center">
                                                        <img class="catalogo-preview-img" src="" alt="Imagen del catálogo" style="width: 52px; height: 52px; object-fit: contain; border-radius: 8px; border: 1px solid #ddd; display: none;">
                                                        <span class="catalogo-preview-placeholder text-muted small" style="display: block;">Sin imagen</span>
                                                    </td>
                                                    <td><input type="number" class="form-control cantidad-input" name="cantidad[]" placeholder="Cantidad" min="0" step="any" value="{{ $detalle['cantidad'] ?? '' }}"></td>
                                                    <td><input type="text" class="form-control unidad-input" name="unidad[]" placeholder="Unidad/Medida" value="{{ $detalle['unidad'] ?? '' }}"></td>
                                                    <td><input type="number" class="form-control valor-unitario-input" name="valor_unitario[]" placeholder="Valor Unitario" min="0" step="0.01" value="{{ $detalle['valor_unitario'] ?? '' }}"></td>
                                                    <td><input type="number" class="form-control valor-total-input" name="valor_total[]" placeholder="Valor Total" step="0.01" value="{{ $detalle['valor_total'] ?? '' }}" readonly></td>
                                                    <td><button type="button" class="btn btn-danger btnEliminar" title="Eliminar detalle" aria-label="Eliminar detalle"><i class="fas fa-trash" aria-hidden="true"></i></button></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    </div>

                                    <div class="d-flex justify-content-center align-items-center p-2 bg-primary text-white rounded">Cuenta</div>
                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="subtotal">Subtotal</label>
                                            <input id="subtotal" type="text" class="form-control inputForm" name="Subtotal" value="{{ number_format((float) $totales['subtotal'], 2, '.', '') }}">
                                        </div>
                                    </div>
                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="iva">IVA (16%)</label>
                                            <input id="iva" type="text" class="form-control inputForm" name="IVA" value="{{ number_format((float) $totales['iva'], 2, '.', '') }}">
                                        </div>
                                    </div>
                                    <div class="col-sm-4">
                                        <div class="form-group">
                                            <label class="col-form-label" for="total">Total</label>
                                            <input id="total" type="text" class="form-control inputForm" name="Total" value="{{ number_format((float) $totales['total'], 2, '.', '') }}">
                                        </div>
                                    </div>
                                    
                                    <p>
                                    <p>
                                    <div class="col-sm-12">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">NOTAS:</label>
                                            <textarea class="form-control  is-waning" id="inputSuccess" name="Notas" placeholder="Ejemplo: Notas" value="Muelle, Ciudad del Carmen">{{ $detallesOCM->Notas ?? old('Notas') }}</textarea>
                                            @error('Notas')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-12">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">CONDICIONES DE PAGO:</label>
                                            <select id="condicion-pago-select" class="form-select" name="CP">
                                                <option value="" {{ old('CP') ? '' : 'selected' }} disabled>Seleccione una Condición de Pago</option>
                                                @foreach($Condiciones_Pago as $CP)
                                                    <option value="{{ $CP->idCondiciones_Pago }}" data-descripcion="{{ $CP->Descripcion }}" {{ old('CP') == $CP->idCondiciones_Pago ? 'selected' : '' }}>
                                                        {{ $CP->Nombre }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <br>
                                            <textarea class="form-control  is-waning" id="inputSuccess" name="Condiciones_pago" placeholder="Ejemplo: Condiciones de pago">{{ $detallesOCM->Condiciones_pago ?? old('Condiciones_pago') }}</textarea>
                                            @error('Condiciones_pago')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-12">
                                        <div class="form-group">
                                            <label class="col-form-label" for="inputSuccess">CONDICIONES DE GENERALES:</label>
                                            <select id="condicion-general-select" class="form-select" name="CG">
                                                <option value="" {{ old('CG') ? '' : 'selected' }} disabled>Seleccione una Condición General</option>
                                                @foreach($Condiciones_Generales as $CG)
                                                    <option value="{{ $CG->idCondiciones_Generales }}" data-descripcion="{{ $CG->Descripcion }}" {{ old('CG') == $CG->idCondiciones_Generales ? 'selected' : '' }}>
                                                        {{ $CG->Nombre }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <br>
                                            <textarea class="form-control  is-waning" id="inputSuccess" name="Condiciones_generales" placeholder="Ejemplo: Condiciones generales">{{ $detallesOCM->Condiciones_generales ?? old('Condiciones_generales') }}</textarea>
                                            @error('Condiciones_generales')
                                                    <div class="invalid-feedback"><span>{{ $message }}</span></div>
                                            @enderror
                                        </div>
                                    </div>
                                    <p>
                                    <p>
                                        <!-- Select para elegir el número de firmas -->
                                        <div class="d-flex justify-content-center align-items-center p-2 bg-primary text-white rounded">Número de Firmas:</div>
                                        <div class="col-sm-12">
                                            <div class="form-group">
                                                <select class="form-select text-center" id="numFirmas" name="numFirmas">
                                                    <option value="1" {{ $numFirmas == 1 ? 'selected' : '' }}>1 Firma</option>
                                                    <option value="2" {{ $numFirmas == 2 ? 'selected' : '' }}>2 Firmas</option>
                                                    <option value="3" {{ $numFirmas == 3 ? 'selected' : '' }}>3 Firmas</option>
                                                    <option value="4" {{ $numFirmas == 4 ? 'selected' : '' }}>4 Firmas</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- 1 UNA FIRMA-->
                                        <div id="firmas1" class="col-12">
                                            <table class="table table-bordered table-striped dt-responsive tablas">
                                                <thead>
                                                    <tr>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes1[Realizo]" placeholder="Ejemplo: Realizó" value="{{ $Firmas['Realizo'] ?? '' }}"></th>
                                                    </tr>

                                                    <tr>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                    </tr>

                                                    <tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes1[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO1'] ?? '' }}"></td>
                                                    </tr>

                                                    <tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes1[CARGO1]" placeholder="Ejemplo: CARGO" value="{{ $Firmas['CARGO1'] ?? '' }}"></td>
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

                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[Realizo]" placeholder="Ejemplo: Realizó" value="{{ $Firmas['Realizo'] ?? '' }}"></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[Vobo1]" placeholder="Ejemplo: Vo.Bo." value="{{ $Firmas['Vobo1'] ?? '' }}"></th>

                                                    </tr>

                                                    <tr>

                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>

                                                    </tr>

                                                    <tr>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO1'] ?? 'ING. JORGE ROGELIO MOO OROPEZA' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[NOMBRE_ENCARGADO2]" placeholder="Ejemplo: NOMBRE DEL ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO2'] ?? 'ING. CESAR E. GARDUÑO ACOSTA' }}"></td>
                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[CARGO1]" placeholder="Ejemplo: CARGO" value="{{ $Firmas['CARGO1'] ?? 'Responsable del Proceso de Ventas' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes2[CARGO2]" placeholder="Ejemplo: CARGO" value="{{ $Firmas['CARGO2'] ?? 'Director General' }}"></td>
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

                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[Realizo]" placeholder="Ejemplo: Realizó" value="{{ $Firmas['Realizo'] ?? '' }}"></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[Vobo1]" placeholder="Ejemplo: Vo.Bo." value="{{ $Firmas['Vobo1'] ?? '' }}"></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[Vobo2]" placeholder="Ejemplo: Vo.Bo." value="{{ $Firmas['Vobo2'] ?? '' }}"></th>

                                                    </tr>

                                                    <tr>

                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>
                                                        <td></td>
                                                        <td style="width: 200px; height:40px" class="lineaInferior"></td>

                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO1'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[NOMBRE_ENCARGADO2]" placeholder="Ejemplo: NOMBRE DEL ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO2'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[NOMBRE_ENCARGADO3]" placeholder="Ejemplo: NOMBRE DEL SEGUNDO ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO3'] ?? '' }}"></td>

                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[CARGO1]" placeholder="Ejemplo: CARGO" value="{{ $Firmas['CARGO1'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[CARGO2]" placeholder="Ejemplo: CARGO" value="{{ $Firmas['CARGO2'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes3[CARGO3]" placeholder="Ejemplo: CARGO" value="{{ $Firmas['CARGO3'] ?? '' }}"></td>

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

                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Realizo]" placeholder="Ejemplo: Realizó" value="{{ $Firmas['Realizo'] ?? '' }}"></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Vobo1]" placeholder="Ejemplo: Vo.Bo." value="{{ $Firmas['Vobo1'] ?? '' }}"></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Vobo2]" placeholder="Ejemplo: Vo.Bo." value="{{ $Firmas['Vobo2'] ?? '' }}"></th>
                                                        <td style="width: 30px;"></td>
                                                        <th><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[Vobo3]" placeholder="Ejemplo: Vo.Bo." value="{{ $Firmas['Vobo3'] ?? '' }}"></th>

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

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO1]" placeholder="NOMBRE DEL ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO1'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO2]" placeholder="NOMBRE DEL ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO2'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO3]" placeholder="NOMBRE DEL SEGUNDO ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO3'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[NOMBRE_ENCARGADO4]" placeholder="NOMBRE DEL TERCER ENCARGADO" value="{{ $Firmas['NOMBRE_ENCARGADO4'] ?? '' }}"></td>

                                                    </tr>

                                                    <tr>

                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO1]" placeholder="CARGO" value="{{ $Firmas['CARGO1'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO2]" placeholder="CARGO" value="{{ $Firmas['CARGO2'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO3]" placeholder="CARGO" value="{{ $Firmas['CARGO3'] ?? '' }}"></td>
                                                        <td></td>
                                                        <td><input type="text" class="form-control  inputForm" name="Firmas_Reportes4[CARGO4]" placeholder="CARGO" value="{{ $Firmas['CARGO4'] ?? '' }}"></td>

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
                                        </div>
                                        
                                    {{--@if ($esRevision)
                                        <label for="Revision_OC" class="mb-3">Escribe una nueva observación de revisión</label>
                                        <textarea name="Revision_OC" id="Revision_OC" class="form-control @error('Revision_OC') is-invalid @enderror" rows="4" placeholder="Escribe una nueva observación de la revisión...">{{ old('Revision_OC') }}</textarea>
                                        @error('Revision_OC')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    @endif--}}

                                    <div class="container">
                                        <div class="float-right">
                                            <button type="submit" class="btn btn-info bg-primary">Finalizar</button>
                                        </div>

                                        <div class="float-left">
                                            <!--<button type="button" class="btn btn-info bg-success" id="guardarContinuarOC">Guardar y continuar</button>-->
                                        </div>
                                    </div>

                                </div>
                            @if (empty($sinFormulario))
                            </form>
                            @endif
