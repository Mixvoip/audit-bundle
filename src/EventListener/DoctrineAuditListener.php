<?php

namespace Mixvoip\AuditBundle\EventListener;

use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Events;
use Mixvoip\AuditBundle\Attribute\AuditIgnore;
use Mixvoip\AuditBundle\Attribute\AuditMask;
use Mixvoip\AuditBundle\Attribute\AuditOnly;
use Mixvoip\AuditBundle\Entity\AuditLog;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Interface\AuditableEntityInterface;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use Mixvoip\AuditBundle\Service\AuditService;
use ReflectionClass;
use ReflectionProperty;
use Throwable;

#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postFlush)]
class DoctrineAuditListener
{
    private const string MASK_PLACEHOLDER = '[CHANGED]';

    /** @var array<int, AuditableEntityInterface> */
    private array $pendingInserts = [];

    /** @var AuditLog[] */
    private array $auditLogBuffer = [];

    /** @var array<class-string, AuditActionInterface[]|null> */
    private array $auditOnlyCache = [];

    /**
     * @param  AuditService  $auditService
     * @param  bool  $enabled        When false, all event handlers no-op. Resolved at
     *                               runtime so it can be wired from an env variable.
     * @param  string[]  $excludedFields
     */
    public function __construct(
        private readonly AuditService $auditService,
        private readonly bool $enabled = true,
        private readonly array $excludedFields = []
    ) {
    }

    /**
     * Collect audit data for pending updates and deletions; record pending
     * insertions for later ID fixup in postPersist.
     *
     * @param  OnFlushEventArgs  $args
     *
     * @return void
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        if (!$this->enabled) {
            return;
        }

        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if (!($entity instanceof AuditableEntityInterface)) {
                continue;
            }
            if (!$this->isActionAllowed($entity, AuditAction::Created)) {
                continue;
            }
            $this->pendingInserts[spl_object_id($entity)] = $entity;
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!($entity instanceof AuditableEntityInterface)) {
                continue;
            }
            if (!$this->isActionAllowed($entity, AuditAction::Updated)) {
                continue;
            }

            $changeSet = $uow->getEntityChangeSet($entity);
            $reflection = new ReflectionClass($entity);
            $ignoredProperties = $this->getIgnoredProperties($reflection);
            $maskedProperties = $this->getMaskedProperties($reflection);

            $oldValues = [];
            $newValues = [];
            foreach ($changeSet as $fieldName => [$old, $new]) {
                if (in_array($fieldName, $this->excludedFields, true)) {
                    continue;
                }
                if (isset($ignoredProperties[$fieldName])) {
                    continue;
                }
                if (isset($maskedProperties[$fieldName])) {
                    $oldValues[$fieldName] = self::MASK_PLACEHOLDER;
                    $newValues[$fieldName] = self::MASK_PLACEHOLDER;
                    continue;
                }
                $oldValues[$fieldName] = $this->formatValue($old);
                $newValues[$fieldName] = $this->formatValue($new);
            }

            if ($oldValues === []) {
                continue;
            }

            $auditLog = $this->auditService->buildAuditLog(
                AuditAction::Updated,
                $entity,
                $oldValues,
                $newValues
            );
            if ($auditLog !== null) {
                $this->auditLogBuffer[] = $auditLog;
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if (!($entity instanceof AuditableEntityInterface)) {
                continue;
            }
            if (!$this->isActionAllowed($entity, AuditAction::Deleted)) {
                continue;
            }

            $oldValues = $this->extractEntityData($entity);

            $auditLog = $this->auditService->buildAuditLog(
                AuditAction::Deleted,
                $entity,
                $oldValues
            );
            if ($auditLog !== null) {
                $this->auditLogBuffer[] = $auditLog;
            }
        }
    }

    /**
     * Build the Created AuditLog for entities recorded in onFlush, now that
     * the generated ID is available.
     *
     * @param  PostPersistEventArgs  $args
     *
     * @return void
     */
    public function postPersist(PostPersistEventArgs $args): void
    {
        if (!$this->enabled) {
            return;
        }

        $oid = spl_object_id($args->getObject());

        if (!isset($this->pendingInserts[$oid])) {
            return;
        }

        $entity = $this->pendingInserts[$oid];
        unset($this->pendingInserts[$oid]);

        $newValues = $this->extractEntityData($entity);

        $auditLog = $this->auditService->buildAuditLog(
            AuditAction::Created,
            $entity,
            null,
            $newValues
        );
        if ($auditLog !== null) {
            $this->auditLogBuffer[] = $auditLog;
        }
    }

    /**
     * Persist and flush all buffered AuditLogs in a single clean flush cycle.
     *
     * @param  PostFlushEventArgs  $args  Required by the Doctrine listener
     *                                    contract; the audit service uses its
     *                                    own (potentially separate) EM, so
     *                                    the source flush's args are unused.
     *
     * @return void
     * @noinspection PhpUnusedParameterInspection
     */
    public function postFlush(PostFlushEventArgs $args): void
    {
        if (!$this->enabled) {
            return;
        }

        if ($this->auditLogBuffer === []) {
            return;
        }

        $buffer = $this->auditLogBuffer;
        $this->auditLogBuffer = [];
        $this->pendingInserts = [];

        $this->auditService->persistAndFlush($buffer);
    }

    /**
     * Resolve whether $action is permitted for $entity per its #[AuditOnly]
     * attribute, walking the parent chain so a base class declaration
     * propagates to subclasses unless overridden. Result is memoized per
     * class-string for the lifetime of the listener.
     *
     * @param  AuditableEntityInterface  $entity
     * @param  AuditActionInterface  $action
     *
     * @return bool
     */
    private function isActionAllowed(AuditableEntityInterface $entity, AuditActionInterface $action): bool
    {
        $class = $entity::class;

        if (!array_key_exists($class, $this->auditOnlyCache)) {
            $this->auditOnlyCache[$class] = $this->resolveAuditOnlyActions(new ReflectionClass($entity));
        }

        $allowed = $this->auditOnlyCache[$class];

        if ($allowed === null) {
            return true;
        }

        return in_array($action, $allowed, true);
    }

    /**
     * Walk $reflection and its parents looking for the first #[AuditOnly]
     * attribute.
     *
     * @param  ReflectionClass  $reflection
     *
     * @return AuditActionInterface[]|null Null when no attribute was found
     *                                     anywhere in the chain (audit all).
     */
    private function resolveAuditOnlyActions(ReflectionClass $reflection): ?array
    {
        while ($reflection !== false) {
            $attributes = $reflection->getAttributes(AuditOnly::class);
            if ($attributes !== []) {
                return $attributes[0]->newInstance()->getActions();
            }
            $reflection = $reflection->getParentClass();
        }

        return null;
    }

    /**
     * Extract data from entity for logging.
     *
     * @param  object  $entity
     *
     * @return array
     */
    private function extractEntityData(object $entity): array
    {
        $data = [];
        $reflection = new ReflectionClass($entity);
        $properties = $this->getAllPropertiesIncludingInherited($reflection);

        foreach ($properties as $property) {
            $propertyName = $property->getName();

            if (in_array($propertyName, $this->excludedFields, true)) {
                continue;
            }

            if ($property->getAttributes(AuditIgnore::class) !== []) {
                continue;
            }

            if ($property->getAttributes(AuditMask::class) !== []) {
                $data[$propertyName] = self::MASK_PLACEHOLDER;
                continue;
            }

            try {
                if ($property->hasType() && !$property->isInitialized($entity)) {
                    continue;
                }

                $value = $property->getValue($entity);

                $formattedValue = $this->formatValue($value);
                $data[$propertyName] = $formattedValue;
            } catch (Throwable) {
                // Swallow *any* extraction failure (including Error, e.g. uninitialized
                // typed properties on proxies or partially-hydrated related entities).
                // Audit is best-effort: a missing field is better than crashing the
                // host app's flush.
            }
        }

        return $data;
    }

    /**
     * Get all properties from a class including inherited properties from parent classes.
     *
     * @param  ReflectionClass  $reflection
     *
     * @return ReflectionProperty[]
     */
    private function getAllPropertiesIncludingInherited(ReflectionClass $reflection): array
    {
        $properties = [];

        // Start with current class and walk up the inheritance chain
        $currentClass = $reflection;

        while ($currentClass !== false) {
            $classProperties = $currentClass->getProperties(
                ReflectionProperty::IS_PUBLIC |
                ReflectionProperty::IS_PROTECTED |
                ReflectionProperty::IS_PRIVATE
            );

            foreach ($classProperties as $property) {
                // Avoid duplicates (in case of property overriding)
                $propertyName = $property->getName();
                if (!isset($properties[$propertyName])) {
                    $properties[$propertyName] = $property;
                }
            }

            // Move to parent class
            $currentClass = $currentClass->getParentClass();
        }

        return array_values($properties);
    }

    /**
     * Return the set of property names on $reflection (including inherited)
     * that carry the #[AuditIgnore] attribute. Keys are property names.
     *
     * @param  ReflectionClass  $reflection
     *
     * @return array<string, true>
     */
    private function getIgnoredProperties(ReflectionClass $reflection): array
    {
        $ignored = [];
        foreach ($this->getAllPropertiesIncludingInherited($reflection) as $property) {
            if ($property->getAttributes(AuditIgnore::class) !== []) {
                $ignored[$property->getName()] = true;
            }
        }
        return $ignored;
    }

    /**
     * Return the set of property names on $reflection (including inherited)
     * that carry the #[AuditMask] attribute. Properties also carrying
     * #[AuditIgnore] should be filtered out by the caller before consulting
     * this map, since ignore takes precedence.
     *
     * @param  ReflectionClass  $reflection
     *
     * @return array<string, true>
     */
    private function getMaskedProperties(ReflectionClass $reflection): array
    {
        $masked = [];
        foreach ($this->getAllPropertiesIncludingInherited($reflection) as $property) {
            if ($property->getAttributes(AuditMask::class) !== []) {
                $masked[$property->getName()] = true;
            }
        }
        return $masked;
    }

    /**
     * Format a value consistently for audit logging.
     *
     * @param  mixed  $value
     *
     * @return mixed
     */
    private function formatValue(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof AuditableEntityInterface) {
            try {
                return (string) $value;
            } catch (Throwable) {
                // __toString() crashed — most commonly because the related entity
                // is a not-yet-hydrated proxy or a pending-insert with uninitialized
                // typed properties. Fall back to class#id when id is safely
                // readable, otherwise just the class.
                try {
                    $id = $value->getId();
                    return $id === null ? $value::class : sprintf('%s#%s', $value::class, $id);
                } catch (Throwable) {
                    return $value::class;
                }
            }
        }

        // Base64-encode binary strings that are not valid UTF-8
        if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            return base64_encode($value);
        }

        return $value;
    }
}
