<?php

namespace App\Services\Mobile;

use Illuminate\Validation\ValidationException;

class MileageValidator
{
    public static function departure(int $mileage, int $current): void
    {
        if ($mileage < 0 || $mileage < $current) {
            throw ValidationException::withMessages([
                'kilometraje' => "El kilometraje de salida no puede ser negativo ni menor a {$current} km.",
            ]);
        }
    }

    public static function arrival(int $mileage, int $departure): void
    {
        if ($mileage < 0 || $mileage <= $departure) {
            throw ValidationException::withMessages([
                'kilometraje' => "El kilometraje final debe ser mayor a {$departure} km.",
            ]);
        }
    }
}
