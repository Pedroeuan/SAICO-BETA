{{--
    Inicializa el selector de referencias mecánicas para Crear y Editar del 04_02 y 04_03.
    referenciasFormId identifica el formulario; los nombres terminados en 0402 se conservan
    porque son el contrato compartido con JavaScript y los controladores.
    old() recupera la selección del técnico cuando el formulario vuelve por validación.
--}}
@php
    // Prioriza el intento de captura anterior; al editar, recupera el modo guardado del reporte.
    // En modo automatico se seleccionan filas del catalogo; en manual se escriben sus valores.
    $modoReferencias = old('Modo_Referencias_0402', $Datos_Equipo['MODO_REFERENCIAS_0402'] ?? 'automatico');
    // Solo entrega filas al editor manual cuando ese era el modo del reporte almacenado.
    $referenciasManuales = ($Datos_Equipo['MODO_REFERENCIAS_0402'] ?? '') === 'manual' ? ($Datos_Equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] ?? []) : [];
    // Conserva la referencia de reportes 04_03 creados antes del selector múltiple.
    if (($referenciasFormId ?? '') === 'FOR-PIMP-04_03' && !array_key_exists('NORMAS_REFERENCIA_COINCIDENCIAS', $Datos_Equipo ?? []) && !empty($Datos_Equipo['NORMA_REFERENCIA'])) {
        $modoReferencias = old('Modo_Referencias_0402', 'manual');
        $referenciasManuales = [[
            'norma' => $Datos_Equipo['NORMA_REFERENCIA'], 'dureza_max' => $Datos_Equipo['DUREZA_BRINELL_MAX'] ?? '',
            'tension_min' => $Datos_Equipo['RESISTENCIA_TENSION_MIN'] ?? '', 'cedencia_min' => $Datos_Equipo['RESISTENCIA_CEDENCIA_ESPECIFICADA'] ?? '',
            'tension_max' => $Datos_Equipo['RESISTENCIA_TENSION_MAX'] ?? '',
        ]];
    }
    // La clave "id de norma:fila" distingue grados o variantes de una misma norma.
    // Descarta referencias sin identificadores de catalogo y conserva el orden seleccionado.
    $referenciasSeleccionadas = ($Datos_Equipo['MODO_REFERENCIAS_0402'] ?? '') !== 'manual'
        ? array_values(array_map(fn ($fila) => $fila['idnormas_im'].':'.$fila['fila'], array_filter($Datos_Equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] ?? [], fn ($fila) => isset($fila['idnormas_im'], $fila['fila'])))) : [];
@endphp
@php
    // Restaura por separado la escala de dureza y la variante de composicion de cada referencia.
    // Ambos mapas usan la misma clave que las tarjetas seleccionadas en JavaScript.
    $escalasReferencias = [];
    $composicionesReferencias = [];
    $coloresReferencias = [];
    $paletaHistorica0402 = ($referenciasFormId ?? 'FOR-PIMP-04_02') === 'FOR-PIMP-04_02'
        ? ['#c62828', '#1565c0', '#111111', '#6a1b9a', '#2e7d32', '#ad5700']
        : ['#111111', '#1565c0', '#c62828', '#6a1b9a', '#2e7d32', '#ad5700'];
    $etiquetasNormasPdf = old('ETIQUETAS_REFERENCIAS_0402_JSON') ? (json_decode(old('ETIQUETAS_REFERENCIAS_0402_JSON'), true) ?: []) : [];
    foreach (($Datos_Equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] ?? []) as $indiceReferencia => $referencia) {
        if (isset($referencia['idnormas_im'], $referencia['fila'])) $escalasReferencias[$referencia['idnormas_im'].':'.$referencia['fila']] = $referencia['escala_dureza'] ?? '';
        if (isset($referencia['idnormas_im'], $referencia['fila'])) $composicionesReferencias[$referencia['idnormas_im'].':'.$referencia['fila']] = $referencia['composicion_seleccionada']['configuracion'] ?? '';
        if (isset($referencia['idnormas_im'], $referencia['fila'])) {
            $claveColor = $referencia['idnormas_im'].':'.$referencia['fila'];
            $coloresReferencias[$claveColor] = $referencia['color_referencia'] ?? $paletaHistorica0402[$indiceReferencia % count($paletaHistorica0402)];
        }
        $claveEtiqueta = isset($referencia['idnormas_im'], $referencia['fila']) ? $referencia['idnormas_im'].':'.$referencia['fila'] : 'manual:'.$indiceReferencia;
        if (!array_key_exists($claveEtiqueta, $etiquetasNormasPdf) && !empty($referencia['etiqueta_pdf'])) $etiquetasNormasPdf[$claveEtiqueta] = $referencia['etiqueta_pdf'];
    }
    if (($referenciasFormId ?? 'FOR-PIMP-04_02') === 'FOR-PIMP-04_02' && ($Datos_Equipo['MODO_REFERENCIAS_0402'] ?? '') === 'manual') {
        foreach ($referenciasManuales as $indiceManual => &$referenciaManual) {
            if (empty($referenciaManual['color_referencia'])) $referenciaManual['color_referencia'] = $paletaHistorica0402[$indiceManual % count($paletaHistorica0402)];
        }
        unset($referenciaManual);
    }
@endphp
{{--
    Datos iniciales que lee referencias-mecanicas-0402.js para reconstruir la interfaz.
    old() conserva tambien las escalas, composiciones y selecciones tras un error de validacion.
    "filas" y "seleccion" pueden llegar como cadenas JSON desde sus campos ocultos;
    el JavaScript se encarga de interpretarlas. Las opciones JSON_HEX protegen el bloque
    script cuando los nombres o valores contienen caracteres especiales de HTML.
--}}
<script type="application/json" id="referencias-manuales-0402-inicial">{!! json_encode(['composiciones' => old('Composiciones_Referencias_0402', $composicionesReferencias), 'escalas' => old('Escalas_Referencias_0402', $escalasReferencias), 'colores' => old('Colores_Referencias_0402', $coloresReferencias), 'etiquetasNormasPdf' => $etiquetasNormasPdf, 'modo' => $modoReferencias, 'filas' => old('Referencias_Manuales_0402', json_encode($referenciasManuales)), 'seleccion' => old('Referencias_Seleccionadas_0402', json_encode($referenciasSeleccionadas)), 'separarMtr' => old('Datos_Equipo.SEPARAR_NORMA_MTR', $Datos_Equipo['SEPARAR_NORMA_MTR'] ?? false), 'etiquetaMtrPdf' => old('Datos_Equipo.ETIQUETA_MTR_PDF', $Datos_Equipo['ETIQUETA_MTR_PDF'] ?? 'MTR'), 'etiquetaNormaPdf' => old('Datos_Equipo.ETIQUETA_NORMA_PDF', $Datos_Equipo['ETIQUETA_NORMA_PDF'] ?? 'Norma'), 'mtr' => old('Datos_Equipo.MTR_REFERENCIA', $Datos_Equipo['MTR_REFERENCIA'] ?? ''), 'normaSplit' => old('Datos_Equipo.NORMA_REFERENCIA_SPLIT', $Datos_Equipo['NORMA_REFERENCIA_SPLIT'] ?? '')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@if(in_array(($referenciasFormId ?? 'FOR-PIMP-04_02'), ['FOR-PIMP-04_02', 'FOR-PIMP-04_03'], true))
    {{-- A370 es un metodo de conversion, separado del catalogo de composicion y limites del material. --}}
    @php
    $configConversionA370 = [
        'tabla' => \App\Services\ReferenciasMecanicasIM::A370_TABLA3,
        'interceptoCedencia' => \App\Services\ReferenciasMecanicasIM::CEDENCIA_INTERCEPTO,
        'pendienteCedencia' => \App\Services\ReferenciasMecanicasIM::CEDENCIA_PENDIENTE,
        'factorTensionBaja' => \App\Services\ReferenciasMecanicasIM::FACTOR_TENSION_100_115_PSI,
        'metodo' => old('Datos_Equipo.METODO_CALCULO_DUREZA', $Datos_Equipo['METODO_CALCULO_DUREZA'] ?? (!empty($Datos_Equipo) ? 'manual' : 'a370_tabla3')),
    ];
    @endphp
    <script type="application/json" data-conversion-a370>@json($configConversionA370)</script>
@endif
{{--
    Carga el modulo compartido y le entrega el formulario y las rutas de consulta y catalogo.
    __NORMA__ es el marcador que JavaScript sustituye por el ID al abrir la edicion de una norma.
    filemtime cambia la version de la URL al modificar el archivo, evitando usar una copia antigua.
--}}
<script src="{{ asset('js/referencias-mecanicas-0402.js') }}?v={{ filemtime(public_path('js/referencias-mecanicas-0402.js')) }}" data-form-id="{{ $referenciasFormId ?? 'FOR-PIMP-04_02' }}" data-coincidencias-url="{{ route('Reportes_FOR_PIMP_04_02.coincidencias_mecanicas') }}" data-crear-norma-url="{{ route('Normas_IM.Create') }}" data-editar-norma-url="{{ route('Normas_IM.Edit', ['id' => '__NORMA__']) }}"></script>
