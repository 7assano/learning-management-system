<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An expected API failure with its own error code. The message is shown to the client.
 */
class ApiException extends HttpException
{
    private function __construct(int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($status, $message);
    }

    /**
     * Does not say whether the email or the password was wrong.
     */
    public static function invalidCredentials(): self
    {
        return new self(401, 'invalid_credentials', 'The email or password is incorrect.');
    }

    public static function sessionRequired(): self
    {
        return new self(400, 'session_required', 'This request needs a session. Send it from the frontend application.');
    }

    public static function categoryInUse(): self
    {
        return new self(409, 'category_in_use', 'This category has courses and cannot be deleted.');
    }
}
