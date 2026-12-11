<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Enums\Platform\MediaDisk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdatePlatformSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'require_go_live_approval' => ['sometimes', 'boolean'],
            'media_disk' => ['sometimes', 'string', Rule::enum(MediaDisk::class)],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $diskValue = $this->input('media_disk');

                if (! is_string($diskValue)) {
                    return;
                }

                $disk = MediaDisk::tryFrom($diskValue);

                if ($disk !== null && ! $disk->isConfigured()) {
                    $validator->errors()->add(
                        'media_disk',
                        __('Cloudflare R2 is not configured in this environment. Set the R2 credentials first.'),
                    );
                }
            },
        ];
    }
}
