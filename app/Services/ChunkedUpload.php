<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Receives a large scan in small parts, so that slow links, tunnels and web-server limits
 * do not break the upload. The parts are joined on disk (never in memory).
 *
 *   start()  -> an upload id
 *   append() -> one part at a time, in order (a repeated part is ignored, so retries are safe)
 *   finish() -> checks the file and moves it to the scans folder
 */
class ChunkedUpload
{
    private const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    private const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public static function chunkBytes(): int
    {
        return max(1, (int) config('tracking.upload_chunk_mb', 8)) * 1048576;
    }

    public function start(User $user, string $name, int $size): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (! in_array($extension, self::EXTENSIONS, true)) {
            $this->fail(__('The scan must be a PDF, JPG or PNG file.'));
        }
        if ($size < 1) {
            $this->fail(__('The file is empty.'));
        }
        if ($size > (int) config('tracking.max_upload_mb') * 1048576) {
            $this->fail(__('The file is larger than :mb MB.', ['mb' => config('tracking.max_upload_mb')]));
        }

        $this->removeStale();

        $id = (string) Str::uuid();
        $disk = Storage::disk('local');
        $disk->makeDirectory($this->dir($id));
        $disk->put($this->dir($id).'/data.part', '');
        $this->saveMeta($id, ['user_id' => $user->id, 'size' => $size, 'received' => 0, 'next' => 0]);

        return $id;
    }

    /** @return int bytes received so far */
    public function append(User $user, string $id, int $index, UploadedFile $chunk): int
    {
        $meta = $this->meta($user, $id);

        if ($index < $meta['next']) {
            return $meta['received']; // this part was already stored (a retry)
        }
        if ($index > $meta['next']) {
            throw new ConflictHttpException('Parts must be sent in order.');
        }

        $bytes = (int) $chunk->getSize();
        if ($bytes < 1 || $bytes > self::chunkBytes() || $meta['size'] < $meta['received'] + $bytes) {
            $this->fail(__('The upload does not match the file. Please try again.'));
        }

        $in = fopen($chunk->getRealPath(), 'rb');
        $out = fopen(Storage::disk('local')->path($this->dir($id).'/data.part'), 'ab');
        try {
            flock($out, LOCK_EX);
            stream_copy_to_stream($in, $out);
            fflush($out);
            flock($out, LOCK_UN);
        } finally {
            fclose($in);
            fclose($out);
        }

        $meta['received'] += $bytes;
        $meta['next']++;
        $this->saveMeta($id, $meta);

        return $meta['received'];
    }

    /** @return string path of the finished scan on the local disk */
    public function finish(User $user, string $id): string
    {
        $meta = $this->meta($user, $id);
        $disk = Storage::disk('local');
        $part = $this->dir($id).'/data.part';

        clearstatcache();
        if ($meta['received'] !== $meta['size'] || filesize($disk->path($part)) !== $meta['size']) {
            $this->fail(__('The upload is not complete. Please try again.'));
        }

        // The real content decides the type, not the file name.
        $extension = self::TYPES[(string) mime_content_type($disk->path($part))] ?? null;
        if ($extension === null) {
            $disk->deleteDirectory($this->dir($id));
            $this->fail(__('The scan must be a PDF, JPG or PNG file.'));
        }

        $disk->makeDirectory('scans');
        $path = 'scans/'.Str::random(40).'.'.$extension;
        $disk->move($part, $path);
        $disk->deleteDirectory($this->dir($id));

        return $path;
    }

    private function dir(string $id): string
    {
        return 'chunks/'.$id;
    }

    /** @return array{user_id:int, size:int, received:int, next:int} */
    private function meta(User $user, string $id): array
    {
        $disk = Storage::disk('local');
        $file = $this->dir($id).'/meta.json';

        if (! Str::isUuid($id) || ! $disk->exists($file)) {
            throw new NotFoundHttpException('Upload not found.');
        }

        $meta = json_decode((string) $disk->get($file), true);

        if (! is_array($meta) || (int) ($meta['user_id'] ?? 0) !== (int) $user->id) {
            throw new NotFoundHttpException('Upload not found.');
        }

        return $meta;
    }

    private function saveMeta(string $id, array $meta): void
    {
        Storage::disk('local')->put($this->dir($id).'/meta.json', json_encode($meta));
    }

    /** Unfinished uploads older than a day are removed. */
    private function removeStale(): void
    {
        $disk = Storage::disk('local');

        foreach ($disk->directories('chunks') as $dir) {
            $meta = $dir.'/meta.json';
            if (! $disk->exists($meta) || $disk->lastModified($meta) < now()->subDay()->getTimestamp()) {
                $disk->deleteDirectory($dir);
            }
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['scan' => $message]);
    }
}
