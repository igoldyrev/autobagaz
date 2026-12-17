@extends('layouts.admin')

@section('title', $callbackRequest->typeLabel())

@section('body')
    <div class="admin-shell">
        @include('admin.partials.header')
        <main class="admin-content">
            @include('admin.partials.flash')
            <div class="page-heading"><div><p class="eyebrow">{{ $callbackRequest->typeLabel() }} №{{ $callbackRequest->id }}</p><h1>{{ $callbackRequest->name }}</h1><p class="admin-content__lead">{{ $callbackRequest->created_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</p></div></div>
            <div class="order-page-meta">
                @include('admin.partials.archive-actions', ['section' => 'admin.callback-requests', 'record' => $callbackRequest])
                <a class="button button--secondary button--inline" href="{{ route($callbackRequest->archived_at ? 'admin.callback-requests.archive' : 'admin.callback-requests.index') }}">{{ $callbackRequest->archived_at ? '← К архиву' : '← К списку заявок' }}</a>
            </div>
            @include('admin.callback-requests._help')
            @if ($callbackRequest->anonymized_at)
                <p class="admin-content__lead">Контактные данные удалены {{ $callbackRequest->anonymized_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}.</p>
            @endif
            @unless ($callbackRequest->anonymized_at)
                @include('admin.partials.processing-panel', ['record' => $callbackRequest, 'assigneeExpanded' => true, 'updateUrl' => route('admin.callback-requests.update', $callbackRequest)])
            @endunless
            <section class="admin-card order-details">
                <h2>Клиент</h2>
                <p>{{ $callbackRequest->name }}</p>
                @if ($callbackRequest->phone)<p><a class="text-link" href="tel:{{ $callbackRequest->phone }}">{{ App\Support\CustomerPhone::display($callbackRequest->phone) }}</a></p>@endif
                @include('admin.partials.customer-link', ['record' => $callbackRequest, 'compact' => false])
            </section>
            @unless ($callbackRequest->anonymized_at)
                <section class="admin-card order-details">
                    <h2>{{ $callbackRequest->typeLabel() }}</h2>
                    @if ($callbackRequest->source)
                        <p>Источник — {{ App\Models\CallbackRequest::SOURCES[$callbackRequest->source] }}</p>
                    @endif
                    @if ($callbackRequest->request_type === 'vehicle_selection')
                        <p>{{ $callbackRequest->vehicleLabel() }} @if ($details = $callbackRequest->vehicleDetailsLabel()) · {{ $details }} @endif</p>
                        <p>Оборудование — {{ App\Models\CallbackRequest::EQUIPMENT[$callbackRequest->equipment_type] }}</p>
                        @if ($callbackRequest->customer_id)
                            <p>Перед сохранением подтвердите автомобиль с клиентом. Запись в карточке не удаляется при очистке заявки.</p>
                            @include('admin.customers.editor', [
                                'contact' => $callbackRequest, 'section' => 'vehicles', 'entry' => null,
                                'prefill' => $callbackRequest, 'title' => 'Добавить автомобиль клиенту',
                            ])
                        @endif
                        @if ($callbackRequest->comment)<p>{{ $callbackRequest->comment }}</p>@endif
                    @endif
                </section>
                @include('admin.partials.personal-data-consent', ['record' => $callbackRequest])
            @endunless
            @include('admin.partials.processing-history')
        </main>
    </div>
@endsection
