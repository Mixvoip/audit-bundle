<?php

namespace Mixvoip\AuditBundle\Controller;

use BackedEnum;
use DateTimeImmutable;
use Mixvoip\AuditBundle\Dto\PaginatedResponse;
use Mixvoip\AuditBundle\Enum\AuditAction;
use Mixvoip\AuditBundle\Interface\AuditActionInterface;
use Mixvoip\AuditBundle\QueryParameterResolver\DateTimeResolver;
use Mixvoip\AuditBundle\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;

class AuditLogController extends AbstractController
{
    /**
     * @param  AuditLogRepository  $auditLogRepository
     * @param  string  $role
     * @param  array<int, class-string<AuditActionInterface&BackedEnum>>  $actionEnums
     */
    public function __construct(
        protected readonly AuditLogRepository $auditLogRepository,
        #[Autowire('%mixvoip_audit.controller.role%')]
        private readonly string $role = 'ROLE_ADMIN',
        #[Autowire('%mixvoip_audit.controller.action_enums%')]
        private readonly array $actionEnums = []
    ) {
    }

    /**
     * Get a paginated list of audit logs.
     *
     * @param  Request  $request
     * @param  string  $search
     * @param  int  $page
     * @param  int  $limit
     * @param  string|null  $userId
     * @param  string|null  $actionType
     * @param  DateTimeImmutable|null  $startDate
     * @param  DateTimeImmutable|null  $endDate
     *
     * @return JsonResponse
     */
    public function list(
        Request $request,
        #[MapQueryParameter] string $search = '',
        #[MapQueryParameter] int $page = 1,
        #[MapQueryParameter] int $limit = 50,
        #[MapQueryParameter] ?string $userId = null,
        #[MapQueryParameter] ?string $actionType = null,
        #[MapQueryParameter(resolver: DateTimeResolver::class)] ?DateTimeImmutable $startDate = null,
        #[MapQueryParameter(resolver: DateTimeResolver::class)] ?DateTimeImmutable $endDate = null
    ): JsonResponse {
        $this->denyAccessUnlessGranted($this->role);

        $resolvedActionType = $this->resolveActionType($actionType);

        $auditLogs = $this->auditLogRepository->findForPaginatedList(
            $search,
            $page,
            $limit + 1,
            $userId,
            $resolvedActionType,
            $startDate,
            $endDate
        );

        $hasNextPage = count($auditLogs) > $limit;

        if ($hasNextPage) {
            array_pop($auditLogs);
        }

        $baseUrl = $request->getSchemeAndHttpHost() . $request->getPathInfo();

        $queryParams = array_filter(
            [
                'search' => $search !== '' ? $search : null,
                'limit' => $limit,
                'userId' => $userId,
                'actionType' => $actionType,
                'startDate' => $startDate?->format('Y-m-d H:i:s'),
                'endDate' => $endDate?->format('Y-m-d H:i:s'),
            ],
            fn($value) => !is_null($value)
        );

        $paginatedResponse = PaginatedResponse::create($auditLogs, $page, $hasNextPage, $baseUrl, $queryParams);

        return $this->json($paginatedResponse);
    }

    /**
     * Resolve the action type string to an AuditActionInterface.
     *
     * The primary extension path is the `controller.action_enums` config key
     * (register additional AuditActionInterface backed enums there); this method
     * loops through them in order and falls back to the built-in AuditAction.
     *
     * Override this method only when the custom case needs logic rather than
     * data (e.g. DB lookup, per-request dispatch). Subclasses must also register
     * a `Mixvoip\AuditBundle\Controller\AuditLogController` alias pointing at
     * themselves so the route loader dispatches to the subclass.
     *
     * @param  string|null  $actionType
     *
     * @return AuditActionInterface|null
     */
    protected function resolveActionType(?string $actionType): ?AuditActionInterface
    {
        if (is_null($actionType)) {
            return null;
        }

        foreach ($this->actionEnums as $enumClass) {
            if (!is_string($enumClass)) {
                continue;
            }
            // Silently skip misconfigured entries rather than failing the request.
            // Valid entries are backed enums implementing AuditActionInterface.
            if (!is_subclass_of($enumClass, BackedEnum::class)
                || !is_a($enumClass, AuditActionInterface::class, true)
            ) {
                continue;
            }

            $resolved = $enumClass::tryFrom($actionType);
            if ($resolved !== null) {
                return $resolved;
            }
        }

        return AuditAction::tryFrom($actionType);
    }
}
