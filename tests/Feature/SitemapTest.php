<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use App\Cms\Locales;
use App\Cms\Sitemap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Blog\Models\Post;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\TypeSchema;
use Modules\Pages\Models\Page;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content'];

    /** @return array<int, Post> */
    private function posts(int $count): array
    {
        return array_map(fn (int $n) => Post::query()->create(['title' => "Post {$n}", 'slug' => "post-{$n}", 'body' => '<p>text</p>', 'status' => 'published', 'published_at' => now()->subDay()]), range(1, $count));
    }

    /** @return array<int, string> все адреса карты, собранной частями */
    private function fromParts(int $size): array
    {
        $sitemap = app(Sitemap::class);
        $parts = $sitemap->parts($size);
        $this->assertNotNull($parts);
        $urls = [];

        foreach ($parts as $part) {
            $found = array_column($sitemap->part($part, $size), 'loc');
            $this->assertLessThanOrEqual($size, count($found));
            $urls = [...$urls, ...$found];
        }

        sort($urls);

        return $urls;
    }

    public function test_small_site_has_one_file(): void
    {
        $this->posts(3);

        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<urlset', false)->assertDontSee('<sitemapindex', false)
            ->assertSee('<loc>'.url('/blog/post-3').'</loc>', false);
    }

    public function test_big_site_has_an_index_and_parts_with_the_same_addresses(): void
    {
        $this->setting(['languages' => ['uz']]);
        Page::query()->create(['title' => 'About', 'slug' => 'about', 'status' => 'published']);

        foreach ($posts = $this->posts(9) as $n => $post) {
            $n % 2 === 0 && $post->translate('uz', ['title' => "Yozuv {$n}", 'slug' => "yozuv-{$n}"]);
        }

        $posts[3]->delete();

        $whole = array_column(app(Sitemap::class)->all(), 'loc');
        sort($whole);

        $this->assertContains(url('/uz/blog/yozuv-0'), $whole);
        $this->assertSame($whole, $this->fromParts(4));
        $this->assertSame($whole, $this->fromParts(3));
    }

    public function test_index_links_to_parts(): void
    {
        $this->posts(1);
        $rows = array_map(fn (int $n) => ['title' => "Page {$n}", 'slug' => "page-{$n}", 'status' => 'published', 'created_at' => now(), 'updated_at' => now()], range(1, Sitemap::PART + 1));
        array_map(fn (array $chunk) => DB::table('pages')->insert($chunk), array_chunk($rows, 200));

        $index = $this->get('/sitemap.xml')->assertOk()->assertSee('<sitemapindex', false)->getContent();
        preg_match_all('~<loc>(.+?)</loc>~', $index, $links);
        $this->assertSame(['1', 'pages.ru.0', 'pages.ru.1', 'posts.ru.0'], array_map(fn (string $url) => substr($url, strpos($url, '=') + 1), $links[1]));

        $found = 0;

        foreach ($links[1] as $url) {
            $found += substr_count($this->get(html_entity_decode($url))->assertOk()->assertSee('<urlset', false)->getContent(), '<loc>');
        }

        // Главная, список блога, запись и все страницы.
        $this->assertSame(Sitemap::PART + 1 + 3, $found);
    }

    public function test_unknown_part_is_not_found(): void
    {
        $this->posts(1);

        foreach (['posts.ru.7', 'posts.uz.0', 'nothing.ru.0', '99', '0', '../x', 'posts'] as $part) {
            $this->get('/sitemap.xml?part='.urlencode($part))->assertNotFound();
        }

        $this->get('/sitemap.xml?part[]=x')->assertOk();
    }

    public function test_filter_of_a_module_works_on_a_site_of_any_size(): void
    {
        $this->posts(5);
        app(Hooks::class)->addFilter('sitemap.urls', fn (array $urls) => [
            ...array_filter($urls, fn (array $url) => $url['loc'] !== url('/blog/post-2')),
            ['loc' => url('/shop')],
        ]);

        $whole = array_column(app(Sitemap::class)->all(), 'loc');
        sort($whole);
        $this->assertContains(url('/shop'), $whole);
        $this->assertNotContains(url('/blog/post-2'), $whole);
        $this->assertSame($whole, $this->fromParts(2));
    }

    public function test_hidden_records_are_not_listed(): void
    {
        Post::query()->create(['title' => 'Draft', 'slug' => 'draft', 'status' => 'draft']);
        Post::query()->create(['title' => 'Later', 'slug' => 'later', 'status' => 'published', 'published_at' => now()->addDay()]);
        ContentType::query()->create(app(TypeSchema::class)->check(['key' => 'flat', 'slug' => 'flats', 'title' => 'Flats', 'singular' => 'Flat', 'fields' => [['key' => 'price', 'type' => 'number', 'label' => 'Price']]]));
        Entry::query()->create(['type' => 'flat', 'title' => 'Hidden', 'slug' => 'hidden', 'status' => 'draft']);
        Entry::query()->create(['type' => 'flat', 'title' => 'Shown', 'slug' => 'shown', 'status' => 'published']);

        $this->get('/sitemap.xml')->assertSee('/flats/shown')->assertDontSee('/flats/hidden')->assertDontSee('/blog/draft')->assertDontSee('/blog/later');
    }

    public function test_language_cannot_take_the_address_of_a_page(): void
    {
        $locales = app(Locales::class);
        $page = Page::query()->create(['title' => 'Uz', 'slug' => 'uz', 'status' => 'draft']);
        $this->assertNull($locales->takenBy('uz'));

        $page->update(['status' => 'published']);
        $this->assertSame('/uz', $locales->takenBy('uz'));
        $this->assertNull($locales->takenBy('en'));

        app(Hooks::class)->addFilter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => url('/en/news')]]);
        $this->assertSame('/en/news', $locales->takenBy('en'));
    }
}
