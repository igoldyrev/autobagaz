<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait SearchesRequestContacts
{
    public function scopeContactSearch(Builder $query, ?string $search): Builder
    {
        $search = trim($search ?? '');
        if ($search === '') {
            return $query;
        }

        $number = preg_replace('/^№\s*/u', '', $search);
        $phone = preg_replace('/[^0-9]/', '', $search);
        if (strlen($phone) === 11 && in_array($phone[0], ['7', '8'], true)) {
            $phone = substr($phone, 1);
        }
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

        return $query->where(function (Builder $query) use ($number, $phone, $pattern): void {
            $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
            if (ctype_digit($number)) {
                $query->orWhere('id', (int) $number);
            }
            if ($phone !== '') {
                $query->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '+', ''), '-', ''), '(', ''), ')', '') LIKE ?", ['%'.$phone.'%']);
            }
        });
    }
}
