"""Offline academic experiment. Never imports application or database code."""
import csv
import hashlib
import importlib.metadata
import json
import os
import platform
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
BASE = ROOT / 'storage/app/academic_synthetic/fuel'
os.environ.setdefault('MPLCONFIGDIR', str(BASE / 'matplotlib_config_fase4'))
import matplotlib
matplotlib.use('Agg')
import matplotlib.pyplot as plt
import joblib
import numpy as np
from evaluation import evaluate
from regression import MODEL_LABELS, build_model, coefficients, inputs, targets, ordinary_least_squares
from validate_dataset import validated_dataset, PROVENANCE


def save_json(path, value):
    path.write_text(json.dumps(value, ensure_ascii=False, indent=2, sort_keys=True, allow_nan=False) + '\n', encoding='utf-8')


def plots(rows, result, simple, directory):
    x, y = inputs(rows)[:, 0].astype(float), targets(rows)
    def finish(name, xlabel, ylabel):
        plt.xlabel(xlabel); plt.ylabel(ylabel)
        plt.title('SINTETICO_ACADEMICO — sin validación operativa')
        plt.legend(fontsize=8); plt.tight_layout()
        plt.savefig(directory / name, dpi=140, metadata={'Software': 'SAICO fase4 v1'})
        plt.close()
    plt.figure(); plt.scatter(x, y, label='Observaciones sintéticas')
    finish('01_dispersion.png', 'Distancia del intervalo (km)', 'Costo sintético (MXN)')
    plt.figure(); plt.scatter(x, y, label='Observaciones sintéticas')
    grid = np.linspace(min(x), max(x), 100)
    plt.plot(grid, simple.predict(np.array([[v, '1'] for v in grid], dtype=object)), color='red', label='Recta académica: ajuste de 32 filas')
    finish('02_recta.png', 'Distancia del intervalo (km)', 'Costo sintético (MXN)')
    temporal = [v for v in result['predicciones'] if v['esquema'] == 'temporal']
    plt.figure()
    for name, label in MODEL_LABELS.items():
        values = [v for v in temporal if v['modelo'] == name]
        plt.scatter([v['observado_sintetico_mxn'] for v in values], [v['estimado_sintetico_mxn'] for v in values], label=label)
    plt.plot([min(y), max(y)], [min(y), max(y)], '--', label='Predicción perfecta')
    finish('03_observado_estimado.png', 'Observado sintético de prueba (MXN)', 'Predicción temporal (MXN)')
    plt.figure()
    for name, label in MODEL_LABELS.items():
        values = [v for v in temporal if v['modelo'] == name]
        plt.scatter([v['estimado_sintetico_mxn'] for v in values], [v['residuo_observado_menos_estimado_mxn'] for v in values], label=label)
    plt.axhline(0, color='black', linestyle='--', label='Error cero')
    finish('04_residuos.png', 'Predicción temporal (MXN)', 'Residuo: observado − estimado (MXN)')
    plt.figure(figsize=(9, 5))
    scores = [v for v in result['metricas'] if v['esquema'] == 'temporal']
    positions = np.arange(3)
    plt.bar(positions - .2, [v['mae_mxn'] for v in scores], .4, label='MAE')
    plt.bar(positions + .2, [v['rmse_mxn'] for v in scores], .4, label='RMSE')
    plt.xticks(positions, ['Media', 'Kilómetros', 'Kilómetros + vehículo'])
    finish('05_metricas.png', 'Modelo — evaluación temporal', 'Error fuera de entrenamiento (MXN)')


def run(output=None):
    output = Path(output or BASE / 'experiments/fase4_v1').resolve()
    allowed = (BASE / 'experiments').resolve()
    if not output.is_relative_to(allowed) or output == allowed:
        raise ValueError('Output must be a child of the academic experiments directory')
    if output.exists() and any(output.iterdir()):
        raise ValueError('Refusing to overwrite an existing experiment')
    rows, validation = validated_dataset(BASE / 'datasets/provisional_v1')
    result = evaluate(rows)
    output.mkdir(parents=True, exist_ok=True)
    save_json(output / 'validacion.json', validation)
    save_json(output / 'evaluacion.json', result)
    with (output / 'errores_individuales.csv').open('w', newline='', encoding='utf-8') as file:
        writer = csv.DictWriter(file, fieldnames=list(result['predicciones'][0]))
        writer.writeheader(); writer.writerows(result['predicciones'])
    final = {}
    models = {}
    for name in MODEL_LABELS:
        model = build_model(name).fit(inputs(rows), targets(rows))
        models[name] = model
        final[name] = coefficients(model, name)
        joblib.dump(model, output / (name + '.joblib'))
    final['ols_independiente_32'] = ordinary_least_squares(inputs(rows)[:, 0], targets(rows))
    save_json(output / 'coeficientes_finales.json', final)
    plots(rows, result, models['lineal_km'], output)
    metadata = {'version': 'fase4_v1', 'procedencia': PROVENANCE, 'uso_operativo': False,
        'apto_entrenamiento_real': False, 'n_ajuste_final': 32,
        'evaluacion': 'Separada, fuera de muestra; ajuste final posterior sobre 32 filas',
        'python': platform.python_version(),
        'dependencias': {name: importlib.metadata.version(name) for name in ['numpy', 'scipy', 'scikit-learn', 'matplotlib', 'joblib']},
        'sha256_fuente': validation['sha256_fuente'],
        'sha256_codigo': {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted(Path(__file__).parent.glob('*.py'))},
        'entradas': {'kilometros': 'Número finito dentro del rango observado del vehículo', 'vehiculo': 'ID categórico conocido', 'procedencia': PROVENANCE},
        'salida': 'estimado_sintetico_mxn; no es probabilidad ni gasto real',
        'rechazar': ['uso operativo', 'vehículo desconocido', 'extrapolación', 'origen real o mixto', 'artefacto no confiable'],
        'rangos_km_por_vehiculo': {v: [min(float(r['distancia_sintetica_km']) for r in rows if r['vehiculo_referencia_id'] == v), max(float(r['distancia_sintetica_km']) for r in rows if r['vehiculo_referencia_id'] == v)] for v in sorted(set(r['vehiculo_referencia_id'] for r in rows))}}
    metadata['sha256_artefactos'] = {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted(output.iterdir()) if p.is_file()}
    save_json(output / 'metadata.json', metadata)
    _, after = validated_dataset(BASE / 'datasets/provisional_v1')
    assert after == validation
    return output


if __name__ == '__main__':
    print(run())
