<?php

namespace Mixvoip\AuditBundle\Interface;

interface AuditActionInterface
{
    /**
     * @return string
     */
    public function value(): string;
}
