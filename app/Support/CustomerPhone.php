<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class CustomerPhone implements ValidationRule
{
    public static function normalize(string $input): ?string
    {
        $number = preg_replace('/[\h()\-]/u', '', $input);
        if (! $number || ! preg_match('/^\+?[0-9]+$/D', $number)) {
            return null;
        }

        if (preg_match('/^[0-9]{10}$/D', $number)) {
            return '+7'.$number;
        }
        if (preg_match('/^[78][0-9]{10}$/D', $number)) {
            return '+7'.substr($number, 1);
        }

        // Other country codes must be explicit. Never infer them from the last ten digits.
        return preg_match('/^\+(?:7[0-9]{10}|[1-689][0-9]{7,14})$/D', $number) ? $number : null;
    }

    public static function display(string $phone): string
    {
        return preg_replace('/^\+7(\d{3})(\d{3})(\d{2})(\d{2})$/D', '+7 ($1) $2-$3-$4', $phone);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (self::normalize($value) === null) {
            $fail('Введите полный номер телефона. Для зарубежного номера укажите + и код страны.');
        }
    }
}
