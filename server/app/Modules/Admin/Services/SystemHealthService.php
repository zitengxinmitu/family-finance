<?php

namespace App\Modules\Admin\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Throwable;

class SystemHealthService
{
    /**
     * 系统健康只读快照（所有检查失败均降级为中文提示）。
     *
     * @return array<string, mixed>
     */
    public static function snapshot(?string $selectedLog = null): array
    {
        return [
            'app' => self::appInfo(),
            'database' => self::databaseInfo(),
            'queue' => self::queueInfo(),
            'schedule' => self::scheduleList(),
            'logs' => self::logsInfo($selectedLog),
            'storage' => self::storageInfo(),
            'backup' => self::backupInfo(),
            'version' => [
                'git_commit' => self::gitCommit(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function appInfo(): array
    {
        try {
            return [
                'php_version' => PHP_VERSION,
                'laravel_version' => (string) app()->version(),
                'app_env' => (string) config('app.env', '未知'),
                'app_debug' => filter_var(config('app.debug', false), FILTER_VALIDATE_BOOLEAN) ? '开启' : '关闭',
                'timezone' => (string) config('app.timezone', '未知'),
                'cache_driver' => (string) config('cache.default', '未知'),
                'queue_driver' => (string) config('queue.default', '未知'),
                'session_driver' => (string) config('session.driver', '未知'),
            ];
        } catch (Throwable $e) {
            return [
                'php_version' => PHP_VERSION,
                'laravel_version' => '未知',
                'app_env' => '未知',
                'app_debug' => '未知',
                'timezone' => '未知',
                'cache_driver' => '未知',
                'queue_driver' => '未知',
                'session_driver' => '未知',
            ];
        }
    }

    /**
     * @return array{connection: string, driver: string, version: string, message: ?string}
     */
    public static function databaseInfo(): array
    {
        $connection = (string) config('database.default', '未知');
        $driver = (string) config("database.connections.{$connection}.driver", '未知');
        $version = '未知';
        $message = null;

        try {
            $db = DB::connection();

            if ($driver === 'sqlite') {
                $row = $db->selectOne('select sqlite_version() as version');
                $version = (string) ($row->version ?? '未知');
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $row = $db->selectOne('select version() as version');
                $version = (string) ($row->version ?? '未知');
            } else {
                $value = $db->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
                $version = is_string($value) && $value !== '' ? $value : '未知';
            }
        } catch (Throwable $e) {
            $version = '未知';
            $message = '数据库版本获取失败，已显示为未知';
        }

        return [
            'connection' => $connection,
            'driver' => $driver,
            'version' => $version,
            'message' => $message,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function queueInfo(): array
    {
        $jobsTable = (string) config('queue.connections.database.table', 'jobs');
        $failedTable = (string) config('queue.failed.table', 'failed_jobs');

        $jobsAvailable = self::tableExists($jobsTable);
        $pending = 0;
        $jobsMessage = null;

        if ($jobsAvailable) {
            try {
                $pending = (int) DB::table($jobsTable)->count();
            } catch (Throwable $e) {
                $jobsAvailable = false;
                $jobsMessage = '读取待处理任务数失败，已降级为 0';
            }
        } else {
            $jobsMessage = '未检测到 jobs 队列表，待处理数显示为 0';
        }

        $failedAvailable = self::tableExists($failedTable);
        $failedCount = 0;
        $failedMessage = null;
        $recent = [];

        if ($failedAvailable) {
            try {
                $failedCount = (int) DB::table($failedTable)->count();
                $recent = DB::table($failedTable)
                    ->orderByDesc('failed_at')
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get(['id', 'uuid', 'connection', 'queue', 'failed_at', 'exception'])
                    ->map(fn ($row): array => [
                        'id' => (int) $row->id,
                        'uuid' => (string) ($row->uuid ?? ''),
                        'connection' => (string) ($row->connection ?? ''),
                        'queue' => (string) ($row->queue ?? ''),
                        'failed_at' => (string) ($row->failed_at ?? ''),
                        'exception_summary' => self::exceptionSummary($row->exception),
                    ])
                    ->all();
            } catch (Throwable $e) {
                $failedAvailable = false;
                $failedCount = 0;
                $recent = [];
                $failedMessage = '读取失败任务失败，已降级为空';
            }
        } else {
            $failedMessage = '未检测到 failed_jobs 表，失败任务统计显示为 0';
        }

        return [
            'jobs_table' => $jobsTable,
            'jobs_available' => $jobsAvailable,
            'pending' => $pending,
            'jobs_message' => $jobsMessage,
            'failed_table' => $failedTable,
            'failed_available' => $failedAvailable,
            'failed_count' => $failedCount,
            'failed_message' => $failedMessage,
            'recent' => $recent,
        ];
    }

    public static function exceptionSummary(mixed $exception): string
    {
        $text = trim((string) ($exception ?? ''));

        if ($text === '') {
            return '—';
        }

        $firstLine = trim(strtok($text, "\n") ?: '');

        return mb_substr($firstLine !== '' ? $firstLine : $text, 0, 160);
    }

    /**
     * 调用 schedule:list 并以只读文本返回；失败时返回中文提示。
     *
     * @return array{ok: bool, output: string, message: ?string}
     */
    public static function scheduleList(): array
    {
        try {
            $exitCode = Artisan::call('schedule:list');
            $output = trim((string) Artisan::output());

            if ($exitCode !== 0) {
                return [
                    'ok' => false,
                    'output' => '',
                    'message' => '获取定时任务列表失败，请稍后重试',
                ];
            }

            return [
                'ok' => true,
                'output' => $output !== '' ? $output : '暂无定时任务',
                'message' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'output' => '',
                'message' => '获取定时任务列表失败，请稍后重试',
            ];
        }
    }

    /**
     * 日志列表与指定日志最近 200 行（脱敏输出，不提供下载/删除）。
     *
     * @return array<string, mixed>
     */
    public static function logsInfo(?string $selected = null): array
    {
        $directory = storage_path('logs');
        $files = [];

        try {
            $paths = glob($directory.'/*.log') ?: [];

            foreach ($paths as $path) {
                if (! is_file($path)) {
                    continue;
                }

                $size = @filesize($path);
                $mtime = @filemtime($path);

                $files[] = [
                    'name' => basename($path),
                    'size' => $size !== false ? (int) $size : 0,
                    'size_label' => self::formatBytes($size !== false ? (float) $size : null),
                    'modified_at' => $mtime !== false ? date('Y-m-d H:i:s', $mtime) : '未知',
                    'mtime' => $mtime !== false ? (int) $mtime : 0,
                ];
            }

            usort($files, fn (array $a, array $b): int => $b['mtime'] <=> $a['mtime']);

            foreach ($files as &$file) {
                unset($file['mtime']);
            }
            unset($file);
        } catch (Throwable $e) {
            return [
                'files' => [],
                'selected' => null,
                'lines' => [],
                'message' => '读取日志目录失败，请稍后重试',
            ];
        }

        $selectedName = $selected !== null && trim($selected) !== '' ? basename(trim($selected)) : null;
        $selected = null;
        $lines = [];
        $message = null;

        if ($selectedName !== null) {
            $found = null;

            foreach ($files as $file) {
                if ($file['name'] === $selectedName) {
                    $found = $file;
                    break;
                }
            }

            if ($found === null) {
                $message = '所选日志文件不存在或已被移除';
            } else {
                $selected = $found;
                $lines = self::tailLines($directory.DIRECTORY_SEPARATOR.$found['name'], 200);

                if ($lines === []) {
                    $message = '日志文件为空或无法读取';
                }
            }
        }

        return [
            'files' => $files,
            'selected' => $selected,
            'lines' => array_map(fn (string $line): string => self::redact($line), $lines),
            'message' => $message,
        ];
    }

    /**
     * 日志脱敏：密码、token、secret、Authorization 等统一替换为 ***。
     */
    public static function redact(string $text): string
    {
        $keys = 'password|passwd|pwd|password_confirmation|secret|client_secret|token|access_token|refresh_token|api_key|apikey|authorization';

        $patterns = [
            // Authorization: Bearer xxx / Authorization=xxx
            '/(authorization\s*[:=]\s*)(?:(?:bearer|basic|token)\s+)?[^\s,;"\'\]]+/i' => '$1***',
            // key: "quoted value"（含 JSON）
            '/(["\']?(?:'.$keys.')["\']?\s*[:=]\s*)(["\'])(?:\\.|(?!\2).)*\2/i' => '$1$2***$2',
            // key: unquoted value
            '/(["\']?(?:'.$keys.')["\']?\s*[:=]\s*)([^"\'\s,;&}\]]+)/i' => '$1***',
            // 单独出现的 Bearer token
            '/(bearer\s+)[A-Za-z0-9\-\._~+\/=]+/i' => '$1***',
        ];

        foreach ($patterns as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }

    /**
     * @return array<string, mixed>
     */
    public static function storageInfo(): array
    {
        $total = null;
        $free = null;
        $used = null;
        $message = null;

        try {
            $base = base_path();
            $rawTotal = @disk_total_space($base);
            $rawFree = @disk_free_space($base);

            if ($rawTotal !== false) {
                $total = (float) $rawTotal;
            }
            if ($rawFree !== false) {
                $free = (float) $rawFree;
            }
            if ($total !== null && $free !== null) {
                $used = max(0.0, $total - $free);
            }

            if ($total === null || $free === null) {
                $message = '磁盘空间信息获取失败，已降级为未知';
            }
        } catch (Throwable $e) {
            $message = '磁盘空间信息获取失败，已降级为未知';
        }

        $checks = [];

        try {
            $paths = [
                ['label' => 'storage 目录', 'path' => 'storage', 'target' => storage_path()],
                ['label' => 'public 上传目录', 'path' => 'storage/app/public', 'target' => storage_path('app/public')],
            ];

            foreach ($paths as $item) {
                $exists = @is_dir($item['target']);
                $writable = $exists && @is_writable($item['target']);

                $checks[] = [
                    'label' => $item['label'],
                    'path' => $item['path'],
                    'exists' => $exists,
                    'writable' => $writable,
                    'status' => ! $exists ? '目录不存在' : ($writable ? '可写' : '不可写'),
                ];
            }
        } catch (Throwable $e) {
            $checks[] = [
                'label' => '目录写入检查',
                'path' => '—',
                'exists' => false,
                'writable' => false,
                'status' => '检查失败',
            ];
        }

        return [
            'total' => self::formatBytes($total),
            'free' => self::formatBytes($free),
            'used' => self::formatBytes($used),
            'message' => $message,
            'checks' => $checks,
        ];
    }

    /**
     * 备份状态：当前未配置时如实显示「未配置」，不伪造备份结果。
     *
     * @return array{configured: bool, status: string, detail: string}
     */
    public static function backupInfo(): array
    {
        $configured = filter_var(config('backup.enabled', false), FILTER_VALIDATE_BOOLEAN);

        return [
            'configured' => $configured,
            'status' => $configured ? '已配置' : '未配置',
            'detail' => $configured
                ? '已检测到备份配置，请通过备份服务查看执行记录。'
                : '当前未配置备份方案，暂无备份状态可展示。',
        ];
    }

    /**
     * 安全获取 git commit，失败返回「未知」。
     */
    public static function gitCommit(): string
    {
        try {
            if (! class_exists(Process::class)) {
                return '未知';
            }

            $process = new Process(['git', 'rev-parse', 'HEAD'], base_path());
            $process->setTimeout(3);
            $process->run();

            if (! $process->isSuccessful()) {
                return '未知';
            }

            $commit = trim($process->getOutput());

            return preg_match('/^[0-9a-f]{7,40}$/i', $commit) ? $commit : '未知';
        } catch (Throwable $e) {
            return '未知';
        }
    }

    /**
     * 重试单条失败任务：重新写回 jobs 表并删除失败记录。
     *
     * @return array{ok: bool, message: string, job?: array<string, mixed>}
     */
    public static function retryFailedJob(int $id): array
    {
        $failedTable = (string) config('queue.failed.table', 'failed_jobs');
        $jobsTable = (string) config('queue.connections.database.table', 'jobs');

        try {
            if (! self::tableExists($failedTable)) {
                return ['ok' => false, 'message' => '失败任务表不存在，无法重试'];
            }

            $row = DB::table($failedTable)->where('id', $id)->first();

            if ($row === null) {
                return ['ok' => false, 'message' => '失败任务不存在或已被处理'];
            }

            if (! self::tableExists($jobsTable)) {
                return ['ok' => false, 'message' => '队列表（jobs）不存在，无法重新入队'];
            }

            $payload = (string) ($row->payload ?? '');

            if (trim($payload) === '') {
                return ['ok' => false, 'message' => '失败任务载荷为空，无法重试'];
            }

            $snapshot = [
                'uuid' => (string) ($row->uuid ?? ''),
                'connection' => (string) ($row->connection ?? ''),
                'queue' => (string) ($row->queue ?? ''),
                'failed_at' => (string) ($row->failed_at ?? ''),
            ];

            DB::transaction(function () use ($failedTable, $jobsTable, $row, $id, $payload, $snapshot): void {
                $now = now()->timestamp;
                $job = [
                    'queue' => $snapshot['queue'] !== '' ? $snapshot['queue'] : 'default',
                    'payload' => $payload,
                    'attempts' => 0,
                    'available_at' => $now,
                    'created_at' => $now,
                ];

                if (Schema::hasColumn($jobsTable, 'reserve_at')) {
                    $job['reserve_at'] = null;
                }

                DB::table($jobsTable)->insert($job);
                DB::table($failedTable)->where('id', $id)->delete();
            });

            return ['ok' => true, 'message' => '失败任务已重新入队', 'job' => $snapshot];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '重试失败任务失败，请稍后重试'];
        }
    }

    /**
     * 删除单条失败任务。
     *
     * @return array{ok: bool, message: string, job?: array<string, mixed>}
     */
    public static function deleteFailedJob(int $id): array
    {
        $failedTable = (string) config('queue.failed.table', 'failed_jobs');

        try {
            if (! self::tableExists($failedTable)) {
                return ['ok' => false, 'message' => '失败任务表不存在，无法删除'];
            }

            $row = DB::table($failedTable)->where('id', $id)->first();

            if ($row === null) {
                return ['ok' => false, 'message' => '失败任务不存在或已被处理'];
            }

            $snapshot = [
                'uuid' => (string) ($row->uuid ?? ''),
                'connection' => (string) ($row->connection ?? ''),
                'queue' => (string) ($row->queue ?? ''),
                'failed_at' => (string) ($row->failed_at ?? ''),
            ];

            DB::table($failedTable)->where('id', $id)->delete();

            return ['ok' => true, 'message' => '失败任务已删除', 'job' => $snapshot];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '删除失败任务失败，请稍后重试'];
        }
    }

    public static function formatBytes(?float $bytes): string
    {
        if ($bytes === null) {
            return '未知';
        }

        if ($bytes < 1024) {
            return (int) $bytes.' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB', 'PB'];
        $value = $bytes;
        $index = -1;

        do {
            $value /= 1024;
            $index++;
        } while ($value >= 1024 && $index < count($units) - 1);

        return number_format($value, 2).' '.$units[$index];
    }

    private static function tableExists(string $table): bool
    {
        try {
            return $table !== '' && Schema::hasTable($table);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * 读取文件末尾指定行数（避免整文件读入大日志）。
     *
     * @return array<int, string>
     */
    private static function tailLines(string $path, int $maxLines = 200): array
    {
        try {
            $size = @filesize($path);

            if ($size === false || $size === 0) {
                return [];
            }

            $handle = @fopen($path, 'rb');

            if ($handle === false) {
                return [];
            }

            $chunkSize = 8192;
            $buffer = '';
            $position = $size;

            while ($position > 0 && substr_count($buffer, "\n") <= $maxLines) {
                $read = min($chunkSize, $position);
                $position -= $read;
                fseek($handle, $position);
                $chunk = fread($handle, $read);
                if ($chunk === false) {
                    break;
                }
                $buffer = $chunk.$buffer;
            }

            fclose($handle);

            $lines = preg_split('/\r\n|\r|\n/', $buffer) ?: [];

            if ($position > 0 && $lines !== []) {
                array_shift($lines);
            }

            $lines = array_values(array_filter($lines, fn ($line): bool => trim((string) $line) !== ''));

            return array_slice($lines, -$maxLines);
        } catch (Throwable $e) {
            return [];
        }
    }
}
