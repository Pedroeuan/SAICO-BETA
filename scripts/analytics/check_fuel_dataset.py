"""Verify an immutable real-data export. Standard library only; no training."""
import argparse
import csv
import hashlib
import json
from pathlib import Path


def check(directory: Path) -> dict:
    manifest = json.loads((directory / "manifest.json").read_text(encoding="utf-8"))
    expected = {
        "fuente_minima.json", "cargas_preparadas.csv", "intervalos_candidatos.csv",
        "revision_procedencia.csv", "diccionario.json",
    }
    if set(manifest["sha256"]) != expected:
        raise ValueError("Unexpected dataset files")
    for name, digest in manifest["sha256"].items():
        if hashlib.sha256((directory / name).read_bytes()).hexdigest() != digest:
            raise ValueError(f"Integrity check failed: {name}")
    with (directory / "cargas_preparadas.csv").open(encoding="utf-8", newline="") as file:
        rows = list(csv.DictReader(file))
    with (directory / "intervalos_candidatos.csv").open(encoding="utf-8", newline="") as file:
        intervals = list(csv.DictReader(file))
    if len(rows) != manifest["registros"] or len(intervals) != manifest["intervalos"]:
        raise ValueError("Row counts do not match manifest")
    ids = {row["carga_id"] for row in rows}
    if len(ids) != len(rows):
        raise ValueError("Duplicate record identifiers")
    for interval in intervals:
        if interval["carga_inicio_id"] not in ids or interval["carga_fin_id"] not in ids:
            raise ValueError("Interval references an unknown record")
        if any(value not in ids for value in interval["cargas_incluidas"].split("|")):
            raise ValueError("Interval includes unknown charges")
    if any(row["aprobado_entrenamiento"] != "0" for row in rows + intervals):
        raise ValueError("This phase does not approve training rows")
    if manifest["entrenamiento_habilitado"] or manifest["modelo_entrenado"]:
        raise ValueError("Training must remain disabled")
    return {"integridad": "OK", "registros": len(rows), "intervalos": len(intervals),
            "aprobados_entrenamiento": 0, "modelo_entrenado": False}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    args = parser.parse_args()
    print(json.dumps(check(args.directory), ensure_ascii=False, indent=2))
