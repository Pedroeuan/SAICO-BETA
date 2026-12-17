import '../../features/analytics/presentation/analytics_screen.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../features/auth/application/session_provider.dart';

import '../../features/auth/presentation/login_screen.dart';
import '../../features/checklists/presentation/arrival_checklist_screen.dart';
import '../../features/checklists/presentation/checklist_detail_screen.dart';
import '../../features/checklists/presentation/departure_checklist_screen.dart';
import '../../features/vehicle_requests/presentation/request_vehicle_screen.dart';
import '../../features/vehicle_requests/presentation/vehicle_operations_home_screen.dart';
import '../../features/fuel/data/fuel_models.dart';
import '../../features/fuel/presentation/fuel_screen.dart';
import '../../features/fuel/presentation/fuel_form_screen.dart';
import '../../features/academic_fuel/presentation/academic_fuel_screen.dart';
import '../../features/academic_fuel/presentation/predictions_screen.dart';
import '../../features/academic_fuel/presentation/model_information_screen.dart';
import '../../features/academic_fuel/presentation/fuel_insights_screen.dart';

String? sessionRedirect(SessionState session, String location) {
  if (session.isLoading) return location == '/' ? null : '/';
  if (!session.isAuthenticated) return location == '/login' ? null : '/login';
  return location == '/' || location == '/login' ? '/home' : null;
}

final appRouterProvider = Provider<GoRouter>((ref) {
  final refresh = ValueNotifier<int>(0);
  ref.listen(sessionProvider, (_, __) => refresh.value++);
  final router = GoRouter(
    initialLocation: '/',
    refreshListenable: refresh,
    redirect: (context, state) =>
        sessionRedirect(ref.read(sessionProvider), state.uri.path),
    routes: <RouteBase>[
      GoRoute(
          path: '/academic-fuel/insights',
          builder: (_, state) => FuelInsightsScreen(
              initialTab:
                  int.tryParse(state.uri.queryParameters['tab'] ?? '') ?? 0)),
      GoRoute(
          path: '/academic-fuel/model',
          builder: (_, __) => const ModelInformationScreen()),
      GoRoute(
          path: '/academic-fuel',
          builder: (_, __) => const PredictionsScreen()),
      GoRoute(
          path: '/academic-fuel/manual',
          builder: (_, __) => const AcademicFuelScreen()),
      GoRoute(path: '/fuel', builder: (_, __) => const FuelScreen()),
      GoRoute(
          path: '/fuel/new',
          builder: (_, state) => state.extra is FuelVehicle
              ? FuelFormScreen(vehicle: state.extra! as FuelVehicle)
              : const FuelScreen()),
      GoRoute(
          path: '/analytics',
          builder: (context, state) => const AnalyticsScreen()),
      GoRoute(
        path: '/',
        builder: (context, state) => const _StartupScreen(),
      ),
      GoRoute(
        path: '/login',
        builder: (context, state) => const LoginScreen(),
      ),
      GoRoute(
        path: '/home',
        builder: (context, state) => const VehicleOperationsHomeScreen(),
      ),
      GoRoute(
        path: '/request',
        builder: (context, state) => const RequestVehicleScreen(),
      ),
      GoRoute(
        path: '/checklists/departure/:exitId',
        builder: (context, state) => DepartureChecklistScreen(
          exitId: state.pathParameters['exitId']!,
        ),
      ),
      GoRoute(
        path: '/checklists/arrival/:exitId',
        builder: (context, state) => ArrivalChecklistScreen(
          exitId: state.pathParameters['exitId']!,
        ),
      ),
      GoRoute(
        path: '/checklists/view/:type/:exitId',
        builder: (context, state) => ChecklistDetailScreen(
          type: state.pathParameters['type']!,
          exitId: state.pathParameters['exitId']!,
        ),
      ),
    ],
  );
  ref.onDispose(() {
    router.dispose();
    refresh.dispose();
  });
  return router;
});

class _StartupScreen extends StatelessWidget {
  const _StartupScreen();

  @override
  Widget build(BuildContext context) {
    return const Scaffold(
      body: Center(
        child: CircularProgressIndicator(),
      ),
    );
  }
}
