<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        Media::query()->where('model_type', 'guest_identity_document')
            ->whereIn('collection_name', ['id_front', 'id_back'])
            ->eachById(function (Media $media): void {
                if ($media->disk !== 'local') {
                    $this->moveToPrivateDisk($media);
                }

                $media->forceFill(['name' => $media->collection_name, 'disk' => 'local'])->saveQuietly();
            });
    }

    private function moveToPrivateDisk(Media $media): void
    {
        $source = Storage::disk($media->disk);
        $private = Storage::disk('local');
        $path = $media->getPathRelativeToRoot();

        if (! $source->exists($path)) {
            // A prior attempt may have moved the verified file before saving its media row.
            if ($private->exists($path) && $private->size($path) === $media->size) {
                return;
            }

            throw new RuntimeException("Missing identity scan for media {$media->id}.");
        }

        // Each scan is capped at 10 MB. Verify the private copy before retiring the original.
        $contents = $source->get($path);
        if ($contents === null || ! $private->put($path, $contents, 'private')) {
            throw new RuntimeException("Cannot copy identity scan for media {$media->id}.");
        }

        if ($private->checksum($path, ['checksum_algo' => 'sha256']) !== hash('sha256', $contents) || ! $source->delete($path)) {
            throw new RuntimeException("Cannot finish private transfer for media {$media->id}.");
        }
    }

    public function down(): void
    {
        // The original names and public copies must stay removed.
    }
};
