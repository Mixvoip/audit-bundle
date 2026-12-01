<?php

/**
 * @noinspection PhpMultipleClassDeclarationsInspection ServiceEntityRepository
 *               is declared in both doctrine/orm and doctrine/doctrine-bundle;
 *               PhpStorm flags the overlap on imports and parent:: calls but
 *               only one definition is loaded at runtime via composer's PSR-4
 *               ordering.
 */

namespace Mixvoip\AuditBundle\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Mixvoip\AuditBundle\Entity\AuditLog;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;

/**
 * @extends ServiceEntityRepository<AuditLog>
 *
 * @method AuditLog|null find($id, $lockMode = null, $lockVersion = null)
 * @method AuditLog|null findOneBy(array $criteria, array $orderBy = null)
 * @method AuditLog[]    findAll()
 * @method AuditLog[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class AuditLogRepository extends ServiceEntityRepository
{
    /**
     * @inheritDoc
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /**
     * Find all audit logs for a paginated list.
     *
     * @param  string  $search
     * @param  int  $page
     * @param  int  $limit
     * @param  string|null  $userId
     * @param  AuditActionInterface|null  $actionType
     * @param  DateTimeImmutable|null  $startDate
     * @param  DateTimeImmutable|null  $endDate
     *
     * @return AuditLog[]
     */
    public function findForPaginatedList(
        string $search = "",
        int $page = 1,
        int $limit = 50,
        ?string $userId = null,
        ?AuditActionInterface $actionType = null,
        ?DateTimeImmutable $startDate = null,
        ?DateTimeImmutable $endDate = null
    ): array {
        $qb = $this->createQueryBuilder('a')
                   ->orderBy('a.createdAt', 'DESC')
                   ->setFirstResult(($page - 1) * $limit)
                   ->setMaxResults($limit);

        if ($search !== "") {
            $orX = $qb->expr()->orX(
                "a.id LIKE :exactSearch",
                "a.entityType LIKE :vagueSearch",
                "a.metadata LIKE :vagueSearch",
                "a.entityId LIKE :exactSearch",
                "a.entityId LIKE :entitySearchStart",
                "a.entityId LIKE :entitySearchEnd",
                "a.ipAddress LIKE :exactSearch",
                "a.userEmail LIKE :search",
            );

            $qb->andWhere($orX)
               ->setParameter('exactSearch', $search)
               ->setParameter('vagueSearch', "%$search%")
               ->setParameter('entitySearchEnd', "%_" . $search)
               ->setParameter('entitySearchStart', $search . "_%")
               ->setParameter('search', "$search%");
        }

        if (!is_null($userId)) {
            $qb->andWhere('a.userId = :userId')
               ->setParameter('userId', $userId);
        }

        if (!is_null($actionType)) {
            $qb->andWhere('a.actionType = :actionType')
               ->setParameter('actionType', $actionType->value());
        }

        if (!is_null($startDate)) {
            $qb->andWhere('a.createdAt >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if (!is_null($endDate)) {
            $qb->andWhere('a.createdAt <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        return $qb->getQuery()
                  ->getResult();
    }

    /**
     * Find audit logs for a specific entity.
     *
     * @param  string  $entityClass
     * @param  string  $entityId
     * @param  AuditActionInterface|null  $actionType
     * @param  int|null  $limit
     *
     * @return AuditLog[]
     */
    public function findByEntity(
        string $entityClass,
        string $entityId,
        ?AuditActionInterface $actionType = null,
        ?int $limit = null
    ): array {
        $qb = $this->createQueryBuilder('a')
                   ->where('a.entityType = :entityClass')
                   ->andWhere('a.entityId = :id')
                   ->setParameter('entityClass', $entityClass)
                   ->setParameter('id', $entityId)
                   ->orderBy('a.createdAt', 'DESC');

        if (!is_null($actionType)) {
            $qb->andWhere('a.actionType = :actionType')
               ->setParameter('actionType', $actionType->value());
        }

        if (!is_null($limit)) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Find AuditLogs by ids, returns only provided fields.
     *
     * @param  string[]  $ids
     * @param  string[]  $fields
     * @param  string  $alias
     *
     * @return AuditLog[]
     */
    public function findByIds(array $ids, array $fields, string $alias = "a"): array
    {
        return $this->createQueryBuilder($alias, "$alias.id")
                    ->select($fields)
                    ->where("$alias.id IN (:ids)")
                    ->setParameter('ids', $ids)
                    ->getQuery()
                    ->getResult();
    }
}
