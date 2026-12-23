<?php

namespace App\Filament\Resources\FeedbackResource\Pages;

use App\Filament\Resources\FeedbackResource;
use App\Modules\Notification\Models\Feedback;
use App\Support\AdminPermissions;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewFeedback extends ViewRecord
{
    protected static string $resource = FeedbackResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('reply')
                ->label('回复')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::MANAGE_FEEDBACKS))
                ->form(FeedbackResource::replyFormSchema())
                ->fillForm(fn (Feedback $record): array => [
                    'status' => $record->status,
                    'admin_reply' => $record->admin_reply ?? '',
                ])
                ->modalHeading('回复反馈')
                ->action(function (Feedback $record, array $data): void {
                    FeedbackResource::handleReply($record, $data);
                    $this->refreshFormData(['status', 'admin_reply', 'repliedByAdmin.name', 'replied_at', 'updated_at']);
                }),
        ];
    }
}
