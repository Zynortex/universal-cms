<?php

namespace Tests\Feature;

use App\Cms\Content\SearchIndex;
use App\Cms\Content\SearchQuery;
use App\Models\Translation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Blog\Models\Post;
use Modules\Pages\Models\Page;
use Tests\TestCase;

/** MySQL и MariaDB добавляют слова в полнотекстовый индекс только в конце транзакции, поэтому тест выходит из неё и сам убирает за собой. */
class SearchIndexTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['blog_posts', 'pages', 'content_translations', 'content_revisions', 'search_index', 'search_sources', 'settings'];

    protected array $modules = ['pages', 'blog', 'search'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        DB::commit();
    }

    protected function tearDown(): void
    {
        array_map(fn (string $table) => DB::table($table)->delete(), self::TABLES);
        parent::tearDown();
    }

    private function manyPosts(int $count = SearchIndex::BIG + 1): void
    {
        $rows = array_map(fn (int $n) => ['title' => "Запись {$n}", 'slug' => "post-{$n}", 'excerpt' => null, 'body' => '<p>обычный текст</p>', 'status' => 'published', 'published_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()], range(1, $count));
        array_map(fn (array $chunk) => DB::table('blog_posts')->insert($chunk), array_chunk($rows, 300));
    }

    private function newPost(string $title, string $body, string $slug): Post
    {
        return Post::query()->create(['title' => $title, 'slug' => $slug, 'body' => $body, 'status' => 'published', 'published_at' => now()->subHour()]);
    }

    /** @return array<int, string> */
    private function found(string $text): array
    {
        return (new SearchQuery($text))->find(Post::query()->published()->latest('published_at'), (new Post)->searchColumns())->pluck('slug')->all();
    }

    private function isReady(): bool
    {
        return (bool) DB::table('search_sources')->where('source', 'blog_posts')->value('ready');
    }

    public function test_small_site_has_no_index(): void
    {
        $this->newPost('Ремонт', '<p>текст</p>', 'repair');
        app(SearchIndex::class)->fill(5);

        $this->assertSame(['repair'], $this->found('ремонт'));
        $this->assertSame(0, DB::table('search_index')->count());
    }

    public function test_big_site_builds_the_index_and_searches_with_it(): void
    {
        $this->manyPosts();
        $this->newPost('Тёплый дом', '<p>Квартира в <b>Ташкенте</b> &amp; рядом, so‘z oʻzbekcha</p>', 'house');
        $this->newPost('Черновик', '<p>Ташкент</p>', 'draft')->update(['status' => 'draft']);

        // Первый запрос ищет по-старому, а после ответа начинает собирать индекс.
        $this->assertSame(['house'], $this->found('ташкент'));

        for ($n = 0; $n < 20 && ! $this->isReady(); $n++) {
            app(SearchIndex::class)->fill(5);
        }

        $this->assertTrue($this->isReady());
        $this->assertSame(SearchIndex::BIG + 3, DB::table('search_index')->count());

        DB::enableQueryLog();

        foreach (['ТАШКЕНТ', 'теплый', 'дом ташкент', "o'zbek", "so'z", 'в рядом', 'ташкенте & рядом'] as $text) {
            $this->assertSame(['house'], $this->found($text), $text);
        }

        $this->assertSame([], $this->found('абракадабра'));
        $this->assertSame([], $this->found('strong'));
        $this->assertStringNotContainsStringIgnoringCase(' like ', implode("\n", array_column(DB::getQueryLog(), 'query')));

        // Слово из каждой записи ищем без индекса.
        $this->assertCount(SearchQuery::LIMIT, $this->found('обычный'));
    }

    public function test_index_follows_the_records(): void
    {
        $this->manyPosts();
        $this->found('x1');
        $this->fillAll();

        $post = $this->newPost('Новость', '<p>жемчужина</p>', 'news');
        $this->assertSame(['news'], $this->found('жемчужина'));

        $post->update(['body' => '<p>изумруд</p>']);
        $this->assertSame([], $this->found('жемчужина'));
        $this->assertSame(['news'], $this->found('изумруд'));

        // Запись прочитали не целиком: слова из других столбцов остаются в индексе.
        Post::query()->select(['id', 'title'])->findOrFail($post->id)->update(['title' => 'Известие']);
        $this->assertSame(['news'], $this->found('известие изумруд'));

        $post->delete();
        $this->assertSame([], $this->found('изумруд'));
        $this->assertSame(0, DB::table('search_index')->where('record_id', $post->id)->count());

        // Записи, добавленные прямо в базу: индекс догоняет их сам, а до этого сайт ищет без него.
        DB::table('blog_posts')->insert(['title' => 'Импорт', 'slug' => 'import', 'body' => 'сапфир', 'status' => 'published', 'published_at' => now()->subMinute()]);
        // Обычная запись после них не прячет их от индекса.
        $this->newPost('Следующая', '<p>текст</p>', 'next');
        $this->assertSame(['import'], $this->found('сапфир'));
        $this->fillAll();
        $this->assertSame(['import'], $this->found('сапфир'));
        $this->assertTrue($this->isReady());
    }

    private function fillAll(): void
    {
        do {
            app(SearchIndex::class)->fill(5);
            $position = DB::table('search_sources')->where('source', 'blog_posts')->value('position');
        } while (! $this->isReady() || $position < DB::table('blog_posts')->max('id'));
    }

    public function test_translations_have_their_own_words(): void
    {
        $this->setting(['languages' => ['uz']]);
        $page = Page::query()->create(['title' => 'О нас', 'slug' => 'about', 'body' => '<p>текст</p>', 'status' => 'published']);
        $page->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz', 'body' => '<p>Toshkent shahri</p>']);
        DB::table('search_sources')->insert(['source' => 'content_translations', 'position' => 0]);
        app(SearchIndex::class)->fill(5);

        $this->assertSame(1, DB::table('search_index')->where('source', (new Translation)->getTable())->count());
        $this->get('/uz/search?q=toshkent')->assertOk()->assertSee('Biz haqimizda');
        $this->get('/uz/search?q=moskva')->assertOk()->assertDontSee('Biz haqimizda');
    }
}
