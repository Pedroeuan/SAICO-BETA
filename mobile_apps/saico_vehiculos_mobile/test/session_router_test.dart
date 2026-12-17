import 'package:dio/dio.dart';
import 'dart:typed_data';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/app/app.dart';
import 'package:saico_vehiculos_mobile/app/router/app_router.dart';
import 'package:saico_vehiculos_mobile/core/network/api_client.dart';
import 'package:saico_vehiculos_mobile/features/auth/data/auth_repository.dart';
import 'package:saico_vehiculos_mobile/features/auth/domain/current_user.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/application/vehicle_operations_controller.dart';

class _Auth extends AuthRepository {
  _Auth() : super(Dio());
  @override
  Future<CurrentUser?> fetchProfile() async => const CurrentUser(
      id: 1, name: 'Operador', email: 'test@example.test', role: 'operador');
}

class _Operations extends VehicleOperationsController {
  @override
  Future<VehicleOperationsState> build() async =>
      const VehicleOperationsState();
}

class _UnauthorizedAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions options,
          Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async =>
      ResponseBody.fromString('{"message":"Unauthenticated."}', 401, headers: {
        Headers.contentTypeHeader: ['application/json']
      });
  @override
  void close({bool force = false}) {}
}

void main() {
  testWidgets(
      'Restored session navigates home, expiry redirects from protected route',
      (tester) async {
    FlutterSecureStorage.setMockInitialValues({'saico_mobile_token': 'valid'});
    final c = ProviderContainer(overrides: [
      authRepositoryProvider.overrideWithValue(_Auth()),
      vehicleOperationsControllerProvider.overrideWith(_Operations.new),
    ]);
    addTearDown(c.dispose);
    await tester.pumpWidget(UncontrolledProviderScope(
        container: c, child: const SaicoVehiculosApp()));
    await tester.pumpAndSettle();
    final router = c.read(appRouterProvider);
    expect(router.routeInformationProvider.value.uri.path, '/home');
    final dio = c.read(dioProvider);
    dio.httpClientAdapter = _UnauthorizedAdapter();
    await tester.runAsync(() async {
      await expectLater(
          dio.get<void>('/auth/me'), throwsA(isA<DioException>()));
    });
    await tester.pumpAndSettle();
    expect(router.routeInformationProvider.value.uri.path, '/login');
    expect(find.text('Tu sesión ha finalizado. Inicia sesión nuevamente.'),
        findsOneWidget);
    router.go('/request');
    await tester.pumpAndSettle();
    expect(router.routeInformationProvider.value.uri.path, '/login');
    expect(tester.takeException(), isNull);
  });
}
