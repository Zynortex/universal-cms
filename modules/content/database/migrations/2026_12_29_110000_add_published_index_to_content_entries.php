<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Записи всех типов от новых к старым: так поиск останавливается, как только нашёл достаточно.
        Schema::table('content_entries', fn (Blueprint $table) => $table->index(['status', 'published_at', 'type']));
    }

    public function down(): void
    {
        Schema::table('content_entries', fn (Blueprint $table) => $table->dropIndex(['status', 'published_at', 'type']));
    }
};
