"""Real authenticated HTTP, academic port only. Never writes historical operations."""
import json
from pathlib import Path
import unittest
from urllib.request import Request, urlopen
from urllib.error import HTTPError
from prepare import OUTPUT

BASE_URL = 'http://100.124.207.117:8001/api/mobile/v1'


def request(path, token=None, payload=None):
    headers = {'Accept': 'application/json', 'Content-Type': 'application/json'}
    if token: headers['Authorization'] = 'Bearer ' + token
    req = Request(BASE_URL + path, headers=headers, data=json.dumps(payload).encode() if payload is not None else None)
    with urlopen(req, timeout=30) as response: return json.load(response)


class LiveAcademicTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        config = json.loads((OUTPUT / 'server_config.private.json').read_text(encoding='utf-8'))
        if config['DB_PORT'] != '3307' or ':8001/' not in BASE_URL: raise ValueError('Academic environment only')
        user = json.loads((OUTPUT / 'local_access.private.json').read_text(encoding='utf-8'))
        cls.token = request('/auth/login', payload={'email': user['email'], 'password': user['password'], 'device_name': 'f52-verification'})['data']['token']

    @classmethod
    def tearDownClass(cls): request('/auth/logout', cls.token, {})

    def test_authentication_and_vehicle_catalog(self):
        with self.assertRaises(HTTPError) as error: request('/combustible/vehiculos')
        self.assertEqual(error.exception.code, 401)
        self.assertEqual(len(request('/combustible/vehiculos', self.token)['data']), 9)
        self.assertIn('data', request('/catalogos/vehiculos-disponibles', self.token))
        self.assertIn('data', request('/catalogos/usuarios-operativos', self.token))

    def test_all_fifty_movements_and_original_checklist_groups(self):
        ids, checks = set(), set()
        first = request('/salidas/historial', self.token)
        self.assertEqual(first['meta']['total'], 50)
        for page in range(1, first['meta']['last_page'] + 1):
            for exit in request(f'/salidas/historial?page={page}', self.token)['data']:
                ids.add(exit['id'])
                detail = request('/salidas/' + str(exit['id']), self.token)['data']['salida']
                for kind in ['checklist_salida', 'checklist_entrada']:
                    check = detail[kind]
                    if check:
                        checks.add(check['id'])
                        self.assertIn('kilometraje', check['condicion'])
                        for evidence in check['evidencias']:
                            self.assertIn(':8001/storage/academic_f52/', evidence['foto_url'])
        references = json.loads((OUTPUT / 'references.json').read_text(encoding='utf-8'))['readings']
        groups = {(r['salida_id'], r['tipo']) for r in references}
        self.assertEqual(len(ids), 50)
        self.assertEqual(len(checks), len(groups))
        self.assertTrue(checks.issubset({r['checklist_id'] for r in references}))
        # Original exit 18 contains two departure checklists (39,40). The existing
        # hasOne UI exposes one per exit/type; do not invent another movement.
        self.assertEqual(len(references), 98)
        self.assertEqual(len(groups), 97)

    def test_seventy_six_charges_and_no_fabricated_missing_values(self):
        charges = []
        for vehicle in range(1, 10):
            first = request(f'/vehiculos/{vehicle}/combustible', self.token)
            for page in range(1, first['meta']['last_page'] + 1):
                charges.extend(request(f'/vehiculos/{vehicle}/combustible?page={page}', self.token)['data'])
        self.assertEqual(len(charges), 76)
        self.assertEqual(len({r['id'] for r in charges}), 76)
        self.assertTrue(any(r['kilometraje'] is None for r in charges))
        self.assertTrue(all(r['tanque_lleno'] is None for r in charges))
        self.assertEqual(sum(r['vehiculo_id'] == 1 for r in charges), 0)

    def test_predictions_and_analytics_are_real_backend_responses(self):
        weekly = request('/academico/combustible/predicciones', self.token)['data']
        self.assertEqual(len(weekly['vehiculos']), 9)
        self.assertTrue(all(v['kilometros_previstos'] is None and v['gasto_estimado_mxn'] is None for v in weekly['vehiculos']))
        self.assertIn('indicadores', request('/analitica/kpis', self.token)['data'])


if __name__ == '__main__': unittest.main()
