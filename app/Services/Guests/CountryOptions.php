<?php

declare(strict_types=1);

namespace App\Services\Guests;

use Illuminate\Contracts\Translation\Translator;
use Locale;
use ResourceBundle;

/**
 * Country names for pickers, from the PHP intl extension. Keys are ISO 3166-1 alpha-2 codes.
 */
final class CountryOptions
{
    /**
     * Region codes in the intl data that are not countries.
     *
     * @var list<string>
     */
    private const array NOT_COUNTRIES = ['AC', 'CP', 'DG', 'EA', 'EU', 'EZ', 'IC', 'TA', 'UN', 'ZZ', 'QO', 'XA', 'XB'];

    public function __construct(
        private ?Translator $translator = null,
    ) {}

    /**
     * @return list<array{value: string, label: string}>
     */
    public function options(?string $locale = null): array
    {
        $resolvedLocale = $locale ?? $this->currentLocale();
        $bundle = ResourceBundle::create($resolvedLocale, 'ICUDATA-region')
            ?? ResourceBundle::create('en', 'ICUDATA-region');

        if ($bundle === null) {
            return [];
        }

        $countries = $bundle->get('Countries');
        $options = [];

        if ($countries instanceof ResourceBundle) {
            foreach ($countries as $code => $name) {
                $codeString = (string) $code;
                if (preg_match('/^[A-Z]{2}$/', $codeString) === 1 && ! in_array($codeString, self::NOT_COUNTRIES, true)) {
                    $options[] = ['value' => $codeString, 'label' => (string) $name];
                }
            }
        }

        usort($options, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $options;
    }

    public function name(?string $code, ?string $locale = null): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        $name = Locale::getDisplayRegion('-'.$code, $locale ?? $this->currentLocale());

        return $name === false || $name === '' ? null : $name;
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_column($this->options('en'), 'value');
    }

    private function currentLocale(): string
    {
        return $this->translator?->getLocale() ?? 'en';
    }
}
