{{-- Запасной шаблон записи. Свой: themes/{тема}/views/entries/{ключ типа}/show.blade.php или entries/show.blade.php. --}}
@extends('theme::layouts.app')

@section('title', $entry->meta_title ?: $entry->title)
@section('meta_description', (string) $entry->meta_description)
@section('canonical', $entry->url())

@section('content')
    <article class="content">
        <h1>{{ $entry->title }}</h1>

        @include('content::entries.fields', ['rows' => $entry->rendered()])

        @if ($type->has_archive)
            <p><a href="{{ $type->url() }}">← {{ $type->title }}</a></p>
        @endif
    </article>
@endsection
