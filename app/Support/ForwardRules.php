<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who may forward to whom, and who may be asked for a report: change the rules here only.
 * The hierarchy is not final yet, so all rules live in one place.
 */
class ForwardRules
{
    /** Shared offices: each AC and each Mukhtiarkar exists once and is available to everyone. */
    public const SHARED_TYPES = ['ac', 'mukh'];

    /** Offices that can be asked for a report through the system. */
    public const REPORT_TYPES = ['branch', 'ac', 'mukh'];

    public static function targetsFor(Office $office, ?Document $document = null): Collection
    {
        $active = fn () => Office::query()->where('is_active', true)->where('id', '!=', $office->id);

        $targets = match ($office->type) {
            'ri' => $active()->where('type', 'dc')->get(),
            'dc' => $active()->whereIn('type', ['adc', 'acr', 'hq', ...self::SHARED_TYPES])->get(),
            'adc', 'acr', 'hq' => $active()
                ->where(fn ($q) => $q->where('parent_id', $office->id)->orWhereIn('type', ['dc', ...self::SHARED_TYPES]))
                ->get(),
            'branch' => $active()
                ->where(fn ($q) => $q->where('id', $office->parent_id)->orWhereIn('type', self::SHARED_TYPES))
                ->get(),
            default => collect(), // ac, mukh: return to sender only
        };

        // Return to sender: the office that sent the document here
        if ($document) {
            $prev = self::previousTransferTo($document, $office);
            if ($prev && $prev->from_office_id && (int) $prev->from_office_id !== (int) $office->id) {
                $sender = Office::where('is_active', true)->find($prev->from_office_id);
                if ($sender) {
                    $targets->push($sender);
                }
            }
        }

        return self::onlyWithUsers($targets->unique('id'))->sortBy('name')->values();
    }

    /** Offices this office may ask for a report through the system. */
    public static function reportTargetsFor(Office $office): Collection
    {
        $offices = Office::where('is_active', true)
            ->whereIn('type', self::REPORT_TYPES)
            ->where('id', '!=', $office->id)
            ->get();

        return self::onlyWithUsers($offices)->sortBy('name')->values();
    }

    /** Ids of offices that have at least one active user (documents sent elsewhere would get stuck). */
    public static function officeIdsWithUsers(): array
    {
        return User::where('is_active', true)->whereNotNull('office_id')->pluck('office_id')->unique()->all();
    }

    /** Heading used to group offices in drop-downs (translate with __() in views). */
    public static function groupLabel(Office $office): string
    {
        return match ($office->type) {
            'branch' => 'Branches',
            'ac' => 'Assistant Commissioners',
            'mukh' => 'Mukhtiarkars',
            default => 'Offices',
        };
    }

    public static function groupOrder(): array
    {
        return ['Offices', 'Branches', 'Assistant Commissioners', 'Mukhtiarkars'];
    }

    public static function previousTransferTo(Document $document, Office $office): ?Movement
    {
        return Movement::where('document_id', $document->id)
            ->where('to_office_id', $office->id)
            ->whereIn('action', DocumentQueries::TRANSFERS)
            ->orderByDesc('id')
            ->first();
    }

    public static function statusFor(Office $to): string
    {
        return match ($to->type) {
            'ri' => 'filed',
            'dc' => 'with_dc',
            'adc', 'acr', 'hq' => 'with_officer',
            'ac', 'mukh' => 'with_ac_mukh',
            default => 'with_branch',
        };
    }

    private static function onlyWithUsers(Collection $offices): Collection
    {
        $ids = self::officeIdsWithUsers();

        return $offices->filter(fn (Office $o) => in_array($o->id, $ids))->values();
    }
}
