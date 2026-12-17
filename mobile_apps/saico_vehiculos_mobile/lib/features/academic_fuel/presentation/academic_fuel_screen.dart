import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../core/widgets/app_select.dart';
import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/network/network_error_formatter.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../data/academic_fuel_repository.dart';
import 'fuel_reference_cards.dart';
import 'regression_details.dart';

String academicError(Object error) => error is DioException &&
        error.response?.statusCode == 503
    ? 'El modelo académico no está disponible. Intenta nuevamente o consulta al administrador.'
    : formatAppError(error);

class AcademicFuelScreen extends ConsumerStatefulWidget {
  const AcademicFuelScreen({super.key});
  @override
  ConsumerState<AcademicFuelScreen> createState() => _AcademicFuelScreenState();
}

class _AcademicFuelScreenState extends ConsumerState<AcademicFuelScreen> {
  final _kilometers = TextEditingController();
  int? _vehicleId;
  bool _busy = false;
  String? _error;
  Map<String, dynamic>? _result;
  @override
  void dispose() {
    _kilometers.dispose();
    super.dispose();
  }

  void _changed() => setState(() {
        _result = null;
        _error = null;
      });
  Future<void> _calculate(AcademicModel model) async {
    if (_busy) return;
    final selected = model.vehicles.where((v) => v.id == _vehicleId);
    final error = selected.isEmpty
        ? 'Selecciona un vehículo.'
        : validateAcademicKm(_kilometers.text, selected.first);
    setState(() {
      _error = error;
      _result = null;
    });
    if (error != null) return;
    setState(() => _busy = true);
    try {
      final result = await ref.read(academicFuelRepositoryProvider).estimate(
          _vehicleId!,
          double.parse(_kilometers.text.trim().replaceAll(',', '.')));
      if (mounted) setState(() => _result = result);
    } catch (error) {
      if (mounted) setState(() => _error = academicError(error));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => AdaptivePageScaffold(
      title: 'Estimación de combustible',
      child: ref.watch(academicModelProvider).when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (error, _) => ListView(children: [
                Text(academicError(error)),
                TextButton(
                    onPressed: () => ref.invalidate(academicModelProvider),
                    child: const Text('Reintentar'))
              ]),
          data: (data) {
            final selected = _vehicleId == null
                ? null
                : data.vehicles.firstWhere((v) => v.id == _vehicleId);
            // Solo mostrar la gráfica/cálculo cuando el usuario ya calculó.
            // Así no aparece la gráfica del modelo por defecto al seleccionar vehículo.
            final calculation = _result?['modelo_calculo'] is Map
                ? Map<String, dynamic>.from(_result!['modelo_calculo'] as Map)
                : null;
            return ListView(children: [
              const Text(
                  'Elige el vehículo y escribe la distancia del recorrido. La gráfica muestra el costo según los kilómetros.'),
              const SizedBox(height: 12),
              AppCard(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                    Text('1. Vehículo',
                        style: Theme.of(context)
                            .textTheme
                            .labelLarge
                            ?.copyWith(fontWeight: FontWeight.w600)),
                    const SizedBox(height: 6),
                    AppSelect<int>(
                        value: _vehicleId,
                        isExpanded: true,
                        decoration: const InputDecoration(
                            labelText: 'Elige el vehículo',
                            suffixIcon: Tooltip(
                                message:
                                    'Selecciona el vehículo que realizará el recorrido',
                                child: Icon(Icons.info_outline))),
                        items: data.vehicles
                            .map((v) => DropdownMenuItem(
                                value: v.id,
                                child: Text(v.name,
                                    overflow: TextOverflow.ellipsis)))
                            .toList(),
                        onChanged: _busy
                            ? null
                            : (id) {
                                _vehicleId = id;
                                _changed();
                              }),
                    if (selected != null) ...[
                      const SizedBox(height: 6),
                      Text(
                          'Registros observados: '
                          '${_shortKm(selected.minKm)} a ${_shortKm(selected.maxKm)} km. '
                          'Puedes calcular cualquier distancia; fuera de ese intervalo el resultado es una extrapolación.',
                          style: Theme.of(context).textTheme.bodySmall),
                    ],
                    const SizedBox(height: 16),
                    Text('2. Distancia del viaje',
                        style: Theme.of(context)
                            .textTheme
                            .labelLarge
                            ?.copyWith(fontWeight: FontWeight.w600)),
                    const SizedBox(height: 6),
                    TextField(
                        controller: _kilometers,
                        enabled: !_busy,
                        keyboardType: const TextInputType.numberWithOptions(
                            decimal: true),
                        decoration: const InputDecoration(
                            labelText: 'Kilómetros del recorrido',
                            suffixText: 'km',
                            suffixIcon: Tooltip(
                                message:
                                    'Escribe los kilómetros que recorrerás, no el total del tablero',
                                child: Icon(Icons.info_outline))),
                        onChanged: (_) => _changed()),
                    const SizedBox(height: 16),
                    if (_error != null)
                      Padding(
                          padding: const EdgeInsets.only(bottom: 12),
                          child: Text(_error!,
                              style: TextStyle(
                                  color: Theme.of(context).colorScheme.error))),
                    AppButton(
                        label: _busy ? 'Calculando…' : 'Calcular estimación',
                        onPressed: _busy ? null : () => _calculate(data)),
                  ])),
              const SizedBox(height: 12),
              AppCard(
                  child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                    Text('Gráfica de costo por distancia',
                        style: Theme.of(context)
                            .textTheme
                            .titleMedium
                            ?.copyWith(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 4),
                    Text(selected == null
                        ? 'Elige un vehículo y escribe los kilómetros para calcular.'
                        : _result == null
                            ? 'Escribe los kilómetros y presiona "Calcular estimación" para ver la gráfica y los litros.'
                            : _result!['fuera_de_rango'] == true
                                ? 'El punto rojo muestra el costo estimado para tu recorrido (fuera del rango observado).'
                                : 'El punto rojo muestra el costo estimado para tu recorrido.'),
                    const SizedBox(height: 10),
                    if (selected == null)
                      const Padding(
                          padding: EdgeInsets.symmetric(vertical: 28),
                          child: Center(
                              child: Column(children: [
                            Icon(Icons.query_stats, size: 36),
                            SizedBox(height: 8),
                            Text('Aquí aparecerá la gráfica cuando calcules.'),
                          ])))
                    else if (calculation != null)
                      RegressionDetails(calculation: calculation)
                    else
                      const Padding(
                          padding: EdgeInsets.symmetric(vertical: 24),
                          child: Text(
                              'Ingresa los kilómetros y calcula para ver la gráfica de este vehículo.')),
                  ])),
              if (_result != null) ...[
                const SizedBox(height: 12),
                AppCard(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                      const Text('Costo estimado'),
                      Text(
                          '\$${fuelNumber(_result!['estimado_sintetico_mxn'])} MXN',
                          style: Theme.of(context).textTheme.headlineSmall),
                      Text(selected!.name),
                      Text('${fuelNumber(_result!['kilometros'])} km'),
                      const Text(
                          'Costo aproximado calculado según el vehículo y la distancia'),
                      if (_result!['fuera_de_rango'] == true)
                        Padding(
                            padding: const EdgeInsets.only(top: 6),
                            child: Text(
                                _result!['advertencia'] as String? ??
                                    'La distancia está fuera del rango observado: el resultado es una extrapolación.',
                                key: const Key('result-extrapolation'),
                                style:
                                    const TextStyle(color: AppColors.warning))),
                    ])),
                const SizedBox(height: 12),
                FuelReferenceCards(
                    history: _result!['historico'] as Map,
                    calculation: _result!['calculo'] as Map),
              ],
              const SizedBox(height: 12),
              Text(_result?['advertencia'] as String? ?? academicWarning,
                  style: Theme.of(context).textTheme.bodySmall),
              TextButton.icon(
                  onPressed: () => context.push('/academic-fuel/model'),
                  icon: const Icon(Icons.info_outline),
                  label: const Text('¿Cómo se calcula?')),
            ]);
          }));
}

String _shortKm(double value) => value == value.roundToDouble()
    ? '${value.round()}'
    : value.toStringAsFixed(1);
