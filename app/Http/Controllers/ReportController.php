<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksDocumentVisibility;
use App\Models\Document;
use App\Models\Report;
use App\Services\ReportWorkflow;
use App\Support\DownloadName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReportController extends Controller
{
    use ChecksDocumentVisibility;

    public function __construct(private ReportWorkflow $reports) {}

    public function askReport(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate([
            'requested_from_office_id' => ['nullable', 'integer'],
            'requested_from' => ['nullable', 'string', 'max:255'],
            'purpose' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->reports->requestReport(
            $document,
            $request->user(),
            isset($data['requested_from_office_id']) ? (int) $data['requested_from_office_id'] : null,
            $data['requested_from'] ?? null,
            $data['purpose'] ?? null
        );

        return $this->back($document, __('Report requested. The document cannot move on until the report arrives.'));
    }

    /** External report arrived. */
    public function receiveReport(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate($this->fileRules());

        $this->reports->receiveReport($document, $request->user(), $request->file('file'), $data['note'] ?? null);

        return $this->back($document, __('Report received.'));
    }

    /** The requested office submits its report. */
    public function submitReport(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate($this->fileRules());

        $this->reports->submitReport($document, $request->user(), $request->file('file'), $data['note'] ?? null);

        return $this->back($document, __('Report submitted. The requesting office will review it.'));
    }

    public function acceptReport(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        $this->reports->acceptReport($document, $request->user(), $data['note'] ?? null);

        return $this->back($document, __('Report accepted.'));
    }

    public function returnReport(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate(['return_remark' => ['required', 'string', 'min:3', 'max:2000']]);

        $this->reports->returnReport($document, $request->user(), $data['return_remark']);

        return $this->back($document, __('Report sent back to the office.'));
    }

    public function cancelReport(Request $request, Document $document)
    {
        $this->ensureVisible($request, $document);

        $data = $request->validate(['cancel_remark' => ['required', 'string', 'min:3', 'max:2000']]);

        $this->reports->cancelReport($document, $request->user(), $data['cancel_remark']);

        return $this->back($document, __('Report request cancelled.'));
    }

    public function download(Request $request, Report $report)
    {
        $this->ensureVisible($request, $report->document);

        // The accepted file, or the file the office submitted (still under review).
        $path = $report->file_path ?: $report->submitted_file_path;

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download(
            $path,
            DownloadName::forReport($report, $report->document, pathinfo($path, PATHINFO_EXTENSION))
        );
    }

    private function fileRules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(config('tracking.max_upload_mb') * 1024)],
        ];
    }

    private function back(Document $document, string $message)
    {
        return redirect()->route('documents.show', $document)->with('status', $message);
    }
}
