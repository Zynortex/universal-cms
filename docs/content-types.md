# Content types

The **Content types** module lets the owner of a site describe a new kind of content in the admin panel: an apartment, an event, a member of the staff. No code and no changes to the database structure are needed.

## Create a type

**Site → Content types → New.**

- **Name** and **name of one entry**: Apartments, Apartment.
- **Address**: `/apartments` opens the list, `/apartments/<entry>` opens an entry. An address that is already used by a page, a module or a folder of the site is refused.
- **Key**: used by theme templates and permissions, so it cannot be changed later.
- **Fields**: label, kind, hint for the editor, required or not. The order is changed by dragging. Every entry already has a title, an address, a status, a publication date and texts for search engines.

After saving, the type gets its own section in the menu, its own permission (`Entries: Apartments`) and its pages on the site.

| Kind | Settings | What a template gets |
|---|---|---|
| Text, multi-line text | | a string |
| Formatted text | | HTML, cleaned the same way as pages and posts |
| Number | unit, digits after the point, smallest and largest value | a number |
| Date | with time or without | a Carbon date |
| Yes or no | | `true` or `false` |
| List of options | the options | the text of the chosen option |

## When a type changes

- **A new field** is empty in the existing entries.
- **The label, the hint and the order** can be changed at any time.
- **The key and the kind of a saved field** do not change: templates and data rely on them.
- **A removed field** disappears from the forms and the site, but its data stays in the entries.
- A type that has entries cannot be deleted.

## Templates

A template is looked up from the particular to the general:

```
themes/my-theme/views/entries/apartments/show.blade.php    an entry of this type
themes/my-theme/views/entries/apartments/index.blade.php   the list of this type
themes/my-theme/views/entries/show.blade.php               any type
```

If the theme has none of them, the built-in template prints all fields that have a value. In a template there are `$entry` (or `$entries`) and `$type`:

```blade
<h1>{{ $entry->title }}</h1>
<p>{{ number_format($entry->field('price')) }} USD</p>
{{ $entry->field('about') }}
```

Always print with `{{ }}`: a formatted text is already cleaned and comes out as HTML, everything else is escaped. A field that does not exist or was removed is `null`.

## A new kind of field

A module adds a kind of field with a class:

```php
$hooks->addFilter('content-types.fields', fn (array $types) => [...$types, new ColorField]);
```

```php
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field as FormField;
use Modules\Content\Field;
use Modules\Content\Fields\FieldType;

class ColorField extends FieldType
{
    public function key(): string { return 'color'; }

    public function label(): string { return __('shop::shop.color'); }

    public function component(string $name, Field $field): FormField
    {
        return ColorPicker::make($name);
    }

    public function clean(mixed $value, Field $field): mixed
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? $value : null;
    }
}
```

`value()` prepares the value for templates, `render()` prints it in the built-in template and must return escaped HTML, `searchText()` gives the text for the site search, `settingsRules()` and `settingsForm()` describe the settings of the field. The database keeps only the key `color`. While the module is disabled, the field is hidden and its data is kept.
