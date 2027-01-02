<?php

declare(strict_types=1);

use FilterLoadMore\Guard;

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'filterloadmore');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('returns the result and logs nothing', function () {
    expect(Guard::run('page', fn(): string => 'new', 'old'))->toBe('new');
    expect(file_get_contents($this->log))->toBe('');
});

it('returns the fallback and logs one line', function (Closure $fault, string $class) {
    expect(Guard::run('page', $fault, 'old'))->toBe('old');
    $line = (string) file_get_contents($this->log);
    expect(substr_count($line, "\n"))->toBe(1);
    $fields = json_decode(substr($line, (int) strpos($line, '{')), true);
    expect($fields)->toMatchArray(['event' => 'failed', 'level' => 'error', 'where' => 'page', 'error' => $class]);
    expect($fields['at'])->toMatch('/^GuardTest\.php:[1-9]\d*$/');
})->with([
    'an exception' => [fn() => throw new RuntimeException('database is gone'), RuntimeException::class],
    'a type error' => [fn() => (fn(int $n): int => $n)('x'), TypeError::class],
    'a message that is not UTF-8, longer than the limit' => [fn() => throw new LogicException(str_repeat("\xff\n", 400)), LogicException::class],
]);

it('writes a line that a program can read: the first 300 characters of the message, addresses as they are', function () {
    $message = 'https://example.org/' . str_repeat('é', 200);
    Guard::log('list', new RuntimeException($message));
    $line = (string) file_get_contents($this->log);

    expect($line)->toContain('filterloadmore {"event":"failed"')->toContain('"https://example.org/');
    expect(json_decode(substr($line, (int) strpos($line, '{')), true)['message'])->toBe(substr($message, 0, 300));
});

it('has nothing to give back after a fault unless told', function () {
    expect(Guard::run('list', fn() => throw new RuntimeException('x')))->toBeNull();
});
