<?php

namespace Mixvoip\AuditBundle;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class MixvoipAuditBundle extends Bundle
{
    /**
     * @param  ContainerBuilder  $container
     *
     * @return void
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $entityDir = realpath(__DIR__ . '/Entity');

        $container->addCompilerPass(
            DoctrineOrmMappingsPass::createAttributeMappingDriver(
                ['Mixvoip\AuditBundle\Entity'],
                [$entityDir],
                ['mixvoip_audit.entity_manager'],
                'mixvoip_audit.backend_type_orm',
                // The mapping pass forwards `$reportFieldsWhereDeclared` positionally
                // to `AttributeDriver`. Doctrine ORM 3.x requires `true` (passing `false`
                // throws). On 2.x the flag is a no-op for AuditLog since it has no
                // inheritance. Passing `true` is correct on both.
                [],
                true
            )
        );
    }
}
