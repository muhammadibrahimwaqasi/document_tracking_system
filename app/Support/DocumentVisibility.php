<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DocumentVisibility
{
    /** Admin/DC see everything; others see only documents that passed through their office. */
    public static function apply(Builder $query, User $user): Builder
    {
        $office = $user->office;

        if ($user->role === 'admin' || $office?->type === 'dc') {
            return $query;
        }
        if (! $office) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($office, $user) {
            $q->where('current_office_id', $office->id)
                ->orWhereHas('movements', fn ($m) => $m->where('from_office_id', $office->id)
                    ->orWhere('to_office_id', $office->id));

            if ($user->role === 'ri_operator') {
                $q->orWhere('created_by', $user->id);
            }
        });
    }
}
