"""Read immutable XLSX with the standard library; preserve every populated block row."""
import argparse
from collections import Counter
from datetime import datetime, timedelta
from decimal import Decimal, ROUND_HALF_UP
import hashlib
import json
from pathlib import Path
import posixpath
import re
import xml.etree.ElementTree as ET
import zipfile

ROOT = Path(__file__).resolve().parents[3]
OUTPUT = ROOT / 'storage/app/academic_historical/fase5_2'
SOURCE_HASH = 'b0194fe92eddb1acd0ea0bb93abcac6ecb5f3bf169179072fb4316d4dff7d5cc'
NS = {'m': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
ALIASES = {'PANADERA': (4, 'PANADERA'), 'MITSU': (3, 'MITSUBISHI'),
           'MARCH': (5, 'MARCH'), 'PULGA RAM 700': (6, 'PULGA'), 'SHAGGY': (2, 'SHAGGY')}


def digest(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def sheet_cells(path):
    with zipfile.ZipFile(path) as archive:
        book = ET.fromstring(archive.read('xl/workbook.xml'))
        properties = book.find('m:workbookPr', NS)
        epoch = datetime(1904, 1, 1) if properties is not None and properties.get('date1904') in ['1', 'true'] else datetime(1899, 12, 30)
        sheet = next(s for s in book.findall('m:sheets/m:sheet', NS) if s.get('name') == 'Hoja2')
        relation_id = sheet.get('{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id')
        relations = ET.fromstring(archive.read('xl/_rels/workbook.xml.rels'))
        target = next(r.get('Target') for r in relations if r.get('Id') == relation_id)
        target = target.lstrip('/') if target.startswith('/') else posixpath.normpath('xl/' + target)
        strings = []
        if 'xl/sharedStrings.xml' in archive.namelist():
            strings = [''.join(t.text or '' for t in s.findall('.//m:t', NS)) for s in ET.fromstring(archive.read('xl/sharedStrings.xml')).findall('m:si', NS)]
        cells = {}
        for cell in ET.fromstring(archive.read(target)).findall('m:sheetData/m:row/m:c', NS):
            value = cell.find('m:v', NS)
            text = value.text if value is not None else ''.join(t.text or '' for t in cell.findall('.//m:t', NS))
            if cell.get('t') == 's': text = strings[int(text)]
            cells[cell.get('r')] = {'raw': text or None, 'formula': cell.findtext('m:f', default=None, namespaces=NS)}
        return cells, epoch


def number(raw):
    if raw is None: return None
    value = Decimal(str(raw))
    if not value.is_finite(): raise ValueError('Non-finite source value')
    return value


def prepare(source, references):
    if digest(source) != SOURCE_HASH: raise ValueError('Unexpected XLSX source hash')
    cells, epoch = sheet_cells(source)
    vehicles = {int(v['id']): v for v in references['vehicles']}
    records, blocks = [], []
    for start in ['B', 'L']:
        column = ord(start)
        headers = sorted(int(re.search(r'\d+', key)[0]) for key, value in cells.items() if re.fullmatch(start + r'\d+', key) and value['raw'] == 'ID')
        for index, header in enumerate(headers):
            def get(col, row): return cells.get(chr(column + col) + str(row), {}).get('raw')
            name = get(1, header - 1)
            if get(1, header) != 'Fecha' or not name: raise ValueError('Unrecognized block layout')
            mapped, evidence = ALIASES.get(name, (None, None))
            if mapped and evidence not in (vehicles[mapped]['marca'] + ' ' + vehicles[mapped]['modelo']).upper():
                raise ValueError('Vehicle alias no longer matches SQL catalog')
            blocks.append({'name': name, 'header_row': header, 'source_code': get(5, header - 1),
                           'vehicle_id': mapped, 'candidate_id': 1 if name == 'SCUBY' else mapped,
                           'mapping': 'ALIAS_LEXICO_UNICO' if mapped else 'REQUIERE_CONFIRMAR_ALIAS'})
            end = headers[index + 1] if index + 1 < len(headers) else max(int(re.search(r'\d+', k)[0]) for k in cells) + 1
            for row in range(header + 1, end):
                identifier = get(0, row)
                if not identifier or not identifier.isdigit(): continue
                raw = {chr(column + offset) + str(row): cells.get(chr(column + offset) + str(row), {'raw': None, 'formula': None}) for offset in range(9)}
                serial = number(get(1, row))
                date = (epoch + timedelta(days=float(serial))).date().isoformat() if serial is not None else None
                price, liters, total = [number(get(i, row)) for i in [3, 4, 5]]
                before, after = [number(get(i, row)) for i in [6, 7]]
                flags = []
                if before is None or after is None: flags.append('ODOMETRO_INCOMPLETO')
                if before is not None and after is not None and after < before: flags.append('ODOMETRO_DECRECIENTE')
                if price is not None and liters is not None and total is not None and abs(price * liters - total) > Decimal('.50'):
                    flags.append('IMPORTE_DIFIERE_PRECIO_POR_LITROS')
                if not mapped: flags.append('VEHICULO_PENDIENTE_CONFIRMACION')
                records.append({'key': f'Hoja2:{start}{row}:{name}:{identifier}', 'block': name,
                    'source_id': int(identifier), 'source_row': row, 'source_cells': raw,
                    'vehicle_id': mapped, 'candidate_vehicle_id': 1 if name == 'SCUBY' else mapped,
                    'date': date, 'fuel': (get(2, row) or '').lower(),
                    'price': str(price) if price is not None else None, 'liters': str(liters) if liters is not None else None,
                    'total': str(total) if total is not None else None,
                    'odometer_before': int(before) if before is not None else None,
                    'odometer_after': int(after) if after is not None else None,
                    'supplier': get(8, row), 'flags': flags, 'origin': 'HISTORICO_XLSX',
                    'training_real_approved': False})
    if len({r['key'] for r in records}) != len(records): raise ValueError('Duplicate source identity')
    links = []
    for record in records:
        if record['vehicle_id'] is None or record['date'] is None: continue
        for reading in references['readings']:
            if int(reading['vehiculo_id']) != record['vehicle_id'] or reading['kilometraje'] is None or not reading['recorded_date']: continue
            days = (datetime.fromisoformat(record['date']).date() - datetime.fromisoformat(reading['recorded_date']).date()).days
            for column in ['odometer_before', 'odometer_after']:
                if record[column] is None: continue
                difference = record[column] - int(reading['kilometraje'])
                if abs(days) <= 1 and abs(difference) <= 10:
                    links.append({'excel_key': record['key'], 'checklist_id': int(reading['checklist_id']),
                        'reading_column': column, 'difference_km': difference, 'difference_days': days,
                        'relation_level': 'EXACTA_OBSERVADA_NO_CONFIRMADA' if days == 0 and difference == 0 else 'APROXIMADA_EXPLORATORIA',
                        'confirmed': False, 'note': 'Coincidencia de registros, no prueba de mismo recorrido. Fecha SQL registrada sin hora física certificada.'})
    return {'source_sha256': SOURCE_HASH, 'sheet': 'Hoja2', 'blocks': blocks, 'records': records, 'links': links,
            'summary': {'rows': len(records), 'rows_by_block': dict(Counter(r['block'] for r in records)),
                        'mapped': sum(r['vehicle_id'] is not None for r in records),
                        'flags': dict(Counter(f for r in records for f in r['flags'])),
                        'links': dict(Counter(r['relation_level'] for r in links))}}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', type=Path, default=Path.home() / 'Downloads/Libro1(1).xlsx')
    args = parser.parse_args()
    result = prepare(args.source, json.loads((OUTPUT / 'references.json').read_text(encoding='utf-8')))
    destination = OUTPUT / 'prepared_excel.json'
    if destination.exists(): raise ValueError('Refusing overwrite')
    destination.write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf-8')
    print(json.dumps(result['summary'], ensure_ascii=False, indent=2))
