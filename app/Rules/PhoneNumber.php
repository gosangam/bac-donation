<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A phone number a person could actually be called on.
 *
 * Donors write numbers many ways ("+91 98765 43210", "(212) 555-0100",
 * "098765-43210"), so the separators are allowed and only the shape is
 * checked: an optional leading +, then digits and separators only, with 7 to
 * 15 digits in all (15 is the E.164 maximum). Letters are never accepted.
 */
class PhoneNumber implements ValidationRule
{
    /** The browser-side counterpart, without delimiters: no letters, a sane length. */
    public const BROWSER_PATTERN = '\+?[0-9 \(\)\.\-]{7,20}';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;   // presence is the required rule's business, not this one's
        }

        $value = trim((string) $value);
        $digits = strlen(preg_replace('/\D/', '', $value));

        if (! preg_match('/^\+?[0-9\s().-]+$/', $value) || $digits < 7 || $digits > 15) {
            $fail('Enter a valid phone number, using digits only, e.g. +91 98765 43210.');
        }
    }
}
