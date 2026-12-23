<article class="card">
    <div>
        <h2><a href="{{ $entry->url() }}">{{ $entry->title }}</a></h2>
        @if ($entry->meta_description)
            <p>{{ $entry->meta_description }}</p>
        @endif
    </div>
</article>
