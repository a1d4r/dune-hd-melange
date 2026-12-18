<?php
// Screens of the catalog: the rows (media_url "catalog"), a row in full
// ("cat_grid:<rid>", of a search "cat_grid:<rid>:<id of the search>"; the rows of 9 on r25,
// a grid on r24), search and its results ("cat_search:<id>"). Data: catalog.php,
// ENTER on a tile: catalog_card.php. rid: a short hash of the key of a row; the id of a
// tile is "<rid>:<id of the title>", so it stays the same after a rebuild or a restart.
// Types in the PHPDoc (MelCatList and others): phpstan-types.neon of the repository.

// r24: seconds for rows at an opening, with the refresh of the manifest: what does not
// make it stays hidden until the next one. A cold row takes up to 4.5 s, 6 rows 2.5 s.
// r25: the refresh of an old manifest at the end of an opening, in what is left of it (MEL_CATV_REFRESH_S at most).
define('MEL_CATV_OPEN_S', 3.0);
// r24: s of it the meta of the rows "Continue" and "Мой список" (mel_cpm_build, before mel_catv_open) leaves to the rows
// at least: one row of the server (~0.4 s, 6 rows 2.5 s; mel_catv_open starts one with MEL_CATV_MIN_S left). The rows of
// memory and the copies take none of it: mel_catv_open counts its limit after them (the 35 rows of a tab of copies, the
// whole screen with them ~0.5 s on the Dune).
define('MEL_CATV_OPEN_ROW_S', 0.5);
// r25: one row of get_folder_rows, a key of the user waits for it; the stubs of a row.
define('MEL_CATV_ROW_S', 5.0);
// r25: the first row of a main screen built of a copy older than MEL_CAT_FRESH (MelCat::$first_due): its fresh first page
// at a tick of the timer, one request of this many s (whole s of curl), MEL_CATV_FIRST_TRIES of them an opening at most.
define('MEL_CATV_FIRST_TICK_S', 1.0);
define('MEL_CATV_FIRST_TRIES', 2);
define('MEL_CATV_STUBS', 9);
// r25: after a failure of the server this many s no row asks it (mel_catv_is_down).
define('MEL_CATV_DOWN_S', 30);
// The timeout of get_folder_view and of a portion of the grid is not known (10 s by
// the SDK): all of an opening, the first manifest in it, and a portion stay under it.
define('MEL_CATV_OPEN_MAX_S', 7.0);
define('MEL_CATV_GRID_S', 7.0);
// The first manifest, no copy: the screen waits for it.
define('MEL_CATV_MANIFEST_S', 5);
// The refresh of a copy (~0.3 s, 5 KB in gzip): r24 first in an opening, within MEL_CATV_OPEN_S;
// r25 at the end of an opening, in what is left of MEL_CATV_OPEN_S, this at most: the screen waits for it.
// The tick of the tab "TV" (tv_tab.php) this at most too.
define('MEL_CATV_REFRESH_S', 2);
// Less than this left: no more requests.
define('MEL_CATV_MIN_S', 0.3);
define('MEL_CATV_ROW_TILES', 20);
define('MEL_CATV_GRID_PORTION', 50);
// r25 "Show all": rows of 9 ($ROWS_NUM_COLS of movie_list_screen.php), 112 of them hold the
// 1000 tiles of AIOMetadata; the shell can not add rows later.
define('MEL_CATV_ALL_COLS', 9);
define('MEL_CATV_ALL_ROWS', 112);
// The tiles a call of get_folder_rows loads past the row after the first one asked: the end on
// the border of a row closes the rows past it in the same reply.
define('MEL_CATV_ALL_AHEAD', 9);
// The timer of a view with stubs: the focus run past the end onto a closed row is lost, the tick
// once the end is known builds the view anew (catalog_probe y9, y9b).
define('MEL_CATV_ALL_TICK_MS', 1500);
// The searches kept in memory: Back to the results of an older one, its tiles and "Show all" work.
define('MEL_CATV_SEARCHES', 3);
// A row of a folder of the tab "Подборки" (folders.php; the field fold of the row): its rid MEL_CATV_FOLD_RID and 7 hex
// digits (not a hex digit: no rid of another row has it). By this form alone mel_catv_row_by_rid loads folders.php: an
// operation of a row of the catalog does not.
define('MEL_CATV_FOLD_RID', 'p');
// The screens of the tab "Подборки" (view_folders.php, loaded by its callers here only for them): the tab under the
// strip, its third part (tab_folders); a folder over it, "cat_fold:<id of the folder>"; the grid of a group of it over it
// (its "Show all"), "cat_fgrp:<id of the group>".
define('MEL_CATV_FOLDERS', 'cat_folders');
define('MEL_CATV_FOLD', 'cat_fold:');
define('MEL_CATV_FGRP', 'cat_fgrp:');
// The screens of rows whose cat_logo of the opening is kept (mel_catv_logo_of).
define('MEL_CATV_SCREENS', 16);
// The main screens of rows the catalog keeps the addresses of (MelCat::$mains): of the two tabs and a new address.
define('MEL_CATV_MAINS', 4);
// A main screen built this many s at most after the player that invalidated it (MelCat::$inv_t) logs the time since; later
// it is not of that operation (the shell built it when the user came back to it).
define('MEL_CATV_INV_LOG_S', 10);
// The info panel on the info_r of the native one (movie_helper.php of shell_ext), PANE_W x PANE_H: its look is of the
// kit (view_catalog_info.php). TITLE_COLOR, TEXT_COLOR: the tabs of the strip, the open one and the others. DESC_CHARS:
// of the text of an item of the grid.
define('MEL_CATV_PANE_W', 950);
define('MEL_CATV_PANE_H', 560);
define('MEL_CATV_TITLE_COLOR', '#FFFFFFE0');
define('MEL_CATV_TEXT_COLOR', '#FFAFAFA0');
define('MEL_CATV_DESC_CHARS', 360);
// The TMDB size of a background; w780 if the shell runs short of memory.
define('MEL_CATV_BG_SIZE', 'w1280');
// The panel: x of info_r. The strip of the row titles (the main screen, the results of a search of
// two groups and more) moves it to the right by 30, to CARD_X, where the card background of the
// server has the logo (mel_catv_card); a screen without the strip (a search of one group, "Show all")
// with the card background: info_r at CARD_X itself.
// CARD_X (PANE_X + 30) is the left of the logo of a card, PANE_Y + TITLE_BOTTOM its bottom: baked into card/v1 (MEL_CATV_CARD).
define('MEL_CATV_PANE_X', 100);
define('MEL_CATV_CARD_X', 130);
define('MEL_CATV_PANE_Y', 40);
define('MEL_CATV_ICONS', 'plugin_file://%shell_ext%/icons/');
// The icons of the shell for the search and the setup: on the strip and in POP UP.
define('MEL_CATV_ICON_SEARCH', 'xxx4.png');
define('MEL_CATV_ICON_SETUP', 'xxx5.png');
// "Мой список" (view_my_list.php): the heart of the shell, on the strip left of the search and in POP UP.
define('MEL_CATV_ICON_MYLIST', 'xxx3.png');
// "Продолжить" (view_my_list.php): the clock of the shell (its history), left of the heart, as on the main
// screen of the Dune, and in POP UP.
define('MEL_CATV_ICON_CONT', 'xxx2.png');
// Our pictures of the panel, img/cat<N>_*: N goes up when they change, as the shell keeps a
// picture by its URL even across a reinstall (the kit generator). The
// mask: of the shell, but darker to the right, so the column of the text stays on the dark
// whatever the background; card0.jpg: the dark background of vod_r of the whole screen without a
// card background (mel_catv_card). cat2_mask.png: baked into card/v1 (MEL_CATV_CARD).
define('MEL_CATV_IMG', 'plugin_file://img/cat2_');
// The IMDb rating in the top left corner of a poster of a row (mel_catv_rate_stickers): a plate
// RATE_W x RATE_H at (RATE_PAD, RATE_PAD) of the poster 190x285, 70 % black, the N of rate<N> goes
// up when it changes, as of cat<N>; the number over it, sticker_text_size RATE_PX of the template.
define('MEL_CATV_RATE_PLATE', 'plugin_file://img/rate1_plate.png');
define('MEL_CATV_RATE_PAD', 8);
define('MEL_CATV_RATE_W', 52);
define('MEL_CATV_RATE_H', 32);
define('MEL_CATV_RATE_PX', 25);
// The badge "on the disk" of a tile (mel_catv_disk_stickers) in the top right corner, the mirror of the plate of the
// rating: DISK_WH square at RATE_PAD from the top and the right, a white disk on a plate of the same black.
define('MEL_CATV_DISK', 'plugin_file://img/rate1_disk.png');
define('MEL_CATV_DISK_WH', 32);
// The card backgrounds of the server: <base>/<CARD>... (mel_catv_card). Its layout - the logo up to
// 780x200 at CARD_X, its bottom at PANE_Y + TITLE_BOTTOM (256), the mask cat2_mask.png - is baked
// into card/v1 of the server (addon/lib/posterCache/card.ts of the fork of AIOMetadata): a change
// after a release of the plugin = v2 in the path and in card.ts.
define('MEL_CATV_CARD', 'poster-cache/card/v1/');
// The strip on top of the main screen, as the native top menu: the tabs "Movies" and "Series"
// (rows by their type) and "Подборки" (its screen MEL_CATV_FOLDERS), the icons of search and settings of the shell. The id of its row; the
// ids of its parts are "tab_<x>", no ':' (an id with one is a tile). A part in focus far right
// scrolls the whole strip: on the device a part at 1606-1670 did not (its frame on the part), one
// at 1640-1704 did. So the gear ends at 1660 and its frame, with the margins, at 1670.
define('MEL_CATV_STRIP', 'tabs');
// The header_id of a row of tiles: this and its rid (the shell names the headers of the rows without
// one by their number, "H0" is the strip). POP UP on a header brings it as selected_header_id
// (genre_rows_screen.php r25: header_id = the id of the list the dialog of the rows edits).
define('MEL_CATV_HEADER', 'h:');
// The header of the strip, as the shell names it: the strip has no header_id and is the first row
// with a title, so "H0" (device r25: POP UP on "Menu" brings it, the sel_state of a switch of the
// tab has it). A header_id of the strip would change both; the other rows all have MEL_CATV_HEADER.
define('MEL_CATV_STRIP_HEADER', 'H0');
// The rid of the header $hid of a row of tiles (MEL_CATV_HEADER and its rid); '': not such a header.
/**
 * @param string $hid
 * @return string
 */
function mel_catv_header_rid($hid)
{
    return strpos($hid, MEL_CATV_HEADER) === 0 ? strval(substr($hid, strlen(MEL_CATV_HEADER))) : '';
}
// The tabs as the native menu: text in caps, the open one brighter (the colours of the title and
// the text of the panel, as the native ones), a blue line under it. No focused variant: it does
// nothing in a row of GComps, only the frame of the shell shows the focus.
define('MEL_CATV_TAB_PX', 38);
define('MEL_CATV_UNDERLINE', '#FF3870FF');

class MelCat
{
    // Listings by rid: what the info panel and ENTER read. Memory of php_server
    // only; after a restart a tile or "Show all" asked for brings the saved first page of its row
    // (mel_catv_list_restore). A listing may have no tile: the filter took all its pages (end "filter",
    // mel_catv_load_first), "Скрыть" took its last one (mel_catv_drop_title: asked again at the next opening,
    // mel_catv_open).
    /** @var array<string, MelCatList> */
    public static $lists = array();
    // The last MEL_CATV_SEARCHES searches, the oldest first: by its id, the rids of its rows.
    /** @var array<string, list<string>> */
    public static $searches = array();
    // The searches of them opened as "Show all" of their one row (mel_catv_search_run): that
    // screen is their results.
    /** @var array<string, bool> */
    public static $at_once = array();
    // r25: when a row came empty, by rid. It is hidden at the openings of the next hour.
    /** @var array<string, int> */
    public static $empty = array();
    // When the manifest was last asked to refresh its copy, a failure too (mel_catv_manifest_tried); 0: not yet.
    /** @var int */
    public static $manifest_tried = 0;
    // r25: when a request of a row failed for the server (net, rate, server), 0: it did not.
    /** @var int */
    public static $down = 0;
    // When a row timed out at an opening of r24 (mel_catv_open) or at the timer of the tab "TV" (mel_tv_refresh, the
    // same php_server), by rid; within MEL_CAT_FRESH both ask it after the others, until it loads (mel_catv_slow_note).
    /** @var array<string, int> */
    public static $slow = array();
    // r25: the tiles of the flagged rows as this screen shows them, by rid and id: the shell
    // throws away a reply cancelled by ENTER, while the listing has already moved on. Also the
    // tiles of an old copy the grid of "Show all" began anew from (mel_catv_all_list): they
    // stay on the screen it was opened from. Also the tiles "Скрыть" took out of a listing (mel_catv_drop_title)
    // and those of the listings a new filter began anew (mel_catv_filter_seen): ENTER and the info panel on a
    // screen built before still find them. It builds no row; the next main screen empties it.
    /** @var array<string, array<int|string, MelCatTile>> */
    public static $on_screen = array();
    // The screens of a folder (MEL_CATV_FOLD<id>) by their address: whether the one built last has the strip of the row
    // titles (mel_catv_rows_titles as mel_fv_folder_view built it; r25 hides the rows come empty within the hour), for the
    // corner of its info panel (mel_catv_key_titles; not built since a start of php_server: of the copy of the file).
    /** @var array<string, bool> */
    public static $fold_titles = array();
    // The rows of Melange the main screen built last shows, in its order (mel_cat_slot_names of mel_cat_tab_slots; the
    // names of mel_cat_pseudo; none before one): one hidden is not built, the titles of its tiles not asked (mel_cpm_queue,
    // mel_pg_tick).
    /** @var list<string> */
    public static $own = array();
    // The language of the last screen of rows ('': not read yet), mel_catv_ui_lang.
    /** @var string */
    public static $lang = '';
    // "Show all": by rid, a call of get_folder_rows failed; no request until ENTER on its "did not load".
    /** @var array<string, bool> */
    public static $all_failed = array();
    // "Show all": by rid, the last view has stubs (and the timer).
    /** @var array<string, bool> */
    public static $all_stubs = array();
    // "Show all": the ticks of the timer of the last view with stubs and what the last one gave, for the log.
    /** @var int */
    public static $all_ticks = 0;
    /** @var string */
    public static $all_tick_last = '';
    // The query of the last search, cut as the search cuts it: the field of the next search
    // starts with it. Memory of php_server only, as the query is in no log and no file.
    /** @var string */
    public static $last_q = '';
    // cat_logo of the screen of rows built or asked for now (mel_catv_logo_of; null: none yet, the
    // settings): its vod_r and the ids of its tiles are by it.
    /** @var bool|null */
    public static $logo = null;
    // cat_logo of the last MEL_CATV_SCREENS screens of rows at their openings, by media_url.
    /** @var array<string, bool> */
    public static $logo_of = array();
    // The same of cat_rating (mel_catv_rating_on): a screen has the plates on all its tiles or on none.
    /** @var bool|null */
    public static $rating = null;
    /** @var array<string, bool> */
    public static $rating_of = array();
    // The main screens of rows opened last (their media_url, MEL_CATV_MAINS at most, the latest last): invalidated
    // back from the player and after a mark of the own card (mel_catv_mains_anew).
    /** @var list<string> */
    public static $mains = array();
    // r25: when the operation back from the player that invalidated them began (Mel::$t0, mel_catv_after_player): the
    // first of them built again within MEL_CATV_INV_LOG_S logs the time since (O2); 0: none.
    /** @var float */
    public static $inv_t = 0.0;
    // What the filter of the listings was made of at the last operation (mel_ht_filter_sig, mel_catv_filter_seen); null:
    // none since a start of php_server. "Скрыть" sets it anew (mel_catv_hide_act).
    /** @var string|null */
    public static $filter_sig = null;
    // r25: the first row of the main screen built at its opening of a copy older than MEL_CAT_FRESH, its fresh first page
    // for a tick to ask (mel_catv_first_step; null: none), and the requests of it so far. Both anew at an opening
    // (mel_pg_screen_start).
    /** @var MelCatRow|null */
    public static $first_due = null;
    /** @var int */
    public static $first_tries = 0;
}

// ru or en, as the settings page reads it (cgi/lib/http.php).
/**
 * @return string
 */
function mel_catv_lang()
{
    $f = getenv('FS_PREFIX') . '/config/settings.properties';
    $text = is_file($f) ? strval(file_get_contents($f, false, null, 0, 65536)) : '';
    $l = preg_match('/^interface_language[ \t]*=[ \t]*(\w+)/m', $text, $m) ? $m[1] : '';
    if ($l === 'custom')
        $l = preg_match('/^noncustom_interface_language[ \t]*=[ \t]*(\w+)/m', $text, $m) ? $m[1] : '';
    return $l === 'russian' ? 'ru' : 'en';
}

// The language of the info panel and the grid: of the last screen of rows, read once
// after a restart of php_server (the grid or Back to the rows open no screen of rows).
/**
 * @return string
 */
function mel_catv_ui_lang()
{
    if (MelCat::$lang === '')
        MelCat::$lang = mel_catv_lang();
    return MelCat::$lang;
}

/**
 * @param stdClass $in
 * @param string $k
 * @return string
 */
function mel_catv_in($in, $k)
{
    return isset($in->$k) && is_string($in->$k) ? $in->$k : '';
}

/**
 * @param MelCatRow $row
 * @return string
 */
function mel_catv_rid($row)
{
    // A row of a search: a rid of its own for every search (sid), the key is one for all. A row of a folder (fold): a
    // rid of its own form, mel_catv_is_fold_rid.
    $sid = isset($row['sid']) ? $row['sid'] : null;
    $h = md5($row['key'] . ($sid !== null ? ":$sid" : ''));
    return isset($row['fold']) ? MEL_CATV_FOLD_RID . substr($h, 0, 7) : substr($h, 0, 8);
}

// $rid is of the form of mel_catv_rid (a row of the manifest, of a search, of a folder), not "more", "stub", "continue"
// and the like.
/**
 * @param string $rid
 * @return bool
 */
function mel_catv_is_row_rid($rid)
{
    return preg_match('/^[0-9a-f' . MEL_CATV_FOLD_RID . '][0-9a-f]{7}$/D', $rid) === 1;
}

// $rid is of the form of the rid of a row of a folder (mel_catv_rid: MEL_CATV_FOLD_RID and 7 hex digits): only such a
// rid needs folders.php (mel_catv_row_by_rid).
/**
 * @param string $rid
 * @return bool
 */
function mel_catv_is_fold_rid($rid)
{
    return preg_match('/^' . MEL_CATV_FOLD_RID . '[0-9a-f]{7}$/D', $rid) === 1;
}

// A listing and all its tiles so far, by the id of a tile. stale: of a copy, a request failed.
/**
 * @param MelCatState $st
 * @param list<MelCatTile> $tiles
 * @param bool $stale
 * @return MelCatList
 */
function mel_catv_list($st, $tiles, $stale)
{
    $list = array('st' => $st, 'tiles' => array(), 'stale' => $stale);
    foreach ($tiles as $t)
        $list['tiles'][$t['id']] = $t;
    return $list;
}

// Listing $list has no tile and is not at its end ("Скрыть" took its last one): its next pages are for its screen to
// ask.
/**
 * @param MelCatList $list
 * @return bool
 */
function mel_catv_list_cut($list)
{
    return !$list['tiles'] && $list['st']['end'] === '';
}

// The row of listing $list has "Show all": not at its end, or more tiles than the row shows. A search row: past a row of
// its screen, so a long one is not scrolled through.
/**
 * @param MelCatList $list
 * @return bool
 */
function mel_catv_list_more($list)
{
    return $list['st']['end'] === '' || count($list['tiles']) > (isset($list['st']['row']['q']) ? MEL_CATV_ALL_COLS : MEL_CATV_ROW_TILES);
}

// A listing from the saved first page, as if it was just got.
/**
 * @param MelCatRow $row
 * @param MelCatCached $c
 * @return MelCatList
 */
function mel_catv_list_copy($row, $c)
{
    $copy = mel_cat_state_of_copy($row, $c);
    return mel_catv_list($copy['st'], $copy['tiles'], false);
}

// The mode of the panel of an id of a tile or of "Show all" of a screen of rows: "c:" before it,
// cat_logo on (the card background, vod_r of the whole screen), "f:" off (the fanart on the right).
// The shell keeps the reply of rows_info by the id of the tile even across an exit and a new opening
// of the screen (device, r25): without the mode in the id a tile seen before a change of cat_logo
// would get the panel of the other vod_r. -> the mode, the id without it. No mode (an id of a
// screen before 0.55.0, the vod_r on the right): off.
/**
 * @param string $id
 * @return array{bool, string}
 */
function mel_catv_id_mode($id)
{
    if (strpos($id, 'c:') === 0 || strpos($id, 'f:') === 0)
        return array($id[0] === 'c', strval(substr($id, 2)));
    return array(false, $id);
}

// $id of a tile or of "Show all" with the mode of the screen (mel_catv_id_mode).
/**
 * @param string $id
 * @return string
 */
function mel_catv_tile_id($id)
{
    return (mel_catv_logo_on() ? 'c:' : 'f:') . $id;
}

// The card of the Dune of an id of a tile of a row of cards of the Dune: "continue:<movie_id>" of the row "Continue"
// (mel_cp_mid_of), "disk:<movie_id>" of the row "На диске" (mel_disk_mid_of); '' for another tile. Its card known with
// no request (mel_cp_card_known) for POP UP; the tile of either by mel_catv_tile.
/**
 * @param string $id
 * @return string
 */
function mel_catv_card_mid($id)
{
    $mid = mel_cp_mid_of($id);
    return $mid !== '' ? $mid : mel_disk_mid_of($id);
}

// The tile of an id of the screen, or null. Looked for in this order:
// 1. $tv (asked from the tab "TV"): the tiles of its file (mel_tv_tile); the listing in memory may have moved on since.
//    A tile of the row "Continue" ("continue:<movie_id>"): of the history and the pairs (mel_cp_tile), not of a listing;
//    of the row "На диске" ("disk:<movie_id>"): of the library and the pairs (mel_disk_tile_of); of the screen "Мой
//    список" ("mylist:<key>"): of its entry (mel_mlv_tile).
// 2. MelCat::$lists, "restored" ones too (mel_catv_list_restore); mel_catv_all_list begins the grid anew
//    from one older than MEL_CAT_FRESH, mel_catv_all_rows goes on from none older than MEL_CAT_STATE_TTL.
// 3. MelCat::$on_screen: r25, the flagged rows as the screen shows them; the old copy a grid began anew from.
// 4. No listing of its rid in memory (a restart of php_server, a file the shell shows without PHP): the copy
//    on the disk (mel_catv_list_restore). A listing in memory without the tile: null, the copy is not newer.
/**
 * @param string $id
 * @param bool $tv
 * @return MelCatTile|null
 */
function mel_catv_tile($id, $tv = false)
{
    list(, $id) = mel_catv_id_mode($id);
    $t = $tv ? mel_tv_tile($id) : null;
    if ($t)
        return $t;
    $p = explode(':', $id, 2);
    if (count($p) !== 2)
        return null;
    if ($p[0] === MEL_CP_RID)
        return mel_cp_mid_of($id) !== '' ? mel_cp_tile($p[1]) : null;
    if ($p[0] === MEL_DISK_RID)
        return mel_disk_mid_of($id) !== '' ? mel_disk_tile_of($p[1]) : null;
    if ($p[0] === MEL_ML_RID)
        return mel_mlv_tile($p[1]);
    if (isset(MelCat::$lists[$p[0]]['tiles'][$p[1]]))
        return MelCat::$lists[$p[0]]['tiles'][$p[1]];
    if (isset(MelCat::$on_screen[$p[0]][$p[1]]))
        return MelCat::$on_screen[$p[0]][$p[1]];
    $list = isset(MelCat::$lists[$p[0]]) ? null : mel_catv_list_restore($p[0]);
    return isset($list['tiles'][$p[1]]) ? $list['tiles'][$p[1]] : null;
}

// The listing of the row $rid of the saved manifest not in memory, from the saved first page of
// any age, no request; it goes to memory marked "restored" (mel_catv_all_list). null: no such row
// or no copy of it.
/**
 * @param string $rid
 * @return MelCatList|null
 */
function mel_catv_list_restore($rid)
{
    // A rid (mel_catv_rid), not "more", "stub" and the like: they read no manifest.
    if (!mel_catv_is_row_rid($rid))
        return null;
    $row = mel_catv_row_by_rid($rid);
    $c = $row ? mel_cat_page_cached($row, 0) : null;
    if (!$row || !$c)
        return null;
    $list = mel_catv_list_copy($row, $c);
    $list['restored'] = true;
    MelCat::$lists[$rid] = $list;
    return $list;
}

// --- Pictures: the size is in the address; a picture of another type or width is fine.

// Never empty. A path (of a picture of the Favorites of the Dune, mel_ml_url) as it is, as the shell has it in its row,
// if the file is there (PHP of the Dune adds FS_PREFIX itself, as mel_ml_fav_read): taken out of the Favorites of the
// Dune (its folder gone) or of a backup of another Dune - the usual picture of none. A picture of «Моя коллекция»
// (mel_lib_pic) as it is.
/**
 * @param MelCatTile $t
 * @return string
 */
function mel_catv_poster($t)
{
    if (mel_lib_pic($t['poster']) !== '')
        return $t['poster'];
    if (substr($t['poster'], 0, 1) === '/')
        return is_file($t['poster']) ? $t['poster'] : MEL_CATV_ICONS . 'no_movie_poster.png';
    $u = mel_img(str_replace('/poster-cache/poster/', '/poster-cache/w342/poster/', $t['poster']));
    return $u !== '' ? $u : MEL_CATV_ICONS . 'no_movie_poster.png';
}

// The fanart $bg of a tile (of a folder, a franchise: mel_catv_bg_card) in the size of the panel; none: bg0.jpg.
/**
 * @param string $bg
 * @return string
 */
function mel_catv_background($bg)
{
    $u = mel_img(strval(preg_replace('~/t/p/[a-z0-9_]+/~', '/t/p/' . MEL_CATV_BG_SIZE . '/', $bg)));
    return $u !== '' ? $u : MEL_CATV_ICONS . 'bg0.jpg';
}

// cat_logo ("Логотип фильма вместо названия" of the page) in effect on the screens of rows: on
// only where the shell sizes the background by vod_r (mel_fw_vod_r), as the card of the whole
// screen needs. Else, the setting kept as it is, the fanart on the right and the title as text;
// after an update to r25 the logo comes.
/**
 * @return bool
 */
function mel_catv_logo_effective()
{
    return Mel::$settings['cat_logo'] && mel_fw_vod_r();
}

// cat_logo (mel_catv_logo_effective) of the screen of rows built or asked for now.
/**
 * @return bool
 */
function mel_catv_logo_on()
{
    return MelCat::$logo !== null ? MelCat::$logo : mel_catv_logo_effective();
}

// cat_logo of the screen of rows $url: at its opening ($open, mel_catv_folder_view) of the settings,
// later (get_folder_rows: the rows of "Show all" as it scrolls) the same as then, so all its tiles
// are of the mode of its vod_r. A screen not among the last MEL_CATV_SCREENS (php_server restarted):
// the settings now. cat_rating the same way, so the rows of a screen are all with the rating or without.
/**
 * @param string $url
 * @param bool $open
 * @return void
 */
function mel_catv_logo_of($url, $open)
{
    if ($open || !isset(MelCat::$logo_of[$url]))
    {
        unset(MelCat::$logo_of[$url]);
        MelCat::$logo_of[$url] = mel_catv_logo_effective();
        if (count(MelCat::$logo_of) > MEL_CATV_SCREENS)
            array_shift(MelCat::$logo_of);
        unset(MelCat::$rating_of[$url]);
        MelCat::$rating_of[$url] = Mel::$settings['cat_rating'];
        if (count(MelCat::$rating_of) > MEL_CATV_SCREENS)
            array_shift(MelCat::$rating_of);
    }
    MelCat::$logo = MelCat::$logo_of[$url];
    MelCat::$rating = MelCat::$rating_of[$url];
}

// cat_rating ("Рейтинг IMDb на постерах" of the page) of the screen of rows built or asked for now.
/**
 * @return bool
 */
function mel_catv_rating_on()
{
    return MelCat::$rating !== null ? MelCat::$rating : Mel::$settings['cat_rating'];
}

// cat_logo on ($on; null: mel_catv_logo_on, the screen of rows built now): vod_r of the whole screen (the card
// background is of it), else on the right as the native one. The panel at PANE_X, at CARD_X on a screen without the
// strip of the row titles ($titles).
/**
 * @param bool $titles
 * @param bool|null $on
 * @return array{info_r: array{w: int, h: int, x: int, y: int}, vod_r: array{w: int, h: int, x: int, y: int}}
 */
function mel_catv_pane_r($titles, $on = null)
{
    if ($on === null)
        $on = mel_catv_logo_on();
    return array('info_r' => array('w' => MEL_CATV_PANE_W, 'h' => MEL_CATV_PANE_H,
            'x' => $on && !$titles ? MEL_CATV_CARD_X : MEL_CATV_PANE_X, 'y' => MEL_CATV_PANE_Y),
        'vod_r' => $on ? array('w' => 1920, 'h' => 1080, 'x' => 0, 'y' => 0) : array('w' => 1280, 'h' => 720, 'x' => 640, 'y' => 0));
}

// The top left on the screen of info_r of mel_catv_pane_r($titles, $on), where the panel is seen: the strip of the row
// titles ($titles) moves it to the right by CARD_X - PANE_X, to CARD_X whatever cat_logo; without the strip info_r
// where it is - at CARD_X with the card background, at PANE_X without it. $on: the mode of the tile (mel_catv_id_mode),
// the one of the screen that built it, not MelCat::$logo: that is of the screen of rows opened or scrolled last, a grid
// of "Show all" seen again by Back may be of the other one. The one source of the corner of the page of the info panel
// (MelKit::page, its $host: mel_catv_info).
/**
 * @param bool $titles
 * @param bool $on
 * @return array{int, int}
 */
function mel_catv_pane_at($titles, $on)
{
    $r = mel_catv_pane_r($titles, $on);
    return array($r['info_r']['x'] + ($titles ? MEL_CATV_CARD_X - MEL_CATV_PANE_X : 0), $r['info_r']['y']);
}

// The screen of rows of folder_key $key of rows_info ("melange:<media_url>"; mel_tv_is_key: an EPF of "TV") has the
// strip of the row titles, as mel_catv_rows_view sets it: a main screen, the results of a search of two groups and more
// (its rows in memory: a group each), an EPF of "TV" of two groups and more (mel_tv_titles: as its file was written), the
// tab "Подборки" (its strip), a folder as it was built last (MelCat::$fold_titles; not built since a restart of
// php_server: of two rows and more of the copy of the file, mel_fold_by_id). Another screen, no key: none.
/**
 * @param string $key
 * @return bool
 */
function mel_catv_key_titles($key)
{
    $n = strlen(MEL_PLUGIN) + 1;
    if (mel_tv_is_key($key))
        return mel_tv_titles(strval(substr($key, $n)));
    $url = substr($key, 0, $n) === MEL_PLUGIN . ':' ? strval(substr($key, $n)) : '';
    if (mel_catv_strip_tab($url) !== '')
        return true;
    if (strpos($url, MEL_CATV_FOLD) === 0)
    {
        // Not built since a restart of php_server, the shell still shows it: its rows of the copy of the file.
        if (!isset(MelCat::$fold_titles[$url]))
        {
            require_once dirname(__FILE__) . '/view_folders.php';
            $f = mel_fold_by_id(strval(substr($url, strlen(MEL_CATV_FOLD))));
            MelCat::$fold_titles[$url] = $f !== null && count($f['rows']) > 1;
        }
        return MelCat::$fold_titles[$url];
    }
    if (strpos($url, 'cat_search:') !== 0)
        return false;
    $sid = strval(substr($url, strlen('cat_search:')));
    $groups = 0;
    foreach (isset(MelCat::$searches[$sid]) ? MelCat::$searches[$sid] : array() as $rid)
        $groups += isset(MelCat::$lists[$rid]) ? 1 : 0;
    return $groups > 1;
}

// The background of the panel of tile $t (null: none, "Show all"), the one while it loads or if it
// fails (nl_bg_url), its mask, and whether it has the logo in place of the title, in the mode $on of
// the id (mel_catv_id_mode). cat_logo off: the fanart (mel_catv_background) on the right under our
// mask. On: the card background of the server, the fanart, our mask and the logo in one picture of the
// screen, so the panel comes with all of it at once (the shell switches the panel once the background
// has loaded, its pictures load after: experiments/bg_probe of the kitchen). Of the cache of
// backgrounds of the server only, <base>/poster-cache/background/<TMDB address>: the card is
// <base>/MEL_CATV_CARD[n/<logo>/]<fanart>, TMDB file names; n: no English name under the logo.
// The logo: the Russian one mel_cat_tile kept. No such fanart (none, another
// server, not of TMDB) or no tile: our dark card0.jpg, no mask; the same while a card loads.
/**
 * @param MelCatTile|null $t
 * @param bool $on
 * @return array{bg: string, nl: string|null, mask: string|null, logo: bool}
 */
function mel_catv_card($t, $on)
{
    return mel_catv_bg_card($t ? $t['background'] : '', $t ? $t['logo'] : '', $on);
}

// mel_catv_card of fanart $bg ('': none) and logo $logo ('': none) - of a tile, of a folder or a franchise of the tab
// "Подборки" (mel_fv_info).
/**
 * @param string $bg
 * @param string $logo
 * @param bool $on
 * @return array{bg: string, nl: string|null, mask: string|null, logo: bool}
 */
function mel_catv_bg_card($bg, $logo, $on)
{
    if (!$on)
        return array('bg' => mel_catv_background($bg), 'nl' => null, 'mask' => MEL_CATV_IMG . 'mask.png', 'logo' => false);
    $none = MEL_CATV_IMG . 'card0.jpg';
    if (!preg_match('~^(https?://[^\s?#]+?)/poster-cache/background/' . MEL_CAT_TMDB . '([A-Za-z0-9]{10,40}\.jpg)$~D',
        $bg, $f))
        return array('bg' => $none, 'nl' => $none, 'mask' => null, 'logo' => false);
    $logo = $logo !== '' ? basename($logo) : '';
    $path = $logo !== '' ? "n/$logo/$f[2]" : $f[2];
    return array('bg' => mel_img("$f[1]/" . MEL_CATV_CARD . $path), 'nl' => $none, 'mask' => null, 'logo' => $logo !== '');
}

// --- What to give at an opening.

// The refresh of the manifest was tried less than MEL_CAT_MANIFEST_FRESH ago: a failure keeps
// the window too, so a slow server does not hold every opening. The clock going back is not trusted.
/**
 * @return bool
 */
function mel_catv_manifest_tried()
{
    $since = time() - MelCat::$manifest_tried;
    return MelCat::$manifest_tried > 0 && $since >= 0 && $since < MEL_CAT_MANIFEST_FRESH;
}

// The refresh of a copy of the manifest in $limit s (mel_catv_manifest_get), its time remembered.
/**
 * @param int $limit
 * @return array{rows: list<MelCatRow>, err: string}
 */
function mel_catv_manifest_refresh($limit)
{
    MelCat::$manifest_tried = time();
    return mel_catv_manifest_get($limit);
}

// The manifest asked in $limit s (mel_cat_manifest_fetch): a failure of the server (mel_cat_err_down) is the server
// down, as of a row (MelCat::$down): the requests after it wait (the rows, the lazy meta, the timer of "TV").
/**
 * @param int $limit
 * @return array{rows: list<MelCatRow>, err: string}
 */
function mel_catv_manifest_get($limit)
{
    $new = mel_cat_manifest_fetch($limit);
    if (mel_cat_err_down($new['err']))
        MelCat::$down = time();
    return $new;
}

// The server failed less than MEL_CATV_DOWN_S ago. The clock going back is not trusted.
/**
 * @return bool
 */
function mel_catv_is_down()
{
    $since = time() - MelCat::$down;
    return MelCat::$down > 0 && $since >= 0 && $since < MEL_CATV_DOWN_S;
}

// Row $rid timed out less than MEL_CAT_FRESH ago (MelCat::$slow): asked after the others.
/**
 * @param string $rid
 * @return bool
 */
function mel_catv_is_slow($rid)
{
    return isset(MelCat::$slow[$rid]) && mel_cat_fresh_since(MelCat::$slow[$rid]);
}

// The err of a request of the first page of row $rid (mel_cat_reply): a timeout - into MelCat::$slow, none - out of it.
/**
 * @param string $rid
 * @param string $err
 * @return void
 */
function mel_catv_slow_note($rid, $err)
{
    if ($err === 'timeout')
        MelCat::$slow[$rid] = time();
    else if ($err === '')
        unset(MelCat::$slow[$rid]);
}

// The first page of a row asked for anew: with tiles, into MelCat::$lists (of a copy
// after a failure: stale), else what is there stays; an empty row is remembered, so is one the filter
// took all of (mel_cat_more: end "filter"), its listing kept with no tiles: within MEL_CAT_FRESH an
// opening of r24 does not ask it again (mel_catv_open), r25 hides it (mel_catv_is_empty).
// MelCat::$down by its failure: mel_cat_err_down, and a timeout unless $timeout_down is
// false (an opening: a slow row or the end of its limit, not the server down). $past: of mel_cat_more (0: the first
// page alone, a tick).
/**
 * @param MelCatRow $row
 * @param float $limit
 * @param bool $timeout_down
 * @param float|null $past
 * @return MelCatResult
 */
function mel_catv_load_first($row, $limit, $timeout_down = true, $past = null)
{
    $rid = mel_catv_rid($row);
    $st = mel_cat_row_state($row);
    $res = mel_cat_more($st, $limit, MEL_CAT_FILTER_PAGES, $past);
    if ($res['tiles'] || $st['end'] === 'filter')
        MelCat::$lists[$rid] = mel_catv_list($st, $res['tiles'], $res['stale']);
    if (!$res['tiles'] && $res['end'] && $res['err'] === '')
        MelCat::$empty[$rid] = time();
    $down = mel_cat_err_down($res['err']) || ($timeout_down && $res['err'] === 'timeout');
    MelCat::$down = $down ? time() : 0;
    return $res;
}

// The listing of row $rid in memory is fresh, with no tile and not at its end: "Скрыть" took its last one
// (mel_catv_drop_title). Its next pages are asked (mel_catv_load_next), not the row hidden till it is old.
/**
 * @param string $rid
 * @return bool
 */
function mel_catv_is_cut($rid)
{
    return isset(MelCat::$lists[$rid]) && mel_catv_list_cut(MelCat::$lists[$rid]) && mel_cat_state_fresh(MelCat::$lists[$rid]['st']);
}

// The next pages of the listing of $rid (mel_catv_is_cut) in $limit s, from where it is (mel_cat_more: while the filter
// takes all, MEL_CAT_FILTER_PAGES at most), as mel_catv_load_first: none and the end - remembered empty; MelCat::$down
// by its failure.
/**
 * @param string $rid
 * @param float $limit
 * @return MelCatResult
 */
function mel_catv_load_next($rid, $limit)
{
    $list = MelCat::$lists[$rid];
    $res = mel_cat_more($list['st'], $limit);
    mel_catv_add($list, $res);
    MelCat::$lists[$rid] = $list;
    if (!$list['tiles'] && $res['end'] && $res['err'] === '')
        MelCat::$empty[$rid] = time();
    MelCat::$down = mel_cat_err_down($res['err']) ? time() : 0;
    return $res;
}

// The rows $rows for a new screen, into MelCat::$lists. At once: listings in memory
// still fresh, then the saved first pages of any age. In $limit s, one by one: the rows
// without a copy, then the old copies (the oldest first: rows past the limit of one opening
// are first at the next), then the rows that timed out at an opening before (MelCat::$slow):
// one slow row does not take the time of every opening. A timeout is not
// the server down; on a failure of the server (mel_catv_is_down) no more requests and the
// old copies not refreshed are marked stale. Those the limit left out are not. No tile: the
// row stays out of the lists, so does a copy the filter (mel_cat_take) took all of: it is asked as one of none, the
// pages after it (mel_cat_more). A fresh listing "Скрыть" took the last tile of (mel_catv_is_cut): its next pages
// first. -> a row was asked of the server.
/**
 * @param list<MelCatRow> $rows
 * @param float $limit
 * @return bool
 */
function mel_catv_open($rows, $limit)
{
    $net = false;
    $none = array();
    $old = array();
    $slow = array();
    $old_t = array();
    $cut = array();
    foreach ($rows as $row)
    {
        $rid = mel_catv_rid($row);
        if (mel_catv_is_cut($rid))
            $cut[$rid] = $row;
        if (isset(MelCat::$lists[$rid]) && mel_cat_state_fresh(MelCat::$lists[$rid]['st']))
            continue;
        unset(MelCat::$lists[$rid]);
        $c = mel_cat_page_cached($row, 0);
        // Not "restored" (mel_catv_list_restore): this screen shows it.
        $copy = $c ? mel_catv_list_copy($row, $c) : null;
        if ($copy && $copy['tiles'])
            MelCat::$lists[$rid] = $copy;
        else
            $c = null;
        if ($c && mel_cat_is_fresh($c))
            continue;
        if (mel_catv_is_slow($rid))
            $slow[$rid] = $row;
        else if (!$c)
            $none[$rid] = $row;
        else
        {
            $old[$rid] = $row;
            $old_t[] = $c['t'];
        }
    }
    $sorted = array();
    foreach (mel_cat_oldest_first(array_keys($old), $old_t) as $rid)
        $sorted[$rid] = $old[$rid];
    $old = $sorted;
    $start = mel_now();
    $is_down = false;
    // No internet (mel_net_skip): only the rows with no copy asked.
    $off = $limit >= MEL_CATV_MIN_S && ($cut || $old || $slow) && mel_net_skip('row refresh');
    foreach ($off ? $none : $cut + $none + $old + $slow as $rid => $row)
    {
        $left = $limit - (mel_now() - $start);
        if ($left < MEL_CATV_MIN_S)
            break;
        $res = isset($cut[$rid]) ? mel_catv_load_next($rid, $left) : mel_catv_load_first($row, $left, false);
        $net = true;
        mel_catv_slow_note($rid, $res['err']);
        unset($old[$rid], $slow[$rid]);
        $is_down = mel_catv_is_down();
        if ($is_down)
            break;
    }
    if ($is_down || $off)
    {
        foreach ($old + $slow as $rid => $row)
        {
            if (!isset(MelCat::$lists[$rid]))
                continue;
            $list = MelCat::$lists[$rid];
            $list['stale'] = true;
            MelCat::$lists[$rid] = $list;
        }
    }
    return $net;
}

// --- Building of a row, by its data.

// The only place that makes a tile of a row: without a string in icon_url the whole
// shell dies (gcomp_def.c:962 assertion "url" failed).
/**
 * @param string $id
 * @param string $caption
 * @param mixed $icon
 * @return array<string, string>
 */
function mel_catv_item($id, $caption, $icon)
{
    return array(
        PluginRegularItem::id => $id,
        PluginRegularItem::icon_url => is_string($icon) && $icon !== '' ? $icon : MEL_CATV_ICONS . 'no_movie_poster.png',
        PluginRegularItem::caption => $caption);
}

// The tile of a title in row $rid: "$rid:$id" ('' the id of $t), its poster, its stickers (mel_catv_title_stickers); $mid:
// its card of the history ('' none: the badges of the first of its cards, mel_pg_tile_badge), as the panel (mel_catv_info).
/**
 * @param string $rid
 * @param MelCatTile $t
 * @param string $id
 * @param string $mid
 * @return array<string, mixed>
 */
function mel_catv_title_item($rid, $t, $id = '', $mid = '')
{
    $item = mel_catv_item(mel_catv_tile_id($rid . ':' . ($id !== '' ? $id : $t['id'])), $t['name'], mel_catv_poster($t));
    $stickers = mel_catv_title_stickers($t, $mid, $mid !== '' ? mel_cp_badge($mid, $t['type']) : mel_pg_tile_badge($t));
    if ($stickers)
        $item[PluginRegularItem::stickers] = $stickers;
    return $item;
}

// The stickers of tile $t of a title: the IMDb rating in the corner if it has one and cat_rating of the screen is on
// (mel_catv_rating_on), the badge "on the disk" (mel_catv_disk_stickers; $mid: its movie_id of the history, '' none;
// $disk_badge false: none, the row "На диске"), the badges of the history $b at the bottom (mel_pg_stickers; null: none;
// made now, never in the cache of the pages).
/**
 * @param MelCatTile $t
 * @param string $mid
 * @param MelPgBadge|null $b
 * @param bool $disk_badge
 * @return list<array<string, mixed>>
 */
function mel_catv_title_stickers($t, $mid, $b, $disk_badge = true)
{
    $stickers = mel_catv_rating_on() ? mel_catv_rate_stickers($t['imdbRating']) : array();
    if ($disk_badge)
        $stickers = array_merge($stickers, mel_catv_disk_stickers($t, $mid));
    return $b ? array_merge($stickers, mel_pg_stickers($b)) : $stickers;
}

// The number of an IMDb rating on a poster ("8.6", "10"), '' for none; also of the rows of the own
// card (mel_oc_poster_cell, MelKit::poster_cell).
/**
 * @param string $rating
 * @return string
 */
function mel_catv_rate_text($rating)
{
    // What a rating is: mel_cat_rate, also of an old record of "Мой список", not of a tile (mel_cat_tile).
    $s = mel_cat_rate($rating);
    return $s === '10.0' ? '10' : $s;
}

// The plate and the number of an IMDb rating (mel_catv_rate_text), none for none. In pixels of the
// poster 190x285, the shell scales them in focus. The shell puts the text at the left of its r and a
// pixel over the middle of it: the r of the text is a pixel lower than the plate, its x centres the
// number by font_w.php.
/**
 * @param string $rating
 * @return list<array<string, mixed>>
 */
function mel_catv_rate_stickers($rating)
{
    $s = mel_catv_rate_text($rating);
    if ($s === '')
        return array();
    $p = MEL_CATV_RATE_PAD;
    $x = $p + intval(round((MEL_CATV_RATE_W - mel_gc_sum($s, MEL_CATV_RATE_PX)) / 2));
    return array(
        array(PluginRegularSticker::r => array('w' => MEL_CATV_RATE_W, 'h' => MEL_CATV_RATE_H, 'x' => $p, 'y' => $p),
            PluginRegularSticker::icon_url => MEL_CATV_RATE_PLATE),
        array(PluginRegularSticker::r => array('w' => $p + MEL_CATV_RATE_W - $x, 'h' => MEL_CATV_RATE_H, 'x' => $x, 'y' => $p + 1),
            PluginRegularSticker::text => $s));
}

// The badge "on the disk" of tile $t (mel_lib_tile_has; $mid: its movie_id of the history, '' none), none for none.
/**
 * @param MelCatTile $t
 * @param string $mid
 * @return list<array<string, mixed>>
 */
function mel_catv_disk_stickers($t, $mid = '')
{
    if (!mel_lib_tile_has($t, $mid))
        return array();
    $wh = MEL_CATV_DISK_WH;
    return array(array(PluginRegularSticker::r => array('w' => $wh, 'h' => $wh, 'x' => MEL_PG_W - MEL_CATV_RATE_PAD - $wh,
        'y' => MEL_CATV_RATE_PAD), PluginRegularSticker::icon_url => MEL_CATV_DISK));
}

// The title over the row of group "row:$g".
/**
 * @param string $g
 * @param string $caption
 * @return array<string, mixed>
 */
function mel_catv_title_row($g, $caption)
{
    return array(
        PluginRow::type => PLUGIN_ROW_TYPE_TITLE,
        PluginRow::id => "title:$g",
        PluginRow::group_id => "row:$g",
        PluginRow::height => 55,
        PluginRow::inactive_height => 0,
        PluginRow::data => array(
            PluginTitleRow::caption => $caption,
            PluginTitleRow::color => '#FFFFFFE0',
            PluginTitleRow::font_size => 30,
            PluginTitleRow::left => 100,
            PluginTitleRow::dy => 9,
            PluginTitleRow::active_dy => 0,
            PluginTitleRow::width => 1920,
            PluginTitleRow::fade_enabled => true,
            PluginTitleRow::fade_color => '#FF606060',
            PluginTitleRow::lite_fade_color => '#FF808080'));
}

// A row of the panel: its title and tiles, the first page and "Show all", or $items
// instead of them. $options: of the row of tiles. $rid: the rid of its ids ('': of the row, mel_catv_rid; a row of
// our own, "Continue": its own).
/**
 * @param MelCatList $list
 * @param string $lang
 * @param list<array<string, mixed>>|null $items
 * @param int $options
 * @param string $rid
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function mel_catv_row_defs($list, $lang, $items = null, $options = 0, $rid = '')
{
    $row = $list['st']['row'];
    if ($rid === '')
        $rid = mel_catv_rid($row);
    $more = '';
    // The no-break space at the end of the name of a search row (cat_movies) not before the mark.
    $title = $list['stale'] ? strval(preg_replace('/\x{00A0}$/u', '', $row['name'])) . ' (' . mel_tr($lang, 'cat_saved') . ')' : $row['name'];
    if ($items === null)
    {
        $items = array();
        mel_lib_tile_start();
        foreach (array_slice($list['tiles'], 0, MEL_CATV_ROW_TILES) as $t)
            $items[] = mel_catv_title_item($rid, $t);
        if (mel_catv_list_more($list))
        {
            // Of a search: and its id, as in cat_grid:. A search by its query: a row of a pick or of a folder has a sid too.
            $more = mel_catv_tile_id(isset($row['q'], $row['sid']) ? "more:$rid:{$row['sid']}" : "more:$rid");
            $items[] = mel_catv_item($more, mel_tr($lang, 'cat_more'), MEL_CATV_ICONS . 'more.png');
        }
    }
    $defs = array(
        mel_catv_title_row($rid, $title),
        array(
            PluginRow::type => PLUGIN_ROW_TYPE_REGULAR,
            PluginRow::id => "items:$rid",
            PluginRow::title => $title,
            PluginRow::header_id => MEL_CATV_HEADER . $rid,
            PluginRow::group_id => "row:$rid",
            PluginRow::height => 302,
            PluginRow::inactive_height => 300,
            PluginRow::data => array(
                PluginRegularRow::items => $items,
                PluginRegularRow::item_params_template_id => 'common',
                PluginRegularRow::width => 1920,
                PluginRegularRow::left_padding => 90,
                PluginRegularRow::inactive_left_padding => 120,
                PluginRegularRow::right_padding => 120,
                PluginRegularRow::fade_enabled => true,
                PluginRegularRow::fade_icon_mix_color => 0,
                PluginRegularRow::fade_icon_mix_alpha => 200,
                PluginRegularRow::lite_fade_icon_mix_alpha => 128,
                PluginRegularRow::fade_caption_color => '#FF808080')));
    if ($options)
        $defs[1][PluginRow::options] = $options;
    // ENTER on the title of the row in the panel of titles: "Show all", as genre_rows_screen.php.
    if ($more !== '')
        $defs[1][PluginRow::show_all_action] = mel_input('cat_all', array('cat_more' => $more));
    return $defs;
}

// --- r25: rows the shell asks for (get_folder_rows).

// The flag of a row to ask for; 0: r24, no such operation, the rows load at an opening.
/**
 * @return int
 */
function mel_catv_loading_flag()
{
    return defined('PLUGIN_OP_GET_FOLDER_ROWS') && defined('PLUGIN_ROW_OPT_LOADING') ? PLUGIN_ROW_OPT_LOADING : 0;
}

/**
 * @param string $rid
 * @return bool
 */
function mel_catv_is_empty($rid)
{
    return isset(MelCat::$empty[$rid]) && mel_cat_fresh_since(MelCat::$empty[$rid]);
}

// A tile of a message: "fail:<rid>" (cat_row_failed, ENTER tries again) or "empty:<rid>" (cat_row_empty).
/**
 * @param string $rid
 * @param string $note
 * @param string $lang
 * @return array<string, string>
 */
function mel_catv_note_item($rid, $note, $lang)
{
    return mel_catv_item(($note === 'cat_row_empty' ? 'empty:' : 'fail:') . $rid, mel_tr($lang, $note), MEL_CATV_ICONS . 'no_movie_poster.png');
}

// A row without tiles of titles. $note '': stubs for the shell to ask for. Else one tile
// with this message and no flag: a row hidden on the screen takes the focus away with it.
/**
 * @param MelCatRow $row
 * @param string $lang
 * @param string $note
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function mel_catv_row_note($row, $lang, $note)
{
    $rid = mel_catv_rid($row);
    $list = mel_catv_list(mel_cat_row_state($row), array(), false);
    if ($note !== '')
        return mel_catv_row_defs($list, $lang, array(mel_catv_note_item($rid, $note, $lang)));
    $items = array();
    for ($i = 0; $i < MEL_CATV_STUBS; $i++)
        $items[] = mel_catv_item("stub:$rid:$i", mel_tr($lang, 'cat_row_loading'), MEL_CATV_ICONS . 'loading_movie_poster.png');
    return mel_catv_row_defs($list, $lang, $items, mel_catv_loading_flag());
}

// The row $row now, never flagged (such a row is not asked for again): from memory or the
// cache when it can be, so a repeat of a call the shell cancelled (ENTER) is at once and
// the same; a new state every time, its skip never moves on. Else asked in $limit s; the
// server down: no request, what memory has is a saved copy. A listing "Скрыть" took the last tile of
// (mel_catv_is_cut): its next pages. No tiles: one tile "empty" or "did not load". -> its title and its row.
/**
 * @param MelCatRow $row
 * @param string $lang
 * @param float $limit
 * @param bool $timeout_down
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function mel_catv_row_now($row, $lang, $limit, $timeout_down = true)
{
    $rid = mel_catv_rid($row);
    $copy = isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'];
    $ready = $copy && mel_cat_state_fresh(MelCat::$lists[$rid]['st']);
    // No internet (mel_net_skip): an old copy or a listing in memory is not asked anew.
    $hold = mel_catv_is_down() || (!$ready && ($copy || mel_catv_is_cut($rid)) && mel_net_skip('row refresh'));
    if (mel_catv_is_cut($rid) && !$hold)
        mel_catv_load_next($rid, $limit);
    else if (!$ready && !mel_catv_is_empty($rid) && !$hold)
        mel_catv_load_first($row, $limit, $timeout_down);
    if (isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'])
    {
        if (!mel_cat_state_fresh(MelCat::$lists[$rid]['st']))
            MelCat::$lists[$rid]['stale'] = true;
        return mel_catv_row_defs(MelCat::$lists[$rid], $lang);
    }
    return mel_catv_row_note($row, $lang, mel_catv_is_empty($rid) ? 'cat_row_empty' : 'cat_row_failed');
}

// The row $rid for the shell (mel_catv_row_now) -> the row and, only for a saved copy, its
// title: the shell replaces any row of a reply by its id, and that is the only way the
// title gets the mark.
/**
 * @param string $rid
 * @param string $lang
 * @return non-empty-list<array<string, mixed>>
 */
function mel_catv_row_answer($rid, $lang)
{
    $row = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid]['st']['row'] : mel_catv_row_by_rid($rid);
    if (!$row)
    {
        mel_log('catalog: row: unknown id');
        $row = array('key' => '', 'type' => 'movie', 'id' => '', 'name' => mel_tr($lang, 'cat_title'), 'genre' => '', 'home' => false, 'group' => '');
        $defs = mel_catv_row_note($row, $lang, 'cat_row_failed');
        return array($defs[1]);
    }
    $defs = mel_catv_row_now($row, $lang, MEL_CATV_ROW_S);
    $saved = isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'] && MelCat::$lists[$rid]['stale'];
    return $saved ? array($defs[1], $defs[0]) : array($defs[1]);
}

// get_folder_rows: "Show all": mel_catv_all_rows. Else one row a call (a saved copy: and
// its title), the shell asks for the rest next.
// Always a row with the id asked: on a reply without rows the shell asks again
// every ~1 ms.
/**
 * @param stdClass $in
 * @return array{rows: list<array<string, mixed>>}
 */
function mel_catv_rows_op($in)
{
    $ids = isset($in->row_ids) && is_array($in->row_ids) ? $in->row_ids : array();
    $url = mel_catv_in($in, 'media_url');
    mel_catv_logo_of($url, false);
    if (strpos($url, 'cat_grid:') === 0)
    {
        $all = mel_catv_all_rows($url, $ids);
        mel_pg_rows_answered();
        return array('rows' => $all);
    }
    $id = isset($ids[0]) && is_string($ids[0]) ? $ids[0] : 'items:';
    $rid = strpos($id, 'items:') === 0 ? strval(substr($id, strlen('items:'))) : '';
    $rows = mel_catv_row_answer($rid, mel_catv_lang());
    // The id and the header asked, of an unknown row too.
    $rows[0][PluginRow::id] = $id;
    $rows[0][PluginRow::header_id] = MEL_CATV_HEADER . $rid;
    mel_pg_rows_answered();
    return array('rows' => $rows);
}

/**
 * @param int $w
 * @param int $h
 * @param int $dx
 * @param int $iw
 * @param int $ih
 * @param int $idy
 * @param int $cdy
 * @param string $color
 * @return array<string, int|string>
 */
function mel_catv_item_vars($w, $h, $dx, $iw, $ih, $idy, $cdy, $color)
{
    return array(
        PluginRegularItemVariableParams::width => $w,
        PluginRegularItemVariableParams::height => $h,
        PluginRegularItemVariableParams::dx => $dx,
        PluginRegularItemVariableParams::icon_width => $iw,
        PluginRegularItemVariableParams::icon_height => $ih,
        PluginRegularItemVariableParams::icon_dy => $idy,
        PluginRegularItemVariableParams::caption_dy => $cdy,
        PluginRegularItemVariableParams::caption_color => $color,
        PluginRegularItemVariableParams::caption_font_size => 28);
}

// The template "common" of the tiles; $m: the margins of the selection, left, top, right, bottom.
/**
 * @param array{int, int, int, int} $m
 * @return array<string, mixed>
 */
function mel_catv_item_tpl($m)
{
    return array(
        PluginRegularItemParams::def => mel_catv_item_vars(200, 302, 0, 190, 285, 7, 10, '#FFAFAFA0'),
        PluginRegularItemParams::sel => mel_catv_item_vars(200, 302, 0, 200, 300, 0, 10, '#FFFFFFE0'),
        PluginRegularItemParams::inactive => mel_catv_item_vars(200, 300, 5, 190, 285, 0, 0, '#00000000'),
        PluginRegularItemParams::loading_url => MEL_CATV_ICONS . 'loading_movie_poster.png',
        PluginRegularItemParams::load_failed_url => MEL_CATV_ICONS . 'no_movie_poster.png',
        PluginRegularItemParams::caption_max_num_lines => 3,
        PluginRegularItemParams::caption_line_spacing => 3,
        PluginRegularItemParams::sticker_text_size => MEL_CATV_RATE_PX,
        PluginRegularItemParams::sel_margins => array(
            PluginMargins::left => $m[0], PluginMargins::top => $m[1],
            PluginMargins::right => $m[2], PluginMargins::bottom => $m[3]));
}

// The actions of the rows. $from: 'results:<id of the search>' on the results of a search, a
// new search replaces them; else the address of the screen, for its "did not load" tile.
/**
 * @param string $from
 * @return array<string, MelAction>
 */
function mel_catv_actions($from)
{
    $p = array('from' => $from);
    $info = mel_input('cat_info');
    // As the sample proven on the device: no timeout and no dialog on a focus move.
    $info[GuiAction::data] = null;
    return array(
        GUI_EVENT_KEY_ENTER => mel_input('cat_enter', $p, MEL_CARD_DELAY),
        GUI_EVENT_KEY_POPUP_MENU => mel_input('cat_menu', $p),
        GUI_EVENT_KEY_SEARCH => mel_input('cat_search', $p),
        GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE => $info) + mel_egg_acts();
}

// The focusable_def of a part of the strip. $m: sel_margins, left, top, right, bottom; the frame of
// the shell is a 5 px line across the edges of the part grown by them, with a glow of ~6 px.
/**
 * @param array{int, int, int, int} $m
 * @return array<string, mixed>
 */
function mel_catv_strip_focusable($m)
{
    return array(
        GCompFocusableDef::sel_margins => array(
            PluginMargins::left => $m[0], PluginMargins::top => $m[1], PluginMargins::right => $m[2], PluginMargins::bottom => $m[3]),
        GCompFocusableDef::background_url => null);
}

// The icons of the strip in its order, id => (key of the caption, picture, alpha), for the strip and its
// items of POP UP (mel_catv_menu). Their glyphs 48x48 at 8, 8 of the PNG; grey #AAAAAA as the
// native ones: the magnifier is white at most (alpha 170), the clock #F8F8F8 (alpha 175), the gear
// and the heart #BBBBBB (alpha 232). "На TorrServer" (view_ts.php) after the heart, ours, grey as it; «Коллекция»
// (view_coll.php) after it, when the collection has a title; «Что посмотреть» (view_pick.php) before the magnifier,
// always.
/**
 * @return array<string, array{0: string, 1: string, 2: int}>
 */
function mel_catv_strip_icons()
{
    $icons = array(
        'tab_continue' => array('cp_row_continue', MEL_CATV_ICONS . MEL_CATV_ICON_CONT, 175),
        'tab_mylist' => array('ml_title', MEL_CATV_ICONS . MEL_CATV_ICON_MYLIST, 232));
    if (mel_tsl_on())
        $icons['tab_ts'] = array('tsl_title', MEL_TSL_ICON, 232);
    if (mel_cv_on())
        $icons['tab_coll'] = array('coll_title', MEL_CV_ICON, 232);
    return $icons + array(
        'tab_pick' => array('pick_title', MEL_PK_ICON, 232),
        'tab_search' => array('cat_search', MEL_CATV_ICONS . MEL_CATV_ICON_SEARCH, 170),
        'tab_setup' => array('setup_menu', MEL_CATV_ICONS . MEL_CATV_ICON_SETUP, 232));
}

// The strip of the main screen of the tab $tab: its title row, a focusable row of GComps and a
// gap. With the panel of titles on, a row without a title before the rows with one hangs the
// screen, so the strip has a title and a group as a row of posters. Its parts: the tabs as text,
// the open one underlined, and the icons of the shell, all focusable; the margins of the frame
// leave ~15 px at the sides of a word or a glyph and 7-9 px above and below.
/**
 * @param string $tab
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_catv_strip_rows($tab, $lang)
{
    $defs = array();
    $items = array();
    // A label of 38 px is 38 high, the caps from 6 down to the baseline at 33: the baseline at
    // 83, ~150 of the screen as the native menu. "Series" 46 px right of the box of "Movies",
    // the words ~50 apart as in the native menu, in any language.
    foreach (array('movie' => 'cat_tab_movies', 'series' => 'cat_tab_series', 'folders' => 'cat_tab_folders') as $type => $key)
    {
        $id = "tab_$type";
        $caption = mel_tr($lang, $key);
        $geom = $type === 'movie' ? mel_gc_at(-1, -1, 128, 50) : mel_gc_geom(-1, -1, mel_gc_next_right(46));
        $def = mel_gc_ttf($id, $geom, $caption, MEL_CATV_TAB_PX, $type === $tab ? MEL_CATV_TITLE_COLOR : MEL_CATV_TEXT_COLOR);
        $def[GComponentDef::focusable_def] = mel_catv_strip_focusable(array(16, 4, 16, 8));
        $defs[] = $def;
        $items[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => $id,
            GCompItemDef::caption => $caption, GCompItemDef::icon_url => null);
    }
    // The line under the open tab: as wide as its word, 3 px under the baseline, inside the frame.
    $defs[] = mel_gc_rect(mel_gc_geom(0, 4, mel_gc_align(0, 36, true, false, 0, 0, 0, 0, "tab_$tab")), MEL_CATV_UNDERLINE);
    // The icons (mel_catv_strip_icons) 75 apart as the native ones, from the right: the gear
    // ends at 1660, its frame at 1670.
    $icons = mel_catv_strip_icons();
    $i = 0;
    $n = count($icons);
    foreach ($icons as $id => $t)
    {
        $defs[] = array(
            GComponentDef::id => $id,
            GComponentDef::geom_def => mel_gc_at(64, 64, 1596 - 75 * ($n - 1 - $i++), 34),
            GComponentDef::focusable_def => mel_catv_strip_focusable(array(10, 2, 10, 3)),
            GComponentDef::kind => GCOMPONENT_IMAGE,
            GComponentDef::specific_def => array(
                GCompImageDef::url => $t[1],
                GCompImageDef::keep_aspect_ratio => true,
                GCompImageDef::upscale_enabled => false,
                GCompImageDef::alpha => $t[2]));
        $items[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => $id,
            GCompItemDef::caption => mel_tr($lang, $t[0]), GCompItemDef::icon_url => $t[1]);
    }
    $title = mel_tr($lang, 'cat_tab_menu');
    return array(
        mel_catv_title_row(MEL_CATV_STRIP, $title),
        array(
            PluginRow::type => PLUGIN_ROW_TYPE_GCOMPS,
            PluginRow::id => MEL_CATV_STRIP,
            PluginRow::title => $title,
            PluginRow::group_id => 'row:' . MEL_CATV_STRIP,
            PluginRow::ui_level => 0,
            PluginRow::height => 90,
            PluginRow::inactive_height => 90,
            PluginRow::focusable => true,
            PluginRow::data => array(
                PluginGCompsRow::defs => $defs,
                PluginGCompsRow::ui_state => array(
                    GCompUiStateDef::items => $items,
                    GCompUiStateDef::title => null,
                    GCompUiStateDef::bg_url => null,
                    GCompUiStateDef::poster_url => null,
                    GCompUiStateDef::view_params => null),
                PluginGCompsRow::width => 1920)),
        array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => 20, PluginRow::inactive_height => 50));
}

// The tab of the strip of a screen $from: of a main screen its type (mel_catv_tab), of the tab "Подборки" 'folders'; '':
// a screen with no strip.
/**
 * @param string $from
 * @return string
 */
function mel_catv_strip_tab($from)
{
    return $from === MEL_CATV_FOLDERS ? 'folders' : mel_catv_tab($from);
}

// The focus on the part $id of the strip, as the shell takes it after a switch of the tab.
/**
 * @param string $id
 * @return string
 */
function mel_catv_strip_sel($id)
{
    return "1\n0\n" . MEL_CATV_STRIP_HEADER . "\n" . MEL_CATV_STRIP . "\n$id\npri:1\n$id\n1\n1\n";
}

// The screen of the rows $defs from $from (mel_catv_rows_view) has the strip of the row titles (device r25): a screen with
// the strip (mel_catv_strip_tab), else two groups and more (a title of a row each): a search, an EPF of "TV" (mel_tv_views).
/**
 * @param list<array<string, mixed>> $defs
 * @param string $from
 * @return bool
 */
function mel_catv_rows_titles($defs, $from)
{
    if (mel_catv_strip_tab($from) !== '')
        return true;
    $groups = 0;
    foreach ($defs as $def)
        $groups += $def[PluginRow::type] === PLUGIN_ROW_TYPE_TITLE ? 1 : 0;
    return $groups > 1;
}

// The screen of the rows $defs. The key set of RowsFactory::pane r25, nulls too;
// row_dup_map: a literal, the r24 API has no such constant. A screen with the strip ($from, mel_catv_strip_tab): the strip
// first, above min_row_index_for_y2 (laid out from the top, the rows right under it while it
// has the focus; under it the rows as before, the focused one on screen_y2).
/**
 * @param list<array<string, mixed>> $defs
 * @param mixed $sel_state
 * @param string $from
 * @param bool $tick
 * @return array<string, mixed>
 */
function mel_catv_rows_view($defs, $sel_state, $from, $tick = false)
{
    $rows = array(array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => 10, PluginRow::inactive_height => 10));
    $tab = mel_catv_strip_tab($from);
    if ($tab !== '')
        $rows = array_merge($rows, mel_catv_strip_rows($tab, mel_catv_ui_lang()));
    // The first title of the rows.
    $y2_index = $tab !== '' ? count($rows) : 0;
    $rows = array_merge($rows, $defs);
    $rows[] = array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => 80, PluginRow::inactive_height => 80);
    $r = mel_catv_pane_r(mel_catv_rows_titles($defs, $from));
    $pane = array(
        PluginRowsPane::rows => $rows,
        'row_dup_map' => null,
        PluginRowsPane::bg => null,
        PluginRowsPane::initial_focus_row_id => null,
        PluginRowsPane::focus => array(
            GCompFocusDef::type => GCOMP_FOCUS_DEFAULT_CUT_IMAGE,
            GCompFocusDef::type2 => GCOMP_FOCUS_DEFAULT_RECT),
        PluginRowsPane::header_enabled => true,
        PluginRowsPane::single_list_navigation => false,
        PluginRowsPane::initial_focus_header => -1,
        PluginRowsPane::initial_focus_item_id => null,
        PluginRowsPane::horizontal_focus_freedom_factor => 0.89,
        PluginRowsPane::horizontal_focus_end_min_offset => 130,
        PluginRowsPane::vertical_focus_freedom_factor => 0.0,
        PluginRowsPane::vertical_focus_gravity => -0.5,
        PluginRowsPane::vertical_focus_end_min_offset => 50,
        PluginRowsPane::screen_r => array('w' => 1920, 'h' => 1080, 'x' => 0, 'y' => 0),
        PluginRowsPane::screen_y2 => 600,
        PluginRowsPane::min_row_index_for_y2 => $y2_index,
        PluginRowsPane::info_r => $r['info_r'],
        PluginRowsPane::vod_r => $r['vod_r'],
        PluginRowsPane::regular_item_params_templates => array('common' => mel_catv_item_tpl(array(3, 3, 3, 4))));
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
        PluginFolderView::data => array(
            PluginRowsFolderView::pane => $pane,
            PluginRowsFolderView::sel_state => is_string($sel_state) && $sel_state !== '' ? $sel_state : null,
            PluginRowsFolderView::actions => mel_catv_actions($from) + ($tick ? array(GUI_EVENT_TIMER => mel_catv_tick($from)) : array()),
            PluginRowsFolderView::timer => $tick ? array(GuiTimerDef::delay_ms => MEL_PG_TICK_MS) : null));
}

// --- Screens.

// The tab of a screen of the rows (mel_catv_main_url): 'movie' of "catalog" (the entry),
// "catalog:<n>" and "cat_tab:movie"; the type of "cat_tab:<type>", "cat_tab:<type>:<n>". '': not
// such a screen. "catalog" and "cat_tab:movie" are the same screen, only the focus at the opening
// differs: on the panel, on the tab.
/**
 * @param string $media_url
 * @return string
 */
function mel_catv_tab($media_url)
{
    if ($media_url === 'catalog' || strpos($media_url, 'catalog:') === 0)
        return 'movie';
    return preg_match('/^cat_tab:(movie|series)(?::|$)/', $media_url, $m) ? $m[1] : '';
}

// The address of the main screen of the tab $tab. No $n: "cat_tab:<type>", a switch of the tab,
// the focus on it (mel_catv_main_view). $n, a new id of a screen (cat_retry, mel_setup_apply):
// "catalog:<n>" of the movies, "cat_tab:series:<n>", the focus where the shell puts it.
/**
 * @param string $tab
 * @param string $n
 * @return string
 */
function mel_catv_main_url($tab, $n = '')
{
    if ($n === '')
        return "cat_tab:$tab";
    return $tab === 'series' ? "cat_tab:series:$n" : "catalog:$n";
}

/**
 * @param string $media_url
 * @return bool
 */
function mel_catv_is_main($media_url)
{
    return mel_catv_tab($media_url) !== '';
}

// The address of the screen of $from of the actions of a screen of rows (mel_catv_actions): of the results of a search
// "results:<id>" "cat_search:<id>", of an EPF of "TV" none (''), else $from itself.
/**
 * @param string $from
 * @return string
 */
function mel_catv_screen_of($from)
{
    if (strpos($from, 'results:') === 0)
        return 'cat_search:' . substr($from, strlen('results:'));
    return mel_tv_is_from($from) ? '' : $from;
}

/**
 * @param string $media_url
 * @return bool
 */
function mel_catv_is_screen($media_url)
{
    return mel_catv_is_main($media_url) || strpos($media_url, 'cat_grid:') === 0 || strpos($media_url, 'cat_search:') === 0 ||
        mel_mlv_is_screen($media_url) || $media_url === MEL_TSL_URL || mel_catv_is_fold_screen($media_url);
}

// $media_url is a screen of the tab "Подборки" (view_folders.php, not loaded here): the tab, a folder or the grid of a group.
/**
 * @param string $media_url
 * @return bool
 */
function mel_catv_is_fold_screen($media_url)
{
    return $media_url === MEL_CATV_FOLDERS || strpos($media_url, MEL_CATV_FOLD) === 0 || strpos($media_url, MEL_CATV_FGRP) === 0;
}

// $id (no mode, mel_catv_id_mode) is a tile of the tab "Подборки" or of a folder (view_folders.php, not loaded here):
// a folder "fold:<id>", a franchise "fr:<rid>", "Show all" of a group "fgrp:<id>".
/**
 * @param string $id
 * @return bool
 */
function mel_catv_is_fold_tile($id)
{
    return preg_match('/^(?:fold|fr|fgrp):/', $id) === 1;
}

/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_catv_folder_view($media_url, $sel_state)
{
    mel_catv_logo_of($media_url, true);
    if (strpos($media_url, 'cat_grid:') === 0)
        return mel_catv_all_ok() ? mel_catv_all_view($media_url, $sel_state) : mel_catv_grid_view($media_url);
    if (strpos($media_url, 'cat_search:') === 0)
        return mel_catv_results_view(substr($media_url, strlen('cat_search:')), $sel_state);
    if (mel_mlv_is_screen($media_url))
        return mel_mlv_view($media_url, $sel_state);
    if ($media_url === MEL_TSL_URL)
        return mel_tsl_view();
    if (mel_catv_is_fold_screen($media_url))
    {
        require_once dirname(__FILE__) . '/view_folders.php';
        return mel_fv_view($media_url, $sel_state);
    }
    return mel_catv_main_view($media_url, $sel_state);
}

// A label and a button of a screen of controls of the shell (mel_catv_message_view).
/**
 * @param string|null $title
 * @param string $caption
 * @return array<string, mixed>
 */
function mel_catv_msg_label($title, $caption)
{
    return mel_ctl('', GUI_CONTROL_LABEL, array(GuiLabelDef::caption => $caption), $title);
}

/**
 * @param string $name
 * @param string $caption
 * @param array<string, mixed> $action
 * @return array<string, mixed>
 */
function mel_catv_msg_button($name, $caption, $action)
{
    return mel_ctl($name, GUI_CONTROL_BUTTON, array(
        GuiButtonDef::caption => $caption, GuiButtonDef::width => 600, GuiButtonDef::push_action => $action));
}

// A message instead of an empty screen $from, and a way to try again.
/**
 * @param string $key
 * @param string $lang
 * @param string $from
 * @return array<string, mixed>
 */
function mel_catv_message_view($key, $lang, $from)
{
    mel_log("catalog: screen: $key");
    return array(
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_CONTROLS,
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::data => array(
            PluginControlsFolderView::defs => array(
                mel_catv_msg_label(null, mel_tr($lang, $key)),
                mel_catv_msg_button('retry', mel_tr($lang, 'cat_retry'), mel_input('cat_retry', array('from' => $from)))),
            PluginControlsFolderView::initial_sel_ndx => -1));
}

// The manifest: a copy within MEL_CAT_MANIFEST_FRESH as it is; no copy: one request that holds the screen.
// r25: the first row now (mel_catv_row_now), the others: a fresh copy ready, an old one
// flagged, none: stubs; get_folder_rows asks for the flagged ones. r24: the rows in MEL_CATV_OPEN_S.
// Only the rows of the tab of $media_url, in the order of the user, those of Melange at their places (mel_cat_tab_slots).
// An older copy is refreshed, once in MEL_CAT_MANIFEST_FRESH even on a failure (mel_catv_manifest_tried): r24 first
// here (a failure: the copy); r25 here at the end, in MEL_CATV_REFRESH_S: the shell asks get_folder_rows only of the rows
// near the focus, of the flagged ones maybe none.
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_catv_main_view($media_url, $sel_state)
{
    $start = mel_now();
    MelCat::$on_screen = array();
    MelCat::$mains = array_values(array_diff(MelCat::$mains, array($media_url)));
    MelCat::$mains[] = $media_url;
    MelCat::$mains = array_slice(MelCat::$mains, -MEL_CATV_MAINS);
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $tab = mel_catv_tab($media_url);
    // Built again by a tick of its own that got meta (mel_pg_anew_take): no opening - its ticks go on
    // (mel_pg_tick_set).
    $anew = mel_pg_anew_take($media_url);
    // A switch of the tab (mel_catv_strip_enter): the shell brings no sel_state, the focus goes
    // to the tab pressed. Else none of ours: at an opening the focus is on the panel.
    if ((!is_string($sel_state) || $sel_state === '') && $media_url === mel_catv_main_url($tab))
        $sel_state = mel_catv_strip_sel("tab_$tab");
    $loading = mel_catv_loading_flag();
    $copy = mel_cat_manifest_copy();
    $rows = $copy['rows'];
    // No request of the manifest due: a recent copy, a recent try, or asked in this opening. MEL_CATV_OPEN_S
    // counts from $rows_t0: after the first manifest (no copy), else from the start, the refresh within it.
    $manifest_done = mel_cat_manifest_recent($copy) || mel_catv_manifest_tried();
    $rows_t0 = $start;
    if (!$rows)
    {
        $new = mel_catv_manifest_get(MEL_CATV_MANIFEST_S);
        $rows = $new['rows'];
        $manifest_done = true;
        $rows_t0 = mel_now();
        if (!$rows)
            return mel_catv_message_view('cat_unavailable', $lang, $media_url);
    }
    else if (!$loading && !$manifest_done && !mel_catv_is_down() && !mel_net_skip('manifest refresh'))
    {
        $new = mel_catv_manifest_refresh(MEL_CATV_REFRESH_S);
        $manifest_done = true;
        if ($new['rows'])
            $rows = $new['rows'];
    }
    $slots = mel_cat_tab_slots($rows, Mel::$settings['cat_rows'], $tab);
    $rows = mel_cat_slot_rows($slots);
    if (!$rows)
    {
        mel_log("catalog: screen: $tab: no rows");
        return mel_catv_rows_view(mel_catv_tab_empty($tab, $lang, false), $sel_state, $media_url);
    }
    $defs = array();
    // The rows shown: mel_catv_shown_rows, on r25 now, on r24 after the opening got their tiles.
    $shown = $loading ? mel_catv_shown_rows($rows, $loading) : $rows;
    // r25: all the rows of the tab came empty within the hour: the strip stays, not "did not load".
    if (!$shown)
    {
        mel_log("catalog: screen: $tab: all " . count($rows) . ' rows empty');
        return mel_catv_rows_view(mel_catv_tab_empty($tab, $lang, true), $sel_state, $media_url);
    }
    if (!$anew)
        mel_pg_screen_start();
    // The rows of Melange shown at their places (by default "Continue" first, of the history, then "Мой список" of the
    // tab, then "На диске"; a hidden one not built): ready at once, the meta of their tiles first (mel_cpm_build: kept, of the rows in
    // memory or on the disk, else asked in MEL_CPM_BUILD_S; r24 in what is left of MEL_CATV_OPEN_S but
    // MEL_CATV_OPEN_ROW_S, under MEL_CPM_MIN_S none asked). Their tiles with no meta still are for the lazy meta of this
    // screen (mel_cpm_step), those of the upper row first. Built again by the tick of a screen of Fav over it
    // (mel_mlv_under): none asked, the ticks of that screen ask; its own timer still (after Back the lazy step goes on),
    // its ticks wait for those of that screen (mel_pg_tick, MEL_PG_FAV_QUIET_S). Built again by its own tick: none asked
    // either, its next ticks ask.
    $names = mel_cat_slot_names($slots);
    $under = mel_mlv_under($media_url);
    mel_cpm_build($tab, $under !== '' || $anew ? 0.0 : ($loading ? MEL_CPM_BUILD_S :
        max(0.0, min(MEL_CPM_BUILD_S, MEL_CATV_OPEN_S - (mel_now() - $rows_t0) - MEL_CATV_OPEN_ROW_S))), $names);
    $own = array();
    $miss = array();
    $ml_miss = array();
    if (in_array('@continue', $names, true))
        $own['@continue'] = mel_cp_row_defs($tab, $lang, $cp_tiles, $miss);
    if (in_array('@mylist', $names, true))
        $own['@mylist'] = mel_ml_row_defs($tab, $lang, $ml_tiles, $ml_miss);
    // "На диске": of the library in memory (disk_row.php), no request here.
    $disk_miss = array();
    if (in_array('@disk', $names, true))
        $own['@disk'] = mel_disk_row_defs($tab, $lang, $disk_tiles, $disk_miss);
    // "На TorrServer": of its copy alone (ts_row.php), no request here.
    $ts_miss = array();
    if (in_array('@torrserver', $names, true))
        $own['@torrserver'] = mel_tsr_row_defs($tab, $lang, $media_url, $ts_miss);
    MelCpm::$miss = $miss;
    MelCpm::$ml = $ml_miss;
    MelCpm::$ts = $ts_miss;
    MelCpm::$disk = $disk_miss;
    MelCat::$own = $names;
    $now = mel_now();
    $net = mel_catv_open($shown, $loading ? 0 : min(MEL_CATV_OPEN_S - ($now - $rows_t0), MEL_CATV_OPEN_MAX_S - ($now - $start)));
    if (!$loading)
        $shown = mel_catv_shown_rows($shown, $loading);
    $on = array();
    foreach ($shown as $row)
        $on[$row['key']] = true;
    foreach ($slots as $row)
    {
        if (is_string($row))
        {
            $defs = isset($own[$row]) ? array_merge($defs, $own[$row]) : $defs;
            continue;
        }
        if (!isset($on[$row['key']]))
            continue;
        $rid = mel_catv_rid($row);
        // A flagged first row replaced under the focus on the headers covers the rows under it (device, 0.50.0). Under a
        // row of Melange with tiles the first row of the server is flagged as the others (the focus is not on it; O3).
        // Of a copy older than MEL_CAT_FRESH (mel_catv_open put it in memory): at once, unmarked, no request; its fresh
        // first page at a tick of the timer (MelCat::$first_due, mel_catv_first_step). Built again by its own tick: as it
        // is, the tries of the opening go on.
        // count($defs) === 0 is "no row above it": mel_catv_row_now and mel_catv_row_defs of a row with tiles never give
        // none (a failure is a stub, mel_catv_row_note), else the second row of the server would be built at once too.
        if ($loading && count($defs) === 0 && isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'] &&
            !mel_cat_state_fresh(MelCat::$lists[$rid]['st']))
        {
            $list = MelCat::$lists[$rid];
            $list['stale'] = false;
            $defs = array_merge($defs, mel_catv_row_defs($list, $lang));
            if (!$anew)
            {
                MelCat::$first_due = $row;
                mel_log(sprintf('catalog: first row: %s: a copy of %d min, the tick asks it', $row['key'],
                    max(0, intval((time() - $list['st']['t0']) / 60))));
            }
        }
        else if ($loading && count($defs) === 0)
        {
            $limit = max(MEL_CATV_MIN_S, min(MEL_CATV_ROW_S, MEL_CATV_OPEN_MAX_S - (mel_now() - $start)));
            $defs = array_merge($defs, mel_catv_row_now($row, $lang, $limit, false));
        }
        else if (isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'])
        {
            $flag = mel_cat_state_fresh(MelCat::$lists[$rid]['st']) ? 0 : $loading;
            if ($flag)
            {
                MelCat::$on_screen[$rid] = MelCat::$lists[$rid]['tiles'];
            }
            $defs = array_merge($defs, mel_catv_row_defs(MelCat::$lists[$rid], $lang, null, $flag));
        }
        else if ($loading)
        {
            $defs = array_merge($defs, mel_catv_row_note($row, $lang, ''));
        }
    }
    if ($loading)
    {
        $left = MEL_CATV_OPEN_S - (mel_now() - $rows_t0);
        if (!$manifest_done && $left >= 1 && !mel_catv_is_down() && !mel_net_skip('manifest refresh'))
            mel_catv_manifest_refresh(min(intval($left), MEL_CATV_REFRESH_S));
    }
    // The lazy pairs: r24 on the time left of the opening; r25 at the tick of the timer of the screen (mel_pg_tick_set).
    if (!$loading)
        mel_pg_screen_built(MEL_CATV_OPEN_S - (mel_now() - $rows_t0), $net, $tab);
    mel_log(sprintf('catalog: screen: %s: %d rows of %d, %.0f ms%s', $tab, count($defs) / 2, count($rows), (mel_now() - $start) * 1000,
        $under !== '' ? ", under $under: no requests of the meta" : ''));
    if (MelCat::$inv_t > 0)
    {
        $since = microtime(true) - MelCat::$inv_t;
        if ($since >= 0 && $since <= MEL_CATV_INV_LOG_S)
            mel_log(sprintf('catalog: screen: %s: anew after the player, %.0f ms since its finish', $media_url, $since * 1000));
        MelCat::$inv_t = 0.0;
    }
    if (!$defs)
        return mel_catv_message_view('cat_unavailable', $lang, $media_url);
    return mel_catv_rows_view($defs, $sel_state, $media_url, $loading && mel_pg_tick_set($media_url, $anew));
}

// r25: the step of a tick of the main screen (mel_pg_tick) for its first row built of an old copy (MelCat::$first_due):
// its first page alone asked (mel_catv_load_first in MEL_CATV_FIRST_TICK_S, no page past it: a filter that took all of
// it leaves the copy; it saves the copy; mel_catv_slow_note), the row on the screen before and after compared: the ids of
// its MEL_CATV_ROW_TILES tiles and "Show all" (mel_catv_list_more). The same: the memory fresh, the screen as it is.
// Other: the screen to build again (the caller), its first row of memory with no request; the tiles before added to
// MelCat::$on_screen for ENTER and the panel till then. A failure: the copy stays, asked again at the next tick,
// MEL_CATV_FIRST_TRIES an opening at most. The server down: none asked, no more. A line of the log. -> the screen to
// build again.
/**
 * @return bool
 */
function mel_catv_first_step()
{
    $row = MelCat::$first_due;
    if ($row === null)
        return false;
    if (mel_catv_is_down())
    {
        MelCat::$first_due = null;
        mel_log('catalog: first row: tick: no request, the server down; the copy stays');
        return false;
    }
    if (mel_net_skip('first row'))
    {
        MelCat::$first_due = null;
        return false;
    }
    $rid = mel_catv_rid($row);
    $was = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid] : null;
    $t = microtime(true);
    $res = mel_catv_load_first($row, MEL_CATV_FIRST_TICK_S, false, 0.0);
    mel_catv_slow_note($rid, $res['err']);
    $n = ++MelCat::$first_tries;
    $ms = (microtime(true) - $t) * 1000;
    if ($res['err'] !== '')
    {
        $again = $n < MEL_CATV_FIRST_TRIES && !mel_cat_err_down($res['err']);
        if (!$again)
            MelCat::$first_due = null;
        mel_log(sprintf('catalog: first row: tick %d/%d: failed, %s, %.0f ms; the copy stays%s', $n, MEL_CATV_FIRST_TRIES,
            $res['err'], $ms, $again ? ', again at the next tick' : ''));
        return false;
    }
    MelCat::$first_due = null;
    $now = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid] : null;
    $same = mel_catv_first_seen($was) === mel_catv_first_seen($now);
    if (!$same && $was)
        MelCat::$on_screen[$rid] = (isset(MelCat::$on_screen[$rid]) ? MelCat::$on_screen[$rid] : array()) + $was['tiles'];
    $how = $same ? 'same' : 'changed, the screen anew';
    if (!$res['tiles'] && !$res['end'])
        $how .= ', the filter took the page; the copy stays';
    mel_log(sprintf('catalog: first row: tick %d/%d: %s, %.0f ms', $n, MEL_CATV_FIRST_TRIES, $how, $ms));
    return !$same;
}

// What the first row of listing $list shows (mel_catv_first_step): the ids of its MEL_CATV_ROW_TILES tiles and "Show
// all" (mel_catv_list_more); null: no listing.
/**
 * @param MelCatList|null $list
 * @return array{list<int|string>, bool}|null
 */
function mel_catv_first_seen($list)
{
    if (!$list)
        return null;
    return array(array_keys(array_slice($list['tiles'], 0, MEL_CATV_ROW_TILES, true)), mel_catv_list_more($list));
}

// The rows of the tab $rows (mel_cat_slot_rows of mel_cat_tab_slots) the main screen shows (mel_catv_main_view; the
// link of a row, mel_dl_row): r25 ($loading) all but those come empty within the hour (mel_catv_is_empty), before the opening; r24
// those with tiles in memory, after the opening (mel_catv_open) got them. A new filter goes here, and to the rows of a
// tab of the copies alone as well (mel_catv_tab_copy_defs).
/**
 * @param list<MelCatRow> $rows
 * @param int $loading
 * @return list<MelCatRow>
 */
function mel_catv_shown_rows($rows, $loading)
{
    $out = array();
    foreach ($rows as $row)
    {
        $rid = mel_catv_rid($row);
        if ($loading ? !mel_catv_is_empty($rid) : isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'])
            $out[] = $row;
    }
    return $out;
}

// The rows of the tab $tab from the copies alone, for a file the shell shows without PHP (the tab
// "TV"): the rows of the user (mel_cat_tab_slots) of the saved manifest, each by its saved first page
// of any age; a row without one is left out, so is one the filter (mel_cat_take) took all of (no tile "Show all"
// alone). No request, no flag, no mark "saved", no strip; the tiles
// and the plates by the mode of the screen now (mel_catv_logo_of), the caller sets it. -> the slots of the tab in
// order: the defs of a row of these (mel_catv_row_defs, for mel_catv_rows_view), or the name of a row of Melange shown
// ('@continue'), the caller builds its defs; the rids of the rows and their listings by rid.
/**
 * @param string $tab
 * @param string $lang
 * @return array{rids: list<string>, lists: array<string, MelCatList>, slots: list<string|list<array<string, mixed>>>}
 */
function mel_catv_tab_copy_defs($tab, $lang)
{
    $copy = mel_cat_manifest_copy();
    $rids = array();
    $lists = array();
    $slots = array();
    foreach (mel_cat_tab_slots($copy['rows'], Mel::$settings['cat_rows'], $tab) as $row)
    {
        if (is_string($row))
        {
            $slots[] = $row;
            continue;
        }
        $c = mel_cat_page_cached($row, 0);
        if (!$c)
            continue;
        $rid = mel_catv_rid($row);
        $list = mel_catv_list_copy($row, $c);
        if (!$list['tiles'])
            continue;
        $lists[$rid] = $list;
        $slots[] = mel_catv_row_defs($lists[$rid], $lang);
        $rids[] = $rid;
    }
    return array('rids' => $rids, 'lists' => $lists, 'slots' => $slots);
}

// The tab $tab without a row to show: under the strip one tile that says why. $retry: its rows
// came empty (r25, hidden for an hour), "retry:<rid>", ENTER is "Retry"; else the manifest has
// none of its type to show (none chosen and no start row of it, mel_cat_user_rows), "empty:<rid>",
// ENTER: nothing.
/**
 * @param string $tab
 * @param string $lang
 * @param bool $retry
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function mel_catv_tab_empty($tab, $lang, $retry)
{
    $row = array('key' => "tab/$tab", 'type' => $tab, 'id' => 'tab', 'name' => mel_tr($lang, $tab === 'movie' ? 'cat_movies' : 'cat_series'),
        'genre' => '', 'home' => false, 'group' => '');
    $rid = mel_catv_rid($row);
    $list = mel_catv_list(mel_cat_row_state($row), array(), false);
    $item = $retry ? mel_catv_item("retry:$rid", mel_tr($lang, 'cat_tab_retry'), MEL_CATV_ICONS . 'no_movie_poster.png') :
        mel_catv_item("empty:$rid", mel_tr($lang, 'cat_tab_empty'), MEL_CATV_ICONS . 'no_movie_poster.png');
    return mel_catv_row_defs($list, $lang, array($item));
}

// The results of search $id: its rows of memory. One of no tile, not at its end (mel_catv_list_cut) is filled first, as the search fills its rows (MEL_CAT_SEARCH_TILES), all in MEL_CATV_OPEN_MAX_S; none came
// - one tile "empty" or "did not load" (ENTER: the screen anew, asked again).
/**
 * @param string $id
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_catv_results_view($id, $sel_state)
{
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $defs = array();
    $start = microtime(true);
    foreach (isset(MelCat::$searches[$id]) ? MelCat::$searches[$id] : array() as $rid)
    {
        if (!isset(MelCat::$lists[$rid]))
            continue;
        $list = MelCat::$lists[$rid];
        $err = '';
        if (mel_catv_list_cut($list))
            $err = mel_catv_fill($list, $rid, MEL_CAT_SEARCH_TILES, MEL_CATV_OPEN_MAX_S, $start);
        $defs = array_merge($defs, $list['tiles'] ? mel_catv_row_defs($list, $lang) :
            mel_catv_row_note($list['st']['row'], $lang, $err === '' && $list['st']['end'] !== '' ? 'cat_row_empty' : 'cat_row_failed'));
    }
    if (!$defs)
    {
        mel_log('catalog: search screen outdated');
        return mel_lines_view(array(mel_expired_item()));
    }
    return mel_catv_rows_view($defs, $sel_state, "results:$id");
}

/**
 * @param string $media_url
 * @param string $caption
 * @return MelAction
 */
function mel_catv_open_act($media_url, $caption)
{
    return array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => $media_url,
            PluginOpenFolderActionData::caption => $caption));
}

// --- A row in full: tiles of the listing in memory, then the next pages.

// The English name of a country of a tile as the line shows it: in Russian only by the
// list, an unknown one goes; in English as it is, a few long names short.
/**
 * @param string $c
 * @param string $lang
 * @return string
 */
function mel_catv_country($c, $lang)
{
    static $en = array('united states of america' => 'USA', 'united states' => 'USA', 'united kingdom' => 'UK',
        'russian federation' => 'Russia', 'united arab emirates' => 'UAE');
    static $ru = array('united states of america' => 'США', 'united states' => 'США', 'united kingdom' => 'Великобритания',
        'uk' => 'Великобритания', 'great britain' => 'Великобритания', 'france' => 'Франция', 'germany' => 'Германия',
        'spain' => 'Испания', 'italy' => 'Италия', 'japan' => 'Япония', 'south korea' => 'Южная Корея', 'china' => 'Китай',
        'india' => 'Индия', 'canada' => 'Канада', 'australia' => 'Австралия', 'new zealand' => 'Новая Зеландия',
        'russia' => 'Россия', 'russian federation' => 'Россия', 'soviet union' => 'СССР', 'brazil' => 'Бразилия',
        'mexico' => 'Мексика', 'belgium' => 'Бельгия', 'netherlands' => 'Нидерланды', 'sweden' => 'Швеция',
        'norway' => 'Норвегия', 'denmark' => 'Дания', 'finland' => 'Финляндия', 'ireland' => 'Ирландия', 'poland' => 'Польша',
        'portugal' => 'Португалия', 'austria' => 'Австрия', 'switzerland' => 'Швейцария', 'czech republic' => 'Чехия',
        'czechia' => 'Чехия', 'hungary' => 'Венгрия', 'greece' => 'Греция', 'turkey' => 'Турция', 'israel' => 'Израиль',
        'argentina' => 'Аргентина', 'chile' => 'Чили', 'colombia' => 'Колумбия', 'hong kong' => 'Гонконг',
        'taiwan' => 'Тайвань', 'thailand' => 'Таиланд', 'indonesia' => 'Индонезия', 'philippines' => 'Филиппины',
        'south africa' => 'ЮАР', 'iceland' => 'Исландия', 'ukraine' => 'Украина', 'kazakhstan' => 'Казахстан',
        'belarus' => 'Беларусь', 'romania' => 'Румыния', 'bulgaria' => 'Болгария', 'serbia' => 'Сербия',
        'croatia' => 'Хорватия', 'estonia' => 'Эстония', 'latvia' => 'Латвия', 'lithuania' => 'Литва', 'georgia' => 'Грузия',
        'luxembourg' => 'Люксембург', 'iran' => 'Иран', 'egypt' => 'Египет', 'vietnam' => 'Вьетнам',
        'malaysia' => 'Малайзия', 'singapore' => 'Сингапур', 'united arab emirates' => 'ОАЭ', 'morocco' => 'Марокко',
        'peru' => 'Перу', 'cuba' => 'Куба');
    $k = strtolower($c);
    if ($lang === 'ru')
        return isset($ru[$k]) ? $ru[$k] : '';
    return isset($en[$k]) ? $en[$k] : $c;
}

// "1h38min" of a tile -> "1ч 38м" or "1h 38m", "30min" -> "30м", "120min" -> "2ч"; '' for none.
/**
 * @param string $r
 * @param string $lang
 * @return string
 */
function mel_catv_runtime($r, $lang)
{
    $min = mel_cat_runtime_min($r);
    $parts = array();
    if ($min >= 60)
        $parts[] = str_replace('{n}', strval(intval($min / 60)), mel_tr($lang, 'cat_len_h'));
    if ($min % 60 > 0)
        $parts[] = str_replace('{n}', strval($min % 60), mel_tr($lang, 'cat_len_m'));
    return implode(' ', $parts);
}

// The genres of a tile as the lines show them: the compound genres of TMDB series short (the
// server names them in Russian in any interface), with a capital, no repeat in another case,
// the first 2.
/**
 * @param MelCatTile $t
 * @return list<string>
 */
function mel_catv_genres($t)
{
    static $short = array('боевик и приключения' => 'боевик', 'нф и фэнтези' => 'фантастика', 'война и политика' => 'военный');
    $out = array();
    foreach ($t['genres'] as $g)
    {
        $k = mb_strtolower($g, 'UTF-8');
        if (isset($short[$k]))
            $g = $short[$k];
        $g = mb_strtoupper(mb_substr($g, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($g, 1, mb_strlen($g, 'UTF-8'), 'UTF-8');
        $k = mb_strtolower($g, 'UTF-8');
        if (!isset($out[$k]))
            $out[$k] = $g;
    }
    return array_slice(array_values($out), 0, 2);
}

// The parts of the facts of a tile, of the panel and the grid alike: the ratings as array(kind,
// name, value) ("kp", "КП", "7.7"; "imdb", "IMDb", "7.3"), KP first; the rest: "Сериал" for a series, year, runtime
// (of an episode for a series: no word for it); the age ('' for none); the year and the runtime alone too (year, len:
// the line of facts of the block C1, mel_catv_c1). Words of the server only, the empty ones left out.
/**
 * @param MelCatTile $t
 * @param string $lang
 * @return array{rates: list<array{string, string, string}>, rest: list<string>, age: string, year: string, len: string}
 */
function mel_catv_fact_parts($t, $lang)
{
    $rates = array();
    if ($t['kpRating'] !== '')
        $rates[] = array('kp', mel_tr($lang, 'cat_rate_kp'), $t['kpRating']);
    $rating = mel_cat_rate($t['imdbRating']);
    if ($rating !== '')
        $rates[] = array('imdb', mel_tr($lang, 'cat_rate_imdb'), $rating);
    $len = mel_catv_runtime($t['runtime'], $lang);
    $rest = array_filter(array($t['type'] === 'series' ? mel_tr($lang, 'cat_kind_series') : '', $t['year'], $len), 'strlen');
    return array('rates' => $rates, 'rest' => array_values($rest), 'age' => $t['age'], 'year' => $t['year'], 'len' => $len);
}

// The data of the block C1 (MelKit::facts) of tile $t in language $lang - of the info panel, the own card and the head
// of a poster alike (stage 9, round c6): the ratings and the age of mel_catv_fact_parts; the line of facts its year and
// runtime (year, len), the genres and the country of mel_catv_genre_parts;
// «В ролях» and the cast of the tile; its description. $over: what the caller knows better, over these (the own card:
// the seasons, the countries and the cast of its meta), or adds (the panel of a known torrent: the line of TorrServer,
// foot and foot_icon; of a title on the disk: the line of the disk, disk).
/**
 * @param MelCatTile $t
 * @param string $lang
 * @param array<string, mixed> $over
 * @return MelKitFacts
 */
function mel_catv_c1($t, $lang, $over = array())
{
    $p = mel_catv_fact_parts($t, $lang);
    list($g, $c) = mel_catv_genre_parts($t, $lang);
    $d = array('ratings' => $p['rates'], 'age' => $p['age'], 'facts' => array_values(array_filter(array($p['year'], $p['len']), 'strlen')),
        'genres' => $g, 'countries' => $c !== '' ? array($c) : array(), 'people_label' => mel_tr($lang, 'card_cast'),
        'people' => $t['cast'], 'desc' => $t['description']);
    return array_merge($d, $over);
}

// The facts as text, a part a string: "КП 7.7", "IMDb 7.3", "2020", "1 ч 53 мин", "18+".
/**
 * @param array{rates: list<array{string, string, string}>, rest: list<string>, age: string, year?: string, len?: string} $parts
 * @return list<string>
 */
function mel_catv_fact_texts($parts)
{
    $out = array();
    foreach ($parts['rates'] as $r)
        $out[] = "{$r[1]} {$r[2]}";
    return array_values(array_filter(array_merge($out, $parts['rest'], array($parts['age'])), 'strlen'));
}

// The genres and the country of a tile, of the panel and the grid alike: the genres of
// mel_catv_genres, a second one in Cyrillic small ("Комедия, криминал"; "Fantasy, Comedy" as it
// is), the country of the interface; cleaned.
/**
 * @param MelCatTile $t
 * @param string $lang
 * @return array{list<string>, string}
 */
function mel_catv_genre_parts($t, $lang)
{
    $g = array_map('mel_clean', mel_catv_genres($t));
    foreach ($g as $i => $x)
    {
        if ($i && preg_match('/^[\x{0400}-\x{04FF}]/u', $x))
            $g[$i] = mb_strtolower($x, 'UTF-8');
    }
    return array($g, mel_clean(mel_catv_country($t['country'], $lang)));
}

// An item of the grid: the lines of the panel in one, "·" between the parts.
/**
 * @param string $rid
 * @param MelCatTile $t
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_catv_grid_item($rid, $t, $lang)
{
    $icon = mel_catv_poster($t);
    $g = mel_catv_genre_parts($t, $lang);
    $parts = array_merge(mel_catv_fact_texts(mel_catv_fact_parts($t, $lang)),
        array(implode(', ', $g[0]), $g[1], mel_error_cut($t['description'], MEL_CATV_DESC_CHARS)));
    $text = implode(' · ', array_filter($parts, 'strlen'));
    return array(
        PluginRegularFolderItem::media_url => mel_catv_tile_id("$rid:{$t['id']}"),
        PluginRegularFolderItem::caption => $t['name'],
        PluginRegularFolderItem::view_item_params => array(
            ViewItemParams::icon_path => $icon,
            ViewItemParams::item_detailed_icon_path => $icon,
            ViewItemParams::item_detailed_info => mel_clean($t['name']) . '|' . mel_clean($text)));
}

// The row of a rid from the saved manifest, or the row of the pick chosen last (mel_pick_state: pick.json after a restart
// of php_server; its wall restored from the copy of its first page, mel_catv_list_restore), or null. A rid of a row of a
// folder (mel_catv_is_fold_rid): of folders.php (mel_fold_row_by_rid), loaded here (by view_folders.php) for it only.
/**
 * @param string $rid
 * @return MelCatRow|null
 */
function mel_catv_row_by_rid($rid)
{
    if (mel_catv_is_fold_rid($rid))
    {
        require_once dirname(__FILE__) . '/view_folders.php';
        return mel_fold_row_by_rid($rid);
    }
    $copy = mel_cat_manifest_copy();
    foreach ($copy['rows'] as $row)
    {
        if (mel_catv_rid($row) === $rid)
            return $row;
    }
    $row = mel_pick_row_of(mel_pick_state());
    return $row && mel_catv_rid($row) === $rid ? $row : null;
}

// New tiles to the listing. The listing begun anew (mel_cat_more: reset): the shell
// holds the old tiles by their place, so they stay and are not new any more.
/**
 * @param MelCatList $list
 * @param MelCatResult $res
 * @param-out MelCatList $list
 * @return void
 */
function mel_catv_add(&$list, $res)
{
    foreach ($res['tiles'] as $t)
        $list['tiles'][$t['id']] = $t;
    if ($res['reset'])
        mel_cat_keep_seen($list['st'], $list['tiles']);
}

// The next pages of the listing $list of $rid, up to $want tiles or its end, within $budget s
// from $start; the listing goes to memory page by page, so a repeat of a call cancelled is at
// once. -> '', the error of a page, or 'out of time'.
/**
 * @param MelCatList $list
 * @param string $rid
 * @param int $want
 * @param float $budget
 * @param float $start
 * @param-out MelCatList $list
 * @return string
 */
function mel_catv_fill(&$list, $rid, $want, $budget, $start)
{
    while (count($list['tiles']) < $want && $list['st']['end'] === '')
    {
        $left = $budget - (microtime(true) - $start);
        if ($left < MEL_CATV_MIN_S)
            return 'out of time';
        $res = mel_cat_more($list['st'], $left);
        mel_catv_add($list, $res);
        MelCat::$lists[$rid] = $list;
        if ($res['err'] !== '')
            return $res['err'];
    }
    return '';
}

// The screen "Show all" of the address of a tile "more:<rid>[:<id of the search>]", or ''.
/**
 * @param string $id
 * @return string
 */
function mel_catv_more_url($id)
{
    list(, $id) = mel_catv_id_mode($id);
    return strpos($id, 'more:') === 0 ? 'cat_grid:' . substr($id, strlen('more:')) : '';
}

// The listing of a screen "Show all" ("cat_grid:<rid>", of a search "cat_grid:<rid>:<id of
// the search>"), or null: a search no more in memory (MEL_CATV_SEARCHES) gets nothing. $anew:
// a row of the manifest not in memory gets a new listing, from the first page on, and so does a
// listing restored from a copy older than MEL_CAT_FRESH (mel_catv_list_restore): a first page
// hours old would begin the grid, the titles gone from a row of trends since then missing in it;
// its tiles stay to the screen it came from (MelCat::$on_screen). Not $anew, for the rows of a
// screen already shown (the listing anew may differ): the listing in memory, else restored.
/**
 * @param string $url
 * @param bool $anew
 * @return MelCatList|null
 */
function mel_catv_all_list($url, $anew)
{
    $p = explode(':', strval(substr($url, strlen('cat_grid:'))));
    $rid = $p[0];
    $list = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid] : null;
    if (count($p) === 2)
        return isset(MelCat::$searches[$p[1]]) && in_array($rid, MelCat::$searches[$p[1]], true) ? $list : null;
    if (count($p) > 2 || ($list && isset($list['st']['row']['q'])))
        return null;
    if (!$anew)
        return $list ? $list : mel_catv_list_restore($rid);
    if ($list && !empty($list['restored']) && !mel_cat_state_fresh($list['st']))
    {
        MelCat::$on_screen[$rid] = $list['tiles'];
        $list = null;
    }
    if ($list)
        return $list;
    $row = mel_catv_row_by_rid($rid);
    if (!$row)
        return null;
    MelCat::$lists[$rid] = mel_catv_list(mel_cat_row_state($row), array(), false);
    return MelCat::$lists[$rid];
}

// The items of the grid from $from on, by their place in all the tiles so far: the shell
// counts from_ndx itself and a reply may be shorter than it thinks. No listing in memory:
// a new one, from the first page to $from. A failure: what there is; with nothing, the
// list ends for now, so the shell does not ask in a loop. ENTER on "Show all" goes on from
// there. Out of time with nothing, only repeats so far: more to come; such a call took all
// of MEL_CATV_GRID_S, so it is no fast loop.
/**
 * @param string $url
 * @param int $from
 * @return array<string, mixed>
 */
function mel_catv_range($url, $from)
{
    $list = mel_catv_all_list($url, true);
    $items = array();
    $more = false;
    if ($list)
    {
        $rid = mel_catv_rid($list['st']['row']);
        $out_of_time = mel_catv_fill($list, $rid, $from + 1, MEL_CATV_GRID_S, microtime(true)) === 'out of time';
        $lang = mel_catv_ui_lang();
        foreach (array_slice($list['tiles'], $from, MEL_CATV_GRID_PORTION) as $t)
            $items[] = mel_catv_grid_item($rid, $t, $lang);
        $more = $items ? $list['st']['end'] === '' || count($list['tiles']) > $from + count($items) : $out_of_time;
    }
    return array(
        PluginRegularFolderRange::total => $from + count($items),
        PluginRegularFolderRange::more_items_available => $more,
        PluginRegularFolderRange::from_ndx => $from,
        PluginRegularFolderRange::count => count($items),
        PluginRegularFolderRange::items => $items);
}

// get_regular_folder_items: only the grid has more pages.
/**
 * @param string $media_url
 * @param int $from
 * @return array<string, mixed>|null
 */
function mel_catv_range_op($media_url, $from)
{
    return strpos($media_url, 'cat_grid:') === 0 ? mel_catv_range($media_url, $from) : null;
}

/**
 * @param string $url
 * @return array<string, mixed>
 */
function mel_catv_grid_view($url)
{
    $range = mel_catv_range($url, 0);
    if (!$range[PluginRegularFolderRange::items])
    {
        mel_log('catalog: grid: nothing to show');
        return mel_lines_view(array(mel_expired_item()));
    }
    return mel_catv_grid_pane($range, array(GUI_EVENT_KEY_ENTER => mel_input('cat_enter')) + mel_egg_acts());
}

// The grid of r24 of the items of $range (mel_catv_range), its actions $actions: "Show all", "Мой список" and
// "Продолжить" of Fav 1 (view_my_list.php).
/**
 * @param array<string, mixed> $range
 * @param array<string, MelAction> $actions
 * @return array<string, mixed>
 */
function mel_catv_grid_pane($range, $actions)
{
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_REGULAR,
        PluginFolderView::data => array(
            PluginRegularFolderView::view_params => array(
                ViewParams::num_cols => 5,
                ViewParams::num_rows => 2,
                ViewParams::paint_details => true,
                ViewParams::paint_item_info_in_details => true,
                ViewParams::item_detailed_info_auto_line_break => true,
                ViewParams::item_detailed_info_font_size => FONT_SIZE_SMALL,
                ViewParams::item_detailed_info_title_color => 14,
                ViewParams::item_detailed_info_text_color => 7,
                ViewParams::icon_selection_box_width => 241,
                ViewParams::icon_selection_box_height => 360,
                ViewParams::content_box_x => 100,
                ViewParams::content_box_width => 1300,
                ViewParams::content_box_padding_left => 0,
                ViewParams::content_box_padding_right => 20),
            PluginRegularFolderView::base_view_item_params => array(
                ViewItemParams::item_paint_caption => false,
                ViewItemParams::icon_valign => VALIGN_CENTER,
                ViewItemParams::icon_width => 214,
                ViewItemParams::icon_height => 321,
                ViewItemParams::icon_sel_scale_factor => 1.1,
                ViewItemParams::item_detailed_icon_width => 350,
                ViewItemParams::item_detailed_icon_height => 525),
            PluginRegularFolderView::not_loaded_view_item_params => array(
                ViewItemParams::icon_path => MEL_CATV_ICONS . 'loading_movie_poster.png'),
            PluginRegularFolderView::load_failed_view_item_params => array(
                ViewItemParams::icon_path => MEL_CATV_ICONS . 'no_movie_poster.png'),
            PluginRegularFolderView::async_icon_loading => true,
            PluginRegularFolderView::actions => $actions,
            PluginRegularFolderView::initial_range => $range));
}

// The view of lines $items: the preset of the list of "Фильмы" of the shell (movies/movie_list_screen.php of shell_ext:
// its get_view_params(1, 11, ..., true, true) over GuiHelper::get_common_regular_params; its lines of 48 px, the caption
// from the left, 1150 wide; the poster of the panel 310x465, movies/l.php), the texts of the panel normal (not large as
// the vendor, small was too small: owner 24.11.2026), broken in lines; $range the lines of the screen, $from the screen
// of cat_enter/cat_menu, $icon the icon of the lines, $bg the background over the one of the skin (optimize_full_screen_background
// off: on, the shell does not paint that one, SDK plugins.txt, and a skin with no images/bg.jpg would be black); ENTER
// and POP UP as the grid of "Show all" of r24 (cat_enter, cat_menu from the screen).
/**
 * @param array<string, mixed> $range
 * @param string $from
 * @param string $icon
 * @param string $bg
 * @return array<string, mixed>
 */
function mel_catv_list_pane($range, $from, $icon, $bg)
{
    $p = array('from' => $from);
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_REGULAR,
        PluginFolderView::data => array(
            PluginRegularFolderView::view_params => array(
                ViewParams::background_path => $bg,
                ViewParams::background_order => 0,
                ViewParams::paint_path_box => true,
                ViewParams::paint_widget => true,
                ViewParams::paint_widget_background => true,
                ViewParams::paint_content_box_background => false,
                ViewParams::paint_path_box_background => false,
                ViewParams::paint_details_box_background => false,
                ViewParams::paint_help_line => true,
                ViewParams::optimize_full_screen_background => false,
                ViewParams::num_cols => 1,
                ViewParams::num_rows => 11,
                ViewParams::paint_details => true,
                ViewParams::scroll_animation_enabled => true,
                ViewParams::item_detailed_info_font_size => FONT_SIZE_NORMAL,
                ViewParams::item_detailed_info_auto_line_break => true,
                ViewParams::max_icon_width => 288,
                ViewParams::max_icon_height => 432,
                ViewParams::item_detailed_info_use_main_icon => false,
                ViewParams::content_box_x => 100,
                ViewParams::content_box_width => 1300,
                ViewParams::content_box_padding_right => 20,
                ViewParams::content_box_padding_left => 0),
            PluginRegularFolderView::base_view_item_params => array(
                ViewItemParams::item_padding_top => 0,
                ViewItemParams::item_padding_bottom => 0,
                ViewItemParams::icon_valign => VALIGN_CENTER,
                ViewItemParams::item_paint_caption => true,
                ViewItemParams::icon_width => 48,
                ViewItemParams::icon_height => 48,
                ViewItemParams::icon_scale_factor => 1.0,
                ViewItemParams::icon_sel_scale_factor => 1.0,
                ViewItemParams::item_detailed_icon_width => 310,
                ViewItemParams::item_detailed_icon_height => 465,
                ViewItemParams::icon_dx => 13,
                ViewItemParams::item_layout => HALIGN_LEFT,
                ViewItemParams::item_caption_width => 1150),
            PluginRegularFolderView::not_loaded_view_item_params => array(
                ViewItemParams::icon_path => $icon,
                ViewItemParams::item_detailed_icon_path => MEL_CATV_ICONS . 'loading_movie_poster.png'),
            PluginRegularFolderView::load_failed_view_item_params => array(
                ViewItemParams::icon_path => MEL_CATV_ICONS . 'no_movie_poster.png'),
            PluginRegularFolderView::async_icon_loading => true,
            PluginRegularFolderView::async_icon_loading_interrupt_enabled => true,
            PluginRegularFolderView::actions => array(
                GUI_EVENT_KEY_ENTER => mel_input('cat_enter', $p, MEL_CARD_DELAY),
                GUI_EVENT_KEY_POPUP_MENU => mel_input('cat_menu', $p)) + mel_egg_acts(),
            PluginRegularFolderView::initial_range => $range));
}

// --- r25 "Show all": as the expanded row of the Dune (movies/movie_list_screen.php), rows
// "row<k>" of 9 with the info panel, all of them in the view; the shell asks for the tiles.

// The end of the listing for "Show all": known, or past the last row the screen has.
/**
 * @param MelCatList $list
 * @return bool
 */
function mel_catv_all_end($list)
{
    return $list['st']['end'] !== '' || count($list['tiles']) >= MEL_CATV_ALL_COLS * MEL_CATV_ALL_ROWS;
}

// r24 has neither get_folder_rows nor dup rows: the grid there.
/**
 * @return bool
 */
function mel_catv_all_ok()
{
    return defined('PLUGIN_OP_GET_FOLDER_ROWS') && defined('PLUGIN_ROW_TYPE_DUP') && defined('PLUGIN_ROW_OPT_LOADING') &&
        defined('PLUGIN_ROW_OPT_OPTIMIZE_INVISIBLE');
}

// A row as add_row of movie_list_screen.php r25 makes it: no title, one group.
/**
 * @param string $id
 * @param list<array<string, mixed>> $items
 * @param int $options
 * @return array<string, mixed>
 */
function mel_catv_all_def($id, $items, $options = 0)
{
    return array(
        PluginRow::type => PLUGIN_ROW_TYPE_REGULAR,
        PluginRow::id => $id,
        PluginRow::data => array(
            PluginRegularRow::items => $items,
            PluginRegularRow::item_params_template_id => 'common',
            PluginRegularRow::width => 1920,
            PluginRegularRow::left_padding => 90,
            PluginRegularRow::inactive_left_padding => 120,
            PluginRegularRow::right_padding => 120,
            PluginRegularRow::hide_captions => false,
            PluginRegularRow::hide_icons => false),
        PluginRow::group_id => 'all',
        PluginRow::height => 302,
        PluginRow::inactive_height => -1,
        PluginRow::focusable => true,
        PluginRow::options => $options);
}

// Row $k: the tiles 9k..9k+8 of the listing, fewer at its end, none past it. The listing only
// grows at its end, without repeats, so a row once shown never changes. The ids of the
// tiles are those of the rows of the catalog: the panel and ENTER work the same.
/**
 * @param string $rid
 * @param int $k
 * @param MelCatList $list
 * @return array<string, mixed>
 */
function mel_catv_all_row($rid, $k, $list)
{
    $items = array();
    mel_lib_tile_start();
    foreach (array_slice($list['tiles'], MEL_CATV_ALL_COLS * $k, MEL_CATV_ALL_COLS) as $t)
        $items[] = mel_catv_title_item($rid, $t);
    return mel_catv_all_def("row$k", $items);
}

// A row to ask for, a copy of "ld" of row_dup_map; the type a literal, the r24 API has no such constant.
/**
 * @param int $k
 * @return array<string, mixed>
 */
function mel_catv_all_stub($k)
{
    return array(
        PluginRow::type => 'row_dup',
        PluginRow::data => 'ld',
        PluginRow::id => "row$k",
        PluginRow::options => mel_catv_loading_flag() | (defined('PLUGIN_ROW_OPT_OPTIMIZE_INVISIBLE') ? PLUGIN_ROW_OPT_OPTIMIZE_INVISIBLE : 0));
}

// The tick of the timer of the screen $url: of "Show all" (mel_catv_all_tick), of the main screen (mel_pg_tick).
// No dialog, as rows_info.
/**
 * @param string $url
 * @return MelAction
 */
function mel_catv_tick($url)
{
    $tick = mel_input('cat_tick', array('from' => $url));
    $tick[GuiAction::data] = null;
    return $tick;
}

// r25: the timer of the main screen $url again (mel_pg_tick_again): change_behaviour, its actions whole as of
// mel_catv_rows_view with the tick and the Fav and search keys (mel_mlv_keys); the focus and the tiles stay.
/**
 * @param string $url
 * @return MelAction
 */
function mel_catv_tick_again($url)
{
    return array(
        GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID,
        GuiAction::data => array(
            ChangeBehaviourActionData::actions => mel_catv_actions($url) + array(GUI_EVENT_TIMER => mel_catv_tick($url)) +
                mel_mlv_key_acts($url),
            ChangeBehaviourActionData::timer => array(GuiTimerDef::delay_ms => MEL_PG_TICK_AGAIN_MS)));
}

// The view of "Show all" $url (or "Продолжить", "Мой список": mel_mlv_tick) again with its timer in $ms:
// change_behaviour, its actions whole (mel_catv_all_actions with the tick) and the Fav and search keys
// (mel_mlv_key_acts); the focus and the tiles stay.
/**
 * @param string $url
 * @param int $ms
 * @return MelAction
 */
function mel_catv_all_again($url, $ms)
{
    return array(GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID, GuiAction::data => array(
        ChangeBehaviourActionData::actions => mel_catv_all_actions($url, true) + mel_mlv_key_acts($url),
        ChangeBehaviourActionData::timer => array(GuiTimerDef::delay_ms => $ms)));
}

// The actions of "Show all"; with a timer ($tick: of the stubs, or of "Продолжить", "Мой список"), its tick too.
/**
 * @param string $url
 * @param bool $tick
 * @return array<string, MelAction>
 */
function mel_catv_all_actions($url, $tick)
{
    $actions = mel_catv_actions($url);
    if ($tick)
        $actions[GUI_EVENT_TIMER] = mel_catv_tick($url);
    return $actions;
}

// The screen of the rows $rows: the pane of get_rows_pane of movie_list_screen.php r25, the
// panel and the template of the catalog. $dup: row_dup_map, null without stubs. $timer_ms: its timer in that many ms
// (of the stubs MEL_CATV_ALL_TICK_MS; "Продолжить", "Мой список": mel_mlv_view), 0 none.
/**
 * @param list<array<string, mixed>> $rows
 * @param array<string, array<string, mixed>>|null $dup
 * @param mixed $sel_state
 * @param string $url
 * @param int $timer_ms
 * @return array<string, mixed>
 */
function mel_catv_all_pane($rows, $dup, $sel_state, $url, $timer_ms = 0)
{
    array_unshift($rows, array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => 20, PluginRow::id => 'top_vgap'));
    $r = mel_catv_pane_r(false);
    $pane = array(
        PluginRowsPane::rows => $rows,
        'row_dup_map' => $dup,
        PluginRowsPane::focus => array(
            GCompFocusDef::type => GCOMP_FOCUS_DEFAULT_CUT_IMAGE,
            GCompFocusDef::type2 => GCOMP_FOCUS_DEFAULT_RECT),
        PluginRowsPane::bg => null,
        PluginRowsPane::header_enabled => false,
        PluginRowsPane::single_list_navigation => true,
        PluginRowsPane::initial_focus_header => -1,
        PluginRowsPane::initial_focus_item_id => null,
        PluginRowsPane::initial_focus_row_id => null,
        PluginRowsPane::horizontal_focus_freedom_factor => 0.84,
        PluginRowsPane::horizontal_focus_end_min_offset => 0,
        PluginRowsPane::vertical_focus_freedom_factor => 0.0,
        PluginRowsPane::vertical_focus_gravity => -0.6,
        PluginRowsPane::vertical_focus_end_min_offset => 50,
        PluginRowsPane::screen_r => array('w' => 1920, 'h' => 1080, 'x' => 0, 'y' => 0),
        PluginRowsPane::screen_y2 => 600,
        PluginRowsPane::min_row_index_for_y2 => 0,
        PluginRowsPane::info_r => $r['info_r'],
        PluginRowsPane::vod_r => $r['vod_r'],
        PluginRowsPane::up_arrow_dy => 0,
        PluginRowsPane::regular_item_params_templates => array('common' => mel_catv_item_tpl(array(8, 4, 4, 6))));
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
        PluginFolderView::data => array(
            PluginRowsFolderView::pane => $pane,
            PluginRowsFolderView::sel_state => is_string($sel_state) && $sel_state !== '' ? $sel_state : null,
            PluginRowsFolderView::actions => mel_catv_all_actions($url, $timer_ms > 0),
            PluginRowsFolderView::timer => $timer_ms > 0 ? array(GuiTimerDef::delay_ms => $timer_ms) : null));
}

// The screen "Show all" (mel_catv_all_list). Its first row is never flagged (a flagged
// first row covered the rows under it, 0.50.0) and never changes: the end not known, it is
// filled to 9 tiles here, in MEL_CATV_GRID_S. The end known: its rows only, the last one
// short. Else the full rows in memory, then stubs up to MEL_CATV_ALL_ROWS, and the timer. No
// tile at all: one tile "empty"; the first row not filled: its tiles and "did not load", ENTER
// on it opens the screen anew. After a failure of get_folder_rows (mel_catv_all_rows) the same
// from memory, its full rows and "did not load", no stubs, no timer: no request till ENTER on it.
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_catv_all_view($url, $sel_state)
{
    $start = microtime(true);
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $list = mel_catv_all_list($url, true);
    if (!$list)
    {
        mel_log('catalog: show all: nothing to show');
        return mel_lines_view(array(mel_expired_item()));
    }
    $rid = mel_catv_rid($list['st']['row']);
    $failed = isset(MelCat::$all_failed[$rid]);
    if (!$failed)
        mel_catv_fill($list, $rid, MEL_CATV_ALL_COLS, MEL_CATV_GRID_S, $start);
    $n = count($list['tiles']);
    $end = mel_catv_all_end($list);
    $rows = array();
    $dup = null;
    if ($n === 0 && $end)
    {
        $row = mel_catv_all_row($rid, 0, $list);
        $row[PluginRow::data][PluginRegularRow::items][] = mel_catv_note_item($rid, 'cat_row_empty', $lang);
        $rows[] = $row;
    }
    else if ($end)
    {
        for ($k = 0; $k < min(MEL_CATV_ALL_ROWS, intval(ceil($n / MEL_CATV_ALL_COLS))); $k++)
            $rows[] = mel_catv_all_row($rid, $k, $list);
    }
    else if ($failed || $n < MEL_CATV_ALL_COLS)
    {
        // "Did not load" after the last tile, a new row after a full one.
        $full = intval($n / MEL_CATV_ALL_COLS);
        for ($k = 0; $k <= $full; $k++)
            $rows[] = mel_catv_all_row($rid, $k, $list);
        $rows[$full][PluginRow::data][PluginRegularRow::items][] = mel_catv_note_item($rid, 'cat_row_failed', $lang);
    }
    else
    {
        $full = intval($n / MEL_CATV_ALL_COLS);
        for ($k = 0; $k < MEL_CATV_ALL_ROWS; $k++)
            $rows[] = $k < $full ? mel_catv_all_row($rid, $k, $list) : mel_catv_all_stub($k);
        // As add_loading_movie_ritem of movie_helper.php r25: no caption.
        $items = array();
        for ($j = 0; $j < MEL_CATV_ALL_COLS; $j++)
            $items[] = array(PluginRegularItem::id => ".$j", PluginRegularItem::icon_url => MEL_CATV_ICONS . 'loading_movie_poster_noalpha.png');
        // The shell puts the id of the dup row before the ids of its tiles: "row<k>.<j>".
        $dup = array('ld' => mel_catv_all_def('loading', $items, mel_catv_loading_flag()));
    }
    if ($dup)
    {
        MelCat::$all_stubs[$rid] = true;
        // The ticks of this screen from #1 in the log.
        MelCat::$all_ticks = 0;
        MelCat::$all_tick_last = '';
    }
    else
        unset(MelCat::$all_stubs[$rid]);
    mel_log(sprintf('catalog: show all: %d tiles, %d rows%s, %.0f ms', $n, count($rows), $end ? ', the end' : ($failed ? ', failed' : ''),
        (microtime(true) - $start) * 1000));
    return mel_catv_all_pane($rows, $dup, $sel_state, $url, $dup !== null ? MEL_CATV_ALL_TICK_MS : 0);
}

// get_folder_rows of "Show all": the rows asked that are full; once the end is known also the
// last short row and 0 tiles for every row past it, asked or not, in every reply (the shell
// throws away a reply it cancelled; it does not draw a row of 0 tiles). Before that the next
// pages, in MEL_CATV_ROW_S, up to the row after the first one asked and MEL_CATV_ALL_AHEAD tiles
// more, not to the last one: the opening asks row1..row11 at once, the rest of them the shell
// asks again by itself in a few ms, the screen below the first row is not empty for seconds. The
// listing goes to memory page by page, so a repeat of a cancelled call is at once. No row asked
// filled (a failure, out of time): "did not load" after the last tile and the rows past it closed
// as at the end, in every reply until the view anew; no request till then. Never an empty
// reply: the shell would ask again at once. php_server restarted: the listing goes on from the copy
// of the first page (mel_catv_all_list); no listing (no copy, a search out of memory): 0 tiles from
// the first row asked on; an id not of a row of the screen: 0 tiles with that id.
/**
 * @param string $url
 * @param array<mixed> $ids
 * @return non-empty-list<array<string, mixed>>
 */
function mel_catv_all_rows($url, $ids)
{
    $start = microtime(true);
    $list = mel_catv_all_list($url, false);
    // Restored from a copy older than MEL_CAT_STATE_TTL: mel_cat_more would begin it anew, its first page
    // after the tiles on the screen, the titles again. As with no listing.
    if ($list && !empty($list['restored']) && mel_cat_expired($list['st']))
        $list = null;
    $asked = array();
    $bad = array();
    foreach ($ids as $id)
    {
        if (!is_string($id))
            continue;
        if (preg_match('/^row([0-9]{1,3})$/D', $id, $m) && intval($m[1]) < MEL_CATV_ALL_ROWS)
            $asked[] = intval($m[1]);
        else
            $bad[] = mel_catv_all_def($id, array());
    }
    $out = array();
    if (!$list)
    {
        mel_log('catalog: show all: rows: no listing');
        for ($k = $asked ? min($asked) : MEL_CATV_ALL_ROWS; $k < MEL_CATV_ALL_ROWS; $k++)
            $out[] = mel_catv_all_def("row$k", array());
    }
    else
    {
        $rid = mel_catv_rid($list['st']['row']);
        $cap = MEL_CATV_ALL_COLS * MEL_CATV_ALL_ROWS;
        $want = $asked ? min($cap, MEL_CATV_ALL_COLS * (min($asked) + 2) + MEL_CATV_ALL_AHEAD) : 0;
        $was = count($list['tiles']);
        $failed = isset(MelCat::$all_failed[$rid]);
        $err = $failed ? '' : mel_catv_fill($list, $rid, $want, MEL_CATV_ROW_S, $start);
        $n = count($list['tiles']);
        $end = mel_catv_all_end($list);
        foreach ($asked as $k)
        {
            if ($end || MEL_CATV_ALL_COLS * ($k + 1) <= $n)
                $out[] = mel_catv_all_row($rid, $k, $list);
        }
        if (!$end && !$failed && $asked && !$out)
        {
            $failed = true;
            MelCat::$all_failed[$rid] = true;
            mel_log(sprintf('catalog: show all: rows: failed (%s), %d tiles', $err, $n));
        }
        if ($end || $failed)
        {
            $full = intval($n / MEL_CATV_ALL_COLS);
            for ($k = $full; $k < MEL_CATV_ALL_ROWS; $k++)
            {
                if (in_array($k, $asked, true) && $end)
                    continue;
                $row = mel_catv_all_row($rid, $k, $list);
                if ($failed && $k === $full)
                    $row[PluginRow::data][PluginRegularRow::items][] = mel_catv_note_item($rid, 'cat_row_failed', mel_catv_ui_lang());
                $out[] = $row;
            }
        }
        if ($n > $was)
            mel_log(sprintf('catalog: show all: rows: %d tiles, %d new%s, %.0f ms', $n, $n - $was, $end ? ', the end' : '',
                (microtime(true) - $start) * 1000));
    }
    $out = array_merge($out, $bad);
    // No id at all: a row the screen does not have, the shell drops it.
    return $out ? $out : array(mel_catv_all_def('none', array()));
}

// --- The info panel: on every focus move, from memory only (view_catalog_info.php, on the kit).

// The panel of the rows (PluginRowsInfo::info_defs) round the panels $children: info_r of the shell whole, from its
// corner (the frame of the shell, not a place of a layout), drawn at once (PREPAINT), dimmed by the shell as its own.
/**
 * @param list<MelGcComp> $children
 * @return MelGcComp
 */
function mel_catv_pane($children)
{
    $pane = mel_gc_panel('info_pane', mel_gc_at(MEL_CATV_PANE_W, MEL_CATV_PANE_H, 0, 0), $children, GCOMP_OPT_PREPAINT);
    $pane[GComponentDef::extra_variant_defs] = array(array(
        GCompVariantDef::ref_id => 'info_inf_dimmed',
        GCompVariantDef::geom_def => null,
        GCompVariantDef::props => array('alpha' => 64)));
    return $pane;
}

// --- Input.

/**
 * @param string $url
 * @return MelAction
 */
function mel_catv_invalidate($url)
{
    return array(
        GuiAction::handler_string_id => PLUGIN_INVALIDATE_FOLDERS_ACTION_ID,
        GuiAction::data => array(
            PluginInvalidateFoldersActionData::media_urls => array($url),
            PluginInvalidateFoldersActionData::post_action => null,
            PluginInvalidateFoldersActionData::all_except => false));
}

// The screens of the history and the list opened, invalidated after the player, a mark, a change of the list: the main
// screens of rows (MelCat::$mains), then "Мой список" and "Продолжить" of Fav 1 (MelMlv::$opened), then «Коллекция»
// while it is open (the screens of MelCv::$shown: its ticks anew, its first key not lost to a state of other data),
// «Что посмотреть» while it is open (MelPk::$shown: the badges of its wall anew).
/**
 * @return list<string>
 */
function mel_catv_mains_urls()
{
    return array_merge(MelCat::$mains, array_keys(MelMlv::$opened), array_keys(MelCv::$shown), array_keys(MelPk::$shown));
}

// The screens opened (mel_catv_mains_urls) invalidated first, then $post: the row "Continue" and the badges of
// the history anew when the shell is back on one (O2: whether a screen under the card is built again, the focus kept,
// is not proven); none opened: $post as it is. Only on r25: on r24 a screen of rows lower in the stack built again may
// go to the network for 3-7 s (not checked there). $also: the screens invalidated too, first of them, on r24 too (the
// screen of a change of "Мой список", mel_ml_changed; the screen of a tick, mel_mlv_tick; the screen of a removal from
// TorrServer, mel_tsl_anew). $why: for the log.
// $fav: the screens of Fav opened too; not by a tick (mel_mlv_tick: a screen of Fav lower in the stack built again would
// take the timer of the screen of the tick), nor by TorrServer (mel_tsl_anew: no screen of Fav shows its row).
/**
 * @param MelAction|null $post
 * @param string $why
 * @param list<string> $also
 * @param bool $fav
 * @return MelAction|null
 */
function mel_catv_mains_anew($post, $why, $also = array(), $fav = true)
{
    $mains = $fav ? mel_catv_mains_urls() : MelCat::$mains;
    $urls = array_merge($also, mel_fw_r() >= 25 ? $mains : array());
    $urls = array_values(array_unique($urls));
    if (!$urls)
    {
        if ($mains)
            mel_log("catalog: no invalidate $why: r" . mel_fw_r());
        return $post;
    }
    mel_log("catalog: invalidate $why: " . implode(', ', $urls));
    $a = mel_catv_invalidate($urls[0]);
    $a[GuiAction::data][PluginInvalidateFoldersActionData::media_urls] = $urls;
    $a[GuiAction::data][PluginInvalidateFoldersActionData::post_action] = $post;
    return $a;
}

// Back from the player (mel_finish), the action $post of the list of streams: mel_catv_mains_anew; invalidated, the time
// of the operation for the log of the screen built again (MelCat::$inv_t).
/**
 * @param MelAction|null $post
 * @return MelAction|null
 */
function mel_catv_after_player($post)
{
    $a = mel_catv_mains_anew($post, 'after the player');
    if ($a !== $post)
        MelCat::$inv_t = Mel::$t0 > 0 ? floatval(Mel::$t0) : microtime(true);
    return $a;
}

// The items of POP UP of tile $id of screen $from (a main screen of the catalog, "Show all", the results of a search, an
// EPF of "TV"): "Смотреть из…" of a title (mel_catv_src_items), those of the row "Continue" and the marks
// (mel_cp_menu_items), then that of "Мой список" (mel_ml_menu_items), then a separator and the import of the Favorites
// of the Dune (mel_mlv_menu_items: on the screen "Мой список" and its row); a separator after them is for the caller,
// when items of the screen follow. A tile mel_catv_tile has not (the hint of "Мой список", '' - none in focus) is for
// each part to tell. A line of "На TorrServer": its own items alone (mel_tsl_menu_items: no title of the catalog;
// "Отметить" would ask a card by its name).
/**
 * @param string $id
 * @param string $from
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_catv_tile_menu($id, $from, $lang)
{
    if (mel_tsl_is_tile($id))
        return mel_tsl_menu_items($id, $from, $lang);
    return mel_catv_menu_join(array_merge(mel_catv_src_items($id, $from, $lang), mel_cp_menu_items($id, $from, $lang),
        mel_ml_menu_items($id, $from, $lang), mel_catv_hide_items($id, $from, $lang)), mel_mlv_menu_items($id, $from, $lang));
}

// --- "Скрыть" (hidden_titles.php).

// "Скрыть" of POP UP of tile $id of screen $from (mel_catv_tile_menu), last of the items of a title: on a tile of a row
// of the catalog (a rid of mel_catv_rid: of a search too), with IMDb or TMDB, not hidden yet (a search shows them).
// None on a tile of "Continue" or "Мой список" (their rows, their screens, the tab "TV").
/**
 * @param string $id
 * @param string $from
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_catv_hide_items($id, $from, $lang)
{
    list(, $bare) = mel_catv_id_mode($id);
    $p = explode(':', $bare, 2);
    if (count($p) !== 2 || !mel_catv_is_row_rid($p[0]))
        return array();
    $t = mel_catv_tile($id, mel_tv_is_from($from));
    if (!$t || mel_ml_key($t) === '' || mel_ht_has($t))
        return array();
    return array(array(
        GuiMenuItemDef::caption => mel_tr($lang, 'ht_hide'),
        GuiMenuItemDef::icon_url => MEL_CATV_ICONS . 'cancel_small.png',
        GuiMenuItemDef::action => mel_input('cat_title_hide', array('from' => $from, 'item' => $id))));
}

// Title $t out of the listings in memory but those of a search (they show it): no row, "Show all" or tab "TV" built
// again shows it, its listing does not take it again (seen). Its tiles go to MelCat::$on_screen, which builds no row: a
// screen built before and not anew (r24: the main one under "Show all", mel_catv_mains_anew) still finds it for the info
// panel and ENTER till the next main screen, not "outdated"; POP UP there has no "Скрыть" (mel_ht_has).
/**
 * @param MelCatTile $t
 * @return void
 */
function mel_catv_drop_title($t)
{
    foreach (MelCat::$lists as $rid => $list)
    {
        if (isset($list['st']['row']['q']))
            continue;
        foreach ($list['tiles'] as $k => $x)
        {
            if (!mel_ml_same($x, $t))
                continue;
            unset(MelCat::$lists[$rid]['tiles'][$k]);
            MelCat::$on_screen[$rid][$k] = $x;
        }
    }
}

// cat_title_hide of POP UP (mel_catv_hide_items) of tile $in->item of screen $in->from: the title into the file
// (mel_ht_hide), out of the listings in memory (mel_catv_drop_title), the filter of them as it is now
// (MelCat::$filter_sig: not begun anew by it), then the screens anew as after a change of "Мой список" (mel_ml_changed:
// the tab "TV", on r25 the main screens, $from on r24 too - "Show all" counts its tiles by their place). Not written:
// the message, nothing changed.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_catv_hide_act($in)
{
    $from = mel_catv_in($in, 'from');
    $t = mel_catv_tile(mel_catv_in($in, 'item'), mel_tv_is_from($from));
    if (!$t)
        return mel_error('cat_outdated');
    $why = mel_ht_hide($t);
    if ($why !== '')
        return mel_error($why === 'no id' ? 'err_no_imdb' : ($why === 'locked' ? 'ht_err_locked' : 'ht_err_write'), $why);
    mel_catv_drop_title($t);
    MelCat::$filter_sig = mel_ht_filter_sig();
    return mel_ml_changed($from, null, 'title hidden');
}

// At the start of an operation (settings.json read, mel_settings_load): the filter of the listings (mel_ht_filter_sig:
// the age and the IMDb ratings of the settings, the file of the hidden titles) another than at the last one - the
// settings page changed the age or a rating or took a title back: the listings in memory begin anew (a title back or
// of the age now shows), as after a start of php_server, the rows remembered empty too (the filter may have emptied
// them); the tab "TV" flagged (not by its own operations: tv_update reads the files anyway, tv_timer compares its
// state). The listings of a search stay as they are: a search is not filtered (mel_cat_take). The tiles of the
// listings begun anew go to MelCat::$on_screen: a screen built before ("Show all" of r24, the main one under it) still
// finds them for ENTER. The first operation after a start only remembers it.
/**
 * @param stdClass $in
 * @return void
 */
function mel_catv_filter_seen($in)
{
    $sig = mel_ht_filter_sig();
    $was = MelCat::$filter_sig;
    MelCat::$filter_sig = $sig;
    if ($was === null || $sig === $was)
        return;
    foreach (MelCat::$lists as $rid => $list)
    {
        if (isset($list['st']['row']['q']))
            continue;
        MelCat::$on_screen[$rid] = (isset(MelCat::$on_screen[$rid]) ? MelCat::$on_screen[$rid] : array()) + $list['tiles'];
        unset(MelCat::$lists[$rid]);
    }
    MelCat::$empty = array();
    mel_log('catalog: the filter changed: the listings anew');
    $c = isset($in->control_id) ? $in->control_id : '';
    if ($c !== 'tv_update' && $c !== 'tv_timer')
        mel_tv_flag('the filter changed');
}

// "Смотреть из…" of tile $id of screen $from (mel_src_watch_item: two ready profiles or more): a movie or a series with
// an id of the meta (mel_cm_id, as of the own card), cat_src_menu of it; none on another.
/**
 * @param string $id
 * @param string $from
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_catv_src_items($id, $from, $lang)
{
    $t = mel_catv_tile($id, mel_tv_is_from($from));
    if (!$t || mel_cm_id($t) === '')
        return array();
    return mel_src_watch_item($lang, 'cat_src_menu', array('from' => $from, 'item' => $id));
}

// cat_src of POP UP (p, n of the menu of sources of "Смотреть из…") of tile $in->item of screen $in->from: the list of
// the title from that profile at once (mel_oc_tile_watch; the card of the Dune of the entry of "Мой список", else known
// with no request - mel_cp_card_known, else asked as by ENTER; a tile of a card of the Dune, the rows «На диске» and
// "Continue" (mel_catv_card_mid) - a series by its pair); the profile gone or not ready - its dialog
// (mel_src_watch_pick), no request; no such tile now - cat_outdated.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_catv_src($in)
{
    $lang = mel_catv_lang();
    list($src, $err) = mel_src_watch_pick($in, $lang);
    if ($src === '' || $err)
        return $err;
    $id = mel_catv_in($in, 'item');
    $t = mel_catv_tile($id, mel_tv_is_from(mel_catv_in($in, 'from')));
    if (!$t || mel_cm_id($t) === '')
        return mel_error('cat_outdated');
    $k = mel_mlv_key_of($id);
    $e = $k !== null ? mel_mlv_entry($k) : null;
    $mid = mel_catv_card_mid($id);
    $dune = $e && $e['dune_id'] !== '' ? $e['dune_id'] : mel_cp_card_known($t, $mid);
    // «Повторить» and «Другой источник» of AIOStreams not answering: this input again (mel_aio_down).
    Mel::$reopen = array('cat_src', array('from' => mel_catv_in($in, 'from'), 'item' => $id));
    return mel_oc_tile_watch($t, $lang, $dune, $src, $mid !== '');
}

// $a, then a separator and $b; no separator when one of them is empty.
/**
 * @param list<array<string, mixed>> $a
 * @param list<array<string, mixed>> $b
 * @return list<array<string, mixed>>
 */
function mel_catv_menu_join($a, $b)
{
    if ($a && $b)
        $a[] = array(GuiMenuItemDef::is_separator => true);
    return array_merge($a, $b);
}

// The input of an action of POP UP of a tile ($in: item, from, w of mel_catv_tile_menu): its tile (mel_catv_tile; of
// the file of "TV" there). -> id, from, w, t: the tile, null with err: cat_outdated (no such tile now), null (w not of
// $ws).
/**
 * @param stdClass $in
 * @param list<string> $ws
 * @return array{id: string, from: string, w: string, t: MelCatTile|null, err: MelAction|null}
 */
function mel_catv_tile_act($in, $ws)
{
    $id = mel_catv_in($in, 'item');
    $from = mel_catv_in($in, 'from');
    $w = mel_catv_in($in, 'w');
    $ok = in_array($w, $ws, true);
    $t = $ok ? mel_catv_tile($id, mel_tv_is_from($from)) : null;
    return array('id' => $id, 'from' => $from, 'w' => $w, 't' => $t, 'err' => $ok && !$t ? mel_error('cat_outdated') : null);
}

// The tick of the timer of "Show all" $url, memory only. The view of stubs and the end known or
// a failure (its tail closed, the focus on a stub lost): the view anew without stubs and timer;
// else the timer again (update_next_movie of main_entry_handler.php r25). No listing or stubs:
// no more ticks. The log: only a tick that gives other than the last one.
/**
 * @param string $url
 * @return MelAction|null
 */
function mel_catv_all_tick($url)
{
    $n = ++MelCat::$all_ticks;
    $list = mel_catv_all_list($url, false);
    $act = null;
    $rid = $list ? mel_catv_rid($list['st']['row']) : '';
    if (!$list || !isset(MelCat::$all_stubs[$rid]))
    {
        $what = 'null';
        $why = $list ? 'no stubs' : 'no listing';
    }
    else
    {
        $tiles = count($list['tiles']);
        $end = mel_catv_all_end($list);
        $failed = isset(MelCat::$all_failed[$rid]);
        $why = ($end ? 'the end, ' : ($failed ? 'failed, ' : '')) . "$tiles tiles";
        if ($end || $failed)
        {
            $what = 'invalidate';
            $act = mel_catv_invalidate($url);
        }
        else
        {
            $what = 'change_behaviour';
            $act = mel_catv_all_again($url, MEL_CATV_ALL_TICK_MS);
        }
    }
    if ($what !== MelCat::$all_tick_last)
        mel_log("catalog: show all: tick #$n: $why, $what");
    MelCat::$all_tick_last = $what;
    return $act;
}

// Opens the screen "Show all" $url (mel_catv_more_url), named after its row.
/**
 * @param string $url
 * @return MelAction
 */
function mel_catv_all_open($url)
{
    $list = mel_catv_all_list($url, false);
    return mel_catv_open_act($url, $list ? $list['st']['row']['name'] : mel_tr(mel_catv_lang(), 'cat_title'));
}

// ENTER on the part $id of the strip of the screen $from (mel_catv_strip_tab: a main screen, the tab "Подборки"). A tab
// not active: its screen (of its type; "Подборки" MEL_CATV_FOLDERS) in place of this one (erase_count 1: Back does not
// grow), the active one: nothing; $up (its item of POP UP, mel_catv_menu): the active one too, the focus up on it. From
// an EPF of the tab "TV" (POP UP there, mel_tv_menu) the screen of the tab over the main screen of the shell: no screen of
// Melange under it.
// The icons: the dialog of a search, the settings screen and the screens "Продолжить", "Мой список", «Коллекция»,
// «Что посмотреть»; "На TorrServer" by its input of its own (mel_tsl_open_act: «Подождите» sooner); each over an EPF too.
/**
 * @param string $id
 * @param string $from
 * @param bool $up
 * @return MelAction|null
 */
function mel_catv_strip_enter($id, $from, $up = false)
{
    if ($id === 'tab_search')
        return mel_catv_search_ask($from);
    if ($id === 'tab_setup')
        return mel_setup_open_act($from);
    if ($id === 'tab_continue')
        return mel_mlv_open('continue', $from);
    if ($id === 'tab_mylist')
        return mel_mlv_open('list', $from);
    if ($id === 'tab_ts')
        return mel_tsl_open_act($from);
    if ($id === 'tab_coll')
        return mel_cv_open($from);
    if ($id === 'tab_pick')
        return mel_pk_open($from);
    $tab = strval(substr($id, strlen('tab_')));
    if (!in_array($tab, array('movie', 'series', 'folders'), true))
        return null;
    $url = $tab === 'folders' ? MEL_CATV_FOLDERS : mel_catv_main_url($tab);
    if (mel_tv_is_from($from))
        return mel_catv_open_act($url, '%tr%plugin_caption');
    $on = mel_catv_strip_tab($from);
    if ($on === '' || (!$up && $tab === $on))
        return null;
    return mel_replace_act($url, '%tr%plugin_caption');
}

// POP UP of the screen $from. A screen with the strip (mel_catv_strip_tab): the parts of the strip, as ENTER on them
// (cat_part), so the strip is at hand anywhere, with icons of the shell (the search and the setup as on the strip), then
// «Отправить лог» (mel_slog_menu_item);
// on a header of a main screen above them "Configure list…" and a separator (mel_catv_rows_menu_items; not on the tab
// "Подборки": the file of the folders sets its rows), on a tile of a
// title its items and a separator (mel_catv_tile_menu). Else (the results of a search, "Show all") the items of a tile
// alone, no separator; on the screen of a folder after them a separator and «Жанр ›» of a row of a pick
// (mel_fv_genre_items), on its header that alone; none: nothing.
/**
 * @param stdClass $in
 * @param string $from
 * @return MelAction|null
 */
function mel_catv_menu($in, $from)
{
    $hid = mel_catv_in($in, 'selected_header_id');
    $tab = mel_catv_tab($from);
    mel_log("catalog: POP UP: header '" . mel_cut($hid, 100) . "', row '" . mel_cut(mel_catv_in($in, 'selected_row_id'), 100) .
        "', item '" . mel_cut(mel_catv_in($in, 'selected_item_id'), 100) . "'");
    $lang = mel_catv_lang();
    // On a tile (no header in focus): its items first (mel_catv_tile_menu), then those of the screen. The grid of r24
    // ("Мой список", "Продолжить") brings the tile as selected_media_url.
    $item = mel_catv_in($in, 'selected_item_id');
    if ($item === '')
        $item = mel_catv_in($in, 'selected_media_url');
    // A header in focus: no tile (on the screen "Мой список" the import still).
    $items = mel_catv_tile_menu($hid === '' ? $item : '', $from, $lang);
    // The screen of a folder: «Жанр ›» on a tile and the header of a row of a pick (view_folders.php, loaded for it only).
    if (strpos($from, MEL_CATV_FOLD) === 0)
    {
        require_once dirname(__FILE__) . '/view_folders.php';
        $items = mel_catv_menu_join($items, mel_fv_genre_items($hid, $hid === '' ? $item : '', $from, $lang));
    }
    if (mel_catv_strip_tab($from) === '')
    {
        return $items ? array(
            GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
            GuiAction::data => array(ShowPopupMenuActionData::menu_items => $items)) : null;
    }
    // On a header "Configure list…" and its separator (mel_catv_rows_menu_items), then the parts of the strip.
    $screen = array_merge($tab !== '' ? mel_catv_rows_menu_items($hid, $tab, $from, $lang) : array(),
        array_values(mel_catv_part_items($from, $lang)));
    $screen[] = mel_slog_menu_item($from, $lang);
    return array(
        GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
        GuiAction::data => array(ShowPopupMenuActionData::menu_items => mel_catv_menu_join($items, $screen)));
}

// The parts of the strip as items of POP UP of the screen $from, each as ENTER on it (cat_part, mel_catv_strip_enter):
// the tabs with icons of their own ("Подборки" the grey folder of the shell), then the icons of the strip
// (mel_catv_strip_icons) -> part id => item.
/**
 * @param string $from
 * @param string $lang
 * @return array<string, array<string, mixed>>
 */
function mel_catv_part_items($from, $lang)
{
    $parts = array_merge(
        array('tab_movie' => array('cat_part_movies', MEL_CATV_ICONS . 'movies_small.png'),
            'tab_series' => array('cat_part_series', MEL_CATV_ICONS . 'tv_small.png'),
            'tab_folders' => array('cat_part_folders', MEL_CATV_ICONS . 'menu_folder_small.png')),
        mel_catv_strip_icons());
    $out = array();
    foreach ($parts as $id => $p)
    {
        $out[$id] = array(
            GuiMenuItemDef::caption => mel_tr($lang, $p[0]),
            GuiMenuItemDef::icon_url => $p[1],
            GuiMenuItemDef::action => mel_input('cat_part', array('from' => $from, 'part' => $id)));
    }
    return $out;
}

// ENTER on a tile: selected_item_id on the rows, selected_media_url on the grid.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_catv_enter($in)
{
    $id = mel_catv_in($in, 'selected_item_id');
    if ($id === '')
        $id = mel_catv_in($in, 'selected_media_url');
    if (mel_catv_in($in, 'selected_row_id') === MEL_CATV_STRIP || preg_match('/^tab_[a-z]+$/D', $id))
        return mel_catv_strip_enter($id, mel_catv_in($in, 'from'));
    // "more:<rid>", of a search "more:<rid>:<id of the search>": an older search opens outdated.
    $url = mel_catv_more_url($id);
    if ($url !== '')
        return mel_catv_all_open($url);
    if (strpos($id, 'retry:') === 0)
        return mel_catv_retry(mel_catv_in($in, 'from'));
    // A stub of "Show all": row<k>.<j>.
    if (strpos($id, 'stub:') === 0 || strpos($id, 'empty:') === 0 || mel_mlv_is_hint($id) || preg_match('/^row[0-9]+\.[0-9]+$/D', $id))
        return null;
    // A tile of the tab "Подборки" or of a folder (view_folders.php): a folder "fold:<id>", a franchise "fr:<rid>", "Show
    // all" of a group "fgrp:<id>".
    list(, $bare) = mel_catv_id_mode($id);
    if (mel_catv_is_fold_tile($bare))
    {
        require_once dirname(__FILE__) . '/view_folders.php';
        return mel_fv_enter($bare, mel_catv_in($in, 'from'));
    }
    // A tile of "На TorrServer": not a title of the catalog; its errors over the screen of it.
    if (mel_tsl_is_tile($id))
        return mel_tsl_enter($id, mel_catv_in($in, 'from'));
    // The opening tries again, and the rows after it too; the shell brings sel_state, the focus stays.
    // "Show all" goes on from the same place.
    if (strpos($id, 'fail:') === 0)
    {
        // MelCat::$slow stays: it is the order of the requests alone, the slow row first again would take the opening.
        MelCat::$down = 0;
        unset(MelCat::$all_failed[strval(substr($id, strlen('fail:')))]);
        return mel_catv_invalidate(mel_catv_in($in, 'from'));
    }
    // A tile of the row "Continue": by its card of the Dune.
    $mid = mel_cp_mid_of($id);
    if ($mid !== '')
        return mel_cp_enter($mid, mel_catv_lang());
    // A tile of the row "На диске": by its card of the Dune of the library; its "Show all": «Коллекция» (mel_disk_all_act).
    $mid = mel_disk_mid_of($id);
    if ($mid !== '')
        return mel_disk_enter($mid, mel_catv_lang());
    $all = mel_disk_all_act($id, mel_catv_in($in, 'from'));
    if ($all)
        return $all;
    // A tile of "Мой список": by its card of the Dune when the entry knows it.
    $ml = mel_mlv_enter($id, mel_catv_lang());
    if ($ml)
        return $ml;
    $t = mel_catv_tile($id, mel_tv_is_from(mel_catv_in($in, 'from')));
    if (!$t)
    {
        mel_log('catalog: ENTER: no such tile in memory');
        return mel_error('cat_outdated');
    }
    return mel_card_enter($t, mel_catv_lang());
}

// "Retry" of the main screen $from: rows asked anew, the screen of its tab by a new address.
/**
 * @param string $from
 * @return MelAction
 */
function mel_catv_retry($from)
{
    MelCat::$empty = array();
    // MelCat::$slow stays: the order of the requests alone (mel_catv_open).
    MelCat::$down = 0;
    $tab = mel_catv_tab($from);
    return mel_replace_act(mel_catv_main_url($tab !== '' ? $tab : 'movie', substr(mel_rid(), 0, 8)), mel_tr(mel_catv_lang(), 'cat_title'));
}

// The listing of rid $rid out of memory, the marks of its "Show all" with it.
/**
 * @param string $rid
 * @return void
 */
function mel_catv_list_drop($rid)
{
    unset(MelCat::$lists[$rid], MelCat::$all_failed[$rid], MelCat::$all_stubs[$rid]);
}

// The search $sid out of memory, its listings and the flags of their screens with it.
/**
 * @param string $sid
 * @return void
 */
function mel_catv_search_drop($sid)
{
    if (!isset(MelCat::$searches[$sid]))
        return;
    foreach (MelCat::$searches[$sid] as $r)
        mel_catv_list_drop($r);
    unset(MelCat::$searches[$sid], MelCat::$at_once[$sid]);
}

// The dialog of a search; the field goes to cat_search_apply and on as cat_q. The
// query is in no action to run and no address: only in what the shell sends back
// and in the field, which starts with the last one (MelCat::$last_q).
/**
 * @param string $from
 * @return MelAction
 */
function mel_catv_search_ask($from)
{
    $p = array('from' => $from);
    return mel_dialog_act(mel_tr(mel_catv_lang(), 'cat_search'), array(
        mel_ctl('cat_q', GUI_CONTROL_TEXT_FIELD, array(
            GuiTextFieldDef::initial_value => MelCat::$last_q,
            GuiTextFieldDef::numeric => 0,
            GuiTextFieldDef::password => 0,
            GuiTextFieldDef::has_osk => 1,
            GuiTextFieldDef::always_active => 1,
            GuiTextFieldDef::width => 1400,
            GuiTextFieldDef::apply_action => mel_input('cat_search_apply', $p),
            GuiTextFieldDef::confirm_action => null), ''),
        mel_ctl('', GUI_CONTROL_VGAP, array(GuiVGapDef::vgap => 500))),
        array(ShowDialogActionData::preferred_width => 0));
}

// $q: no log, no address of a screen. Results: two rows, the empty ones hidden; one row on
// r25: its "Show all".
/**
 * @param string $q
 * @param string $from
 * @return MelAction|null
 */
function mel_catv_search_run($q, $from)
{
    $q = mel_cat_query($q);
    if ($q === '')
        return null;
    MelCat::$last_q = $q;
    $lang = mel_catv_lang();
    // The no-break space at the end of cat_movies, cat_series is on purpose, in place of the number (the owner's choice); editors drop it as trailing whitespace: keep it.
    $found = mel_cat_search($q, array('movie' => mel_tr($lang, 'cat_movies'), 'series' => mel_tr($lang, 'cat_series')));
    $sid = substr(mel_rid(), 0, 8);
    $rids = array();
    $failed = false;
    $whole = false;
    foreach ($found as $f)
    {
        $res = $f['res'];
        $failed = $failed || $res['err'] !== '';
        if (!$res['tiles'])
            continue;
        $st = $f['st'];
        $st['row']['sid'] = $sid;
        $rid = mel_catv_rid($st['row']);
        MelCat::$lists[$rid] = mel_catv_list($st, $res['tiles'], $res['stale']);
        $rids[] = $rid;
        $whole = $res['err'] === '' && !$res['stale'];
    }
    if (!$rids)
        return mel_error($failed ? 'cat_search_failed' : 'cat_search_none');
    MelCat::$searches[$sid] = $rids;
    // From the results of a search, its "Show all" opened at once too: they are replaced, that
    // search holds no place. "Show all" of a search with the results under it: opened over it.
    $old = strpos($from, 'results:') === 0 ? strval(substr($from, strlen('results:'))) : '';
    if (preg_match('/^cat_grid:[^:]+:([^:]+)$/D', $from, $m) && isset(MelCat::$at_once[$m[1]]))
        $old = $m[1];
    $replace = $old !== '';
    if ($replace)
        mel_catv_search_drop($old);
    // Not array_shift: an id of digits only is a key of int, it would renumber it.
    while (count(MelCat::$searches) > MEL_CATV_SEARCHES)
    {
        reset(MelCat::$searches);
        mel_catv_search_drop(strval(key(MelCat::$searches)));
    }
    // One type found: its "Show all" at once, named after its row, as mel_catv_all_open. Only as
    // the expanded row of r25: the grid of r24 has no info panel. Not
    // after a failure or of a saved copy: the results say so on the row and do not ask again.
    $one = count($rids) === 1 && $whole && mel_catv_all_ok();
    if ($one)
        MelCat::$at_once[$sid] = true;
    $url = $one ? "cat_grid:{$rids[0]}:$sid" : "cat_search:$sid";
    $caption = $one ? MelCat::$lists[$rids[0]]['st']['row']['name'] : mel_tr($lang, 'cat_results');
    return $replace ? mel_replace_act($url, $caption) : mel_catv_open_act($url, $caption);
}

/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_catv_input($in, $control)
{
    $from = mel_catv_in($in, 'from');
    if ($control === 'cat_info')
        return mel_catv_info($in);
    if ($control === 'cat_enter')
        return mel_tv_is_from($from) ? mel_tv_enter($in) : mel_catv_enter($in);
    // show_all_action of a row: cat_more is the id of its tile "Show all", as ENTER on it (mel_catv_enter): of a row of
    // the catalog its "Show all", of the row "На диске" «Коллекция», of a group of "Подборки" its grid. Another id
    // (none of a "Show all"): nothing.
    if ($control === 'cat_all')
    {
        $id = mel_catv_in($in, 'cat_more');
        list(, $bare) = mel_catv_id_mode($id);
        return mel_catv_more_url($id) !== '' || mel_disk_all_type($id) !== null || mel_catv_is_fold_tile($bare) ?
            mel_catv_enter((object) array('selected_item_id' => $id, 'from' => $from)) : null;
    }
    // The tick of the timer of the main screen: the lazy step; more to ask - the timer again (as mel_catv_all_tick); some
    // meta got - the screen built again with it (mel_pg_tick_anew), its view sets the timer; else nothing in the reply.
    if ($control === 'cat_tick' && mel_catv_is_main($from))
    {
        if (mel_pg_tick($from))
            return mel_catv_tick_again($from);
        return mel_pg_anew($from) ? mel_catv_invalidate($from) : null;
    }
    // The tick of the screen "Продолжить" or "Мой список": the lazy step of its tiles, the screen anew with what came.
    if ($control === 'cat_tick' && mel_mlv_is_screen($from))
        return mel_mlv_tick($from);
    if ($control === 'cat_tick')
        return mel_catv_all_tick($from);
    if ($control === 'cat_retry')
        return mel_tv_is_from($from) ? null : mel_catv_retry($from);
    if ($control === 'cat_search')
        return mel_catv_search_ask($from);
    if ($control === 'cat_search_apply')
        return mel_close_and(mel_input('cat_search_run', array('from' => $from)));
    if ($control === 'cat_search_run')
        return mel_catv_search_run(mel_catv_in($in, 'cat_q'), $from);
    if ($control === 'cat_menu')
        return mel_tv_is_from($from) ? mel_tv_menu($in) : mel_catv_menu($in, $from);
    // «Жанр ›» of POP UP of a row of a folder (mel_fv_genre_items): its genres, then the "Show all" of one.
    if ($control === 'cat_fold_genres' || $control === 'cat_fold_genre')
    {
        require_once dirname(__FILE__) . '/view_folders.php';
        return $control === 'cat_fold_genres' ? mel_fv_genre_menu($from, mel_catv_in($in, 'rid')) :
            mel_fv_genre_open(mel_catv_in($in, 'rid'), mel_catv_in($in, 'g'));
    }
    if ($control === 'cat_src_menu')
        return mel_src_popup(mel_catv_lang(), 'cat_src', array('from' => $from, 'item' => mel_catv_in($in, 'item')));
    if ($control === 'cat_src')
        return mel_catv_src($in);
    if ($control === 'cat_part')
        return mel_catv_strip_enter(mel_catv_in($in, 'part'), $from, true);
    if ($control === 'cat_rows_menu')
        return mel_catv_rows_menu($from, mel_catv_in($in, 'sel'));
    if ($control === 'cat_rows_edit')
        return mel_catv_rows_edit($from, mel_catv_in($in, 'sel'), mel_catv_in($in, 'g'));
    if ($control === 'cat_rows_apply')
        return mel_catv_rows_apply($in, $from);
    if ($control === 'cat_hide')
        return mel_cp_hide_act($in);
    if ($control === 'cat_unhide')
        return mel_cp_unhide_act($from);
    if ($control === 'cat_title_hide')
        return mel_catv_hide_act($in);
    if ($control === 'cat_mark')
        return mel_cp_mark($in);
    if ($control === 'cat_ml')
        return mel_ml_menu_act($in);
    if ($control === 'cat_fav')
        return mel_mlv_open(mel_catv_in($in, 'w'), $from);
    if ($control === 'cat_tsl_open')
        return mel_tsl_open($from);
    if ($control === 'cat_tsl_rem_ask')
        return mel_tsl_rem_ask(mel_catv_in($in, 'h'), $from);
    if ($control === 'cat_tsl_rem')
        return mel_tsl_rem_act(mel_catv_in($in, 'h'), $from);
    if ($control === 'cat_ml_import')
        return mel_mlv_import_ask($from);
    if ($control === 'cat_ml_import_go')
        return mel_mlv_import($from, mel_mlv_import_budget(mel_catv_in($in, 's')));
    return null;
}
