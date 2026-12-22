<?php

namespace App\Modules\Ledger\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class TransactionImportService
{
    public const MAX_FILE_SIZE = 2 * 1024 * 1024;

    public const MAX_ROWS = 1000;

    public const PREVIEW_LIMIT = 50;

    public const AUDIT_ACTION = 'transaction.import_by_admin';

    public const ERROR_REPORT_DIRECTORY = 'import-reports';

    public const TEMPLATE_HEADERS = [
        'type',
        'amount_yuan',
        'account_name',
        'category_name',
        'member_email',
        'occurred_at',
        'note',
    ];

    /**
     * 解析并校验 CSV 文件（不写任何业务数据）。
     *
     * @return array{
     *     ok: bool,
     *     message: ?string,
     *     rows: array<int, array<string, mixed>>,
     *     total: int,
     *     valid: int,
     *     invalid: int
     * }
     */
    public static function analyzeFile(string $absolutePath, Family $family): array
    {
        try {
            if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
                return self::fileError('CSV 文件不存在或无法读取');
            }

            $size = @filesize($absolutePath);

            if ($size === false) {
                return self::fileError('CSV 文件不存在或无法读取');
            }

            if ($size > self::MAX_FILE_SIZE) {
                return self::fileError('CSV 文件大小不能超过 2MB');
            }

            if ($size === 0) {
                return self::fileError('CSV 文件为空');
            }

            $raw = @file_get_contents($absolutePath);

            if ($raw === false || trim($raw) === '') {
                return self::fileError('CSV 文件为空');
            }

            $content = self::toUtf8($raw);

            if ($content === null) {
                return self::fileError('CSV 文件编码无法识别，请使用 UTF-8 或 GBK 编码');
            }

            $handle = fopen('php://temp', 'r+');

            if ($handle === false) {
                return self::fileError('CSV 文件解析失败，请检查文件格式');
            }

            fwrite($handle, $content);
            rewind($handle);

            $headerRecord = fgetcsv($handle, 0, ',', '"', '');

            if ($headerRecord === false || $headerRecord === [null]) {
                fclose($handle);

                return self::fileError('CSV 文件缺少表头');
            }

            $headers = array_map(
                fn ($value): string => strtolower(trim((string) $value)),
                $headerRecord,
            );
            $headers[0] = ltrim($headers[0], "\xEF\xBB\xBF");

            $missing = array_values(array_diff(self::TEMPLATE_HEADERS, $headers));

            if ($missing !== []) {
                fclose($handle);

                return self::fileError('CSV 表头缺少列：'.implode('、', $missing));
            }

            $indexes = [];

            foreach (self::TEMPLATE_HEADERS as $column) {
                $indexes[$column] = (int) array_search($column, $headers, true);
            }

            $rawRows = [];
            $lineNumber = 1;

            while (($record = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $lineNumber++;

                if ($record === [null]) {
                    continue;
                }

                if (count($record) === 1 && trim((string) $record[0]) === '') {
                    continue;
                }

                $data = [];

                foreach (self::TEMPLATE_HEADERS as $column) {
                    $index = $indexes[$column];
                    $data[$column] = isset($record[$index]) ? trim((string) $record[$index]) : '';
                }

                $rawRows[] = [
                    'line' => $lineNumber,
                    'data' => $data,
                ];

                if (count($rawRows) > self::MAX_ROWS) {
                    fclose($handle);

                    return self::fileError('CSV 数据行数不能超过 1000 行（当前文件超过上限）');
                }
            }

            fclose($handle);

            if ($rawRows === []) {
                return self::fileError('CSV 文件中没有可导入的数据行');
            }

            $accounts = Account::query()
                ->where('family_id', (int) $family->id)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Account $account): string => trim((string) $account->name));

            $categories = Category::query()
                ->where('family_id', (int) $family->id)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Category $category): string => trim((string) $category->name));

            $memberIds = FamilyMember::query()
                ->where('family_id', (int) $family->id)
                ->pluck('user_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $members = User::query()
                ->whereIn('id', $memberIds)
                ->get()
                ->filter(fn (User $user): bool => $user->email !== null && trim((string) $user->email) !== '')
                ->keyBy(fn (User $user): string => mb_strtolower(trim((string) $user->email)));

            $rows = [];

            foreach ($rawRows as $rawRow) {
                $validation = self::validateRow($rawRow['data'], $accounts, $categories, $members);

                $rows[] = [
                    'line' => $rawRow['line'],
                    'data' => $rawRow['data'],
                    'valid' => $validation['valid'],
                    'errors' => $validation['errors'],
                    'resolved' => $validation['resolved'],
                ];
            }

            $invalidCount = count(array_filter($rows, fn (array $row): bool => ! $row['valid']));

            return [
                'ok' => true,
                'message' => null,
                'rows' => $rows,
                'total' => count($rows),
                'valid' => count($rows) - $invalidCount,
                'invalid' => $invalidCount,
            ];
        } catch (Throwable $e) {
            return self::fileError('CSV 文件解析失败，请检查文件格式');
        }
    }

    /**
     * 逐行导入流水（追加写入，不做重复流水去重），复用 TransactionService::createByAdmin。
     *
     * @return array{
     *     total: int,
     *     success: int,
     *     failed: int,
     *     failures: array<int, array<string, mixed>>,
     *     error_report_file: ?string
     * }
     */
    public static function import(Family $family, Admin $admin, string $absolutePath, ?string $ip = null): array
    {
        $analysis = self::analyzeFile($absolutePath, $family);

        if (! $analysis['ok']) {
            throw new BusinessException(
                ApiResponse::CODE_INVALID_PARAM,
                (string) ($analysis['message'] ?? 'CSV 文件解析失败，请检查文件格式'),
                422,
            );
        }

        $success = 0;
        $failures = [];

        foreach ($analysis['rows'] as $row) {
            $data = $row['data'];

            if (! $row['valid'] || $row['resolved'] === null) {
                $failures[] = [
                    'line' => (int) $row['line'],
                    'data' => $data,
                    'reason' => implode('；', $row['errors']),
                ];

                continue;
            }

            $resolved = $row['resolved'];

            try {
                TransactionService::createByAdmin(
                    $family,
                    (int) $resolved['member_id'],
                    [
                        'type' => $resolved['type'],
                        'amount_cents' => (int) $resolved['amount_cents'],
                        'account_id' => (int) $resolved['account_id'],
                        'category_id' => (int) $resolved['category_id'],
                        'occurred_at' => $resolved['occurred_at'],
                        'note' => $resolved['note'],
                    ],
                    $ip,
                );
                $success++;
            } catch (BusinessException $e) {
                $failures[] = [
                    'line' => (int) $row['line'],
                    'data' => $data,
                    'reason' => $e->getMessage(),
                ];
            } catch (Throwable $e) {
                $failures[] = [
                    'line' => (int) $row['line'],
                    'data' => $data,
                    'reason' => '导入失败，请稍后重试',
                ];
            }
        }

        $errorReportFile = $failures !== [] ? self::writeErrorReport($failures) : null;

        AuditLogService::recordAdmin(
            $admin,
            self::AUDIT_ACTION,
            'family',
            (int) $family->id,
            [
                'family_id' => (int) $family->id,
                'total_rows' => (int) $analysis['total'],
                'success_count' => $success,
                'failed_count' => count($failures),
                'error_report_file' => $errorReportFile,
            ],
            (int) $family->id,
            $ip,
        );

        return [
            'total' => (int) $analysis['total'],
            'success' => $success,
            'failed' => count($failures),
            'failures' => $failures,
            'error_report_file' => $errorReportFile,
        ];
    }

    /**
     * 将 CSV 缩略预览数据（前 50 行）。
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public static function previewRows(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'line' => (int) $row['line'],
            'data' => $row['data'],
            'valid' => (bool) $row['valid'],
            'errors' => $row['errors'],
        ], array_slice($rows, 0, self::PREVIEW_LIMIT));
    }

    /**
     * @return array{ok: false, message: string, rows: array<int, mixed>, total: int, valid: int, invalid: int}
     */
    private static function fileError(string $message): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'rows' => [],
            'total' => 0,
            'valid' => 0,
            'invalid' => 0,
        ];
    }

    private static function toUtf8(string $raw): ?string
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        if (self::isUtf8($raw)) {
            return $raw;
        }

        try {
            $converted = function_exists('mb_convert_encoding')
                ? @mb_convert_encoding($raw, 'UTF-8', 'GB18030')
                : (function_exists('iconv') ? @iconv('GB18030', 'UTF-8//IGNORE', $raw) : false);

            if (is_string($converted) && $converted !== '' && self::isUtf8($converted)) {
                return $converted;
            }
        } catch (Throwable $e) {
            return null;
        }

        return null;
    }

    private static function isUtf8(string $value): bool
    {
        if (function_exists('mb_check_encoding')) {
            return mb_check_encoding($value, 'UTF-8');
        }

        return preg_match('//u', $value) === 1;
    }

    /**
     * @param  array<string, string>  $data
     * @param  Collection<string, Collection<int, Account>>  $accounts
     * @param  Collection<string, Collection<int, Category>>  $categories
     * @param  Collection<string, User>  $members
     * @return array{valid: bool, errors: array<int, string>, resolved: ?array<string, mixed>}
     */
    private static function validateRow(array $data, Collection $accounts, Collection $categories, Collection $members): array
    {
        $errors = [];

        $type = strtolower(trim((string) ($data['type'] ?? '')));

        if (! in_array($type, [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], true)) {
            $errors[] = '收支类型无效，仅支持 income 或 expense';
        }

        $amountRaw = trim((string) ($data['amount_yuan'] ?? ''));
        $amountCents = Money::toCents($amountRaw);

        if ($amountRaw === '') {
            $errors[] = '金额不能为空';
        } elseif ($amountCents === null) {
            $errors[] = '金额格式不正确，最多保留两位小数';
        } elseif ($amountCents <= 0) {
            $errors[] = '金额必须大于 0';
        }

        $accountName = trim((string) ($data['account_name'] ?? ''));
        $account = null;

        if ($accountName === '') {
            $errors[] = '账户名称不能为空';
        } else {
            $accountCandidates = $accounts->get($accountName);

            if ($accountCandidates === null || $accountCandidates->isEmpty()) {
                $errors[] = '账户不存在或不属于所选家庭';
            } elseif ($accountCandidates->count() > 1) {
                $errors[] = '账户名称不唯一，请先区分账户名称';
            } else {
                $account = $accountCandidates->first();

                if ($account->archived) {
                    $errors[] = '账户已归档，无法使用';
                    $account = null;
                }
            }
        }

        $categoryName = trim((string) ($data['category_name'] ?? ''));
        $category = null;

        if ($categoryName === '') {
            $errors[] = '分类名称不能为空';
        } else {
            $categoryCandidates = $categories->get($categoryName);

            if ($categoryCandidates === null || $categoryCandidates->isEmpty()) {
                $errors[] = '分类不存在或不属于所选家庭';
            } else {
                $matching = $categoryCandidates->filter(
                    fn (Category $item): bool => $item->type === $type,
                );

                if ($matching->count() > 1) {
                    $errors[] = '分类名称不唯一，请先区分分类名称';
                } elseif ($matching->count() === 1) {
                    $category = $matching->first();

                    if ($category->archived) {
                        $errors[] = '分类已归档，无法使用';
                        $category = null;
                    }
                } else {
                    $first = $categoryCandidates->first();

                    if ($first !== null && $first->archived) {
                        $errors[] = '分类已归档，无法使用';
                    } elseif (in_array($type, [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], true)) {
                        $errors[] = '分类类型与收支类型不一致';
                    }
                }
            }
        }

        $memberEmail = trim((string) ($data['member_email'] ?? ''));
        $member = null;

        if ($memberEmail === '') {
            $errors[] = '成员邮箱不能为空';
        } else {
            $member = $members->get(mb_strtolower($memberEmail));

            if ($member === null) {
                $errors[] = '成员不存在或不属于所选家庭';
            }
        }

        $occurredRaw = trim((string) ($data['occurred_at'] ?? ''));
        $occurredAt = null;

        if ($occurredRaw === '') {
            $errors[] = '发生时间不能为空';
        } else {
            try {
                $occurredAt = DateHelper::parse($occurredRaw);

                if ($occurredAt->gt(now())) {
                    $errors[] = '发生时间不能晚于当前时间';
                    $occurredAt = null;
                }
            } catch (Throwable $e) {
                $errors[] = '发生时间格式不正确';
                $occurredAt = null;
            }
        }

        $note = trim((string) ($data['note'] ?? ''));

        if (mb_strlen($note) > 500) {
            $errors[] = '备注不能超过 500 个字符';
        }

        $valid = $errors === [];

        return [
            'valid' => $valid,
            'errors' => $errors,
            'resolved' => $valid && $account !== null && $category !== null && $member !== null && $occurredAt !== null && $amountCents !== null
                ? [
                    'type' => $type,
                    'amount_cents' => $amountCents,
                    'account_id' => (int) $account->id,
                    'category_id' => (int) $category->id,
                    'member_id' => (int) $member->id,
                    'occurred_at' => $occurredAt->format('Y-m-d H:i:s'),
                    'note' => $note !== '' ? $note : null,
                ]
                : null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $failures
     */
    private static function writeErrorReport(array $failures): ?string
    {
        try {
            $handle = fopen('php://temp', 'r+');

            if ($handle === false) {
                return null;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_merge(self::TEMPLATE_HEADERS, ['line', 'error']), ',', '"', '');

            foreach ($failures as $failure) {
                $data = $failure['data'];

                $row = [];

                foreach (self::TEMPLATE_HEADERS as $column) {
                    $row[] = (string) ($data[$column] ?? '');
                }

                $row[] = (string) $failure['line'];
                $row[] = (string) $failure['reason'];

                fputcsv($handle, $row, ',', '"', '');
            }

            rewind($handle);
            $content = stream_get_contents($handle);
            fclose($handle);

            if ($content === false) {
                return null;
            }

            $fileName = 'import-errors-'.now()->format('YmdHis').'-'.Str::lower(Str::random(8)).'.csv';
            $relativePath = self::ERROR_REPORT_DIRECTORY.'/'.$fileName;
            $written = Storage::disk('local')->put($relativePath, $content);

            return $written === false ? null : $fileName;
        } catch (Throwable $e) {
            return null;
        }
    }
}
