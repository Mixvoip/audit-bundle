<?php

namespace Mixvoip\AuditBundle\Routing;

use Mixvoip\AuditBundle\Controller\AuditLogController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

class AuditRouteLoader
{
    private bool $loaded = false;

    /**
     * @param  bool  $enabled
     * @param  string  $path
     */
    public function __construct(
        #[Autowire('%mixvoip_audit.controller.enabled%')]
        private readonly bool $enabled,
        #[Autowire('%mixvoip_audit.controller.path%')]
        private readonly string $path
    ) {
    }

    /**
     * Load the audit log routes.
     *
     * @return RouteCollection
     */
    public function __invoke(): RouteCollection
    {
        $routes = new RouteCollection();

        if ($this->loaded || !$this->enabled) {
            return $routes;
        }

        $route = new Route(
            $this->path,
            ['_controller' => AuditLogController::class . '::list'],
            methods: ['GET']
        );

        $routes->add('mixvoip_audit_list', $route);
        $this->loaded = true;

        return $routes;
    }
}
