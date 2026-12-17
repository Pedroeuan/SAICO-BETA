import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/vehicle_catalog_repository.dart';
import '../data/vehicle_request_repository.dart';
import '../domain/vehicle_exit_models.dart';
import '../../auth/application/session_provider.dart';

final vehicleOperationsControllerProvider =
    AsyncNotifierProvider<VehicleOperationsController, VehicleOperationsState>(
  VehicleOperationsController.new,
);

class VehicleOperationsState {
  const VehicleOperationsState({
    this.exits = const <VehicleExitSummary>[],
    this.vehicles = const <CatalogVehicle>[],
    this.users = const <CatalogUser>[],
    this.currentPage = 1,
    this.lastPage = 1,
    this.total = 0,
    this.isLoadingMore = false,
    this.loadMoreError,
    this.activeExit,
  });

  final List<VehicleExitSummary> exits;
  final List<CatalogVehicle> vehicles;
  final List<CatalogUser> users;
  final int currentPage;
  final int lastPage;
  final int total;
  final bool isLoadingMore;
  final Object? loadMoreError;
  final VehicleExitSummary? activeExit;
  bool get hasMore => currentPage < lastPage;

  VehicleOperationsState withHistory(
          {List<VehicleExitSummary>? exits,
          int? currentPage,
          int? lastPage,
          int? total,
          bool isLoadingMore = false,
          Object? error}) =>
      VehicleOperationsState(
        exits: exits ?? this.exits,
        vehicles: vehicles,
        users: users,
        currentPage: currentPage ?? this.currentPage,
        lastPage: lastPage ?? this.lastPage,
        total: total ?? this.total,
        isLoadingMore: isLoadingMore,
        loadMoreError: error,
        activeExit: activeExit,
      );
}

class VehicleOperationsController
    extends AsyncNotifier<VehicleOperationsState> {
  int _generation = 0;
  @override
  Future<VehicleOperationsState> build() async {
    ref.watch(sessionProvider.select((s) => s.accessToken));
    _generation++;
    return _loadState();
  }

  Future<void> refreshData() async {
    _generation++;
    state = const AsyncLoading();
    state = await AsyncValue.guard(_loadState);
  }

  Future<void> loadMore() async {
    final previous = state.valueOrNull;
    if (previous == null || previous.isLoadingMore || !previous.hasMore) return;
    final generation = _generation;
    state = AsyncData(previous.withHistory(isLoadingMore: true));
    try {
      final page = await ref
          .read(vehicleRequestRepositoryProvider)
          .fetchExitPage(page: previous.currentPage + 1);
      if (generation != _generation) return;
      final unique = {for (final item in previous.exits) item.id: item};
      for (final item in page.items) {
        unique[item.id] = item;
      }
      state = AsyncData(previous.withHistory(
          exits: unique.values.toList(),
          currentPage: page.currentPage,
          lastPage: page.lastPage,
          total: page.total));
    } catch (error) {
      if (generation == _generation) {
        state = AsyncData(previous.withHistory(error: error));
      }
    }
  }

  Future<void> createExit({
    required int vehicleId,
    required int driverId,
    required int requestedById,
    required DateTime departureAt,
    required String reason,
  }) async {
    HapticFeedback.selectionClick();
    await ref.read(vehicleRequestRepositoryProvider).createExit(
          vehicleId: vehicleId,
          driverId: driverId,
          requestedById: requestedById,
          departureAt: departureAt,
          reason: reason,
        );

    await refreshData();
  }

  Future<VehicleOperationsState> _loadState() async {
    final requestRepository = ref.read(vehicleRequestRepositoryProvider);
    final catalogRepository = ref.read(vehicleCatalogRepositoryProvider);

    final results = await Future.wait<dynamic>(<Future<dynamic>>[
      requestRepository.fetchExitPage(),
      catalogRepository.fetchAvailableVehicles(),
      catalogRepository.fetchOperationalUsers(),
      requestRepository.fetchActiveExit(),
    ]);

    final page = results[0] as VehicleExitPage;
    return VehicleOperationsState(
      exits: page.items,
      currentPage: page.currentPage,
      lastPage: page.lastPage,
      total: page.total,
      vehicles: results[1] as List<CatalogVehicle>,
      users: results[2] as List<CatalogUser>,
      activeExit: results[3] as VehicleExitSummary?,
    );
  }
}
