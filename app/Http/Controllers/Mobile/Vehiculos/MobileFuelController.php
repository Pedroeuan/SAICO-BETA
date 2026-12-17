<?php

namespace App\Http\Controllers\Mobile\Vehiculos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\MobileFuelStoreRequest;
use App\Http\Resources\Mobile\MobileFuelResource;
use App\Models\Vehiculos\CargaCombustible;
use App\Models\Vehiculos\Vehiculo;
use App\Services\Mobile\MobileFuelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;

class MobileFuelController extends Controller
{
    public function vehicles(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => Vehiculo::orderBy('placa')
            ->get(['id', 'placa', 'marca', 'modelo', 'kilometraje_actual'])])
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Vehiculo $vehiculo): JsonResponse
    {
        abort_unless(Schema::hasTable('cargas_combustible'), 503, 'El módulo de combustible no está disponible.');
        $page = CargaCombustible::where('vehiculo_id', $vehiculo->id)
            ->orderByDesc('fecha_carga')->orderByDesc('id')->paginate(15);
        return response()->json(['success' => true, 'data' => MobileFuelResource::collection($page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(), 'total' => $page->total()]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(MobileFuelStoreRequest $request, Vehiculo $vehiculo, MobileFuelService $service): JsonResponse
    {
        abort_unless(Schema::hasTable('cargas_combustible') && Schema::hasTable(config('cache.stores.database.table')), 503, 'El módulo de combustible no está disponible.');
        $result = $service->create($vehiculo, $request->validated(), $request->user()->id);
        return response()->json(['success' => true, 'message' => 'Carga de combustible registrada.',
            'data' => new MobileFuelResource($result['fuel']), 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? 200 : 201);
    }
}
