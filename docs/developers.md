# Your first module: from nothing to a zip in 10 minutes

At the end you will have a module with its own page, a field in the settings, a block on the home page and a test, packed into a zip that any Universal CMS site can install from the admin panel.

You need PHP 8.4.1+, Composer and Git. If you have only Docker, see [Without PHP on your computer](#without-php-on-your-computer).

[1. Start the CMS](#1-start-the-cms) · [2. Create the module](#2-create-the-module) · [3. Make it yours](#3-make-it-yours) · [4. Check it](#4-check-it) · [5. Pack it](#5-pack-it) · [What next](#what-next) · [A theme](#a-theme) · [When something goes wrong](#when-something-goes-wrong)

## 1. Start the CMS

```bash
git clone https://github.com/bh-herbs/universal-cms.git
cd universal-cms
composer install
cp .env.example .env
php artisan key:generate
php artisan cms:install
php artisan serve
```

`cms:install` asks for the name of the site and the first administrator, and keeps the data in SQLite: no database server is needed. The site is at `http://127.0.0.1:8000`, the admin panel is at `/admin`.

## 2. Create the module

In a second terminal:

```bash
php artisan cms:make-module opening-hours --title="Opening hours"
php artisan cms:module enable opening-hours
```

Open `http://127.0.0.1:8000/opening-hours`. The page works already, in English, Russian and Uzbek. You can also press **Enable** in **System → Modules**.

What the command has created in `modules/opening-hours`:

| File | What it is |
|---|---|
| `module.json` | The name, the version and what the module needs. [All keys](api-v1.md#modulejson) |
| `src/OpeningHoursServiceProvider.php` | Joins the module to the site through hooks |
| `src/Http/Controllers/OpeningHoursController.php` | Answers the address |
| `routes/web.php` | The address itself |
| `resources/views/index.blade.php` | The template of the page, inside the active theme |
| `lang/{en,ru,uz}/texts.php` | The texts in three languages |
| `lang/{ru,uz}.json` | The title and the description from `module.json` in other languages |
| `tests/OpeningHoursTest.php` | A test |

Views, routes, translations and migrations are found by their folders. There is nothing to register.

## 3. Make it yours

**The owner writes the hours in the settings, visitors see them on the home page and on the page of the module.** Replace `src/OpeningHoursServiceProvider.php`:

```php
<?php

namespace Modules\OpeningHours;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;

class OpeningHoursServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('sitemap.urls', fn (array $urls) => [...$urls, ['loc' => route('opening-hours.index')]]);

        // A field in Site → Settings. The CMS saves it under its name.
        $hooks->addFilter('admin.settings.fields', fn (array $fields) => [
            ...$fields,
            Section::make(__('opening-hours::texts.title'))->schema([
                Textarea::make('opening_hours')->label(__('opening-hours::texts.title'))->rows(4)->maxLength(500),
            ]),
        ]);

        // A block on the home page. Without hours there is nothing to show.
        $hooks->addFilter('home.blocks', fn (array $blocks) => cms_setting('opening_hours')
            ? [...$blocks, fn () => view('opening-hours::block')]
            : $blocks);
    }
}
```

Create `resources/views/block.blade.php`:

```blade
<section class="content">
    <h2>{{ __('opening-hours::texts.title') }}</h2>
    <p>{!! nl2br(e(cms_setting('opening_hours'))) !!}</p>
</section>
```

And in `resources/views/index.blade.php` replace the line with the description, `<p>{{ __('opening-hours::texts.description') }}</p>`:

```blade
<p>{!! nl2br(e(cms_setting('opening_hours') ?? __('opening-hours::texts.description'))) !!}</p>
```

`{{ }}` and `e()` turn HTML into plain text, so what somebody writes in the settings cannot become a script.

Open **Site → Settings**, fill in the hours, save, and look at the home page. Then put the real words into `lang/`: the draft uses your title in all three languages.

## 4. Check it

Add a test to `tests/OpeningHoursTest.php`:

```php
public function test_hours_are_shown_on_the_home_page(): void
{
    $this->get('/')->assertOk()->assertDontSee('10:00');

    $this->setting(['opening_hours' => "Mon–Fri 10:00–19:00\n<b>Sun closed</b>"]);

    $this->get('/')->assertOk()->assertSee('10:00')->assertSee('&lt;b&gt;Sun', false);
    $this->get('/opening-hours')->assertOk()->assertSee('10:00');
}
```

```bash
php artisan test modules/opening-hours/tests
vendor/bin/pint modules/opening-hours
```

The tests use a database in memory and do not touch your site.

## 5. Pack it

```bash
php artisan cms:module pack opening-hours
```

The archive is `build/modules/opening-hours-1.0.0.zip`, without the `tests` folder. On another site open **System → Modules → Install from zip**, upload it and press **Enable**.

For the next version raise `version` in `module.json` and pack again: the site installs only a higher version, runs new migrations and returns to the old one if something fails.

## What next

| You want | Read |
|---|---|
| A module with a table, a section of the admin panel, a permission, a shortcode, search and API | The commented example [`price-list`](examples/modules/price-list): copy it into `modules/` and enable it |
| All hooks with their arguments | [Hooks](api-v1.md#hooks) |
| What stays the same in the next versions and what may change | [The stable API](api-v1.md) |
| Admin sections, HTML from the editor, mail, search | [Modules and themes](extending.md) |
| Texts in Uzbek Cyrillic, made from the Latin ones | `php artisan cms:transliterate modules/opening-hours`, see [Uzbek in Cyrillic](languages.md#uzbek-in-cyrillic) |
| Translated records of your module | [Languages](languages.md) |
| History and drafts for your records | [History, drafts and scheduled publishing](revisions.md) |
| New kinds of content without code | [Content types](content-types.md) |

A module works on ordinary hosting: 128 MB of memory, 30 seconds for a request, no queue, no SSH. Read long lists in pages and do slow work in steps.

## A theme

```bash
php artisan cms:make-theme my-theme --title="My theme"
```

Choose it in **Site → Settings → Theme** and change `themes/my-theme`: the colours are at the beginning of `assets/style.css`, the frame of every page is `views/layouts/app.blade.php`. What the theme does not have is taken from the `default` theme. The commented example is [`workshop`](examples/themes/workshop); it also shows fields for the owner and own templates for the blog and for a module. The format is described in [Theme](extending.md#theme).

The admin panel does not install themes from a zip: copy the folder to `themes/` on the server.

## Without PHP on your computer

The image of the demo has PHP with everything the CMS needs, and Composer. In the folder of the CMS, after `git clone`:

```bash
docker compose build
docker run --rm -it -v "${PWD}:/app" -w /app -p 8000:8000 --entrypoint bash universal-cms-demo-cms
```

Then run the same commands inside the container. Start the site with `php artisan serve --host=0.0.0.0` and add `&` at the end to keep the terminal free.

## When something goes wrong

- **The module is red in System → Modules.** The reason is written next to it. The site works without the module; the full error is in `storage/logs/laravel.log`.
- **The page answers 404.** The module is not enabled, or the address belongs to another module or page.
- **Changes in a template are not visible.** Ready pages for guests may be on: switch them off in **Site → Settings** while you work.
- **"The name may only contain…"** Use lowercase Latin letters, digits and hyphens: `opening-hours`, not `OpeningHours`.
