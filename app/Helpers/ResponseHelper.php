<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ResponseHelper
{
    public static function success($data = null, $message = 'Success', $code = 200, $statusValue = true)
    {
        return response()->json([
            'status' => $statusValue,
            'message' => $message,
            'data' => $data,
            'errors' => null,
        ], $code);
    }

    public static function error(string $message = 'Error', $code = 400, $errors = null)
    {
        $validErrorCodes = [400, 401, 403, 404, 409, 422, 429, 500];

        if (config('app.debug')) {
            $code = in_array($code, $validErrorCodes) ? $code : 400;
        } else {
            $originalCode = $code;
            $isHttpErrorCode = (is_int($code) || (is_string($code) && ctype_digit($code)))
                && (int) $code >= 400
                && (int) $code <= 599;

            if (! $isHttpErrorCode || (int) $code === 500) {
                Log::error($message, ['code' => $originalCode]);
                $message = 'Terjadi kesalahan pada server.';
                $code = 500;
            } else {
                $code = in_array((int) $code, $validErrorCodes, true) ? (int) $code : 400;
            }
        }

        return response()->json([
            'status' => false,
            'message' => $message,
            'data' => null,
            'errors' => $errors,
        ], $code);
    }

    public static function fromException(\Throwable $th, int $defaultCode = 400, ?string $notFoundMessage = null)
    {
        if ($th instanceof ValidationException) {
            return self::error($th->getMessage(), $th->status ?: 422, $th->errors());
        }

        if ($th instanceof ModelNotFoundException) {
            return self::error($notFoundMessage ?? 'Data tidak ditemukan', 404);
        }

        if ($th instanceof HttpExceptionInterface) {
            return self::error($th->getMessage() ?: 'Terjadi kesalahan', $th->getStatusCode());
        }

        $code = $th->getCode() ?: $defaultCode;

        return self::error($th->getMessage(), $code);
    }

    public static function notFound(string $message = 'Data not found')
    {
        return self::error($message, 404);
    }

    public static function validationError($errors, string $message = 'Validation Error')
    {
        return self::error($message, 422, $errors);
    }

    public static function unauthorized(string $message = 'Unauthorized')
    {
        return self::error($message, 401);
    }

    public static function pagination($data, $resourceClass, string $message = 'Success', int $code = 200)
    {
        $code = in_array($code, [200, 201]) ? $code : 200;

        return response()->json([
            'status' => true,
            'message' => $message,
            'data' => $resourceClass::collection($data->items()),
            'errors' => null,
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
            ],
        ], $code);
    }
}
