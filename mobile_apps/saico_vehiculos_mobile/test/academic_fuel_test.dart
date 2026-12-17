import 'dart:convert';
import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:saico_vehiculos_mobile/core/widgets/app_select.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/data/academic_fuel_repository.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/presentation/academic_fuel_screen.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';

final root = Directory.current.parent.parent.path;
final artifacts =
    '$root/storage/app/academic_synthetic/fuel/experiments/fase4_v1';
Map<String, dynamic> readJson(String path) =>
    jsonDecode(File(path).readAsStringSync()) as Map<String, dynamic>;

// The HTTP transport is intercepted. Predictions are derived from the same
// per-vehicle load records used by the backend, not from synthetic defaults.
class AcademicTransport {
  int predictions = 0;
  int? failureStatus;
  bool offline = false;
  late final repository = AcademicFuelRepository(dio);
  final dio = Dio();
  AcademicTransport() {
    dio.interceptors
        .add(InterceptorsWrapper(onRequest: (options, handler) async {
      if (options.method == 'GET') {
        final meta = readJson('$artifacts/metadata.json');
        final evaluation = readJson('$artifacts/evaluacion.json');
        handler.resolve(Response(requestOptions: options, data: {
          'success': true,
          'data': {
            'modelo': 'lineal_km_vehiculo',
            'version': meta['version'],
            'tecnica': 'Regresión lineal',
            'observaciones': meta['n_ajuste_final'],
            'procedencia': meta['procedencia'],
            'uso_operativo': false,
            'vehiculos': [
              for (final entry
                  in (meta['rangos_km_por_vehiculo'] as Map).entries)
                {
                  'id': int.parse('${entry.key}'),
                  'nombre': 'Escenario ${entry.key}',
                  'rango_km': entry.value,
                  'linea': _line(int.parse('${entry.key}'))
                }
            ],
            'metricas_temporales': (evaluation['metricas'] as List)
                .where((m) => m['esquema'] == 'temporal')
                .toList(),
            'limitaciones': 'Distancias dentro del rango disponible.'
          }
        }));
        return;
      }
      predictions++;
      expect(
          options.path,
          isIn([
            '/academico/combustible/predecir',
            '/academico/combustible/estimar'
          ]));
      if (offline || failureStatus != null) {
        handler.reject(DioException(
            requestOptions: options,
            type: offline
                ? DioExceptionType.connectionError
                : DioExceptionType.badResponse,
            response: failureStatus == null
                ? null
                : Response(
                    requestOptions: options, statusCode: failureStatus)));
        return;
      }
      final data = options.data as Map;
      final meta = readJson('$artifacts/metadata.json');
      final km = (data['kilometros'] as num).toDouble();
      final bounds = (meta['rangos_km_por_vehiculo']
          as Map)['${data['vehiculo_id']}'] as List;
      final outOfRange = km < (bounds[0] as num) || km > (bounds[1] as num);
      final breakdown = _breakdown(data['vehiculo_id'] as int, km);
      handler.resolve(Response(requestOptions: options, data: {
        'success': true,
        'data': {
          'estimado_sintetico_mxn': breakdown['resultado_calculado_mxn'],
          'procedencia': 'REGISTROS_VEHICULO',
          'uso_operativo': false,
          'unidad': 'MXN',
          'modelo': 'lineal_km_vehiculo',
          'version': meta['version'],
          'probabilidad': null,
          'vehiculo_id': data['vehiculo_id'],
          'kilometros': km,
          'fuera_de_rango': outOfRange,
          'rango_entrenamiento': bounds,
          'advertencia': outOfRange
              ? 'La distancia está fuera del rango observado del vehículo. El resultado es una extrapolación de la recta y debe tratarse solo como una aproximación.'
              : academicWarning,
          if (options.path.endsWith('/estimar')) ...{
            'historico': {
              'registros': 0,
              'sin_odometro': 0,
              'sin_tanque': 0,
              'precio': null,
              'motivo_precio': 'Sin precio registrado',
              'rendimiento': {
                'km_l': null,
                'intervalos': 0,
                'tendencia': [],
                'motivo': 'Sin intervalos válidos'
              }
            },
            'calculo': {'litros': null, 'presupuesto_mxn': null},
            'modelo_calculo': {
              ..._breakdown(data['vehiculo_id'] as int, km),
              'extrapolacion': outOfRange,
              'puntos_reales': [],
            },
          },
          'nombre_modelo': 'Regresión lineal: kilómetros + vehículo'
        }
      }));
    }));
  }

  Map<String, dynamic> _line(int vehicle) {
    final breakdown = _breakdown(vehicle, 0);
    return breakdown
      ..remove('kilometros')
      ..remove('resultado_calculado_mxn');
  }

  Map<String, dynamic> _breakdown(int vehicle, double kilometers) {
    final raw = jsonDecode(File(
            '$root/storage/app/academic_historical/fase5_4/odometros_por_carga.json')
        .readAsStringSync()) as List;
    final points = <Map<String, dynamic>>[
      for (final item in raw)
        if ((item as Map)['vehiculo_id'] == vehicle &&
            item['km_recorridos'] is num &&
            item['costo_total'] is num)
          {
            'fecha': item['fecha'],
            'kilometros': (item['km_recorridos'] as num).toDouble(),
            'costo_mxn': (item['costo_total'] as num).toDouble(),
            'litros': item['litros'],
            'precio_por_litro': item['precio_por_litro'],
            'odometro_km': item['odometro_km'],
            'odometro_origen': item['odometro_origen'],
          }
    ]..sort((a, b) =>
        (a['fecha'] as String? ?? '').compareTo(b['fecha'] as String? ?? ''));
    late final double slope;
    late final double intercept;
    late final List<double> range;
    if (points.isEmpty) {
      slope = 0;
      intercept = 0;
      range = [0, 0];
    } else if (points.length == 1) {
      final x = points.first['kilometros'] as double;
      slope = (points.first['costo_mxn'] as double) / x;
      intercept = 0;
      range = [x, x];
    } else {
      var sumX = 0.0;
      var sumY = 0.0;
      var sumXY = 0.0;
      var sumXX = 0.0;
      var minX = double.infinity;
      var maxX = -double.infinity;
      for (final point in points) {
        final x = point['kilometros'] as double;
        final y = point['costo_mxn'] as double;
        sumX += x;
        sumY += y;
        sumXY += x * y;
        sumXX += x * x;
        if (x < minX) minX = x;
        if (x > maxX) maxX = x;
      }
      final denominator = points.length * sumXX - sumX * sumX;
      slope = denominator.abs() < 1e-12
          ? 0
          : (points.length * sumXY - sumX * sumY) / denominator;
      intercept = (sumY - slope * sumX) / points.length;
      range = [minX, maxX];
    }
    return {
      'vehiculo_id': vehicle,
      'nombre': 'Escenario $vehicle',
      'pendiente_mxn_km': slope,
      'intercepto_mxn': intercept,
      'kilometros': kilometers,
      'resultado_calculado_mxn': slope * kilometers + intercept,
      'coincide_con_modelo': true,
      'puntos': points,
      'rango_km': range,
      'procedencia': 'REGISTROS_VEHICULO',
      'es_sintetico': false,
      'sin_registros': points.isEmpty,
      'nota': 'Línea calculada con los registros de carga del vehículo.',
    };
  }
}

class TestSession extends SessionNotifier {
  @override
  SessionState build() => const SessionState();
}

void main() {
  test('Validation accepts any positive distance and rejects invalid values',
      () {
    final ranges =
        readJson('$artifacts/metadata.json')['rangos_km_por_vehiculo'] as Map;
    final vehicle = AcademicVehicle(
        {'id': 1, 'nombre': 'Escenario', 'rango_km': ranges['1']});
    for (final invalid in ['0', '-1', 'NaN', 'Infinity', 'abc']) {
      expect(validateAcademicKm(invalid, vehicle), isNotNull);
    }
    expect(validateAcademicKm('300,5', vehicle), isNull);
    expect(validateAcademicKm('252.99', vehicle), isNull);
    expect(validateAcademicKm('390.01', vehicle), isNull);
    expect(validateAcademicKm('600', vehicle), isNull);
  });

  test('Repository uses per-vehicle records from the JSON route', () async {
    final transport = AcademicTransport();
    final model = await transport.repository.info();
    expect(model.vehicles.length, 8);
    final result = await transport.repository.predict(3, 300);
    final expected = transport._breakdown(3, 300)['resultado_calculado_mxn'];
    expect(result['estimado_sintetico_mxn'], closeTo(expected as num, 1e-8));
    expect(result['procedencia'], 'REGISTROS_VEHICULO');
    expect(result['uso_operativo'], false);
  });

  Future<void> mount(WidgetTester tester, AcademicTransport transport) async {
    await tester.binding.setSurfaceSize(const Size(500, 1300));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(ProviderScope(overrides: [
      academicFuelRepositoryProvider.overrideWithValue(transport.repository),
      sessionProvider.overrideWith(TestSession.new),
    ], child: const MaterialApp(home: AcademicFuelScreen())));
    await tester.pumpAndSettle();
  }

  Future<void> select(WidgetTester tester) async {
    await tester.tap(find.byType(AppSelect<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Escenario 3').last);
    await tester.pumpAndSettle();
  }

  Future<void> calculate(WidgetTester tester) async {
    await tester.ensureVisible(find.text('Calcular estimación'));
    await tester.tap(find.text('Calcular estimación'));
    await tester.pump();
  }

  testWidgets('Warning and validation reject invalid distances',
      (tester) async {
    final transport = AcademicTransport();
    await mount(tester, transport);
    expect(find.text('Elige un vehículo y escribe los kilómetros para calcular.'),
        findsOneWidget);
    expect(find.text(academicWarning), findsOneWidget);
    await calculate(tester);
    expect(find.text('Selecciona un vehículo.'), findsOneWidget);
    await select(tester);
    // La gráfica no debe mostrarse por defecto; solo después de calcular.
    expect(find.byKey(const Key('regression-chart')), findsNothing);
    expect(find.text('Escribe los kilómetros y presiona "Calcular estimación" para ver la gráfica y los litros.'),
        findsOneWidget);
    await tester.enterText(find.byType(TextField), '0');
    await calculate(tester);
    expect(
        find.text('Introduce kilómetros positivos válidos.'), findsOneWidget);
    expect(transport.predictions, 0);
  });

  testWidgets('Real prediction renders MXN and permits another query',
      (tester) async {
    final transport = AcademicTransport();
    await mount(tester, transport);
    await select(tester);
    for (final km in ['300', '600']) {
      await tester.enterText(find.byType(TextField), km);
      await tester.runAsync(() async {
        await calculate(tester);
        // Wait for the real process through the pending Dio operation.
        for (var i = 0;
            i < 200 && find.text('Calculando…').evaluate().isNotEmpty;
            i++) {
          await Future<void>.delayed(const Duration(milliseconds: 100));
          await tester.pump();
        }
      });
      await tester.pumpAndSettle();
      expect(find.text('Costo estimado'), findsOneWidget);
    }
    expect(find.byKey(const Key('result-extrapolation')), findsOneWidget);
    expect(find.byKey(const Key('regression-extrapolation')), findsOneWidget);
    expect(find.byKey(const Key('regression-chart')), findsWidgets);
    await tester.ensureVisible(find.text('Ver detalle del cálculo'));
    await tester.tap(find.text('Ver detalle del cálculo'));
    await tester.pumpAndSettle();
    // Detalle muestra registros (fecha, km, precio), no pendiente/intercepto/ecuación.
    expect(find.byKey(const Key('regression-equation')), findsNothing);
    expect(find.textContaining('Pendiente:'), findsNothing);
    expect(find.textContaining('MXN'), findsWidgets);
    await tester.ensureVisible(find.byKey(const Key('regression-chart')));
    expect(find.byKey(const Key('regression-chart')), findsOneWidget);
    expect(transport.predictions, 2);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Unavailable model and connection errors preserve form for retry',
      (tester) async {
    final transport = AcademicTransport()..failureStatus = 503;
    await mount(tester, transport);
    await select(tester);
    await tester.enterText(find.byType(TextField), '300');
    await calculate(tester);
    await tester.pumpAndSettle();
    expect(find.textContaining('El modelo académico no está disponible.'),
        findsOneWidget);
    transport.failureStatus = null;
    transport.offline = true;
    await calculate(tester);
    await tester.pumpAndSettle();
    expect(find.textContaining('No se pudo conectar con el servidor.'),
        findsOneWidget);
    expect(find.text('300'), findsOneWidget);
    expect(transport.predictions, 2);
  });
}
