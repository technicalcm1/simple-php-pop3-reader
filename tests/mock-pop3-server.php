<?php

declare(strict_types=1);

$port = (int) ($argv[1] ?? 21110);
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $error);

if (!is_resource($server)) {
    fwrite(STDERR, "Unable to start mock POP3 server: $error\n");
    exit(1);
}

file_put_contents(sys_get_temp_dir() . "/pop3-mock-$port.ready", 'ready');
while (true) {
    $socket = @stream_socket_accept($server, 10);
    if (!is_resource($socket)) {
        continue;
    }

    fwrite($socket, "+OK mock POP3 server ready\r\n");

    while (($line = fgets($socket)) !== false) {
        $line = rtrim($line, "\r\n");
        $command = strtoupper(strtok($line, " ") ?: '');

        switch ($command) {
        case 'USER':
        case 'PASS':
        case 'APOP':
        case 'NOOP':
        case 'RSET':
        case 'DELE':
            fwrite($socket, "+OK command accepted\r\n");
            break;
        case 'STAT':
            fwrite($socket, "+OK 2 123\r\n");
            break;
        case 'LIST':
            fwrite($socket, "+OK 2 messages\r\n1 100\r\n2 23\r\n.\r\n");
            break;
        case 'UIDL':
            $argument = trim(substr($line, strlen($command)));
            if ($argument !== '') {
                fwrite($socket, "+OK $argument uid-$argument\r\n");
            } else {
                fwrite($socket, "+OK\r\n1 uid-1\r\n2 uid-2\r\n.\r\n");
            }
            break;
        case 'TOP':
            fwrite($socket, "+OK\r\nSubject: Test message\r\n\r\nHello\r\n.\r\n");
            break;
        case 'RETR':
            fwrite($socket, "+OK\r\nSubject: Test message\r\nFrom: sender@example.com\r\nTo: receiver@example.com\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nHello\r\n.\r\n");
            break;
        case 'CAPA':
            fwrite($socket, "+OK capability list\r\nTOP\r\nUIDL\r\nSTLS\r\n.\r\n");
            break;
        case 'QUIT':
            fwrite($socket, "+OK bye\r\n");
            break 2;
        default:
            fwrite($socket, "-ERR unknown command\r\n");
        }
    }
    fclose($socket);

}
