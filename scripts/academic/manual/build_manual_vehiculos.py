"""Genera el manual de usuario de la APK del módulo de gestión de vehículos.

El documento sigue la estructura y el formato de Manual-Equipo.pdf:
portada, índice, secciones numeradas, tablas, pasos, mensajes, glosario,
soporte y control de versiones.

Uso:
    python scripts/academic/manual/build_manual_vehiculos.py
"""

from __future__ import annotations

from html import escape
from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER, TA_LEFT
from reportlab.lib.pagesizes import letter
from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet
from reportlab.lib.units import mm
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import (
    BaseDocTemplate,
    Frame,
    KeepTogether,
    PageBreak,
    PageTemplate,
    Paragraph,
    Spacer,
    Table,
    TableStyle,
)
from reportlab.platypus.tableofcontents import TableOfContents

ROOT = Path(__file__).resolve().parents[3]
OUT = ROOT / "MANUAL_USUARIO_MODULO_VEHICULOS.pdf"
FONT_DIR = Path(r"C:\Windows\Fonts")

TOTAL_PAGES = 0
NAVY = colors.HexColor("#123A5A")
LIGHT = colors.HexColor("#EEF3F7")
LINE = colors.HexColor("#B8C6D1")
MUTED = colors.HexColor("#526273")
WARNING = colors.HexColor("#FFF3D6")


def register_fonts() -> None:
    pdfmetrics.registerFont(TTFont("Arial", str(FONT_DIR / "arial.ttf")))
    pdfmetrics.registerFont(TTFont("Arial-Bold", str(FONT_DIR / "arialbd.ttf")))
    pdfmetrics.registerFont(TTFont("Arial-Italic", str(FONT_DIR / "ariali.ttf")))
    pdfmetrics.registerFont(
        TTFont("Arial-BoldItalic", str(FONT_DIR / "arialbi.ttf"))
    )
    pdfmetrics.registerFontFamily(
        "Arial",
        normal="Arial",
        bold="Arial-Bold",
        italic="Arial-Italic",
        boldItalic="Arial-BoldItalic",
    )


register_fonts()

styles = getSampleStyleSheet()
BODY = ParagraphStyle(
    "Body",
    parent=styles["BodyText"],
    fontName="Arial",
    fontSize=9.6,
    leading=13.4,
    alignment=TA_LEFT,
    spaceAfter=5,
)
SMALL = ParagraphStyle(
    "Small",
    parent=BODY,
    fontSize=8.5,
    leading=11.5,
    textColor=MUTED,
)
H1 = ParagraphStyle(
    "H1Manual",
    parent=BODY,
    fontName="Arial-Bold",
    fontSize=14,
    leading=17,
    textColor=NAVY,
    spaceBefore=0,
    spaceAfter=9,
)
H2 = ParagraphStyle(
    "H2Manual",
    parent=BODY,
    fontName="Arial-Bold",
    fontSize=11.2,
    leading=14,
    textColor=NAVY,
    spaceBefore=9,
    spaceAfter=5,
)
H3 = ParagraphStyle(
    "H3Manual",
    parent=BODY,
    fontName="Arial-Bold",
    fontSize=9.8,
    leading=12.5,
    textColor=MUTED,
    spaceBefore=6,
    spaceAfter=3,
)
STEP = ParagraphStyle(
    "Step", parent=BODY, leftIndent=14, firstLineIndent=-14, spaceAfter=3
)
SUBSTEP = ParagraphStyle(
    "Substep", parent=BODY, leftIndent=28, firstLineIndent=-12, spaceAfter=2
)
BULLET = ParagraphStyle(
    "Bullet", parent=BODY, leftIndent=13, firstLineIndent=-11, spaceAfter=3
)
CELL = ParagraphStyle(
    "Cell", parent=BODY, fontSize=8.4, leading=11, spaceAfter=0
)
CELL_HEAD = ParagraphStyle(
    "CellHead",
    parent=CELL,
    fontName="Arial-Bold",
    textColor=colors.white,
)
COVER_TITLE = ParagraphStyle(
    "CoverTitle",
    parent=BODY,
    fontName="Arial-Bold",
    fontSize=20,
    leading=24,
    alignment=TA_CENTER,
    textColor=NAVY,
    spaceAfter=8,
)
COVER_SUB = ParagraphStyle(
    "CoverSub",
    parent=BODY,
    fontName="Arial-Bold",
    fontSize=13,
    leading=17,
    alignment=TA_CENTER,
    spaceAfter=18,
)
META = ParagraphStyle(
    "Meta", parent=BODY, fontSize=9.3, leading=13, spaceAfter=4
)
TOCHEAD = ParagraphStyle(
    "TocHeading",
    parent=BODY,
    fontName="Arial-Bold",
    fontSize=11.2,
    leading=14,
    textColor=NAVY,
    spaceBefore=0,
    spaceAfter=8,
)


class ManualDoc(BaseDocTemplate):
    """Documento con encabezado/pie y índice automático."""

    def __init__(self, filename: Path, total_pages: int, **kwargs):
        self.total_pages = total_pages
        super().__init__(str(filename), **kwargs)

    def afterFlowable(self, flowable) -> None:
        if not isinstance(flowable, Paragraph):
            return
        name = getattr(flowable.style, "name", "")
        if name == "H1Manual":
            self.notify("TOCEntry", (0, flowable.getPlainText(), self.page))
        elif name == "H2Manual":
            self.notify("TOCEntry", (1, flowable.getPlainText(), self.page))
        elif name == "H3Manual":
            self.notify("TOCEntry", (2, flowable.getPlainText(), self.page))


def draw_page(canvas, doc) -> None:
    canvas.saveState()
    width, height = letter
    canvas.setFillColor(colors.HexColor("#183B56"))

    canvas.setFont("Arial-Bold", 7.8)
    canvas.drawString(40, height - 34, "CÓDIGO: PRO-SGLE-VEH-")
    canvas.drawString(40, height - 45, "VERSIÓN: 0")
    canvas.drawString(40, height - 56, "EMISIÓN: 2024-XX-XX")
    canvas.drawRightString(
        width - 40,
        height - 34,
        f"Página {doc.page} de {doc.total_pages or 0}",
    )

    canvas.setFont("Arial", 7.2)
    canvas.setFillColor(MUTED)
    canvas.drawString(
        40,
        height - 68,
        "Documento Controlado, prohibida su reproducción parcial o total sin "
        "autorización. Propiedad de AICO S.C., Documento Confidencial.",
    )
    canvas.setFont("Arial-Bold", 8.6)
    canvas.setFillColor(NAVY)
    canvas.drawCentredString(width / 2, height - 82, "MANUAL DE USUARIO")

    canvas.setStrokeColor(LINE)
    canvas.setLineWidth(0.5)
    canvas.line(40, height - 88, width - 40, height - 88)
    canvas.line(40, 42, width - 40, 42)
    canvas.setFont("Arial", 7)
    canvas.setFillColor(MUTED)
    canvas.drawString(40, 30, "S’AICO · Módulo de gestión de vehículos · APK")
    canvas.drawRightString(width - 40, 30, "Uso interno")
    canvas.restoreState()


def make_doc(total_pages: int) -> ManualDoc:
    frame = Frame(
        40,
        50,
        letter[0] - 80,
        letter[1] - 148,
        id="content",
        leftPadding=0,
        rightPadding=0,
        topPadding=0,
        bottomPadding=0,
    )
    template = PageTemplate(id="manual", frames=[frame], onPage=draw_page)
    doc = ManualDoc(
        OUT,
        total_pages=total_pages,
        pagesize=letter,
        title="Manual de usuario · Módulo de gestión de vehículos · S’AICO",
        author="Pedro Eduardo Euan Graniel / Francisco Chable Felix",
        subject="Uso de la APK del módulo de gestión de vehículos",
        leftMargin=40,
        rightMargin=40,
        topMargin=98,
        bottomMargin=50,
    )
    doc.addPageTemplates([template])
    return doc


def p(text: str, style=BODY):
    return Paragraph(text, style)


def plain(text: str, style=BODY):
    return Paragraph(escape(text), style)


def step(number: int, text: str):
    return p(f"<b>{number}.</b> {escape(text)}", STEP)


def substep(text: str):
    return p(f"<b>o</b> {escape(text)}", SUBSTEP)


def bullet(text: str, style=BULLET):
    return Paragraph(f"• {escape(text)}", style)


def meta(label: str, text: str):
    return p(f"<b>{escape(label)}</b> {escape(text)}", META)


def note(label: str, text: str, warn: bool = False):
    inner = p(f"<b>{escape(label)}</b> {escape(text)}", SMALL)
    t = Table([[inner]], colWidths=[letter[0] - 80])
    t.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (-1, -1), WARNING if warn else LIGHT),
                ("BOX", (0, 0), (-1, -1), 0.5, LINE),
                ("LEFTPADDING", (0, 0), (-1, -1), 8),
                ("RIGHTPADDING", (0, 0), (-1, -1), 8),
                ("TOPPADDING", (0, 0), (-1, -1), 6),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 6),
            ]
        )
    )
    return t


def tbl(headers: list[str], rows: list[list[str]], widths: list[float]):
    data = [[p(escape(h), CELL_HEAD) for h in headers]]
    for row in rows:
        data.append(
            [
                p(escape(str(cell)).replace("\n", "<br/>"), CELL)
                for cell in row
            ]
        )
    table = Table(data, colWidths=widths, repeatRows=1, hAlign="LEFT")
    table.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (-1, 0), NAVY),
                ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, LIGHT]),
                ("GRID", (0, 0), (-1, -1), 0.45, LINE),
                ("VALIGN", (0, 0), (-1, -1), "TOP"),
                ("LEFTPADDING", (0, 0), (-1, -1), 5),
                ("RIGHTPADDING", (0, 0), (-1, -1), 5),
                ("TOPPADDING", (0, 0), (-1, -1), 4),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 4),
            ]
        )
    )
    return table


def h1(text: str, new_page: bool = True):
    out = []
    if new_page:
        out.append(PageBreak())
    out.append(p(escape(text), H1))
    return out


def h2(text: str):
    return p(escape(text), H2)


def h3(text: str):
    return p(escape(text), H3)


def cover(story: list) -> None:
    story.extend(
        [
            Spacer(1, 44 * mm),
            p("MANUAL DE USUARIO", COVER_TITLE),
            p("MÓDULO DE GESTIÓN DE VEHÍCULOS", COVER_SUB),
            plain("Aplicación móvil S’AICO Vehículos · APK de trabajo Fase 5.4", SMALL),
            Spacer(1, 18 * mm),
        ]
    )
    rows = [
        ["Nombre del sistema", "S’AICO"],
        ["Módulo", "Gestión de vehículos (APK)"],
        [
            "Empresa",
            "ASESORÍA E INSPECCIÓN EN CONSTRUCCIÓN COSTA AFUERA",
        ],
        ["Logotipo", "S’AICO Vehículos"],
        [
            "Autor",
            "PEDRO EDUARDO EUAN GRANIEL\nFRANCISCO CHABLE FELIX",
        ],
        ["Fecha de elaboración", "10 de DICIEMBRE de 2026"],
        ["Versión de Manual #", "0"],
        [
            "Archivo de la APK",
            "app-fase5-4-litros-debug.apk",
        ],
    ]
    t = tbl(["Dato", "Información"], rows, [52 * mm, 110 * mm])
    story.append(t)
    story.append(Spacer(1, 14 * mm))
    story.append(
        p(
            "Este documento describe el uso operativo de la APK. La interfaz "
            "puede adaptarse al tamaño de la pantalla del dispositivo.",
            SMALL,
        )
    )


def contents(story: list) -> None:
    story.append(PageBreak())
    story.append(p("Contenido", TOCHEAD))
    toc = TableOfContents()
    toc.levelStyles = [
        ParagraphStyle(
            "TOC0",
            fontName="Arial-Bold",
            fontSize=9,
            leading=12,
            leftIndent=0,
            firstLineIndent=0,
            textColor=NAVY,
        ),
        ParagraphStyle(
            "TOC1",
            fontName="Arial",
            fontSize=8.7,
            leading=11.5,
            leftIndent=12,
            firstLineIndent=0,
        ),
        ParagraphStyle(
            "TOC2",
            fontName="Arial",
            fontSize=8.3,
            leading=11,
            leftIndent=24,
            firstLineIndent=0,
            textColor=MUTED,
        ),
    ]
    story.append(toc)


def build_story() -> list:
    s: list = []
    cover(s)
    contents(s)

    # 2. Introducción
    s += h1("2. Introducción")
    s.append(
        plain(
            "S’AICO es un sistema utilizado para la gestión y control de "
            "información operativa de la empresa ASESORÍA E INSPECCIÓN EN "
            "CONSTRUCCIÓN COSTA AFUERA. La APK del módulo de gestión de "
            "vehículos permite solicitar unidades, registrar salidas y entradas "
            "con checklists, consultar el historial operativo, capturar cargas "
            "de combustible y consultar estimaciones de apoyo para planeación."
        )
    )
    s.append(
        plain(
            "Este manual describe, de forma práctica y paso a paso, el uso de "
            "la aplicación móvil. Está dirigido a choferes, solicitantes, "
            "personal administrativo y perfiles con acceso a las funciones de "
            "vehículos y combustible."
        )
    )

    # 3. Objetivo
    s += h1("3. Objetivo")
    s.append(
        plain(
            "Orientar al usuario en el uso correcto de la APK del módulo de "
            "gestión de vehículos, explicando el ingreso, la navegación, la "
            "captura de solicitudes y checklists, el registro de combustible y "
            "la consulta de indicadores y estimaciones."
        )
    )

    # 4. Alcance
    s += h1("4. Alcance")
    s.append(plain("Este manual cubre únicamente las siguientes funciones:"))
    for item in [
        "Instalación de la APK y conexión con el servicio móvil.",
        "Inicio de sesión, navegación principal y cierre de sesión.",
        "Solicitud de vehículos y validaciones de documentación.",
        "Registro del checklist de salida y del checklist de entrada.",
        "Consulta del historial de salidas y de checklists guardados.",
        "Registro y consulta de cargas de combustible.",
        "Consulta de analítica operativa (resumen, tendencia y calidad).",
        "Consulta de predicciones, estimaciones y comparaciones de combustible.",
        "Mensajes, solución de problemas y datos de soporte.",
    ]:
        s.append(bullet(item))

    # 5. Requisitos
    s += h1("5. Requisitos de acceso")
    s.append(
        tbl(
            ["Requisito", "Detalle"],
            [
                [
                    "Dispositivo",
                    "Teléfono o tableta Android con espacio suficiente para instalar la APK.",
                ],
                [
                    "Conexión",
                    "Acceso a la red corporativa o a Tailscale. La APK está compilada contra "
                    "http://100.124.207.117:8001/api/mobile/v1.",
                ],
                [
                    "Credenciales",
                    "Correo electrónico y contraseña asignados por el administrador del sistema.",
                ],
                [
                    "Permisos",
                    "Perfil/rol con acceso al módulo de vehículos. Las opciones Combustible y "
                    "Predicciones se muestran solo para Administrador o Super Administrador.",
                ],
                [
                    "Cámara y archivos",
                    "Permisos de cámara/galería para adjuntar evidencias y comprobantes.",
                ],
                [
                    "Servicios del servidor",
                    "La base académica y la API móvil deben estar activas. Si no lo están, "
                    "solicite al administrador que inicie los servicios antes de usar la APK.",
                ],
            ],
            [40 * mm, 122 * mm],
        )
    )

    # 6. Acceso
    s += h1("6. Acceso a la APK")
    s.append(h2("6.1 Instalar la APK"))
    for i, text in enumerate(
        [
            "Obtenga el archivo app-fase5-4-litros-debug.apk del administrador.",
            "Cópielo al dispositivo Android y ábralo desde el administrador de archivos.",
            "Si el sistema solicita permiso, active la opción de instalar aplicaciones de fuentes desconocidas solo para esta instalación.",
            "Confirme la instalación y abra la aplicación S’AICO Vehículos.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        note(
            "Nota:",
            "La APK es una compilación de trabajo para el entorno académico; no requiere Play Store. "
            "El hash SHA-256 de verificación es "
            "1E7EEBE48A28DEE87705A864D25CB24CB2CCE016C2CAC1442156540FF8A001DF.",
        )
    )

    s.append(h2("6.2 Conectividad con el servicio"))
    for i, text in enumerate(
        [
            "En el dispositivo Android, abra Tailscale y confirme que está conectado.",
            "Verifique que el nodo del servidor (100.124.207.117) aparezca disponible.",
            "Si la aplicación muestra un error de red, compruebe la conexión y solicite al administrador que la API móvil esté publicada en el puerto 8001.",
            "No cambie la URL desde la APK: la dirección del servicio ya viene compilada.",
        ],
        start=1,
    ):
        s.append(step(i, text))

    s.append(h2("6.3 Iniciar sesión"))
    for i, text in enumerate(
        [
            "Abra la aplicación. Si la sesión anterior finalizó, verá el aviso “Tu sesión ha finalizado. Inicia sesión nuevamente.”",
            "En el campo Correo, ingrese el correo asignado por el administrador.",
            "En el campo Contraseña, ingrese su contraseña. El ícono de ojo permite mostrar u ocultar el texto.",
            "Haga clic en Ingresar.",
            "El sistema abrirá la pantalla principal SAICO. Si las credenciales son incorrectas, se mostrará el motivo del error en la misma pantalla.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        tbl(
            ["Mensaje", "Qué hacer"],
            [
                ["Ingresa tu correo.", "Capture un correo válido."],
                ["Ingresa tu contrasena.", "Capture la contraseña asignada."],
                [
                    "No se pudo comprobar la sesión. Comprueba tu conexión.",
                    "Revise Tailscale o la red y use Reintentar.",
                ],
            ],
            [72 * mm, 90 * mm],
        )
    )

    s.append(h2("6.4 Pantalla principal y navegación"))
    s.append(
        plain(
            "En la parte superior se muestran el saludo del usuario y tres "
            "botones: Actualizar (flecha circular), Cerrar sesión y Analítica. "
            "Debajo se encuentran las pestañas Solicitar, Salida y entrada e "
            "Historial."
        )
    )
    s.append(
        tbl(
            ["Pestaña", "Contenido principal"],
            [
                [
                    "Solicitar",
                    "Accesos a Combustible y Predicciones (según rol), estado de vehículos "
                    "disponibles y botón Nueva solicitud o Ir a salida y entrada.",
                ],
                [
                    "Salida y entrada",
                    "Datos de la salida activa, botones Registrar salida / Ver salida y "
                    "Registrar entrada / Ver entrada.",
                ],
                [
                    "Historial",
                    "Lista de salidas con folio, chofer, estatus y botón Registrar salida o Ver registro.",
                ],
            ],
            [40 * mm, 122 * mm],
        )
    )
    s.append(
        note(
            "Nota:",
            "Si existe una salida activa, no se puede crear otra solicitud hasta finalizarla. "
            "El botón Cerrar sesión solicita confirmación implícita al ejecutarse y devuelve a la pantalla de acceso.",
        )
    )

    # 7. Solicitar vehículo
    s += h1("7. Solicitar un vehículo")
    s.append(meta("Ruta:", "Inicio > Solicitar > Nueva solicitud."))
    s.append(
        meta(
            "Propósito:",
            "Registrar una salida con vehículo, chofer, solicitante, fecha y motivo.",
        )
    )
    s.append(h2("7.1 Cómo acceder"))
    for i, text in enumerate(
        [
            "En la pestaña Solicitar, verifique que no aparezca el aviso “Tienes una salida activa…”.",
            "Haga clic en Nueva solicitud.",
            "El sistema abrirá la pantalla Nueva salida.",
        ],
        start=1,
    ):
        s.append(step(i, text))

    s.append(h2("7.2 Campos de la solicitud"))
    s.append(
        tbl(
            ["Campo", "Descripción / cómo llenarlo"],
            [
                [
                    "Vehículo",
                    "Seleccione una unidad de la lista. Solo se muestran vehículos con documentación completa.",
                ],
                [
                    "Chofer",
                    "Seleccione al responsable de conducir. El sistema verifica la vigencia de su licencia a la fecha de salida.",
                ],
                [
                    "Solicitante",
                    "Seleccione quién solicita el vehículo. Debe tener permiso para solicitar.",
                ],
                [
                    "Fecha de salida",
                    "Se muestra en formato dd/MM/yyyy HH:mm. Use el ícono de calendario para editarla. No puede ser anterior a la hora actual ni superar 30 días hacia adelante.",
                ],
                [
                    "Motivo",
                    "Describa el motivo de la salida. Máximo 255 caracteres.",
                ],
            ],
            [38 * mm, 124 * mm],
        )
    )
    s.append(
        plain(
            "A la derecha (o debajo, en pantallas estrechas) se muestran la "
            "tarjeta del vehículo y tres avisos: Documentación, Licencia del "
            "chofer y Solicitante. Un aviso en verde indica que la condición "
            "es adecuada; si aparece en rojo, corrija la selección."
        )
    )

    s.append(h2("7.3 Validaciones y resultado esperado"))
    s.append(bullet("Selecciona un vehículo."))
    s.append(bullet("Selecciona un chofer."))
    s.append(bullet("Selecciona un solicitante."))
    s.append(
        bullet("Indica una fecha y hora válidas, no anteriores a la actual.")
    )
    s.append(bullet("Escribe el motivo de la salida."))
    s.append(bullet("El motivo no puede superar 255 caracteres."))
    s.append(
        p(
            "<b>Resultado esperado:</b> al guardar aparece el mensaje "
            "“Salida registrada correctamente.” y la aplicación vuelve al "
            "inicio en la pestaña Solicitar.",
            BODY,
        )
    )

    # 8. Salida y entrada
    s += h1("8. Salida y entrada de vehículos")
    s.append(meta("Ruta:", "Inicio > Salida y entrada."))
    s.append(
        meta(
            "Propósito:",
            "Registrar el estado del vehículo al salir y al regresar.",
        )
    )
    s.append(h2("8.1 Ver la salida activa"))
    for i, text in enumerate(
        [
            "Abra la pestaña Salida y entrada.",
            "Si no hay salida activa, verá “No tienes una salida activa.” y un botón para ir a Solicitar vehículo.",
            "Si hay salida activa, se muestran el vehículo, el chofer y la hora de salida registrada.",
            "Use Registrar salida si aún no se capturó el checklist de salida; use Ver salida para consultarlo.",
            "El botón Registrar entrada permanece deshabilitado hasta que la salida esté guardada. Después cambia a Ver entrada cuando la entrada ya fue registrada.",
        ],
        start=1,
    ):
        s.append(step(i, text))

    s.append(h2("8.2 Registrar checklist de salida"))
    s.append(
        plain(
            "El formulario muestra la ficha del vehículo, el chofer, el "
            "solicitante y la fecha de salida. Primero capture la Hora real de "
            "salida; se usa la hora local del celular y no puede ser futura."
        )
    )
    s.append(
        tbl(
            ["Sección", "Campos y acciones"],
            [
                [
                    "Datos generales",
                    "Nivel de gasolina (Lleno, 3/4, 1/2, 1/4, Vacio); Kilometraje; Líquido limpia "
                    "parabrisas, Aceite, Anticongelante y Líquido de frenos (suficiente, escaso, "
                    "no_hay); Estado general de llantas (buen_estado, regular, malo); calibración "
                    "por tanteo de las cuatro llantas (baja, normal, alta); Limpio exterior e "
                    "interior; y Observaciones (máximo 500 caracteres).",
                ],
                [
                    "Herramientas",
                    "Marque las piezas disponibles: Llantas, Extintor, Cables para corriente, Gato "
                    "hidraulico, Llave de cruz y Llanta de refaccion.",
                ],
                [
                    "Documentos",
                    "Consulte Licencia de conducir, Tarjeta de circulacion y Poliza de seguro. "
                    "El panel indica si cada documento está vigente.",
                ],
                [
                    "Evidencias",
                    "Adjunte exactamente tres fotografías desde la cámara o la galería. Después "
                    "haga clic en Guardar checklist.",
                ],
            ],
            [36 * mm, 126 * mm],
        )
    )
    s.append(
        note(
            "Precaución:",
            "El kilometraje de salida no puede ser menor al kilometraje actual registrado para el vehículo. "
            "Si falta un campo, aparece el aviso “No se puede guardar el checklist” con la lista de pendientes.",
            warn=True,
        )
    )
    s.append(
        plain(
            "Resultado esperado: mensaje “Checklist de salida guardado "
            "correctamente.” y el botón de la salida activa cambia a Ver salida."
        )
    )

    s.append(h2("8.3 Registrar checklist de entrada"))
    for i, text in enumerate(
        [
            "En la pestaña Salida y entrada, haga clic en Registrar entrada.",
            "Capture la Hora real de regreso (no puede ser futura).",
            "En Datos generales, seleccione Nivel de gasolina al regresar y capture el Kilometraje final. El texto de ayuda muestra el kilometraje registrado a la salida.",
            "Complete líquidos, estado de llantas, calibración, limpieza y observaciones.",
            "En Evidencias, adjunte exactamente tres fotografías.",
            "Haga clic en Finalizar salida.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        note(
            "Validación:",
            "El kilometraje final debe ser mayor al kilometraje de salida. Si es igual o menor, el sistema muestra "
            "“El kilometraje final debe ser mayor a # km.”",
            warn=True,
        )
    )
    s.append(
        plain(
            "Resultado esperado: mensaje “Checklist de entrada guardado "
            "correctamente.” La salida queda finalizada y puede consultarse en "
            "el Historial."
        )
    )

    s.append(h2("8.4 Consultar un checklist guardado"))
    for i, text in enumerate(
        [
            "Abra la pestaña Salida y entrada o Historial.",
            "Haga clic en Ver salida, Ver entrada o Ver registro según el caso.",
            "Revise las secciones Registro, Responsables, Lecturas registradas, Fluidos, Llantas y limpieza, Observaciones, Herramientas, Documentos y Evidencias.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        note(
            "Nota:",
            "Si el checklist no existe para ese tipo de movimiento, aparece “Checklist no disponible”. "
            "La galería de evidencias permite abrir cada fotografía adjunta.",
        )
    )

    # 9. Historial
    s += h1("9. Historial de salidas")
    s.append(meta("Ruta:", "Inicio > Historial."))
    s.append(
        meta(
            "Propósito:",
            "Consultar las salidas registradas y acceder a sus checklists.",
        )
    )
    s.append(
        plain(
            "Cada tarjeta muestra el vehículo, el folio, el chofer, el estatus "
            "y, cuando existe, la fecha de salida. El botón cambia entre "
            "Registrar salida y Ver registro según el avance del movimiento."
        )
    )
    s.append(bullet("Si no hay registros: “Aún no hay salidas registradas.”"))
    s.append(
        bullet(
            "Si hay más páginas, use Cargar más. En caso de falla, aparece Reintentar."
        )
    )
    s.append(
        bullet(
            "Use el botón Actualizar de la parte superior para recargar la información."
        )
    )

    # 10. Combustible
    s += h1("10. Combustible")
    s.append(meta("Ruta:", "Inicio > Solicitar > Combustible."))
    s.append(
        meta(
            "Propósito:",
            "Registrar cargas de combustible por vehículo y consultar su historial.",
        )
    )
    s.append(
        note(
            "Nota:",
            "El acceso Combustible aparece solo para los perfiles Administrador y Super Administrador.",
        )
    )
    s.append(h2("10.1 Registrar una carga"))
    for i, text in enumerate(
        [
            "En la pantalla Combustible, seleccione el vehículo en el selector Vehículo.",
            "Haga clic en Registrar carga. El sistema abre Nueva carga con la fecha actual y el kilometraje del vehículo precargados.",
            "Capture los campos indicados en la tabla siguiente.",
            "Haga clic en Guardar carga.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        tbl(
            ["Campo", "Descripción / cómo llenarlo"],
            [
                [
                    "Fecha de carga (AAAA-MM-DD)",
                    "Fecha en que se realizó el abastecimiento.",
                ],
                [
                    "Kilometraje",
                    "Entero no negativo. Debe corresponder al odómetro del vehículo en la carga.",
                ],
                [
                    "Litros",
                    "Cantidad mayor a cero, hasta 999999.999.",
                ],
                [
                    "Costo total (MXN)",
                    "Importe pagado, entre 0 y 99999999.99.",
                ],
                [
                    "Precio por litro",
                    "Se calcula automáticamente a partir de litros y costo. No se captura manualmente.",
                ],
                [
                    "Tipo de combustible",
                    "magna, premium, diesel u otro.",
                ],
                [
                    "Estación / proveedor",
                    "Opcional, hasta 150 caracteres.",
                ],
                [
                    "Tanque lleno",
                    "Marque la casilla si la carga completó el tanque.",
                ],
                [
                    "Observaciones",
                    "Opcional, hasta 1000 caracteres.",
                ],
                [
                    "Comprobante",
                    "Opcional: fotografía JPG/PNG de hasta 10 MB desde Cámara o Galería. Los PDF existentes se consultan con el enlace del historial.",
                ],
            ],
            [50 * mm, 112 * mm],
        )
    )
    s.append(
        note(
            "Resultado esperado:",
            "aparece el mensaje “Carga de combustible registrada.” y la nueva carga se muestra en el historial del vehículo.",
        )
    )

    s.append(h2("10.2 Consultar el historial de cargas"))
    for i, text in enumerate(
        [
            "En Combustible, elija el vehículo deseado.",
            "Revise el encabezado “Historial de cargas · N registros”.",
            "Cada tarjeta muestra fecha, costo total, litros, tipo de combustible, estado del tanque, kilometraje, precio por litro, proveedor, observaciones y enlace del comprobante cuando existe.",
            "Use Cargar más para ver registros adicionales o Actualizar para recargar.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        plain(
            "Si el vehículo no tiene cargas, se muestra “Sin cargas de "
            "combustible registradas.” para ese vehículo."
        )
    )

    # 11. Analítica
    s += h1("11. Analítica operativa")
    s.append(meta("Ruta:", "Inicio > Analítica (ícono de gráfica)."))
    s.append(
        meta(
            "Propósito:",
            "Consultar indicadores de salidas, tendencia mensual y calidad de los registros.",
        )
    )
    s.append(h2("11.1 Filtros"))
    for i, text in enumerate(
        [
            "Haga clic en Filtros · Todo el historial o en Filtros activos.",
            "Elija un periodo con Elegir periodo; se aplica por fecha de salida.",
            "Seleccione un vehículo o deje Todos los visibles.",
            "Use Limpiar filtros para volver al historial completo.",
        ],
        start=1,
    ):
        s.append(step(i, text))

    s.append(h2("11.2 Pestañas"))
    s.append(
        tbl(
            ["Pestaña", "Información mostrada"],
            [
                [
                    "Resumen",
                    "Tiempo declarado, cobertura de horas, salidas totales, finalizadas y activas, "
                    "kilómetros válidos, intervalo administrativo y cobertura de checklists.",
                ],
                [
                    "Tendencia",
                    "Gráfica mensual. Se muestran únicamente los meses con registros.",
                ],
                [
                    "Calidad",
                    "Estado del vehículo, frecuencias del periodo, última revisión por unidad y revisión de registros con alertas.",
                ],
            ],
            [34 * mm, 128 * mm],
        )
    )
    s.append(
        note(
            "Cómo leer los indicadores:",
            "El tiempo declarado es capturado por el usuario, no medido físicamente. El intervalo administrativo "
            "va de la salida registrada al cierre y no representa el tiempo real de viaje. Un valor ausente se muestra como “Sin datos”.",
        )
    )

    # 12. Académica
    s += h1("12. Consulta académica de combustible")
    s.append(meta("Ruta:", "Inicio > Solicitar > Predicciones."))
    s.append(
        meta(
            "Propósito:",
            "Consultar estimaciones de costo y litros a partir de la distancia indicada y de los registros capturados para cada vehículo.",
        )
    )
    s.append(
        note(
            "Nota:",
            "El acceso Predicciones aparece solo para los perfiles Administrador y Super Administrador. "
            "Los cálculos son apoyo para planeación; no son valores exactos garantizados.",
        )
    )

    s.append(h2("12.1 Predicciones"))
    for i, text in enumerate(
        [
            "En la pantalla Predicciones, use Estimación de combustible para abrir el cálculo por recorrido.",
            "Seleccione Comparar vehículos, Rendimiento histórico o Estimado vs. registrado para consultas adicionales.",
            "Revise el Pronóstico semanal. Si el servicio no tiene información suficiente, las tarjetas muestran “Datos insuficientes” y los valores de kilómetros y gasto quedan con guion.",
            "Use Actualizar o deslice hacia abajo para recargar el pronóstico.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        note(
            "¿Por qué faltan datos?",
            "El pronóstico semanal requiere una distancia futura estimada con historial validado. "
            "El cálculo por recorrido usa la distancia que usted indica y no sustituye ese pronóstico.",
        )
    )

    s.append(h2("12.2 Estimación de combustible"))
    for i, text in enumerate(
        [
            "Haga clic en Estimación de combustible.",
            "En 1. Vehículo, elija la unidad. El texto muestra el intervalo de kilómetros observado en sus registros.",
            "En 2. Distancia del viaje, escriba los kilómetros del recorrido. Use punto o coma como separador decimal.",
            "Haga clic en Calcular estimación.",
            "Revise la gráfica, el Costo estimado en MXN y las tarjetas Litros estimados, Presupuesto por litros y Rendimiento del vehículo.",
            "Si desea conocer la metodología, haga clic en ¿Cómo se calcula?",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        tbl(
            ["Elemento", "Significado"],
            [
                [
                    "Puntos azules",
                    "Cargas registradas del vehículo con odómetro y costo. Cada punto se puede detallar en Ver detalle del cálculo con fecha, km, MXN y $/L.",
                ],
                [
                    "Punto rojo",
                    "Tu recorrido: distancia indicada y costo estimado.",
                ],
                [
                    "Línea azul",
                    "Ajuste de mínimos cuadrados entre kilómetros recorridos y costo de las cargas del vehículo.",
                ],
                [
                    "Fuera de rango",
                    "Si la distancia está fuera del intervalo observado, aparece una advertencia y el resultado se marca como extrapolación.",
                ],
            ],
            [40 * mm, 122 * mm],
        )
    )
    s.append(
        note(
            "Importante:",
            "Puede calcular cualquier distancia positiva. Los vehículos sin cargas con odómetro no "
            "muestran gráfica ni estimación por recorrido. El presupuesto por litros usa un precio "
            "histórico y es un método distinto de la regresión; los importes no se suman.",
        )
    )

    s.append(h2("12.3 Comparar vehículos"))
    for i, text in enumerate(
        [
            "En Predicciones, haga clic en Comparar vehículos.",
            "Seleccione Vehículo y Segundo vehículo (deben ser diferentes).",
            "Capture la Distancia común (km).",
            "Haga clic en Comparar estimaciones.",
            "Revise el costo estimado de cada unidad, la diferencia y la nota de eficiencia.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        plain(
            "Un menor importe estimado no significa mayor eficiencia real. Si "
            "la distancia está fuera de los intervalos observados, se muestra "
            "la advertencia de extrapolación."
        )
    )

    s.append(h2("12.4 Rendimiento histórico"))
    for i, text in enumerate(
        [
            "En Predicciones, haga clic en Rendimiento histórico.",
            "Seleccione el vehículo.",
            "Haga clic en Consultar rendimiento.",
            "Revise las tarjetas de Litros estimados, Presupuesto por litros y el apartado expandible Rendimiento del vehículo.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        plain(
            "El apartado Rendimiento del vehículo muestra el número de cargas, "
            "intervalos válidos, cargas sin odómetro, cargas sin estado de "
            "tanque y el balance de km/L cuando es posible calcularlo."
        )
    )

    s.append(h2("12.5 Estimado vs. registrado"))
    for i, text in enumerate(
        [
            "En Predicciones, haga clic en Estimado vs. registrado.",
            "Haga clic en Consultar evaluación.",
            "Revise Comparación histórica y la sección Evaluación original del modelo.",
            "Use las flechas para recorrer las observaciones disponibles.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        plain(
            "Cuando no hay observaciones comparables, se indica que no se "
            "calculan errores históricos. Las métricas mostradas son de apoyo "
            "y no garantizan precisión."
        )
    )

    s.append(h2("12.6 ¿Cómo se calcula?"))
    for i, text in enumerate(
        [
            "En cualquier pantalla de combustible académico, haga clic en ¿Cómo se calcula?.",
            "Revise Detalles del modelo, Evaluación del modelo y Límites de uso.",
            "Si los datos no pudieron cargarse, use Reintentar.",
        ],
        start=1,
    ):
        s.append(step(i, text))
    s.append(
        plain(
            "La pantalla describe la técnica, la versión, las entradas "
            "(vehículo y kilómetros) y las limitaciones. La aplicación no "
            "realiza ajustes automáticos durante el uso; los cálculos se "
            "realizan con la información disponible en el servicio."
        )
    )

    # 13. Mensajes
    s += h1("13. Mensajes y notificaciones")
    s.append(
        tbl(
            ["Mensaje / aviso", "Cuando aparece", "Qué hacer"],
            [
                [
                    "Salida registrada correctamente.",
                    "Después de guardar una solicitud.",
                    "Verifique la salida activa en la pestaña Salida y entrada.",
                ],
                [
                    "Ya existe una salida activa",
                    "Al intentar crear otra solicitud.",
                    "Finalice la salida actual antes de continuar.",
                ],
                [
                    "No se puede guardar el checklist",
                    "Faltan campos, evidencias o la hora es futura.",
                    "Lea la lista de errores y corrija los campos marcados.",
                ],
                [
                    "Debes adjuntar exactamente 3 evidencias fotográficas.",
                    "Al guardar un checklist con menos o más de tres fotos.",
                    "Ajuste la selección de imágenes.",
                ],
                [
                    "Carga de combustible registrada.",
                    "Después de guardar una carga.",
                    "Confirme que la carga aparece en el historial del vehículo.",
                ],
                [
                    "El resultado del envío puede ser incierto.",
                    "Error de red al registrar combustible.",
                    "Revise el historial antes de repetir el envío; no cree una carga duplicada.",
                ],
                [
                    "El modelo académico no está disponible.",
                    "El servicio académico responde sin datos.",
                    "Reintente o consulte al administrador.",
                ],
                [
                    "Datos insuficientes",
                    "No hay historial validado para el pronóstico semanal.",
                    "Consulte la explicación ¿Por qué faltan datos?.",
                ],
                [
                    "Distancia fuera del rango observado",
                    "La distancia indicada supera o queda debajo de los registros del vehículo.",
                    "Interprete el resultado como extrapolación.",
                ],
                [
                    "Sin cargas de combustible registradas.",
                    "El vehículo seleccionado no tiene cargas.",
                    "Registre una carga o elija otro vehículo.",
                ],
            ],
            [55 * mm, 55 * mm, 52 * mm],
        )
    )

    # 14. Solución
    s += h1("14. Solución de problemas")
    s.append(
        tbl(
            ["Problema", "Posible causa", "Solución recomendada"],
            [
                [
                    "No puedo iniciar sesión.",
                    "Correo/contraseña incorrectos o usuario sin acceso.",
                    "Verifique credenciales y confirme con el administrador que su usuario esté activo.",
                ],
                [
                    "La aplicación muestra error de red.",
                    "Tailscale desconectado, API apagada o cambio de red.",
                    "Conecte Tailscale, confirme el nodo del servidor y solicite el inicio de la API en el puerto 8001.",
                ],
                [
                    "No veo Combustible ni Predicciones.",
                    "El perfil no es Administrador o Super Administrador.",
                    "Solicite al administrador la revisión de permisos.",
                ],
                [
                    "No aparecen vehículos disponibles.",
                    "Documentación incompleta o catálogo sin datos.",
                    "Cargue la documentación faltante o consulte al administrador.",
                ],
                [
                    "El kilometraje es rechazado.",
                    "Valor menor al actual, final menor al de salida o no entero.",
                    "Capture un entero válido y coherente con el odómetro.",
                ],
                [
                    "No puedo guardar el checklist.",
                    "Faltan selecciones, fotografías o la hora es futura.",
                    "Revise el aviso con la lista de pendientes y corrija.",
                ],
                [
                    "La gráfica no aparece.",
                    "El vehículo no tiene cargas con odómetro.",
                    "Registre cargas con kilometraje o elija otro vehículo.",
                ],
                [
                    "El pronóstico semanal está vacío.",
                    "No hay distancia futura validada en el historial.",
                    "Use la estimación por recorrido y consulte ¿Por qué faltan datos?.",
                ],
                [
                    "La sesión finalizó sola.",
                    "Tiempo de inactividad o cambio de token.",
                    "Ingrese nuevamente con sus credenciales.",
                ],
            ],
            [47 * mm, 52 * mm, 63 * mm],
        )
    )

    # 15. Glosario
    s += h1("15. Glosario")
    s.append(
        tbl(
            ["Término", "Definición"],
            [
                ["APK", "Archivo de instalación de la aplicación Android."],
                ["Salida activa", "Movimiento de vehículo que aún no se ha finalizado con su checklist de entrada."],
                ["Checklist", "Formulario de verificación del estado del vehículo al salir o al regresar."],
                ["Odómetro / kilometraje", "Lectura acumulada del vehículo capturada en checklists y cargas."],
                ["Carga de combustible", "Registro de litros, costo, fecha y kilometraje de un abastecimiento."],
                ["Rendimiento", "Relación entre distancia recorrida y combustible, expresada en km/L."],
                ["Regresión", "Ajuste matemático que relaciona distancia y costo a partir de registros del vehículo."],
                ["Extrapolación", "Resultado calculado fuera del intervalo de kilómetros observado."],
                ["Rango observado", "Intervalo de kilómetros con registros válidos del vehículo."],
                ["Pronóstico semanal", "Estimación de los próximos siete días cuando existe historial validado."],
                ["Cobertura", "Porcentaje de registros que cumplen una condición, por ejemplo checklists completos."],
                ["Tailscale", "Red privada utilizada para conectar el dispositivo con el servidor de la API."],
            ],
            [42 * mm, 120 * mm],
        )
    )

    # 16. Soporte
    s += h1("16. Datos de soporte")
    s.append(
        tbl(
            ["Dato", "Información"],
            [
                ["Área responsable", "Soporte S’AICO / Área de Sistemas"],
                ["Persona de contacto", "Pedro Eduardo Euan Graniel"],
                ["Correo de soporte", "pedro.euan@aicosc.com"],
                ["Teléfono / extensión", "938 164 9198"],
                ["Horario de atención", "9:00 – 18:30"],
                [
                    "Información a proporcionar al reportar un problema",
                    "Nombre del usuario, dispositivo, fecha/hora, folio o ID del registro, descripción del problema y captura de pantalla.",
                ],
            ],
            [58 * mm, 104 * mm],
        )
    )

    # 17. Control de versiones
    s += h1("17. Control de versiones")
    s.append(
        tbl(
            ["Versión", "Fecha", "Autor", "Descripción del cambio"],
            [
                [
                    "Manual #0",
                    "10 de diciembre de 2026",
                    "PEDRO EDUARDO EUAN GRANIEL\nFRANCISCO CHABLE FELIX",
                    "Creación inicial del manual de usuario de la APK del módulo de gestión de vehículos: acceso, solicitudes, checklists, historial, combustible, analítica y consultas de estimación.",
                ],
            ],
            [24 * mm, 30 * mm, 44 * mm, 64 * mm],
        )
    )
    return s


def render(total_pages: int) -> int:
    doc = make_doc(total_pages)
    doc.multiBuild(build_story())
    return doc.page


if __name__ == "__main__":
    OUT.parent.mkdir(parents=True, exist_ok=True)
    estimated = render(0)
    final = render(estimated)
    print(f"Manual generado: {OUT}")
    print(f"Páginas: {final}")
