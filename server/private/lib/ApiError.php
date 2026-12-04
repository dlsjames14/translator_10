<?php
declare(strict_types=1);

/** A problem to report to the app: HTTP status, a short code the app understands, and a message for people. */
final class ApiError extends Exception
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $userMessage,
        public readonly int $retryAfter = 0,
    ) {
        parent::__construct($userMessage);
    }
}
