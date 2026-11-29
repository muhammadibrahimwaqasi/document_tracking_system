<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates (or recreates) the copy of a document's scan that carries the QR code.
 * The original scan is never changed. Status is kept on the document:
 * none, pending, ready, failed, unsupported.
 */
class DocumentQrCopy
{
    public function __construct(private QrStamper $stamper, private PdfQrStamper $pdfStamper) {}

    public function stamp(Document $document, ?string $position = null): Document
    {
        $position = $position ?: ($document->stamp_position ?: 'top-band');
        $disk = Storage::disk('local');

        if (! $document->scan_path || ! $disk->exists($document->scan_path)) {
            $document->update(['stamp_status' => 'none', 'stamp_error' => null]);

            return $document;
        }

        $extension = strtolower(pathinfo($document->scan_path, PATHINFO_EXTENSION));

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
            $document->update(['stamp_status' => 'unsupported', 'stamp_position' => $position, 'stamp_error' => null]);

            return $document;
        }

        try {
            $disk->makeDirectory('stamped');
            $relative = 'stamped/'.Str::uuid().'.'.$extension;

            if ($extension === 'pdf') {
                // Only the first page gets the QR code; the other pages are copied unchanged.
                $this->pdfStamper->stampPdf($disk->path($document->scan_path), $disk->path($relative), $document->barcode_id, $position);
            } else {
                $this->stamper->stampImage($disk->path($document->scan_path), $disk->path($relative), $document->barcode_id, $position);
            }

            $previous = $document->stamped_path;

            $document->update([
                'stamped_path' => $relative,
                'stamp_status' => 'ready',
                'stamp_position' => $position,
                'stamp_error' => null,
            ]);

            if ($previous && $previous !== $relative) {
                $disk->delete($previous);
            }
        } catch (Throwable $e) {
            report($e);

            $document->update([
                'stamp_status' => 'failed',
                'stamp_position' => $position,
                'stamp_error' => Str::limit($e->getMessage(), 200, ''),
            ]);
        }

        return $document->refresh();
    }
}
