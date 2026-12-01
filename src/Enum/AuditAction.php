<?php

namespace Mixvoip\AuditBundle\Enum;

use Mixvoip\AuditBundle\Interface\AuditActionInterface;

enum AuditAction: string implements AuditActionInterface
{
    case Created = 'created';
    case Read = 'read';
    case Updated = 'updated';
    case Deleted = 'deleted';

    /**
     * @return string
     */
    public function value(): string
    {
        return $this->value;
    }
}
