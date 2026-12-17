# Fase 3 — Combustible y preparación de datos

Entorno académico local. Se conserva `http://100.124.207.117:8000/api/mobile/v1`.
No se modificaron producción, red Tailscale, .env, esquema, registros ni archivos
históricos. No se instalaron dependencias ni se entrenó un modelo.

## A. Diagnóstico del módulo web

Evidencias de la raíz Laravel:

- `app/Models/Vehiculos/CargaCombustible.php`: tabla `cargas_combustible`, relación
  `belongsTo(Vehiculo)`, casts de fecha, decimales y tanque lleno.
- `app/Http/Requests/Vehiculos/CargaCombustibleRequest.php`: validación y cálculo
  `round(costo_total / litros, 4)` antes de validar. No se confía en un precio
  unitario enviado por el cliente si litros y costo permiten calcularlo.
- `app/Services/Vehiculos/CargaCombustibleService.php`: crea la carga, guarda el
  ticket en disco público y aumenta el odómetro maestro solo si la lectura es mayor.
- `app/Http/Controllers/Vehiculos/CargaCombustibleController.php`: historial por
  vehículo, orden por fecha e ID descendentes, páginas de 15 y operaciones web.
- `resources/views/vehiculos/combustible/_form.blade.php` e `index.blade.php`:
  campos, comprobante opcional y resumen de compras, no consumo por recorrido.
- `routes/web.php`, `app/Providers/AuthServiceProvider.php`: combustible está
  protegido por `vehiculos-admin-access`, roles Administrador y Super Administrador.
- La migración existente define la tabla y sus índices; se leyó pero no se ejecutó.

| Campo | Regla web reutilizada |
|---|---|
| Vehículo | Se identifica por la ruta; debe existir. |
| Fecha | Obligatoria, fecha válida. |
| Kilometraje | Obligatorio, entero, >= 0. Se permiten cargas retrospectivas. |
| Litros | Obligatorios, > 0 y <= 999999.999. |
| Costo total | Obligatorio, >= 0 y <= 99999999.99. |
| Precio por litro | Calculado en Laravel; validado hasta 999999.9999. |
| Tipo | magna, premium, diesel u otro. |
| Proveedor | Opcional, hasta 150 caracteres; se recortan espacios. |
| Tanque lleno | Booleano; falso si no se indica. No es una medición del tanque. |
| Ticket | Opcional, PDF/JPG/JPEG/PNG, hasta 10 MB. |
| Observaciones | Opcionales, hasta 1000 caracteres; se recortan espacios. |

No se impuso a combustible la restricción de kilometraje de los checklists:
la regla web permite registrar una carga histórica sin reducir el odómetro actual.

## B. API móvil

Todas las rutas requieren Sanctum y el mismo permiso administrativo del módulo web:

| Método | Ruta relativa a `/api/mobile/v1` |
|---|---|
| GET | `/combustible/vehiculos` |
| GET | `/vehiculos/{vehiculo}/combustible?page=1` |
| POST | `/vehiculos/{vehiculo}/combustible` |

El catálogo incluye vehículos ocupados, no solo disponibles para solicitar.
El historial devuelve `data` y `meta.current_page/last_page/per_page/total`.
El POST admite multipart, devuelve 201 al crear y 200 si reconoce un reenvío.
Los errores de validación se entregan en el contrato JSON 422 de Laravel.

`MobileFuelStoreRequest` hereda el Request web sin duplicar sus reglas ni el cálculo
de precio. `MobileFuelService` reutiliza `CargaCombustibleService::create`.

### Protección contra duplicados

- Flutter bloquea pulsaciones durante un envío y no reintenta POST automáticamente.
- Se genera una UUID por formulario y se conserva durante los reintentos.
- La API exige `Idempotency-Key`; el recibo se guarda en la tabla de caché existente
  por 24 horas, con usuario, vehículo y huella del contenido como alcance.
- El vehículo se bloquea dentro de la transacción; recibo y carga utilizan la misma
  conexión de BD y se confirman juntos. No se necesita una nueva tabla.
- Un reenvío con contenido distinto y la misma clave devuelve 422, sin otra carga.
- Un registro eliminado desde web no se recrea automáticamente al reenviar su clave.
- Esta protección no es indefinida: borrar la caché, superar 24 horas o abrir otro
  formulario elimina esa garantía. Ante un timeout, revisar el historial y conservar
  el formulario antes de intentar otra carga.

### Conservación de documentos

El evento `Vehiculo::saving` puede eliminar PDFs vencidos. La operación móvil
ejecuta el servicio compartido sin eventos de modelos para que registrar combustible
no borre documentos ni recalcule su estado. Las operaciones de combustible y la
actualización creciente del odómetro se conservan; el comportamiento web no se cambió.
Hay una prueba aislada que verifica que los PDFs históricos permanecen intactos.

## C. Aplicación

En inicio, pestaña **Solicitar**, los administradores tienen acceso a **Combustible**.
La autorización efectiva siempre la realiza Laravel; no se ampliaron permisos.

- Selección de vehículo, historial paginado, carga adicional y reintentos.
- Fecha en formato AAAA-MM-DD, kilometraje, litros, costo y tipo de combustible.
- Proveedor, observaciones, tanque lleno y comprobante fotográfico opcionales.
- Vista previa del precio unitario; el precio definitivo lo calcula el backend.
- Importes en pesos mexicanos; no se reemplazan precios históricos ausentes por cero.
- Ventana de errores agrupados, campos señalados y conservación de los valores.
- Confirmación únicamente después de respuesta de registro válida.
- El historial permite copiar el enlace del comprobante para abrirlo en el navegador
  con Tailscale conectado. La APK adjunta fotos JPG/PNG desde cámara o galería;
  **no incluye selector de PDF**. PDF sigue admitido en API/web y en los enlaces
  de comprobantes existentes. No se añadió una dependencia para seleccionar archivos.

## D. Preparación para Aprendizaje Automático

Se agregó `App\Services\Analytics\FuelDataset`, versión 1.1.0, y un exportador CLI
con restricción a MySQL local en loopback y snapshot de solo lectura con rollback.
No se usan nombres, correos, placas, proveedor, tickets ni observaciones. Los IDs
internos permiten trazabilidad: los datos son seudonimizados, no anónimos.

Archivos privados de la entrega final:

`storage/app/analytics/fuel_datasets/20261108_162419_c0ad32/`

- `fuente_minima.json`: columnas originales permitidas.
- `cargas_preparadas.csv`: una fila por carga; faltantes como null, nunca cero inventado.
- `intervalos_candidatos.csv`: intervalos entre tanques llenos declarados, si existen.
- `revision_procedencia.csv`: plantilla de revisión, todos los estados pendientes.
- `diccionario.json`: representación, roles y advertencias de columnas.
- `manifest.json`: corte, zona horaria, versión, conteos y hashes SHA-256.

El corte inicial de desarrollo de reglas 1.0.0 también se conservó, sin sobrescribirlo.
Estos archivos están fuera del disco público y quedan ignorados por Git.

### Datos encontrados

- 9 vehículos en el catálogo.
- 1 carga existente con fecha, odómetro, litros y costo; declara tanque lleno.
- Presenta la alerta `captura_posterior_fecha_carga_revisar`: la creación fue posterior
  al día indicado para la carga. No se corrigió ni se supone la causa.
- 0 intervalos entre cargas, 0 candidatos de balance y 0 registros aprobados para entrenar.
- La fecha de carga no conserva hora física ni zona histórica. La zona del manifiesto
  es la configuración actual; no constituye una corrección horaria retrospectiva.
- La única fila no acredita procedencia operativa ni permite estimar una relación
  kilómetros-gasto evaluable. No se agregaron ejemplos ficticios para completar volumen.

### Reglas de intervalos y calidad

Se conservan todas las filas. Se marcan faltantes, números inválidos, fechas inválidas
o futuras, capturas retrospectivas, ediciones, información posterior al corte,
relaciones huérfanas, precios inconsistentes, posible duplicación y orden ambiguo.
Dos cargas el mismo día no se ordenan físicamente usando su ID como evidencia.
Se detectan odómetros decrecientes y lecturas sin avance para revisión.

Para un intervalo de tanque lleno a tanque lleno:

- Distancia = odómetro final - inicial; debe ser positiva.
- Litros repuestos = suma de cargas posteriores a la inicial, incluidas las parciales
  y la carga final. No incluye los litros comprados en la carga inicial.
- Gasto de compras = suma de costos de esas mismas cargas.
- Solo sin alertas se calcula un indicador candidato de litros repuestos por 100 km.

Nada de esto certifica consumo físico: faltan confirmación de niveles equivalentes,
cobertura de todas las cargas, mediciones fiables, procedencia y ausencia de otras
entradas/salidas de combustible. No hay relación directa carga-salida. No se convierten
categorías de gasolina de los checklists a litros. No se asignan gastos a viajes
particulares sin una metodología comprobable.

Todos los registros e intervalos conservan `procedencia_verificada=0` y
`aprobado_entrenamiento=0`; elegibilidad matemática no es aprobación operativa.

### Procedimiento reproducible

Desde la raíz del proyecto:

```powershell
php scripts/analytics/prepare_fuel_dataset.php
# La opción siguiente crea un NUEVO corte privado, sin cambiar MySQL:
php scripts/analytics/prepare_fuel_dataset.php --export
python scripts/analytics/check_fuel_dataset.py storage/app/analytics/fuel_datasets/20261108_162419_c0ad32
```

El chequeador Python usa solo la biblioteca estándar: verifica hashes, conteos,
referencias e inhabilitación del entrenamiento. No instala ni utiliza Scikit-learn.
Los cortes son inmutables; completar revisiones requiere una copia de trabajo y un
proceso posterior que preserve las evidencias, no editar el manifiesto para aprobar datos.

Antes de una regresión futura: acumular intervalos reales diversos, revisar procedencia
y mediciones, definir si el objetivo es gasto de compras o consumo, y decidir cuándo
se conoce la distancia de entrada. El odómetro final no está disponible al planificar.
Separar por tiempo respetando disponibilidad de etiquetas y fecha de incorporación;
ajustar cualquier preprocesamiento solo en entrenamiento. No usar gasto, litros,
precio derivado ni resultados del intervalo como entradas para predecir ese mismo
gasto. Tratar el vehículo como categoría, comparar contra una referencia y evaluar
fuera de muestra antes de habilitar predicciones. Ningún modelo se entrenó aquí.

## E. Pruebas y límites

- Flutter Analyze: sin incidencias.
- Flutter: 60 pruebas aprobadas, incluidas las fases 1/2 y 8 específicas de combustible.
- PHPUnit: 32 pruebas y 238 aserciones aprobadas (combustible, dataset, kilometraje,
  analítica y tiempos operativos). Las escrituras de prueba usan SQLite en memoria
  y almacenamiento de archivos aislado; no se ejecutaron migraciones sobre MySQL.
- Python: integridad del corte final comprobada con datos existentes.
- Tailscale: preflight de MySQL y API correcto; rutas nuevas responden 401 JSON sin token.
- Controladores reales consultados en solo lectura: catálogo de 9 vehículos e historial
  de 1 carga. No equivale a una sesión autenticada HTTP desde Android.
- La fuente existente se comparó con el snapshot tras las pruebas: sin cambios.
- No se ejecutaron POST reales de combustible ni se crearon cargas operativas de prueba.

Pendientes manuales: acceso con rol autorizado; selección y navegación; lectura de
historial; permisos de cámara/galería; comprobantes; precio y validación; recuperación
tras desconexión; misma APK por Wi-Fi/datos móviles; compatibilidad visual con las
pantallas anteriores. Solo registrar una carga sobre la base local con datos reales
y autorización; no fabricar registros para probar ni alimentar el dataset.

## Archivos de esta fase

Modificados:

- `routes/api_mobile.php`
- `mobile_apps/saico_vehiculos_mobile/lib/app/router/app_router.dart`
- `mobile_apps/saico_vehiculos_mobile/lib/features/vehicle_requests/presentation/vehicle_operations_home_screen.dart`

Nuevos en Laravel/preparación:

- `app/Http/Controllers/Mobile/Vehiculos/MobileFuelController.php`
- `app/Http/Requests/Mobile/MobileFuelStoreRequest.php`
- `app/Http/Resources/Mobile/MobileFuelResource.php`
- `app/Services/Mobile/MobileFuelService.php`
- `app/Services/Analytics/FuelDataset.php`
- `scripts/analytics/prepare_fuel_dataset.php`
- `scripts/analytics/check_fuel_dataset.py`
- `tests/Unit/MobileFuelTest.php`
- `tests/Unit/FuelDatasetTest.php`

Nuevos en `mobile_apps/saico_vehiculos_mobile/`:

- `lib/features/fuel/data/fuel_models.dart`
- `lib/features/fuel/data/fuel_repository.dart`
- `lib/features/fuel/data/fuel_validation.dart`
- `lib/features/fuel/application/fuel_history_controller.dart`
- `lib/features/fuel/presentation/fuel_screen.dart`
- `lib/features/fuel/presentation/fuel_form_screen.dart`
- `test/fuel_test.dart`
- `FASE_3.md`

Los cambios anteriores de las fases 1/2 que ya estaban en el árbol de trabajo
se conservaron. El módulo web de combustible, sus modelos, servicio, Request,
formularios y rutas web no fueron modificados.

## APK entregada

Generada con `tailscale_mobile.ps1 -Action Build`, sin resolver dependencias nuevas,
en debug y con `USE_MOCK_DATA=false`.

`C:\xampp\htdocs\SAICO-BETA\mobile_apps\saico_vehiculos_mobile\build\app\outputs\flutter-apk\app-debug.apk`

SHA-256: `99450F36410F09B142A73B4215B3AD673646ADF4FD7A566AE3191A9A6024423F`.

Se verificaron firma v1/v2, permiso INTERNET, HTTP en debug y URL Tailscale presente
en el kernel compilado. ADB no detectó dispositivos: no se instaló ni se probaron
las funciones en un teléfono durante esta fase. Instalar manualmente como actualización,
sin borrar los datos de la aplicación. La validación física de la fase 2 también
continúa pendiente y debe realizarse junto con la nueva sección.
