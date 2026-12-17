import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/detail_widgets.dart';
import '../../../core/theme/app_colors.dart';
import '../data/analytics_repository.dart';

class QualityPanel extends StatelessWidget {
  const QualityPanel({super.key, required this.report});
  final AnalyticsReport report;
  String date(dynamic value) {
    final parsed = DateTime.tryParse('$value');
    return parsed == null
        ? 'Sin fecha'
        : DateFormat('dd/MM/yyyy HH:mm').format(parsed);
  }

  void open(BuildContext context, dynamic id, dynamic type) {
    if (id is num && id > 0 && ['entrada', 'salida'].contains(type)) {
      context.push('/checklists/view/$type/$id');
    }
  }

  String value(Map field) {
    final raw = field['valor'];
    if (raw == null) return 'Sin registrar';
    if ('${field['campo']}'.startsWith('limpio_')) {
      return raw == true || raw == 1 || raw == '1' ? 'Sí' : 'No';
    }
    return '$raw'.replaceAll('_', ' ');
  }

  @override
  Widget build(BuildContext context) {
    final state = report.data['estado_vehiculos'] as Map? ?? {};
    final vehicles = state['vehiculos'] as List? ?? [];
    final frequency = state['frecuencias_periodo'] as List? ?? [];
    final quality = report.data['calidad'] as Map? ?? {};
    final groups = (quality['grupos'] as List? ?? [])
        .where((g) => (g['salidas_afectadas'] as num? ?? 0) > 0)
        .toList();
    return ListView(children: [
      Text('Estado del vehículo',
          style: Theme.of(context).textTheme.titleMedium),
      const SizedBox(height: 6),
      const Text(
          'Condiciones registradas en los checklists. No es un diagnóstico mecánico actual.'),
      const SizedBox(height: 12),
      AppCard(
          child: Wrap(spacing: 16, runSpacing: 8, children: [
        Text(
            '${state['vehiculos_con_hallazgos_ultima_revision'] ?? 0} unidades con hallazgos en el último registro'),
        Text('${vehicles.length} unidades con condiciones disponibles'),
      ])),
      if (vehicles.isEmpty)
        const Padding(
            padding: EdgeInsets.symmetric(vertical: 12),
            child: Text('Sin condiciones disponibles para estos filtros.')),
      if (frequency.isNotEmpty)
        Padding(
            padding: const EdgeInsets.only(top: 12),
            child: AppCard(
                padding: EdgeInsets.zero,
                child: ExpansionTile(
                    title: const Text('Frecuencias del periodo'),
                    subtitle: const Text(
                        'Conteos de checklists, no vehículos distintos'),
                    children: [
                      for (final entry in frequency)
                        Padding(
                            padding: const EdgeInsets.symmetric(
                                horizontal: 16, vertical: 8),
                            child: Row(children: [
                              Expanded(child: Text('${entry['etiqueta']}')),
                              const SizedBox(width: 12),
                              Text('${entry['checklists']}')
                            ]))
                    ]))),
      for (final vehicle in vehicles)
        Padding(
            padding: const EdgeInsets.only(top: 12),
            child: AppCard(
                padding: EdgeInsets.zero,
                child: ExpansionTile(
                  key: ValueKey('quality-vehicle-${vehicle['vehiculo_id']}'),
                  leading: Icon(
                      (vehicle['ultima_revision']['hallazgos'] as List).isEmpty
                          ? Icons.assignment_outlined
                          : Icons.manage_search,
                      color: AppColors.primary),
                  title: Text('${vehicle['nombre']}',
                      maxLines: 2, overflow: TextOverflow.ellipsis),
                  subtitle: Text(
                      'Último registro: ${date(vehicle['ultima_revision']['fecha_registro'])}\n${(vehicle['ultima_revision']['hallazgos'] as List).length} condiciones desfavorables registradas'),
                  children: [
                    Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              Text(
                                  'Checklist de ${vehicle['ultima_revision']['tipo']} · #${vehicle['ultima_revision']['checklist_id']}'),
                              if (vehicle['ultima_revision']['duplicado'] ==
                                  true)
                                const Text(
                                    'Captura duplicada. El enlace abre el detalle principal del movimiento.'),
                              const SizedBox(height: 12),
                              DetailGrid(children: [
                                for (final field in vehicle['ultima_revision']
                                    ['campos'] as List)
                                  Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        DetailField(
                                            label: '${field['etiqueta']}',
                                            value: value(field as Map),
                                            emphasized:
                                                field['desfavorable'] == true),
                                        if (field['desfavorable'] == true)
                                          const Padding(
                                              padding:
                                                  EdgeInsets.only(bottom: 10),
                                              child: Text(
                                                  'Revisar condición registrada',
                                                  style: TextStyle(
                                                      color:
                                                          AppColors.warning))),
                                      ])
                              ]),
                              if (vehicle['ultima_revision']['observaciones'] !=
                                  null)
                                DetailField(
                                    label: 'Observaciones',
                                    value:
                                        '${vehicle['ultima_revision']['observaciones']}'),
                              TextButton.icon(
                                  icon: const Icon(Icons.open_in_new),
                                  label: const Text('Ver detalle registrado'),
                                  onPressed: () => open(
                                      context,
                                      vehicle['ultima_revision']['salida_id'],
                                      vehicle['ultima_revision']['tipo'])),
                            ]))
                  ],
                ))),
      const Divider(height: 32),
      Text('Revisión de registros',
          style: Theme.of(context).textTheme.titleMedium),
      const SizedBox(height: 6),
      const Text(
          'Una salida puede aparecer en varias categorías. No sumes estos conteos como vehículos distintos.'),
      const SizedBox(height: 12),
      if (groups.isEmpty && report.issues.isEmpty)
        Text(report.isEmpty
            ? 'No hay registros para revisar.'
            : 'Sin alertas en los controles aplicados.'),
      for (final group in groups)
        Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: AppCard(
                padding: EdgeInsets.zero,
                child: ExpansionTile(
                    key: ValueKey('quality-group-${group['categoria']}'),
                    title: Text('${group['titulo']}'),
                    subtitle:
                        Text('${group['salidas_afectadas']} salidas afectadas'),
                    children: [
                      Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                for (final alert in group['alertas'] as List)
                                  Padding(
                                      padding:
                                          const EdgeInsets.only(bottom: 12),
                                      child: Text(
                                          '${alert['descripcion']}\n${alert['cantidad']} ${alert['unidad']}')),
                              ])),
                      ExpansionTile(
                          title: const Text('Ver registros afectados'),
                          children: [
                            for (final record in group['registros'] as List)
                              Padding(
                                  padding: const EdgeInsets.all(16),
                                  child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                            'Salida #${record['salida_id']} · ${record['vehiculo']}',
                                            style: Theme.of(context)
                                                .textTheme
                                                .titleSmall),
                                        Text(date(record['fecha_salida'])),
                                        for (final alert
                                            in record['alertas'] as List)
                                          Text('• ${alert['descripcion']}'),
                                        Wrap(spacing: 8, children: [
                                          for (final type in record['detalles']
                                                  as List? ??
                                              [
                                                if (record['detalle_tipo'] !=
                                                    null)
                                                  record['detalle_tipo']
                                              ])
                                            TextButton(
                                                key: ValueKey(
                                                    'quality-detail-${record['salida_id']}-$type'),
                                                onPressed: () => open(context,
                                                    record['salida_id'], type),
                                                child: Text('Ver $type')),
                                        ]),
                                      ])),
                          ]),
                    ]))),
      // Older compatible reports retain every raw alert rather than silently hiding it.
      if (quality['grupos'] == null && report.issues.isNotEmpty)
        AppCard(
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: report.issues.entries
                    .map((entry) => Text(
                        '${entry.key.replaceAll('_', ' ')}: ${entry.value}'))
                    .toList())),
    ]);
  }
}
