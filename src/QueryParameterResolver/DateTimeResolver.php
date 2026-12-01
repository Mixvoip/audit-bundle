<?php

namespace Mixvoip\AuditBundle\QueryParameterResolver;

use DateMalformedStringException;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

class DateTimeResolver implements ValueResolverInterface
{
    /**
     * @param  ArgumentMetadata  $argument
     *
     * @return string
     */
    private function getName(ArgumentMetadata $argument): string
    {
        $attribute = $argument->getAttributesOfType(MapQueryParameter::class)[0];
        return $attribute->name ?? $argument->getName();
    }

    /**
     * @param  Request  $request
     * @param  ArgumentMetadata  $argument
     *
     * @return bool
     */
    private function supports(Request $request, ArgumentMetadata $argument): bool
    {
        return is_a($argument->getType(), DateTimeImmutable::class, true)
               && $request->query->has($this->getName($argument));
    }

    /**
     * @inheritDoc
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (!$this->supports($request, $argument)) {
            return [];
        }

        $name = $this->getName($argument);
        $value = $request->query->get($name);
        if (empty($value)) {
            if ($argument->isNullable()) {
                return [null];
            }

            throw $this->badRequestException($name);
        }

        try {
            $value = new DateTimeImmutable($value);
        } catch (DateMalformedStringException) {
            throw $this->badRequestException($name);
        }

        return [$value];
    }

    /**
     * @param  string  $parameter
     *
     * @return BadRequestException
     */
    private function badRequestException(string $parameter): BadRequestException
    {
        return new BadRequestException("Invalid date format for parameter: $parameter.");
    }
}
