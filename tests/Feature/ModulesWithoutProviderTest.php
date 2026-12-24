<?php

namespace Tests\Feature;

use App\Cms\Modules\ModuleManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Модулю из шаблонов, переводов и маршрутов свой провайдер не нужен. Таких модулей может быть несколько,
 * а среди них сломанные и те, от которых зависят модули со своим провайдером.
 */
class ModulesWithoutProviderTest extends TestCase
{
    use RefreshDatabase;

    protected string $path;

    protected Filesystem $files;

    public function createApplication(): Application
    {
        $this->files = new Filesystem;
        $root = dirname(__DIR__, 2);
        $this->path = sys_get_temp_dir().'/cms-no-provider-'.uniqid();

        // База у тестов общая, поэтому обычные модули тоже должны быть в списке.
        $this->files->copyDirectory($root.'/modules/pages', $this->path.'/pages');
        $this->files->copyDirectory($root.'/modules/blog', $this->path.'/blog');

        // Порядок загрузки: broken, first, second, third, with-provider, last, needs-broken.
        $this->makeModule('broken', route: "throw new RuntimeException('Маршруты сломаны');");
        $this->makeModule('first');
        $this->makeModule('second');
        $this->makeModule('third', ['requires' => ['modules' => ['second' => '^1.0']]]);
        $this->makeModule('with-provider', ['provider' => 'Modules\\WithProvider\\WithProviderServiceProvider', 'requires' => ['modules' => ['third' => '^1.0']]]);
        $this->makeModule('last', ['requires' => ['modules' => ['with-provider' => '^1.0']]]);
        $this->makeModule('needs-broken', ['provider' => 'Modules\\NeedsBroken\\NeedsBrokenServiceProvider', 'requires' => ['modules' => ['broken' => '^1.0']]]);

        foreach (['WithProvider' => 'with-provider', 'NeedsBroken' => 'needs-broken'] as $class => $name) {
            $this->files->ensureDirectoryExists($this->path."/{$name}/src");
            $this->files->put($this->path."/{$name}/src/{$class}ServiceProvider.php", <<<PHP
                <?php

                namespace Modules\\{$class};

                use App\Cms\Modules\ModuleServiceProvider;

                class {$class}ServiceProvider extends ModuleServiceProvider
                {
                    public function bootModule(): void
                    {
                        // Модули, от которых он зависит, к этому времени уже загружены.
                        config(['test.{$name}' => array_intersect(['second', 'third', 'last'], array_keys(app('translator')->getLoader()->namespaces()))]);
                    }
                }
                PHP);
        }

        $app = require $root.'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->afterBootstrapping(LoadConfiguration::class, fn () => config([
            'cms.modules_path' => $this->path,
            'cms.modules_override' => 'pages,blog,broken,first,second,third,with-provider,last,needs-broken',
            'logging.default' => 'null',
        ]));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory($this->path);

        parent::tearDown();
    }

    protected function makeModule(string $name, array $manifest = [], ?string $route = null): void
    {
        $dir = $this->path.'/'.$name;
        $table = str_replace('-', '_', $name).'_items';

        foreach (['routes', 'resources/views', 'lang/ru', 'database/migrations'] as $folder) {
            $this->files->ensureDirectoryExists($dir.'/'.$folder);
        }

        $this->files->put($dir.'/module.json', json_encode($manifest + ['name' => $name, 'title' => 'Модуль '.$name, 'version' => '1.0.0']));
        $this->files->put($dir.'/routes/web.php', "<?php\n\n".($route ?? "Illuminate\\Support\\Facades\\Route::view('{$name}-page', '{$name}::show')->name('{$name}.show');"));
        $this->files->put($dir.'/resources/views/show.blade.php', "{{ __('{$name}::texts.hello') }}");
        $this->files->put($dir.'/lang/ru/texts.php', "<?php\n\nreturn ['hello' => 'Страница модуля {$name}'];");
        $this->files->put($dir."/database/migrations/2026_01_01_000000_create_{$table}.php", <<<PHP
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    Schema::create('{$table}', fn (\$table) => \$table->id());
                }
            };
            PHP);
    }

    public function test_every_module_without_provider_is_loaded(): void
    {
        foreach (['first', 'second', 'third', 'last'] as $name) {
            $this->get("/{$name}-page")->assertOk()->assertSee("Страница модуля {$name}");
            $this->assertContains($this->path.'/'.$name.DIRECTORY_SEPARATOR.'database/migrations', app('migrator')->paths());
        }

        $this->get('/with-provider-page')->assertOk();
        $this->get('/')->assertOk();
    }

    public function test_modules_are_loaded_in_the_order_of_their_dependencies(): void
    {
        // Два первых модуля загружены раньше того, который от них зависит, а последний после него.
        $this->assertSame(['second', 'third'], config('test.with-provider'));
    }

    public function test_broken_module_does_not_stop_the_others(): void
    {
        $failures = app(ModuleManager::class)->failures();

        $this->assertSame(['broken', 'needs-broken'], array_keys($failures));
        $this->assertStringContainsString('Маршруты сломаны', $failures['broken']);
        $this->assertStringContainsString('broken', $failures['needs-broken']);
        $this->assertNull(config('test.needs-broken'), 'Без своей зависимости модуль не запускается');
        $this->get('/broken-page')->assertNotFound();
    }
}
