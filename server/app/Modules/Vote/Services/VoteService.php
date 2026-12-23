<?php

namespace App\Modules\Vote\Services;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Models\VoteBallot;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class VoteService
{
    public static function resolveFamily(User $user, int|string|null $familyId): Family
    {
        if ($familyId !== null && $familyId !== '') {
            $family = Family::query()->findOrFail((int) $familyId);
            FamilyAccess::memberOrFail((int) $user->id, $family);

            return $family;
        }

        $membership = FamilyMember::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->first();

        if ($membership === null) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '您尚未加入任何家庭', 403);
        }

        $family = Family::query()->findOrFail((int) $membership->family_id);
        FamilyAccess::memberOrFail((int) $user->id, $family);

        return $family;
    }

    public static function isClosed(Vote $vote): bool
    {
        if ($vote->closed_at !== null) {
            return true;
        }

        return $vote->ends_at !== null && $vote->ends_at->lessThanOrEqualTo(now());
    }

    public static function canClose(Vote $vote, User $user): bool
    {
        if (self::isClosed($vote)) {
            return false;
        }

        return (int) $vote->created_by === (int) $user->id
            || FamilyAccess::isAdmin((int) $user->id, $vote->family_id);
    }

    /**
     * @return array{list: array<int, array<string, mixed>>, pagination: array{page: int, page_size: int, total: int}}
     */
    public static function paginate(Family $family, User $user, ?string $status, int $page, int $pageSize): array
    {
        $query = Vote::query()
            ->where('family_id', $family->id)
            ->with(['creator', 'ballots']);

        if ($status === Vote::STATUS_OPEN) {
            $query->whereNull('closed_at')
                ->where(function ($builder) {
                    $builder->whereNull('ends_at')
                        ->orWhere('ends_at', '>', now());
                });
        } elseif ($status === Vote::STATUS_CLOSED) {
            $query->where(function ($builder) {
                $builder->whereNotNull('closed_at')
                    ->orWhere(function ($inner) {
                        $inner->whereNotNull('ends_at')
                            ->where('ends_at', '<=', now());
                    });
            });
        }

        $total = (int) (clone $query)->count();
        $votes = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, $pageSize)
            ->get();

        return [
            'list' => $votes
                ->map(fn (Vote $vote) => self::present($vote, $user))
                ->values()
                ->all(),
            'pagination' => [
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
            ],
        ];
    }

    public static function canCreate(Vote $vote, User $user): bool
    {
        $family = $vote->family;

        return $family !== null && FamilyAccess::isAdminOrOwner((int) $user->id, $family);
    }

    public static function create(Family $family, User $user, array $data): Vote
    {
        return Vote::create([
            'family_id' => $family->id,
            'created_by' => $user->id,
            'question' => $data['question'],
            'description' => $data['description'] ?? null,
            'option_a_label' => $data['option_a'],
            'option_b_label' => $data['option_b'],
            'ends_at' => isset($data['ends_at']) && $data['ends_at'] !== null && $data['ends_at'] !== ''
                ? DateHelper::parse((string) $data['ends_at'])
                : null,
            'closed_at' => null,
        ])->refresh();
    }

    public static function detail(Vote $vote, User $user): array
    {
        $vote->loadMissing(['creator', 'ballots.user']);

        $data = self::present($vote, $user);
        $voters = ['a' => [], 'b' => []];

        foreach ($vote->ballots as $ballot) {
            $choice = $ballot->choice;
            if (! isset($voters[$choice])) {
                continue;
            }

            $voters[$choice][] = [
                'member_id' => (int) $ballot->user_id,
                'name' => $ballot->user?->name,
            ];
        }

        $data['voters'] = $voters;
        $data['can_close'] = self::canClose($vote, $user);

        return $data;
    }

    public static function ballot(Vote $vote, User $user, string $choice): Vote
    {
        DB::transaction(function () use ($vote, $user, $choice): void {
            $locked = Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();

            if (self::isClosed($locked)) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '投票已结束，无法投票或改票', 409);
            }

            VoteBallot::updateOrCreate(
                [
                    'vote_id' => $locked->id,
                    'user_id' => $user->id,
                ],
                [
                    'choice' => $choice,
                ],
            );
        });

        return $vote->refresh()->load(['creator', 'ballots.user']);
    }

    public static function close(Vote $vote, User $user): Vote
    {
        DB::transaction(function () use ($vote): void {
            $locked = Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();

            if (self::isClosed($locked)) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '投票已结束', 409);
            }

            $locked->closed_at = now();
            $locked->save();
        });

        return $vote->refresh()->load(['creator', 'ballots.user']);
    }

    public static function present(Vote $vote, User $user): array
    {
        $vote->loadMissing(['creator', 'ballots', 'family']);

        $countA = 0;
        $countB = 0;
        $myChoice = null;

        foreach ($vote->ballots as $ballot) {
            if ($ballot->choice === VoteBallot::CHOICE_A) {
                $countA++;
            } elseif ($ballot->choice === VoteBallot::CHOICE_B) {
                $countB++;
            }

            if ((int) $ballot->user_id === (int) $user->id) {
                $myChoice = $ballot->choice;
            }
        }

        return [
            'id' => (int) $vote->id,
            'question' => $vote->question,
            'description' => (string) ($vote->description ?? ''),
            'option_a' => [
                'label' => $vote->option_a_label,
                'count' => $countA,
            ],
            'option_b' => [
                'label' => $vote->option_b_label,
                'count' => $countB,
            ],
            'total' => $countA + $countB,
            'my_choice' => $myChoice,
            'status' => self::isClosed($vote) ? Vote::STATUS_CLOSED : Vote::STATUS_OPEN,
            'can_create' => self::canCreate($vote, $user),
            'created_by' => [
                'id' => (int) $vote->created_by,
                'name' => $vote->creator?->name,
            ],
            'ends_at' => self::formatDateTime($vote->ends_at),
            'created_at' => self::formatDateTime($vote->created_at),
        ];
    }

    private static function formatDateTime(?CarbonInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return $date->copy()
            ->setTimezone(config('app.timezone', 'Asia/Shanghai'))
            ->format('Y-m-d H:i:s');
    }
}
