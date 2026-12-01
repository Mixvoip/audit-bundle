<?php

namespace Mixvoip\AuditBundle\Normalizer;

use Mixvoip\AuditBundle\Entity\AuditLog;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class AuditLogNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    public const string CHANGELOG = 'audit_log_changelog';
    public const string SUMMARY = 'audit_log_summary';

    /**
     * @param  string  $dateFormat
     */
    public function __construct(
        #[Autowire('%mixvoip_audit.date_format%')]
        private readonly string $dateFormat = 'Y-m-d H:i:s'
    ) {
    }

    /**
     * @inheritDoc
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof AuditLog;
    }

    /**
     * @inheritDoc
     *
     * @return array<class-string, bool>
     * @noinspection PhpArrayShapeCanBeAddedInspection ArrayShape is
     *               a PhpStorm-only attribute; the generic shape above
     *               carries the same info to PHPStan/Psalm without a new dep.
     */
    public function getSupportedTypes(?string $format): array
    {
        return [
            AuditLog::class => true,
        ];
    }

    /**
     * @inheritDoc
     *
     * @param  AuditLog  $data
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        if (in_array(self::CHANGELOG, $context, true)) {
            return $this->normalizeForChangelog($data);
        }

        if (in_array(self::SUMMARY, $context, true)) {
            return $this->normalizeForSummary($data);
        }

        return $this->normalizeDefault($data);
    }

    /**
     * Full normalization of the audit log.
     *
     * @param  AuditLog  $data
     *
     * @return array
     * @throws ExceptionInterface
     */
    protected function normalizeDefault(AuditLog $data): array
    {
        return [
            'id' => $data->getId(),
            'actionType' => $data->getActionType(),
            'entityType' => $data->getEntityType(),
            'entityId' => $data->getEntityId(),
            'userId' => $data->getUserId(),
            'userEmail' => $data->getUserEmail(),
            'ipAddress' => $data->getIpAddress(),
            'userAgent' => $data->getUserAgent(),
            'oldValues' => $data->getOldValues(),
            'newValues' => $data->getNewValues(),
            'metadata' => $data->getMetadata(),
            'createdAt' => $this->normalizeDateTime($data),
        ];
    }

    /**
     * Normalize the audit log for the changelog view.
     *
     * @param  AuditLog  $data
     *
     * @return array{
     *     id: string,
     *     actionType: string,
     *     userEmail: ?string,
     *     oldValues: ?array,
     *     newValues: ?array,
     *     createdAt: mixed
     * }
     * @throws ExceptionInterface
     * @noinspection PhpArrayShapeCanBeAddedInspection
     */
    protected function normalizeForChangelog(AuditLog $data): array
    {
        return [
            'id' => $data->getId(),
            'actionType' => $data->getActionType(),
            'userEmail' => $data->getUserEmail(),
            'oldValues' => $data->getOldValues(),
            'newValues' => $data->getNewValues(),
            'createdAt' => $this->normalizeDateTime($data),
        ];
    }

    /**
     * Normalize the audit log for the summary view.
     *
     * @param  AuditLog  $data
     *
     * @return array{
     *     id: string,
     *     type: string,
     *     userEmail: ?string,
     *     timeStamp: mixed,
     *     fields: list<int|string>
     * }
     * @throws ExceptionInterface
     * @noinspection PhpArrayShapeCanBeAddedInspection
     */
    protected function normalizeForSummary(AuditLog $data): array
    {
        $normalized = [
            'id' => $data->getId(),
            'type' => $data->getActionType(),
            'userEmail' => $data->getUserEmail(),
            'timeStamp' => $this->normalizeDateTime($data),
        ];

        $normalized['fields'] = [];
        $newValues = $data->getNewValues();
        if (!is_null($newValues)) {
            foreach ($newValues as $key => $value) {
                $normalized['fields'][] = $key;
            }
        }

        return $normalized;
    }

    /**
     * Normalize the createdAt datetime.
     *
     * @param  AuditLog  $data
     *
     * @return mixed
     * @throws ExceptionInterface
     */
    private function normalizeDateTime(AuditLog $data): mixed
    {
        return $this->normalizer->normalize(
            $data->getCreatedAt(),
            null,
            [DateTimeNormalizer::FORMAT_KEY => $this->dateFormat]
        );
    }
}
