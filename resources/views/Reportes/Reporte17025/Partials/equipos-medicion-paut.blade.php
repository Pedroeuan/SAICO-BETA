{{-- Equipos de medición utilizados: registros en campos con selector del manifiesto. --}}
{{-- El usuario puede seleccionar un equipo del manifiesto o capturar sus datos manualmente. --}}
@php
    // Usa el mismo catálogo que las condiciones PAUT para que los equipos
    // disponibles sean idénticos en ambas secciones.
    $equiposMedicionPaut = collect()
        ->concat($idsGeneral_EyCs_Equipos ?? [])
        ->concat($idsGeneral_EyCs_Accesorios ?? [])
        ->concat($idsGeneral_EyCs_Herramientas ?? [])
        ->concat($idsGeneral_EyCs_BlockyProbeta ?? [])
        ->unique('idGeneral_EyC');
    $certificadosEquiposPaut = \App\Models\EquiposyConsumibles\certificados::whereIn('idGeneral_EyC', $equiposMedicionPaut->pluck('idGeneral_EyC'))->get()->keyBy('idGeneral_EyC');
    $catalogoEquiposPaut = $equiposMedicionPaut->map(fn ($equipo) => [
        'ID' => (string) $equipo->idGeneral_EyC,
        'DESCRIPCION' => (string) ($equipo->No_economico ?? ''),
        'NOMBRE' => (string) ($equipo->Nombre_E_P_BP ?? ''),
        'MARCA' => (string) ($equipo->Marca ?? ''),
        'MODELO' => (string) ($equipo->Modelo ?? ''),
        'NO_SERIE' => (string) ($equipo->Serie ?? ''),
        'NO_CERTIFICADO' => (string) ($certificadosEquiposPaut->get($equipo->idGeneral_EyC)?->No_certificado ?? ''),
    ])->sortBy('NOMBRE')->values();
    $controladorEquiposMedicionPaut = $controladorEquiposMedicionPaut ?? \App\Http\Controllers\Reporte\Reporte17025\F_SGLE_708_04_PAUTController::class;
    $filasEquiposPaut = old('Datos_Equipo') !== null
        ? old('Datos_Equipo.EQUIPOS_MEDICION', [])
        : (isset($Datos_Equipo['EQUIPOS_MEDICION'])
            ? (array) $Datos_Equipo['EQUIPOS_MEDICION']
            : array_merge(...$controladorEquiposMedicionPaut::paginasEquiposMedicionPt($Datos_Equipo ?? [])));
    if (!is_array($filasEquiposPaut)) $filasEquiposPaut = [];
@endphp
{{-- Estilos exclusivos de los selectores y tarjetas de equipos PAUT. --}}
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

<div class="col-12 mb-3 paut-equipos-medicion" id="paut-equipos-medicion"
    data-filas="{{ json_encode(array_values($filasEquiposPaut), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) }}">
    <div class="d-flex justify-content-center align-items-center p-2 bg-primary text-white rounded mb-2">EQUIPOS DE MEDICIÓN UTILIZADOS</div>
    @if($catalogoEquiposPaut->isEmpty())
        <div class="text-muted small mb-2">No hay equipos disponibles en el manifiesto.</div>
    @endif
    <div class="paut-equipos-lista"></div>
    <button type="button" class="btn btn-success paut-agregar-equipo">Agregar registro</button>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const contenedor = document.getElementById('paut-equipos-medicion');
    if (!contenedor) return;

    const catalogo = @json($catalogoEquiposPaut);
    const lista = contenedor.querySelector('.paut-equipos-lista');
    let siguiente = 0;

    function detalleEquipo(e) {
        return [e.MARCA, e.MODELO, e.NO_SERIE ? `Serie: ${e.NO_SERIE}` : ''].filter(Boolean).join(' · ');
    }
    function etiquetaEquipo(e) {
        const serie = e.NO_SERIE ? `Serie: ${e.NO_SERIE}` : '';
        return [e.DESCRIPCION, e.NOMBRE, serie].filter(Boolean).join('  |  ');
    }
    function crearSelector(indice, datos, alCambiar) {
        const select = document.createElement('select');
        select.className = 'form-control paut-select-equipo paut-selector-mejorado';
        select.required = false;
        select.name = `Datos_Equipo[EQUIPOS_MEDICION][${indice}][ID]`;
        select.dataset.etiqueta = 'Seleccionar equipo';
        select.dataset.placeholder = 'Seleccione un equipo';
        select.add(new Option('Seleccione un equipo', ''));
        catalogo.forEach(function (e) {
            const opcion = new Option(etiquetaEquipo(e), e.ID);
            opcion.dataset.identificacion = e.DESCRIPCION || '';
            opcion.dataset.nombre = e.NOMBRE || '';
            opcion.dataset.detalle = detalleEquipo(e);
            select.add(opcion);
        });
        if (datos.ID && !catalogo.some(e => e.ID === String(datos.ID))) {
            const guardada = new Option((datos.NOMBRE || datos.DESCRIPCION || 'Equipo guardado') + ' (fuera del manifiesto actual)', datos.ID);
            guardada.dataset.identificacion = datos.DESCRIPCION || '';
            guardada.dataset.nombre = datos.NOMBRE || 'Equipo guardado (fuera del manifiesto actual)';
            guardada.dataset.detalle = [datos.MARCA, datos.MODELO, datos.NO_SERIE ? `Serie: ${datos.NO_SERIE}` : ''].filter(Boolean).join(' · ');
            select.add(guardada);
        }
        select.value = datos.ID || '';
        select.addEventListener('change', function () {
            alCambiar(catalogo.find(e => e.ID === select.value) || null);
        });
        return select;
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
        input.maxLength = 2000;
        input.value = valor ?? '';
        return input;
    }
    function renumerar() {
        Array.from(lista.querySelectorAll('.paut-registro')).forEach(function (registro, posicion) {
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
        eliminar.setAttribute('aria-label', 'Eliminar equipo');
        eliminar.addEventListener('click', function () { registro.remove(); renumerar(); });
        cabecera.append(numero, eliminar);

        const cuerpo = document.createElement('div');
        cuerpo.className = 'card-body p-3';
        const fila = document.createElement('div');
        fila.className = 'row';

        const entradas = {};
        const campos = [
            ['DESCRIPCION', 'Descripción', 3],
            ['NO_CERTIFICADO', 'N.º de certificado', 3],
            ['MARCA', 'Marca', 3],
            ['MODELO', 'Modelo', 3],
            ['NO_SERIE', 'N.º de serie', 3],
            ['REFERENCIA', 'Referencia', 3],
            ['TRAZABILIDA', 'Trazabilidad', 3],
        ];
        campos.forEach(function ([nombre, etiqueta, ancho]) {
            const input = entrada(`Datos_Equipo[EQUIPOS_MEDICION][${indice}][${nombre}]`, datos[nombre] ?? '');
            input.dataset.campo = nombre;
            entradas[nombre] = input;
            fila.append(grupoCampo(etiqueta, input, ancho));
        });

        const selector = crearSelector(indice, datos, function (equipo) {
            ['DESCRIPCION', 'MARCA', 'MODELO', 'NO_SERIE', 'NO_CERTIFICADO'].forEach(function (campo) {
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
        labelSelector.textContent = 'Equipo';
        grupoSelector.append(labelSelector, contenedorSelector);
        filaSelector.append(grupoSelector);

        cuerpo.append(filaSelector, fila);
        registro.append(cabecera, cuerpo);
        lista.append(registro);
        if (window.pautInicializarSelectores) window.pautInicializarSelectores(registro);
        renumerar();
    }

    JSON.parse(contenedor.dataset.filas).forEach(agregar);
    if (!lista.children.length) agregar();
    contenedor.querySelector('.paut-agregar-equipo').addEventListener('click', function () { agregar(); });

    // No enviar registros sin equipo seleccionado.
    const formulario = contenedor.closest('form');
    if (formulario) {
        formulario.addEventListener('submit', function () {
            lista.querySelectorAll('.paut-registro').forEach(function (registro) {
                const selector = registro.querySelector('select[name$="[ID]"]');
                const tieneDatosManuales = Array.from(registro.querySelectorAll('input[name*="[DESCRIPCION]"], input[name*="[MARCA]"], input[name*="[MODELO]"], input[name*="[NO_SERIE]"], input[name*="[NO_CERTIFICADO]"], input[name*="[TRAZABILIDA]"], input[name*="[REFERENCIA]"]'))
                    .some(input => input.value.trim() !== '');
                if ((!selector || !selector.value) && !tieneDatosManuales) registro.remove();
            });
        }, true);
    }
});
</script>
