"""Isolated arithmetic/ownership tests; no PHP, MySQL, network or operational files."""
import copy
import csv
import io
import tempfile
import unittest
from decimal import Decimal
from pathlib import Path

from generate_fuel_dataset import PROVENANCE, make_dataset, render_bundle, rounded, write_bundle


def references():
    return {"tipo_archivo": "REFERENCIAS_LOCALES_SOLO_LECTURA", "vehiculos": [
        {"id": 1, "marca": "Referencia de test", "modelo": "MODELO-A", "anio": "2020", "kilometraje_actual": 999}
    ], "cargas_existentes": []}


def scenario():
    return {"procedencia": PROVENANCE, "origen_precios": "Referencias del ejercicio, no observaciones",
            "precios_referencia_mxn_l": {"magna": "24.03", "premium": "28.60", "diesel": "27.03"},
            "fechas_prueba": ["2026-11-01", "2026-11-08", "2026-11-15"],
            "fracciones_capacidad_para_carga": ["0.40", "0.50", "0.40"],
            "factores_rendimiento_intervalos": ["1.00", "1.10"], "supuestos_comunes": ["Hipotético"],
            "vehiculos": [{"referencia_id": 1, "modelo_contiene": "MODELO-A", "elegible": True,
                           "combustible_escenario": "magna", "capacidad_supuesta_l": "50",
                           "rendimiento_base_supuesto_km_l": "10", "kilometraje_inicial_sintetico": 10000}]}


class SyntheticFuelTests(unittest.TestCase):
    def test_formulas_and_initial_fill_is_not_consumption(self):
        source = references()
        original = copy.deepcopy(source)
        data = make_dataset(source, scenario())
        self.assertEqual(source, original)
        self.assertEqual(len(data["cargas"]), 3)
        self.assertEqual(len(data["intervalos"]), 2)
        first, second, third = data["cargas"]
        self.assertEqual(first["costo_carga_sintetico_mxn"], "480.60")
        self.assertEqual(second["costo_carga_sintetico_mxn"], "600.75")
        interval = data["intervalos"][0]
        self.assertEqual(interval["distancia_sintetica_km"], 250)
        self.assertEqual(interval["consumo_estimado_sintetico_l"], "25.000")
        self.assertEqual(interval["rendimiento_sintetico_km_l"], "10.000000")
        self.assertEqual(interval["costo_estimado_sintetico_mxn_km"], "2.403000")
        summary = data["promedios"][0]
        self.assertEqual(summary["distancia_total_sintetica_km"], 470)
        self.assertEqual(summary["consumo_estimado_total_sintetico_l"], "45.000")
        self.assertEqual(summary["costo_intervalos_total_sintetico_mxn"], "1081.35")
        self.assertEqual(summary["rendimiento_global_sintetico_km_l"], "10.444444")
        self.assertNotEqual(summary["rendimiento_global_sintetico_km_l"], "10.500000")

    def test_price_references_and_money_rounding(self):
        self.assertEqual(rounded('36.045', 2), '36.05')
        for fuel, price in [("magna", "24.03"), ("premium", "28.60"), ("diesel", "27.03")]:
            config = scenario()
            config["vehiculos"][0]["combustible_escenario"] = fuel
            data = make_dataset(references(), config)
            for row in data["cargas"]:
                liters = Decimal(row["litros_cargados_sinteticos"])
                expected = (liters * Decimal(price)).quantize(Decimal("0.01"))
                self.assertEqual(Decimal(row["costo_carga_sintetico_mxn"]), expected)
                self.assertEqual(row["precio_referencia_mxn_l"], price)

    def test_single_fill_and_bad_configuration_are_rejected(self):
        config = scenario()
        config["fechas_prueba"] = config["fechas_prueba"][:1]
        with self.assertRaises(ValueError):
            make_dataset(references(), config)
        config = scenario()
        config["fracciones_capacidad_para_carga"][1] = "1.01"
        with self.assertRaises(ValueError):
            make_dataset(references(), config)
        config = scenario()
        config["fechas_prueba"][1] = config["fechas_prueba"][0]
        with self.assertRaises(ValueError):
            make_dataset(references(), config)
        with self.assertRaises(ValueError):
            make_dataset({"tipo_archivo": "REAL"}, scenario())

    def test_electric_and_unconfigured_references_are_excluded(self):
        source = references()
        source["vehiculos"] += [
            {"id": 2, "marca": "VOLVO", "modelo": "EX30", "anio": "2024", "kilometraje_actual": 0},
            {"id": 3, "marca": "Otra", "modelo": "Desconocido", "anio": "2024", "kilometraje_actual": 0},
        ]
        config = scenario()
        wrong_electric = copy.deepcopy(config["vehiculos"][0])
        wrong_electric.update({"referencia_id": 2, "modelo_contiene": "EX30"})
        config["vehiculos"].append(wrong_electric)
        data = make_dataset(source, config)
        self.assertEqual(len(data["excluidos"]), 2)
        self.assertEqual({r["vehiculo_referencia_id"] for r in data["cargas"]}, {1})

    def test_provenance_and_tank_bounds_are_explicit_on_every_row(self):
        data = make_dataset(references(), scenario())
        for kind in ["cargas", "intervalos", "promedios"]:
            for row in data[kind]:
                self.assertEqual(row["procedencia"], PROVENANCE)
                self.assertEqual(row["apto_entrenamiento_real"], 0)
                self.assertFalse(any(name in row for name in ["ticket_url", "proveedor", "foto"]))
        for row in data["cargas"]:
            self.assertGreater(Decimal(row["litros_cargados_sinteticos"]), 0)
            self.assertLessEqual(Decimal(row["litros_cargados_sinteticos"]), Decimal(row["capacidad_tanque_supuesta_l"]))

    def test_multiple_vehicle_intervals_do_not_cross_references(self):
        source, config = references(), scenario()
        second = copy.deepcopy(source["vehiculos"][0]); second["id"] = 2
        source["vehiculos"].append(second)
        profile = copy.deepcopy(config["vehiculos"][0]); profile["referencia_id"] = 2
        profile["kilometraje_inicial_sintetico"] = 20000
        config["vehiculos"].append(profile)
        data = make_dataset(source, config)
        charges = {r["carga_sintetica_id"]: r for r in data["cargas"]}
        self.assertEqual(len(data["intervalos"]), 4)
        for row in data["intervalos"]:
            for key in ["carga_inicio_sintetica_id", "carga_fin_sintetica_id"]:
                self.assertEqual(charges[row[key]]["vehiculo_referencia_id"], row["vehiculo_referencia_id"])

    def test_regeneration_is_identical_and_does_not_append_or_overwrite_unowned_data(self):
        files, _ = render_bundle(references(), scenario())
        self.assertEqual(files, render_bundle(references(), scenario())[0])
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary) / "isolated"
            target = root / "dataset"
            write_bundle(target, files, allowed_root=root)
            write_bundle(target, files, allowed_root=root)
            write_bundle(target, files, check=True, allowed_root=root)
            rows = list(csv.DictReader(io.StringIO((target / "cargas_sinteticas.csv").read_text(encoding="utf-8"))))
            self.assertEqual(len(rows), 3)
            self.assertEqual(len({r["carga_sintetica_id"] for r in rows}), 3)
            (target / "cargas_sinteticas.csv").write_text("tampered", encoding="utf-8")
            with self.assertRaises(ValueError):
                write_bundle(target, files, check=True, allowed_root=root)
            unowned = root / "unowned"
            unowned.mkdir()
            (unowned / "cargas_sinteticas.csv").write_text("keep", encoding="utf-8")
            with self.assertRaises(FileExistsError):
                write_bundle(unowned, files, allowed_root=root)
            self.assertEqual((unowned / "cargas_sinteticas.csv").read_text(), "keep")
            with self.assertRaises(ValueError):
                write_bundle(Path(temporary) / "operational", files, allowed_root=root)


if __name__ == "__main__":
    unittest.main()
