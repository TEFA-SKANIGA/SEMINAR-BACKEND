<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response as ResponseCode;

abstract class ApiRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    abstract public function rules(): array;

    /**
     * Return failed validation
     */
    protected function failedValidation(Validator $validator): void
    {
        $errors = $validator->errors()->messages();

        throw new HttpResponseException(
            response()->json([
                'status' => false,
                'message' => 'Form validation errors',
                'errors' => $errors,
            ], ResponseCode::HTTP_UNPROCESSABLE_ENTITY)
        );
    }

    /**
     * Return failed authorization
     */
    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(
            response()->json([
                'status' => false,
                'message' => 'Unauthorized',
                'errors' => null,
            ], ResponseCode::HTTP_UNAUTHORIZED)
        );
    }
}
