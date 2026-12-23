<?php

namespace Modules\Gallery;

use App\Cms\Content\SearchQuery;
use App\Cms\Content\Shortcodes;
use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use App\Models\Media;
use Modules\Gallery\Models\Album;

class GalleryServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('content.html', fn (string $html) => Shortcodes::replace(
            $html,
            'gallery',
            fn (string $slug) => (string) Album::query()->published()->where('slug', $slug)->first()?->render(),
        ));

        $hooks->addFilter('sitemap.urls', function (array $urls): array {
            $albums = Album::query()->published()->get();

            return $albums->isEmpty() ? $urls : [
                ...$urls,
                ['loc' => route('gallery.index')],
                ...$albums->map(fn (Album $album) => ['loc' => $album->url(), 'lastmod' => $album->updated_at]),
            ];
        });

        $hooks->addFilter('search.results', fn (array $results, SearchQuery $query) => [
            ...$results,
            ...$query->find(Album::query()->published()->latest('id'), ['title', 'description'])->map(fn (Album $album) => [
                'title' => $album->title,
                'url' => $album->url(),
                'text' => SearchQuery::plain($album->description),
                'date' => null,
            ]),
        ]);

        Media::deleted(fn (Media $media) => Preview::forget($media->id));
    }
}
