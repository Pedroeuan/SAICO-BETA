# Fase 5.2 — Entorno histórico independiente

## Resultado y alcance

Instancia MariaDB independiente iniciada, copia académica verificada, Laravel
académico activo, modelos históricos evaluados y APK debug generada.
**No se reparó `mysql.db`, no se modificaron permisos de XAMPP y no se detuvieron
servicios ni se reasignaron sus puertos. No se sobrescribió `.env`.**

La aplicación consulta el backend real, no respuestas mock. La procedencia se
conserva internamente, sin agregar banners de simulación a las pantallas operativas.
El cálculo sintético manual anterior sigue claramente identificado cuando se abre;
no se disfraza de predicción histórica. El pronóstico automático semanal permanece
en **Datos insuficientes**, sin cifras de distancia o gasto inventadas.

## 1. Arquitectura y aislamiento

| Componente | Configuración |
|---|---|
| XAMPP existente | Sin reparación ni cambios de configuración/puerto |
| Base original | `saico_beta`, conexión existente conservada |
| Base académica de origen | `saico_beta_academic_f52` en la instancia existente; preservada |
| MariaDB independiente | `127.0.0.1:3307`, solo loopback |
| Datos independientes | `storage/app/academic_historical/fase5_2/mariadb/data/` |
| Configuración MariaDB nueva | `mariadb/data/my.ini` dentro de esa carpeta |
| Laravel existente | Su puerto 8000 no se modificó ni detuvo |
| Laravel académico separado | `http://100.124.207.117:8001` |
| API de la APK 5.2 | `http://100.124.207.117:8001/api/mobile/v1` |

Se reutilizan los binarios MariaDB ya instalados **en modo portable y de solo
lectura respecto de sus archivos de programa**. `mysql_install_db` inicializó
tablas de sistema nuevas únicamente dentro del directorio independiente. No se
registró un servicio Windows ni se requirió elevación administrativa. No se cambió
firewall, Tailscale, configuración de red ni la instalación anterior.

`clone_independent.php` copia definiciones, filas y triggers por conexiones distintas:
origen solo lectura y destino identificado por `@@port` y `@@datadir`. Rechaza
sobrescribir la base de destino si existe. La copia inicial coincidió exactamente
en las huellas de **23 tablas y 30 triggers copiados**. No copia tablas de sistema
de XAMPP: las nuevas se inicializaron desde cero.

La cuenta `saico_f52_app@127.0.0.1` tiene únicamente SELECT/INSERT/UPDATE/DELETE
sobre la base académica de la instancia 3307, sin permisos sobre sistemas u otras
bases. Se comprobó la denegación al consultar `mysql.db` en la instancia nueva.
La cuenta root independiente tiene contraseña guardada privadamente; Laravel no
usa root. Los GRANT y ajustes de cuentas de esta continuación se ejecutaron solo
en el destino nuevo, después de verificar su identidad.

Configuración de Laravel: `server_config.private.json`, aplicada a variables de
**ese proceso** mediante `serve_academic.ps1`, sin editar `.env` global ni limpiar
su caché. El archivo `.env` conservó SHA-256:
`332c9ef798c1770c9253b296e15c5006fb9fae2a0b1201ec080881513f19422e`.

`EnsureAcademicDatabase` comprueba configuración e identidad SQL real y falla con
503 si el modo histórico no apunta al destino previsto. Su prioridad está antes
de autenticación para impedir incluso actualizaciones de token en una conexión
equivocada. Fuera del modo académico es un no-op; se probó compatibilidad normal.

## 2. Fuentes y registros

- `C:\Users\MATEO\Downloads\saico_beta.sql`, 182747 bytes.
  SHA-256 `a6c7d204453bd011d87d0611f42fd0a5af73bb28159e79c905147ec7fd41c69e`.
- `C:\Users\MATEO\Downloads\Libro1(1).xlsx`, 13074 bytes, Hoja2.
  SHA-256 `b0194fe92eddb1acd0ea0bb93abcac6ecb5f3bf169179072fb4316d4dff7d5cc`.

Ambos archivos originales permanecen intactos. El lector XLSX usa zip/XML y
Decimal, conserva valores originales de celdas, fórmulas/cache, fila, bloque e ID.
No se instalaron dependencias nuevas.

| Tabla SQL original | Filas conservadas |
|---|---:|
| vehiculos | 9 |
| users | 16 históricos |
| salidas_vehiculos | 50 |
| salidas_checklists | 98 |
| checklist_condiciones | 98 |
| checklist_documentos | 150 |
| checklist_evidencias | 294 |
| checklist_herramientas | 300 |
| detalles_solicitud | 885 |
| devoluciones | 75 |
| mantenimientos | 1 |
| pagos_vehiculo | 0 |
| sessions | 19 |
| users_has_solicitud_ad | 0 |

Se preservaron IDs, relaciones, estados y valores. El SQL es parcial: conserva
referencias hacia `general_eyc`, `solicitud`, `manifiestos` y `solicitud_ad`, tablas
no incluidas. No se inventaron padres para módulos externos. Las comprobaciones
de integridad de esta fase son del módulo Vehículos, no certifican esos módulos.

**Duplicidad original:** salida 18, tipo salida, checklists 39 y 40. Ambos permanecen
en la base. La relación hasOne existente muestra un registro por salida/tipo:
hay 98 filas originales pero **97 grupos únicos visibles**. No se borró un duplicado,
se fusionaron lecturas ni se inventó otro movimiento para ocultarlo. La prueba HTTP
contrasta las respuestas con esos grupos originales, y la copia verifica las 98 filas.

## 3. Excel e historial de combustible

| Bloque | Filas | Correspondencia |
|---|---:|---|
| SCUBY | 1 | Candidata RAM VAN (SCOBBY), ID 1, **pendiente** |
| PANADERA | 15 | PEUGEOT (PANADERA), ID 4 |
| MITSU | 13 | MITSUBISHI L200, ID 3 |
| MARCH | 14 | NISSAN MARCH, ID 5 |
| PULGA RAM 700 | 25 | RAM (PULGA) 700, ID 6 |
| SHAGGY | 9 | PEUGEOT (SHAGGY), ID 2 |

**77 filas conservadas en staging y 76 cargas en historial**, igual que antes de
crear la instancia independiente. Las cinco asociaciones son léxicas únicas
revisadas contra nombres/modelos del catálogo; no certifican por sí solas una
identidad física. Los códigos de cabecera Excel no se confundieron con placas/IDs.
SCUBY no se incorporó al vehículo 1 sin confirmación.

Fechas Excel: 07/01/2026–30/10/2026. Se conservan litros, precios, importes, proveedor
y lecturas ANT/Después. El historial utiliza Después cuando existe; si falta,
devuelve null. No se reemplaza con ANT, cero o el odómetro maestro. No se actualizan
odómetros de vehículos durante el import. Excel no declara tanque lleno: queda null.
Flutter muestra **Sin dato** y **Llenado sin dato**, no cero ni carga parcial inferida.
El formulario de cargas nuevas conserva sus reglas originales.

La tabla estándar representa moneda a dos decimales, litros a tres y precio a
cuatro; las representaciones XML completas permanecen en la trazabilidad interna.
No se recalculó el precio como importe/litros ni se corrigieron valores históricos.

Alertas de preparación, conservadas sin modificar fuentes:
- 65 filas con odómetros incompletos.
- 3 con lecturas decrecientes.
- 6 con diferencia absoluta >0.50 MXN entre importe y litros × precio.
- 1 con alias pendiente.

Ejemplo: SCUBY conserva ANT=299060 y Después=6820. No se agrega un dígito ni se
supone reinicio de odómetro. La tolerancia monetaria es exploratoria, no prueba de
fraude/error ni certificación de calidad.

## 4. Correspondencias y procedencia interna

Se conservan **3 coincidencias aproximadas y 0 exactas**, todas `confirmed=0`.
La búsqueda compara vehículo, fecha registrada y ambas lecturas Excel con checklists,
con ±10 km y ±1 día. Guarda diferencias con signo, columna, ID de checklist y
nivel `APROXIMADA_EXPLORATORIA`. No asigna porcentajes de confianza ni confirma que
una compra corresponda al consumo del mismo viaje. No convierte fecha de captura
o cierre en hora física certificada.

Tablas internas, copiadas con sus registros:
- `academic_row_origins`: staging/filas Excel y actividad funcional identificada.
- `academic_fuel_links`: candidatos sin confirmar.
- `academic_change_log`: valores anteriores de UPDATE/DELETE dentro del entorno.

Los 30 triggers registran nuevos INSERT como GENERATED_FUNCTIONAL y conservan
valores anteriores de cambios. No modifican la lógica de negocio ni el origen.
No se generaron recorridos, kilómetros, checklists o cargas adicionales para esta
entrega. Se conservó el usuario funcional ID 17 creado previamente, separado de
los 16 históricos. Las pruebas HTTP crean y eliminan únicamente su token en 3307.

Credenciales locales: `storage/app/academic_historical/fase5_2/local_access.private.json`.
No se publican contraseñas en este informe ni dentro de la APK. Se puede ingresar
con una cuenta histórica cuya contraseña se conozca, o con ese acceso local.

Los registros GENERATED_FUNCTIONAL pueden localizarse por tabla/ID en el ledger.
Su eliminación/restauración exige revisar la bitácora y respetar dependencias FK;
no se ejecutó una limpieza destructiva ni se restauraron estados históricos a ciegas.

## 5. Modelos históricos evaluados

Objetivo defendible disponible: **importe de una compra condicionado a litros y
tipo de combustible**. No es consumo por salida ni gasto de los próximos siete días.
Los litros tendrían que definirse antes de comprar para un uso prospectivo.
La relación está dominada por aritmética de precios, no por una capacidad de
anticipar actividad del vehículo.

Se usaron solo filas del Excel suministrado, separadas de los datos sintéticos y
de la actividad funcional. Para este experimento curado se excluyen SCUBY y seis
filas con alerta de diferencia monetaria: **70 observaciones**, no se borran las
otras siete de staging/historial. La selección por consistencia limita a qué datos
son aplicables las métricas; no acredita el desempeño sobre todos los históricos.

Separación cronológica por fechas completas: **57 entrenamiento y 13 prueba**,
corte 11/09/2026. Una misma fecha no aparece en ambos lados. Codificación de tipo
ajustada solo con entrenamiento. Sin selección de hiperparámetros con prueba.

| Modelo o referencia | MAE MXN | RMSE MXN | R² |
|---|---:|---:|---:|
| Media de entrenamiento | 195.9289 | 222.4929 | -0.010675 |
| Regresión: litros | 60.0781 | 62.7022 | 0.919732 |
| Regresión: litros + tipo | 9.1085 | 12.3116 | 0.996905 |
| Precio ponderado previo por tipo × litros | **5.3109** | **7.6761** | **0.998797** |

La última referencia utiliza solo precios derivados del entrenamiento, no el precio
de la fila de prueba. **La regresión no mejora esa referencia aritmética más fuerte.**
El R² alto no es confianza, causalidad, probabilidad ni validación operativa.

Ecuaciones de entrenamiento:
- Simple: `ŷ = -32.88829913028587 + 26.678910938063503 × litros`.
- Cálculo OLS independiente: intercepto -32.88829913028542, pendiente 26.678910938063492.
- Categórica: `ŷ = 80.42412169298393 + 25.339091159485324 × litros − 132.2728989835122 × I(magna)`;
  diesel es referencia. No son pendientes separadas por vehículo.

Después de evaluar se ajustan artefactos finales sobre las 70 filas, distinguidos
de los parámetros temporales. Simple final: intercepto -43.667409429145096 y
pendiente 26.840234321336645. Categórica final: intercepto 79.89989152550515,
pendiente 25.32220405399996 y efecto magna -130.806581743257.

Artefactos privados en
`storage/app/academic_historical/fase5_2/experiments/compras_v1/`:
`media.joblib`, `lineal_litros.joblib`, `lineal_litros_combustible.joblib`,
`resultados.json`, `errores.csv`, `metadata.json` con versiones/hashes/categorías.
No cargar joblib de fuentes desconocidas. Los artefactos son experimentales,
`uso_operativo=false`; no se activaron como predictor semanal de la empresa.

Gráficas en español:
- [Litros frente a importe histórico](storage/app/academic_historical/fase5_2/experiments/compras_v1/compras.png).
- [MAE/RMSE temporales de modelos y referencias](storage/app/academic_historical/fase5_2/experiments/compras_v1/metricas.png).

**Pronóstico semanal:** sigue deshabilitado. Faltan cobertura continua, fechas
operativas verificadas y un objetivo de consumo/gasto semanal compatible. Una
compra no es consumo por viaje y los enlaces aproximados no lo resuelven. No se
rellenan días ausentes con cero ni se extrapola el modelo sintético por intervalo
a semanas reales. Los tres modelos y hashes originales de fase 4 se conservaron.

## 6. APK y consultas reales

Se conservaron diseño, módulos y endpoints. Cambio de configuración de build:
puerto 8001 para este entorno, misma IP Tailscale y USE_MOCK_DATA=false.
La pantalla principal de predicciones usa un encabezado de disponibilidad neutral;
no añade banners repetidos de demostración. Los datos operativos se consultan en
sus tarjetas/formularios normales y su procedencia queda en registros internos.

Pruebas HTTP autenticadas contra el servidor real 8001 comprobaron:
- Login/logout con la cuenta local, catálogo de nueve vehículos y usuarios disponibles.
- Cincuenta movimientos paginados y sus detalles/checklists/lecturas originales.
- Los 97 grupos salida/tipo del esquema existente y conservación de 98 filas en DB.
- Las 76 cargas, sin odómetros o estados de llenado ficticios y sin carga SCUBY.
- Predicciones con datos insuficientes y analítica del historial real del entorno.
- URLs de evidencias bajo el prefijo de medios independiente en 8001.

Medios: raíz separada `storage/app/public/academic_f52/`, para evitar que operaciones
de la copia borren documentos de la instalación anterior. Resources usan la URL
del disco configurado. **Faltan los 316 archivos físicos distintos referenciados**
por fotos/documentos; no vinieron con el SQL/Excel ni estaban disponibles para copiar.
Se preservaron rutas y referencias, sin fabricar imágenes/PDF. El visor informa
archivo no disponible; aportar respaldos originales permitirá completarlos.

## 7. Pruebas y conservación

| Verificación final | Resultado ejecutado |
|---|---|
| Python fase 5.2 | 11 pruebas aprobadas, incluidas 4 HTTP reales |
| Python inferencia fase 5 | 3 pruebas aprobadas |
| Python preparación fase 5.1 | 2 pruebas aprobadas |
| Laravel académico + regresión móvil/datasets/tiempos | **45 pruebas, 381 aserciones aprobadas** |
| Flutter Analyze | Sin incidencias |
| Suite Flutter completa, URL 8001 y mock=false | **91 pruebas aprobadas** |
| Copia inicial lógica | Huellas iguales en 23 tablas; 30 triggers copiados |
| Base académica de origen | Todas las huellas copiadas siguen iguales |
| Histórico en destino tras pruebas | Filas históricas, staging y enlaces sin cambios |
| Relaciones de Vehículos en destino | Sin huérfanos en verificaciones de salida/checklist/condición/evidencia/combustible |
| SCUBY/enlaces aproximados | Pendiente; tres enlaces sin confirmar |
| SQL, Excel y dataset/modelos fase 4 | Hashes originales conservados |
| .env principal | Hash conservado, sin sobrescribir |
| Firma/paquete/URL APK | Verificados |

Python incluye cálculo independiente de métricas y OLS, recarga de artefactos,
reproducibilidad exacta de métricas y particiones, PNG válidos, rechazo de mezcla,
faltantes, tolerancias, fuente intacta y protección contra sobrescritura.

Laravel prueba aislamiento antes de autenticación, preservación de null y del
precio histórico aunque difiera del importe/litros, además de las funciones previas.
Los tests de escritura usan SQLite :memory:, no registros de XAMPP. Se corrigió
el orden de middleware después de una prueba que detectó autenticación antes del
guard; luego se repitió la suite completa indicada y pasó. La primera expectativa
HTTP de 98 checklists visibles se corrigió contra la duplicidad comprobada en la
fuente, no eliminando datos ni relajando la integridad de la copia.

Las tablas de Vehículos de `saico_beta` conservan sus huellas. La comparación de
toda la base existente detectó diferencias en `publicaciones` y
`personal_access_tokens`, fuera de los datos históricos de Vehículos. No se
atribuyó una causa sin evidencia ni se revirtieron cambios de otros procesos.
Por ello **no se afirma identidad byte a byte de toda `saico_beta` durante la sesión**.
Estos scripts solo abren conexiones de lectura al origen y no ejecutan GRANT,
REPAIR ni escrituras sobre sus tablas. Resultado detallado:
`independent_final_integrity.json`.

No se ejecutó toda la suite web de perfiles/publicaciones. No se reentrenó fase 4.
No se instalaron dependencias ni se actualizaron Flutter/Python globales.

## 8. Inicio y reproducción

Los procesos independientes están iniciados. Tras reiniciar Windows, abrir dos
terminales desde la raíz del proyecto, sin iniciar copias duplicadas:

```powershell
.\scripts\academic\phase5_2\start_mariadb.ps1
# Otra terminal:
.\scripts\academic\phase5_2\serve_academic.ps1 -Action Start
```

No ejecutar nuevamente import_sql/import_excel/clone para arrancar: los datos ya
existen. Los importadores rechazan sobrescrituras; no se necesita recrear la base.
`finish_independent.php` fue una reanudación de configuración del destino, no una
reimportación ni reparación de la instalación original.

```powershell
.\scripts\academic\phase5_2\serve_academic.ps1 -Action Check
php scripts/academic/phase5_2/verify_independent.php
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B -m unittest discover -s scripts/academic/phase5_2 -p 'test_*.py' -v
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B -m unittest discover -s scripts/academic/phase5 -p 'test_*.py' -v
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B -m unittest discover -s scripts/academic/phase5_1 -p 'test_*.py' -v
php artisan test --filter='HistoricalIsolationTest|WeeklyForecastTest|AcademicFuelTest|MobileFuelTest|MobileMileageValidationTest|MobileAnalyticsTest|FuelDatasetTest|OperationalDatasetTest|OperationalTimeTest'
.\scripts\academic\phase5_2\build_academic.ps1
```

Ejecutar suites pesadas por separado para no provocar timeouts de importación Python.
El entrenamiento `historical_models.py` rechaza sobrescribir `compras_v1`; sus pruebas
de repetición usan una carpeta temporal académica. Para una nueva versión se debe
elegir una salida nueva y conservar la evaluación, no reemplazar el modelo anterior.

Desde la carpeta Flutter:

```powershell
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" analyze --no-pub
& "$env:USERPROFILE\development\flutter\bin\flutter.bat" test --no-pub --dart-define=API_BASE_URL=http://100.124.207.117:8001/api/mobile/v1 --dart-define=USE_MOCK_DATA=false
```

## 9. Archivos principales

`scripts/academic/phase5_2/`: preparación/importación previas conservadas,
`clone_independent.php`, `finish_independent.php`, `prepare_media.php`,
`check_academic.php`, `verify_independent.php`, `start_mariadb.ps1`,
`serve_academic.ps1`, `build_academic.ps1`, `historical_models.py`,
`test_prepare.py`, `test_historical_models.py`, `test_http.py`.

Laravel: `config/academic_environment.php`,
`app/Http/Middleware/EnsureAcademicDatabase.php`, `bootstrap/app.php`,
`routes/api_mobile.php`; configuración opcional de disco en `config/filesystems.php`
y Resources de fotos/comprobantes, conservados del avance anterior.

Flutter: `fuel_screen.dart` para null históricos, `predictions_screen.dart` para
texto de disponibilidad y `test/historical_fuel_test.dart`. No cambia valores
enviados, lógica de negocio o identificador de aplicación.

Salidas privadas en `storage/app/academic_historical/fase5_2/`: copia MariaDB,
credenciales locales/admin, configuración del proceso, fuentes preparadas,
manifiestos de integridad, inventario de medios y experimento. Permanecen fuera
del almacenamiento público y Git por defecto: conservar respaldo privado; no
publicar contraseñas, hashes de usuarios ni la copia completa del SQL como adjunto público.

## 10. APK entregada y límites pendientes

**APK específica de esta fase:**
`C:\xampp\htdocs\SAICO-BETA\mobile_apps\saico_vehiculos_mobile\build\app\outputs\flutter-apk\app-fase5-2-debug.apk`

También generada en `build/app/outputs/flutter-apk/app-debug.apk`.
SHA-256: `A83AEC2E669CE4D814259C7BA254C5653D1B4CCD35CBC92A026C07CBDB6E647D`.

Debug, USE_MOCK_DATA=false, paquete `com.saico.saico_vehiculos_mobile`, versión 1.0.0
(1), INTERNET conservado y firma debug v1/v2 válida. Certificado SHA-256:
`3976ac1b8cd746517829e2e734691b446c145e343993b76503fb59f64bd17013`.
Se comprobó la URL 8001 en el kernel Dart, no solo en el comando de compilación.

ADB no detectó dispositivos: **no se instaló ni se hicieron pruebas físicas Android**.
Pendiente: instalar/actualizar esta APK, iniciar sesión en la copia, consultar cargas,
movimientos y checklists, probar texto ampliado y desconexión/reintento en Wi-Fi y
datos móviles. Mantener PC y procesos encendidos y Tailscale conectado.

Las políticas de tailnet/firewall deben permitir el nuevo puerto 8001 desde el
teléfono. No se modificaron esas políticas y la prueba Windows→API no acredita por
sí sola Android→API. Si se necesita una regla de firewall, requiere autorización
separada; no se solicitó elevación porque iniciar estos procesos no la necesitó.

SCUBY sigue pendiente, los tres enlaces no se confirmaron, los archivos físicos
faltan y la duplicidad original sigue documentada. No se usaron registros funcionales
como evidencia de rendimiento real ni se presentaron modelos como validados para producción.
