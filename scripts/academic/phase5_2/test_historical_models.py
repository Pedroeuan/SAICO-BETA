import csv
import json
from pathlib import Path
import tempfile
import unittest
import joblib
import numpy as np
from PIL import Image
from historical_models import BASE, selection, matrix, run


class HistoricalModelTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.output = BASE / 'experiments/compras_v1'
        cls.results = json.loads((cls.output / 'resultados.json').read_text(encoding='utf-8'))
        cls.prepared = json.loads((BASE / 'prepared_excel.json').read_text(encoding='utf-8'))

    def test_temporal_split_and_no_synthetic_mixing(self):
        rows, excluded, train, test, cutoff = selection(self.prepared)
        self.assertEqual(len(rows), 70)
        self.assertEqual(len(excluded), 7)
        self.assertLess(max(r['date'] for r in train), min(r['date'] for r in test))
        self.assertFalse({r['key'] for r in train} & {r['key'] for r in test})
        wrong = json.loads(json.dumps(self.prepared))
        wrong['records'][0]['origin'] = 'GENERATED_FUNCTIONAL'
        with self.assertRaises(ValueError): selection(wrong)

    def test_saved_models_reload_and_images_are_valid(self):
        rows, *_ = selection(self.prepared)
        for name in ['media', 'lineal_litros', 'lineal_litros_combustible']:
            fitted = joblib.load(self.output / (name + '.joblib'))
            predictions = fitted.predict(matrix(rows))
            self.assertTrue(np.isfinite(predictions).all())
            self.assertEqual(len(predictions), 70)
        for path in self.output.glob('*.png'):
            with Image.open(path) as image: image.verify()
        self.assertEqual(len(list(self.output.glob('*.png'))), 2)

    def test_exact_metric_reproducibility_without_overwrite(self):
        with tempfile.TemporaryDirectory(dir=BASE / 'experiments', prefix='test_') as path:
            repeated = run(path)
            self.assertEqual(self.results['metricas'], repeated['metricas'])
            self.assertEqual(self.results['train_keys'], repeated['train_keys'])
            self.assertEqual(self.results['test_keys'], repeated['test_keys'])
        with self.assertRaises(ValueError): run(self.output)


if __name__ == '__main__': unittest.main()
