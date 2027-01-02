<?php

// Install guard only: the plugin keeps no data of its own. Its elements and sort fields are stored in the page layouts, and
// uninstalling leaves the layouts alone.

declare(strict_types=1);

\defined('_JEXEC') || exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(InstallerScriptInterface::class, new class () implements InstallerScriptInterface {
            public function install(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function update(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function uninstall(InstallerAdapter $adapter): bool
            {
                return true;
            }

            /**
             * The latest patch of every line that Joomla still maintains, on the day of the release: each site is held to
             * the minimum of its own line. The update file names the same lines (bin/build.sh, <targetplatform>).
             */
            public const JOOMLA = [5 => '5.4.12', 6 => '6.2.2'];

            public function preflight(string $type, InstallerAdapter $adapter): bool
            {
                if ($type === 'uninstall') {
                    return true;
                }

                // Joomla's console looks for these texts beside the package's folder, not in it, and would show their keys.
                Factory::getApplication()->getLanguage()->load('plg_system_filterloadmore.sys', __DIR__);

                $problems = [];
                // Joomla ignores a minimum PHP in the install manifest; this is the only guard. The plugin's
                // code targets PHP 8.4 and would break every request on older PHP with a parse error.
                if (PHP_VERSION_ID < 80400) {
                    $problems[] = Text::sprintf('PLG_SYSTEM_FILTERLOADMORE_INSTALL_PHP', '8.4', PHP_VERSION);
                }
                $joomla = $this->lacks(JVERSION);
                if ($joomla !== null) {
                    $problems[] = $joomla;
                }
                if ($problems === []) {
                    return true;
                }

                Factory::getApplication()->enqueueMessage(
                    htmlspecialchars(Text::sprintf('PLG_SYSTEM_FILTERLOADMORE_INSTALL_NEEDS', isset($problems[1]) ? Text::sprintf('PLG_SYSTEM_FILTERLOADMORE_INSTALL_BOTH', ...$problems) : $problems[0]), ENT_QUOTES, 'UTF-8'),
                    'error',
                );

                return false;
            }

            /**
             * What a site on this Joomla lacks, or null. A line older than the listed ones needs the oldest of them. A newer
             * line (7) is let in: this is a minimum, the update file is what limits the lines, and a refusal here would lock
             * the plugin out on the day that line comes out.
             */
            public function lacks(string $joomla): ?string
            {
                $line = (int) $joomla;
                $oldest = min(array_keys(self::JOOMLA));
                $minimum = self::JOOMLA[$line] ?? ($line < $oldest ? self::JOOMLA[$oldest] : null);

                return $minimum !== null && version_compare($joomla, $minimum, '<') ? Text::sprintf('PLG_SYSTEM_FILTERLOADMORE_INSTALL_JOOMLA', $minimum, $joomla) : null;
            }

            public function postflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }
        });
    }
};
