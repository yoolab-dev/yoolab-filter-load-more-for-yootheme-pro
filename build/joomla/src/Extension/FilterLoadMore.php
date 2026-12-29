<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\FilterLoadMore\Extension;

defined('_JEXEC') or exit;

use FilterLoadMore\Guard;
use FilterLoadMore\Request;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class FilterLoadMore extends CMSPlugin implements SubscriberInterface
{
    /** False while the plugin's files are incomplete (an interrupted update): then every handler stays out. */
    private bool $ready = false;

    public static function getSubscribedEvents(): array
    {
        // YOOtheme boots on this event at Priority::HIGH. Site and administrator: the editor runs in the latter.
        return ['onAfterInitialise' => ['onAfterInitialise', Priority::LOW], 'onBeforeRender' => 'onBeforeRender'];
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        $root = dirname(__DIR__, 2);
        try {
            foreach (['/autoload.php', '/modules/filterloadmore/bootstrap.php', '/modules/filterloadmore-joomla/bootstrap.php'] as $file) {
                // Requiring a missing file ends the request; no catch would see it.
                is_file($root . $file) || throw new \RuntimeException('Missing file: ' . $file);
            }
            require_once $root . '/autoload.php';
            class_exists(Guard::class) || throw new \RuntimeException('Missing file: Guard.php');

            Application::getInstance()->load($root . '/modules/{filterloadmore,filterloadmore-joomla}/bootstrap.php');
            $this->ready = true;
        } catch (\Throwable $e) {
            // A damaged installation: the site goes on without the plugin. No class of ours can be relied on here.
            error_log('filterloadmore ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

            return;
        }

        $app = $this->getApplication();
        if ($app instanceof CMSApplication && $app->isClient('site')) {
            Guard::run('address', fn() => $this->announce($app));
        }
    }

    /** Tells Joomla's cache and search engines what our parameters mean. */
    private function announce(CMSApplication $app): void
    {
        $request = Request::current();

        // Joomla's view cache builds its key from known parameters only: without this, page 2 would be served page 1.
        $known = $app->registeredurlparams ?? new \stdClass();
        foreach ($request->names() as $name) {
            $known->$name = 'STRING';
        }
        $app->registeredurlparams = $known;

        // A header, so that it does not matter which extension writes the page's robots tag.
        if ($request->isFiltered()) {
            $app->setHeader('X-Robots-Tag', 'noindex, follow', true);
        }
    }

    /**
     * Joomla's progressive cache keeps one copy of each module position for all addresses: a list in a Builder module would stay
     * on its first page, with links to the page that was cached first. Such a page gets the conservative cache instead.
     */
    public function onBeforeRender(): void
    {
        $app = $this->getApplication();
        if (!$this->ready || !$app instanceof CMSApplication || !$app->isClient('site') || !in_array($app->get('caching'), [2, '2'], true)) {
            return;
        }
        Guard::run('module cache', static function () use ($app): void {
            foreach (ModuleHelper::getModuleList() as $module) {
                if (str_contains((string) $module->content, '"filterloadmore_')) {
                    $app->set('caching', 1);

                    return;
                }
            }
        });
    }
}
