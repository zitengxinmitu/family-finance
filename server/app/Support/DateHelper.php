<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class DateHelper
{
    public static function iso(?CarbonInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return $date->copy()
            ->setTimezone(config('app.timezone', 'Asia/Shanghai'))
            ->toIso8601String();
    }

    public static function parse(string $value): Carbon
    {
        return Carbon::parse($value)->setTimezone(config('app.timezone', 'Asia/Shanghai'));
    }

    /**
     * 将 YYYY-MM 解析为当月起止时间（含）。
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function monthRange(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01', config('app.timezone', 'Asia/Shanghai'))
            ->startOfMonth();

        return [$start, $start->copy()->endOfMonth()];
    }

    public static function isValidPeriod(?string $period): bool
    {
        return is_string($period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1;
    }

    /**
     * 校验并返回 YYYY-MM 周期，非法或缺省时回退到当前月份。
     */
    public static function resolvePeriod(?string $period): string
    {
        return self::isValidPeriod($period) ? $period : Carbon::now(config('app.timezone', 'Asia/Shanghai'))->format('Y-m');
    }
}
