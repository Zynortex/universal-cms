<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Снимок содержимого: прежняя версия или черновик. Создаёт и читает его трейт App\Cms\Content\HasRevisions.
 */
class Revision extends Model
{
    protected $table = 'content_revisions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'changed' => 'array', 'publish_at' => 'datetime', 'revisable_id' => 'integer', 'base_id' => 'integer'];
    }

    /** Сколько версий хранить у каждой записи на каждом языке. */
    public static function limit(): int
    {
        return min(500, max(1, (int) (cms_setting('revisions_limit') ?: 50)));
    }

    public function scopeVersions(Builder $query): void
    {
        $query->where('kind', 'version');
    }

    public function scopeDrafts(Builder $query): void
    {
        $query->where('kind', 'draft');
    }

    public function author(): string
    {
        return $this->user_name ?: __('revisions.system');
    }
}
