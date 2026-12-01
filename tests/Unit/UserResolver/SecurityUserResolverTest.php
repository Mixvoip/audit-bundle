<?php

namespace Mixvoip\AuditBundle\Tests\Unit\UserResolver;

use Mixvoip\AuditBundle\Interface\AuditUserInterface;
use Mixvoip\AuditBundle\UserResolver\SecurityUserResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

class SecurityUserResolverTest extends TestCase
{
    public function testResolveReturnsAuditUserWhenAvailable(): void
    {
        $user = new class implements AuditUserInterface, UserInterface {
            public function getAuditUserId(): ?string { return 'user-1'; }
            public function getAuditUserEmail(): ?string { return 'test@example.com'; }
            public function getRoles(): array { return ['ROLE_USER']; }
            public function eraseCredentials(): void {}
            public function getUserIdentifier(): string { return 'test@example.com'; }
        };

        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($user);

        $resolver = new SecurityUserResolver($security);
        $result = $resolver->resolve();

        $this->assertNotNull($result);
        $this->assertSame('user-1', $result->getAuditUserId());
        $this->assertSame('test@example.com', $result->getAuditUserEmail());
    }

    public function testResolveReturnsNullWhenNoUser(): void
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(null);

        $resolver = new SecurityUserResolver($security);

        $this->assertNull($resolver->resolve());
    }

    public function testResolveReturnsNullWhenUserDoesNotImplementInterface(): void
    {
        $user = new class implements UserInterface {
            public function getRoles(): array { return ['ROLE_USER']; }
            public function eraseCredentials(): void {}
            public function getUserIdentifier(): string { return 'test'; }
        };

        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn($user);

        $resolver = new SecurityUserResolver($security);

        $this->assertNull($resolver->resolve());
    }
}
