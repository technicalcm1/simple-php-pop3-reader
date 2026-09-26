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

For plaintext or STARTTLS-capable servers, pass `false` for `$tls` and use the server's appropriate port. This client currently implements implicit TLS (usually port 995) and unencrypted TCP; it does not negotiate STARTTLS.

## Supported commands

- `USER` / `PASS` authentication
- `STAT` mailbox statistics
- `LIST` message sizes
- `RETR` complete raw messages
- `DELE` message deletion (applied when the session ends with `QUIT`)
- `RSET` undelete messages during the current session
- `QUIT` clean disconnect

The client validates successful `+OK` responses, handles POP3 multiline dot-stuffing, applies socket timeouts, and verifies TLS certificates.

## Security

Never commit credentials. Prefer environment variables or a secrets manager, and use implicit TLS whenever the server supports it.

## License

MIT
