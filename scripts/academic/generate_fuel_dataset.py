"""Deterministic, file-only academic simulation. No database or APK integration."""
import argparse
import copy
import csv
import hashlib
import io
import json
from datetime import date
from decimal import Decimal, InvalidOperation, ROUND_HALF_UP
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OUTPUT_ROOT = ROOT / "storage/app/academic_synthetic/fuel/datasets"
PROVENANCE = "SINTETICO_ACADEMICO"
VERSION = "1.0.0"
OWNED_FILES = {
    "cargas_sinteticas.csv", "intervalos_sinteticos.csv", "promedios_sinteticos.csv",
    "vehiculos_escenario.json", "diccionario_sintetico.json", "manifest_sintetico.json",
}


def dec(value):
    try:
        result = Decimal(str(value))
    except InvalidOperation as error:
        raise ValueError("Invalid scenario number") from error
    if not result.is_finite():
        raise ValueError("Non-finite scenario number")
    return result


def rounded(value, places):
    return format(dec(value).quantize(Decimal(1).scaleb(-places), rounding=ROUND_HALF_UP), f".{places}f")


def make_dataset(references, scenario):
    if references.get("tipo_archivo") != "REFERENCIAS_LOCALES_SOLO_LECTURA":
        raise ValueError("Use the read-only reference snapshot, not operational/synthetic charges")
    if scenario.get("procedencia") != PROVENANCE:
        raise ValueError("Synthetic provenance is mandatory")
    vehicles = {int(v["id"]): v for v in references["vehiculos"]}
    if len(vehicles) != len(references["vehiculos"]):
        raise ValueError("Duplicate vehicle references")
    profiles = {int(v["referencia_id"]): v for v in scenario["vehiculos"]}
    if len(profiles) != len(scenario["vehiculos"]):
        raise ValueError("Duplicate scenario profiles")
    dates = [date.fromisoformat(d) for d in scenario["fechas_prueba"]]
    if len(dates) < 2 or dates != sorted(set(dates)):
        raise ValueError("At least two strictly ordered test dates are required")
    fractions = [dec(v) for v in scenario["fracciones_capacidad_para_carga"]]
    factors = [dec(v) for v in scenario["factores_rendimiento_intervalos"]]
    if len(fractions) != len(dates) or len(factors) != len(dates) - 1:
        raise ValueError("Dates, fill fractions and interval factors do not align")
    if any(f <= 0 or f > 1 for f in fractions) or any(f <= 0 for f in factors):
        raise ValueError("Invalid fill fractions or efficiency factors")
    prices = {k: dec(v) for k, v in scenario["precios_referencia_mxn_l"].items()}
    if any(p <= 0 for p in prices.values()):
        raise ValueError("Reference prices must be positive")

    charges, intervals, averages, metadata, excluded = [], [], [], [], []
    for vehicle_id, vehicle in sorted(vehicles.items()):
        profile = profiles.get(vehicle_id)
        identity = {"vehiculo_referencia_id": vehicle_id, "marca": vehicle["marca"],
                    "modelo": vehicle["modelo"], "anio_catalogo": vehicle["anio"]}
        description = f"{vehicle['marca']} {vehicle['modelo']}".upper()
        reason = None
        if profile is None:
            reason = "No hay supuestos revisados para esta referencia; no se genera automáticamente."
        elif "EX30" in description or "ELECTRIC" in description:
            reason = "Referencia eléctrica: excluida del ejercicio de combustible líquido."
        elif not profile["elegible"]:
            reason = profile["motivo_exclusion"]
        elif profile["modelo_contiene"].upper() not in description:
            reason = "La identidad del catálogo cambió; revisar el perfil antes de generar."
        if reason:
            excluded.append({**identity, "motivo": reason})
            continue
        fuel = profile["combustible_escenario"]
        if fuel not in prices:
            raise ValueError(f"No reference price for scenario fuel {fuel}")
        capacity = dec(profile["capacidad_supuesta_l"])
        efficiency = dec(profile["rendimiento_base_supuesto_km_l"])
        mileage = profile["kilometraje_inicial_sintetico"]
        if capacity <= 0 or efficiency <= 0 or type(mileage) is not int or mileage < 0:
            raise ValueError("Positive hypothetical capacity/efficiency and integer mileage required")
        observed = sorted({r["tipo_combustible"] for r in references["cargas_existentes"]
                           if int(r["vehiculo_id"]) == vehicle_id})
        metadata.append({**identity, "procedencia_conjunto": PROVENANCE,
                         "odometro_real_solo_referencia": vehicle["kilometraje_actual"],
                         "combustibles_en_registros_existentes_no_ficha_tecnica": observed,
                         "supuestos_no_verificados": copy.deepcopy(profile)})
        previous = None
        vehicle_intervals = []
        for index, day in enumerate(dates):
            liters = dec(rounded(capacity * fractions[index], 3))
            if liters <= 0 or liters > capacity:
                raise ValueError("Hypothetical fill exceeds the hypothetical tank")
            if previous is not None:
                step = int((liters * efficiency * factors[index - 1]).quantize(Decimal("1"), rounding=ROUND_HALF_UP))
                if step <= 0:
                    raise ValueError("Synthetic distance must advance")
                mileage += step
            cost = dec(rounded(liters * prices[fuel], 2))
            charge_id = f"SINT-V{vehicle_id:03d}-C{index + 1:02d}"
            row = {"carga_sintetica_id": charge_id, "vehiculo_referencia_id": vehicle_id,
                   "fecha_prueba": day.isoformat(), "kilometraje_sintetico": mileage,
                   "combustible_escenario": fuel, "capacidad_tanque_supuesta_l": rounded(capacity, 3),
                   "litros_cargados_sinteticos": rounded(liters, 3),
                   "precio_referencia_mxn_l": rounded(prices[fuel], 2),
                   "precio_derivado_mxn_l": rounded(cost / liters, 6),
                   "costo_carga_sintetico_mxn": rounded(cost, 2), "tanque_lleno_sintetico": 1,
                   "procedencia": PROVENANCE, "apto_entrenamiento_real": 0}
            charges.append(row)
            if previous is not None:
                distance = mileage - previous["kilometraje_sintetico"]
                interval = {"intervalo_sintetico_id": f"SINT-V{vehicle_id:03d}-I{index:02d}",
                            "vehiculo_referencia_id": vehicle_id,
                            "carga_inicio_sintetica_id": previous["carga_sintetica_id"],
                            "carga_fin_sintetica_id": charge_id,
                            "fecha_inicio_prueba": previous["fecha_prueba"], "fecha_fin_prueba": day.isoformat(),
                            "combustible_escenario": fuel, "distancia_sintetica_km": distance,
                            "litros_cargados_al_cierre": rounded(liters, 3),
                            "consumo_estimado_sintetico_l": rounded(liters, 3),
                            "precio_referencia_mxn_l": rounded(prices[fuel], 2),
                            "costo_consumo_estimado_sintetico_mxn": rounded(cost, 2),
                            "rendimiento_sintetico_km_l": rounded(dec(distance) / liters, 6),
                            "costo_estimado_sintetico_mxn_km": rounded(cost / dec(distance), 6),
                            "procedencia": PROVENANCE, "valido_solo_para_ejercicio_sintetico": 1,
                            "apto_entrenamiento_real": 0}
                intervals.append(interval)
                vehicle_intervals.append(interval)
            previous = row
        distance_total = sum(r["distancia_sintetica_km"] for r in vehicle_intervals)
        consumed_total = sum((dec(r["consumo_estimado_sintetico_l"]) for r in vehicle_intervals), Decimal(0))
        cost_total = sum((dec(r["costo_consumo_estimado_sintetico_mxn"]) for r in vehicle_intervals), Decimal(0))
        averages.append({**identity, "combustible_escenario": fuel,
                         "capacidad_tanque_supuesta_l": rounded(capacity, 3), "cargas_sinteticas": len(dates),
                         "intervalos_sinteticos": len(vehicle_intervals), "distancia_total_sintetica_km": distance_total,
                         "consumo_estimado_total_sintetico_l": rounded(consumed_total, 3),
                         "costo_intervalos_total_sintetico_mxn": rounded(cost_total, 2),
                         "rendimiento_global_sintetico_km_l": rounded(dec(distance_total) / consumed_total, 6),
                         "costo_global_sintetico_mxn_km": rounded(cost_total / dec(distance_total), 6),
                         "consumo_global_sintetico_l_100km": rounded(100 * consumed_total / dec(distance_total), 6),
                         "procedencia": PROVENANCE, "apto_entrenamiento_real": 0})
    if not charges:
        raise ValueError("No eligible reference vehicles; no dataset written")
    return {"cargas": charges, "intervalos": intervals, "promedios": averages,
            "vehiculos": metadata, "excluidos": excluded}


def json_bytes(value):
    return (json.dumps(value, ensure_ascii=False, sort_keys=True, indent=2) + "\n").encode("utf-8")


def csv_bytes(rows):
    text = io.StringIO(newline="")
    writer = csv.DictWriter(text, fieldnames=list(rows[0]), lineterminator="\n")
    writer.writeheader()
    writer.writerows(rows)
    return text.getvalue().encode("utf-8")


def render_bundle(references, scenario):
    dataset = make_dataset(references, scenario)
    dictionary = {
        "procedencia": PROVENANCE,
        "uso": "Pruebas académicas offline; prohibido mezclar con datos reales o publicar como predictor operativo.",
        "formulas": {
            "costo_carga": "round_half_up(litros_cargados * precio_referencia, 2)",
            "precio_derivado": "costo_carga_redondeado / litros_cargados; puede diferir mínimamente de la referencia por centavos",
            "distancia": "odómetro sintético al cierre - odómetro sintético inicial, mismo vehículo",
            "consumo_estimado": "litros de la SEGUNDA carga de dos llenos consecutivos, solo bajo los supuestos sintéticos de balance",
            "rendimiento": "distancia / consumo_estimado; una carga aislada no produce intervalo",
            "costo_km": "costo de la carga al cierre / distancia, precio constante por tipo en este escenario",
            "rendimiento_global": "suma(distancias) / suma(consumos), no media aritmética de razones",
            "costo_global_km": "suma(costos al cierre) / suma(distancias)",
            "datos_construidos": "distancia diseñada = round_half_up(litros al cierre * rendimiento base supuesto * factor); no evidencia empírica",
        },
        "columnas": {},
        "supuestos": scenario["supuestos_comunes"],
        "futura_regresion_academica": {
            "archivo": "intervalos_sinteticos.csv", "entrada_candidata": "distancia_sintetica_km",
            "objetivo_candidato": "costo_consumo_estimado_sintetico_mxn",
            "categorias_no_magnitudes": ["vehiculo_referencia_id", "combustible_escenario"],
            "prohibido_como_entrada_del_mismo_objetivo": ["costo_consumo_estimado_sintetico_mxn", "consumo_estimado_sintetico_l", "rendimiento_sintetico_km_l", "costo_estimado_sintetico_mxn_km"],
            "nota": "Un buen ajuste sería esperable por construcción; no valida precios, consumo ni generalización reales. No se entrena aquí.",
        },
    }
    for group in ["cargas", "intervalos", "promedios"]:
        for key in dataset[group][0]:
            dictionary["columnas"][key] = {"grupo": group, "faltantes": "no se imputan mediciones reales", "naturaleza": "sintético, salvo identidad explícita de referencia"}
    files = {
        "cargas_sinteticas.csv": csv_bytes(dataset["cargas"]),
        "intervalos_sinteticos.csv": csv_bytes(dataset["intervalos"]),
        "promedios_sinteticos.csv": csv_bytes(dataset["promedios"]),
        "vehiculos_escenario.json": json_bytes({"procedencia": PROVENANCE, "vehiculos": dataset["vehiculos"], "excluidos": dataset["excluidos"]}),
        "diccionario_sintetico.json": json_bytes(dictionary),
    }
    manifest = {
        "generador": "generate_fuel_dataset.py", "version": VERSION, "procedencia": PROVENANCE,
        "vehiculos_elegibles": len(dataset["vehiculos"]), "vehiculos_excluidos": len(dataset["excluidos"]),
        "cargas_sinteticas": len(dataset["cargas"]), "intervalos_validos_solo_sinteticos": len(dataset["intervalos"]),
        "observaciones_reales_generadas": 0, "apto_entrenamiento_real": False,
        "entrenamiento_ejecutado": False, "integrado_en_apk": False,
        "origen_precios": scenario["origen_precios"], "precios_referencia_mxn_l": scenario["precios_referencia_mxn_l"],
        "hash_referencias_canonico": hashlib.sha256(json_bytes(references)).hexdigest(),
        "hash_escenario_canonico": hashlib.sha256(json_bytes(scenario)).hexdigest(),
        "sha256": {name: hashlib.sha256(content).hexdigest() for name, content in files.items()},
        "nota": "Salida determinista sin fecha de ejecución variable; regenerar reemplaza solo estos archivos propios, nunca añade filas.",
    }
    files["manifest_sintetico.json"] = json_bytes(manifest)
    return files, manifest


def write_bundle(directory, files, *, check=False, allowed_root=OUTPUT_ROOT):
    directory, root = Path(directory).resolve(), Path(allowed_root).resolve()
    if directory == root or not directory.is_relative_to(root):
        raise ValueError("Output must be a child of the isolated academic directory")
    if set(files) != OWNED_FILES:
        raise ValueError("Unexpected output files")
    marker = directory / "manifest_sintetico.json"
    if marker.exists():
        old = json.loads(marker.read_text(encoding="utf-8"))
        if old.get("procedencia") != PROVENANCE or old.get("generador") != "generate_fuel_dataset.py":
            raise ValueError("Refusing to overwrite an unrelated dataset")
    elif any((directory / name).exists() for name in files):
        raise FileExistsError("Existing files have no synthetic ownership marker")
    if check:
        for name, content in files.items():
            if not (directory / name).is_file() or (directory / name).read_bytes() != content:
                raise ValueError(f"Regeneration/integrity mismatch: {name}")
        return
    directory.mkdir(parents=True, exist_ok=True)
    # Manifest is last: a partial write must not be considered a complete export.
    for name, content in files.items():
        (directory / name).write_bytes(content)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--references", type=Path, required=True)
    parser.add_argument("--scenario", type=Path, default=Path(__file__).with_name("fuel_scenarios.json"))
    parser.add_argument("--output", type=Path, default=OUTPUT_ROOT / "provisional_v1")
    parser.add_argument("--check", action="store_true", help="Read-only deterministic regeneration and integrity check")
    args = parser.parse_args()
    reference = json.loads(args.references.read_text(encoding="utf-8"))
    config = json.loads(args.scenario.read_text(encoding="utf-8"))
    bundle, summary = render_bundle(reference, config)
    write_bundle(args.output, bundle, check=args.check)
    print(json.dumps({"procedencia": PROVENANCE, "vehiculos": summary["vehiculos_elegibles"],
                      "cargas": summary["cargas_sinteticas"], "intervalos": summary["intervalos_validos_solo_sinteticos"],
                      "modo": "verificado_sin_escribir" if args.check else "archivos_sinteticos_generados",
                      "directorio": str(args.output.resolve()), "entrenamiento_ejecutado": False}, ensure_ascii=False, indent=2))
