<?php

namespace Mixvoip\AuditBundle\Interface;

interface AuditUserInterface
{
    /**
     * @return string|null
     */
    public function getAuditUserId(): ?string;

    /**
     * @return string|null
     */
    public function getAuditUserEmail(): ?string;
}
