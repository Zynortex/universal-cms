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
| Picture | | a file from Media: `->url()`, `->alt`, or `null` |
| Gallery | | a collection of files from Media, in the chosen order |
| Link to another entry | what to link to: pages, posts or entries of a type; one or several | an entry with `->title` and `->url()`, or a collection of them |
| Repeating rows | the fields of a row | a collection of rows, each with values by the keys of the fields |

A link to a draft, to an entry with a future date or to a deleted entry gives nothing on the site: only published entries are ever shown. A repeater cannot contain another repeater.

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

## Lists of entries

`cms_entries()` returns published entries of a type anywhere in a theme or a module:

```blade
@foreach (cms_entries('apartments')->where('district', 'Yunusabad')->where('price', '<', 60000)->orderBy('price')->limit(3)->get() as $flat)
    <a href="{{ $flat->url() }}">{{ $flat->title }}</a>
@endforeach
```

| Method | |
|---|---|
| `where('price', '<', 60000)`, `where('district', 'Yunusabad')`, `whereIn('district', [...])` | conditions; `=`, `!=`, `<`, `<=`, `>`, `>=` |
| `orderBy('price', 'desc')` | newest entries first, if it is not used |
| `limit(3)`, `get()`, `first()`, `count()`, `paginate(12)` | |

Besides `title`, `slug`, `published_at`, `created_at` and `id`, conditions work with the fields that are marked **Use in filters** in the type; links to other entries always work. A field that is not marked finds nothing and leaves a note in the log, so the site does not go down. An option of a list can be named by its text or by its key. If the Content types module is off, the result is empty.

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

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? $value : null;
    }
}
```

`value()` prepares the value for templates, `render()` prints it in the built-in template and must return escaped HTML, `searchText()` gives the text for the site search, `indexColumn()` (`v_string`, `v_number` or `v_date`) lets the owner filter by the field, `settingsRules()` and `settingsForm()` describe the settings of the field. The database keeps only the key `color`. While the module is disabled, the field is hidden and its data is kept.
