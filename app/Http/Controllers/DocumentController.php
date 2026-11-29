<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksDocumentVisibility;
use App\Http\Requests\StoreDocumentRequest;
use App\Models\CaseFile;
use App\Models\Document;
use App\Models\Movement;
use App\Models\Office;
use App\Services\ChunkedUpload;
use App\Services\DocumentQrCopy;
use App\Services\QrStamper;
use App\Support\DocumentVisibility;
use App\Support\DownloadName;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

class DocumentController extends Controller
{
    use ChecksDocumentVisibility;

    public function index(Request $request): View
    {
        $documents = DocumentVisibility::apply(Document::query(), $request->user())
            ->with(['caseFile', 'currentOffice', 'creator'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();

                $query->where(function ($query) use ($search): void {
                    $query->where('barcode_id', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%")
                        ->orWhere('source', 'like', "%{$search}%")
                        ->orWhereHas('caseFile', fn ($query) => $query->where('file_no', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('office'), fn ($query) => $query->where('current_office_id', $request->integer('office')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('documents.index', [
            'documents' => $documents,
            'statuses' => Document::STATUSES,
            'offices' => Office::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return view('documents.create', [
            'caseFiles' => CaseFile::with('concernOffice')->orderBy('file_no')->get(),
            'offices' => Office::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(StoreDocumentRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        $riOffice = Office::where('type', 'ri')->first() ?? $request->user()->office;

        if (! $riOffice) {
            abort(422, 'No R&I office is configured.');
        }

        // A scan arrives either in parts (upload_id, used by the form) or as a normal file field.
        $scanPath = ! empty($data['upload_id'])
            ? app(ChunkedUpload::class)->finish($request->user(), $data['upload_id'])
            : $request->file('scan')?->store('scans', 'local');

        try {
            $document = DB::transaction(function () use ($request, $data, $riOffice, $scanPath): Document {
                $caseFileId = $data['case_file_id'] ?? null;

                if (! empty($data['new_case_file_file_no'])) {
                    $caseFile = CaseFile::create([
                        'file_no' => $data['new_case_file_file_no'],
                        'subject' => $data['new_case_file_subject'],
                        'concern_office_id' => $data['new_case_file_concern_office_id'] ?? null,
                    ]);

                    $caseFileId = $caseFile->id;
                }

                $document = Document::create([
                    'barcode_id' => Document::nextBarcodeId(),
                    'direction' => 'inward',
                    'subject' => $data['subject'],
                    'source' => $data['source'],
                    'description' => $data['description'] ?? null,
                    'received_on' => $data['received_on'],
                    'case_file_id' => $caseFileId,
                    'scan_path' => $scanPath,
                    'stamp_position' => $data['qr_position'] ?? 'top-band',
                    'stamp_status' => $scanPath ? 'pending' : 'none',
                    'status' => 'filed',
                    'current_office_id' => $riOffice->id,
                    'created_by' => $request->user()->id,
                ]);

                Movement::create([
                    'document_id' => $document->id,
                    'from_office_id' => null,
                    'to_office_id' => $riOffice->id,
                    'action' => 'register',
                    'remark' => 'Document registered at R&I.',
                    'acted_by' => $request->user()->id,
                    'sent_at' => now(),
                    'received_at' => now(),
                    'received_by' => $request->user()->id,
                ]);

                return $document;
            });
        } catch (Throwable $exception) {
            if ($scanPath) {
                Storage::disk('local')->delete($scanPath);
            }

            throw $exception;
        }

        $message = __('Document registered.');

        if ($document->scan_path) {
            $document = app(DocumentQrCopy::class)->stamp($document);

            $message .= match ($document->stamp_status) {
                'ready' => ' '.__('The QR code was added to the scan.'),
                'failed' => ' '.__('The QR code could not be added to the scan; the original file is kept.'),
                default => '',
            };
        }

        // The form uploads in the background to show progress; it then asks where to go.
        if ($request->expectsJson()) {
            session()->flash('status', $message);

            return response()->json(['redirect' => route('documents.show', $document)]);
        }

        return redirect()->route('documents.show', $document)->with('status', $message);
    }

    public function show(Request $request, Document $document): View
    {
        $this->ensureVisible($request, $document);

        $document->load([
            'caseFile.concernOffice',
            'currentOffice',
            'creator',
            'movements.from',
            'movements.to',
            'movements.actor',
            'movements.receiver',
        ]);

        return view('documents.show', compact('document'));
    }

    public function scan(Request $request, Document $document): HttpResponse
    {
        $this->ensureVisible($request, $document);

        [$path, $suffix] = $this->servedScan($document, $request->boolean('original'));

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download(
            $path,
            DownloadName::forDocument($document, pathinfo($path, PATHINFO_EXTENSION), $suffix)
        );
    }

    /** Shows the scan inside the page (PDF, JPG, PNG). Same access rules as the download. */
    public function preview(Request $request, Document $document): HttpResponse
    {
        $this->ensureVisible($request, $document);

        [$path, $suffix] = $this->servedScan($document, $request->boolean('original'));

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = DownloadName::previewMime($extension);
        abort_if($mime === null, 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'Content-Disposition' => DownloadName::disposition('inline', DownloadName::forDocument($document, $extension, $suffix)),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /** (Re)creates the QR copy of the scan with the chosen position. Only R&I and the administrator. */
    public function restamp(Request $request, Document $document, DocumentQrCopy $qrCopy): RedirectResponse
    {
        $this->ensureVisible($request, $document);
        abort_unless($request->user()->hasRole('ri_operator', 'admin'), 403);
        abort_unless($document->scan_path, 404);

        $data = $request->validate(['qr_position' => ['required', Rule::in(QrStamper::POSITIONS)]]);

        $document = $qrCopy->stamp($document, $data['qr_position']);

        if ($document->stamp_status === 'ready') {
            Movement::create([
                'document_id' => $document->id,
                'from_office_id' => $request->user()->office_id,
                'to_office_id' => null,
                'action' => 'qr_restamped',
                'remark' => 'QR position: '.QrStamper::label($data['qr_position']),
                'acted_by' => $request->user()->id,
                'sent_at' => now(),
            ]);
        }

        return redirect()->route('documents.show', $document)
            ->with('tab', 'attachments')
            ->with('status', $document->stamp_status === 'ready' ? __('QR copy updated.') : __('The QR copy could not be created.'));
    }

    /**
     * Which stored file is sent: the QR copy when it exists, otherwise the original.
     * "?original=1" always gives the original.
     *
     * @return array{0: string|null, 1: string|null} [relative path, file-name suffix]
     */
    private function servedScan(Document $document, bool $original): array
    {
        $hasQrCopy = $document->stamp_status === 'ready'
            && $document->stamped_path
            && Storage::disk('local')->exists($document->stamped_path);

        if ($hasQrCopy && ! $original) {
            return [$document->stamped_path, null];
        }

        return [$document->scan_path, $hasQrCopy ? 'original' : null];
    }

    public function qr(Request $request, Document $document): HttpResponse
    {
        $this->ensureVisible($request, $document);

        $renderer = new ImageRenderer(new RendererStyle(320, 2), new SvgImageBackEnd);
        $writer = new Writer($renderer);

        $svg = $writer->writeString(route('track.show', ['barcode' => $document->barcode_id]));

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="'.$document->barcode_id.'.svg"',
        ]);
    }

    public function label(Request $request, Document $document): View
    {
        $this->ensureVisible($request, $document);

        return view('documents.label', compact('document'));
    }
}
