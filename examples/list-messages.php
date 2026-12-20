<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use TechnicalCM1\Pop3\Pop3Client;

$host = getenv('POP3_HOST') ?: 'pop.example.com';
$port = (int) (getenv('POP3_PORT') ?: 995);
$tls = filter_var(getenv('POP3_TLS') ?: 'true', FILTER_VALIDATE_BOOLEAN);

$client = new Pop3Client($host, $port, $tls);

try {
    $client->login((string) getenv('POP3_USERNAME'), (string) getenv('POP3_PASSWORD'));
    print_r($client->stat());
    print_r($client->list());
    print_r($client->uidl());
    print_r($client->capa());

    if (count($client->list()) > 0) {
        print_r($client->retrieveMessage(1));
    }
} finally {
    $client->quit();
}
