import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/core/network/network_error_formatter.dart';

void main() {
  test('No technical transport or server details leak', () {
    for (final type in [
      DioExceptionType.connectionTimeout,
      DioExceptionType.receiveTimeout,
      DioExceptionType.connectionError
    ]) {
      final message = formatAppError(DioException(
          requestOptions: RequestOptions(),
          type: type,
          message: 'SocketException SECRET'));
      expect(message, contains('Comprueba tu conexión'));
      expect(message, isNot(contains('SECRET')));
    }
    final server = DioException(
        requestOptions: RequestOptions(),
        response: Response(
            requestOptions: RequestOptions(),
            statusCode: 500,
            data: {'message': 'SQLSTATE SECRET'}));
    expect(formatAppError(server), isNot(contains('SQLSTATE')));
    expect(formatAppError(StateError('technical details')),
        isNot(contains('technical')));
  });
  test('All 422 messages are preserved and auth failures are distinct', () {
    final error = DioException(
        requestOptions: RequestOptions(),
        response:
            Response(requestOptions: RequestOptions(), statusCode: 422, data: {
          'errors': {
            'vehiculo_id': ['Selecciona un vehículo.'],
            'motivo': ['Escribe el motivo.']
          }
        }));
    expect(validationErrors(error),
        ['Selecciona un vehículo.', 'Escribe el motivo.']);
    final expired = DioException(
        requestOptions: RequestOptions(path: '/auth/me'),
        response: Response(requestOptions: RequestOptions(), statusCode: 401));
    expect(formatAppError(expired), contains('Tu sesión ha finalizado'));
  });
}
