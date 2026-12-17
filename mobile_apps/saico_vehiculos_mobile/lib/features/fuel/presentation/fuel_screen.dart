import 'package:flutter/material.dart';
import '../../../core/widgets/app_select.dart';
import '../../../core/widgets/detail_widgets.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/network/network_error_formatter.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/load_error_view.dart';
import '../application/fuel_history_controller.dart';
import '../data/fuel_models.dart';
import '../data/fuel_repository.dart';

String fuelMoney(num? value, {int decimals = 2}) => value == null
    ? 'Sin dato'
    : NumberFormat.currency(
            locale: 'es_MX', symbol: 'MX\$ ', decimalDigits: decimals)
        .format(value);

class FuelScreen extends ConsumerStatefulWidget {
  const FuelScreen({super.key});
  @override
  ConsumerState<FuelScreen> createState() => _FuelScreenState();
}

class _FuelScreenState extends ConsumerState<FuelScreen> {
  int? _vehicleId;
  @override
  Widget build(BuildContext context) => AdaptivePageScaffold(
        title: 'Combustible',
        actions: [
          IconButton(
              tooltip: 'Actualizar',
              icon: const Icon(Icons.refresh),
              onPressed: () {
                ref.invalidate(fuelVehiclesProvider);
                if (_vehicleId != null) {
                  ref.invalidate(fuelHistoryProvider(_vehicleId!));
                }
              })
        ],
        child: ref.watch(fuelVehiclesProvider).when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (e, _) => LoadErrorView(
                  error: e,
                  onRetry: () => ref.invalidate(fuelVehiclesProvider)),
              data: (vehicles) {
                if (vehicles.isEmpty) {
                  return const Center(
                      child:
                          Text('No hay vehículos disponibles en el catálogo.'));
                }
                if (!vehicles.any((v) => v.id == _vehicleId)) {
                  _vehicleId = vehicles.first.id;
                }
                final selected = vehicles.firstWhere((v) => v.id == _vehicleId);
                final history = ref.watch(fuelHistoryProvider(selected.id));
                return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      AppSelect<int>(
                        value: selected.id,
                        isExpanded: true,
                        itemHeight: null,
                        decoration:
                            const InputDecoration(labelText: 'Vehículo'),
                        items: vehicles
                            .map((v) => DropdownMenuItem(
                                value: v.id, child: Text(v.label)))
                            .toList(),
                        onChanged: (id) => setState(() => _vehicleId = id),
                      ),
                      const SizedBox(height: 12),
                      AppButton(
                          label: 'Registrar carga',
                          icon: Icons.local_gas_station,
                          onPressed: () async {
                            final saved = await context.push<bool>('/fuel/new',
                                extra: selected);
                            if (saved == true && mounted) {
                              ref.invalidate(fuelHistoryProvider(selected.id));
                              ref.invalidate(fuelVehiclesProvider);
                            }
                          }),
                      const SizedBox(height: 12),
                      Text('Historial de cargas · ${history.total} registros'),
                      const SizedBox(height: 8),
                      Expanded(
                          child: ListView.separated(
                        key: ValueKey(selected.id),
                        itemCount: history.items.length + 1,
                        separatorBuilder: (_, __) => const SizedBox(height: 12),
                        itemBuilder: (context, index) {
                          if (index < history.items.length) {
                            return FuelEntryCard(entry: history.items[index]);
                          }
                          return Column(children: [
                            if (history.loading)
                              const Padding(
                                  padding: EdgeInsets.all(16),
                                  child: CircularProgressIndicator()),
                            if (!history.loading && history.error != null) ...[
                              Text(formatAppError(history.error!)),
                              TextButton(
                                  onPressed: () => ref
                                      .read(fuelHistoryProvider(selected.id)
                                          .notifier)
                                      .retry(),
                                  child: const Text('Reintentar')),
                            ],
                            if (!history.loading &&
                                history.error == null &&
                                history.items.isEmpty)
                              const Padding(
                                  padding: EdgeInsets.all(24),
                                  child: Text(
                                      'Sin cargas de combustible registradas.')),
                            if (!history.loading &&
                                history.error == null &&
                                history.hasMore)
                              AppButton(
                                  label: 'Cargar más',
                                  onPressed: () => ref
                                      .read(fuelHistoryProvider(selected.id)
                                          .notifier)
                                      .load()),
                          ]);
                        },
                      )),
                    ]);
              },
            ),
      );
}

class FuelEntryCard extends StatelessWidget {
  const FuelEntryCard({required this.entry, super.key});
  final FuelEntry entry;
  @override
  Widget build(BuildContext context) => AppCard(
          child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(children: [
            const Icon(Icons.local_gas_station_outlined, size: 22),
            const SizedBox(width: 10),
            Expanded(
                child: Text('Carga #${entry.id}',
                    style: Theme.of(context).textTheme.titleMedium)),
          ]),
          const SizedBox(height: 6),
          Text(entry.text('fecha_carga'),
              style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 12),
          Text(fuelMoney(entry.number('costo_total')),
              style: Theme.of(context)
                  .textTheme
                  .headlineSmall
                  ?.copyWith(fontWeight: FontWeight.w600)),
          const SizedBox(height: 12),
          Wrap(spacing: 8, runSpacing: 8, children: [
            Chip(label: Text('${entry.text('litros')} L')),
            Chip(label: Text(entry.text('tipo_combustible'))),
            Chip(
                label: Text(entry.data['tanque_lleno'] == null
                    ? 'Llenado sin dato'
                    : entry.fullTank
                        ? 'Tanque lleno'
                        : 'Carga parcial')),
          ]),
          const SizedBox(height: 12),
          DetailGrid(children: [
            DetailField(
                label: 'Kilometraje',
                value: entry.number('kilometraje') == null
                    ? 'Sin dato'
                    : '${entry.text('kilometraje')} km'),
            DetailField(
                label: 'Precio por litro',
                value:
                    fuelMoney(entry.number('precio_por_litro'), decimals: 4)),
          ]),
          if (entry.text('proveedor').isNotEmpty)
            DetailField(label: 'Proveedor', value: entry.text('proveedor')),
          if (entry.text('observaciones').isNotEmpty)
            DetailField(
                label: 'Observaciones', value: entry.text('observaciones')),
          if (entry.text('ticket_url').isNotEmpty)
            TextButton.icon(
                icon: const Icon(Icons.copy),
                label: const Text('Copiar comprobante'),
                onPressed: () async {
                  await Clipboard.setData(
                      ClipboardData(text: entry.text('ticket_url')));
                  if (context.mounted) {
                    ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
                        content: Text(
                            'Enlace copiado. Ábrelo en el navegador con Tailscale conectado.')));
                  }
                }),
        ],
      ));
}
