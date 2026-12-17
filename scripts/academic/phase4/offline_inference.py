"""Contract prototype only: no HTTP routes, subprocesses or application integration."""
import hashlib
import json
import math
from pathlib import Path
import joblib
import numpy as np
from validate_dataset import PROVENANCE


def predict_academic(directory, kilometers, vehicle, provenance, academic_only=True):
    if academic_only is not True or provenance != PROVENANCE:
        raise ValueError('Only synthetic academic use is permitted')
    if isinstance(kilometers, bool) or not isinstance(kilometers, (int, float)) or not math.isfinite(kilometers):
        raise ValueError('Finite numeric kilometers required')
    directory = Path(directory)
    meta = json.loads((directory / 'metadata.json').read_text(encoding='utf-8'))
    if meta['procedencia'] != PROVENANCE or meta['uso_operativo'] is not False:
        raise ValueError('Invalid academic artifact')
    # The vehicle must belong to the trained catalog. Distances outside its
    # observed range are allowed: the linear model is extrapolated and the
    # caller is responsible for flagging that the value is an extrapolation.
    if meta['rangos_km_por_vehiculo'].get(str(vehicle)) is None:
        raise ValueError('Unknown vehicle')
    name = 'lineal_km_vehiculo.joblib'
    if hashlib.sha256((directory / name).read_bytes()).hexdigest() != meta['sha256_artefactos'][name]:
        raise ValueError('Artifact integrity mismatch')
    # Only load locally generated, trusted files. A hash is not authentication.
    model = joblib.load(directory / name)
    estimate = float(model.predict(np.array([[kilometers, str(vehicle)]], dtype=object))[0])
    if estimate < 0:
        raise ValueError('Negative cost is not admissible')
    return {'estimado_sintetico_mxn': estimate, 'procedencia': PROVENANCE,
            'uso_operativo': False, 'version': meta['version'], 'probabilidad': None}
