# Fase 5.4 — Estimación inteligente de combustible

## 1. Objetivo y resultado

Ampliar el flujo existente de Predicciones sin duplicar la aplicación ni modificar producción. Se implementaron:

1. **Estimación de combustible** mediante el modelo Python original, con campos y resultados más claros.
2. **Litros y presupuesto** mediante fórmulas verificables, disponibles únicamente con rendimiento histórico utilizable.
3. **Comparación de dos vehículos** a una distancia común, con cualquier distancia positiva; fuera de los rangos se marca como extrapolación.
4. **Consulta de rendimiento histórico**, intervalos y precios registrados.
5. **Estimado vs. registrado**, con limitación histórica explícita y evaluación sintética original separada y graficada.

**Resultado real comprobado por HTTP:** Nissan March, 420 km → `692.2386748824877 MXN`, presentado como **$692.24 MXN**; 600 km → `1122.8454613361328 MXN`, marcado como extrapolación. No es un valor fijo ni una medición real. La comparación de vehículos también ejecuta Python para ambos vehículos.

**Limitación decisiva:** actualmente no hay intervalos históricos defendibles para calcular consumo ni etiquetas de gasto real comparables con recorridos. Por ello no se muestran litros, presupuestos ni errores históricos inventados. Estas funciones muestran su estado de disponibilidad y sus requisitos; no se afirma que ya exista una validación histórica.

## 2. Revisión inicial y referencia conservada

Se revisaron la pantalla y repositorio Flutter existentes, rutas, controlador, middleware, servicio Python/Laravel, variables y coeficientes originales, `FuelDataset`, relaciones de checklists y pruebas de las fases anteriores.

La referencia inicial se guardó **antes de cambiar la implementación** en:

`storage/app/academic_historical/fase5_4/baseline.json`

Contiene huellas de las tablas académicas y hashes de archivos clave, `.env`, metadata, coeficientes y APK Fase 5.3. No contiene contraseñas ni tokens. El script `baseline.php` se niega a sobrescribir una referencia existente.

Estado comprobado:

- 76 cargas históricas; **65 sin odómetro y 76 sin estado de tanque lleno**.
- 50 salidas, 98 checklists y 98 condiciones conservados.
- Tres enlaces exploratorios con salidas, **todos sin confirmar**.
- SCUBY continúa pendiente; no se importaron registros para completar cifras.

## 3. Modelos y datos

Se utiliza `lineal_km_vehiculo`, versión `fase4_v1`, de Scikit-learn. Entradas: identificador categórico del vehículo y kilómetros del recorrido. Salida: MXN. Python carga el artefacto original con verificación de procedencia, hashes y versiones; no se reentrena al consultar.

Artefactos: `storage/app/academic_synthetic/fuel/experiments/fase4_v1/`.

Se conservan los tres modelos originales:

- Referencia del costo medio.
- Regresión lineal por distancia.
- Regresión lineal por vehículo y distancia.

El modelo activo tiene pendiente común `2.392259924742472 MXN/km` e interceptos categóricos por vehículo. Para el March, intercepto `-312.51049350935045 MXN`. Esta expresión explica el modelo, pero **la aplicación no sustituye Python por una fórmula Flutter ni por valores constantes**.

Vehículos 1–7 y 9 compatibles. Vehículo 8 eléctrico excluido. Los rangos son específicos de cada vehículo y se muestran dinámicamente; para el March son **284–437 km**. Son recorridos de entrenamiento, no autonomía ni límites físicos. La aplicación permite calcular cualquier distancia positiva: dentro del rango el resultado es interpolación; fuera del rango se marca explícitamente como **extrapolación** de la recta. Solo se rechaza una distancia si produciría un costo negativo (por ejemplo, 1 km en el March), porque un importe negativo no es válido.

Los supuestos de combustible del escenario se obtienen del catálogo original verificado y se identifican como no confirmados. No se reutilizan sus rendimientos hipotéticos como si fueran históricos.

### Procedencia

- Regresión: 32 intervalos **sintéticos**; precios y rendimientos del escenario no verificados en operaciones reales.
- Historial: cargas del Excel integradas en la instancia académica Fase 5.2.
- Checklists: copia histórica SQL. Sus niveles fraccionarios no son volúmenes exactos.
- Ninguna consulta de esta fase altera esos registros.

## 4. Estimación y experiencia de usuario

La ruta existente `/academic-fuel/manual` se conserva con el título **Estimación de combustible**.

- Descripción breve y selector reutilizado `AppSelect`, con búsqueda y nombres sin IDs innecesarios.
- Pasos numerados: **1. Vehículo** y **2. Distancia del viaje**.
- Ayudas de vehículo y distancia mediante iconos.
- Campo «Kilómetros del recorrido»: obligatorio, finito y positivo. No hay límite fijo: cualquier distancia se calcula y, si queda fuera del rango observado, se advierte que es extrapolación.
- Texto simple con el intervalo observado del vehículo: «Datos de entrenamiento: X a Y km. Puedes calcular cualquier distancia; fuera de ese intervalo el resultado es una extrapolación.»
- Botón «Calcular estimación»; evita envíos repetidos mientras calcula.
- Resultado destacado: costo MXN, vehículo y distancia, sin identificadores internos de procedencia.
- Nota breve de apoyo a planeación en la parte inferior, sin bloques largos en la cabecera.
- Los resultados anteriores se limpian al cambiar las entradas.

## 4.1 Gráfica siempre visible, punto y recta

Al elegir un vehículo, la tarjeta **«Gráfica de costo por distancia»** aparece de inmediato con su recta y sus puntos, sin esperar a pulsar el botón. Antes de elegir un vehículo, la misma tarjeta muestra un espacio con la indicación «Elige un vehículo para ver su gráfica». Esto reproduce el diseño del profesor de forma sencilla:

- Los **cuatro puntos de entrenamiento** del vehículo, con distancia y costo MXN.
- Los **registros reales del usuario** (si existen) como puntos ámbar, derivados del odómetro entre cargas consecutivas y marcados como aproximados.
- La **recta ajustada** `y = m·x + b`, trazada por Flutter a partir de los coeficientes reales.
- Al calcular, un **punto rojo** marca el recorrido capturado y se trazan **líneas discontinuas** hasta los ejes, con la etiqueta «km · $MXN» junto al punto. El dominio de la gráfica se amplía para incluir cualquier distancia solicitada, incluso fuera del rango.
- La **pendiente común** y el **intercepto del vehículo**, leídos de `coeficientes_finales.json` verificado por hash, dentro de «Ver detalle del cálculo».
- La **sustitución** de la distancia capturada y el resultado en MXN.
- Una advertencia visible cuando la distancia cae fuera del rango observado, indicando que el resultado es una extrapolación de referencia y no un valor observado.

Laravel recalcula `m·x + b` y **rechaza la respuesta si no coincide con la predicción de Python** (tolerancia `1e-6`), de modo que la ecuación mostrada no puede divergir del modelo. La gráfica no usa valores fijos ni una recta escrita para la presentación: puntos y coeficientes provienen de los artefactos originales verificados.

Ejemplo real del Nissan March (vehículo 5):

```text
Puntos de entrenamiento: (284, 413.80), (339, 541.88), (348, 492.62), (437, 669.96)
Recta del modelo: y = 2.392260·x − 312.510494
Sustitución para 420 km: y = 2.392260 × 420 − 312.510494 = $692.24 MXN
Sustitución para 600 km: y = 2.392260 × 600 − 312.510494 = $1122.85 MXN (extrapolación)
```

Importante para la exposición: en el ejercicio del profesor `Y` son litros; en SAICO `Y` son pesos MXN. El algoritmo es el mismo, pero cambia la variable objetivo. No se presentan MXN como litros. El valor 600 km del ejemplo del profesor ahora sí puede calcularse: la app lo dibuja y muestra su resultado, marcándolo como extrapolación porque excede el rango observado del vehículo.

### Registros reales del usuario

La gráfica también dibuja los abastecimientos registrados en `cargas_combustible` cuando el vehículo tiene lecturas de odómetro consecutivas. Para cada intervalo se calcula la distancia entre lecturas y se acumula el costo de las cargas intermedias; el punto se marca `aproximado: true` y `tanque_lleno: false`. Las reglas actuales excluyen odómetros no crecientes y saltos mayores a 1500 km.

Estado comprobado:

- Vehículo 3 (MITSUBISHI L200): 456 km/$1088.55, 366 km/$994.00, 932 km/$2500.58, 309 km/$779.38.
- Vehículo 5 (Nissan March): 252 km/$716.18, 248 km/$778.07.
- Ninguno tiene `tanque_lleno`, por lo que no hay intervalos válidos para recalcular el rendimiento ni reentrenar la recta.

Estos puntos son **referencia visual**, no datos de entrenamiento. Para que el modelo aprenda realmente de las cargas se necesitan muchos más registros con odómetro y tanque lleno; afirmar un aprendizaje automático con los datos actuales sería engañoso y no se hace.

Aclaración para el equipo: estos cuatro puntos provienen del experimento académico de entrenamiento, no de los 76 abastecimientos históricos. La interfaz los presenta como «datos del vehículo»; la procedencia completa se conserva en esta documentación, en el backend y en el apartado técnico. No deben describirse como gastos históricos reales.

## 5. Rendimiento histórico: algoritmo reutilizado

`FuelEstimationHistory` reutiliza **FuelDataset**, no implementa un segundo preparador de abastecimientos.

Un intervalo candidato requiere dos capturas de tanque lleno, odómetros con avance, fechas inequívocas, litros positivos y datos consistentes. Las cargas parciales intermedias se acumulan; la carga inicial se excluye del combustible repuesto del intervalo. Se excluyen duplicados, precios inconsistentes, cronologías ambiguas, faltantes, mezclas de combustible y demás alertas del preparador existente.

No se mezclan distintos tipos de combustible en un rendimiento agregado. Se calcula:

```text
rendimiento de referencia (km/L) = suma de kilómetros válidos / suma de litros repuestos válidos
```

No es la media simple de razones por intervalo. El resultado es un **balance calculado a partir de registros**, no una medición instrumental certificada. Se devuelven periodo, cantidad de intervalos, serie por intervalo y fecha final utilizada; la interfaz permite consultarlos en un desplegable.

En el historial actual, todos los vehículos devuelven **cero intervalos válidos**. La pantalla muestra «Rendimiento no disponible» y la explicación correspondiente. No se interpreta una carga aislada como consumo ni se reemplaza la ausencia con cero.

**Decisión sobre supuestos:** no se habilitó un rendimiento hipotético alternativo. Aunque el escenario sintético original contiene supuestos, utilizarlos para presupuestar con precios históricos mezclaría procedencias sin validación. La regresión sigue disponible con su procedencia académica documentada; la interfaz de producción no muestra etiquetas de datos sintéticos.

## 6. Litros y presupuesto

Las fórmulas de producción se ejecutan en Laravel a partir del historial preparado; la regresión de costo permanece en Python:

```text
litros estimados = distancia / rendimiento válido
presupuesto aproximado MXN = litros estimados × precio histórico MXN/L
```

Se usan únicamente distancias/rendimientos positivos y finitos. Sin rendimiento, litros y presupuesto son `null`, no cero. Sin precio utilizable, puede existir una estimación de litros, pero no presupuesto.

La prueba controlada de fórmulas usa un intervalo de 300 km y 30 L, que produce 10 km/L; para 420 km produce 42 L y, con un precio de prueba de 24 MXN/L, 1008 MXN. **Son fixtures de pruebas, no valores atribuidos al March ni datos introducidos en la base histórica.** Python contrasta independientemente la aritmética contra la fórmula PHP de producción.

### Precio registrado

Se busca el último precio histórico válido del vehículo, derivado de importe/litros y consistente con el precio guardado. Se excluyen fechas futuras, duplicados y valores inválidos. Si hay varias cargas en la última fecha, no se usa el ID como supuesto orden temporal: se informa la ambigüedad.

Cada precio informa fecha y combustible; se advierte que no es cotización actual. Comprobación HTTP:

| Vehículo de referencia | Cargas | Precio utilizable MXN/L | Fecha |
|---|---:|---:|---|
| 1 | 0 | No disponible | — |
| 2 | 9 | 27 | 2026-07-30 |
| 3 | 13 | 27 | 2026-07-03 |
| 4 | 15 | 27 | 2026-09-04 |
| 5 (March) | 14 | Ambiguo en última fecha | — |
| 6 | 25 | 24 | 2026-09-20 |
| 7 | 0 | No disponible | — |
| 9 | 0 | No disponible | — |

La regresión y el presupuesto se muestran como métodos distintos, **no se suman** y no se calcula una supuesta discrepancia comparable entre ellos.

## 7. Comparación de vehículos

Dos selectores con búsqueda y una distancia común. Flutter permite cualquier distancia positiva; Laravel valida que ambos vehículos pertenezcan al modelo antes de lanzar Python. Se rechazan vehículos repetidos e incompatibles. Si la distancia queda fuera del rango de alguno de los dos vehículos, la comparación se devuelve igualmente y se marca `extrapolacion=true`.

Las tarjetas presentan nombre, distancia, predicción MXN, combustible supuesto del modelo y, aparte, disponibilidad de litros/rendimiento/precio histórico. Se calcula la diferencia absoluta de las dos predicciones y se indica el menor importe **solo bajo los supuestos sintéticos del mismo modelo**.

La respuesta distingue `comparables_modelo=true` de `comparables_operativos=false`. No controla precios actuales, no normaliza combustibles diferentes y no prueba que el vehículo de menor costo sea más eficiente. Las fechas y combustibles de los precios históricos no se usan para construir una clasificación real.

Demostración válida: vehículos 1 y 5 a **350 km**, dentro de ambos rangos. A 420 km o 600 km la comparación también se ejecuta, marcándose como extrapolación porque excede el rango de alguno de los vehículos.

## 8. Estimado vs. registrado y métricas

No se relacionan cargas y recorridos por proximidad de fechas. Los tres enlaces exploratorios no se usan como etiquetas de consumo. El precio de una compra no se presenta como gasto observado de un recorrido completo.

El apartado histórico devuelve explícitamente:

- `disponible=false`.
- Lista de observaciones vacía y métricas `null`.
- Motivo: falta correspondencia validada entre recorridos y gastos consumidos.

No se dibuja una gráfica histórica vacía. Habilitar una evaluación histórica real requerirá un contrato de etiquetas verificadas y su validación; no se activa automáticamente por añadir una carga o marcar un vínculo aproximado.

### Experimento sintético original separado

Se verifica el hash de `errores_individuales.csv` y se utilizan **las predicciones temporales originales reservadas** del modelo vehículo/distancia: 24 intervalos para entrenar y 8 para evaluar. No se ejecuta el modelo final ajustado sobre 32 filas para fingir una prueba independiente sobre esas mismas filas.

Gráfica de columnas emparejadas por observación, con navegación anterior/siguiente, vehículo, fecha, distancia, estimado, observado **sintético** y diferencia firmada `estimado − observado`. Colores institucionales; cifras exactas debajo. La escala se identifica por observación. Se conserva el análisis sintético sin confundirlo con registros históricos reales.

Métricas temporales originales, sin cambios:

| Modelo | MAE MXN | RMSE MXN | R² |
|---|---:|---:|---:|
| Referencia media | 215.68625 | 256.32662 | -0.112432 |
| Distancia | 234.24505 | 273.16987 | -0.263431 |
| Vehículo y distancia | 66.86255 | 71.26331 | 0.914016 |

Python recalculó MAE, RMSE y R² a partir de las observaciones reservadas y comprobó su coincidencia con los artefactos originales. **No se obtuvieron métricas históricas nuevas.** Los modelos históricos de compras Fase 5.2 permanecen separados y no se reutilizan como modelos de consumo por recorrido.

## 9. Información del modelo y navegación

La pantalla existente se titula **¿Cómo se calcula?**, con explicación breve y «Detalles del modelo»: técnica, entradas, versión, origen, observaciones, métricas y límites. Los tres modelos tienen nombres legibles. La procedencia verificable permanece en los contratos del backend.

Predicciones conserva el pronóstico de siete días y agrega accesos a:

1. Estimación de combustible.
2. Comparar vehículos.
3. Rendimiento histórico.
4. Estimado vs. registrado.
5. ¿Cómo se calcula?

Los tres apartados de consulta comparten **una sola pantalla con pestañas**, `/academic-fuel/insights?tab=0|1|2`. Se reutilizan `AppSelect`, `AppCard`, `AppButton`, temas y navegación existentes. Sin librerías visuales nuevas ni módulos de combustible duplicados.

El pronóstico semanal sigue separado con «Datos insuficientes». El modelo de gasto no inventa kilómetros futuros.

## 10. Endpoints y seguridad

Se mantienen `/modelo`, `/predecir` y `/predicciones`. Bajo el mismo prefijo `/api/mobile/v1/academico/combustible` se añaden:

- `POST /estimar`: costo Python + historial + disponibilidad de litros/presupuesto.
- `POST /comparar`: dos vehículos y distancia común.
- `GET /rendimiento?vehiculo_id=...`: registros preparados y referencias históricas por vehículo compatible.
- `GET /evaluacion`: evaluación histórica no disponible y experimento sintético verificado.

Se conserva el middleware de aislamiento académico y el permiso existente `vehiculos-admin-access`. No se concedieron permisos nuevos. Las consultas no escriben ni actualizan el timestamp de tokens. Errores del modelo conservan la respuesta pública sanitizada.

## 11. Archivos de esta fase

### Backend

- `app/Services/Analytics/FuelEstimationHistory.php` (nuevo).
- `app/Services/Mobile/AcademicFuelService.php`: combustible supuesto del catálogo y lectura verificada de evaluación reservada; inferencia original conservada.
- `app/Http/Controllers/Mobile/Vehiculos/AcademicFuelController.php`.
- `routes/api_mobile.php`.
- `tests/Unit/FuelEstimationTest.php` (nuevo).

### Flutter

- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/data/academic_fuel_repository.dart`.
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/academic_fuel_screen.dart`.
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/fuel_reference_cards.dart` (nuevo, compartido).
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/fuel_insights_screen.dart` (nuevo).
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/regression_details.dart` (nuevo: ecuación, sustitución, puntos y recta).
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/model_information_screen.dart`.
- `mobile_apps/saico_vehiculos_mobile/lib/features/academic_fuel/presentation/predictions_screen.dart`.
- `mobile_apps/saico_vehiculos_mobile/lib/app/router/app_router.dart`.
- `mobile_apps/saico_vehiculos_mobile/test/academic_fuel_test.dart`: se conservan validación, Python real, errores y reintento; se adaptan etiquetas/contrato ampliado.
- `mobile_apps/saico_vehiculos_mobile/test/fuel_estimation_54_test.dart` (nuevo).

### Verificación

- `scripts/academic/phase5_4/baseline.php`.
- `scripts/academic/phase5_4/verify.php`.
- `scripts/academic/phase5_4/test_estimation.py`.
- `scripts/academic/phase5_4/test_live.py`.
- `scripts/academic/phase5_4/build_academic.ps1`.

No se descartaron cambios previos del repositorio ni se modificaron los modelos o las migraciones originales.

## 12. Pruebas ejecutadas

### Laravel (verificación de esta revisión)

```text
php artisan test --filter='AcademicFuelTest|FuelEstimationTest'
```

- `AcademicFuelTest`: **8 aprobadas**, incluida la extrapolación a 600 km y el rechazo del costo negativo.
- `FuelEstimationTest`: **4 aprobadas / 51 aserciones**, incluida la comparación a 420 km marcada como extrapolación y la comprobación de ausencia de escrituras.

No se repitió aquí la suite completa de 52 pruebas de la revisión anterior. La suite web sigue bloqueada por la base operativa en `3306` detenida; no es un fallo del módulo de combustible.

### Flutter

```text
flutter analyze --no-pub
flutter test --no-pub test/academic_fuel_test.dart test/fuel_estimation_54_test.dart
```

Analyze: **sin problemas**. Las dos suites ejecutadas suman **10 pruebas aprobadas**, incluidas validación de 600 km, extrapolación visible, gráfica con punto solicitado, comparación a 420 km, textos y diseño a 320×700 con escalas 1.0 y 1.8. Las pruebas de cálculo exitoso ejecutan el modelo Python original; los fixtures visuales no se usan en la APK.

### Python

```text
storage/app/academic_synthetic/fuel/venv_fase4/Scripts/python.exe -B scripts/academic/phase5_4/test_estimation.py
storage/app/academic_synthetic/fuel/venv_fase4/Scripts/python.exe -B scripts/academic/phase5_4/test_live.py
```

- `test_estimation.py`: **4 aprobadas**, incluida la extrapolación a 600 km.
- `test_live.py`: **3 aprobadas**, incluida la comparación HTTP a 600 km con `extrapolacion=true`.
- Comprobación HTTP adicional: `predecir` con vehículo 5 y 600 km devuelve `1122.8454613361328 MXN` con `fuera_de_rango=true`; `modelo` devuelve los 4 registros aproximados del vehículo 3 y los 2 del vehículo 5.

## 13. Integridad y entorno

Ejecutado `phase5_4/verify.php`:

- Tablas históricas académicas sin cambios desde la referencia inicial.
- 76 cargas y tres enlaces sin confirmar conservados.
- Doce artefactos originales del experimento verificados por hash.
- `.env`, metadata, coeficientes y APK Fase 5.3 sin cambios.
- La única deriva en la instancia académica son tokens de sesiones de pruebas (`personal_access_tokens`); las tablas históricas no cambian.

El verificador `phase5_2/verify_independent.php` compara el origen académico original contra la huella guardada, por lo que necesita la instancia XAMPP heredada en el puerto `3306`. Esa instancia está detenida y su tabla de sistema `mysql.db` requiere reparación; para no modificar XAMPP se ejecutó la misma comprobación de solo lectura sobre una **copia temporal** de sus datos (puerto `3308`, `--skip-grant-tables`), apagada y eliminada al terminar:

- Origen académico original: **sin cambios**, 23 tablas y cero derivas frente a `independent_copy_integrity.json`.
- Destino académico: tablas históricas sin cambios; deriva limitada a `personal_access_tokens` (soporte, no histórico).
- 76 cargas, cero enlaces confirmados, cero relaciones huérfanas, SCUBY pendiente.

No se reparó ni se alteró la instancia XAMPP, y no se afirma que el verificador original se haya ejecutado en su puerto `3306` en esta sesión.

Informes: `storage/app/academic_historical/fase5_4/{baseline,final_integrity}.json` y `storage/app/academic_historical/fase5_2/independent_final_integrity.json`.

Se conserva MariaDB `127.0.0.1:3307`, Laravel por Tailscale en puerto `8001`, `USE_MOCK_DATA=false`. No se reparó XAMPP, no se importó a producción y no se cambiaron servicios o conexiones anteriores.

## 14. APK generada y comprobada

**Ruta exacta:**

```text
C:\xampp\htdocs\SAICO-BETA\mobile_apps\saico_vehiculos_mobile\build\app\outputs\flutter-apk\app-fase5-4-debug.apk
```

SHA-256:

```text
547077E946EA163A4003F668A17C192F52FD1B5FDC5715BF168A0B07AA1C6E7F
```

Esta compilación incluye la gráfica siempre visible, el punto rojo con guías discontinuas, la extrapolación a cualquier distancia (500/600 km), los registros reales aproximados y los textos de producción sin etiquetas de datos sintéticos o experimentales.

Generada después de las pruebas con `scripts/academic/phase5_4/build_academic.ps1`:

```text
flutter build apk --debug --no-pub --dart-define=API_BASE_URL=http://100.124.207.117:8001/api/mobile/v1 --dart-define=USE_MOCK_DATA=false
```

Comprobaciones ejecutadas:

- Preflight académico, conteos y HTTP 401 sin autenticación.
- URL académica encontrada en `assets/flutter_assets/kernel_blob.bin` de la APK compilada.
- `aapt`: paquete `com.saico.saico_vehiculos_mobile`, etiqueta SAICO, minSdk 21, targetSdk 35.
- `apksigner verify --print-certs`: firma Android Debug válida; advertencias estándar de entradas META-INF sin protección individual.
- Certificado SHA-256: `3976ac1b8cd746517829e2e734691b446c145e343993b76503fb59f64bd17013`.
- APK Fase 5.3 conservada, SHA-256 `065F7189B9CED2F6D0D7417D27F7C2EAE0BA6273DD66905379BD255C1528BD37`.
- Descarga servida en `http://100.124.207.117:8002/app-fase5-4-debug.apk`: HTTP 200, `111688027` bytes y misma fecha que el archivo local, por lo que se distribuye la compilación nueva.
- `adb devices`: sin dispositivos. **No se afirma prueba física de esta nueva APK.**

## 15. Demostración para el profesor

1. Mantener activos Tailscale, MariaDB académico 3307 y Laravel 8001. Instalar la APK Fase 5.4 en un Android autorizado e iniciar sesión con una cuenta que ya tenga permiso del módulo.
2. Abrir Predicciones → Estimación de combustible. Elegir Nissan March: la gráfica aparece de inmediato con la recta y los cuatro puntos. Introducir 420 km y calcular. Debe mostrarse aproximadamente **$692.24 MXN**, procedente de Python.
3. Señalar el **punto rojo** del recorrido (420 km, $692.24) y sus líneas discontinuas hasta los ejes. La ecuación `y = 2.392260·x − 312.510494` aparece bajo la gráfica; abrir **«Ver detalle del cálculo»** para mostrar la sustitución `y = 2.392260 × 420 − 312.510494 = $692.24 MXN`. Aclarar que en el ejercicio del profesor `Y` eran litros y aquí son MXN, pero el algoritmo es la misma regresión lineal.
4. Probar una distancia fuera del rango, por ejemplo **600 km**. Ya no se rechaza: el punto se dibuja sobre la recta extendida, se muestra aproximadamente **$1122.85 MXN** y aparece la advertencia de **extrapolación**. Si el vehículo elegido tiene cargas con odómetro, también se ven sus puntos ámbar como «Tus registros» aproximados.
5. Revisar litros y presupuesto: explicar por qué dicen «Rendimiento no disponible». No hay registro de tanque lleno en las cargas históricas.
6. Abrir Comparar vehículos, seleccionar RAM VAN/SCUBY y Nissan March, introducir **350 km**. Se ejecutan dos predicciones y aparece la diferencia del modelo. Explicar que un menor importe estimado no demuestra eficiencia real.
7. Consultar Rendimiento histórico para RAM/PULGA: se muestran sus 25 cargas y precio histórico registrado de 24 MXN/L del 2026-09-20, pero sin litros ni presupuesto inventados. Este precio no se presenta como actual.
8. En Estimado vs. registrado, consultar evaluación. Mostrar la limitación histórica; desplegar **«Evaluación original del modelo»** y recorrer las ocho parejas de columnas con sus cifras exactas.
9. Abrir ¿Cómo se calcula? y explicar entrenamiento/evaluación reservada, MAE/RMSE/R² y procedencia. No atribuir estas métricas al Excel real.
10. Volver al pronóstico semanal: permanece separado y con datos insuficientes.

## 16. Limitaciones pendientes

- Faltan intervalos de abastecimiento válidos y correspondencias verificadas de gasto consumido por recorrido. No hay km/L histórico, presupuesto defendible ni métricas históricas nuevas en los datos actuales.
- Se necesita registro consistente de odómetros, litros, combustible, tanque lleno y cronología; confirmar únicamente un vínculo de fechas no resuelve el balance de consumo.
- Las cargas reales se grafican como puntos **aproximados** (odómetro entre cargas), pero no reentrenan el modelo: solo hay ~7 intervalos en 2 vehículos y ninguno con tanque lleno. Para un aprendizaje automático real se requieren más registros completos.
- Las extrapolaciones son referencias matemáticas de la recta, no mediciones ni garantías. El resultado se marca como tal en la interfaz.
- Los rangos estrechos del experimento sintético restringen la interpolación, pero ya no impiden calcular otras distancias.
- No se normaliza la comparación por precios actuales ni se certifica eficiencia. Los supuestos del modelo provienen del escenario académico documentado.
- El servidor debe estar accesible por Tailscale; la inferencia no es offline.
- No hay modelo semanal de distancia validado.
- Validación física Android pendiente para esta APK; la comprobación Android aportada por el usuario corresponde a la versión anterior.
