<?php

namespace App\Rules;

final class SlugRules
{
    /**
     * Lowercase English letters and digits, with single hyphens between words.
     *
     * @return list<string>
     */
    public static function format(): array
    {
        return ['string', 'max:255', 'regex:/\A[a-z0-9]+(-[a-z0-9]+)*\z/'];
    }
}
