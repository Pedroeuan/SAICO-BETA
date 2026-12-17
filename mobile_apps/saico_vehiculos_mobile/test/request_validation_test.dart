import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:saico_vehiculos_mobile/core/widgets/app_select.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/application/vehicle_operations_controller.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/domain/request_validation.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/domain/vehicle_exit_models.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/presentation/request_vehicle_screen.dart';

class _Session extends SessionNotifier {
  @override
  SessionState build() => const SessionState();
}

class _Operations extends VehicleOperationsController {
  int submissions = 0;
  Object? error;
  Completer<void>? pending;
  @override
  Future<VehicleOperationsState> build() async => const VehicleOperationsState(
        vehicles: [
          CatalogVehicle(id: 1, plate: 'LOCAL', brand: 'Unidad', model: 'Test')
        ],
        users: [CatalogUser(id: 1, name: 'Operador', role: 'operador')],
      );
  @override
  Future<void> createExit(
      {required int vehicleId,
      required int driverId,
      required int requestedById,
      required DateTime departureAt,
      required String reason}) async {
    submissions++;
    if (error != null) throw error!;
    if (pending != null) await pending!.future;
  }
}

void main() {
  test('All missing fields and past date are reported together', () {
    final now = DateTime(2026, 11, 8);
    final errors = validateVehicleRequest(
        vehicleId: null,
        driverId: null,
        requesterId: null,
        departureAt: now.subtract(const Duration(minutes: 1)),
        reason: '',
        now: now);
    expect(errors.length, 5);
    expect(
        validateVehicleRequest(
            vehicleId: 1,
            driverId: 1,
            requesterId: 1,
            departureAt: now.add(const Duration(minutes: 1)),
            reason: 'Operación',
            now: now),
        isEmpty);
  });

  Future<void> mount(WidgetTester tester, _Operations operations) async {
    await tester.binding.setSurfaceSize(const Size(1100, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final router = GoRouter(routes: [
      GoRoute(path: '/', builder: (_, __) => const RequestVehicleScreen()),
      GoRoute(
          path: '/home',
          builder: (_, __) => const Scaffold(body: Text('Inicio confirmado'))),
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ProviderScope(overrides: [
      sessionProvider.overrideWith(_Session.new),
      vehicleOperationsControllerProvider.overrideWith(() => operations),
    ], child: MaterialApp.router(routerConfig: router)));
    await tester.pumpAndSettle();
  }

  Future<void> complete(WidgetTester tester) async {
    final fields = find.byType(AppSelect<int>);
    await tester.tap(fields.at(0));
    await tester.pumpAndSettle();
    await tester.tap(find.text('LOCAL').last);
    await tester.pumpAndSettle();
    await tester.tap(fields.at(1));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Operador').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField), 'Motivo conservado');
  }

  testWidgets('Invalid request displays one dialog and sends nothing',
      (tester) async {
    final operations = _Operations();
    await mount(tester, operations);
    await tester.tap(find.text('Guardar salida'));
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsOneWidget);
    expect(find.text('No se puede enviar la solicitud'), findsOneWidget);
    expect(find.text('• Selecciona un vehículo.'), findsOneWidget);
    expect(find.text('• Selecciona un chofer.'), findsOneWidget);
    expect(find.text('• Escribe el motivo de la salida.'), findsOneWidget);
    expect(operations.submissions, 0);
  });

  testWidgets('Laravel errors are displayed and captured values survive',
      (tester) async {
    final options = RequestOptions(path: '/salidas');
    final operations = _Operations()
      ..error = DioException(
          requestOptions: options,
          response: Response(requestOptions: options, statusCode: 422, data: {
            'errors': {
              'vehiculo_id': ['El vehículo ya está ocupado.'],
              'chofer_id': ['La licencia está vencida.']
            }
          }));
    await mount(tester, operations);
    await complete(tester);
    await tester.tap(find.text('Guardar salida'));
    await tester.pumpAndSettle();
    expect(find.text('• El vehículo ya está ocupado.'), findsOneWidget);
    expect(find.text('• La licencia está vencida.'), findsOneWidget);
    await tester.tap(find.text('Entendido'));
    await tester.pumpAndSettle();
    expect(find.text('Motivo conservado'), findsOneWidget);
    expect(find.text('Salida registrada correctamente.'), findsNothing);
    expect(operations.submissions, 1);
  });

  testWidgets('Repeated taps do not repeat POST; success waits for backend',
      (tester) async {
    final operations = _Operations()..pending = Completer<void>();
    await mount(tester, operations);
    await complete(tester);
    await tester.tap(find.text('Guardar salida'));
    await tester.pump();
    expect(operations.submissions, 1);
    expect(find.text('Inicio confirmado'), findsNothing);
    await tester.tap(find.text('Guardando salida...'));
    await tester.pump();
    expect(operations.submissions, 1);
    operations.pending!.complete();
    await tester.pumpAndSettle();
    expect(find.text('Inicio confirmado'), findsOneWidget);
  });
}
