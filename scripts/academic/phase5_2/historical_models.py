"""Separate historical purchase-cost experiment, not a weekly consumption forecast."""
import hashlib
import json
import math
import os
from pathlib import Path
import sys
import csv
import importlib.metadata
import platform

ROOT = Path(__file__).resolve().parents[3]
BASE = ROOT / 'storage/app/academic_historical/fase5_2'
os.environ.setdefault('MPLCONFIGDIR', str(BASE / 'matplotlib'))
import matplotlib
matplotlib.use('Agg')
import matplotlib.pyplot as plt
import joblib
import numpy as np
from sklearn.compose import ColumnTransformer
from sklearn.dummy import DummyRegressor
from sklearn.linear_model import LinearRegression
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score
sys.path.insert(0, str(ROOT / 'scripts/academic/phase4'))
from regression import ordinary_least_squares, independent_metrics
from prepare import SOURCE_HASH


def selection(prepared):
    if prepared['source_sha256'] != SOURCE_HASH: raise ValueError('Unexpected source')
    included, excluded = [], []
    for row in prepared['records']:
        if row['origin'] != 'HISTORICO_XLSX' or row['training_real_approved'] is not False:
            raise ValueError('Synthetic/generated/mixed or unreviewed source')
        if row['vehicle_id'] is None or 'IMPORTE_DIFIERE_PRECIO_POR_LITROS' in row['flags']:
            excluded.append(row['key']); continue
        if not row['date'] or float(row['liters']) <= 0 or float(row['total']) <= 0:
            raise ValueError('Invalid historical input')
        included.append(row)
    included.sort(key=lambda r: (r['date'], r['key']))
    dates = sorted({r['date'] for r in included})
    if len(dates) < 20: raise ValueError('Insufficient distinct dates')
    cutoff = dates[int(len(dates) * .8)]
    train = [r for r in included if r['date'] < cutoff]
    test = [r for r in included if r['date'] >= cutoff]
    return included, excluded, train, test, cutoff


def matrix(rows): return np.asarray([[float(r['liters']), r['fuel']] for r in rows], dtype=object)
def target(rows): return np.asarray([float(r['total']) for r in rows])


def model(name):
    transforms = [('litros', 'passthrough', [0])]
    if name == 'lineal_litros_combustible':
        transforms.append(('combustible', OneHotEncoder(drop='first', handle_unknown='error', sparse_output=False), [1]))
    return Pipeline([('entradas', ColumnTransformer(transforms)),
                     ('regresion', DummyRegressor(strategy='mean') if name == 'media' else LinearRegression())])


def write_metadata(output):
    output = Path(output)
    path = output / 'metadata.json'
    if path.exists(): raise ValueError('Metadata already exists')
    categorical = joblib.load(output / 'lineal_litros_combustible.joblib')
    categories = categorical.named_steps['entradas'].named_transformers_['combustible'].categories_[0].tolist()
    metadata = {'version': 'compras_v1', 'python': platform.python_version(),
        'dependencias': {name: importlib.metadata.version(name) for name in ['numpy', 'scipy', 'scikit-learn', 'joblib', 'matplotlib']},
        'procedencia': 'HISTORICO_XLSX_EXPERIMENTO_NO_VALIDADO', 'uso_operativo': False,
        'categorias_combustible': categories, 'categoria_referencia': categories[0],
        'sha256_archivos': {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted(output.iterdir()) if p.is_file()},
        'sha256_codigo': hashlib.sha256(Path(__file__).read_bytes()).hexdigest()}
    path.write_text(json.dumps(metadata, ensure_ascii=False, indent=2), encoding='utf-8')


def run(output=None):
    output = Path(output or BASE / 'experiments/compras_v1').resolve()
    if not output.is_relative_to((BASE / 'experiments').resolve()): raise ValueError('Academic output only')
    if output.exists() and any(output.iterdir()): raise ValueError('Refusing overwrite')
    source = BASE / 'prepared_excel.json'
    prepared = json.loads(source.read_text(encoding='utf-8'))
    rows, excluded, train, test, cutoff = selection(prepared)
    x_train, y_train, x_test, y_test = matrix(train), target(train), matrix(test), target(test)
    metrics, errors, coefficients = [], [], {}
    for name in ['media', 'lineal_litros', 'lineal_litros_combustible', 'precio_ponderado_entrenamiento']:
        if name == 'precio_ponderado_entrenamiento':
            prices = {fuel: sum(float(r['total']) for r in train if r['fuel'] == fuel) / sum(float(r['liters']) for r in train if r['fuel'] == fuel) for fuel in {r['fuel'] for r in train}}
            predicted = np.array([prices[r['fuel']] * float(r['liters']) for r in test])
            coefficients[name] = prices
        else:
            fitted = model(name).fit(x_train, y_train)
            predicted = fitted.predict(x_test)
            reg = fitted.named_steps['regresion']
            coefficients[name] = {'media_mxn': float(reg.constant_[0, 0])} if name == 'media' else {'intercepto_mxn': float(reg.intercept_), 'coeficientes': reg.coef_.tolist()}
            if name == 'lineal_litros':
                manual = ordinary_least_squares(x_train[:, 0], y_train)
                assert math.isclose(manual['pendiente'], reg.coef_[0], abs_tol=1e-8)
                assert math.isclose(manual['intercepto'], reg.intercept_, abs_tol=1e-8)
                coefficients[name]['ols_independiente'] = manual
        score = independent_metrics(y_test, predicted)
        assert math.isclose(score['mae_mxn'], mean_absolute_error(y_test, predicted), abs_tol=1e-8)
        assert math.isclose(score['rmse_mxn'], math.sqrt(mean_squared_error(y_test, predicted)), abs_tol=1e-8)
        assert math.isclose(score['r2'], r2_score(y_test, predicted), abs_tol=1e-8)
        metrics.append({'modelo': name, **score})
        errors.extend({'modelo': name, 'key': row['key'], 'fecha': row['date'], 'vehiculo_id': row['vehicle_id'],
                       'observado_mxn': float(observed), 'estimado_mxn': float(estimate),
                       'residuo_mxn': float(observed - estimate)} for row, observed, estimate in zip(test, y_test, predicted))
    output.mkdir(parents=True, exist_ok=True)
    final_coefficients = {}
    for name in ['media', 'lineal_litros', 'lineal_litros_combustible']:
        fitted = model(name).fit(matrix(rows), target(rows))
        joblib.dump(fitted, output / (name + '.joblib'))
        reg = fitted.named_steps['regresion']
        final_coefficients[name] = {'media_mxn': float(reg.constant_[0, 0])} if name == 'media' else {'intercepto_mxn': float(reg.intercept_), 'coeficientes': reg.coef_.tolist()}
    result = {'version': 'compras_v1', 'procedencia': 'HISTORICO_XLSX_EXPERIMENTO_NO_VALIDADO',
        'objetivo': 'Importe de una compra condicionado a litros y tipo de combustible, no consumo por viaje ni gasto semanal.',
        'uso_operativo': False, 'aprobado_entrenamiento_real': False,
        'incluidas': len(rows), 'excluidas': excluded, 'corte_temporal': cutoff,
        'train_keys': [r['key'] for r in train], 'test_keys': [r['key'] for r in test],
        'n_train': len(train), 'n_test': len(test), 'metricas': metrics,
        'coeficientes_entrenamiento': coefficients, 'coeficientes_finales': final_coefficients,
        'sha256_preparacion': hashlib.sha256(source.read_bytes()).hexdigest(),
        'sha256_xlsx': SOURCE_HASH, 'predictoras': ['litros', 'tipo_combustible'],
        'exclusion': 'Alias pendiente o diferencia importe−litros×precio >0.50 MXN. Sin corregir las filas excluidas.',
        'limitaciones': ['No certifica procedencia operativa; revisión de archivos suministrados.',
            'Los litros deben definirse antes de comprar para un uso prospectivo.',
            'La aritmética de precios domina la relación; no es un pronóstico temporal.',
            'Vehículos y precios relacionados, evaluación temporal pequeña y sin calibración probabilística.',
            'Sin validación cruzada de todas las poblaciones o cambios de precio.',
            'No integrado al pronóstico semanal; no se fabrica la distancia futura.']}
    with (output / 'errores.csv').open('w', newline='', encoding='utf-8') as f:
        writer = csv.DictWriter(f, fieldnames=list(errors[0])); writer.writeheader(); writer.writerows(errors)
    plt.figure()
    for fuel in sorted({r['fuel'] for r in rows}):
        group = [r for r in rows if r['fuel'] == fuel]
        plt.scatter([float(r['liters']) for r in group], [float(r['total']) for r in group], label=fuel)
    plt.xlabel('Litros de la compra (L)'); plt.ylabel('Importe histórico (MXN)'); plt.legend()
    plt.title('Histórico suministrado — análisis experimental'); plt.tight_layout()
    plt.savefig(output / 'compras.png', dpi=140); plt.close()
    plt.figure(figsize=(10, 5)); index = np.arange(len(metrics))
    plt.bar(index - .2, [m['mae_mxn'] for m in metrics], .4, label='MAE')
    plt.bar(index + .2, [m['rmse_mxn'] for m in metrics], .4, label='RMSE')
    plt.xticks(index, ['Media', 'Litros', 'Litros + tipo', 'Precio previo'], rotation=10)
    plt.ylabel('Error temporal (MXN)'); plt.title('Comparación fuera de entrenamiento'); plt.legend(); plt.tight_layout()
    plt.savefig(output / 'metricas.png', dpi=140); plt.close()
    result['sha256_modelos'] = {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in output.glob('*.joblib')}
    (output / 'resultados.json').write_text(json.dumps(result, ensure_ascii=False, indent=2, allow_nan=False), encoding='utf-8')
    write_metadata(output)
    return result


if __name__ == '__main__':
    result = run()
    print(json.dumps({k: result[k] for k in ['incluidas', 'n_train', 'n_test', 'corte_temporal', 'metricas']}, ensure_ascii=False, indent=2))
