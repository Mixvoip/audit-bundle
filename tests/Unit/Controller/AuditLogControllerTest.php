<?php

namespace Mixvoip\AuditBundle\Tests\Unit\Controller;

use Mixvoip\AuditBundle\Controller\AuditLogController;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use Mixvoip\AuditBundle\Repository\AuditLogRepository;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use ReflectionMethod;
use stdClass;

class AuditLogControllerTest extends TestCase
{
    public function testResolveActionTypeReturnsNullForNullInput(): void
    {
        $this->assertNull($this->resolve(null));
    }

    public function testResolveActionTypeFallsBackToBuiltinWhenNoEnumsConfigured(): void
    {
        $this->assertSame(AuditAction::Created, $this->resolve('created'));
        $this->assertSame(AuditAction::Updated, $this->resolve('updated'));
    }

    public function testResolveActionTypeReturnsNullForUnknownActionWhenNoEnumsConfigured(): void
    {
        $this->assertNull($this->resolve('not-a-real-action'));
    }

    public function testResolveActionTypePrefersCustomEnumOverBuiltin(): void
    {
        // CustomAction also defines a 'created' case; the custom enum is tried first
        // so its value should win.
        $resolved = $this->resolve('created', [CustomAction::class]);

        $this->assertInstanceOf(CustomAction::class, $resolved);
        $this->assertSame(CustomAction::Created, $resolved);
    }

    public function testResolveActionTypeFallsBackToBuiltinWhenCustomEnumDoesNotMatch(): void
    {
        // 'updated' is not in CustomAction but IS in built-in AuditAction.
        $resolved = $this->resolve('updated', [CustomAction::class]);

        $this->assertSame(AuditAction::Updated, $resolved);
    }

    public function testResolveActionTypeTriesMultipleEnumsInOrder(): void
    {
        // 'archived' is only in OtherCustomAction; first enum returns null, second matches.
        $resolved = $this->resolve('archived', [CustomAction::class, OtherCustomAction::class]);

        $this->assertSame(OtherCustomAction::Archived, $resolved);
    }

    public function testResolveActionTypeSilentlySkipsNonBackedEnumClass(): void
    {
        // \stdClass is not a backed enum; must be skipped, not crash.
        $resolved = $this->resolve('created', [stdClass::class]);

        $this->assertSame(AuditAction::Created, $resolved);
    }

    public function testResolveActionTypeSilentlySkipsEnumNotImplementingInterface(): void
    {
        // NonAuditBackedEnum is a backed enum but does NOT implement AuditActionInterface.
        $resolved = $this->resolve('created', [NonAuditBackedEnum::class]);

        $this->assertSame(AuditAction::Created, $resolved);
    }

    public function testResolveActionTypeSilentlySkipsNonStringEntries(): void
    {
        $resolved = $this->resolve('created', [42, null, ['foo']]);

        $this->assertSame(AuditAction::Created, $resolved);
    }

    /**
     * @param  array<int, mixed>  $actionEnums
     */
    private function resolve(?string $actionType, array $actionEnums = []): ?AuditActionInterface
    {
        $repo = $this->createMock(AuditLogRepository::class);
        $controller = new AuditLogController($repo, 'ROLE_ADMIN', $actionEnums);

        try {
            $reflection = new ReflectionMethod(AuditLogController::class, 'resolveActionType');
            return $reflection->invoke($controller, $actionType);
        } catch (ReflectionException $e) {
            self::fail('Reflection failed: ' . $e->getMessage());
        }
    }
}

enum CustomAction: string implements AuditActionInterface
{
    case Created = 'created';
    case Custom = 'custom-action';

    public function value(): string
    {
        return $this->value;
    }
}

enum OtherCustomAction: string implements AuditActionInterface
{
    case Archived = 'archived';

    public function value(): string
    {
        return $this->value;
    }
}

enum NonAuditBackedEnum: string
{
    case Created = 'created';
}
