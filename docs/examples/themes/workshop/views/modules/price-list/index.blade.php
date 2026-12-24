{{--
    The same works for modules of other people: the example module "price-list" prints cards,
    and this theme prints a table. When the module is not installed, the file is simply not used.
--}}
@extends('theme::layouts.app')

@section('title', __('price-list::texts.title'))

@section('content')
    <section class="content">
        <h1>{{ __('price-list::texts.title') }}</h1>

        @if ($items->isEmpty())
            <p>{{ __('price-list::texts.empty') }}</p>
        @else
            <table class="prices">
                <thead>
                    <tr><th scope="col">{{ __('theme-workshop::site.service') }}</th><th scope="col">{{ __('theme-workshop::site.price') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr id="{{ $item->code }}">
                            <td>{{ $item->title }}<div class="prose">{!! $item->note !!}</div></td>
                            <td>@include('price-list::price')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
