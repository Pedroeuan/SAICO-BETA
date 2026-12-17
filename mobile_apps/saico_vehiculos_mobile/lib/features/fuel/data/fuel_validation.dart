import 'fuel_models.dart';

Map<String, String> validateFuel(FuelDraft draft) {
  final errors = <String, String>{};
  final date = DateTime.tryParse(draft.date);
  if (date == null ||
      !RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(draft.date) ||
      '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}' !=
          draft.date) {
    errors['fecha_carga'] = 'Indica una fecha de carga válida.';
  }
  final km = int.tryParse(draft.mileage.trim());
  if (!RegExp(r'^\d+$').hasMatch(draft.mileage.trim()) ||
      km == null ||
      km < 0) {
    errors['kilometraje'] = 'Indica un kilometraje entero no negativo.';
  }
  final liters = double.tryParse(FuelDraft.decimal(draft.liters));
  if (liters == null ||
      !liters.isFinite ||
      liters <= 0 ||
      liters > 999999.999) {
    errors['litros'] =
        'Los litros deben ser mayores a cero y no superar 999999.999.';
  }
  final cost = double.tryParse(FuelDraft.decimal(draft.cost));
  if (cost == null || !cost.isFinite || cost < 0 || cost > 99999999.99) {
    errors['costo_total'] = 'Indica un costo entre 0 y 99999999.99.';
  }
  if (draft.price != null && draft.price! > 999999.9999) {
    errors['precio_por_litro'] =
        'El precio por litro supera el máximo permitido.';
  }
  if (!['magna', 'premium', 'diesel', 'otro'].contains(draft.type)) {
    errors['tipo_combustible'] = 'Selecciona el tipo de combustible.';
  }
  if (draft.supplier.trim().length > 150) {
    errors['proveedor'] = 'El proveedor no puede superar 150 caracteres.';
  }
  if (draft.observations.trim().length > 1000) {
    errors['observaciones'] =
        'Las observaciones no pueden superar 1000 caracteres.';
  }
  if (draft.ticket != null) {
    if (!draft.ticket!.existsSync() ||
        draft.ticket!.lengthSync() > 10 * 1024 * 1024 ||
        !RegExp(r'\.(pdf|jpg|jpeg|png)$', caseSensitive: false)
            .hasMatch(draft.ticket!.path)) {
      errors['ticket_url'] =
          'Adjunta un comprobante PDF, JPG o PNG de hasta 10 MB.';
    }
  }
  return errors;
}
