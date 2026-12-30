<?php

namespace App\Exceptions;

use RuntimeException;

class AdminExistsException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('An admin already exists.');
    }
}
