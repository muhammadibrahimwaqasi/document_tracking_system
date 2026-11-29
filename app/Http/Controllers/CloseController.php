<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksDocumentVisibility;
use App\Models\Document;
use App\Services\ReportWorkflow;
use Illuminate\Http\Request;

class CloseController extends Controller
{
    use ChecksDocumentVisibility;

    public function __construct(private ReportWorkflow $reports) {}

    public function __invoke(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate(['close_remark' => ['required', 'string', 'min:3', 'max:2000']]);

        $this->reports->close($document, $request->user(), $data['close_remark']);

        return redirect()->route('documents.show', $document)->with('status', 'Document closed.');
    }
}
