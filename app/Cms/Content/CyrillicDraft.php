<?php

namespace App\Cms\Content;

use App\Cms\Locales;
use App\Cms\Settings;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Model;

/**
 * Черновик на узбекской кириллице из узбекского текста латиницей. Буквы меняет программа, а программа ошибается в словах,
 * поэтому результат всегда черновик: на сайт он попадает, только когда его прочитал и опубликовал человек.
 */
class CyrillicDraft
{
    public const LATIN = 'uz';

    public const CYRILLIC = 'uz-Cyrl';

    public function __construct(
        protected Locales $locales,
        protected Settings $settings,
        protected UzbekCyrillic $cyrillic,
    ) {}

    /** На сайте включены обе узбекские письменности, и кириллица не основная. */
    public function isAvailable(): bool
    {
        return isset($this->locales->translations()[self::CYRILLIC]) && $this->locales->isEnabled(self::LATIN);
    }

    /**
     * Поля формы перевода кириллицей или null: латиницы у записи нет.
     *
     * @param  Model&Translatable  $record
     * @return array<string, mixed>|null
     */
    public function values(Model $record): ?array
    {
        $isMain = $this->locales->default() === self::LATIN;
        $latin = $isMain ? null : $record->translation(self::LATIN);

        if (! $this->isAvailable() || (! $isMain && ! $latin)) {
            return null;
        }

        $values = $record->translationFormData($latin);

        if ($isMain) {
            $values = array_intersect_key($record->only(['slug', 'meta_title', 'meta_description']), array_flip($record->translatable())) + $values;
        }

        foreach ($values as $key => $value) {
            // Что не перевели на латиницу, осталось на основном языке: переписывать буквы русского или английского текста нельзя.
            $own = $isMain ? $value : $latin->data[$key] ?? null;

            if ($key === 'slug' || $own === null) {
                continue;
            }

            $values[$key] = is_array($value) && ! array_is_list($value)
                ? $this->cyrillic->convertAll(array_intersect_key($value, (array) $own)) + $value
                : $this->cyrillic->convertAll([$value])[0];
        }

        if (array_key_exists('slug', $values)) {
            $slug = $record->translation(self::CYRILLIC)->slug ?? (string) $values['slug'];
            $values['slug'] = $record->translatedSlugTaken(self::CYRILLIC, $slug) ? $slug.'-'.$record->getKey() : $slug;
        }

        return $values;
    }

    /**
     * Сохраняет черновик. Перевод, который уже видят посетители, остаётся на сайте: новый текст ложится рядом, в черновик к нему.
     *
     * @param  Model&Translatable  $record
     * @return bool false: латиницы нет или рядом с опубликованным переводом негде хранить черновик
     */
    public function make(Model $record): bool
    {
        $values = $this->values($record);
        $isPublished = (bool) $record->translation(self::CYRILLIC)?->isPublished();

        if ($values === null || ($isPublished && ! method_exists($record, 'saveDraft'))) {
            return false;
        }

        $isPublished ? $record->saveDraft($values, self::CYRILLIC) : $record->translate(self::CYRILLIC, $values, 'draft');

        return true;
    }

    /**
     * Текст остался таким, каким его сделала программа: человек его ещё не правил.
     *
     * @param  Model&Translatable  $record
     * @param  array<string, mixed>  $data
     */
    public function isUntouched(Model $record, array $data): bool
    {
        $values = $this->values($record);

        return $values !== null && $this->same($record->translationFormData(new Translation(['data' => $data])), $values);
    }

    protected function same(mixed $have, mixed $made): bool
    {
        if (is_array($made)) {
            return array_all($made, fn (mixed $value, int|string $key) => $key === 'slug' || $this->same($have[$key] ?? null, $value));
        }

        return trim((string) (is_scalar($have) ? $have : '')) === trim((string) $made);
    }

    /**
     * Настройки сайта и тексты темы кириллицей. Черновиков у настроек нет, поэтому здесь ничего не сохраняем.
     *
     * @param  array<int, string>  $keys
     * @return array<string, mixed> только заполненные на латинице
     */
    public function settings(array $keys): array
    {
        $values = $this->settings->all();
        $isMain = $this->locales->default() === self::LATIN;
        $latin = array_combine($keys, array_map(fn (string $key) => $values[$isMain ? $key : Settings::translatedKey($key, self::LATIN)] ?? null, $keys));

        return $this->isAvailable() ? $this->cyrillic->convertAll(array_filter($latin, filled(...))) : [];
    }
}
