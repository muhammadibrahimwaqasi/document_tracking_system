<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Movement extends Model
{
    protected $guarded = [];

    protected $casts = ['sent_at' => 'datetime', 'received_at' => 'datetime'];

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function from()
    {
        return $this->belongsTo(Office::class, 'from_office_id');
    }

    public function to()
    {
        return $this->belongsTo(Office::class, 'to_office_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'acted_by');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
