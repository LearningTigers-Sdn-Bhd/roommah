<?php

declare(strict_types=1);

namespace App\Data\Platform;

use Spatie\LaravelData\Data;

/** A new sign-in, returned once to the admin who made it. The password is stored only as a hash. */
final class PartnerSignInData extends Data
{
    /** The same 72 hours as other initial passwords (SEC-01). */
    public const int VALID_HOURS = 72;

    public function __construct(
        public int $partnerId,
        public string $email,
        #[\SensitiveParameter] public string $password,
    ) {}

    /**
     * The text an admin pastes into a chat, one block per partner.
     *
     * @param  list<self>  $signIns
     */
    public static function message(array $signIns): string
    {
        return implode("\n\n", array_map(static fn (self $signIn): string => implode("\n", [
            __('1. Open: :url', ['url' => route('login')]),
            __('2. Email: :email', ['email' => $signIn->email]),
            __('3. Temporary password: :password', ['password' => $signIn->password]),
            __('4. Enter the code sent to your email, then set your own password (within :hours hours)', ['hours' => self::VALID_HOURS]),
        ]), $signIns));
    }
}
