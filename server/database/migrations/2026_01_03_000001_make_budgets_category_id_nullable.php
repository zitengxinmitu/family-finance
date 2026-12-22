<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 仅用于 MySQL 5.7+ / MariaDB 存量库：
     * - budgets.category_id 改为可空并建立指向 categories.id 的外键；
     * - 历史 total 预算的 category_id=0 清洗为 NULL。
     *
     * SQLite 测试库由修正后的初始迁移直接建表，这里直接跳过。
     */
    public function up(): void
    {
        if (! $this->isMySqlFamily()) {
            return;
        }

        $constraint = $this->findCategoryForeignKey();
        $constraintName = $constraint ?? 'budgets_category_id_foreign';

        if ($constraint !== null) {
            DB::statement('ALTER TABLE `budgets` DROP FOREIGN KEY `'.$this->escapeIdentifier($constraint).'`');
        }

        DB::statement('ALTER TABLE `budgets` MODIFY COLUMN `category_id` BIGINT UNSIGNED NULL DEFAULT NULL');

        DB::table('budgets')->where('category_id', 0)->update(['category_id' => null]);

        DB::statement(
            'ALTER TABLE `budgets` ADD CONSTRAINT `'.$this->escapeIdentifier($constraintName).'` '
            .'FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT'
        );
    }

    public function down(): void
    {
        if (! $this->isMySqlFamily()) {
            return;
        }

        $constraint = $this->findCategoryForeignKey();
        if ($constraint !== null) {
            DB::statement('ALTER TABLE `budgets` DROP FOREIGN KEY `'.$this->escapeIdentifier($constraint).'`');
        }

        DB::table('budgets')->whereNull('category_id')->update(['category_id' => 0]);

        DB::statement('ALTER TABLE `budgets` MODIFY COLUMN `category_id` BIGINT UNSIGNED NOT NULL DEFAULT 0');
    }

    private function isMySqlFamily(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function findCategoryForeignKey(): ?string
    {
        $name = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'budgets')
            ->where('COLUMN_NAME', 'category_id')
            ->whereNotNull('REFERENCED_TABLE_NAME')
            ->value('CONSTRAINT_NAME');

        return is_string($name) && $name !== '' ? $name : null;
    }

    private function escapeIdentifier(string $identifier): string
    {
        return str_replace('`', '``', $identifier);
    }
};
