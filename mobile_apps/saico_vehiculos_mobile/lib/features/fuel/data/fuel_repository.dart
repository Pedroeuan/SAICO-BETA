import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/network/api_client.dart';
import '../../auth/application/session_provider.dart';
import 'fuel_models.dart';

final fuelRepositoryProvider =
    Provider((ref) => FuelRepository(ref.watch(dioProvider)));
final fuelVehiclesProvider =
    FutureProvider.autoDispose<List<FuelVehicle>>((ref) {
  ref.watch(sessionProvider.select((s) => s.accessToken));
  return ref.watch(fuelRepositoryProvider).vehicles();
});

class FuelRepository {
  FuelRepository(this.dio);
  final Dio dio;
  Future<List<FuelVehicle>> vehicles() async {
    final response =
        await dio.get<Map<String, dynamic>>('/combustible/vehiculos');
    return (response.data!['data'] as List)
        .map((e) => FuelVehicle.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
  }

  Future<FuelPage> history(int vehicleId, {int page = 1}) async {
    final response = await dio.get<Map<String, dynamic>>(
        '/vehiculos/$vehicleId/combustible',
        queryParameters: {'page': page});
    return FuelPage.fromJson(response.data!);
  }

  Future<FuelEntry> create(int vehicleId, FuelDraft draft, String key) async {
    final data = FormData.fromMap(draft.toMap());
    if (draft.ticket != null) {
      data.files.add(MapEntry(
          'ticket_url', await MultipartFile.fromFile(draft.ticket!.path)));
    }
    final response = await dio.post<Map<String, dynamic>>(
        '/vehiculos/$vehicleId/combustible',
        data: data,
        options: Options(headers: {'Idempotency-Key': key}));
    if (response.data?['success'] != true || response.data?['data'] is! Map) {
      throw const FormatException('Fuel registration not confirmed');
    }
    return FuelEntry(Map<String, dynamic>.from(response.data!['data'] as Map));
  }
}
