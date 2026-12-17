import json
import tempfile
import unittest
from pathlib import Path
import joblib
import numpy as np
from PIL import Image
from experiment import BASE, run
from offline_inference import predict_academic
from regression import inputs, targets, build_model, MODEL_LABELS
from validate_dataset import validated_dataset, PROVENANCE

OUTPUT = BASE / 'experiments/fase4_v1'


class ArtifactTests(unittest.TestCase):
    def test_reload_matches_fresh_fit(self):
        rows, _ = validated_dataset(BASE / 'datasets/provisional_v1')
        for name in MODEL_LABELS:
            loaded = joblib.load(OUTPUT / (name + '.joblib'))
            fresh = build_model(name).fit(inputs(rows), targets(rows))
            np.testing.assert_allclose(loaded.predict(inputs(rows)), fresh.predict(inputs(rows)), rtol=0, atol=1e-10)

    def test_five_valid_plots(self):
        images = list(OUTPUT.glob('*.png'))
        self.assertEqual(len(images), 5)
        for path in images:
            with Image.open(path) as image:
                self.assertGreater(image.width, 500)
                image.verify()

    def test_offline_contract_and_rejections(self):
        meta = json.loads((OUTPUT / 'metadata.json').read_text(encoding='utf-8'))
        vehicle, bounds = next(iter(meta['rangos_km_por_vehiculo'].items()))
        km = sum(bounds) / 2
        result = predict_academic(OUTPUT, km, vehicle, PROVENANCE)
        self.assertFalse(result['uso_operativo'])
        self.assertIsNone(result['probabilidad'])
        for value, identity, origin, academic in [(float('nan'), vehicle, PROVENANCE, True), (km, 'unknown', PROVENANCE, True), (0, vehicle, PROVENANCE, True), (km, vehicle, 'REAL', True), (km, vehicle, PROVENANCE, False)]:
            with self.assertRaises(ValueError):
                predict_academic(OUTPUT, value, identity, origin, academic)

    def test_guarded_output(self):
        with self.assertRaises(ValueError):
            run(BASE / 'datasets/provisional_v1')
        with self.assertRaises(ValueError):
            run(OUTPUT)

    def test_rerun_reproduces_results_and_plots(self):
        with tempfile.TemporaryDirectory(dir=BASE / 'experiments', prefix='test_fase4_') as folder:
            repeated = run(Path(folder))
            for name in ['evaluacion.json', 'coeficientes_finales.json', 'validacion.json', 'errores_individuales.csv'] + [p.name for p in OUTPUT.glob('*.png')]:
                self.assertEqual((OUTPUT / name).read_bytes(), (repeated / name).read_bytes(), name)


if __name__ == '__main__':
    unittest.main()
