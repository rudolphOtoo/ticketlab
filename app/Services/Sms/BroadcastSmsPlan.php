<?php

declare(strict_types=1);

namespace App\Services\Sms;

final readonly class BroadcastSmsPlan
{
    public function __construct(
        public int $queued,
        public int $skipped,
        public int $batches,
    ) {}

    public function summary(): string
    {
        return match (true) {
            $this->queued === 0 && $this->skipped > 0 => "No SMS queued. {$this->skipped} recipient(s) were skipped.",
            $this->skipped > 0 => "Queued {$this->queued} SMS. {$this->skipped} recipient(s) were skipped.",
            default => "Queued {$this->queued} SMS.",
        };
    }
}
