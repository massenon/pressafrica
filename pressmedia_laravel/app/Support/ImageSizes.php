<?php

namespace App\Support;

/**
 * The `sizes` attribute of every responsive image, one entry per layout slot.
 *
 * Why exact values: the browser picks the smallest srcset file that covers the slot, so "(min-width:1024px) 600px, 100vw"
 * on a card that really measures 584 px (and 358 px on a phone, because of the page gutters) made it download a bigger
 * file than needed (Lighthouse "Improve image delivery"). The widths below were measured in Google Chrome at 390, 768,
 * 1024, 1280 and 1536 px; the gutters are 16 px on phones and 24 px from 768 px. If the CSS grid changes, measure again
 * (every <img> reports getBoundingClientRect().width) and edit this file only.
 */
final class ImageSizes
{
    /** Home hero slider (full container). */
    public const HERO = '(min-width:1280px) 1192px, (min-width:1024px) 976px, (min-width:768px) 720px, calc(100vw - 32px)';

    /** Cover at the top of an article. */
    public const ARTICLE_HERO = '(min-width:1280px) 844px, (min-width:1024px) 628px, (min-width:768px) 720px, calc(100vw - 32px)';

    /** Large card of the home grid and its section twin (card-lg, "thumb-fill"). */
    public const CARD_LG = '(min-width:1280px) 584px, (min-width:1024px) 476px, (min-width:768px) 348px, calc(100vw - 32px)';

    /** Medium and economy cards (card-md, card-econ). */
    public const CARD_MD = '(min-width:1280px) 280px, (min-width:1024px) 226px, (min-width:768px) 162px, calc(50vw - 28px)';

    /** Card of the 3-column grid (card-grid). */
    public const CARD_GRID = '(min-width:1280px) 379px, (min-width:1024px) 307px, (min-width:768px) 346px, calc(100vw - 32px)';

    /** Small card (card-mini). */
    public const CARD_MINI = '(min-width:1280px) 185px, (min-width:1024px) 149px, (min-width:768px) 229px, calc(50vw - 24px)';

    /** Section pages: featured, side and row thumbnails of the archive layout; featured card of the thematic layout. */
    public const ARCHIVE_FEAT = '(min-width:1280px) 398px, (min-width:1024px) 290px, (min-width:768px) 720px, calc(100vw - 32px)';

    public const ARCHIVE_SIDE = '(min-width:1024px) 306px, (min-width:768px) 686px, calc(100vw - 66px)';

    public const ARCHIVE_ROW = '(min-width:768px) 220px, 104px';

    public const THEMATIC_FEAT = '(min-width:768px) 560px, calc(100vw - 32px)';

    /** Article sidebar: top story, then the small numbered list; previous/next article links. */
    public const ASIDE_TOP = '(min-width:1024px) 267px, (min-width:768px) 720px, calc(100vw - 32px)';

    public const ASIDE_ITEM = '84px';

    public const PAGER = '72px';

    /** Magazine covers: the lead issue and the archive grid. */
    public const MAG_HERO = '(min-width:768px) 340px, calc(70vw - 22px)';

    public const MAG_GRID = '(min-width:1280px) 381px, (min-width:1024px) 309px, (min-width:768px) 348px, calc(100vw - 32px)';

    /** Podcast cover. */
    public const POD_COVER = '96px';

    /** Fixed static images of the home page chrome (prototype markup): category tiles and the Africa map. */
    public const HOME_TILE = '(min-width:1280px) 381px, (min-width:1024px) 309px, (min-width:768px) 224px, calc(100vw - 32px)';

    public const HOME_MAP = '(min-width:1280px) 572px, (min-width:1024px) 464px, (min-width:768px) 336px, calc(100vw - 32px)';
}
