import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:saico_vehiculos_mobile/core/theme/app_theme.dart';
import 'package:saico_vehiculos_mobile/features/analytics/data/analytics_repository.dart';
import 'package:saico_vehiculos_mobile/features/analytics/presentation/monthly_chart.dart';
import 'package:saico_vehiculos_mobile/features/analytics/presentation/quality_panel.dart';

Map<String, dynamic> qualityData() => {
      'sin_datos': false,
      'estado_vehiculos': {
        'vehiculos_con_hallazgos_ultima_revision': 1,
        'frecuencias_periodo': [
          {'campo': 'aceite', 'etiqueta': 'Aceite', 'checklists': 2}
        ],
        'vehiculos': [
          {
            'vehiculo_id': 1,
            'nombre':
                'Unidad con nombre extenso para probar teléfonos pequeños',
            'ultima_revision': {
              'salida_id': 7,
              'checklist_id': 10,
              'tipo': 'entrada',
              'fecha_registro': '2026-11-01 12:00:00',
              'duplicado': false,
              'hallazgos': ['Aceite'],
              'campos': [
                {
                  'campo': 'aceite',
                  'etiqueta': 'Aceite',
                  'valor': 'escaso',
                  'desfavorable': true
                },
                {
                  'campo': 'liquido_frenos',
                  'etiqueta': 'Líquido de frenos',
                  'valor': null,
                  'desfavorable': false
                },
              ],
              'observaciones':
                  'Observación original sin clasificar como avería.'
            }
          }
        ]
      },
      'calidad': {
        'conteos_por_alerta': {'entrada_liquido_frenos_faltante': 1},
        'grupos': [
          {
            'categoria': 'campos',
            'titulo': 'Campos sin registrar',
            'salidas_afectadas': 1,
            'alertas': [
              {
                'codigo': 'entrada_liquido_frenos_faltante',
                'descripcion': 'Líquido de frenos sin registrar',
                'cantidad': 1,
                'unidad': 'checklists de entrada'
              }
            ],
            'registros': [
              {
                'salida_id': 7,
                'vehiculo_id': 1,
                'vehiculo': 'Unidad de prueba',
                'fecha_salida': '2026-11-01 10:00:00',
                'detalles': ['entrada'],
                'detalle_tipo': 'entrada',
                'alertas': [
                  {'descripcion': 'Líquido de frenos sin registrar'}
                ]
              }
            ]
          },
        ]
      },
    };

void main() {
  for (final scale in [1.0, 1.8]) {
    testWidgets(
        'Vertical month columns use integer axis, exact selection and paged windows at $scale',
        (tester) async {
      await tester.binding.setSurfaceSize(const Size(320, 700));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      await tester.pumpWidget(MaterialApp(
          theme: AppTheme.light(),
          builder: (context, child) => MediaQuery(
              data: MediaQuery.of(context)
                  .copyWith(textScaler: TextScaler.linear(scale)),
              child: child!),
          home: Scaffold(
              body: SingleChildScrollView(
                  child: MonthlyChart(months: [
            for (var i = 1; i <= 12; i++)
              {
                'mes': '2026-${i.toString().padLeft(2, '0')}',
                'salidas': i,
                'finalizadas': i - 1
              }
          ])))));
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('month-2026-12')), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('month-2026-12')));
      await tester.pumpAndSettle();
      expect(
          find.text('Dic 2026 · 12 salidas · 11 finalizadas'), findsOneWidget);
      for (final text in tester.widgetList<Text>(find.byType(Text)).where((t) =>
          t.key is ValueKey &&
          '${(t.key as ValueKey).value}'.startsWith('axis-'))) {
        expect(text.data, matches(RegExp(r'^\d+$')));
      }
      await tester.ensureVisible(find.byTooltip('Meses anteriores'));
      await tester.tap(find.byTooltip('Meses anteriores'));
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('month-2026-12')), findsNothing);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets(
      'Quality separates missing values and recorded conditions, and links details',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final router = GoRouter(routes: [
      GoRoute(
          path: '/',
          builder: (_, __) => Scaffold(
              body: QualityPanel(report: AnalyticsReport(qualityData())))),
      GoRoute(
          path: '/checklists/view/entrada/7',
          builder: (_, __) =>
              const Scaffold(body: Text('Detalle correspondiente')))
    ]);
    addTearDown(router.dispose);
    await tester.pumpWidget(MaterialApp.router(
        routerConfig: router,
        theme: AppTheme.light(),
        builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context)
                .copyWith(textScaler: const TextScaler.linear(1.8)),
            child: child!)));
    await tester.pumpAndSettle();
    expect(find.text('Estado del vehículo'), findsOneWidget);
    final scroll = find.byType(Scrollable).first;
    await tester.scrollUntilVisible(
        find.text('Unidad con nombre extenso para probar teléfonos pequeños'),
        150,
        scrollable: scroll);
    await tester.pumpAndSettle();
    await Scrollable.ensureVisible(
        tester.element(find
            .text('Unidad con nombre extenso para probar teléfonos pequeños')),
        alignment: 0.2);
    await tester.tap(
        find.text('Unidad con nombre extenso para probar teléfonos pequeños'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Sin registrar'), 150,
        scrollable: scroll, maxScrolls: 30);
    expect(find.text('Revisar condición registrada'), findsOneWidget);
    expect(find.text('Sin registrar'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Ver detalle registrado'), 150,
        scrollable: scroll, maxScrolls: 30);
    await tester.pumpAndSettle();
    await Scrollable.ensureVisible(
        tester.element(find.text('Ver detalle registrado')),
        alignment: 0.3);
    await tester.tap(find.text('Ver detalle registrado'));
    await tester.pumpAndSettle();
    expect(find.text('Detalle correspondiente'), findsOneWidget);
    router.pop();
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Campos sin registrar'), 150,
        scrollable: find.byType(Scrollable).first, maxScrolls: 40);
    await tester.pumpAndSettle();
    await Scrollable.ensureVisible(
        tester.element(find.text('Campos sin registrar')),
        alignment: 0.3);
    await tester.tap(find.text('Campos sin registrar'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text('Ver registros afectados'), 150,
        scrollable: find.byType(Scrollable).first, maxScrolls: 30);
    await tester.pumpAndSettle();
    await Scrollable.ensureVisible(
        tester.element(find.text('Ver registros afectados')),
        alignment: 0.3);
    await tester.tap(find.text('Ver registros afectados'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
        find.byKey(const ValueKey('quality-detail-7-entrada')), 150,
        scrollable: find.byType(Scrollable).first, maxScrolls: 30);
    await tester.pumpAndSettle();
    await Scrollable.ensureVisible(
        tester.element(find.byKey(const ValueKey('quality-detail-7-entrada'))),
        alignment: 0.3);
    await tester.tap(find.byKey(const ValueKey('quality-detail-7-entrada')));
    await tester.pumpAndSettle();
    expect(find.text('Detalle correspondiente'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
