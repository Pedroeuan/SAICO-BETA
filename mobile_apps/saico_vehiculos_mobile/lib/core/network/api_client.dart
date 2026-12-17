import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../config/app_config.dart';
import 'dio_interceptor.dart';

final dioProvider = Provider<Dio>((ref) {
  final dio = Dio(
    BaseOptions(
      baseUrl: AppConfig.apiBaseUrl,
      connectTimeout: AppConfig.requestTimeout,
      receiveTimeout: AppConfig.requestTimeout,
      headers: {'Accept': 'application/json'},
    ),
  );

  // The interceptor reads the current token for every request. Keep one client
  // instead of disposing it whenever profile/loading state changes.
  dio.interceptors.add(DioInterceptor(ref));

  return dio;
});
