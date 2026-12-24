<?php

namespace Modules\PriceList\Models;

use App\Cms\Content\CleanHtml;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Saving a model clears the ready pages of the site by itself, there is nothing to do for the page cache.
 *
 * @property int $id
 * @property string $code
 * @property string $title
 * @property string $price
 * @property string|null $note
 * @property bool $visible
 * @property int $position
 */
class PriceItem extends Model
{
    protected $table = 'price_list_items';

    protected $fillable = ['code', 'title', 'price', 'note', 'visible', 'position'];

    protected $attributes = ['visible' => true, 'position' => 0];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'visible' => 'boolean',
            // HTML from the editor: scripts and other unsafe markup are removed on saving and on reading.
            'note' => CleanHtml::class,
        ];
    }

    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('visible', true);
    }
}
