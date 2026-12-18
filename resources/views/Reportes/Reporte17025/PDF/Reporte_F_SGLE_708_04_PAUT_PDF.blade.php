{{-- Preparación de datos y funciones del documento --}}
@php
    /* Referencia: F-SGLE-708-04 (PAUT) VER. 0 */
    $g = $Detalles_Generales ?? [];
    $d = $Datos_Equipo ?? [];
    $soloFotosPt = $soloFotosPt ?? false;

    // Compatibilidad con llamadas que renderizan la plantilla directamente.
    if (!$soloFotosPt && !isset($paginasTextoHoja2Pt)) {
        $paginasTextoHoja2Pt = \App\Http\Controllers\Reporte\Reporte17025\F_SGLE_708_02_PTController::paginasTextoHoja2Pt($d);
        if (!$paginasTextoHoja2Pt[0]['conItems']) {
            $totalPaginasPt += count($paginasTextoHoja2Pt);
        }
    }

    $escPt = fn($v) => e(is_scalar($v) ? (string) $v : '');
    $textoPt = fn($v) => nl2br($escPt($v), false);
    $leyendaPt = fn($es, $en = '') => '<strong>' . $escPt($es) . '</strong>' . ($en !== '' ? '<br><em>' . $escPt($en) . '</em>' : '');
    $valorPt = fn($key) => $g[$key] ?? '';
    $fechaPt = function ($key) use ($g) {
        if (empty($g[$key])) {
            return '';
        }
        try {
            return \Carbon\Carbon::parse($g[$key])->format('d/m/Y');
        } catch (\Throwable $e) {
            return $g[$key];
        }
    };

    // Configuración de título y estilo.
    $alineacionesPt = ['left', 'center', 'right'];
    $tamanoTituloPt = 11;
    $alineacionTituloPt = 'center';
    $tamanoEstiloPt = 6;
    $alineacionEstiloPt = 'center';

    // Medición y ajuste de texto.
    $metricasPt = app('dompdf')->getFontMetrics();
    $fuentePt = $metricasPt->getFont('Times-Roman', 'normal') ?: $metricasPt->getFont('serif', 'normal');
    $fuenteUnicodePt = $metricasPt->getFont('DejaVu Serif', 'normal');
    $fragmentosPt = fn($texto) => preg_split('/([^\x{0000}-\x{00FF}]+)/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    $esUnicodePt = fn($texto) => (bool) preg_match('/[^\x{0000}-\x{00FF}]/u', $texto);
    $anchoTextoPt = function ($texto, $tamano) use ($fragmentosPt, $esUnicodePt, $metricasPt, $fuentePt, $fuenteUnicodePt) {
        $ancho = 0;
        foreach ($fragmentosPt($texto) as $fragmento) {
            $ancho += $metricasPt->getTextWidth($fragmento, $esUnicodePt($fragmento) ? $fuenteUnicodePt : $fuentePt, $tamano);
        }
        return $ancho;
    };
    $textoFijoP1 = function ($valor, $ancho, $alto, $tamano = 6, $campo = 'Campo técnico') use ($fragmentosPt, $esUnicodePt, $anchoTextoPt) {
        $texto = is_scalar($valor) ? (string) $valor : '';
        if ($texto === '') {
            return '';
        }
        $lineas = [];
        foreach (explode("\n", str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $texto)) as $parrafo) {
            $linea = '';
            foreach (preg_split('/\s+/u', trim($parrafo)) as $palabra) {
                if ($palabra === '') {
                    continue;
                }
                $propuesta = $linea === '' ? $palabra : $linea . ' ' . $palabra;
                if ($anchoTextoPt($propuesta, $tamano) <= $ancho) {
                    $linea = $propuesta;
                    continue;
                }
                if ($linea !== '') {
                    $lineas[] = $linea;
                }
                $linea = '';
                // Solo dividir identificadores o palabras que no caben por sí solos.
                foreach (preg_split('//u', $palabra, -1, PREG_SPLIT_NO_EMPTY) as $caracter) {
                    if ($linea !== '' && $anchoTextoPt($linea . $caracter, $tamano) > $ancho) {
                        $lineas[] = $linea;
                        $linea = '';
                    }
                    $linea .= $caracter;
                }
            }
            $lineas[] = $linea;
        }
        if (count($lineas) * 6.48 > $alto + 0.01) {
            throw new \RuntimeException("El campo «{$campo}» no cabe en el espacio disponible del informe PAUT a 6 pt.");
        }
        $renderizarLinea = function ($linea) use ($fragmentosPt, $esUnicodePt) {
            $html = '';
            foreach ($fragmentosPt($linea) as $fragmento) {
                // Times-Roman no incluye estos caracteres; usar una fuente serif Unicode.
                $html .= $esUnicodePt($fragmento)
                    ? '<span style="font-family:DejaVu Serif, serif">' . e($fragmento) . '</span>'
                    : e($fragmento);
            }
            return $html;
        };
        return '<span class="texto-ajustado-p1">' . implode('<br>', array_map($renderizarLinea, $lineas)) . '</span>';
    };

    // Celdas de las tablas Condiciones, Transductores y Zapatas.
    $celdasPaut = function (array $fila, array $campos, $colspanPrimera = 1) use ($textoFijoP1) {
        $anchos = [76.6, 49, 58.2, 62.8, 123, 39.9, 58.2];
        $html = '';
        $i = 0;
        foreach ($campos as $clave => $nombre) {
            $colspan = $i === 0 && $colspanPrimera > 1 ? ' colspan="' . $colspanPrimera . '"' : '';
            $html .= '<td' . $colspan . '>' . $textoFijoP1($fila[$clave] ?? '', $anchos[$i++], 25, 6, $nombre) . '</td>';
        }
        return $html;
    };

    // Firmas, cabecera y pie.
    $firmaDatosPt = $Firmas_Reportes ?? [];
    $numeroFirmasPt = max(1, min(4, (int) ($firmaDatosPt['numFirmas'] ?? $numFirmas ?? 1)));
    $firmasPt = function () use ($numeroFirmasPt, $firmaDatosPt, $textoFijoP1) {
        $cuatro = $numeroFirmasPt === 4;
        $ancho = $cuatro ? 118 : 149;
        $campos = [
            ['NOMBRE_TECNICO', 'CARGO_TECNICO', 'Realizo'],
            ['NOMBRE_ENCARGADO', 'PUESTO_ENCARGADO', 'Vobo1'],
            ['NOMBRE_2DO_ENCARGADO', 'PUESTO_2DO_ENCARGADO', 'Vobo2'],
            ['NOMBRE_3RO_ENCARGADO', 'PUESTO_3RO_ENCARGADO', 'Vobo3'],
        ];
        $celda = fn($clave, $nombre) => $textoFijoP1($firmaDatosPt[$clave] ?? '', $ancho, 10, 6, $nombre);
        $html = '<table class="firmas-pt' . ($cuatro ? ' cuatro-firmas-pt' : '') . '"><tr>';
        foreach (array_slice($campos, 0, $numeroFirmasPt) as [$nombre, $cargo, $rol]) {
            $html .= '<td><div class="nombre-firma">' . $celda($nombre, 'Nombre de firma') . '</div><div class="espacio-firma"></div><strong>' . $celda($rol, 'Rol de firma') . '</strong><span>' . $celda($cargo, 'Cargo de firma') . '</span></td>';
        }
        return $html . '</tr></table>';
    };
    $marcaPt = '<img class="marca-agua" src="' . $recursosFormatoPt['marca'] . '">';
    $cabeceraPt = function ($pagina) use ($escPt, $g, &$totalPaginasPt, $recursosFormatoPt) {
        return '<div class="cabecera-pt"><img class="banda-superior" src="' . $recursosFormatoPt['superior'] . '"><img class="logo-aico" src="' . $recursosFormatoPt['aico'] . '"><div class="titulo-informe"><div>Informe de Ensayo</div><div><em>Testing report</em></div><div><span>Ensayo de ultrasonido con arreglo de fase</span></div><div class="titulo-subtitulo-ingles"><em>Ultrasonic testing using phase array instrument</em></div></div><img class="logo-ema" src="' . $recursosFormatoPt['ema'] . '"><div class="identificacion"><div class="codigo"><div class="numero-pagina-pt">Pág. ' . $pagina . ' de ' . $totalPaginasPt . '</div><span>F-SGLE-708-04 (PAUT)&nbsp;&nbsp;&nbsp;VER. 0</span></div><div class="numero-box"><div class="numero-label">No. de Informe:<br><em>Number of report:</em></div><div class="numero-informe">' . $escPt($g['No_Reporte'] ?? '') . '</div></div></div></div>';
    };
    $piePaginaPt = "Asesoría e Inspección en Construcción Costa Fuera S.C.
Calle 60 Núm. Exterior 75 entre Calle 33 A y Calle 60, Col. Fatima, C.P. 24110, Ciudad del Carmen, Campeche.
Teléfono: 938-197-8815     Whatsapp: 938 103 4445
Correo: Aclientes-Lab@aicosc.com / jorge.moo@aicosc.com
Documento Controlado, prohibida su reproducción parcial o total sin autorización. Propiedad de AICO, S.C., Documento Confidencial.";
    $piePt = fn() => '<div class="pie-pt">' . $textoPt($piePaginaPt) . '</div><img class="banda-inferior" src="' . $recursosFormatoPt['inferior'] . '">';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
<title>F-SGLE-708-04 (PAUT) — {{ $g['No_Reporte'] ?? '' }}</title>
<style>
    /* ===== Página y estructura general ===== */
    @page { size: letter portrait; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; font-family: "Times-Roman", "Times New Roman", serif; color: #000; font-size: 6pt; line-height: 1.08; }
    .hoja-pt {
        width: 612pt; height: 791.8pt; position: relative; page-break-after: always;
        /* Márgenes de la hoja */
        margin-top: -30pt; margin-right: -20pt; margin-bottom: -30pt; margin-left: -20pt;
    }
    .hoja-pt:last-child { page-break-after: auto; }
    .marca-agua { position: absolute; left: 95.1969pt; top: 173.8583pt; width: 445pt; height: 495pt; opacity: .05; z-index: -1; }
    .cuerpo-pt { position: absolute; left: 65.1969pt; top: 132.8583pt; width: 509.9527pt; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    td, th { padding: 2pt 3pt; vertical-align: middle; overflow-wrap: break-word; word-wrap: break-word; }
    th { font-weight: bold; }
    em { font-weight: normal; }

    /* ===== Cabecera ===== */
    .cabecera-pt { position: absolute; top: 53.8583pt; left: 65.1969pt; width: 509.9527pt; height: 74pt; overflow: visible; }
    .banda-superior { position: absolute; left: 0; top: 0; width: 100%; height: 13pt; }
    .logo-aico { position: absolute; left: 5pt; top: 17pt; width: 91pt; height: 39pt; object-fit: contain; }
    .logo-ema { position: absolute; right: 5pt; top: 22pt; width: 86pt; height: 29pt; object-fit: contain; }
    .titulo-informe { position: absolute; top: 15pt; left: 55pt; width: 390pt; white-space: nowrap; overflow: visible; color: #173b60; font-weight: bold; line-height: 1.03; }
    .titulo-informe em, .titulo-informe span { font-size: 9pt; }
    .titulo-subtitulo-ingles { display: block; width: 100%; white-space: nowrap; overflow: visible; font-size: 9pt; line-height: 1.08; }
    .identificacion { position: absolute; left: 0; top: 57pt; width: 100%; height: 20pt; }
    .codigo { position: absolute; left: 0; top: 0; width: 61%; font-size: 6pt; line-height: 1.15; }
    .numero-pagina-pt { width: 71.33pt; text-align: center; }
    .numero-box { position: absolute; right: 0; top: 0; width: 39%; height: 20pt; background: #fff; }
    .numero-label { position: absolute; left: 0; top: 0; width: 60%; height: 100%; padding: 2pt 0; font-size: 6pt; font-weight: bold; text-align: right; line-height: 1.05; background: #fff; }
    .numero-informe { position: absolute; right: 0; top: 0; width: 38%; height: 100%; padding: 5pt 0 2pt; font-size: 6pt; text-align: left; background: #fff; }

    /* ===== Componentes comunes ===== */
    .seccion { background: #215d9a; color: #fff; border: .7pt solid #111; padding: 2pt; text-align: center; font-size: 6pt; font-weight: bold; line-height: 1.04; }
    .seccion em { font-weight: bold; }
    .pagina-uno-pt .seccion, .pagina-dos-pt .seccion { background-color: #255d98; padding: 2.2pt 1pt; line-height: 1.08; }
    .pagina-uno-pt .cuerpo-pt, .pagina-dos-pt .cuerpo-pt { line-height: 1.14; }
    .rejilla th, .rejilla td { border: .55pt solid #000; }
    .rejilla th { background: #d9d9d9; padding: 2pt; }
    .rejilla td { height: 11.5pt; padding: 1.5pt 2pt; }
    .pagina-uno-pt .rejilla tr, .pagina-dos-pt .rejilla tr { page-break-inside: avoid; }
    .texto-ajustado-p1 { display: block; white-space: pre; font-size: 6pt; line-height: 6.48pt; }
    .observaciones { border: .5pt solid #111; padding: 3pt; font-size: 6pt; text-align: center; }

    /* ===== Firmas y pie ===== */
    .firmas-pt { position: absolute; top: 686.8pt; left: 65.1969pt; width: 509.9527pt; }
    .firmas-pt td { width: 33.333%; padding: 0 10pt; vertical-align: top; }
    .cuatro-firmas-pt td { width: 25%; padding: 0 4pt; }
    .nombre-firma { position: relative; top: 6pt; height: 11pt; min-height: 11pt; margin-bottom: 0; font-size: 6pt; line-height: 1.1; }
    .espacio-firma { height: 2pt; border-bottom: .65pt solid #111; margin-bottom: 3pt; }
    .pie-pt { position: absolute; top: 731.8pt; left: 65.1969pt; width: 509.9527pt; text-align: center; font-size: 6pt; line-height: 1.15; }
    .banda-inferior { position: absolute; bottom: 10pt; left: 65.1969pt; width: 509.9527pt; height: 17pt; }

    /* ===== Página 1: bloques superiores ===== */
    .pagina-uno-pt .cuerpo-pt > .bloque-p12 { position: absolute; left: 0; width: 509.9527pt; border: .55pt solid #111; }
    .pagina-uno-pt .cuerpo-pt > .bloque-p12:nth-child(1) { top: 0; height: 115pt; }
    .pagina-uno-pt .cuerpo-pt > .bloque-p12:nth-child(2) { top: 118pt; width: 310pt; height: auto; min-height: 48pt; }
    .pagina-uno-pt .cuerpo-pt > .bloque-p12:nth-child(3) { left: 312pt; top: 118pt; width: 197.95pt; height: auto; min-height: 48pt; }

    /* ===== Página 1: tablas de datos generales ===== */
    .pagina-uno-pt .tabla-general-p12 th, .pagina-uno-pt .tabla-general-p12 td { padding: 1pt 2pt; vertical-align: middle; }
    .pagina-uno-pt .tabla-general-p12 th { font-weight: bold; line-height: 7pt; white-space: nowrap; }
    .pagina-uno-pt .tabla-general-p12 th .ingles-p12 { font-weight: normal; font-style: italic; }
    .pagina-uno-pt .tabla-general-p12 .valor-general-p12 { height: 15pt; border-bottom: 0; position: relative; }
    .pagina-uno-pt .tabla-general-p12 .valor-general-p12::after { content: ''; position: absolute; left: 2pt; right: 2pt; bottom: 3pt; border-bottom: .55pt solid #111; }
    .pagina-uno-pt .datos-cliente-derecha-p12 { padding: 0 !important; }
    .pagina-uno-pt .tabla-derecha-p12 { height: 40pt; }
    .pagina-uno-pt .tabla-derecha-p12 tr { height: 50%; }
    .pagina-uno-pt .tabla-derecha-p12 th { width: 52%; white-space: normal; }
    .pagina-uno-pt .tabla-derecha-p12 td { width: 48%; }

    /* ===== Página 1: secciones de filas variables ===== */
    .pagina-uno-pt .paut-flujo-p1 { position: absolute; left: 0; top: 170pt; width: 509.9527pt; }
    .pagina-uno-pt .paut-flujo-p1 > .bloque-p12 { width: 100%; margin: 0 0 1.8pt 0; page-break-inside: avoid; }
    .pagina-uno-pt .paut-flujo-p1 > .bloque-p12:last-child { margin-bottom: 0; }
    .pagina-uno-pt .paut-flujo-p1 .seccion { padding: 1.4pt 1pt; }
    .pagina-uno-pt .paut-flujo-p1 .rejilla th { padding: .8pt 2pt; }
    .pagina-uno-pt .paut-flujo-p1 .rejilla td { height: auto; min-height: 9pt; padding: .4pt 2pt; }
    .equipos-p12 .rejilla th { height: 20pt; }
    .encabezado-bilingue { font-weight: bold; }
    .encabezado-bilingue .ingles { font-weight: normal; font-style: italic; }
    .equipo-valor-fijo-p1 { line-height: 1.08; }
    .pagina-uno-pt .paut-flujo-p1 .tabla-general-p12 th { line-height: 6.3pt; padding: .4pt 2pt; }
    .pagina-uno-pt .paut-flujo-p1 .valor-general-p12 { height: auto; min-height: 11pt; }
    .paut-flujo-90 .texto-ajustado-p1 { font-size: 5.4pt; line-height: 5.83pt; }
    .paut-flujo-85 .texto-ajustado-p1 { font-size: 5.1pt; line-height: 5.51pt; }
    .paut-flujo-75 .texto-ajustado-p1 { font-size: 4.5pt; line-height: 4.86pt; }

    /* ===== Página 1: referencias y método ===== */
    .pagina-uno-pt .referencias-metodo-p12 .tabla-general-p12 { border: .55pt solid #111; border-collapse: separate; border-spacing: 0; }
    .pagina-uno-pt .referencias-metodo-p12 .tabla-general-p12 th,
    .pagina-uno-pt .referencias-metodo-p12 .tabla-general-p12 td { border: 0; }
    .pagina-uno-pt .referencias-metodo-p12 .tabla-general-p12 th { text-align: center !important; }
    .pagina-uno-pt .referencias-metodo-p12 .tabla-general-p12 .valor-general-p12 { border-bottom: .55pt solid #111 !important; }
    .pagina-uno-pt .referencias-metodo-p12 .valor-codigo-estandar-p12::after { display: none; }
    .pagina-uno-pt .referencias-metodo-p12 .linea-campo-p12 { display: block; padding-bottom: 2pt; border-bottom: .55pt solid #111; }

    /* ===== Página 2 ===== */
    .pagina-dos-pt .bloque-p12 { margin-bottom: 4pt; }
    .declaracion-abierta-p12, .adiciones-abiertas-p12 { border: .6pt solid #111; border-top: 0; font-size: 6pt; line-height: 1.13; }
    .declaracion-abierta-p12 { padding: 3pt 2pt; }
    .declaracion-abierta-p12 .texto-ajustado-p1 { line-height: 7.48pt; }
    .adiciones-abiertas-p12 { padding: 2pt; white-space: normal; overflow-wrap: break-word; }
    .items-p12 th { height: 26pt; padding: 2pt; }
    .pagina-dos-pt .items-p12 td { height: 12pt; min-height: 12pt; padding: 1pt 2pt; }
    .pagina-dos-pt .items-p12 tr { page-break-inside: avoid; }
    .pagina-dos-pt .paut-datos-ensayo-p12 { border: .45pt solid #555; width: 100%; padding-bottom: 0; margin-bottom: 6pt; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .seccion { border: 0; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla th,
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla td { border: .4pt solid #555; line-height: 6.2pt; padding: 1.5pt 1pt; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla .ingles { font-weight: normal; font-style: italic; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla .espacio-blanco-paut { border: 0 !important; background: #fff !important; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla tr:first-child th { border-top: 0; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla tr:last-child th,
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla tr:last-child td { border-bottom: 0; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla tr > :first-child { border-left: 0; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla tr > :last-child { border-right: 0; }
    .pagina-dos-pt .paut-datos-ensayo-p12 .rejilla .espacio-inferior-paut td { height: 25pt; border: 0 !important; background: #fff !important; }

    /* ===== Página 3: resultados ===== */
    .pagina-tres-pt .cuerpo-pt > .bloque { position: absolute; top: 0; width: 100%; }
    .pagina-tres-pt .resultados th,
    .pagina-tres-pt .resultados td { height: auto; line-height: 5.2pt; padding: .5pt; white-space: normal; overflow-wrap: break-word; }
    .pagina-tres-pt .resultados th { min-height: 12pt; }
    .pagina-tres-pt .resultados td { min-height: 7pt; overflow: hidden; }
    .resultados .texto-grupo { background: #f1f1f1; }
    .cuerpo-pt .rejilla .texto-grupo { font-weight: bold; }
    .pagina-tres-pt .resultados .texto-ajustado-p1 { max-width: 100%; white-space: pre-wrap; overflow-wrap: anywhere; word-break: break-word; overflow: hidden; }
    .pagina-tres-pt .resultados .resumen-resultados-pt th,
    .pagina-tres-pt .resultados .resumen-resultados-pt td { height: 8pt; padding: 0 2pt; }
    .pagina-tres-pt .resultados .resumen-resultados-pt .espacio-resumen-pt { border-color: #fff; }
    .pagina-tres-pt .resultados .resumen-resultados-pt th:first-of-type { border-left: .7pt solid #000; }
    .pagina-tres-pt .posterior-resultados-pt { position: absolute; top: 365pt; width: 100%; }
    .pagina-tres-pt .conformidad-resultados-pt { margin-top: 5pt; }
    .datos td { border: .45pt solid #111; }
    .datos .etiqueta { background: #d9d9d9; }

    /* ===== Fotografías ===== */
    .pagina-fotos-pt .fotografias { margin: 4pt 0; border-collapse: separate; border-spacing: 0; }
    .pagina-fotos-pt .fotografias td { width: 50%; border: 0; padding: 0 24pt 4pt 0; vertical-align: top; }
    .pagina-fotos-pt .fotografias td + td { padding: 0 0 4pt 24pt; }
    .pagina-fotos-pt .fotografias td.foto-celda-ancha { width: 100%; padding: 0 0 4pt; }
    .pagina-fotos-pt .fotografias .fila-imagen td { padding-bottom: 0; }
    .pagina-fotos-pt .fotografias .fila-rotulo td.foto-celda-ancha { padding: 0; }
    .pagina-fotos-pt .foto-marco { border: .55pt solid #111; }
    .pagina-fotos-pt .foto-marco img { max-width: 228pt; max-height: 148pt; object-fit: contain; }
    .pagina-fotos-pt .foto-marco img.foto-contenida { display: block; margin: 0 auto; position: relative; }
    .pagina-fotos-pt .fotografias td.foto-celda-ancha .foto-marco img { max-width: 468pt !important; }
    .contenido-rotulo { border: .55pt solid #111; border-top: 0; padding: 3pt 2pt; }
    .foto-comentario { font-size: 6pt; line-height: 1.08; }
    .pagina-fotos-pt .observaciones { height: 70pt; }
</style>
{{-- Configuración del usuario: debe ir al final para aplicar sobre lo anterior --}}
<style>
    .titulo-informe { font-size: {{ $tamanoTituloPt }}pt !important; text-align: {{ $alineacionTituloPt }} !important; }
    .hoja-pt { font-size: {{ $tamanoEstiloPt }}pt !important; }
    .hoja-pt table, .hoja-pt th, .hoja-pt td { font-size: {{ $tamanoEstiloPt }}pt !important; text-align: {{ $alineacionEstiloPt }} !important; }
    /* Los valores de las cuatro tablas técnicas se mantienen siempre en 6 pt. */
    .paut-flujo-p1 .tabla-tecnica-p12,
    .paut-flujo-p1 .tabla-tecnica-p12 th,
    .paut-flujo-p1 .tabla-tecnica-p12 td,
    .paut-flujo-p1 .tabla-tecnica-p12 .texto-ajustado-p1,
    .paut-flujo-p1 .tabla-tecnica-p12 .equipo-valor-fijo-p1 { font-size: 6pt !important; }
    .tabla-condiciones-p12 thead .grupo-encabezado-p12 th {
        background: #255d98; color: #fff; border: .55pt solid #000;
        padding: 2pt 1pt; text-align: center !important; font-weight: bold;
    }
    .pagina-uno-pt .tabla-general-p12 th { text-align: right !important; }
    .pagina-uno-pt .tabla-general-p12 td { text-align: center !important; }
</style>
</head>
<body>
    @php $paginaPt = 0; @endphp

    {{-- ===================== PÁGINA 1 ===================== --}}
    @foreach($paginasEquiposPt as $equiposPaginaPt)
        @php
            $paginaPt++;
            $filasFlujoPt = count($equiposPaginaPt)
                + count((array) ($d['CONDICIONES_PAUT'] ?? []))
                + count((array) ($d['TRANSDUCTORES_PAUT'] ?? []))
                + count((array) ($d['ZAPATAS_PAUT'] ?? []));
            $claseEscalaFlujoPt = match (true) {
                $filasFlujoPt > 18 => 'paut-flujo-75',
                $filasFlujoPt > 15 => 'paut-flujo-85',
                $filasFlujoPt > 13 => 'paut-flujo-90',
                default => '',
            };
        @endphp
        <div class="hoja-pt pagina-uno-pt">
            {!! $marcaPt !!}{!! $cabeceraPt($paginaPt) !!}
            <div class="cuerpo-pt">
                <section class="bloque-p12">
                    <div class="seccion">Datos del cliente <em>(Customer information)</em></div>
                    <table class="tabla-general-p12">
                        <tbody>
                            <tr>
                                <th style="width:11%;">Nombre:<br><span class="ingles-p12">Name:</span></th>
                                <td class="valor-general-p12" style="width:55%;">{{ $valorPt('Cliente') }}</td>
                                <td rowspan="5" colspan="2" class="datos-cliente-derecha-p12">
                                    <table class="tabla-derecha-p12">
                                        <tbody>
                                            <tr>
                                                <th>Contacto del cliente:<br><span class="ingles-p12">Customer's contact:</span></th>
                                                <td class="valor-general-p12">{{ $valorPt('Contacto') }}</td>
                                            </tr>
                                            <tr>
                                                <th>Trazabilidad del cliente:<br><span class="ingles-p12">Customer traceability:</span></th>
                                                <td class="valor-general-p12">{{ $valorPt('Trazabilidad') }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </td>
                            </tr>
                            @foreach([
                                ['Dirección:', 'Address:', 'Direccion'],
                                ['Orden de trabajo:', 'Work Order:', 'Orden_Trabajo'],
                                ['Proyecto:', 'Project:', 'Proyecto'],
                                ['Partida:', 'Entry:', 'Partida'],
                                ['Lugar de prueba:', 'Testing place:', 'Lugar'],
                            ] as [$es, $en, $clave])
                                <tr>
                                    <th>{{ $es }}<br><span class="ingles-p12">{{ $en }}</span></th>
                                    <td class="valor-general-p12">{{ $valorPt($clave) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
                <section class="bloque-p12">
                    <div class="seccion">Fechas <em>(Dates)</em></div>
                    <table class="tabla-general-p12">
                        <tbody>
                            <tr>
                                <th style="width:20%;">Fecha de recepción:<br><span class="ingles-p12">Reception date:</span></th>
                                <td class="valor-general-p12" style="width:30%;">{{ $fechaPt('Fecha_Recepcion') }}</td>
                                <th style="width:16%;">Fecha de ensayo:<br><span class="ingles-p12">Test date:</span></th>
                                <td class="valor-general-p12" style="width:34%;">{{ $fechaPt('Fecha_Ensayo') }}</td>
                            </tr>
                            <tr>
                                <th>Fecha de emisión:<br><span class="ingles-p12">Issue date:</span></th>
                                <td class="valor-general-p12">{{ $fechaPt('Fecha_Emision') }}</td>
                                <td colspan="2"></td>
                            </tr>
                        </tbody>
                    </table>
                </section>
                <section class="bloque-p12">
                    <div class="seccion">Datos AICO <em>(AICO information)</em></div>
                    <table class="tabla-general-p12">
                        <tbody>
                            <tr>
                                <th style="width:38%;">Contrato:<br><span class="ingles-p12">Contract:</span></th>
                                <td class="valor-general-p12" style="width:62%;">{{ $valorPt('Contrato') }}</td>
                            </tr>
                            <tr>
                                <th>Orden de trabajo AICO <br>(OT):<span class="ingles-p12">Work Order AICO:</span></th>
                                <td class="valor-general-p12">{{ $valorPt('OT_AICO') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <div class="paut-flujo-p1 {{ $claseEscalaFlujoPt }}">
                    <section class="bloque-p12 equipos-p12">
                        <div class="seccion">Equipos utilizados <em>(Instrument used)</em></div>
                        <table class="rejilla tabla-tecnica-p12">
                            @php
                                $controladorEquiposPt = \App\Http\Controllers\Reporte\Reporte17025\F_SGLE_708_04_PAUTController::class;
                                $camposEquiposPt = ['DESCRIPCION', 'MARCA', 'MODELO', 'NO_SERIE', 'TRAZABILIDA', 'REFERENCIA', 'NO_CERTIFICADO'];
                            @endphp
                            <thead>
                                <tr>
                                    @foreach([
                                        [16.2, 'Id', 'Id'],
                                        [10.8, 'Marca', 'Brand'],
                                        [12.6, 'Modelo', 'Model'],
                                        [13.5, 'No. de serie', 'Serial Number'],
                                        [25.3, 'Trazabilidad metrológica', 'Metrological traceability'],
                                        [9, 'Referencia', 'Reference'],
                                        [12.6, 'No. de certificado', 'Certificate number'],
                                    ] as [$ancho, $es, $en])
                                        <th class="encabezado-bilingue" style="width:{{ $ancho }}%">{{ $es }}<br><span class="ingles">{{ $en }}</span></th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($equiposPaginaPt as $equipoPaginaPt)
                                    <tr>
                                        @foreach($camposEquiposPt as $campoEquipoPt)
                                            <td><div class="equipo-valor-fijo-p1">{!! $textoFijoP1($equipoPaginaPt[$campoEquipoPt] ?? '', $controladorEquiposPt::anchoTextoEquipoPt($campoEquipoPt), PHP_INT_MAX, 6, 'Equipo: ' . $campoEquipoPt) !!}</div></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                    <section class="bloque-p12">
                        <table class="rejilla tabla-tecnica-p12 tabla-condiciones-p12">
                            <thead>
                                <tr class="grupo-encabezado-p12">
                                    <th colspan="6">Condiciones de la prueba <em>(Test conditions)</em></th>
                                    <th colspan="2">Lecturas obtenidas <em>(Readings obtained)</em></th>
                                </tr>
                                <tr>
                                    <th class="encabezado-bilingue" colspan="2" style="width:16.2%">Id. / Unidad de medida<br><span class="ingles">Id. / Unit of measure</span></th>
                                    @foreach([
                                        [10.8, 'Marca', 'Brand'],
                                        [12.6, 'Modelo', 'Model'],
                                        [13.5, 'No. de serie', 'Serial Number'],
                                        [25.3, 'No. de certificado', 'Certificate number'],
                                        [9, 'Inicial', 'Initial'],
                                        [12.6, 'Final', 'Final'],
                                    ] as [$ancho, $es, $en])
                                        <th class="encabezado-bilingue" style="width:{{ $ancho }}%">{{ $es }}<br><span class="ingles">{{ $en }}</span></th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach((array) ($d['CONDICIONES_PAUT'] ?? []) as $condicionPaut)
                                    @php
                                        $condicionPaut['ID'] = ($condicionPaut['IDENTIFICACION'] ?? '') . (($condicionPaut['UNIDAD'] ?? '') !== '' ? ' / ' . $condicionPaut['UNIDAD'] : '');
                                    @endphp
                                    <tr>{!! $celdasPaut($condicionPaut, ['ID' => 'Condición', 'MARCA' => 'Marca', 'MODELO' => 'Modelo', 'SERIE' => 'Serie', 'CERTIFICADO' => 'Certificado', 'INICIAL' => 'Inicial', 'FINAL' => 'Final'], 2) !!}</tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                    <section class="bloque-p12">
                        <div class="seccion">Características de los transductores <em>(Probes Characteristics)</em></div>
                        <table class="rejilla tabla-tecnica-p12">
                            <thead>
                                <tr>
                                    @foreach([
                                        [16.2, 'Marca', 'Brand'],
                                        [10.8, 'Modelo', 'Model'],
                                        [12.6, 'No. de serie', 'Serial Number'],
                                        [13.5, 'Frecuencia', 'Frequency / Hz'],
                                        [25.3, 'Cristales', 'Elements'],
                                        [9, 'Pitch', 'Paso /mm'],
                                        [12.6, 'Espacio entre elementos', 'Space between elements / mm'],
                                    ] as [$ancho, $es, $en])
                                        <th class="encabezado-bilingue" style="width:{{ $ancho }}%">{{ $es }}<br><span class="ingles">{{ $en }}</span></th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach((array) ($d['TRANSDUCTORES_PAUT'] ?? []) as $transductorPaut)
                                    <tr>{!! $celdasPaut($transductorPaut, ['MARCA' => 'Marca transductor', 'MODELO' => 'Modelo transductor', 'SERIE' => 'Serie transductor', 'FRECUENCIA' => 'Frecuencia', 'CRISTALES' => 'Cristales', 'PITCH' => 'Pitch', 'ESPACIO' => 'Espacio']) !!}</tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                    <section class="bloque-p12">
                        <div class="seccion">Datos de la zapata <em>(Wedge characteristics)</em></div>
                        <table class="rejilla tabla-tecnica-p12">
                            <thead>
                                <tr>
                                    @foreach([
                                        [16.2, 'Marca', 'Brand'],
                                        [10.8, 'No. de parte', 'Part number'],
                                        [12.6, 'Tipo de transductor', 'Probe type'],
                                        [13.5, 'Ángulo nominal refractado (en acero)', 'Nominal angle /°'],
                                        [25.3, 'Barrido recomendado', 'Recommended sweep /°'],
                                        [9, 'Altura medida', 'Height measured / mm'],
                                        [12.6, 'Ángulo medido', 'Angle measured / °'],
                                    ] as [$ancho, $es, $en])
                                        <th class="encabezado-bilingue" style="width:{{ $ancho }}%">{{ $es }}<br><span class="ingles">{{ $en }}</span></th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach((array) ($d['ZAPATAS_PAUT'] ?? []) as $zapataPaut)
                                    <tr>{!! $celdasPaut($zapataPaut, ['MARCA' => 'Marca zapata', 'PARTE' => 'Parte zapata', 'TIPO' => 'Tipo zapata', 'ANGULO_NOMINAL' => 'Ángulo nominal', 'BARRIDO' => 'Barrido', 'ALTURA' => 'Altura', 'ANGULO_MEDIDO' => 'Ángulo medido']) !!}</tr>
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                    <section class="bloque-p12 referencias-metodo-p12">
                        <div class="seccion">Referencias y Método <em>(References and method)</em></div>
                        <table class="tabla-general-p12">
                            <tbody>
                                <tr>
                                    <th style="width:18%;">Procedimiento:<br><span class="ingles-p12">Procedure:</span></th>
                                    <td class="valor-general-p12" colspan="3">{{ $valorPt('Procedimiento') }}</td>
                                </tr>
                                <tr>
                                    <th>Prueba utilizada:<br><span class="ingles-p12">Testing used:</span></th>
                                    <td class="valor-general-p12" style="width:43%;">{{ $valorPt('Ensayo_realizado') }}</td>
                                    <th style="width:18%;">Criterio de aceptación:<br><span class="ingles-p12">Acceptance criteria:</span></th>
                                    <td class="valor-general-p12" style="width:21%;">{{ $valorPt('Criterio_aceptacion') }}</td>
                                </tr>
                                <tr>
                                    <th>Código y/o estándar utilizado:<br><span class="ingles-p12">Code and/or standard used:</span></th>
                                    <td class="valor-general-p12 valor-codigo-estandar-p12" style="width:43%;">
                                        <span class="linea-campo-p12">{{ $valorPt('Codigo_estandar') }}</span>
                                    </td>
                                    <td colspan="2"></td>
                                </tr>
                            </tbody>
                        </table>
                    </section>
                </div>
            </div>
            {!! $firmasPt() !!}{!! $piePt() !!}
        </div>
    @endforeach

    {{-- ===================== PÁGINA 2 ===================== --}}
    @php
        $hojas2Pt = [];
        if (!$paginasTextoHoja2Pt[0]['conItems']) {
            foreach ($paginasTextoHoja2Pt as $textoPaginaPt) {
                $hojas2Pt[] = ['texto' => $textoPaginaPt, 'items' => null];
            }
        }
        foreach ($paginasItemsPt as $itemsPaginaPt) {
            $hojas2Pt[] = ['items' => $itemsPaginaPt, 'texto' => $paginasTextoHoja2Pt[0]['conItems'] ? $paginasTextoHoja2Pt[0] : []];
        }
        $noItemPt = 0;
        $anchosItemPt = ['No' => 6, 'Item' => 19, 'Id_aico' => 14, 'MMN' => 17, 'Colada' => 12, 'Trazabilidad' => 18, 'Isometrico' => 14];
    @endphp
    @foreach($hojas2Pt as $hoja2Pt)
        @php
            $paginaPt++;
            $textoPaginaPt = $hoja2Pt['texto'];
            $itemsPaginaPt = $hoja2Pt['items'];
        @endphp
        <div class="hoja-pt pagina-dos-pt">
            {!! $marcaPt !!}{!! $cabeceraPt($paginaPt) !!}
            <div class="cuerpo-pt">
                @if(array_key_exists('declaracion', $textoPaginaPt))
                    <section class="bloque-p12">
                        <div class="seccion">Declaración de los resultados <em>(Statement of results)</em></div>
                        <div class="declaracion-abierta-p12">{!! $textoFijoP1($textoPaginaPt['declaracion'], 498, PHP_INT_MAX, 6) !!}</div>
                    </section>
                @endif
                @if(array_key_exists('adiciones', $textoPaginaPt))
                    <section class="bloque-p12">
                        <div class="seccion">Adiciones, desviaciones o exclusiones del método <em>(Additions, deviations or exclusions of the method)</em></div>
                        <div class="adiciones-abiertas-p12">{!! $textoFijoP1($textoPaginaPt['adiciones'], 498, PHP_INT_MAX, 6) !!}</div>
                    </section>
                @endif
                @if(is_array($itemsPaginaPt))
                    <section class="bloque-p12 items-p12">
                        <div class="seccion">Datos del/los Item/s a Inspeccionar <em>(information about of item to testing)</em></div>
                        <table class="rejilla">
                            <thead>
                                <tr>
                                    <th style="width:6%">No.<br><em>Number</em></th>
                                    <th style="width:19%">ITEM / identificación</th>
                                    <th style="width:14%">Id. AICO</th>
                                    <th style="width:17%">Marca / Modelo / No. Serie<br><em>Brand/Model/Serial Number</em></th>
                                    <th style="width:12%">Colada<br><em>Heat id</em></th>
                                    <th style="width:18%">Trazabilidad del cliente<br><em>Customer traceability</em></th>
                                    <th style="width:14%">Isométrico / Plano<br><em>(Isometric / Drawing)</em></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($itemsPaginaPt as $filaItemPt)
                                    @if(is_array($filaItemPt))
                                        @php $noItemPt++; @endphp
                                        <tr>
                                            @foreach($anchosItemPt as $campoItemPt => $porcentajeItemPt)
                                                <td>{!! $textoFijoP1($filaItemPt[$campoItemPt] ?? ($campoItemPt === 'No' ? $noItemPt : ''), 509.9527 * $porcentajeItemPt / 100 - 5, $campoItemPt === 'Item' ? PHP_INT_MAX : 9, 6, 'Ítem ' . $noItemPt . ': ' . $campoItemPt) !!}</td>
                                            @endforeach
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </section>
                    <section class="bloque-p12 paut-datos-ensayo-p12" data-fin-hoja2-pt="1">
                        <div class="seccion">Consumibles utilizados <em>(Consumables used)</em></div>
                        <table class="rejilla">
                            <thead>
                                <tr>
                                    <th colspan="2">Acoplante</th>
                                    <th colspan="2">Cable</th>
                                    <th colspan="2">Encoder 1</th>
                                    <th colspan="2">Encoder 2</th>
                                    <th colspan="2">Ángulo</th>
                                    <th colspan="4">Datos de ensayo</th>
                                </tr>
                                <tr>
                                    @foreach([
                                        ['Marca', 'Brand'], ['Tipo', 'Type'], ['Longitud', 'Length'], ['N/S', 'S/N'],
                                        ['Marca', 'Brand'], ['N/S', 'S/N'], ['Marca', 'Brand'], ['N/S', 'S/N'],
                                        ['Inicio', 'Start'], ['Final', 'Final'], ['Velocidad', 'Speed'], ['Filtro', 'Filter'],
                                    ] as [$es, $en])
                                        <th>{{ $es }}<br><span class="ingles">{{ $en }}</span></th>
                                    @endforeach
                                    <th>Área de escaneo</th>
                                    <th>Tipo de barrido</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    @foreach(['ACOPLANTE', 'TIPO_ACOPLANTE', 'LONG_CAB', 'NS_CABLE', 'MARCA_ENCODER1', 'NS_ENCODER1', 'MARCA_ENCODER2', 'NS_ENCODER2', 'ANG_INI', 'ANG_FIN', 'VELOCIDAD', 'FILTRO', 'AREA_SCAN', 'TIP_BARR'] as $campoEnsayoPt)
                                        <td>{{ $d[$campoEnsayoPt] ?? '' }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <th colspan="2">Ganancia<br><span class="ingles">Gain</span></th>
                                    <td colspan="2">{{ $d['GANANCIA'] ?? '' }}</td>
                                    <th colspan="2">Diámetro<br><span class="ingles">Diameter</span></th>
                                    <td colspan="2">{{ $d['DIAMETRO'] ?? '' }}</td>
                                    <td class="espacio-blanco-paut" colspan="6"></td>
                                </tr>
                                <tr>
                                    <th colspan="2">Rechazo<br><span class="ingles">Rejection</span></th>
                                    <td colspan="2">{{ $d['RECHAZO'] ?? '' }}</td>
                                    <th colspan="2">Espesor<br><span class="ingles">Thickness</span></th>
                                    <td colspan="2">{{ $d['ESPESOR'] ?? '' }}</td>
                                    <td class="espacio-blanco-paut"></td>
                                    <th colspan="3">Diferencia entre la temperatura de la pieza a ensayo y el patrón para la estandarización</th>
                                    <td colspan="2">{{ $d['TEMP'] ?? '' }}</td>
                                </tr>
                                <tr class="espacio-inferior-paut">
                                    <td colspan="14"></td>
                                </tr>
                            </tbody>
                        </table>
                    </section>
                @endif
            </div>
            {!! $firmasPt() !!}{!! $piePt() !!}
        </div>
    @endforeach

    {{-- ===================== PÁGINA 3: RESULTADOS ===================== --}}
    @php
        $noResultadoPt = 0;
        $anchosResultadoPt = ['No' => 3, 'item' => 8, 'no_junta' => 4, 'no_indicacion' => 5.5, 'tipo_indicacion' => 5.5, 'largo' => 5, 'ancho' => 5, 'altura' => 5, 'X' => 5, 'Y' => 5, 'Pro' => 5.5, 'PA' => 5.5, 'SA' => 5.5, 'Tmin' => 5.5, 'declaracion' => 13.5, 'escaneo' => 13.5];
        $configCombinacionPt = $d['TABLA_COMBINACION_CONFIG'] ?? [];
        $configCombinacionPt = collect(is_string($configCombinacionPt) ? (json_decode($configCombinacionPt, true) ?: []) : (array) $configCombinacionPt);
    @endphp
    @foreach($paginasResultadosPt as $resultadosPaginaPt)
        @php
            $paginaPt++;
            $observacionesResultadosPt = $textoFijoP1($d['Observaciones'] ?? '', 498, PHP_INT_MAX, 6, 'Observaciones de resultados');
            $criterioConformidadPt = $textoFijoP1($d['Criterio_Acpt'] ?? '', 375, PHP_INT_MAX, 6, 'Criterio de aceptación de conformidad');
            $referenciaConformidadPt = $textoFijoP1($d['Valores_referencia'] ?? '', 375, PHP_INT_MAX, 6, 'Valores de referencia de conformidad');
            $lineasResultadosPt = fn($texto) => $texto === '' ? 1 : substr_count($texto, '<br>') + 1;
            // Hasta las firmas hay 160pt. Incluir títulos, bordes, relleno y reserva;
            // las etiquetas ocupan como máximo 2 y 4 líneas.
            $altoPosteriorPt = 22 + 7 + $lineasResultadosPt($observacionesResultadosPt) * 6.48 + 5
                + 5 + max(2, $lineasResultadosPt($criterioConformidadPt)) * 6.48
                + 5 + max(4, $lineasResultadosPt($referenciaConformidadPt)) * 6.48 + 5;
            if ($altoPosteriorPt > 160) {
                throw new \RuntimeException('Las observaciones y la declaración de conformidad no caben en la hoja sin invadir las firmas; los datos guardados no se han modificado.');
            }
            $resumenPt = $resumenesResultadosPt[$loop->index] ?? null;
            $indicesGrupoPt = [];
        @endphp
        <div class="hoja-pt pagina-tres-pt">
            {!! $marcaPt !!}{!! $cabeceraPt($paginaPt) !!}
            <div class="cuerpo-pt">
                <div class="bloque">
                    <div class="seccion">Resultados de la prueba <em>(Test results)</em></div>
                    <table class="rejilla resultados">
                        <colgroup>
                            @foreach($anchosResultadoPt as $porcentajePt)
                                <col style="width:{{ $porcentajePt }}%">
                            @endforeach
                        </colgroup>
                        <tr>
                            <th rowspan="2" style="width:3%; padding-left:0; padding-right:0;">No.</th>
                            <th rowspan="2" style="width:8%">ITEM</th>
                            <th rowspan="2" style="width:4%">No. de junta</th>
                            <th rowspan="2" style="width:5.5%">No. de indicación</th>
                            <th rowspan="2" style="width:5.5%">Tipo de indicación</th>
                            <th colspan="3" style="width:15%">Dimensiones de la indicación (mm)</th>
                            <th colspan="2" style="width:10%">Eje de la soldadura</th>
                            <th rowspan="2" style="width:5.5%">Pro<br>(mm)</th>
                            <th rowspan="2" style="width:5.5%">PA<br>(mm)</th>
                            <th rowspan="2" style="width:5.5%">SA<br>(mm)</th>
                            <th rowspan="2" style="width:5.5%">Tmin<br>(mm)</th>
                            <th rowspan="2" style="width:13.5%">Declaración de conformidad</th>
                            <th rowspan="2" style="width:13.5%">Datos del archivo<br>(Escaneo)</th>
                        </tr>
                        <tr><th>Largo</th><th>Ancho</th><th>Altura</th><th>X<br>(mm)</th><th>Y<br>(mm)</th></tr>
                        @foreach($resultadosPaginaPt as $iPt => $resultadoFilaPt)
                            @if(($resultadoFilaPt['tipo'] ?? '') === 'titulo')
                                <tr><td colspan="16" class="texto-grupo">{!! $textoFijoP1($resultadoFilaPt['texto'] ?? '', 500, 8, 6, 'Resultados: título ' . $iPt) !!}</td></tr>
                            @elseif(($resultadoFilaPt['tipo'] ?? '') === 'longitud')
                                <tr><td colspan="15" style="text-align:right;">Longitud inspeccionada:</td><td>{!! $textoFijoP1($resultadoFilaPt['valor'] ?? '', 55, 8, 6, 'Resultados: longitud ' . $iPt) !!}</td></tr>
                            @else
                                @php
                                    $noResultadoPt++;
                                    $grupoPt = $resultadoFilaPt['grupo'] ?? 'sin_titulo';
                                    // Posición de la fila dentro de su grupo en esta página.
                                    $indiceGrupoPt = 0;
                                    if (($resultadoFilaPt['tipo'] ?? '') === 'fila') {
                                        $indiceGrupoPt = $indicesGrupoPt[$grupoPt] ?? 0;
                                        $indicesGrupoPt[$grupoPt] = $indiceGrupoPt + 1;
                                    } else {
                                        $indiceGrupoPt = $indicesGrupoPt[$grupoPt] ?? 0;
                                    }
                                @endphp
                                <tr>
                                    @foreach($anchosResultadoPt as $campoPt => $porcentajePt)
                                        @php
                                            $configsCampoPt = $configCombinacionPt->filter(fn ($c) => ($c['field'] ?? '') === $campoPt && ($c['groupId'] ?? 'sin_titulo') === $grupoPt);
                                            $combinacionPt = $configsCampoPt->first(fn ($c) => (int) ($c['startRow'] ?? -1) === $indiceGrupoPt);
                                            $omitidaPt = $configsCampoPt->contains(function ($c) use ($indiceGrupoPt) {
                                                $inicio = (int) ($c['startRow'] ?? -1);
                                                return $indiceGrupoPt > $inicio && $indiceGrupoPt < $inicio + (int) ($c['rowspan'] ?? 0);
                                            });
                                        @endphp
                                        @if(!$omitidaPt)
                                            <td @if($campoPt === 'No') style="width:3%; padding-left:0; padding-right:0; white-space:nowrap;" @endif @if($combinacionPt) rowspan="{{ max(2, (int) $combinacionPt['rowspan']) }}" @endif>{!! $textoFijoP1($resultadoFilaPt['data'][$campoPt] ?? ($campoPt === 'No' ? $noResultadoPt : ''), 509.9527 * $porcentajePt / 100 - 5, PHP_INT_MAX, 6, 'Resultado fila ' . $noResultadoPt . ': ' . $campoPt) !!}</td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endif
                        @endforeach
                        <tr class="resumen-resultados-pt">
                            <td class="espacio-resumen-pt" colspan="8"></td>
                            <th colspan="3">Incertidumbre ( U )</th>
                            <td colspan="2">{!! $textoFijoP1($resumenPt !== null ? ($resumenPt['incertidumbre'] ?? '') : $incertidumbrePt, 65, 8, 6, 'Incertidumbre') !!}</td>
                            <th colspan="2">Total</th>
                            <td>{!! $textoFijoP1($resumenPt !== null ? ($resumenPt['total'] ?? '') : ($totalesResultadosPt[$loop->index] ?? ''), 55, 8, 6, 'Total de resultados') !!}</td>
                        </tr>
                    </table>
                </div>
                <div class="posterior-resultados-pt">
                    <div class="seccion">Observaciones <em>(Remarks)</em></div>
                    <div class="observaciones">{!! $observacionesResultadosPt !!}</div>
                    <div class="seccion conformidad-resultados-pt">Declaración de conformidad <em>(Statement of conformity)</em></div>
                    <table class="datos">
                        <tr><td class="etiqueta" style="width:25%">{!! $leyendaPt('Criterio de aceptación', 'Acceptance criteria') !!}</td><td>{!! $criterioConformidadPt !!}</td></tr>
                        <tr><td class="etiqueta">{!! $leyendaPt('Valores de referencia para la evaluación de la conformidad', 'Reference values for conformity assessment') !!}</td><td>{!! $referenciaConformidadPt !!}</td></tr>
                    </table>
                </div>
            </div>
            {!! $firmasPt() !!}{!! $piePt() !!}
        </div>
    @endforeach
</body>
</html>


