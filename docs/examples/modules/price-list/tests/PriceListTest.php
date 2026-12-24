<?php

namespace Modules\PriceList\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Pages\Models\Page;
use Modules\PriceList\Filament\Resources\PriceItems\Pages\ManagePriceItems;
use Modules\PriceList\Models\PriceItem;
use Tests\TestCase;

/** Run: php artisan test modules/price-list/tests */
class PriceListTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'search', 'price-list'];

    protected function item(array $attributes = []): PriceItem
    {
        return PriceItem::query()->create($attributes + ['code' => 'repair', 'title' => 'Ремонт', 'price' => 150000, 'note' => '<p>За час<script>alert(1)</script></p>']);
    }

    public function test_page_shows_only_visible_prices(): void
    {
        $this->get('/price-list')->assertOk()->assertSee('Цен пока нет');

        $this->item();
        $this->item(['code' => 'secret', 'title' => 'Скрытая услуга', 'visible' => false]);

        $this->get('/price-list')->assertOk()->assertSee('Ремонт')->assertSee('150 000 сум')->assertSee('За час')
            ->assertDontSee('alert(1)')->assertDontSee('Скрытая услуга');
        $this->get('/sitemap.xml')->assertSee(url('/price-list'));
    }

    public function test_price_in_the_text_of_a_page(): void
    {
        $this->item(['price' => 99.5]);
        Page::query()->create(['title' => 'Услуги', 'slug' => 'services', 'status' => 'published', 'body' => '<p>[price repair]</p><p>[price missing]</p>']);

        $this->get('/services')->assertOk()->assertSee('99.50 сум')->assertDontSee('[price');
    }

    public function test_search_and_api(): void
    {
        $this->item();
        $this->item(['code' => 'secret', 'title' => 'Ремонт втайне', 'visible' => false]);

        $this->get('/search?q=ремонт')->assertOk()->assertSee('#repair', false)->assertDontSee('втайне');

        $this->setting(['api_enabled' => true]);
        $this->getJson('/api/v1/price-list')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.price', 150000);
        $this->getJson('/api/v1/price-list/repair')->assertOk()->assertJsonPath('data.note', '<p>За час</p>');
        $this->getJson('/api/v1/price-list/secret')->assertNotFound();
    }

    public function test_only_people_with_the_permission_manage_prices(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access']))->get('/admin/price-list')->assertForbidden();

        $this->actingAs($this->userWithPermissions(['admin.access', 'price-list.manage']))->get('/admin/price-list')->assertOk();
        Livewire::test(ManagePriceItems::class)
            ->callAction('create', ['title' => 'Замена экрана', 'code' => 'screen', 'price' => 300000, 'visible' => true])
            ->assertHasNoFormErrors();
        $this->assertSame('300000.00', PriceItem::query()->firstWhere('code', 'screen')->price);

        Livewire::test(ManagePriceItems::class)
            ->callAction('create', ['title' => 'Ещё раз', 'code' => 'screen', 'price' => 1])
            ->assertHasFormErrors(['code' => 'unique']);
    }
}
