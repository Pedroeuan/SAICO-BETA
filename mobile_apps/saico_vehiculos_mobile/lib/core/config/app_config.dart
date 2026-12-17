class AppConfig {
  const AppConfig._();

  static const String appName = 'SAICO Vehiculos';
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    // USB/local fallback. Tailscale builds supply API_BASE_URL explicitly.
    defaultValue: 'http://127.0.0.1:8000/api/mobile/v1',
  );
  static const Duration requestTimeout = Duration(seconds: 30);
  static const bool useMockData = bool.fromEnvironment(
    'USE_MOCK_DATA',
    defaultValue: false,
  );
}
