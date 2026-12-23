<?php

namespace Modules\Content;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Http\Controllers\EntryController;
use Modules\Content\Models\ContentType;

class ContentServiceProvider extends ModuleServiceProvider
{
    protected function registerModule(): void
    {
        $this->app->singleton(FieldTypes::class);
        $this->app->singleton(Types::class);
        $this->app->scoped(MediaPool::class);
        $this->app->instance('cms.entries', fn (string $type) => new EntryQuery(app(Types::class)->find($type)));

        // Здесь, а не в bootModule(): админка собирает свои разделы раньше, чем загружаются модули.
        $this->app->make(Hooks::class)->addFilter('admin.resources', fn (array $resources) => [
            ...$resources,
            ...array_map(fn (string $key) => EntryResource::make($key)->slug('entries/'.$key), array_keys(app(Types::class)->all())),
        ]);
    }

    public function bootModule(Hooks $hooks): void
    {
        // Ошибка в чужом файле или недоделанная миграция не должны останавливать сайт.
        rescue(fn () => $this->app->make(ModuleTypes::class)->sync());

        // Страницу типа закрыли раньше, чем все его записи обработаны.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->call(fn () => app(SchemaTask::class)->runPending())
            ->name('content:schema-tasks')
            ->everyMinute());

        // Раньше модуля "Страницы": его страница с таким же адресом не должна закрыть целый раздел.
        $hooks->addFilter('front.resolve', fn ($response, string $path) => $response ?? EntryController::resolve($path), 50);

        $hooks->addFilter('permissions', fn (array $permissions) => $permissions + array_column(array_map(
            fn (ContentType $type) => [$type->permission(), __('content::content.permission', ['title' => $type->title])],
            app(Types::class)->all(),
        ), 1, 0));
    }
}
