<?php

namespace Mixvoip\AuditBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Mixvoip\AuditBundle\Attribute\AuditOnly;
use Mixvoip\AuditBundle\Entity\AuditLog;
use Mixvoip\AuditBundle\Interface\AuditableEntityInterface;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use Mixvoip\AuditBundle\Interface\AuditUserInterface;
use Mixvoip\AuditBundle\Interface\AuditUserResolverInterface;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Throwable;

readonly class AuditService
{
    /**
     * @param  EntityManagerInterface  $entityManager
     * @param  AuditUserResolverInterface  $userResolver
     * @param  RequestStack  $requestStack
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AuditUserResolverInterface $userResolver,
        private RequestStack $requestStack
    ) {
    }

    /**
     * Build an AuditLog entity populated with request/user context.
     *
     * Returns null when the entity carries an #[AuditOnly] attribute that
     * does not list the requested action; callers must treat null as
     * "skip this audit".
     *
     * Does NOT persist or flush. Callers that need immediate persistence should
     * use {@see log()} or {@see logFailedAuthentication()}; the Doctrine
     * listener uses this factory to stage entries for a deferred flush.
     *
     * @param  AuditActionInterface  $auditAction
     * @param  AuditableEntityInterface  $auditableEntity
     * @param  array|null  $oldValues
     * @param  array|null  $newValues
     * @param  AuditUserInterface|null  $user
     *
     * @return AuditLog|null
     */
    public function buildAuditLog(
        AuditActionInterface $auditAction,
        AuditableEntityInterface $auditableEntity,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?AuditUserInterface $user = null
    ): ?AuditLog
    {
        if (!$this->isActionAllowed($auditableEntity, $auditAction)) {
            return null;
        }

        $currentUser = $user ?? $this->userResolver->resolve();

        $userId = null;
        $userEmail = null;

        if (!is_null($currentUser)) {
            $userId = $currentUser->getAuditUserId();
            $userEmail = $currentUser->getAuditUserEmail();
        }

        $ipAddress = null;
        $userAgent = null;

        $request = $this->requestStack->getCurrentRequest();
        if (!is_null($request)) {
            $ipAddress = static::getClientIp($request);
            $userAgent = $request->headers->get('User-Agent');
        }

        $entityId = $auditableEntity->getId();

        // Guarded string cast: when postPersist fires during a flush that still has
        // interdependent pending inserts, the audited entity's __toString() may touch
        // a typed property that isn't initialized yet, which throws \Error. Audit is
        // best-effort infrastructure; fall back to a Class#id label rather than
        // crashing the host app's flush.
        try {
            $metadata = (string) $auditableEntity;
        } catch (Throwable) {
            $metadata = $entityId === null
                ? $auditableEntity::class
                : sprintf('%s#%s', $auditableEntity::class, $entityId);
        }

        return new AuditLog()->setUserId($userId)
                             ->setEntityId($entityId === null ? null : (string) $entityId)
                             ->setEntityType($auditableEntity::class)
                             ->setOldValues($oldValues)
                             ->setNewValues($newValues)
                             ->setMetadata($metadata)
                             ->setIpAddress($ipAddress)
                             ->setUserAgent($userAgent)
                             ->setActionType($auditAction)
                             ->setUserEmail($userEmail);
    }

    /**
     * Log an audit event.
     *
     * @param  AuditActionInterface  $auditAction
     * @param  AuditableEntityInterface  $auditableEntity
     * @param  array|null  $oldValues
     * @param  array|null  $newValues
     * @param  AuditUserInterface|null  $user
     *
     * @return void
     */
    public function log(
        AuditActionInterface $auditAction,
        AuditableEntityInterface $auditableEntity,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?AuditUserInterface $user = null
    ): void {
        $auditLog = $this->buildAuditLog($auditAction, $auditableEntity, $oldValues, $newValues, $user);

        if ($auditLog === null) {
            return;
        }

        $this->entityManager->persist($auditLog);
        $this->entityManager->flush();
    }

    /**
     * Log a failed authentication attempt.
     *
     * @param  string  $identifier
     * @param  string  $response
     * @param  AuditActionInterface  $auditAction
     * @param  string|null  $entityType
     *
     * @return void
     */
    public function logFailedAuthentication(
        string $identifier,
        string $response,
        AuditActionInterface $auditAction,
        ?string $entityType = null
    ): void {
        $ipAddress = null;
        $userAgent = null;

        $request = $this->requestStack->getCurrentRequest();
        if (!is_null($request)) {
            $ipAddress = static::getClientIp($request);
            $userAgent = $request->headers->get('User-Agent');
        }

        $auditLog = new AuditLog()->setUserId(null)
                                  ->setEntityId(null)
                                  ->setEntityType($entityType ?? 'authentication')
                                  ->setOldValues(null)
                                  ->setNewValues(null)
                                  ->setMetadata($response)
                                  ->setIpAddress($ipAddress)
                                  ->setUserAgent($userAgent)
                                  ->setActionType($auditAction)
                                  ->setUserEmail($identifier);

        $this->entityManager->persist($auditLog);
        $this->entityManager->flush();
    }

    /**
     * Persist and flush a batch of AuditLog entities on the configured audit EM.
     *
     * Used by {@see DoctrineAuditListener::postFlush()} to write buffered entries
     * in a single clean flush cycle, after the outer (audited) flush has committed.
     *
     * @param  AuditLog[]  $auditLogs
     *
     * @return void
     */
    public function persistAndFlush(array $auditLogs): void
    {
        if ($auditLogs === []) {
            return;
        }

        foreach ($auditLogs as $auditLog) {
            $this->entityManager->persist($auditLog);
        }
        $this->entityManager->flush();
    }

    /**
     * Resolve whether $action is permitted for $entity per its #[AuditOnly]
     * attribute, walking the parent chain so a base class declaration
     * propagates to subclasses unless overridden. Entities without the
     * attribute anywhere in the chain audit every action.
     *
     * @param  AuditableEntityInterface  $entity
     * @param  AuditActionInterface  $action
     *
     * @return bool
     */
    private function isActionAllowed(AuditableEntityInterface $entity, AuditActionInterface $action): bool
    {
        $reflection = new ReflectionClass($entity);

        while ($reflection !== false) {
            $attributes = $reflection->getAttributes(AuditOnly::class);
            if ($attributes !== []) {
                return in_array($action, $attributes[0]->newInstance()->getActions(), true);
            }
            $reflection = $reflection->getParentClass();
        }

        return true;
    }

    /**
     * Get the real client IP address.
     *
     * @param  Request  $request
     *
     * @return string|null
     */
    public static function getClientIp(Request $request): ?string
    {
        $realIp = $request->server->get('HTTP_X_REAL_IP');
        if (!empty($realIp) && filter_var($realIp, FILTER_VALIDATE_IP)) {
            return $realIp;
        }

        return $request->getClientIp();
    }
}
