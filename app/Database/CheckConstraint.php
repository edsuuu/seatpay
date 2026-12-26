<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Support\Facades\DB;

/**
 * O construtor de esquema do Laravel não escreve CHECK. PostgreSQL e MySQL recebem a restrição; o SQLite,
 * que não aceita uma depois da tabela criada, recebe gatilhos que recusam a mesma coisa.
 */
final class CheckConstraint
{
    /**
     * As colunas vão entre chaves: "{price_cents} > 0".
     */
    public static function add(string $table, string $name, string $expression): void
    {
        $constraint = "{$table}_{$name}_check";

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $condition = preg_replace('/\{(\w+)\}/', '$1', $expression);
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$constraint} CHECK ({$condition})");

            return;
        }

        $condition = preg_replace('/\{(\w+)\}/', 'NEW.$1', $expression);
        foreach (['INSERT', 'UPDATE'] as $event) {
            $trigger = $constraint.'_'.mb_strtolower($event);
            DB::statement("CREATE TRIGGER {$trigger} BEFORE {$event} ON {$table} WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, 'CHECK constraint failed: {$constraint}'); END");
        }
    }
}
