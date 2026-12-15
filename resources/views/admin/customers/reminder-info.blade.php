<div class="customer-links">
    <span @class(['status', 'status--active' => $reminder->status === 'done', 'status--inactive' => $reminder->status === 'cancelled', 'customer-overdue' => $reminder->status === 'open' && $reminder->due_at->isPast()])>{{ $reminder->statusLabel() }}</span>
    <time datetime="{{ $reminder->due_at->toAtomString() }}">{{ $reminder->due_at->timezone(config('app.display_timezone'))->format('d.m.Y H:i') }}</time>
    <span>{{ $reminder->assignee?->name ?? 'Не назначен' }}</span>
</div>
