{{-- Archivo único de componentes del formulario PAUT. --}}
{{-- Contiene las secciones dinámicas usadas por los formularios Crear y Editar. --}}
@switch($pautBloque ?? '')
@case('condiciones')
{{-- Catálogo del manifiesto; cada reporte conserva sus propios registros y lecturas. --}}
{{-- Aquí se configuran condiciones, transductores y zapatas seleccionables. --}}
@php
    $equiposManifiestoPaut = collect()
        ->concat($idsGeneral_EyCs_Equipos ?? [])
        ->concat($idsGeneral_EyCs_Accesorios ?? [])
        ->concat($idsGeneral_EyCs_Herramientas ?? [])
        ->concat($idsGeneral_EyCs_BlockyProbeta ?? [])
        ->unique('idGeneral_EyC');
    $certificadosPaut = \App\Models\EquiposyConsumibles\certificados::whereIn('idGeneral_EyC', $equiposManifiestoPaut->pluck('idGeneral_EyC'))->get()->keyBy('idGeneral_EyC');
    $catalogoTecnicoPaut = $equiposManifiestoPaut->map(fn ($equipo) => [
        'ID' => (string) $equipo->idGeneral_EyC,
        'IDENTIFICACION' => (string) ($equipo->No_economico ?? ''),
        'NOMBRE' => (string) ($equipo->Nombre_E_P_BP ?? ''),
        'MARCA' => (string) ($equipo->Marca ?? ''),
        'MODELO' => (string) ($equipo->Modelo ?? ''),
        'SERIE' => (string) ($equipo->Serie ?? ''),
        'CERTIFICADO' => (string) ($certificadosPaut->get($equipo->idGeneral_EyC)?->No_certificado ?? ''),
    ])->values();
    $seccionesPaut = [
        'CONDICIONES_PAUT' => [
            'titulo' => 'Condiciones de la prueba y lecturas obtenidas',
            'selector' => 6,
            'etiqueta' => 'Equipo',
            'placeholder' => 'Seleccione un equipo',
            'filtro' => 'todos',
            'ocultos' => [],
            'campos' => [
                ['IDENTIFICACION', 'Identificación', 3],
                ['UNIDAD', 'Unidad de medida', 3],
                ['MARCA', 'Marca', 3],
                ['MODELO', 'Modelo', 3],
                ['SERIE', 'N.º de serie', 3],
                ['CERTIFICADO', 'N.º de certificado', 3],
                ['INICIAL', 'Lectura inicial', 3],
                ['FINAL', 'Lectura final', 3],
            ],
        ],
        'TRANSDUCTORES_PAUT' => [
            'titulo' => 'Características de los transductores',
            'selector' => 6,
            'etiqueta' => 'Transductor',
            'placeholder' => 'Seleccione un transductor',
            'filtro' => 'transductores',
            'ocultos' => [],
            'campos' => [
                ['IDENTIFICACION', 'Identificación', 3],
                ['MARCA', 'Marca', 3],
                ['MODELO', 'Modelo', 3],
                ['SERIE', 'N.º de serie', 3],
                ['FRECUENCIA', 'Frecuencia', 3],
                ['CRISTALES', 'Cristales', 3],
                ['PITCH', 'Paso (mm)', 3],
                ['ESPACIO', 'Espacio entre elementos (mm)', 3],
            ],
        ],
        'ZAPATAS_PAUT' => [
            'titulo' => 'Datos de la zapata',
            'selector' => 6,
            'etiqueta' => 'Zapata',
            'placeholder' => 'Seleccione una zapata',
            'filtro' => 'zapatas',
            'ocultos' => ['IDENTIFICACION', 'MODELO', 'SERIE'],
            'campos' => [
                ['MARCA', 'Marca', 6],
                ['PARTE', 'N.º de parte', 4],
                ['TIPO', 'Tipo de transductor', 4],
                ['ANGULO_NOMINAL', 'Ángulo nominal (°)', 4],
                ['BARRIDO', 'Barrido recomendado', 4],
                ['ALTURA', 'Altura medida (mm)', 4],
                ['ANGULO_MEDIDO', 'Ángulo medido (°)', 4],
            ],
        ],
    ];
@endphp
<style>
    .paut-select-manifiesto { position: relative; width: 100%; }
    .paut-select-manifiesto .paut-select-oculto {
        position: absolute !important; width: 1px; height: 1px; margin: -1px; padding: 0;
        overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0;
    }
    .paut-select-boton {
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        width: 100%; min-height: 38px; padding: 6px 10px; text-align: left;
        background: #fff; border: 1px solid #ced4da; border-radius: 4px; color: #29465e;
        font-size: 13px; line-height: 1.25;
    }
    .paut-select-boton:hover { border-color: #89b8df; background: #f7fbff; }
    .paut-select-boton:focus-visible { outline: none; border-color: #80bdff; box-shadow: 0 0 0 .2rem #007bff40; }
    .paut-select-contenido { min-width: 0; overflow: hidden; }
    .paut-select-linea1 { display: block; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .paut-select-linea2 { display: block; margin-top: 2px; color: #728396; font-size: 11.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .paut-sin-seleccion .paut-select-linea1 { color: #6c7c8c; font-weight: 400; }
    .paut-select-flecha { flex: 0 0 auto; color: #4b6b86; transition: transform .15s; }
    .paut-abierto .paut-select-flecha { transform: rotate(180deg); }
    .paut-select-panel {
        position: fixed; z-index: 1090; max-height: 300px; overflow: auto;
        padding: 6px; background: #fff; border: 1px solid #cfdae6; border-radius: 9px;
        box-shadow: 0 14px 34px #1b35502b;
    }
    .paut-select-opcion {
        display: flex; align-items: flex-start; gap: 12px; width: 100%;
        padding: 9px 10px; border: 0; border-radius: 7px; background: transparent;
        text-align: left; color: #29465e;
    }
    .paut-select-opcion:hover, .paut-select-opcion.paut-activa { background: #eaf3ff; }
    .paut-select-opcion.paut-activa { box-shadow: inset 0 0 0 1px #1473bd; }
    .paut-opcion-id { flex: 0 0 92px; font-weight: 700; font-size: 12px; color: #356695; overflow-wrap: anywhere; }
    .paut-opcion-cuerpo { min-width: 0; }
    .paut-opcion-cuerpo strong { display: block; font-size: 12.5px; font-weight: 600; color: #29465e; }
    .paut-opcion-cuerpo small { display: block; margin-top: 2px; font-size: 11.5px; color: #728396; overflow-wrap: anywhere; }
    .paut-opcion-vacia { color: #6c7c8c; font-size: 12.5px; }
    .paut-registro { border: 1px solid #1c364f; border-radius: 10px; background: #fff; box-shadow: 0 3px 10px #1b35500f; }
    .paut-registro + .paut-registro { margin-top: 12px; }
    .paut-registro-cabecera { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 9px 14px; background: #f4f8fc; border-bottom: 1px solid #e2eaf2; border-radius: 10px 10px 0 0; color: #29465e; }
    .paut-registro-cabecera strong { font-size: 13px; }
    .paut-registro .form-group { margin-bottom: .75rem; }
    .paut-selector-fila { display: flex; justify-content: center; }
    .paut-selector-fila > .form-group { width: 100%; max-width: 520px; margin-bottom: .75rem; text-align: center; }
    .paut-selector-fila .paut-select-boton { position: relative; justify-content: center; padding-left: 34px; padding-right: 34px; text-align: center; }
    .paut-selector-fila .paut-select-linea1 { text-align: center; }
    .paut-selector-fila .paut-select-flecha { position: absolute; top: 50%; right: 10px; transform: translateY(-50%); }
    .paut-selector-fila .paut-abierto .paut-select-flecha { transform: translateY(-50%) rotate(180deg); }
</style>
@once
<script src="{{ asset('js/Reportes_SelectorManifiesto.js') }}?v={{ filemtime(public_path('js/Reportes_SelectorManifiesto.js')) }}"></script>
@endonce

@foreach($seccionesPaut as $claveSeccionPaut => $seccionPaut)
    @php
        $registrosPaut = old('Datos_Equipo.' . $claveSeccionPaut, $Datos_Equipo[$claveSeccionPaut] ?? []);
        if (!is_array($registrosPaut)) $registrosPaut = [];
    @endphp
    <div class="col-12 mb-3 paut-seccion-campos"
        data-seccion="{{ $claveSeccionPaut }}"
        data-filas="{{ json_encode(array_values($registrosPaut), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) }}"
        data-selector="{{ $seccionPaut['selector'] }}"
        data-etiqueta="{{ $seccionPaut['etiqueta'] }}"
        data-placeholder="{{ $seccionPaut['placeholder'] }}"
        data-filtro="{{ $seccionPaut['filtro'] }}"
        data-campos="{{ json_encode($seccionPaut['campos'], JSON_UNESCAPED_UNICODE) }}"
        data-ocultos="{{ json_encode($seccionPaut['ocultos'], JSON_UNESCAPED_UNICODE) }}">
        <div class="d-flex justify-content-center align-items-center p-2 bg-primary text-white rounded mb-2">{{ $seccionPaut['titulo'] }}</div>
        <div class="paut-seccion-lista"></div>
        <button type="button" class="btn btn-success paut-agregar-registro">Agregar registro</button>
    </div>
@endforeach

<script>
document.addEventListener('DOMContentLoaded', function () {
    const catalogo = @json($catalogoTecnicoPaut);

    function etiquetaEquipo(e) {
        const serie = e.SERIE ? `Serie: ${e.SERIE}` : '';
        return [e.IDENTIFICACION, e.NOMBRE, serie].filter(Boolean).join('  |  ');
    }
    function detalleEquipo(e) {
        return [e.MARCA, e.MODELO, e.SERIE ? `Serie: ${e.SERIE}` : ''].filter(Boolean).join(' · ');
    }
    function crearSelectorEquipo(nombre, datos, opciones, etiqueta, placeholder, alCambiar) {
        const select = document.createElement('select');
        select.className = 'form-control paut-select-equipo paut-selector-mejorado';
        select.name = nombre;
        select.dataset.etiqueta = etiqueta;
        select.dataset.placeholder = placeholder;
        select.add(new Option(placeholder, ''));
        const lista = opciones.slice();
        if (datos.ID && !lista.some(e => e.ID === String(datos.ID))) {
            const guardado = catalogo.find(e => e.ID === String(datos.ID));
            if (guardado) lista.push(guardado);
        }
        lista.forEach(function (e) {
            const opcion = new Option(etiquetaEquipo(e), e.ID);
            opcion.dataset.identificacion = e.IDENTIFICACION || '';
            opcion.dataset.nombre = e.NOMBRE || '';
            opcion.dataset.detalle = detalleEquipo(e);
            select.add(opcion);
        });
        if (datos.ID && !lista.some(e => e.ID === String(datos.ID))) {
            const guardada = new Option((datos.IDENTIFICACION || datos.NOMBRE || 'Equipo guardado') + ' (fuera del manifiesto actual)', datos.ID);
            guardada.dataset.identificacion = datos.IDENTIFICACION || '';
            guardada.dataset.nombre = datos.NOMBRE || 'Equipo guardado (fuera del manifiesto actual)';
            guardada.dataset.detalle = [datos.MARCA, datos.MODELO, datos.SERIE ? `Serie: ${datos.SERIE}` : ''].filter(Boolean).join(' · ');
            select.add(guardada);
        }
        select.value = datos.ID || '';
        select.addEventListener('change', function () {
            alCambiar(lista.find(e => e.ID === select.value) || null);
        });
        return select;
    }
    function catalogoDeSeccion(filtro) {
        const nombre = e => (e.NOMBRE || '').toLowerCase();
        let lista = catalogo;
        if (filtro === 'zapatas') {
            lista = catalogo.filter(e => nombre(e).includes('zapata'));
        } else if (filtro === 'transductores') {
            lista = catalogo.filter(e => {
                const n = nombre(e);
                return (n.includes('transductor') && !n.includes('cable')) || n.includes('sonda de ultrasonido');
            });
        }
        return lista.length ? lista : catalogo;
    }
    function grupoCampo(etiqueta, control, ancho) {
        const col = document.createElement('div');
        col.className = 'col-sm-' + ancho;
        const grupo = document.createElement('div');
        grupo.className = 'form-group';
        const label = document.createElement('label');
        label.className = 'col-form-label';
        label.textContent = etiqueta;
        grupo.append(label, control);
        col.append(grupo);
        return col;
    }
    function entrada(nombre, valor) {
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'form-control inputForm';
        input.name = nombre;
        input.maxLength = 255;
        input.value = valor ?? '';
        return input;
    }

    document.querySelectorAll('.paut-seccion-campos').forEach(function (contenedor) {
        const clave = contenedor.dataset.seccion;
        const campos = JSON.parse(contenedor.dataset.campos);
        const ocultos = JSON.parse(contenedor.dataset.ocultos);
        const anchoSelector = Number(contenedor.dataset.selector) || 6;
        const etiquetaSelector = contenedor.dataset.etiqueta || 'Equipo';
        const placeholderSelector = contenedor.dataset.placeholder || 'Seleccione un equipo';
        const opciones = catalogoDeSeccion(contenedor.dataset.filtro);
        const lista = contenedor.querySelector('.paut-seccion-lista');
        let siguiente = 0;

        function renumerar() {
            Array.from(lista.children).forEach(function (registro, posicion) {
                registro.querySelector('.paut-registro-numero').textContent = 'Registro ' + (posicion + 1);
            });
        }

        function agregar(datos = {}) {
            const indice = siguiente++;
            const registro = document.createElement('div');
            registro.className = 'paut-registro';

            const cabecera = document.createElement('div');
            cabecera.className = 'paut-registro-cabecera';
            const numero = document.createElement('strong');
            numero.className = 'paut-registro-numero';
            const eliminar = document.createElement('button');
            eliminar.type = 'button';
            eliminar.className = 'btn btn-danger btn-sm';
            eliminar.textContent = '×';
            eliminar.setAttribute('aria-label', 'Eliminar registro');
            eliminar.addEventListener('click', function () { registro.remove(); renumerar(); });
            cabecera.append(numero, eliminar);

            const cuerpo = document.createElement('div');
            cuerpo.className = 'card-body p-3';
            const fila = document.createElement('div');
            fila.className = 'row';

            const entradas = {};
            ocultos.forEach(function (campo) {
                const oculto = document.createElement('input');
                oculto.type = 'hidden';
                oculto.name = `Datos_Equipo[${clave}][${indice}][${campo}]`;
                oculto.value = datos[campo] ?? '';
                entradas[campo] = oculto;
                fila.append(oculto);
            });

            const selector = crearSelectorEquipo(`Datos_Equipo[${clave}][${indice}][ID]`, datos, opciones, etiquetaSelector, placeholderSelector, function (equipo) {
                ['IDENTIFICACION', 'MARCA', 'MODELO', 'SERIE', 'CERTIFICADO'].forEach(function (campo) {
                    if (entradas[campo]) entradas[campo].value = equipo?.[campo] || '';
                });
            });
            const contenedorSelector = document.createElement('div');
            contenedorSelector.append(selector);
            const filaSelector = document.createElement('div');
            filaSelector.className = 'paut-selector-fila';
            const grupoSelector = document.createElement('div');
            grupoSelector.className = 'form-group';
            const labelSelector = document.createElement('label');
            labelSelector.className = 'col-form-label';
            labelSelector.textContent = etiquetaSelector;
            grupoSelector.append(labelSelector, contenedorSelector);
            filaSelector.append(grupoSelector);

            campos.forEach(function (campo) {
                const [nombre, etiqueta, ancho] = campo;
                const input = entrada(`Datos_Equipo[${clave}][${indice}][${nombre}]`, datos[nombre] ?? '');
                input.dataset.campo = nombre;
                entradas[nombre] = input;
                fila.append(grupoCampo(etiqueta, input, ancho));
            });

            cuerpo.append(filaSelector, fila);
            registro.append(cabecera, cuerpo);
            lista.append(registro);
            if (window.pautInicializarSelectores) window.pautInicializarSelectores(registro);
            renumerar();
        }

        JSON.parse(contenedor.dataset.filas).forEach(agregar);
        if (!lista.children.length) agregar();
        contenedor.querySelector('.paut-agregar-registro').addEventListener('click', function () { agregar(); });
    });
});
</script>

@break
@case('campos')
{{-- Campos de la página 2 del Excel PAUT: Consumibles utilizados. --}}
@php
    $coincideNombrePaut = function ($elemento, array $palabras) {
        $nombre = \Illuminate\Support\Str::lower((string) ($elemento->Nombre_E_P_BP ?? ''));
        foreach ($palabras as $palabra) {
            if (\Illuminate\Support\Str::contains($nombre, $palabra)) {
                return true;
            }
        }
        return false;
    };

    // Cada selector muestra únicamente el tipo de elemento que le corresponde.
    $catalogoAcoplantePaut = collect()
        ->concat($idsGeneral_EyCs_Consumibles ?? [])
        ->concat($idsGeneral_EyCs_Accesorios ?? [])
        ->unique('idGeneral_EyC')
        ->filter(fn ($elemento) => $coincideNombrePaut($elemento, ['acoplante', 'gel']))
        ->values();
    $catalogoCablePaut = collect()
        ->concat($idsGeneral_EyCs_Accesorios ?? [])
        ->concat($idsGeneral_EyCs_Herramientas ?? [])
        ->unique('idGeneral_EyC')
        ->filter(fn ($elemento) => $coincideNombrePaut($elemento, ['cable']))
        ->values();
    $catalogoEncoderPaut = collect()
        ->concat($idsGeneral_EyCs_Equipos ?? [])
        ->concat($idsGeneral_EyCs_Accesorios ?? [])
        ->unique('idGeneral_EyC')
        ->filter(fn ($elemento) => $coincideNombrePaut($elemento, ['encoder']))
        ->values();

    $bloquesPaut = [
        [
            'titulo' => 'Acoplante',
            'selector' => [
                'id' => 'ID_ACOPLANTE',
                'etiqueta' => 'Acoplante',
                'placeholder' => 'Seleccione un acoplante',
                'catalogo' => $catalogoAcoplantePaut,
                'marca' => 'ACOPLANTE',
                'serie' => '',
            ],
            'campos' => [
                ['ACOPLANTE', 'Marca', 6],
                ['TIPO_ACOPLANTE', 'Tipo', 6],
            ],
        ],
        [
            'titulo' => 'Cable',
            'selector' => [
                'id' => 'ID_CABLE',
                'etiqueta' => 'Cable',
                'placeholder' => 'Seleccione un cable',
                'catalogo' => $catalogoCablePaut,
                'marca' => '',
                'serie' => 'NS_CABLE',
            ],
            'campos' => [
                ['LONG_CAB', 'Longitud', 6],
                ['NS_CABLE', 'N.º de serie', 6],
            ],
        ],
        [
            'titulo' => 'Encoder 1',
            'selector' => [
                'id' => 'ID_ENCODER1',
                'etiqueta' => 'Encoder 1',
                'placeholder' => 'Seleccione el encoder 1',
                'catalogo' => $catalogoEncoderPaut,
                'marca' => 'MARCA_ENCODER1',
                'serie' => 'NS_ENCODER1',
            ],
            'campos' => [
                ['MARCA_ENCODER1', 'Marca', 6],
                ['NS_ENCODER1', 'N.º de serie', 6],
            ],
        ],
        [
            'titulo' => 'Encoder 2',
            'selector' => [
                'id' => 'ID_ENCODER2',
                'etiqueta' => 'Encoder 2',
                'placeholder' => 'Seleccione el encoder 2',
                'catalogo' => $catalogoEncoderPaut,
                'marca' => 'MARCA_ENCODER2',
                'serie' => 'NS_ENCODER2',
            ],
            'campos' => [
                ['MARCA_ENCODER2', 'Marca', 6],
                ['NS_ENCODER2', 'N.º de serie', 6],
            ],
        ],
        [
            'titulo' => 'Ángulo',
            'selector' => null,
            'campos' => [
                ['ANG_INI', 'Ángulo inicial', 6],
                ['ANG_FIN', 'Ángulo final', 6],
            ],
        ],
        [
            'titulo' => 'Datos del ensayo',
            'selector' => null,
            'campos' => [
                ['VELOCIDAD', 'Velocidad', 3],
                ['FILTRO', 'Filtro', 3],
                ['AREA_SCAN', 'Área de escaneo', 3],
                ['TIP_BARR', 'Tipo de barrido', 3],
                ['GANANCIA', 'Ganancia', 3],
                ['RECHAZO', 'Rechazo', 3],
                ['DIAMETRO', 'Diámetro', 3],
                ['ESPESOR', 'Espesor', 3],
                ['TEMP', 'Diferencia de temperatura entre pieza y patrón', 12],
            ],
        ],
    ];
@endphp
<style>
    .paut-bloque { margin-bottom: 14px; }
    .paut-bloque-titulo {
        padding: 6px 10px; margin-bottom: 10px; text-align: center;
        background: #d9d9d9; color: #1f2933; border-radius: 4px;
        font-weight: 700; font-size: 13px;
    }
    .paut-select-manifiesto { position: relative; width: 100%; }
    .paut-select-manifiesto .paut-select-oculto {
        position: absolute !important; width: 1px; height: 1px; margin: -1px; padding: 0;
        overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0;
    }
    .paut-select-boton {
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        width: 100%; min-height: 38px; padding: 6px 10px; text-align: left;
        background: #fff; border: 1px solid #ced4da; border-radius: 4px; color: #29465e;
        font-size: 13px; line-height: 1.25;
    }
    .paut-select-boton:hover { border-color: #89b8df; background: #f7fbff; }
    .paut-select-boton:focus-visible { outline: none; border-color: #80bdff; box-shadow: 0 0 0 .2rem #007bff40; }
    .paut-select-contenido { min-width: 0; overflow: hidden; }
    .paut-select-linea1 { display: block; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .paut-sin-seleccion .paut-select-linea1 { color: #6c7c8c; font-weight: 400; }
    .paut-select-flecha { flex: 0 0 auto; color: #4b6b86; transition: transform .15s; }
    .paut-abierto .paut-select-flecha { transform: rotate(180deg); }
    .paut-select-panel {
        position: fixed; z-index: 1090; max-height: 300px; overflow: auto;
        padding: 6px; background: #fff; border: 1px solid #cfdae6; border-radius: 9px;
        box-shadow: 0 14px 34px #1b35502b;
    }
    .paut-select-opcion {
        display: flex; align-items: flex-start; gap: 12px; width: 100%;
        padding: 9px 10px; border: 0; border-radius: 7px; background: transparent;
        text-align: left; color: #29465e;
    }
    .paut-select-opcion:hover, .paut-select-opcion.paut-activa { background: #eaf3ff; }
    .paut-select-opcion.paut-activa { box-shadow: inset 0 0 0 1px #1473bd; }
    .paut-opcion-cuerpo { min-width: 0; }
    .paut-opcion-cuerpo strong { display: block; font-size: 12.5px; font-weight: 600; color: #29465e; }
    .paut-opcion-cuerpo small { display: block; margin-top: 2px; font-size: 11.5px; color: #728396; overflow-wrap: anywhere; }
    .paut-opcion-vacia { color: #6c7c8c; font-size: 12.5px; }
    .paut-selector-fila { display: flex; justify-content: center; }
    .paut-selector-fila > .form-group { width: 100%; max-width: 520px; margin-bottom: .9rem; text-align: center; }
    .paut-selector-fila .paut-select-boton { position: relative; justify-content: center; padding-left: 34px; padding-right: 34px; text-align: center; }
    .paut-selector-fila .paut-select-linea1 { text-align: center; }
    .paut-selector-fila .paut-select-flecha { position: absolute; top: 50%; right: 10px; transform: translateY(-50%); }
    .paut-selector-fila .paut-abierto .paut-select-flecha { transform: translateY(-50%) rotate(180deg); }
</style>
@once
<script src="{{ asset('js/Reportes_SelectorManifiesto.js') }}?v={{ filemtime(public_path('js/Reportes_SelectorManifiesto.js')) }}"></script>
@endonce

<div class="col-12 mb-3">
    <div class="d-flex justify-content-center align-items-center p-2 bg-primary text-white rounded mb-2">Consumibles utilizados</div>

    @foreach($bloquesPaut as $bloquePaut)
        <div class="paut-bloque">
            <div class="paut-bloque-titulo">{{ $bloquePaut['titulo'] }}</div>

            @if($bloquePaut['selector'])
                @php
                    $selectorPaut = $bloquePaut['selector'];
                    $idSeleccionadoPaut = (string) old('Datos_Equipo.' . $selectorPaut['id'], $Datos_Equipo[$selectorPaut['id']] ?? '');
                @endphp
                <div class="paut-selector-fila">
                    <div class="form-group">
                        <label class="col-form-label" for="paut-selector-{{ $selectorPaut['id'] }}">{{ $selectorPaut['etiqueta'] }}</label>
                        <select id="paut-selector-{{ $selectorPaut['id'] }}" class="form-control paut-selector-manifiesto paut-selector-mejorado"
                            name="Datos_Equipo[{{ $selectorPaut['id'] }}]"
                            data-etiqueta="{{ $selectorPaut['etiqueta'] }}"
                            data-placeholder="{{ $selectorPaut['placeholder'] }}"
                            data-marca="{{ $selectorPaut['marca'] }}" data-serie="{{ $selectorPaut['serie'] }}">
                            <option value="">{{ $selectorPaut['placeholder'] }}</option>
                            @if($idSeleccionadoPaut !== '' && !$selectorPaut['catalogo']->contains('idGeneral_EyC', $idSeleccionadoPaut))
                                <option value="{{ $idSeleccionadoPaut }}" selected
                                    data-identificacion="{{ $idSeleccionadoPaut }}"
                                    data-nombre="Elemento guardado fuera del manifiesto actual"
                                    data-detalle="">Elemento guardado (fuera del manifiesto actual)</option>
                            @endif
                            @foreach($selectorPaut['catalogo'] as $elementoPaut)
                                @php
                                    $seriePaut = trim((string) ($elementoPaut->Serie ?? ''));
                                    $partesEtiquetaPaut = array_filter([
                                        trim((string) ($elementoPaut->No_economico ?? '')),
                                        trim((string) ($elementoPaut->Nombre_E_P_BP ?? '')),
                                        $seriePaut !== '' ? 'Serie: ' . $seriePaut : '',
                                    ], fn ($parte) => $parte !== '' && $parte !== '---');
                                    $detalleEtiquetaPaut = collect([
                                        trim((string) ($elementoPaut->Marca ?? '')),
                                        trim((string) ($elementoPaut->Modelo ?? '')),
                                        $seriePaut !== '' ? 'Serie: ' . $seriePaut : '',
                                    ])->filter(fn ($parte) => $parte !== '' && $parte !== '---')->implode(' · ');
                                @endphp
                                <option value="{{ $elementoPaut->idGeneral_EyC }}"
                                    data-marca="{{ $elementoPaut->Marca ?? '' }}" data-serie="{{ $elementoPaut->Serie ?? '' }}"
                                    data-identificacion="{{ $elementoPaut->No_economico ?? '' }}"
                                    data-nombre="{{ $elementoPaut->Nombre_E_P_BP ?? '' }}"
                                    data-detalle="{{ $detalleEtiquetaPaut }}"
                                    @selected((string) $elementoPaut->idGeneral_EyC === $idSeleccionadoPaut)>
                                    {{ implode('  |  ', $partesEtiquetaPaut) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            <div class="row">
                @foreach($bloquePaut['campos'] as [$clavePaut, $etiquetaPaut, $anchoPaut])
                    <div class="col-md-{{ $anchoPaut }}">
                        <div class="form-group">
                            <label class="col-form-label" for="paut-{{ $clavePaut }}">{{ $etiquetaPaut }}</label>
                            <input id="paut-{{ $clavePaut }}" type="text"
                                class="form-control inputForm @error('Datos_Equipo.' . $clavePaut) is-invalid @enderror"
                                name="Datos_Equipo[{{ $clavePaut }}]"
                                value="{{ old('Datos_Equipo.' . $clavePaut, $Datos_Equipo[$clavePaut] ?? '') }}">
                            @error('Datos_Equipo.' . $clavePaut)
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.paut-selector-manifiesto').forEach(function (selector) {
        selector.addEventListener('change', function () {
            const opcion = selector.selectedOptions[0];
            ['marca', 'serie'].forEach(function (campo) {
                const destino = selector.dataset[campo];
                if (!destino) return;
                const input = document.getElementById('paut-' + destino);
                if (input) input.value = opcion?.dataset[campo] || '';
            });
        });
    });
});
</script>

@break
@case('columnas-items')
@php
    $etiquetasColumnasPaut = [
        'No' => 'No.',
        'Item' => 'ITEM / identificación',
        'Id_aico' => 'Id. AICO',
        'MMN' => 'Marca / Modelo / No. Serie',
        'Colada' => 'Colada',
        'Trazabilidad' => 'Trazabilidad del cliente',
        'Isometrico' => 'Isométrico / Plano',
    ];
    $columnasGuardadasPaut = old('Datos_Equipo.COLUMNAS_ITEMS_PAUT', $Datos_Equipo['COLUMNAS_ITEMS_PAUT'] ?? array_keys($etiquetasColumnasPaut));
    if (!is_array($columnasGuardadasPaut)) $columnasGuardadasPaut = array_keys($etiquetasColumnasPaut);
@endphp
<fieldset class="mb-3">
    <legend class="h6">Campos que aplican a los ítems</legend>
    <small class="d-block mb-2">Desmarcar una columna la oculta sin borrar sus datos.</small>
    @foreach($etiquetasColumnasPaut as $claveColumnaPaut => $etiquetaColumnaPaut)
        <label class="mr-3">
            <input type="checkbox" class="paut-columna-item"
                name="Datos_Equipo[COLUMNAS_ITEMS_PAUT][]"
                value="{{ $claveColumnaPaut }}" data-columna="{{ $loop->index + 1 }}"
                @checked(in_array($claveColumnaPaut, $columnasGuardadasPaut, true))>
            {{ $etiquetaColumnaPaut }}
        </label>
    @endforeach
</fieldset>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabla = document.getElementById('pt-items-tabla');
    const controles = document.querySelectorAll('.paut-columna-item');
    if (!tabla) return;
    const estilo = document.createElement('style');
    document.head.appendChild(estilo);
    function actualizarColumnas() {
        estilo.textContent = Array.from(controles)
            .filter(control => !control.checked)
            .map(control => '#pt-items-tabla tr > :nth-child(' + control.dataset.columna + ') { display: none; }')
            .join('\n');
    }
    controles.forEach(control => control.addEventListener('change', actualizarColumnas));
    actualizarColumnas();
});
</script>

@break
@endswitch

