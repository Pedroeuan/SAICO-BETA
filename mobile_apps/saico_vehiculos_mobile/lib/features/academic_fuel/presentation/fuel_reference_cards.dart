import 'package:flutter/material.dart';
import '../../../core/widgets/app_card.dart';

String fuelNumber(dynamic value, {int decimals = 2}) =>
    value is num && value.isFinite
        ? value.toStringAsFixed(decimals)
        : 'No disponible';

class FuelReferenceCards extends StatelessWidget {
  const FuelReferenceCards(
      {super.key, required this.history, this.calculation});
  final Map history;
  final Map? calculation;
  @override
  Widget build(BuildContext context) {
    final performance = history['rendimiento'] as Map;
    final price = history['precio'] as Map?;
    final simulated = performance['simulado'] == true;
    final liters = calculation?['litros'];
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      AppCard(
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('Litros estimados',
            style: Theme.of(context).textTheme.titleMedium),
        if (liters == null)
          const Text('Rendimiento no disponible')
        else ...[
          Text('${fuelNumber(liters)} L',
              style: Theme.of(context).textTheme.headlineSmall),
          if (calculation?['kilometros'] != null)
            Text(
                'para ${fuelNumber(calculation!['kilometros'], decimals: 0)} km recorridos'),
          if (calculation?['rendimiento_km_l'] != null)
            Text(simulated
                ? 'Consumo usado: ${fuelNumber(calculation!['rendimiento_km_l'])} km/L'
                : 'Consumo usado: ${fuelNumber(calculation!['rendimiento_km_l'])} km/L · ${performance['origen']}'),
        ],
        if (!simulated && performance['motivo'] != null)
          Text('${performance['motivo']}'),
      ])),
      const SizedBox(height: 12),
      AppCard(
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text('Presupuesto por litros',
            style: Theme.of(context).textTheme.titleMedium),
        Text(calculation?['presupuesto_mxn'] == null
            ? 'No disponible'
            : '\$${fuelNumber(calculation!['presupuesto_mxn'])} MXN'),
        if (price != null) ...[
          Text(
              'Precio histórico: \$${fuelNumber(price['mxn_l'], decimals: 4)} MXN/L'),
          Text('${price['fecha']} · ${price['combustible']}'),
          const Text('No es una cotización actual.'),
        ] else
          Text('${history['motivo_precio']}'),
        const Text(
            'Litros × precio histórico. Método distinto de la regresión; no se suman.'),
      ])),
      const SizedBox(height: 12),
      AppCard(
          child: ExpansionTile(
              title: const Text('Rendimiento del vehículo'),
              children: [
            Text(
                '${history['registros']} cargas · ${performance['intervalos']} intervalos válidos'),
            Text(
                '${history['sin_odometro']} sin odómetro · ${history['sin_tanque']} sin estado de tanque'),
            if (performance['km_l'] != null) ...[
              Text(simulated
                  ? 'Consumo del vehículo: ${fuelNumber(performance['km_l'])} km/L'
                  : 'Balance calculado: ${fuelNumber(performance['km_l'])} km/L'),
              if (performance['desde'] != null && performance['hasta'] != null)
                Text('${performance['desde']} – ${performance['hasta']}'),
              if (!simulated && performance['hasta'] != null)
                Text('Última información utilizada: ${performance['hasta']}'),
              if (!simulated)
                for (final interval in performance['tendencia'] as List)
                  Text(
                      '${interval['desde']} – ${interval['hasta']}: ${fuelNumber(interval['km_l'])} km/L'),
            ] else
              const Text(
                  'No se deduce consumo de una carga aislada ni de niveles del checklist.'),
          ])),
    ]);
  }
}
