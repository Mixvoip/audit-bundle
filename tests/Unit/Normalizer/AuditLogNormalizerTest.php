<?php

namespace Mixvoip\AuditBundle\Tests\Unit\Normalizer;

use DateTimeImmutable;
use Mixvoip\AuditBundle\Entity\AuditLog;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Normalizer\AuditLogNormalizer;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class AuditLogNormalizerTest extends TestCase
{
    private AuditLogNormalizer $normalizer;

    protected function setUp(): void
    {
        $innerNormalizer = $this->createMock(NormalizerInterface::class);
        $innerNormalizer->method('normalize')->willReturnCallback(function ($data, $format, $context) {
            if ($data instanceof DateTimeImmutable) {
                $dateFormat = $context[DateTimeNormalizer::FORMAT_KEY] ?? 'Y-m-d H:i:s';
                return $data->format($dateFormat);
            }
            return $data;
        });

        $this->normalizer = new AuditLogNormalizer('Y-m-d H:i:s');
        $this->normalizer->setNormalizer($innerNormalizer);
    }

    public function testSupportsNormalization(): void
    {
        $this->assertTrue($this->normalizer->supportsNormalization(new AuditLog()));
        $this->assertFalse($this->normalizer->supportsNormalization(new stdClass()));
        $this->assertFalse($this->normalizer->supportsNormalization('string'));
    }

    public function testGetSupportedTypes(): void
    {
        $types = $this->normalizer->getSupportedTypes(null);

        $this->assertArrayHasKey(AuditLog::class, $types);
        $this->assertTrue($types[AuditLog::class]);
    }

    /**
     * @throws ExceptionInterface
     */
    public function testDefaultNormalization(): void
    {
        $auditLog = $this->createAuditLog();

        $result = $this->normalizer->normalize($auditLog);

        $this->assertSame('test-id', $result['id']);
        $this->assertSame('created', $result['actionType']);
        $this->assertSame('App\\Entity\\User', $result['entityType']);
        $this->assertSame('entity-1', $result['entityId']);
        $this->assertSame('user-1', $result['userId']);
        $this->assertSame('test@example.com', $result['userEmail']);
        $this->assertSame('127.0.0.1', $result['ipAddress']);
        $this->assertSame('TestAgent', $result['userAgent']);
        $this->assertSame(['name' => 'old'], $result['oldValues']);
        $this->assertSame(['name' => 'new'], $result['newValues']);
        $this->assertSame('Test Entity', $result['metadata']);
        $this->assertSame('2025-07-14 10:30:00', $result['createdAt']);
    }

    /**
     * @throws ExceptionInterface
     */
    public function testChangelogNormalization(): void
    {
        $auditLog = $this->createAuditLog();

        $result = $this->normalizer->normalize($auditLog, context: [AuditLogNormalizer::CHANGELOG]);

        $this->assertSame('test-id', $result['id']);
        $this->assertSame('created', $result['actionType']);
        $this->assertSame('test@example.com', $result['userEmail']);
        $this->assertSame(['name' => 'old'], $result['oldValues']);
        $this->assertSame(['name' => 'new'], $result['newValues']);
        $this->assertSame('2025-07-14 10:30:00', $result['createdAt']);

        // Should not contain full fields
        $this->assertArrayNotHasKey('entityType', $result);
        $this->assertArrayNotHasKey('ipAddress', $result);
        $this->assertArrayNotHasKey('userAgent', $result);
    }

    /**
     * @throws ExceptionInterface
     */
    public function testSummaryNormalization(): void
    {
        $auditLog = $this->createAuditLog();

        $result = $this->normalizer->normalize($auditLog, context: [AuditLogNormalizer::SUMMARY]);

        $this->assertSame('test-id', $result['id']);
        $this->assertSame('created', $result['type']);
        $this->assertSame('test@example.com', $result['userEmail']);
        $this->assertSame('2025-07-14 10:30:00', $result['timeStamp']);
        $this->assertSame(['name'], $result['fields']);

        // Should not contain full fields
        $this->assertArrayNotHasKey('entityType', $result);
        $this->assertArrayNotHasKey('oldValues', $result);
    }

    /**
     * @throws ExceptionInterface
     */
    public function testSummaryNormalizationWithNullNewValues(): void
    {
        $auditLog = $this->createAuditLog();
        $auditLog->setNewValues(null);

        $result = $this->normalizer->normalize($auditLog, context: [AuditLogNormalizer::SUMMARY]);

        $this->assertSame([], $result['fields']);
    }

    /**
     * @throws ExceptionInterface
     */
    public function testCustomDateFormat(): void
    {
        $innerNormalizer = $this->createMock(NormalizerInterface::class);
        $innerNormalizer->method('normalize')->willReturnCallback(function ($data, $format, $context) {
            if ($data instanceof DateTimeImmutable) {
                $dateFormat = $context[DateTimeNormalizer::FORMAT_KEY] ?? 'Y-m-d H:i:s';
                return $data->format($dateFormat);
            }
            return $data;
        });

        $normalizer = new AuditLogNormalizer('d/m/Y');
        $normalizer->setNormalizer($innerNormalizer);

        $auditLog = $this->createAuditLog();
        $result = $normalizer->normalize($auditLog);

        $this->assertSame('14/07/2025', $result['createdAt']);
    }

    private function createAuditLog(): AuditLog
    {
        $auditLog = new AuditLog();
        $auditLog->setId('test-id')
                 ->setActionType(AuditAction::Created)
                 ->setEntityType('App\\Entity\\User')
                 ->setEntityId('entity-1')
                 ->setUserId('user-1')
                 ->setUserEmail('test@example.com')
                 ->setIpAddress('127.0.0.1')
                 ->setUserAgent('TestAgent')
                 ->setOldValues(['name' => 'old'])
                 ->setNewValues(['name' => 'new'])
                 ->setMetadata('Test Entity')
                 ->setCreatedAt(new DateTimeImmutable('2025-07-14 10:30:00'));

        return $auditLog;
    }
}
