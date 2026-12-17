<?php

return [
    // Local trusted paths only; never supplied by the HTTP client.
    'python' => base_path('storage/app/academic_synthetic/fuel/venv_fase4/Scripts/python.exe'),
    'artifacts' => storage_path('app/academic_synthetic/fuel/experiments/fase4_v1'),
    'metadata_sha256' => '64e141935ddf9a081453b934b24239cab72581d344cdd00aed0dc3e947a5996f',
    'timeout' => 15,
    // Odómetro completado por carga (real o calculado por consumo). Solo lectura.
    'loads_artifact' => storage_path('app/academic_historical/fase5_4/odometros_por_carga.json'),
];
