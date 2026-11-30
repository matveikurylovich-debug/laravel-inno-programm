<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_outbox', function (Blueprint $table): void {
            $table->timestamp('dead_at')->nullable()->after('attempts');
            $table->index(['dead_at', 'published_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('catalog_outbox', function (Blueprint $table): void {
            $table->dropIndex(['dead_at', 'published_at', 'id']);
            $table->dropColumn('dead_at');
        });
    }
};
