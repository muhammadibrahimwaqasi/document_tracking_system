<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Report;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Readable file names for downloads: "DC-2026-000008 - Land issue.pdf".
 * Files are stored on disk under random names; this name is used only when a file is sent to the browser.
 */
class DownloadName
{
    public static function forDocument(Document $document, string $extension, ?string $suffix = null): string
    {
        return self::build([$document->barcode_id, $document->subject, $suffix], $extension);
    }

    public static function forReport(Report $report, Document $document, string $extension): string
    {
        return self::build([$document->barcode_id, 'Report', $report->requested_from], $extension);
    }

    /** @param  array<int, string|null>  $parts */
    public static function build(array $parts, string $extension): string
    {
        $name = collect($parts)
            ->map(fn ($part) => self::clean((string) $part))
            ->filter()
            ->implode(' - ');

        $extension = preg_replace('/[^a-z0-9]/', '', strtolower($extension)) ?? '';

        return ($name !== '' ? $name : 'document').($extension !== '' ? '.'.$extension : '');
    }

    /** Only these file types are shown inside the page; everything else is download-only. */
    public static function previewMime(string $extension): ?string
    {
        return match (strtolower($extension)) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };
    }

    /** Content-Disposition value that is safe for any characters (ASCII fallback plus the real name). */
    public static function disposition(string $type, string $filename): string
    {
        $fallback = str_replace(['%', '"', '\\', '/'], '', Str::ascii($filename));

        return HeaderUtils::makeDisposition($type, $filename, $fallback !== '' ? $fallback : 'document');
    }

    private static function clean(string $text): string
    {
        $text = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $text) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return rtrim(mb_substr($text, 0, 80), ' .');
    }
}
