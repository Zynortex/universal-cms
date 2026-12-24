<?php

namespace App\Cms\Content;

/**
 * Узбекский текст латиницей => тот же текст кириллицей. Основа для перевода, которую проверяет человек:
 * мягкий знак, "ц" и некоторые заимствования в латинице не видны, поэтому частые слова взяты из словаря, а редкие могут быть с ошибкой.
 *
 * Не меняет теги и коды HTML, адреса, почту, имена файлов, шорткоды, подстановки, римские цифры, названия программ и слова с W или C без H.
 */
class UzbekCyrillic
{
    /** Все виды апострофа, которыми набирают o‘, g‘ и tutuq belgisi. */
    protected const APOSTROPHES = "'`´ʹʻʼʾʿ‘’‛′＇";

    protected const VOWELS = 'aeiouõ';

    /** Части текста, которые остаются как есть. */
    protected const UNTOUCHED = <<<'REGEX'
        <(code|pre|script|style)\b[^>]*>.*?</\g{-1}>
        |<!--.*?-->
        |&(?:[a-z][a-z0-9]*|\#\d+|\#x[0-9a-f]+);
        |\{\{?[^{}]*\}?\}
        |\[/?[a-z][a-z0-9_-]*(?:\s+[a-z0-9_=".,-]+)*\]
        |(?:https?|ftp)://[^\s<>"«»]+
        |(?:mailto|tel|https?):
        |[\w.+-]+@[\w-]+(?:\.[\w-]+)+
        |www\.[^\s<>"«»]+
        |(?<![\w/])\.?(?:[a-z0-9_-]+/)*[a-z0-9_-]+(?:\.[a-z0-9_-]+)*\.(?:com|org|net|uz|ru|io|dev|info|gov|edu|php|js|css|json|xml|txt|zip|rar|pdf|csv|xlsx?|docx?|jpe?g|png|gif|svg|webp|avif|html?|md|sql|sqlite|log|ini|env|sh|py|yml|ico|mp[34])\b
        |(?<![\w.])\.(?:env|htaccess|gitignore|zip|rar|csv|xlsx?|docx?|pdf|jpe?g|png|svg|php|json|sql)\b
        |\\[nrt]
        |(?<![\w<./])/[a-z][\w./*-]*
        |(?<![\w])[a-z]+(?:_[a-z0-9]+)+
        |(?<![\w])[a-z]+\d[\w]*
        REGEX;

    /** Слова, которые в кириллическом тексте пишут латиницей. Слова с W и с C без H остаются и без списка. */
    protected const FOREIGN = [
        'api', 'url', 'uri', 'seo', 'zip', 'html', 'xml', 'json', 'pdf', 'php', 'sql', 'mysql', 'mariadb', 'postgresql', 'sqlite', 'ssh', 'ftp', 'sftp', 'http', 'https', 'smtp', 'imap', 'tls', 'ssl', 'starttls', 'ssl/tls',
        'dns', 'ip', 'id', 'ui', 'ux', 'it', 'ai', 'gps', 'usb', 'sim', 'sms', 'pin', 'qr', 'rss', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'utf', 'utm', 'ok', 'kb', 'mb', 'gb', 'tb', 'px', 'pt', 'vip', 'led', 'lte', 'gsm', 'xl', 'xxl', 'xs',
        'email', 'exif', 'enter', 'ctrl', 'ltr', 'rtl', 'alt', 'slug', 'href', 'hreflang', 'nginx', 'apache', 'litespeed', 'redis', 'node', 'laravel', 'filament', 'livewire', 'git', 'github', 'gitlab', 'docker', 'linux', 'ubuntu', 'android', 'ios', 'iphone', 'ipad', 'robots', 'sitemap',
        'telegram', 'youtube', 'instagram', 'linkedin', 'tiktok', 'gmail', 'google', 'bing', 'yandex', 'yahoo', 'openai', 'adobe', 'photoshop', 'figma', 'samsung', 'apple', 'huawei', 'honor', 'amazon', 'netflix', 'spotify', 'paypal', 'visa', 'uzcard', 'humo', 'payme', 'uzum', 'olx', 'viber', 'usd', 'uzs', 'eur', 'chevrolet', 'hyundai', 'toyota', 'nissan', 'xiaomi', 'nokia', 'sony', 'bosch', 'lg',
    ];

    /** Слова, которые правила пишут неверно. Знак "=" в конце: дальше может стоять только окончание, иначе это другое слово. */
    protected const WORDS = [
        // мягкий знак
        'albom' => 'альбом', 'fotoalbom' => 'фотоальбом', 'export' => 'экспорт', 'film' => 'фильм', 'filtr' => 'фильтр', 'kompyuter' => 'компьютер', 'modul' => 'модуль', 'rol=' => 'роль', 'parol' => 'пароль', 'panel' => 'панель', 'piksel' => 'пиксель', 'model' => 'модель', 'detal' => 'деталь',
        'medal' => 'медаль', 'mebel' => 'мебель', 'kabel' => 'кабель', 'profil' => 'профиль', 'stil=' => 'стиль', 'rul=' => 'руль', 'nol=' => 'ноль', 'gel=' => 'гель', 'spektakl' => 'спектакль', 'ansambl' => 'ансамбль', 'dizel' => 'дизель',
        'akvarel' => 'акварель', 'gospital' => 'госпиталь', 'lager' => 'лагерь', 'sekretar' => 'секретарь', 'slesar' => 'слесарь', 'apelsin' => 'апельсин', 'balzam' => 'бальзам', 'palto' => 'пальто', 'pult' => 'пульт', 'kult=' => 'культ', 'kultura' => 'культура',
        'rezultat' => 'результат', 'fakultet' => 'факультет', 'konsultat' => 'консультат', 'konsultant' => 'консультант', 'multi' => 'мульти', 'multfilm' => 'мультфильм', 'ultra' => 'ультра', 'alternativ' => 'альтернатив', 'almanax' => 'альманах', 'alfa' => 'альфа',
        'kalkulyat' => 'калькулят', 'bilyard' => 'бильярд', 'vals=' => 'вальс', 'portfel' => 'портфель', 'polsha' => 'польша', 'interval' => 'интервал', 'intervyu' => 'интервью', 'karyer' => 'карьер', 'kuryer' => 'курьер', 'premyer' => 'премьер', 'interyer' => 'интерьер', 'subtitr' => 'субтитр',
        'batalyon' => 'батальон', 'pavilyon' => 'павильон', 'pochtalyon' => 'почтальон', 'bulyon' => 'бульон', 'nyu=' => 'нью', 'york=' => 'йорк', 'yanvar' => 'январь', 'fevral' => 'февраль', 'aprel' => 'апрель', 'iyun' => 'июнь', 'iyul' => 'июль', 'sentabr' => 'сентябрь', 'sentyabr' => 'сентябрь',
        'oktabr' => 'октябрь', 'oktyabr' => 'октябрь', 'noyabr' => 'ноябрь', 'dekabr' => 'декабрь', 'gotye=' => 'готье',
        'avtomobil' => 'автомобиль', 'dvigatel' => 'двигатель', 'asfalt' => 'асфальт', 'magistral' => 'магистраль', 'festival' => 'фестиваль', 'kalendar' => 'календарь', 'inventar' => 'инвентарь', 'otel' => 'отель', 'motel' => 'мотель', 'duel' => 'дуэль', 'karamel' => 'карамель', 'karusel' => 'карусель', 'vermishel' => 'вермишель', 'shnitsel' => 'шницель',
        'gantel' => 'гантель', 'tabel' => 'табель', 'tunnel' => 'туннель', 'tonnel' => 'тоннель', 'spiral' => 'спираль', 'nikel' => 'никель', 'shampun' => 'шампунь', 'rubl' => 'рубль', 'budilnik' => 'будильник', 'palma' => 'пальма', 'volt=' => 'вольт', 'golf=' => 'гольф', 'delfin' => 'дельфин', 'kalsiy' => 'кальций', 'emulsiya' => 'эмульсия', 'belgiya=' => 'бельгия', 'medalyon' => 'медальон', 'kanyon' => 'каньон', 'kompanyon' => 'компаньон', 'sudya' => 'судья', 'konsultatsiya' => 'консультация', 'kalkulyatsiya' => 'калькуляция',
        'alfavit' => 'алфавит',
        // твёрдый знак
        'obyekt' => 'объект', 'subyekt' => 'субъект', 'podyezd' => 'подъезд', 'syezd' => 'съезд', 'syomka' => 'съёмка',
        // "ц", которую в латинице пишут как s
        'konsert' => 'концерт', 'konsepsiya' => 'концепция', 'konsern' => 'концерн', 'sirk=' => 'цирк', 'sirkul' => 'циркул', 'sement' => 'цемент', 'sentner' => 'центнер', 'sentr' => 'центр', 'silindr' => 'цилиндр', 'sikl' => 'цикл', 'sitata' => 'цитата',
        'senzura' => 'цензура', 'sellofan' => 'целлофан', 'sivilizatsiya' => 'цивилизация', 'protsent' => 'процент', 'prosent' => 'процент', 'inersiya' => 'инерция', 'porsiya' => 'порция', 'proporsiya' => 'пропорция', 'kommersiya' => 'коммерция', 'shveytsariya' => 'швейцария', 'platskart' => 'плацкарт', 'abzats' => 'абзац', 'detsi' => 'деци', 'meditsin' => 'медицин', 'vaktsina' => 'вакцина', 'vaksina' => 'вакцина', 'sitrus' => 'цитрус', 'matritsa' => 'матрица',
        // "нсия", а не "нция"
        'pensiya' => 'пенсия', 'ekspansiya' => 'экспансия', 'refleksiya' => 'рефлексия', 'vakansiya' => 'вакансия', 'neksiya' => 'нексия', 'anneksiya' => 'аннексия',
        // "йо" и "е"
        'rayon' => 'район', 'mayor=' => 'майор', 'mayonez' => 'майонез', 'yogurt' => 'йогурт', 'yoga=' => 'йога', 'foye=' => 'фойе', 'loyer=' => 'лоер',
        // пропущенный tutuq belgisi
        'mõjiza' => 'мўъжиза', 'mõtabar' => 'мўътабар', 'mõtadil' => 'мўътадил',
    ];

    protected const LETTERS = [
        'a' => 'а', 'b' => 'б', 'd' => 'д', 'e' => 'е', 'f' => 'ф', 'g' => 'г', 'ğ' => 'ғ', 'h' => 'ҳ', 'i' => 'и', 'j' => 'ж', 'k' => 'к', 'l' => 'л', 'm' => 'м', 'n' => 'н', 'o' => 'о', 'õ' => 'ў',
        'p' => 'п', 'q' => 'қ', 'r' => 'р', 's' => 'с', 't' => 'т', 'u' => 'у', 'v' => 'в', 'x' => 'х', 'y' => 'й', 'z' => 'з', "'" => 'ъ', 'sh' => 'ш', 'ch' => 'ч', 'ya' => 'я', 'yo' => 'ё', 'yu' => 'ю',
    ];

    /** Окончания, которые приставляют к словам латиницей и к словам словаря со знаком "=". */
    protected const ENDINGS = '(?:lar|lik|li|siz|chi|day|dek|cha|imiz|ingiz|im|ing|i|si|ni|ning|ga|ka|qa|da|dagi|dan|gacha|niki|mi|dir|ham)';

    /** @param  array<int, string>  $placeholders  подстановки перевода без двоеточия: в ":pagechi" имя подстановки — page */
    public function convert(string $text, array $placeholders = []): string
    {
        if (! preg_match('/[a-z]/i', $text)) {
            return $text;
        }

        usort($placeholders, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $names = $placeholders === [] ? '' : ':(?:'.implode('|', array_map(fn (string $name) => preg_quote($name, '~'), $placeholders)).')|';
        preg_match_all('~'.$names.self::UNTOUCHED.'|</?[a-z][^<>]*>~isux', $text, $untouched, PREG_OFFSET_CAPTURE);
        $result = '';
        $position = 0;

        foreach ($untouched[0] as [$part, $offset]) {
            $result .= $this->words(substr($text, $position, $offset - $position)).$this->attributes($part);
            $position = $offset + strlen($part);
        }

        return $result.$this->words(substr($text, $position));
    }

    /**
     * Переводит строки внутри массива: тексты повторителей, меню и настроек. Адреса, картинки и номера строк (_id) не трогает.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public function convertAll(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = match (true) {
                is_string($key) && preg_match('/^_|(?:^|_)(?:url|link|icon|image)$/', $key) === 1 => $value,
                is_array($value) => $this->convertAll($value),
                is_string($value) => $this->convert($value),
                default => $value,
            };
        }

        return $values;
    }

    /** Подписи картинок и ссылок внутри тега читает человек. */
    protected function attributes(string $tag): string
    {
        return ! str_starts_with($tag, '<') || preg_match('~^<(code|pre|script|style|!)~i', $tag) ? $tag
            : (string) preg_replace_callback('~(\s(?:alt|title|aria-label|placeholder)=)(["\'])(.*?)\2~isu', fn (array $found) => $found[1].$found[2].$this->convert($found[3]).$found[2], $tag);
    }

    protected function words(string $text): string
    {
        $marks = self::APOSTROPHES;
        $result = '';
        $position = 0;
        preg_match_all('/[a-zğõ]+(?:['.$marks.']+[a-zğõ]+)*['.$marks.']?/iu', $text, $words, PREG_OFFSET_CAPTURE);

        foreach ($words[0] as [$word, $offset]) {
            $before = substr($text, 0, $offset);
            $result .= substr($text, $position, $offset - $position);
            $position = $offset + strlen($word);
            $end = '';

            // Последний апостроф: часть буквы (tog‘), tutuq belgisi (juz’) или закрывающая кавычка ('katalog').
            if (preg_match('/^(.+?)(['.$marks.'])$/u', $word, $found)) {
                $next = mb_substr(substr($text, $position), 0, 1);
                $isQuote = ! ($next !== '' && mb_strpos($marks, $next) !== false) && preg_match('/(?:^|[^\p{L}\p{N}'.$marks.'])['.$marks.'][^'.$marks.']*$/u', $before);

                if ($isQuote || (! preg_match('/[og]$/i', $found[1]) && ! in_array($found[2], ['ʼ', '’', "'"], true))) {
                    [$word, $end] = [$found[1], $found[2]];
                }
            }

            $result .= $this->word($word, substr($text, $position)).$end;
        }

        return $result.substr($text, $position);
    }

    protected function word(string $word, string $after): string
    {
        // Слово латиницей с окончанием через апостроф: SMTP’ni.
        if (preg_match('/^([a-z]+)(['.self::APOSTROPHES.'])([a-z]+)$/iu', $word, $found) && $this->isForeign($found[1]) && ! preg_match('/^[og]$/i', $found[1])) {
            return $found[1].$found[2].$this->native($found[3]);
        }

        if ($this->isForeign($word) || $this->isRoman($word, $after)) {
            return $word;
        }

        // Окончание без апострофа: SEOni, Telegramda. Короткое название узнаём по заглавным: idish это не ID.
        for ($length = strlen($word) - 1; $length > 1; $length--) {
            [$name, $ending] = [substr($word, 0, $length), substr($word, $length)];

            if (in_array(strtolower($name), self::FOREIGN, true) && preg_match('/^'.self::ENDINGS.'+$/', $ending) && ($length > 4 || $name === strtoupper($name))) {
                return $name.$this->native($ending);
            }
        }

        // Заглавные внутри слова: чужое название (JavaScript). Узбекские сокращения (SamDU, O‘zMU) пишем кириллицей.
        if (preg_match('/^[A-Z]?[a-z]+[A-Z]/', $word) && ! preg_match('/^[A-Z][a-z]+(?:D?[DMTP]U|D?[PTM]I)(?:'.self::ENDINGS.')*$/', $word)
            && ! preg_match('/^(?:Y[aoue]|[SC]h)[A-Z]+(?:'.self::ENDINGS.')*$/', $word)) {
            return $word;
        }

        return $this->native($word);
    }

    protected function isForeign(string $word): bool
    {
        return preg_match('/w|c(?!h)/i', $word) === 1 || in_array(strtolower($word), self::FOREIGN, true);
    }

    protected function isRoman(string $word, string $after): bool
    {
        return preg_match('/^X{0,3}(?:IX|IV|V?I{0,3})$/', $word) === 1 && (strlen($word) > 1 || preg_match('/^(?:\s+|-)[a-z]/', $after) === 1);
    }

    protected function native(string $word): string
    {
        // Сокращение, у которого из двух букв sh заглавная только первая: AQSh, AQShda.
        $word = (string) preg_replace('/^(\p{Lu}+[SC])h(?=$|\p{Ll})/u', '$1H', $word);

        // Сокращение с окончанием или с маленькими буквами внутри: каждую часть пишем в её регистре.
        if (preg_match('/^(.*\p{Ll})(\p{Lu}.*)$/u', $word, $found) || preg_match('/^(\p{Lu}{2,})(\p{Ll}.*)$/u', $word, $found) && ! preg_match('/^(?:SH|CH|YA|YO|YU|YE)\p{Ll}/u', $word)) {
            return $this->native($found[1]).$this->native($found[2]);
        }

        $marks = '['.self::APOSTROPHES.']';
        $lower = (string) preg_replace(['/o'.$marks.'/u', '/g'.$marks.'/u', '/'.$marks.'+/u'], ['õ', 'ğ', "'"], mb_strtolower($word));
        $result = $this->fromDictionary($lower) ?? $this->letters($lower);

        return match (true) {
            mb_strtoupper($word) === $word && preg_match_all('/\p{Lu}/u', (string) preg_replace('/^(?:SH|CH|YA|YO|YU|YE)$/', 'X', $word)) > 1 => mb_strtoupper($result),
            mb_strtoupper(mb_substr($word, 0, 1)) === mb_substr($word, 0, 1) => mb_strtoupper(mb_substr($result, 0, 1)).mb_substr($result, 1),
            default => $result,
        };
    }

    protected function fromDictionary(string $word): ?string
    {
        for ($length = strlen($word); $length > 2; $length--) {
            $stem = substr($word, 0, $length);
            $rest = substr($word, $length);
            $isWhole = $rest === '' || preg_match('/^'.self::ENDINGS.'+$/', $rest);
            $found = self::WORDS[$stem] ?? ($isWhole ? self::WORDS[$stem.'='] ?? null : null);

            if ($found !== null) {
                // Мягкий знак в конце слова перед окончанием не пишут: пароль, но паролни.
                return ($rest === '' ? $found : (string) preg_replace('/ь$/u', '', $found)).$this->letters($rest, mb_substr($stem, -1));
            }
        }

        return null;
    }

    /** @param  string  $previous  латинская буква перед этой частью слова */
    protected function letters(string $word, string $previous = ''): string
    {
        $result = '';

        while ($word !== '') {
            $afterVowel = $previous === '' || str_contains(self::VOWELS, $previous);
            [$from, $to] = match (true) {
                // Is'hoq: апостроф здесь только разделяет s и h.
                str_starts_with($word, "s'h") => ["s'h", 'сҳ'],
                str_starts_with($word, 'ye') => ['ye', $afterVowel || $previous === "'" ? 'е' : 'ье'],
                $word[0] === 'e' && $afterVowel => ['e', 'э'],
                // -siya после согласной: aksiya, stansiya, opsiya.
                preg_match('/^[knp]siya/', $word) === 1 => [$word[0].'siya', self::LETTERS[$word[0]].'ция'],
                preg_match('/^ts(?:iya|iye|ion|iy|ia|ifi|ikl|e|o(?!õ))/', $word) === 1 || ($previous === '' && str_starts_with($word, 'ts')) => ['ts', 'ц'],
                isset(self::LETTERS[substr($word, 0, 2)]) => [substr($word, 0, 2), self::LETTERS[substr($word, 0, 2)]],
                default => [$letter = mb_substr($word, 0, 1), self::LETTERS[$letter] ?? $letter],
            };
            $result .= $to;
            $previous = mb_substr($from, -1);
            $word = substr($word, strlen($from));
        }

        return $result;
    }
}
