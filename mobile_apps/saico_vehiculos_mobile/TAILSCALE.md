# Conexión privada de desarrollo

Windows: `100.124.207.117`; API: `http://100.124.207.117:8000/api/mobile/v1`.
La dirección corresponde al dispositivo Tailscale, no al Wi-Fi. No eliminar ni
volver a registrar ese dispositivo sin revisar la dirección incorporada en la APK.

## Uso desde PowerShell

Desde esta carpeta (PHP disponible en PATH):

```powershell
.\tailscale_mobile.ps1 -Action Start
# Otra terminal:
.\tailscale_mobile.ps1 -Action Check
.\tailscale_mobile.ps1 -Action Build
```

No ejecutar Start si Laravel ya ocupa el puerto. Check/Build no arrancan ni detienen
servicios. Los scripts validan Tailscale, entorno local, MySQL en loopback y, antes
de compilar, la respuesta 401 JSON de la API. No modifican firewall, .env ni BD.
Si la política de PowerShell bloquea el script, solicitar autorización; no cambiar
globalmente la política de ejecución.

MySQL debe iniciarse en XAMPP. Laravel escucha solo en la interfaz Tailscale;
mantener su terminal abierta. La computadora debe estar encendida, sin suspensión,
y ambos dispositivos conectados a Tailscale. No usar Funnel, abrir puertos del
router ni exponer MySQL. Revisar las políticas del tailnet para permitir solamente
los dispositivos autorizados hacia Windows TCP 8000: pertenecer al tailnet no
garantiza por sí solo esa restricción. No se modificaron esas políticas.

## APK

Salida: `build/app/outputs/flutter-apk/app-debug.apk`.
El script compila debug con API_BASE_URL fija y USE_MOCK_DATA=false. Instalar una
vez; cambiar de Wi-Fi o usar datos móviles no requiere recompilar. Los scripts USB
y Wi-Fi anteriores se conservan. Sin dart-define, Flutter usa localhost para USB.
HTTP se permite expresamente solo en debug; Tailscale cifra el transporte entre
dispositivos. Esto no prepara una APK release ni publica el sistema en Internet.

## Comprobaciones en el teléfono (misma APK)

1. Mantener Tailscale conectado. Acceder a `/auth/me` sin token debe devolver 401.
2. Iniciar sesión con una cuenta local real (el login crea un token de sesión).
3. Consultar vehículos, historial y analítica, sin crear solicitudes ni checklists.
4. Comprobar fotografías existentes. Un 404 por un archivo histórico ausente no se
   corrige cambiando la IP; restaurarlo requiere su respaldo real y autorización.
5. Cerrar y abrir la app; repetir con Wi-Fi y con datos móviles, sin reinstalar.
6. Desconectar Tailscale o apagar Windows: debe aparecer un error de conexión.
   Restablecer servicios y red, reabrir/reintentar. Desde la fase 2 se conserva
   el token ante fallos de conexión; solo un 401 confirmado invalida la sesión.
   Ver `FASE_2.md` para las mejoras y pruebas de recuperación.
7. No reenviar a ciegas una operación de escritura tras un timeout. Las pruebas
   que creen/modifiquen datos requieren autorización separada.

Las pruebas desde Windows no sustituyen las de Android. Un ping Tailscale no
demuestra acceso al puerto HTTP. Nunca desactivar la validación TLS ni modificar
producción para probar este entorno.

## Verificaciones realizadas el 8 de noviembre de 2026

- MySQL local: `SELECT 1` correcto; sin cambios de datos.
- API por Tailscale: `/auth/me`, `/catalogos/vehiculos-disponibles`, `/salidas`
  y `/analitica/kpis` devuelven 401 JSON sin token, como corresponde.
- Servicios de vehículos, historial y analítica: consultas correctas usando un
  usuario local existente, dentro de una transacción de solo lectura con rollback.
  Esto no equivale a una sesión HTTP autenticada desde Android.
- Una fotografía de vehículo y una evidencia existente respondieron 200 JPEG
  por la IP Tailscale usando las URLs generadas por los Resources actuales.
- Inventario de evidencias históricas: 15 archivos presentes y 87 ausentes en
  `storage/app/public`. Los ausentes pueden devolver 404; no se alteraron registros
  ni se crearon archivos sustitutos.
- `flutter analyze --no-pub`: sin incidencias.
- `flutter test --no-pub` con la URL Tailscale y mock desactivado: 31 pruebas
  aprobadas. Son pruebas automatizadas de código/interfaz; no crean operaciones
  reales ni demuestran el recorrido completo en un teléfono.
- El usuario confirmó acceso al backend desde Wi-Fi y datos móviles antes de
  generar esta APK; falta repetirlo dentro de la aplicación configurada.
- ADB no detectó dispositivos al comprobarlo. La instalación y las pruebas
  autenticadas en Android quedan pendientes de conexión USB o instalación manual.
- APK debug generada mediante `tailscale_mobile.ps1 -Action Build`, sin resolver
  dependencias nuevas (`--no-pub`) y con `USE_MOCK_DATA=false`.
- APK inspeccionada: permiso INTERNET, HTTP permitido en debug, paquete
  `com.saico.saico_vehiculos_mobile` y URL Tailscale encontrada en el kernel Dart.
- Firma APK verificada (v1/v2). La herramienta emitió advertencias sobre entradas
  META-INF de metadatos; la verificación de firma fue correcta. No es una firma
  de distribución release.
- SHA-256 del APK de esta ejecución:
  `9F0C479BA003775EC5BA08970DF47CC49DB4DA0668F12C95B8B46445B6D454B6`.
