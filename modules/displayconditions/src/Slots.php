<?php

declare(strict_types=1);

namespace DisplayConditions;

/**
 * Names used in saved layouts (`source.props`), next to YOOtheme's own `_condition`. They must never change after
 * a release: existing pages would lose their conditions. The leading underscore is YOOtheme's mark for a mapped
 * field that is not an element setting.
 */
final class Slots
{
    /** YOOtheme's own condition, always the first one. */
    public const NATIVE = '_condition';

    /** Extra conditions, in the order the editor shows them. */
    public const EXTRA = ['_yoolab_condition_2', '_yoolab_condition_3', '_yoolab_condition_4'];

    /** Filter of the first extra condition that holds "all" (default) or "any". */
    public const MODE_FILTER = 'yoolab_mode';

    public const ALL = 'all';

    public const ANY = 'any';

    /** Render time only, never saved: YOOtheme's condition while "any" is active. */
    public const FIRST = '_yoolab_condition_1';

    /** Render time only, never saved. */
    public const MODE = '_yoolab_condition_mode';
}
