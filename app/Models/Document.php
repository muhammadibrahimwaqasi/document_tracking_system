<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Document extends Model
{
    public const STATUSES = ['registered', 'filed', 'with_dc', 'with_officer', 'with_branch', 'with_ac_mukh', 'closed'];

    protected $guarded = [];

    protected $casts = ['received_on' => 'date', 'awaiting_report' => 'boolean'];

    public function caseFile()
    {
        return $this->belongsTo(CaseFile::class);
    }

    public function currentOffice()
    {
        return $this->belongsTo(Office::class, 'current_office_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function movements()
    {
        return $this->hasMany(Movement::class)->orderBy('sent_at');
    }

    public function reports()
    {
        return $this->hasMany(Report::class);
    }

    /** Unique, permanent ID (e.g. DC-2026-000001). Duplicates cannot occur. */
    public static function nextBarcodeId(): string
    {
        return DB::transaction(function () {
            $year = (int) now()->format('Y');
            DB::table('barcode_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
            $row = DB::table('barcode_sequences')->where('year', $year)->lockForUpdate()->first();
            $next = $row->last_number + 1;
            DB::table('barcode_sequences')->where('year', $year)->update(['last_number' => $next]);

            return sprintf('DC-%d-%06d', $year, $next);
        });
    }
}
