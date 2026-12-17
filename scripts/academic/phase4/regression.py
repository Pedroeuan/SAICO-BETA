"""Small, auditable academic linear models. No database, web or APK imports."""
import math
import numpy as np
from sklearn.linear_model import LinearRegression
from sklearn.compose import ColumnTransformer
from sklearn.dummy import DummyRegressor
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder

X_FIELD = 'distancia_sintetica_km'
Y_FIELD = 'costo_consumo_estimado_sintetico_mxn'
VEHICLE_FIELD = 'vehiculo_referencia_id'
MODEL_LABELS = {
    'referencia_media': 'Referencia: media de entrenamiento',
    'lineal_km': 'Regresión simple: kilómetros',
    'lineal_km_vehiculo': 'Regresión: kilómetros + vehículo',
}


def inputs(rows):
    # Deliberate allowlist: never consume cost/liters/efficiency as predictors.
    raw = np.empty((len(rows), 2), dtype=object)
    raw[:, 0] = [float(r[X_FIELD]) for r in rows]
    raw[:, 1] = [str(r[VEHICLE_FIELD]) for r in rows]
    return raw


def targets(rows):
    return np.asarray([float(r[Y_FIELD]) for r in rows], dtype=float)


def ordinary_least_squares(x, y):
    """Independent closed-form OLS, using Python math rather than sklearn/NumPy."""
    x, y = [float(v) for v in x], [float(v) for v in y]
    if len(x) != len(y) or len(x) < 2 or not all(math.isfinite(v) for v in x + y):
        raise ValueError('Finite matching samples required')
    mean_x, mean_y = math.fsum(x) / len(x), math.fsum(y) / len(y)
    sxx = math.fsum((v - mean_x) ** 2 for v in x)
    if sxx == 0:
        raise ValueError('A slope cannot be identified with constant kilometers')
    slope = math.fsum((a - mean_x) * (b - mean_y) for a, b in zip(x, y)) / sxx
    return {'intercepto': mean_y - slope * mean_x, 'pendiente': slope,
            'n': len(x), 'media_x': mean_x, 'media_y': mean_y, 'sxx': sxx}


def fit_simple(x, y):
    x = np.asarray(x, dtype=float).reshape(-1, 1)
    y = np.asarray(y, dtype=float)
    independent = ordinary_least_squares(x[:, 0], y)
    model = LinearRegression().fit(x, y)
    if not (math.isclose(model.intercept_, independent['intercepto'], rel_tol=1e-10, abs_tol=1e-8)
            and math.isclose(model.coef_[0], independent['pendiente'], rel_tol=1e-10, abs_tol=1e-10)):
        raise AssertionError('Independent OLS and sklearn disagree')
    return model, independent


def independent_metrics(y, prediction):
    y, prediction = list(map(float, y)), list(map(float, prediction))
    if not y or len(y) != len(prediction):
        raise ValueError('Matching observations and predictions required')
    errors = [a - b for a, b in zip(y, prediction)]
    sse = math.fsum(e * e for e in errors)
    mean = math.fsum(y) / len(y)
    sst = math.fsum((v - mean) ** 2 for v in y)
    return {'mae_mxn': math.fsum(abs(e) for e in errors) / len(y),
            'rmse_mxn': math.sqrt(sse / len(y)),
            'r2': 1 - sse / sst if len(y) > 1 and sst > 0 else None,
            'n': len(y)}


def build_model(name):
    if name not in MODEL_LABELS:
        raise ValueError('Unknown academic model')
    transformers = [('km', 'passthrough', [0])]
    if name == 'lineal_km_vehiculo':
        # No arbitrary numeric vehicle ordering. An unseen vehicle is NOT
        # silently mapped to the reference group: that comparison is unavailable.
        transformers.append(('vehiculo', OneHotEncoder(drop='first',
            handle_unknown='error', sparse_output=False), [1]))
    return Pipeline([('entradas', ColumnTransformer(transformers, remainder='drop')),
                     ('regresion', DummyRegressor(strategy='mean') if name == 'referencia_media'
                      else LinearRegression())])


def coefficients(model, name):
    reg = model.named_steps['regresion']
    if name == 'referencia_media':
        return {'media_entrenamiento_mxn': float(reg.constant_[0, 0])}
    result = {'intercepto_mxn': float(reg.intercept_), 'pendiente_mxn_km': float(reg.coef_[0])}
    if name == 'lineal_km_vehiculo':
        encoder = model.named_steps['entradas'].named_transformers_['vehiculo']
        categories = [str(v) for v in encoder.categories_[0]]
        result['vehiculo_referencia_codificacion'] = categories[0]
        result['efectos_categoricos_mxn'] = {v: float(effect) for v, effect in zip(categories[1:], reg.coef_[1:])}
        result['interceptos_por_vehiculo_mxn'] = {categories[0]: float(reg.intercept_),
            **{v: float(reg.intercept_ + effect) for v, effect in result['efectos_categoricos_mxn'].items()}}
        result['nota'] = 'Pendiente común e interceptos distintos; no son ocho pendientes independientes.'
    return result
