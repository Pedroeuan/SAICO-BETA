import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/core/widgets/app_select.dart';

void main() {
  testWidgets('Search sheet scrolls with landscape keyboard and large text',
      (tester) async {
    await tester.binding.setSurfaceSize(const Size(800, 393));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    addTearDown(tester.view.resetViewInsets);
    int? selected;
    await tester.pumpWidget(MaterialApp(
        builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context)
                .copyWith(textScaler: const TextScaler.linear(1.8)),
            child: child!),
        home: Scaffold(
            body: AppSelect<int>(
                decoration: const InputDecoration(labelText: 'Vehículo'),
                items: List.generate(
                    15,
                    (i) => DropdownMenuItem(
                        value: i, child: Text('Unidad $i - Detalle completo'))),
                onChanged: (id) => selected = id))));
    await tester.tap(find.byType(AppSelect<int>));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'Unidad 5');
    tester.view.viewInsets = const FakeViewPadding(bottom: 180);
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
        find.byKey(const ValueKey('select-option-5')), 70,
        scrollable: find.byType(Scrollable).first);
    await tester.tap(find.byKey(const ValueKey('select-option-5')));
    await tester.pumpAndSettle();
    expect(selected, 5);
    expect(tester.takeException(), isNull);
  });
  for (final size in [
    const Size(320, 640),
    const Size(393, 850),
    const Size(800, 1100)
  ]) {
    for (final scale in [1.0, 1.8]) {
      testWidgets('Select adapts $size text=$scale, long labels and keyboard',
          (tester) async {
        await tester.binding.setSurfaceSize(size);
        addTearDown(() => tester.binding.setSurfaceSize(null));
        final form = GlobalKey<FormState>();
        int? selected;
        await tester.pumpWidget(MaterialApp(
            home: MediaQuery(
                data: MediaQueryData(
                    size: size,
                    textScaler: TextScaler.linear(scale),
                    viewInsets: const EdgeInsets.only(bottom: 250)),
                child: Scaffold(
                    body: SafeArea(
                        child: SingleChildScrollView(
                            child: Padding(
                                padding: const EdgeInsets.all(16),
                                child: Form(
                                    key: form,
                                    child: StatefulBuilder(
                                        builder: (context, setState) =>
                                            AppSelect<int>(
                                              value: selected,
                                              decoration: const InputDecoration(
                                                  labelText: 'Vehículo'),
                                              validator: (id) => id == null
                                                  ? 'Selecciona un vehículo.'
                                                  : null,
                                              items: const [
                                                DropdownMenuItem(
                                                    value: 17,
                                                    child: Text(
                                                        'Unidad con nombre muy extenso que no debe desbordar el campo de selección'))
                                              ],
                                              onChanged: (id) =>
                                                  setState(() => selected = id),
                                            ))))))))));
        expect(form.currentState!.validate(), false);
        await tester.pumpAndSettle();
        expect(find.text('Selecciona un vehículo.'), findsOneWidget);
        await tester.tap(find.byType(AppSelect<int>));
        await tester.pumpAndSettle();
        await tester.tap(find
            .text(
                'Unidad con nombre muy extenso que no debe desbordar el campo de selección')
            .last);
        await tester.pumpAndSettle();
        expect(selected, 17);
        expect(form.currentState!.validate(), true);
        expect(tester.takeException(), isNull);
      });
    }
  }

  testWidgets('Searchable sheet filters options and preserves actual API ID',
      (tester) async {
    int? selected;
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: AppSelect<int>(
      decoration: const InputDecoration(labelText: 'Chofer'),
      items: List.generate(
          30,
          (i) => DropdownMenuItem(
              value: 100 + i, child: Text('Usuario $i nombre completo'))),
      onChanged: (id) => selected = id,
    ))));
    await tester.tap(find.byTooltip('Buscar opciones'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'Usuario 23');
    await tester.pumpAndSettle();
    await tester.tap(find.text('Usuario 23 nombre completo').last);
    await tester.pumpAndSettle();
    expect(selected, 123);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Nullable option retains analytics all-vehicles semantics',
      (tester) async {
    int? selected = 7;
    await tester.pumpWidget(MaterialApp(
        home: Scaffold(
            body: AppSelect<int>(
      value: 7,
      hint: const Text('Todos'),
      items: const [
        DropdownMenuItem(value: null, child: Text('Todos')),
        DropdownMenuItem(value: 7, child: Text('Unidad'))
      ],
      onChanged: (id) => selected = id,
    ))));
    await tester.tap(find.byType(AppSelect<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Todos').last);
    await tester.pumpAndSettle();
    expect(selected, isNull);
  });
}
