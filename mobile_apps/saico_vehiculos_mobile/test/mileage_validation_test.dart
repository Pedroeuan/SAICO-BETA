import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/features/checklists/data/mileage_validation.dart';

void main() {
  test('Departure rejects empty, invalid, negative and decreasing readings',
      () {
    for (final text in ['', '-1', '99', '1.5', 'abc']) {
      expect(validateMileage(text, arrival: false, currentMileage: 100),
          isNotNull);
    }
    for (final text in ['100', '101']) {
      expect(
          validateMileage(text, arrival: false, currentMileage: 100), isNull);
    }
  });
  test('Arrival must exceed departure', () {
    for (final text in ['', '-1', '99', '100', '2.5', 'abc']) {
      expect(
          validateMileage(text,
              arrival: true, currentMileage: 100, departureMileage: 100),
          isNotNull);
    }
    expect(
        validateMileage('101',
            arrival: true, currentMileage: 100, departureMileage: 100),
        isNull);
  });
}
