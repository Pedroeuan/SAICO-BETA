import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/config/app_config.dart';
import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import '../../checklists/data/checklist_models.dart';
import '../domain/vehicle_exit_models.dart';
import 'mock_mobile_store.dart';
import '../../auth/application/session_provider.dart';

final vehicleRequestRepositoryProvider =
    Provider<VehicleRequestRepository>((ref) {
  return VehicleRequestRepository(ref.watch(dioProvider));
});

final exitDetailProvider =
    FutureProvider.family<VehicleExitDetail, String>((ref, exitId) {
  ref.watch(sessionProvider.select((s) => s.accessToken));
  return ref.watch(vehicleRequestRepositoryProvider).fetchExitDetail(exitId);
});

class VehicleRequestRepository {
  VehicleRequestRepository(this._dio);

  final Dio _dio;
  final MockMobileStore _mockStore = MockMobileStore.instance;

  Future<List<CatalogVehicle>> fetchAvailableVehicles() async {
    if (AppConfig.useMockData) {
      return _mockStore.getAvailableVehicles();
    }

    final response =
        await _dio.get<Map<String, dynamic>>(ApiEndpoints.availableVehicles);
    final data = (response.data?['data'] as List<dynamic>? ?? <dynamic>[]);

    return data
        .map((item) => CatalogVehicle.fromJson(item as Map<String, dynamic>))
        .toList(growable: false);
  }

  Future<List<CatalogUser>> fetchOperationalUsers() async {
    if (AppConfig.useMockData) {
      return _mockStore.getUsers();
    }

    final response =
        await _dio.get<Map<String, dynamic>>(ApiEndpoints.operationalUsers);
    final data = (response.data?['data'] as List<dynamic>? ?? <dynamic>[]);

    return data
        .map((item) => CatalogUser.fromJson(item as Map<String, dynamic>))
        .toList(growable: false);
  }

  Future<List<VehicleExitSummary>> fetchExits() async {
    return (await fetchExitPage()).items;
  }

  Future<VehicleExitSummary?> fetchActiveExit() async {
    if (AppConfig.useMockData) {
      final active = _mockStore.getExits().where((e) => e.status == 'activo');
      return active.isEmpty ? null : active.first;
    }
    final response =
        await _dio.get<Map<String, dynamic>>(ApiEndpoints.activeExit);
    final data = response.data?['data'];
    return data == null
        ? null
        : VehicleExitSummary.fromJson(data as Map<String, dynamic>);
  }

  Future<VehicleExitPage> fetchExitPage({int page = 1}) async {
    if (AppConfig.useMockData) {
      return VehicleExitPage(
          items: _mockStore.getExits(), currentPage: 1, lastPage: 1);
    }

    final response = await _dio.get<Map<String, dynamic>>(
      ApiEndpoints.exits,
      queryParameters: {'page': page},
    );
    return VehicleExitPage.fromJson(response.data ?? <String, dynamic>{});
  }

  Future<void> createExit({
    required int vehicleId,
    required int driverId,
    required int requestedById,
    required DateTime departureAt,
    required String reason,
  }) async {
    if (AppConfig.useMockData) {
      _mockStore.createExit(
        vehicleId: vehicleId,
        driverId: driverId,
        requestedById: requestedById,
        departureAt: departureAt,
        reason: reason,
      );
      await Future<void>.delayed(const Duration(milliseconds: 650));
      return;
    }

    await _dio.post<void>(
      ApiEndpoints.exits,
      data: <String, Object?>{
        'vehiculo_id': vehicleId,
        'chofer_id': driverId,
        'solicitado_por': requestedById,
        'fecha_salida': departureAt.toIso8601String(),
        'motivo': reason,
      },
    );
  }

  VehicleExitSummary? getExitById(String exitId) {
    if (AppConfig.useMockData) {
      return _mockStore.getExitById(exitId);
    }

    return null;
  }

  ChecklistPayload? getLastChecklistSeedForVehicle(int vehicleId) {
    if (AppConfig.useMockData) {
      return _mockStore.getLastConditionForVehicle(vehicleId);
    }

    return null;
  }

  Future<VehicleExitDetail> fetchExitDetail(String exitId) async {
    if (AppConfig.useMockData) {
      final exit = _mockStore.getExitById(exitId);
      if (exit == null) {
        throw Exception('No fue posible cargar la salida seleccionada.');
      }

      return VehicleExitDetail(
        exit: exit,
        departureDefaults: const <String, dynamic>{},
      );
    }

    final response =
        await _dio.get<Map<String, dynamic>>(ApiEndpoints.exitDetail(exitId));
    final body = response.data ?? <String, dynamic>{};
    final data = _asJsonMap(body['data']);
    final salida = _asJsonMap(data['salida']);
    final defaults = _asJsonMap(data['defaults_ultima_entrada']);

    return VehicleExitDetail(
      exit: VehicleExitSummary.fromJson(salida),
      departureDefaults: defaults,
    );
  }
}

class VehicleExitPage {
  const VehicleExitPage(
      {required this.items,
      required this.currentPage,
      required this.lastPage,
      this.total = 0});
  final List<VehicleExitSummary> items;
  final int currentPage;
  final int lastPage;
  final int total;

  factory VehicleExitPage.fromJson(Map<String, dynamic> json) {
    final meta = _asJsonMap(json['meta']);
    int number(String key, int fallback) =>
        int.tryParse('${meta[key]}') ?? fallback;
    return VehicleExitPage(
      items: (json['data'] as List<dynamic>? ?? [])
          .map((e) => VehicleExitSummary.fromJson(e as Map<String, dynamic>))
          .toList(),
      currentPage: number('current_page', 1),
      lastPage: number('last_page', 1),
      total: number('total', 0),
    );
  }
}

Map<String, dynamic> _asJsonMap(dynamic value) {
  if (value is Map<String, dynamic>) {
    return value;
  }

  return <String, dynamic>{};
}
