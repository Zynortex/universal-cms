<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Порядок и поиск по названию. Статус и дата в индексе для того, чтобы база не читала ради них строку с текстами.
        Schema::table('content_entries', fn (Blueprint $table) => $table->index(['type', 'title', 'status', 'published_at'], 'content_entries_title_index'));
    }

    public function down(): void
    {
        Schema::table('content_entries', fn (Blueprint $table) => $table->dropIndex('content_entries_title_index'));
    }
};
