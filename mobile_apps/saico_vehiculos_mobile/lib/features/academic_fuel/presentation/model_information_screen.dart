import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/widgets/detail_widgets.dart';
import '../data/academic_fuel_repository.dart';
import 'academic_fuel_screen.dart';

class ModelInformationScreen extends ConsumerWidget {
  const ModelInformationScreen({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) => AdaptivePageScaffold(
      title: '¿Cómo se calcula?',
      child: ref.watch(academicModelProvider).when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (error, _) => ListView(children: [
                Text(academicError(error)),
                TextButton(
                    onPressed: () => ref.invalidate(academicModelProvider),
                    child: const Text('Reintentar'))
              ]),
          data: (model) => ListView(children: [
                const Text(
                    'El sistema utiliza un modelo matemático entrenado para estimar el costo según el vehículo y la distancia'),
                const SizedBox(height: 12),
                SectionCard(
                    title: 'Detalles del modelo',
                    icon: Icons.route_outlined,
                    children: [
                      DetailField(
                          label: 'Técnica', value: '${model.data['tecnica']}'),
                      const DetailField(
                          label: 'Origen de los datos',
                          value: 'Registros de entrenamiento del modelo'),
                      DetailField(
                          label: 'Versión', value: '${model.data['version']}'),
                      DetailField(
                          label: 'Entradas',
                          value: 'Vehículo y kilómetros del recorrido'),
                      DetailField(
                          label: 'Entrenamiento final',
                          value:
                              '${model.data['observaciones']} intervalos de entrenamiento'),
                      const Text(
                          'El resultado es una estimación de apoyo para planeación.'),
                    ]),
                const SizedBox(height: 12),
                SectionCard(
                    title: 'Evaluación del modelo',
                    icon: Icons.assessment_outlined,
                    children: [
                      const Text(
                          'Métricas del ajuste; no garantizan precisión.'),
                      const SizedBox(height: 12),
                      for (final metric
                          in model.data['metricas_temporales'] as List)
                        Padding(
                            padding: const EdgeInsets.only(bottom: 14),
                            child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(modelDisplayName('${metric['modelo']}'),
                                      style: Theme.of(context)
                                          .textTheme
                                          .titleSmall),
                                  Text(
                                      'MAE ${(metric['mae_mxn'] as num).toStringAsFixed(2)} MXN · RMSE ${(metric['rmse_mxn'] as num).toStringAsFixed(2)} MXN'),
                                  Text(
                                      'R² ${(metric['r2'] as num).toStringAsFixed(4)} · ${metric['n']} observaciones de prueba'),
                                ])),
                    ]),
                const SizedBox(height: 12),
                SectionCard(
                    title: 'Límites de uso',
                    icon: Icons.info_outline,
                    children: [Text('${model.data['limitaciones']}')]),
              ])));
}

String modelDisplayName(String id) =>
    const {
      'referencia_media': 'Costo medio',
      'lineal_km': 'Regresión lineal por distancia',
      'lineal_km_vehiculo': 'Regresión lineal por vehículo y distancia',
    }[id] ??
    id.replaceAll('_', ' ');
