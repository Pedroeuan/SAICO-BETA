import 'dart:convert';
import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:saico_vehiculos_mobile/core/widgets/app_select.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/data/academic_fuel_repository.dart';
import 'package:saico_vehiculos_mobile/features/academic_fuel/presentation/predictions_screen.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';

Map<String, dynamic> historySnapshot() => jsonDecode(File(
        '${Directory.current.parent.parent.path}/storage/app/academic_synthetic/forecast_readiness/20261108_205529_e68b6e.json')
    .readAsStringSync()) as Map<String, dynamic>;

class PredictionSession extends SessionNotifier {
  @override
  SessionState build() => const SessionState();
}

void main() {
  test('Weekly repository rejects fabricated or unvalidated forecast',
      () async {
    final dio = Dio();
    final snapshot = historySnapshot();
    dio.interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
      expect(options.method, 'GET');
      expect(options.path, '/academico/combustible/predicciones');
      handler.resolve(Response(
          requestOptions: options, data: {'success': true, 'data': snapshot}));
    }));
    final repo = AcademicFuelRepository(dio);
    expect((await repo.weekly())['entrenamiento_habilitado'], false);
    (snapshot['vehiculos'] as List).first['kilometros_previstos'] = 300;
    await expectLater(repo.weekly(), throwsFormatException);
  });

  for (final size in [
    const Size(320, 640),
    const Size(430, 900),
    const Size(900, 1200)
  ]) {
    testWidgets(
        'Automatic cards without kilometer entry adapt to $size and large text',
        (tester) async {
      await tester.binding.setSurfaceSize(size);
      addTearDown(() => tester.binding.setSurfaceSize(null));
      var calls = 0;
      final dio = Dio()
        ..interceptors.add(InterceptorsWrapper(onRequest: (options, handler) {
          calls++;
          handler.resolve(Response(
              requestOptions: options,
              data: {'success': true, 'data': historySnapshot()}));
        }));
      await tester.pumpWidget(ProviderScope(
          overrides: [
            academicFuelRepositoryProvider
                .overrideWithValue(AcademicFuelRepository(dio)),
            sessionProvider.overrideWith(PredictionSession.new),
          ],
          child: MaterialApp(
              builder: (context, child) => MediaQuery(
                  data: MediaQuery.of(context)
                      .copyWith(textScaler: const TextScaler.linear(1.8)),
                  child: child!),
              home: const PredictionsScreen())));
      await tester.pumpAndSettle();
      expect(calls, 1);
      await tester.scrollUntilVisible(find.text('Próximos 7 días'), 150,
          scrollable: find.byType(Scrollable).first);
      expect(find.text('Próximos 7 días'), findsOneWidget);
      await tester.scrollUntilVisible(
          find.byKey(const Key('prediction-cards')), 200,
          scrollable: find.byType(Scrollable).first);
      await tester.pumpAndSettle();
      expect(find.text('Datos insuficientes'), findsWidgets);
      expect(find.byType(TextField), findsNothing);
      expect(find.byType(AppSelect<int>), findsNothing);
      await tester.drag(find.byType(ListView).first, const Offset(0, -500));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    });
  }
}
