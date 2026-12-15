<?php

namespace Tests\Unit\Bugs;

use App\Contracts\Repositories\Operator\MastercardRepository;
use App\Http\Controllers\Api\Operator\MastercardController;
use App\Http\Requests\Operator\CheckMastercardRequest;
use App\Http\Requests\Operator\UpdateMastercardRequest;
use App\Models\Mastercard;
use App\Services\Operator\MastercardService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

class MastercardBugTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_b01_mastercard_crud_routes_require_sanctum_and_school_operator_role(): void
    {
        $routes = Route::getRoutes();

        $crudRoutes = [
            ['method' => 'GET', 'uri' => 'api/attendance/mastercards', 'action' => 'index'],
            ['method' => 'POST', 'uri' => 'api/attendance/mastercards', 'action' => 'store'],
            ['method' => 'GET', 'uri' => 'api/attendance/mastercards/{mastercard}', 'action' => 'show'],
            ['method' => 'PUT', 'uri' => 'api/attendance/mastercards/{mastercard}', 'action' => 'update'],
            ['method' => 'PATCH', 'uri' => 'api/attendance/mastercards/{mastercard}', 'action' => 'update'],
            ['method' => 'DELETE', 'uri' => 'api/attendance/mastercards/{mastercard}', 'action' => 'destroy'],
        ];

        foreach ($crudRoutes as $expected) {
            /** @var RoutingRoute|null $matched */
            $matched = collect($routes->getRoutesByMethod()[$expected['method']] ?? [])
                ->first(fn (RoutingRoute $route) => $route->uri() === $expected['uri']);

            $this->assertNotNull(
                $matched,
                "Route {$expected['method']} {$expected['uri']} harus terdaftar."
            );

            $this->assertSame(
                MastercardController::class . '@' . $expected['action'],
                $matched->getActionName()
            );

            $middleware = $matched->gatherMiddleware();
            $this->assertContains('auth:sanctum', $middleware, "{$expected['method']} {$expected['uri']} wajib memakai auth:sanctum.");
            $this->assertContains('role:school_operator', $middleware, "{$expected['method']} {$expected['uri']} wajib memakai role:school_operator.");
        }
    }

    public function test_b01_mastercard_check_route_remains_public(): void
    {
        $routes = Route::getRoutes();

        /** @var RoutingRoute|null $checkRoute */
        $checkRoute = collect($routes->getRoutesByMethod()['POST'] ?? [])
            ->first(fn (RoutingRoute $route) => $route->uri() === 'api/attendance/mastercards-check');

        $this->assertNotNull($checkRoute, 'Route POST api/attendance/mastercards-check harus tetap terdaftar.');
        $this->assertSame(MastercardController::class . '@check', $checkRoute->getActionName());

        $middleware = $checkRoute->gatherMiddleware();
        $this->assertNotContains('auth:sanctum', $middleware);
        $this->assertNotContains('role:school_operator', $middleware);
    }

    public function test_b01_mastercard_check_controller_returns_200_for_valid_and_400_for_invalid(): void
    {
        $service = Mockery::mock(MastercardService::class);
        $service->shouldReceive('checkRfid')->with('0012345678')->once()->andReturn(true);
        $service->shouldReceive('checkRfid')->with('9999999999')->once()->andReturn(false);

        $controller = new MastercardController($service);

        $validRequest = CheckMastercardRequest::create('/api/attendance/mastercards-check', 'POST', ['rfid' => '0012345678']);
        $validResponse = TestResponse::fromBaseResponse($controller->check($validRequest));
        $validResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'message' => 'Mastercard valid',
                'data' => null,
            ]);

        $invalidRequest = CheckMastercardRequest::create('/api/attendance/mastercards-check', 'POST', ['rfid' => '9999999999']);
        $invalidResponse = TestResponse::fromBaseResponse($controller->check($invalidRequest));
        $invalidResponse->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' => 'Mastercard tidak valid atau tidak ditemukan',
                'data' => null,
            ]);
    }

    public function test_b02_mastercard_repository_update_returns_model_instead_of_boolean(): void
    {
        $modelMock = Mockery::mock(Mastercard::class);
        $queryMock = Mockery::mock(Builder::class);

        $existing = Mockery::mock(Mastercard::class)->makePartial();
        $existing->shouldReceive('update')
            ->once()
            ->with(['rfid' => '0098765432'])
            ->andReturn(true);

        $updated = new Mastercard(['rfid' => '0098765432']);
        $updated->id = 'mc-uuid-1';

        $modelMock->shouldReceive('newQuery')->twice()->andReturn($queryMock);
        $queryMock->shouldReceive('findOrFail')
            ->with('mc-uuid-1')
            ->twice()
            ->andReturn($existing, $updated);

        $repository = new MastercardRepository($modelMock);
        $result = $repository->update('mc-uuid-1', ['rfid' => '0098765432']);

        $this->assertInstanceOf(Mastercard::class, $result);
        $this->assertSame('mc-uuid-1', $result->id);
        $this->assertSame('0098765432', $result->rfid);
    }

    public function test_b02_mastercard_service_update_returns_model_from_repository(): void
    {
        $updatedModel = new Mastercard(['rfid' => '0098765432']);
        $updatedModel->id = 'mc-uuid-1';

        $repository = Mockery::mock(MastercardRepository::class);
        $repository->shouldReceive('update')
            ->once()
            ->with('mc-uuid-1', ['rfid' => '0098765432'])
            ->andReturn($updatedModel);

        $request = Mockery::mock(UpdateMastercardRequest::class);
        $request->shouldReceive('validated')
            ->once()
            ->andReturn(['rfid' => '0098765432']);

        $service = new MastercardService($repository);
        $result = $service->update($request, 'mc-uuid-1');

        $this->assertInstanceOf(Mastercard::class, $result);
        $this->assertSame('0098765432', $result->rfid);
    }

    public function test_b02_mastercard_controller_update_returns_200_with_resource_payload(): void
    {
        $now = Carbon::parse('2026-01-15 08:00:00');
        $updatedModel = new Mastercard(['rfid' => '0098765432']);
        $updatedModel->id = '9d6f4b12-0000-4000-8000-000000000020';
        $updatedModel->created_at = $now;
        $updatedModel->updated_at = $now;

        $request = Mockery::mock(UpdateMastercardRequest::class);

        $service = Mockery::mock(MastercardService::class);
        $service->shouldReceive('update')
            ->once()
            ->with($request, '9d6f4b12-0000-4000-8000-000000000020')
            ->andReturn($updatedModel);

        $controller = new MastercardController($service);
        $response = TestResponse::fromBaseResponse(
            $controller->update($request, '9d6f4b12-0000-4000-8000-000000000020')
        );

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Mastercard berhasil diperbarui',
                'data' => [
                    'id' => '9d6f4b12-0000-4000-8000-000000000020',
                    'rfid' => '0098765432',
                    'created_at' => '2026-01-15 08:00:00',
                    'updated_at' => '2026-01-15 08:00:00',
                ],
                'errors' => null,
            ]);
    }
}
