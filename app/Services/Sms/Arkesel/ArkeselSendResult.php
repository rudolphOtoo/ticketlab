<?php

declare(strict_types=1);

namespace App\Services\Sms\Arkesel;

final readonly class ArkeselSendResult
{
    /** @var array<string, string> */
    public array $messageIdsByRecipient;

    /** @var list<string> */
    public array $invalidRecipients;

    public bool $retryable;

    /**
     * @param array{
     *     message_ids?: array<string, string>,
     *     invalid_recipients?: list<string>,
     *     retryable?: bool
     * } $meta
     */
    public function __construct(
        public bool $successful,
        public int $statusCode,
        public string $status,
        public string $message,
        array $meta = [],
    ) {
        $this->messageIdsByRecipient = $meta['message_ids'] ?? [];
        $this->invalidRecipients = $meta['invalid_recipients'] ?? [];
        $this->retryable = (bool) ($meta['retryable'] ?? false);
    }

    /**
     * @param array<string, string> $messageIdsByRecipient
     * @param list<string> $invalidRecipients
     */
    public static function ok(
        string $message = 'Accepted by Arkesel.',
        array $messageIdsByRecipient = [],
        array $invalidRecipients = [],
        string $status = 'success',
        int $statusCode = 200,
    ): self {
        return new self(true, $statusCode, $status, $message, [
            'message_ids' => $messageIdsByRecipient,
            'invalid_recipients' => $invalidRecipients,
            'retryable' => false,
        ]);
    }

    public static function failed(
        string $message,
        int $statusCode = 0,
        string $status = 'error',
        bool $retryable = false,
    ): self {
        return new self(false, $statusCode, $status, $message, [
            'message_ids' => [],
            'invalid_recipients' => [],
            'retryable' => $retryable,
        ]);
    }

    public function messageIdFor(string $recipient): ?string
    {
        return $this->messageIdsByRecipient[$recipient] ?? null;
    }
}
