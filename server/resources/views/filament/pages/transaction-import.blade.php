<x-filament-panels::page>
    @php
        $cardStyle = 'border: 1px solid rgba(0,0,0,.08); border-radius: 12px; padding: 16px; background: #fff;';
        $thStyle = 'text-align: left; padding: 6px 8px; border-bottom: 1px solid rgba(0,0,0,.1); font-size: 12px; color: #374151;';
        $tdStyle = 'padding: 6px 8px; border-bottom: 1px solid rgba(0,0,0,.06); font-size: 12px; vertical-align: top;';
    @endphp

    <div class="alert" style="border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; border-radius: 10px; padding: 12px 16px;">
        <strong>重要提示：</strong>导入为<strong>追加写入</strong>，不会对重复流水自动去重，请先预览确认后再导入。
    </div>

    <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin: 12px 0;">
        <a class="fi-btn" href="{{ route('admin.imports.template') }}"
           style="display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px; border: 1px solid rgba(0,0,0,.15); background: #fff; color: #111827; text-decoration: none; font-size: 14px;">
            下载 CSV 模板
        </a>
    </div>

    <x-filament-panels::form wire:submit="preview">
        {{ $this->form }}

        <div class="flex items-center gap-3">
            <x-filament::button type="submit" icon="heroicon-o-eye">
                预览前 50 行
            </x-filament::button>
        </div>
    </x-filament-panels::form>

    @if ($preview !== null)
        <div style="{{ $cardStyle }}">
            <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                <div>
                    <div style="font-size: 15px; font-weight: 600;">预览结果</div>
                    <div style="font-size: 13px; color: #6b7280; margin-top: 4px;">
                        家庭：{{ $preview['family_name'] }} · 文件：{{ $preview['file_name'] }} ·
                        共 {{ $preview['total'] }} 行，可导入 {{ $preview['valid'] }} 行，异常 {{ $preview['invalid'] }} 行
                    </div>
                </div>
                <div>
                    <button type="button" wire:click="confirmImport"
                            wire:confirm="确认导入？导入为追加写入，不会对重复流水自动去重。"
                            wire:loading.attr="disabled"
                            style="padding: 8px 16px; border-radius: 8px; background: #14532d; color: #fff; font-size: 14px; cursor: pointer; border: none;">
                        确认导入
                    </button>
                </div>
            </div>

            <div style="font-size: 12px; color: #6b7280; margin-bottom: 8px;">
                以下展示前 50 行预览（错误行号对应 CSV 文件行号，表头为第 1 行）。
            </div>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                    <tr>
                        <th style="{{ $thStyle }}">行号</th>
                        <th style="{{ $thStyle }}">状态</th>
                        <th style="{{ $thStyle }}">type</th>
                        <th style="{{ $thStyle }}">amount_yuan</th>
                        <th style="{{ $thStyle }}">account_name</th>
                        <th style="{{ $thStyle }}">category_name</th>
                        <th style="{{ $thStyle }}">member_email</th>
                        <th style="{{ $thStyle }}">occurred_at</th>
                        <th style="{{ $thStyle }}">note</th>
                        <th style="{{ $thStyle }}">错误原因</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($preview['rows'] as $row)
                        <tr>
                            <td style="{{ $tdStyle }}">{{ $row['line'] }}</td>
                            <td style="{{ $tdStyle }}">
                                @if ($row['valid'])
                                    <span style="color: #166534;">可导入</span>
                                @else
                                    <span style="color: #b91c1c;">异常</span>
                                @endif
                            </td>
                            <td style="{{ $tdStyle }}">{{ $row['data']['type'] }}</td>
                            <td style="{{ $tdStyle }}">{{ $row['data']['amount_yuan'] }}</td>
                            <td style="{{ $tdStyle }}">{{ $row['data']['account_name'] }}</td>
                            <td style="{{ $tdStyle }}">{{ $row['data']['category_name'] }}</td>
                            <td style="{{ $tdStyle }}">{{ $row['data']['member_email'] }}</td>
                            <td style="{{ $tdStyle }}">{{ $row['data']['occurred_at'] }}</td>
                            <td style="{{ $tdStyle }}">{{ $row['data']['note'] }}</td>
                            <td style="{{ $tdStyle }}; color: #b91c1c;">
                                {{ $row['valid'] ? '—' : implode('；', $row['errors']) }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            @if (! empty($preview['errors']))
                <div style="margin-top: 16px;">
                    <div style="font-size: 14px; font-weight: 600; color: #b91c1c; margin-bottom: 6px;">
                        错误汇总（共 {{ count($preview['errors']) }} 行有错误）
                    </div>
                    <ul style="margin: 0; padding-left: 18px; font-size: 13px; color: #7f1d1d;">
                        @foreach ($preview['errors'] as $error)
                            <li>第 {{ $error['line'] }} 行：{{ implode('；', $error['errors']) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endif

    @if ($importResult !== null)
        <div style="{{ $cardStyle }}">
            <div style="font-size: 15px; font-weight: 600; margin-bottom: 8px;">导入结果</div>
            <div style="font-size: 14px;">
                家庭：{{ $importResult['family_name'] }} ·
                共 {{ $importResult['total'] }} 行 ·
                成功 <strong style="color: #166534;">{{ $importResult['success'] }}</strong> 行 ·
                失败 <strong style="color: #b91c1c;">{{ $importResult['failed'] }}</strong> 行
            </div>
            @if (! empty($importResult['error_report_file']))
                <div style="margin-top: 12px;">
                    <a class="fi-btn" href="{{ route('admin.imports.error-report', ['file' => $importResult['error_report_file']]) }}"
                       style="display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px; border: 1px solid rgba(0,0,0,.15); background: #fff; color: #111827; text-decoration: none; font-size: 14px;">
                        下载失败行 CSV 错误报告
                    </a>
                </div>
            @endif
        </div>
    @endif
</x-filament-panels::page>
