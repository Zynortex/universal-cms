<?php

namespace Tests\Feature;

use App\Cms\Modules\ModuleManager;
use App\Cms\Themes\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\RunsOwnTests;
use Tests\TestCase;

/** Примеры из docs/examples: их читают и копируют, поэтому они должны работать на текущей версии CMS. */
class ExamplesTest extends TestCase
{
    use RefreshDatabase, RunsOwnTests;

    protected string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = storage_path('framework/testing/examples-'.uniqid());

        foreach (['modules', 'themes'] as $kind) {
            File::copyDirectory(base_path($kind), $this->path.'/'.$kind);
            File::copyDirectory(base_path('docs/examples/'.$kind), $this->path.'/'.$kind);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    public function test_examples_pass_pint_and_their_own_tests(): void
    {
        $this->assertOwnTestsPass($this->path, ['modules/price-list', 'themes/workshop']);
    }

    public function test_examples_fit_this_version_and_are_translated(): void
    {
        config(['cms.modules_path' => $this->path.'/modules', 'cms.themes_path' => $this->path.'/themes']);
        app()->forgetInstance(ModuleManager::class);
        app()->forgetInstance(ThemeManager::class);

        $module = app(ModuleManager::class)->get('price-list');
        $this->assertSame([], app(ModuleManager::class)->compatibilityProblems($module));
        $this->assertSame('Прайс-лист', $module->title());
        $this->assertSame('Мастерская', app(ThemeManager::class)->all()['workshop']['title']);

        foreach ([$this->path.'/modules/price-list/lang', $this->path.'/themes/workshop/lang'] as $dir) {
            foreach (File::files($dir.'/en') as $file) {
                foreach (['ru', 'uz'] as $locale) {
                    $this->assertSame(array_keys(Arr::dot(require $file->getPathname())), array_keys(Arr::dot(require "{$dir}/{$locale}/{$file->getFilename()}")));
                }
            }
        }

    }
}
