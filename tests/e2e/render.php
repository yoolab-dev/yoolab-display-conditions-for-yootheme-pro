<?php

/**
 * Renders layouts in memory on a real site and counts what is shown. Reads nothing from the browser and saves nothing.
 * Run by run.sh inside the container: php < render.php, with CMS=wordpress|joomla and PLUGIN=on|off in the environment.
 * PLUGIN=off is the control: the combined cases must then give YOOtheme's own result, or this test proves nothing.
 */

declare(strict_types=1);

$_SERVER = ['HTTP_HOST' => 'localhost', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php', 'PHP_SELF' => '/index.php', 'REQUEST_METHOD' => 'GET',
    'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'SERVER_PROTOCOL' => 'HTTP/1.1', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'e2e'] + $_SERVER;
$wordpress = getenv('CMS') === 'wordpress';
$on = getenv('PLUGIN') !== 'off';

if ($wordpress) {
    require '/var/www/html/wp-load.php';
    $versions = 'WordPress ' . get_bloginfo('version') . ', YOOtheme ' . wp_get_theme('yootheme')->get('Version');
    [$list, $single] = ['posts.customPosts', 'posts.customPost'];
    $titles = array_map(static fn($post): string => $post->post_title, get_posts(['numberposts' => -1]));
} else {
    define('_JEXEC', 1);
    define('JPATH_BASE', '/var/www/html');
    require JPATH_BASE . '/includes/defines.php';
    require JPATH_BASE . '/includes/framework.php';
    $container = Joomla\CMS\Factory::getContainer();
    foreach (['session.web', 'session', 'JSession', Joomla\CMS\Session\Session::class, Joomla\Session\Session::class, Joomla\Session\SessionInterface::class] as $alias) {
        $container->alias($alias, 'session.web.site');
    }
    $app = $container->get(Joomla\CMS\Application\SiteApplication::class);
    Joomla\CMS\Factory::$application = $app;
    $app->createExtensionNamespaceMap();
    $app->loadIdentity($container->get(Joomla\CMS\User\UserFactoryInterface::class)->loadUserById(0));
    (new ReflectionMethod($app, 'initialiseApp'))->invoke($app);
    if (!function_exists('YOOtheme\app')) { // Joomla 5.4 fires onAfterInitialise in initialiseApp(), Joomla 6 after it
        Joomla\CMS\Plugin\PluginHelper::importPlugin('system', null, true, $app->getDispatcher());
        $app->getDispatcher()->dispatch('onAfterInitialise', new Joomla\CMS\Event\Application\AfterInitialiseEvent('onAfterInitialise', ['subject' => $app]));
    }
    $versions = 'Joomla ' . JVERSION . ', YOOtheme ' . simplexml_load_file(JPATH_BASE . '/templates/yootheme/templateDetails.xml')->version;
    [$list, $single] = ['customArticles', 'customArticle'];
    $titles = $container->get('DatabaseDriver')->setQuery('SELECT title FROM #__content WHERE state = 1')->loadColumn();
}
// A field whose reading fails, as with a broken field of another plugin.
function lab_broken_field(): never
{
    throw new RuntimeException('lab: this field is broken');
}
YOOtheme\Event::on('source.init', static function ($source) use ($wordpress): void {
    $source->objectType($wordpress ? 'Post' : 'Article', ['fields' => ['broken' => ['type' => 'String', 'extensions' => ['call' => 'lab_broken_field']]]]);
});
$builder = YOOtheme\app(YOOtheme\Builder::class);
// With WP_DEBUG on YOOtheme refuses the whole query when one of its fields is gone: nothing is shown, with or without the plugin.
$refuses = (bool) YOOtheme\app(YOOtheme\Config::class)->get('app.debug');
// No item of the lab has a text or an image.
[$empty, $image] = $wordpress ? ['excerpt', 'featuredImage.url'] : ['teaser', 'images.image_intro'];

$is = static fn(string $operator, string $value = '', array $more = []): array => ['name' => 'title', 'filters' => ['condition' => $operator, 'condition_value' => $value] + $more];
$any = ['yoolab_mode' => 'any'];
// Only a list knows "limit": with WP_DEBUG on, YOOtheme refuses an argument it does not know.
$source = static fn(string $name, array $props): array => ['query' => ['name' => $name, 'arguments' => ($name === $list ? ['limit' => 100] : []) + ['order' => 'title', 'order_direction' => 'ASC']], 'props' => $props];
$text = ['content' => ['name' => 'title']];
$headline = static fn(array $src): array => ['type' => 'headline', 'props' => ['title_element' => 'h2'], 'source' => $src];
$items = static fn(array $conditions): array => $headline($source($list, $text + $conditions));
$one = static fn(array $conditions): array => $headline($source($single, $text + $conditions));
$grid = static fn(array $conditions): array => ['type' => 'grid', 'props' => ['title_element' => 'h2', 'show_title' => true],
    'children' => [['type' => 'grid_item', 'source' => $source($list, ['title' => ['name' => 'title']] + $conditions)]]];
$layout = static fn(array $columns): array => ['type' => 'layout', 'children' => [['type' => 'section', 'children' => [['type' => 'row', 'children' => $columns]]]]];
// The column repeats per item and may have its own condition; the headline inside uses the column's item.
$nested = static fn(array $column, array $inner): array => $layout([['type' => 'column', 'source' => $source($list, $column),
    'children' => [$headline(['query' => ['name' => '#parent'], 'props' => $text + $inner])]]]);

$count = static fn(callable $test): int => count(array_filter($titles, $test));
$has = static fn(string $part): Closure => static fn(string $title): bool => str_contains($title, $part);
$ends = static fn(string $part): Closure => static fn(string $title): bool => str_ends_with($title, $part);
$or = ['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => $is('$=', 's', $any)];
$isTeam = $has('Team');
$inOr = static fn(string $title): bool => $isTeam($title) || $ends('s')($title);

// name => [layout, expected with the plugin, expected without it (null = the same, -1 = YOOtheme takes the page down)]
$cases = [
    'no condition' => [$items([]), count($titles), null],
    'YOOtheme\'s condition alone' => [$items(['_condition' => $is('~=', 'Team')]), $count($isTeam), null],
    'AND, two' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => $is('~=', 'wins')]), $count(fn($t) => $isTeam($t) && $has('wins')($t)), $count($isTeam)],
    'OR, two' => [$items($or), $count($inOr), $count($isTeam)],
    'OR, four' => [$items($or + ['_yoolab_condition_3' => $is('^=', 'New'), '_yoolab_condition_4' => $is('=', 'Open day')]),
        $count(fn($t) => $inOr($t) || str_starts_with($t, 'New') || $t === 'Open day'), $count($isTeam)],
    'extra without YOOtheme\'s' => [$items(['_yoolab_condition_2' => $is('=', 'nothing')]), count($titles), null],
    'third without second' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_3' => $is('=', 'nothing')]), $count($isTeam), null],
    'default operator' => [$items(['_condition' => $is('=', 'nothing'), '_yoolab_condition_2' => ['name' => 'title', 'filters' => $any]]), count($titles), 0],
    'grid items, OR' => [$grid($or), $count($inOr), $count($isTeam)],
    'one item, OR shown' => [$one(['_condition' => $is('=', 'nothing'), '_yoolab_condition_2' => $is('!!', '', $any)]), 1, 0],
    'one item, OR hidden' => [$one(['_condition' => $is('=', 'nothing'), '_yoolab_condition_2' => $is('=', 'nothing', $any)]), 0, null],
    'one item, AND hidden' => [$one(['_condition' => $is('!!'), '_yoolab_condition_2' => $is('=', 'nothing')]), 0, 1],
    'show only if empty' => [$one(['_condition' => $is('!!', '', ['show_empty' => true]), '_yoolab_condition_2' => $is('!!')]), 0, null],
    'source removed, OR' => [['type' => 'headline', 'props' => ['title_element' => 'h2', 'content' => 'Static'], 'source' => ['props' => $or]], 1, null],
    'field removed, AND hidden' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => 'gone'] + $is('!!')]), 0, $count($isTeam)],
    'field removed, OR' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => 'gone'] + $is('!!', '', $any)]), $count($isTeam), null],
    'field without a value, AND "is empty"' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => $empty] + $is('!')]), $count($isTeam), null],
    'item without an image, AND "is empty"' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => $image] + $is('!')]), $count($isTeam), null],
    'item without an image, AND "is not empty"' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => $image] + $is('!!')]), 0, $count($isTeam)],
    'field removed, AND "is empty"' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => 'gone'] + $is('!')]), 0, $count($isTeam)],
    'YOOtheme\'s field removed, AND "is empty"' => [$items(['_condition' => ['name' => 'gone'] + $is('!'), '_yoolab_condition_2' => $is('!!')]), 0, count($titles)],
    'YOOtheme\'s alone, field removed "is empty"' => [$items(['_condition' => ['name' => 'gone'] + $is('!')]), count($titles), null],
    'field broken, AND "is empty"' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => 'broken'] + $is('!')]), 0, $count($isTeam)],
    'field broken, OR' => [$items(['_condition' => $is('~=', 'Team'), '_yoolab_condition_2' => ['name' => 'broken'] + $is('!', '', $any)]), $count($isTeam), null],
    'same field twice in one query' => [$items(['_condition' => ['arguments' => (object) []] + $is('~=', 'Team'), '_yoolab_condition_2' => $is('~=', 'wins')]), $count(fn($t) => $isTeam($t) && $has('wins')($t)), $count($isTeam)],
    'default operator of YOOtheme\'s, AND' => [$items(['_condition' => ['name' => $empty], '_yoolab_condition_2' => $is('!!')]), 0, count($titles)],
    'damaged condition' => [$items(['_condition' => $is('!!'), '_yoolab_condition_2' => ['name' => 'title', 'filters' => ['condition' => '~=', 'condition_value' => ['x']]]]), 0, -1],
    'inside a repeated column, OR' => [$nested([], $or), $count($inOr), $count($isTeam)],
    'AND of an OR (column + element)' => [$nested(['_condition' => $is('~=', 'e')], $or), $count(fn($t) => $has('e')($t) && $inOr($t)), $count(fn($t) => $has('e')($t) && $isTeam($t))],
];

$failed = 0;
$differ = 0;
foreach ($cases as $name => [$element, $with, $without]) {
    $want = $refuses && stripos($name, 'field removed') !== false ? 0 : ($on ? $with : $without ?? $with);
    $differ += $without !== null && $with !== $without ? 1 : 0;
    try {
        $html = (string) $builder->render((string) json_encode($element['type'] === 'layout' ? $element : $layout([['type' => 'column', 'children' => [$element]]])));
        $got = preg_match_all('~<h2~', $html);
    } catch (Throwable $e) {
        [$html, $got] = ['', -1];
    }
    $ok = $got === $want && !str_contains($html, 'yoolab_');
    $failed += $ok ? 0 : 1;
    if (!$ok) {
        printf("  FAIL %s: shown %d, expected %d\n", $name, $got, $want);
    }
}
// Guard against a fixture that cannot tell the plugin's result from YOOtheme's.
$telling = count(array_filter($cases, static fn(array $case): bool => $case[2] !== null));
if ($differ !== $telling) {
    printf("  FAIL fixture: %d of %d combined cases differ from YOOtheme's own result\n", $differ, $telling);
    $failed++;
}
printf("%s, PHP %s, plugin %s: %d of %d\n", $versions, PHP_VERSION, $on ? 'on' : 'off', count($cases) - min($failed, count($cases)), count($cases));
exit($failed === 0 ? 0 : 1);
