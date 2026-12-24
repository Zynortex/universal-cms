<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';

        // Слова записей для поиска на большом сайте, см. App\Cms\Content\SearchIndex. На маленьком таблица пустая.
        Schema::create('search_index', function (Blueprint $table) use ($sqlite) {
            $table->id();
            $table->string('source', 50);
            $table->unsignedBigInteger('record_id');
            $table->mediumText('words');
            $table->unique(['source', 'record_id']);
            $sqlite || $table->fullText('words');
        });

        Schema::create('search_sources', function (Blueprint $table) {
            $table->string('source', 50)->primary();
            // До какой записи собран индекс.
            $table->unsignedBigInteger('position')->default(0);
            $table->boolean('ready')->default(false);
        });

        if ($sqlite) {
            // В сборке SQLite может не быть FTS5. Тогда сайт ищет без индекса, как раньше.
            rescue(fn () => DB::unprepared(<<<'SQL'
                CREATE VIRTUAL TABLE search_words USING fts5(words, content='search_index', content_rowid='id', detail='none', tokenize='unicode61 remove_diacritics 0');
                CREATE TRIGGER search_index_added AFTER INSERT ON search_index BEGIN
                    INSERT INTO search_words(rowid, words) VALUES (new.id, new.words);
                END;
                CREATE TRIGGER search_index_deleted AFTER DELETE ON search_index BEGIN
                    INSERT INTO search_words(search_words, rowid, words) VALUES ('delete', old.id, old.words);
                END;
                CREATE TRIGGER search_index_changed AFTER UPDATE ON search_index BEGIN
                    INSERT INTO search_words(search_words, rowid, words) VALUES ('delete', old.id, old.words);
                    INSERT INTO search_words(rowid, words) VALUES (new.id, new.words);
                END;
                SQL), report: false);
        }
    }

    public function down(): void
    {
        DB::connection()->getDriverName() === 'sqlite' && DB::statement('DROP TABLE IF EXISTS search_words');
        Schema::dropIfExists('search_index');
        Schema::dropIfExists('search_sources');
    }
};
