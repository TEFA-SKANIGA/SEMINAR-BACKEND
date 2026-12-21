<?php

namespace Tests\Feature;

use App\Helpers\ResponseHelper;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

class ResponseHelperTest extends TestCase
{
    public function test_sqlstate_code_returns_500_with_generic_message_when_debug_false(): void
    {
        config(['app.debug' => false]);
        Log::spy();

        $rawMessage = 'SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry';
        $response = TestResponse::fromBaseResponse(
            ResponseHelper::error($rawMessage, '23000')
        );

        $response->assertStatus(500)
            ->assertJson([
                'status' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data' => null,
                'errors' => null,
            ]);

        Log::shouldHaveReceived('error')
            ->once()
            ->with($rawMessage, ['code' => '23000']);
    }

    public function test_code_500_returns_generic_message_when_debug_false(): void
    {
        config(['app.debug' => false]);
        Log::spy();

        $rawMessage = 'Internal PDO connection failure';
        $response = TestResponse::fromBaseResponse(
            ResponseHelper::error($rawMessage, 500)
        );

        $response->assertStatus(500)
            ->assertJson([
                'status' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'data' => null,
                'errors' => null,
            ]);

        Log::shouldHaveReceived('error')
            ->once()
            ->with($rawMessage, ['code' => 500]);
    }

    public function test_code_422_preserves_custom_message_when_debug_false(): void
    {
        config(['app.debug' => false]);
        Log::spy();

        $response = TestResponse::fromBaseResponse(
            ResponseHelper::error('Validasi bisnis gagal', 422, ['field' => ['Tidak valid']])
        );

        $response->assertStatus(422)
            ->assertJson([
                'status' => false,
                'message' => 'Validasi bisnis gagal',
                'data' => null,
                'errors' => ['field' => ['Tidak valid']],
            ]);

        Log::shouldNotHaveReceived('error');
    }

    public function test_code_409_returns_409_with_custom_message_when_debug_false(): void
    {
        config(['app.debug' => false]);
        Log::spy();

        $message = 'Siswa sudah pernah dinaikkan ke tahun ajaran ini.';
        $response = TestResponse::fromBaseResponse(
            ResponseHelper::error($message, 409)
        );

        $response->assertStatus(409)
            ->assertJson([
                'status' => false,
                'message' => $message,
                'data' => null,
                'errors' => null,
            ]);

        Log::shouldNotHaveReceived('error');
    }

    public function test_code_429_returns_429_with_custom_message_when_debug_false(): void
    {
        config(['app.debug' => false]);
        Log::spy();

        $response = TestResponse::fromBaseResponse(
            ResponseHelper::error('Terlalu banyak permintaan', 429)
        );

        $response->assertStatus(429)
            ->assertJson([
                'status' => false,
                'message' => 'Terlalu banyak permintaan',
                'data' => null,
                'errors' => null,
            ]);

        Log::shouldNotHaveReceived('error');
    }

    public function test_code_429_returns_429_when_debug_true(): void
    {
        config(['app.debug' => true]);

        $response = TestResponse::fromBaseResponse(
            ResponseHelper::error('Terlalu banyak percobaan login. Coba lagi dalam 30 detik.', 429)
        );

        $response->assertStatus(429)
            ->assertJson([
                'status' => false,
                'message' => 'Terlalu banyak percobaan login. Coba lagi dalam 30 detik.',
                'data' => null,
                'errors' => null,
            ]);
    }

    public function test_from_exception_handles_validation_not_found_http_and_unexpected_exceptions(): void
    {
        config(['app.debug' => false]);
        Log::spy();

        $validationException = ValidationException::withMessages(['field' => ['Input tidak valid']]);
        $validationResponse = TestResponse::fromBaseResponse(
            ResponseHelper::fromException($validationException, 400)
        );
        $validationResponse->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.field.0', 'Input tidak valid');

        $notFoundException = (new ModelNotFoundException())->setModel('App\\Models\\Subject', ['uuid-1']);
        $notFoundResponse = TestResponse::fromBaseResponse(
            ResponseHelper::fromException($notFoundException, 500)
        );
        $notFoundResponse->assertStatus(404)
            ->assertJson([
                'status' => false,
                'message' => 'Data tidak ditemukan',
                'data' => null,
                'errors' => null,
            ]);

        $httpException = new TooManyRequestsHttpException(30, 'Terlalu banyak permintaan');
        $httpResponse = TestResponse::fromBaseResponse(
            ResponseHelper::fromException($httpException, 400)
        );
        $httpResponse->assertStatus(429)
            ->assertJsonPath('message', 'Terlalu banyak permintaan');

        $unexpectedException = new \RuntimeException('DB down', 0);
        $unexpectedResponse = TestResponse::fromBaseResponse(
            ResponseHelper::fromException($unexpectedException, 500)
        );
        $unexpectedResponse->assertStatus(500)
            ->assertJsonPath('message', 'Terjadi kesalahan pada server.');
    }

    public function test_debug_true_preserves_legacy_behavior_including_raw_sql_message(): void
    {
        config(['app.debug' => true]);

        $rawMessage = 'SQLSTATE[23000]: Integrity constraint violation';
        $response = TestResponse::fromBaseResponse(
            ResponseHelper::error($rawMessage, '23000')
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' => $rawMessage,
                'data' => null,
                'errors' => null,
            ]);
    }
}
