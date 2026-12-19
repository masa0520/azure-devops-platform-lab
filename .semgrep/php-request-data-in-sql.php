<?php
// Test fixture for `semgrep --test`. Never executed.

function concatenatesQueryParam($request, PDO $pdo): void
{
    $query = $request->getQueryParams();
    // ruleid: php-request-data-in-sql
    $pdo->query("SELECT * FROM items WHERE name = '" . $query['name'] . "'");
}

function interpolatesBodyField($request, PDO $pdo): void
{
    $body = JsonBody::decode($request);
    $name = $body['name'];
    // ruleid: php-request-data-in-sql
    $pdo->exec("DELETE FROM items WHERE name = '$name'");
}

function bindsParameter($request, PDO $pdo): void
{
    $query = $request->getQueryParams();
    // ok: php-request-data-in-sql
    $statement = $pdo->prepare('SELECT * FROM items WHERE name = :name');
    $statement->execute(['name' => $query['name']]);
}

function castsToInt($request, PDO $pdo): void
{
    $limit = (int) $request->getQueryParams()['limit'];
    // ok: php-request-data-in-sql
    $pdo->query('SELECT * FROM items LIMIT ' . $limit);
}
