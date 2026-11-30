<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Short codes are generated from [A-Za-z0-9], so "aB3" and "Ab3" are
     * different codes. MySQL and MariaDB compare strings with the connection's
     * default collation (utf8mb4_unicode_ci), which is case-insensitive: every
     * case variant of a code resolved to the same link, and the unique index
     * treated them as duplicates. A binary collation makes lookups and the
     * unique index exact. SQLite and PostgreSQL already compare with `=` by
     * byte value, so they need no change.
     */
    public function up(): void
    {
        if (! $this->usesMysqlCollations()) {
            return;
        }

        Schema::table('links', function (Blueprint $table) {
            $table->string('code', 16)->collation($this->charset().'_bin')->change();
        });
    }

    public function down(): void
    {
        if (! $this->usesMysqlCollations()) {
            return;
        }

        $collation = Schema::getConnection()->getConfig('collation') ?: $this->charset().'_unicode_ci';

        Schema::table('links', function (Blueprint $table) use ($collation) {
            $table->string('code', 16)->collation($collation)->change();
        });
    }

    private function usesMysqlCollations(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private function charset(): string
    {
        return Schema::getConnection()->getConfig('charset') ?: 'utf8mb4';
    }
};
