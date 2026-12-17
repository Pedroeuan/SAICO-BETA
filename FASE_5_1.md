# Fase 5.1 — Predicciones automáticas y selectores

## Resultado

Nueva pantalla **Predicciones**, abierta sin introducir kilómetros: consulta Laravel
automáticamente y muestra el periodo **Próximos 7 días**, fecha de consulta y tarjetas
por vehículo. **El pronóstico numérico queda deshabilitado por falta de historial
validado.** No se inventaron kilómetros, gastos, métricas o recorridos.

Se unificaron todos los desplegables encontrados y se generó una nueva APK debug.
No se modificaron registros, esquema MySQL, producción, Tailscale o modelos originales.

## A. Diagnóstico del historial

Revisión local mediante snapshot MySQL de solo lectura con rollback, reutilizando
`SalidasDataset` y `OperationalDataset`. Se analizaron salidas, checklists, odómetros,
fechas registradas y tiempos operativos declarados. Una fecha de cierre/captura no
se convirtió en fecha física del recorrido.

Snapshot privado:
`storage/app/academic_synthetic/forecast_readiness/20261108_205529_e68b6e.json`.
Este archivo contiene **historial NO_VERIFICADA**, separado del dataset sintético
de combustible; su carpeta de almacenamiento académico no certifica procedencia
sintética ni aprueba entrenamiento. No se utilizó como conjunto de entrenamiento.

| Tabla revisada | Filas |
|---|---:|
| vehiculos | 9 |
| salidas_vehiculos | 18 |
| salidas_checklists | 36 |
| checklist_condiciones | 36 |
| salidas_tiempos_operativos | 3 |
| cargas_combustible | 1 |

Las 18 salidas tienen una diferencia numérica candidata de odómetros (entre 1 y
44 km). Esto no prueba cobertura, procedencia ni una serie temporal válida.
Solo **un intervalo** tiene simultáneamente kilómetros candidatos y cronología
operativa elegible. Hay 17 salidas sin evento único de salida y 16 sin evento único
de entrada; las exclusiones se solapan. Ninguna observación está aprobada para
entrenamiento. No se identificó ningún vehículo listo para pronóstico.

| Vehículo ID | Salidas / candidatos km | Con cronología operativa elegible | Aprobados |
|---|---:|---:|---:|
| 1 | 3 | 1 | 0 |
| 2 | 2 | 0 | 0 |
| 3 | 0 | 0 | 0 |
| 4 | 3 | 0 | 0 |
| 5 | 9 | 0 | 0 |
| 6 | 1 | 0 | 0 |
| 7 | 0 | 0 | 0 |
| 8 | 0 | 0 | 0 |
| 9 | 0 | 0 | 0 |

Los cierres candidatos registrados abarcan marzo a noviembre de 2026, con huecos
por unidad; ese rango no demuestra observación continua de semanas. No se rellenan
los días ausentes con cero. Puede haber recorridos no capturados, capturas tardías
y registros de pruebas cuya procedencia aún debe revisarse.

## B. Viabilidad y preparación del modelo semanal

Se implementaron preparación y comprobaciones, **no un entrenamiento con datos
insuficientes**. `check_readiness.py` verifica distancias, duplicados, procedencia y
disponibilidad temporal de etiquetas. Rechaza mezcla sintética o aprobación no
revisada. Devuelve `modelo_entrenado=false`, `pronostico_habilitado=false`,
`metricas=null`; MAE/RMSE/R² semanales no existen todavía.

Para un experimento posterior se necesitará:
1. Validar procedencia, fechas efectivas, odómetros, captura y disponibilidad de cada
   etiqueta, manteniendo trazabilidad sin corregir silenciosamente los originales.
2. Acreditar cobertura del historial por vehículo y distinguir días sin uso de días
   sin registro. Definir tratamiento de recorridos que cruzan días/semanas.
3. Contar con suficientes periodos completos y diversidad para entrenamiento,
   comparación temporal y prueba final independiente; no basta aumentar el conteo.
4. Comparar referencia sencilla (última semana completa) con regresión lineal
   Scikit-learn sobre retardos conocidos al momento de pronosticar, sin variables futuras.
5. Evaluar con ventanas expansivas y prueba cronológica de siete días; ajustar
   transformaciones solo con entrenamiento. Separar ventanas objetivo solapadas y
   exigir que cada etiqueta de entrenamiento estuviera disponible antes del origen
   de prueba. Nunca dividir aleatoriamente intervalos relacionados.
6. Reportar MAE y RMSE por unidad y agregadas, comparación con referencia y errores
   individuales. R² sería secundario y puede ser negativo/indefinido; no es confianza.

Es un procedimiento pendiente, no resultados ejecutados. Esta versión de preparación
**no se habilita automáticamente al alcanzar un número de filas**: necesita aprobación
de datos, cobertura y evaluación documentada antes de agregar el modelo semanal.
No se instalaron dependencias nuevas.

## C. Compatibilidad con combustible

Se conservan intactos los tres modelos de fase 4. El modelo kilómetros + vehículo
sigue disponible en el cálculo manual académico de fase 5 y sus pruebas ejecutan
el artefacto real, sin reentrenar.

No se encadenó con el historial: fue ajustado con 32 **intervalos sintéticos**, no
con semanas reales. Su intercepto, rango por intervalo y precios hipotéticos no
pueden aplicarse sin validación a un total semanal. Sumar intervalos tampoco es
equivalente a predecir una semana con un único intercepto. Se necesitarían objetivos,
periodos, procedencia y condiciones compatibles y evaluación conjunta de ambos pasos.

Así, kilómetros previstos y gasto semanal son **null**, no cero, ni distancias fijas
de demostración. Los gastos estimados no se guardan como cargas reales.

## D. Pantalla y API

Nueva ruta de consulta:
`GET /api/mobile/v1/academico/combustible/predicciones`.

Reutiliza autenticación Sanctum sin actualización de last_used_at y el permiso
`vehiculos-admin-access` de fase 5. Solo entornos local/testing; no amplía permisos.
No solicita parámetros, no ejecuta Python/entrenamiento en la consulta y solo lee
el historial. El catálogo procede de Laravel, incluidos vehículos sin salidas.
No modifica las opciones de otros catálogos.

Salida: periodo desde mañana hasta el séptimo día inclusive, zona horaria, fecha
de consulta, ámbito académico, entrenamiento deshabilitado y tarjetas con vehículo,
estado `DATOS_INSUFICIENTES`, motivo, kilómetros/gasto/modelos null y conteos de
preparación. Las filas individuales de diagnóstico no se exponen en el endpoint.
Se usa el servidor para definir el periodo; actualizar la pantalla actualiza la
consulta, no significa haber entrenado un modelo nuevo.

Flutter:
- Inicio administrativo → **Predicciones** → ruta existente `/academic-fuel`.
- Encabezado corto, periodo, actualización y zona horaria comunes a las tarjetas.
- Carga automática, botón Actualizar, gesto de actualización y reintento ante error.
- Tarjetas compactas: nombre, **Datos insuficientes**, motivo breve, kilómetros/gasto
  con raya y modelo semanal no disponible. No hay campos manuales en esta pantalla.
- Una columna en teléfonos; dos con ancho suficiente y texto normal. Con letra
  ampliada vuelve a una columna; contenido desplazable y nombres con ellipsis.
- Identificación académica visible y explicación secundaria desplegable.
- **Cálculo manual académico** se conserva como enlace secundario en
  `/academic-fuel/manual`, con advertencia sintética completa y datos de fase 4.
- El cliente rechaza respuestas con números o estados de pronóstico no habilitados
  para no mostrar como disponibles resultados que esta versión no puede validar.

## E–G. Desplegables, adaptabilidad y textos

Componente reutilizable: `lib/core/widgets/app_select.dart` (`AppSelect<T>`).
La búsqueda final de DropdownButton/DropdownButtonFormField encontró únicamente
la implementación interna de este componente. Se migraron los ocho puntos de uso:

| Pantalla | Campos |
|---|---|
| Solicitud | Vehículo, chofer, solicitante |
| Checklists de salida/entrada | Todos los campos que usan el helper SelectField |
| Combustible | Vehículo y tipo de combustible |
| Analítica | Vehículo, incluida selección nullable de todos los visibles |
| Cálculo académico secundario | Vehículo del escenario |
| Predicciones principal | Sin selector ni entrada de kilómetros |

Diseño uniforme: bordes redondeados, fondo discreto, foco resaltado, padding cómodo,
menú de altura limitada al teléfono, opción seleccionada con ellipsis y tooltip del
texto completo. Las opciones tienen hasta dos líneas, sin reducir tipografía; el
campo permite indicar errores y marca con asterisco cuando tiene validador obligatorio.

Para **10 o más opciones** hay botón Buscar: ventana inferior con filtro textual,
lista desplazable, texto completo de opciones y selección actual marcada. Usa
Flutter nativo, SafeArea y espacio del teclado; no se añadieron dependencias ni
animaciones propias. Se conservan IDs, opciones, callbacks, valores nullable y
validadores originales. Buscar no crea otra lista de Laravel ni cambia permisos.

Se revisaron los layouts existentes (scaffold adaptable, formularios desplazables,
grid responsive de checklists y diálogos de validación) y se reutilizaron sin
rediseñar pantallas completas. Las pruebas cubren tamaños pequeños/grandes,
orientación horizontal de formularios anteriores, nombres largos, teclado simulado,
selección/búsqueda y escalas de texto hasta 1.8 en los nuevos componentes.
No se afirma que toda combinación posible de dispositivo esté comprobada.

Textos principales simplificados: **Predicciones**, **Próximos 7 días**, **Datos
insuficientes**, **Actualizar**, **Buscar**, **Sin coincidencias**, **Solicitante**,
**Cálculo académico**. No se recortaron advertencias técnicas o legales necesarias,
ni se cambiaron reglas de validación o valores enviados por simplificar etiquetas.

## H. Resultados de verificación

| Comprobación final ejecutada | Resultado |
|---|---|
| Flutter Analyze --no-pub | Sin incidencias |
| Suite Flutter completa | **77 pruebas aprobadas** |
| Laravel académico y regresión relacionada | **42 pruebas, 374 aserciones aprobadas** |
| Python, inferencia original fase 5 | **3 pruebas aprobadas** |
| Python, preparación fase 5.1 | **2 pruebas aprobadas** |
| Huellas de las seis tablas del diagnóstico | Sin cambios |
| Hashes dataset/metadatos/artefactos fase 4 | Todos conservados |
| Preflight Tailscale del script existente | Correcto, IP esperada y API 401 JSON |
| GET predicciones por IP Tailscale, sin token | 401 JSON |
| Compilación debug y firma | Correctas, firma v1/v2 válida |

Las nuevas pruebas Flutter incluyen ocho casos de AppSelect (tamaños/letra,
validación, nombres largos, búsqueda y conservación de ID, selección nullable) y
cuatro de predicciones (rechazo de números no validados y tarjetas automáticas en
tres tamaños con letra ampliada). Las pruebas anteriores siguen comprobando que los
formularios envían sus valores correctos y conservan funciones/errores anteriores.

Laravel prueba historia vacía, kilómetros numéricos que no implican aprobación,
autenticación/rol, valores null y ausencia de escrituras SQL, incluso en el token.
Se reejecutaron comparación Laravel/Python real con tolerancia 1e-8 MXN y pruebas
de combustible, kilometraje, analítica, datasets y tiempos operativos. Los fixtures
de backend se crean únicamente en SQLite :memory:, no en MySQL.

Python comprueba falta de aprobación, distancias, duplicados, rechazo de mezcla,
historia vacía sin ceros ficticios y conservación/inferencia del modelo original.
Las pruebas necesitan los artefactos privados, snapshot de diagnóstico y venv local.
No se reejecutó el entrenamiento original ni toda la suite web general de Laravel.

Incidencias durante el trabajo: una prueba de pantalla pequeña intentaba buscar
una tarjeta todavía no construida por el scroll; se corrigió el desplazamiento de
la prueba y se repitió la suite. Ejecutar a la vez tres suites con importaciones
Scikit-learn provocó timeouts de 15/20 s. Las ejecuciones finales separadas pasaron
sin ampliar esos límites. Esto no constituye una prueba de carga; la inferencia
manual por proceso sigue siendo académica y puede fallar bajo alta carga.

### Comandos

Desde la raíz Laravel, ejecutar las suites pesadas **por separado**:

```powershell
php scripts/academic/phase5_1/inspect_history.php
# --export crea un snapshot privado nuevo; nunca sobrescribe el original.
php scripts/academic/phase5_1/inspect_history.php --verify=storage/app/academic_synthetic/forecast_readiness/20261108_205529_e68b6e.json
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B scripts/academic/phase5_1/check_readiness.py storage/app/academic_synthetic/forecast_readiness/20261108_205529_e68b6e.json
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B -m unittest discover -s scripts/academic/phase5_1 -p 'test_*.py' -v
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B -m unittest discover -s scripts/academic/phase5 -p 'test_*.py' -v
php artisan test --filter='WeeklyForecastTest|AcademicFuelTest|MobileFuelTest|MobileMileageValidationTest|MobileAnalyticsTest|FuelDatasetTest|OperationalDatasetTest|OperationalTimeTest'
```

Desde `mobile_apps/saico_vehiculos_mobile/`:

```powershell
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" analyze --no-pub
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" test --no-pub --dart-define=API_BASE_URL=http://100.124.207.117:8000/api/mobile/v1 --dart-define=USE_MOCK_DATA=false
.\tailscale_mobile.ps1 -Action Build
```

## Archivos creados y modificados

Nuevos:
- `app/Services/Analytics/WeeklyForecastReadiness.php`.
- `scripts/academic/phase5_1/inspect_history.php`, `check_readiness.py`, `test_readiness.py`.
- `tests/Unit/WeeklyForecastTest.php`.
- `mobile_apps/saico_vehiculos_mobile/lib/core/widgets/app_select.dart`.
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/predictions_screen.dart`.
- `mobile_apps/saico_vehiculos_mobile/test/app_select_test.dart`, `test/predictions_test.dart`.
- Este informe y el snapshot privado descrito arriba.

Modificados:
- `routes/api_mobile.php` y `app/Http/Controllers/Mobile/Vehiculos/AcademicFuelController.php`.
- Flutter `lib/features/academic_fuel/data/academic_fuel_repository.dart`.
- Flutter `lib/features/academic_fuel/presentation/academic_fuel_screen.dart`.
- Flutter `lib/app/router/app_router.dart`.
- Flutter `lib/features/vehicle_requests/presentation/request_vehicle_screen.dart`
  y `vehicle_operations_home_screen.dart`.
- Flutter `lib/features/checklists/presentation/checklist_form_shell.dart`.
- Flutter `lib/features/fuel/presentation/fuel_screen.dart` y `fuel_form_screen.dart`.
- Flutter `lib/features/analytics/presentation/analytics_screen.dart`.

Se conservaron cambios locales de fases anteriores. No se ejecutaron migraciones
contra MySQL, no se modificaron filas ni se crearon cargas/tickets ficticios.

## APK

Ubicación exacta:
`C:\xampp\htdocs\SAICO-BETA\mobile_apps\saico_vehiculos_mobile\build\app\outputs\flutter-apk\app-debug.apk`

SHA-256: `A40DC1C5C2D30E77E2572A729018AEC07F019F9401948E1B52DACAB1A7D2F020`.

Compilación incremental del proyecto existente, debug, `USE_MOCK_DATA=false`, sin
descargar dependencias nuevas. Dirección incorporada verificada en kernel Dart:
`http://100.124.207.117:8000/api/mobile/v1`. También se verificaron nueva ruta,
Próximos 7 días, Datos insuficientes y búsqueda de opciones dentro de la APK.

Paquete conservado `com.saico.saico_vehiculos_mobile`, versión 1.0.0 (1), permiso
INTERNET conservado. apksigner verificó firmas v1/v2 y el mismo certificado debug:
`3976ac1b8cd746517829e2e734691b446c145e343993b76503fb59f64bd17013`.
No es APK release ni predictor operativo. No se modificó configuración de red.

## Pendientes y limitaciones

- Ningún pronóstico numérico semanal está disponible. Hacen falta revisión de
  procedencia, cobertura continua, más periodos y evaluación temporal; no se
  habilitará por acumular filas sin revisar. No hay porcentajes de confianza.
- El modelo sintético original solo sirve para el cálculo académico secundario;
  no valida gastos futuros reales ni compatibilidad con semanas.
- ADB volvió a mostrar lista vacía. **No se instaló ni probó en un Android físico.**
- Pendiente: actualizar la APK, iniciar sesión con administrador existente, revisar
  tarjetas automáticas, fechas y texto ampliado; abrir búsqueda de chofer/solicitante,
  comprobar teclado y nombres largos, cancelar formularios sin registrar datos.
- Repetir por Wi-Fi/datos móviles con Tailscale, probar desconexión/reintento y
  comprobar navegación anterior en modo lectura. No crear operaciones ficticias.
- Las pruebas de escritorio y kernel Laravel no sustituyen ese recorrido Android
  ni una prueba autenticada de extremo a extremo por la red.
