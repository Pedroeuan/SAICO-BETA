import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/features/checklists/presentation/checklist_form_shell.dart';

void main() {
  for (final mode in ChecklistMode.values) {
    testWidgets('Checklist aggregates mileage, time and photos errors ($mode)',
        (tester) async {
      await tester.binding.setSurfaceSize(const Size(1100, 1400));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      var sends = 0;
      await tester.pumpWidget(MaterialApp(
          home: Scaffold(
              body: ChecklistFormShell(
        exitId: '1',
        mode: mode,
        title: 'Checklist',
        vehicleLabel: 'Unidad',
        driverName: 'Conductor',
        requestedByName: 'Solicitante',
        currentMileage: 100,
        referenceMileage: mode == ChecklistMode.arrival ? 100 : null,
        onSubmit: (_) async {
          sends++;
        },
      ))));
      await tester.pumpAndSettle();
      final mileage = find.byType(TextFormField).first;
      await tester.ensureVisible(mileage);
      await tester.enterText(mileage, '-1');
      if (mode == ChecklistMode.departure) {
        await tester.ensureVisible(find.text('Evidencias'));
        await tester.tap(find.text('Evidencias'));
        await tester.pumpAndSettle();
      }
      final save = find.text(mode == ChecklistMode.arrival
          ? 'Finalizar salida'
          : 'Guardar checklist');
      await tester.scrollUntilVisible(save, 300,
          scrollable: find.byType(Scrollable).first, maxScrolls: 30);
      await tester.tap(save);
      await tester.pumpAndSettle();
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(
          find.text('• El kilometraje no puede ser negativo.'), findsOneWidget);
      expect(find.text('• Selecciona la fecha y hora real.'), findsOneWidget);
      expect(
          find.text('• Debes adjuntar exactamente 3 evidencias fotográficas.'),
          findsOneWidget);
      expect(sends, 0);
      await tester.tap(find.text('Entendido'));
      await tester.pumpAndSettle();
      expect(
          tester
              .widget<TextFormField>(find.byType(TextFormField).first)
              .controller!
              .text,
          '-1');
      expect(tester.takeException(), isNull);
    });
  }
}
