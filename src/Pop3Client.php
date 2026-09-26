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
        $this->expectOk($this->readLine(), 'server greeting');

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
        return implode("\r\n", $this->multilineCommand('RETR', [(string) $messageNumber])) . "\r\n";
    }

    public function delete(int $messageNumber): self
    {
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

    private function command(string $command, array $arguments = []): string
    {
        $this->ensureConnected();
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
        if (fwrite($this->socket, $line . "\r\n") === false) {
            throw new Pop3Exception('Unable to write to the POP3 server.');
        }
    }

    private function readLine(): string
    {
        $this->ensureConnected();
        $line = fgets($this->socket);
        if ($line === false) {
            $meta = stream_get_meta_data($this->socket);
            throw new Pop3Exception($meta['timed_out'] ? 'POP3 server response timed out.' : 'Unable to read from the POP3 server.');
        }

        return rtrim($line, "\r\n");
    }
}
