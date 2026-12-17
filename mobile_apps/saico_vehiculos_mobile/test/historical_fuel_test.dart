import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/features/fuel/data/fuel_models.dart';
import 'package:saico_vehiculos_mobile/features/fuel/presentation/fuel_screen.dart';

void main() {
  testWidgets(
      'Historical unknown odometer and tank status are not converted to zero or partial fill',
      (tester) async {
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: SingleChildScrollView(
                child: FuelEntryCard(
                    entry: FuelEntry({
      'id': 11,
      'fecha_carga': '2026-01-10',
      'kilometraje': null,
      'litros': '20.000',
      'costo_total': '500.00',
      'precio_por_litro': '23.0000',
      'tipo_combustible': 'magna',
      'tanque_lleno': null,
    }))))));
    expect(find.text('Sin dato'), findsOneWidget);
    expect(find.text('Llenado sin dato'), findsOneWidget);
    expect(find.text('0 km'), findsNothing);
    expect(find.text('Carga parcial'), findsNothing);
    expect(find.textContaining('500.00'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
