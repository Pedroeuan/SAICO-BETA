import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../data/auth_repository.dart';
import '../domain/current_user.dart';

final secureStorageProvider =
    Provider<FlutterSecureStorage>((ref) => const FlutterSecureStorage());

class SessionState {
  const SessionState({
    this.isLoading = false,
    this.accessToken,
    this.currentUser,
    this.connectionError,
    this.isLoggingOut = false,
    this.expired = false,
  });

  final bool isLoading;
  final String? accessToken;
  final CurrentUser? currentUser;
  final Object? connectionError;
  final bool isLoggingOut;
  final bool expired;

  bool get isAuthenticated => accessToken != null && accessToken!.isNotEmpty;
  String? get userName => currentUser?.name;

  SessionState copyWith({
    bool? isLoading,
    String? accessToken,
    CurrentUser? currentUser,
    bool clearToken = false,
    bool clearUser = false,
    Object? connectionError,
    bool clearError = false,
    bool? isLoggingOut,
    bool? expired,
  }) {
    return SessionState(
      isLoading: isLoading ?? this.isLoading,
      accessToken: clearToken ? null : accessToken ?? this.accessToken,
      currentUser: clearUser ? null : currentUser ?? this.currentUser,
      connectionError:
          clearError ? null : connectionError ?? this.connectionError,
      isLoggingOut: isLoggingOut ?? this.isLoggingOut,
      expired: expired ?? this.expired,
    );
  }
}

class SessionNotifier extends Notifier<SessionState> {
  static const String _tokenKey = 'saico_mobile_token';
  FlutterSecureStorage get _storage => ref.read(secureStorageProvider);

  @override
  SessionState build() {
    _bootstrap();
    return const SessionState(isLoading: true);
  }

  Future<void> retryProfile() => _bootstrap();

  Future<void> _bootstrap() async {
    final storedToken = await _storage.read(key: _tokenKey);

    if (storedToken == null || storedToken.isEmpty) {
      state =
          state.copyWith(isLoading: false, clearToken: true, clearUser: true);
      return;
    }

    state = state.copyWith(isLoading: true, accessToken: storedToken);

    try {
      final user = await ref.read(authRepositoryProvider).fetchProfile();
      if (state.accessToken != storedToken) return;
      if (user == null) {
        state = state.copyWith(
            isLoading: false,
            connectionError: const FormatException('Profile response missing'));
        return;
      }

      state = state.copyWith(
        isLoading: false,
        accessToken: storedToken,
        currentUser: user,
        clearError: true,
      );
    } catch (error) {
      // Only the server's 401 invalidates credentials. Never discard a token
      // because Tailscale, Laravel, MySQL or the network is temporarily down.
      if (state.accessToken != storedToken) return;
      if (error is DioException && error.response?.statusCode == 401) {
        await closeSession(expired: true);
      } else if (state.accessToken == storedToken) {
        state = state.copyWith(isLoading: false, connectionError: error);
      }
    }
  }

  Future<void> openSession({
    required String accessToken,
    required CurrentUser user,
  }) async {
    await _storage.write(key: _tokenKey, value: accessToken);
    state = state.copyWith(
      isLoading: false,
      accessToken: accessToken,
      currentUser: user,
      clearError: true,
      expired: false,
    );
  }

  Future<void> logout() async {
    if (state.isLoggingOut) return;
    state = state.copyWith(isLoggingOut: true);
    try {
      await ref.read(authRepositoryProvider).logout();
      await closeSession();
    } catch (error) {
      if (error is DioException && error.response?.statusCode == 401) {
        await closeSession(expired: true);
      } else {
        state = state.copyWith(isLoggingOut: false);
        rethrow;
      }
    }
  }

  Future<void> closeSession({bool expired = false}) async {
    await _storage.delete(key: _tokenKey);
    state = SessionState(expired: expired);
  }
}

final sessionProvider =
    NotifierProvider<SessionNotifier, SessionState>(SessionNotifier.new);
