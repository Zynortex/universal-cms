<?php

namespace App\Cms\Filament;

use App\Cms\Content\CyrillicDraft;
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
    use HasHistory, InteractsWithRecord, WorksWithDraft {
        getSubheading as protected draftSubheading;
    }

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
        $draft = $this->draft ? $this->currentDraft() : null;
        $this->draft = $draft !== null;
        $values = $draft ? $this->draftRecord()->draftFormData($draft) : $this->translatableRecord()->translationFormData($translation);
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
                ->hidden(fn () => $this->draft)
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
                    Action::make('save')->label(fn () => $this->draft ? __('revisions.save_draft') : __('languages.save'))->submit('save')->keyBindings(['mod+s']),
                    $this->saveDraftAction(),
                    Action::make('back')->label(__('languages.back'))->color('gray')->url(fn () => static::getResource()::getUrl('edit', ['record' => $this->getRecord()])),
                ])]),
        ]);
    }

    public function save(): void
    {
        if ($this->draft) {
            $this->saveFormAsDraft();
            $this->notify(__('revisions.draft_saved'));

            return;
        }

        $this->authorizeAccess();
        $data = $this->form->getState();
        $this->translatableRecord()->translate($this->locale, $data, $data['status']);

        Notification::make()->success()->title(__('languages.saved'))->send();
        $this->redirect(static::getResource()::getUrl('translate', ['record' => $this->getRecord(), 'locale' => $this->locale]));
    }

    protected function saveFormAsDraft(): void
    {
        $this->authorizeAccess();
        $this->draftRecord()->saveDraft($this->form->getState(), $this->locale);
    }

    protected function draftPageUrl(bool $draft): string
    {
        return static::getResource()::getUrl('translate', ['record' => $this->getRecord(), 'locale' => $this->locale] + ($draft ? ['draft' => 1] : []));
    }

    protected function isContentPublished(): bool
    {
        return (bool) $this->translation()?->isPublished();
    }

    protected function draftLocale(): string
    {
        return $this->locale;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->draftActions(),
            $this->fillFromLatinAction(),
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
                ->visible(fn () => ! $this->draft && $this->translation() !== null)
                ->action(function (): void {
                    $this->authorizeAccess();
                    $this->translatableRecord()->deleteTranslation($this->locale);
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
        ];
    }

    /** Черновик из узбекского текста латиницей. Опубликованный перевод остаётся на сайте. */
    protected function fillFromLatinAction(): Action
    {
        return Action::make('fillFromLatin')
            ->label(__('languages.fill'))
            ->icon(Heroicon::OutlinedLanguage)
            ->color('gray')
            ->visible(fn () => $this->locale === CyrillicDraft::CYRILLIC
                && (! $this->isContentPublished() || $this->usesDrafts())
                && app(CyrillicDraft::class)->values($this->translatableRecord()) !== null)
            ->requiresConfirmation($replaces = fn () => $this->currentDraft() !== null || ($this->translation() && ! $this->isContentPublished()))
            ->modalDescription(fn () => $replaces() ? __('languages.fill_replace_hint') : null)
            ->action(function (): void {
                $this->authorizeAccess();
                app(CyrillicDraft::class)->make($this->translatableRecord());

                $this->notify(__('languages.fill_made', ['count' => 1]));
                $this->redirect($this->draftPageUrl($this->isContentPublished()));
            });
    }

    public function getSubheading(): string|Htmlable|null
    {
        $data = $this->draft ? $this->currentDraft()?->data : ($this->isContentPublished() ? null : $this->translation()?->data);
        $isUnread = $this->locale === CyrillicDraft::CYRILLIC && $data && app(CyrillicDraft::class)->isUntouched($this->translatableRecord(), $data);

        return implode(' ', array_filter([$isUnread ? __('languages.fill_check') : null, $this->draftSubheading()])) ?: null;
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
