# Simple PHP POP3 Reader

A small, dependency-free POP3 client for PHP 8.1+ with implicit TLS support by default.

## Installation

```bash
composer require technicalcm1/simple-php-pop3-reader
```

For local development:

```bash
composer install
```

## Usage

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use TechnicalCM1\Pop3\Pop3Client;

$client = new Pop3Client('pop.example.com', 995, true);

try {
    $client->login($_ENV['POP3_USERNAME'], $_ENV['POP3_PASSWORD']);

    $mailbox = $client->stat();
    echo "Messages: {$mailbox['count']}\n";

    foreach ($client->list() as $message) {
        $rawMessage = $client->retrieve($message['number']);
        // Parse $rawMessage with your preferred MIME/email parser.
    }
} finally {
    $client->quit();
}
```

For implicit TLS, use port 995 or another TLS-enabled port. For a plaintext connection that supports RFC 2595 STARTTLS, connect with `$tls = false` and call `$client->startTls()`.

## Supported commands

- `USER` / `PASS` authentication
- `STAT` mailbox statistics
- `LIST` message sizes
- `RETR` complete raw messages
- `DELE` message deletion (applied when the session ends with `QUIT`)
- `RSET` undelete messages during the current session
- `QUIT` clean disconnect
- `UIDL` stable per-message identifiers
- `TOP` message headers and selected body lines
- `NOOP` keepalive
- `CAPA` server capability discovery
- `APOP` challenge-response authentication
- `STLS` STARTTLS negotiation
- Basic dependency-free MIME parsing

The client validates successful `+OK` responses, handles POP3 multiline dot-stuffing, applies socket timeouts, and verifies TLS certificates.

## UID synchronization

UIDL values remain stable across sessions and are suitable for deciding which messages to download:

```php
$client->login($_ENV['POP3_USERNAME'], $_ENV['POP3_PASSWORD']);

foreach ($client->uidl() as $message) {
    if (!in_array($message['uid'], $knownUids, true)) {
        $rawMessage = $client->retrieve($message['number']);
    }
}
```

## MIME messages

Use `retrieveMessage()` to receive an immutable message view while keeping the core library dependency-free:

```php
$message = $client->retrieveMessage(1);

echo $message->subject() ?? '(no subject)';
echo $message->textBody;

foreach ($message->attachments as $attachment) {
    file_put_contents($attachment->filename, $attachment->content);
}
```

## Security

Never commit credentials. Prefer environment variables or a secrets manager, and use implicit TLS whenever the server supports it.

## License

MIT
