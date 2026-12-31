<?php

declare(strict_types=1);

use FilterLoadMore\Assets;
use YOOtheme\Config;
use YOOtheme\Metadata;

require_once dirname(__DIR__) . '/Support/YoothemeFakes.php';

afterEach(function () {
    unset($GLOBALS['yootheme_test']);
});

it('adds the script once, as a module, with a version that follows the file', function () {
    $metadata = new Metadata();
    $GLOBALS['yootheme_test'] = [Config::class => new Config(['app.isCustomizer' => false]), Metadata::class => $metadata];
    Assets::add();
    Assets::add();

    $file = dirname(__DIR__, 2) . '/modules/filterloadmore/assets/lists.js';
    expect(array_keys($metadata->set))->toBe(['script:yoolab-lists'])
        ->and(realpath($metadata->set['script:yoolab-lists']['src']))->toBe($file)
        ->and(['src' => '-'] + $metadata->set['script:yoolab-lists'])->toBe(['src' => '-', 'type' => 'module', 'version' => hash_file('crc32b', $file)]);
});

it('stays out of the editor\'s preview, which shows a page that is not saved yet', function () {
    $metadata = new Metadata();
    $GLOBALS['yootheme_test'] = [Config::class => new Config(['app.isCustomizer' => true]), Metadata::class => $metadata];
    Assets::add();

    expect($metadata->set)->toBe([]);
});

it('has a version for a file that cannot be read', function () {
    $file = (string) tempnam(sys_get_temp_dir(), 'filterloadmore');
    file_put_contents($file, 'one');
    $one = Assets::version($file);
    file_put_contents($file, 'two');
    $two = Assets::version($file);
    unlink($file);

    expect($one)->toBe('7a6c86f1')->and($two)->not->toBe($one)->and(Assets::version($file))->toBe('0');
});
