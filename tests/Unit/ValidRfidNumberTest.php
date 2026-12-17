<?php

namespace Tests\Unit;

use App\Rules\ValidRfidNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ValidRfidNumberTest extends TestCase
{
    public function test_skips_external_api_call_when_external_validation_is_disabled(): void
    {
        config(['services.rfid.external_validation' => false]);
        Http::fake();

        $validator = Validator::make(
            ['rfid' => '0012345678'],
            ['rfid' => [new ValidRfidNumber()]]
        );

        $this->assertFalse($validator->fails());
        Http::assertNothingSent();
    }

    public function test_passes_when_external_validation_is_enabled_and_api_returns_success_true(): void
    {
        config([
            'services.rfid.external_validation' => true,
            'services.rfid.validation_url' => 'https://example-rfid.test/api/rfid-check',
            'services.rfid.timeout' => 5,
        ]);

        Http::fake([
            'https://example-rfid.test/api/rfid-check*' => Http::response(['success' => true], 200),
        ]);

        $validator = Validator::make(
            ['rfid' => '0012345678'],
            ['rfid' => [new ValidRfidNumber()]]
        );

        $this->assertFalse($validator->fails());
        Http::assertSent(function ($request) {
            return $request->url() === 'https://example-rfid.test/api/rfid-check?rfid=0012345678';
        });
    }

    public function test_fails_when_external_validation_is_enabled_and_api_returns_success_false(): void
    {
        config([
            'services.rfid.external_validation' => true,
            'services.rfid.validation_url' => 'https://example-rfid.test/api/rfid-check',
        ]);

        Http::fake([
            'https://example-rfid.test/api/rfid-check*' => Http::response(['success' => false], 200),
        ]);

        $validator = Validator::make(
            ['rfid' => '0012345678'],
            ['rfid' => [new ValidRfidNumber()]]
        );

        $this->assertTrue($validator->fails());
        $this->assertSame(
            'Nomor RFID tidak terdaftar di sistem atau tidak valid.',
            $validator->errors()->first('rfid')
        );
    }

    public function test_fails_when_external_api_returns_server_error(): void
    {
        config([
            'services.rfid.external_validation' => true,
            'services.rfid.validation_url' => 'https://example-rfid.test/api/rfid-check',
        ]);

        Http::fake([
            'https://example-rfid.test/api/rfid-check*' => Http::response('Server Error', 500),
        ]);

        $validator = Validator::make(
            ['rfid' => '0012345678'],
            ['rfid' => [new ValidRfidNumber()]]
        );

        $this->assertTrue($validator->fails());
        $this->assertSame(
            'Tidak dapat memvalidasi nomor RFID. Silakan coba lagi.',
            $validator->errors()->first('rfid')
        );
    }

    public function test_fails_when_external_api_throws_connection_exception(): void
    {
        config([
            'services.rfid.external_validation' => true,
            'services.rfid.validation_url' => 'https://example-rfid.test/api/rfid-check',
        ]);

        Http::fake([
            'https://example-rfid.test/api/rfid-check*' => function () {
                throw new ConnectionException('Connection timed out');
            },
        ]);

        $validator = Validator::make(
            ['rfid' => '0012345678'],
            ['rfid' => [new ValidRfidNumber()]]
        );

        $this->assertTrue($validator->fails());
        $this->assertSame(
            'Terjadi kesalahan saat memvalidasi nomor RFID. Silakan coba lagi.',
            $validator->errors()->first('rfid')
        );
    }
}
