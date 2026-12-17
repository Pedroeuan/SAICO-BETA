# Fase 4 — Regresión experimental de combustible

**A–H completadas. SINTETICO_ACADEMICO. No validado para producción.**

## Objetivo, fuente y aislamiento (A)
Estudiar kilómetros frente a costo construido mediante Scikit-learn, sin modificar
Laravel, Flutter, APK, Tailscale ni registros MySQL. No hay endpoints de predicción.

Fuente conservada: `storage/app/academic_synthetic/fuel/datasets/provisional_v1/`.
Se verificaron seis archivos y hashes, 8 vehículos, 40 cargas y 32 intervalos
consecutivos, cuatro por vehículo. Sin faltantes, duplicados o inconsistencias
detectadas. No se regeneró el dataset. Todas las filas son SINTETICO_ACADEMICO y
apto_entrenamiento_real=0; no se incorporó información real al entrenamiento.

Variables: X=`distancia_sintetica_km`, Y=`costo_consumo_estimado_sintetico_mxn`.
`vehiculo_referencia_id` es categoría, no cantidad. Fechas e IDs sirven para
particiones y trazabilidad. Litros, precio, combustible, rendimiento y costo/km
sirven para auditoría, no como predictores del mismo costo. Procedencia y aprobación
son restricciones. El diccionario original describe las columnas completas.
La distancia al cierre es retrospectiva: un uso prospectivo necesitaría distancia
planificada disponible previamente y evaluación adicional.

## Matemática y comparación (B–C)
Regresión simple: `ŷ = β₀ + β₁X`.
Comprobación independiente con Python math.fsum:
`β₁ = Σ[(Xᵢ−X̄)(Yᵢ−Ȳ)]/Σ(Xᵢ−X̄)²`, `β₀=Ȳ−β₁X̄`.

Modelos predefinidos: media de entrenamiento, kilómetros y kilómetros más vehículo
one-hot (primera categoría omitida). El último tiene pendiente común e interceptos
distintos, no ocho pendientes. Encoder y regresión se ajustan solo al entrenamiento;
vehículos desconocidos se rechazan, no se asignan a la referencia.

Entrenamiento temporal (24 filas):
`ŷ = 441.33832833847345 + 1.1637123196458858X`.
Cálculo independiente: intercepto 441.3383283384736, pendiente 1.1637123196458854.
También se comprueba cada fold.

Después de evaluar fuera de muestra se ajustan los tres artefactos finales sobre
32 filas. **Estos coeficientes no son los del entrenamiento temporal**:

- Media final: 876.0259375 MXN.
- Simple final: `ŷ = 507.2567394305238 + 0.9467758615390919X`.
- Independiente final: intercepto 507.25673943052374, pendiente 0.946775861539092.
- Categórica final: `ŷ = α_vehículo + 2.392259924742472X`.

| Vehículo | α final MXN |
|---|---:|
| 1 | 411.880949 |
| 2 | -60.708096 |
| 3 | 126.765380 |
| 4 | -205.995596 |
| 5 | -312.510494 |
| 6 | -207.044181 |
| 7 | 353.270580 |
| 9 | -551.732968 |

Interceptos negativos no representan costos físicos a cero kilómetros; se prohíbe
extrapolar. Pendiente es cambio estimado MXN/km, no causalidad ni tarifa real.
Parámetros completos y efectos one-hot: `coeficientes_finales.json`; coeficientes
por partición: `evaluacion.json`.

## Entrenamiento y resultados (D)
Principal: primeros tres intervalos por vehículo entrenan (24), cuarto prueba (8).
Entrenamiento termina el 22/11/2026 y prueba el 29/11/2026: fechas del escenario,
no evidencia real de operaciones futuras.

Complementaria: LeaveOneGroupOut, ocho folds de 28/4 excluyendo un vehículo completo.
Diagnóstico aleatorio estratificado 24/8, semilla 42: contiene intervalos futuros
en entrenamiento respecto de algunos de prueba. No acredita predicción prospectiva
ni necesariamente mejora todos los modelos. No hubo ajuste de hiperparámetros.

| Evaluación | Modelo | MAE MXN | RMSE MXN | R² |
|---|---|---:|---:|---:|
| Temporal | Media | 215.6863 | 256.3266 | -0.112432 |
| Temporal | Kilómetros | 234.2451 | 273.1699 | -0.263431 |
| Temporal | Kilómetros + vehículo | 66.8625 | 71.2633 | 0.914016 |
| Vehículo excluido | Media | 283.9083 | 339.0393 | -0.222156 |
| Vehículo excluido | Kilómetros | 301.8568 | 351.3822 | -0.312762 |
| Vehículo excluido | Kilómetros + vehículo | No aplicable | No aplicable | No aplicable |
| Aleatoria diagnóstica | Media | 396.7366 | 420.2273 | -0.189286 |
| Aleatoria diagnóstica | Kilómetros | 386.8362 | 410.6524 | -0.135707 |
| Aleatoria diagnóstica | Kilómetros + vehículo | 67.4656 | 86.7451 | 0.949323 |

No se inventa el efecto de un vehículo nuevo; harían falta covariables técnicas
verificadas y más datos. Exclusión agrega las 32 predicciones fuera de grupo,
no promedia R²; se conservan también métricas de cada fold.

Residuo `eᵢ=observadoᵢ−estimadoᵢ`: positivo significa subestimación.
`MAE=Σ|eᵢ|/n`; `RMSE=sqrt(Σeᵢ²/n)`;
`R²=1−Σeᵢ²/Σ(Yᵢ−Ȳ_prueba)²`. Métricas sklearn comprobadas independientemente.
R² puede ser negativo; no se recorta ni se interpreta como probabilidad.

**Interpretación:** kilómetros solos empeoran el MAE temporal frente a la media en
18.56 MXN. Incorporar vehículo lo reduce en 148.82 MXN, únicamente para vehículos
conocidos del escenario. MAE resume error absoluto; RMSE penaliza errores grandes;
ninguno garantiza un máximo. Buenos resultados sintéticos no validan producción.

`errores_individuales.csv` contiene 112 predicciones fuera de entrenamiento:
24 temporales, 24 aleatorias y 64 por exclusión, con residuos y errores absolutos
y cuadrados. Proceden de 32 intervalos, no son 112 observaciones independientes.

## Gráficas (E)
Carpeta: `storage/app/academic_synthetic/fuel/experiments/fase4_v1/`.

- [Dispersión](storage/app/academic_synthetic/fuel/experiments/fase4_v1/01_dispersion.png): observaciones sintéticas.
- [Recta](storage/app/academic_synthetic/fuel/experiments/fase4_v1/02_recta.png): ajuste descriptivo de 32 filas, no evaluación.
- [Observado y estimado](storage/app/academic_synthetic/fuel/experiments/fase4_v1/03_observado_estimado.png): prueba temporal; acercarse a diagonal indica menor error.
- [Residuos](storage/app/academic_synthetic/fuel/experiments/fase4_v1/04_residuos.png): distancia a cero y dirección del error.
- [Métricas](storage/app/academic_synthetic/fuel/experiments/fase4_v1/05_metricas.png): MAE/RMSE temporales, barras menores son mejores.

Títulos, leyendas, ejes y unidades en español, marca sintética visible. Matplotlib Agg.

## Incertidumbre y probabilidad (F)
La regresión produce estimaciones puntuales, no probabilidades automáticas. Un
intervalo de predicción busca cubrir una observación nueva, no solo la media.
Para regresión simple clásica:

`ŷ₀ ± t_(1−α/2,n−2) s sqrt(1+1/n+(X₀−X̄)²/Σ(Xᵢ−X̄)²)`.

`s²=SSE_entrenamiento/(n−2)` y α es un nivel de error elegido. Requiere linealidad
correcta, independencia, varianza constante, representatividad y normalidad para
cobertura exacta con muestra pequeña. El intervalo de la media omite el término
inicial 1. La regresión categórica requiere su matriz y grados de libertad propios.

Con presupuesto B y distribución predictiva calibrada podría estudiarse
`P(Y_nuevo>B|entradas)=1−F_predictiva(B|entradas)`.
Antes se requieren datos reales verificados y representativos, presupuesto y distancia
definidos, precios/condiciones conocidos o modelados, suficientes vehículos y periodos,
validación temporal, calibración de cobertura y tratamiento de dependencia por vehículo
y cambios operativos. No se publican intervalos numéricos ni porcentajes ficticios.

Cuatro intervalos relacionados por vehículo, eficiencias hipotéticas, precios fijos
y reglas de llenado construyen parte de la relación por diseño; no prueban independencia,
normalidad, homocedasticidad, causalidad o cobertura futura.

## Artefactos y contrato posterior (G)
En la carpeta del experimento:
- `referencia_media.joblib`, `lineal_km.joblib`, `lineal_km_vehiculo.joblib`.
- `metadata.json`: versión, origen, prohibición operativa, dependencias, rangos,
  hashes de fuentes/código/artefactos, entradas y salidas.
- `validacion.json`, `evaluacion.json`, `coeficientes_finales.json`, CSV y cinco PNG.

`scripts/academic/phase4/offline_inference.py` es un adaptador local sin servidor.
Entrada: kilómetros finitos, vehículo conocido, origen SINTETICO_ACADEMICO y uso
académico explícito. Salida: estimado_sintetico_mxn, versión, procedencia,
uso_operativo=false, probabilidad=null. Rechaza origen real/mixto, uso operativo,
vehículo desconocido, extrapolación fuera del rango del vehículo, costo negativo
e integridad alterada. No hay integración Laravel.

Joblib puede ejecutar código: cargar solo archivos locales confiables; un hash no
autentica al autor. La fase 5 requerirá servicio separado restringido, validación de
esquema/versiones, autenticación y pruebas de contrato. No habilitar operativamente.

## Pruebas, dependencias y comandos (H)
**21 pruebas aprobadas:** cinco preparación, seis matemática/modelos, cinco evaluación
y cinco artefactos/contrato. Incluyen cálculos independientes, separación train/test,
rechazo de mezcla/entradas inválidas, cinco PNG válidos, recarga equivalente y
repetición exacta de JSON, CSV y PNG. No se exige identidad binaria joblib entre
plataformas. El rerun utiliza carpeta temporal académica y la limpia al terminar.

Verificación MySQL de solo lectura: **9 vehículos y 1 carga existente sin cambios**
frente a `references/20261108_200124_9e5550.json`. Fuente validada antes y después,
hashes conservados. No se reejecutaron pruebas Flutter/Laravel en esta fase.

Python 3.13.2; NumPy 2.5.4, SciPy 1.18.1, Scikit-learn 1.9.1, Matplotlib 3.11.2,
Joblib 1.6.0, solo en venv_fase4. Pins completos: `requirements.lock.txt` en el
directorio de scripts. Instalación autorizada y pip check aprobado; tres paquetes
interrumpidos por reinicio se repararon solo allí. Python global conserva NumPy
2.3.4/pandas 2.3.3, sin Scikit-learn/Matplotlib.

```powershell
# Recrear únicamente en un entorno académico vacío:
python -m venv storage/app/academic_synthetic/fuel/venv_fase4
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -m pip install -r scripts/academic/phase4/requirements.lock.txt
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -m pip check
# Primera ejecución: rechaza sobrescribir experimentos existentes.
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B scripts/academic/phase4/experiment.py
.\storage\app\academic_synthetic\fuel\venv_fase4\Scripts\python.exe -B -m unittest discover -s scripts/academic/phase4 -p 'test_*.py' -v
php scripts/academic/export_fuel_references.php --verify=storage/app/academic_synthetic/fuel/references/20261108_200124_9e5550.json
```

Para reentrenar sin sobrescribir, importar experiment.run y pasar una carpeta nueva
dentro de fuel/experiments; la prueba de reproducibilidad ya lo hace. Código:
`scripts/academic/phase4/`. Las salidas están en almacenamiento privado ignorado por
Git por defecto; conservarlas junto al código y lock al transferir el experimento.
