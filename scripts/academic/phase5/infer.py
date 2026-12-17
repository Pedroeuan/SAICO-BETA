"""JSON stdin/stdout bridge; loads the trusted phase 4 model, never trains."""
import hashlib
import importlib.metadata
import json
import math
from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'scripts/academic/phase4'))
DIRECTORY = ROOT / 'storage/app/academic_synthetic/fuel/experiments/fase4_v1'
META_HASH = '64e141935ddf9a081453b934b24239cab72581d344cdd00aed0dc3e947a5996f'


def infer(payload):
    metadata = (DIRECTORY / 'metadata.json').read_bytes()
    if hashlib.sha256(metadata).hexdigest() != META_HASH:
        raise ValueError('Untrusted metadata')
    meta = json.loads(metadata)
    if sys.version.split()[0] != meta['python']:
        raise ValueError('Incompatible Python')
    for name in ['numpy', 'scipy', 'scikit-learn', 'joblib']:
        if importlib.metadata.version(name) != meta['dependencias'][name]:
            raise ValueError('Incompatible dependency')
    vehicle, km = payload['vehiculo_id'], payload['kilometros']
    if isinstance(vehicle, bool) or not isinstance(vehicle, int):
        raise ValueError('Invalid vehicle')
    if isinstance(km, bool) or not isinstance(km, (int, float)) or not math.isfinite(km) or km <= 0:
        raise ValueError('Invalid kilometers')
    from offline_inference import predict_academic
    result = predict_academic(DIRECTORY, km, str(vehicle), 'SINTETICO_ACADEMICO')
    if not math.isfinite(result['estimado_sintetico_mxn']):
        raise ValueError('Non-finite prediction')
    return {**result, 'modelo': 'lineal_km_vehiculo', 'unidad': 'MXN',
            'vehiculo_id': vehicle, 'kilometros': km}


if __name__ == '__main__':
    try:
        request = json.loads(sys.stdin.read(4097))
        print(json.dumps({'success': True, 'data': infer(request)}, allow_nan=False))
    except Exception as error:
        print(type(error).__name__ + ': ' + str(error), file=sys.stderr)
        # No paths, stack traces or package details on the public interface.
        print(json.dumps({'success': False, 'message': 'El modelo académico no está disponible.'}))
        sys.exit(1)
