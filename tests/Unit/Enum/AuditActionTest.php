<?php

namespace Mixvoip\AuditBundle\Tests\Unit\Enum;

use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use PHPUnit\Framework\TestCase;

class AuditActionTest extends TestCase
{
    public function testImplementsInterface(): void
    {
        $this->assertInstanceOf(AuditActionInterface::class, AuditAction::Created);
    }

    public function testValueMethod(): void
    {
        $this->assertSame('created', AuditAction::Created->value());
        $this->assertSame('read', AuditAction::Read->value());
        $this->assertSame('updated', AuditAction::Updated->value());
        $this->assertSame('deleted', AuditAction::Deleted->value());
    }

    public function testTryFromValidValues(): void
    {
        $this->assertSame(AuditAction::Created, AuditAction::tryFrom('created'));
        $this->assertSame(AuditAction::Updated, AuditAction::tryFrom('updated'));
    }

    public function testTryFromInvalidValueReturnsNull(): void
    {
        // Indirected through a variable so static analyzers don't flag the
        // intentionally-invalid literal — the test is exercising the null
        // fallback for unknown values.
        $invalidValue = 'nonexistent';
        $this->assertNull(AuditAction::tryFrom($invalidValue));
    }
}
