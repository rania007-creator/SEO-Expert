<?php

declare(strict_types=1);

namespace App\Services\Google;

/** Google no longer accepts the saved sign-in (invalid_grant). The integration is marked revoked and syncing stops. */
class TokenRevokedException extends GoogleApiException
{
    public function __construct()
    {
        parent::__construct('Google no longer accepts the saved sign-in (access was revoked or expired). Syncing has stopped. Reconnect Google to continue.', 401);
    }
}
