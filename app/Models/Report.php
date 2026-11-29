<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $guarded = [];

    protected $casts = [
        'requested_at' => 'datetime',
        'received_at' => 'datetime',
        'submitted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function requestedFromOffice()
    {
        return $this->belongsTo(Office::class, 'requested_from_office_id');
    }

    public function requestedByOffice()
    {
        return $this->belongsTo(Office::class, 'requested_by_office_id');
    }

    /** Requested from an office inside the system (as opposed to someone outside). */
    public function isInternal(): bool
    {
        return $this->requested_from_office_id !== null;
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    /** Not yet accepted/received and not cancelled. */
    public function isOpen(): bool
    {
        return $this->received_at === null && $this->cancelled_at === null;
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('received_at')->whereNull('cancelled_at');
    }
}
