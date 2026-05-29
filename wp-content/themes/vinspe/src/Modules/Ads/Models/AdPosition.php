<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Models;

/**
 * Backed enum representing all supported ad positions on the platform.
 *
 * Requirement 8.3 — The Platform SHALL support the following Ad_Positions:
 * home_top, home_mid, sidebar, feed_inline, between_lists, mobile_sticky,
 * header, footer, and pre_roll (video player overlay).
 */
enum AdPosition: string
{
    case HomeTop      = 'home_top';
    case HomeMid      = 'home_mid';
    case Sidebar      = 'sidebar';
    case FeedInline   = 'feed_inline';
    case BetweenLists = 'between_lists';
    case MobileSticky = 'mobile_sticky';
    case Header       = 'header';
    case Footer       = 'footer';
    case PreRoll      = 'pre_roll';
}
