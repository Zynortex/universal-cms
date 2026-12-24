# A site in several languages

A site can be in one or several languages: English, Russian, Uzbek and Uzbek in Cyrillic. Turn them on in **Settings → Site → Other languages of the site**. A site with one language works exactly as before: no prefixes and no switcher.

## Addresses

- The main language has no prefix: `/about`.
- Every other language has one: `/uz/biz-haqimizda`, `/en/about-us`. The home page is `/uz`.
- Every page has one address. `/ru/about` on a site whose main language is Russian redirects to `/about`.
- The admin panel, `/uploads`, `/sitemap.xml` and `/robots.txt` have no language.

A language cannot be turned on while a page of the site uses its address, for example `/uz`: the settings page names that address. The main language cannot be changed while the site has translations.

## What is translated

| What | Where |
|---|---|
| Pages, posts, blog categories, menus | the **Translations** button on the page of the record |
| Entries of [content types](content-types.md) | the same button |
| Names, field labels, options and units of a content type | the same button on the page of the type |
| Name and description of the site, texts of the theme | the **Translations** button in the settings |

A new translation is filled with the text of the main language. What you leave as it is keeps following the main language: when that text is corrected, the translation shows the correction. A translation has its own address, texts for search engines and status. It is visible only while the record itself is published.

Entries translate texts only. Numbers, dates, options, pictures and links are the same in every language, so a price is changed in one place. The rows of a repeater are shared too, with their texts translated.

Texts of forms and captions of galleries are not translated yet.

## When there is no translation

- The address in that language leads to the page in the main language: `/uz/about` redirects (302) to `/about`. After the translation is published, the same address leads to it.
- Lists, search, feeds and links between entries show only what is translated.
- The home page opens in every language. If the page chosen as the home page is not translated, the theme shows its usual home page.
- A blog category without a translation keeps its main name and address, because its posts may be translated.
- The language switcher leads to the translation of the open page or, if there is none, to the home page in that language.

With the SEO module every translated page has `hreflang` links to its other languages, `x-default` for the main one, and its own canonical address. `/sitemap.xml` lists the pages of all languages.

## Uzbek in Cyrillic

Uzbek is written in two alphabets, so the CMS has two languages for it: `uz` (O‘zbekcha) and `uz-Cyrl` (Ўзбекча). They are turned on separately. Addresses begin with `/uz-Cyrl`, and `/uz-cyrl` redirects there. `lang` and `hreflang` get the same code, which search engines understand.

The interface in Cyrillic was made from the Latin texts by a program and **has not been read by a native speaker yet**. If you see a mistake, correct the line in `lang/uz-Cyrl`: the program never changes lines that exist. See [Contributing](../CONTRIBUTING.md).

A module that has no `uz-Cyrl` texts shows its Uzbek texts in Latin letters, not the English ones.

### Your own texts

If the site has both alphabets, you do not have to type everything twice. Write the Uzbek text in Latin letters, then:

- **Fill in from Latin** on the page of the Cyrillic translation makes a draft from it. It works for pages, posts, entries, content types, blog categories and menus.
- The same action in the lists of pages, posts and entries does it for all the selected records. Records that already have a text in Cyrillic are left alone. It works for 15 seconds at a time: on a long list run it again and it continues.
- In the translation of the settings the button only fills in the form. Nothing changes until you save it.

The result is always a **draft**. Letters are changed by a program, and a program makes mistakes, so visitors see the text only after you have read and published it. A published translation stays on the site while the new text waits next to it as a draft. Menus, categories and content types cannot have such a second draft, so the button is not shown for their published translations.

The address stays in Latin letters: `/uz/biz-haqimizda` and `/uz-Cyrl/biz-haqimizda`.

### Texts of the interface

`cms:transliterate` makes the Cyrillic files of the CMS, its modules and themes. For one folder:

```bash
php artisan cms:transliterate modules/shop
```

It reads `lang/uz` and `lang/uz.json`, writes `lang/uz-Cyrl` and `lang/uz-Cyrl.json`, and adds only what is missing. Placeholders, HTML tags, links, file names and names like Telegram or SEO stay as they are. In your own code use `App\Cms\Content\UzbekCyrillic`:

```php
app(UzbekCyrillic::class)->convert('Bog‘ ko‘chasi, 5-uy'); // Боғ кўчаси, 5-уй
```

Letters follow rules, but some words do not: `sentabr` is `сентябрь`, `obyekt` is `объект`. The class has a list of such words and it is not complete, so a person has to read the result.

## For modules

`url()`, `route()` and `cms_menu()` lead to pages of the open language by themselves. A route does not know about the prefix: `/uz/shop` runs the route `/shop`.

To make a model translatable:

```php
use App\Cms\Content\Translatable;

class Product extends Model
{
    use Translatable;

    /** The fields that have their own text in every language. */
    public function translatable(): array
    {
        return ['title', 'slug', 'body', 'meta_title', 'meta_description'];
    }

    public function scopePublished(Builder $query): void
    {
        // In another language it finds only what is translated and puts the translation into the models.
        $query->where('status', 'published')->inLanguage();
    }

    public function url(): string
    {
        return route('shop.product', $this->slug);
    }
}
```

In the controller:

```php
$find = fn () => Product::query()->published()->whereAddress($slug)->first();
$product = $find();

if (! $product) {
    // There is no translation: go to the page in the main language.
    return Product::elsewhere($find) ?? abort(404);
}

// The switcher and hreflang.
app(Alternates::class)->set($product);
```

In the admin panel add `App\Cms\Filament\TranslatesRecord` to the edit page, a page that extends `App\Cms\Filament\TranslatePage` under the name `translate`, and the methods `translationForm()` and `translationAside()` to the resource. The Pages module is a short example.

If the list of your resource should make [drafts in Uzbek Cyrillic](#your-own-texts), add `App\Cms\Filament\FillFromLatinBulkAction::make()` to its bulk actions. The button on the translation page appears by itself.

A translated model cannot be saved: that would write the translation over the main language. Use `$product->translate('uz', [...])`.

| Helper | What it does |
|---|---|
| `cms_languages()` | languages for a switcher: `locale`, `name`, `url`, `current`. Empty on a site with one language |
| `app(Locales::class)->within('uz', fn () => ...)` | runs code in another language |

## For themes

A theme with its own header adds `@include('theme::partials.languages')`. The partial prints nothing on a site with one language.
