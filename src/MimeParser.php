<?php

declare(strict_types=1);

namespace TechnicalCM1\Pop3;

final class MimeParser
{
    public static function parse(string $raw, int $number, ?string $uid = null): Message
    {
        $uidValue = is_string($uid) ? $uid : null;
        [$headerBlock, $body] = preg_split("/\r?\n\r?\n/", $raw, 2) + [null, ''];
        $headers = self::parseHeaders((string) $headerBlock);
        $textBody = '';
        $htmlBody = '';
        $attachments = [];

        self::parsePart(
            $headers,
            (string) $body,
            $headers['content-transfer-encoding'] ?? null,
            $textBody,
            $htmlBody,
            $attachments,
        );

        return new Message($number, $uidValue, $headers, $textBody, $htmlBody, $attachments, $raw);
    }

    /** @return array<string,string> */
    private static function parseHeaders(string $headerBlock): array
    {
        $headers = [];
        $current = null;

        foreach (preg_split('/\r?\n/', $headerBlock) ?: [] as $line) {
            if (preg_match('/^[ \t]/', $line) === 1 && $current !== null) {
                $headers[$current] .= ' ' . trim($line);
                continue;
            }

            if (!str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $current = strtolower(trim($name));
            $headers[$current] = self::decodeHeader(trim($value));
        }

        return $headers;
    }

    /**
     * @param array<string,string> $headers
     * @param list<MessageAttachment> $attachments
     */
    private static function parsePart(
        array $headers,
        string $body,
        ?string $outerEncoding,
        string &$textBody,
        string &$htmlBody,
        array &$attachments,
    ): void {
        $contentType = strtolower($headers['content-type'] ?? 'text/plain');
        [$mediaType, $parameters] = array_pad(explode(';', $contentType, 2), 2, '');
        $mediaType = trim($mediaType);

        if (str_starts_with($mediaType, 'multipart/')) {
            $boundary = null;
            if (preg_match('/boundary\s*=\s*(?:"([^"]+)"|([^;]+))/i', $parameters, $match) === 1) {
                $boundary = trim($match[1] !== '' ? $match[1] : $match[2]);
            }

            if ($boundary !== null) {
                $delimiter = '--' . $boundary;
                $parts = preg_split('/(?:\r?\n)?' . preg_quote($delimiter, '/') . '(?:--)?(?:\r?\n|$)/', $body) ?: [];
                foreach ($parts as $part) {
                    if (trim($part) === '') {
                        continue;
                    }
                    [$partHeaders, $partBody] = preg_split("/\r?\n\r?\n/", $part, 2) + [null, ''];
                    $parsedHeaders = self::parseHeaders((string) $partHeaders);
                    self::parsePart(
                        $parsedHeaders,
                        (string) $partBody,
                        $parsedHeaders['content-transfer-encoding'] ?? null,
                        $textBody,
                        $htmlBody,
                        $attachments,
                    );
                }
            }
            return;
        }

        $decoded = self::decodeTransferEncoding($body, strtolower(trim($outerEncoding ?? '')));
        $filename = null;
        if (preg_match('/(?:filename|name)\s*=\s*(?:"([^"]+)"|([^;]+))/i',
            $headers['content-disposition'] ?? ($headers['content-type'] ?? ''),
            $match,
        ) === 1) {
            $filename = self::decodeHeader(trim($match[1] !== '' ? $match[1] : $match[2]));
        }

        $disposition = strtolower($headers['content-disposition'] ?? '');
        if ($filename !== null || str_starts_with($disposition, 'attachment')) {
            $attachments[] = new MessageAttachment(
                $filename ?? 'attachment',
                $mediaType,
                $decoded,
            );
        } elseif ($mediaType === 'text/html') {
            $htmlBody .= $decoded;
        } elseif ($mediaType === 'text/plain' || $mediaType === '') {
            $textBody .= $decoded;
        }
    }

    private static function decodeTransferEncoding(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => base64_decode(preg_replace('/\s+/', '', $body) ?? '', true) ?: '',
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    private static function decodeHeader(string $value): string
    {
        if (function_exists('iconv_mime_decode')) {
            $decoded = iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (is_string($decoded)) {
                return $decoded;
            }
        }

        return preg_replace('/=\?[^?]+\?[bB]\?([^?]*)\?=/', static function (array $match): string {
            return base64_decode($match[1]) ?: $match[1];
        }, $value) ?? $value;
    }
}
