<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\FilterLoadMore\Extension;

defined('_JEXEC') or exit;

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
        require_once $root . '/autoload.php';

        Application::getInstance()->load($root . '/modules/{filterloadmore,filterloadmore-joomla}/bootstrap.php');

        $app = $this->getApplication();
        if (!$app instanceof CMSApplication || !$app->isClient('site')) {
            return;
        }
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
        if (!$app instanceof CMSApplication || !$app->isClient('site') || (int) $app->get('caching') !== 2) {
            return;
        }
        foreach (ModuleHelper::getModuleList() as $module) {
            if (str_contains((string) $module->content, '"filterloadmore_')) {
                $app->set('caching', 1);

                return;
            }
        }
    }
}
