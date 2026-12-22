<?php

namespace App\Support;

class Money
{
    /**
     * 将元（最多两位小数的字符串）转换为整数分；格式非法返回 null。
     */
    public static function toCents(string|int|float|null $yuan): ?int
    {
        if ($yuan === null) {
            return null;
        }

        $value = trim((string) $yuan);

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $value)) {
            return null;
        }

        $negative = str_starts_with($value, '-');
        $unsigned = ltrim($value, '-');
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');

        $cents = ((int) $whole) * 100 + (int) str_pad($fraction, 2, '0');

        return $negative ? -$cents : $cents;
    }

    /**
     * 整数分格式化为人民币展示字符串，例如 123456 => ¥1,234.56。
     */
    public static function format(int $cents, bool $withSymbol = true): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $yuan = number_format(intdiv($abs, 100));
        $fraction = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return $sign.($withSymbol ? '¥' : '').$yuan.'.'.$fraction;
    }

    /**
     * 整数分转为不带符号的元字符串（用于表单回填），例如 123456 => 1234.56。
     */
    public static function toYuanInput(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
