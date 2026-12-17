# Combustible provisional — SINTETICO_ACADEMICO

Este ejercicio genera archivos privados, **no cargas en MySQL**. No hay seeder,
migración, endpoint, importación a la APK ni modelo entrenado. No se modificó
el código de Flutter/Laravel ni la configuración de Tailscale durante esta tarea.

## A. Revisión de las referencias locales

Snapshot de solo lectura:

`storage/app/academic_synthetic/fuel/references/20261108_185206_2336e1.json`

Se revisaron 9 vehículos y 1 carga existente. El catálogo `vehiculos` no tiene
columnas de combustible o capacidad de tanque. Ninguna capacidad empleada abajo
está acreditada por una ficha técnica. Los textos DIESEL/HDI orientan el escenario,
pero no sustituyen esa verificación. Los grados Magna de los otros perfiles son
supuestos académicos, no recomendaciones para abastecer los vehículos reales.

La única carga existente es del vehículo 9: 2026-05-21, 23000 km, 20 L, $700 y
$35/L, registrada como Magna y tanque lleno. No se copió como observación sintética,
no se cambió su precio y no demuestra que la capacidad del tanque sea de 20 L.

| ID | Referencia del catálogo | Combustible del escenario | Tanque supuesto (L) | Base supuesta (km/L) |
|---|---|---|---:|---:|
| 1 | RAM VAN, 1500 109, 1997 | Magna, supuesto | 90 | 6.5 |
| 2 | Peugeot Furgón 2.0 HDI, 2023 | Diésel, inferido del texto | 70 | 12 |
| 3 | Mitsubishi L200 2.4 diésel, 2023 | Diésel, texto del catálogo | 75 | 10 |
| 4 | Peugeot Partner 1.6 Maxi diésel, 2020 | Diésel, texto del catálogo | 60 | 14 |
| 5 | Nissan March Advance, 2012 | Magna, supuesto | 41 | 16 |
| 6 | RAM 700, 2024 | Magna, supuesto | 55 | 13 |
| 7 | Windstar Limited | Magna, supuesto | 90 | 7 |
| 8 | Volvo EX30, 2024 | Excluido: referencia eléctrica | No aplica | No aplica |
| 9 | Toyota Prius C híbrido, 2020 | Magna para el componente gasolina; existe una carga así registrada | 36 | 22 |

**Todas las capacidades y rendimientos de esta tabla son hipótesis del ejercicio,
no especificaciones verificadas del fabricante.** El Windstar dice modelo 2001
y año registrado 2021: se conserva la discrepancia sin corregir la base. Los
odómetros actuales 0 o muy pequeños tampoco se interpretan como mediciones fiables.

## B. Escenario generado

Precios proporcionados por el usuario para Ciudad del Carmen, Campeche, noviembre
de 2026, no verificados externamente ni observados en tickets individuales:

- Magna: **$24.03 MXN/L**.
- Premium: **$28.60 MXN/L**.
- Diésel: **$27.03 MXN/L**.

No se asignó Premium a un vehículo solo para utilizar ese precio: no se conoce
un requisito técnico que lo justifique. La referencia está disponible en el
perfil y se comprueba en pruebas aisladas de cálculo.

Se generaron **5 cargas por vehículo elegible**, los días 1, 8, 15, 22 y 29 de
noviembre de 2026. Son fechas de prueba; algunas son futuras al generar el corte.
Los contadores sintéticos iniciales son independientes de los odómetros reales.
Las cantidades son 40 %, 55 %, 42 %, 68 % y 50 % de cada capacidad supuesta,
siempre positivas y no mayores al tanque hipotético. Cada carga termina en lleno;
la cantidad cargada no equivale a la capacidad porque se supone combustible previo.

El conjunto contiene **40 cargas y 32 intervalos académicos**, con IDs deterministas
por vehículo/carga y la procedencia `SINTETICO_ACADEMICO` en cada fila.
Todas las filas tienen `apto_entrenamiento_real=0`. No hay proveedores, tickets,
fotografías ni comprobantes inventados.

## C. Aislamiento y archivos

Ubicación absoluta del conjunto:

`C:\xampp\htdocs\SAICO-BETA\storage\app\academic_synthetic\fuel\datasets\provisional_v1\`

- `cargas_sinteticas.csv`: las 40 compras simuladas, precio de referencia y precio
  derivado del importe redondeado.
- `intervalos_sinteticos.csv`: los 32 intervalos utilizables solo para el ejercicio.
- `promedios_sinteticos.csv`: 8 resúmenes ponderados por vehículo.
- `vehiculos_escenario.json`: referencias, hipótesis, combustible observado en el
  registro existente y exclusiones; distingue referencia real de medición inventada.
- `diccionario_sintetico.json`: fórmulas, roles de columnas y estructura de regresión futura.
- `manifest_sintetico.json`: conteos, procedencia, hashes y prohibición de uso operativo.

La carpeta está fuera del disco público y es ignorada por Git. Está separada de
`storage/app/analytics/fuel_datasets`, que conserva exclusivamente la preparación
de registros existentes. No se creó una base de datos adicional.

El generador no importa controladores, servicios Laravel ni conectores de MySQL.
Solo escribe una lista fija de archivos propios bajo el directorio académico.
Rechaza archivos previos sin marcador de propiedad y destinos fuera de esa carpeta.
No borra otros archivos ni añade filas por append. El snapshot de referencias
no exporta placas, documentos o proveedores; sus huellas de integridad sí cubren
todas las columnas de ambas tablas, sin publicar sus valores.

## D. Fórmulas y resultados

Usando dos cargas completas consecutivas A y B del **mismo vehículo**:

1. Costo de carga = litros cargados × precio de referencia, redondeado a centavos
   con Decimal y ROUND_HALF_UP.
2. Precio derivado = costo redondeado / litros cargados. Puede diferir mínimamente
   de la referencia por redondeo monetario; no es un precio observado.
3. Distancia = odómetro sintético B − odómetro sintético A.
4. Consumo estimado sintético = litros cargados en B, solo bajo balance completo,
   niveles finales equivalentes y ausencia de otras cargas, pérdidas o extracción.
5. Rendimiento = distancia / consumo estimado.
6. Costo estimado/km = costo de B / distancia, con precio constante por tipo en
   este escenario. No es una valoración certificada del combustible real consumido.
7. Rendimiento global = suma(distancias) / suma(consumos), **no** promedio simple
   de rendimientos. Costo global/km = suma(costos de cierre) / suma(distancias).

La primera carga de cada vehículo no produce observación de consumo. Sus litros
y costo se conservan en compras, pero no se incluyen en los cuatro intervalos.

Resultados **sintéticos**, sumando los 4 intervalos de cada vehículo:

| ID | Distancia (km) | Consumo estimado (L) | Costo de intervalos (MXN) | Rendimiento global (km/L) | Costo global (MXN/km) |
|---|---:|---:|---:|---:|---:|
| 1 | 1255 | 193.500 | 4649.81 | 6.485788 | 3.705028 |
| 2 | 1802 | 150.500 | 4068.02 | 11.973422 | 2.257503 |
| 3 | 1610 | 161.250 | 4358.60 | 9.984496 | 2.707205 |
| 4 | 1802 | 129.000 | 3486.87 | 13.968992 | 1.935000 |
| 5 | 1408 | 88.150 | 2118.26 | 15.972774 | 1.504446 |
| 6 | 1534 | 118.250 | 2841.55 | 12.972516 | 1.852379 |
| 7 | 1353 | 193.500 | 4649.81 | 6.992248 | 3.436667 |
| 9 | 1700 | 77.400 | 1859.91 | 21.963824 | 1.094065 |

Totales del ejercicio: **12464 km, 1111.550 L de consumo estimado y $28032.83**
en intervalos. Compras incluyendo los ocho llenados iniciales: **1318.350 L y
$33248.23**. Estas dos poblaciones no deben confundirse. Los detalles de cada
carga e intervalo están en los CSV, sin sustituir información real.

## E. Preparación de regresión futura

Para depurar posteriormente un pipeline académico en Python/Scikit-learn:

- Entrada candidata: `distancia_sintetica_km`.
- Objetivo académico: `costo_consumo_estimado_sintetico_mxn`.
- Vehículo y combustible son categorías, no magnitudes numéricas.
- No usar consumo, costo/km, rendimiento ni el objetivo como entradas para predecir
  ese mismo costo: son datos derivados del resultado.
- Hay 32 intervalos académicos, solo 4 por vehículo; **cero observaciones reales
  nuevas o aprobadas para entrenar un modelo operativo**.

La distancia se construyó explícitamente con litros, rendimiento base supuesto
y factores 0.94, 1.03, 0.98 y 1.06; el costo se construyó con esos litros y precios
fijos. Un ajuste lineal favorable sería esperable por construcción, no validación
empírica de consumo, precios o comportamiento de los vehículos. No se ejecutó
entrenamiento, división de conjuntos, Scikit-learn ni publicación de predicciones.

Cuando existan tickets reales, el entrenamiento operativo deberá usar exclusivamente
registros reales con procedencia, cobertura, mediciones y revisión confirmadas.
Nunca concatenar estos CSV con cargas operativas ni trasladar sus supuestos a la APK.
Respetar disponibilidad temporal de entradas/etiquetas, distinguir distancia planeada
de odómetro final y evaluar fuera de muestra; los tickets tampoco garantizan por
sí solos cobertura total entre llenados o consumo por salida.

## F. Regeneración y verificaciones ejecutadas

Desde la raíz del proyecto:

```powershell
# Nuevo snapshot privado, consultas MySQL solo de lectura:
php scripts/academic/export_fuel_references.php

# Regenerar exactamente este conjunto, sin append ni acceso a la BD:
python -B scripts/academic/generate_fuel_dataset.py --references storage/app/academic_synthetic/fuel/references/20261108_185206_2336e1.json

# Verificar contenido y hashes sin escribir:
python -B scripts/academic/generate_fuel_dataset.py --references storage/app/academic_synthetic/fuel/references/20261108_185206_2336e1.json --check

# Comprobar que las tablas reales no cambiaron desde el snapshot:
php scripts/academic/export_fuel_references.php --verify=storage/app/academic_synthetic/fuel/references/20261108_185206_2336e1.json

python -B -m unittest discover -s scripts/academic -p test_generate_fuel_dataset.py -v
```

Cambiar hipótesis exige editar solo `scripts/academic/fuel_scenarios.json` y preferir
otro subdirectorio académico de salida con `--output` para conservar comparaciones.
No corregir automáticamente las referencias ni la base para hacerlas coincidir.

Resultados realmente ejecutados:

- 7 pruebas Python nuevas: aritmética, precios, centavos, procedencia, capacidad,
  agrupación, eléctrico excluido, configuración inválida y propiedad de archivos.
- Verificación aritmética independiente sobre los 40 registros, 32 intervalos y
  8 promedios mediante lectura de los CSV.
- Regeneración real repetida: los seis archivos quedaron byte a byte idénticos,
  sin duplicados. También pasó `--check`.
- Huellas de ambas tablas completas antes/después: **9 vehículos y 1 carga sin cambios**.
- El exportador operativo sigue obteniendo **1 carga y 0 intervalos**, no las 40
  sintéticas. No se insertó ningún dato académico en MySQL.
- Flutter Analyze sin incidencias; 60 pruebas Flutter aprobadas.
- 32 pruebas Laravel, 238 aserciones aprobadas en entornos aislados.
- 6 pruebas existentes de revisión de procedencia también aprobadas.
- Hashes de .env, configuración API, script Tailscale y manifiesto Android sin cambios.
- La API privada respondió 401 sin token y Tailscale conservó la IP 100.124.207.117.

No se recompiló/instaló la APK ni se probaron físicamente sus pantallas. Su código
y configuración permanecieron intactos y sus regresiones automatizadas aprobaron;
eso no sustituye la validación manual de Android pendiente de fases anteriores.

## Archivos creados en esta tarea

- `scripts/academic/export_fuel_references.php`
- `scripts/academic/fuel_scenarios.json`
- `scripts/academic/generate_fuel_dataset.py`
- `scripts/academic/test_generate_fuel_dataset.py`
- `scripts/academic/README.md`
- Snapshot privado de referencias y los seis archivos académicos indicados arriba.

No se modificaron archivos previos del proyecto. Los cambios de fases anteriores
que ya existían en el árbol de trabajo se conservaron.
