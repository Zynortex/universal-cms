<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            // Списки сайта: по одному индексу база находит и порядок, и количество, не читая тексты.
            $table->index(['status', 'published_at']);
            // Со старым индексом MySQL считал записи по самим строкам.
            $table->dropIndex(['status']);
            // Список в админке: порядок и поиск по названию.
            $table->index('created_at');
            $table->index('title');
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->index('status');
            $table->dropIndex(['status', 'published_at']);
            $table->dropIndex(['created_at']);
            $table->dropIndex(['title']);
        });
    }
};
