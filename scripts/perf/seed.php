<?php

/*
 * Fills an installed CMS with a big site for measurements: php scripts/perf/seed.php [entries] [posts] [pages]
 * By default 100 000 entries of three content types, 20 000 posts and 5 000 pages, a part of them translated.
 * Every run gives the same data. Never run it on a real site: it refuses if there is content already.
 */

use App\Cms\Content\SearchQuery;
use App\Cms\Modules\ModuleManager;
use App\Cms\Settings;
use App\Models\Media;
use App\Models\Menu;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Post;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\Types;
use Modules\Content\TypeSchema;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$entries, $posts, $pages] = [(int) ($argv[1] ?? 100000), (int) ($argv[2] ?? 20000), (int) ($argv[3] ?? 5000)];
$start = microtime(true);
$say = fn (string $text) => print sprintf("%6.1f s  %s\n", microtime(true) - $start, $text);

if (Post::query()->count() > 5 || DB::table('pages')->count() > 5) {
    exit("There is content on this site already.\n");
}

// The modules load their classes when the application starts, so a second start is needed after switching them on.
if (! app(ModuleManager::class)->isEnabled('content')) {
    foreach (['content', 'seo', 'search'] as $module) {
        app(ModuleManager::class)->enable($module);
    }

    passthru(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-d', 'memory_limit=1G', __FILE__, $entries, $posts, $pages])), $code);
    exit($code);
}

mt_srand(2026);
DB::connection()->disableQueryLog();
$sqlite = DB::connection()->getDriverName() === 'sqlite';

if ($sqlite) {
    DB::statement('PRAGMA synchronous = OFF');
}

$words = [
    'ru' => explode(' ', 'дом квартира ремонт улица город река парк школа сад окно дверь стена крыша этаж комната кухня балкон двор метро остановка рынок магазин больница университет театр музей площадь мост дорога лестница подъезд сосед хозяин строитель мастер инженер проект чертёж договор срок цена скидка ипотека банк кредит документ паспорт ключ замок свет вода газ тепло тихий светлый новый старый большой маленький удобный просторный быстрый надёжный тёплый зелёный белый кирпичный панельный рядом около вместе скоро сегодня завтра всегда часто можно нужно купить продать снять сдать построить показать приехать посмотреть выбрать оформить подписать получить открыть закрыть работать'),
    'uz' => explode(' ', 'uy xonadon ta’mir ko‘cha shahar daryo bog‘ maktab oyna eshik devor tom qavat xona oshxona balkon hovli metro bekat bozor do‘kon shifoxona universitet teatr muzey maydon ko‘prik yo‘l zinapoya qo‘shni egasi quruvchi usta muhandis loyiha shartnoma muddat narx chegirma ipoteka bank kredit hujjat kalit qulf yorug‘lik suv gaz issiq tinch yorug‘ yangi eski katta kichik qulay keng tez ishonchli yashil oq g‘ishtli yaqin birga tez bugun ertaga doim ko‘p mumkin kerak olish sotish ijara qurish ko‘rsatish kelish ko‘rish tanlash rasmiylashtirish imzolash ochish yopish ishlash'),
];
$text = function (int $length, string $language = 'ru') use ($words): string {
    $result = [];
    $size = 0;

    while ($size < $length) {
        $word = $words[$language][mt_rand(0, count($words[$language]) - 1)];
        $result[] = $word;
        $size += mb_strlen($word) + 1;
    }

    return mb_strtoupper(mb_substr($result[0], 0, 1)).mb_substr(implode(' ', $result), 1).'.';
};
$html = function (int $length, string $language = 'ru') use ($text): string {
    $parts = [];

    for ($left = $length; $left > 0; $left -= 500) {
        $parts[] = mt_rand(1, 6) === 1 ? '<h2>'.$text(30, $language).'</h2>' : '<p>'.$text(min(500, max(60, $left)), $language).' <strong>'.$text(20, $language).'</strong></p>';
    }

    return implode('', $parts);
};
$rows = [];
$flush = function (?string $only = null) use (&$rows): void {
    foreach ($only ? [$only] : array_keys($rows) as $table) {
        foreach (array_chunk($rows[$table] ?? [], 250) as $chunk) {
            DB::table($table)->insert($chunk);
        }

        $rows[$table] = [];
    }
};
$put = function (string $table, array $row) use (&$rows, $flush): void {
    $rows[$table][] = $row;

    if (count($rows[$table]) >= 1000) {
        // The index refers to the entries, so they go first.
        $table === 'content_entry_index' && $flush('content_entries');
        $flush($table);
    }
};
// From three years ago until yesterday, and one record in a hundred in the future.
$date = fn (): string => gmdate('Y-m-d H:i:s', mt_rand(1, 100) === 1 ? time() + mt_rand(86400, 5000000) : time() - mt_rand(86400, 94600000));
$user = DB::table('users')->min('id');

DB::beginTransaction();

for ($id = 1; $id <= 300; $id++) {
    $put('media', ['disk' => 'uploads', 'path' => "perf/{$id}.jpg", 'name' => "photo-{$id}.jpg", 'mime_type' => 'image/jpeg', 'size' => 200000, 'alt' => $text(20), 'created_at' => now(), 'updated_at' => now()]);
}

$flush();
$media = Media::query()->pluck('id')->all();

// ---- content types with every kind of field
$cities = array_map(fn (string $value, string $label) => compact('value', 'label'), ['tashkent', 'samarkand', 'bukhara', 'khiva', 'fergana', 'nukus', 'andijan', 'namangan', 'termez', 'jizzakh'], ['Ташкент', 'Самарканд', 'Бухара', 'Хива', 'Фергана', 'Нукус', 'Андижан', 'Наманган', 'Термез', 'Джизак']);
$define = fn (array $type) => ContentType::query()->create(app(TypeSchema::class)->check($type));
$define(['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'home_count' => 6, 'in_api' => true, 'fields' => [
    ['key' => 'photo', 'type' => 'image', 'label' => 'Фото', 'list' => true],
    ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'filter' => true, 'list' => true, 'settings' => ['unit' => 'сум']],
    ['key' => 'area', 'type' => 'number', 'label' => 'Площадь', 'filter' => true, 'list' => true],
    ['key' => 'city', 'type' => 'select', 'label' => 'Город', 'filter' => true, 'list' => true, 'settings' => ['options' => $cities]],
    ['key' => 'is_new', 'type' => 'toggle', 'label' => 'Новостройка', 'filter' => true],
    ['key' => 'about', 'type' => 'html', 'label' => 'Описание'],
    ['key' => 'gallery', 'type' => 'images', 'label' => 'Галерея'],
    ['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [
        ['key' => 'name', 'type' => 'text', 'label' => 'Название'], ['key' => 'size', 'type' => 'number', 'label' => 'Площадь'],
    ]]],
]]);
$define(['key' => 'event', 'slug' => 'events', 'title' => 'События', 'singular' => 'Событие', 'home_count' => 3, 'in_api' => true, 'fields' => [
    ['key' => 'starts_at', 'type' => 'date', 'label' => 'Начало', 'filter' => true, 'list' => true, 'settings' => ['time' => true]],
    ['key' => 'place', 'type' => 'text', 'label' => 'Место', 'filter' => true, 'list' => true],
    ['key' => 'program', 'type' => 'textarea', 'label' => 'Программа'],
    ['key' => 'flat', 'type' => 'relation', 'label' => 'Квартира', 'settings' => ['target' => 'entry:flat']],
]]);
$define(['key' => 'service', 'slug' => 'services', 'title' => 'Услуги', 'singular' => 'Услуга', 'in_api' => true, 'fields' => [
    ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'filter' => true, 'list' => true],
    ['key' => 'about', 'type' => 'textarea', 'label' => 'Описание', 'list' => true],
]]);
app()->forgetInstance(Types::class);

$sample = function (string $type) use ($text, $html, $media, $cities): array {
    $pick = fn (array $from) => $from[mt_rand(0, count($from) - 1)];

    return match ($type) {
        'flat' => ['photo' => $pick($media), 'price' => mt_rand(200, 9000) * 1000000, 'area' => mt_rand(25, 220), 'city' => $pick($cities)['value'], 'is_new' => mt_rand(0, 3) === 0, 'about' => $html(mt_rand(300, 2500)),
            'gallery' => [$pick($media), $pick($media), $pick($media)], 'rooms' => [['name' => 'Кухня', 'size' => mt_rand(6, 20)], ['name' => 'Спальня', 'size' => mt_rand(9, 30)]]],
        'event' => ['starts_at' => gmdate('Y-m-d H:i:s', time() + mt_rand(-60000000, 30000000)), 'place' => $text(25), 'program' => $text(mt_rand(200, 1500)), 'flat' => mt_rand(1, 500)],
        'service' => ['price' => mt_rand(10, 5000) * 1000, 'about' => $text(mt_rand(100, 800))],
    };
};

// The text of an entry is cleaned by the CMS itself, which is slow, so 400 ready entries of each type are repeated
// with other titles and other values of the filters.
$normalize = new ReflectionMethod(Entry::class, 'normalize');
$id = 0;

foreach (['flat' => 0.6, 'event' => 0.3, 'service' => 0.1] as $type => $share) {
    $pool = [];

    for ($n = 0; $n < 400; $n++) {
        $entry = new Entry(['type' => $type, 'title' => 'x', 'slug' => 'x', 'status' => 'published', 'data' => $sample($type)]);
        $normalize->invoke($entry);
        $pool[] = $entry;
    }

    $fields = app(Types::class)->find($type)->activeFields();

    for ($n = 1; $n <= (int) round($entries * $share); $n++) {
        $id++;
        $entry = $pool[mt_rand(0, 399)];
        $data = array_replace($entry->data, array_intersect_key($fresh = ['price' => mt_rand(200, 9000) * 1000, 'area' => mt_rand(25, 220), 'city' => $cities[mt_rand(0, 9)]['value'], 'starts_at' => gmdate('Y-m-d H:i:s', time() + mt_rand(-60000000, 30000000))], $entry->data));
        // Twenty entries of the site have the rare word that the search is measured with.
        $rare = $id % max(1, intdiv($entries, 20)) === 7 ? ' жемчужина' : '';
        $title = $text(mt_rand(15, 60)).$rare;
        $published = $date();
        $put('content_entries', [
            'id' => $id, 'type' => $type, 'title' => $title, 'slug' => "{$type}-{$n}", 'status' => mt_rand(1, 50) === 1 ? 'draft' : 'published', 'published_at' => $published,
            'data' => json_encode($data), 'search_text' => $entry->search_text, 'schema_version' => 1, 'user_id' => $user, 'created_at' => $published, 'updated_at' => $published,
        ]);

        foreach ($fields as $key => $field) {
            foreach ($field->isIndexed() ? $field->kind()->indexValues($data[$key] ?? null, $field) : [] as $value) {
                $put('content_entry_index', ['entry_id' => $id, 'type' => $type, 'field' => $key, 'v_string' => null, 'v_number' => null, 'v_date' => null, $field->kind()->indexColumn() => $value]);
            }
        }

        if ($n % 20 === 0) {
            $put('content_translations', ['translatable_type' => $entry::translationType(), 'translatable_id' => $id, 'locale' => 'uz', 'status' => 'published', 'title' => $uz = $text(30, 'uz'), 'slug' => "{$type}-uz-{$n}",
                'data' => json_encode(['title' => $uz, 'slug' => "{$type}-uz-{$n}", 'data' => [], 'version' => 1], JSON_UNESCAPED_UNICODE), 'search_text' => $text(600, 'uz'), 'created_at' => $published, 'updated_at' => $published]);
        }
    }

    $say("{$type}: ".(int) round($entries * $share));
}

$flush('content_entries');
$flush();

// ---- blog
$categories = [];

foreach (['Новости', 'Советы', 'Проекты', 'Обзоры', 'События'] as $n => $name) {
    $categories[] = Category::query()->create(['name' => $name, 'slug' => 'category-'.$n])->id;
}

$pool = array_map(fn () => (string) (new Post(['body' => $html(mt_rand(1500, 9000))]))->getAttributes()['body'], range(1, 400));
$first = (int) DB::table('blog_posts')->max('id');

for ($n = 1; $n <= $posts; $n++) {
    $published = $date();
    $rare = $n % max(1, intdiv($posts, 10)) === 7 ? ' жемчужина' : '';
    $put('blog_posts', ['id' => $first + $n, 'title' => $text(mt_rand(20, 70)).$rare, 'slug' => "post-{$n}", 'excerpt' => $text(150), 'body' => $pool[mt_rand(0, 399)], 'category_id' => $categories[mt_rand(0, 4)], 'user_id' => $user,
        'status' => mt_rand(1, 50) === 1 ? 'draft' : 'published', 'published_at' => $published, 'created_at' => $published, 'updated_at' => $published]);

    if ($n % 20 === 0) {
        $body = $html(2000, 'uz');
        $put('content_translations', ['translatable_type' => Post::translationType(), 'translatable_id' => $first + $n, 'locale' => 'uz', 'status' => 'published', 'title' => $uz = $text(40, 'uz'), 'slug' => "post-uz-{$n}",
            'data' => json_encode(['title' => $uz, 'slug' => "post-uz-{$n}", 'body' => $body], JSON_UNESCAPED_UNICODE), 'search_text' => SearchQuery::plain($body), 'created_at' => $published, 'updated_at' => $published]);
    }
}

$say("posts: {$posts}");

// ---- pages
$pool = array_map(fn () => $html(mt_rand(800, 6000)), range(1, 200));

for ($n = 1; $n <= $pages; $n++) {
    $created = gmdate('Y-m-d H:i:s', time() - mt_rand(0, 94600000));
    $put('pages', ['title' => $text(mt_rand(10, 50)), 'slug' => "page-{$n}", 'body' => $pool[mt_rand(0, 199)], 'status' => 'published', 'created_at' => $created, 'updated_at' => $created]);
}

$flush();
DB::commit();
$say("pages: {$pages}");

app(Settings::class)->set(['languages' => ['uz'], 'api_enabled' => true, 'api_rate_limit' => 10000, 'site_name' => 'Большой сайт', 'site_description' => 'Проверка скорости', 'page_cache' => false]);
Menu::query()->where('location', 'main')->update(['items' => json_encode([['label' => 'Блог', 'url' => '/blog', 'new_tab' => false, 'children' => []], ['label' => 'Квартиры', 'url' => '/flats', 'new_tab' => false, 'children' => []]])]);

// Both databases choose an index by statistics.
$sqlite ? DB::statement('ANALYZE') : DB::statement('ANALYZE TABLE content_entries, content_entry_index, content_translations, blog_posts, pages');
touch(storage_path('perf-ready'));
$say('ready');
