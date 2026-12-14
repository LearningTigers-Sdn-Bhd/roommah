<?php

declare(strict_types=1);

return [
    // USD per million tokens. Changing models requires changing this price schedule together.
    'model' => 'gpt-6-luna',
    'input' => '0.10',
    'cached_input' => '0.01',
    'output' => '0.50',
    'default_monthly_cap_micros' => 10_000_000,
];
