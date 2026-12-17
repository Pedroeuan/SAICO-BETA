import 'dart:io';
import 'dart:math';

class FuelVehicle {
  const FuelVehicle(this.id, this.label, this.mileage);
  final int id;
  final String label;
  final int mileage;
  factory FuelVehicle.fromJson(Map<String, dynamic> json) => FuelVehicle(
        int.parse('${json['id']}'),
        '${json['placa']} - ${json['marca']} ${json['modelo']}',
        int.tryParse('${json['kilometraje_actual']}') ?? 0,
      );
}

class FuelEntry {
  FuelEntry(this.data);
  final Map<String, dynamic> data;
  int get id => int.parse('${data['id']}');
  String text(String key) => data[key]?.toString() ?? '';
  double? number(String key) => double.tryParse(text(key));
  bool get fullTank =>
      data['tanque_lleno'] == true || data['tanque_lleno'] == 1;
}

class FuelPage {
  const FuelPage(this.items, this.page, this.lastPage, this.total);
  final List<FuelEntry> items;
  final int page, lastPage, total;
  factory FuelPage.fromJson(Map<String, dynamic> json) {
    final meta = json['meta'] as Map;
    return FuelPage(
        (json['data'] as List)
            .map((e) => FuelEntry(Map<String, dynamic>.from(e as Map)))
            .toList(),
        int.parse('${meta['current_page']}'),
        int.parse('${meta['last_page']}'),
        int.parse('${meta['total']}'));
  }
}

class FuelDraft {
  const FuelDraft(
      {required this.date,
      required this.mileage,
      required this.liters,
      required this.cost,
      required this.type,
      this.supplier = '',
      this.fullTank = false,
      this.observations = '',
      this.ticket});
  final String date, mileage, liters, cost, type, supplier, observations;
  final bool fullTank;
  final File? ticket;
  static String decimal(String value) => value.trim().replaceAll(',', '.');
  double? get price {
    final l = double.tryParse(decimal(liters));
    final c = double.tryParse(decimal(cost));
    return l != null && c != null && l > 0 && l.isFinite && c.isFinite
        ? c / l
        : null;
  }

  Map<String, Object> toMap() => {
        'fecha_carga': date,
        'kilometraje': mileage.trim(),
        'litros': decimal(liters),
        'costo_total': decimal(cost),
        'tipo_combustible': type,
        'proveedor': supplier.trim(),
        'tanque_lleno': fullTank ? '1' : '0',
        'observaciones': observations.trim(),
      };
}

String newFuelSubmissionKey() {
  final random = Random.secure();
  final bytes = List.generate(16, (_) => random.nextInt(256));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  final hex = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
}
