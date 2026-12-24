{{-- "theme::layouts.app" is the frame of the active theme, so the page looks like the rest of the site. --}}
@extends('theme::layouts.app')

@section('title', __('price-list::texts.title'))
@section('meta_description', __('price-list::texts.description'))

@section('content')
    <section class="content">
        <h1>{{ __('price-list::texts.title') }}</h1>

        @forelse ($items as $item)
            <article class="card" id="{{ $item->code }}">
                <div>
                    <h2>{{ $item->title }}</h2>
                    <p>@include('price-list::price')</p>
                    {{-- The note is HTML that CleanHtml has already cleaned. Print everything else with {{ }}. --}}
                    <div class="prose">{!! $item->note !!}</div>
                </div>
            </article>
        @empty
            <p class="muted">{{ __('price-list::texts.empty') }}</p>
        @endforelse
    </section>
@endsection
