<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Permissions the API checks. In Entra ID they are exposed by the API's app
 * registration as app roles (client-credentials callers, "roles" claim) and
 * as delegated scopes of the same name (signed-in users, "scp" claim).
 * Write does not imply read: each route asks for exactly what it needs.
 */
final class Permission
{
    public const ITEMS_READ = 'Items.Read';
    public const ITEMS_WRITE = 'Items.Write';
}
