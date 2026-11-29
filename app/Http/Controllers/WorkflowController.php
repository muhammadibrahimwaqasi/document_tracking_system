<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentWorkflow;
use App\Support\DocumentVisibility;
use Illuminate\Http\Request;

class WorkflowController extends Controller
{
    public function __construct(private DocumentWorkflow $workflow) {}

    public function receive(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);
        $this->workflow->receive($document, $request->user());

        return redirect()->route('documents.show', $document)->with('status', 'Document received.');
    }

    public function forward(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate([
            'to_office_id' => ['required', 'integer'],
            'remark' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $this->workflow->forward($document, $request->user(), (int) $data['to_office_id'], $data['remark']);

        return redirect()->route('documents.show', $document)->with('status', 'Document forwarded.');
    }

    private function ensureVisible(Request $request, Document $document): void
    {
        abort_unless(
            DocumentVisibility::apply(Document::query(), $request->user())->whereKey($document->id)->exists(),
            404
        );
    }
}
