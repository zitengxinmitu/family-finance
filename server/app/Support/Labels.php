<?php

namespace App\Support;

class Labels
{
    public const TRANSACTION_TYPES = [
        'expense' => '支出',
        'income' => '收入',
        'transfer' => '转账',
        'refund' => '退款',
        'adjustment' => '对账调整',
    ];

    public const ACCOUNT_TYPES = [
        'cash' => '现金',
        'bank' => '银行卡',
        'alipay' => '支付宝',
        'wechat' => '微信',
        'investment' => '投资',
        'other' => '其他',
    ];

    public const ROLES = [
        'owner' => '创建者',
        'admin' => '管理员',
        'bookkeeper' => '记账员',
        'member' => '成员',
    ];

    public const CATEGORY_TYPES = [
        'expense' => '支出',
        'income' => '收入',
    ];

    public const BUDGET_SCOPES = [
        'total' => '总预算',
        'category' => '分类预算',
    ];

    public const ANNOUNCEMENT_STATUSES = [
        'draft' => '草稿',
        'published' => '已发布',
    ];

    public const FEEDBACK_STATUSES = [
        'pending' => '待处理',
        'processing' => '处理中',
        'resolved' => '已解决',
    ];

    public static function transactionType(?string $type): string
    {
        return self::TRANSACTION_TYPES[$type] ?? (string) $type;
    }

    public static function accountType(?string $type): string
    {
        return self::ACCOUNT_TYPES[$type] ?? (string) $type;
    }

    public static function role(?string $role): string
    {
        return self::ROLES[$role] ?? (string) $role;
    }

    public static function categoryType(?string $type): string
    {
        return self::CATEGORY_TYPES[$type] ?? (string) $type;
    }

    public static function budgetScope(?string $scope): string
    {
        return self::BUDGET_SCOPES[$scope] ?? (string) $scope;
    }

    public static function announcementStatus(?string $status): string
    {
        return self::ANNOUNCEMENT_STATUSES[$status] ?? (string) $status;
    }

    public static function feedbackStatus(?string $status): string
    {
        return self::FEEDBACK_STATUSES[$status] ?? (string) $status;
    }
}
