<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Bcrypt ignores everything after 72 bytes and cannot hash null characters.
 * The limit is in bytes: an Arabic letter, for example, takes two.
 */
class BcryptPassword implements ValidationRule
{
    public const MAX_BYTES = 72;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (strlen($value) > self::MAX_BYTES) {
            $fail('validation.max_bytes')->translate(['max' => self::MAX_BYTES]);
        }

        if (str_contains($value, "\0")) {
            $fail('validation.invalid_character')->translate();
        }
    }
}
