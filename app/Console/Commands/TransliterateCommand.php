<?php

namespace App\Console\Commands;

use App\Cms\Content\UzbekCyrillic;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Делает из узбекских текстов латиницей (lang/uz) тексты кириллицей (lang/uz-Cyrl): основа, которую проверяет носитель языка.
 * Добавляет только недостающие строки, поэтому исправленное человеком не затирает.
 */
class TransliterateCommand extends Command
{
    protected const FROM = 'uz';

    protected const TO = 'uz-Cyrl';

    /** Папка с переводами в пакете Filament => имя, под которым её ищет Laravel. */
    protected const FILAMENT = [
        'actions' => 'filament-actions', 'filament' => 'filament-panels', 'forms' => 'filament-forms', 'infolists' => 'filament-infolists', 'notifications' => 'filament-notifications',
        'query-builder' => 'filament-query-builder', 'schemas' => 'filament-schemas', 'support' => 'filament', 'tables' => 'filament-tables',
    ];

    public function __construct(protected UzbekCyrillic $cyrillic)
    {
        $this->signature = 'cms:transliterate {folder? : '.__('sdk.arguments.folder').'}';
        $this->description = __('sdk.transliterate');

        parent::__construct();
    }

    public function handle(): int
    {
        $folder = $this->argument('folder');
        $folders = $folder === null ? [base_path(), ...glob(base_path('{modules,themes,docs/examples/modules,docs/examples/themes}/*'), GLOB_BRACE | GLOB_ONLYDIR)] : [rtrim((string) $folder, '/\\')];
        $added = 0;

        foreach ($folders as $path) {
            if (! is_dir($path.'/lang/'.self::FROM) && ! is_file($path.'/lang/'.self::FROM.'.json')) {
                if ($folder !== null) {
                    $this->error(__('sdk.no_uzbek', ['path' => $path.'/lang/'.self::FROM]));

                    return self::FAILURE;
                }

                continue;
            }

            $added += $this->folder($path.'/lang', $path.'/lang/'.self::TO) + $this->manifest($path.'/lang');
        }

        foreach ($folder === null ? self::FILAMENT : [] as $package => $name) {
            $added += $this->folder(base_path("vendor/filament/{$package}/resources/lang"), lang_path("vendor/{$name}/".self::TO));
        }

        $this->info(trans_choice('sdk.transliterated', $added, ['count' => $added]));

        return self::SUCCESS;
    }

    protected function folder(string $lang, string $to): int
    {
        $added = 0;

        foreach (is_dir($lang.'/'.self::FROM) ? File::allFiles($lang.'/'.self::FROM) : [] as $file) {
            $name = $file->getRelativePathname();
            $english = is_file("{$lang}/en/{$name}") ? Arr::dot(require "{$lang}/en/{$name}") : [];
            $ready = is_file("{$to}/{$name}") ? Arr::dot(require "{$to}/{$name}") : [];
            $texts = [];

            foreach (Arr::dot(require $file->getPathname()) as $key => $text) {
                $isNew = ! array_key_exists($key, $ready);
                $added += $isNew ? 1 : 0;
                Arr::set($texts, $key, $isNew ? $this->text((string) $key, $text, $english[$key] ?? null) : $ready[$key]);
            }

            File::ensureDirectoryExists(dirname("{$to}/{$name}"));
            File::put("{$to}/{$name}", "<?php\n\n// Сделано из lang/uz командой cms:transliterate. Проверить носителем языка. Исправленные строки команда не меняет.\nreturn ".$this->export($texts).";\n");
        }

        return $added;
    }

    protected function manifest(string $lang): int
    {
        if (! is_file($lang.'/'.self::FROM.'.json')) {
            return 0;
        }

        $texts = (array) json_decode(File::get($lang.'/'.self::FROM.'.json'), true);
        $to = $lang.'/'.self::TO.'.json';
        $ready = is_file($to) ? (array) json_decode(File::get($to), true) : [];
        File::put($to, json_encode(array_replace(array_map(fn (string $text) => $this->cyrillic->convert($text), $texts), array_intersect_key($ready, $texts)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        return count(array_diff_key($texts, $ready));
    }

    protected function text(string $key, mixed $text, mixed $english): mixed
    {
        // Направление текста и имена файлов Filament читает программа, а не человек.
        if (! is_string($text) || preg_match('/(^|\.)(direction|file_name)$/', $key)) {
            return $text;
        }

        // Формат даты состоит из букв, но слова в нём только те, у которых перед каждой буквой косая черта: Y-\y\i\l j-F.
        if (Str::contains(".{$key}.", '.formats.') || (preg_match('/\\\\[a-z]/', $text) && ! preg_match('/(?<!\\\\)[a-z]{2}/i', $text))) {
            return preg_replace_callback('/(?:\\\\[a-z])+/i', fn (array $found) => $this->cyrillic->convert(str_replace('\\', '', $found[0])), $text);
        }

        preg_match_all('/:([a-z_]+)/i', is_string($english) ? $english : $text, $names);

        return $this->cyrillic->convert($text, array_unique($names[1]));
    }

    /** @param  array<array-key, mixed>  $texts */
    protected function export(array $texts, int $depth = 1): string
    {
        $lines = '';

        foreach ($texts as $key => $text) {
            $lines .= str_repeat('    ', $depth).(is_int($key) ? $key : "'".addcslashes($key, "'\\")."'").' => '
                .(is_array($text) ? $this->export($text, $depth + 1) : (is_string($text) ? "'".addcslashes($text, "'\\")."'" : var_export($text, true))).",\n";
        }

        return $lines === '' ? '[]' : "[\n{$lines}".str_repeat('    ', $depth - 1).']';
    }
}
