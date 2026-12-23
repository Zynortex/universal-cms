<?php

namespace App\Filament\Pages;

use App\Cms\Hooks;
use App\Cms\Locales;
use App\Cms\Mail\MailSettings;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Cms\Themes\ThemeSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use UnitEnum;

/**
 * Настройки сайта. Модули добавляют свои поля через фильтр "admin.settings.fields".
 */
class SiteSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?string $slug = 'settings';

    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.label');
    }

    public function getTitle(): string
    {
        return __('admin.settings.title');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('settings.manage');
    }

    public function mount(): void
    {
        // Настройки почты сюда не попадают: состояние страницы уходит в браузер, а там пароль, хоть и зашифрованный.
        $this->form->fill(Arr::except(app(Settings::class)->all(), MailSettings::KEY) + [
            'theme' => app(ThemeManager::class)->active(),
            'locale' => app(Locales::class)->current(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $fields = [
            Section::make(__('admin.settings.site'))
                ->schema([
                    TextInput::make('site_name')
                        ->label(__('admin.settings.site_name'))
                        ->required()
                        ->maxLength(255),
                    Textarea::make('site_description')
                        ->label(__('admin.settings.site_description'))
                        ->helperText(__('admin.settings.site_description_hint'))
                        ->rows(2),
                    Select::make('locale')
                        ->label(__('admin.settings.locale'))
                        ->helperText(__('admin.settings.locale_hint'))
                        ->options(fn () => app(Locales::class)->all())
                        ->required(),
                ]),
            Section::make(__('admin.settings.appearance'))
                ->schema([
                    Select::make('theme')
                        ->label(__('admin.settings.theme'))
                        ->options(fn () => collect(app(ThemeManager::class)->all())
                            ->map(fn (array $theme) => $theme['title'].' '.$theme['version'])
                            ->all())
                        ->required(),
                ]),
            ...app(ThemeSettings::class)->components(),
        ];

        return $schema
            ->components(app(Hooks::class)->filter('admin.settings.fields', $fields))
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('admin.settings.save'))->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $locales = app(Locales::class);
        $previous = [$locales->current(), app(ThemeManager::class)->active()];

        app(Settings::class)->set($this->form->getState());
        $locales->apply();

        Notification::make()->title(__('admin.settings.saved'))->success()->send();

        // Подписи страницы уже выведены на прежнем языке, а поля принадлежат прежней теме, поэтому открываем её заново.
        if ([$locales->current(), app(ThemeManager::class)->active()] !== $previous) {
            $this->redirect(static::getUrl());
        }
    }
}
