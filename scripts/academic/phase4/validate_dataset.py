"""Read-only validation of the existing synthetic dataset; standard library only."""
import argparse
import csv
import hashlib
import io
import json
from collections import Counter, defaultdict
from datetime import date
from decimal import Decimal, InvalidOperation, ROUND_HALF_UP
from pathlib import Path

PROVENANCE = "SINTETICO_ACADEMICO"
FILES = {
    "cargas_sinteticas.csv", "intervalos_sinteticos.csv", "promedios_sinteticos.csv",
    "vehiculos_escenario.json", "diccionario_sintetico.json", "manifest_sintetico.json",
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def number(value):
    try:
        result = Decimal(value)
    except (InvalidOperation, TypeError) as error:
        raise ValueError("Missing or invalid numeric data") from error
    require(result.is_finite(), "Non-finite numeric data")
    return result


def close(value, expected):
    return abs(number(value) - expected) <= Decimal("0.0000005")


def validated_dataset(directory):
    directory = Path(directory)
    original = {name: (directory / name).read_bytes() for name in FILES}
    manifest = json.loads(original["manifest_sintetico.json"])
    require(manifest["procedencia"] == PROVENANCE, "Not a synthetic academic manifest")
    require(manifest["apto_entrenamiento_real"] is False, "Real training must remain forbidden")
    require(manifest["integrado_en_apk"] is False, "The dataset must not be integrated into the APK")
    require(set(manifest["sha256"]) == FILES - {"manifest_sintetico.json"}, "Unexpected manifest files")
    for name, digest in manifest["sha256"].items():
        require(hashlib.sha256(original[name]).hexdigest() == digest, f"Integrity mismatch: {name}")

    def rows(name):
        values = list(csv.DictReader(io.StringIO(original[name].decode("utf-8"))))
        require(values and all(all(v is not None and v != "" for v in r.values()) for r in values),
                f"Missing fields: {name}")
        require(all(r["procedencia"] == PROVENANCE and r["apto_entrenamiento_real"] == "0" for r in values),
                f"Mixed origin or real-training approval: {name}")
        return values

    charges = rows("cargas_sinteticas.csv")
    intervals = rows("intervalos_sinteticos.csv")
    averages = rows("promedios_sinteticos.csv")
    vehicles = json.loads(original["vehiculos_escenario.json"])
    dictionary = json.loads(original["diccionario_sintetico.json"])
    require(vehicles["procedencia"] == dictionary["procedencia"] == PROVENANCE, "Mixed JSON provenance")
    allowed = {str(v["vehiculo_referencia_id"]) for v in vehicles["vehiculos"]}
    by_charge = {r["carga_sintetica_id"]: r for r in charges}
    require(len(by_charge) == len(charges), "Duplicate charge IDs")
    require(len({r["intervalo_sintetico_id"] for r in intervals}) == len(intervals), "Duplicate interval IDs")
    groups = defaultdict(list)
    for row in charges:
        vehicle = row["vehiculo_referencia_id"]
        require(vehicle in allowed, "Unknown or excluded vehicle")
        date.fromisoformat(row["fecha_prueba"])
        km = number(row["kilometraje_sintetico"])
        require(km >= 0 and km == km.to_integral_value(), "Invalid odometer")
        liters = number(row["litros_cargados_sinteticos"])
        require(0 < liters <= number(row["capacidad_tanque_supuesta_l"]), "Invalid tank balance")
        price = number(row["precio_referencia_mxn_l"])
        require(price == number(manifest["precios_referencia_mxn_l"][row["combustible_escenario"]]), "Wrong reference price")
        cost = number(row["costo_carga_sintetico_mxn"])
        require(cost == (liters * price).quantize(Decimal(".01"), rounding=ROUND_HALF_UP), "Incorrect charge cost")
        require(close(row["precio_derivado_mxn_l"], cost / liters), "Incorrect derived unit price")
        require(row["tanque_lleno_sintetico"] == "1", "This experiment requires complete fills")
        groups[vehicle].append(row)
    require(set(groups) == allowed, "Vehicle groups differ from reference metadata")
    expected_pairs = set()
    for group in groups.values():
        group.sort(key=lambda r: r["fecha_prueba"])
        require(len(group) >= 2, "A single fill is not a consumption observation")
        for first, second in zip(group, group[1:]):
            require(first["fecha_prueba"] < second["fecha_prueba"], "Ambiguous date ordering")
            require(number(second["kilometraje_sintetico"]) > number(first["kilometraje_sintetico"]), "Odometer does not advance")
            expected_pairs.add((first["carga_sintetica_id"], second["carga_sintetica_id"]))
    observed_pairs = set()
    interval_groups = defaultdict(list)
    for row in intervals:
        pair = row["carga_inicio_sintetica_id"], row["carga_fin_sintetica_id"]
        require(pair not in observed_pairs and pair in expected_pairs, "Duplicate/non-consecutive interval")
        observed_pairs.add(pair)
        first, second = (by_charge[i] for i in pair)
        vehicle = row["vehiculo_referencia_id"]
        require(first["vehiculo_referencia_id"] == second["vehiculo_referencia_id"] == vehicle, "Cross-vehicle interval")
        require(row["fecha_inicio_prueba"] == first["fecha_prueba"] and row["fecha_fin_prueba"] == second["fecha_prueba"], "Interval date mismatch")
        require(first["combustible_escenario"] == second["combustible_escenario"] == row["combustible_escenario"], "Fuel mismatch")
        distance = number(second["kilometraje_sintetico"]) - number(first["kilometraje_sintetico"])
        liters = number(second["litros_cargados_sinteticos"])
        cost = number(second["costo_carga_sintetico_mxn"])
        require(number(row["distancia_sintetica_km"]) == distance > 0, "Incorrect distance")
        require(number(row["consumo_estimado_sintetico_l"]) == number(row["litros_cargados_al_cierre"]) == liters, "Incorrect synthetic consumption")
        require(number(row["precio_referencia_mxn_l"]) == number(second["precio_referencia_mxn_l"]), "Interval price mismatch")
        require(number(row["costo_consumo_estimado_sintetico_mxn"]) == cost, "Incorrect interval cost")
        require(close(row["rendimiento_sintetico_km_l"], distance / liters), "Incorrect efficiency")
        require(close(row["costo_estimado_sintetico_mxn_km"], cost / distance), "Incorrect cost per km")
        require(row["valido_solo_para_ejercicio_sintetico"] == "1", "Invalid synthetic eligibility")
        interval_groups[vehicle].append(row)
    require(observed_pairs == expected_pairs, "Missing generated intervals")
    require(len(averages) == len(allowed) == len({r["vehiculo_referencia_id"] for r in averages}), "Duplicate/missing summaries")
    for row in averages:
        values = interval_groups[row["vehiculo_referencia_id"]]
        distance = sum(number(v["distancia_sintetica_km"]) for v in values)
        liters = sum(number(v["consumo_estimado_sintetico_l"]) for v in values)
        cost = sum(number(v["costo_consumo_estimado_sintetico_mxn"]) for v in values)
        require(number(row["distancia_total_sintetica_km"]) == distance, "Summary distance mismatch")
        require(number(row["consumo_estimado_total_sintetico_l"]) == liters, "Summary liters mismatch")
        require(number(row["costo_intervalos_total_sintetico_mxn"]) == cost, "Summary cost mismatch")
        require(close(row["rendimiento_global_sintetico_km_l"], distance / liters), "Incorrect weighted efficiency")
        require(close(row["costo_global_sintetico_mxn_km"], cost / distance), "Incorrect weighted cost per km")
    require(len(charges) == manifest["cargas_sinteticas"], "Charge count differs from manifest")
    require(len(intervals) == manifest["intervalos_validos_solo_sinteticos"], "Interval count differs from manifest")
    require(all((directory / name).read_bytes() == content for name, content in original.items()), "Source changed during validation")
    summary = {
        "procedencia": PROVENANCE, "vehiculos": len(allowed), "cargas": len(charges),
        "intervalos": len(intervals), "intervalos_por_vehiculo": dict(sorted(Counter(r["vehiculo_referencia_id"] for r in intervals).items())),
        "faltantes": 0, "duplicados": 0, "inconsistencias_detectadas": 0,
        "integridad_original": "OK", "escrituras_dataset": 0,
        "x": "distancia_sintetica_km", "y": "costo_consumo_estimado_sintetico_mxn",
        "datos_reales_mezclados": False, "apto_entrenamiento_real": False,
        "sha256_fuente": {name: hashlib.sha256(content).hexdigest() for name, content in sorted(original.items())},
    }
    return intervals, summary


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    args = parser.parse_args()
    _, summary = validated_dataset(args.directory)
    print(json.dumps(summary, ensure_ascii=False, indent=2))
