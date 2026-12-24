<?php

namespace App\Cms;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Создаёт заготовку модуля или темы из app/Console/stubs. В шаблонах [[ключ]] заменяется значением,
 * а __class__ в именах файлов — именем класса. Готовые папки не трогает.
 */
class Scaffold
{
    /** @return array<string, string> созданные файлы: путь внутри папки => полный путь */
    public function create(string $kind, string $directory, string $name, ?string $title = null): array
    {
        if (! preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/D', $name)) {
            throw new InvalidArgumentException(__('sdk.name', ['name' => $name]));
        }

        $target = $directory.'/'.$name;

        // На Windows и macOS папки Shop и shop это одно и то же.
        if (file_exists($target)) {
            throw new RuntimeException(__('sdk.exists', ['path' => $target]));
        }

        $title = trim((string) $title) ?: Str::ucfirst(str_replace('-', ' ', $name));
        $class = Str::studly($name);
        $values = [
            '[[name]]' => $name,
            '[[class]]' => $class,
            // Название пишет человек, поэтому каждому файлу нужна своя запись строки.
            '[[title_json]]' => json_encode($title, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            '[[title_php]]' => var_export($title, true),
        ];
        $created = [];

        try {
            foreach (File::allFiles(app_path('Console/stubs/'.$kind)) as $stub) {
                $file = str_replace(['\\', '__class__'], ['/', $class], Str::beforeLast($stub->getRelativePathname(), '.stub'));
                File::ensureDirectoryExists(dirname($target.'/'.$file));
                File::put($target.'/'.$file, strtr($stub->getContents(), $values));
                $created[$file] = $target.'/'.$file;
            }
        } catch (Throwable $e) {
            File::deleteDirectory($target);

            throw $e;
        }

        ksort($created);

        return $created;
    }
}
