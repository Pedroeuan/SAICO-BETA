import copy
import unittest
from pathlib import Path
import json
from check_readiness import check

BASE = Path(__file__).resolve().parents[3]


class ReadinessTests(unittest.TestCase):
    def test_current_private_snapshot_is_disabled(self):
        path = BASE / 'storage/app/academic_synthetic/forecast_readiness/20261108_205529_e68b6e.json'
        data = json.loads(path.read_text(encoding='utf-8'))
        result = check(data)
        self.assertFalse(result['modelo_entrenado'])
        self.assertIsNone(result['metricas'])
        self.assertEqual(result['aprobados_entrenamiento'], 0)
        for mutate in ['mixed', 'duplicate', 'distance']:
            bad = copy.deepcopy(data)
            if mutate == 'mixed': bad['registros_preparados'][0]['procedencia'] = 'SINTETICO_ACADEMICO'
            if mutate == 'duplicate': bad['registros_preparados'].append(bad['registros_preparados'][0])
            if mutate == 'distance': bad['registros_preparados'][0]['km_candidato'] = -1
            with self.assertRaises(ValueError): check(bad)

    def test_no_history_does_not_become_zero_forecast(self):
        result = check({'entrenamiento_habilitado': False, 'registros_preparados': []})
        self.assertFalse(result['pronostico_habilitado'])
        self.assertIsNone(result['metricas'])


if __name__ == '__main__': unittest.main()
