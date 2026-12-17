"""Inference tests only: never trains or changes the phase 4 artifacts."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys
import unittest
from infer import infer, DIRECTORY


class InferenceTests(unittest.TestCase):
    def test_original_model_all_vehicles_and_boundaries(self):
        meta = json.loads((DIRECTORY / 'metadata.json').read_text(encoding='utf-8'))
        before = {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in DIRECTORY.iterdir() if p.is_file()}
        from offline_inference import predict_academic
        for vehicle, bounds in meta['rangos_km_por_vehiculo'].items():
            for km in [bounds[0], sum(bounds) / 2, bounds[1]]:
                result = infer({'vehiculo_id': int(vehicle), 'kilometros': km})
                direct = predict_academic(DIRECTORY, km, vehicle, 'SINTETICO_ACADEMICO')
                self.assertAlmostEqual(result['estimado_sintetico_mxn'], direct['estimado_sintetico_mxn'], places=8)
                self.assertFalse(result['uso_operativo'])
        self.assertEqual(before, {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in DIRECTORY.iterdir() if p.is_file()})

    def test_invalid_inputs(self):
        for km in [True, None, '300', 0, -1, float('nan'), float('inf'), 252.99, 390.01]:
            with self.assertRaises((ValueError, TypeError)):
                infer({'vehiculo_id': 1, 'kilometros': km})
        for vehicle in [True, '1', 8, 999]:
            with self.assertRaises(ValueError):
                infer({'vehiculo_id': vehicle, 'kilometros': 300})

    def test_cli_contract_and_safe_error(self):
        script = Path(__file__).with_name('infer.py')
        for text, status in [(json.dumps({'vehiculo_id': 1, 'kilometros': 300}), 0), ('invalid-json', 1)]:
            process = subprocess.run([sys.executable, '-B', str(script)], input=text, text=True,
                                     capture_output=True, encoding='utf-8', timeout=20)
            self.assertEqual(process.returncode, status)
            self.assertEqual(json.loads(process.stdout)['success'], status == 0)
            self.assertNotIn('Traceback', process.stdout)


if __name__ == '__main__':
    unittest.main()
