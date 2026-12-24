<?php

namespace Tests\Feature;

use App\Cms\Content\UzbekCyrillic;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UzbekCyrillicTest extends TestCase
{
    /** @return array<string, array<int, array<string, string>>> */
    public static function words(): array
    {
        return [
            'o‘ и g‘ с любым апострофом' => [[
                'o‘zbek' => 'ўзбек', 'oʻzbek' => 'ўзбек', 'oʼzbek' => 'ўзбек', 'o’zbek' => 'ўзбек', "o'zbek" => 'ўзбек', 'o`zbek' => 'ўзбек', 'o´zbek' => 'ўзбек',
                'bog‘' => 'боғ', "tog'" => 'тоғ', 'g‘isht' => 'ғишт', 'to‘g‘ri' => 'тўғри', 'O‘ZBEKISTON' => 'ЎЗБЕКИСТОН', 'G‘ALABA' => 'ҒАЛАБА', 'G‘alaba' => 'Ғалаба', 'tog‘-tosh' => 'тоғ-тош', 'sog‘lom' => 'соғлом',
            ]],
            'tutuq belgisi' => [[
                'maʼlumot' => 'маълумот', 'ma’lumot' => 'маълумот', "ma'lumot" => 'маълумот', 'sanʼat' => 'санъат', 'eʼlon' => 'эълон', 'taʼlim' => 'таълим', 'aʼlo' => 'аъло', 'masʼul' => 'масъул', 'inʼom' => 'инъом',
                'Qurʼon' => 'Қуръон', 'sheʼr' => 'шеър', 'raʼno' => 'раъно', 'qatʼiy' => 'қатъий', 'meʼyor' => 'меъёр', 'MAʼLUMOT' => 'МАЪЛУМОТ', 'moʻjiza' => 'мўъжиза', 'moʻtabar' => 'мўътабар',
            ]],
            's и h рядом' => [[
                'Is’hoq' => 'Исҳоқ', "Is'hoq" => 'Исҳоқ', 'Isʼhoq' => 'Исҳоқ', 'IS’HOQ' => 'ИСҲОҚ', 'as’hob' => 'асҳоб', 'Ishoq' => 'Ишоқ', 'ishonch' => 'ишонч',
            ]],
            'ye, yo, yu, ya в начале слова' => [[
                'yer' => 'ер', 'yetti' => 'етти', 'Yevropa' => 'Европа', 'yozuv' => 'ёзув', 'Yoqish' => 'Ёқиш', 'yulduz' => 'юлдуз', 'yuklash' => 'юклаш', 'yangi' => 'янги', 'YANGI' => 'ЯНГИ', 'Yangi' => 'Янги', 'Ya' => 'Я',
                'yo‘q' => 'йўқ', 'yo‘l' => 'йўл', 'YO‘L' => 'ЙЎЛ', 'Yo‘nalish' => 'Йўналиш', 'yil' => 'йил', 'yigirma' => 'йигирма',
            ]],
            'ye, yo, yu, ya после гласной' => [[
                'sayohat' => 'саёҳат', 'daryo' => 'дарё', 'dunyo' => 'дунё', 'tayyor' => 'тайёр', 'muayyan' => 'муайян', 'qoya' => 'қоя', 'loyiha' => 'лойиҳа', 'bo‘yoq' => 'бўёқ', 'kuyov' => 'куёв', 'oyoq' => 'оёқ', 'gigiyena' => 'гигиена',
                'keyin' => 'кейин', 'qo‘yilgan' => 'қўйилган', 'foydalanuvchi' => 'фойдаланувчи', 'dunyoyo‘l' => 'дунёйўл', 'milliy' => 'миллий',
            ]],
            'ye, yo, yu, ya после согласной' => [['byudjet' => 'бюджет', 'aktyor' => 'актёр', 'premyera' => 'премьера', 'karyera' => 'карьера', 'obyekt' => 'объект', 'subyekt' => 'субъект']],
            'e и э' => [['eski' => 'эски', 'Ega' => 'Эга', 'besh' => 'беш', 'keng' => 'кенг', 'aeroport' => 'аэропорт', 'poeziya' => 'поэзия', 'maestro' => 'маэстро']],
            'sh, ch, ng' => [[
                'shahar' => 'шаҳар', 'SHAHAR' => 'ШАҲАР', 'Shahar' => 'Шаҳар', 'choy' => 'чой', 'CHOY' => 'ЧОЙ', 'pishloq' => 'пишлоқ', 'singil' => 'сингил', 'ming' => 'минг', 'tong' => 'тонг', 'yangilik' => 'янгилик', 'shchi' => 'шчи',
                'jang‘ovar' => 'жанғовар', 'ingichka' => 'ингичка',
            ]],
            'h, x, q, j' => [['huquq' => 'ҳуқуқ', 'xato' => 'хато', 'jadval' => 'жадвал', 'xohish' => 'хоҳиш']],
            'ц' => [[
                'litsenziya' => 'лицензия', 'konferensiya' => 'конференция', 'stansiya' => 'станция', 'funksiya' => 'функция', 'aksiya' => 'акция', 'opsiya' => 'опция', 'pensiya' => 'пенсия', 'versiya' => 'версия', 'sessiya' => 'сессия',
                'konsert' => 'концерт', 'sirk' => 'цирк', 'sirkda' => 'циркда', 'sirka' => 'сирка', 'protsessor' => 'процессор', 'ketsa' => 'кетса', 'aytsin' => 'айтсин', 'hurmatsiz' => 'ҳурматсиз', 'ketso‘' => 'кетсў',
            ]],
            'мягкий знак' => [[
                'parol' => 'пароль', 'parolni' => 'паролни', 'Parol' => 'Пароль', 'PAROL' => 'ПАРОЛЬ', 'modul' => 'модуль', 'modullar' => 'модуллар', 'fevral' => 'февраль', 'fevraldagi' => 'февралдаги', 'albomlar' => 'альбомлар', 'filtrlash' => 'фильтрлаш',
                'rol' => 'роль', 'rollar' => 'роллар', 'rolik' => 'ролик', 'kompyuter' => 'компьютер', 'rayon' => 'район', 'rangli' => 'рангли', 'panelida' => 'панелида',
            ]],
            'остаётся латиницей' => [[
                'SEO' => 'SEO', 'URL’lar' => 'URL’лар', 'SMTP’ni' => 'SMTP’ни', 'SEOni' => 'SEOни', 'Telegramda' => 'Telegramда', 'JavaScript' => 'JavaScript', 'Cloudflare’ning' => 'Cloudflare’нинг', 'WordPress' => 'WordPress', 'cookie' => 'cookie',
                'XIX asr' => 'XIX аср', 'II bob' => 'II боб', 'V chorak' => 'V чорак', 'V. Karimov' => 'В. Каримов', 'https://example.com/yangi?a=b' => 'https://example.com/yangi?a=b', 'pochta: info@sayt.uz' => 'почта: info@sayt.uz', 'robots.txt fayli' => 'robots.txt файли',
                '/about yoki /blog' => '/about ёки /blog', 'va/yoki' => 'ва/ёки', 'APP_KEY o‘zgargan' => 'APP_KEY ўзгарган', '[gallery works] albomi' => '[gallery works] альбоми', 'php8 kerak' => 'php8 керак', '.env faylida' => '.env файлида', '2026-yil 5-mart' => '2026-йил 5-март', 'public/robots.txt fayli' => 'public/robots.txt файли', '.xlsx yuklash' => '.xlsx юклаш',
                'emaili' => 'emailи', 'Emailga' => 'Emailга', 'idish' => 'идиш', 'Exif' => 'Exif',
            ]],
            'частые слова сайтов' => [['sotsial tarmoqlar' => 'социал тармоқлар', 'konsultatsiyalar' => 'консультациялар', 'Vakansiyalar' => 'Вакансиялар', 'avtomobilni' => 'автомобилни', 'mototsikl' => 'мотоцикл', 'spetsifikatsiya' => 'спецификация',
                'meditsina' => 'медицина', 'sudyasi' => 'судьяси', 'ketsin' => 'кетсин', 'aytsinlar' => 'айтсинлар', 'tsilindr' => 'цилиндр']],
            'предприниматель и валюта' => [['YaTT' => 'ЯТТ', 'YaTTga' => 'ЯТТга', 'MChJ' => 'МЧЖ', '500 USD' => '500 USD', '1 000 UZS' => '1 000 UZS']],
            'город с дефисом' => [['Nyu-York' => 'Нью-Йорк', 'Nyu-Yorkda' => 'Нью-Йоркда']],
            'сокращения' => [['SamDU' => 'СамДУ', 'ToshMI' => 'ТошМИ', 'BMT' => 'БМТ', 'AQSH' => 'АҚШ', 'AQSh' => 'АҚШ', 'AQShda' => 'АҚШда', 'Shahar' => 'Шаҳар', 'O‘zMU' => 'ЎзМУ', 'BMTga' => 'БМТга']],
            'кавычки, а не буквы' => [["'katalog'" => "'каталог'", '‘katalog’' => '‘каталог’', '«Bog‘»' => '«Боғ»', '‘bog‘’' => '‘боғ’', "'yangi katalog'" => "'янги каталог'", '"o‘g‘il"' => '"ўғил"']],
        ];
    }

    /** @param  array<string, string>  $words */
    #[DataProvider('words')]
    public function test_words(array $words): void
    {
        $this->assertSame($words, array_combine(array_keys($words), array_map((new UzbekCyrillic)->convert(...), array_keys($words))));
    }

    public function test_sentences_html_and_placeholders(): void
    {
        $cyrillic = new UzbekCyrillic;

        $this->assertSame(
            '<p class="yangi">Янги <strong>уй</strong> &amp; <a href="/uy/yangi" title="Боғ">боғ&nbsp;ҳовли</a></p><img src="/uploads/uy.jpg" alt="Катта уй"><pre><code>yangi = 1</code></pre>',
            $cyrillic->convert('<p class="yangi">Yangi <strong>uy</strong> &amp; <a href="/uy/yangi" title="Bog‘">bog‘&nbsp;hovli</a></p><img src="/uploads/uy.jpg" alt="Katta uy"><pre><code>yangi = 1</code></pre>'),
        );
        $this->assertSame('{1} 1 натижа |[2,*] :firstдан :lastгача жами :totalта', $cyrillic->convert('{1} 1 natija |[2,*] :firstdan :lastgacha jami :totalta', ['first', 'last', 'total']));
        $this->assertSame('Нархи: 5 < 6, янги', $cyrillic->convert('Narxi: 5 < 6, yangi'));
        $this->assertSame('', $cyrillic->convert(''));
        $this->assertSame('Русский текст, ўзбекча', $cyrillic->convert('Русский текст, ўзбекча'));
        $this->assertSame(['title' => 'Уй', 'price' => 5, 'rows' => [['name' => 'Ошхона', 'on' => true]]], $cyrillic->convertAll(['title' => 'Uy', 'price' => 5, 'rows' => [['name' => 'Oshxona', 'on' => true]]]));
        // Повторный запуск ничего не меняет.
        $this->assertSame($text = 'Ўзбекча маълумот, SEOни', $cyrillic->convert($text));
    }

    /** Команда добавляет недостающее и не трогает исправленное человеком. */
    public function test_command_keeps_corrected_texts(): void
    {
        $dir = storage_path('framework/testing/cyrillic-'.uniqid());
        File::ensureDirectoryExists($dir.'/lang/uz');
        File::put($dir.'/lang/uz/texts.php', "<?php return ['title' => 'Do‘kon', 'count' => ':counta mahsulot', 'rows' => ['Bir', 'Ikki'], 'formats' => ['date' => 'Y-\\\\y\\\\i\\\\l j-F'], 'direction' => 'ltr'];");
        File::ensureDirectoryExists($dir.'/lang/en');
        File::put($dir.'/lang/en/texts.php', "<?php return ['count' => ':count products'];");
        File::put($dir.'/lang/uz.json', '{"Shop": "Do‘kon"}');

        try {
            $this->artisan('cms:transliterate', ['folder' => $dir])->assertSuccessful();
            $texts = require $dir.'/lang/uz-Cyrl/texts.php';
            $this->assertSame(['title' => 'Дўкон', 'count' => ':countа маҳсулот', 'rows' => ['Бир', 'Икки'], 'formats' => ['date' => 'Y-йил j-F'], 'direction' => 'ltr'], $texts);
            $this->assertSame(['Shop' => 'Дўкон'], json_decode(File::get($dir.'/lang/uz-Cyrl.json'), true));

            File::put($dir.'/lang/uz-Cyrl/texts.php', "<?php return ['title' => 'Магазин'];");
            File::put($dir.'/lang/uz-Cyrl.json', '{"Shop": "Магазин"}');
            $this->artisan('cms:transliterate', ['folder' => $dir])->assertSuccessful();
            $this->assertSame(['title' => 'Магазин'] + $texts, require $dir.'/lang/uz-Cyrl/texts.php');
            $this->assertSame(['Shop' => 'Магазин'], json_decode(File::get($dir.'/lang/uz-Cyrl.json'), true));

            $this->artisan('cms:transliterate', ['folder' => $dir.'/missing'])->assertFailed();
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
