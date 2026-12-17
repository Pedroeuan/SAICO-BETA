# Fase 5 — Integración académica Python–Laravel–Flutter

## Estado y alcance

Integración implementada, pruebas automatizadas aprobadas y APK debug generada.
**La instalación y prueba completa autenticada en Android están pendientes:**
ADB no detectó ningún dispositivo. No se presentan como ejecutadas.

Todo resultado está marcado `SINTETICO_ACADEMICO`, `uso_operativo=false`.
No es una estimación validada para operaciones reales, no se guarda como carga,
no actualiza odómetros ni estados y no atribuye probabilidades al modelo.
No se modificaron producción, configuración Tailscale, identificador Android,
esquema MySQL ni funcionalidades de solicitudes, checklists, historial o analítica.
Se preservaron los cambios locales de fases anteriores, que ya estaban sin commit.

## A. Revisión de fase 4

Directorio: `storage/app/academic_synthetic/fuel/experiments/fase4_v1/`.

| Archivo exacto | Papel |
|---|---|
| `referencia_media.joblib` | Media de referencia |
| `lineal_km.joblib` | Regresión simple |
| `lineal_km_vehiculo.joblib` | Modelo seleccionado: kilómetros + vehículo |
| `metadata.json` | Versión, dependencias, origen, rangos y hashes |
| `coeficientes_finales.json` | Coeficientes finales sobre 32 filas |
| `evaluacion.json` | Particiones, métricas, predicciones y ajustes de evaluación |

Se verificaron todos los hashes de artefactos y los del dataset original; quedaron
intactos al terminar. No hubo regeneración, reentrenamiento ni edición de modelos.
La inferencia reutiliza `scripts/academic/phase4/offline_inference.py` sin modificarlo.
El puente comprueba Python 3.13.2 y las versiones originales de NumPy 2.5.4,
SciPy 1.18.1, Scikit-learn 1.9.1 y Joblib 1.6.0 antes de cargar el modelo.
También se comprobó Matplotlib 3.11.2 en la revisión de dependencias.
No se instalaron dependencias nuevas ni se modificó Python global.

El modelo seleccionado tiene pendiente común `2.392259924742472 MXN/km` e
interceptos por vehículo, no ocho pendientes distintas:

| ID del escenario | Rango permitido km | Intercepto final MXN |
|---|---|---:|
| 1 | 253–390 | 411.880949 |
| 2 | 363–560 | -60.708096 |
| 3 | 324–500 | 126.765380 |
| 4 | 363–560 | -205.995596 |
| 5 | 284–437 | -312.510494 |
| 6 | 309–476 | -207.044181 |
| 7 | 273–420 | 353.270580 |
| 9 | 343–528 | -551.732968 |

ID 8 no está entrenado. El catálogo se obtiene del archivo de escenario original,
verificado por hash; no de vehículos disponibles para solicitar. No se exponen
odómetros reales de referencia ni se consulta MySQL para formar ese catálogo.
Los interceptos no son costos físicos a cero kilómetros; se prohíbe extrapolar.

Métricas temporales verificadas en los artefactos, no recalculadas ni inventadas:

| Modelo | MAE MXN | RMSE MXN | R² |
|---|---:|---:|---:|
| Media | 215.6863 | 256.3266 | -0.112432 |
| Kilómetros | 234.2451 | 273.1699 | -0.263431 |
| Kilómetros + vehículo | 66.8625 | 71.2633 | 0.914016 |

Evaluación temporal original: 24 filas entrenan y 8 prueban. Artefactos finales:
32 filas académicas, cuatro intervalos relacionados por cada vehículo.

## B. Arquitectura de integración

```text
Flutter: formulario académico + cliente Dio existente con token
  → Tailscale → Laravel: autenticación y permiso administrativo
  → validación de parámetros, hashes, identidad y rango por vehículo
  → Symfony Process: python.exe -B scripts/academic/phase5/infer.py
     JSON por stdin; sin shell y sin parámetros de usuario en el comando
  → adaptador original de fase 4 → joblib confiable → inferencia, nunca fit
  → JSON stdout → Laravel valida contrato → Flutter muestra MXN y advertencia
```

No se creó otro backend ni servicio persistente. Se ejecuta un proceso por consulta,
con timeout de 15 segundos y límites de hilos. Laravel solo permite entornos local
y testing. Rutas y ejecutable son configuración interna fija, no datos del cliente.
Python vuelve a verificar metadatos, dependencias y hash del modelo. Se carga el
pipeline ya entrenado, incluida su codificación categórica.

`metadata.json` está anclado al SHA-256
`64e141935ddf9a081453b934b24239cab72581d344cdd00aed0dc3e947a5996f`
en configuración y puente Python. Los hashes de evaluación, catálogo y modelo se
derivan de ese documento verificado. Una versión futura requiere una revisión y
actualización explícita de estos anclajes, no sustituir archivos arbitrariamente.
Joblib puede ejecutar código: solo deben mantenerse artefactos locales confiables.
Los hashes no sustituyen permisos del sistema de archivos ni autentican a un autor.

## C. Endpoints y autorización

Prefijo existente `/api/mobile/v1`:

| Método | Ruta | Función |
|---|---|---|
| GET | `/academico/combustible/modelo` | Información verificada, catálogo y rangos |
| POST | `/academico/combustible/predecir` | Cálculo sin persistencia |

Requieren autenticación Sanctum y el permiso existente `vehiculos-admin-access`
(Administrador o Super Administrador). No se ampliaron permisos operativos.
El middleware académico reutiliza el Guard nativo de Sanctum, incluidos proveedor,
expiración y validez de token, con `trackLastUsedAt=false` exclusivamente aquí.
Así evita el UPDATE habitual sobre `personal_access_tokens.last_used_at`.
Las demás rutas y su autenticación permanecen intactas.

Ejemplo de solicitud autenticada, sin generar registros de combustible:

```json
{"vehiculo_id": 1, "kilometros": 300}
```

Respuesta `success=true`, `data` con:
- `estimado_sintetico_mxn`: número sin redondeo de cálculo; UI muestra dos decimales.
- `unidad=MXN`, `vehiculo_id`, `kilometros`.
- `modelo=lineal_km_vehiculo`, `nombre_modelo`, `version=fase4_v1`.
- `procedencia=SINTETICO_ACADEMICO`, `uso_operativo=false`, `probabilidad=null`.
- `advertencia` explícita.

El GET devuelve técnica, variables, 32 observaciones, versión, vehículos con sus
rangos, limitaciones y las tres métricas temporales leídas de `evaluacion.json`.
No devuelve rutas privadas, binarios ni información de usuarios.
Respuestas exitosas y errores manejados llevan Cache-Control private, no-store.

Errores:
- 401: token ausente, inválido o expirado.
- 403: rol sin autorización.
- 422 JSON: campos faltantes, kilómetros no numéricos/no positivos, vehículo no
  entrenado o distancia fuera del rango individual. No se lanza Python para esas
  entradas. No se extrapola; el mensaje informa el rango permitido.
- 503 JSON con `code=MODELO_NO_DISPONIBLE`: artefactos ausentes/alterados, intérprete
  ausente, dependencias incompatibles, fallo/timeout del proceso o contrato inválido.
  Mensaje público sin trazas, comandos, rutas ni detalles internos.

No se insertan predicciones, tickets, cargas, caché en BD ni modificaciones de
vehículo. No hay migraciones ni mezcla de datos sintéticos y reales.

## D–E. Flutter e información del modelo

En inicio, pestaña Solicitar, los administradores ven **Predicción de combustible**,
separada de **Combustible**. Ruta Flutter `/academic-fuel`, protegida por la sesión
existente; la autorización definitiva siempre está en Laravel.

La pantalla reutiliza AdaptivePageScaffold, AppCard, AppButton, Riverpod y Dio.
Permite seleccionar únicamente vehículos del escenario, muestra el rango observado,
recibe distancia prevista y consulta Laravel con **Calcular predicción**. Valida
positividad, finitud y rango; Laravel vuelve a validar. Admite coma decimal.
Muestra MXN, modelo, versión y origen, bloquea doble envío, conserva formulario
ante errores y permite otra consulta. Al editar entradas se elimina el resultado
anterior para no asociarlo a kilómetros diferentes.

Advertencia siempre visible:

> Predicción experimental basada en datos sintéticos. No representa un gasto real ni una estimación validada para operaciones de la empresa

Sección desplegable **Información del modelo**: técnica, versión, observaciones,
variables, métricas experimentales obtenidas del backend y limitaciones. Explica
MAE/RMSE/R² sin garantías de precisión, porcentajes de confianza ni probabilidades.
Hay mensajes de modelo no disponible, errores de autorización y conexión/reintento.
No existe botón para guardar el resultado como carga real.

## F. Pruebas ejecutadas

| Comprobación | Resultado |
|---|---|
| Flutter analyze --no-pub | Sin incidencias |
| Suite Flutter completa | 65 pruebas aprobadas |
| Laravel, académicas y regresión móvil/datasets/tiempos | 39 pruebas, 355 aserciones aprobadas |
| Python fase 5 | 3 pruebas aprobadas |
| Tailscale Check y Build | IP esperada online; MySQL local SELECT 1; API 401 JSON |
| GET/POST académicos vía IP Tailscale, sin token | Ambos 401 JSON |
| Huella de tablas operativas antes/después | 9 vehículos y 1 carga existente sin cambios |
| Hashes dataset, metadatos y artefactos fase 4 | Todos conservados |

Las siete pruebas Laravel académicas comprueban el modelo **real**, ocho vehículos,
igualdad con el adaptador Python directo con tolerancia absoluta `1e-8 MXN`,
autenticación/rol, expiración, entradas inválidas, fuera de rango, modelo/intérprete
ausentes, fallos del proceso, timeout, metadatos e integridad. Un listener SQL
durante las consultas válidas confirma únicamente SELECT/PRAGMA, ningún INSERT,
UPDATE o DELETE; last_used_at permanece null. Usan tokens reales de prueba en
SQLite `:memory:`, nunca usuarios o tokens nuevos en MySQL local.

Python prueba los ocho vehículos en mínimo, punto medio y máximo, validación,
contrato CLI/JSON y conservación de hashes, sin entrenar. Flutter intercepta solo
el transporte HTTP: las predicciones exitosas de sus pruebas ejecutan el puente
Python y el modelo original, no una respuesta numérica fija. Comprueba validación,
advertencia, resultado MXN, segunda consulta, indisponibilidad y conexión fallida.
Estas pruebas Flutter requieren los artefactos privados y el venv local de Windows.

Se reejecutaron pruebas existentes de combustible, kilometraje, analítica,
preparación de datasets y tiempos operativos; no se declara ejecutada toda la
suite general de Laravel (autenticación web/perfiles/publicaciones no forman parte
del comando). Tampoco estas pruebas equivalen al recorrido real en Android.

Huella de referencia de solo lectura:
`storage/app/academic_synthetic/fuel/references/20261108_202129_0ece93.json`.

### Comandos reproducibles

Desde la raíz Laravel:

```powershell
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B -m unittest discover -s scripts/academic/phase5 -p 'test_*.py' -v
php artisan test --filter='AcademicFuelTest|MobileFuelTest|MobileMileageValidationTest|MobileAnalyticsTest|FuelDatasetTest|OperationalDatasetTest|OperationalTimeTest'
php artisan route:list --path=academico -v
php scripts/academic/export_fuel_references.php --verify=storage/app/academic_synthetic/fuel/references/20261108_202129_0ece93.json
```

Desde `mobile_apps/saico_vehiculos_mobile/`:

```powershell
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" analyze --no-pub
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" test --no-pub --dart-define=API_BASE_URL=http://100.124.207.117:8000/api/mobile/v1 --dart-define=USE_MOCK_DATA=false
.\tailscale_mobile.ps1 -Action Check
.\tailscale_mobile.ps1 -Action Build
```

## G. APK y verificación

Compilación incremental del proyecto existente, sin recrearlo, mediante el script
Tailscale existente. Debug, `USE_MOCK_DATA=false`, sin descargar dependencias nuevas.

Ubicación exacta:

`C:\xampp\htdocs\SAICO-BETA\mobile_apps\saico_vehiculos_mobile\build\app\outputs\flutter-apk\app-debug.apk`

SHA-256:
`6C21305EE3CE404AF190BA1A79C6002367DC246E23BD6E500F1DC36B966E8B5B`.

- Paquete conservado: `com.saico.saico_vehiculos_mobile`; versión 1.0.0 (1).
- URL privada encontrada en kernel Dart: `http://100.124.207.117:8000/api/mobile/v1`.
- Se verificaron también ruta académica, título y marca SINTETICO_ACADEMICO en APK.
- No hay archivos joblib dentro de la APK: la inferencia ocurre en Windows.
- Manifest inspeccionado con aapt: INTERNET, debuggable y HTTP permitido en debug.
- apksigner: firma válida v1/v2, certificado Android Debug, RSA 2048.
- SHA-256 del certificado: `3976ac1b8cd746517829e2e734691b446c145e343993b76503fb59f64bd17013`.
- apksigner emitió advertencias de entradas META-INF no cubiertas como entradas JAR;
  su verificación final fue correcta. No es APK release ni firma de distribución.
- ADB mostró lista vacía: no se instaló automáticamente ni se probó en teléfono.

La PC debe mantener el backend existente activo, el venv y artefactos accesibles,
y Tailscale conectado. No se cambió la red, firewall, IP ni configuración de MySQL.

## Archivos de esta fase

Nuevos:
- `config/academic_fuel.php`.
- `scripts/academic/phase5/infer.py`, `test_inference.py`.
- `app/Http/Middleware/AcademicFuelAccess.php`.
- `app/Services/Mobile/AcademicFuelService.php`.
- `app/Http/Controllers/Mobile/Vehiculos/AcademicFuelController.php`.
- `tests/Unit/AcademicFuelTest.php`.
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/data/academic_fuel_repository.dart`.
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/academic_fuel_screen.dart`.
- `mobile_apps/saico_vehiculos_mobile/test/academic_fuel_test.dart`.
- `FASE_5.md` y snapshot privado de referencias indicado arriba.

Modificados: `routes/api_mobile.php`, router Flutter `lib/app/router/app_router.dart`
y acceso en `lib/features/vehicle_requests/presentation/vehicle_operations_home_screen.dart`.
Generados habituales de compilación y cachés de herramientas no son código operativo.
No se modificaron los scripts/modelos/dataset originales de fase 4.

## Limitaciones y pruebas manuales pendientes

Los buenos errores sintéticos no validan desempeño real. Precios y rendimientos
son hipotéticos, hay observaciones relacionadas y pocos vehículos; la distancia
planificada tampoco fue evaluada prospectivamente. No se predice para un vehículo
nuevo ni fuera de rango; no hay intervalos de confianza o probabilidades numéricas.
Un proceso Python por consulta añade latencia; esta solución es local académica,
no un servicio de inferencia de producción ni una prueba de carga/concurrencia.

Pendiente en Android, con usuario local autorizado existente:
1. Instalar/actualizar la APK conservando el identificador y comprobar inicio de sesión.
2. Abrir Solicitar → Predicción de combustible y verificar advertencia y catálogo.
3. Seleccionar vehículo 1 y 300 km: consultar, comprobar MXN/modelo/versión; repetir
   con 320 km sin reiniciar. No registrar esos resultados como combustible.
4. Probar 0, negativos, texto y valores fuera del rango: debe informar sin calcular.
5. Abrir Información del modelo y contrastar versión/32 observaciones/métricas.
6. Repetir con Wi-Fi y datos móviles manteniendo Tailscale; comprobar errores y
   reintento al desconectar/reconectar. No modificar las políticas del tailnet.
7. Revisar apariencia con teclado, orientación horizontal y texto ampliado.
8. Comprobar que un rol no autorizado no vea acceso y reciba 403 si intenta la API.
9. Consultar funciones anteriores en modo lectura. No crear cargas, solicitudes o
   checklists ficticios para probar esta fase.

La disponibilidad del modelo se simuló en pruebas aisladas, no eliminando archivos
originales. No se realizó login HTTP real ni se crearon tokens en MySQL para la
comprobación por Tailscale; el flujo autenticado está cubierto por pruebas de kernel
Laravel y queda pendiente en el dispositivo físico.
