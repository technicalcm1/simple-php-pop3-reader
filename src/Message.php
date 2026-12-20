<?php

declare(strict_types=1);

namespace TechnicalCM1\Pop3;
final class Message
{
    /** @param array<string,string> $headers
     *  @param list<MessageAttachment> $attachments
     */
    public function __construct(
        public readonly int $number,
        public readonly ?string $uid,
        public readonly array $headers,
        public readonly string $textBody,
        public readonly string $htmlBody,
        public readonly array $attachments,
        public readonly string $raw,
    ) {
    }

    public function subject(): ?string
    {
        return $this->headers['subject'] ?? null;
    }

    public function from(): ?string
    {
        return $this->headers['from'] ?? null;
    }

    public function to(): ?string
    {
        return $this->headers['to'] ?? null;
    }
}
