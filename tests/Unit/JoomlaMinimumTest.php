<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\DI\Container;

require_once dirname(__DIR__) . '/Support/JoomlaFakes.php';

/** Which sites the Joomla installer lets in, and which the update file reaches: the two must name the same lines. */
beforeEach(function () {
    $container = new Container();
    (require dirname(__DIR__, 2) . '/build/joomla/script.php')->register($container);
    $this->script = $container->services[InstallerScriptInterface::class];
    Factory::$messages = Factory::$loaded = [];
    // Joomla's own test: the pattern must match the start of the site's version (Updater\Adapter\ExtensionAdapter).
    $this->offered = function (string $file, string $joomla): bool {
        preg_match('/<targetplatform name="joomla" version="([^"]+)"/', (string) file_get_contents(dirname(__DIR__, 2) . '/bin/' . $file), $feed);

        return preg_match('/^' . $feed[1] . '/', $joomla) === 1;
    };
});

it('lets in the latest patch of every maintained line, and anything newer', function (string $joomla) {
    expect($this->script->lacks($joomla))->toBeNull();
})->with(['5.4.12', '5.4.13', '6.2.2', '6.2.3-rc1', '6.3.0-alpha2', '6.4.1', '7.0.0', '8.1.2']);

it('refuses a site below the minimum of its own line, and says what it runs and what it needs', function (string $joomla, string $needed) {
    expect($this->script->lacks($joomla))->toBe("Joomla {$needed} or newer (this site runs {$joomla})");
})->with([
    ['5.4.11', '5.4.12'], ['5.3.4', '5.4.12'], ['5.0.0', '5.4.12'],
    ['6.2.1', '6.2.2'], ['6.2.2-rc1', '6.2.2'], ['6.1.4', '6.2.2'], ['6.0.0', '6.2.2'],
    'a line that Joomla dropped' => ['4.4.14', '5.4.12'],
]);

it('installs nothing on a refused site, and tells the administrator why', function (string $type) {
    expect($this->script->preflight($type, new InstallerAdapter()))->toBeFalse();
    expect(Factory::$messages)->toBe([['Yoolab Filter &amp; Load More for YOOtheme Pro needs Joomla 5.4.12 or newer (this site runs ' . JVERSION . '). Nothing was installed.', 'error']]);
})->with(['install', 'update', 'discover_install']);

it('says it in the administrator\'s language', function (string $language, string $message) {
    Text::$language = $language;
    try {
        $this->script->preflight('install', new InstallerAdapter());
    } finally {
        Text::$language = 'en-GB';
    }
    expect(Factory::$messages)->toBe([[sprintf($message, JVERSION), 'error']]);
})->with([
    ['pt-BR', 'O Yoolab Filter &amp; Load More for YOOtheme Pro precisa de Joomla 5.4.12 ou mais recente (este site usa %s). Nada foi instalado.'],
    ['es-ES', 'Yoolab Filter &amp; Load More for YOOtheme Pro necesita Joomla 5.4.12 o posterior (este sitio usa %s). No se ha instalado nada.'],
    ['de-DE', 'Yoolab Filter &amp; Load More for YOOtheme Pro benötigt Joomla 5.4.12 oder neuer (diese Website verwendet %s). Es wurde nichts installiert.'],
]);

it('loads its texts from the package itself: the console of Joomla looks beside it and would show their keys', function () {
    $this->script->preflight('install', new InstallerAdapter());
    expect(Factory::$loaded)->toBe([['plg_system_filterloadmore.sys', dirname(__DIR__, 2) . '/build/joomla']]);
});

it('never stands in the way of an uninstall', function () {
    expect($this->script->lacks(JVERSION))->not->toBeNull(); // this site would be refused
    expect($this->script->preflight('uninstall', new InstallerAdapter()))->toBeTrue();
    expect(Factory::$messages)->toBe([]);
});

it('is offered by the update file on the maintained lines, and on no other', function (string $file) {
    foreach ($this->script::JOOMLA as $minimum) {
        expect(($this->offered)($file, $minimum))->toBeTrue();
    }
    foreach (['5.4.20', '6.3.0', '6.4.5'] as $joomla) {
        expect(($this->offered)($file, $joomla))->toBeTrue();
    }
    // 7.0.0: the installer lets a new line in, the update file waits until a release was tested there.
    foreach (['4.4.14', '5.3.9', '5.40.0', '6.0.4', '6.1.4', '6.20.0', '7.0.0', '16.2.0'] as $joomla) {
        expect(($this->offered)($file, $joomla))->toBeFalse();
    }
})->with(['this release' => ['build.sh'], 'the last security release, which stays listed' => ['last-security-release.xml']]);
