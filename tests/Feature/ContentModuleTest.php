<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Modules\Content\Field;
use Modules\Content\Filament\Resources\ContentTypes\Pages\CreateContentType;
use Modules\Content\Filament\Resources\ContentTypes\Pages\EditContentType;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Filament\Resources\Entries\Pages\CreateEntry;
use Modules\Content\Filament\Resources\Entries\Pages\EditEntry;
use Modules\Content\Filament\Resources\Entries\Pages\ListEntries;
use Modules\Content\InvalidSchema;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\Types;
use Modules\Content\TypeSchema;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContentModuleTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'seo', 'search', 'content'];

    /** Тип, который прошёл ту же проверку, что в админке. */
    protected function type(array $fields = [], array $attributes = []): ContentType
    {
        return ContentType::query()->create(app(TypeSchema::class)->check($attributes + [
            'key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'fields' => $fields,
        ]))->refresh();
    }

    protected function entry(array $data = [], array $attributes = []): Entry
    {
        return Entry::query()->create($attributes + ['type' => 'flat', 'title' => 'Двушка у парка', 'slug' => 'dvushka', 'status' => 'published', 'data' => $data])->refresh();
    }

    /** Разделы админки собираются при запуске, а тип в тесте появился позже: подключаем его так же, как это делает Filament. */
    protected function openSections(string ...$keys): void
    {
        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);

        foreach ($keys as $key) {
            $panel->resources([$configuration = EntryResource::make($key)->slug('entries/'.$key)]);

            Route::name('filament.admin.')->prefix('admin')->middleware([...$panel->getMiddleware(), 'panel:admin'])->group(
                fn () => Route::middleware($panel->getAuthMiddleware())->group(
                    fn () => EntryResource::withConfiguration($key, fn () => EntryResource::registerRoutes($panel, configuration: $configuration)),
                ),
            );
        }

        Route::getRoutes()->refreshNameLookups();
        // Маршрут сайта ловит всё, поэтому он снова должен стать последним.
        $front = Route::getRoutes()->getByName('front');
        $routes = new RouteCollection;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route === $front ?: $routes->add($route);
        }

        $routes->add($front);
        Route::setRoutes($routes);
    }

    public const FIELDS = [
        ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'required' => true, 'settings' => ['unit' => 'сум']],
        ['key' => 'about', 'type' => 'html', 'label' => 'Описание'],
        ['key' => 'note', 'type' => 'textarea', 'label' => 'Заметка'],
        ['key' => 'ready', 'type' => 'date', 'label' => 'Сдача'],
        ['key' => 'balcony', 'type' => 'toggle', 'label' => 'Балкон'],
        ['key' => 'district', 'type' => 'select', 'label' => 'Район', 'settings' => ['options' => [['label' => 'Юнусабад', 'value' => 'yunusabad'], ['label' => 'Чиланзар', 'value' => 'chilanzar']]]],
        ['key' => 'street', 'type' => 'text', 'label' => 'Улица'],
    ];

    public function test_entry_opens_on_the_site_with_ready_values(): void
    {
        $this->type(self::FIELDS);
        $entry = $this->entry([
            'price' => '1250000', 'about' => '<p>Светлая <strong>кухня</strong></p>', 'note' => "Первая\nвторая", 'ready' => '2026-03-05',
            'balcony' => true, 'district' => 'yunusabad', 'street' => 'Амира Темура', 'extra' => 'лишнее',
        ]);

        $this->assertSame(1250000, $entry->field('price'));
        $this->assertSame('Юнусабад', $entry->field('district'));
        $this->assertSame('2026-03-05', $entry->field('ready')->toDateString());
        $this->assertTrue($entry->field('balcony'));
        $this->assertArrayNotHasKey('extra', $entry->data);
        $this->assertNull($entry->field('extra'));

        $this->get('/flats/dvushka')->assertOk()
            ->assertSee('<h1>Двушка у парка</h1>', false)
            ->assertSee("1\u{A0}250\u{A0}000\u{A0}сум")
            ->assertSee('<strong>кухня</strong>', false)
            ->assertSee("Первая<br />\nвторая", false)
            ->assertSee('5 марта 2026')
            ->assertSee('Юнусабад')
            ->assertSee('<link rel="canonical" href="'.url('flats/dvushka').'">', false);

        $this->get('/flats')->assertOk()->assertSee('<h1>Квартиры</h1>', false)->assertSee('/flats/dvushka');
    }

    public function test_only_published_entries_are_visible(): void
    {
        $this->type();
        $this->entry(attributes: ['title' => 'Черновик', 'slug' => 'draft', 'status' => 'draft']);
        $this->entry(attributes: ['title' => 'Будущая', 'slug' => 'future', 'published_at' => now()->addDay()]);
        $this->entry(attributes: ['title' => 'Готовая', 'slug' => 'ready']);

        $this->get('/flats')->assertOk()->assertSee('Готовая')->assertDontSee('Черновик')->assertDontSee('Будущая');
        $this->get('/flats/draft')->assertNotFound();
        $this->get('/flats/future')->assertNotFound();
        $this->get('/flats/ready/more')->assertNotFound();

        $this->travel(2)->days();
        $this->get('/flats/future')->assertOk();
    }

    public function test_type_without_archive_shows_only_entries(): void
    {
        $this->type(attributes: ['has_archive' => false]);
        $this->entry();

        $this->get('/flats')->assertNotFound();
        $this->get('/flats/dvushka')->assertOk()->assertDontSee('← Квартиры');
    }

    public function test_fallback_template_escapes_everything_except_cleaned_html(): void
    {
        $attack = '<img src=x onerror=alert(1)><script>alert(1)</script>';
        $this->type([
            ['key' => 'text', 'type' => 'text', 'label' => 'Подпись '.$attack],
            ['key' => 'area', 'type' => 'textarea', 'label' => 'Т'],
            ['key' => 'num', 'type' => 'number', 'label' => 'Ч', 'settings' => ['unit' => '<b>шт</b>']],
            ['key' => 'pick', 'type' => 'select', 'label' => 'С', 'settings' => ['options' => [['value' => 'a', 'label' => $attack]]]],
            ['key' => 'html', 'type' => 'html', 'label' => 'H'],
        ], ['title' => 'Тип '.$attack]);
        $entry = $this->entry(['text' => $attack, 'area' => $attack, 'num' => 5, 'pick' => 'a', 'html' => '<p>Можно</p>'.$attack], ['title' => 'Запись '.$attack]);

        // И данные, которые попали в базу в обход админки.
        DB::table('content_entries')->where('id', $entry->id)->update(['data' => json_encode(['text' => $attack, 'area' => $attack, 'num' => 5, 'pick' => 'a', 'html' => '<p>Можно</p>'.$attack])]);

        foreach (['/flats/dvushka', '/flats'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert', $html, $url);
            $this->assertStringNotContainsString('<b>шт', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/<img[^>]*onerror/', $html, $url);
        }

        $this->get('/flats/dvushka')->assertSee('<p>Можно</p>', false);
    }

    public function test_theme_templates_come_before_the_fallback(): void
    {
        $this->type();
        $this->entry();
        $folder = sys_get_temp_dir().'/cms-views-'.uniqid();
        mkdir($folder.'/entries/flat', 0777, true);
        app('view')->prependNamespace('theme', $folder);

        file_put_contents($folder.'/entries/show.blade.php', 'Общий: {{ $entry->title }}');
        $this->get('/flats/dvushka')->assertOk()->assertSeeText('Общий: Двушка у парка');

        app('view')->flushFinderCache();
        file_put_contents($folder.'/entries/flat/show.blade.php', 'Свой: {{ $entry->title }} {{ $type->title }}');
        $this->get('/flats/dvushka')->assertOk()->assertSeeText('Свой: Двушка у парка Квартиры');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function wrongSchemas(): array
    {
        $field = ['key' => 'a', 'type' => 'text', 'label' => 'A'];

        return [
            'имя класса вместо вида' => [['fields' => [['type' => 'App\\Models\\User'] + $field]], 'неизвестный вид поля'],
            'класс настоящего вида' => [['fields' => [['type' => 'Modules\\Content\\Fields\\TextField'] + $field]], 'неизвестный вид поля'],
            'лишний ключ типа' => [['class' => 'App\\Models\\User', 'fields' => []], 'неизвестные настройки'],
            'лишний ключ поля' => [['fields' => [['component' => 'x'] + $field]], 'неизвестные настройки'],
            'лишняя настройка' => [['fields' => [['settings' => ['callback' => 'system']] + $field]], 'неизвестные настройки'],
            'лишнее в варианте' => [['fields' => [['type' => 'select', 'settings' => ['options' => [['label' => 'A', 'call' => 'x']]]] + $field]], 'Поле «A»'],
            'поле не массив' => [['fields' => ['text']], 'Тип контента: '],
            'поля не список' => [['fields' => ['a' => $field]], 'Тип контента: '],
            'два одинаковых ключа' => [['fields' => [$field, $field]], 'одинаковый ключ'],
            'плохой ключ' => [['fields' => [['key' => '../x'] + $field]], 'Поле «A»'],
            'плохой ключ типа' => [['key' => 'a.b', 'fields' => []], 'Тип контента: '],
            'значок не из списка' => [['icon' => 'x" onload="', 'fields' => []], 'Тип контента: '],
            'слишком много полей' => [['fields' => array_map(fn (int $n) => ['key' => 'f'.$n] + $field, range(1, 101))], 'Тип контента: '],
            'слишком много вариантов' => [['fields' => [['type' => 'select', 'settings' => ['options' => array_map(fn (int $n) => ['label' => (string) $n], range(1, 201))]] + $field]], 'Поле «A»: '],
        ];
    }

    #[DataProvider('wrongSchemas')]
    public function test_wrong_schema_is_rejected(array $change, string $message): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessage($message);

        app(TypeSchema::class)->check($change + ['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира']);
    }

    public function test_keys_are_made_from_labels(): void
    {
        $fields = app(TypeSchema::class)->fields([
            ['type' => 'text', 'label' => 'Площадь, м²'], ['type' => 'text', 'label' => 'Площадь м2'], ['type' => 'text', 'label' => '2 этаж'], ['type' => 'text', 'label' => '面積'],
        ]);

        $this->assertSame(['ploshhad_m2', 'ploshhad_m2_2', 'field_2_etaz', 'field'], array_map(fn ($key) => str_replace('ploshchad', 'ploshhad', $key), array_column($fields, 'key')));
    }

    public function test_removed_field_is_hidden_and_keeps_its_data(): void
    {
        $type = $this->type(self::FIELDS);
        $entry = $this->entry(['price' => 100, 'street' => 'Навои']);

        $type->update(['fields' => array_slice($type->fields, 0, 6)]);
        $this->assertTrue($type->refresh()->allFields()['street']->removed);
        $this->assertSame(2, $type->schema_version);

        $entry = Entry::query()->find($entry->id);
        $this->assertNull($entry->field('street'));
        $this->get('/flats/dvushka')->assertOk()->assertDontSee('Навои');

        // Сохранение записи не стирает данные скрытого поля.
        $entry->update(['data' => ['price' => 200]]);
        $this->assertEquals(['street' => 'Навои', 'price' => 200, 'balcony' => false], $entry->refresh()->data);

        $type->update(['fields' => array_map(fn (array $field) => ['removed' => false] + $field, $type->fields)]);
        $this->assertSame('Навои', Entry::query()->find($entry->id)->field('street'));
    }

    public function test_type_is_created_in_admin(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'content-types.manage']));

        $page = Livewire::test(CreateContentType::class)
            ->fillForm(['title' => 'Квартиры', 'singular' => 'Квартира'])
            ->assertFormSet(['slug' => 'kvartiry', 'key' => 'kvartiry'])
            ->fillForm(['key' => 'flat', 'slug' => 'flats', 'fields' => [
                ['label' => 'Цена', 'type' => 'number', 'required' => true, 'settings' => ['unit' => 'сум', 'decimals' => null, 'min' => 0, 'max' => null]],
                ['label' => 'Район', 'type' => 'select', 'settings' => ['options' => [['label' => 'Юнусабад', 'value' => null]]]],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $type = ContentType::query()->sole();
        $page->assertRedirect("/admin/content-types/{$type->id}/edit");
        $this->assertSame(['cena', 'raion'], array_keys($type->activeFields()));
        $this->assertEquals(['unit' => 'сум', 'min' => 0], $type->fields[0]['settings']);
        $this->assertSame([['label' => 'Юнусабад', 'value' => 'iunusabad']], array_map(fn ($o) => ['label' => $o['label'], 'value' => $o['value']], $type->fields[1]['settings']['options']));

        $this->get('/admin/content-types')->assertOk()->assertSee('Квартиры');
    }

    public function test_address_of_a_type_must_be_free(): void
    {
        $this->actingAs($this->admin());
        Page::query()->create(['title' => 'О нас', 'slug' => 'about', 'status' => 'published']);

        foreach (['about', 'blog', 'admin', 'search', 'uploads', 'ru', 'sitemap.xml', 'Bad Slug'] as $slug) {
            Livewire::test(CreateContentType::class)
                ->fillForm(['title' => 'X', 'singular' => 'X', 'key' => 'x', 'slug' => $slug])
                ->call('create')
                ->assertHasFormErrors(['slug']);
        }

        $this->assertSame(0, ContentType::query()->count());
    }

    public function test_settings_of_a_new_field_reach_the_browser_as_an_object(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateContentType::class)->callAction(TestAction::make('add')->schemaComponent('fields'));

        // null или [] в браузере не примет ключ: настройка видна в форме, но не сохраняется.
        $settings = array_values($page->get('data.fields'))[0]['settings'];
        $this->assertIsArray($settings);
        $this->assertNotEmpty(array_filter(array_keys($settings), is_string(...)));
    }

    public function test_type_is_edited_without_changing_saved_keys(): void
    {
        $this->actingAs($this->admin());
        $type = $this->type(self::FIELDS);
        $this->entry(['price' => 5]);

        $page = Livewire::test(EditContentType::class, ['record' => $type->id])->assertOk();
        $fields = array_values($page->get('data.fields'));
        $this->assertCount(7, $fields);
        $fields[0]['label'] = 'Стоимость';

        $page->fillForm(['key' => 'other', 'title' => 'Квартиры в городе', 'fields' => array_slice($fields, 0, 2)])->call('save')->assertHasNoFormErrors();

        $type->refresh();
        $this->assertSame('flat', $type->key);
        $this->assertSame('Стоимость', $type->allFields()['price']->label);
        $this->assertSame(['price', 'about'], array_keys($type->activeFields()));
        $this->assertCount(7, $type->allFields());

        // Тип с записями удалить нельзя.
        Livewire::test(EditContentType::class, ['record' => $type->id])->callAction('delete')->assertNotified('У этого типа есть записи: 1. Сначала удалите их.');
        $this->assertModelExists($type);
    }

    public function test_entries_have_their_own_section_and_permission(): void
    {
        $this->type(self::FIELDS);
        $this->type(attributes: ['key' => 'staff', 'slug' => 'team', 'title' => 'Сотрудники', 'singular' => 'Сотрудник']);
        $flat = $this->entry(['price' => 100]);
        $this->openSections('flat', 'staff');

        $this->actingAs($this->userWithPermissions(['admin.access', 'entries.flat.manage']));
        $this->get('/admin/entries/flat')->assertOk()->assertSee('Квартиры')->assertSee('Двушка у парка')->assertDontSee('Сотрудники');
        $this->get('/admin/entries/flat/create')->assertOk()->assertSee('Цена')->assertSee('сум');
        $this->get("/admin/entries/flat/{$flat->id}/edit")->assertOk();
        $this->get('/admin/entries/staff')->assertForbidden();
        $this->get('/admin/content-types')->assertForbidden();

        // Запись одного типа не открыть через раздел другого.
        $this->actingAs($this->userWithPermissions(['admin.access', 'entries.staff.manage']));
        $this->get('/admin/entries/staff')->assertOk()->assertDontSee('Двушка у парка');
        $this->get("/admin/entries/staff/{$flat->id}/edit")->assertNotFound();
    }

    public function test_entry_is_filled_in_admin(): void
    {
        $this->type(self::FIELDS);
        $this->openSections('flat');
        $this->actingAs($user = $this->userWithPermissions(['admin.access', 'entries.flat.manage']));

        EntryResource::withConfiguration('flat', function () use ($user): void {
            Livewire::test(CreateEntry::class)
                ->fillForm(['title' => 'Новая', 'slug' => 'new', 'status' => 'published', 'data.about' => '<p>Текст</p>'])
                ->call('create')
                ->assertHasFormErrors(['data.price' => 'required']);

            Livewire::test(CreateEntry::class)
                ->fillForm(['title' => 'Новая', 'slug' => 'new', 'status' => 'published', 'data' => ['price' => 300, 'district' => 'chilanzar', 'balcony' => true, 'ready' => '2027-01-15']])
                ->call('create')
                ->assertHasNoFormErrors();

            $entry = Entry::query()->sole();
            $this->assertSame(['flat', $user->id], [$entry->type, $entry->user_id]);
            $this->assertEquals(['price' => 300, 'ready' => '2027-01-15', 'balcony' => true, 'district' => 'chilanzar'], $entry->data);

            Livewire::test(EditEntry::class, ['record' => $entry->id])
                ->assertFormSet(['data.price' => 300, 'data.district' => 'chilanzar'])
                ->fillForm(['data.price' => 400])
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertSame(400, $entry->refresh()->field('price'));
            Livewire::test(ListEntries::class)->assertCanSeeTableRecords([$entry]);
        });
    }

    public function test_field_of_a_disabled_module_does_not_break_the_site(): void
    {
        $this->type(self::FIELDS);
        $this->entry(['price' => 5, 'street' => 'Навои']);
        $fields = json_decode(DB::table('content_types')->value('fields'), true);
        $fields[6]['type'] = 'color';
        DB::table('content_types')->update(['fields' => json_encode($fields)]);
        app(Types::class)->flush();

        $this->get('/flats/dvushka')->assertOk()->assertDontSee('Навои');
        Entry::query()->sole()->update(['data' => ['price' => 6]]);
        $this->assertSame('Навои', Entry::query()->sole()->data['street']);
        $this->assertNull(Field::fromArray($fields[6])->kind());
    }

    public function test_events_are_fired_around_saving(): void
    {
        $this->type(self::FIELDS);
        $log = [];
        $hooks = app(Hooks::class);
        $hooks->on('entry.saving', function (Entry $entry) use (&$log): void {
            $log[] = 'saving';
            $entry->title = 'Из модуля';
        });
        $hooks->on('entry.saved', function (Entry $entry) use (&$log): void {
            $log[] = 'saved '.$entry->title.' '.DB::transactionLevel();
        });
        $hooks->on('entry.deleted', function () use (&$log): void {
            $log[] = 'deleted';
        });

        $level = DB::transactionLevel();
        $this->entry()->delete();
        $this->assertSame(['saving', 'saved Из модуля '.$level, 'deleted'], $log);
    }
}
