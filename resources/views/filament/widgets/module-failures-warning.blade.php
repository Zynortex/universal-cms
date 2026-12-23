<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger" heading="Не удалось загрузить модули">
        <p>Сайт работает без них. Подробности записаны в лог. Обновите модуль или отключите его в разделе «Модули».</p>

        <ul>
            @foreach ($failures as $title => $reason)
                <li><strong>{{ $title }}:</strong> {{ $reason }}</li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
