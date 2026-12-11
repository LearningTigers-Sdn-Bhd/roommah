<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Models\Rooms\RoomType;
use Illuminate\Foundation\Http\FormRequest;

final class UploadRoomTypePhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:'.RoomType::PHOTO_LIMIT],
            'photos.*' => ['required', 'file', 'max:'.RoomType::PHOTO_MAX_KB, 'mimetypes:image/jpeg,image/png,image/webp'],
        ];
    }
}
