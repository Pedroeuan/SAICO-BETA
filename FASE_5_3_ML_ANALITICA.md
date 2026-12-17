# Fase 5.3 — ML y Analítica

## Resultado

Se recuperó la inferencia Python real a través de Laravel HTTP y se generó la APK debug académica. Se conservaron los modelos originales, filtros, indicadores y alertas de Analítica. No se entrenó un modelo nuevo ni se repararon tablas del sistema XAMPP.

## 1. Diagnóstico y corrección

El GET de información respondía 200, pero el POST `/api/mobile/v1/academico/combustible/predecir` respondía 503. El mismo intérprete ejecutado directamente cargaba correctamente el modelo.

El diagnóstico privado reveló `OSError: [WinError 10106]`: bajo PHP HTTP, la intersección de variables de entorno que utiliza Symfony Process omitía variables de Windows necesarias para importar socket/joblib. No era corrupción del modelo ni falta de scikit-learn.

`AcademicFuelService` transmite explícitamente `SystemRoot`, `WINDIR`, `PATH`, `TEMP`, `TMP`, `COMSPEC` disponibles en Windows. Conserva intérprete, contrato, timeout, verificación de hashes y límites. `infer.py` escribe diagnóstico a stderr; Laravel lo registra privadamente, sin exponer rutas, credenciales ni trazas al cliente.

Verificación HTTP autenticada: vehículo 1, 300 km → **1129.5589260347924 MXN**, idéntico al Python original. También se contrastaron 320 km y repetición de 300 km: la salida cambia con la entrada y es reproducible. Resultado experimental sintético, no gasto real.

## 2. Modelos y procedencia

Se conservan los experimentos Fase 4: referencia media, regresión por kilómetros y regresión por kilómetros + vehículo. La inferencia usa este último, con entradas `vehiculo_id` y `kilometros`, salida MXN. Vehículos compatibles: 1–7 y 9; se rechazan vehículo 8 y distancias fuera de los rangos observados específicos de cada vehículo.

Los artefactos originales permanecen en `storage/app/academic_synthetic/fuel/experiments/fase4_v1/`. Evaluación temporal sintética: 24 filas de entrenamiento y 8 de prueba; ajuste final sobre 32 filas.

| Modelo | MAE MXN | RMSE MXN | R² |
|---|---:|---:|---:|
| Referencia media | 215.68625 | 256.32662 | -0.112432 |
| Kilómetros | 234.24505 | 273.16987 | -0.263431 |
| Kilómetros + vehículo | 66.86255 | 71.26331 | 0.914016 |

Estas métricas **no corresponden a los datos históricos Fase 5.2** ni validan producción. Los modelos históricos de compras permanecen separados: 70 filas curadas, partición 57/13, corte 2026-09-11; litros + combustible MAE 9.10848 y referencia de precio histórico ponderado MAE 5.31089. No validan recorridos ni semanas futuras.

## 3. Predicciones

- Acceso destacado a «Estimación por recorrido», independiente de la disponibilidad semanal.
- Ruta `/academic-fuel/manual` conservada; valida vehículo, distancia y rango antes de solicitar inferencia.
- Nueva ruta `/academic-fuel/model`: técnica, versión, procedencia y métricas sintéticas originales.
- Pronóstico semanal separado: conserva «Datos insuficientes» y cantidades nulas. No se inventa distancia futura a partir del modelo de gasto.
- Indicación experimental discreta; advertencia y controles existentes conservados.

## 4. Tendencia y Resumen

Columnas verticales emparejadas para salidas y finalizadas, colores institucionales, meses abreviados en español, eje entero y selección con valores exactos. Ventanas adaptables de 3, 6 o 9 meses, con navegación anterior/siguiente, sin desplazamiento horizontal ni meses artificiales. Cada ventana muestra salidas, finalizadas y porcentaje de cierre.

Se conservan los filtros y fórmulas originales. Resumen aclara kilómetros válidos, cobertura de checklists, estados e intervalo administrativo. «Tiempo declarado» no se presenta como medición física confirmada.

## 5. Calidad

### Estado del vehículo

Condiciones explícitas de aceite, líquidos, llantas, calibración y limpieza. Última revisión disponible dentro del alcance de salidas filtradas; frecuencias históricas por checklist y observaciones originales sin diagnóstico automático. Los faltantes y valores desconocidos no son condiciones desfavorables. Las observaciones son texto no clasificado.

Los vehículos con hallazgos se cuentan según su última revisión, no por suma de frecuencias antiguas. Los duplicados se preservan; se advierte que el enlace abre el detalle principal del movimiento, no una captura duplicada inequívocamente seleccionada.

### Revisión de registros

Categorías expandibles: kilometrajes, checklists incompletos, fechas e intervalos, campos sin registrar, duplicados, activas antiguas y otros. Conteos de salidas únicas por categoría, alertas traducidas y registros afectados con accesos a los detalles disponibles. Las categorías pueden coincidir y no representan vehículos distintos.

`calidad.conteos_por_alerta` permanece intacto. La prueba HTTP reconstruye exactamente esos conteos a partir de `calidad.grupos`. Todo procede de la misma consulta de alcance autorizado por usuario, vehículo y fechas.

## 6. Archivos de implementación y pruebas

- `app/Services/Mobile/AcademicFuelService.php`
- `scripts/academic/phase5/infer.py`
- `app/Services/Analytics/ChecklistInsights.php` (nuevo)
- `app/Services/Mobile/MobileAnalyticsService.php`
- `tests/Unit/MobileAnalyticsTest.php`
- `mobile_apps/saico_vehiculos_mobile/lib/features/analytics/presentation/{analytics_screen,monthly_chart,quality_panel}.dart`
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/{academic_fuel_screen,predictions_screen,model_information_screen}.dart`
- `mobile_apps/saico_vehiculos_mobile/lib/app/router/app_router.dart`
- `mobile_apps/saico_vehiculos_mobile/test/{analytics_53_test,analytics_test,visual_redesign_test,predictions_test}.dart`
- `scripts/academic/phase5_3/{test_live.py,build_academic.ps1}`

No se descartaron cambios previos del repositorio ni se creó un commit que los mezclara.

## 7. Verificación ejecutada

- Laravel: **48 pruebas / 414 aserciones aprobadas** con filtro `HistoricalIsolationTest|WeeklyForecastTest|AcademicFuelTest|MobileFuelTest|MobileMileageValidationTest|MobileAnalyticsTest|FuelDatasetTest|OperationalDatasetTest|OperationalTimeTest`. Incluye inferencia real, validación, errores seguros, alcance y filtros. No se afirma ejecución de toda la suite web.
- Python: **3 pruebas** de `phase5/test_inference.py` y **3 pruebas HTTP** de `phase5_3/test_live.py`, todas aprobadas. Reproducibilidad, metadatos originales, entradas/rangos, separación semanal y conservación/filtros de alertas. Los totales de fases anteriores no se contabilizan como ejecutados aquí.
- Flutter: **94 pruebas aprobadas**, suite completa con URL académica y `USE_MOCK_DATA=false`. Incluye cálculo real mediante Python en pruebas existentes, validación, errores, predicciones, filtros, gráfico, selección/ventanas, Calidad, navegación a detalles y tamaños/textos ampliados.
- `flutter analyze --no-pub`: **sin problemas**.
- Integridad: `verify_independent.php` aprobado; origen académico y tablas históricas destino sin cambios; tablas operativas de vehículos originales sin cambios; 76 cargas, 3 vínculos no confirmados, SCUBY pendiente, relaciones huérfanas cero.
- Se detecta deriva ajena ya existente en `personal_access_tokens` y `publicaciones` del origen operativo; no se revirtió ni se afirma igualdad de todas las tablas.
- `.env` conserva SHA-256 `332c9ef798c1770c9253b296e15c5006fb9fae2a0b1201ec080881513f19422e`.
- Metadata Fase 4 conserva SHA-256 `64e141935ddf9a081453b934b24239cab72581d344cdd00aed0dc3e947a5996f`; las pruebas verifican los artefactos confiables.

## 8. APK

Archivo: `mobile_apps/saico_vehiculos_mobile/build/app/outputs/flutter-apk/app-fase5-3-debug.apk`

SHA-256: `065F7189B9CED2F6D0D7417D27F7C2EAE0BA6273DD66905379BD255C1528BD37`.

Generada mediante `scripts/academic/phase5_3/build_academic.ps1`, con preflight académico y compilación:

```text
flutter build apk --debug --no-pub --dart-define=API_BASE_URL=http://100.124.207.117:8001/api/mobile/v1 --dart-define=USE_MOCK_DATA=false
```

MariaDB se mantiene en `127.0.0.1:3307`; no se modificó ninguna conexión de producción. `aapt` confirmó paquete `com.saico.saico_vehiculos_mobile`, etiqueta SAICO, minSdk 21 y targetSdk 35. `apksigner verify --print-certs` aprobó firma Android Debug (advertencias estándar de entradas META-INF no protegidas individualmente). La APK Fase 5.2 mantiene su hash `A83AEC2E669CE4D814259C7BA254C5653D1B4CCD35CBC92A026C07CBDB6E647D`.

## 9. Limitaciones

- `adb devices` no detectó dispositivos: no se afirma instalación ni prueba física de esta APK. Las pruebas responsivas son de widgets, no certificación visual en hardware.
- El equipo servidor y Tailscale deben estar disponibles para ejecutar Python desde la APK; no es inferencia offline.
- No hay pronóstico semanal validado. Las métricas sintéticas no prueban precisión histórica ni operacional.
- La fecha de última revisión depende de la captura disponible y del alcance filtrado; no certifica estado mecánico actual. Las frecuencias cuentan checklists, no vehículos únicos.
- Los detalles duplicados no tienen selección individual inequívoca en la navegación existente. No se borraron capturas para ocultarlo.
- Evidencias históricas ausentes siguen ausentes; no se generaron archivos simulados.
