<?php

namespace App\Cms\Filament;

use App\Cms\Content\Translatable;
use App\Cms\Locales;
use App\Models\Translation;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * Перевод записи на один язык. Поля даёт ресурс: translationForm($record). Новый перевод заполнен текстом
 * основного языка, поэтому редактор видит, что переводить, и сам решает, что оставить.
 */
abstract class TranslatePage extends Page
{
    use HasHistory, InteractsWithRecord;

    #[Locked]
    public string $locale = '';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(int|string $record, string $locale): void
    {
        abort_unless(isset(app(Locales::class)->translations()[$locale]), 404);

        $this->record = $this->resolveRecord($record);
        $this->locale = $locale;
        $this->authorizeAccess();

        $translation = $this->translation();
        $values = $this->translatableRecord()->translationFormData($translation);
        $this->form->fill($values + ['status' => $translation->status ?? $this->translatableRecord()->defaultTranslationStatus()]);
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canEdit($this->getRecord()), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return __('languages.title', ['title' => $this->getRecordTitle(), 'language' => app(Locales::class)->all()[$this->locale]]);
    }

    public function form(Schema $schema): Schema
    {
        $record = $this->translatableRecord();
        $side = [
            Select::make('status')
                ->label(__('languages.status'))
                ->helperText(__('languages.status_hint'))
                ->options(['draft' => __('languages.states.draft'), 'published' => __('languages.states.published')])
                ->selectablePlaceholder(false)
                ->required(),
        ];

        if (in_array('slug', $record->translatable(), true)) {
            $side[] = TextInput::make('slug')
                ->label(__('languages.slug'))
                ->helperText(__('languages.slug_hint'))
                ->maxLength(255)
                ->regex('/^[a-z0-9]+(?:[-\/][a-z0-9]+)*$/')
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                    if ($record->translatedSlugTaken($this->locale, (string) $value)) {
                        $fail(__('languages.slug_taken'));
                    }
                });
        }

        return $schema
            ->record($this->getRecord())
            ->operation('edit')
            ->statePath('data')
            ->columns(3)
            ->components([
                Group::make(static::getResource()::translationForm($this->getRecord()))->columnSpan(['default' => 3, 'lg' => 2]),
                Group::make([
                    Section::make(__('languages.publishing'))->schema($side),
                    ...static::getResource()::translationAside($this->getRecord()),
                ])->columnSpan(['default' => 3, 'lg' => 1]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->label(__('languages.save'))->submit('save')->keyBindings(['mod+s']),
                    Action::make('back')->label(__('languages.back'))->color('gray')->url(fn () => static::getResource()::getUrl('edit', ['record' => $this->getRecord()])),
                ])]),
        ]);
    }

    public function save(): void
    {
        $this->authorizeAccess();
        $data = $this->form->getState();
        $this->translatableRecord()->translate($this->locale, $data, $data['status']);

        Notification::make()->success()->title(__('languages.saved'))->send();
        $this->redirect(static::getResource()::getUrl('translate', ['record' => $this->getRecord(), 'locale' => $this->locale]));
    }

    protected function getHeaderActions(): array
    {
        return [
            ...(method_exists($this->getRecord(), 'versions') ? $this->historyActions($this->locale) : []),
            Action::make('view')
                ->label(__('languages.view'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->visible(fn () => method_exists($this->getRecord(), 'url') && $this->translation()?->isPublished() && $this->translatableRecord()->isOnSite())
                ->url(fn () => $this->translatableRecord()->translatedUrl($this->translation()), shouldOpenInNewTab: true),
            Action::make('delete')
                ->label(__('languages.delete'))
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn () => $this->translation() !== null)
                ->action(function (): void {
                    $this->authorizeAccess();
                    $this->translatableRecord()->deleteTranslation($this->locale);
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
        ];
    }

    protected function translation(): ?Translation
    {
        return $this->translatableRecord()->translation($this->locale);
    }

    /** @return Model&Translatable */
    protected function translatableRecord(): Model
    {
        return $this->getRecord();
    }
}
