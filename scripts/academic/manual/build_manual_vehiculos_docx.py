"""Genera la versión Word (.docx) del manual de usuario de la APK de vehículos.

Reutiliza el contenido del generador PDF (build_manual_vehiculos.py) y lo
convierte a elementos nativos de Word: estilos, tablas, saltos de página,
encabezado/pie y un campo de índice actualizable.

Uso:
    python scripts/academic/manual/build_manual_vehiculos_docx.py
"""

from __future__ import annotations

import html
import re
import sys
from pathlib import Path

from docx import Document
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_TAB_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor
from reportlab.platypus import (
    KeepTogether,
    PageBreak as RLPageBreak,
    Paragraph as RLParagraph,
    Spacer as RLSpacer,
    Table as RLTable,
)
from reportlab.platypus.tableofcontents import TableOfContents

SCRIPT_DIR = Path(__file__).resolve().parent
sys.path.insert(0, str(SCRIPT_DIR))

import build_manual_vehiculos as source  # noqa: E402

ROOT = SCRIPT_DIR.parents[2]
OUT = ROOT / "MANUAL_USUARIO_MODULO_VEHICULOS.docx"

NAVY = RGBColor(0x12, 0x3A, 0x5A)
MUTED = RGBColor(0x52, 0x62, 0x73)
WHITE = RGBColor(0xFF, 0xFF, 0xFF)
LIGHT_HEX = "EEF3F7"
NAVY_HEX = "123A5A"
WARNING_HEX = "FFF3D6"

STYLE_MAP = {
    "Body": "Normal",
    "Small": "Manual Small",
    "H1Manual": "Heading 1",
    "H2Manual": "Heading 2",
    "H3Manual": "Heading 3",
    "Step": "Manual Step",
    "Substep": "Manual Substep",
    "Bullet": "Manual Bullet",
    "CoverTitle": "Manual Cover Title",
    "CoverSub": "Manual Cover Subtitle",
    "Meta": "Manual Meta",
    "TocHeading": "Manual TOC Heading",
    "Cell": "Manual Cell",
    "CellHead": "Manual Cell Head",
    "TOC0": "Normal",
    "TOC1": "Normal",
    "TOC2": "Manual Small",
}

TAG_RE = re.compile(r"(<br\s*/>|</?b>|</?i>)")


def set_cell_shading(cell, fill_hex: str) -> None:
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = tc_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        tc_pr.append(shd)
    shd.set(qn("w:fill"), fill_hex)


def set_repeat_table_header(row) -> None:
    tr_pr = row._tr.get_or_add_trPr()
    tbl_header = OxmlElement("w:tblHeader")
    tbl_header.set(qn("w:val"), "true")
    tr_pr.append(tbl_header)


def add_field(paragraph, instruction: str, placeholder: str = "") -> None:
    run = paragraph.add_run()
    begin = OxmlElement("w:fldChar")
    begin.set(qn("w:fldCharType"), "begin")
    begin.set(qn("w:dirty"), "true")
    run._r.append(begin)

    instr_run = paragraph.add_run()
    instr = OxmlElement("w:instrText")
    instr.set(qn("xml:space"), "preserve")
    instr.text = instruction
    instr_run._r.append(instr)

    sep_run = paragraph.add_run()
    sep = OxmlElement("w:fldChar")
    sep.set(qn("w:fldCharType"), "separate")
    sep_run._r.append(sep)

    if placeholder:
        paragraph.add_run(placeholder)

    end_run = paragraph.add_run()
    end = OxmlElement("w:fldChar")
    end.set(qn("w:fldCharType"), "end")
    end_run._r.append(end)


def add_rich_text(paragraph, raw: str) -> None:
    bold = False
    italic = False
    for token in TAG_RE.split(raw):
        if not token:
            continue
        if token == "<b>":
            bold = True
        elif token == "</b>":
            bold = False
        elif token == "<i>":
            italic = True
        elif token == "</i>":
            italic = False
        elif token.lower().startswith("<br"):
            paragraph.add_run().add_break()
        else:
            run = paragraph.add_run(html.unescape(token))
            run.bold = bold
            run.italic = italic


def configure_styles(doc: Document) -> None:
    normal = doc.styles["Normal"]
    normal.font.name = "Arial"
    normal.font.size = Pt(9.6)
    normal.font.color.rgb = RGBColor(0x22, 0x2B, 0x33)
    normal.paragraph_format.space_after = Pt(5)
    normal.paragraph_format.line_spacing = 1.08

    def custom(name, size=9.6, bold=False, color=None, after=5):
        st = doc.styles.add_style(name, 1)
        st.base_style = normal
        st.font.name = "Arial"
        st.font.size = Pt(size)
        st.font.bold = bold
        if color is not None:
            st.font.color.rgb = color
        st.paragraph_format.space_after = Pt(after)
        return st

    custom("Manual Small", size=8.5, color=MUTED, after=4)
    custom("Manual Meta", size=9.3, after=4)
    custom("Manual Cell", size=8.4, after=0)
    custom("Manual Cell Head", size=8.4, bold=True, color=WHITE, after=0)

    step = custom("Manual Step", after=3)
    step.paragraph_format.left_indent = Pt(14)
    step.paragraph_format.first_line_indent = Pt(-14)

    substep = custom("Manual Substep", after=2)
    substep.paragraph_format.left_indent = Pt(28)
    substep.paragraph_format.first_line_indent = Pt(-12)

    bullet = custom("Manual Bullet", after=3)
    bullet.paragraph_format.left_indent = Pt(13)
    bullet.paragraph_format.first_line_indent = Pt(-11)

    cover_title = custom("Manual Cover Title", size=20, bold=True, color=NAVY, after=8)
    cover_title.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
    cover_sub = custom("Manual Cover Subtitle", size=13, bold=True, after=18)
    cover_sub.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER

    toc_heading = custom("Manual TOC Heading", size=11.2, bold=True, color=NAVY, after=8)

    for name, size in [("Heading 1", 14), ("Heading 2", 11.2), ("Heading 3", 9.8)]:
        st = doc.styles[name]
        st.font.name = "Arial"
        st.font.size = Pt(size)
        st.font.bold = True
        st.font.color.rgb = NAVY if name != "Heading 3" else MUTED
        st.paragraph_format.space_before = Pt(9 if name != "Heading 1" else 0)
        st.paragraph_format.space_after = Pt(6)
        st.paragraph_format.keep_with_next = True


def configure_section(doc: Document) -> None:
    section = doc.sections[0]
    section.top_margin = Inches(1.25)
    section.bottom_margin = Inches(0.72)
    section.left_margin = Inches(0.65)
    section.right_margin = Inches(0.65)
    section.header_distance = Inches(0.3)
    section.footer_distance = Inches(0.3)

    header = section.header
    p = header.paragraphs[0]
    p.text = ""
    p.paragraph_format.tab_stops.add_tab_stop(
        Inches(7.15), WD_TAB_ALIGNMENT.RIGHT
    )
    r = p.add_run("CÓDIGO: PRO-SGLE-VEH-   VERSIÓN: 0   EMISIÓN: 2024-XX-XX")
    r.font.name = "Arial"
    r.font.size = Pt(7.8)
    r.font.bold = True
    r.font.color.rgb = NAVY
    r = p.add_run("\tPágina ")
    r.font.name = "Arial"
    r.font.size = Pt(7.8)
    r.font.bold = True
    r.font.color.rgb = NAVY
    add_field(p, "PAGE", "1")
    r = p.add_run(" de ")
    r.font.name = "Arial"
    r.font.size = Pt(7.8)
    r.font.bold = True
    r.font.color.rgb = NAVY
    add_field(p, "NUMPAGES", "22")

    p2 = header.add_paragraph()
    r = p2.add_run(
        "Documento Controlado, prohibida su reproducción parcial o total sin "
        "autorización. Propiedad de AICO S.C., Documento Confidencial."
    )
    r.font.name = "Arial"
    r.font.size = Pt(7.2)
    r.font.color.rgb = MUTED

    p3 = header.add_paragraph()
    p3.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p3.add_run("MANUAL DE USUARIO")
    r.font.name = "Arial"
    r.font.size = Pt(8.6)
    r.font.bold = True
    r.font.color.rgb = NAVY

    p_pr = p3._p.get_or_add_pPr()
    pbdr = OxmlElement("w:pBdr")
    bottom = OxmlElement("w:bottom")
    bottom.set(qn("w:val"), "single")
    bottom.set(qn("w:sz"), "4")
    bottom.set(qn("w:space"), "2")
    bottom.set(qn("w:color"), "B8C6D1")
    pbdr.append(bottom)
    p_pr.append(pbdr)

    footer = section.footer
    fp = footer.paragraphs[0]
    fp.text = ""
    fp.paragraph_format.tab_stops.add_tab_stop(
        Inches(7.15), WD_TAB_ALIGNMENT.RIGHT
    )
    r = fp.add_run("S’AICO · Módulo de gestión de vehículos · APK")
    r.font.name = "Arial"
    r.font.size = Pt(7)
    r.font.color.rgb = MUTED
    r = fp.add_run("\tUso interno")
    r.font.name = "Arial"
    r.font.size = Pt(7)
    r.font.color.rgb = MUTED


def add_toc(doc: Document) -> None:
    p = doc.add_paragraph()
    add_field(p, 'TOC \\o "1-3" \\h \\z \\u', "Índice: actualice este campo en Word.")


def add_table(doc: Document, table: RLTable) -> None:
    values = table._cellvalues
    if not values:
        return
    nrows = len(values)
    ncols = max(len(row) for row in values)

    widths = list(table._argW or [])
    if len(widths) != ncols:
        widths = [Inches(1.1)] * ncols
    section = doc.sections[0]
    available_pt = (
        section.page_width.pt - section.left_margin.pt - section.right_margin.pt
    )
    scale = available_pt / sum(widths)

    word_table = doc.add_table(rows=nrows, cols=ncols)
    word_table.style = "Table Grid"
    word_table.alignment = WD_TABLE_ALIGNMENT.LEFT
    word_table.autofit = False

    for j in range(ncols):
        word_table.columns[j].width = Pt(widths[j] * scale)

    for i, row_values in enumerate(values):
        word_row = word_table.rows[i]
        if i == 0:
            set_repeat_table_header(word_row)
        for j in range(ncols):
            cell = word_table.cell(i, j)
            cell.width = Pt(widths[j] * scale)
            cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.TOP
            if i == 0:
                set_cell_shading(cell, NAVY_HEX)
            elif i % 2 == 0:
                set_cell_shading(cell, LIGHT_HEX)

            cp = cell.paragraphs[0]
            cp.text = ""
            cp.paragraph_format.space_after = Pt(0)
            cp.paragraph_format.line_spacing = 1.0
            value = row_values[j] if j < len(row_values) else ""
            raw = value.text if isinstance(value, RLParagraph) else str(value)
            add_rich_text(cp, raw)
            if i == 0:
                for run in cp.runs:
                    run.font.name = "Arial"
                    run.font.size = Pt(8.4)
                    run.font.bold = True
                    run.font.color.rgb = WHITE
            else:
                for run in cp.runs:
                    run.font.name = "Arial"
                    run.font.size = Pt(8.4)

    spacer = doc.add_paragraph()
    spacer.paragraph_format.space_after = Pt(0)
    spacer.paragraph_format.space_before = Pt(0)
    spacer.add_run("").font.size = Pt(2)


def convert_flowables(doc: Document, flowables) -> None:
    for flow in flowables:
        if isinstance(flow, RLPageBreak):
            doc.add_page_break()
        elif isinstance(flow, RLParagraph):
            style_name = STYLE_MAP.get(
                getattr(flow.style, "name", ""), "Normal"
            )
            p = doc.add_paragraph(style=style_name)
            add_rich_text(p, flow.text)
        elif isinstance(flow, RLTable):
            add_table(doc, flow)
        elif isinstance(flow, TableOfContents):
            add_toc(doc)
        elif isinstance(flow, RLSpacer):
            lines = max(1, int(getattr(flow, "height", 0) / 12))
            for _ in range(lines):
                ep = doc.add_paragraph()
                ep.paragraph_format.space_after = Pt(0)
                ep.add_run("").font.size = Pt(6)
        elif isinstance(flow, KeepTogether):
            convert_flowables(doc, getattr(flow, "_content", []))


def build() -> None:
    doc = Document()
    doc.core_properties.title = "Manual de usuario · Módulo de gestión de vehículos · S’AICO"
    doc.core_properties.author = "Pedro Eduardo Euan Graniel / Francisco Chable Felix"
    doc.core_properties.subject = "Uso de la APK del módulo de gestión de vehículos"

    configure_styles(doc)
    configure_section(doc)

    settings = doc.settings.element
    update_fields = OxmlElement("w:updateFields")
    update_fields.set(qn("w:val"), "true")
    settings.append(update_fields)

    convert_flowables(doc, source.build_story())
    OUT.parent.mkdir(parents=True, exist_ok=True)
    doc.save(OUT)


if __name__ == "__main__":
    build()
    print(f"Manual Word generado: {OUT}")
