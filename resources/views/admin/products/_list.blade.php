<form class="toolbar product-filters" method="GET">
    <label class="visually-hidden" for="search">Поиск товара</label>
    <input id="search" name="search" type="search" value="{{ request('search') }}" placeholder="Название товара">
    <select name="status" aria-label="Статус публикации">
        <option value="">Все статусы</option>
        <option value="active" @selected(request('status') === 'active')>Опубликованные</option>
        <option value="hidden" @selected(request('status') === 'hidden')>Скрытые</option>
    </select>
    @if ($section === 'roof-racks')
        <select name="quality" aria-label="Качество применяемости">
            <option value="">Все товары</option>
            <option value="without_fitments" @selected(request('quality') === 'without_fitments')>Без применяемости</option>
        </select>
    @endif
    <button class="button button--secondary" type="submit">Применить</button>
    @if (request()->anyFilled(['search', 'status', 'quality']))
        <a class="text-link" href="{{ route('admin.products.'.$section.'.index') }}">Сбросить</a>
    @endif
    <span class="table-secondary">Найдено: {{ $products->total() }}</span>
</form>

<div class="table-wrap product-table-wrap">
    <table class="admin-table product-table">
        <thead>
            <tr>
                <th>Товар</th><th>Цена</th><th>Остаток</th>
                <th>{{ $section === 'roof-racks' ? 'Привязки' : 'Характеристики' }}</th>
                <th>Статус</th><th><span class="visually-hidden">Действия</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($products as $product)
                @php($editUrl = route('admin.products.'.$section.'.edit', $product))
                <tr>
                    <td>
                        <a class="entity-title" href="{{ $editUrl }}">
                            @if ($product->images->first())
                                <img src="{{ asset($product->images->first()->path) }}" alt="" width="48" height="48" loading="lazy">
                            @else
                                <span class="entity-title__placeholder" aria-hidden="true">{{ mb_substr($product->name, 0, 1) }}</span>
                            @endif
                            <strong>{{ $product->name }}</strong>
                        </a>
                    </td>
                    <td class="product-price" data-label="Цена">{{ number_format((float) $product->price, 0, ',', ' ') }} ₽</td>
                    <td data-label="Остаток">
                        <span @class(['product-stock', 'product-stock--empty' => $product->stock <= 0])>{{ $product->stock }} шт.</span>
                    </td>
                    <td class="product-specs">
                        @switch($section)
                            @case('roof-racks')
                                Категорий: {{ $product->categories_count }}<br>Групп применяемости: {{ $product->fitments_count }}
                                @break
                            @case('auto-boxes')
                                {{ $product->autoBox->manufacturer?->name ?: '—' }}<br>
                                Объём: {{ filled($product->autoBox->volume_l) ? rtrim(rtrim(number_format((float) $product->autoBox->volume_l, 1, ',', ''), '0'), ',').' л' : '—' }}
                                @break
                            @case('bike-racks')
                                {{ $product->bikeRack->manufacturer?->name ?: '—' }} · {{ $product->bikeRack->mounting_type ?: '—' }}<br>
                                Велосипедов: {{ $product->bikeRack->bike_capacity ?: '—' }}
                                @break
                            @case('ski-racks')
                                {{ $product->skiRack->manufacturer?->name ?: '—' }}<br>
                                Пар лыж: {{ $product->skiRack->ski_pairs_capacity ?: '—' }} · Сноубордов: {{ $product->skiRack->snowboard_capacity ?: '—' }}
                                @break
                        @endswitch
                    </td>
                    <td><span class="status {{ $product->is_active ? 'status--active' : 'status--inactive' }}">{{ $product->is_active ? 'Опубликован' : 'Скрыт' }}</span></td>
                    <td><a class="button button--secondary button--inline" href="{{ $editUrl }}">Изменить</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">Товары не найдены.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@include('admin.partials.pagination', ['paginator' => $products])
