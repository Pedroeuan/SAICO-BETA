Map<String, String> validateVehicleRequest(
    {required int? vehicleId,
    required int? driverId,
    required int? requesterId,
    required DateTime departureAt,
    required String reason,
    DateTime? now}) {
  final errors = <String, String>{};
  if (vehicleId == null) errors['vehiculo_id'] = 'Selecciona un vehículo.';
  if (driverId == null) errors['chofer_id'] = 'Selecciona un chofer.';
  if (requesterId == null) {
    errors['solicitado_por'] = 'Selecciona un solicitante.';
  }
  if (departureAt.isBefore(now ?? DateTime.now())) {
    errors['fecha_salida'] =
        'Indica una fecha y hora válidas, no anteriores a la actual.';
  }
  if (reason.trim().isEmpty) {
    errors['motivo'] = 'Escribe el motivo de la salida.';
  } else if (reason.trim().length > 255) {
    errors['motivo'] = 'El motivo no puede superar 255 caracteres.';
  }
  return errors;
}
