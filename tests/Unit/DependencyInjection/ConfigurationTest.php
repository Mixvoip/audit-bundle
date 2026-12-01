<?php

namespace Mixvoip\AuditBundle\Tests\Unit\DependencyInjection;

use Mixvoip\AuditBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

class ConfigurationTest extends TestCase
{
    public function testDefaultConfiguration(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertSame('audit_logs', $config['table_name']);
        $this->assertSame('Y-m-d H:i:s', $config['date_format']);
        $this->assertNull($config['user_resolver']);
        $this->assertNull($config['entity_manager']);
        $this->assertTrue($config['listener']['enabled']);
        $this->assertSame([], $config['listener']['excluded_fields']);
        $this->assertTrue($config['controller']['enabled']);
        $this->assertSame('/audit-logs', $config['controller']['path']);
        $this->assertSame('ROLE_ADMIN', $config['controller']['role']);
        $this->assertSame([], $config['controller']['action_enums']);
    }

    public function testCustomConfiguration(): void
    {
        $config = $this->processConfiguration([
            'mixvoip_audit' => [
                'table_name' => 'app_audit',
                'date_format' => 'd/m/Y H:i',
                'user_resolver' => 'app.custom_user_resolver',
                'entity_manager' => 'audit',
                'listener' => [
                    'enabled' => true,
                    'excluded_fields' => ['password', 'encryptedKey'],
                ],
                'controller' => [
                    'enabled' => true,
                    'path' => '/api/v1/audit',
                    'role' => 'ROLE_SUPER_ADMIN',
                    'action_enums' => [
                        'App\\Enum\\AppAction',
                        'App\\Enum\\OtherAction',
                    ],
                ],
            ],
        ]);

        $this->assertSame('app_audit', $config['table_name']);
        $this->assertSame('d/m/Y H:i', $config['date_format']);
        $this->assertSame('app.custom_user_resolver', $config['user_resolver']);
        $this->assertSame('audit', $config['entity_manager']);
        $this->assertTrue($config['listener']['enabled']);
        $this->assertSame(['password', 'encryptedKey'], $config['listener']['excluded_fields']);
        $this->assertTrue($config['controller']['enabled']);
        $this->assertSame('/api/v1/audit', $config['controller']['path']);
        $this->assertSame('ROLE_SUPER_ADMIN', $config['controller']['role']);
        $this->assertSame(
            ['App\\Enum\\AppAction', 'App\\Enum\\OtherAction'],
            $config['controller']['action_enums']
        );
    }

    public function testDisabledListener(): void
    {
        $config = $this->processConfiguration([
            'mixvoip_audit' => [
                'listener' => ['enabled' => false],
            ],
        ]);

        $this->assertFalse($config['listener']['enabled']);
    }

    public function testDisabledController(): void
    {
        $config = $this->processConfiguration([
            'mixvoip_audit' => [
                'controller' => ['enabled' => false],
            ],
        ]);

        $this->assertFalse($config['controller']['enabled']);
    }

    private function processConfiguration(array $configs): array
    {
        $processor = new Processor();
        return $processor->processConfiguration(new Configuration(), $configs);
    }
}
