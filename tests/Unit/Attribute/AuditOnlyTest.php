<?php

namespace Mixvoip\AuditBundle\Tests\Unit\Attribute;

use Mixvoip\AuditBundle\Attribute\AuditOnly;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use PHPUnit\Framework\TestCase;

enum AuditOnlyTestCustomAction: string implements AuditActionInterface
{
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function value(): string
    {
        return $this->value;
    }
}

class AuditOnlyTest extends TestCase
{
    public function testAcceptsBundleAuditAction(): void
    {
        $attribute = new AuditOnly(AuditAction::Created, AuditAction::Deleted);

        $this->assertSame(
            [AuditAction::Created, AuditAction::Deleted],
            $attribute->getActions()
        );
    }

    public function testAcceptsCustomAuditActionInterface(): void
    {
        $attribute = new AuditOnly(AuditOnlyTestCustomAction::Approved);

        $this->assertSame(
            [AuditOnlyTestCustomAction::Approved],
            $attribute->getActions()
        );
    }

    public function testAcceptsMixedActions(): void
    {
        $attribute = new AuditOnly(
            AuditAction::Created,
            AuditOnlyTestCustomAction::Approved
        );

        $this->assertSame(
            [AuditAction::Created, AuditOnlyTestCustomAction::Approved],
            $attribute->getActions()
        );
    }

    public function testEmptyActionList(): void
    {
        $attribute = new AuditOnly();

        $this->assertSame([], $attribute->getActions());
    }
}
