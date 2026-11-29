<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Support\DocumentVisibility;
use Illuminate\Http\Request;

/**
 * Public tracking page (QR scan). Limited status only: no subject, source,
 * remark or file. Logged-in staff who may view the document are
 * redirected straight to the full page.
 */
class TrackController extends Controller
{
    private const STAGES = [
        'registered' => 'Registered at the R&I Branch',
        'filed' => 'Registered at the R&I Branch',
        'with_dc' => 'With the DC Office',
        'with_officer' => 'Under process with an officer',
        'with_branch' => 'Under process with the concerned branch',
        'with_ac_mukh' => 'Under process with an AC / Mukhtiarkar office',
        'closed' => 'Completed (closed)',
    ];

    /** Public lookup form: enter an ID or a full tracking link. */
    public function index(Request $request)
    {
        $code = trim((string) $request->query('id', ''));

        if ($code === '') {
            return view('track.index', ['error' => null, 'old' => '']);
        }

        $id = preg_replace('/[^A-Z0-9\-]/', '', ScanController::extractId(mb_substr($code, 0, 300)));

        if ($id === '') {
            return view('track.index', ['error' => __('Please enter a valid document ID.'), 'old' => $code]);
        }

        return redirect()->route('track.show', ['barcode' => $id]);
    }

    public function show(Request $request, string $barcode)
    {
        $id = ScanController::extractId($barcode);
        $document = Document::where('barcode_id', $id)->first();

        if ($document && $request->user()) {
            $visible = DocumentVisibility::apply(Document::query(), $request->user())
                ->whereKey($document->id)
                ->exists();

            if ($visible) {
                return redirect()->route('documents.show', $document);
            }
        }

        return response()->view('track.show', [
            'barcode' => $id,
            'document' => $document,
            'stage' => $document ? (self::STAGES[$document->status] ?? 'Under process') : null,
        ], $document ? 200 : 404);
    }
}
