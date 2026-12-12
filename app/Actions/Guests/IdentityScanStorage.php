<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\GuestIdentityDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Rollback-safe private scan file helper.
 * Old scan files are removed from disk only after the database transaction commits.
 * Newly uploaded scan files are removed from disk if the transaction rolls back.
 */
final class IdentityScanStorage
{
    private const string PENDING_DELETION = 'id_scan_pending_deletion';

    public function store(GuestIdentityDocument $document, UploadedFile $file, string $collection): Media
    {
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin';
        $safeExtension = preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin';

        $name = Str::uuid()->toString();
        $media = $document->addMedia($file)
            ->usingName($name)
            ->usingFileName($name.'.'.strtolower($safeExtension))
            ->toMediaCollection($collection);

        $path = $media->getPathRelativeToRoot();
        DB::afterRollBack(fn () => $this->deleteFileFromDisk($media->disk, $path, dirname($path)));

        return $media;
    }

    /**
     * Remove files from the live collections immediately. Keep a durable deletion marker
     * until the disk confirms removal, so a crash after commit can be recovered by the nightly purge.
     *
     * @param  Collection<int, Media>  $mediaItems
     */
    public function retire(Collection $mediaItems): void
    {
        foreach ($mediaItems as $media) {
            $media->forceFill(['collection_name' => self::PENDING_DELETION])->save();
            DB::afterCommit(fn () => $this->finishDeletion($media));
        }
    }

    public function retryPending(): void
    {
        Media::query()
            ->where('model_type', (new GuestIdentityDocument)->getMorphClass())
            ->where('collection_name', self::PENDING_DELETION)
            ->eachById(fn (Media $media) => $this->finishDeletion($media));
    }

    private function finishDeletion(Media $media): void
    {
        try {
            $path = $media->getPathRelativeToRoot();
            $this->deleteFileFromDisk($media->disk, $path, dirname($path));
            $media->deleteQuietly();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function deleteFileFromDisk(string $disk, string $path, string $directory): void
    {
        $storage = Storage::disk($disk);
        if ($storage->exists($path) && ! $storage->delete($path)) {
            throw new RuntimeException('Private identity scan deletion failed.');
        }

        if ($directory !== '' && $directory !== '.' && $storage->allFiles($directory) === []) {
            $storage->deleteDirectory($directory);
        }
    }
}
