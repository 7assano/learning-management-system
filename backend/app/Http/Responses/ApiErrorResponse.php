<?php

namespace App\Http\Responses;

use App\Exceptions\ApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Builds the error body shared by every API endpoint: "message", "code" and,
 * for validation errors only, "errors".
 */
class ApiErrorResponse
{
    private const CODES = [
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        419 => 'csrf_token_mismatch',
        422 => 'validation_failed',
        429 => 'too_many_requests',
        500 => 'server_error',
    ];

    /**
     * Statuses whose exception message may reveal internals, such as model names.
     */
    private const MESSAGES = [
        401 => 'Unauthenticated.',
        404 => 'The requested resource was not found.',
        405 => 'This method is not allowed for the requested URL.',
        419 => 'CSRF token mismatch.',
        429 => 'Too many requests.',
        500 => 'Something went wrong. Please try again later.',
    ];

    /**
     * Returns null when the exception already carries its own response.
     */
    public static function fromException(Throwable $e): ?JsonResponse
    {
        return match (true) {
            $e instanceof HttpResponseException => null,
            $e instanceof ValidationException => self::make(
                $e->status, 'The given data was invalid.', 'validation_failed', $e->errors(),
            ),
            $e instanceof AuthenticationException => self::make(401),
            $e instanceof ApiException => self::make(
                $e->getStatusCode(), $e->getMessage(), $e->errorCode,
            ),
            $e instanceof HttpExceptionInterface => self::make(
                $e->getStatusCode(), $e->getMessage(), headers: $e->getHeaders(),
            ),
            default => self::make(500),
        };
    }

    private static function make(
        int $status,
        string $message = '',
        ?string $code = null,
        ?array $errors = null,
        array $headers = [],
    ): JsonResponse {
        $statusText = Response::$statusTexts[$status] ?? 'Error';

        // An explicit code comes with a message written for the client. Otherwise,
        // messages of server errors are never shown, whatever the status.
        if ($code === null) {
            $message = self::MESSAGES[$status]
                ?? ($status < 500 && $message !== '' ? $message : $statusText.'.');
        }

        $body = [
            'message' => $message,
            'code' => $code ?? self::CODES[$status] ?? Str::slug($statusText, '_'),
        ];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, $headers);
    }
}
