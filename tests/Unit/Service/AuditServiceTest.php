<?php

namespace Mixvoip\AuditBundle\Tests\Unit\Service;

use Doctrine\ORM\EntityManagerInterface;
use Error;
use Mixvoip\AuditBundle\Attribute\AuditOnly;
use Mixvoip\AuditBundle\Entity\AuditLog;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Interface\AuditableEntityInterface;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use Mixvoip\AuditBundle\Interface\AuditUserInterface;
use Mixvoip\AuditBundle\Interface\AuditUserResolverInterface;
use Mixvoip\AuditBundle\Service\AuditService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\ServerBag;

enum AuditServiceTestCustomAction: string implements AuditActionInterface
{
    case Approved = 'approved';

    public function value(): string
    {
        return $this->value;
    }
}

class AuditServiceTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private AuditUserResolverInterface&MockObject $userResolver;
    private RequestStack $requestStack;
    private AuditService $auditService;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->userResolver = $this->createMock(AuditUserResolverInterface::class);
        $this->requestStack = new RequestStack();

        $this->auditService = new AuditService(
            $this->entityManager,
            $this->userResolver,
            $this->requestStack
        );
    }

    public function testLogPersistsAuditLog(): void
    {
        $entity = $this->createAuditableEntity('entity-123', 'Test Entity');
        $user = $this->createAuditUser('user-456', 'user@example.com');

        $this->userResolver->method('resolve')->willReturn($user);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getActionType() === 'created'
                    && $auditLog->getEntityId() === 'entity-123'
                    && $auditLog->getUserId() === 'user-456'
                    && $auditLog->getUserEmail() === 'user@example.com'
                    && $auditLog->getNewValues() === ['field' => 'value'];
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(
            AuditAction::Created,
            $entity,
            newValues: ['field' => 'value']
        );
    }

    public function testLogWithExplicitUser(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Entity');
        $explicitUser = $this->createAuditUser('explicit-user', 'explicit@example.com');

        $this->userResolver->expects($this->never())->method('resolve');

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getUserId() === 'explicit-user'
                    && $auditLog->getUserEmail() === 'explicit@example.com';
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(AuditAction::Updated, $entity, user: $explicitUser);
    }

    public function testLogWithNoUser(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Entity');

        $this->userResolver->method('resolve')->willReturn(null);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return is_null($auditLog->getUserId())
                    && is_null($auditLog->getUserEmail());
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(AuditAction::Deleted, $entity);
    }

    public function testLogCapturesHttpContext(): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getClientIp')->willReturn('10.0.0.1');

        $headers = new HeaderBag(['User-Agent' => 'TestBrowser/1.0']);
        $request->headers = $headers;

        $serverBag = new ServerBag([]);
        $request->server = $serverBag;

        $this->requestStack->push($request);

        $entity = $this->createAuditableEntity('e-1', 'Entity');
        $this->userResolver->method('resolve')->willReturn(null);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getIpAddress() === '10.0.0.1'
                    && $auditLog->getUserAgent() === 'TestBrowser/1.0';
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(AuditAction::Created, $entity);
    }

    public function testLogCapturesXRealIpHeader(): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getClientIp')->willReturn('10.0.0.1');

        $headers = new HeaderBag([]);
        $request->headers = $headers;

        $serverBag = new ServerBag(['HTTP_X_REAL_IP' => '203.0.113.50']);
        $request->server = $serverBag;

        $this->requestStack->push($request);

        $entity = $this->createAuditableEntity('e-1', 'Entity');
        $this->userResolver->method('resolve')->willReturn(null);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getIpAddress() === '203.0.113.50';
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(AuditAction::Created, $entity);
    }

    public function testLogCoercesIntIdToString(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public function getId(): int { return 42; }
            public function __toString(): string { return 'Int Entity'; }
        };

        $this->userResolver->method('resolve')->willReturn(null);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getEntityId() === '42';
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(AuditAction::Created, $entity);
    }

    public function testLogPassesThroughNullId(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public function getId(): ?int { return null; }
            public function __toString(): string { return 'Null Entity'; }
        };

        $this->userResolver->method('resolve')->willReturn(null);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getEntityId() === null;
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(AuditAction::Created, $entity);
    }

    public function testLogFailedAuthentication(): void
    {
        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getActionType() === 'failed_login'
                    && $auditLog->getUserEmail() === 'attacker@example.com'
                    && $auditLog->getMetadata() === 'Invalid credentials'
                    && $auditLog->getEntityType() === 'App\\Entity\\User'
                    && is_null($auditLog->getUserId())
                    && is_null($auditLog->getEntityId());
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $customAction = new readonly class ('failed_login') implements AuditActionInterface {
            public function __construct(private string $val)
            {
            }
            public function value(): string { return $this->val; }
        };

        $this->auditService->logFailedAuthentication(
            'attacker@example.com',
            'Invalid credentials',
            $customAction,
            'App\\Entity\\User'
        );
    }

    public function testBuildAuditLogReturnsPopulatedEntityWithoutPersist(): void
    {
        $entity = $this->createAuditableEntity('entity-789', 'Test Entity');
        $user = $this->createAuditUser('user-123', 'user@example.com');

        $this->userResolver->method('resolve')->willReturn($user);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $auditLog = $this->auditService->buildAuditLog(
            AuditAction::Updated,
            $entity,
            ['field' => 'old'],
            ['field' => 'new']
        );

        $this->assertSame('updated', $auditLog->getActionType());
        $this->assertSame('entity-789', $auditLog->getEntityId());
        $this->assertSame('user-123', $auditLog->getUserId());
        $this->assertSame('user@example.com', $auditLog->getUserEmail());
        $this->assertSame(['field' => 'old'], $auditLog->getOldValues());
        $this->assertSame(['field' => 'new'], $auditLog->getNewValues());
    }

    public function testPersistAndFlushPersistsEachAndFlushesOnce(): void
    {
        $logA = $this->createMock(AuditLog::class);
        $logB = $this->createMock(AuditLog::class);

        $persisted = [];
        $this->entityManager->expects($this->exactly(2))
            ->method('persist')
            ->willReturnCallback(function (AuditLog $log) use (&$persisted) {
                $persisted[] = $log;
            });
        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->persistAndFlush([$logA, $logB]);

        $this->assertSame([$logA, $logB], $persisted);
    }

    public function testPersistAndFlushIsNoopOnEmptyArray(): void
    {
        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $this->auditService->persistAndFlush([]);
    }

    public function testBuildAuditLogGuardsThrowingToStringWithClassAndIdFallback(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public function getId(): string { return 'broken-1'; }

            public function __toString(): string
            {
                throw new Error('uninitialized prop');
            }
        };

        $this->userResolver->method('resolve')->willReturn(null);

        $auditLog = $this->auditService->buildAuditLog(AuditAction::Created, $entity);

        $this->assertSame(sprintf('%s#broken-1', $entity::class), $auditLog->getMetadata());
        $this->assertSame('broken-1', $auditLog->getEntityId());
    }

    public function testBuildAuditLogGuardsThrowingToStringWithNullIdFallsBackToClass(): void
    {
        $entity = new class implements AuditableEntityInterface {
            public function getId(): ?string { return null; }

            public function __toString(): string
            {
                throw new Error('uninitialized prop');
            }
        };

        $this->userResolver->method('resolve')->willReturn(null);

        $auditLog = $this->auditService->buildAuditLog(AuditAction::Created, $entity);

        $this->assertSame($entity::class, $auditLog->getMetadata());
        $this->assertNull($auditLog->getEntityId());
    }

    public function testBuildAuditLogWithExplicitUserSkipsResolver(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Entity');
        $explicitUser = $this->createAuditUser('explicit-user', 'explicit@example.com');

        $this->userResolver->expects($this->never())->method('resolve');
        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $auditLog = $this->auditService->buildAuditLog(
            AuditAction::Created,
            $entity,
            user: $explicitUser
        );

        $this->assertSame('explicit-user', $auditLog->getUserId());
        $this->assertSame('explicit@example.com', $auditLog->getUserEmail());
    }

    public function testLogFailedAuthenticationDefaultEntityType(): void
    {
        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (AuditLog $auditLog) {
                return $auditLog->getEntityType() === 'authentication';
            }));

        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->logFailedAuthentication(
            'user@example.com',
            'Bad password',
            AuditAction::Read // Just using any action for the test
        );
    }

    public function testBuildAuditLogReturnsNullWhenAuditOnlyDeniesAction(): void
    {
        $entity = new #[AuditOnly(AuditAction::Created)]
        class implements AuditableEntityInterface {
            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };

        $this->userResolver->expects($this->never())->method('resolve');

        $result = $this->auditService->buildAuditLog(AuditAction::Read, $entity);

        $this->assertNull($result);
    }

    public function testBuildAuditLogReturnsAuditLogWhenAuditOnlyAllowsAction(): void
    {
        $entity = new #[AuditOnly(AuditAction::Created)]
        class implements AuditableEntityInterface {
            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $this->userResolver->method('resolve')->willReturn(null);

        $result = $this->auditService->buildAuditLog(AuditAction::Created, $entity);

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    public function testBuildAuditLogIgnoresMissingAuditOnly(): void
    {
        $entity = $this->createAuditableEntity('e-1', 'Test');
        $this->userResolver->method('resolve')->willReturn(null);

        // Without the attribute, every action returns an AuditLog.
        $this->assertInstanceOf(
            AuditLog::class,
            $this->auditService->buildAuditLog(AuditAction::Read, $entity)
        );
        $this->assertInstanceOf(
            AuditLog::class,
            $this->auditService->buildAuditLog(AuditAction::Created, $entity)
        );
    }

    public function testLogSkipsPersistAndFlushWhenDeniedByAuditOnly(): void
    {
        $entity = new #[AuditOnly(AuditAction::Created)]
        class implements AuditableEntityInterface {
            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $this->auditService->log(AuditAction::Read, $entity);
    }

    public function testLogSupportsCustomAuditActionInterface(): void
    {
        $entity = new #[AuditOnly(AuditServiceTestCustomAction::Approved)]
        class implements AuditableEntityInterface {
            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };
        $this->userResolver->method('resolve')->willReturn(null);

        // Allowed custom action persists.
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $this->auditService->log(AuditServiceTestCustomAction::Approved, $entity);
    }

    public function testLogDeniesUnlistedBundleActionWhenAuditOnlyListsCustom(): void
    {
        $entity = new #[AuditOnly(AuditServiceTestCustomAction::Approved)]
        class implements AuditableEntityInterface {
            public function getId(): string
            {
                return 'e-1';
            }

            public function __toString(): string
            {
                return 'Test';
            }
        };

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $this->auditService->log(AuditAction::Created, $entity);
    }

    private function createAuditableEntity(string $id, string $toString): AuditableEntityInterface
    {
        return new readonly class ($id, $toString) implements AuditableEntityInterface {
            public function __construct(private string $id, private string $str)
            {
            }
            public function getId(): string { return $this->id; }
            public function __toString(): string { return $this->str; }
        };
    }

    private function createAuditUser(string $id, string $email): AuditUserInterface
    {
        return new readonly class ($id, $email) implements AuditUserInterface {
            public function __construct(private string $id, private string $email)
            {
            }
            public function getAuditUserId(): ?string { return $this->id; }
            public function getAuditUserEmail(): ?string { return $this->email; }
        };
    }
}
