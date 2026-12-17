"""Original model/evaluation and independent arithmetic checks; never trains."""
import csv
import json
from pathlib import Path
import subprocess
import sys
import unittest

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'scripts/academic/phase5'))
from infer import infer


class EstimationTests(unittest.TestCase):
    def test_model_reproducibility_inputs_and_vehicle_comparison(self):
        first = infer({'vehiculo_id': 5, 'kilometros': 350})
        repeat = infer({'vehiculo_id': 5, 'kilometros': 350})
        second = infer({'vehiculo_id': 1, 'kilometros': 350})
        self.assertEqual(first, repeat)
        self.assertNotEqual(first['estimado_sintetico_mxn'], second['estimado_sintetico_mxn'])
        self.assertEqual(first['unidad'], 'MXN')
        for payload in [{'vehiculo_id': 8, 'kilometros': 350}, {'vehiculo_id': 5, 'kilometros': 0}]:
            with self.assertRaises(ValueError): infer(payload)
        extrapolated = infer({'vehiculo_id': 5, 'kilometros': 600})
        self.assertGreater(extrapolated['estimado_sintetico_mxn'], 0)

    def test_reserved_original_errors_match_unchanged_metrics(self):
        from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score
        folder = ROOT / 'storage/app/academic_synthetic/fuel/experiments/fase4_v1'
        with (folder / 'errores_individuales.csv').open(encoding='utf-8') as stream:
            rows = [r for r in csv.DictReader(stream) if r['esquema'] == 'temporal']
        metrics = json.loads((folder / 'evaluacion.json').read_text(encoding='utf-8'))['metricas']
        for metric in [m for m in metrics if m['esquema'] == 'temporal']:
            subset = [r for r in rows if r['modelo'] == metric['modelo']]
            self.assertEqual(len(subset), 8)
            observed = [float(r['observado_sintetico_mxn']) for r in subset]
            estimated = [float(r['estimado_sintetico_mxn']) for r in subset]
            self.assertAlmostEqual(mean_absolute_error(observed, estimated), metric['mae_mxn'], places=8)
            self.assertAlmostEqual(mean_squared_error(observed, estimated) ** .5, metric['rmse_mxn'], places=8)
            self.assertAlmostEqual(r2_score(observed, estimated), metric['r2'], places=8)

    def test_training_points_and_coefficients_reproduce_the_fitted_line(self):
        import hashlib
        folder = ROOT / 'storage/app/academic_synthetic/fuel/experiments/fase4_v1'
        meta = json.loads((folder / 'metadata.json').read_text(encoding='utf-8'))
        source = ROOT / 'storage/app/academic_synthetic/fuel/datasets/provisional_v1/intervalos_sinteticos.csv'
        self.assertEqual(hashlib.sha256(source.read_bytes()).hexdigest(),
                         meta['sha256_fuente']['intervalos_sinteticos.csv'])
        coefficients = json.loads((folder / 'coeficientes_finales.json').read_text(encoding='utf-8'))['lineal_km_vehiculo']
        slope = coefficients['pendiente_mxn_km']
        with source.open(encoding='utf-8') as stream:
            rows = list(csv.DictReader(stream))
        self.assertEqual(len(rows), 32)
        vehicles = {}
        for row in rows:
            vehicles.setdefault(int(row['vehiculo_referencia_id']), []).append(row)
        self.assertEqual(len(vehicles), 8)
        for vehicle, points in vehicles.items():
            self.assertEqual(len(points), 4)
            intercept = coefficients['interceptos_por_vehiculo_mxn'][str(vehicle)]
            x = float(points[0]['distancia_sintetica_km'])
            expected = slope * x + intercept
            actual = infer({'vehiculo_id': vehicle, 'kilometros': x})['estimado_sintetico_mxn']
            self.assertAlmostEqual(actual, expected, places=8)

    def test_production_liters_budget_units_and_invalid_yield(self):
        # Exercise the production PHP formula and compare with independent Python arithmetic.
        code = r'''require 'vendor/autoload.php';
        $h=['rendimiento'=>['km_l'=>10], 'precio'=>['mxn_l'=>24]];
        $out=[];
        foreach ([10, null, 0, -1] as $yield) {
            $h['rendimiento']['km_l']=$yield;
            $out[]=App\Services\Analytics\FuelEstimationHistory::budget($h, 420);
        }
        echo json_encode($out);'''
        result = subprocess.run(['C:/xampp/php/php.exe', '-r', code], cwd=ROOT, capture_output=True, text=True, check=True)
        rows = json.loads(result.stdout)
        self.assertEqual(rows[0]['unidad_litros'], 'L')
        self.assertEqual(rows[0]['litros'], 420 / 10)
        self.assertEqual(rows[0]['presupuesto_mxn'], (420 / 10) * 24)
        for row in rows[1:]:
            self.assertIsNone(row['litros'])
            self.assertIsNone(row['presupuesto_mxn'])


if __name__ == '__main__': unittest.main()
