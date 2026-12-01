<?php

namespace Mixvoip\AuditBundle\Interface;

interface AuditableEntityInterface
{
    /**
     * @return int|string|null
     */
    public function getId(): int|string|null;

    /**
     * String representation of the entity.
     *
     * @return string
     */
    public function __toString(): string;
}
