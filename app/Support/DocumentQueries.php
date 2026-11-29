<?php

namespace App\Support;

use App\Models\Document;
use Closure;
use Illuminate\Database\Eloquent\Builder;

class DocumentQueries
{
    /** Actions that move a document from one office to another. */
    public const TRANSFERS = ['register', 'forward', 'return'];

    /** The latest transfer was sent but has not been received yet. */
    private static function unreceived(): Closure
    {
        return function ($q) {
            $q->selectRaw('1')
                ->from('movements as m')
                ->whereColumn('m.document_id', 'documents.id')
                ->whereNull('m.received_at')
                ->whereIn('m.action', ['forward', 'return'])
                ->whereRaw("m.id = (select max(id) from movements where document_id = documents.id and action in ('register','forward','return'))");
        };
    }

    /** Documents sent to this office that it has not received yet. */
    public static function pendingReceive(int $officeId): Builder
    {
        return Document::query()
            ->where('current_office_id', $officeId)
            ->where('status', '!=', 'closed')
            ->whereExists(self::unreceived());
    }

    /** Documents held by this office (already received). */
    public static function held(int $officeId): Builder
    {
        return Document::query()
            ->where('current_office_id', $officeId)
            ->where('status', '!=', 'closed')
            ->whereNotExists(self::unreceived());
    }
}
