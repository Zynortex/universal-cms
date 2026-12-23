<?php

namespace Modules\Content\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\Types;

class EntryController
{
    /** Отдаёт /адрес-типа и /адрес-типа/запись. Чужой адрес: null, на него ответят другие модули. */
    public static function resolve(string $path): ?Response
    {
        $parts = explode('/', $path);
        $type = count($parts) <= 2 ? app(Types::class)->bySlug($parts[0]) : null;

        if (! $type) {
            return null;
        }

        if (isset($parts[1])) {
            $entry = Entry::query()->ofType($type->key)->published()->where('slug', $parts[1])->first();

            return $entry ? self::page($type, 'show', ['entry' => $entry]) : null;
        }

        return $type->has_archive ? self::page($type, 'index', [
            'entries' => Entry::query()->ofType($type->key)->published()->latest('published_at')->latest('id')->paginate($type->per_page),
        ]) : null;
    }

    /** Шаблон темы для этого типа, затем общий шаблон темы, затем запасной из модуля. */
    public static function template(ContentType $type, string $name): string
    {
        foreach (["theme::entries.{$type->key}.{$name}", "theme::entries.{$name}"] as $view) {
            if (View::exists($view)) {
                return $view;
            }
        }

        return "content::entries.{$name}";
    }

    protected static function page(ContentType $type, string $name, array $data): Response
    {
        return response()->view(self::template($type, $name), ['type' => $type] + $data);
    }
}
