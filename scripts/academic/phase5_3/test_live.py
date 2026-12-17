"""Regression checks against the real academic HTTP SAPI, not only PHP CLI."""
import json
from pathlib import Path
import sys
import unittest
from urllib.request import Request, urlopen
from urllib.error import HTTPError
from collections import Counter

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'scripts/academic/phase5'))
from infer import infer
BASE = 'http://100.124.207.117:8001/api/mobile/v1'


def call(path, token=None, payload=None):
    headers = {'Accept': 'application/json', 'Content-Type': 'application/json'}
    if token: headers['Authorization'] = 'Bearer ' + token
    request = Request(BASE + path, headers=headers, data=json.dumps(payload).encode() if payload is not None else None)
    with urlopen(request, timeout=30) as response: return json.load(response)


class LivePhase53Tests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        folder = ROOT / 'storage/app/academic_historical/fase5_2'
        config = json.loads((folder / 'server_config.private.json').read_text(encoding='utf-8'))
        if config['DB_PORT'] != '3307': raise ValueError('Academic instance required')
        user = json.loads((folder / 'local_access.private.json').read_text(encoding='utf-8'))
        cls.token = call('/auth/login', payload={'email': user['email'], 'password': user['password'], 'device_name': 'phase53-tests'})['data']['token']

    @classmethod
    def tearDownClass(cls): call('/auth/logout', cls.token, {})

    def test_http_prediction_matches_original_python_and_is_reproducible(self):
        outputs = []
        for km in [300, 320, 300]:
            payload = {'vehiculo_id': 1, 'kilometros': km}
            prediction = call('/academico/combustible/predecir', self.token, payload)['data']
            direct = infer(payload)
            self.assertAlmostEqual(prediction['estimado_sintetico_mxn'], direct['estimado_sintetico_mxn'], places=8)
            self.assertEqual(prediction['unidad'], 'MXN')
            self.assertEqual(prediction['procedencia'], 'SINTETICO_ACADEMICO')
            self.assertFalse(prediction['uso_operativo'])
            outputs.append(prediction['estimado_sintetico_mxn'])
        self.assertEqual(outputs[0], outputs[2])
        self.assertNotEqual(outputs[0], outputs[1])

    def test_model_metadata_is_original_synthetic_evaluation_not_historical(self):
        info = call('/academico/combustible/modelo', self.token)['data']
        evaluation = json.loads((ROOT / 'storage/app/academic_synthetic/fuel/experiments/fase4_v1/evaluacion.json').read_text(encoding='utf-8'))
        self.assertEqual(info['metricas_temporales'], [m for m in evaluation['metricas'] if m['esquema'] == 'temporal'])
        self.assertEqual(info['observaciones'], 32)
        weekly = call('/academico/combustible/predicciones', self.token)['data']
        self.assertTrue(all(v['kilometros_previstos'] is None and v['gasto_estimado_mxn'] is None for v in weekly['vehiculos']))
        for payload in [{'vehiculo_id': 8,'kilometros':300}, {'vehiculo_id':1,'kilometros':0}, {'vehiculo_id':1,'kilometros':391}]:
            with self.assertRaises(HTTPError) as failure: call('/academico/combustible/predecir', self.token, payload)
            self.assertEqual(failure.exception.code, 422)

    def test_analytics_groups_preserve_all_alerts_and_date_vehicle_scope(self):
        report = call('/analitica/kpis', self.token)['data']
        original = report['calidad']['conteos_por_alerta']
        reconstructed = Counter()
        for group in report['calidad']['grupos']:
            self.assertEqual(group['salidas_afectadas'], len({r['salida_id'] for r in group['registros']}))
            for alert in group['alertas']: reconstructed[alert['codigo']] += alert['cantidad']
        self.assertEqual(dict(reconstructed), original)
        scoped = call('/analitica/kpis?vehiculo_id=5&desde=2026-09-01&hasta=2026-09-30', self.token)['data']
        self.assertTrue(all(v['vehiculo_id'] == 5 for v in scoped['estado_vehiculos']['vehiculos']))
        for group in scoped['calidad']['grupos']:
            for record in group['registros']:
                self.assertEqual(record['vehiculo_id'], 5)
                self.assertTrue(record['fecha_salida'].startswith('2026-09'))


if __name__ == '__main__': unittest.main()
