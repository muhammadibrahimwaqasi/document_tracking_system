<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Document;
use App\Support\DocumentVisibility;
use Illuminate\Http\Request;

trait ChecksDocumentVisibility
{
    protected function ensureVisible(Request $request, Document $document): void
    {
        abort_unless(
            DocumentVisibility::apply(Document::query(), $request->user())->whereKey($document->id)->exists(),
            404
        );
    }
}
