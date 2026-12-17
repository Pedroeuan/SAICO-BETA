import 'package:dio/dio.dart';

Map<String, String> validationFieldErrors(Object error) {
  if (error is! DioException || error.response?.statusCode != 422) return {};
  final body = error.response?.data;
  if (body is! Map || body['errors'] is! Map) return {};
  final result = <String, String>{};
  for (final entry in (body['errors'] as Map).entries) {
    final values = entry.value is List ? entry.value as List : [entry.value];
    final messages = values.whereType<String>().where(_safeMessage).toList();
    if (messages.isNotEmpty) result['${entry.key}'] = messages.join('\n');
  }
  return result;
}

List<String> validationErrors(Object error) {
  if (error is! DioException || error.response?.statusCode != 422) return [];
  final body = error.response?.data;
  if (body is! Map) return [];
  final result = <String>[];
  final fields = body['errors'];
  if (fields is Map) {
    for (final values in fields.values) {
      for (final value in values is List ? values : [values]) {
        if (value is String && _safeMessage(value)) result.add(value.trim());
      }
    }
  }
  final message = body['message'];
  if (result.isEmpty && message is String && _safeMessage(message)) {
    result.add(message.trim());
  }
  return result.toSet().toList();
}

bool _safeMessage(String message) =>
    message.trim().isNotEmpty &&
    !RegExp(r'SQLSTATE|exception|stack trace|<[^>]+>|\\vendor\\|/vendor/',
            caseSensitive: false)
        .hasMatch(message);

String formatAppError(Object error) {
  if (error is DioException) {
    final status = error.response?.statusCode;
    if (status == 401) {
      return error.requestOptions.path == '/auth/login'
          ? 'El correo o la contraseña son incorrectos.'
          : 'Tu sesión ha finalizado. Inicia sesión nuevamente.';
    }
    if (status == 422) {
      final messages = validationErrors(error);
      return messages.isEmpty
          ? 'Revisa los datos capturados.'
          : messages.join('\n');
    }
    if (status == 403) return 'No tienes permiso para realizar esta operación.';
    if (error.type == DioExceptionType.connectionError ||
        error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        error.type == DioExceptionType.sendTimeout) {
      return 'No se pudo conectar con el servidor. Comprueba tu conexión e inténtalo nuevamente.';
    }
  }
  return 'No se pudo cargar la información. Inténtalo nuevamente.';
}
