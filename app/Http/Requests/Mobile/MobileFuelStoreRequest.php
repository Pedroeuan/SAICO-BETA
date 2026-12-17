<?php

namespace App\Http\Requests\Mobile;

use App\Http\Requests\Vehiculos\CargaCombustibleRequest;

class MobileFuelStoreRequest extends CargaCombustibleRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), ['idempotency_key' => 'required|uuid']);
    }

    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'Falta la identificación del envío. Reabre el formulario.',
            'idempotency_key.uuid' => 'La identificación del envío no es válida.',
        ];
    }
}
