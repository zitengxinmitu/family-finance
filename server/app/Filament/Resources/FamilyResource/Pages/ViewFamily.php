<?php

namespace App\Filament\Resources\FamilyResource\Pages;

use App\Filament\Pages\AdminBookkeeping;
use App\Filament\Resources\FamilyResource;
use App\Models\Admin;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Ledger\Services\CategoryMaintenanceService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use App\Support\Labels;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Exists;

class ViewFamily extends ViewRecord
{
    protected static string $resource = FamilyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('bookkeeping')
                ->label('代记账')
                ->icon('heroicon-o-pencil-square')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::BOOKKEEPING))
                ->url(fn (Family $record): string => AdminBookkeeping::getUrl(['family_id' => $record->getKey()])),
            Actions\Action::make('archiveUnusedCategories')
                ->label('归档未使用分类')
                ->icon('heroicon-o-archive-box')
                ->color('warning')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES))
                ->requiresConfirmation()
                ->modalHeading('归档未使用分类')
                ->modalDescription('仅归档无流水、无预算的分类，不会删除分类，也不影响已有流水/预算的分类。确认批量归档？')
                ->modalSubmitActionLabel('确认归档')
                ->form([
                    Forms\Components\Placeholder::make('unused_categories')
                        ->label('将被归档的分类')
                        ->content(function (Family $record): HtmlString {
                            $categories = CategoryMaintenanceService::unusedCategories($record);

                            if ($categories->isEmpty()) {
                                return new HtmlString('<div>暂无未使用分类，无需归档。</div>');
                            }

                            $items = '';

                            foreach ($categories as $category) {
                                $items .= '<li>'.e((string) $category->name)
                                    .'（'.e(Labels::categoryType($category->type))
                                    .'，ID: '.(int) $category->id.'）</li>';
                            }

                            return new HtmlString(
                                '<div>共 '.$categories->count().' 个分类将被归档：</div><ul>'.$items.'</ul>'
                            );
                        }),
                ])
                ->action(function (Family $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    $result = CategoryMaintenanceService::archiveUnused($record, $admin, request()->ip());

                    if ($result['count'] === 0) {
                        Notification::make()
                            ->warning()
                            ->title('暂无可归档分类')
                            ->body('当前没有无流水且无预算的未归档分类')
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('已批量归档 '.$result['count'].' 个未使用分类')
                        ->send();
                }),
            Actions\Action::make('disable')
                ->label('停用家庭')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('停用家庭')
                ->modalDescription('停用后该家庭在门户与接口的访问将被拒绝。确认停用？')
                ->visible(fn (Family $record): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES) && $record->disabled_at === null)
                ->action(function (Family $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    FamilyService::disableByAdmin($record, $admin, request()->ip());
                    Notification::make()->success()->title('家庭已停用')->send();
                }),
            Actions\Action::make('enable')
                ->label('恢复家庭')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('恢复家庭')
                ->modalDescription('恢复后该家庭可重新在门户与接口访问。确认恢复？')
                ->visible(fn (Family $record): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES) && $record->disabled_at !== null)
                ->action(function (Family $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    FamilyService::enableByAdmin($record, $admin, request()->ip());
                    Notification::make()->success()->title('家庭已恢复')->send();
                }),
            Actions\Action::make('transfer')
                ->label('转让创建者')
                ->icon('heroicon-o-arrows-right-left')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES))
                ->requiresConfirmation()
                ->modalDescription('转让后新创建者将成为家庭创建者，原创建者保留管理员角色，确认转让？')
                ->form([
                    Forms\Components\Select::make('user_id')
                        ->label('新创建者')
                        ->options(fn (Family $record): array => $record->members()
                            ->with('user')
                            ->where('user_id', '!=', (int) $record->owner_id)
                            ->orderBy('id')
                            ->get()
                            ->mapWithKeys(fn (FamilyMember $member) => [
                                (int) $member->user_id => ($member->user?->name ?? '用户 #'.$member->user_id)
                                    .'（'.Labels::role($member->role).'）',
                            ])
                            ->all())
                        ->searchable()
                        ->required()
                        ->exists(
                            'family_members',
                            'user_id',
                            modifyRuleUsing: fn (Exists $rule, Family $record) => $rule
                                ->where('family_id', (int) $record->id),
                        )
                        ->validationMessages([
                            'required' => '请选择新的家庭创建者',
                            'exists' => '只能选择该家庭现有成员',
                        ]),
                ])
                ->modalHeading('转让家庭创建者')
                ->action(function (Family $record, array $data): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    try {
                        FamilyService::transferOwnershipByAdmin(
                            $record,
                            (int) $data['user_id'],
                            $admin,
                            request()->ip(),
                        );
                    } catch (BusinessException $e) {
                        Notification::make()->danger()->title('转让失败')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('家庭创建者已转让')->send();
                }),
            Actions\Action::make('dissolve')
                ->label('解散家庭')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('解散家庭')
                ->modalDescription('解散后该家庭及其账户、分类、流水、预算、成员与附件将被永久删除（审计日志保留），确认解散？')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES))
                ->successRedirectUrl(fn (): string => FamilyResource::getUrl('index'))
                ->action(function (Family $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    try {
                        FamilyService::dissolveByAdmin($record, $admin, request()->ip());
                    } catch (BusinessException $e) {
                        Notification::make()->danger()->title('解散失败')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('家庭已解散')->send();
                }),
        ];
    }
}
