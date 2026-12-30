<?php

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Validation messages for checks made outside a validator, worded and
 * translated as Laravel does it.
 */
final class ValidationMessage
{
    /**
     * @param  string|null  $other  Another field that the message mentions, with its value.
     */
    public static function for(string $rule, string $field, ?string $other = null, ?string $value = null): string
    {
        return __("validation.{$rule}", [
            'attribute' => self::name($field),
            'other' => $other === null ? '' : self::name($other),
            'value' => self::translate("validation.values.{$other}.{$value}", (string) $value),
        ]);
    }

    private static function name(string $field): string
    {
        return self::translate("validation.attributes.{$field}", str_replace('_', ' ', $field));
    }

    private static function translate(string $key, string $default): string
    {
        return Lang::has($key) ? __($key) : $default;
    }
}
