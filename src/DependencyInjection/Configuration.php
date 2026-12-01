<?php

namespace Mixvoip\AuditBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    /**
     * @inheritDoc
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('mixvoip_audit');

        $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('table_name')
                    ->defaultValue('audit_logs')
                ->end()
                ->scalarNode('date_format')
                    ->defaultValue('Y-m-d H:i:s')
                ->end()
                ->scalarNode('user_resolver')
                    ->defaultNull()
                    ->info('Service ID for custom AuditUserResolverInterface implementation')
                ->end()
                ->scalarNode('entity_manager')
                    ->defaultNull()
                    ->info('Doctrine entity manager name (defaults to the default EM)')
                ->end()
                ->arrayNode('listener')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultTrue()
                        ->end()
                        ->arrayNode('excluded_fields')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                            ->info('Field names to exclude from audit logging')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('controller')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultTrue()
                            ->info('Enable or disable the built-in audit log list endpoint')
                        ->end()
                        ->scalarNode('path')
                            ->defaultValue('/audit-logs')
                            ->info('Route path for the audit log list endpoint')
                        ->end()
                        ->scalarNode('role')
                            ->defaultValue('ROLE_ADMIN')
                            ->info('Security role required to access the endpoint')
                        ->end()
            ->arrayNode('action_enums')
            ->scalarPrototype()->end()
            ->defaultValue([])
            ->info(
                'FQCNs of AuditActionInterface-implementing backed enums to try (in order) when resolving the ?actionType query param. The built-in Mixvoip\AuditBundle\Enum\AuditAction is always tried as a fallback.'
            )
            ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
