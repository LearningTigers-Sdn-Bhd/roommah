<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Platform\InvitePlatformAdmin;
use App\Exceptions\ActionRefused;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'platform:create-admin {email : Email address for the platform admin} {--name= : Display name for the admin}';

    protected $description = 'Create a platform admin account and email a password setup link';

    public function handle(InvitePlatformAdmin $invite): int
    {
        $email = (string) $this->argument('email');
        $name = (string) ($this->option('name') ?: strstr($email, '@', true) ?: 'Platform Admin');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'string', 'email', 'max:255']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        try {
            $admin = $invite($name, $email);
        } catch (ActionRefused $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Platform admin created. A password reset link has been emailed to {$admin->email}.");

        return self::SUCCESS;
    }
}
