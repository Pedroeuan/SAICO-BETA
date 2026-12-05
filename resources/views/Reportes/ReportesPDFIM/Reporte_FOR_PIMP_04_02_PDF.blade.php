<!DOCTYPE html>
<html lang="es">
<head>

    <meta charset="UTF-8">
    <title>FOR-PIMP-04/02</title>

    <style>
        /* PÁGINA */
        @page {
            margin: 
            2cm 
            1.2cm 
            2.1cm 
            1.2cm;
        }
        body {
            font-family: Arial, sans-serif;
            margin-top: 27px;
            padding-top: 0;
            padding-bottom: 0;
            color: #000;
        }
        header {
            position: fixed;
            top: -43px;
            left: 0;
            right: 0;
            height: auto;
            text-align: center;
        }
        footer {
            position: fixed;
            bottom: -38px;
            left: 0;
            right: 0;
            height: auto;
            text-align: center;
        }
        table {
            border-collapse: collapse;
            width: 100%;
        }
        /* ESPAÑOL / INGLÉS GENERAL */
        .es {
            display: block;
            font-size: 8px;
            line-height: 7px;
            font-weight: bold;
            margin: 0;
            padding: 0;
        }

        .en {
            display: block;
            font-size: 8px;
            line-height: 7px;
            font-weight: bold;
            margin: 0;
            padding: 0;
        }
        /* ENCABEZADO PRINCIPAL */
        .tablaheader {
            border-collapse: collapse;
            width: 100%;
            text-align: center;
            font-size: 9.5px;
        }
        .tablaheader th {
            border: 1px solid #000;
            vertical-align: middle;
        }
        .tablaheader .es,
        .tablaheader .en {
            font-size: 9.5px;
            line-height: 10px;
            font-weight: bold;
        }
        .tituloFormatoEs,
        .tituloFormatoEn {
            display: block;
            font-size: 9.5px;
            line-height: 10px;
            font-weight: bold;
            margin: 0;
            padding: 0;
        }
        /* ENCABEZADOS AZULES - ESPAÑOL ARRIBA / INGLÉS ABAJO*/
        .section-title,
        .encabezadoAzul {
            background: #305496;
            color: #fff;
            text-align: center;
            font-weight: bold;
        }
        .section-title th,
        .encabezadoAzul th {
            border: .7px solid #000;
            padding: 2px;
            vertical-align: middle;
        }
        .titulo-azul-es {
            display: block;
            font-size: 8.5px;
            line-height: 8.5px;
            font-weight: bold;
            color: #fff;
            margin: 0;
        }
        .titulo-azul-en {
            display: block;
            font-size: 8px;
            line-height: 8px;
            font-weight: bold;
            color: #fff;
            margin: 0;
        }
        /* DATOS GENERALES */
        .tablaGenerales {
            border-collapse: collapse;
            width: 100%;
            font-size: 8px;
            table-layout: fixed;
        }
        .tablaGenerales th,
        .tablaGenerales td {
            padding: 1.5px;
            vertical-align: middle;
        }
        .tablaGenerales tbody th {
            width: 15%;
            font-weight: bold;
            white-space: nowrap;
            line-height: 7px;
            text-align: left;
            padding-left: 2px;
        }
        .tablaGenerales tbody th.etiqueta-larga {
            text-align: center;
        }
        .tablaGenerales tbody th .es,
        .tablaGenerales tbody th .en {
            font-size: 8px;
            line-height: 7px;
            font-weight: bold;
        }
        .tablaGenerales .line {
            padding: 1.5px 0 0 5px;
            text-align: center;
            vertical-align: middle;
        }
        .linea-general {
            min-height: 10px;
            line-height: 10px;
            border-bottom: 1px solid #000;
            box-sizing: border-box;
            text-align: center;
        }
        .texto-multilinea-0402 { white-space: normal; overflow-wrap: break-word; word-wrap: break-word; line-height: 11.5px; padding: 1px 0; }
        .linea-desplazada {
            margin-left: 7mm;
        }
        .spacer {
            height: 3px;
        }
        /* TABLAS INTERNAS */
        .grid {
            table-layout: fixed;
            text-align: center;
            font-size: 8px;
        }
        .grid th,
        .grid td {
            border: .6px solid #000;
            padding: 1px;
            line-height: 8px;
            vertical-align: middle;
        }

        /* ENCABEZADOS GRISES - ESPAÑOL ARRIBA / INGLÉS ABAJO */
        .grid .label {
            background: #e7e6e6;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            padding: 1px;
        }
        .label-es {
            display: block;
            font-size: 7px;
            line-height: 7.5px;
            font-weight: bold;
            margin: 0;
        }
        .label-en {
            display: block;
            font-size: 7px;
            line-height: 7.5px;
            font-weight: bold;
            margin: 0;
        }
        /* SUBTÍTULOS BLANCOS - ESPAÑOL ARRIBA / INGLÉS ABAJO */
        .subtitulo-equipo {
            text-align: center;
            vertical-align: middle;
            padding: 1px !important;
        }
        .subtitulo-equipo-es {
            display: block;
            font-size: 8px;
            line-height: 8px;
            font-weight: bold;
        }
        .subtitulo-equipo-en {
            display: block;
            font-size: 8px;
            line-height: 8px;
            font-weight: bold;
        }
        /* DUREZA */
        .hardness-values tbody td,
        .hardness-values tbody th {
            height: 7px;
            padding: 0 1px;
            line-height: 7px;
            font-size: 7px;
        }
        .hardness-values .label-es,
        .hardness-values .label-en {
            font-size: 7px;
            line-height: 7px;
        }
        /* COMPOSICIÓN */
        .paginaComposicion {
            page-break-before: auto;
        }
        .layoutComposicion {
            width: 92%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 10px auto 0;
        }
        .layoutComposicion > tbody > tr > td {
            padding: 0;
            vertical-align: top;
        }
        .resultadoComposicion,
        .capturaComposicion {
            width: 45%;
            padding-right: 5px !important;
        }
        .resultadoComposicion {
            padding-right: 5px !important;
        }
        @if(empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
        .resultadoComposicion { width: 55%; }
        .capturaComposicion { width: 45%; }
        @if(empty($CapturaXrf))
        .layoutComposicion { width: 100%; }
        .resultadoComposicion { width: 100%; padding-right: 0 !important; }
        .capturaComposicion { display: none; }
        @endif
        @endif
        .capturaComposicion {
            width: 55%;
            padding-left: 5px !important;
            padding-top: 0 !important;
        }
        /* TABLA RESULTADOS QUÍMICOS */
        .tablaResultadosQuimicos {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: 7.5px;
            margin-top: 0;
            margin-left: auto;
            margin-right: auto;
        }
        .tablaResultadosQuimicos th,
        .tablaResultadosQuimicos td {
            border: .6px solid #000;
            height: 10px;
            padding: 0 2px;
            text-align: center;
            vertical-align: middle;
            line-height: 8px;
            overflow-wrap: break-word;
        }
        .tablaResultadosQuimicos thead th {
            height: auto;
            min-height: 25px;
            font-size: 7px;
            line-height: 7px;
            background: #e7e6e6;
        }
        .tablaResultadosQuimicos thead th.tituloComparacion {
            height: auto;
            min-height: 25px;
            padding: 2px 4px;
            font-size: 6.5px;
            line-height: 7px;
            font-weight: bold;
            text-align: center;
            background: #e7e6e6;
        }
        .tablaResultadosQuimicos .label-es,
        .tablaResultadosQuimicos .label-en {
            font-size: 7px;
            line-height: 7px;
            font-weight: bold;
        }
        .tablaResultadosQuimicos .tituloComparacion .label-es,
        .tablaResultadosQuimicos .tituloComparacion .label-en {
            font-size: 6.5px;
            line-height: 7px;
        }
        .tablaResultadosQuimicos .subcolumna-norma {
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: normal;
        }
        .tablaResultadosQuimicos .columna-elemento {
            width: {{ !empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? '25%' : '30%' }};
        }
        .tablaResultadosQuimicos .columna-promedio {
            width: {{ !empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? '16%' : '38%' }};
        }
        .tablaResultadosQuimicos thead .columna-promedio {
            white-space: normal;
        }
        @if(empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
        .tablaResultadosQuimicos thead .columna-elemento { padding-right: 4px !important; }
        .tablaResultadosQuimicos thead .columna-promedio { padding-left: 4px !important; }
        @endif
        .tablaResultadosQuimicos .elemento-compuesto {
            white-space: {{ !empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? 'normal' : 'nowrap' }};
            overflow-wrap: {{ !empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? 'anywhere' : 'normal' }};
            word-break: {{ !empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? 'normal' : 'keep-all' }};
            font-size: {{ !empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? '7.5px' : '6.5px' }};
        }
        .tablaResultadosQuimicos .columna-elemento {
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: keep-all;
        }
        .tablaResultadosQuimicos thead .columna-elemento {
            white-space: normal;
            overflow-wrap: break-word;
            word-break: normal;
        }
        /* CAPTURA QUÍMICA */
        .tituloCapturaQuimica {
            width: 98%;
            border: 1px solid #000;
            box-sizing: border-box;
            padding: 3px 2px;
            font-weight: bold;
            font-size: 6px;
            line-height: 8px;
            text-align: center;
            margin: 0;
            position: static;
            left: auto;
        }
        .tituloCapturaQuimica .label-es,
        .tituloCapturaQuimica .label-en {
            font-size: 6px;
            line-height: 7px;
            font-weight: bold;
        }
        .bloqueCapturaQuimica {
            width: 60%;
            position: relative;
            left: 20%;
            margin: 0;
            padding: 0;
        }
        .imagenCapturaQuimica {
            display: block;
            width: 100%;
            max-width: none;
            height: 260px;
            max-height: 260px;
            margin: 0;
            padding: 0;
            object-fit: fill;
            object-position: center top;
        }
        .centro {
            text-align: center;
        }
    </style>
</head>
<body>
<header>
    <table class="tablaheader">
        <thead>
        <tr>
            <th style="width:360%">
                <span class="es">
                    FORMATO
                </span>
                <span class="en">
                    Format
                </span>
            </th>

            <th rowspan="3" style="width:70%">
                @if(!empty($QR_PDF))
                    <img src="{{ $QR_PDF }}" alt="QR de documentos" style="width:55px; height:55px; display:block; margin:auto; padding:0;">
                @endif
            </th>

            <th style="width:65%">
                <span class="es">
                    CÓDIGO
                </span>
                <span class="en">
                    Code
                </span>
            </th>

            <th style="width:85%">
                FOR-PIMP-04/02
            </th>

            <th rowspan="3" style="width:80%">
                <img src="{{ $Logo }}" alt="Logo" style="width:55%; height:auto" >
            </th>
        </tr>

        <tr>
            <th rowspan="2">
                <span class="tituloFormatoEs">
                    Informe de Caracterización de Materiales Mediante la Técnica de Espectrometría de Emisión Óptica (OES)
                </span>
                <span class="tituloFormatoEn">
                    Material characterization report using optical emission spectrometry (OES)
                </span>
            </th>
            <th>
                <span class="es">
                    VERSIÓN
                </span>
                <span class="en">
                    Version
                </span>
            </th>
            <th>2</th>
        </tr>

        <tr>
            <th>
                <span class="es">
                    PÁGINA
                </span>
                <span class="en">
                    Page
                </span>
            </th>
            <th></th>
        </tr>
        </thead>
    </table>
</header>

<footer>
    @include('Reportes.partials.firmas_im_pdf')
</footer>



{{--DATOS GENERALES --}}

<div style="margin-bottom:2px"></div>
<table class="tablaGenerales">
    <thead class="encabezadoAzul">
        <tr>
            <th colspan="6">
                <span class="titulo-azul-es">
                    DATOS GENERALES
                </span>
                <span class="titulo-azul-en">
                    General data
                </span>
            </th>
        </tr>
    </thead>
    <tbody>
    <tr>
        <th>
            <span class="es">
                FECHA:
            </span>
            <span class="en">
                Date:
            </span>
        </th>
        <td class="line" colspan="2">
            <div class="linea-general">
                {{ $Detalles_Generales['Fecha'] ?? '' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                No. REPORTE:
            </span>
            <span class="en">
                Report No.:
            </span>
        </th>
        <td class="line" colspan="2">
            <div class="linea-general">
                {{ $Detalles_Generales['No_Reporte'] ?? '' }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                CLIENTE:
            </span>
            <span class="en">
                Client:
            </span>
        </th>
        <td class="line" colspan="3">
            <div class="linea-general">
                {{ $Detalles_Generales['Cliente'] ?? '' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                CONTRATO:
            </span>
            <span class="en">
                Contract:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ ($Detalles_Generales['Contrato_Reporte'] ?? '') !== '' ? $Detalles_Generales['Contrato_Reporte'] : ($Detalles_Generales['Contrato'] ?? '') }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                PROYECTO:
            </span>
            <span class="en">
                Project:
            </span>
        </th>
        <td class="line" colspan="5">
            <div class="linea-general texto-multilinea-0402">{!! nl2br(e(str_replace(["\r\n", "\r"], "\n", (string) ($Detalles_Generales['Proyecto'] ?? '')))) !!}</div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                ORDEN DE TRABAJO:
            </span>
            <span class="en">
                Work order:
            </span>
        </th>
        <td class="line" colspan="5">
            <div class="linea-general">
                {{ $Detalles_Generales['Orden_Trabajo'] ?? '' }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                FOLIO:
            </span>
            <span class="en">
                Reference:
            </span>
        </th>
        <td class="line" colspan="5">
            <div class="linea-general texto-multilinea-0402">{!! nl2br(e(str_replace(["\r\n", "\r"], "\n", (string) ($Detalles_Generales['Folio'] ?? '')))) !!}</div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                PARTIDA:
            </span>
            <span class="en">
                Item:
            </span>
        </th>
        <td class="line" colspan="5">
            <div class="linea-general texto-multilinea-0402">{!! nl2br(e(str_replace(["\r\n", "\r"], "\n", (string) ($Detalles_Generales['Partida'] ?? '')))) !!}</div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                INSTALACIÓN:
            </span>
            <span class="en">
                Facility:
            </span>
        </th>
        <td class="line" colspan="3">
            <div class="linea-general">
                {{ $Detalles_Generales['Instalacion'] ?? '' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                No. DE ISOMÉTRICO:
            </span>
            <span class="en">
                Isometric No.:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ $Detalles_Generales['No_Isometrico'] ?? '' }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                NOMBRE DE LA PIEZA:
            </span>
            <span class="en">
                Part name:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ $Detalles_Generales['Nombre_Pieza'] ?? '' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                MATERIAL:
            </span>
            <span class="en">
                Material:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ $Detalles_Generales['Material'] ?? '' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                TRAZABILIDAD:
            </span>
            <span class="en">
                Traceability:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ $Detalles_Generales['Trazabilidad'] ?? '' }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                PROCEDIMIENTO:
            </span>
            <span class="en">
                Procedure:
            </span>
        </th>
        <td class="line" colspan="2">
            <div class="linea-general">
                {{ $Detalles_Generales['Procedimiento'] ?? 'PRO-PIMP-04' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                CRITERIO DE EVALUACIÓN:
            </span>
            <span class="en">
                Evaluation criteria:
            </span>
        </th>
        <td class="line" colspan="2">
            <div class="linea-general">
                {{ $Detalles_Generales['Criterio_Evaluacion'] ?? '' }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                ACCESORIO:
            </span>
            <span class="en">
                Fitting:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ $Detalles_Generales['Accesorio'] ?? '' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                TUBERÍA:
            </span>
            <span class="en">
                Pipe:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ $Detalles_Generales['Tuberia'] ?? '' }}
            </div>
        </td>
        <th class="etiqueta-larga">
            <span class="es">
                ESTRUCTURAL:
            </span>
            <span class="en">
                Structural:
            </span>
        </th>
        <td class="line">
            <div class="linea-general">
                {{ $Detalles_Generales['Estructural'] ?? '' }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                No. DE ISOMÉTRICO Y/O PLANO:
            </span>
            <span class="en">
                Isometric and/or drawing No.:
            </span>
        </th>
        <td class="line" colspan="5">
            <div class="linea-general linea-desplazada">
                {{ $Detalles_Generales['No_Isometrico_Plano'] ?? '' }}
            </div>
        </td>
    </tr>

    <tr>
        <th>
            <span class="es">
                OBSERVACIONES Y NOTAS:
            </span>
            <span class="en">
                Remarks and notes:
            </span>
        </th>
        <td class="line" colspan="5">
            <div class="linea-general linea-desplazada texto-multilinea-0402">{!! nl2br(e(str_replace(["\r\n", "\r"], "\n", (string) ($Detalles_Generales['Observaciones_Notas'] ?? '')))) !!}</div>
        </td>
    </tr>
    </tbody>
</table>
<div class="spacer"></div>

<table class="grid">
    <thead>
    <tr class="section-title">
        <th colspan="6">
            <span class="titulo-azul-es">
                ENSAYO DE DUREZA / Hardness Test
            </span>
        </th>
    </tr>

    <tr>
        <th colspan="6" class="subtitulo-equipo">
            <span class="subtitulo-equipo-es">
                DATOS DEL EQUIPO
            </span>
            <span class="subtitulo-equipo-en">
                Equipment Data
            </span>
        </th>
    </tr>

    <tr>
        <th class="label">
            <span class="label-es">
                MARCA
            </span>
            <span class="label-en">
                Brand
            </span>
        </th>
        <td>
            {{ $Datos_Equipo['MARCA_EQUIPO'] ?? '' }}
        </td>

        <th class="label">
            <span class="label-es">
                MODELO
            </span>
            <span class="label-en">
                Model
            </span>
        </th>
        <td>
            {{ $Datos_Equipo['MODELO_EQUIPO'] ?? '' }}
        </td>

        <th class="label">
            <span class="label-es">
                No. DE SERIE
            </span>
            <span class="label-en">
                Serial No.
            </span>
        </th>
        <td>
            {{ $Datos_Equipo['NS_EQUIPO'] ?? '' }}
        </td>
    </tr>
    </thead>
</table>

@php
    $valoresDurezaPdf = array_values(array_pad(array_slice($Datos_Equipo['VALORES_DUREZA'] ?? [],0,10), 10, ''));
    $promedioDurezaPdf = $Datos_Equipo['PROMEDIO_DUREZA'] ?? '';
    $todosValoresDurezaGuiones = count($valoresDurezaPdf) > 0;
    foreach ($valoresDurezaPdf as $valorDurezaPdf) {
        if (!preg_match('/^-+$/', trim((string) $valorDurezaPdf))) {
            $todosValoresDurezaGuiones = false;
            break;
        }
    }
    if (trim((string) $promedioDurezaPdf) === '' && $todosValoresDurezaGuiones) {
        $promedioDurezaPdf = '---';

    }
    if ($promedioDurezaPdf !== '' && is_numeric(str_replace(',', '.', $promedioDurezaPdf))) {
        $promedioDurezaPdf = (string) round((float) str_replace(',', '.', $promedioDurezaPdf));
    }
@endphp
<table class="grid hardness-values">
    <colgroup>
        <col style="width:10.5%">
        <col style="width:10.5%">
        <col style="width:10.5%">
        <col style="width:10.5%">
        <col style="width:10.5%">
        <col style="width:27.5%">
        <col style="width:20%">
    </colgroup>
    <thead>
    <tr class="section-title">
        <th colspan="7">
            <span class="titulo-azul-es">
                VALORES DE DUREZA MEDIDOS EN {{ $Datos_Equipo['ESCALA_DUREZA'] ?? 'XXX' }} / Hardness Values Measured in {{ $Datos_Equipo['ESCALA_DUREZA'] ?? 'XXX' }}
            </span>
        </th>
    </tr>
    </thead>
    <tbody>
    <tr>
        @foreach(
            array_slice($valoresDurezaPdf, 0, 5) as $valor
        )
            <td>
                {{ $valor }}
            </td>
        @endforeach
        <th
            class="label"rowspan="2">
            <span class="label-es">
                PROMEDIO
            </span>
            <span class="label-en">
                Average
            </span>
        </th>
        <td rowspan="2">
            {{ $promedioDurezaPdf }}
        </td>
    </tr>
    <tr>
        @foreach(array_slice($valoresDurezaPdf, 5,5) as $valor)
            <td>
                {{ $valor }}
            </td>
        @endforeach
    </tr>
    </tbody>
</table>

<table class="grid">
    <thead>
    <tr class="section-title">
        <th colspan="5">
            <span class="titulo-azul-es">
                DATOS OBTENIDOS DEL MATERIAL / Material Data Obtained
            </span>
        </th>
    </tr>
    </thead>
    <tbody>
    <tr>
        <th class="label">
            <span class="label-es">
                DESCRIPCIÓN DEL MATERIAL
            </span>
            <span class="label-en">
                Material Description
            </span>
        </th>
        <th class="label">
            <span class="label-es">
                DUREZA BRINELL
            </span>
            <span class="label-en">
                Brinell Hardness
            </span>
        </th>
        <th class="label">
            <span class="label-es">
                RESISTENCIA A LA TENSIÓN (KSI)
            </span>
            <span class="label-en">
                Tensile Strength (KSI)
            </span>
        </th>
        <th class="label">
            <span class="label-es">
                RESISTENCIA A LA CEDENCIA (KSI)
            </span>
            <span class="label-en">
                Yield Strength (KSI)
            </span>
        </th>
        <th class="label">
            <span class="label-es">
                TAMAÑO DE GRANO
            </span>
            <span class="label-en">
                Grain Size
            </span>
        </th>
    </tr>
    <tr>
        <td>
            {{ $Datos_Equipo['DESCRIPCION_MATERIAL'] ?? '' }}
        </td>
        <td>
            {{ is_numeric(str_replace(',', '.', (string) ($Datos_Equipo['DUREZA_BRINELL'] ?? ''))) ? (string) round((float) str_replace(',', '.', $Datos_Equipo['DUREZA_BRINELL']), 0, PHP_ROUND_HALF_UP) : ($Datos_Equipo['DUREZA_BRINELL'] ?? '') }}
        </td>
        <td>
            {{ $Datos_Equipo['RESISTENCIA_TENSION'] ?? '' }}
        </td>
        <td>
            {{ $Datos_Equipo['RESISTENCIA_CEDENCIA'] ?? '' }}
        </td>
        <td>
            {{ $Datos_Equipo['TAMANO_GRANO'] ?? '' }}
        </td>
    </tr>
    </tbody>
</table>

<table class="grid">
    @php $paletaSeguraReferencias = ['#1565c0', '#283593', '#6a1b9a', '#8e24aa', '#111111', '#455a64', '#0277bd', '#1a237e', '#3949ab', '#9575cd', '#039be5']; @endphp
    @php $paletaHistoricaReferencias = ['#c62828', '#1565c0', '#111111', '#6a1b9a', '#2e7d32', '#ad5700']; @endphp
    @php $numeroNormasReferencia = max(count($Datos_Equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] ?? []), 1); @endphp
    @php $referenciasPdfOrdenadas = array_values($Datos_Equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] ?? []); @endphp
    @php $etiquetasPdfGuardadas = $Datos_Equipo['ETIQUETAS_NORMAS_PDF'] ?? []; @endphp
    <thead>
    <tr class="section-title">
        <th colspan="{{ !empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? 5 * $numeroNormasReferencia : 5 }}">
            <span class="titulo-azul-es">
                DATOS DE LA NORMA DE REFERENCIA /Reference Standard Data
            </span>
        </th>
    </tr>
    </thead>
    <tbody>
    <tr>
        @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
        <th class="label" colspan="{{ $numeroNormasReferencia }}">
            <span class="label-es">NORMA DE REFERENCIA</span>
            <span class="label-en">Reference Standard</span>
        </th>
        @else
        <th class="label">
            <span class="label-es">
                NORMA DE REFERENCIA
            </span>
            <span class="label-en">
                Reference Standard
            </span>
        </th>
        @endif
        <th class="label" @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) colspan="{{ $numeroNormasReferencia }}" @endif>
            <span class="label-es">
                DUREZA / ESCALA
            </span>
            <span class="label-en">
                Hardness / Scale
            </span>
        </th>
        <th class="label" @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) colspan="{{ $numeroNormasReferencia }}" @endif>
            <span class="label-es">
                TENSIÓN MÍNIMA (KSI)
            </span>
            <span class="label-en">
                Minimum Tensile Strength (KSI)
            </span>
        </th>
        <th class="label" @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) colspan="{{ $numeroNormasReferencia }}" @endif>
            <span class="label-es">
                CEDENCIA ESPECIFICADA (KSI)
            </span>
            <span class="label-en">
                Specified Yield Strength (KSI)
            </span>
        </th>
        <th class="label" @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) colspan="{{ $numeroNormasReferencia }}" @endif>
            <span class="label-es">
                TENSIÓN MÁXIMA (KSI)
            </span>
            <span class="label-en">
                Maximum Tensile Strength (KSI)
            </span>
        </th>
    </tr>
    @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
    <tr>
        @foreach(['NORMA DE REFERENCIA', 'DUREZA / ESCALA', 'TENSIÓN MÍNIMA', 'CEDENCIA', 'TENSIÓN MÁXIMA'] as $grupo)
            @for($indiceNorma = 0; $indiceNorma < $numeroNormasReferencia; $indiceNorma++)
                @php
                    $referenciaEtiquetaPdf = $referenciasPdfOrdenadas[$indiceNorma] ?? [];
                    $claveEtiquetaPdf = isset($referenciaEtiquetaPdf['idnormas_im'], $referenciaEtiquetaPdf['fila']) ? $referenciaEtiquetaPdf['idnormas_im'].':'.$referenciaEtiquetaPdf['fila'] : 'manual:'.$indiceNorma;
                    $etiquetaColumnaPdf = trim((string) ($etiquetasPdfGuardadas[$claveEtiquetaPdf] ?? $referenciaEtiquetaPdf['etiqueta_pdf'] ?? ''));
                    if ($etiquetaColumnaPdf === '') $etiquetaColumnaPdf = $indiceNorma === 0 ? (trim((string) ($Datos_Equipo['ETIQUETA_MTR_PDF'] ?? '')) ?: 'MTR') : (trim((string) ($Datos_Equipo['ETIQUETA_NORMA_PDF'] ?? '')) ?: 'Norma');
                @endphp
                <th class="label">{{ $etiquetaColumnaPdf }}</th>
            @endfor
        @endforeach
    </tr>
    @endif

    @if(array_key_exists('NORMAS_REFERENCIA_COINCIDENCIAS', $Datos_Equipo))
        @php
            $referencias = array_values($Datos_Equipo['NORMAS_REFERENCIA_COINCIDENCIAS'] ?? []);
            $coloresReferencias = [];
            foreach ($referencias as $indiceColor => $referenciaColor) {
                $colorGuardado = strtolower((string) ($referenciaColor['color_referencia'] ?? ''));
                if ($colorGuardado === '') {
                    $coloresReferencias[$indiceColor] = $paletaHistoricaReferencias[$indiceColor % count($paletaHistoricaReferencias)];
                } else {
                    $coloresReferencias[$indiceColor] = preg_match('/^#[0-9a-f]{6}$/i', $colorGuardado)
                        ? $colorGuardado
                        : $paletaSeguraReferencias[$indiceColor % count($paletaSeguraReferencias)];
                }
            }
        @endphp
        @if(count($referencias))
        <tr>
            @foreach(['norma', 'dureza_max', 'tension_min', 'cedencia_min', 'tension_max'] as $campoReferencia)
            @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
                @foreach($referencias as $indiceReferencia => $referencia)
                @php
                    $valorCeldaReferencia = $campoReferencia === 'norma'
                        ? preg_replace('/\s*\/\s*/u', ' ', $referencia['norma'] ?? '')
                        : ($referencia[$campoReferencia] ?? '');
                    if ($campoReferencia !== 'norma') {
                        $valorCeldaReferencia = preg_replace('/\s*m(?:á|a)x(?:imo)?\.?\s*|\s*m(?:í|i)n(?:imo)?\.?\s*/iu', '', (string) $valorCeldaReferencia);
                    }
                    $valorCeldaReferencia = trim((string) $valorCeldaReferencia) !== '' ? $valorCeldaReferencia : '---';
                @endphp
                <td><span style="color: {{ $coloresReferencias[$indiceReferencia % count($coloresReferencias)] }}; font-weight:bold">{{ $valorCeldaReferencia }}</span></td>
                @endforeach
            @else
            <td>
                @foreach($referencias as $indiceReferencia => $referencia)
                    @if(!$loop->first)<span style="color:#111111"> / </span>@endif
                    <span style="color: {{ $coloresReferencias[$indiceReferencia % count($coloresReferencias)] }}; font-weight:bold">{{ $campoReferencia === 'norma' ? preg_replace('/\s*\/\s*/u', ' ', $referencia['norma'] ?? '') : ($referencia[$campoReferencia] ?? '—') }}</span>
                @endforeach
            </td>
            @endif
            @endforeach
        </tr>
        @endif
    @else
    <tr>
        @php
            $valoresReferenciaLegacy = [
                'norma' => $Datos_Equipo['NORMA_REFERENCIA'] ?? '',
                'dureza_max' => $Datos_Equipo['DUREZA_BRINELL_MAX'] ?? '',
                'tension_min' => $Datos_Equipo['RESISTENCIA_TENSION_MIN'] ?? '',
                'cedencia_min' => $Datos_Equipo['RESISTENCIA_CEDENCIA_ESPECIFICADA'] ?? '',
                'tension_max' => $Datos_Equipo['RESISTENCIA_TENSION_MAX'] ?? '',
            ];
        @endphp
        @foreach($valoresReferenciaLegacy as $campoReferencia => $valorReferencia)
            <td>
                @if($campoReferencia === 'norma' && !empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
                    {{ $Datos_Equipo['MTR_REFERENCIA'] ?: ($Datos_Equipo['NORMA_REFERENCIA_SPLIT'] ?? $valorReferencia) }}
                @else
                    {{ $valorReferencia }}
                @endif
            </td>
        @endforeach
    </tr>
    @endif
    </tbody>
</table>
<div class="spacer"></div>

<table class="grid">
    <thead>
    <tr class="section-title">
        <th colspan="6">
            <span class="titulo-azul-es">
                ANÁLISIS QUÍMICO / Chemical Analysis
            </span>
        </th>
    </tr>

    <tr>
        <th
            colspan="6" class="subtitulo-equipo">
            <span class="subtitulo-equipo-es">
                DATOS DEL EQUIPO / Equipment Data
            </span> 
        </th>
    </tr>

    <tr>
        <th class="label">
            <span class="label-es">
                MARCA
            </span>
            <span class="label-en">
                Brand
            </span>
        </th>
        <td>
            {{ $Datos_Equipo['MARCA_EQUIPO1'] ?? '' }}
        </td>
        <th class="label">
            <span class="label-es">
                MODELO
            </span>
            <span class="label-en">
                Model
            </span>
        </th>
        <td>
            {{ $Datos_Equipo['MODELO_EQUIPO1'] ?? '' }}
        </td>
        <th class="label">
            <span class="label-es">
                No. DE SERIE
            </span>
            <span class="label-en">
                Serial No.
            </span>
        </th>
        <td>
            {{ $Datos_Equipo['NS_EQUIPO1'] ?? '' }}
        </td>
    </tr>
    </thead>
</table>
<div style="margin-bottom:2px;"></div>

@if(!empty($NormaIM['Tabla']))
@php
    $capturaAnchoOriginal = max(0, (int) ($NormaIM['Captura_XRF']['ancho']?? 0));
    $capturaAltoOriginal = max(0,(int) ($NormaIM['Captura_XRF']['alto']?? 0));
    $capturaAnchoPdf = null;
    $capturaAltoPdf = null;
    $capturaAnchoTituloPdf = null;

    if ($capturaAnchoOriginal > 0 && $capturaAltoOriginal > 0) 
        {
        $escalaCaptura = min(410 / $capturaAnchoOriginal, 265 / $capturaAltoOriginal);
        $capturaAnchoPdf = max(1, (int) round($capturaAnchoOriginal * $escalaCaptura));
        $capturaAltoPdf = max(1, (int) round($capturaAltoOriginal * $escalaCaptura));
        $capturaAnchoTituloPdf = $capturaAnchoPdf;
    }
@endphp
<div class="paginaComposicion">
    <div style="margin-bottom:0;"></div>
    <table class="layoutComposicion">
        <tbody>
        <tr>
            <td class="resultadoComposicion">
                @php
                    if (!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) {
                        if ($numeroNormasReferencia >= 4) { $anchoElementoQuimicoPdf = 24; $anchoPromedioQuimicoPdf = 20; }
                        elseif ($numeroNormasReferencia === 3) { $anchoElementoQuimicoPdf = 27; $anchoPromedioQuimicoPdf = 21; }
                        else { $anchoElementoQuimicoPdf = 29; $anchoPromedioQuimicoPdf = 22; }
                        $anchoSubcolumnaNormaPdf = (100 - $anchoElementoQuimicoPdf - $anchoPromedioQuimicoPdf) / $numeroNormasReferencia;
                    } else {
                        $anchoElementoQuimicoPdf = 25; $anchoPromedioQuimicoPdf = 31; $anchoSubcolumnaNormaPdf = 44;
                    }
                @endphp
                <table class="tablaResultadosQuimicos">
                    <thead>
                    <tr>
                        <th
                            class="tituloComparacion" colspan="{{ 2 + (!empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? $numeroNormasReferencia : 1) }}">
                            <span class="label-es">
                                COMPOSICIÓN QUÍMICA TEÓRICA MÁXIMA VS PROMEDIO DE VALORES EN LA PIEZA ANALIZADA
                            </span>
                            <span class="label-en">
                                Maximum Theoretical Chemical Composition vs Average Values of the Analyzed Piece
                            </span>
                        </th>
                    </tr>

                    <tr>
                        <th class="columna-elemento" style="width: {{ $anchoElementoQuimicoPdf }}%" @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) rowspan="2" @endif>
                            <span class="label-es">
                                ELEMENTO QUÍMICO
                            </span>
                            <span class="label-en">
                                Chemical Element
                            </span>
                        </th>
                        <th class="columna-promedio" style="width: {{ $anchoPromedioQuimicoPdf }}%" @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) rowspan="2" @endif>
                            <span class="label-es">
                                @if(empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
                                    PROMEDIOS DE LA PIEZA<br>ANALIZADA
                                @else
                                    PROMEDIOS DE LA PIEZA ANALIZADA
                                @endif
                            </span>
                            <span class="label-en">
                                @if(empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
                                    Analyzed Piece<br>Average
                                @else
                                    Analyzed Piece Average
                                @endif
                            </span>
                        </th>
                        <th @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR'])) colspan="{{ $numeroNormasReferencia }}" @endif>
                            <span class="label-es">
                                COMPOSICIÓN QUÍMICA TEÓRICA MÁXIMA
                            </span>
                            <span class="label-en">
                                Maximum Theoretical Chemical Composition
                            </span>
                        </th>
                    </tr>
                    @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
                    <tr>
                        @for($indiceNormaQuimica = 0; $indiceNormaQuimica < $numeroNormasReferencia; $indiceNormaQuimica++)
                            @php
                                $referenciaEtiquetaQuimicaPdf = $referenciasPdfOrdenadas[$indiceNormaQuimica] ?? [];
                                $claveEtiquetaQuimicaPdf = isset($referenciaEtiquetaQuimicaPdf['idnormas_im'], $referenciaEtiquetaQuimicaPdf['fila']) ? $referenciaEtiquetaQuimicaPdf['idnormas_im'].':'.$referenciaEtiquetaQuimicaPdf['fila'] : 'manual:'.$indiceNormaQuimica;
                                $etiquetaColumnaQuimicaPdf = trim((string) ($etiquetasPdfGuardadas[$claveEtiquetaQuimicaPdf] ?? $referenciaEtiquetaQuimicaPdf['etiqueta_pdf'] ?? ''));
                                if ($etiquetaColumnaQuimicaPdf === '') $etiquetaColumnaQuimicaPdf = $indiceNormaQuimica === 0 ? (trim((string) ($Datos_Equipo['ETIQUETA_MTR_PDF'] ?? '')) ?: 'MTR') : (trim((string) ($Datos_Equipo['ETIQUETA_NORMA_PDF'] ?? '')) ?: 'Norma');
                            @endphp
                            <th class="subcolumna-norma" style="width: {{ $anchoSubcolumnaNormaPdf }}%">{{ $etiquetaColumnaQuimicaPdf }}</th>
                        @endfor
                    </tr>
                    @endif
                    </thead>
                    <tbody>
                    @foreach($NormaIM['Tabla'] as $filaNorma)
                        <tr>
                            <th class="elemento-compuesto">
                                @php $elementoQuimico = (string) ($filaNorma['Elemento'] ?? ''); @endphp
                                @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
                                    <span style="display:inline; white-space:nowrap; font-size:5.5px;">{{ $elementoQuimico }}</span>
                                @else
                                    {{ $elementoQuimico }}
                                @endif
                            </th>
                            <td style="width: {{ $anchoPromedioQuimicoPdf }}%">
                                {{ $filaNorma['Promedio'] ?? '' }}
                            </td>
                            @if(!empty($Datos_Equipo['SEPARAR_NORMA_MTR']))
                                @for($indiceNormaQuimica = 0; $indiceNormaQuimica < $numeroNormasReferencia; $indiceNormaQuimica++)
                                <td class="subcolumna-norma" style="width: {{ $anchoSubcolumnaNormaPdf }}%">
                                    @php $valorNormaQuimicaEncontrado = false; @endphp
                                    @foreach(($filaNorma['Referencias'] ?? []) as $referenciaQuimica)
                                        @if((int) ($referenciaQuimica['indice'] ?? -1) === $indiceNormaQuimica)
                                            @php
                                                $valorNormaQuimicaEncontrado = true;
                                                $valorNormaQuimica = \App\Services\ComposicionNormaIM::abreviarLimites((string) ($referenciaQuimica['valor'] ?? ''));
                                                $valorNormaQuimica = preg_replace('/\s*m(?:á|a)x(?:imo)?\.?\s*|\s*m(?:í|i)n(?:imo)?\.?\s*/iu', '', $valorNormaQuimica);
                                            @endphp
                                            <span style="color: {{ $coloresReferencias[$indiceNormaQuimica] ?? $paletaSeguraReferencias[$indiceNormaQuimica % count($paletaSeguraReferencias)] }}; font-weight:bold">{{ trim($valorNormaQuimica) !== '' ? trim($valorNormaQuimica) : '---' }}</span>
                                        @endif
                                    @endforeach
                                    @if(empty($filaNorma['Referencias']) && $indiceNormaQuimica === 0)
                                        @php $valorNormaQuimicaEncontrado = true; @endphp
                                        <span style="color: {{ $coloresReferencias[$indiceNormaQuimica] ?? $paletaSeguraReferencias[$indiceNormaQuimica % count($paletaSeguraReferencias)] }}; font-weight:bold">{{ trim(\App\Services\ComposicionNormaIM::abreviarLimites((string) ($filaNorma['Composicion'] ?? ''))) ?: '---' }}</span>
                                    @endif
                                    @if(!$valorNormaQuimicaEncontrado)
                                        <span style="color: {{ $coloresReferencias[$indiceNormaQuimica] ?? $paletaSeguraReferencias[$indiceNormaQuimica % count($paletaSeguraReferencias)] }}; font-weight:bold">---</span>
                                    @endif
                                </td>
                                @endfor
                            @else
                            <td>
                                @if(!empty($filaNorma['Referencias']))
                                    @foreach($filaNorma['Referencias'] as $referenciaQuimica)
                                        @if(!$loop->first) / @endif
                                        <span style="color: {{ $coloresReferencias[$referenciaQuimica['indice'] ?? 0] ?? $paletaSeguraReferencias[($referenciaQuimica['indice'] ?? 0) % count($paletaSeguraReferencias)] }}; font-weight: bold;">{{ \App\Services\ComposicionNormaIM::abreviarLimites((string) ($referenciaQuimica['valor'] ?? '—')) }}</span>
                                    @endforeach
                                @else
                                    {{ \App\Services\ComposicionNormaIM::abreviarLimites((string) ($filaNorma['Composicion'] ?? '')) }}
                                @endif
                            </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if(!empty($NormaIM['Notas_Composicion']))
                    <div style="margin-top: 6px; font-size: {{ empty($Datos_Equipo['SEPARAR_NORMA_MTR']) ? '8px' : '9px' }}; text-align: left;">
                        @foreach($NormaIM['Notas_Composicion'] as $notaComposicion)
                            <div style="margin-top: 4px; color: {{ $coloresReferencias[$notaComposicion['indice'] ?? 0] ?? $paletaSeguraReferencias[($notaComposicion['indice'] ?? 0) % count($paletaSeguraReferencias)] }};">
                                <span style="white-space: pre-line;">* {{ $notaComposicion['texto'] ?? '' }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </td>
            <td class="capturaComposicion">
                <div class="bloqueCapturaQuimica">
                    <div class="tituloCapturaQuimica">
                        <span class="label-es">
                            VALORES OBTENIDOS DE LA PIEZA ANALIZADA
                        </span>
                        <span class="label-en">
                            Values Obtained From the Analyzed Piece
                        </span>
                    </div>
                    @if(!empty($CapturaXrf))
                        <img class="imagenCapturaQuimica" src="{{ $CapturaXrf }}" alt="Captura del análisis químico">
                    @endif
                </div>
            </td>
        </tr>
        </tbody>
    </table>
</div>
@endif
</body>
</html>
