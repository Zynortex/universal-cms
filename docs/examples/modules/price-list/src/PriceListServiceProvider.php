<?php

namespace Modules\PriceList;

use App\Cms\Api\ApiResource;
use App\Cms\Content\SearchQuery;
use App\Cms\Content\Shortcodes;
use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Builder;
use Modules\PriceList\Models\PriceItem;

/**
 * Migrations, templates, translations and routes are loaded by the CMS, and the section of the admin panel is found
 * in src/Filament/Resources. Here the module only joins the features of the site. The arguments of every hook are
 * described in docs/api-v1.md.
 */
class PriceListServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        // A filter gets a value and returns it. Always pass on what is already there: other modules use the same hook.
        $hooks->addFilter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => route('price-list.index')]]);

        // The prices of one service in the text of any page: [price repair].
        $hooks->addFilter('content.html', fn (string $html) => Shortcodes::replace(
            $html,
            'price',
            fn (string $code) => ($item = PriceItem::query()->visible()->firstWhere('code', $code))
                ? view('price-list::price', ['item' => $item])->render()
                : '',
        ));

        // Works when the Search module is enabled. Give only what a visitor may see.
        $hooks->addFilter('search.results', fn (array $results, SearchQuery $query) => [
            ...$results,
            ...$query->find(PriceItem::query()->visible()->orderBy('position'), ['title', 'note'])->map(fn (PriceItem $item) => [
                'title' => $item->title,
                'url' => route('price-list.index').'#'.$item->code,
                'text' => SearchQuery::plain($item->getRawOriginal('note')),
                'date' => null,
            ]),
        ]);

        // /api/v1/price-list and /api/v1/price-list/repair, when the owner has switched the API on.
        $hooks->addFilter('api.resources', fn (array $resources) => $resources + ['price-list' => new ApiResource(
            fn () => PriceItem::query()->visible()->orderBy('position')->orderBy('id'),
            fn (PriceItem $item, bool $full) => ['id' => $item->id, 'code' => $item->code, 'title' => $item->title, 'price' => (float) $item->price]
                + ($full ? ['note' => (string) $item->note] : []),
            fn (Builder $query, string $key) => $query->where('code', $key),
        )]);
    }
}
