"""Reproducible out-of-sample evaluations, without test-set preprocessing."""
import math
from collections import defaultdict
import numpy as np
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score
from sklearn.model_selection import LeaveOneGroupOut, train_test_split
from regression import (MODEL_LABELS, build_model, coefficients, independent_metrics,
                        inputs, ordinary_least_squares, targets)
from validate_dataset import PROVENANCE

SCHEME_LABELS = {
    'temporal': 'Intervalo posterior de vehículos conocidos',
    'vehiculo_excluido': 'Vehículo no observado (8 exclusiones)',
    'aleatoria_diagnostico': 'Aleatoria estratificada: solo diagnóstico',
}


def make_splits(rows, seed=42):
    groups = np.asarray([str(r['vehiculo_referencia_id']) for r in rows])
    grouped = defaultdict(list)
    for index, row in enumerate(rows):
        grouped[str(row['vehiculo_referencia_id'])].append(index)
    train, test = [], []
    for group in grouped.values():
        group.sort(key=lambda i: rows[i]['fecha_fin_prueba'])
        if len(group) < 2:
            raise ValueError('At least two intervals per vehicle required')
        train.extend(group[:-1]); test.append(group[-1])
    splits = [{'esquema': 'temporal', 'fold': 'ultimo_intervalo',
               'train': np.asarray(sorted(train)), 'test': np.asarray(sorted(test))}]
    for training, testing in LeaveOneGroupOut().split(np.arange(len(rows)), groups=groups):
        splits.append({'esquema': 'vehiculo_excluido', 'fold': f'vehiculo_{groups[testing[0]]}',
                       'train': training, 'test': testing})
    training, testing = train_test_split(np.arange(len(rows)), test_size=.25,
        random_state=seed, stratify=groups)
    splits.append({'esquema': 'aleatoria_diagnostico', 'fold': f'semilla_{seed}',
                   'train': np.sort(training), 'test': np.sort(testing)})
    return splits


def checked_metrics(y, prediction):
    independent = independent_metrics(y, prediction)
    computed = {'mae_mxn': float(mean_absolute_error(y, prediction)),
                'rmse_mxn': float(math.sqrt(mean_squared_error(y, prediction))),
                'r2': float(r2_score(y, prediction)) if independent['r2'] is not None else None,
                'n': len(y)}
    for key in ['mae_mxn', 'rmse_mxn', 'r2']:
        if independent[key] is not None and not math.isclose(computed[key], independent[key], rel_tol=1e-10, abs_tol=1e-8):
            raise AssertionError(f'Independent metric differs: {key}')
    return computed


def evaluate(rows, seed=42):
    x, y = inputs(rows), targets(rows)
    predictions, folds, fits, partitions = [], [], [], []
    for split in make_splits(rows, seed):
        training, testing = split['train'], split['test']
        train_ids = [rows[i]['intervalo_sintetico_id'] for i in training]
        test_ids = [rows[i]['intervalo_sintetico_id'] for i in testing]
        if set(train_ids) & set(test_ids):
            raise AssertionError('Training/test contamination')
        train_vehicles = sorted(set(x[training, 1]))
        test_vehicles = sorted(set(x[testing, 1]))
        posterior = [v for v in test_vehicles if any(
            rows[a]['fecha_fin_prueba'] > rows[b]['fecha_fin_prueba']
            for a in training for b in testing
            if rows[a]['vehiculo_referencia_id'] == rows[b]['vehiculo_referencia_id'] == v)]
        partitions.append({'esquema': split['esquema'], 'fold': split['fold'],
            'train_ids': train_ids, 'test_ids': test_ids,
            'vehiculos_train': train_vehicles, 'vehiculos_test': test_vehicles,
            'vehiculos_con_futuro_en_entrenamiento': posterior})
        for name in MODEL_LABELS:
            if name == 'lineal_km_vehiculo' and set(test_vehicles) - set(train_vehicles):
                folds.append({'esquema': split['esquema'], 'fold': split['fold'], 'modelo': name,
                    'estado': 'NO_APLICABLE', 'motivo': 'Identidades de vehículos no observadas; no se inventa su efecto categórico.'})
                continue
            model = build_model(name).fit(x[training], y[training])
            prediction = model.predict(x[testing])
            metric = checked_metrics(y[testing], prediction)
            folds.append({'esquema': split['esquema'], 'fold': split['fold'], 'modelo': name,
                          'estado': 'EVALUADO', **metric})
            info = coefficients(model, name)
            if name == 'lineal_km':
                manual = ordinary_least_squares(x[training, 0], y[training])
                if not (math.isclose(info['intercepto_mxn'], manual['intercepto'], abs_tol=1e-8)
                        and math.isclose(info['pendiente_mxn_km'], manual['pendiente'], abs_tol=1e-10)):
                    raise AssertionError('Fold OLS verification failed')
                info['ols_independiente'] = manual
            fits.append({'esquema': split['esquema'], 'fold': split['fold'], 'modelo': name,
                         'n_train': len(training), 'n_test': len(testing), 'coeficientes': info})
            for i, estimate in zip(testing, prediction):
                observed, estimate = float(y[i]), float(estimate)
                residual = observed - estimate
                predictions.append({'esquema': split['esquema'], 'fold': split['fold'], 'modelo': name,
                    'intervalo_sintetico_id': rows[i]['intervalo_sintetico_id'],
                    'vehiculo_referencia_id': rows[i]['vehiculo_referencia_id'],
                    'fecha_fin_prueba': rows[i]['fecha_fin_prueba'], 'kilometros': float(x[i, 0]),
                    'observado_sintetico_mxn': observed, 'estimado_sintetico_mxn': estimate,
                    'residuo_observado_menos_estimado_mxn': residual,
                    'error_absoluto_mxn': abs(residual), 'error_cuadrado_mxn2': residual ** 2,
                    'procedencia': PROVENANCE, 'uso_operativo': False})
    metrics = []
    for scheme in SCHEME_LABELS:
        reference = None
        for name in MODEL_LABELS:
            values = [r for r in predictions if r['esquema'] == scheme and r['modelo'] == name]
            if not values:
                metrics.append({'esquema': scheme, 'modelo': name, 'estado': 'NO_APLICABLE',
                    'mae_mxn': None, 'rmse_mxn': None, 'r2': None, 'n': 0,
                    'nota': 'No hay covariables técnicas para identificar el efecto de un vehículo nuevo.'})
                continue
            score = checked_metrics([v['observado_sintetico_mxn'] for v in values],
                                    [v['estimado_sintetico_mxn'] for v in values])
            if name == 'referencia_media': reference = score['mae_mxn']
            metrics.append({'esquema': scheme, 'modelo': name, 'estado': 'EVALUADO', **score,
                'reduccion_mae_vs_media_mxn': reference - score['mae_mxn'],
                'nota': 'Vehículo excluido: métricas sobre predicciones fuera de grupo agregadas, no promedio de R² de folds.'
                    if scheme == 'vehiculo_excluido' else 'Sin ajuste de hiperparámetros con datos de prueba.'})
    return {'metricas': metrics, 'metricas_por_fold': folds, 'predicciones': predictions,
            'ajustes': fits, 'particiones': partitions, 'semilla_diagnostico': seed}
