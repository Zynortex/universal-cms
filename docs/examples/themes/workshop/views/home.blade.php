@extends('theme::layouts.app')

{{-- theme_setting() gives what the owner wrote in Site → Settings. An empty field is null, an empty list is []. --}}
@php($steps = theme_setting('steps'))

@section('content')
    <section class="intro">
        <div>
            <h1>{{ theme_setting('hero_title') ?? cms_setting('site_name', config('app.name')) }}</h1>
            @if ($text = theme_setting('hero_text') ?? cms_setting('site_description'))
                <p class="lead">{{ $text }}</p>
            @endif
            {{-- A field of the "url" type is already checked: it cannot be "javascript:". --}}
            @if (theme_setting('button_label') && theme_setting('button_url'))
                <p><a class="button" href="{{ theme_setting('button_url') }}">{{ theme_setting('button_label') }}</a></p>
            @endif
        </div>
        @if ($image = theme_setting('hero_image'))
            <img src="{{ $image }}" alt="">
        @endif
    </section>

    {{-- Do not print a section that has nothing in it, not even its heading. --}}
    @if ($steps)
        <section class="steps" aria-labelledby="steps">
            <h2 id="steps">{{ __('theme-workshop::site.steps') }}</h2>
            <ol>
                @foreach ($steps as $step)
                    <li>
                        <h3>{{ $step['title'] }}</h3>
                        <p>{{ $step['text'] }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    {{-- Blocks of modules: latest posts, entries of your content types. --}}
    @foreach (cms_filter('home.blocks', []) as $block)
        {!! value($block) !!}
    @endforeach

    {{-- A field of the "shortcode" type is ready HTML. If the module is off, it is null. --}}
    @if ($contact = theme_setting('contact_block'))
        <section class="contact" id="contacts">
            <h2>{{ __('theme-workshop::site.contact') }}</h2>
            {{ $contact }}
        </section>
    @endif
@endsection
