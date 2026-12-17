import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/detail_widgets.dart';
import '../../../core/theme/app_colors.dart';
import '../data/academic_fuel_repository.dart';
import '../../auth/application/session_provider.dart';
import 'academic_fuel_screen.dart';

final weeklyPredictionsProvider =
    FutureProvider.autoDispose<Map<String, dynamic>>((ref) {
  ref.watch(sessionProvider.select((session) => session.accessToken));
  return ref.watch(academicFuelRepositoryProvider).weekly();
});

class PredictionsScreen extends ConsumerWidget {
  const PredictionsScreen({super.key});
  String date(String text, {bool time = false}) {
    final length = time ? 19 : 10;
    final parsed = DateTime.tryParse(
        text.length >= length ? text.substring(0, length) : text);
    return parsed == null
        ? 'Sin fecha'
        : DateFormat(time ? 'dd/MM/yyyy HH:mm' : 'dd/MM/yyyy').format(parsed);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(weeklyPredictionsProvider);
    return AdaptivePageScaffold(
        title: 'Predicciones',
        actions: [
          IconButton(
              tooltip: 'Actualizar',
              icon: const Icon(Icons.refresh),
              onPressed: () => ref.invalidate(weeklyPredictionsProvider)),
        ],
        child: RefreshIndicator(
            onRefresh: () async {
              ref.invalidate(weeklyPredictionsProvider);
              try {
                await ref.read(weeklyPredictionsProvider.future);
              } catch (_) {/* state displays the error */}
            },
            child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: [
                  ActionTile(
                      title: 'Estimación de combustible',
                      subtitle: 'Vehículo y kilómetros del recorrido',
                      icon: Icons.route_outlined,
                      onTap: () => context.push('/academic-fuel/manual')),
                  const SizedBox(height: 10),
                  for (final entry in [
                    (0, 'Comparar vehículos'),
                    (1, 'Rendimiento histórico'),
                    (2, 'Estimado vs. registrado')
                  ])
                    ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(entry.$2),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => context
                            .push('/academic-fuel/insights?tab=${entry.$1}')),
                  TextButton.icon(
                      onPressed: () => context.push('/academic-fuel/model'),
                      icon: const Icon(Icons.info_outline),
                      label: const Text('¿Cómo se calcula?')),
                  const Divider(height: 24),
                  Text('Pronóstico semanal',
                      style: Theme.of(context).textTheme.titleMedium),
                  const Text('Próximos 7 días'),
                  const SizedBox(height: 12),
                  state.when(
                      loading: () =>
                          const Center(child: CircularProgressIndicator()),
                      error: (error, _) => AppCard(
                              child: Column(children: [
                            Text(academicError(error)),
                            TextButton(
                                onPressed: () =>
                                    ref.invalidate(weeklyPredictionsProvider),
                                child: const Text('Reintentar'))
                          ])),
                      data: (data) => Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                Text(
                                    '${date(data['periodo']['desde'] as String)} – ${date(data['periodo']['hasta'] as String)}'),
                                Text(
                                    'Actualizado: ${date(data['actualizado_en'] as String, time: true)} · ${data['zona_horaria']}',
                                    style:
                                        Theme.of(context).textTheme.bodySmall),
                                const SizedBox(height: 12),
                                LayoutBuilder(builder: (context, constraints) {
                                  final two = constraints.maxWidth >= 760 &&
                                      MediaQuery.textScalerOf(context)
                                              .scale(14) <
                                          22;
                                  final width = two
                                      ? (constraints.maxWidth - 12) / 2
                                      : constraints.maxWidth;
                                  return Wrap(
                                      key: const Key('prediction-cards'),
                                      spacing: 12,
                                      runSpacing: 12,
                                      children: [
                                        for (final vehicle
                                            in data['vehiculos'] as List)
                                          SizedBox(
                                              width: width,
                                              child: AppCard(
                                                  child: Column(
                                                      crossAxisAlignment:
                                                          CrossAxisAlignment
                                                              .start,
                                                      children: [
                                                    Row(
                                                        crossAxisAlignment:
                                                            CrossAxisAlignment
                                                                .start,
                                                        children: [
                                                          const Icon(
                                                              Icons
                                                                  .directions_car_outlined,
                                                              color: AppColors
                                                                  .primary,
                                                              size: 22),
                                                          const SizedBox(
                                                              width: 10),
                                                          Expanded(
                                                              child: Text(
                                                                  '${vehicle['nombre']}',
                                                                  maxLines: 3,
                                                                  overflow:
                                                                      TextOverflow
                                                                          .ellipsis,
                                                                  style: Theme.of(
                                                                          context)
                                                                      .textTheme
                                                                      .titleMedium))
                                                        ]),
                                                    const SizedBox(height: 10),
                                                    const Text(
                                                        'Datos insuficientes',
                                                        style: TextStyle(
                                                            fontWeight:
                                                                FontWeight
                                                                    .w600)),
                                                    Text(
                                                        '${vehicle['motivo']}'),
                                                    const SizedBox(height: 10),
                                                    const Text(
                                                        'Kilómetros previstos: —'),
                                                    const Text(
                                                        'Gasto estimado (MXN): —'),
                                                    const Text(
                                                        'Modelo semanal: no disponible'),
                                                  ]))),
                                      ]);
                                }),
                                if ((data['vehiculos'] as List).isEmpty)
                                  const Text('Sin vehículos disponibles.'),
                                ExpansionTile(
                                    title: const Text('¿Por qué faltan datos?'),
                                    children: const [
                                      Padding(
                                          padding: EdgeInsets.all(12),
                                          child: Text(
                                              'Para el pronóstico semanal hace falta estimar la distancia futura con historial validado. El cálculo por recorrido usa la distancia que indicas; no sustituye ese pronóstico.')),
                                    ]),
                              ])),
                ])));
  }
}
