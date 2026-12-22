<?php

declare(strict_types=1);

namespace Partitura\Mcp;

use Mcp\Schema\Result\CallToolResult;
use Partitura\Service\DiagnosticsService;
use Partitura\Support\App;

class DiagnosticsTool extends Tool
{
    public function __construct(protected DiagnosticsService $diagnostics)
    {
    }

    public function name(): string
    {
        return 'diagnostics';
    }

    public function description(): string
    {
        return 'Collect a read-only Partitura diagnostics snapshot for bug triage: application status, health checks (var/, cache, database, Messenger, log file), and an optional redacted tail of the log. Never exposes secrets; use it when a bug comes in.';
    }

    public function properties(): array
    {
        return [
            'lines' => ['type' => 'integer', 'description' => 'Max log lines to return (capped by config; default 100)'],
            'include_logs' => ['type' => 'boolean', 'description' => 'Include the redacted tail of the log (default true)'],
        ];
    }

    public function handler(): callable
    {
        return function (?int $lines = null, bool $include_logs = true): CallToolResult {
            if (!(bool) App::option('diagnostics.enabled', true)) {
                return $this->error('Diagnostics are disabled. Set PARTITURA_DIAGNOSTICS_ENABLED=true to enable them.');
            }

            return $this->json($this->diagnostics->snapshot($lines, $include_logs));
        };
    }
}
