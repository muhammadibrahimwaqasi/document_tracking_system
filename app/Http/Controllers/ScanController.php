<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Support\DocumentVisibility;
use Illuminate\Http\Request;

class ScanController extends Controller
{
    public function index()
    {
        return view('scan.index');
    }

    public function lookup(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:300']]);
        $id = self::extractId($data['code']);

        $document = DocumentVisibility::apply(Document::query(), $request->user())
            ->where('barcode_id', $id)
            ->first();

        if (! $document) {
            return back()->withInput()->withErrors(['code' => 'Document not found, or you do not have permission to view it.']);
        }

        return redirect()->route('documents.show', $document);
    }

    /** Extracts the ID from either a raw ID or a full /track/{id} URL. */
    public static function extractId(string $code): string
    {
        $code = trim($code);

        if (preg_match('#/track/([A-Za-z0-9\-]+)#', $code, $m)) {
            return strtoupper($m[1]);
        }

        return strtoupper($code);
    }
}
