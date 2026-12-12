<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\GuestIdentityDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Rollback-safe private scan file helper.
 * Old scan files are removed from disk only after the database transaction commits.
 * Newly uploaded scan files are removed from disk if the transaction rolls back.
 */
final class IdentityScanStorage
{
    public function store(GuestIdentityDocument $document, UploadedFile $file, string $collection): Media
    {
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin';
        $safeExtension = preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin';

        return $document->addMedia($file)
            ->usingFileName(Str::uuid()->toString().'.'.strtolower($safeExtension))
            ->toMediaCollection($collection);
    }

    /**
     * Delete the media DB rows without deleting disk files yet.
     *
     * @param  Collection<int, Media>  $mediaItems
     * @return list<array{disk: string, path: string, directory: string}>
     */
    public function detachForDeferredDeletion(Collection $mediaItems): array
    {
        $files = [];

        foreach ($mediaItems as $media) {
            $path = $media->getPathRelativeToRoot();
            $files[] = [
                'disk' => $media->disk,
                'path' => $path,
                'directory' => dirname($path),
            ];

            Media::withoutEvents(static function () use ($media): void {
                $media->delete();
            });
        }

        return $files;
    }

    /**
     * Schedule physical deletion of replaced or removed scan files after commit.
     *
     * @param  list<array{disk: string, path: string, directory: string}>  $files
     */
    public function deleteFilesAfterCommit(array $files): void
    {
        if ($files === []) {
            return;
        }

        DB::afterCommit(function () use ($files): void {
            foreach ($files as $file) {
                $this->deleteFileFromDisk($file['disk'], $file['path'], $file['directory']);
            }
        });
    }

    /**
     * Clean up newly uploaded files if the enclosing database transaction fails.
     *
     * @param  list<Media>  $createdMedia
     */
    public function cleanupOnRollback(array $createdMedia): void
    {
        foreach ($createdMedia as $media) {
            $path = $media->getPathRelativeToRoot();
            $this->deleteFileFromDisk($media->disk, $path, dirname($path));
        }
    }

    private function deleteFileFromDisk(string $disk, string $path, string $directory): void
    {
        try {
            $storage = Storage::disk($disk);

            if ($storage->exists($path)) {
                $storage->delete($path);
            }

            if ($directory !== '' && $directory !== '.' && $storage->allFiles($directory) === []) {
                $storage->deleteDirectory($directory);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
