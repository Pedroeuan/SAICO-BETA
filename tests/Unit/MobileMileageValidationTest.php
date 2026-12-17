<?php

namespace Tests\Unit;

use App\Http\Requests\Mobile\MobileChecklistSalidaRequest;
use App\Services\Mobile\MileageValidator;
use App\Services\Mobile\MobileVehiculoService;
use App\Models\Vehiculos\SalidaVehiculo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MobileMileageValidationTest extends TestCase
{
    public function test_decreasing_departure_rolls_back_before_creating_checklist(): void
    {
        config(['database.default' => 'mileage_test', 'database.connections.mileage_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('vehiculos', function (Blueprint $t) {
            $t->id(); $t->integer('kilometraje_actual');
        });
        Schema::create('salidas_vehiculos', function (Blueprint $t) {
            $t->id(); $t->integer('vehiculo_id'); $t->string('estatus'); $t->timestamps();
        });
        Schema::create('salidas_checklists', function (Blueprint $t) {
            $t->id(); $t->integer('salida_vehiculo_id'); $t->string('tipo');
        });
        DB::table('vehiculos')->insert(['id' => 1, 'kilometraje_actual' => 100]);
        DB::table('salidas_vehiculos')->insert(['id' => 1, 'vehiculo_id' => 1, 'estatus' => 'activo']);
        try {
            app(MobileVehiculoService::class)->storeDepartureChecklist(SalidaVehiculo::findOrFail(1), ['kilometraje' => 99]);
            $this->fail('A decreasing odometer was accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('kilometraje', $e->errors());
        }
        $this->assertSame(0, DB::table('salidas_checklists')->count());
        $this->assertSame(100, DB::table('vehiculos')->value('kilometraje_actual'));
        DB::purge('mileage_test');
    }

    public function test_request_rejects_empty_negative_and_non_integer_mileage(): void
    {
        $rules = (new MobileChecklistSalidaRequest)->rules()['kilometraje'];
        foreach (['', -1, 'abc', '1.5'] as $value) {
            $this->assertTrue(Validator::make(['kilometraje' => $value], ['kilometraje' => $rules])->fails());
        }
        $this->assertFalse(Validator::make(['kilometraje' => 100], ['kilometraje' => $rules])->fails());
    }

    public function test_service_mileage_guards_without_database_writes(): void
    {
        foreach ([['departure', -1, 100], ['departure', 99, 100],
            ['arrival', -1, 100], ['arrival', 99, 100], ['arrival', 100, 100]] as [$method, $km, $reference]) {
            try {
                MileageValidator::$method($km, $reference);
                $this->fail('Invalid mileage was accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('kilometraje', $e->errors());
            }
        }
        MileageValidator::departure(100, 100);
        MileageValidator::departure(101, 100);
        MileageValidator::arrival(101, 100);
        $this->assertTrue(true);
    }
}
