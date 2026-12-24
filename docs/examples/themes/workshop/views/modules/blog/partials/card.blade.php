{{-- Replaces modules/blog/resources/views/partials/card.blade.php. Copy the template of the module here and change the copy. --}}
<article class="post">
    <time datetime="{{ $post->published_at->toDateString() }}">{{ cms_date($post->published_at, 'd.m.Y') }}</time>
    <div>
        <h2><a href="{{ $post->url() }}">{{ $post->title }}</a></h2>
        @if ($post->excerpt)
            <p>{{ $post->excerpt }}</p>
        @endif
    </div>
</article>
