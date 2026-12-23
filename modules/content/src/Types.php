<?php

namespace Modules\Content;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Modules\Content\Models\ContentType;
use Throwable;

/**
 * Все типы контента сайта. Нужны на каждой странице и ещё до загрузки модулей, когда собирается меню админки,
 * поэтому хранятся в кэше и читаются мимо моделей.
 */
class Types
{
    protected const CACHE_KEY = 'cms.content.types';

    /** @var array<string, ContentType>|null */
    protected ?array $types = null;

    public function __construct(protected Application $app) {}

    /** @return array<string, ContentType> ключ => тип */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => $this->app->make('db')->table('content_types')->orderBy('title')->get()->map(fn ($row) => (array) $row)->all());
        } catch (Throwable) {
            // Таблицы ещё нет: модуль включают прямо сейчас.
            return [];
        }

        $this->types = [];

        foreach ($rows as $row) {
            $this->types[$row['key']] = (new ContentType)->newFromBuilder($row);
        }

        return $this->types;
    }

    public function find(string $key): ?ContentType
    {
        return $this->all()[$key] ?? null;
    }

    public function bySlug(string $slug): ?ContentType
    {
        return array_find($this->all(), fn (ContentType $type) => $type->slug === $slug);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->types = null;
    }
}
