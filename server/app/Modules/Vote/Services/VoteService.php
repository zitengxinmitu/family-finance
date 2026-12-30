<?php

namespace App\Modules\Vote\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Models\VoteBallot;
use App\Modules\Vote\Models\VoteOption;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

class VoteService
{
    public const MIN_OPTIONS = 2;
    public const MAX_OPTIONS = 10;
    public const MAX_OPTION_LENGTH = 50;

    public static function optionRules(): array
    {
        return [
            'options' => ['required', 'array', 'min:'.self::MIN_OPTIONS, 'max:'.self::MAX_OPTIONS],
            'options.*' => ['required', 'string', 'max:'.self::MAX_OPTION_LENGTH],
        ];
    }

    public static function optionMessages(): array
    {
        return [
            'options.required' => '请填写投票选项',
            'options.array' => '投票选项格式不正确',
            'options.min' => '至少需要 2 个选项',
            'options.max' => '最多只能设置 10 个选项',
            'options.*.required' => '选项不能为空',
            'options.*.string' => '选项格式不正确',
            'options.*.max' => '选项不能超过 50 字',
        ];
    }

    public static function validateOptionValues(Validator $validator, mixed $options): void
    {
        if (! is_array($options)) {
            return;
        }

        $seen = [];
        foreach ($options as $key => $option) {
            if (! is_string($option)) {
                continue;
            }

            $label = trim($option);
            if ($label === '') {
                $validator->errors()->add('options.'.$key, '选项不能为空');
                continue;
            }

            $normalized = mb_strtolower($label);
            if (isset($seen[$normalized])) {
                $validator->errors()->add('options.'.$key, '选项不能重复');
                continue;
            }

            $seen[$normalized] = true;
        }
    }

    /**
     * @return array<int, string>
     */
    public static function normalizeOptionLabels(mixed $options): array
    {
        if (! is_array($options)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请填写投票选项', 422);
        }

        $labels = [];
        foreach (array_values($options) as $option) {
            $label = is_string($option) ? trim($option) : '';
            if ($label === '') {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '选项不能为空', 422);
            }
            if (mb_strlen($label) > self::MAX_OPTION_LENGTH) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '选项不能超过 50 字', 422);
            }
            $labels[] = $label;
        }

        if (count($labels) < self::MIN_OPTIONS) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '至少需要 2 个选项', 422);
        }
        if (count($labels) > self::MAX_OPTIONS) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '最多只能设置 10 个选项', 422);
        }

        $seen = [];
        foreach ($labels as $label) {
            $normalized = mb_strtolower($label);
            if (isset($seen[$normalized])) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '选项不能重复', 422);
            }
            $seen[$normalized] = true;
        }

        return $labels;
    }

    public static function resolveFamily(User $user, int|string|null $familyId): Family
    {
        if ($familyId !== null && $familyId !== '') {
            $family = Family::query()->findOrFail((int) $familyId);
            FamilyAccess::memberOrFail((int) $user->id, $family);

            return $family;
        }

        $defaultFamilyId = FamilyAccess::defaultFamilyId($user);

        if ($defaultFamilyId === null) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '您尚未加入任何家庭', 403);
        }

        $family = Family::query()->findOrFail($defaultFamilyId);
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

        return ($vote->created_by !== null && (int) $vote->created_by === (int) $user->id)
            || FamilyAccess::isAdmin((int) $user->id, $vote->family_id);
    }

    /**
     * @return array{list: array<int, array<string, mixed>>, pagination: array{page: int, page_size: int, total: int}}
     */
    public static function paginate(Family $family, User $user, ?string $status, int $page, int $pageSize): array
    {
        $query = Vote::query()
            ->where('family_id', $family->id)
            ->with(['creator', 'ballots', 'options', 'family']);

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
        return self::createRecord($family, (int) $user->id, null, $data);
    }

    public static function createByAdmin(Family $family, Admin $admin, array $data): Vote
    {
        return self::createRecord($family, null, (int) $admin->id, $data);
    }

    private static function createRecord(Family $family, ?int $userId, ?int $adminId, array $data): Vote
    {
        $labels = self::normalizeOptionLabels($data['options'] ?? []);

        return DB::transaction(function () use ($family, $userId, $adminId, $data, $labels): Vote {
            $vote = Vote::create([
                'family_id' => $family->id,
                'created_by' => $userId,
                'created_by_admin_id' => $adminId,
                'question' => $data['question'],
                'description' => $data['description'] ?? null,
                'ends_at' => isset($data['ends_at']) && $data['ends_at'] !== null && $data['ends_at'] !== ''
                    ? DateHelper::parse((string) $data['ends_at'])
                    : null,
                'closed_at' => null,
            ]);

            foreach ($labels as $index => $label) {
                $vote->options()->create([
                    'label' => $label,
                    'sort_order' => $index + 1,
                ]);
            }

            return $vote->refresh();
        });
    }

    public static function detail(Vote $vote, User $user): array
    {
        $vote->loadMissing(['creator', 'ballots.user', 'options', 'family']);

        $data = self::present($vote, $user);
        $votersByOption = [];

        foreach ($vote->ballots as $ballot) {
            $optionId = (int) $ballot->option_id;
            if ($optionId <= 0) {
                continue;
            }

            $votersByOption[$optionId][] = [
                'member_id' => (int) $ballot->user_id,
                'name' => $ballot->user?->name,
            ];
        }

        foreach ($data['options'] as $index => $option) {
            $data['options'][$index]['voters'] = $votersByOption[$option['id']] ?? [];
        }

        $data['can_close'] = self::canClose($vote, $user);

        return $data;
    }

    public static function ballot(Vote $vote, User $user, int $optionId): Vote
    {
        DB::transaction(function () use ($vote, $user, $optionId): void {
            $locked = Vote::query()->whereKey($vote->id)->lockForUpdate()->firstOrFail();

            if (self::isClosed($locked)) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '投票已结束，无法投票或改票', 409);
            }

            $optionExists = VoteOption::query()
                ->where('vote_id', $locked->id)
                ->whereKey($optionId)
                ->exists();

            if (! $optionExists) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '所选选项不属于该投票', 422);
            }

            VoteBallot::updateOrCreate(
                [
                    'vote_id' => $locked->id,
                    'user_id' => $user->id,
                ],
                [
                    'option_id' => $optionId,
                ],
            );
        });

        return $vote->refresh()->load(['creator', 'ballots.user', 'options', 'family']);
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

        return $vote->refresh()->load(['creator', 'ballots.user', 'options', 'family']);
    }

    public static function present(Vote $vote, User $user): array
    {
        $vote->loadMissing(['creator', 'ballots', 'options', 'family']);

        $counts = [];
        $myOptionId = null;

        foreach ($vote->ballots as $ballot) {
            $optionId = (int) $ballot->option_id;
            if ($optionId <= 0) {
                continue;
            }

            $counts[$optionId] = ($counts[$optionId] ?? 0) + 1;

            if ((int) $ballot->user_id === (int) $user->id) {
                $myOptionId = $optionId;
            }
        }

        $options = [];
        $total = 0;
        foreach ($vote->options as $option) {
            $optionId = (int) $option->id;
            $count = (int) ($counts[$optionId] ?? 0);
            $total += $count;

            $options[] = [
                'id' => $optionId,
                'label' => $option->label,
                'count' => $count,
            ];
        }

        return [
            'id' => (int) $vote->id,
            'question' => $vote->question,
            'description' => (string) ($vote->description ?? ''),
            'options' => $options,
            'total' => $total,
            'my_option_id' => $myOptionId,
            'status' => self::isClosed($vote) ? Vote::STATUS_CLOSED : Vote::STATUS_OPEN,
            'can_create' => self::canCreate($vote, $user),
            'created_by' => $vote->isPlatformCreated()
                ? [
                    'id' => null,
                    'name' => '平台运营',
                ]
                : [
                    'id' => $vote->created_by !== null ? (int) $vote->created_by : null,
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
