<?php

namespace App\Http\Controllers\Mobile\Vehiculos;

use App\Http\Controllers\Controller;
use App\Services\Mobile\AcademicFuelService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class AcademicFuelController extends Controller
{
    public function weekly(\App\Services\Analytics\WeeklyForecastReadiness $readiness)
    {
        return $this->respond(function () use ($readiness) {
            abort_unless(app()->environment(['local', 'testing']), 503);
            $result = $readiness->inspect();
            unset($result['registros_preparados']);
            return $result;
        });
    }

    public function info(AcademicFuelService $service)
    {
        return $this->respond(fn () => $service->info());
    }

    public function predict(Request $request, AcademicFuelService $service)
    {
        $data = $request->validate([
            'vehiculo_id' => ['required', 'integer', 'min:1'],
            'kilometros' => ['required', 'numeric', 'gt:0', 'max:1000000'],
        ], ['kilometros.gt' => 'Los kilómetros deben ser positivos.']);
        return $this->respond(fn () => $service->predict((int) $data['vehiculo_id'], (float) $data['kilometros']));
    }

    public function history(Request $request, AcademicFuelService $service, \App\Services\Analytics\FuelEstimationHistory $history)
    {
        $data = $request->validate(['vehiculo_id'=>['required','integer','min:1']]);
        return $this->respond(function () use ($data,$service,$history) {
            $vehicle = collect($service->info()['vehiculos'])->firstWhere('id', (int)$data['vehiculo_id']);
            if (!$vehicle) throw ValidationException::withMessages(['vehiculo_id'=>'Vehículo no compatible.']);
            return ['nombre'=>$vehicle['nombre'], ...$history->vehicle($vehicle['id'])];
        });
    }

    public function estimate(Request $request, AcademicFuelService $service, \App\Services\Analytics\FuelEstimationHistory $history)
    {
        $data = $request->validate(['vehiculo_id'=>['required','integer','min:1'], 'kilometros'=>['required','numeric','gt:0','max:1000000']]);
        return $this->respond(function () use ($data,$service,$history) {
            $prediction = $service->predict((int)$data['vehiculo_id'], (float)$data['kilometros']);
            $reference = $history->vehicle((int)$data['vehiculo_id']);
            return [...$prediction, 'historico'=>$reference, 'calculo'=> $history::budget($reference, (float)$data['kilometros']),
                'modelo_calculo'=>$service->regression((int)$data['vehiculo_id'], (float)$data['kilometros'],
                    (float)$prediction['estimado_sintetico_mxn'])];
        });
    }

    public function compare(Request $request, AcademicFuelService $service, \App\Services\Analytics\FuelEstimationHistory $history)
    {
        $data = $request->validate(['vehiculos'=>['required','array','size:2'], 'vehiculos.*'=>['required','integer','min:1','distinct'],
            'kilometros'=>['required','numeric','gt:0','max:1000000']]);
        return $this->respond(function () use ($data,$service,$history) {
            // Only catalog membership is required. Distances outside the
            // observed range are allowed and reported as extrapolation.
            $catalog = collect($service->info()['vehiculos']);
            $outOfRange = false;
            foreach ($data['vehiculos'] as $id) {
                $v = $catalog->firstWhere('id', (int)$id);
                if (!$v) throw ValidationException::withMessages(['vehiculos'=>'Vehículo no compatible con el modelo.']);
                $outOfRange = $outOfRange || $data['kilometros'] < $v['rango_km'][0] || $data['kilometros'] > $v['rango_km'][1];
            }
            $results = [];
            foreach ($data['vehiculos'] as $id) {
                $h = $history->vehicle((int)$id);
                $results[] = ['nombre'=>$catalog->firstWhere('id', (int)$id)['nombre'],
                    'combustible_escenario'=>$catalog->firstWhere('id', (int)$id)['combustible_escenario'],
                    'prediccion'=>$service->predict((int)$id,(float)$data['kilometros']),
                    'historico'=>$h, 'calculo'=>$history::budget($h,(float)$data['kilometros'])];
            }
            return ['vehiculos'=>$results, 'kilometros'=>(float)$data['kilometros'], 'unidad'=>'MXN', 'procedencia'=>'SINTETICO_ACADEMICO',
                'comparables_modelo'=>true, 'comparables_operativos'=>false, 'extrapolacion'=>$outOfRange,
                'diferencia_mxn'=>abs($results[0]['prediccion']['estimado_sintetico_mxn']-$results[1]['prediccion']['estimado_sintetico_mxn']),
                'nota'=>'Mismo modelo y distancia para ambos vehículos. No controla precios actuales ni demuestra eficiencia. Los precios históricos se muestran aparte, sin usarlos para ordenar vehículos.'];
        });
    }

    public function evaluation(AcademicFuelService $service)
    {
        return $this->respond(fn () => $service->evaluation());
    }

    private function respond(callable $action)
    {
        try {
            return response()->json(['success' => true, 'data' => $action()]);
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            return response()->json(['success' => false, 'code' => 'MODELO_NO_DISPONIBLE',
                'message' => 'El modelo académico no está disponible. Intenta nuevamente o consulta al administrador.'], 503);
        }
    }
}
