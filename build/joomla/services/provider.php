<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\DisplayConditions\Extension\DisplayConditions;
use YOOtheme\Application;
use YOOtheme\Builder;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, function (Container $container): PluginInterface {
            $dispatcher = $container->get(DispatcherInterface::class);
            $config = (array) PluginHelper::getPlugin('system', 'displayconditions');
            try {
                $plugin = new DisplayConditions($dispatcher, $config, self::close(...));
            } catch (\Throwable $e) { // its file is missing or cut short
                $plugin = self::closed($dispatcher, $config, $e);
            }
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }

    /**
     * A damaged installation, an interrupted update for example: the site goes on without the plugin. Nobody can check the
     * extra conditions then, so their elements stay hidden. No other file of ours can be relied on here.
     */
    public static function close(\Throwable $e): void
    {
        error_log('displayconditions ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

        Application::getInstance()->extend(Builder::class, static function (Builder $builder): void {
            $builder->addTransform('prerender', static function (object $node): ?bool {
                $source = $node->source ?? null;
                $props = $source instanceof \stdClass ? $source->props ?? null : null;
                if (!$props instanceof \stdClass || !isset($props->_condition, $props->_yoolab_condition_2)) {
                    return null;
                }
                $filters = $props->_condition instanceof \stdClass ? (array) ($props->_condition->filters ?? []) : [];

                return empty($filters['show_empty']) ? false : null; // "show only if empty": the extra ones do not count
            }, 0);
        });
    }

    /**
     * Stands in for the plugin when its class cannot be loaded.
     *
     * @param array<mixed> $config
     */
    private static function closed(DispatcherInterface $dispatcher, array $config, \Throwable $e): CMSPlugin
    {
        $plugin = new class ($dispatcher, $config) extends CMSPlugin implements SubscriberInterface {
            public ?\Closure $close = null;

            public static function getSubscribedEvents(): array
            {
                return ['onAfterInitialise' => ['onAfterInitialise', Priority::LOW]];
            }

            public function onAfterInitialise(): void
            {
                if ($this->close !== null && class_exists(Application::class, false)) {
                    ($this->close)();
                }
            }
        };
        $plugin->close = static fn() => self::close($e);

        return $plugin;
    }
};
