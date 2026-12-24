<?php

namespace App\Cms\Modules;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/** Собирает zip для «Система → Модули → Установить из zip». Тесты и служебные файлы в архив не входят. */
class ModulePacker
{
    protected const SKIP = ['tests', 'node_modules', 'vendor'];

    /** @return string путь к архиву */
    public function pack(Module $module, string $directory): string
    {
        File::ensureDirectoryExists($directory);
        $path = $directory.'/'.$module->name.'-'.$module->version().'.zip';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(__('sdk.pack_failed', ['path' => $path]));
        }

        // File::allFiles() сам пропускает файлы и папки с точкой в начале: .git, .idea, .DS_Store.
        foreach (File::allFiles($module->path()) as $file) {
            $name = str_replace('\\', '/', $file->getRelativePathname());

            if (! in_array(explode('/', $name)[0], self::SKIP, true)) {
                $zip->addFile($file->getPathname(), $module->name.'/'.$name);
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException(__('sdk.pack_failed', ['path' => $path]));
        }

        return $path;
    }
}
