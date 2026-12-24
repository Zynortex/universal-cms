<?php

namespace Modules\Content;

use App\Cms\Cache\PageCache;
use App\Cms\Content\SearchIndex;
use App\Cms\Content\SearchQuery;
use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use App\Cms\SitemapSource;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Http\Controllers\EntryController;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;

class ContentServiceProvider extends ModuleServiceProvider
{
    protected function registerModule(): void
    {
        $this->app->singleton(FieldTypes::class);
        $this->app->singleton(Types::class);
        $this->app->scoped(MediaPool::class);
        $this->app->instance('cms.entries', fn (string $type) => new EntryQuery(app(Types::class)->find($type)));

        // Здесь, а не в bootModule(): админка собирает свои разделы раньше, чем загружаются модули.
        $this->app->make(Hooks::class)->addFilter('admin.resources', fn (array $resources) => [
            ...$resources,
            ...array_map(fn (string $key) => EntryResource::make($key)->slug('entries/'.$key), array_keys(app(Types::class)->all())),
        ]);
    }

    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('api.resources', fn (array $resources) => $resources + EntryApi::resources());

        $hooks->addFilter('page_cache.until', fn (?CarbonInterface $until) => PageCache::earliest($until, Entry::query()->whereIn('type', array_keys(app(Types::class)->all()))->where('status', 'published')));

        // Ошибка в чужом файле или недоделанная миграция не должны останавливать сайт.
        rescue(fn () => $this->app->make(ModuleTypes::class)->sync());

        // Страницу типа закрыли раньше, чем все его записи обработаны.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->call(fn () => app(SchemaTask::class)->runPending())
            ->name('content:schema-tasks')
            ->everyMinute());

        // Раньше модуля "Страницы": его страница с таким же адресом не должна закрыть целый раздел.
        $hooks->addFilter('front.resolve', fn ($response, string $path) => $response ?? EntryController::resolve($path), 50);

        $hooks->addFilter('permissions', fn (array $permissions) => $permissions + array_column(array_map(
            fn (ContentType $type) => [$type->permission(), __('content::content.permission', ['title' => $type->title])],
            app(Types::class)->all(),
        ), 1, 0));

        $hooks->addFilter('home.blocks', fn (array $blocks) => [
            ...$blocks,
            ...array_values(array_map(fn (ContentType $type) => fn () => view(EntryController::template($type, 'home'), [
                'type' => $type,
                'entries' => cms_entries($type->key)->limit($type->home_count)->get(),
            ]), array_filter(app(Types::class)->all(), fn (ContentType $type) => $type->home_count > 0))),
        ]);

        $hooks->addFilter('sitemap.urls', fn (array $urls) => [
            ...$urls,
            ...array_values(array_map(fn (ContentType $type) => ['loc' => $type->url()], array_filter(app(Types::class)->all(), fn (ContentType $type) => $type->has_archive))),
        ]);

        $hooks->addFilter('sitemap.sources', fn (array $sources) => $sources + array_combine(
            array_map(fn (string $key) => 'entries-'.$key, $types = array_keys(app(Types::class)->all())),
            array_map(fn (string $key) => new SitemapSource(fn () => Entry::query()->ofType($key)->published(), ['type', 'slug']), $types),
        ));

        $this->app->make(SearchIndex::class)->add(Entry::class);
        $hooks->addFilter('search.results', fn (array $results, SearchQuery $query) => [
            ...$results,
            ...$query->find(Entry::query()->published()->whereIn('type', array_keys(app(Types::class)->all()))->latest('published_at'), (new Entry)->searchColumns())->map(fn (Entry $entry) => [
                'title' => $entry->title,
                'url' => $entry->url(),
                'text' => SearchQuery::plain($entry->search_text),
                'date' => null,
            ]),
        ]);
    }
}
