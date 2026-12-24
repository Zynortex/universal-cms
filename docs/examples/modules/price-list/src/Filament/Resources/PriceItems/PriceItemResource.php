<?php

namespace Modules\PriceList\Filament\Resources\PriceItems;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\PriceList\Filament\Resources\PriceItems\Pages\ManagePriceItems;
use Modules\PriceList\Models\PriceItem;
use UnitEnum;

/** A section of the admin panel. Any class in src/Filament/Resources appears in the menu when the module is enabled. */
class PriceItemResource extends Resource
{
    // Only people whose role has this permission see the section. The permission is declared in module.json.
    use ChecksPermission;

    protected static string $permission = 'price-list.manage';

    protected static ?string $model = PriceItem::class;

    protected static ?string $slug = 'price-list';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    // One of the groups of the core: Content, Site or System. The menu shows it in the language of the site.
    protected static string|UnitEnum|null $navigationGroup = 'Content';

    public static function getModelLabel(): string
    {
        return __('price-list::texts.admin.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('price-list::texts.title');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('title')->label(__('price-list::texts.admin.title'))->required()->maxLength(255),
            TextInput::make('code')->label(__('price-list::texts.admin.code'))->helperText(__('price-list::texts.admin.code_hint'))
                ->required()->maxLength(50)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')->unique(),
            TextInput::make('price')->label(__('price-list::texts.price'))->required()->numeric()->minValue(0)->maxValue(9999999999),
            RichEditor::make('note')->label(__('price-list::texts.admin.note'))->toolbarButtons([['bold', 'italic', 'link', 'bulletList']]),
            Toggle::make('visible')->label(__('price-list::texts.admin.visible'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('price-list::texts.admin.title'))->searchable()->wrap(),
                TextColumn::make('code')->label(__('price-list::texts.admin.code'))->fontFamily('mono'),
                TextColumn::make('price')->label(__('price-list::texts.price'))->numeric(2)->sortable(),
                IconColumn::make('visible')->label(__('price-list::texts.admin.visible'))->boolean(),
            ])
            ->defaultSort('position')
            ->reorderable('position')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePriceItems::route('/')];
    }
}
