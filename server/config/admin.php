<?php

$allowedIps = env('ADMIN_ALLOWED_IPS', '');
$auditRetentionDays = env('AUDIT_RETENTION_DAYS');

return [
    'name' => env('ADMIN_NAME', '平台管理员'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),

    // 后台 IP 白名单（逗号分隔，支持单个 IP 与 CIDR）；为空时全部放行
    'allowed_ips' => is_string($allowedIps)
        ? array_values(array_filter(array_map('trim', explode(',', $allowedIps)), fn (string $ip): bool => $ip !== ''))
        : [],

    // 审计日志保留天数（audit:prune 默认使用）
    'audit_retention_days' => is_numeric($auditRetentionDays) && (int) $auditRetentionDays > 0
        ? (int) $auditRetentionDays
        : 365,
];
