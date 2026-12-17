String? validateMileage(String? value,
    {required bool arrival,
    required int currentMileage,
    int? departureMileage}) {
  if (value == null || value.trim().isEmpty) return 'Ingresa el kilometraje.';
  final text = value.trim();
  if (!RegExp(r'^-?\d+$').hasMatch(text)) {
    return 'Ingresa un kilometraje entero válido.';
  }
  final mileage = int.tryParse(text);
  if (mileage == null) return 'Ingresa un kilometraje entero válido.';
  if (mileage < 0) return 'El kilometraje no puede ser negativo.';
  if (!arrival && mileage < currentMileage) {
    return 'El kilometraje de salida no puede ser menor a $currentMileage km.';
  }
  if (arrival && departureMileage != null && mileage <= departureMileage) {
    return 'El kilometraje final debe ser mayor a $departureMileage km.';
  }
  return null;
}
