import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/network/api_client.dart';
import '../../auth/application/session_provider.dart';

const academicWarning =
    'Estimación calculada a partir de los datos registrados del vehículo. El resultado es un apoyo para planeación, no un valor exacto garantizado.';

final academicFuelRepositoryProvider =
    Provider((ref) => AcademicFuelRepository(ref.watch(dioProvider)));
final academicModelProvider = FutureProvider.autoDispose<AcademicModel>((ref) {
  ref.watch(sessionProvider.select((s) => s.accessToken));
  return ref.watch(academicFuelRepositoryProvider).info();
});

class AcademicVehicle {
  AcademicVehicle(Map<String, dynamic> data)
      : id = (data['id'] as num).toInt(),
        name = data['nombre'] as String,
        minKm = (data['rango_km'][0] as num).toDouble(),
        maxKm = (data['rango_km'][1] as num).toDouble(),
        line = data['linea'] is Map
            ? Map<String, dynamic>.from(data['linea'] as Map)
            : null;
  final int id;
  final String name;
  final double minKm;
  final double maxKm;
  final Map<String, dynamic>? line;
}

class AcademicModel {
  AcademicModel(this.data)
      : vehicles = (data['vehiculos'] as List)
            .map((v) => AcademicVehicle(Map<String, dynamic>.from(v as Map)))
            .toList();
  final Map<String, dynamic> data;
  final List<AcademicVehicle> vehicles;
}

class AcademicFuelRepository {
  AcademicFuelRepository(this.dio);
  final Dio dio;

  Future<Map<String, dynamic>> weekly() async {
    final response = await dio
        .get<Map<String, dynamic>>('/academico/combustible/predicciones');
    final body = response.data;
    if (body?['success'] != true || body?['data'] is! Map) {
      throw const FormatException('Respuesta académica inválida');
    }
    final data = Map<String, dynamic>.from(body!['data'] as Map);
    if (data['ambito'] != 'ACADEMICO_EXPERIMENTAL' ||
        data['uso_operativo'] != false ||
        data['entrenamiento_habilitado'] != false ||
        data['vehiculos'] is! List) {
      throw const FormatException('Pronóstico no validado');
    }
    for (final vehicle in data['vehiculos'] as List) {
      if (vehicle['disponible'] != false ||
          vehicle['kilometros_previstos'] != null ||
          vehicle['gasto_estimado_mxn'] != null ||
          vehicle['estado'] != 'DATOS_INSUFICIENTES') {
        throw const FormatException('Pronóstico no validado');
      }
    }
    return data;
  }

  Map<String, dynamic> _data(Response<Map<String, dynamic>> response) {
    final body = response.data;
    if (body?['success'] != true || body?['data'] is! Map) {
      throw const FormatException('Respuesta académica inválida');
    }
    final data = Map<String, dynamic>.from(body!['data'] as Map);
    if (data['uso_operativo'] != false || data['modelo'] != 'lineal_km_vehiculo') {
      throw const FormatException('Origen del modelo inválido');
    }
    return data;
  }

  Future<AcademicModel> info() async => AcademicModel(_data(
      await dio.get<Map<String, dynamic>>('/academico/combustible/modelo')));

  Future<Map<String, dynamic>> predict(int vehicle, double kilometers) async {
    final result = _data(await dio.post<Map<String, dynamic>>(
        '/academico/combustible/predecir',
        data: {'vehiculo_id': vehicle, 'kilometros': kilometers}));
    final estimate = result['estimado_sintetico_mxn'];
    if (estimate is! num ||
        !estimate.isFinite ||
        estimate < 0 ||
        result['unidad'] != 'MXN' ||
        result['vehiculo_id'] != vehicle ||
        result['kilometros'] != kilometers) {
      throw const FormatException('Predicción académica inválida');
    }
    return result;
  }

  Future<Map<String, dynamic>> _read(String path,
      {Map<String, dynamic>? query}) async {
    final response = await dio.get<Map<String, dynamic>>(
        '/academico/combustible/$path',
        queryParameters: query);
    return _body(response);
  }

  Map<String, dynamic> _body(Response<Map<String, dynamic>> response) {
    if (response.data?['success'] != true || response.data?['data'] is! Map) {
      throw const FormatException('Respuesta de combustible inválida');
    }
    return Map<String, dynamic>.from(response.data!['data'] as Map);
  }

  Future<Map<String, dynamic>> history(int vehicle) =>
      _read('rendimiento', query: {'vehiculo_id': vehicle});
  Future<Map<String, dynamic>> evaluation() => _read('evaluacion');
  Future<Map<String, dynamic>> estimate(int vehicle, double km) async {
    final response = await dio.post<Map<String, dynamic>>(
        '/academico/combustible/estimar',
        data: {'vehiculo_id': vehicle, 'kilometros': km});
    final result = _data(response);
    final cost = result['estimado_sintetico_mxn'];
    if (cost is! num ||
        !cost.isFinite ||
        cost < 0 ||
        result['unidad'] != 'MXN' ||
        result['vehiculo_id'] != vehicle ||
        result['kilometros'] != km) {
      throw const FormatException('Estimación inválida');
    }
    return result;
  }

  Future<Map<String, dynamic>> compare(
          int first, int second, double km) async =>
      _body(await dio
          .post<Map<String, dynamic>>('/academico/combustible/comparar', data: {
        'vehiculos': [first, second],
        'kilometros': km
      }));
}

String? validateAcademicKm(String text, AcademicVehicle vehicle) {
  final value = double.tryParse(text.trim().replaceAll(',', '.'));
  if (value == null || !value.isFinite || value <= 0) {
    return 'Introduce kilómetros positivos válidos.';
  }
  final slope = vehicle.line?['pendiente_mxn_km'];
  final intercept = vehicle.line?['intercepto_mxn'];
  if (slope is num && intercept is num && slope * value + intercept < 0) {
    return 'La distancia es demasiado corta para este modelo: el costo sería negativo.';
  }
  return null;
}
