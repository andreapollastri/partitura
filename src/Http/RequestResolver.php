<?php

declare(strict_types=1);

namespace Partitura\Http;

use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final class RequestResolver implements ValueResolverInterface
{
    /**
     * @return iterable<Request>
     */
    public function resolve(HttpRequest $request, ArgumentMetadata $argument): iterable
    {
        return $argument->getType() === Request::class ? [Request::of($request)] : [];
    }
}
