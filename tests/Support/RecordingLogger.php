<?php

declare(strict_types=1);

namespace DDD\Tests\Translations\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/** A logger that keeps every message with its level, for assertions */
class RecordingLogger extends AbstractLogger
{
    /** @var string[] Messages as "<level>: <message>" */
    public array $recordedMessages = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->recordedMessages[] = $level . ': ' . $message;
    }
}
