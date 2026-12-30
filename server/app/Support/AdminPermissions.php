<?php

namespace App\Support;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;

class AdminPermissions
{
    public const DASHBOARD = 'dashboard';
    public const MANAGE_ADMINS = 'admins.manage';
    public const VIEW_LOGIN_LOGS = 'login_logs.view';
    public const VIEW_FAMILIES = 'families.view';
    public const VIEW_VOTES = 'votes.view';
    public const CREATE_VOTES = 'votes.create';
    public const DISPOSE_FAMILIES = 'families.dispose';
    public const VIEW_USERS = 'users.view';
    public const DISPOSE_USERS = 'users.dispose';
    public const VIEW_TRANSACTIONS = 'transactions.view';
    public const MANAGE_TRANSACTIONS = 'transactions.manage';
    public const EXPORT_TRANSACTIONS = 'transactions.export';
    public const BOOKKEEPING = 'bookkeeping';
    public const VIEW_REPORTS = 'reports.view';
    public const EXPORT_REPORTS = 'reports.export';
    public const VIEW_RECONCILIATION = 'reconciliation.view';
    public const EXPORT_RECONCILIATION = 'reconciliation.export';
    public const VIEW_ANNOUNCEMENTS = 'announcements.view';
    public const MANAGE_ANNOUNCEMENTS = 'announcements.manage';
    public const VIEW_AUDIT_LOGS = 'audit_logs.view';
    public const MANAGE_MESSAGES = 'messages.manage';
    public const MANAGE_FEEDBACKS = 'feedbacks.manage';
    public const MANAGE_CATEGORY_TEMPLATES = 'category_templates.manage';
    public const MANAGE_HELP_ARTICLES = 'help_articles.manage';
    public const VIEW_ANALYTICS = 'analytics.view';
    public const VIEW_SYSTEM = 'system.view';
    public const MANAGE_FAILED_JOBS = 'system.failed_jobs.manage';
    public const MANAGE_DATA_REQUESTS = 'data_requests.manage';
    public const MANAGE_IMPORTS = 'imports.manage';

    /**
     * 运营端角色权限矩阵（集中定义，资源、页面与动作统一校验）。
     *
     * @var array<string, array<int, string>>
     */
    private const ROLE_ABILITIES = [
        Admin::ROLE_SUPER_ADMIN => ['*'],
        Admin::ROLE_OPERATOR => [
            self::DASHBOARD,
            self::VIEW_FAMILIES,
            self::VIEW_VOTES,
            self::CREATE_VOTES,
            self::DISPOSE_FAMILIES,
            self::VIEW_USERS,
            self::DISPOSE_USERS,
            self::VIEW_TRANSACTIONS,
            self::MANAGE_TRANSACTIONS,
            self::EXPORT_TRANSACTIONS,
            self::BOOKKEEPING,
            self::VIEW_REPORTS,
            self::EXPORT_REPORTS,
            self::VIEW_RECONCILIATION,
            self::EXPORT_RECONCILIATION,
            self::VIEW_ANNOUNCEMENTS,
            self::MANAGE_ANNOUNCEMENTS,
            self::VIEW_AUDIT_LOGS,
            self::MANAGE_MESSAGES,
            self::MANAGE_FEEDBACKS,
            self::MANAGE_CATEGORY_TEMPLATES,
            self::MANAGE_HELP_ARTICLES,
            self::VIEW_ANALYTICS,
            self::MANAGE_DATA_REQUESTS,
            self::MANAGE_IMPORTS,
        ],
        Admin::ROLE_FINANCE => [
            self::DASHBOARD,
            self::VIEW_ANALYTICS,
            self::VIEW_FAMILIES,
            self::VIEW_VOTES,
            self::VIEW_USERS,
            self::VIEW_TRANSACTIONS,
            self::MANAGE_TRANSACTIONS,
            self::EXPORT_TRANSACTIONS,
            self::BOOKKEEPING,
            self::VIEW_REPORTS,
            self::EXPORT_REPORTS,
            self::VIEW_RECONCILIATION,
            self::EXPORT_RECONCILIATION,
            self::VIEW_AUDIT_LOGS,
        ],
        Admin::ROLE_READ_ONLY => [
            self::DASHBOARD,
            self::VIEW_ANALYTICS,
            self::VIEW_FAMILIES,
            self::VIEW_VOTES,
            self::VIEW_USERS,
            self::VIEW_TRANSACTIONS,
            self::EXPORT_TRANSACTIONS,
            self::VIEW_REPORTS,
            self::EXPORT_REPORTS,
            self::VIEW_RECONCILIATION,
            self::EXPORT_RECONCILIATION,
            self::VIEW_ANNOUNCEMENTS,
            self::VIEW_AUDIT_LOGS,
        ],
    ];

    public static function allows(?Admin $admin, string $ability): bool
    {
        if ($admin === null || $admin->disabled_at !== null) {
            return false;
        }

        $role = (string) ($admin->role ?? Admin::ROLE_SUPER_ADMIN);

        if (! isset(self::ROLE_ABILITIES[$role])) {
            return false;
        }

        $abilities = self::ROLE_ABILITIES[$role];

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }

    public static function current(): ?Admin
    {
        $user = Auth::guard('admin')->user();

        return $user instanceof Admin ? $user : null;
    }

    public static function can(string $ability): bool
    {
        return self::allows(self::current(), $ability);
    }

    public static function authorizeCurrent(string $ability): void
    {
        abort_unless(self::can($ability), 403, '无权限执行此操作');
    }
}
