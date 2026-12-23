<?php

namespace App\Modules\Ledger\Services;

use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\CategoryTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CategoryTemplateService
{
    public static function query(): Builder
    {
        return CategoryTemplate::query()
            ->orderBy('sort')
            ->orderBy('id');
    }

    /**
     * 启用中的分类模板，按排序值升序。
     *
     * @return Collection<int, CategoryTemplate>
     */
    public static function activeTemplates(): Collection
    {
        return self::query()
            ->where('is_active', true)
            ->get();
    }

    /**
     * 按启用模板为新建家庭生成默认分类，返回生成数量。
     * 仅对新建家庭调用，不修改已有家庭分类；删除模板不会影响已生成的分类。
     */
    public static function applyToFamily(Family $family): int
    {
        $templates = self::activeTemplates();

        foreach ($templates as $template) {
            Category::create([
                'family_id' => (int) $family->id,
                'parent_id' => null,
                'type' => $template->type,
                'name' => $template->name,
                'icon' => null,
                'sort' => (int) $template->sort,
                'archived' => false,
            ]);
        }

        return $templates->count();
    }
}
