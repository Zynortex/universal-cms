<?php

namespace Tests\Feature;

use App\Cms\Content\Rows;
use App\Filament\Pages\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Blog\Filament\Resources\Posts\Pages\ListPosts;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Post;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RowsTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content'];

    protected function setUp(): void
    {
        parent::setUp();
        $category = Category::query()->create(['name' => 'News', 'slug' => 'news']);

        foreach (range(1, 9) as $n) {
            Post::query()->create(['title' => "Post {$n}", 'slug' => "post-{$n}", 'body' => "<p>text {$n}</p>", 'category_id' => $n % 2 ? $category->id : null,
                'status' => $n === 5 ? 'draft' : 'published', 'published_at' => now()->subDays(intdiv($n, 3) + 1)]);
        }
    }

    /** @return array<string, array{callable(Builder<Post>): Builder<Post>}> */
    public static function queries(): array
    {
        return [
            'order with equal dates' => [fn (Builder $query) => $query->published()->latest('published_at')->orderByDesc('id')],
            'limit and offset' => [fn (Builder $query) => $query->orderBy('title')->offset(2)->limit(4)],
            'relation' => [fn (Builder $query) => $query->published()->with('category')->whereHas('category')->orderBy('id')],
            'chosen columns' => [fn (Builder $query) => $query->select('id', 'title')->orderByDesc('id')],
            'nothing found' => [fn (Builder $query) => $query->where('title', 'nothing')],
            'join' => [fn (Builder $query) => $query->select('blog_posts.*', 'blog_categories.name as category_name')->join('blog_categories', 'blog_categories.id', '=', 'category_id')->orderBy('blog_posts.id')],
            'count of a relation' => [fn (Builder $query) => $query->withCount('category')->orderByDesc('category_count')->orderBy('id')],
            'groups' => [fn (Builder $query) => $query->select('status', DB::raw('count(*) as number'))->groupBy('status')->orderBy('status')],
        ];
    }

    #[DataProvider('queries')]
    public function test_result_is_the_same_as_of_the_query_itself(callable $change): void
    {
        $expected = $change(Post::query())->get()->toArray();

        $this->assertSame($expected, Rows::get($change(Post::query()))->toArray());
    }

    public function test_pages_of_a_list(): void
    {
        $query = fn () => Post::query()->published()->latest('published_at')->orderByDesc('id');

        foreach ([1, 2, 3, 4] as $page) {
            $expected = $query()->paginate(3, page: $page);
            $found = Rows::paginate($query(), 3, page: $page);
            $this->assertSame($expected->toArray(), $found->toArray());
        }

        $this->assertSame(8, Rows::count($query()));
    }

    public function test_texts_are_read_only_for_the_rows_of_the_page(): void
    {
        DB::enableQueryLog();
        Rows::paginate(Post::query()->latest('published_at'), 2);
        $whole = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql) => str_contains($sql, 'select *')));

        $this->assertCount(1, $whole);
        $this->assertMatchesRegularExpression('/ in \(\d+, \d+\)$/', $whole[0]);
    }

    public function test_translated_records_stay_translated(): void
    {
        $this->setting(['languages' => ['uz']]);
        Post::query()->firstWhere('slug', 'post-2')->translate('uz', ['title' => 'Yozuv', 'slug' => 'yozuv']);

        $this->get('/uz/blog')->assertOk()->assertSee('Yozuv')->assertDontSee('Post 3');
    }

    public function test_admin_list_shows_every_page_size(): void
    {
        $list = Livewire::actingAs($this->admin())->test(ListPosts::class)->assertCountTableRecords(9);

        $list->set('tableRecordsPerPage', 5)->sortTable('title')->assertCanSeeTableRecords(Post::query()->orderBy('title')->limit(5)->get(), inOrder: true);
        $list->searchTable('Post 7')->assertCountTableRecords(1);
    }

    public function test_home_page_is_found_by_its_title(): void
    {
        foreach (range(10, 70) as $n) {
            Page::query()->create(['title' => "Page {$n}", 'slug' => "page-{$n}", 'status' => 'published']);
        }

        $last = Page::query()->firstWhere('slug', 'page-70');
        $this->setting(['home_page_id' => $last->id]);

        Livewire::actingAs($this->admin())->test(SiteSettings::class)->assertOk()->assertSee('Page 70')
            ->set('data.site_name', 'Site')->call('save')->assertHasNoErrors();
        $this->assertEquals($last->id, cms_setting('home_page_id'));
    }
}
