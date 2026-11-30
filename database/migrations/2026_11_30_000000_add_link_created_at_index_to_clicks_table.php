<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every stats query filters clicks by link_id and then sorts, buckets or
     * counts by created_at. A composite index serves all of them from the
     * index instead of scanning every click of the link.
     */
    public function up(): void
    {
        Schema::table('clicks', function (Blueprint $table) {
            $table->index(['link_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('clicks', function (Blueprint $table) {
            $table->dropIndex(['link_id', 'created_at']);
        });
    }
};
