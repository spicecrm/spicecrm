<?php
/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication\interfaces;

use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;

class AuthResponse
{
    /**
     * username of the authenticated user
     * @var string
     */
    public string $username;
    /**
     * id of the tenant
     * @var string|null
     */
    public ?string $tenantId;
    /**
     * id of the user acting as (impersonating) the authenticated user, required when $isImpersonated is true
     * @var string|null
     */
    public ?string $ownerUserId;
    /**
     * whether this authenticated session was reached through impersonation
     * @var bool
     */
    public bool $isImpersonated;

    /**
     * @param string|null $username required parameter in the response to retrieve the current user later
     * @param string|null $ownerUserId id of the user impersonating $username, required when $isImpersonated is true
     * @param bool $isImpersonated whether $username was reached through impersonation
     * @param array $optionalParams optional further response params need to be declared as a properties in this class
     * @throws UnauthorizedException
     */
    public function __construct(?string $username, ?string $ownerUserId = null, bool $isImpersonated = false, array $optionalParams = [])
    {
        if (empty($username)) throw new UnauthorizedException('User not found', 404);
        if ($isImpersonated && empty($ownerUserId)) throw new UnauthorizedException('User not found', 404);

        $this->username = $username;
        $this->ownerUserId = $ownerUserId;
        $this->isImpersonated = $isImpersonated;

        foreach ($optionalParams as $property => $value) $this->$property = $value;
    }
}