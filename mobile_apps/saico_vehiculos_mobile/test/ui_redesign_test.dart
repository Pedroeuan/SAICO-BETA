import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:saico_vehiculos_mobile/core/theme/app_theme.dart';
import 'package:saico_vehiculos_mobile/core/widgets/app_select.dart';
import 'package:saico_vehiculos_mobile/core/widgets/detail_widgets.dart';
import 'package:saico_vehiculos_mobile/core/widgets/evidence_gallery.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';
import 'package:saico_vehiculos_mobile/features/auth/domain/current_user.dart';
import 'package:saico_vehiculos_mobile/features/checklists/presentation/checklist_detail_screen.dart';
import 'package:saico_vehiculos_mobile/features/fuel/data/fuel_models.dart';
import 'package:saico_vehiculos_mobile/features/fuel/presentation/fuel_screen.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/application/vehicle_operations_controller.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/data/vehicle_request_repository.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/domain/vehicle_exit_models.dart';
import 'package:saico_vehiculos_mobile/features/vehicle_requests/presentation/vehicle_operations_home_screen.dart';

const notes =
    'Observación original extensa: revisar limpieza y documentación antes del siguiente recorrido.';
const condition = ChecklistConditionSnapshot(
    fuelLevel: '3/4',
    mileage: 123456,
    cleanedExterior: true,
    cleanedInterior: false,
    windshieldWasherFluid: 'suficiente',
    oilLevel: 'escaso',
    coolantLevel: 'suficiente',
    brakeFluidLevel: 'suficiente',
    tireCondition: 'regular',
    frontLeftTirePressure: 'normal',
    frontRightTirePressure: 'normal',
    rearLeftTirePressure: 'baja',
    rearRightTirePressure: 'alta',
    observations: notes);
const checklist = VehicleChecklistSnapshot(
    id: 5,
    type: 'salida',
    condition: condition,
    tools: [
      ChecklistToolSnapshot(
          tool: 'herramienta_con_nombre_extenso_para_probar_adaptabilidad',
          available: false)
    ],
    documents: [
      ChecklistDocumentSnapshot(document: 'poliza_seguro', status: 'ok')
    ],
    evidenceUrls: [
      'https://example.invalid/one.jpg',
      'https://example.invalid/two.jpg'
    ]);
const detail = VehicleExitDetail(
    exit: VehicleExitSummary(
        id: 1,
        driverId: 2,
        requestedById: 3,
        folio: 'SAL-001',
        status: 'finalizado',
        vehicleLabel: 'Unidad con nombre largo',
        vehicle: CatalogVehicle(
            id: 1,
            plate: 'LOCAL-001',
            brand: 'Marca con nombre extenso',
            model: 'Modelo largo para comprobar lectura'),
        driverName: 'Nombre completo del chofer con apellidos largos',
        requestedByName: 'Nombre completo del solicitante',
        departureAtLabel: '2026-11-08 10:00',
        reason: 'Motivo original de la solicitud',
        departureChecklist: checklist,
        arrivalChecklist: checklist));

class _Admin extends SessionNotifier {
  @override
  SessionState build() => const SessionState(
      currentUser:
          CurrentUser(id: 1, name: 'Admin', email: '', role: 'Administrador'));
}

class _Operations extends VehicleOperationsController {
  @override
  Future<VehicleOperationsState> build() async =>
      const VehicleOperationsState();
}

void main() {
  for (final type in ['salida', 'entrada']) {
    for (final size in [
      const Size(320, 640),
      const Size(800, 393),
      const Size(900, 1200)
    ]) {
      testWidgets(
          'Detail $type preserves fields, sections and evidence at $size',
          (tester) async {
        await tester.binding.setSurfaceSize(size);
        addTearDown(() => tester.binding.setSurfaceSize(null));
        await tester.pumpWidget(ProviderScope(
            overrides: [
              exitDetailProvider('1').overrideWith((ref) async => detail)
            ],
            child: MaterialApp(
                theme: AppTheme.light(),
                builder: (context, child) => MediaQuery(
                    data: MediaQuery.of(context)
                        .copyWith(textScaler: const TextScaler.linear(1.8)),
                    child: child!),
                home: ChecklistDetailScreen(exitId: '1', type: type))));
        await tester.pumpAndSettle();
        final scroll = find.byType(Scrollable).first;
        for (final text in [
          'Responsables',
          'Lecturas registradas',
          'Fluidos',
          'Llantas y limpieza',
          'Observaciones',
          'Evidencias · 2'
        ]) {
          await tester.scrollUntilVisible(find.text(text), 200,
              scrollable: scroll, maxScrolls: 60);
          expect(find.text(text), findsOneWidget);
          expect(tester.takeException(), isNull);
        }
        expect(find.byType(EvidenceGallery), findsOneWidget);
        expect(find.text('Foto 1'), findsOneWidget);
      });
    }
  }

  testWidgets(
      'Evidence viewer opens, navigates, zooms and closes even if files are missing',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 640));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(MaterialApp(
        theme: AppTheme.light(),
        home: const Scaffold(
            body: EvidenceGallery(urls: [
          'https://example.invalid/one.jpg',
          'https://example.invalid/two.jpg'
        ]))));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(InkWell).first);
    await tester.pumpAndSettle();
    expect(find.text('Evidencia 1 de 2'), findsOneWidget);
    expect(find.byType(InteractiveViewer), findsWidgets);
    await tester.tap(find.byTooltip('Siguiente'));
    await tester.pumpAndSettle();
    expect(find.text('Evidencia 2 de 2'), findsOneWidget);
    await tester.tap(find.byTooltip('Cerrar'));
    await tester.pumpAndSettle();
    expect(find.byType(Dialog), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Empty gallery is explicit, not a fake photo', (tester) async {
    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: EvidenceGallery(urls: []))));
    expect(find.text('Sin evidencias registradas.'), findsOneWidget);
    expect(find.byType(Image), findsNothing);
  });

  testWidgets('Home action tiles keep fuel and predictions navigation',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final router = GoRouter(routes: [
      GoRoute(
          path: '/', builder: (_, __) => const VehicleOperationsHomeScreen()),
      GoRoute(
          path: '/fuel',
          builder: (_, __) => const Scaffold(body: Text('Fuel destination'))),
      GoRoute(
          path: '/academic-fuel',
          builder: (_, __) =>
              const Scaffold(body: Text('Predictions destination'))),
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ProviderScope(
        overrides: [
          sessionProvider.overrideWith(_Admin.new),
          vehicleOperationsControllerProvider.overrideWith(_Operations.new)
        ],
        child:
            MaterialApp.router(routerConfig: router, theme: AppTheme.light())));
    await tester.pumpAndSettle();
    expect(find.byType(ActionTile), findsNWidgets(2));
    await tester.tap(find.text('Combustible'));
    await tester.pumpAndSettle();
    expect(find.text('Fuel destination'), findsOneWidget);
    router.pop();
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Predicciones'));
    await tester.tap(find.text('Predicciones'));
    await tester.pumpAndSettle();
    expect(find.text('Predictions destination'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
      'Modal selection can cancel, search and preserve exact vehicle ID',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 640));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    int? selected;
    var calls = 0;
    await tester.pumpWidget(MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
            body: AppSelect<int>(
                decoration: const InputDecoration(labelText: 'Vehículo'),
                items: const [
                  DropdownMenuItem(
                      value: 409,
                      child: Text(
                          'PLACA - Vehículo con nombre muy largo y detalle completo'))
                ],
                onChanged: (id) {
                  selected = id;
                  calls++;
                }))));
    await tester.tap(find.byType(AppSelect<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Cerrar selector'));
    await tester.pumpAndSettle();
    expect(calls, 0);
    await tester.tap(find.byType(AppSelect<int>));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'detalle completo');
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('select-option-409')));
    await tester.pumpAndSettle();
    expect(selected, 409);
    expect(calls, 1);
    expect(tester.takeException(), isNull);
  });

  for (final size in [const Size(320, 640), const Size(800, 393)]) {
    testWidgets('Fuel card retains amounts, notes and receipt on $size',
        (tester) async {
      await tester.binding.setSurfaceSize(size);
      addTearDown(() => tester.binding.setSurfaceSize(null));
      await tester.pumpWidget(MaterialApp(
          theme: AppTheme.light(),
          builder: (context, child) => MediaQuery(
              data: MediaQuery.of(context)
                  .copyWith(textScaler: const TextScaler.linear(1.8)),
              child: child!),
          home: Scaffold(
              body: SingleChildScrollView(
                  child: FuelEntryCard(
                      entry: FuelEntry({
            'id': 8,
            'fecha_carga': '2026-11-08',
            'kilometraje': 123456,
            'litros': '20.000',
            'costo_total': '500.00',
            'precio_por_litro': '25.0000',
            'tipo_combustible': 'magna',
            'tanque_lleno': true,
            'proveedor': 'Proveedor original de nombre extenso',
            'observaciones': notes,
            'ticket_url': 'https://example.invalid/original.pdf',
          }))))));
      expect(find.textContaining('500.00'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Copiar comprobante'), 200,
          scrollable: find.byType(Scrollable).first);
      expect(find.text(notes), findsOneWidget);
      expect(find.text('Copiar comprobante'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
}
