<?php

namespace Modules\Pages\Models;

use App\Cms\Content\CleanHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = ['title', 'slug', 'body', 'status', 'meta_title', 'meta_description'];

    /** @return array<string, string> статус => название */
    public static function statuses(): array
    {
        return [
            'draft' => __('pages::pages.statuses.draft'),
            'published' => __('pages::pages.statuses.published'),
        ];
    }

    protected function casts(): array
    {
        return ['body' => CleanHtml::class];
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function isHome(): bool
    {
        return (int) cms_setting('home_page_id') === $this->id;
    }

    public function url(): string
    {
        return $this->isHome() ? url('/') : url($this->slug);
    }
}
