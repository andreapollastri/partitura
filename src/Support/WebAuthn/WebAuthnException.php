<?php

declare(strict_types=1);

namespace Partitura\Support\WebAuthn;

/**
 * A ceremony that does not verify. The message is for the log and the
 * audit trail; the person at the door gets a plainer one.
 */
class WebAuthnException extends \RuntimeException
{
}
