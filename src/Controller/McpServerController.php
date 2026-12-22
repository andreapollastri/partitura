<?php

declare(strict_types=1);

namespace Partitura\Controller;

use Mcp\Server\Transport\Http\Middleware\PassthroughMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Partitura\Mcp\PartituraServer;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The same tools as `partitura:mcp`, over Streamable HTTP, for an agent that
 * is not on this machine. The token of the JSON API opens the door before
 * the request gets here.
 */
final class McpServerController
{
    public function __construct(private readonly PartituraServer $server)
    {
    }

    public function __invoke(Request $request): Response
    {
        $factory = new Psr17Factory();
        $message = $factory->createServerRequest($request->getMethod(), $request->getUri(), $request->server->all())
            ->withBody($factory->createStream($request->getContent()));

        foreach ($request->headers->all() as $name => $values) {
            $message = $message->withHeader((string) $name, array_map('strval', array_filter($values, 'is_string')) ?: ['']);
        }

        // The door of the API has already looked at the origin and the token.
        $transport = new StreamableHttpTransport($message, $factory, $factory, middleware: [new PassthroughMiddleware()]);

        return $this->answer($this->server->build(overHttp: true)->run($transport));
    }

    private function answer(ResponseInterface $message): Response
    {
        $body = $message->getBody();

        if (str_starts_with($message->getHeaderLine('Content-Type'), 'text/event-stream')) {
            return new StreamedResponse(static function () use ($body): void {
                while (!$body->eof()) {
                    echo $body->read(8192);
                    flush();
                }
            }, $message->getStatusCode(), $message->getHeaders());
        }

        return new Response((string) $body, $message->getStatusCode(), $message->getHeaders());
    }
}
