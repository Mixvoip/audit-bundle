<?php

namespace Mixvoip\AuditBundle\Attribute;

use Attribute;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AuditOnly
{
    /** @var AuditActionInterface[] */
    private array $actions;

    /**
     * @param  AuditActionInterface  ...$actions  Actions to audit for the
     *                                            target entity. An empty list
     *                                            audits nothing for that
     *                                            entity (the attribute being
     *                                            present is the opt-in
     *                                            signal).
     */
    public function __construct(AuditActionInterface ...$actions)
    {
        $this->actions = $actions;
    }

    /**
     * @return AuditActionInterface[]
     */
    public function getActions(): array
    {
        return $this->actions;
    }
}
