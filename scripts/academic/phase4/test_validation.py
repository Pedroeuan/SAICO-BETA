"""Read-only original checks and tampering tests on temporary copies only."""
import csv
import hashlib
import json
import tempfile
import unittest
from pathlib import Path

from validate_dataset import FILES, validated_dataset

SOURCE = Path(__file__).resolve().parents[3] / 'storage/app/academic_synthetic/fuel/datasets/provisional_v1'


class ValidationTests(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.copy = Path(self.temporary.name)
        for name in FILES:
            (self.copy / name).write_bytes((SOURCE / name).read_bytes())

    def alter_interval(self, field, value):
        path = self.copy / 'intervalos_sinteticos.csv'
        with path.open(encoding='utf-8', newline='') as file:
            rows = list(csv.DictReader(file))
        rows[0][field] = value
        with path.open('w', encoding='utf-8', newline='') as file:
            writer = csv.DictWriter(file, fieldnames=list(rows[0]))
            writer.writeheader()
            writer.writerows(rows)
        manifest_path = self.copy / 'manifest_sintetico.json'
        manifest = json.loads(manifest_path.read_text(encoding='utf-8'))
        manifest['sha256'][path.name] = hashlib.sha256(path.read_bytes()).hexdigest()
        manifest_path.write_text(json.dumps(manifest), encoding='utf-8')

    def test_original_is_valid_and_unchanged(self):
        before = {name: (SOURCE / name).read_bytes() for name in FILES}
        rows, summary = validated_dataset(SOURCE)
        self.assertEqual(len(rows), 32)
        self.assertEqual(summary['vehiculos'], 8)
        self.assertEqual(summary['cargas'], 40)
        self.assertEqual(set(summary['intervalos_por_vehiculo'].values()), {4})
        self.assertEqual(before, {name: (SOURCE / name).read_bytes() for name in FILES})

    def test_tampering_is_detected_by_hash(self):
        path = self.copy / 'cargas_sinteticas.csv'
        path.write_bytes(path.read_bytes() + b'\n')
        with self.assertRaisesRegex(ValueError, 'Integrity mismatch'):
            validated_dataset(self.copy)

    def test_mixed_origin_is_rejected_even_if_manifest_hash_is_changed(self):
        self.alter_interval('procedencia', 'REAL')
        with self.assertRaisesRegex(ValueError, 'Mixed origin'):
            validated_dataset(self.copy)

    def test_inconsistent_distance_is_rejected(self):
        self.alter_interval('distancia_sintetica_km', '999')
        with self.assertRaisesRegex(ValueError, 'Incorrect distance'):
            validated_dataset(self.copy)

    def test_missing_numeric_value_is_rejected(self):
        self.alter_interval('costo_consumo_estimado_sintetico_mxn', '')
        with self.assertRaisesRegex(ValueError, 'Missing fields'):
            validated_dataset(self.copy)


if __name__ == '__main__':
    unittest.main()
