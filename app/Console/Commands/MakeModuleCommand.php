<?php

namespace App\Console\Commands;

use App\Cms\Locales;
use App\Cms\Modules\ModuleManager;
use App\Cms\Scaffold;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use RuntimeException;

class MakeModuleCommand extends Command
{
    public function __construct()
    {
        $this->signature = 'cms:make-module
            {name : '.__('sdk.arguments.module').'}
            {--title= : '.__('sdk.arguments.title').'}';
        $this->description = __('sdk.make_module');

        parent::__construct();
    }

    public function handle(Scaffold $scaffold, ModuleManager $modules, Locales $locales): int
    {
        $name = (string) $this->argument('name');

        try {
            // Страница модуля откроется по адресу /{имя}: он не должен быть занят сайтом.
            if ($locales->find($name) !== null || $locales->isUntranslated($name) || file_exists(public_path($name))
                || collect(Route::getRoutes()->getRoutes())->contains(fn ($route) => explode('/', $route->uri())[0] === $name)) {
                throw new InvalidArgumentException(__('sdk.address_taken', ['name' => $name]));
            }

            $files = $scaffold->create('module', config('cms.modules_path'), $name, $this->option('title'));
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $modules->flush();

        $this->info(__('sdk.module_created', ['name' => $name, 'path' => config('cms.modules_path').'/'.$name]));
        $this->components->bulletList(array_keys($files));
        $this->line(__('sdk.next'));
        $this->line("  php artisan cms:module enable {$name}    ".__('sdk.steps.enable', ['url' => url($name)]));
        $this->line("  php artisan test modules/{$name}/tests   ".__('sdk.steps.test'));
        $this->line("  php artisan cms:module pack {$name}      ".__('sdk.steps.pack'));

        return self::SUCCESS;
    }
}
