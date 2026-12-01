<?php

namespace Mixvoip\AuditBundle\UserResolver;

use Mixvoip\AuditBundle\Interface\AuditUserInterface;
use Mixvoip\AuditBundle\Interface\AuditUserResolverInterface;
use Symfony\Bundle\SecurityBundle\Security;

readonly class SecurityUserResolver implements AuditUserResolverInterface
{
    /**
     * @param  Security  $security
     */
    public function __construct(
        private Security $security
    ) {
    }

    /**
     * @inheritDoc
     */
    public function resolve(): ?AuditUserInterface
    {
        $user = $this->security->getUser();

        if ($user instanceof AuditUserInterface) {
            return $user;
        }

        return null;
    }
}
