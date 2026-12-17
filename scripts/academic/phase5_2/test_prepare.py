import json
from pathlib import Path
import unittest
from prepare import prepare, OUTPUT, digest, SOURCE_HASH


class HistoricalPreparationTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = Path.home() / 'Downloads/Libro1(1).xlsx'
        cls.references = json.loads((OUTPUT / 'references.json').read_text(encoding='utf-8'))
        cls.result = prepare(cls.source, cls.references)

    def test_all_six_blocks_and_original_source_unchanged(self):
        self.assertEqual(self.result['summary']['rows'], 77)
        self.assertEqual(len(self.result['blocks']), 6)
        self.assertEqual(digest(self.source), SOURCE_HASH)
        self.assertEqual(len({r['key'] for r in self.result['records']}), 77)

    def test_missing_and_decreasing_readings_are_not_corrected(self):
        rows = self.result['records']
        self.assertEqual(sum('ODOMETRO_INCOMPLETO' in r['flags'] for r in rows), 65)
        self.assertEqual(sum('ODOMETRO_DECRECIENTE' in r['flags'] for r in rows), 3)
        scuby = next(r for r in rows if r['block'] == 'SCUBY')
        self.assertEqual((scuby['odometer_before'], scuby['odometer_after']), (299060, 6820))
        self.assertIsNone(scuby['vehicle_id'])
        self.assertFalse(any(r['training_real_approved'] for r in rows))

    def test_approximate_matches_are_bounded_and_never_confirmed(self):
        self.assertEqual(len(self.result['links']), 3)
        for link in self.result['links']:
            self.assertLessEqual(abs(link['difference_km']), 10)
            self.assertLessEqual(abs(link['difference_days']), 1)
            self.assertFalse(link['confirmed'])

    def test_preparation_is_deterministic(self):
        self.assertEqual(self.result, prepare(self.source, self.references))


if __name__ == '__main__': unittest.main()
