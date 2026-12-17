"""Audit exported history only. No training, gap filling or invented forecasts."""
import argparse
from datetime import datetime
import json
from pathlib import Path


def check(snapshot):
    if snapshot.get('entrenamiento_habilitado') is not False:
        raise ValueError('Training is not approved in this preparation version')
    records = snapshot['registros_preparados']
    identifiers = [r['salida_id'] for r in records]
    if len(identifiers) != len(set(identifiers)):
        raise ValueError('Duplicate exits')
    temporal = 0
    for row in records:
        if row['procedencia'] != 'NO_VERIFICADA' or row['aprobado_entrenamiento'] is not False:
            raise ValueError('Mixed provenance or unreviewed approval')
        km = row['km_candidato']
        if km is not None and (row['km_entrada'] - row['km_salida'] != km or km < 0):
            raise ValueError('Inconsistent distance')
        if row['cronologia_operativa_elegible']:
            if not row['disponible_desde'] or not row['regreso_operativo']:
                raise ValueError('Missing temporal availability')
            if datetime.fromisoformat(row['regreso_operativo']) > datetime.fromisoformat(row['disponible_desde']):
                raise ValueError('Target available before completion')
            if km is not None:
                temporal += 1
    return {'salidas': len(records), 'candidatos_km': sum(r['km_candidato'] is not None for r in records),
            'candidatos_temporales': temporal, 'aprobados_entrenamiento': 0,
            'modelo_entrenado': False, 'metricas': None, 'pronostico_habilitado': False,
            'motivos': ['Procedencia sin verificar', 'Cobertura diaria sin acreditar',
                        'Sin evaluación temporal ni compatibilidad con gasto semanal']}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('snapshot', type=Path)
    args = parser.parse_args()
    print(json.dumps(check(json.loads(args.snapshot.read_text(encoding='utf-8'))), ensure_ascii=False, indent=2))
