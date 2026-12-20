<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * The verified caller, attached to the request by the authentication
 * middleware.
 */
final readonly class Principal
{
    /**
     * @param list<string> $roles  app roles ("roles" claim)
     * @param list<string> $scopes delegated scopes ("scp" claim)
     */
    public function __construct(
        public string $clientId,
        public ?string $subject,
        public array $roles,
        public array $scopes,
    ) {
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->roles, true) || in_array($permission, $this->scopes, true);
    }
}
