<?php

namespace Mixvoip\AuditBundle\Tests\Unit\EventListener;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\UnitOfWork;
use Error;
use Mixvoip\AuditBundle\Attribute\AuditIgnore;
use Mixvoip\AuditBundle\Attribute\AuditMask;
use Mixvoip\AuditBundle\Attribute\AuditOnly;
use Mixvoip\AuditBundle\Entity\AuditLog;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\EventListener\DoctrineAuditListener;
use Mixvoip\AuditBundle\Interface\AuditableEntityInterface;
use Mixvoip\AuditBundle\Service\AuditService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

class DoctrineAuditListenerTest extends TestCase
{
    private AuditService&MockObject $auditService;
    private EntityManagerInterface&MockObject $entityManager;
    private UnitOfWork&MockObject $unitOfWork;
    private DoctrineAuditListener $listener;

    protected function setUp(): void
    {
        $this->auditService = $this->createMock(AuditService::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->unitOfWork = $this->createMock(UnitOfWork::class);
        $this->entityManager->method('getUnitOfWork')->willReturn($this->unitOfWork);
        $this->listener = new DoctrineAuditListener($this->auditService);
    }

    public function testInsertionBufferedInPostPersistAfterOnFlush(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Test');
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->isArray()
            )
            ->willReturn($auditLog);

        $this->auditService->expects($this->once())
            ->method('persistAndFlush')
            ->with([$auditLog]);

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testPostPersistWithoutOnFlushIsNoop(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Test');

        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testNonAuditableInsertionIsIgnored(): void
    {
        $entity = new stdClass();

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testUpdateBufferedInOnFlush(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Test');
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')->with($entity)->willReturn([
            'name' => ['old_name', 'new_name'],
        ]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Updated,
                $entity,
                $this->callback(fn(array $old) => ($old['name'] ?? null) === 'old_name'),
                $this->callback(fn(array $new) => ($new['name'] ?? null) === 'new_name'),
            )
            ->willReturn($auditLog);

        $this->auditService->expects($this->once())
            ->method('persistAndFlush')
            ->with([$auditLog]);

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testUpdateWithOnlyExcludedChangesSkipped(): void
    {
        $listener = new DoctrineAuditListener($this->auditService, excludedFields: ['secretField']);
        $entity = $this->createAuditableEntity('e-1', 'Test');

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')->with($entity)->willReturn([
            'secretField' => ['old_secret', 'new_secret'],
        ]);

        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testDeletionBufferedInOnFlush(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Test');
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([$entity]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Deleted,
                $entity,
                $this->isArray(),
                null
            )
            ->willReturn($auditLog);

        $this->auditService->expects($this->once())
            ->method('persistAndFlush')
            ->with([$auditLog]);

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testEmptyBufferPostFlushIsNoop(): void
    {
        $this->scheduleInsertions([]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testExcludedFieldsSkippedOnInsertion(): void
    {
        $listener = new DoctrineAuditListener($this->auditService, excludedFields: ['secretField']);

        $entity = new class implements AuditableEntityInterface {
            public string $name = 'visible';
            public string $secretField = 'hidden';
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Test'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->callback(fn(array $new) => isset($new['name']) && !isset($new['secretField']))
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testExcludedFieldsSkippedOnUpdate(): void
    {
        $listener = new DoctrineAuditListener($this->auditService, excludedFields: ['secretField']);
        $entity = $this->createAuditableEntity('e-1', 'Test');
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')->with($entity)->willReturn([
            'name' => ['old_name', 'new_name'],
            'secretField' => ['old_secret', 'new_secret'],
        ]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Updated,
                $entity,
                $this->callback(fn(array $old) => isset($old['name']) && !isset($old['secretField'])),
                $this->callback(fn(array $new) => isset($new['name']) && !isset($new['secretField'])),
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditIgnoreSkipsPropertyOnInsertion(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'visible';
            #[AuditIgnore]
            public string $apiToken = 'secret-token';
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Test'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->callback(fn(array $new) => isset($new['name']) && !array_key_exists('apiToken', $new))
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditIgnoreSkipsPropertyOnUpdate(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'current';
            #[AuditIgnore]
            public string $apiToken = 'new-token';
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Test'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')->with($entity)->willReturn([
            'name' => ['old_name', 'new_name'],
            'apiToken' => ['old-token', 'new-token'],
        ]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Updated,
                $entity,
                $this->callback(fn(array $old) => isset($old['name']) && !array_key_exists('apiToken', $old)),
                $this->callback(fn(array $new) => isset($new['name']) && !array_key_exists('apiToken', $new)),
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditIgnoreSkipsPropertyOnDeletion(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'visible';
            #[AuditIgnore]
            public string $apiToken = 'secret';
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Test'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([$entity]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Deleted,
                $entity,
                $this->callback(fn(array $old) => isset($old['name']) && !array_key_exists('apiToken', $old)),
                null
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditMaskReplacesValueOnInsertion(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'visible';
            #[AuditMask]
            public string $apiToken = 'secret-token';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
                           ->method('buildAuditLog')
                           ->with(
                               AuditAction::Created,
                               $entity,
                               null,
                               $this->callback(
                                   fn(array $new) => $new['name'] === 'visible' && $new['apiToken'] === '[CHANGED]'
                               )
                           )
                           ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditMaskReplacesValuesOnUpdate(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'current';
            #[AuditMask]
            public string $apiToken = 'new-token';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')->with($entity)->willReturn([
            'name' => ['old_name', 'new_name'],
            'apiToken' => ['old-token', 'new-token'],
        ]);

        $this->auditService->expects($this->once())
                           ->method('buildAuditLog')
                           ->with(
                               AuditAction::Updated,
                               $entity,
                               $this->callback(
                                   fn(array $old) => $old['name'] === 'old_name' && $old['apiToken'] === '[CHANGED]'
                               ),
                               $this->callback(
                                   fn(array $new) => $new['name'] === 'new_name' && $new['apiToken'] === '[CHANGED]'
                               ),
                           )
                           ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditMaskReplacesValueOnDeletion(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'visible';
            #[AuditMask]
            public string $apiToken = 'secret';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([$entity]);

        $this->auditService->expects($this->once())
                           ->method('buildAuditLog')
                           ->with(
                               AuditAction::Deleted,
                               $entity,
                               $this->callback(
                                   fn(array $old) => $old['name'] === 'visible' && $old['apiToken'] === '[CHANGED]'
                               ),
                               null
                           )
                           ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditIgnoreWinsOverAuditMask(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'visible';
            #[AuditIgnore]
            #[AuditMask]
            public string $apiToken = 'secret';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
                           ->method('buildAuditLog')
                           ->with(
                               AuditAction::Created,
                               $entity,
                               null,
                               $this->callback(
                                   fn(array $new) => isset($new['name']) && !array_key_exists('apiToken', $new)
                               )
                           )
                           ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testMaskedOnlyChangeStillProducesAuditLog(): void
    {
        $entity = new class implements AuditableEntityInterface {
            #[AuditMask]
            public string $apiToken = 'new-token';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')->with($entity)->willReturn([
            'apiToken' => ['old-token', 'new-token'],
        ]);

        $this->auditService->expects($this->once())
                           ->method('buildAuditLog')
                           ->with(
                               AuditAction::Updated,
                               $entity,
                               $this->callback(fn(array $old) => $old === ['apiToken' => '[CHANGED]']),
                               $this->callback(fn(array $new) => $new === ['apiToken' => '[CHANGED]']),
                           )
                           ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testDateTimeFormattedOnInsertion(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public DateTimeImmutable $createdAt;
            public function __construct() { $this->createdAt = new DateTimeImmutable('2025-07-14 10:30:00'); }
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Test'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->callback(fn(array $new) => ($new['createdAt'] ?? null) === '2025-07-14 10:30:00')
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditableRelationFormattedAsString(): void
    {
        $related = $this->createAuditableEntity('rel-1', 'Related Entity Name');

        $entity = new readonly class ($related) implements AuditableEntityInterface {
            public function __construct(public AuditableEntityInterface $relation)
            {
            }
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Main'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->callback(fn(array $new) => ($new['relation'] ?? null) === 'Related Entity Name')
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testRelatedEntityWithThrowingToStringFallsBackToClassAndId(): void
    {
        $broken = new class implements AuditableEntityInterface {
            public function getId(): string { return 'rel-9'; }

            public function __toString(): string
            {
                throw new Error('uninitialized');
            }
        };

        $entity = new readonly class ($broken) implements AuditableEntityInterface {
            public function __construct(public AuditableEntityInterface $relation)
            {
            }
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Main'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $brokenClass = $broken::class;

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->callback(fn(array $new) => ($new['relation'] ?? null) === $brokenClass . '#rel-9')
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testRelatedEntityWithThrowingToStringAndThrowingGetIdFallsBackToClass(): void
    {
        $broken = new class implements AuditableEntityInterface {
            public function getId(): string
            {
                throw new Error('id uninitialized');
            }

            public function __toString(): string
            {
                throw new Error('also uninitialized');
            }
        };

        $entity = new readonly class ($broken) implements AuditableEntityInterface {
            public function __construct(public AuditableEntityInterface $relation)
            {
            }
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Main'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $brokenClass = $broken::class;

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->callback(fn(array $new) => ($new['relation'] ?? null) === $brokenClass)
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testUninitializedTypedPropertyOnAuditedEntitySkippedNotCrashing(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public string $name = 'visible';
            public string $uninitialized;  // intentionally not set
            public function getId(): string { return 'e-1'; }
            public function __toString(): string { return 'Main'; }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
            ->method('buildAuditLog')
            ->with(
                AuditAction::Created,
                $entity,
                null,
                $this->callback(fn(array $new) => isset($new['name']) && !array_key_exists('uninitialized', $new))
            )
            ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testDisabledListenerDoesNothing(): void
    {
        $listener = new DoctrineAuditListener($this->auditService, enabled: false);

        $entity = $this->createAuditableEntity('e-1', 'Test');
        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([$entity]);
        // UoW should not even be consulted — but tolerate if it is.
        $this->unitOfWork->method('getEntityChangeSet')->willReturn([]);

        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testUpdateAndInsertInSameFlushBothBuffered(): void
    {
        $insertEntity = $this->createAuditableEntity('i-1', 'Insert');
        $updateEntity = $this->createAuditableEntity('u-1', 'Update');
        $insertLog = $this->createMock(AuditLog::class);
        $updateLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$insertEntity]);
        $this->scheduleUpdates([$updateEntity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')->with($updateEntity)->willReturn([
            'name' => ['old', 'new'],
        ]);

        $this->auditService->expects($this->exactly(2))
            ->method('buildAuditLog')
            ->willReturnCallback(function (AuditAction $action) use ($insertLog, $updateLog) {
                return $action === AuditAction::Created ? $insertLog : $updateLog;
            });

        $flushed = null;
        $this->auditService->expects($this->once())
            ->method('persistAndFlush')
            ->willReturnCallback(function (array $buffer) use (&$flushed) {
                $flushed = $buffer;
            });

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($insertEntity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));

        $this->assertCount(2, $flushed);
        $this->assertContains($insertLog, $flushed);
        $this->assertContains($updateLog, $flushed);
    }

    public function testBuffersClearedAfterPostFlush(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Test');
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->method('buildAuditLog')->willReturn($auditLog);
        // persistAndFlush should be called exactly once across both postFlush invocations.
        $this->auditService->expects($this->once())->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));

        // Subsequent postFlush with nothing buffered must be a no-op.
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyAllowsListedCreate(): void
    {
        $entity = new #[AuditOnly(AuditAction::Created)]
        class implements AuditableEntityInterface {
            public string $name = 'value';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $auditLog = $this->createMock(AuditLog::class);

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->expects($this->once())
                           ->method('buildAuditLog')
                           ->with(AuditAction::Created, $entity)
                           ->willReturn($auditLog);

        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyDeniesUnlistedUpdate(): void
    {
        $entity = new #[AuditOnly(AuditAction::Created)]
        class implements AuditableEntityInterface {
            public string $name = 'value';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);

        // Early-skip must avoid the change-set fetch entirely.
        $this->unitOfWork->expects($this->never())->method('getEntityChangeSet');
        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyDeniesUnlistedDelete(): void
    {
        $entity = new #[AuditOnly(AuditAction::Created)]
        class implements AuditableEntityInterface {
            public string $name = 'value';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([$entity]);

        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyAllowsMultipleActions(): void
    {
        $insertEntity = new #[AuditOnly(AuditAction::Created, AuditAction::Deleted)]
        class implements AuditableEntityInterface {
            public string $name = 'i';

            public function getId(): string
            {
                return 'i-1';
            }

            public function __toString(): string
            {
                return 'Insert';
            }
        };
        $updateEntity = new #[AuditOnly(AuditAction::Created, AuditAction::Deleted)]
        class implements AuditableEntityInterface {
            public string $name = 'u';

            public function getId(): string
            {
                return 'u-1';
            }

            public function __toString(): string
            {
                return 'Update';
            }
        };
        $deleteEntity = new #[AuditOnly(AuditAction::Created, AuditAction::Deleted)]
        class implements AuditableEntityInterface {
            public string $name = 'd';

            public function getId(): string
            {
                return 'd-1';
            }

            public function __toString(): string
            {
                return 'Delete';
            }
        };

        $this->scheduleInsertions([$insertEntity]);
        $this->scheduleUpdates([$updateEntity]);
        $this->scheduleDeletions([$deleteEntity]);

        // Updated is denied → change-set must never be fetched.
        $this->unitOfWork->expects($this->never())->method('getEntityChangeSet');

        $observed = [];
        $this->auditService->expects($this->exactly(2))
                           ->method('buildAuditLog')
                           ->willReturnCallback(function (AuditAction $action) use (&$observed) {
                               $observed[] = $action;
                               return $this->createMock(AuditLog::class);
                           });
        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($insertEntity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));

        $this->assertEqualsCanonicalizing(
            [AuditAction::Created, AuditAction::Deleted],
            $observed
        );
    }

    public function testAuditOnlyEmptyAuditsNothing(): void
    {
        $entity = new #[AuditOnly]
        class implements AuditableEntityInterface {
            public string $name = 'value';

            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([$entity]);
        $this->unitOfWork->expects($this->never())->method('getEntityChangeSet');

        $this->auditService->expects($this->never())->method('buildAuditLog');
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyAbsentAuditsAllActions(): void
    {
        // Regression guard: an entity without #[AuditOnly] keeps current behavior.
        $insertEntity = $this->createAuditableEntity('i-1', 'Insert');
        $updateEntity = $this->createAuditableEntity('u-1', 'Update');
        $deleteEntity = $this->createAuditableEntity('d-1', 'Delete');

        $this->scheduleInsertions([$insertEntity]);
        $this->scheduleUpdates([$updateEntity]);
        $this->scheduleDeletions([$deleteEntity]);
        $this->unitOfWork->method('getEntityChangeSet')
                         ->with($updateEntity)
                         ->willReturn(['name' => ['old', 'new']]);

        $this->auditService->expects($this->exactly(3))
                           ->method('buildAuditLog')
                           ->willReturn($this->createMock(AuditLog::class));
        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($insertEntity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyInheritedFromParent(): void
    {
        $entity = new AuditOnlyChildWithoutAttribute();

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);

        $this->unitOfWork->expects($this->never())->method('getEntityChangeSet');
        $this->auditService->expects($this->never())->method('buildAuditLog');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyChildOverridesParent(): void
    {
        $entity = new AuditOnlyChildWithUpdatedAttribute();

        $this->scheduleInsertions([]);
        $this->scheduleUpdates([$entity]);
        $this->scheduleDeletions([]);
        $this->unitOfWork->method('getEntityChangeSet')
                         ->with($entity)
                         ->willReturn(['name' => ['old', 'new']]);

        $this->auditService->expects($this->once())
                           ->method('buildAuditLog')
                           ->with(AuditAction::Updated, $entity)
                           ->willReturn($this->createMock(AuditLog::class));
        $this->auditService->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    public function testAuditOnlyReturningNullFromBuildAuditLogIsTolerated(): void
    {
        // Defense-in-depth: if the listener-level skip were ever bypassed
        // and AuditService denied the action, the listener must not push
        // null into the buffer.
        $entity = $this->createAuditableEntity('e-1', 'Test');

        $this->scheduleInsertions([$entity]);
        $this->scheduleUpdates([]);
        $this->scheduleDeletions([]);

        $this->auditService->method('buildAuditLog')->willReturn(null);
        $this->auditService->expects($this->never())->method('persistAndFlush');

        $this->listener->onFlush(new OnFlushEventArgs($this->entityManager));
        $this->listener->postPersist(new PostPersistEventArgs($entity, $this->entityManager));
        $this->listener->postFlush(new PostFlushEventArgs($this->entityManager));
    }

    /**
     * @param  array<int, object>  $entities
     */
    private function scheduleInsertions(array $entities): void
    {
        $this->unitOfWork->method('getScheduledEntityInsertions')->willReturn($entities);
    }

    /**
     * @param  array<int, object>  $entities
     */
    private function scheduleUpdates(array $entities): void
    {
        $this->unitOfWork->method('getScheduledEntityUpdates')->willReturn($entities);
    }

    /**
     * @param  array<int, object>  $entities
     */
    private function scheduleDeletions(array $entities): void
    {
        $this->unitOfWork->method('getScheduledEntityDeletions')->willReturn($entities);
    }

    private function createAuditableEntity(string $id, string $toString): AuditableEntityInterface
    {
        return new readonly class ($id, $toString) implements AuditableEntityInterface {
            public function __construct(
                private string $id,
                private string $str
            ) {}
            public function getId(): string { return $this->id; }
            public function __toString(): string { return $this->str; }
        };
    }
}

#[AuditOnly(AuditAction::Created)]
class AuditOnlyParentBase implements AuditableEntityInterface
{
    public string $name = 'value';

    public function getId(): string
    {
        return 'p-1';
    }

    public function __toString(): string
    {
        return 'Parent';
    }
}

class AuditOnlyChildWithoutAttribute extends AuditOnlyParentBase
{
}

#[AuditOnly(AuditAction::Updated)]
class AuditOnlyChildWithUpdatedAttribute extends AuditOnlyParentBase
{
}
