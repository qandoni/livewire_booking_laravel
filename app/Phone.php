<?php

namespace App;

final class Phone
{
    public const RULE = 'regex:/^\\+(?:7[0-9]{10}|[1-689][0-9]{7,14})$/D';

    public const ERROR = 'Введите номер с кодом страны, например +7 900 123-45-67.';

    public static function normalize(?string $value): ?string
    {
        $number = preg_replace('/[\s()\-]+/u', '', $value ?? '');
        if ($number === '') {
            return null;
        }
        if (preg_match('/^[78]([0-9]{10})$/D', $number, $parts)) {
            return '+7'.$parts[1];
        }
        if (preg_match('/^[0-9]{10}$/D', $number)) {
            return '+7'.$number;
        }

        return $number;
    }
}
