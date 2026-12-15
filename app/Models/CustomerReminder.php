<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerReminder extends Model
{
    protected $fillable = ['task', 'assignee_id', 'due_at', 'author_name'];

    protected function casts(): array
    {
        return ['due_at' => 'immutable_datetime'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function scopeThroughToday(Builder $query): Builder
    {
        return $query->where('due_at', '<', now(config('app.display_timezone'))->addDay()->startOfDay()->utc());
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'done' => 'Выполнено',
            'cancelled' => 'Отменено',
            default => $this->due_at->isPast() ? 'Просрочено' : 'Запланировано',
        };
    }
}
