<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:04 UTC

declare(strict_types=1);

/*
 * Checks that the PostgreSQL server behind DATABASE_URL has the major
 * version POSTGRES_MAJOR names, and that the serverVersion parameter of
 * DATABASE_URL (when given) names the same major.
 *
 * A matrix job that says "PostgreSQL 16" but talks to a 17 server (or tells
 * DBAL it is 17) would pass without testing what it claims to test. Plain
 * PHP with PDO only, so it runs before and without `composer install`:
 *
 *   DATABASE_URL='postgresql://app:app@127.0.0.1:5432/collections_test?serverVersion=16' \
 *   POSTGRES_MAJOR=16 php .github/scripts/check-postgres-major.php
 *
 * Exit code 0 when everything matches, 1 otherwise; errors are printed as
 * GitHub Actions `::error::` annotations.
 */

function fail(string $message): never
{
    fwrite(STDERR, '::error::'.$message.PHP_EOL);
    exit(1);
}

$url = getenv('DATABASE_URL');
$expected = getenv('POSTGRES_MAJOR');

if (false === $url || '' === $url) {
    fail('DATABASE_URL is not set.');
}
if (false === $expected || '' === $expected) {
    fail('POSTGRES_MAJOR is not set.');
}
if (1 !== preg_match('/^[1-9][0-9]*$/', $expected)) {
    fail(sprintf('POSTGRES_MAJOR must be a major version number like 16, got "%s".', $expected));
}
$expectedMajor = (int) $expected;

$parts = parse_url($url);
if (false === $parts || !isset($parts['scheme'], $parts['host'], $parts['path'])) {
    fail('DATABASE_URL is not a valid URL with scheme, host and database name.');
}
if (!in_array($parts['scheme'], ['postgresql', 'postgres', 'pgsql', 'pdo-pgsql'], true)) {
    fail(sprintf('DATABASE_URL must use a PostgreSQL scheme, got "%s".', $parts['scheme']));
}

$database = rawurldecode(ltrim($parts['path'], '/'));
if ('' === $database) {
    fail('DATABASE_URL names no database.');
}

$query = [];
parse_str($parts['query'] ?? '', $query);
if (isset($query['serverVersion'])) {
    $serverVersion = (string) $query['serverVersion'];
    $declaredMajor = (int) explode('.', $serverVersion)[0];
    echo sprintf('serverVersion in DATABASE_URL: %s (major %d)', $serverVersion, $declaredMajor).PHP_EOL;
    if ($declaredMajor !== $expectedMajor) {
        fail(sprintf('serverVersion=%s in DATABASE_URL does not match POSTGRES_MAJOR=%d.', $serverVersion, $expectedMajor));
    }
}

$dsn = sprintf(
    'pgsql:host=%s;port=%d;dbname=%s',
    $parts['host'],
    $parts['port'] ?? 5432,
    $database,
);

try {
    $pdo = new PDO(
        $dsn,
        isset($parts['user']) ? rawurldecode($parts['user']) : null,
        isset($parts['pass']) ? rawurldecode($parts['pass']) : null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $versionNum = (int) $pdo->query('SHOW server_version_num')->fetchColumn();
    $version = (string) $pdo->query('SHOW server_version')->fetchColumn();
} catch (PDOException $e) {
    fail(sprintf('Cannot query PostgreSQL at %s:%d/%s: %s', $parts['host'], $parts['port'] ?? 5432, $database, $e->getMessage()));
}

$major = intdiv($versionNum, 10000);
echo sprintf('server_version: %s', $version).PHP_EOL;
echo sprintf('server_version_num: %d (major %d)', $versionNum, $major).PHP_EOL;

if ($major !== $expectedMajor) {
    fail(sprintf('PostgreSQL server major version is %d, but POSTGRES_MAJOR is %d.', $major, $expectedMajor));
}

echo sprintf('OK: PostgreSQL %d as expected.', $major).PHP_EOL;
