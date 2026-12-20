<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use TechnicalCM1\Pop3\Message;
use TechnicalCM1\Pop3\MimeParser;
use TechnicalCM1\Pop3\Pop3Client;
use TechnicalCM1\Pop3\Pop3Exception;

$assertions = 0;

$assert = static function (bool $condition, string $message): void {
    global $assertions;
    $assertions++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
};

$raw = "From: sender@example.com\r\n"
    . "To: receiver@example.com\r\n"
    . "Subject: =?UTF-8?B?SGVsbG8=?=\r\n"
    . "MIME-Version: 1.0\r\n"
    . "Content-Type: multipart/mixed; boundary=\"boundary\"\r\n\r\n"
    . "--boundary\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\n"
    . "Content-Transfer-Encoding: base64\r\n\r\n"
    . base64_encode("Plain body") . "\r\n"
    . "--boundary\r\n"
    . "Content-Type: text/html; charset=UTF-8\r\n\r\n"
    . "<b>HTML body</b>\r\n"
    . "--boundary\r\n"
    . "Content-Type: application/octet-stream\r\n"
    . "Content-Disposition: attachment; filename=\"test.txt\"\r\n"
    . "Content-Transfer-Encoding: base64\r\n\r\n"
    . base64_encode("attachment data") . "\r\n"
    . "--boundary--\r\n";

$message = MimeParser::parse($raw, 7, 'uid-7');
$assert($message instanceof Message, 'MIME parser creates a Message');
$assert($message->number === 7, 'MIME parser preserves message number');
$assert($message->uid === 'uid-7', 'MIME parser preserves UID');
$assert($message->subject() === 'Hello', 'MIME parser decodes RFC 2047 subject');
$assert($message->textBody === 'Plain body', 'MIME parser decodes text body');
$assert($message->htmlBody === '<b>HTML body</b>', 'MIME parser decodes HTML body');
$assert(count($message->attachments) === 1, 'MIME parser finds attachment');
$assert($message->attachments[0]->filename === 'test.txt', 'MIME parser reads attachment filename');
$assert($message->attachments[0]->content === 'attachment data', 'MIME parser decodes attachment');

$port = 21111;
$ready = sys_get_temp_dir() . "/pop3-mock-$port.ready";
@unlink($ready);
$process = proc_open(
    [PHP_BINARY, __DIR__ . '/mock-pop3-server.php', (string) $port],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
    $pipes,
);

$assert(is_resource($process), 'mock POP3 server starts');

for ($attempt = 0; $attempt < 50 && !is_file($ready); $attempt++) {
    usleep(20_000);
}
$assert(is_file($ready), 'mock POP3 server becomes ready');
usleep(100_000);

$serverStatus = proc_get_status($process);
$assert($serverStatus['running'], 'mock POP3 server remains running');

$client = new Pop3Client('127.0.0.1', $port, false, 2);
$assert($client->connect() === $client, 'POP3 client connects');
$assert($client->login('test', 'secret') === $client, 'POP3 client logs in');
$assert($client->isAuthenticated(), 'login sets authenticated state');
$assert($client->stat() === ['count' => 2, 'size' => 123], 'STAT response is parsed');
$assert($client->list()[0]['number'] === 1, 'LIST response is parsed');
$assert($client->uidl()[1]['uid'] === 'uid-2', 'UIDL list response is parsed');
$assert($client->uidl(1) === 'uid-1', 'UIDL single response is parsed');
$assert(str_contains($client->top(1, 0), 'Subject: Test message'), 'TOP response is read');
$assert(count($client->capa()) === 3, 'CAPA response is parsed');
$assert($client->noop() === $client, 'NOOP succeeds');
$assert($client->retrieveMessage(1) instanceof Message, 'retrieveMessage creates a message');
$assert($client->delete(1) === $client, 'DELE succeeds');
$assert($client->reset() === $client, 'RSET succeeds');
$client->quit();

$invalid = new Pop3Client('127.0.0.1', $port, false, 2);
$invalid->connect();
$thrown = false;
try {
    $invalid->login("test\r\nBAD", 'secret');
} catch (Pop3Exception) {
    $thrown = true;
}
$assert($thrown, 'CRLF injection is rejected');
$invalid->quit();

proc_terminate($process);
proc_close($process);

echo "PASS: $assertions assertions\n";
