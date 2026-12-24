<?php

namespace App\Console\Commands;

use App\Cms\Scaffold;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

class MakeThemeCommand extends Command
{
    public function __construct()
    {
        $this->signature = 'cms:make-theme
            {name : '.__('sdk.arguments.theme').'}
            {--title= : '.__('sdk.arguments.title').'}';
        $this->description = __('sdk.make_theme');

        parent::__construct();
    }

    public function handle(Scaffold $scaffold): int
    {
        $name = (string) $this->argument('name');

        try {
            $files = $scaffold->create('theme', config('cms.themes_path'), $name, $this->option('title'));
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(__('sdk.theme_created', ['name' => $name, 'path' => config('cms.themes_path').'/'.$name]));
        $this->components->bulletList(array_keys($files));
        $this->line(__('sdk.next'));
        $this->line('  '.__('sdk.steps.choose_theme'));
        $this->line("  php artisan test themes/{$name}/tests   ".__('sdk.steps.test'));

        return self::SUCCESS;
    }
}
