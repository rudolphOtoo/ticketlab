<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\WhatsAppGroupLink;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class WhatsAppGroupUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || WhatsAppGroupLink::isValid($value)) {
            return;
        }

        $fail('The :attribute must be a valid https WhatsApp invite link.');
    }
}
