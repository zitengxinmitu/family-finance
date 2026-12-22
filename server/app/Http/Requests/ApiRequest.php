<?php

namespace App\Http\Requests;

use App\Modules\Family\Models\Family;
use App\Support\FamilyAccess;
use Illuminate\Foundation\Http\FormRequest;

abstract class ApiRequest extends FormRequest
{
    private ?Family $cachedFamily = null;

    private bool $familyResolved = false;

    /**
     * 解析当前请求对应的家庭：优先路由参数 {family}，其次 family_id 入参/查询参数。
     */
    protected function resolveFamily(): ?Family
    {
        if ($this->familyResolved) {
            return $this->cachedFamily;
        }

        $this->familyResolved = true;

        $routeFamily = $this->route('family');
        if ($routeFamily instanceof Family) {
            return $this->cachedFamily = $routeFamily;
        }

        $familyId = $this->input('family_id', $this->query('family_id'));
        if ($familyId === null || $familyId === '') {
            return $this->cachedFamily = null;
        }

        if (is_int($familyId)) {
            $normalized = $familyId;
        } elseif (is_string($familyId) && ctype_digit($familyId)) {
            $normalized = (int) $familyId;
        } else {
            return $this->cachedFamily = null;
        }

        if ($normalized <= 0) {
            return $this->cachedFamily = null;
        }

        return $this->cachedFamily = Family::query()->findOrFail($normalized);
    }

    protected function familyId(): int
    {
        return (int) ($this->resolveFamily()?->id ?? 0);
    }

    protected function isFamilyMember(): bool
    {
        $family = $this->resolveFamily();
        if ($family === null) {
            return true;
        }

        $user = $this->user();

        return $user !== null
            && FamilyAccess::isMember((int) $user->id, $family);
    }

    protected function isFamilyAdmin(): bool
    {
        $family = $this->resolveFamily();
        if ($family === null) {
            return true;
        }

        $user = $this->user();

        return $user !== null
            && FamilyAccess::isAdmin((int) $user->id, $family);
    }

    protected function isFamilyOwner(): bool
    {
        $family = $this->resolveFamily();
        if ($family === null) {
            return true;
        }

        $user = $this->user();

        return $user !== null
            && FamilyAccess::isOwner((int) $user->id, $family);
    }

    protected function canWriteFamily(): bool
    {
        $family = $this->resolveFamily();
        if ($family === null) {
            return true;
        }

        $user = $this->user();

        return $user !== null
            && FamilyAccess::canWrite((int) $user->id, $family);
    }
}
