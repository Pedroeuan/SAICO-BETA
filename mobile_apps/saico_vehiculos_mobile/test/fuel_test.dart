import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';
import 'package:saico_vehiculos_mobile/features/fuel/application/fuel_history_controller.dart';
import 'package:saico_vehiculos_mobile/features/fuel/data/fuel_models.dart';
import 'package:saico_vehiculos_mobile/features/fuel/data/fuel_repository.dart';
import 'package:saico_vehiculos_mobile/features/fuel/data/fuel_validation.dart';
import 'package:saico_vehiculos_mobile/features/fuel/presentation/fuel_form_screen.dart';
import 'package:saico_vehiculos_mobile/features/fuel/presentation/fuel_screen.dart';

FuelEntry entry(int id) => FuelEntry({
      'id': id,
      'fecha_carga': '2026-11-08',
      'kilometraje': 100,
      'litros': '20.000',
      'costo_total': '500.00',
      'precio_por_litro': '25.0000',
      'tipo_combustible': 'magna',
      'tanque_lleno': true
    });

class _Session extends SessionNotifier {
  @override
  SessionState build() => const SessionState();
}

class FakeFuel extends FuelRepository {
  FakeFuel() : super(Dio());
  final keys = <String>[];
  final pages = <int>[];
  Object? error;
  Completer<void>? pending;
  @override
  Future<List<FuelVehicle>> vehicles() async =>
      const [FuelVehicle(1, 'Unidad', 100)];
  @override
  Future<FuelPage> history(int vehicleId, {int page = 1}) async {
    pages.add(page);
    if (error != null) throw error!;
    return FuelPage(
        page == 1
            ? List.generate(15, (i) => entry(i + 1))
            : [entry(15), entry(16)],
        page,
        2,
        16);
  }

  @override
  Future<FuelEntry> create(int vehicleId, FuelDraft draft, String key) async {
    keys.add(key);
    if (error != null) throw error!;
    if (pending != null) await pending!.future;
    return entry(1);
  }
}

void main() {
  test(
      'Validation follows web rules including retrospective mileage and zero cost',
      () {
    const valid = FuelDraft(
        date: '2026-11-08',
        mileage: '0',
        liters: '20,5',
        cost: '0',
        type: 'magna');
    expect(validateFuel(valid), isEmpty);
    expect(valid.price, 0);
    expect(valid.toMap()['litros'], '20.5');
    expect(valid.toMap().containsKey('precio_por_litro'), isFalse);
    const invalid = FuelDraft(
        date: '2026-02-30',
        mileage: '-1',
        liters: '0',
        cost: '-1',
        type: 'wrong');
    expect(
        validateFuel(invalid).keys,
        containsAll([
          'fecha_carga',
          'kilometraje',
          'litros',
          'costo_total',
          'tipo_combustible'
        ]));
    expect(fuelMoney(500), contains('500.00'));
    expect(fuelMoney(null), 'Sin dato');
    expect(
        newFuelSubmissionKey(),
        matches(RegExp(
            r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$')));
  });

  test(
      'Repository uses existing prefix paths, multipart and stable idempotency key',
      () async {
    final dio = Dio();
    var calls = 0;
    dio.interceptors.add(InterceptorsWrapper(onRequest: (o, h) {
      calls++;
      if (o.method == 'GET') {
        expect(o.path, '/vehiculos/1/combustible');
        expect(o.queryParameters['page'], 2);
        h.resolve(Response(requestOptions: o, data: {
          'data': [],
          'meta': {'current_page': 2, 'last_page': 2, 'total': 15}
        }));
      } else {
        expect(o.headers['Idempotency-Key'], 'same-key');
        expect(Map.fromEntries((o.data as FormData).fields)['litros'], '20');
        h.resolve(Response(
            requestOptions: o, data: {'success': true, 'data': entry(1).data}));
      }
    }));
    final repo = FuelRepository(dio);
    expect((await repo.history(1, page: 2)).page, 2);
    const draft = FuelDraft(
        date: '2026-11-08',
        mileage: '100',
        liters: '20',
        cost: '500',
        type: 'magna');
    await repo.create(1, draft, 'same-key');
    await repo.create(1, draft, 'same-key');
    expect(calls, 3);
  });

  test('History retains records on error and deduplicates later pages',
      () async {
    final repo = FakeFuel();
    final container = ProviderContainer(overrides: [
      fuelRepositoryProvider.overrideWithValue(repo),
      sessionProvider.overrideWith(_Session.new)
    ]);
    addTearDown(container.dispose);
    container.listen(fuelHistoryProvider(1), (_, __) {});
    final controller = container.read(fuelHistoryProvider(1).notifier);
    FuelHistoryState current() => container.read(fuelHistoryProvider(1));
    await Future<void>.delayed(Duration.zero);
    expect(current().items.length, 15);
    repo.error = Exception('offline');
    await controller.load();
    expect(current().items.length, 15);
    expect(current().page, 1);
    repo.error = null;
    await controller.retry();
    expect(current().items.length, 16);
    expect(current().hasMore, isFalse);
    repo.error = Exception('offline');
    await controller.refresh();
    expect(current().items.length, 16);
    repo.error = null;
    await controller.retry();
    expect(current().items.length, 15);
    expect(current().page, 1);
  });

  Future<void> mount(WidgetTester tester, FakeFuel repo) async {
    await tester.binding.setSurfaceSize(const Size(393, 850));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final router = GoRouter(routes: [
      GoRoute(
          path: '/',
          builder: (_, __) =>
              const Scaffold(body: Text('Historial de prueba'))),
      GoRoute(
          path: '/new',
          builder: (_, __) =>
              const FuelFormScreen(vehicle: FuelVehicle(1, 'Unidad', 100))),
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ProviderScope(overrides: [
      fuelRepositoryProvider.overrideWithValue(repo),
      sessionProvider.overrideWith(_Session.new)
    ], child: MaterialApp.router(routerConfig: router)));
    router.push('/new');
    await tester.pumpAndSettle();
  }

  Future<void> save(WidgetTester tester) async {
    await tester.scrollUntilVisible(find.text('Guardar carga'), 300,
        scrollable: find.byType(Scrollable).first, maxScrolls: 25);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Guardar carga'));
  }

  testWidgets('Invalid form groups errors without sending data',
      (tester) async {
    final repo = FakeFuel();
    await mount(tester, repo);
    await save(tester);
    await tester.pumpAndSettle();
    expect(find.text('No se puede registrar la carga'), findsOneWidget);
    expect(repo.keys, isEmpty);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Fuel history loads another page and retains unique records',
      (tester) async {
    final repo = FakeFuel();
    final container = ProviderContainer(overrides: [
      fuelRepositoryProvider.overrideWithValue(repo),
      sessionProvider.overrideWith(_Session.new)
    ]);
    addTearDown(container.dispose);
    await tester.pumpWidget(UncontrolledProviderScope(
        container: container, child: const MaterialApp(home: FuelScreen())));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Cargar más'), 350,
        scrollable: find
            .descendant(
                of: find.byType(ListView), matching: find.byType(Scrollable))
            .first,
        maxScrolls: 30);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cargar más'));
    await tester.pumpAndSettle();
    final data = container.read(fuelHistoryProvider(1));
    expect(data.items.length, 16);
    expect(data.items.map((e) => e.id).toSet().length, 16);
    expect(find.text('Cargar más'), findsNothing);
  });

  testWidgets('Laravel validation errors highlight fuel fields and keep inputs',
      (tester) async {
    final options = RequestOptions(path: '/vehiculos/1/combustible');
    final repo = FakeFuel()
      ..error = DioException(
          requestOptions: options,
          response: Response(requestOptions: options, statusCode: 422, data: {
            'errors': {
              'litros': ['Revisa los litros capturados.']
            }
          }));
    await mount(tester, repo);
    await tester.ensureVisible(find.byKey(const ValueKey('litros')));
    await tester.enterText(find.byKey(const ValueKey('litros')), '20');
    await tester.enterText(find.byKey(const ValueKey('costo_total')), '500');
    await save(tester);
    await tester.pumpAndSettle();
    expect(find.text('• Revisa los litros capturados.'), findsOneWidget);
    await tester.tap(find.text('Entendido'));
    await tester.pumpAndSettle();
    final liters =
        tester.widget<TextFormField>(find.byKey(const ValueKey('litros')));
    expect(liters.controller!.text, '20');
    final input = tester.widget<TextField>(find.descendant(
        of: find.byKey(const ValueKey('litros')),
        matching: find.byType(TextField)));
    expect(input.decoration!.errorText, 'Revisa los litros capturados.');
    expect(repo.keys.length, 1);
  });

  testWidgets('Recoverable error retains values and submission identity',
      (tester) async {
    final options = RequestOptions(path: '/vehiculos/1/combustible');
    final repo = FakeFuel()
      ..error = DioException(
          requestOptions: options, type: DioExceptionType.receiveTimeout);
    await mount(tester, repo);
    await tester.ensureVisible(find.byKey(const ValueKey('litros')));
    await tester.enterText(find.byKey(const ValueKey('litros')), '20');
    await tester.enterText(find.byKey(const ValueKey('costo_total')), '500');
    await save(tester);
    await tester.pumpAndSettle();
    expect(find.text('No se puede registrar la carga'), findsOneWidget);
    await tester.tap(find.text('Entendido'));
    await tester.pumpAndSettle();
    expect(
        tester
            .widget<TextFormField>(find.byKey(const ValueKey('litros')))
            .controller!
            .text,
        '20');
    repo.error = null;
    await save(tester);
    await tester.pumpAndSettle();
    expect(repo.keys.length, 2);
    expect(repo.keys[0], repo.keys[1]);
    expect(find.text('Historial de prueba'), findsOneWidget);
  });

  testWidgets('Repeated save waits for confirmation and sends only once',
      (tester) async {
    final repo = FakeFuel()..pending = Completer<void>();
    await mount(tester, repo);
    await tester.ensureVisible(find.byKey(const ValueKey('litros')));
    await tester.enterText(find.byKey(const ValueKey('litros')), '20');
    await tester.enterText(find.byKey(const ValueKey('costo_total')), '500');
    await save(tester);
    await tester.pump();
    expect(repo.keys.length, 1);
    expect(find.text('Historial de prueba'), findsNothing);
    await tester.tap(find.text('Registrando carga...'));
    await tester.pump();
    expect(repo.keys.length, 1);
    repo.pending!.complete();
    await tester.pumpAndSettle();
    expect(find.text('Historial de prueba'), findsOneWidget);
  });
}
