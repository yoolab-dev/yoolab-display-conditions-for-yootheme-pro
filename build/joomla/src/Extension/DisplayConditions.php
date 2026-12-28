<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\DisplayConditions\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class DisplayConditions extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // YOOtheme boots on this event at Priority::HIGH. Site and administrator: the editor runs in the latter.
        return ['onAfterInitialise' => ['onAfterInitialise', Priority::LOW]];
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        $module = dirname(__DIR__, 2) . '/modules/displayconditions';
        require_once $module . '/autoload.php';

        Application::getInstance()->load($module . '/bootstrap.php');
    }
}
