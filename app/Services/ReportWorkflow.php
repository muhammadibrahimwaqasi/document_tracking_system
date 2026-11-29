<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Report;
use App\Models\User;
use App\Support\ForwardRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Requesting, receiving and reviewing reports, and closing a document.
 *
 * A report can be requested from:
 *  - an office inside the system (branch, AC, Mukhtiarkar): that office submits it through the
 *    system and the requesting office must accept it before the document can move on, or
 *  - someone outside the system: the holder records it as received when it arrives.
 *
 * While a report is open the document stays with the requesting office (awaiting_report = true)
 * and DocumentWorkflow::forward will not move it onward.
 */
class ReportWorkflow
{
    public function __construct(private DocumentWorkflow $workflow) {}

    /** The report currently open on this document, if any. */
    public function openReport(Document $doc): ?Report
    {
        return Report::where('document_id', $doc->id)->open()->orderByDesc('id')->first();
    }

    /** null = this office may act on the document, otherwise the reason. */
    public function holdingBlock(Document $doc, User $user): ?string
    {
        if (! $user->office_id) {
            return __('Your office is not set.');
        }
        if ((int) $doc->current_office_id !== (int) $user->office_id) {
            return __('The document is not with your office right now.');
        }
        if ($doc->status === 'closed') {
            return __('The document is already closed.');
        }
        if (! $this->workflow->holderHasReceived($doc)) {
            return __('Please receive the document first.');
        }

        return null;
    }

    public function canRequestReport(Document $doc, User $user): ?string
    {
        if ($reason = $this->holdingBlock($doc, $user)) {
            return $reason;
        }
        if ($user->office?->type === 'ri') {
            return __('The R&I branch cannot request reports.');
        }
        if ($doc->awaiting_report) {
            return __('A report has already been requested.');
        }

        return null;
    }

    /** A report from someone outside the system: the holder records its arrival. */
    public function canReceiveReport(Document $doc, User $user): ?string
    {
        if ($reason = $this->holdingBlock($doc, $user)) {
            return $reason;
        }
        $report = $this->openReport($doc);
        if (! $doc->awaiting_report || ! $report) {
            return __('No report is pending on this document.');
        }
        if ($report->isInternal()) {
            return __('This report is being requested through the system. Wait for the office to submit it, then accept it.');
        }

        return null;
    }

    /** Accepting or sending back a report that an office submitted through the system. */
    public function canAcceptReport(Document $doc, User $user): ?string
    {
        if ($reason = $this->holdingBlock($doc, $user)) {
            return $reason;
        }
        $report = $this->openReport($doc);
        if (! $report || ! $report->isInternal() || ! $report->isSubmitted()) {
            return __('No submitted report is waiting for acceptance.');
        }

        return null;
    }

    public function canCancelReport(Document $doc, User $user): ?string
    {
        if ($reason = $this->holdingBlock($doc, $user)) {
            return $reason;
        }
        if (! $doc->awaiting_report || ! $this->openReport($doc)) {
            return __('No report is pending on this document.');
        }

        return null;
    }

    /** The office the report was requested from may submit it (once, until it is sent back). */
    public function canSubmitReport(Document $doc, User $user): ?string
    {
        $none = __('Your office has no pending report request on this document.');

        if (! $user->office_id || $doc->status === 'closed') {
            return $none;
        }
        $report = $this->openReport($doc);
        if (! $report
            || ! $report->isInternal()
            || $report->isSubmitted()
            || (int) $report->requested_from_office_id !== (int) $user->office_id) {
            return $none;
        }

        return null;
    }

    public function canClose(Document $doc, User $user): ?string
    {
        if ($reason = $this->holdingBlock($doc, $user)) {
            return $reason;
        }
        if ($doc->awaiting_report) {
            return __('A report is awaited. Accept or cancel the request first.');
        }

        return null;
    }

    /**
     * @param  int|null  $officeId  an office inside the system (takes priority), or null
     * @param  string|null  $from  free-text name when the report is requested from outside the system
     */
    public function requestReport(Document $doc, User $user, ?int $officeId, ?string $from, ?string $purpose): Report
    {
        return DB::transaction(function () use ($doc, $user, $officeId, $from, $purpose) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canRequestReport($doc, $user)) {
                $this->fail($reason);
            }

            $target = null;
            if ($officeId) {
                $target = ForwardRules::reportTargetsFor($user->office)->firstWhere('id', $officeId)
                    ?? $this->fail(__('This office cannot be asked for a report.'));
                $from = $target->name;
            } else {
                $from = trim((string) $from);
                if ($from === '') {
                    $this->fail(__('Please say whom the report is requested from.'));
                }
            }

            $report = Report::create([
                'document_id' => $doc->id,
                'requested_by_office_id' => $user->office_id,
                'requested_by' => $user->id,
                'requested_from' => $from,
                'requested_from_office_id' => $target?->id,
                'purpose' => $purpose,
                'requested_at' => now(),
            ]);

            // For an internal request the target office is recorded as the recipient, which also
            // lets that office see the document.
            Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => $target?->id,
                'action' => 'report_request',
                'remark' => trim($from.($purpose ? ' - '.$purpose : '')),
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            $doc->update(['awaiting_report' => true]);

            return $report;
        });
    }

    /** External report arrived: the holder records it as received. */
    public function receiveReport(Document $doc, User $user, ?UploadedFile $file, ?string $note): Report
    {
        return DB::transaction(function () use ($doc, $user, $file, $note) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canReceiveReport($doc, $user)) {
                $this->fail($reason);
            }

            $report = $this->openReport($doc) ?? $this->fail(__('No open report request was found.'));

            $report->update([
                'received_at' => now(),
                'received_by' => $user->id,
                'received_note' => $note,
                'file_path' => $file?->store('reports', 'local'),
            ]);

            Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => null,
                'action' => 'report_received',
                'remark' => $note,
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            $doc->update(['awaiting_report' => false]);

            return $report->fresh();
        });
    }

    /** The requested office submits its report through the system. */
    public function submitReport(Document $doc, User $user, ?UploadedFile $file, ?string $note): Report
    {
        return DB::transaction(function () use ($doc, $user, $file, $note) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canSubmitReport($doc, $user)) {
                $this->fail($reason);
            }
            if (! $file && trim((string) $note) === '') {
                $this->fail(__('Please attach a file or write a note.'));
            }

            $report = $this->openReport($doc) ?? $this->fail(__('No open report request was found.'));

            $report->update([
                'submitted_at' => now(),
                'submitted_by' => $user->id,
                'submitted_note' => $note,
                'submitted_file_path' => $file?->store('reports', 'local'),
            ]);

            Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => $report->requested_by_office_id,
                'action' => 'report_submitted',
                'remark' => $note,
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            return $report->fresh();
        });
    }

    /** The requesting office accepts the submitted report; only now is the document unlocked. */
    public function acceptReport(Document $doc, User $user, ?string $note): Report
    {
        return DB::transaction(function () use ($doc, $user, $note) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canAcceptReport($doc, $user)) {
                $this->fail($reason);
            }

            $report = $this->openReport($doc) ?? $this->fail(__('No open report request was found.'));

            $report->update([
                'received_at' => now(),
                'received_by' => $user->id,
                'received_note' => $note,
                'file_path' => $report->submitted_file_path,
            ]);

            Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => null,
                'action' => 'report_received',
                'remark' => $note,
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            $doc->update(['awaiting_report' => false]);

            return $report->fresh();
        });
    }

    /** The requesting office sends the report back for correction; the document stays locked. */
    public function returnReport(Document $doc, User $user, string $remark): Report
    {
        return DB::transaction(function () use ($doc, $user, $remark) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canAcceptReport($doc, $user)) {
                $this->fail($reason);
            }

            $report = $this->openReport($doc) ?? $this->fail(__('No open report request was found.'));

            // The submitted file stays on disk; the office submits again.
            $report->update([
                'submitted_at' => null,
                'submitted_by' => null,
                'submitted_note' => null,
                'submitted_file_path' => null,
            ]);

            Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => $report->requested_from_office_id,
                'action' => 'report_returned',
                'remark' => $remark,
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            return $report->fresh();
        });
    }

    /** The holder withdraws the report request (for example, it was made by mistake). */
    public function cancelReport(Document $doc, User $user, string $remark): Report
    {
        return DB::transaction(function () use ($doc, $user, $remark) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canCancelReport($doc, $user)) {
                $this->fail($reason);
            }

            $report = $this->openReport($doc) ?? $this->fail(__('No open report request was found.'));

            $report->update(['cancelled_at' => now(), 'cancelled_by' => $user->id]);

            Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => $report->requested_from_office_id,
                'action' => 'report_cancelled',
                'remark' => $remark,
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            $doc->update(['awaiting_report' => false]);

            return $report->fresh();
        });
    }

    public function close(Document $doc, User $user, string $remark): Movement
    {
        return DB::transaction(function () use ($doc, $user, $remark) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canClose($doc, $user)) {
                $this->fail($reason);
            }

            $m = Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => null,
                'action' => 'close',
                'remark' => $remark,
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            $doc->update(['status' => 'closed', 'awaiting_report' => false]);

            return $m;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['workflow' => $message]);
    }
}
