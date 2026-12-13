<?php

declare(strict_types=1);

namespace App\Models\Registration;

use App\Enums\Property\Locale;
use App\Enums\Registration\TermsPreset;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Registration\RegistrationCardTermsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One immutable published version of a terms document in one language.
 *
 * @property int $id
 * @property int $terms_document_id
 * @property Locale $locale
 * @property int $version
 * @property string $body
 * @property TermsPreset|null $preset
 * @property int|null $preset_version
 * @property CarbonImmutable $published_at
 * @property int|null $published_by
 * @property-read TermsDocument $document
 * @property-read User|null $publisher
 */
#[Fillable(['terms_document_id', 'locale', 'version', 'body', 'preset', 'preset_version', 'published_at', 'published_by'])]
final class RegistrationCardTerms extends Model
{
    /** @use HasFactory<RegistrationCardTermsFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'registration_card_terms';

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Published terms versions are immutable.');
        });
    }

    /**
     * @return BelongsTo<TermsDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(TermsDocument::class, 'terms_document_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * @param  Builder<RegistrationCardTerms>  $query
     */
    public function scopeForLocale(Builder $query, Locale $locale): void
    {
        $query->where('locale', $locale->value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'terms_document_id' => 'integer',
            'locale' => Locale::class,
            'version' => 'integer',
            'preset' => TermsPreset::class,
            'preset_version' => 'integer',
            'published_at' => 'immutable_datetime',
            'published_by' => 'integer',
        ];
    }
}
