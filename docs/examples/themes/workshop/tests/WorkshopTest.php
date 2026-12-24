<?php

namespace Themes\Workshop\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\Post;
use Modules\Forms\Models\Form;
use Tests\TestCase;

/** Run: php artisan test themes/workshop/tests */
class WorkshopTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'forms'];

    public function test_empty_sections_are_not_printed(): void
    {
        $this->setting(['site_name' => 'Столярная']);
        $this->useTheme('workshop');

        $this->get('/')->assertOk()->assertSee('<h1>Столярная</h1>', false)->assertDontSee('class="steps"', false)->assertDontSee('id="contacts"', false);
    }

    public function test_owner_fills_in_the_home_page(): void
    {
        Form::query()->create(['name' => 'Связь', 'slug' => 'contact', 'fields' => [['type' => 'text', 'label' => 'Ваше имя']]]);
        $this->useTheme('workshop', [
            'hero_title' => 'Столы <из дуба>', 'button_label' => 'Написать', 'button_url' => '#contacts',
            'steps' => [['title' => 'Замер', 'text' => 'Приедем сами']], 'contact_block' => '[form contact]',
        ]);

        $this->get('/')->assertOk()->assertSee('Столы &lt;из дуба&gt;', false)->assertSee('href="#contacts"', false)->assertSee('Замер')->assertSee('Ваше имя');
    }

    public function test_blog_uses_the_card_of_the_theme(): void
    {
        Post::query()->create(['title' => 'Новый стол', 'slug' => 'table', 'status' => 'published']);
        $this->useTheme('workshop');

        $this->get('/blog')->assertOk()->assertSee('<article class="post">', false)->assertSee('Новый стол');
        $this->get('/missing')->assertNotFound()->assertSee('theme-assets/workshop/style.css');
    }
}
