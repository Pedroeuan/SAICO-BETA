"""Authenticated HTTP checks on 8001; credentials remain private."""
import sys
import importlib.util
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[3]
spec = importlib.util.spec_from_file_location('phase53_live', ROOT / 'scripts/academic/phase5_3/test_live.py')
previous = importlib.util.module_from_spec(spec)
spec.loader.exec_module(previous)
call = previous.call


class LivePhase54Tests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        previous.LivePhase53Tests.setUpClass()
        cls.token = previous.LivePhase53Tests.token

    @classmethod
    def tearDownClass(cls): previous.LivePhase53Tests.tearDownClass()

    def test_real_estimate_and_missing_consumption(self):
        result = call('/academico/combustible/estimar', self.token, {'vehiculo_id': 5, 'kilometros': 420})['data']
        self.assertEqual(result['unidad'], 'MXN')
        self.assertAlmostEqual(result['estimado_sintetico_mxn'], 692.2386748824877, places=7)
        self.assertIsNone(result['calculo']['litros'])
        self.assertIsNone(result['calculo']['presupuesto_mxn'])
        self.assertEqual(result['historico']['rendimiento']['intervalos'], 0)
        breakdown = result['modelo_calculo']
        self.assertAlmostEqual(breakdown['pendiente_mxn_km'], 2.392259924742472, places=12)
        self.assertAlmostEqual(breakdown['intercepto_mxn'], -312.51049350935045, places=12)
        self.assertEqual(len(breakdown['puntos']), 4)
        self.assertTrue(breakdown['coincide_con_modelo'])
        self.assertAlmostEqual(breakdown['resultado_calculado_mxn'],
                               result['estimado_sintetico_mxn'], places=6)
        self.assertEqual([p['kilometros'] for p in breakdown['puntos']], sorted(p['kilometros'] for p in breakdown['puntos']))

    def test_vehicle_comparison_same_distance_no_real_efficiency_claim(self):
        result = call('/academico/combustible/comparar', self.token, {'vehiculos': [1, 5], 'kilometros': 350})['data']
        self.assertEqual(len(result['vehiculos']), 2)
        estimates = [v['prediccion']['estimado_sintetico_mxn'] for v in result['vehiculos']]
        self.assertAlmostEqual(result['diferencia_mxn'], abs(estimates[0] - estimates[1]))
        self.assertFalse(result['comparables_operativos'])
        for v in result['vehiculos']: self.assertEqual(v['prediccion']['kilometros'], 350)
        extrapolated = call('/academico/combustible/comparar', self.token, {'vehiculos': [1, 5], 'kilometros': 600})['data']
        self.assertTrue(extrapolated['extrapolacion'])
        self.assertTrue(all(v['prediccion']['fuera_de_rango'] for v in extrapolated['vehiculos']))

    def test_history_and_reserved_synthetic_evaluation_remain_separate(self):
        history = call('/academico/combustible/rendimiento?vehiculo_id=5', self.token)['data']
        self.assertIsNone(history['rendimiento']['km_l'])
        evaluation = call('/academico/combustible/evaluacion', self.token)['data']
        self.assertFalse(evaluation['historico']['disponible'])
        self.assertEqual(evaluation['historico']['registros'], [])
        self.assertIsNone(evaluation['historico']['metricas'])
        self.assertEqual(len(evaluation['sintetico']['registros']), 8)


if __name__ == '__main__': unittest.main()
