<?php

namespace Mixvoip\AuditBundle\Interface;

interface AuditUserResolverInterface
{
    /**
     * Resolve the current authenticated user.
     *
     * @return AuditUserInterface|null
     */
    public function resolve(): ?AuditUserInterface;
}
