<?php

namespace App\Cms;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Carbon;

/**
 * Язык сайта и админки. Список языков задаётся в config/cms.php ("locales"), выбор хранится
 * в настройке "locale". Пока её нет, действует APP_LOCALE из .env.
 */
class Locales
{
    public function __construct(
        protected Application $app,
        protected Settings $settings,
    ) {}

    /** @return array<string, string> код языка => название на этом языке */
    public function all(): array
    {
        return config('cms.locales');
    }

    public function has(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, $this->all());
    }

    public function current(): string
    {
        return $this->app->getLocale();
    }

    /** Включает язык из настроек сайта. */
    public function apply(): void
    {
        $locale = $this->settings->get('locale');

        $this->use(is_string($locale) && $this->has($locale) ? $locale : $this->current());
    }

    /** Включает указанный язык до конца запроса. */
    public function use(string $locale): void
    {
        $this->app->setLocale($locale);

        // В Carbon "uz" — кириллица, а интерфейс CMS на латинице. Месяцы внутри даты пишутся со строчной буквы.
        if ($locale === 'uz') {
            Carbon::setLocale('uz_Latn');
            Carbon::getTranslator()->setMessages('uz_Latn', ['months' => [
                'yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun',
                'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr',
            ]]);
        }
    }

    /**
     * Переводы текстов из module.json и theme.json: lang/{язык}.json рядом с манифестом, ключ — исходный текст.
     * Читаем файл сами, а не через переводчик Laravel: так видны и выключенные модули,
     * а испорченный файл перевода не ломает сайт.
     *
     * @return array<string, string>
     */
    public static function manifestTexts(string $path): array
    {
        $file = $path.'/lang/'.app()->getLocale().'.json';
        $texts = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($texts) ? array_filter($texts, is_string(...)) : [];
    }
}
