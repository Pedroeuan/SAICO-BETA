import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:saico_vehiculos_mobile/app/router/app_router.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/session_provider.dart';
import 'package:saico_vehiculos_mobile/features/auth/application/auth_controller.dart';
import 'package:saico_vehiculos_mobile/features/auth/data/auth_repository.dart';
import 'package:saico_vehiculos_mobile/features/auth/domain/current_user.dart';

const user = CurrentUser(
    id: 1, name: 'Test', email: 'test@example.test', role: 'operador');
DioException failure({int? status}) => DioException(
    requestOptions: RequestOptions(path: '/auth/me'),
    type: status == null
        ? DioExceptionType.receiveTimeout
        : DioExceptionType.badResponse,
    response: status == null
        ? null
        : Response(requestOptions: RequestOptions(), statusCode: status));

class TestAuthRepository extends AuthRepository {
  TestAuthRepository() : super(Dio());
  Object? error;
  int logouts = 0;
  @override
  Future<LoginResult> login(
          {required String email,
          required String password,
          required String deviceName}) async =>
      const LoginResult(token: 'new-token', user: user);
  @override
  Future<CurrentUser?> fetchProfile() async {
    if (error != null) throw error!;
    return user;
  }

  @override
  Future<void> logout() async {
    logouts++;
    if (error != null) throw error!;
  }
}

Future<SessionState> ready(ProviderContainer container) async {
  final done = Completer<SessionState>();
  final sub = container.listen(sessionProvider, (_, next) {
    if (!next.isLoading && !done.isCompleted) done.complete(next);
  }, fireImmediately: true);
  try {
    return await done.future.timeout(const Duration(seconds: 5));
  } finally {
    sub.close();
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() => FlutterSecureStorage.setMockInitialValues(
      {'saico_mobile_token': 'valid-token'}));

  test('Login stores a token and a new application session restores it',
      () async {
    FlutterSecureStorage.setMockInitialValues({});
    final repo = TestAuthRepository();
    final first = ProviderContainer(
        overrides: [authRepositoryProvider.overrideWithValue(repo)]);
    expect((await ready(first)).isAuthenticated, isFalse);
    await first
        .read(authControllerProvider.notifier)
        .login(email: user.email, password: 'test');
    expect(first.read(authControllerProvider).hasError, isFalse);
    expect(first.read(sessionProvider).accessToken, 'new-token');
    first.dispose();
    final second = ProviderContainer(
        overrides: [authRepositoryProvider.overrideWithValue(repo)]);
    addTearDown(second.dispose);
    expect((await ready(second)).currentUser?.id, 1);
    expect(second.read(sessionProvider).accessToken, 'new-token');
  });

  for (final code in [null, 500, 401]) {
    test('Bootstrap distinguishes transport/server errors from 401 ($code)',
        () async {
      final repo = TestAuthRepository()..error = failure(status: code);
      final c = ProviderContainer(
          overrides: [authRepositoryProvider.overrideWithValue(repo)]);
      addTearDown(c.dispose);
      final state = await ready(c);
      final stored =
          await const FlutterSecureStorage().read(key: 'saico_mobile_token');
      if (code == 401) {
        expect(state.isAuthenticated, isFalse);
        expect(stored, isNull);
        expect(sessionRedirect(state, '/request'), '/login');
      } else {
        expect(state.isAuthenticated, isTrue);
        expect(stored, 'valid-token');
        expect(state.connectionError, isNotNull);
        repo.error = null;
        await c.read(sessionProvider.notifier).retryProfile();
        expect(c.read(sessionProvider).currentUser?.id, 1);
        expect(c.read(sessionProvider).connectionError, isNull);
      }
    });
  }

  test(
      'Restore session, failed logout preserves token, successful logout removes it',
      () async {
    final repo = TestAuthRepository();
    final c = ProviderContainer(
        overrides: [authRepositoryProvider.overrideWithValue(repo)]);
    addTearDown(c.dispose);
    expect((await ready(c)).currentUser?.id, 1);
    expect(sessionRedirect(c.read(sessionProvider), '/login'), '/home');
    repo.error = failure();
    await expectLater(c.read(sessionProvider.notifier).logout(),
        throwsA(isA<DioException>()));
    expect(c.read(sessionProvider).accessToken, 'valid-token');
    repo.error = null;
    await c.read(sessionProvider.notifier).logout();
    expect(repo.logouts, 2);
    expect(c.read(sessionProvider).isAuthenticated, isFalse);
    expect(await const FlutterSecureStorage().read(key: 'saico_mobile_token'),
        isNull);
  });

  test('Logout repository sends POST to existing endpoint', () async {
    final dio = Dio();
    dio.interceptors.add(InterceptorsWrapper(onRequest: (o, h) {
      expect(o.method, 'POST');
      expect(o.path, '/auth/logout');
      h.resolve(Response(requestOptions: o, statusCode: 200));
    }));
    await AuthRepository(dio).logout();
  });
}
