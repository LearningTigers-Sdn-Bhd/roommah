<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;

final class MykadReaderDownloadController extends Controller
{
    private const RELEASES = 'https://github.com/LearningTigers-Sdn-Bhd/estatell-mykad-reader/releases/download';

    public function __invoke(Property $property, string $platform): RedirectResponse
    {
        $version = (string) config('guests.mykad_reader_version');
        $file = $platform === 'windows'
            ? "estatell-mykad-reader-setup-v{$version}.exe"
            : "estatell-mykad-reader-v{$version}.pkg";

        return redirect()->away(self::RELEASES."/v{$version}/{$file}");
    }
}
