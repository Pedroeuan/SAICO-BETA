import unittest
from pathlib import Path
import numpy as np
from regression import fit_simple, ordinary_least_squares, independent_metrics, inputs, targets, build_model, coefficients
from validate_dataset import validated_dataset

SOURCE = Path(__file__).resolve().parents[3] / 'storage/app/academic_synthetic/fuel/datasets/provisional_v1'


class RegressionMathTests(unittest.TestCase):
    def test_known_line_and_degenerate_case(self):
        model, result = fit_simple([1, 2, 3, 4], [5, 8, 11, 14])
        self.assertAlmostEqual(result['intercepto'], 2)
        self.assertAlmostEqual(result['pendiente'], 3)
        self.assertAlmostEqual(model.predict([[5]])[0], 17)
        with self.assertRaises(ValueError):
            ordinary_least_squares([1, 1], [2, 3])

    def test_dataset_coefficients_match_independent_calculation(self):
        rows, _ = validated_dataset(SOURCE)
        raw, y = inputs(rows), targets(rows)
        model, result = fit_simple(raw[:, 0], y)
        np.testing.assert_allclose(model.predict(raw[:, [0]].astype(float)),
            result['intercepto'] + result['pendiente'] * raw[:, 0].astype(float), rtol=1e-12)
        self.assertEqual(raw.shape, (32, 2))

    def test_metric_formulas_have_known_result(self):
        result = independent_metrics([100, 200, 300], [110, 190, 290])
        self.assertAlmostEqual(result['mae_mxn'], 10)
        self.assertAlmostEqual(result['rmse_mxn'], 10)
        self.assertAlmostEqual(result['r2'], .985)

    def test_only_kilometers_and_vehicle_are_inputs(self):
        raw = inputs([{'distancia_sintetica_km': '250', 'vehiculo_referencia_id': '9',
                       'costo_consumo_estimado_sintetico_mxn': '999999', 'litros': '99999'}])
        self.assertEqual(raw.tolist(), [[250.0, '9']])


class ModelComparisonTests(unittest.TestCase):
    def test_reference_is_training_mean_not_test_mean(self):
        x = np.array([[100, '1'], [200, '2']], dtype=object)
        model = build_model('referencia_media').fit(x, [100, 300])
        np.testing.assert_allclose(model.predict(np.array([[999, '9']], dtype=object)), [200])
        self.assertEqual(coefficients(model, 'referencia_media')['media_entrenamiento_mxn'], 200)

    def test_simple_pipeline_and_explicit_vehicle_encoding(self):
        rows, _ = validated_dataset(SOURCE)
        x, y = inputs(rows), targets(rows)
        simple = build_model('lineal_km').fit(x, y)
        independent = ordinary_least_squares(x[:, 0], y)
        self.assertAlmostEqual(coefficients(simple, 'lineal_km')['pendiente_mxn_km'], independent['pendiente'])
        categorical = build_model('lineal_km_vehiculo').fit(x, y)
        info = coefficients(categorical, 'lineal_km_vehiculo')
        self.assertEqual(len(info['interceptos_por_vehiculo_mxn']), 8)
        with self.assertRaises(ValueError):
            categorical.predict(np.array([[300, 'UNKNOWN']], dtype=object))
        category = info['vehiculo_referencia_codificacion']
        predicted = categorical.predict(np.array([[300, category]], dtype=object))[0]
        self.assertAlmostEqual(predicted, info['intercepto_mxn'] + 300 * info['pendiente_mxn_km'])


if __name__ == '__main__':
    unittest.main()
