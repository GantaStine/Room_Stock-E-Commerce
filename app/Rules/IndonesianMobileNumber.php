<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IndonesianMobileNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/\A08[0-9]{8,11}\z/', $value)) {
            $fail('Nomor telepon harus berupa 10–13 angka dan diawali 08.');
        }
    }
}
