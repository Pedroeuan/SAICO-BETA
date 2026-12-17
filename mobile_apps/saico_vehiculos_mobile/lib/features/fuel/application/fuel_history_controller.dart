import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../auth/application/session_provider.dart';
import '../data/fuel_models.dart';
import '../data/fuel_repository.dart';

class FuelHistoryState {
  const FuelHistoryState(
      {this.items = const [],
      this.page = 0,
      this.lastPage = 1,
      this.total = 0,
      this.loading = false,
      this.error});
  final List<FuelEntry> items;
  final int page, lastPage, total;
  final bool loading;
  final Object? error;
  bool get hasMore => page < lastPage;
}

final fuelHistoryProvider = StateNotifierProvider.autoDispose
    .family<FuelHistoryController, FuelHistoryState, int>((ref, id) {
  ref.watch(sessionProvider.select((s) => s.accessToken));
  return FuelHistoryController(ref.watch(fuelRepositoryProvider), id);
});

class FuelHistoryController extends StateNotifier<FuelHistoryState> {
  FuelHistoryController(this.repository, this.vehicleId)
      : super(const FuelHistoryState()) {
    load();
  }
  final FuelRepository repository;
  final int vehicleId;
  bool _failedRefresh = false;
  Future<void> retry() => load(refresh: _failedRefresh);
  Future<void> refresh() => load(refresh: true);
  Future<void> load({bool refresh = false}) async {
    if (state.loading || (!refresh && !state.hasMore)) return;
    final previous = state;
    state = FuelHistoryState(
        items: previous.items,
        page: previous.page,
        lastPage: previous.lastPage,
        total: previous.total,
        loading: true);
    try {
      final page = await repository.history(vehicleId,
          page: refresh ? 1 : previous.page + 1);
      if (!mounted) return;
      _failedRefresh = false;
      final merged = {
        if (!refresh)
          for (final e in previous.items) e.id: e
      };
      for (final e in page.items) {
        merged[e.id] = e;
      }
      state = FuelHistoryState(
          items: merged.values.toList(),
          page: page.page,
          lastPage: page.lastPage,
          total: page.total);
    } catch (error) {
      _failedRefresh = refresh;
      if (mounted) {
        state = FuelHistoryState(
            items: previous.items,
            page: previous.page,
            lastPage: previous.lastPage,
            total: previous.total,
            error: error);
      }
    }
  }
}
