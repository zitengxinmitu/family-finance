<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

abstract class BaseModel extends Model
{
    /**
     * 统一将时间序列化为 +08:00 的 ISO8601 字符串。
     */
    protected function serializeDate(DateTimeInterface $date): string
    {
        return Carbon::instance($date)
            ->setTimezone(config('app.timezone', 'Asia/Shanghai'))
            ->toIso8601String();
    }
}
