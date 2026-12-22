<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A MySQL and MariaDB TIMESTAMP stops at 2038-01-19 03:14:07 UTC, so issuing a
     * token that expires later (POST /api/tokens accepts any future date) failed
     * the insert with a 500. DATETIME holds any year, as links.expires_at already
     * does. Values are written in the app time zone (UTC) either way, so stored
     * expiries keep their meaning. SQLite has no such limit and is left alone.
     */
    public function up(): void
    {
        if (! $this->usesMysqlTypes()) {
            return;
        }

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dateTime('expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! $this->usesMysqlTypes()) {
            return;
        }

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->change();
        });
    }

    private function usesMysqlTypes(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
