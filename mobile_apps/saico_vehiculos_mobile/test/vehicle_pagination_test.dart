import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/application/vehicle_operations_controller.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/data/vehicle_request_repository.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/domain/vehicle_exit_models.dart';

VehicleExitSummary exit(int id) => VehicleExitSummary(
    id: id,
    driverId: 1,
    requestedById: 1,
    folio: 'TEST-$id',
    status: 'finalizado',
    vehicleLabel: 'Unidad',
    driverName: 'Conductor',
    requestedByName: 'Solicitante');

class NoSession extends SessionNotifier {
  @override
  SessionState build() => const SessionState();
}

class TestVehicleRepository extends VehicleRequestRepository {
  TestVehicleRepository() : super(Dio());
  bool failNext = false;
  VehicleExitSummary? active;
  final pages = <int>[];
  @override
  Future<List<CatalogVehicle>> fetchAvailableVehicles() async => [];
  @override
  Future<List<CatalogUser>> fetchOperationalUsers() async => [];
  @override
  Future<VehicleExitSummary?> fetchActiveExit() async => active;
  @override
  Future<VehicleExitPage> fetchExitPage({int page = 1}) async {
    pages.add(page);
    if (failNext) {
      failNext = false;
      throw Exception('offline');
    }
    return VehicleExitPage(
        items: page == 1
            ? List.generate(10, (i) => exit(i + 1))
            : [exit(10), exit(11), exit(12)],
        currentPage: page,
        lastPage: 2,
        total: 12);
  }
}

void main() {
  test('Active endpoint supports a value and null independently of history',
      () async {
    for (final present in [true, false]) {
      final dio = Dio();
      dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
        expect(options.path, '/salidas/activa');
        handler.resolve(Response(requestOptions: options, data: {
          'data': present ? {'id': 99, 'estatus': 'activo'} : null,
        }));
      }));
      final result = await VehicleRequestRepository(dio).fetchActiveExit();
      expect(result?.id, present ? 99 : null);
    }
  });

  test('Active exit outside page one survives loading more history', () async {
    final repo = TestVehicleRepository()..active = exit(99);
    final container = ProviderContainer(overrides: [
      sessionProvider.overrideWith(NoSession.new),
      vehicleRequestRepositoryProvider.overrideWithValue(repo),
    ]);
    addTearDown(container.dispose);
    final first =
        await container.read(vehicleOperationsControllerProvider.future);
    expect(first.exits.any((e) => e.id == 99), isFalse);
    expect(first.activeExit?.id, 99);
    await container
        .read(vehicleOperationsControllerProvider.notifier)
        .loadMore();
    expect(
        container
            .read(vehicleOperationsControllerProvider)
            .requireValue
            .activeExit
            ?.id,
        99);
  });
  test('Laravel meta and page query are parsed', () async {
    final dio = Dio();
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      expect(options.queryParameters['page'], 2);
      handler.resolve(Response(requestOptions: options, data: {
        'data': <dynamic>[],
        'meta': {'current_page': 2, 'last_page': 3, 'total': 24}
      }));
    }));
    final page = await VehicleRequestRepository(dio).fetchExitPage(page: 2);
    expect(page.currentPage, 2);
    expect(page.lastPage, 3);
    expect(page.total, 24);
  });

  test('More than ten, duplicate prevention and failure retains history',
      () async {
    final repo = TestVehicleRepository();
    final container = ProviderContainer(overrides: [
      sessionProvider.overrideWith(NoSession.new),
      vehicleRequestRepositoryProvider.overrideWithValue(repo),
    ]);
    addTearDown(container.dispose);
    var data = await container.read(vehicleOperationsControllerProvider.future);
    expect(data.exits.length, 10);
    repo.failNext = true;
    final controller =
        container.read(vehicleOperationsControllerProvider.notifier);
    await controller.loadMore();
    data = container.read(vehicleOperationsControllerProvider).requireValue;
    expect(data.exits.length, 10);
    expect(data.currentPage, 1);
    expect(data.loadMoreError, isNotNull);
    await Future.wait([controller.loadMore(), controller.loadMore()]);
    data = container.read(vehicleOperationsControllerProvider).requireValue;
    expect(data.exits.length, 12);
    expect(data.exits.map((e) => e.id).toSet().length, 12);
    expect(data.hasMore, isFalse);
    expect(data.loadMoreError, isNull);
    expect(repo.pages, [1, 2, 2]);
    await controller.loadMore();
    expect(repo.pages.length, 3);
  });
}
