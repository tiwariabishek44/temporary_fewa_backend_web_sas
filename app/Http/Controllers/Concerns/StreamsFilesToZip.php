<?php

namespace App\Http\Controllers\Concerns;

use App\Models\File;
use Illuminate\Support\Facades\Storage;

/**
 * Shared helper for bulk-download controllers that stream stored File blobs into a
 * ZipArchive WITHOUT reading them into PHP memory.
 *
 * The naive `addFromString(Storage::get($path))` reads every selected blob fully
 * into memory before zipping, which OOMs a large bulk download. ZipArchive::addFile
 * instead reads each entry lazily from a local path at close() time, so only one
 * file's bytes are ever in flight. Local disks (the `private` disk in prod) expose
 * a real path; non-local disks are streamed once to a temp file.
 */
trait StreamsFilesToZip
{
    /**
     * Resolve a File to a LOCAL absolute path ZipArchive::addFile() can stream, or
     * null when the file no longer exists on disk.
     *
     * A non-local disk has no local path, so the blob is copied to a temp file ONCE
     * (streamed, not buffered) and its path recorded in $tempFiles for cleanup by
     * the caller AFTER the archive is closed (addFile reads entries at close()).
     *
     * @param  array<int, string>  $tempFiles
     */
    protected function localPathForZip(File $file, array &$tempFiles): ?string
    {
        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            return null;
        }

        // Local adapters return a real, on-disk path here; non-local ones return a
        // key that is not a local file (is_file() is then false → copy path below).
        try {
            $absolute = $disk->path($file->path);

            if (is_file($absolute)) {
                return $absolute;
            }
        } catch (\Throwable) {
            // Adapter does not support local paths — fall through to the copy path.
        }

        $stream = $disk->readStream($file->path);

        if ($stream === null) {
            return null;
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'zip-entry-');
        $out = fopen($tempFile, 'wb');
        $copied = false;

        // try/finally so a throw mid-copy closes both handles and unlinks the temp
        // file. On success the temp file survives (added to $tempFiles) and the
        // caller unlinks it after the archive is closed.
        try {
            stream_copy_to_stream($stream, $out);
            $copied = true;
        } finally {
            fclose($out);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (! $copied) {
                @unlink($tempFile);
            }
        }

        $tempFiles[] = $tempFile;

        return $tempFile;
    }
}
