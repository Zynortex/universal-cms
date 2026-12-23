<?php

namespace Modules\Blog\Models;

use App\Cms\Content\CleanHtml;
use App\Cms\Content\Translatable;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Post extends Model
{
    use Translatable;

    protected $table = 'blog_posts';

    protected $fillable = [
        'title', 'slug', 'excerpt', 'body', 'cover', 'category_id', 'user_id',
        'status', 'published_at', 'meta_title', 'meta_description',
    ];

    /** @return array<string, string> статус => название */
    public static function statuses(): array
    {
        return [
            'draft' => __('blog::blog.statuses.draft'),
            'published' => __('blog::blog.statuses.published'),
        ];
    }

    public function translatable(): array
    {
        return ['title', 'slug', 'excerpt', 'body', 'meta_title', 'meta_description'];
    }

    protected function casts(): array
    {
        return [
            'body' => CleanHtml::class,
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            if ($post->status === 'published' && ! $post->published_at) {
                $post->published_at = now();
            }
        });
    }

    /** Опубликованные записи, дата публикации которых уже наступила. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now())->inLanguage();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->afterQuery(Category::localizeAll(...));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function url(): string
    {
        return route('blog.show', $this->slug);
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? Storage::disk('uploads')->url($this->cover) : null;
    }
}
