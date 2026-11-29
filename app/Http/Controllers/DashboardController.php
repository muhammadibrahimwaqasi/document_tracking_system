<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Office;
use App\Models\User;
use App\Support\DocumentQueries;
use App\Support\DocumentVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private function titles(): array
    {
        return [
            'receive_pending' => __('Pending receipt'),
            'held' => __('With me'),
            'awaiting_report' => __('Awaiting report'),
            'report_tasks' => __('Reports to submit'),
            'report_review' => __('Reports to review'),
            'forwarded' => __('Sent onward'),
            'total' => __('Total received'),
            'office' => __('Held at office'),
        ];
    }

    public function __invoke(Request $request)
    {
        $user = $request->user();
        $oid = $user->office_id;
        $cards = [];

        if ($oid) {
            $cards = [
                'receive_pending' => DocumentQueries::pendingReceive($oid)->count(),
                'held' => DocumentQueries::held($oid)->count(),
                'awaiting_report' => Document::where('current_office_id', $oid)->where('awaiting_report', true)->count(),
                'report_tasks' => $this->reportsToSubmit($oid)->count(),
                'report_review' => $this->reportsToReview($oid)->count(),
                'forwarded' => $this->forwardedBy($oid)->count(),
                'total' => $this->reachedOffice($oid)->count(),
            ];
        }

        $isDc = $this->isDc($user);
        $hours = (int) config('tracking.receive_alert_hours', 24);
        $rows = $isDc ? $this->officeTable($hours) : collect();

        $recent = DocumentVisibility::apply(Document::query(), $user)->latest('id')->limit(8)->get();
        $offices = Office::pluck('name', 'id');

        return view('dashboard', compact('cards', 'isDc', 'rows', 'hours', 'recent', 'offices'));
    }

    public function list(Request $request, string $filter)
    {
        $titles = $this->titles();
        abort_unless(isset($titles[$filter]), 404);

        $user = $request->user();
        $oid = $user->office_id;

        if ($filter === 'office') {
            abort_unless($this->isDc($user), 403);
            $oid = (int) $request->query('office');
        }
        abort_unless($oid, 403);

        $query = match ($filter) {
            'receive_pending' => DocumentQueries::pendingReceive($oid),
            'held' => DocumentQueries::held($oid),
            'awaiting_report' => Document::where('current_office_id', $oid)->where('awaiting_report', true),
            'report_tasks' => $this->reportsToSubmit($oid),
            'report_review' => $this->reportsToReview($oid),
            'forwarded' => $this->forwardedBy($oid),
            'total' => $this->reachedOffice($oid),
            'office' => Document::where('current_office_id', $oid)->where('status', '!=', 'closed'),
        };

        return view('dashboard.list', [
            'documents' => $query->latest('id')->paginate(20)->withQueryString(),
            'title' => $titles[$filter],
            'offices' => Office::pluck('name', 'id'),
        ]);
    }

    private function isDc(User $user): bool
    {
        return $user->role === 'admin' || $user->office?->type === 'dc';
    }

    private function forwardedBy(int $oid)
    {
        return Document::whereHas('movements', fn ($m) => $m->where('from_office_id', $oid)
            ->whereIn('action', ['forward', 'return']));
    }

    private function reachedOffice(int $oid)
    {
        return Document::whereHas('movements', fn ($m) => $m->where('to_office_id', $oid)
            ->whereIn('action', DocumentQueries::TRANSFERS));
    }

    /** Documents where this office has been asked (through the system) for a report it has not submitted yet. */
    private function reportsToSubmit(int $oid)
    {
        return Document::where('status', '!=', 'closed')->whereExists(function ($q) use ($oid) {
            $q->selectRaw('1')->from('reports as r')
                ->whereColumn('r.document_id', 'documents.id')
                ->where('r.requested_from_office_id', $oid)
                ->whereNull('r.submitted_at')
                ->whereNull('r.received_at')
                ->whereNull('r.cancelled_at');
        });
    }

    /** Documents held by this office where a submitted report is waiting to be accepted or sent back. */
    private function reportsToReview(int $oid)
    {
        return Document::where('current_office_id', $oid)->where('status', '!=', 'closed')->whereExists(function ($q) use ($oid) {
            $q->selectRaw('1')->from('reports as r')
                ->whereColumn('r.document_id', 'documents.id')
                ->where('r.requested_by_office_id', $oid)
                ->whereNotNull('r.submitted_at')
                ->whereNull('r.received_at')
                ->whereNull('r.cancelled_at');
        });
    }

    /** For the DC: documents held per office, how many are pending receipt or overdue, and the oldest. */
    private function officeTable(int $hours)
    {
        $cutoff = now()->subHours($hours);

        return DB::table('documents as d')
            ->join('movements as m', function ($j) {
                $j->on('m.document_id', '=', 'd.id')
                    ->whereRaw("m.id = (select max(id) from movements where document_id = d.id and action in ('register','forward','return'))");
            })
            ->join('offices as o', 'o.id', '=', 'd.current_office_id')
            ->where('d.status', '!=', 'closed')
            ->groupBy('o.id', 'o.name')
            ->selectRaw(
                "o.id, o.name, count(*) as held, min(m.sent_at) as oldest_sent,
                 sum(case when m.received_at is null and m.action != 'register' then 1 else 0 end) as unreceived,
                 sum(case when m.received_at is null and m.action != 'register' and m.sent_at < ? then 1 else 0 end) as overdue",
                [$cutoff]
            )
            ->orderByDesc('held')
            ->get();
    }
}
