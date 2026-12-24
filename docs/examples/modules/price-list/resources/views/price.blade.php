<strong class="price">{{ __('price-list::texts.amount', ['price' => number_format((float) $item->price, fmod((float) $item->price, 1) ? 2 : 0, '.', ' ')]) }}</strong>
