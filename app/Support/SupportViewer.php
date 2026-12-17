<?php

declare(strict_types=1);

namespace App\Support;

/** What lower modules need to know about a platform or partner account working inside a property. */
final class SupportViewer
{
    /** The request attribute that holds the open support session. */
    public const string ATTRIBUTE = 'activeSupportAccess';

    /** The only name a hotel sees for platform and partner accounts. */
    public const string HOTEL_NAME = 'Roommah Support Team';
}
