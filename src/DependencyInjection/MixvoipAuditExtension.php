<?php

namespace Mixvoip\AuditBundle\DependencyInjection;

use Exception;
use Mixvoip\AuditBundle\Controller\AuditLogController;
use Mixvoip\AuditBundle\EventListener\DoctrineAuditListener;
use Mixvoip\AuditBundle\Interface\AuditUserResolverInterface;
use Mixvoip\AuditBundle\Service\AuditService;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Alias;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

class MixvoipAuditExtension extends Extension
{
    /**
     * @inheritDoc
     *
     * @throws Exception Bubbles from {@see YamlFileLoader::load()} if the
     *                   bundle's services.yaml cannot be parsed; container
     *                   build should fail loudly in that case.
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $container->setParameter('mixvoip_audit.backend_type_orm', true);

        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('services.yaml');

        $container->setParameter('mixvoip_audit.table_name', $config['table_name']);
        $container->setParameter('mixvoip_audit.date_format', $config['date_format']);

        // Configure custom user resolver
        if (!is_null($config['user_resolver'])) {
            $container->setAlias(AuditUserResolverInterface::class, $config['user_resolver']);
        }

        // Configure entity manager: the parameter holds the EM *name* (used by the
        // Doctrine mapping compiler pass to choose which EM owns the AuditLog mapping).
        // The alias resolves to the actual EM *service* and is injected into AuditService
        // so runtime persist+flush targets the same EM that holds the mapping.
        if (!is_null($config['entity_manager'])) {
            $container->setParameter('mixvoip_audit.entity_manager', $config['entity_manager']);
        }
        $emServiceId = $config['entity_manager'] === null
            ? 'doctrine.orm.default_entity_manager'
            : sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']);
        $container->setAlias('mixvoip_audit.entity_manager_service', new Alias($emServiceId, false));
        $container->getDefinition(AuditService::class)
            ->setArgument('$entityManager', new Reference('mixvoip_audit.entity_manager_service'));

        // Configure listener. `$enabled` is injected as a runtime constructor argument
        // (not a compile-time service removal) so it can be wired to an env placeholder
        // like `%env(bool:AUDIT_LISTENER_ENABLED)%`, which isn't resolved until runtime.
        $listenerDefinition = $container->getDefinition(DoctrineAuditListener::class);
        $listenerDefinition->setArgument('$enabled', $config['listener']['enabled']);
        $listenerDefinition->setArgument('$excludedFields', $config['listener']['excluded_fields']);

        // Configure controller
        $container->setParameter('mixvoip_audit.controller.enabled', $config['controller']['enabled']);
        $container->setParameter('mixvoip_audit.controller.path', $config['controller']['path']);
        $container->setParameter('mixvoip_audit.controller.role', $config['controller']['role']);
        $container->setParameter('mixvoip_audit.controller.action_enums', $config['controller']['action_enums']);

        if (!$config['controller']['enabled']) {
            $container->removeDefinition(AuditLogController::class);
        }
    }
}
