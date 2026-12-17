import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/widgets/load_error_view.dart';
import '../../../core/widgets/detail_widgets.dart';
import '../../../core/widgets/evidence_gallery.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../core/widgets/empty_state_widget.dart';
import '../../vehicle_requests/data/vehicle_request_repository.dart';

class ChecklistDetailScreen extends ConsumerWidget {
  const ChecklistDetailScreen(
      {required this.exitId, required this.type, super.key});
  final String exitId;
  final String type;
  bool get _isDeparture => type == 'salida';
  String _normalize(String value) => value.replaceAll('_', ' ');

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final detailState = ref.watch(exitDetailProvider(exitId));
    return AdaptivePageScaffold(
        title: _isDeparture ? 'Detalle de salida' : 'Detalle de entrada',
        child: detailState.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (error, _) => LoadErrorView(
              error: error,
              onRetry: () => ref.invalidate(exitDetailProvider(exitId))),
          data: (detail) {
            final exit = detail.exit;
            final checklist =
                _isDeparture ? exit.departureChecklist : exit.arrivalChecklist;
            if (checklist == null || exit.vehicle == null) {
              return const EmptyStateWidget(
                  title: 'Checklist no disponible',
                  message: 'No se pudo cargar este registro.');
            }
            final c = checklist.condition;
            final sections = <Widget>[
              SectionCard(
                  title: 'Registro',
                  icon: Icons.assignment_outlined,
                  children: [
                    Wrap(
                        spacing: 12,
                        runSpacing: 8,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          Text(exit.folio,
                              style: Theme.of(context).textTheme.titleMedium),
                          StatusBadge(label: exit.status),
                        ]),
                    const SizedBox(height: 16),
                    DetailField(
                        label: 'Vehículo',
                        value: exit.vehicle?.displayLabel ?? exit.vehicleLabel,
                        emphasized: true),
                    if (exit.departureAtLabel != null &&
                        exit.departureAtLabel!.isNotEmpty)
                      DetailField(
                          label: 'Fecha de salida',
                          value: exit.departureAtLabel!),
                    if ((exit.reason ?? '').isNotEmpty)
                      DetailField(label: 'Motivo', value: exit.reason!),
                  ]),
              SectionCard(
                  title: 'Responsables',
                  icon: Icons.people_outline,
                  children: [
                    DetailGrid(children: [
                      DetailField(label: 'Chofer', value: exit.driverName),
                      DetailField(
                          label: 'Solicitante', value: exit.requestedByName)
                    ]),
                  ]),
              SectionCard(
                  title: 'Lecturas registradas',
                  icon: Icons.speed_outlined,
                  children: [
                    DetailGrid(children: [
                      DetailField(
                          label: 'Kilometraje',
                          value: '${c.mileage} km',
                          emphasized: true),
                      DetailField(
                          label: 'Nivel de gasolina', value: c.fuelLevel)
                    ]),
                  ]),
              SectionCard(
                  title: 'Fluidos',
                  icon: Icons.water_drop_outlined,
                  children: [
                    DetailGrid(children: [
                      DetailField(
                          label: 'Limpiaparabrisas',
                          value: _normalize(c.windshieldWasherFluid)),
                      DetailField(
                          label: 'Aceite', value: _normalize(c.oilLevel)),
                      DetailField(
                          label: 'Anticongelante',
                          value: _normalize(c.coolantLevel)),
                      DetailField(
                          label: 'Líquido de frenos',
                          value: _normalize(c.brakeFluidLevel)),
                    ]),
                  ]),
              SectionCard(
                  title: 'Llantas y limpieza',
                  icon: Icons.tire_repair_outlined,
                  children: [
                    DetailGrid(children: [
                      DetailField(
                          label: 'Estado de llantas',
                          value: _normalize(c.tireCondition)),
                      DetailField(
                          label: 'Delantera izquierda',
                          value: _normalize(c.frontLeftTirePressure)),
                      DetailField(
                          label: 'Delantera derecha',
                          value: _normalize(c.frontRightTirePressure)),
                      DetailField(
                          label: 'Trasera izquierda',
                          value: _normalize(c.rearLeftTirePressure)),
                      DetailField(
                          label: 'Trasera derecha',
                          value: _normalize(c.rearRightTirePressure)),
                      DetailField(
                          label: 'Limpieza exterior',
                          value: c.cleanedExterior ? 'Sí' : 'No'),
                      DetailField(
                          label: 'Limpieza interior',
                          value: c.cleanedInterior ? 'Sí' : 'No'),
                    ]),
                  ]),
              SectionCard(
                  title: 'Observaciones',
                  icon: Icons.notes_outlined,
                  children: [
                    SelectableText((c.observations ?? '').trim().isEmpty
                        ? 'N/A'
                        : c.observations!),
                  ]),
              if (_isDeparture && checklist.tools.isNotEmpty)
                SectionCard(
                    title: 'Herramientas',
                    icon: Icons.build_outlined,
                    children: [
                      Wrap(spacing: 8, runSpacing: 8, children: [
                        for (final tool in checklist.tools)
                          _Availability(
                              label: _normalize(tool.tool),
                              available: tool.available)
                      ]),
                    ]),
              if (_isDeparture && checklist.documents.isNotEmpty)
                SectionCard(
                    title: 'Documentos',
                    icon: Icons.folder_outlined,
                    children: [
                      Wrap(spacing: 8, runSpacing: 8, children: [
                        for (final doc in checklist.documents)
                          _Availability(
                              label: _normalize(doc.document),
                              available: doc.isValid)
                      ]),
                    ]),
              SectionCard(
                  title: 'Evidencias · ${checklist.evidenceUrls.length}',
                  icon: Icons.photo_library_outlined,
                  children: [EvidenceGallery(urls: checklist.evidenceUrls)]),
            ];
            return ListView.separated(
                itemCount: sections.length,
                separatorBuilder: (_, __) => const SizedBox(height: 14),
                itemBuilder: (_, i) => sections[i]);
          },
        ));
  }
}

class _Availability extends StatelessWidget {
  const _Availability({required this.label, required this.available});
  final String label;
  final bool available;
  @override
  Widget build(BuildContext context) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
          color: Theme.of(context)
              .colorScheme
              .surfaceContainerHighest
              .withOpacity(.3),
          borderRadius: BorderRadius.circular(12)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(
            available
                ? Icons.check_circle_outline
                : Icons.remove_circle_outline,
            size: 18,
            color:
                available ? const Color(0xFF177448) : const Color(0xFFD64545)),
        const SizedBox(width: 8),
        Flexible(child: Text('$label · ${available ? 'Sí' : 'No'}')),
      ]));
}
