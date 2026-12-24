<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use App\Cms\Modules\ModulePacker;
use App\Cms\Themes\ThemeManager;
use App\Filament\Pages\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use ZipArchive;

/** Команды cms:make-module, cms:make-theme и cms:module pack. */
class MakeCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('framework/testing/sdk-'.uniqid());
        File::copyDirectory(base_path('modules/pages'), $this->path.'/modules/pages');
        File::copyDirectory(base_path('modules/blog'), $this->path.'/modules/blog');
        File::copyDirectory(base_path('themes/default'), $this->path.'/themes/default');

        config(['cms.modules_path' => $this->path.'/modules', 'cms.themes_path' => $this->path.'/themes', 'cms.modules_override' => null]);
        app()->forgetInstance(ModuleManager::class);
        app()->forgetInstance(ThemeManager::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    /** Заготовка сразу соответствует стилю кода, а её тесты проходят на чистой CMS. */
    public function test_generated_module_and_theme_pass_pint_and_their_own_tests(): void
    {
        $this->artisan('cms:make-module', ['name' => 'shop'])->assertSuccessful();
        $this->artisan('cms:make-module', ['name' => 'my-shop2', '--title' => "Sardor's \"Shop\" \\ <b>"])->assertSuccessful();
        $this->artisan('cms:make-theme', ['name' => 'clean'])->assertSuccessful();
        $this->artisan('cms:make-theme', ['name' => 'my-theme', '--title' => 'Моя «тема»'])->assertSuccessful();

        $folders = [$this->path.'/modules/shop', $this->path.'/modules/my-shop2', $this->path.'/themes/clean', $this->path.'/themes/my-theme'];

        $commands = ['pint' => [PHP_BINARY, 'vendor/bin/pint', '--test', ...$folders]];

        foreach ($folders as $folder) {
            $commands[$folder] = [PHP_BINARY, 'vendor/bin/phpunit', '--configuration', 'phpunit.xml', $folder.'/tests'];
        }

        // Отдельные процессы со своей базой: в этом тесте открыта транзакция.
        $results = Process::pool(function ($pool) use ($commands): void {
            foreach ($commands as $name => $command) {
                $pool->as($name)->path(base_path())->timeout(300)->env([
                    'CMS_MODULES_PATH' => $this->path.'/modules', 'CMS_THEMES_PATH' => $this->path.'/themes',
                    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
                ])->command($command);
            }
        })->start()->wait();

        foreach (array_keys($commands) as $name) {
            $this->assertSame(0, $results[$name]->exitCode(), $name."\n".$results[$name]->output().$results[$name]->errorOutput());
        }
    }

    public function test_module_is_enabled_in_the_admin_panel_and_installed_from_its_zip(): void
    {
        $this->artisan('cms:make-module', ['name' => 'my-shop', '--title' => 'Мой магазин'])->expectsOutputToContain('my-shop')->assertSuccessful();

        $this->actingAs($this->admin());
        Livewire::test(Modules::class)->assertSee('Мой магазин')->callTableAction('enable', 'my-shop')->assertNotified();
        $this->assertTrue(app(ModuleManager::class)->isEnabled('my-shop'));

        File::put($this->path.'/modules/my-shop/.env', 'SECRET=1');
        $zip = (new ModulePacker)->pack(app(ModuleManager::class)->get('my-shop'), $this->path.'/build');
        $this->assertSame($this->path.'/build/my-shop-1.0.0.zip', $zip);

        $archive = new ZipArchive;
        $archive->open($zip);
        $names = array_map($archive->getNameIndex(...), range(0, $archive->numFiles - 1));
        $archive->close();
        $this->assertContains('my-shop/module.json', $names);
        $this->assertContains('my-shop/src/MyShopServiceProvider.php', $names);
        $this->assertSame([], array_filter($names, fn (string $name) => str_contains($name, 'tests/') || str_contains($name, '.env') || str_contains($name, '\\')));

        // Другой сайт ставит этот архив.
        $other = new ModuleManager($this->app, app(Hooks::class), $this->path.'/other');
        $this->assertSame('Мой магазин', $other->installFromZip($zip)->title());
        $this->assertSame([], $other->compatibilityProblems($other->get('my-shop')));
    }

    public function test_pack_command_writes_the_archive(): void
    {
        $file = base_path('build/modules/pack-test-1.0.0.zip');
        $this->artisan('cms:make-module', ['name' => 'pack-test'])->assertSuccessful();

        try {
            $this->artisan('cms:module', ['action' => 'pack', 'name' => 'pack-test'])->expectsOutputToContain('pack-test-1.0.0.zip')->assertSuccessful();
            $this->assertFileExists($file);
        } finally {
            File::delete($file);
        }

        $this->artisan('cms:module', ['action' => 'pack', 'name' => 'missing'])->assertFailed();
    }

    #[TestWith(['Shop'])]
    #[TestWith(['my_shop'])]
    #[TestWith(['1shop'])]
    #[TestWith(['shop-'])]
    #[TestWith(['a--b'])]
    #[TestWith(['../shop'])]
    #[TestWith([''])]
    public function test_wrong_names_are_rejected(string $name): void
    {
        $before = File::directories($this->path.'/modules');

        $this->assertSame(1, Artisan::call('cms:make-module', ['name' => $name]));
        $this->assertSame(1, Artisan::call('cms:make-theme', ['name' => $name]));
        $this->assertSame($before, File::directories($this->path.'/modules'));
    }

    /** Страница модуля не должна закрыть собой раздел сайта, админку или язык. */
    #[TestWith(['admin'])]
    #[TestWith(['api'])]
    #[TestWith(['uz'])]
    #[TestWith(['blog'])]
    #[TestWith(['uploads'])]
    public function test_address_in_use_is_rejected(string $name): void
    {
        $this->artisan('cms:make-module', ['name' => $name])->assertFailed();
    }

    public function test_existing_folder_is_not_overwritten(): void
    {
        $this->artisan('cms:make-module', ['name' => 'shop'])->assertSuccessful();
        File::put($this->path.'/modules/shop/module.json', '{"mine": true}');

        $this->artisan('cms:make-module', ['name' => 'shop'])->assertFailed();
        $this->artisan('cms:make-theme', ['name' => 'default'])->assertFailed();
        $this->assertSame('{"mine": true}', File::get($this->path.'/modules/shop/module.json'));
    }
}
