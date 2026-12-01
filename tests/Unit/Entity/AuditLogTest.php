<?php

namespace Mixvoip\AuditBundle\Tests\Unit\Entity;

use DateTimeImmutable;
use Mixvoip\AuditBundle\Entity\AuditLog;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use PHPUnit\Framework\TestCase;

class AuditLogTest extends TestCase
{
    public function testConstructorSetsDefaults(): void
    {
        $auditLog = new AuditLog();

        $this->assertNotEmpty($auditLog->getId());
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $auditLog->getId()
        );
        $this->assertInstanceOf(DateTimeImmutable::class, $auditLog->getCreatedAt());
    }

    public function testFluentSetters(): void
    {
        $auditLog = new AuditLog();

        $result = $auditLog->setActionType(AuditAction::Created)
                           ->setEntityType('App\\Entity\\User')
                           ->setEntityId('123')
                           ->setUserId('user-456')
                           ->setUserEmail('test@example.com')
                           ->setIpAddress('192.168.1.1')
                           ->setUserAgent('Mozilla/5.0')
                           ->setOldValues(['name' => 'old'])
                           ->setNewValues(['name' => 'new'])
                           ->setMetadata('Test User');

        $this->assertSame($auditLog, $result);
        $this->assertSame('created', $auditLog->getActionType());
        $this->assertSame('App\\Entity\\User', $auditLog->getEntityType());
        $this->assertSame('123', $auditLog->getEntityId());
        $this->assertSame('user-456', $auditLog->getUserId());
        $this->assertSame('test@example.com', $auditLog->getUserEmail());
        $this->assertSame('192.168.1.1', $auditLog->getIpAddress());
        $this->assertSame('Mozilla/5.0', $auditLog->getUserAgent());
        $this->assertSame(['name' => 'old'], $auditLog->getOldValues());
        $this->assertSame(['name' => 'new'], $auditLog->getNewValues());
        $this->assertSame('Test User', $auditLog->getMetadata());
    }

    public function testNullableFields(): void
    {
        $auditLog = new AuditLog();

        $auditLog->setEntityId(null)
                 ->setUserId(null)
                 ->setUserEmail(null)
                 ->setIpAddress(null)
                 ->setUserAgent(null)
                 ->setOldValues(null)
                 ->setNewValues(null)
                 ->setMetadata(null);

        $this->assertNull($auditLog->getEntityId());
        $this->assertNull($auditLog->getUserId());
        $this->assertNull($auditLog->getUserEmail());
        $this->assertNull($auditLog->getIpAddress());
        $this->assertNull($auditLog->getUserAgent());
        $this->assertNull($auditLog->getOldValues());
        $this->assertNull($auditLog->getNewValues());
        $this->assertNull($auditLog->getMetadata());
    }

    public function testActionTypeStoredAsString(): void
    {
        $auditLog = new AuditLog();
        $auditLog->setActionType(AuditAction::Updated);

        $this->assertSame('updated', $auditLog->getActionType());
        $this->assertIsString($auditLog->getActionType());
    }

    public function testCustomActionType(): void
    {
        $customAction = new readonly class ('custom_action') implements AuditActionInterface {
            public function __construct(private string $val)
            {
            }
            public function value(): string { return $this->val; }
        };

        $auditLog = new AuditLog();
        $auditLog->setActionType($customAction);

        $this->assertSame('custom_action', $auditLog->getActionType());
    }
}
