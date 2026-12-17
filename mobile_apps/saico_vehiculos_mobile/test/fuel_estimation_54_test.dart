import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:saico_vehiculos_mobile/core/theme/app_theme.dart';
import 'package:saico_vehiculos_mobile/core/widgets/app_select.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/data/academic_fuel_repository.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/presentation/fuel_insights_screen.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/presentation/model_information_screen.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/presentation/regression_details.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';
import 'academic_fuel_test.dart' show AcademicTransport, TestSession;

// Deliberate UI fixtures only. Real model and HTTP covered separately.
Map<String, dynamic> historyFixture() => {
      'vehiculo_id': 5,
      'nombre': 'Unidad de prueba',
      'registros': 2,
      'sin_odometro': 2,
      'sin_tanque': 2,
      'precio': {'mxn_l': 24, 'fecha': '2026-01-03', 'combustible': 'magna'},
      'rendimiento': {
        'km_l': null,
        'intervalos': 0,
        'tendencia': [],
        'motivo': 'Faltan intervalos válidos'
      }
    };

class InsightsRepository extends AcademicFuelRepository {
  InsightsRepository() : super(Dio());
  int comparisons = 0;
  @override
  Future<AcademicModel> info() => AcademicTransport().repository.info();
  @override
  Future<Map<String, dynamic>> history(int vehicle) async => historyFixture();
  @override
  Future<Map<String, dynamic>> compare(int a, int b, double km) async {
    comparisons++;
    return {
      'kilometros': km,
      'nota': 'Comparación de prueba, no eficiencia real',
      'comparables_modelo': true,
      'extrapolacion': km > 390,
      'diferencia_mxn': 10,
      'vehiculos': [
        for (final id in [a, b])
          {
            'nombre': 'Unidad $id',
            'prediccion': {'estimado_sintetico_mxn': id == a ? 20 : 10},
            'historico': historyFixture(),
            'calculo': {'litros': null, 'presupuesto_mxn': null}
          }
      ]
    };
  }

  @override
  Future<Map<String, dynamic>> evaluation() async => {
        'historico': {'motivo': 'Sin correspondencia verificable'},
        'sintetico': {
          'nota': 'Solo evaluación reservada',
          'registros': [
            for (var i = 0; i < 2; i++)
              {
                'vehiculo': 'Unidad $i',
                'fecha': '2026-01-03',
                'kilometros': 350,
                'estimado_mxn': 20,
                'observado_mxn': 25,
                'diferencia_mxn': -5
              }
          ]
        }
      };
}

void main() {
  Future<void> reveal(
      WidgetTester tester, Finder target, String listKey) async {
    final scroll = find
        .descendant(
            of: find.byKey(Key(listKey)), matching: find.byType(Scrollable))
        .first;
    await tester.scrollUntilVisible(target, 140,
        scrollable: scroll, maxScrolls: 80);
    await tester.pumpAndSettle();
    await Scrollable.ensureVisible(tester.element(target), alignment: 0.3);
    await tester.pumpAndSettle();
  }

  for (final scale in [1.0, 1.8]) {
    testWidgets(
        'Compare allows any distance and flags extrapolation on small phone $scale',
        (tester) async {
      await tester.binding.setSurfaceSize(const Size(320, 700));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final repository = InsightsRepository();
      await tester.pumpWidget(ProviderScope(
          overrides: [
            academicFuelRepositoryProvider.overrideWithValue(repository),
            sessionProvider.overrideWith(TestSession.new)
          ],
          child: MaterialApp(
              theme: AppTheme.light(),
              builder: (c, w) => MediaQuery(
                  data: MediaQuery.of(c)
                      .copyWith(textScaler: TextScaler.linear(scale)),
                  child: w!),
              home: const FuelInsightsScreen())));
      await tester.pumpAndSettle();
      Future<void> choose(int index, String text) async {
        await tester.ensureVisible(find.byType(AppSelect<int>).at(index));
        await tester.tap(find.byType(AppSelect<int>).at(index));
        await tester.pumpAndSettle();
        await tester.enterText(find.byType(TextField).last, text);
        await tester.pumpAndSettle();
        await tester.tap(find.text(text).last);
        await tester.pumpAndSettle();
      }

      await choose(0, 'Escenario 1');
      await choose(1, 'Escenario 5');
      await tester.enterText(find.byType(TextField).first, '0');
      await reveal(
          tester, find.text('Comparar estimaciones'), 'fuel-compare-list');
      await tester.tap(find.text('Comparar estimaciones'));
      await tester.pumpAndSettle();
      expect(repository.comparisons, 0);
      expect(find.textContaining('Introduce kilómetros positivos'),
          findsOneWidget);
      await tester.enterText(find.byType(TextField).first, '420');
      await reveal(
          tester, find.text('Comparar estimaciones'), 'fuel-compare-list');
      await tester.tap(find.text('Comparar estimaciones'));
      await tester.pumpAndSettle();
      expect(repository.comparisons, 1);
      await reveal(tester, find.byKey(const Key('compare-extrapolation')),
          'fuel-compare-list');
      expect(find.byKey(const Key('compare-extrapolation')), findsOneWidget);
      await reveal(tester, find.textContaining('Diferencia del modelo:'),
          'fuel-compare-list');
      expect(find.textContaining('Diferencia del modelo:'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
  testWidgets(
      'Historical missing data and separate evaluation graph navigate on small phone',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(ProviderScope(
        overrides: [
          academicFuelRepositoryProvider
              .overrideWithValue(InsightsRepository()),
          sessionProvider.overrideWith(TestSession.new)
        ],
        child: MaterialApp(
            theme: AppTheme.light(),
            home: const FuelInsightsScreen(initialTab: 1))));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(AppSelect<int>).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Escenario 1').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Consultar rendimiento'));
    await tester.pumpAndSettle();
    expect(find.text('Rendimiento no disponible'), findsOneWidget);
    await tester.ensureVisible(find.text('Estimado vs. registrado'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Estimado vs. registrado'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Consultar evaluación'));
    await tester.pumpAndSettle();
    expect(find.text('Sin correspondencia verificable'), findsOneWidget);
    await reveal(tester, find.text('Evaluación original del modelo'),
        'fuel-evaluation-list');
    await tester.tap(find.text('Evaluación original del modelo'));
    await tester.pumpAndSettle();
    expect(find.byType(EvaluationColumns), findsOneWidget);
    await reveal(tester, find.byTooltip('Observación siguiente'),
        'fuel-evaluation-list');
    await tester.tap(find.byTooltip('Observación siguiente'));
    await tester.pumpAndSettle();
    expect(find.textContaining('2 de 2'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
  testWidgets('Model explanation uses readable names and unchanged metrics',
      (tester) async {
    final router = GoRouter(routes: [
      GoRoute(path: '/', builder: (_, __) => const ModelInformationScreen())
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(ProviderScope(overrides: [
      academicFuelRepositoryProvider.overrideWithValue(InsightsRepository()),
      sessionProvider.overrideWith(TestSession.new)
    ], child: MaterialApp.router(routerConfig: router)));
    await tester.pumpAndSettle();
    expect(find.text('¿Cómo se calcula?'), findsOneWidget);
    expect(find.text('Detalles del modelo'), findsOneWidget);
    await tester.scrollUntilVisible(
        find.text('Regresión lineal por vehículo y distancia'), 200,
        scrollable: find
            .descendant(
                of: find.byType(ListView), matching: find.byType(Scrollable))
            .first,
        maxScrolls: 30);
    expect(find.textContaining('MAE 66.86 MXN'), findsOneWidget);
  });
  testWidgets(
      'Regression breakdown shows vehicle records and chart on small phone',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final calculation = <String, dynamic>{
      'vehiculo_id': 5,
      'nombre': 'Escenario 5',
      'pendiente_mxn_km': 2.392259924742472,
      'intercepto_mxn': -312.51049350935045,
      'kilometros': 420.0,
      'resultado_calculado_mxn': 692.2386748824878,
      'coincide_con_modelo': true,
      'puntos': [
        {
          'fecha': '2026-11-08',
          'kilometros': 284.0,
          'costo_mxn': 413.80,
          'litros': 30.58,
          'precio_por_litro': 23.68,
        },
        {
          'fecha': '2026-11-01',
          'kilometros': 339.0,
          'costo_mxn': 541.88,
          'litros': 33.92,
          'precio_por_litro': 23.99,
        },
        {
          'fecha': '2026-11-22',
          'kilometros': 348.0,
          'costo_mxn': 492.62,
          'litros': 27.94,
          'precio_por_litro': 23.68,
        },
        {
          'fecha': '2026-11-15',
          'kilometros': 437.0,
          'costo_mxn': 669.96,
          'litros': 29.32,
          'precio_por_litro': 23.97,
        },
      ],
      'rango_km': [284.0, 437.0],
      'procedencia': 'REGISTROS_VEHICULO',
      'nota': 'Línea calculada con los registros de carga del vehículo.',
    };
    await tester.pumpWidget(MaterialApp(
        theme: AppTheme.light(),
        builder: (c, w) => MediaQuery(
            data: MediaQuery.of(c)
                .copyWith(textScaler: const TextScaler.linear(1.8)),
            child: w!),
        home: Scaffold(
            body: ListView(children: [
          RegressionDetails(calculation: calculation),
        ]))));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('regression-chart')), findsOneWidget);
    expect(find.byKey(const Key('regression-equation')), findsNothing);
    expect(find.textContaining('y = 2.392260'), findsNothing);
    expect(find.text('Ver detalle del cálculo'), findsOneWidget);
    await tester.ensureVisible(find.text('Ver detalle del cálculo'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Ver detalle del cálculo'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Puntos usados:'), findsNothing);
    expect(find.textContaining('Pendiente:'), findsNothing);
    expect(find.textContaining('2026-11-08 · 284 km · \$413.80 MXN'),
        findsOneWidget);
    await tester.ensureVisible(find.byKey(const Key('regression-chart')));
    expect(find.byKey(const Key('regression-chart')), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
