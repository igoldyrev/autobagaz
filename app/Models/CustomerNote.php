<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerNote extends Model
{
    protected $fillable = ['author_id', 'author_name', 'body'];

    public function canEdit(User $user): bool
    {
        return $this->author_id === $user->id || $user->isSuperAdmin();
    }
}
