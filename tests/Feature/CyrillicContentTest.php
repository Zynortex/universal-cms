<?php

namespace Tests\Feature;

use App\Cms\Content\CyrillicDraft;
use App\Cms\Content\UzbekCyrillic;
use App\Filament\Pages\TranslateSettings;
use App\Filament\Resources\Menus\Pages\TranslateMenu;
use App\Models\Menu;
use App\Models\Translation;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Blog\Filament\Resources\Posts\Pages\ListPosts;
use Modules\Blog\Models\Post;
use Modules\Content\Filament\Resources\ContentTypes\Pages\TranslateContentType;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\TypeSchema;
use Modules\Pages\Filament\Resources\Pages\Pages\ListPages;
use Modules\Pages\Filament\Resources\Pages\Pages\TranslateSitePage;
use Modules\Pages\Models\Page;
use Tests\TestCase;

/** Черновики на узбекской кириллице из текстов латиницей. Сам по себе такой текст на сайт не попадает. */
class CyrillicContentTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting(['locale' => 'ru', 'languages' => ['uz', 'uz-Cyrl'], 'site_name' => 'Сайт']);
    }

    protected function page(array $attributes = []): Page
    {
        return Page::query()->create($attributes + ['title' => 'О нас', 'slug' => 'about', 'body' => '<p>Строим дома</p>', 'status' => 'published', 'meta_description' => 'Our company']);
    }

    protected function translatedPage(): Page
    {
        $page = $this->page();
        $page->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz-haqimizda', 'body' => '<p>Bog‘ ko‘chasi, <a href="/aloqa" title="Aloqa">bog‘lanish</a> [form contacts]</p>']);

        return $page->refresh();
    }

    public function test_button_makes_a_draft_that_visitors_do_not_see(): void
    {
        $page = $this->translatedPage();

        $this->actingAs($this->admin());
        Livewire::test(TranslateSitePage::class, ['record' => $page->id, 'locale' => 'uz-Cyrl'])
            ->assertActionVisible('fillFromLatin')
            ->callAction('fillFromLatin')
            ->assertRedirect();

        $draft = $page->refresh()->translation('uz-Cyrl');
        $this->assertSame(['draft', 'Биз ҳақимизда', 'biz-haqimizda'], [$draft->status, $draft->title, $draft->slug]);
        $this->assertSame('<p>Боғ кўчаси, <a href="/aloqa" title="Алоқа">боғланиш</a> [form contacts]</p>', $draft->data['body']);
        // Описания на латинице нет, а английское на основном языке кириллицей не переписываем.
        $this->assertArrayNotHasKey('meta_description', array_filter($draft->data));

        $this->get('/uz-Cyrl/biz-haqimizda')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/uz-Cyrl/biz-haqimizda');

        // Пока человек текст не правил, страница напоминает прочитать его.
        $form = Livewire::test(TranslateSitePage::class, ['record' => $page->id, 'locale' => 'uz-Cyrl'])->assertSee(__('languages.fill_check'));
        $form->set('data.title', 'Биз ҳақда')->set('data.status', 'published')->call('save')->assertHasNoErrors();
        Livewire::test(TranslateSitePage::class, ['record' => $page->id, 'locale' => 'uz-Cyrl'])->assertDontSee(__('languages.fill_check'));
        $this->get('/uz-Cyrl/biz-haqimizda')->assertOk()->assertSee('Биз ҳақда');
    }

    public function test_published_text_stays_while_the_new_one_is_a_draft(): void
    {
        $page = $this->translatedPage();
        $page->translate('uz-Cyrl', ['title' => 'Эски сарлавҳа', 'slug' => 'eski', 'body' => '<p>Эски</p>']);

        $this->assertTrue(app(CyrillicDraft::class)->make($page->refresh()));

        $this->get('/uz-Cyrl/eski')->assertOk()->assertSee('Эски сарлавҳа')->assertDontSee('кўчаси');
        // Адрес, который уже знают посетители, прежний.
        $this->assertSame(['Биз ҳақимизда', 'eski'], [$page->draft('uz-Cyrl')->data['title'], $page->draft('uz-Cyrl')->data['slug']]);

        $this->actingAs($this->admin())->get("/admin/pages/{$page->id}/translate/uz-Cyrl?draft=1")->assertOk()->assertSee(__('languages.fill_check'));
        $page->publishDraft($page->draft('uz-Cyrl'));
        $this->get('/uz-Cyrl/eski')->assertSee('Биз ҳақимизда');
    }

    public function test_there_is_no_button_without_a_latin_text(): void
    {
        $page = $this->page();
        $this->actingAs($this->admin());
        $open = fn (string $locale) => Livewire::test(TranslateSitePage::class, ['record' => $page->id, 'locale' => $locale]);

        $open('uz-Cyrl')->assertActionHidden('fillFromLatin');
        $page->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz-haqimizda']);
        $open('uz-Cyrl')->assertActionVisible('fillFromLatin');
        $open('uz')->assertActionHidden('fillFromLatin');

        // Латиницу на сайте выключили.
        $this->setting(['languages' => ['uz-Cyrl']]);
        $open('uz-Cyrl')->assertActionHidden('fillFromLatin');
        Livewire::test(ListPages::class)->assertActionHidden(TestAction::make('fillFromLatin')->table()->bulk());
    }

    public function test_main_language_can_be_the_source(): void
    {
        $this->setting(['locale' => 'uz', 'languages' => ['uz-Cyrl']]);
        $page = Page::query()->create(['title' => 'Biz haqimizda', 'slug' => 'biz-haqimizda', 'body' => '<p>Uylar quramiz</p>', 'status' => 'published', 'meta_title' => 'Uylar']);

        $this->assertTrue(app(CyrillicDraft::class)->make($page));
        $data = $page->refresh()->translation('uz-Cyrl')->data;
        $this->assertSame(['Биз ҳақимизда', 'biz-haqimizda', '<p>Уйлар қурамиз</p>', 'Уйлар'], [$data['title'], $data['slug'], $data['body'], $data['meta_title']]);
        $this->assertTrue(app(CyrillicDraft::class)->isUntouched($page, $data));
        $this->assertFalse(app(CyrillicDraft::class)->isUntouched($page, ['title' => 'Биз'] + $data));
    }

    public function test_selected_records_get_drafts(): void
    {
        $posts = array_map(fn (int $n) => Post::query()->create(['title' => "Запись {$n}", 'slug' => "post-{$n}", 'status' => 'published', 'published_at' => now()->subDay()]), range(1, 4));
        $posts[0]->translate('uz', ['title' => 'Yangi uy', 'slug' => 'yangi-uy']);
        $posts[1]->translate('uz', ['title' => 'Kvartira', 'slug' => 'kvartira']);
        $posts[1]->translate('uz-Cyrl', ['title' => 'Менинг матним', 'slug' => 'kvartira'], 'draft');
        $posts[2]->translate('uz', ['title' => 'Chet el', 'slug' => 'chet-el']);

        // Третью не отметили, у четвёртой латиницы нет, у второй кириллицу уже писал человек.
        $ids = [$posts[0]->id, $posts[1]->id, $posts[3]->id];
        Livewire::actingAs($this->admin())->test(ListPosts::class)
            ->selectTableRecords($ids)
            ->callAction(TestAction::make('fillFromLatin')->table()->bulk())
            ->assertNotified(__('languages.fill_made', ['count' => 1]));

        $titles = Translation::query()->where('locale', 'uz-Cyrl')->orderBy('id')->pluck('status', 'title')->all();
        $this->assertSame(['Менинг матним' => 'draft', 'Янги уй' => 'draft'], $titles);
        $this->get('/uz-Cyrl/blog')->assertDontSee('Янги уй');
    }

    public function test_entry_with_rows_and_its_type(): void
    {
        $type = ContentType::query()->create(app(TypeSchema::class)->check([
            'key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'fields' => [
                ['key' => 'city', 'type' => 'select', 'label' => 'Город', 'settings' => ['options' => [['value' => 'toshkent', 'label' => 'Ташкент']]]],
                ['key' => 'note', 'type' => 'text', 'label' => 'Примечание'],
                ['key' => 'code', 'type' => 'text', 'label' => 'Код'],
                ['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [
                    ['key' => 'name', 'type' => 'text', 'label' => 'Название'],
                    ['key' => 'area', 'type' => 'number', 'label' => 'Площадь'],
                ]]],
            ],
        ]));
        $entry = Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'data' => [
            'city' => 'toshkent', 'note' => 'Угловая', 'code' => 'Loft', 'rooms' => [['name' => 'Кухня', 'area' => 12], ['name' => 'Спальня', 'area' => 18]],
        ]])->refresh();
        $rows = array_column($entry->data['rooms'], '_id');
        $entry->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki-xonali', 'data' => [
            'note' => 'Burchakda', 'code' => 'Loft', 'rooms' => [['_id' => $rows[0], 'name' => 'Oshxona'], ['_id' => $rows[1], 'name' => 'Yotoqxona']],
        ]]);

        $this->assertTrue(app(CyrillicDraft::class)->make($entry->refresh()));
        $entry->refresh()->translation('uz-Cyrl')->update(['status' => 'published']);

        $this->get('/uz-Cyrl/flats/ikki-xonali')->assertOk()->assertSee('Икки хонали')->assertSee('Бурчакда')->assertSee('Ошхона')->assertSee('Ётоқхона')
            // Не переведённое на латиницу значение осталось как на основном языке.
            ->assertSee('Loft')->assertSee('Ташкент');

        $type->translate('uz', ['title' => 'Kvartiralar', 'singular' => 'Kvartira', 'texts' => ['note' => 'Izoh', 'city-option-toshkent' => 'Toshkent']]);
        Livewire::actingAs($this->admin())->test(TranslateContentType::class, ['record' => $type->id, 'locale' => 'uz-Cyrl'])->callAction('fillFromLatin');
        $made = $type->refresh()->translation('uz-Cyrl');
        $this->assertSame(['draft', 'Квартиралар', ['note' => 'Изоҳ', 'city-option-toshkent' => 'Тошкент']], [$made->status, $made->data['title'], $made->data['texts']]);
    }

    public function test_menu_keeps_addresses(): void
    {
        $menu = Menu::query()->create(['name' => 'Главное', 'location' => 'main', 'items' => [['label' => 'О нас', 'url' => '/about', 'new_tab' => false]]]);
        $menu->translate('uz', ['items' => [['label' => 'Xizmatlar', 'url' => 'https://example.com/xizmatlar', 'new_tab' => true, 'children' => [['label' => 'Ta’mirlash', 'url' => '#tamir', 'new_tab' => false]]]]]);

        Livewire::actingAs($this->admin())->test(TranslateMenu::class, ['record' => $menu->id, 'locale' => 'uz-Cyrl'])->callAction('fillFromLatin');
        $made = $menu->refresh()->translation('uz-Cyrl');

        $this->assertSame('draft', $made->status);
        $this->assertSame(['Хизматлар', 'https://example.com/xizmatlar', true], [$made->data['items'][0]['label'], $made->data['items'][0]['url'], $made->data['items'][0]['new_tab']]);
        $this->assertSame(['Таъмирлаш', '#tamir'], [$made->data['items'][0]['children'][0]['label'], $made->data['items'][0]['children'][0]['url']]);

        // У меню нет черновика рядом с опубликованным переводом, поэтому опубликованный кнопка не меняет.
        $made->update(['status' => 'published']);
        Livewire::test(TranslateMenu::class, ['record' => $menu->id, 'locale' => 'uz-Cyrl'])->assertActionHidden('fillFromLatin');
        $this->assertFalse(app(CyrillicDraft::class)->make($menu->refresh()));
    }

    public function test_settings_are_only_filled_in(): void
    {
        $this->useTheme('corporate', ['hero_title' => 'Дома', 'cta_url' => '/about']);
        $this->setting(['site_name@uz' => 'Qurilish', 'theme_corporate@uz' => ['hero_title' => 'Uylar']]);

        $form = Livewire::actingAs($this->admin())->test(TranslateSettings::class, ['locale' => 'uz-Cyrl'])
            ->callAction('fillFromLatin')
            ->assertSet('data.site_name', 'Қурилиш')
            ->assertSet('data.theme_corporate.hero_title', 'Уйлар');
        $this->get('/uz-Cyrl')->assertOk()->assertDontSee('Қурилиш');

        $form->call('save')->assertHasNoErrors();
        $this->get('/uz-Cyrl')->assertSee('Қурилиш')->assertSee('Уйлар');
    }

    public function test_addresses_and_row_numbers_are_not_texts(): void
    {
        $kept = ['_id' => 'abc123def456', 'url' => 'aloqa', 'button_link' => 'aloqa', 'image' => 'rasm', 'number' => 5, 'empty' => null];

        $this->assertSame(
            $kept + ['title' => 'Алоқа', 'rows' => [['_id' => 'qqqqwwww', 'text' => 'Боғ']]],
            app(UzbekCyrillic::class)->convertAll($kept + ['title' => 'Aloqa', 'rows' => [['_id' => 'qqqqwwww', 'text' => 'Bog‘']]]),
        );
    }
}
