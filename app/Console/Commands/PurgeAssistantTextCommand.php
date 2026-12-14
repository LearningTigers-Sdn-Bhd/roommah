<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\AiAssistant\PurgeChatText;
use Illuminate\Console\Command;

final class PurgeAssistantTextCommand extends Command
{
    protected $signature = 'ai-assistant:purge-text';

    protected $description = 'Purge assistant chat text at 90 days without deleting usage';

    public function handle(PurgeChatText $purge): int
    {
        $this->info('Purged '.$purge().' turns.');

        return self::SUCCESS;
    }
}
