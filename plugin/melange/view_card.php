<?php
// The own card of a movie as a view_gcomps screen "card:<type>:<id>", 1920x1080: the panel of the
// catalog grown into a card (R1 of design-own-card.md). The card background of the server
// (mel_catv_card) with the logo, or the dark one and the title as text; the lines of the panel of
// the catalog at its places (facts, genres and countries, the director, the description), the
// buttons in a row ("Watch", "Trailer", "My list") over a band of our own, over them the line of the history of the
// movie as the catalog has it, over that its copy on the disk or why there is no history; at the bottom the first of
// the rows (the movies of a long franchise, similar titles with the parts of a short one first, the cast of the meta,
// card_meta.php) and at its right the hint "Похожие, в ролях и о фильме". DOWN scrolls the page under the logo:
// the rows one by one under the logo, a stop each, then "About the movie" (the tagline, the whole
// description, the details) under them, the background gone, the screen black; DOWN again
// further while there is more, UP back, at last to the button left. A series (H3): the buttons
// higher ("Continue SxEy" by the history), under them the tabs of the seasons and the row of the
// episodes of the season shown, their progress by the history; the rows go DOWN with "About the
// series". At the stop of a row LEFT and RIGHT go along it (the creators first), over a row of posters
// the header of the poster in focus; ENTER on a person opens its page (view_person.php), on a poster
// the own card of its title.
// The plugin draws and moves the focus itself with change_gcomps, as the list; the place
// (mel_oc_pos: the zone, the button, the stop, the season and the episode, the item of each row)
// travels in sel_state.
// ENTER on a tile does the network (mel_oc_enter: the meta; the rows of posters on r24); the screen
// is built from memory; from r25 its timer asks the rows of posters (mel_oc_load).
// The slot of the overlay of the UI Kit is the last of its components (kit_ovl.php: the panel "Действия" by MENU,
// mel_oc_menu_open; of a title with copies on the disk the window of them), the record of its screen mel_oc_scr.
// Needs main.php, catalog.php, catalog_card.php, card_meta.php, card_more.php, history.php, playback.php, progress.php,
// continue.php, links.php, view_catalog.php, view_gcomps.php, gcomps.php, playback_lib.php, kit_ovl.php, view_my_list.php,
// view_person.php; the first screen on the kit and the step of the card: view_card_kit.php, of a series view_card_series_kit.php (the line
// of its seasons, the row of its episodes, the head of an episode); the seasons and the episodes of a series: view_card_series.php; the rows
// of the card (the cast, the posters), ENTER on their items and the timer of the posters: view_card_rows.php, on the kit
// view_card_rows_kit.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// Cards kept in memory by the key of their screen, MEL_CM_KEEP_EPS episodes in all at most (those of a title with
// several screens counted once); the oldest opened goes.
define('MEL_OC_KEEP', 8);
// Keys of screens remembered as given or seen (MelOc::$seen); the oldest goes.
define('MEL_OC_SEEN', 500);
// ":s<hex>" after "<type>:<id>" in the key of a screen not the first of its title: as made (sprintf of the time, 8 hex,
// and the count of the keys made, mel_oc_new_key) and as read (a part of a regex: 9-24 hex; mel_oc_base, and by it
// mel_oc_get). The form is written here alone.
define('MEL_OC_SUF_FMT', ':s%08x%x');
define('MEL_OC_SUF_RE', ':s[0-9a-f]{9,24}');
// ":d<movie_id>" after "<type>:<id>" (before ":s<hex>") in the key of a screen of a series opened by the pair of card
// <movie_id> of the Dune (by_dune, mel_oc_pair_enter, mel_sup_card): the card made anew after a restart of php_server by
// that pair too (mel_oc_get) - the same tile, IMDb and episode to start at. A part of a regex, of the id MEL_DUNE_ID.
define('MEL_OC_DUNE_PRE', ':d');
// The key "<type>:<id>" of a title (mel_oc_base of the key of a screen): its type, its id.
define('MEL_OC_KEY_RE', '/^(movie|series):(tt[0-9]{1,10}|tmdb:[0-9]{1,10})$/D');
// The page: the window of the kit (mel_oc_scroll) from the line top down to the line bottom at most, higher at a stop
// where it would cut a line; the page in it in the coordinates of the first screen. DOWN: a stop for each row and
// "About" (mel_oc_stops of view_card_kit.php), the next ones STEP further at most, MIN_STEP at least, while the page
// goes on below the window. The rows and "About" lie in "down", a panel off lower in the page (mel_oc_stack).
define('MEL_OC_STEP', 420);
define('MEL_OC_MIN_STEP', 40);
// The cast: CAST_MAX people at most (the creators first, view_card_rows_kit.php).
define('MEL_OC_CAST_MAX', 30);
// The ids of the rows of a card (their strips, the keys of r of the place), in the order of r:
// the cast, the movies of a franchise, similar titles.
define('MEL_OC_ROW_IDS', 'c,f,s');
// The rows of posters (view_card_rows_kit.php; 2.0, stage 4 of design-own-card.md): similar titles and the
// movies of a franchise (mel_cm_posters); asked as the card opens after its meta on r24, from r25 by
// the timer of the screen (TICK_MS after it is shown), one a tick, grey stubs in their place till
// then (mel_oc_poster_rows: the row "w"); one of PARTS_IN
// at most goes first in "Похожие" after a line (variant C), a longer one is a row of its own over it.
define('MEL_OC_PARTS_IN', 3);
define('MEL_OC_TICK_MS', 100);
// A series (H3 of design-own-card.md): its first screen, the line of its seasons and the row of its episodes too, a page
// of the kit (mel_oc_series_blocks, stage 9 К3б). P+/P- PAGE stills along the row of the episodes.
define('MEL_OC_PAGE', 4);
// change_gcomps steps of the row and the tabs (the probe: 5 ~320 ms; repeats of a held key come
// each 0.15-0.2 s and break it: to be tuned on the device).
define('MEL_OC_ROW_STEPS', 5);

class MelOc
{
    // Cards by the key of their screen, the screen "card:<key>": "<type>:<id>" of the first screen of a title, of the
    // next ones of it "<type>:<id>:s<hex>" (mel_oc_new_key) - two screens of a title in the stack of the shell (the
    // card over the card of the Dune over the card, a link over the card) have each its record, its place and its
    // address: the shell draws two screens of one media_url alike. The card of a title, whatever screen: mel_oc_title.
    // Of a record: tile, meta (or null), imdb, dune (the id of the card of the Dune or
    // of an old local one, '' for none), lang (of play_action), ui (of the texts), pos (the place,
    // mel_oc_pos), n (episodes of the meta), posters (the rows of posters, mel_cm_posters); nav (what
    // the keys need of mel_oc_layout) once shown; hid (the id of the history of its progress, mel_oc_lib) once shown,
    // kept when nav is dropped (mel_oc_load): mel_oc_after_stop.
    // Memory of php_server only: after a restart the card is made from the meta anew.
    /** @var array<string, MelOcCard> */
    public static $cards = array();
    // The keys of screens given (kept, mel_oc_keep) or seen (asked of mel_oc_get: a screen of the stack of the shell
    // after a restart of php_server) since php_server started, MEL_OC_SEEN at most: a record may be gone of $cards
    // with its screen still in the stack, so a key is taken by this, not by $cards.
    /** @var array<string, true> */
    public static $seen = array();
    // The history id (hid, mel_oc_lib) of each screen shown, its key => hid, MEL_OC_SEEN at most: a card gone of $cards
    // as the oldest is invalidated after the player by its screen all the same (mel_oc_after_stop).
    /** @var array<string, string> */
    public static $hids = array();
    // The count of the keys made (mel_oc_new_key).
    /** @var int */
    public static $made = 0;
}

// The key "<type>:<id>" of the title of the key of a screen $key (no ":d<movie_id>", MEL_OC_DUNE_PRE, and no ":s<hex>"
// of mel_oc_new_key, MEL_OC_SUF_RE; one off that form stays).
/**
 * @param string $key
 * @return string
 */
function mel_oc_base($key)
{
    return strval(preg_replace('/(?:' . MEL_OC_DUNE_PRE . MEL_DUNE_ID . ')?(?:' . MEL_OC_SUF_RE . ')?$/D', '', $key));
}

// The card of the Dune of the key of a screen $key opened by its pair (":d<movie_id>", MEL_OC_DUNE_PRE); '' none.
/**
 * @param string $key
 * @return string
 */
function mel_oc_key_dune($key)
{
    return preg_match('/' . MEL_OC_DUNE_PRE . '(' . MEL_DUNE_ID . ')(?:' . MEL_OC_SUF_RE . ')?$/D', $key, $m) ? $m[1] : '';
}

// Key $key of a screen is of the form of a card: "<type>:<id>" (MEL_OC_KEY_RE), its ":s<hex>" or none.
/**
 * @param string $key
 * @return bool
 */
function mel_oc_key_ok($key)
{
    return preg_match(MEL_OC_KEY_RE, mel_oc_base($key)) === 1;
}

// Key $key of a screen noted as given or seen (MelOc::$seen), the last of them; over MEL_OC_SEEN of them the oldest
// noted goes. Only a key of a card there is (kept, mel_oc_keep; made anew, mel_oc_get): a key asked of no card must
// not put out that of a screen in the stack.
/**
 * @param string $key
 * @return void
 */
function mel_oc_key_mark($key)
{
    unset(MelOc::$seen[$key]);
    MelOc::$seen[$key] = true;
    if (count(MelOc::$seen) > MEL_OC_SEEN)
        array_shift(MelOc::$seen);
}

// The key of a new screen of the card of title $base ("<type>:<id>"; opened by the pair of card $dune of the Dune:
// "$base:d$dune", MEL_OC_DUNE_PRE, as the base here): $base not given or seen yet (MelOc::$seen),
// else "$base:s<the time, 8 hex><the count of this php_server, hex>" (MEL_OC_SUF_FMT), not one seen - a screen of before a restart of
// php_server may lie in the stack with a key of an old count. Taken once its card is kept (mel_oc_keep).
/**
 * @param string $base
 * @param string $dune
 * @return string
 */
function mel_oc_new_key($base, $dune = '')
{
    if ($dune !== '')
        $base .= MEL_OC_DUNE_PRE . $dune;
    if (!isset(MelOc::$seen[$base]))
        return $base;
    do
        $key = $base . sprintf(MEL_OC_SUF_FMT, time(), ++MelOc::$made);
    while (isset(MelOc::$seen[$key]));
    return $key;
}

// The card of title $base ("<type>:<id>") in memory, of whatever screen of it: the last kept; null - none. Of the
// title in it, to take: tile, meta, dune, lang, posters; the rest (pos, nav, hid, the flags played, stopped, lw_auto) is
// the state of that screen, not of the title.
/**
 * @param string $base
 * @return MelOcCard|null
 */
function mel_oc_title($base)
{
    $found = null;
    foreach (MelOc::$cards as $key => $c)
    {
        if (mel_oc_base($key) === $base)
            $found = $c;
    }
    return $found;
}

// ENTER on a tile of a movie or a series with IMDb or TMDB (mel_card_enter): the id of the card of the Dune
// (mel_card_id; none: an old local card m-melange-..., none is written now; $dune: known, of the row "Continue",
// no request of it, its rating of Kinopoisk not known: mel_oc_fill asks it), the meta (mel_cm_get; a failure: the
// card of the tile), the card of them (mel_oc_enter_key) -> the card screen (mel_oc_open_act). $g, $by_dune: as of
// mel_oc_enter_key.
/**
 * @param MelCatTile $tile
 * @param string $lang
 * @param string $dune
 * @param array{err: string, meta: MelCardMeta|null}|null $g
 * @param bool $by_dune
 * @return MelAction
 */
function mel_oc_enter($tile, $lang, $dune = '', $g = null, $by_dune = false)
{
    return mel_oc_open_act(mel_oc_enter_key($tile, $lang, $dune, $g, $by_dune), $tile['name']);
}

// The card of mel_oc_enter (mel_oc_build) under the key of a new screen (mel_oc_new_key), logged -> that key. $g: the
// meta asked already (mel_oc_pair_meta), as mel_cm_get gives it; null - asked here. $by_dune: opened by the Dune ID
// $dune (mel_oc_pair_enter, mel_sup_card) - a series of a key of $dune (MEL_OC_DUNE_PRE: the card by_dune,
// mel_oc_keep - the episode to start at, mel_oc_start; made anew by its pair, mel_oc_get).
/**
 * @param MelCatTile $tile
 * @param string $lang
 * @param string $dune
 * @param array{err: string, meta: MelCardMeta|null}|null $g
 * @param bool $by_dune
 * @return string
 */
function mel_oc_enter_key($tile, $lang, $dune = '', $g = null, $by_dune = false)
{
    $c = $dune !== '' ? mel_card_id_known($dune) : mel_card_id($tile);
    if ($g === null)
        $g = mel_cm_get($tile);
    $key = mel_oc_new_key($tile['type'] . ':' . mel_cm_id($tile), $by_dune && $tile['type'] === 'series' ? $dune : '');
    $card = mel_oc_build($key, $tile, $g['meta'], $c, $lang);
    mel_log("card: own $key: card " . ($card['dune'] !== '' ? $card['dune'] : 'none') . ', meta ' .
        ($g['err'] !== '' ? "failed ({$g['err']})" : 'ok') . ', imdb ' . ($card['imdb'] !== '' ? $card['imdb'] : 'none'));
    return $key;
}

// ENTER on tile $t of card $dune of the Dune by its pair (links.php): the row «На диске» (its «Коллекция» and the tab
// "TV" too, mel_disk_enter) and the row "Continue" (mel_cp_enter). The series of the pair (mel_oc_pair_meta): its own
// card by_dune; not found on the server (another title, no meta) - the window of it, OK the card of the Dune
// (mel_oc_pair_ask); its meta failed - the own card with no meta (the tile of the retry, as before 17.12.2026). A movie,
// a pair of no id: mel_oc_enter of $t, by_dune.
/**
 * @param MelCatTile $t
 * @param string $lang
 * @param string $dune
 * @return MelAction
 */
function mel_oc_pair_enter($t, $lang, $dune)
{
    $r = mel_oc_pair_meta($t, $dune);
    if (!$r)
        return mel_oc_enter($t, $lang, $dune, null, true);
    if (mel_oc_pair_none($r['why']))
        return mel_oc_pair_ask($dune, true);
    return mel_oc_enter($r['tile'], $lang, $dune, $r['g'], true);
}

// The series of tile $t of card $dune of the Dune by its pair (links.php), not of an IMDb the parts of an anthology
// share (Monster: tt13207736 of all four, its meta of the last part; owner 17.12.2026): the meta by the TMDB of the
// pair (mel_cm_get takes only one of that TMDB, mel_cm_same), with none by its IMDb - taken then of the year of the
// library alone (mel_oc_pair_year). No reply of the server (net, timeout, rate, server; owner 17.12.2026, decision 8):
// asked again once. The tile of the card: $t when of the TMDB of that meta and named, else the tile of the meta ($t may
// be of the meta of another part); its IMDb that of the meta (one the meta by the TMDB of the pair gives is its own:
// the releases by it, the pair takes it, mel_pg_link_meta), none - the releases by the TMDB (mel_rel_id). Another title
// (other, year) - the seasons of a meta dropped from the pair (mel_pg_link_unmeta); another title or none (meta null,
// 404; not a failure of the net) - the pair asked again of the Dune (mel_pg_link_recheck). -> null: not a series of a
// pair of an id (a movie, a pair of none); else array(tile: of the card, of the meta or with none of the ids of the
// pair (the name of $t when of that TMDB or of none, else of the card of the Dune, mel_oc_dune_named; the IMDb of the
// pair, as before 17.12.2026, when not known of another TMDB, mel_oc_pair_imdb_ok); g: the meta as mel_cm_get gives it;
// why: '' taken, else why none - not found on the server (mel_oc_pair_none) or a failure; late: a request of them of no
// reply in time, mel_err_no_reply - the caller asks no more of the limit of handle_user_input, review 18.12.2026, R3).
/**
 * @param MelCatTile $t
 * @param string $dune
 * @return array{tile: MelCatTile, g: array{err: string, meta: MelCardMeta|null}, why: string, late: bool}|null
 */
function mel_oc_pair_meta($t, $dune)
{
    $links = mel_pg_links();
    $imdb = isset($links[$dune]['imdb']) ? $links[$dune]['imdb'] : '';
    $tmdb = isset($links[$dune]['tmdbtv']) ? $links[$dune]['tmdbtv'] : '';
    unset($links);
    $q = mel_oc_id_tile('series', $tmdb !== '' ? "tmdb:$tmdb" : $imdb);
    if ($t['type'] !== 'series' || !$q || mel_cm_id($q) === '')
        return null;
    $id = mel_cm_id($q);
    $g = mel_cm_get($q);
    $late = mel_err_no_reply($g['err']);
    if (in_array($g['err'], array('net', 'timeout', 'rate', 'server'), true))
    {
        mel_log("card: own of the Dune $dune by $id: no meta ({$g['err']}), asked again");
        $g = mel_cm_get($q);
        $late = $late || mel_err_no_reply($g['err']);
    }
    $m = $g['meta'];
    if (!$m || !$m['tile'] || ($tmdb === '' && !mel_oc_pair_year($dune, $m)))
    {
        $why = !$m ? $g['err'] : (!$m['tile'] ? 'tile' : 'year');
        $none = mel_oc_pair_none($why);
        mel_log("card: own of the Dune $dune by $id: no meta of it ($why) -> " . ($none ? 'the card of the Dune' :
            'the own card with no meta'));
        if ($why === 'other' || $why === 'year')
            mel_pg_link_unmeta($dune);
        if (in_array($why, array('other', 'year', 'bad', 'notfound'), true))
            mel_pg_link_recheck($dune);
        $own = $t['_tmdbId'] === '' || $t['_tmdbId'] === $tmdb || $tmdb === '';
        $tile = $own ? $t : $q;
        $tile['type'] = 'series';
        $tile['imdb_id'] = $tmdb === '' || ($own && mel_oc_pair_imdb_ok($imdb, $tmdb, 'series') !== false) ? $imdb : '';
        $tile['_tmdbId'] = $tmdb !== '' ? $tmdb : $tile['_tmdbId'];
        if ($tile['name'] === '')
            $tile = mel_oc_dune_named($tile, $dune);
        return array('tile' => $tile, 'g' => array('err' => $why, 'meta' => null), 'why' => $why, 'late' => $late);
    }
    $tile = $t['_tmdbId'] === $m['tile']['_tmdbId'] && $t['name'] !== '' ? $t : $m['tile'];
    $tile['type'] = 'series';
    $tile['imdb_id'] = $m['imdb'];
    if ($imdb !== '' && $m['imdb'] !== $imdb)
        mel_log("card: own of the Dune $dune: $imdb of the pair not of tmdb:{$tile['_tmdbId']} - " .
            ($m['imdb'] !== '' ? "{$m['imdb']} of its meta" : 'the releases by the TMDB'));
    return array('tile' => $tile, 'g' => array('err' => '', 'meta' => $m), 'why' => '', 'late' => $late);
}

// IMDb $imdb of a pair of a title of type $type of TMDB $tmdb ('' none) taken (review 18.12.2026, R1: the releases and
// "Смотреть" by it, as before 17.12.2026; mel_oc_pair_meta, mel_movie_pair): one the meta by that TMDB had not is dropped
// of the pair already (imdb_no, mel_pg_link_meta), one not asked by it yet (the bug of 0.83.0: the IMDb of an anthology)
// - not when a tile of it known with no request is of another TMDB. The tile known: of that IMDb (mel_cpm_mem_noread:
// the meta or a row in memory; cp_meta.json, mel_cpm_tile; the card of it in memory, mel_oc_title), else of that TMDB
// with that IMDb (kept under "<type>:tmdb:<id>": opened by the pair, mel_cpm_of_card). -> false: not taken (no IMDb, its
// tile of another TMDB); null: taken, no tile known; else taken, the tile known (of that TMDB or of none).
/**
 * @param string $imdb
 * @param string $tmdb
 * @param string $type
 * @return MelCatTile|false|null
 */
function mel_oc_pair_imdb_ok($imdb, $tmdb, $type)
{
    if ($imdb === '')
        return false;
    foreach (array(array($imdb, ''), array('', $tmdb)) as $ids)
    {
        list($i, $tm) = $ids;
        if ($i === '' && $tm === '')
            continue;
        $k = mel_cpm_mem_noread($type, $i, $tm);
        if (!$k)
            $k = mel_cpm_tile($type, $i, $tm);
        $c = $k ? null : mel_oc_title("$type:" . ($i !== '' ? $i : "tmdb:$tm"));
        if ($c)
            $k = $c['tile'];
        if ($k && $i !== '')
            return $tmdb === '' || $k['_tmdbId'] === '' || $k['_tmdbId'] === $tmdb ? $k : false;
        if ($k && $k['imdb_id'] === $imdb)
            return $k;
    }
    return null;
}

// Tile $tile of no name of card $dune of the Dune (mel_oc_pair_meta with no meta; review 18.12.2026, R5) with the name
// and the poster of that card: of the library (a title of folder_movies, mel_lib_shown; mel_disk_lib_tile), else of its
// latest record of the history (mel_cp_rec, as mel_cp_tile); none - as it is.
/**
 * @param MelCatTile $tile
 * @param string $dune
 * @return MelCatTile
 */
function mel_oc_dune_named($tile, $dune)
{
    $show = mel_lib_shown();
    $d = isset($show[$dune]) && mel_one_line($show[$dune]['title']) !== '' ? mel_disk_lib_tile($dune, 'series') : null;
    if ($d)
        return array_merge($tile, array('name' => $d['name'], 'poster' => $d['poster']));
    $w = mel_cp_rec($dune);
    if ($w && isset($w->title) && mel_one_line($w->title) !== '')
        $tile = array_merge($tile, array('name' => $w->title, 'poster' => isset($w->icon) ? $w->icon : ''));
    return $tile;
}

// Why $why of mel_oc_pair_meta is the series not found on the server: another title (other, year) or no meta of it
// (bad: meta null, notfound: 404, tile: no name) - no retry, the window of mel_oc_pair_ask. Else (net, timeout, rate,
// server, big, http): a failure, the own card with no meta.
/**
 * @param string $why
 * @return bool
 */
function mel_oc_pair_none($why)
{
    return in_array($why, array('other', 'year', 'bad', 'notfound', 'tile'), true);
}

// Why $why of a request (mel_cm_get) is no reply in time: a timeout or no connection (net).
/**
 * @param string $why
 * @return bool
 */
function mel_err_no_reply($why)
{
    return $why === 'timeout' || $why === 'net';
}

// The window of a series of card $dune of the Dune by its pair not found on the server (mel_oc_pair_none; owner
// 17.12.2026: the card of the Dune with no word is not clear): "Melange не нашёл этот сериал на сервере" and what comes
// - $open: the card of the Dune opens (OK: mel_card_open); else its card is under (the supplier, mel_sup_card: OK
// closes). The files on the disk told only when the library has those of $dune (not a title of "Continue" not of it, nor
// a card of the Dune of the supplier online). RETURN only closes.
/**
 * @param string $dune
 * @param bool $open
 * @return MelAction
 */
function mel_oc_pair_ask($dune, $open)
{
    $lang = mel_catv_lang();
    mel_lib_index();
    $text = ($open ? 'card_pair_none_open' : 'card_pair_none_here') . (mel_lib_has($dune, 'series') ? '' : '_bare');
    return mel_ask(mel_tr($lang, 'card_pair_none'), array(mel_tr($lang, $text)),
        'k_icon_info', '', array(mel_btn(mel_tr($lang, 'ok'), 'k_icon_check', $open ? mel_card_open($dune) : null)));
}

// Meta $m asked by the IMDb of the pair of card $dune of the Dune (it has no TMDB) is of the year of that title of the
// library (the first of folder_movies, mel_lib_shown) one off at most (MEL_CARD_YEAR_DIFF, as mel_card_pick). A year
// not known (a title not of the library: of the row "Continue"; none in the meta) - taken.
/**
 * @param string $dune
 * @param MelCardMeta $m
 * @return bool
 */
function mel_oc_pair_year($dune, $m)
{
    $show = mel_lib_shown();
    list($y) = mel_lib_years(isset($show[$dune]) ? $show[$dune]['years'] : '');
    $my = intval($m['tile'] && $m['tile']['year'] !== '' ? $m['tile']['year'] : substr($m['released'], 0, 4));
    return $y <= 0 || $my <= 0 || abs($y - $my) <= MEL_CARD_YEAR_DIFF;
}

// The screen "card:<key>" of the own card of key $key, its caption $caption: plugin_open_folder (mel_oc_enter,
// mel_dl_card_open); before it, the episodes stopped in their credits and not marked yet (left the player to the main
// screen of the Dune) marked watched (mel_cw_take), then the main screens of the catalog anew too (mel_catv_after_player:
// the row "Continue" and the badges after Back), as card_finish.
/**
 * @param string $key
 * @param string $caption
 * @return MelAction
 */
function mel_oc_open_act($key, $caption)
{
    $a = array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => "card:$key",
            PluginOpenFolderActionData::caption => $caption));
    $ids = mel_cw_take();
    return $ids ? mel_pg_mark_act($ids, array(), true, mel_catv_after_player($a)) : $a;
}

// The tile of a card with what the header needs: a tile not of a row of the catalog (of the
// works of a person: id, name, poster, year) has no rating, genres, length or logo. What it lacks
// is taken of the tile of the card of this title in memory first (mel_oc_title; opened before, from a row of the
// catalog too: its rating of Kinopoisk and votes), then of the tile of the meta (since 13.11.2026 the
// server puts the fields of Kino API there too, kpRating, kpVotes, kpId, the age in
// app_extras.certifications.RU, mel_cat_tile; only if Kino API answered in time); still no rating:
// the fallback, that of Kinopoisk of the card of the Dune $c (mel_card_id), not known of its cache:
// asked now (mel_card_kp) with no card in memory. The ids stay those of the tile, so do its fields not empty.
/**
 * @param MelCatTile $tile
 * @param MelCardMeta|null $meta
 * @param array{id: string, none: bool, kp: string|null} $c
 * @return MelCatTile
 */
function mel_oc_fill($tile, $meta, $c)
{
    static $keys = array('year', 'imdbRating', 'description', 'genres', 'poster', 'background', 'country', 'runtime', 'age',
        'cast', 'englishTitle', 'kpRating', 'kpVotes', 'kpId', 'logo', 'logoLang');
    $old = mel_oc_title($tile['type'] . ':' . mel_cm_id($tile));
    $was = $old ? $old['tile'] : null;
    foreach (array($was, $meta ? $meta['tile'] : null) as $m)
    {
        foreach ($m ? $keys : array() as $k)
        {
            if (($tile[$k] === '' || $tile[$k] === array() || $tile[$k] === 0) && $m[$k] !== '' && $m[$k] !== array())
                $tile[$k] = $m[$k];
        }
    }
    if ($tile['kpRating'] === '' && $c['id'] !== '')
    {
        if ($c['kp'] !== null)
            $tile['kpRating'] = $c['kp'];
        else if (!$was)
            $tile['kpRating'] = mel_card_kp($tile, $c['id']);
    }
    return $tile;
}

// A card of $tile: the IMDb of the tile or of the meta; no card of the Dune ($dune ''): the old
// local one if there is one; the rows of posters $posters (mel_cm_posters).
/**
 * @param MelCatTile $tile
 * @param MelCardMeta|null $meta
 * @param string $dune
 * @param string $lang
 * @param MelCmPosters $posters
 * @return MelOcCard
 */
function mel_oc_make($tile, $meta, $dune, $lang, $posters)
{
    $imdb = $tile['imdb_id'] !== '' ? $tile['imdb_id'] : ($meta ? $meta['imdb'] : '');
    $tile['imdb_id'] = $imdb;
    if ($dune === '')
        $dune = mel_card_local_find($tile);
    return array('tile' => $tile, 'meta' => $meta, 'imdb' => $imdb, 'dune' => $dune, 'lang' => $lang,
        'ui' => mel_catv_ui_lang(), 'pos' => array('z' => 'btn', 'b' => 0, 'p' => 0, 's' => -1, 'e' => 0, 'r' => array()),
        'n' => $meta ? mel_cm_eps_count($meta) : 0, 'posters' => $posters);
}

// The card $key of $tile with meta $meta (or null), the card of the Dune $c (mel_card_id), $lang
// of play_action: the tile filled (mel_oc_fill), the rows of posters asked (mel_cm_posters: all of them
// on r24, else those in memory, the rest by the timer of the screen), made (mel_oc_make) and kept
// (mel_oc_keep). A series with a card of the Dune: its episodes of the meta to the pair (mel_pg_link_meta).
/**
 * @param string $key
 * @param MelCatTile $tile
 * @param MelCardMeta|null $meta
 * @param array{id: string, none: bool, kp: string|null} $c
 * @param string $lang
 * @return MelOcCard
 */
function mel_oc_build($key, $tile, $meta, $c, $lang)
{
    $card = mel_oc_make(mel_oc_fill($tile, $meta, $c), $meta, $c['id'], $lang,
        mel_cm_posters($key, $tile, $meta, mel_fw_r() < MEL_FW_TIMER_R));
    mel_oc_keep($key, $card);
    if ($meta && $c['id'] !== '' && $tile['type'] === 'series')
        mel_pg_link_meta($c['id'], $meta);
    return MelOc::$cards[$key];
}

// Card $card kept under key $key of its screen, the key noted (mel_oc_key_mark); by_dune of the key alone (a key of the
// pair of a card of the Dune, mel_oc_key_dune: set; else none).
/**
 * @param string $key
 * @param MelOcCard $card
 * @return void
 */
function mel_oc_keep($key, $card)
{
    unset(MelOc::$cards[$key], $card['by_dune']);
    if (mel_oc_key_dune($key) !== '')
        $card['by_dune'] = true;
    MelOc::$cards[$key] = $card;
    mel_oc_key_mark($key);
    // The card just kept stays, however many episodes it has.
    while (count(MelOc::$cards) > 1 && (count(MelOc::$cards) > MEL_OC_KEEP || mel_oc_eps_sum() > MEL_CM_KEEP_EPS))
        array_shift(MelOc::$cards);
}

// The episodes of the cards in memory, those of a title with several screens once.
/**
 * @return int
 */
function mel_oc_eps_sum()
{
    $n = array();
    foreach (MelOc::$cards as $key => $c)
    {
        $b = mel_oc_base($key);
        $n[$b] = isset($n[$b]) ? max($n[$b], $c['n']) : $c['n'];
    }
    return intval(array_sum($n));
}

// The card of the screen of key $key ("<type>:<id>", ":s<hex>" after it of a screen not the first of its title,
// mel_oc_new_key) from memory; none there (php_server restarted): made from the meta of the id anew (its tile, the
// rating of Kinopoisk of the card of the Dune), kept under the same key (so noted, mel_oc_keep), the keys of the first
// screens of the title noted with it (mel_oc_key_mark: "<type>:<id>" and, of a key of a pair, the key without
// ":s<hex>", "<type>:<id>:d<movie_id>"): those screens may be in the stack too. null: a bad key, no meta - the keys of the
// title noted as seen when the meta failed (not "notfound": its screen may still be in the stack); a key of no title or
// a "notfound" reply notes nothing. A key of a screen opened by the pair
// of a card of the Dune (mel_oc_key_dune): by that pair (mel_oc_pair_meta: the tile, the IMDb of the card as at its
// ENTER), by_dune; the series not taken by it now, or another title of it now (the pair changed since: neither its id
// nor its TMDB that of the key - a key of the TMDB of a card opened with no meta, its meta of an IMDb now, is of the same
// title) - none.
/**
 * @param string $key
 * @return MelOcCard|null
 */
function mel_oc_get($key)
{
    if (isset(MelOc::$cards[$key]))
        return MelOc::$cards[$key];
    $base = mel_oc_base($key);
    if (!preg_match(MEL_OC_KEY_RE, $base, $m))
        return null;
    $t = mel_oc_id_tile($m[1], $m[2]);
    $dune = mel_oc_key_dune($key);
    $p = $t && $dune !== '' ? mel_oc_pair_meta($t, $dune) : null;
    $why = '';
    if ($p)
    {
        $why = $p['why'];
        $card = $why === '' && (mel_cm_id($p['tile']) === $m[2] || "tmdb:{$p['tile']['_tmdbId']}" === $m[2]) ?
            mel_oc_build($key, $p['tile'], $p['g']['meta'], mel_card_id_known($dune), mel_catv_lang()) : null;
    }
    else
    {
        $r = $t ? mel_oc_of_meta($key, $t, $dune) : null;
        $card = $r ? $r['card'] : null;
        $why = $r ? $r['err'] : '';
    }
    if (!$card)
    {
        mel_log("card: own $key not in memory, no meta: outdated");
        // The screen is in the stack still: the meta failed (not a "not found" reply) - the keys of the title noted,
        // so the next screen of it takes a key of its own (mel_oc_new_key), as after the card made anew.
        if ($why !== '' && $why !== 'notfound')
        {
            mel_oc_key_mark($base);
            $first = strval(preg_replace('/(?:' . MEL_OC_SUF_RE . ')$/D', '', $key));
            if ($first !== $base)
                mel_oc_key_mark($first);
        }
        return null;
    }
    mel_oc_key_mark($base);
    $first = strval(preg_replace('/(?:' . MEL_OC_SUF_RE . ')$/D', '', $key));
    if ($first !== $base)
        mel_oc_key_mark($first);
    mel_log("card: own $key made anew from its meta");
    return MelOc::$cards[$key];
}

// The tile of id $id of the meta (tt..., tmdb:<n>, mel_cm_id) of type $type alone, no name; null for a wrong id.
/**
 * @param string $type
 * @param string $id
 * @return MelCatTile|null
 */
function mel_oc_id_tile($type, $id)
{
    $t = mel_cat_tile(array('id' => $id, 'name' => '-', 'type' => $type), $type);
    if ($t)
        $t['name'] = '';
    return $t;
}

// Card $key of tile $t made of its meta (mel_cm_get) with no tile of a row (a restart of php_server, a link,
// mel_dl_card_of, mel_sup_card): the tile of the meta, of the type of $t, the card of the Dune $dune when known (of
// movie_str of play_action, its rating of Kinopoisk not), else by the tile (mel_card_id), kept (mel_oc_build). -> card:
// null with no meta (or no tile in it); err: why ('' none, mel_cm_get, "tile").
/**
 * @param string $key
 * @param MelCatTile $t
 * @param string $dune
 * @return array{card: MelOcCard|null, err: string}
 */
function mel_oc_of_meta($key, $t, $dune = '')
{
    $g = mel_cm_get($t);
    if (!$g['meta'] || !$g['meta']['tile'])
        return array('card' => null, 'err' => $g['err'] !== '' ? $g['err'] : 'tile');
    $tile = $g['meta']['tile'];
    $tile['type'] = $t['type'];
    $c = $dune !== '' ? mel_card_id_known($dune) : mel_card_id($tile);
    return array('card' => mel_oc_build($key, $tile, $g['meta'], $c, mel_catv_lang()), 'err' => '');
}

// --- Texts.

// A country of the meta in the language of the screen; one not known in Russian as it is.
/**
 * @param string $c
 * @param string $lang
 * @return string
 */
function mel_oc_country($c, $lang)
{
    $n = mel_catv_country($c, $lang);
    return $n !== '' ? $n : $c;
}

// The countries of the card: of the meta, else the one of the tile.
/**
 * @param MelOcCard $c
 * @return list<string>
 */
function mel_oc_countries($c)
{
    $list = $c['meta'] ? $c['meta']['countries'] : array();
    if (!$list && $c['tile']['country'] !== '')
        $list = array($c['tile']['country']);
    $out = array();
    foreach ($list as $x)
        $out[] = mel_clean(mel_oc_country($x, $c['ui']));
    return $out;
}

// "Y-m-d" -> "16 ноября 2001" ($year false: "16 ноября"; $short: "16 ноя 2001"); '' for none.
/**
 * @param string $d
 * @param string $lang
 * @param bool $short
 * @param bool $year
 * @return string
 */
function mel_oc_day($d, $lang, $short = false, $year = true)
{
    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $d, $x))
        return '';
    $months = explode(',', mel_tr($lang, $short ? 'card_months_short' : 'card_months'));
    $mon = isset($months[intval($x[2]) - 1]) ? $months[intval($x[2]) - 1] : $x[2];
    return intval($x[3]) . " $mon" . ($year ? " $x[1]" : '');
}

// "Y-m-d" -> "16 ноября 2001"; a day after today (UTC): "Выходит 14.11.2026"; '' for none.
/**
 * @param string $d
 * @param string $lang
 * @return string
 */
function mel_oc_date($d, $lang)
{
    if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $d, $x) && $d > gmdate('Y-m-d'))
        return str_replace('{d}', "$x[3].$x[2].$x[1]", mel_tr($lang, 'card_coming'));
    return mel_oc_day($d, $lang);
}

// --- Layout.

// "Смотреть" of card $c: with an IMDb, else of its meta loaded (an IMDb may be in one not loaded: "Повторить" first),
// the releases by its TMDB (a card of no IMDb has one, mel_cm_id; mel_rel_id, owner 20.11.2026).
/**
 * @param MelOcCard $c
 * @return bool
 */
function mel_oc_can_watch($c)
{
    return $c['imdb'] !== '' || $c['meta'] !== null;
}

// The buttons: "Watch" with an IMDb or the meta (mel_oc_can_watch) or a copy on the disk of a movie ($lib), "Trailer" with one (card_trailer.php), "♡ В избранное" / "✓ В избранном" ("Мой список" of the code) (the
// list now, mel_ml_in); list of array(kind, text, icon: its icon of the kit: k_icon_play, of an episode not out yet k_icon_clock, of
// the trailer k_icon_film; of the list its icon k_icon_heart - not in it, ENTER adds it - or k_icon_heart-filled - in it, ENTER
// takes it out, and in, the list now - mel_oc_list - mel_oc_kit_btns). "Dune card" is in MENU
// (mel_oc_dune_items), owner 15.11.2026.
// A movie begun ($begun: its line of the history not watched, mel_oc_hist_badge) - "Continue" (c6 movie).
// A series: "Continue SxEy" (a record in the history) or "Watch SxEy" of the episode to offer $ep;
// one not out yet - "SxEy · выйдет 16.11" (kind soon: ENTER to it in the row); one with a file among the episodes on
// the disk $lib_eps (mel_oc_lib) is out ("Watch": its file).
/**
 * @param MelOcCard $c
 * @param MelOcEp|null $ep
 * @param bool $lib
 * @param bool $begun
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @return list<array{kind: string, text: string, icon: string, in?: bool}>
 */
function mel_oc_buttons($c, $ep, $lib = false, $begun = false, $lib_eps = array())
{
    $b = array();
    $ui = $c['ui'];
    $can = mel_oc_can_watch($c) || ($lib && !$ep);
    if ($can && !$ep)
        $b[] = array('kind' => 'watch', 'text' => mel_tr($ui, $begun ? 'card_continue_movie' : 'card_watch'),
            'icon' => 'k_icon_play');
    else if ($can)
    {
        $name = mel_se($ep['s'] >= 0 ? $ep['s'] : $ep['q'], $ep['e']);
        $x = mel_oc_ep($c, $ep['s'], $ep['e']);
        if ($x && $x['soon'] && !isset($lib_eps[mel_lib_se($x['s'], $x['e'])]))
        {
            $d = $x['date'] !== '' ? substr($x['date'], 8, 2) . '.' . substr($x['date'], 5, 2) : '';
            $b[] = array('kind' => 'soon', 'text' => str_replace('{d}', $d, mel_tr($ui, $d !== '' ? 'card_btn_soon' :
                'card_btn_not_out', $name)), 'icon' => 'k_icon_clock');
        }
        else
            $b[] = array('kind' => 'watch', 'text' => mel_tr($ui, in_array($ep['kind'], array('record', 'next', 'same'),
                true) ? 'card_continue' : 'card_watch_ep', $name), 'icon' => 'k_icon_play');
    }
    if (mel_ct_has($c))
        $b[] = array('kind' => 'trailer', 'text' => mel_tr($ui, 'card_trailer'), 'icon' => 'k_icon_film');
    if (mel_ml_key($c['tile']) !== '')
    {
        $in = mel_ml_in($c['tile'], $c['dune']) !== '';
        $b[] = array('kind' => 'list', 'text' => mel_tr($ui, $in ? 'ml_in' : 'ml_add_btn'),
            'icon' => $in ? 'k_icon_heart-filled' : 'k_icon_heart', 'in' => $in);
    }
    return $b;
}

// The card laid out: its kind, buttons, the page that scrolls (scroll, mel_oc_stops: its stops, the window at each,
// its height), the shift of the coordinates of "down" (off), the zones of
// the focus in the order of UP and DOWN, the rows by their stops and their strips (mel_oc_stack:
// the rows of posters of mel_oc_poster_rows, then the cast of mel_oc_people, "c"; a movie: the
// first of them under the buttons), what the first screen alone shows (what the keys need,
// MelOcNav), the components of "About" under the rows (the rows over them by the place,
// mel_oc_window). The first screen alone a page of the kit (kit: what mel_oc_movie_kit, mel_oc_series_kit read once a
// request), built once (mel_oc_kit_page_once: its place c1, where the rows of "down" start, mel_oc_kit_row_y) at the
// place of the screen of sel_state $raw (mel_oc_place; null: that of the card) - drawn so (page, mel_oc_first): its
// button lit, of a series the line of its seasons, the row of its episodes and the head of the episode in focus by it.
// A series: the history read once (mel_oc_pick): the episode to offer and the progress of the episodes; the line of
// its seasons (tabs, mel_oc_seasons_line: the columns 1-12; none of no season) and their numbers by the tabs
// (seasons), the row of the episodes; without the meta the tile of the retry, a cell of that row (mel_oc_retry_on).
/**
 * @param MelOcCard $c
 * @param mixed $raw
 * @return MelOcLayout
 */
function mel_oc_layout($c, $raw = null)
{
    $series = $c['tile']['type'] === 'series';
    list($list, $cast, $posters) = mel_oc_strip_list($c);
    $about = mel_oc_about($c);
    $st = mel_oc_stack($list, $about);
    $rows = $st['rows'];
    $strips = $st['strips'];
    $down = $about !== null;
    $ep = null;
    $prog = array();
    $ol = mel_oc_lib($c);
    if ($series)
        list($ep, $prog) = mel_oc_pick($c, $ol['fix'], $ol['hid'], $ol['lib_eps']);
    $hb = $series ? null : mel_oc_hist_badge($c, $ol['lib'], $ol['hid']);
    $btns = mel_oc_buttons($c, $ep, (bool) $ol['lib'], $hb && !$hb['watched'] && $hb['pos'] > 0, $ol['lib_eps']);
    $kit = $series ? mel_oc_series_kit($c, $down || $cast || $posters) : mel_oc_movie_kit($c, $ol, $hb, $rows,
        $down || $posters);
    $tabs = null;
    $seasons = array();
    $m = $c['meta'];
    if ($series && $m && $m['seasons'])
    {
        $seasons = array_keys($m['seasons']);
        $tabs = mel_oc_seasons_line($c, $seasons, $ol['lib_eps'], mel_oc_row_w());
    }
    // One season: a line of text, no focus on it (c6 series_unaired: «Сезон 1 · 7 серий»). The tile of the retry: in
    // the zone of the row. DOWN with a stop below the first screen (mel_oc_stops: one a strip, "About" with none).
    $zones = array('btn');
    if (count($seasons) > 1)
        $zones[] = 'pill';
    if ($seasons || ($series && mel_oc_retry_on($c)))
        $zones[] = 'row';
    if ($strips || $about)
        $zones[] = 'down';
    // The page built once, at the place of the screen, and drawn so (mel_oc_first). Where the first screen of the kit
    // ends (the bottom of its place c1, the line row at least - of a series the line bottom, its row of the episodes
    // the last of its first screen; mel_oc_kit_row_y): of a movie the top of the strip of its first row, moved there;
    // of a series, and of "About" with no rows, the top of "down", the line bottom at least: none of it seen on the
    // first screen.
    $in = array('btns' => $btns, 'kit' => $kit, 'tabs' => $tabs, 'seasons' => $seasons, 'prog' => $prog,
        'lib_eps' => $ol['lib_eps'], 'lib_cur' => $ol['lib_cur']);
    $pg = mel_oc_kit_page_once($c, $in, mel_oc_place($c, array('btns' => $btns, 'zones' => $zones, 'rows' => $rows,
        'strips' => $strips, 'ep' => $ep, 'prog' => $prog), $raw));
    // Of "About" alone the top of its head, as of a row (the clip of the first screen over the box of its line).
    $y = $strips ? $st['at'][$rows[1]]['y'] : ($st['about'] ? $st['about']['head'] : 0);
    $off = $strips && !$series ? mel_oc_kit_row_y($pg) - $st['at'][$rows[1]]['sy'] :
        max(mel_oc_kit_row_y($pg), MEL_K_GRID_BOTTOM) - $y;
    return array('kind' => $series ? 'series' : 'movie', 'btns' => $btns,
        'scroll' => mel_oc_stops($st, $off), 'off' => $off,
        'zones' => $zones, 'tabs' => $tabs, 'seasons' => $seasons, 'ep' => $ep, 'prog' => $prog, 'rows' => $rows,
        'meta' => $m !== null,
        'strips' => $strips, 'kit' => $kit, 'page' => $pg['defs'], 'about' => $about, 'gaps' => $st['gaps'], 'lib' => $ol['lib'],
        'hid' => $ol['hid'], 'lib_eps' => $ol['lib_eps'], 'lib_y' => $ol['lib_y'], 'lib_cur' => $ol['lib_cur']);
}

// The strips of the rows of card $c for mel_oc_stack - its rows of posters (mel_oc_poster_rows), then its cast (c,
// mel_oc_people) -, whether it has the cast and rows of posters: array(the strips, cast, posters).
/**
 * @param MelOcCard $c
 * @return array{list<MelKitStrip>, bool, bool}
 */
function mel_oc_strip_list($c)
{
    list($people, $nc) = mel_oc_people($c);
    $list = array();
    $posters = mel_oc_poster_rows($c);
    foreach ($posters as $id => $r)
    {
        $s = mel_oc_row_strip($id, count($r['tiles']), $r['nc'], 'poster');
        // The stubs: a window of them, as many as it shows.
        $list[] = $id === 'w' ? mel_oc_row_strip($id, $s['vis'], 0, 'poster') : $s;
    }
    if ($people)
        $list[] = mel_oc_row_strip('c', count($people), $nc, 'person');
    return array($list, count($people) > 0, count($posters) > 0);
}

// The line of the history of the movie of card $c, of copies on the disk $lib of card of history $hid (mel_oc_lib): the
// badge of its card of history (mel_cp_badge) - by $hid with a copy (the file plays), else by the card of the Dune
// when "Watch" plays; not begun or none: null.
/**
 * @param MelOcCard $c
 * @param list<MelLibCopy> $lib
 * @param string $hid
 * @return MelPgBadge|null
 */
function mel_oc_hist_badge($c, $lib, $hid)
{
    $h = $lib ? $hid : ($c['dune'] !== '' && mel_oc_can_watch($c) ? $c['dune'] : '');
    $b = $h !== '' ? mel_cp_badge($h, 'movie') : null;
    return $b ? $b : null;
}

// The background of card $c of layout $l at place $pos, the children of the panel "bg" under all (mel_oc_tile_bg): of
// its title, at the stop of a row of posters of the poster in focus (mel_oc_ri_tile; its head over the row,
// mel_oc_tile_head - the first screen of its card: owner 19.12.2026). Elsewhere in DOWN (the cast, "About", the stubs)
// none, the window black.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return list<MelGcComp>
 */
function mel_oc_bg($c, $l, $pos)
{
    return mel_oc_tile_bg($pos['z'] === 'down' ? mel_oc_ri_tile($c, $l, $pos) : $c['tile']);
}

// The background of the first screen of the own card of tile $t (null: none): the card background of the server with
// the logo baked in (mel_catv_card), card0 while it loads, when it fails and with no fanart (the title with no logo is
// on the page of the first screen, mel_oc_kit_page, or of the head). A picture of the panel with no layer over it, not
// the background of the window: rows moving over a picture with any layer above it are jerky (hrow 0.5.0); over the
// picture alone, changed in the call of the step, as smooth as over black (similar_bg_probe B1, B5).
/**
 * @param MelCatTile|null $t
 * @return list<MelGcComp>
 */
function mel_oc_tile_bg($t)
{
    if (!$t)
        return array();
    $card = mel_catv_card($t, true);
    $img = mel_gc_image(mel_gc_at(1920, 1080, 0, 0), $card['bg']);
    $img[GComponentDef::specific_def][GCompImageDef::not_loaded_url] = $card['nl'];
    $img[GComponentDef::specific_def][GCompImageDef::load_failed_url] = $card['nl'];
    return array($img);
}

// A layer of the frame of a window (no layout: the whole screen), the panel $id of components $kids: the background
// under all (mel_oc_tile_bg) and what the first screen alone shows over the window - of the own card (mel_oc_window)
// and of the page of a person (mel_pp_window).
/**
 * @param string $id
 * @param list<MelGcComp> $kids
 * @return MelGcComp
 */
function mel_oc_layer($id, $kids)
{
    return mel_gc_panel($id, mel_gc_at(1920, 1080, 0, 0), $kids);
}

// --- The place of the focus.

// A place on the card, MelOcPos, in MelOc::$cards and as sel_state alike: z the zone ("btn" the
// buttons, "pill" the tabs of the seasons, "row" the episodes, "down" the page below them), b the
// button (kept in every zone: UP comes back to it), p the stop of the page (0 but in "down"), s
// and e the season and the episode of the row of a series (s -1 for none, not in sel_state; 0 the specials), r the
// item of each row by its id (MEL_OC_ROW_IDS; kept in every zone: a row comes back to it, LEFT and
// RIGHT at its stop; kept for a row the layout has not now too). A new zone or field is one more
// line in mel_oc_pos and mel_oc_next. In sel_state also rs: the signature of the rows of layout $l by their
// stops (their ids and lengths, then the meta flag: "s12,c20|m"; mel_oc_rs; mel_oc_stop_of; mel_oc_input: a screen of
// other rows or with no meta is drawn anew). Not in sel_state: o, the cell at
// the left slot of each strip as drawn (by its id; the row of the episodes "ep" by its season; mel_oc_offs) - of the
// card in memory (none: the card made anew, mel_oc_off_sure).
/**
 * @param MelOcPos $pos
 * @param MelOcNav|MelOcLayout $l
 * @return string
 */
function mel_oc_state($pos, $l)
{
    $j = array('z' => $pos['z'], 'b' => $pos['b'], 'p' => $pos['p'], 'rs' => mel_oc_rs($l));
    if ($pos['s'] >= 0)
        $j += array('s' => $pos['s'], 'e' => $pos['e']);
    // An object even with no rows: {} as the card has them.
    $j['r'] = (object) $pos['r'];
    return json_encode($j);
}

// The signature of layout $l in sel_state (rs): each row by its stop with its length ("s12,c20"; "s" of 12 posters,
// "c" of 20 people, the stubs "w" their window), then "|m" if the layout has the meta (a series without cast and rows:
// '' without the meta, '|m' with it). Another signature: the screen is drawn anew (mel_oc_input).
/**
 * @param MelOcNav|MelOcLayout $l
 * @return string
 */
function mel_oc_rs($l)
{
    $rows = array();
    foreach ($l['rows'] as $id)
        $rows[] = $id . (isset($l['strips'][$id]) ? $l['strips'][$id]['n'] : 0);
    return implode(',', $rows) . ($l['meta'] ? '|m' : '');
}

// The ids of the rows of signature $rs (mel_oc_rs): "s12,c20|m" -> array('s', 'c').
/**
 * @param string $rs
 * @return list<string>
 */
function mel_oc_rs_ids($rs)
{
    $parts = explode('|', $rs);
    $out = array();
    foreach (explode(',', $parts[0]) as $x)
    {
        if ($x !== '')
            $out[] = strval(preg_replace('/[0-9]+$/D', '', $x));
    }
    return $out;
}

// The button lit at place $pos: the one of the focus in the zones of the buttons and of the page
// below (dark there), none in the zones of the series; -1 for none.
/**
 * @param MelOcPos $pos
 * @return int
 */
function mel_oc_btn_lit($pos)
{
    return $pos['z'] === 'btn' || $pos['z'] === 'down' ? $pos['b'] : -1;
}

// sel_state of the shell -> the place, each field checked alone: one missing or of a wrong type
// is that of the last place of the card, a number out of the card is clamped (one button less
// keeps the stop), a zone the card has not: the buttons. {"b", "p"} of before the zone: the zone of
// its stop. A season not of the card: that of the episode to offer, else the first; an episode
// not of the season: mel_oc_def_e. r: each row of MEL_OC_ROW_IDS as a field (one not in r or of a
// wrong type: that of the last place, else 0), clamped to its strip if the layout has it, else
// kept (its row did not come now: its place for when it does), 0 at least; others dropped; in the
// order of MEL_OC_ROW_IDS. p of a sel_state with rs: of the same place now (mel_oc_stop_of). A
// sel_state of before r:
// its k the person of the cast (2.0, stage 2); of before k (0 was not in it then) that of the last
// place, 0 as the card was made anew after the restart of php_server.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param mixed $raw
 * @return MelOcPos
 */
function mel_oc_pos($c, $l, $raw)
{
    $pos = mel_oc_place($c, $l, $raw);
    $pos['p'] = $pos['z'] === 'down' ? max(1, min(count($l['scroll']['stops']) - 1, $pos['p'])) : 0;
    return $pos;
}

// The place of mel_oc_pos with its stop not clamped to the stops of the layout (p: what the page of the first screen
// does not show; mel_oc_layout builds it at this place before its stops).
/**
 * @param MelOcCard $c
 * @param array{btns: list<array{kind: string, text: string, icon: string, in?: bool}>, zones: list<string>, rows: array<int, string>, strips: array<string, MelKitStrip>, ep: MelOcEp|null, prog: array<string, array{float, float, bool}>} $l
 * @param mixed $raw
 * @return MelOcPos
 */
function mel_oc_place($c, $l, $raw)
{
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j))
        $j = array();
    $last = $c['pos'];
    if (isset($j['z']) && is_string($j['z']))
        $z = $j['z'];
    else if (isset($j['p']) && is_int($j['p']))
        $z = $j['p'] > 0 ? 'down' : 'btn';
    else
        $z = $last['z'];
    $b = isset($j['b']) && is_int($j['b']) ? $j['b'] : $last['b'];
    $p = isset($j['p']) && is_int($j['p']) ? $j['p'] : $last['p'];
    if (isset($j['p'], $j['rs']) && is_int($j['p']) && is_string($j['rs']))
        $p = mel_oc_stop_of(mel_oc_rs_ids($j['rs']), $l['rows'], $p);
    $s = isset($j['s']) && is_int($j['s']) ? $j['s'] : $last['s'];
    $e = isset($j['e']) && is_int($j['e']) ? $j['e'] : $last['e'];
    $src = isset($j['r']) && is_array($j['r']) ? $j['r'] : (isset($j['k']) ? array('c' => $j['k']) : array());
    $r = array();
    foreach (explode(',', MEL_OC_ROW_IDS) as $id)
    {
        $k = isset($src[$id]) && is_int($src[$id]) ? $src[$id] : (isset($last['r'][$id]) ? $last['r'][$id] : null);
        if (isset($l['strips'][$id]))
            $r[$id] = max(0, min($l['strips'][$id]['n'] - 1, intval($k)));
        else if ($k !== null)
            $r[$id] = max(0, $k);
    }
    if (!in_array($z, $l['zones'], true))
        $z = 'btn';
    if (!mel_oc_eps($c, $s))
    {
        $s = $l['ep'] && mel_oc_eps($c, $l['ep']['s']) ? $l['ep']['s'] : -1;
        // None to offer: the first season of the meta, the specials last (never first but alone).
        $ks = $s < 0 && $c['meta'] ? array_keys($c['meta']['seasons']) : array();
        if ($ks)
            $s = $ks[0];
        $e = 0;
    }
    if (mel_cm_ep_index(mel_oc_eps($c, $s), $e) < 0)
        $e = mel_oc_def_e($c, $l, $s);
    $pos = array('z' => $z, 'b' => max(0, min(count($l['btns']) - 1, $b)), 'p' => $p, 's' => $s, 'e' => $e, 'r' => $r);
    // The strips as last drawn (o of the card, mel_oc_offs).
    if (isset($last['o']))
        $pos['o'] = $last['o'];
    return $pos;
}

// Place $pos at episode $e of season $s in the row (its first stop; mel_oc_pos takes it to a place of the card).
/**
 * @param MelOcPos $pos
 * @param int $s
 * @param int $e
 * @return MelOcPos
 */
function mel_oc_pos_ep($pos, $s, $e)
{
    return array_merge($pos, array('z' => 'row', 'p' => 0, 's' => $s, 'e' => $e));
}

// The place after key $d (left, right, up, down, pgup, pgdn) from $pos; $pos itself at an edge.
// Up and down go from zone to zone in the order of the layout (the buttons, the tabs, the row, the
// page below), in "down" from stop to stop first, entering it at the first stop. Left and right:
// along the buttons; along the tabs, the season of the tab shown in the row at once at its episode
// (mel_oc_def_e); along the row; P+ and P- (pgup, pgdn) PAGE stills along the row; at the stop of
// a row (mel_oc_strip_on) along it, but the stubs.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @param string $d
 * @return MelOcPos
 */
function mel_oc_next($c, $l, $pos, $d)
{
    $n = $pos;
    $z = $pos['z'];
    if ($d === 'up' || $d === 'down')
    {
        if ($z === 'down' && ($d === 'down' || $pos['p'] > 1))
        {
            $n['p'] = $d === 'down' ? min(count($l['scroll']['stops']) - 1, $pos['p'] + 1) : $pos['p'] - 1;
            return $n;
        }
        $k = intval(array_search($z, $l['zones'], true)) + ($d === 'down' ? 1 : -1);
        if ($k < 0 || $k >= count($l['zones']))
            return $n;
        $n['z'] = $l['zones'][$k];
        $n['p'] = $n['z'] === 'down' ? 1 : 0;
        return $n;
    }
    $steps = array('left' => -1, 'right' => 1, 'pgup' => -MEL_OC_PAGE, 'pgdn' => MEL_OC_PAGE);
    if (!isset($steps[$d]))
        return $n;
    $step = $steps[$d];
    $arrow = $step === -1 || $step === 1;
    if ($z === 'btn' && $arrow)
        $n['b'] = max(0, min(count($l['btns']) - 1, $pos['b'] + $step));
    else if ($z === 'pill' && $arrow && $l['seasons'])
    {
        $k = mel_oc_season_k($l, $pos['s']);
        $s = $l['seasons'][max(0, min(count($l['seasons']) - 1, $k + $step))];
        if ($s !== $pos['s'])
        {
            $n['s'] = $s;
            $n['e'] = mel_oc_def_e($c, $l, $s);
        }
    }
    else if ($z === 'row')
    {
        $eps = mel_oc_eps($c, $pos['s']);
        if ($eps)
            $n['e'] = $eps[max(0, min(count($eps) - 1, mel_cm_ep_index($eps, $pos['e']) + $step))]['e'];
    }
    else if ($arrow && ($id = mel_oc_strip_on($l, $pos)) !== '' && $id !== 'w')
    {
        $n['r'][$id] = max(0, min($l['strips'][$id]['n'] - 1, mel_oc_row_k($l['strips'][$id], $pos) + $step));
    }
    return $n;
}

// Place $pos of card $c of layout $l as drawn: o, the cell at the left slot of each strip (mel_oc_row_off: MelKit::strip_off
// of its cell in focus from the one there before, o of the place; none - shown anew), of the row of the episodes by its
// season alone (mel_oc_row: the row of another season shown anew) - the place the card keeps in memory. A step: o of the
// place before is in the place after it (a strip stays while its ring is a cell off the edges of the window, one the
// focus is not on stays as it is).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelOcPos
 */
function mel_oc_offs($c, $l, $pos)
{
    $o = array();
    foreach ($l['strips'] as $id => $s)
        $o[$id] = mel_oc_row_off($s, $pos);
    if ($l['seasons'])
    {
        $row = mel_oc_row($c, $pos);
        $o['ep'] = array($pos['s'] => $row['off']);
    }
    $pos['o'] = $o;
    return $pos;
}

// --- The screen.

/**
 * @param MelOcCard $c
 * @param MelOcLayout $l
 * @param MelOcPos $pos
 * @return array<string, mixed>
 */
function mel_oc_window($c, $l, $pos)
{
    // No layer over the background (mel_oc_bg): card/v1 is near black below the buttons itself.
    $d = array();
    $d[] = mel_oc_layer('bg', mel_oc_bg($c, $l, $pos));
    // The head, the buttons, the line of the seasons and the row of the episodes on the page of the kit in "first"
    // (mel_oc_first).
    $page = array();
    // The rows and "About", in a panel off lower: its own coordinates are those of the stop of the
    // first row.
    $down = mel_oc_rows($c, $l, $pos);
    if ($down)
        $page[] = mel_gc_panel('down', mel_gc_at(1920, $l['scroll']['h'] - $l['off'], 0, $l['off']), $down);
    $d[] = mel_oc_scroll($l, $pos, $page);
    // What the first screen alone shows, over the clip.
    $d[] = mel_oc_layer('first', mel_oc_first($c, $l, $pos, $l['page']));
    // The head of the poster in focus over the window (a page of the kit, its places empty at another stop).
    $ri = mel_oc_tile_head($c, $l, $pos);
    $d = array_merge($d, $ri['defs']);
    // The slot of the overlay (the panel "Действия", the window of the copies) last.
    $d[] = mel_ovl_slot();
    return array(
        GCompWindowDef::background_color => 'rgb(0,0,0)',
        GCompWindowDef::background_url => null,
        GCompWindowDef::async_loading_background => true,
        GCompWindowDef::comp_defs => $d,
        GCompWindowDef::ui_state => null,
        GCompWindowDef::not_loaded_background_url => null,
        GCompWindowDef::playback_bg_alpha => -1,
        GCompWindowDef::background_fit_def => array(
            ImageFitDef::base_halign_ratio => 0.5,
            ImageFitDef::base_valign_ratio => 0.5),
        GCompWindowDef::small_state_text => null,
        GCompWindowDef::opaque_background => false);
}

// The items of the rows at place $pos for the log, those not the first: ", rows c 3, s 5"; '' none.
/**
 * @param MelOcPos $pos
 * @return string
 */
function mel_oc_rows_log($pos)
{
    $out = array();
    foreach ($pos['r'] as $id => $k)
    {
        if ($k > 0)
            $out[] = "$id $k";
    }
    return $out ? ', rows ' . implode(', ', $out) : '';
}

// get_folder_view of "card:<key>" (the key of the screen, MelOc); a card not in memory and not made anew: "outdated". Rows of
// posters still asked: the timer (mel_oc_load). The overlay of an old screen of the card dropped (mel_ovl_drop): open,
// it would keep card_load of the new one from putting it. The first view after the invalidate of mel_oc_after_stop (back
// from the player of a list of the card or of a copy on the disk; stopped, the flag off): at the place of the start (MelOc pos, of the key that started the player), not by $sel_state
// - the shell keeps its focus where it was (device r25: the start on "Continue", the frame on the still).
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_oc_folder_view($media_url, $sel_state)
{
    $key = strval(substr($media_url, strlen('card:')));
    $c = mel_oc_get($key);
    if (!$c)
        return mel_lines_view(array(mel_expired_item()));
    mel_ovl_drop($key);
    $kept = !empty($c['stopped']);
    $raw = $kept ? null : $sel_state;
    $l = mel_oc_layout($c, $raw);
    unset(MelOc::$cards[$key]['stopped']);
    $pos = mel_oc_offs($c, $l, mel_oc_pos($c, $l, $raw));
    MelOc::$cards[$key]['pos'] = $pos;
    $nav = $l;
    unset($nav['about'], $nav['gaps'], $nav['page']);
    MelOc::$cards[$key]['nav'] = $nav;
    MelOc::$cards[$key]['hid'] = $l['hid'];
    unset(MelOc::$hids[$key]);
    MelOc::$hids[$key] = $l['hid'];
    if (count(MelOc::$hids) > MEL_OC_SEEN)
        array_shift(MelOc::$hids);
    mel_log("card: own $key: screen, " . count($l['btns']) . ' buttons, ' . count($l['scroll']['stops']) . " stops, at {$pos['z']} " .
        "{$pos['b']}, {$pos['p']}" . ($pos['s'] >= 0 ? ", S{$pos['s']}E{$pos['e']}" : '') . mel_oc_rows_log($pos) .
        ($kept ? ', the place of the start' : ''));
    list($acts, $timer) = mel_oc_acts($key, $c, $nav);
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_oc_window($c, $l, $pos),
            PluginGCompsFolderView::sel_state => mel_oc_state($pos, $l),
            PluginGCompsFolderView::actions => $acts,
            PluginGCompsFolderView::timer => $timer));
}

// The keys of the screen of the card of key $key, those of every card: the arrows, ENTER, MENU, INFO (the window of the
// full text, view_card_text.php) and the colour keys.
/**
 * @param string $key
 * @return array<string, MelAction>
 */
function mel_oc_keys($key)
{
    $k = array('c' => $key);
    return mel_egg_acts(array(
        GUI_EVENT_KEY_LEFT => mel_input('card_move', $k + array('d' => 'left')),
        GUI_EVENT_KEY_RIGHT => mel_input('card_move', $k + array('d' => 'right')),
        GUI_EVENT_KEY_UP => mel_input('card_move', $k + array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_input('card_move', $k + array('d' => 'down')),
        GUI_EVENT_KEY_ENTER => mel_input('card_enter', $k),
        GUI_EVENT_KEY_POPUP_MENU => mel_input('card_menu', $k),
        GUI_EVENT_KEY_INFO => mel_input('card_info', $k)));
}

// The action map of the screen of card $c ($key) laid out as $l, and its timer (null none): the keys of the card, back
// from the player of a title with a copy on the disk (a movie, an episode), the timer (card_load, mel_oc_tick) of the
// rows of posters still asked or of the window of the copies to open (lw_auto). No RETURN: the shell leaves the screen
// by it.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @return array{array<string, MelAction>, array<string, int>|null}
 */
function mel_oc_acts($key, $c, $l)
{
    $k = array('c' => $key);
    $acts = mel_oc_keys($key);
    // A movie with a copy on the disk, a series with one of an episode (it plays from this screen; C8): back from the
    // player after STOP only, not between the episodes (as mel_finish_act). No copy: the screen as before 1г, the list
    // has its own.
    if (mel_oc_has_lib($l))
    {
        $acts[GUI_EVENT_MENU_PLAYBACK_FINISH] = mel_input('card_finish', $k);
        $acts[GUI_EVENT_MENU_PLAYBACK_FINISH][GuiAction::flags] = GUI_ACTION_FLAG_SKIP_ON_PLAY_RESTART;
    }
    if ($l['seasons'])
        $acts += array(
            GUI_EVENT_KEY_P_PLUS => mel_input('card_move', $k + array('d' => 'pgup')),
            GUI_EVENT_KEY_P_MINUS => mel_input('card_move', $k + array('d' => 'pgdn')));
    $timer = null;
    // The rows of posters still asked, a window of the copies to open (lw_auto): the first tick (mel_oc_tick).
    if ($c['posters']['wait'] || isset($c['lw_auto']))
    {
        $acts[GUI_EVENT_TIMER] = mel_input('card_load', $k);
        $timer = array(GuiTimerDef::delay_ms => MEL_OC_TICK_MS);
    }
    return array($acts, $timer);
}

// The record of the screen of card $key under an overlay (MelOvlScreen, kit_ovl.php): owner the key, its action map
// as the shell has it (mel_oc_acts and the keys Fav 2 and Fav 1 mel_screen_keys adds: the close puts the map back whole by
// change_behaviour; no RETURN), its timer (card_load of the rows of posters still asked, else null; off while the overlay
// is open: a tick puts the screen anew), its sel_state at the place of the focus. A card not in memory or not shown
// (no nav): null.
/**
 * @param string $key
 * @return MelOvlScreen|null
 */
function mel_oc_scr($key)
{
    if (!isset(MelOc::$cards[$key]['nav']))
        return null;
    $c = MelOc::$cards[$key];
    return mel_oc_scr_of($key, $c, $c['nav'], $c['pos']);
}

// The record of the screen of card $c ($key) laid out as $l at place $pos (mel_oc_scr: its nav and its pos; MENU of a
// card made anew since its screen, with no nav: its layout, the place of the key); the dialogs and waits over it with
// the shade dim_strong (round c7).
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelOvlScreen
 */
function mel_oc_scr_of($key, $c, $l, $pos)
{
    list($acts, $timer) = mel_oc_acts($key, $c, $l);
    return array('owner' => $key, 'map' => $acts + mel_screen_key_acts("card:$key"), 'timer' => $timer,
        'sel' => mel_oc_state($pos, $l), 'dim' => 'dim_strong');
}

// The title of the card of copies $l (its layout or nav) has copies on the disk - of a movie or of the episodes of a
// series: it plays from its screen (card_finish, mel_oc_acts).
/**
 * @param array{lib: list<MelLibCopy>, lib_eps: array<string, list<MelLibCopy>>} $l
 * @return bool
 */
function mel_oc_has_lib($l)
{
    return $l['lib'] || $l['lib_eps'];
}

// card_load, the timer of the screen of card $key laid out as $l (mel_oc_acts), in this order:
//   - its overlay open: nothing - the screen put anew would take it away; the close gives the timer back, a tick then.
//     The tick of a map with the timer the gate stops before (kit_ovl.php); here the one it does not know - the record
//     of a window this tick itself opened (lw_auto, no rows asked) has no timer, the screen of the shell still has;
//   - a window to open (lw_auto, mel_lib_win_card: "Continue" of the native with a copy to choose): the flag off, the
//     window W2 of those copies over the screen, mode first (mel_lib_win_open) - before the rows of posters (mel_oc_load
//     puts the screen anew, its nav gone); only of the copies the screen shown has (mel_oc_lib_shown of nav), else
//     none, logged, and on to the posters;
//   - the rows of posters (mel_oc_load), the overlay of the screen before dropped (mel_ovl_drop).
/**
 * @param string $key
 * @param MelOcNav $l
 * @return MelAction|null
 */
function mel_oc_tick($key, $l)
{
    if (mel_ovl_open_on($key))
    {
        mel_log("card: own $key: a tick under the overlay, none");
        return null;
    }
    mel_ovl_drop($key);
    if (isset(MelOc::$cards[$key]['lw_auto']))
    {
        $w = MelOc::$cards[$key]['lw_auto'];
        unset(MelOc::$cards[$key]['lw_auto']);
        $shown = isset(MelOc::$cards[$key]['nav']) && mel_oc_lib_shown($l, $w['s'], $w['e']);
        $a = $shown ? mel_lib_win_open($key, $w['copies'], 'first', $w['s'], $w['e']) : null;
        if ($a)
            return $a;
        mel_log("card: own $key: the window of the copies of \"Continue\" not opened, the screen has none of them");
    }
    return mel_oc_load($key, MelOc::$cards[$key], $l);
}

// --- Keys.

// "Watch": the list of Melange as play_action makes it of the card of the tile, the id of the card
// of the Dune (or none: no history) in movie_str. native_title, as the card of the Dune gives it
// (JacRed asks by it): the original title of the meta, else the English one of the tile. The TMDB and Kinopoisk ids
// for the search of Lampac (mel_lpv_tile_ids). A series:
// episode $e of season $q as asked (mel_cm_req_s), season_numbers of the meta (the episodes out,
// mel_cm_eps) for the playlist of the season and the next episode, the specials out (aio_specials, mel_cm_specials_out)
// for the playlist of a special and its left and right keys, the runs of the numbering of
// Cinemeta of an anime numbered on (aio_cin: the numbers of its episodes, mel_cin_n), the pairs of the episodes of the
// tail of another title (aio_tail: their streams asked by them, mel_stream_ask), the titles of the episodes
// (aio_titles, mel_cm_titles), aio_own_card; $ep: the episode of the history (mel_oc_pick) when it is this one, null
// none - the list at its release, the online list at the row of its online record (mel_play_action). The list marked
// own (its online list too): its MENU has no "Choose episode" (choose_season_episode would give the seasons of the
// last native series, not of this card). $src: the profile of "Смотреть из…" (mel_play_action), '' none. $scr: the record
// of the screen of the card (mel_oc_scr_in) - the search of Lampac and "Раздач нет" the windows of ours over it; null:
// no screen of it (a link, a tile) - those of the shell.
/**
 * @param MelOcCard $c
 * @param int $q
 * @param int $e
 * @param MelOcEp|null $ep
 * @param string $src
 * @param MelOvlScreen|null $scr
 * @return MelAction
 */
function mel_oc_watch($c, $q = -1, $e = -1, $ep = null, $src = '', $scr = null)
{
    return mel_play_action(mel_oc_watch_in($c, $q, $e), $ep, $src, $scr);
}

// The title fields of card $c for mel_rel_id and mel_src_allowed and for movie_str of mel_oc_watch_in: its series,
// its IMDb, its TMDB of its kind (of mel_lpv_tile_ids: of the tile, else of its meta; a number as mel_movie keeps it)
// and rel_tmdb (an IMDb the catalog matched: of the meta, else of the tile, mel_cat_rel_tmdb; the releases by TMDB).
/**
 * @param MelOcCard $c
 * @return array{series: bool, imdb: string, tmdb: string, rel_tmdb: bool}
 */
function mel_oc_title_mv($c)
{
    $t = $c['tile'];
    $series = $t['type'] === 'series';
    $ids = mel_lpv_tile_ids($t, $c['meta']);
    $k = $series ? 'tmdbtv_id' : 'tmdb_id';
    $tmdb = isset($ids[$k]) && preg_match('/^[0-9]{1,10}$/D', $ids[$k]) ? $ids[$k] : '';
    return array('series' => $series, 'imdb' => $c['imdb'], 'tmdb' => $tmdb,
        'rel_tmdb' => $c['meta'] ? $c['meta']['rel_tmdb'] : mel_cat_rel_tmdb($t));
}

// The input of play_action of card $c (mel_oc_watch; of episode $e of season $q of a series): its movie_str, of the
// English title of the tile too (aio_en_title) - the names the media library is looked for by (mel_lib_title), the
// same of the card (mel_oc_lib) and of its start.
/**
 * @param MelOcCard $c
 * @param int $q
 * @param int $e
 * @return stdClass
 */
function mel_oc_watch_in($c, $q = -1, $e = -1)
{
    $t = $c['tile'];
    $m = mel_oc_title_mv($c);
    $series = $m['series'];
    $native = $c['meta'] && $c['meta']['original'] !== '' ? $c['meta']['original'] : $t['englishTitle'];
    $mv = array('id' => $c['dune'], 'imdb_id' => $m['imdb'], 'title' => $t['name'],
        'native_title' => $native, 'year' => $t['year'], 'poster_url' => $t['poster'], 'fanart_url' => $t['background'],
        'rate_imdb' => $t['imdbRating'], 'description' => $t['description']) + mel_lpv_tile_ids($t, $c['meta']);
    $k = $series ? 'tmdbtv_id' : 'tmdb_id';
    if ($m['tmdb'] !== '')
        $mv[$k] = $m['tmdb'];
    else
        unset($mv[$k]);
    if ($t['englishTitle'] !== '')
        $mv['aio_en_title'] = $t['englishTitle'];
    // The list, its online one too (the window of the search builds it later), marked own (mel_movie).
    $mv['aio_own_card'] = true;
    // An IMDb the catalog matched (of the meta, else of the tile): the releases by TMDB (mel_rel_id).
    if ($m['rel_tmdb'])
        $mv['aio_rel_tmdb'] = true;
    if ($series && $c['meta'])
    {
        $sn = array();
        foreach ($c['meta']['season_numbers'] as $s => $n)
            $sn[$s] = array('episodes_count' => $n);
        $mv['season_numbers'] = $sn;
        if ($c['meta']['cin'])
            $mv['aio_cin'] = $c['meta']['cin'];
        if ($c['meta']['tail'])
            $mv['aio_tail'] = $c['meta']['tail'];
        $titles = mel_cm_titles($c['meta']);
        if ($titles)
            $mv['aio_titles'] = $titles;
        $sp = mel_cm_specials_out($c['meta']['seasons']);
        if ($sp)
            $mv['aio_specials'] = $sp;
    }
    $in = new stdClass();
    $in->movie_str = json_encode($mv);
    $in->series_type = $series ? 'series' : 'single';
    if ($series)
    {
        $in->season = $q;
        $in->episode = $e;
    }
    $in->lang = $c['lang'];
    return $in;
}

// ENTER on episode $x of the meta of card $c (the row; the link of streams, mel_dl_streams), $ep the episode the card
// offers (mel_oc_pick; null none): its list (mel_oc_ep_list); one not out yet: the message (mel_oc_soon_msg).
// $src: the profile of "Смотреть из…", '' none. $to: the params of the own input of the screen of the card the reply
// is to (c: its key; p, n: of "Смотреть из…"), null: no screen of the card (a link, a tile). $scr: its record, as of
// mel_oc_watch.
/**
 * @param MelOcCard $c
 * @param MelCardEp $x
 * @param MelOcEp|null $ep
 * @param string $src
 * @param array<string, string>|null $to
 * @param MelOvlScreen|null $scr
 * @return MelAction
 */
function mel_oc_ep_watch($c, $x, $ep, $src = '', $to = null, $scr = null)
{
    if ($x['soon'])
        return mel_oc_soon_msg($x, $c['ui'], $to);
    return mel_oc_ep_list($c, $x, $ep, $src, $scr);
}

// The list of episode $x of card $c, out or not ("Всё равно искать", mel_oc_anyway), $ep and $src as of
// mel_oc_ep_watch: mel_oc_watch - the season asked by mel_cm_req_s, the cursor on the release or the online row of the
// history of $ep when it is this episode; $scr as of mel_oc_watch.
/**
 * @param MelOcCard $c
 * @param MelCardEp $x
 * @param MelOcEp|null $ep
 * @param string $src
 * @param MelOvlScreen|null $scr
 * @return MelAction
 */
function mel_oc_ep_list($c, $x, $ep, $src, $scr = null)
{
    $q = $c['meta'] ? mel_cm_req_s($c['meta'], $x['s']) : $x['s'];
    return mel_oc_watch($c, $q, $x['e'], $ep && $ep['q'] === $q && $ep['e'] === $x['e'] ? $ep : null, $src, $scr);
}

// "Смотреть из…" (src_watch) of card $c from the source of profile $src: the list ENTER opens - on episode $x in focus
// in the row (mel_oc_ep_watch), else of "Смотреть" (a series: of the episode offered, $ep of mel_oc_pick; one not out
// yet - the message, as ENTER on it in the row). $to, $scr: as of mel_oc_ep_watch.
/**
 * @param MelOcCard $c
 * @param MelOcEp|null $ep
 * @param MelCardEp|null $x
 * @param string $src
 * @param array<string, string>|null $to
 * @param MelOvlScreen|null $scr
 * @return MelAction
 */
function mel_oc_watch_from($c, $ep, $x, $src, $to = null, $scr = null)
{
    if (!$x && $ep)
        $x = mel_oc_ep($c, $ep['s'], $ep['e']);
    if ($x)
        return mel_oc_ep_watch($c, $x, $ep, $src, $to, $scr);
    return $ep ? mel_oc_watch($c, $ep['q'], $ep['e'], $ep, $src, $scr) : mel_oc_watch($c, -1, -1, null, $src, $scr);
}

// The card of the title of $tile for what opens no screen of it (a list of it: "Смотреть из…" of a tile,
// mel_oc_tile_watch; a link to=streams, mel_dl_streams; the copies of it, mel_lib_win_card): no key of a screen taken
// (mel_oc_new_key), not kept - MelOc::$cards and MelOc::$seen as they were. The card of the title in memory (of whatever
// screen of it, mel_oc_title) with its meta; else (none, or one of no meta - it failed at ENTER: asked again) one made
// as by ENTER (mel_oc_enter): the card of the Dune $dune, '' - asked (mel_card_id), no rows of posters, the tile filled
// by the meta, no rating asked (mel_oc_fill), a series with a card of the Dune - its episodes of the meta to the pair
// (mel_pg_link_meta, as mel_oc_build). A tile of no name (of the ids alone, mel_oc_id_tile): the tile of the meta for it
// (as mel_oc_of_meta), the meta failed - that of the card in memory (not to lose its name), none - as it is.
// $fresh: the card a screen opened now would have (mel_dl_card_of; mel_lib_win_card looks for the copies by it before
// it takes a key) - of the meta asked now (mel_cm_get), not of the card in memory: its meta may be an older one (an
// episode not there yet); the meta failed - the card in memory, as mel_dl_card_of takes it (a meta without its tile is
// no meta: err "tile", as mel_oc_of_meta). $g: the meta asked already
// (mel_oc_pair_meta), as mel_cm_get gives it - the card of it, not that in memory (of whatever way in, of the same id);
// failed - that in memory with its meta, else one made of none. $by_dune: what opens it is of the Dune ID $dune (the
// tiles of the rows «На диске» and "Continue", mel_oc_tile_watch) - the card by_dune (mel_oc_start), else not, that in
// memory too (by_dune is of the way in, not of the title).
// -> array(the card; whether that in memory; why no meta of one made, '' - there is, mel_cm_get; "tile" only with
// $fresh: a meta without its tile).
/**
 * @param MelCatTile $tile
 * @param string $lang
 * @param string $dune
 * @param bool $fresh
 * @param bool $by_dune
 * @param array{err: string, meta: MelCardMeta|null}|null $g
 * @return array{MelOcCard, bool, string}
 */
function mel_oc_no_screen($tile, $lang, $dune = '', $fresh = false, $by_dune = false, $g = null)
{
    $old = mel_oc_title($tile['type'] . ':' . mel_cm_id($tile));
    if ($old)
    {
        unset($old['by_dune']);
        if ($by_dune)
            $old['by_dune'] = true;
    }
    if ($old && $old['meta'] && !$fresh && (!$g || !$g['meta']))
        return array($old, true, $g ? $g['err'] : '');
    if (!$g)
        $g = mel_cm_get($tile);
    // Meta without its tile (no name), of a fresh card: no meta, as mel_oc_of_meta.
    if ($fresh && $g['meta'] && !$g['meta']['tile'])
        $g = array('err' => 'tile', 'meta' => null);
    if ($fresh && $old && !$g['meta'])
        return array($old, true, $g['err']);
    if ($tile['name'] === '')
    {
        $of = $g['meta'] && $g['meta']['tile'] ? $g['meta']['tile'] : ($old ? $old['tile'] : null);
        if ($of)
        {
            $of['type'] = $tile['type'];
            $tile = $of;
        }
    }
    if ($dune === '')
    {
        $d = mel_card_id($tile);
        $dune = $d['id'];
    }
    $c = mel_oc_make(mel_oc_fill($tile, $g['meta'], mel_card_id_known('')), $g['meta'], $dune, $lang,
        mel_cm_posters_new($tile, $g['meta']));
    if ($by_dune)
        $c['by_dune'] = true;
    if ($g['meta'] && $dune !== '' && $tile['type'] === 'series')
        mel_pg_link_meta($dune, $g['meta']);
    return array($c, false, $g['meta'] ? '' : $g['err']);
}

// "Смотреть из…" of tile $tile ($dune: its card of the Dune known, '' - asked as by ENTER, mel_card_id) from the source of
// profile $src: the card of its title with no screen (mel_oc_no_screen: that in memory with its meta, else one made,
// not kept) -> mel_oc_watch_from (a series: the
// episode offered, as "▶ Продолжить" of its screen: by H and the files on the disk, mel_oc_lib_pick). No "Смотреть" (mel_oc_can_watch): the message
// card_meta_failed - the meta did not load (a tile of TMDB alone). $pair: a tile of card $dune of the Dune (the rows
// «На диске» and "Continue", mel_catv_card_mid) - a series of it by its pair, as ENTER on it (mel_oc_pair_meta, owner
// 17.12.2026: decision 7): the card of that meta, by_dune; not found on the server - the window of it, OK the card of the
// Dune (mel_oc_pair_ask); its meta failed - the card with no meta.
/**
 * @param MelCatTile $tile
 * @param string $lang
 * @param string $dune
 * @param string $src
 * @param bool $pair
 * @return MelAction
 */
function mel_oc_tile_watch($tile, $lang, $dune, $src, $pair = false)
{
    $p = $pair && $dune !== '' ? mel_oc_pair_meta($tile, $dune) : null;
    if ($p && mel_oc_pair_none($p['why']))
        return mel_oc_pair_ask($dune, true);
    if ($p)
        $tile = $p['tile'];
    $base = $tile['type'] . ':' . mel_cm_id($tile);
    list($c, $kept) = mel_oc_no_screen($tile, $lang, $dune, false, $pair && $dune !== '', $p ? $p['g'] : null);
    mel_log("card: own $base: watch from, the card " . ($kept ? 'in memory' : 'made') . ', of the Dune ' .
        ($c['dune'] !== '' ? $c['dune'] : 'none'));
    if (!mel_oc_can_watch($c))
        return mel_error('card_meta_failed');
    $ep = null;
    if ($tile['type'] === 'series')
        list($ep) = mel_oc_lib_pick($c);
    return mel_oc_watch_from($c, $ep, null, $src);
}

// "Действия" of a movie of card $c ($key) with a card of the Dune: "Отметить просмотренным" / "Снять отметку"
// (mel_pg_mark_kind; none when watched by its position), card_mark_movie with w on / off (mel_oc_mark_movie).
/**
 * @param string $key
 * @param MelOcCard $c
 * @return list<MelKpItem>
 */
function mel_oc_movie_mark_items($key, $c)
{
    $w = $c['tile']['type'] === 'movie' && $c['dune'] !== '' ? mel_pg_mark_kind($c['dune'], 'movie') : '';
    if ($w === '')
        return array();
    return array(array('id' => 'mark', 'label' => mel_tr($c['ui'], $w === 'on' ? 'cp_mark_on' : 'card_mark_off'),
        'icon' => $w === 'on' ? 'k_icon_circle-check' : 'k_icon_circle-minus',
        'act' => mel_input('card_mark_movie', array('c' => $key, 'w' => $w))));
}

// card_mark_movie of MENU of a movie (mel_oc_movie_mark_items, $on: w on) of card $c ($key) -> update_watched_marks of
// its card of the Dune (mel_pg_mark_act: movie_ids; off also the uid of its latest record if marked,
// mel_wh_movie_off_ids; on and off the native uids of its files on the disk, mounted or not, C10:
// mel_oc_lib_native_uids), then mel_oc_mark_post. The log: the counts (", N native uids" with files only), no path.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param bool $on
 * @return MelAction|null
 */
function mel_oc_mark_movie($key, $c, $on)
{
    if ($c['tile']['type'] !== 'movie' || $c['dune'] === '')
        return null;
    $ids = $on ? array() : mel_wh_movie_off_ids($c['dune']);
    $nat = mel_oc_lib_native_uids($c);
    mel_log("card: own $key: mark " . ($on ? 'on' : 'off') . ' of the movie, ' . count($ids) . ' uids' .
        ($nat ? ', ' . count($nat) . ' native uids' : ''));
    return mel_pg_mark_act(array_merge($ids, $nat), array($c['dune']), $on, mel_oc_mark_post($key, $c));
}

// The title id $id with '' for none: '' and '0' are both none (mel_cat_tile passes '0' of a wrong TMDB id).
/**
 * @param string $id
 * @return string
 */
function mel_oc_id($id)
{
    return $id === '0' ? '' : $id;
}

// The history id of card $c: its hid (mel_oc_folder_view, the screen shown last) or, not shown yet, its dune; '' none.
/**
 * @param MelOcCard $c
 * @return string
 */
function mel_oc_card_hid($c)
{
    return isset($c['hid']) ? $c['hid'] : $c['dune'];
}

// The ids of the title of card $c (null: no card in memory) of screen key $key: array(the type, its IMDb, its TMDB, its
// history id); '' for none (mel_oc_id). The type and one of the ids are of the key base (mel_oc_base); the card adds the
// other id (tile, meta) and its history id (hid, else dune).
/**
 * @param string $key
 * @param MelOcCard|null $c
 * @return array{string, string, string, string}
 */
function mel_oc_title_ids($key, $c)
{
    $type = '';
    $imdb = '';
    $tmdb = '';
    if (preg_match(MEL_OC_KEY_RE, mel_oc_base($key), $m))
    {
        $type = $m[1];
        if (strpos($m[2], 'tt') === 0)
            $imdb = mel_oc_id($m[2]);
        else
            $tmdb = mel_oc_id(substr($m[2], 5));
    }
    $hid = '';
    if ($c)
    {
        if ($imdb === '' && $c['imdb'] !== '')
            $imdb = mel_oc_id($c['imdb']);
        if ($tmdb === '' && $c['tile']['_tmdbId'] !== '')
            $tmdb = mel_oc_id($c['tile']['_tmdbId']);
        $meta = $c['meta'];
        if ($tmdb === '' && $meta)
            $tmdb = mel_oc_id(mel_cm_tmdb($meta));
        $hid = mel_oc_id(mel_oc_card_hid($c));
    }
    return array($type, $imdb, $tmdb, $hid);
}

// Whether cards $c (screen key $key; null: no card in memory) and $d (screen key $k) are of one title: the same
// "<type>:<id>" (mel_oc_base), or another id of the same type - the same IMDb, the same TMDB or the same history id.
/**
 * @param string $key
 * @param MelOcCard|null $c
 * @param string $k
 * @param MelOcCard $d
 * @return bool
 */
function mel_oc_same_title($key, $c, $k, $d)
{
    if (mel_oc_base($key) === mel_oc_base($k))
        return true;
    $a = mel_oc_title_ids($key, $c);
    if ($a[0] === '')
        return false;
    $b = mel_oc_title_ids($k, $d);
    return $a[0] === $b[0] && (($a[1] !== '' && $a[1] === $b[1]) || ($a[2] !== '' && $a[2] === $b[2]) ||
        ($a[3] !== '' && $a[3] === $b[3]));
}

// The keys of the screens whose card is gone of MelOc::$cards as the oldest but whose screen is still in the stack:
// their history id in MelOc::$hids equals $hid (not ''), the key noted in MelOc::$seen, not one of $in (by its keys).
/**
 * @param string $hid
 * @param array<string, mixed> $in
 * @return list<string>
 */
function mel_oc_hids_gone($hid, $in)
{
    $keys = array();
    if ($hid === '')
        return $keys;
    foreach (MelOc::$hids as $key => $h)
    {
        if ($h === $hid && !isset($in[strval($key)]) && isset(MelOc::$seen[strval($key)]))
            $keys[] = strval($key);
    }
    return $keys;
}

// The addresses "card:<key>" of the cards in memory, not those of the addresses $skip, with a poster of a title of the
// history ids $mids in a row of posters (its parts, its similar titles; the cards of a tile: mel_pg_tile_cards): the
// marks on it are of the history of that title (mel_oc_poster_cell). Each to draw at its own place (stopped). Then the
// pages of the persons with a work of these (mel_pp_posters_anew).
/**
 * @param list<string> $mids
 * @param list<string> $skip
 * @return list<string>
 */
function mel_oc_posters_anew($mids, $skip)
{
    $urls = array();
    foreach (MelOc::$cards as $k => $c)
    {
        if (in_array("card:$k", $skip, true))
            continue;
        foreach (array_merge($c['posters']['parts'], $c['posters']['sim']) as $t)
        {
            if (array_intersect(mel_pg_tile_cards($t), $mids))
            {
                MelOc::$cards[$k]['stopped'] = true;
                $urls[] = "card:$k";
                break;
            }
        }
    }
    return array_merge($urls, mel_pp_posters_anew($mids));
}

// The other screens of the title of the screen of key $key (the cards in memory of that title, mel_oc_same_title: its
// mel_oc_base, or another id of it - IMDb, TMDB, history; not $key) anew, then $post: the progress and the marks are
// of the title, a screen of it lower in the stack shows them too (after a mark, mel_oc_mark_post; after a copy on the
// disk, mel_oc_finish). As mel_oc_after_stop does it: their addresses "card:<key>" invalidated, each to draw at its
// own place (stopped, mel_oc_folder_view: MelOc pos, not the sel_state the shell brings); the screens of the title
// whose card is gone of memory as the oldest (MelOc::$hids, MelOc::$seen; no record, no stopped) invalidated by the
// hid of the card too; the cards and the pages of persons with a poster of the title (mel_oc_posters_anew). None: $post
// as it is.
/**
 * @param string $key
 * @param MelAction|null $post
 * @return MelAction|null
 */
function mel_oc_others_anew($key, $post)
{
    $c = isset(MelOc::$cards[$key]) ? MelOc::$cards[$key] : null;
    $keys = array();
    foreach (MelOc::$cards as $k => $d)
    {
        if (strval($k) !== $key && mel_oc_same_title($key, $c, strval($k), $d))
            $keys[] = strval($k);
    }
    return mel_oc_title_anew($keys, $c ? array(mel_oc_card_hid($c), $c['dune']) : array(), array("card:$key"), $post,
        "own $key: the other screens of its title anew");
}

// The own cards of the title of tile $t of card $mid of the Dune and the screens with its poster anew, then $post: after a
// mark of POP UP of the tile (mel_cp_mark), its screen may lie over them (Fav 1, Fav 2, the search of a card). As
// mel_oc_others_anew, with no screen of its own: the cards in memory of the title (mel_oc_same_title by the id of the
// tile, or its history id $mid). None: $post as it is.
/**
 * @param MelCatTile $t
 * @param string $mid
 * @param MelAction|null $post
 * @return MelAction|null
 */
function mel_oc_tile_anew($t, $mid, $post)
{
    $base = $t['type'] . ':' . mel_cm_id($t);
    $keys = array();
    foreach (MelOc::$cards as $k => $d)
    {
        if (mel_oc_card_hid($d) === $mid || mel_oc_same_title($base, null, strval($k), $d))
            $keys[] = strval($k);
    }
    return mel_oc_title_anew($keys, array($mid), array(), $post, "the screens of the title $mid marked anew");
}

// The cards of keys $keys in memory (of one title), its screens whose card is gone of $cards as the oldest (their hid in
// MelOc::$hids, the first of the history ids $mids) and the screens with a poster of $mids (mel_oc_posters_anew), but
// the addresses $skip, invalidated, then $post; $log for the log. None: $post as it is.
/**
 * @param list<string> $keys
 * @param list<string> $mids
 * @param list<string> $skip
 * @param MelAction|null $post
 * @param string $log
 * @return MelAction|null
 */
function mel_oc_title_anew($keys, $mids, $skip, $post, $log)
{
    $urls = array();
    foreach ($keys as $k)
    {
        MelOc::$cards[$k]['stopped'] = true;
        $urls[] = "card:$k";
    }
    if ($mids)
    {
        foreach (mel_oc_hids_gone($mids[0], MelOc::$cards) as $k)
            $urls[] = "card:$k";
        $urls = array_merge($urls, mel_oc_posters_anew($mids, array_merge($urls, $skip)));
    }
    if (!$urls)
        return $post;
    mel_log("card: $log: " . implode(', ', $urls));
    $inv = mel_catv_invalidate($urls[0]);
    $inv[GuiAction::data][PluginInvalidateFoldersActionData::media_urls] = $urls;
    $inv[GuiAction::data][PluginInvalidateFoldersActionData::post_action] = $post;
    return $inv;
}

// After a mark of MENU of card $c ($key), the post_action of update_watched_marks: the card anew in place (its line
// over the buttons, the marks of the episodes), the main screens of the catalog under it anew first
// (mel_catv_mains_anew: the row "Continue" and the badges), the other screens of its title before them
// (mel_oc_others_anew), the tab "TV" built anew (mel_tv_flag).
/**
 * @param string $key
 * @param MelOcCard $c
 * @return MelAction|null
 */
function mel_oc_mark_post($key, $c)
{
    mel_tv_flag('a mark of the own card');
    return mel_oc_others_anew($key,
        mel_catv_mains_anew(mel_replace_act("card:$key", $c['tile']['name']), 'after a mark of the own card', array(),
            mel_catv_mains_urls()));
}

// "Смотреть из" of "Действия" of card $c ($key) at place $pos of layout $l (mel_src_watch_kp: two allowed profiles or
// more - its submenu of them): card_src of the card with the profile, of an episode in focus in the row its s and e,
// else of the episode "Смотреть" offers ($l['ep']; none: unknown), of the profiles allowed (mel_src_allowed); none
// without "Смотреть" (mel_oc_can_watch) and on a strip of posters or of the cast (the title there is another one).
// Of an episode Lampac has not (a special, mel_lpv_ep_on) no profile of Lampac.
// A movie with a copy on the disk, a series with one of an episode (C4: "Смотреть" may play a file): of one allowed
// profile too, "Смотреть из «<name>»" to its list at once.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return list<MelKpItem>
 */
function mel_oc_src_items($key, $c, $l, $pos)
{
    if (!mel_oc_can_watch($c) || mel_oc_strip_on($l, $pos) !== '')
        return array();
    $p = array('c' => $key);
    $row = $pos['z'] === 'row';
    if ($row)
        $p += array('s' => strval($pos['s']), 'e' => strval($pos['e']));
    $ep = $row ? null : (isset($l['ep']) ? $l['ep'] : null);
    $s = $row ? $pos['s'] : ($ep ? ($ep['s'] >= 0 ? $ep['s'] : $ep['q']) : 0);
    $e = $row ? $pos['e'] : ($ep ? $ep['e'] : 0);
    return mel_src_watch_kp($c['ui'], 'card_src', $p, mel_oc_has_lib($l),
        mel_src_allowed(Mel::$settings['profiles'], mel_oc_title_mv($c), $s, $e));
}

// The panel "Действия" of card $c ($key) at place $pos of layout $l (owner 27.11.2026), three groups: of what
// "Смотреть" plays - "Смотреть из" (mel_oc_src_items), "Описание сериала / фильма" of a text cut on the screen
// (mel_oc_text_items, H4 of round c7b), "Копия на диске" (mel_oc_lib_menu_items), "Файлы на диске"
// (mel_cf_menu_items); the marks of the episode in focus in
// the row, after "Описание серии" of its text cut (of the kind ep of mel_oc_text_on: the place of the item by the text,
// not by the zone; mel_oc_mark_items; of a movie its mark, mel_oc_movie_mark_items);
// "Карточка Дюны" (mel_oc_dune_items) and "Настройки Melange" of one group (owner 11.12.2026). A group of no item is
// left out (mel_kp_frame).
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelKpDesc
 */
function mel_oc_actions($key, $c, $l, $pos)
{
    $t = mel_oc_text_on($c, $l, $pos);
    $text = mel_oc_text_items($key, $c, $t);
    $ep = $t['kind'] === 'ep' ? $text : array();
    return array('title' => mel_tr($c['ui'], 'gc_actions'), 'groups' => array(
        array_merge(mel_oc_src_items($key, $c, $l, $pos), mel_ct_win_items($key, $c), $ep ? array() : $text,
            mel_oc_lib_menu_items($key, $c, $l, $pos), mel_cf_menu_items($key, $c, $l, $pos)),
        array_merge($ep, $l['kind'] === 'movie' ? mel_oc_movie_mark_items($key, $c) :
            mel_oc_mark_items($key, $c, $l['prog'], $pos)),
        array_merge(mel_oc_dune_items($c), array(mel_setup_item($c['ui'])))));
}

// card_menu (MENU) of card $c ($key) at place $pos (that of the card by now: the actions of the items come with no
// sel_state of the shell) of layout $l -> the panel "Действия" over its screen (mel_kp_open; mel_oc_actions), the
// record of the screen by that layout and place (mel_oc_scr_of).
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelAction|null
 */
function mel_oc_menu_open($key, $c, $l, $pos)
{
    return mel_kp_open(mel_oc_scr_of($key, $c, $l, $pos), mel_oc_actions($key, $c, $l, $pos));
}

// card_menu of a screen of no card (key $key: not in memory, no meta): "Настройки Melange" only, in the language of the
// shell; the record of that screen - the keys of every card (mel_oc_keys), no timer, the sel_state $raw the shell sent.
// A key not of the form of a card (mel_oc_key_ok): none, logged without it.
/**
 * @param string $key
 * @param mixed $raw
 * @return MelAction|null
 */
function mel_oc_menu_lost($key, $raw)
{
    if (!mel_oc_key_ok($key))
    {
        mel_log('card: own: menu of a bad key, none');
        return null;
    }
    mel_log("card: own $key: menu of no card, settings only");
    $lang = mel_catv_ui_lang();
    return mel_kp_open(mel_oc_scr_lost($key, $raw),
        array('title' => mel_tr($lang, 'gc_actions'), 'groups' => array(array(mel_setup_item($lang)))));
}

// The record of the screen of no card (key $key: not in memory, no meta): the keys of every card (mel_oc_keys), no
// timer, the sel_state $raw the shell sent, the shade of a card (mel_oc_scr_of).
/**
 * @param string $key
 * @param mixed $raw
 * @return MelOvlScreen
 */
function mel_oc_scr_lost($key, $raw)
{
    return array('owner' => $key, 'map' => mel_oc_keys($key) + mel_screen_key_acts("card:$key"), 'timer' => null,
        'sel' => is_string($raw) ? $raw : null, 'dim' => 'dim_strong');
}

// The controls of the own inputs of the screen of the own card (mel_oc_scr_in): the keys of its map, the actions of
// the items of its panel and of the window of the copies, the trailer ENTER asks for, "Всё равно искать" of the
// message of an episode not out yet, the buttons of the wait window of the search of Lampac over it (card_lp_done) and
// «Искать в <its source>» of its dialog "Раздач нет" (card_lp_find), INFO and «Описание …» of the panel (card_info),
// «Повторить» and «Другой источник» of the window of AIOStreams not answering and the items of its panel (card_again,
// card_down_src). Each is one the screen sends (as mel_gc_own).
/**
 * @return list<string>
 */
function mel_oc_own()
{
    return array('card_move', 'card_enter', 'card_menu', 'card_trailer', 'card_trailers', 'card_src', 'card_anyway', 'card_mark',
        'card_mark_movie', 'card_lib_copies', 'card_lib_copy', 'card_lib_files', 'card_lib_file', 'card_lp_done', 'card_lp_find',
        'card_info', 'card_again', 'card_down_src');
}

// The record of the screen of the own card whose own input $in of control $control is: a key of its map, the action
// of an item of its panel or of the window of the copies (after the close), the trailer ENTER asks for (mel_ct_enter)
// - the reply to it is shown over the card itself (mel_scr_of, main.php). null: a bad key, or an input not of the
// screen (its timer card_load, card_finish of the player). The card in memory: by its layout shown (nav; made anew
// since: laid out) at its place kept; none: mel_oc_scr_lost.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelOvlScreen|null
 */
function mel_oc_scr_in($in, $control)
{
    $key = mel_catv_in($in, 'c');
    if (!in_array($control, mel_oc_own(), true) || !mel_oc_key_ok($key))
        return null;
    if (!isset(MelOc::$cards[$key]))
        return mel_oc_scr_lost($key, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    $c = MelOc::$cards[$key];
    return mel_oc_scr_of($key, $c, isset($c['nav']) ? $c['nav'] : mel_oc_layout($c), $c['pos']);
}

// card_finish (GUI_EVENT_MENU_PLAYBACK_FINISH of the screen of card $c, $key; after STOP; the caller drops its overlay,
// mel_ovl_drop): the card anew in place (its progress, its lines over the buttons; of a series the marks and the bars
// of the stills, the episode offered, the copy OK plays, lib_cur), the history stale first (mel_pg_stale: the shell may write the record after
// PLAYBACK_FINISH, within MEL_PG_SIG_S of the last read, and the line of the history would show the old one); after a copy on the disk (played) also the tab "TV" built anew (mel_tv_flag)
// and the main screens of the catalog anew first (mel_catv_after_player: the row "Continue" and the badges), as
// mel_finish of the list; the other screens of its title anew before them, each at its place (mel_oc_others_anew);
// before all, the episodes stopped in their credits marked watched (mel_cw_apply). A screen with
// no copy on the disk has no card_finish: the finish of the list played from over it makes it anew (mel_oc_after_stop).
/**
 * @param string $key
 * @param MelOcCard $c
 * @return MelAction|null
 */
function mel_oc_finish($key, $c)
{
    $played = !empty($c['played']);
    unset(MelOc::$cards[$key]['played']);
    mel_log("card: own $key: back from the player" . ($played ? ', a copy on the disk' : ''));
    mel_pg_stale();
    $a = mel_replace_act("card:$key", $c['tile']['name']);
    if ($played)
    {
        mel_tv_flag('back from the player');
        $a = mel_catv_after_player($a);
    }
    return mel_cw_apply(mel_oc_others_anew($key, $a));
}

// Back from the player with no card_finish: a finish of the list (mel_finish; $dune of its state before it), or the
// player stopped by "Choose a release" of the dialog over it (mel_lib_next_pick, mel_next_pick: no finish of the list
// then), then $post: the history stale (mel_pg_stale: the shell may write the record after the finish), the tab "TV"
// built anew (mel_tv_flag), the main screens of the catalog anew (mel_catv_after_player: the row "Continue" and the
// badges), the screens "card:<key>" of the own cards of the playback invalidated before them, on r24 too (the shell
// builds them again in the stack: the marks, the bars, "Continue" of the history when back on them by RETURN): those a
// copy on the disk played from (played; the flag off) and those of history $dune (the card of the Dune of the list or
// the episode, else Y of the copies of the disk; '' none) - the id the card reads its progress by (hid of the last
// screen of it, else its card of the Dune; a list of the same title, own or of the native card, makes it stale), each
// at the place of the start (stopped, mel_oc_folder_view), then the cards and the pages of persons with a poster of one
// of these histories (mel_oc_posters_anew); before all, the episodes stopped in their credits marked
// watched (mel_cw_apply: their record is there, the dialog came after the wait of the next one). $keep: played stays on -
// $post is a window that may play a copy on the disk again ("Retry", mel_lazy_url), its card_finish needs it.
/**
 * @param MelAction|null $post
 * @param string $dune
 * @param bool $keep
 * @return MelAction|null
 */
function mel_oc_after_stop($post, $dune, $keep = false)
{
    $urls = array();
    $in = array();
    $mids = array($dune);
    foreach (MelOc::$cards as $key => $c)
    {
        $hid = mel_oc_card_hid($c);
        if (!empty($c['played']) || ($dune !== '' && $hid === $dune))
        {
            $mids[] = $hid;
            if (!$keep)
                unset(MelOc::$cards[$key]['played']);
            MelOc::$cards[$key]['stopped'] = true;
            $urls[] = "card:$key";
            $in[strval($key)] = true;
        }
    }
    // A screen whose card is gone of $cards as the oldest still has its hid in MelOc::$hids: its address anew too.
    foreach (mel_oc_hids_gone($dune, $in) as $key)
        $urls[] = "card:$key";
    $urls = array_merge($urls, mel_oc_posters_anew($mids, $urls));
    mel_pg_stale();
    mel_tv_flag('back from the player');
    $a = mel_catv_after_player($post);
    if ($urls)
    {
        mel_log('card: the player stopped, the screens anew: ' . implode(', ', $urls));
        $inv = mel_catv_invalidate($urls[0]);
        $inv[GuiAction::data][PluginInvalidateFoldersActionData::media_urls] = $urls;
        $inv[GuiAction::data][PluginInvalidateFoldersActionData::post_action] = $a;
        $a = $inv;
    }
    return mel_cw_apply($a);
}

// card_src (p, n of the profile of "Смотреть из" of the panel; s, e of the episode in focus) of card $c ($key) of layout $l: the list
// from that profile (mel_oc_watch_from; the episode of s, e, else that of "Смотреть"); the profile gone or not ready:
// its dialog (mel_src_watch_pick), no request.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_oc_src($key, $c, $l, $in)
{
    list($src, $err) = mel_src_watch_pick($in, $c['ui']);
    if ($src === '' || $err)
        return $err;
    $s = mel_catv_in($in, 's');
    $x = $s !== '' ? mel_oc_ep($c, intval($s), intval(mel_catv_in($in, 'e'))) : null;
    return mel_oc_watch_from($c, $l['ep'], $x, $src,
        array('c' => $key, 'p' => $src, 'n' => mel_catv_in($in, 'n')), mel_oc_scr_in($in, 'card_src'));
}

// card_again («Повторить» of the window of AIOStreams not answering over card $c of layout $l, mel_aio_down; an item of
// its «Другой источник», mel_oc_down_src: q, e of the episode asked, p, n of a profile - none: the one of the record or
// the main one): that list asked again (mel_oc_watch), the cursor on the release of the history of the episode the card
// offers when it is that one (as mel_oc_ep_list); the profile gone or not ready: its dialog (mel_src_watch_pick).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_oc_again($c, $l, $in)
{
    list($src, $stop, $err) = mel_src_watch_opt($in, $c['ui']);
    if ($stop)
        return $err;
    $q = intval(mel_catv_in($in, 'q'));
    $e = intval(mel_catv_in($in, 'e'));
    $ep = $l['ep'] && $l['ep']['q'] === $q && $l['ep']['e'] === $e ? $l['ep'] : null;
    return mel_oc_watch($c, $q, $e, $ep, $src, mel_oc_scr_in($in, 'card_again'));
}

// card_down_src («Другой источник» of the window of AIOStreams not answering over card $c, mel_aio_down: q, e of the
// episode asked, x the host that did not answer, l 0 - no Lampac) -> the panel of the profiles allowed for its title
// and episode (mel_src_allowed, as mel_aio_down) not on that host (mel_src_off_host), without Lampac when l 0, over the
// card, each to card_again of that episode. None now: nothing.
/**
 * @param MelOcCard $c
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_oc_down_src($c, $in)
{
    $p = array('c' => mel_catv_in($in, 'c'), 'q' => mel_catv_in($in, 'q'), 'e' => mel_catv_in($in, 'e'));
    $list = mel_src_allowed(Mel::$settings['profiles'], mel_oc_title_mv($c), intval(mel_catv_in($in, 'q')),
        intval(mel_catv_in($in, 'e')));
    if (mel_catv_in($in, 'l') === '0')
    {
        $r = array();
        foreach ($list as $x)
        {
            if ($x['kind'] !== 'lampac')
                $r[] = $x;
        }
        $list = $r;
    }
    $list = mel_src_off_host(mel_catv_in($in, 'x'), $list);
    $menu = mel_src_panel($c['ui'], 'card_again', $p, '', $list);
    if (!$menu)
    {
        mel_log('card: own: other sources: none, nothing');
        return null;
    }
    $menu['title'] = mel_tr($c['ui'], 'src_watch');
    $scr = mel_oc_scr_in($in, 'card_down_src');
    return $scr ? mel_kp_open($scr, $menu) : null;
}

// card_anyway ("Всё равно искать" of the message of an episode not out yet, mel_oc_soon_msg: s, e of the episode; p, n
// of "Смотреть из…" when the message was to it) of card $c ($key) of layout $l: what ENTER on the episode does when it
// is out - its list (mel_oc_ep_list), from the profile of p (gone or not ready since: its dialog, as mel_oc_src); out
// by the meta since the message - the same list. No such episode in the meta: nothing.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_oc_anyway($key, $c, $l, $in)
{
    list($src, $stop, $err) = mel_src_watch_opt($in, $c['ui']);
    if ($stop)
        return $err;
    $s = mel_catv_in($in, 's');
    $e = mel_catv_in($in, 'e');
    // No s is no season 0 (the specials).
    $x = preg_match('/^[0-9]{1,5}$/D', $s) && preg_match('/^[0-9]{1,5}$/D', $e) ? mel_oc_ep($c, intval($s), intval($e)) : null;
    if (!$x)
    {
        mel_log("card: own $key: anyway: no such episode in the meta, nothing");
        return null;
    }
    mel_log("card: own $key: S{$x['s']}E{$x['e']} " . ($x['soon'] ? 'not out yet, the search anyway' : 'out since, the search'));
    return mel_oc_ep_list($c, $x, $l['ep'], $src, mel_oc_scr_in($in, 'card_anyway'));
}

// "Карточка Дюны" of "Действия" of card $c with a card of the Dune (or an old local one): the native card
// (file_movie); none without one.
/**
 * @param MelOcCard $c
 * @return list<MelKpItem>
 */
function mel_oc_dune_items($c)
{
    if ($c['dune'] === '')
        return array();
    return array(array('id' => 'dune', 'label' => mel_tr($c['ui'], 'card_dune'), 'icon' => 'k_icon_film',
        'act' => mel_card_open($c['dune'])));
}

// ENTER on the button of the list (mel_oc_buttons, kind list: in, the list now) of card $c ($key) at place $pos of layout
// $l: the title into the list or out of it by the state of the button (the list changed on another screen since - what
// the button says, not the reverse of the file), mel_ml_set (the card of the Dune of the card); the button redrawn in
// place with the focus on it, its width the same (the layout shown, nav, gets the new button), after the screens of the
// list anew (mel_ml_changed: the line of the info panel of the tiles under the card); not written: the message
// (mel_ml_err), the button as it was.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelAction|null
 */
function mel_oc_list($key, $c, $l, $pos)
{
    $on = isset($l['btns'][$pos['b']]) && $l['btns'][$pos['b']]['kind'] === 'list' &&
        empty($l['btns'][$pos['b']]['in']);
    $why = mel_ml_set($c['tile'], $c['dune'], $on);
    if ($why !== '')
        return mel_ml_err($why);
    $i = $pos['b'];
    $btns = mel_oc_buttons($c, $l['ep'], (bool) $l['lib'], false, $l['lib_eps']);
    if (!isset($btns[$i]) || $btns[$i]['kind'] !== 'list')
        return mel_replace_act("card:$key", $c['tile']['name']);
    if (isset(MelOc::$cards[$key]['nav']))
        MelOc::$cards[$key]['nav']['btns'][$i] = $btns[$i];
    $l['btns'][$i] = $btns[$i];
    $kids = mel_oc_kit_btn($c, $l, $i, array($i));
    return mel_ml_changed('', array(
        GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID,
        GuiAction::data => array(
            ChangeGCompsActionData::change_defs => array(mel_gc_change("b$i", null, GCOMP_TRANSITION_NONE, $kids[$i])),
            ChangeGCompsActionData::num_steps => MEL_GC_STEPS,
            ChangeGCompsActionData::sel_state => mel_oc_state($pos, $l))), 'my list of the own card');
}

// card_lp_find («Искать в <its source>» of the dialog "Раздач нет" over the card, after its close; rid: the empty list
// of it, mel_lpv_no_rel_kit): the search of that list over the card - the wait window of ours over it (mel_lpv_find);
// the list not the live one any more: err_list_expired, as lp_find.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_oc_lp_find($in)
{
    $st = Mel::$state;
    if (!$st || $st['rid'] !== mel_catv_in($in, 'rid'))
    {
        mel_log('card: lp_find of no live list');
        return mel_error('err_list_expired');
    }
    return mel_lpv_find($st, mel_oc_scr_in($in, 'card_lp_find'));
}

// card_move (d: left, right, up, down, pgup, pgdn), card_enter, card_menu, card_info (INFO and «Описание …» of the panel:
// the window of the full text, mel_oc_text_open), card_mark (mel_oc_mark), card_mark_movie,
// card_load (the timer, mel_oc_tick), card_src ("Смотреть из", mel_oc_src), card_anyway (mel_oc_anyway), card_lib_copies,
// card_lib_copy (the copies on the disk, mel_oc_lib_input), card_finish (back from the player, mel_oc_finish) of the
// card c; card_lp_done (a button of the wait window of the search of Lampac over it: mel_lpv_wait_done), card_lp_find
// (mel_oc_lp_find). "Смотреть", ENTER on an episode, card_src, card_anyway give the record of the screen to the list
// (mel_oc_scr_in): the search of Lampac and "Раздач нет" the windows of ours over the card. MENU: the panel "Действия" over the card (mel_oc_menu_open; of no card mel_oc_menu_lost); under the open
// overlay of the card no key of its map comes here (the gate, kit_ovl.php). The keys: the place of mel_oc_next by change_gcomps, null at an edge; the layout of the screen shown
// (nav), else laid out anew. ENTER on a button: "Watch" - a movie with a copy on the disk: the file (mel_oc_lib_start),
// the episode offered with one: its file (mel_oc_lib_start_ep), else the list of the episode offered, an
// episode not out yet - the focus to it in the row, the button of the list - into it or out (mel_oc_list);
// on "did not load" - the meta again; on an episode - with a copy on the disk its file (mel_oc_lib_start_ep), else its
// list, one not out yet - the message; on
// a person of the cast - its page (mel_oc_person); on a poster - the own card of its title
// (mel_oc_tile_enter); below them nothing. A move, ENTER or MENU on a screen of rows other than those of
// the layout (rs of its sel_state; its card made anew since, gone of memory - mel_oc_get: with the rows in memory by
// then): the screen anew
// at its place (mel_oc_pos, mel_oc_stop_of), the key not done (its frame and ENTER by the rows it
// shows); a sel_state of before rs: as it is.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_oc_input($in, $control)
{
    $key = mel_catv_in($in, 'c');
    // The windows of the search of Lampac over the card: theirs is the run or the empty list, not the card.
    if ($control === 'card_lp_done')
        return mel_lpv_wait_done(mel_oc_key_ok($key) ? $key : '');
    if ($control === 'card_lp_find')
        return mel_oc_lp_find($in);
    $c = mel_oc_get($key);
    if ($control === 'card_menu' && !$c)
        return mel_oc_menu_lost($key, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    if (!$c)
        return in_array($control, array('card_enter', 'card_trailer', 'card_trailers', 'card_src', 'card_anyway', 'card_again', 'card_down_src'),
            true) ? mel_error('cat_outdated') : null;
    if ($control === 'card_mark')
        return mel_oc_mark($key, $c, $in);
    if ($control === 'card_mark_movie')
    {
        $w = mel_catv_in($in, 'w');
        return $w === 'on' || $w === 'off' ? mel_oc_mark_movie($key, $c, $w === 'on') : null;
    }
    if ($control === 'card_trailer')
        return mel_ct_play($c, mel_catv_in($in, 'u'));
    if ($control === 'card_finish')
    {
        mel_ovl_drop($key);
        return mel_oc_finish($key, $c);
    }
    $l = isset($c['nav']) ? $c['nav'] : mel_oc_layout($c);
    if ($control === 'card_src')
        return mel_oc_src($key, $c, $l, $in);
    if ($control === 'card_anyway')
        return mel_oc_anyway($key, $c, $l, $in);
    if ($control === 'card_again')
        return mel_oc_again($c, $l, $in);
    if ($control === 'card_down_src')
        return mel_oc_down_src($c, $in);
    if ($control === 'card_lib_copies' || $control === 'card_lib_copy')
        return mel_oc_lib_input($key, $c, $l, $in, $control);
    // A file of the window «Файлы на диске» alone (view_card_files.php); the window - card_lib_files, below.
    if ($control === 'card_lib_file')
        return mel_cf_play($key, $c, $l, mel_catv_in($in, 'k'));
    $raw = isset($in->parent_sel_state) ? $in->parent_sel_state : null;
    $pos = mel_oc_pos($c, $l, $raw);
    // As drawn (mel_oc_offs); a card made anew has no o: the screen not known, kept so for the step (mel_oc_off_sure).
    MelOc::$cards[$key]['pos'] = isset($pos['o']) ? mel_oc_offs($c, $l, $pos) : $pos;
    if ($control === 'card_load')
        return mel_oc_tick($key, $l);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    $rs = mel_oc_rs($l);
    if (is_array($j) && isset($j['rs']) && is_string($j['rs']) && $j['rs'] !== $rs)
    {
        mel_log("card: own $key: $control on a screen of rows \"{$j['rs']}\", now \"$rs\": the screen anew");
        return mel_replace_act("card:$key", $c['tile']['name']);
    }
    // After the rows of the screen: the close of the panel writes a sel_state by this layout.
    // MENU on the button «Трейлер»: the window «Трейлеры» (view_card_trailers.php), «Действия» when the list fails.
    if ($control === 'card_menu')
        return $pos['z'] === 'btn' && isset($l['btns'][$pos['b']]) && $l['btns'][$pos['b']]['kind'] === 'trailer' ?
            mel_ct_win_ask($key, 'btn') : mel_oc_menu_open($key, $c, $l, $pos);
    if ($control === 'card_trailers')
        return mel_ct_win_open($key, $c, $l, $pos, mel_catv_in($in, 'from'));
    if ($control === 'card_lib_files')
        return mel_cf_win_open($key, $c, $l, $pos);
    if ($control === 'card_info')
        return mel_oc_text_open($key, $c, $l, $pos);
    $new = $pos;
    if ($control === 'card_enter')
    {
        $b = $pos['b'];
        $ep = $l['ep'];
        if ($pos['z'] === 'row' && mel_oc_retry_on($c))
            return mel_oc_retry($key, $c);
        $id = mel_oc_strip_on($l, $pos);
        if ($id === 'c')
            return mel_oc_person($key, $c, mel_oc_strip_k($pos, 'c'));
        if ($id !== '')
            return mel_oc_tile_enter($key, $c, $id, mel_oc_strip_k($pos, $id));
        if ($pos['z'] === 'row')
        {
            $x = mel_oc_ep($c, $pos['s'], $pos['e']);
            mel_log("card: own $key: ENTER on S{$pos['s']}E{$pos['e']}" . ($x && $x['soon'] ? ', not out yet' : ''));
            // With a copy on the disk (one not out yet too: its file is there) - the file (C2).
            if ($x && mel_oc_lib_shown($l, $x['s'], $x['e']))
                return mel_oc_lib_start_ep($key, $c, $l, $x['s'], $x['e']);
            return $x ? mel_oc_ep_watch($c, $x, $ep, '', array('c' => $key), mel_oc_scr_in($in, $control)) : null;
        }
        if ($pos['z'] !== 'btn' || !isset($l['btns'][$b]))
            return null;
        $kind = $l['btns'][$b]['kind'];
        mel_log("card: own $key: ENTER on $kind");
        if ($kind === 'list')
            return mel_oc_list($key, $c, $l, $pos);
        if ($kind === 'trailer')
            return mel_ct_enter($key);
        if ($kind === 'watch' && !$ep && mel_oc_lib_shown($l))
            return mel_oc_lib_start($key, $c, $l);
        // The episode offered with a copy on the disk (its season of the card $ep['s']): the file (C2).
        if ($kind === 'watch' && $ep && mel_oc_lib_shown($l, $ep['s'], $ep['e']))
            return mel_oc_lib_start_ep($key, $c, $l, $ep['s'], $ep['e']);
        if ($kind === 'watch')
            return $ep ? mel_oc_watch($c, $ep['q'], $ep['e'], $ep, '', mel_oc_scr_in($in, $control)) :
                mel_oc_watch($c, -1, -1, null, '', mel_oc_scr_in($in, $control));
        // Not out yet: the focus to it in the row.
        if ($kind === 'soon')
            $new = mel_oc_pos_ep($pos, $ep['s'], $ep['e']);
        else
            return null;
    }
    else
        $new = mel_oc_next($c, $l, $pos, mel_catv_in($in, 'd'));
    if ($new === $pos)
        return null;
    $new = mel_oc_offs($c, $l, $new);
    MelOc::$cards[$key]['pos'] = $new;
    return array(
        GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID,
        GuiAction::data => array(
            ChangeGCompsActionData::change_defs => mel_oc_changes($c, $l, $pos, $new),
            ChangeGCompsActionData::num_steps => $new['z'] === $pos['z'] && ($new['z'] === 'row' || $new['z'] === 'pill' ||
                $new['r'] !== $pos['r']) ? MEL_OC_ROW_STEPS : MEL_GC_STEPS,
            ChangeGCompsActionData::sel_state => mel_oc_state($new, $l)));
}
