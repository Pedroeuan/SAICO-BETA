import unittest
from pathlib import Path
import numpy as np
from evaluation import evaluate, make_splits, checked_metrics
from validate_dataset import validated_dataset

SOURCE = Path(__file__).resolve().parents[3] / 'storage/app/academic_synthetic/fuel/datasets/provisional_v1'


class EvaluationTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.rows, _ = validated_dataset(SOURCE)
        cls.results = evaluate(cls.rows)

    def test_temporal_and_group_splits_answer_distinct_questions(self):
        splits = make_splits(self.rows)
        first = splits[0]
        self.assertEqual((len(first['train']), len(first['test'])), (24, 8))
        self.assertLess(max(self.rows[i]['fecha_fin_prueba'] for i in first['train']),
                        min(self.rows[i]['fecha_fin_prueba'] for i in first['test']))
        grouped = [s for s in splits if s['esquema'] == 'vehiculo_excluido']
        self.assertEqual(len(grouped), 8)
        for split in grouped:
            train = {self.rows[i]['vehiculo_referencia_id'] for i in split['train']}
            test = {self.rows[i]['vehiculo_referencia_id'] for i in split['test']}
            self.assertFalse(train & test)
            self.assertFalse(set(split['train']) & set(split['test']))

    def test_seed_is_reproducible_but_random_split_contains_future_intervals(self):
        a, b = make_splits(self.rows)[-1], make_splits(self.rows)[-1]
        np.testing.assert_array_equal(a['train'], b['train'])
        diagnostic = self.results['particiones'][-1]
        self.assertTrue(diagnostic['vehiculos_con_futuro_en_entrenamiento'])

    def test_predictions_are_out_of_sample_and_metrics_checked(self):
        self.assertEqual(len(self.results['predicciones']), 112)
        partitions = {(p['esquema'], p['fold']): p for p in self.results['particiones']}
        for row in self.results['predicciones']:
            partition = partitions[row['esquema'], row['fold']]
            self.assertIn(row['intervalo_sintetico_id'], partition['test_ids'])
            self.assertNotIn(row['intervalo_sintetico_id'], partition['train_ids'])
            self.assertAlmostEqual(row['error_absoluto_mxn'], abs(row['observado_sintetico_mxn'] - row['estimado_sintetico_mxn']))
        for metric in self.results['metricas']:
            if metric['estado'] == 'EVALUADO':
                self.assertGreaterEqual(metric['mae_mxn'], 0)
                self.assertGreaterEqual(metric['rmse_mxn'] + 1e-10, metric['mae_mxn'])

    def test_unseen_vehicle_effect_is_not_fabricated(self):
        unavailable = [m for m in self.results['metricas'] if m['esquema'] == 'vehiculo_excluido' and m['modelo'] == 'lineal_km_vehiculo']
        self.assertEqual(unavailable[0]['estado'], 'NO_APLICABLE')
        self.assertIsNone(unavailable[0]['r2'])

    def test_negative_r2_is_not_clipped_or_interpreted_as_probability(self):
        metric = checked_metrics([0, 1], [10, 11])
        self.assertLess(metric['r2'], 0)
        self.assertIsNone(checked_metrics([1, 1], [1, 1])['r2'])


if __name__ == '__main__':
    unittest.main()
