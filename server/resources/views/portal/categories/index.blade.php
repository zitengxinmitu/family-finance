@extends('layouts.portal')

@section('title', '分类')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">分类</h1>
        <p class="page-desc">维护支出与收入分类，支持父子分类；被流水或预算引用的分类不可删除，请改为归档。我的角色：{{ \App\Support\Labels::role($role) }}</p>
    </div>
</div>

@if ($canManage)
    <div class="card">
        <h2 class="section-title">新增分类</h2>
        <form method="POST" action="{{ route('portal.categories.store', ['family' => $family]) }}">
            @csrf
            <div class="form-grid form-grid-3">
                <div class="field">
                    <label for="new-category-type">类型</label>
                    <select id="new-category-type" name="type" required>
                        @foreach (\App\Support\Labels::CATEGORY_TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', 'expense') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="new-category-name">名称</label>
                    <input id="new-category-name" type="text" name="name" value="{{ old('name') }}" required maxlength="50" placeholder="例如：餐饮">
                </div>
                <div class="field">
                    <label for="new-category-parent">父分类</label>
                    <select id="new-category-parent" name="parent_id">
                        <option value="">无（一级分类）</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category['id'] }}" @selected((string) old('parent_id') === (string) $category['id'])>
                                {{ $category['name'] }}（{{ \App\Support\Labels::categoryType($category['type']) }}）
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="new-category-icon">图标标识（可选）</label>
                    <input id="new-category-icon" type="text" name="icon" value="{{ old('icon') }}" maxlength="100" placeholder="如 utensils">
                </div>
                <div class="field">
                    <label for="new-category-sort">排序</label>
                    <input id="new-category-sort" type="number" name="sort" value="{{ old('sort', 0) }}" step="1">
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">创建分类</button>
            </div>
        </form>
    </div>
@endif

@if (empty($categories))
    <div class="card">
        <div class="empty">还没有分类。{{ $canManage ? '请在上方创建分类。' : '请联系家庭管理员创建分类。' }}</div>
    </div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>分类名称</th>
                <th>类型</th>
                <th>父分类</th>
                <th>图标</th>
                <th>排序</th>
                <th>状态</th>
                @if ($canManage)
                    <th>操作</th>
                @endif
            </tr>
            </thead>
            <tbody>
            @foreach ($categories as $category)
                <tr>
                    <td>
                        <strong>{{ $category['name'] }}</strong>
                        @if ($canManage)
                            <details class="edit-panel">
                                <summary>编辑</summary>
                                <div class="edit-box">
                                    <form method="POST" action="{{ route('portal.categories.update', ['family' => $family, 'category' => $category['id']]) }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="form-grid">
                                            <div class="field">
                                                <label>类型</label>
                                                <select name="type" required>
                                                    @foreach (\App\Support\Labels::CATEGORY_TYPES as $value => $label)
                                                        <option value="{{ $value }}" @selected($category['type'] === $value)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="field">
                                                <label>名称</label>
                                                <input type="text" name="name" value="{{ $category['name'] }}" required maxlength="50">
                                            </div>
                                            <div class="field">
                                                <label>父分类</label>
                                                <select name="parent_id">
                                                    <option value="">无（一级分类）</option>
                                                    @foreach ($categories as $parentOption)
                                                        @if ((int) $parentOption['id'] !== (int) $category['id'])
                                                            <option value="{{ $parentOption['id'] }}" @selected((string) $category['parent_id'] === (string) $parentOption['id'])>
                                                                {{ $parentOption['name'] }}（{{ \App\Support\Labels::categoryType($parentOption['type']) }}）
                                                            </option>
                                                        @endif
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="field">
                                                <label>图标标识（可选）</label>
                                                <input type="text" name="icon" value="{{ $category['icon'] }}" maxlength="100">
                                            </div>
                                            <div class="field">
                                                <label>排序</label>
                                                <input type="number" name="sort" value="{{ $category['sort'] }}" step="1">
                                            </div>
                                            <div class="field field-full">
                                                <input type="hidden" name="archived" value="0">
                                                <label class="checkbox-row">
                                                    <input type="checkbox" name="archived" value="1" @checked($category['archived'])>
                                                    归档该分类
                                                </label>
                                            </div>
                                        </div>
                                        <div class="form-actions">
                                            <button type="submit" class="btn btn-sm btn-primary">保存修改</button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </td>
                    <td><span class="tag">{{ \App\Support\Labels::categoryType($category['type']) }}</span></td>
                    <td>{{ $category['parent_id'] ? ($parentNames[$category['parent_id']] ?? '—') : '—' }}</td>
                    <td>{{ $category['icon'] ?? '—' }}</td>
                    <td>{{ $category['sort'] }}</td>
                    <td>
                        @if ($category['archived'])
                            <span class="tag tag-muted">已归档</span>
                        @else
                            <span class="tag">使用中</span>
                        @endif
                    </td>
                    @if ($canManage)
                        <td>
                            <form class="inline-form" method="POST"
                                  action="{{ route('portal.categories.destroy', ['family' => $family, 'category' => $category['id']]) }}"
                                  onsubmit="return confirm('确定删除分类「{{ $category['name'] }}」吗？被流水/预算/子分类引用的分类需改为归档。');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-ghost">删除</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
