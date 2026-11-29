<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaseFile extends Model
{
    protected $guarded = [];

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    public function concernOffice()
    {
        return $this->belongsTo(Office::class, 'concern_office_id');
    }
}
