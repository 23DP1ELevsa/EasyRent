<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PasswordBytes implements ValidationRule
{
    public function validate(string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail): void
    {
        $maxBytes = config('hashing.driver') === 'bcrypt' ? 72 : 1024;
        if (is_string($value) && (strlen($value) > $maxBytes || str_contains($value, "\0"))) {
            $fail(__('password-reset.passwordLength'));
        }
    }
}
