<?php

declare(strict_types=1);

namespace TechnicalCM1\Pop3;

use RuntimeException;

final class Pop3Exception extends RuntimeException
{
}

final class Pop3Client
{
    /** @var resource|null */
    private $socket = null;

    private bool $authenticated = false;
    private string $greeting = '';

    public function __construct(
        private readonly string $host,
        private readonly int $port = 995,
        private readonly bool $tls = true,
        private readonly float $timeout = 30.0,
    ) {
    }

    public function connect(): self
    {
        if ($this->socket !== null) {
            return $this;
        }

        $transport = $this->tls ? 'ssl' : 'tcp';
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        $errno = 0;
        $error = '';
        $socket = @stream_socket_client(
            sprintf('%s://%s:%d', $transport, $this->host, $this->port),
            $errno,
            $error,
            $this->timeout,
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if (!is_resource($socket)) {
            throw new Pop3Exception(sprintf('Unable to connect to %s:%d: %s', $this->host, $this->port, $error));
        }

        stream_set_timeout($socket, (int) $this->timeout, (int) (($this->timeout - (int) $this->timeout) * 1_000_000));
        $this->socket = $socket;
        $this->greeting = $this->expectOk($this->readLine(), 'server greeting');

        return $this;
    }

    public function login(string $username, string $password): self
    {
        $this->connect();
        $this->command('USER', [$username]);
        $this->command('PASS', [$password]);
        $this->authenticated = true;

        return $this;
    }

    public function apop(string $username, string $password): self
    {
        $this->connect();

        if (preg_match('/<[^>]+>/', $this->greeting, $match) !== 1) {
            throw new Pop3Exception('Server greeting does not provide an APOP challenge.');
        }

        $this->command('APOP', [$username, md5($match[0] . $password)]);
        $this->authenticated = true;

        return $this;
    }

    public function startTls(): self
    {
        $this->connect();
        $this->command('STLS');

        if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new Pop3Exception('Unable to negotiate STARTTLS.');
        }

        return $this;
    }

    public function capa(): array
    {
        $lines = $this->multilineCommand('CAPA');
        $capabilities = [];

        foreach ($lines as $line) {
            $parts = preg_split('/\s+/', trim($line), 2);
            if ($parts !== false && $parts !== []) {
                $name = strtoupper($parts[0]);
                $capabilities[$name] = isset($parts[1]) ? $parts[1] : true;
            }
        }

        return $capabilities;
    }

    public function noop(): self
    {
        $this->command('NOOP');
        return $this;
    }

    /** @return array{count:int,size:int} */
    public function stat(): array
    {
        $line = $this->command('STAT');
        $parts = preg_split('/\s+/', trim($line));

        if (count($parts) < 3 || !ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
            throw new Pop3Exception('Invalid STAT response: ' . $line);
        }

        return ['count' => (int) $parts[1], 'size' => (int) $parts[2]];
    }

    /** @return array<int,array{number:int,size:int}> */
    public function list(): array
    {
        $lines = $this->multilineCommand('LIST');
        $messages = [];

        foreach ($lines as $line) {
            if (preg_match('/^(\d+)\s+(\d+)$/', $line, $match) === 1) {
                $messages[] = ['number' => (int) $match[1], 'size' => (int) $match[2]];
            }
        }

        return $messages;
    }

    public function retrieve(int $messageNumber): string
    {
        $this->ensurePositiveMessageNumber($messageNumber);
        return implode("\r\n", $this->multilineCommand('RETR', [(string) $messageNumber])) . "\r\n";
    }

    public function top(int $messageNumber, int $lineCount = 0): string
    {
        $this->ensurePositiveMessageNumber($messageNumber);
        if ($lineCount < 0) {
            throw new Pop3Exception('TOP line count cannot be negative.');
        }

        return implode("\r\n", $this->multilineCommand(
            'TOP',
            [(string) $messageNumber, (string) $lineCount],
        )) . "\r\n";
    }

    public function retrieveMessage(int $messageNumber): Message
    {
        $uid = null;
        try {
            $uidValue = $this->uidl($messageNumber);
            $uid = is_string($uidValue) ? $uidValue : null;
        } catch (Pop3Exception) {
            // UIDL is optional; retrieve can still return a complete Message.
        }

        return MimeParser::parse($this->retrieve($messageNumber), $messageNumber, $uid);
    }

    /**
     * @return array<int,array{number:int,uid:string}>|string
     */
    public function uidl(?int $messageNumber = null): array|string
    {
        if ($messageNumber !== null) {
            $this->ensurePositiveMessageNumber($messageNumber);
            $line = $this->command('UIDL', [(string) $messageNumber]);
            $parts = preg_split('/\s+/', trim($line));

            if ($parts === false || count($parts) < 3 || !ctype_digit($parts[1]) || $parts[2] === '') {
                throw new Pop3Exception('Invalid UIDL response: ' . $line);
            }

            return $parts[2];
        }

        $lines = $this->multilineCommand('UIDL');
        $messages = [];

        foreach ($lines as $line) {
            if (preg_match('/^(\d+)\s+(\S+)$/', $line, $match) === 1) {
                $messages[] = ['number' => (int) $match[1], 'uid' => $match[2]];
            }
        }

        return $messages;
    }

    public function delete(int $messageNumber): self
    {
        $this->ensurePositiveMessageNumber($messageNumber);
        $this->command('DELE', [(string) $messageNumber]);
        return $this;
    }

    public function reset(): self
    {
        $this->command('RSET');
        return $this;
    }

    public function quit(): void
    {
        if ($this->socket === null) {
            return;
        }

        try {
            $this->command('QUIT');
        } finally {
            fclose($this->socket);
            $this->socket = null;
            $this->authenticated = false;
        }
    }

    public function __destruct()
    {
        $this->quit();
    }

    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    private function command(string $command, array $arguments = []): string
    {
        $this->ensureConnected();
        if (preg_match('/[\r\n]/', $command) === 1) {
            throw new Pop3Exception('POP3 commands cannot contain line breaks.');
        }

        foreach ($arguments as $argument) {
            if (preg_match('/[\r\n]/', $argument) === 1) {
                throw new Pop3Exception('POP3 arguments cannot contain line breaks.');
            }
        }

        $line = trim($command . (count($arguments) > 0 ? ' ' . implode(' ', $arguments) : ''));
        $this->writeLine($line);
        return $this->expectOk($this->readLine(), $command);
    }

    /** @return list<string> */
    private function multilineCommand(string $command, array $arguments = []): array
    {
        $this->command($command, $arguments);
        $lines = [];

        while (true) {
            $line = $this->readLine();
            if ($line === '.') {
                return $lines;
            }
            $lines[] = str_starts_with($line, '..') ? substr($line, 1) : $line;
        }
    }

    private function expectOk(string $response, string $operation): string
    {
        if (!str_starts_with($response, '+OK')) {
            throw new Pop3Exception(sprintf('POP3 %s failed: %s', $operation, $response));
        }

        return $response;
    }

    private function ensureConnected(): void
    {
        if ($this->socket === null) {
            throw new Pop3Exception('Not connected to a POP3 server.');
        }
    }

    private function writeLine(string $line): void
    {
        $this->ensureConnected();
        $data = $line . "\r\n";
        $written = 0;

        while ($written < strlen($data)) {
            $bytes = fwrite($this->socket, substr($data, $written));
            if ($bytes === false || $bytes === 0) {
                throw new Pop3Exception('Unable to write to the POP3 server.');
            }
            $written += $bytes;
        }
    }

    private function readLine(): string
    {
        $this->ensureConnected();
        $line = fgets($this->socket, 65_537);
        if ($line === false) {
            $meta = stream_get_meta_data($this->socket);
            throw new Pop3Exception($meta['timed_out'] ? 'POP3 server response timed out.' : 'Unable to read from the POP3 server.');
        }

        if (strlen($line) >= 65_536 && !str_ends_with($line, "\n")) {
            throw new Pop3Exception('POP3 server returned a line that exceeds the supported length.');
        }

        return rtrim($line, "\r\n");
    }

    private function ensurePositiveMessageNumber(int $messageNumber): void
    {
        if ($messageNumber < 1) {
            throw new Pop3Exception('POP3 message numbers start at 1.');
        }
    }
}
