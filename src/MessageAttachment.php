<?php

declare(strict_types=1);

namespace TechnicalCM1\Pop3;

final class MessageAttachment
{
    public function __construct(
        public readonly string $filename,
        public readonly string $mediaType,
        public readonly string $content,
    ) {
    }
}
