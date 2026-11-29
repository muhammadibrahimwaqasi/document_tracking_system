<?php

namespace App\Http\Controllers;

use App\Services\ChunkedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Receives a scan in small parts (see ChunkedUpload). Used by the New document form. */
class UploadController extends Controller
{
    public function __construct(private ChunkedUpload $uploads) {}

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:1'],
        ]);

        $id = $this->uploads->start($request->user(), $data['name'], (int) $data['size']);

        return response()->json([
            'id' => $id,
            'url' => route('uploads.chunk', ['upload' => $id]),
            'chunk_size' => ChunkedUpload::chunkBytes(),
        ]);
    }

    public function chunk(Request $request, string $upload): JsonResponse
    {
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file'],
        ]);

        $received = $this->uploads->append($request->user(), $upload, (int) $data['index'], $request->file('chunk'));

        return response()->json(['received' => $received]);
    }
}
