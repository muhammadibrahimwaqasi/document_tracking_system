<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Movement;
use App\Models\User;
use App\Support\DocumentQueries;
use App\Support\ForwardRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentWorkflow
{
    /** The latest movement that moved the document (register / forward / return). */
    public function lastTransfer(Document $doc): ?Movement
    {
        return Movement::where('document_id', $doc->id)
            ->whereIn('action', DocumentQueries::TRANSFERS)
            ->orderByDesc('id')
            ->first();
    }

    /** The movement waiting to be received (null if none). */
    public function pending(Document $doc): ?Movement
    {
        $m = $this->lastTransfer($doc);

        return ($m && $m->action !== 'register' && $m->received_at === null) ? $m : null;
    }

    public function holderHasReceived(Document $doc): bool
    {
        return $this->pending($doc) === null;
    }

    public function canReceive(User $user, Movement $m): bool
    {
        if ((int) $user->office_id === (int) $m->to_office_id) {
            return true;
        }

        // An admin may receive only on behalf of the DC office
        return $user->role === 'admin' && $m->to?->type === 'dc';
    }

    /** null = the document can be forwarded, otherwise the reason (message). */
    public function canForward(Document $doc, User $user): ?string
    {
        if (! $user->office_id) {
            return 'Your office is not set.';
        }
        if ((int) $doc->current_office_id !== (int) $user->office_id) {
            return 'The document is not currently with your office.';
        }
        if ($doc->status === 'closed') {
            return 'The document is already closed.';
        }
        if (! $this->holderHasReceived($doc)) {
            return 'Please receive the document first.';
        }
        if ($doc->awaiting_report) {
            return 'A report is pending, so the document cannot move forward until it is received.';
        }

        return null;
    }

    public function receive(Document $doc, User $user): Movement
    {
        return DB::transaction(function () use ($doc, $user) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $m = $this->pending($doc) ?? $this->fail('This document is not waiting to be received.');
            abort_unless($this->canReceive($user, $m), 403);

            $m->update(['received_at' => now(), 'received_by' => $user->id]);

            return $m;
        });
    }

    public function forward(Document $doc, User $user, int $toOfficeId, string $remark): Movement
    {
        return DB::transaction(function () use ($doc, $user, $toOfficeId, $remark) {
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->canForward($doc, $user)) {
                $this->fail($reason);
            }

            $target = ForwardRules::targetsFor($user->office, $doc)->firstWhere('id', $toOfficeId)
                ?? $this->fail('This office is not an allowed destination.');

            $prev = ForwardRules::previousTransferTo($doc, $user->office);
            $isReturn = $prev && (int) $prev->from_office_id === (int) $target->id;

            $m = Movement::create([
                'document_id' => $doc->id,
                'from_office_id' => $user->office_id,
                'to_office_id' => $target->id,
                'action' => $isReturn ? 'return' : 'forward',
                'remark' => $remark,
                'acted_by' => $user->id,
                'sent_at' => now(),
            ]);

            $doc->update([
                'current_office_id' => $target->id,
                'status' => ForwardRules::statusFor($target),
            ]);

            return $m;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['workflow' => $message]);
    }
}
