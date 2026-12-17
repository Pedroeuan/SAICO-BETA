import 'dart:math' as math;
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_select.dart';
import '../../../core/theme/app_colors.dart';
import '../data/academic_fuel_repository.dart';
import 'academic_fuel_screen.dart';
import 'fuel_reference_cards.dart';

class FuelInsightsScreen extends ConsumerStatefulWidget {
  const FuelInsightsScreen({super.key, this.initialTab = 0});
  final int initialTab;
  @override
  ConsumerState<FuelInsightsScreen> createState() => _FuelInsightsScreenState();
}

class _FuelInsightsScreenState extends ConsumerState<FuelInsightsScreen> {
  int? _first, _second;
  final _km = TextEditingController();
  Map<String, dynamic>? _comparison, _history, _evaluation;
  bool _busy = false;
  String? _error;
  @override
  void dispose() {
    _km.dispose();
    super.dispose();
  }

  void _reset() => setState(() {
        _comparison = null;
        _history = null;
        _error = null;
      });
  Future<void> _run(Future<void> Function() action) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
    } catch (e) {
      if (mounted) setState(() => _error = academicError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _select(AcademicModel model, bool second) => AppSelect<int>(
      value: second ? _second : _first,
      isExpanded: true,
      decoration:
          InputDecoration(labelText: second ? 'Segundo vehículo' : 'Vehículo'),
      items: model.vehicles
          .map((v) => DropdownMenuItem(
              value: v.id,
              child: Text(v.name, overflow: TextOverflow.ellipsis)))
          .toList(),
      onChanged: _busy
          ? null
          : (id) {
              if (second) {
                _second = id;
              } else {
                _first = id;
              }
              _reset();
            });
  @override
  Widget build(BuildContext context) => DefaultTabController(
      length: 3,
      initialIndex: widget.initialTab.clamp(0, 2),
      child: AdaptivePageScaffold(
          title: 'Consulta de combustible',
          child: Column(children: [
            const TabBar(isScrollable: true, tabs: [
              Tab(text: 'Comparar vehículos'),
              Tab(text: 'Rendimiento histórico'),
              Tab(text: 'Estimado vs. registrado')
            ]),
            if (_busy) const LinearProgressIndicator(),
            if (_error != null)
              Padding(
                  padding: const EdgeInsets.all(8),
                  child: Text(_error!,
                      style: TextStyle(
                          color: Theme.of(context).colorScheme.error))),
            Expanded(
                child: ref.watch(academicModelProvider).when(
                    loading: () =>
                        const Center(child: CircularProgressIndicator()),
                    error: (e, _) => Center(child: Text(academicError(e))),
                    data: (model) => TabBarView(children: [
                          ListView(
                              key: const Key('fuel-compare-list'),
                              padding: const EdgeInsets.symmetric(vertical: 12),
                              children: [
                                _select(model, false),
                                const SizedBox(height: 12),
                                _select(model, true),
                                const SizedBox(height: 12),
                                TextField(
                                    controller: _km,
                                    enabled: !_busy,
                                    onChanged: (_) => _reset(),
                                    keyboardType:
                                        const TextInputType.numberWithOptions(
                                            decimal: true),
                                    decoration: const InputDecoration(
                                        labelText: 'Distancia común (km)')),
                                if (_first != null && _second != null)
                                  Padding(
                                      padding: const EdgeInsets.symmetric(
                                          vertical: 12),
                                      child: Builder(builder: (_) {
                                        final a = model.vehicles.firstWhere(
                                                (v) => v.id == _first),
                                            b = model.vehicles.firstWhere(
                                                (v) => v.id == _second);
                                        return Text(
                                            'Entrenamiento: ${a.name} ${a.minKm.toInt()}–${a.maxKm.toInt()} km · '
                                            '${b.name} ${b.minKm.toInt()}–${b.maxKm.toInt()} km. '
                                            'Puedes comparar cualquier distancia; fuera de esos rangos es extrapolación.',
                                            style: Theme.of(context)
                                                .textTheme
                                                .bodySmall);
                                      })),
                                AppButton(
                                    label: 'Comparar estimaciones',
                                    onPressed: _busy
                                        ? null
                                        : () {
                                            if (_first == null ||
                                                _second == null ||
                                                _first == _second) {
                                              setState(() => _error =
                                                  'Selecciona dos vehículos diferentes.');
                                              return;
                                            }
                                            for (final id in [
                                              _first,
                                              _second
                                            ]) {
                                              final error = validateAcademicKm(
                                                  _km.text,
                                                  model.vehicles.firstWhere(
                                                      (v) => v.id == id));
                                              if (error != null) {
                                                setState(() => _error = error);
                                                return;
                                              }
                                            }
                                            _run(() async {
                                              final result = await ref
                                                  .read(
                                                      academicFuelRepositoryProvider)
                                                  .compare(
                                                      _first!,
                                                      _second!,
                                                      double.parse(_km.text
                                                          .replaceAll(
                                                              ',', '.')));
                                              if (mounted) {
                                                setState(
                                                    () => _comparison = result);
                                              }
                                            });
                                          }),
                                if (_comparison != null) ...[
                                  const SizedBox(height: 12),
                                  Text('${_comparison!['nota']}'),
                                  if (_comparison!['extrapolacion'] == true)
                                    const Padding(
                                        padding: EdgeInsets.only(top: 6),
                                        child: Text(
                                            'Distancia fuera del rango de entrenamiento: comparación por extrapolación.',
                                            key: Key('compare-extrapolation'),
                                            style: TextStyle(
                                                color: AppColors.warning))),
                                  for (final v
                                      in _comparison!['vehiculos'] as List)
                                    Padding(
                                        padding: const EdgeInsets.only(top: 12),
                                        child: AppCard(
                                            child: Column(
                                                crossAxisAlignment:
                                                    CrossAxisAlignment.stretch,
                                                children: [
                                              Text('${v['nombre']}',
                                                  style: Theme.of(context)
                                                      .textTheme
                                                      .titleMedium),
                                              Text(
                                                  '${fuelNumber(_comparison!['kilometros'])} km · \$${fuelNumber(v['prediccion']['estimado_sintetico_mxn'])} MXN'),
                                              if (v['combustible_escenario'] !=
                                                  null)
                                                Text(
                                                    'Combustible supuesto del modelo: ${v['combustible_escenario']} · no verificado'),
                                              FuelReferenceCards(
                                                  history:
                                                      v['historico'] as Map,
                                                  calculation:
                                                      v['calculo'] as Map),
                                            ]))),
                                  const SizedBox(height: 12),
                                  Text(
                                      'Diferencia del modelo: \$${fuelNumber(_comparison!['diferencia_mxn'])} MXN'),
                                  if (_comparison!['comparables_modelo'] ==
                                      true)
                                    Text(_lowerCost(_comparison!)),
                                  const Text(
                                      'Un menor importe estimado no significa mayor eficiencia real.'),
                                ],
                              ]),
                          ListView(
                              key: const Key('fuel-history-list'),
                              padding: const EdgeInsets.symmetric(vertical: 12),
                              children: [
                                _select(model, false),
                                const SizedBox(height: 12),
                                AppButton(
                                    label: 'Consultar rendimiento',
                                    onPressed: _busy
                                        ? null
                                        : () {
                                            if (_first == null) {
                                              setState(() => _error =
                                                  'Selecciona un vehículo.');
                                              return;
                                            }
                                            _run(() async {
                                              final result = await ref
                                                  .read(
                                                      academicFuelRepositoryProvider)
                                                  .history(_first!);
                                              if (mounted) {
                                                setState(
                                                    () => _history = result);
                                              }
                                            });
                                          }),
                                if (_history != null) ...[
                                  const SizedBox(height: 12),
                                  Text('${_history!['nombre']}'),
                                  FuelReferenceCards(history: _history!)
                                ],
                              ]),
                          ListView(
                              key: const Key('fuel-evaluation-list'),
                              padding: const EdgeInsets.symmetric(vertical: 12),
                              children: [
                                const Text(
                                    'Se compara un recorrido solo cuando su gasto observado tiene una correspondencia verificada.'),
                                const SizedBox(height: 12),
                                AppButton(
                                    label: 'Consultar evaluación',
                                    onPressed: _busy
                                        ? null
                                        : () => _run(() async {
                                              final result = await ref
                                                  .read(
                                                      academicFuelRepositoryProvider)
                                                  .evaluation();
                                              if (mounted) {
                                                setState(
                                                    () => _evaluation = result);
                                              }
                                            })),
                                if (_evaluation != null) ...[
                                  const SizedBox(height: 12),
                                  AppCard(
                                      child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          children: [
                                        Text('Comparación histórica',
                                            style: Theme.of(context)
                                                .textTheme
                                                .titleMedium),
                                        Text(
                                            '${_evaluation!['historico']['motivo']}'),
                                        const Text(
                                            'Sin observaciones comparables: no se calculan errores históricos.'),
                                      ])),
                                  ExpansionTile(
                                      title: const Text(
                                          'Evaluación original del modelo'),
                                      subtitle: const Text(
                                          'Métricas del ajuste'),
                                      children: [
                                        Text(
                                            '${_evaluation!['sintetico']['nota']}'),
                                        EvaluationColumns(
                                            rows:
                                                List<Map<String, dynamic>>.from(
                                                    _evaluation!['sintetico']
                                                        ['registros'] as List)),
                                      ]),
                                ],
                              ]),
                        ]))),
          ])));
  String _lowerCost(Map data) {
    final rows = data['vehiculos'] as List;
    final a = rows[0]['prediccion']['estimado_sintetico_mxn'] as num;
    final b = rows[1]['prediccion']['estimado_sintetico_mxn'] as num;
    return a == b
        ? 'El modelo estima el mismo costo.'
        : 'Menor costo bajo estos supuestos: ${rows[a < b ? 0 : 1]['nombre']}';
  }
}

class EvaluationColumns extends StatefulWidget {
  const EvaluationColumns({super.key, required this.rows});
  final List<Map<String, dynamic>> rows;
  @override
  State<EvaluationColumns> createState() => _EvaluationColumnsState();
}

class _EvaluationColumnsState extends State<EvaluationColumns> {
  int _index = 0;
  @override
  Widget build(BuildContext context) {
    if (widget.rows.isEmpty) {
      return const Text('Sin observaciones para graficar.');
    }
    final index = _index.clamp(0, widget.rows.length - 1);
    final row = widget.rows[index];
    final peak = math.max((row['estimado_mxn'] as num).toDouble(),
        (row['observado_mxn'] as num).toDouble());
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        IconButton(
            tooltip: 'Observación anterior',
            onPressed:
                index == 0 ? null : () => setState(() => _index = index - 1),
            icon: const Icon(Icons.chevron_left)),
        Expanded(
            child: Text(
                '${index + 1} de ${widget.rows.length} · ${row['vehiculo']}')),
        IconButton(
            tooltip: 'Observación siguiente',
            onPressed: index == widget.rows.length - 1
                ? null
                : () => setState(() => _index = index + 1),
            icon: const Icon(Icons.chevron_right))
      ]),
      Text('${row['fecha']} · ${fuelNumber(row['kilometros'])} km'),
      const Text('MXN · escala por observación'),
      SizedBox(
          height: 160,
          child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: [
                for (final key in ['estimado_mxn', 'observado_mxn'])
                  Semantics(
                      label: '$key: ${row[key]} MXN',
                      child: Container(
                          width: 48,
                          height: peak > 0
                              ? 150 * ((row[key] as num) / peak).clamp(0, 1)
                              : 0,
                          color: key == 'estimado_mxn'
                              ? AppColors.primary
                              : AppColors.accentRed)),
              ])),
      const SizedBox(height: 8),
      Text('Azul · Estimado: \$${fuelNumber(row['estimado_mxn'])} MXN'),
      Text(
          'Rojo · Valor observado: \$${fuelNumber(row['observado_mxn'])} MXN'),
      Text(
          'Diferencia (estimado − observado): \$${fuelNumber(row['diferencia_mxn'])} MXN'),
    ]);
  }
}
