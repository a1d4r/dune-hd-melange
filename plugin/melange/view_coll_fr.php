<?php
// The screen of a franchise of «Коллекция» (view_coll.php; spec §1 (г)): "coll_fr:<c_id>" over the collection, opened
// by ENTER on the tile of a franchise - the same wall (view_coll_wall.php) of its parts by year (mel_coll_fr_view), no
// column of the marks, no row of the buttons of the collection. The head: the name of the franchise, «На диске N ·
// смотрел M» (the parts on the disk), the button «Продолжить: <часть>» - the first part by year not watched
// (mel_coll_fr_next), begun: its bar under the button; all watched: no button, the focus on the wall. The movies of the
// franchise not on the disk: those of the server (mel_cm_parts of tmdb.collection.<n> of the c_id TheMovieDB_<n> of the
// index), dim with «Нет на диске» at their places by year; ENTER on one - its own card (mel_card_enter, as a tile of
// the catalog). Asked as the own card asks its rows of posters: on r24 as the screen opens (MEL_CM_ROW_LIMIT s at most),
// from r25 by the timer of the screen (MEL_OC_TICK_MS after it is shown, then the screen anew of memory, the same
// focus); in memory (a failure too, for its ttl) - at once, no timer. No reply: the parts on the disk alone, a line of
// the log. The movies of the server a screen was built with are kept for its life (MelCvFr::$srv: the keys see the
// view they were drawn of when the memory of mel_cm_more_get is gone), let go by RETURN (mel_cv_close). RETURN: back
// to the collection, on the tile of the franchise as it was (its screen is under this one).
// Needs view_coll.php, view_coll_wall.php (mel_cv_desc, mel_cv_title), collection.php (mel_coll_fr_view,
// mel_coll_fr_next, mel_coll_unwatched), card_more.php (mel_cm_parts, mel_cm_parts_key, mel_cm_more_get), kit.php,
// main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

define('MEL_CV_FR_URL', 'coll_fr:');

class MelCvFr
{
    // By the address of a screen of a franchise, the sel_state its tick (mel_cv_fr_load) put it anew in (of the
    // collection: a search typed while the data changed, mel_cv_input; its open of a type, mel_cv_open): the view anew
    // (plugin_replace_path, an open give none) takes it once.
    /** @var array<string, string> */
    public static $load = array();
    // By the address of a screen of a franchise open, the movies of the server its view was built with (mel_cv_fr_hold;
    // none yet: an empty list).
    /** @var array<string, list<MelCatTile>> */
    public static $srv = array();
}

// The key of the franchise of screen $url ("coll_fr:<c_id>" -> "c:<c_id>", as mel_coll_prep); another screen ''.
/**
 * @param string $url
 * @return string
 */
function mel_cv_fr_key($url)
{
    $n = strlen(MEL_CV_FR_URL);
    return strlen($url) > $n && strpos($url, MEL_CV_FR_URL) === 0 ? 'c:' . substr($url, $n) : '';
}

// The id of franchise $c ("c:<c_id>") on the server of Melange: tmdb.collection.<n> of the c_id TheMovieDB_<n> the
// index of the Dune has (the collection of TMDB); another c_id ''.
/**
 * @param string $c
 * @return string
 */
function mel_cv_fr_coll($c)
{
    return preg_match('/^c:TheMovieDB_([1-9][0-9]{0,9})$/D', $c, $m) ? mel_cm_parts_key("tmdb.collection.$m[1]") : '';
}

// The movies of franchise $c on the server (mel_cm_parts: by the date out, the filter of the catalog, MEL_CM_PARTS_MAX
// at most): of memory, or asked now when $ask (MEL_CM_ROW_LIMIT s); not in memory and not asked - null (the timer asks
// them); no id on the server - none. A failure: none, a line of the log.
/**
 * @param string $c
 * @param bool $ask
 * @return list<MelCatTile>|null
 */
function mel_cv_fr_srv($c, $ask)
{
    $key = mel_cv_fr_coll($c);
    if ($key === '')
        return array();
    if (!$ask && mel_cm_more_get('parts', $key) === null)
        return null;
    $r = mel_cm_parts($key, array(), MEL_CM_ROW_LIMIT);
    if ($r['err'] !== '')
        mel_log("collection screen: franchise: the server: {$r['err']}, the parts on the disk alone");
    return array_slice($r['tiles'], 0, MEL_CM_PARTS_MAX);
}

// The movies of the server of screen $url of franchise $c as it is built (get_folder_view): those it was built with
// before when there are some (MelCvFr::$srv), else mel_cv_fr_srv (asked now when $ask) - kept for the screen; null -
// none in memory, not asked (the timer asks them).
/**
 * @param string $url
 * @param string $c
 * @param bool $ask
 * @return list<MelCatTile>|null
 */
function mel_cv_fr_hold($url, $c, $ask)
{
    if (!empty(MelCvFr::$srv[$url]))
        return MelCvFr::$srv[$url];
    $srv = mel_cv_fr_srv($c, $ask);
    MelCvFr::$srv[$url] = $srv !== null ? $srv : array();
    return $srv;
}

// The view of the screen of franchise $c: its parts and the movies of the server its screen was built with
// (mel_cv_fr_hold; mel_coll_fr_view) - the same view for each key of it.
/**
 * @param string $c
 * @return MelCollView
 */
function mel_cv_fr_view($c)
{
    $url = MEL_CV_FR_URL . substr($c, 2);
    return mel_coll_fr_view($c, isset(MelCvFr::$srv[$url]) ? MelCvFr::$srv[$url] : array());
}

// The name of the franchise of view $v of screen state $st (one line, '-' none).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return string
 */
function mel_cv_fr_title($v, $st)
{
    return mel_cv_title(isset($v['fr'][$st['fr']]) ? $v['fr'][$st['fr']]['title'] : '');
}

// The button of the screen of a franchise in language $lang: «Продолжить: <часть>» of the part to watch of view $v
// (mel_coll_fr_next), the label cut with "…" to the width of the wall; all watched - none.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return list<MelCvBtn>
 */
function mel_cv_fr_btns($v, $st, $lang)
{
    $i = mel_coll_fr_next($v, $st['fr']);
    if ($i < 0)
        return array();
    $l = MelKit::wall_list();
    $label = str_replace('{t}', mel_cv_title($v['recs'][$i]['title']), mel_tr($lang, 'coll_continue'));
    // The room of the label: the wall less the button of a label 'x' with the width of 'x' back.
    $b = array('id' => 'continue', 'label' => 'x', 'icon' => 'k_icon_play', 'line' => false);
    $room = $l['w'] - mel_cv_btn_w($b) + MelKit::w('x', MEL_K_PX_ROW);
    $b['label'] = MelKit::cut($label, MEL_K_PX_ROW, MEL_K_FACE_REGULAR, $room);
    return array($b);
}

// The group coll_btns of the screen of a franchise of view $v in state $st: the button (mel_cv_fr_btns; in focus when
// the focus is on it) and -xs- under it the bar of its part begun (as the bar of its tile, as wide as the button); no
// button - null.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return MelKitItem|null
 */
function mel_cv_fr_head_row($v, $st, $lang)
{
    $btns = mel_cv_fr_btns($v, $st, $lang);
    if (!$btns)
        return null;
    $b = mel_cv_btn_item($btns[0], $st['z'] === 'btn' ? 'focus' : '');
    $d = mel_cv_desc($v, mel_coll_fr_next($v, $st['fr']), $lang);
    $blocks = array($b);
    if ($d['share'] >= 0)
        $blocks[] = MelKit::bar('progress', $b['x1'] - $b['x0'], MEL_K_WALL_BAR_H, $d['share']);
    return MelKit::group('coll_btns', MelKit::stack($blocks, 'xs', 'coll continue'));
}

// The blocks of the head of the screen of a franchise of view $v in state $st and their gaps (as mel_cv_head_blocks):
// its name (cut to the wall) -s- «На диске N · смотрел M» (the parts on the disk; a caption of the kit) -m- the button
// with its bar (mel_cv_fr_head_row) when there is one, -l-.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return array{list<MelKitItem>, list<string>}
 */
function mel_cv_fr_head_blocks($v, $st, $lang)
{
    $l = MelKit::wall_list();
    $seen = 0;
    foreach (isset($v['fr'][$st['fr']]) ? $v['fr'][$st['fr']]['parts'] : array() as $i)
        $seen += mel_coll_unwatched($v['seen'], $v['recs'][$i]['mid']) ? 0 : 1;
    $blocks = array(MelKit::text(mel_cv_fr_title($v, $st), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, array('w' => $l['w'])),
        MelKit::text(str_replace(array('{n}', '{m}'), array(strval($v['n']), strval($seen)), mel_tr($lang, 'coll_fr_line')),
            MEL_K_PX_CAPTION, MEL_K_C_TEXT3, array('id' => 'coll_fr_line')));
    $row = mel_cv_fr_head_row($v, $st, $lang);
    if ($row === null)
        return array($blocks, array('s', 'l'));
    $blocks[] = $row;
    return array($blocks, array('s', 'm', 'l'));
}

// The description of the dim tile of movie $t of the server not on the disk (MelKit::poster): its poster, its rating
// IMDb, «Нет на диске» on it, the title, the year.
/**
 * @param MelCatTile $t
 * @param string $lang
 * @return MelKitPoster
 */
function mel_cv_fr_desc($t, $lang)
{
    return array('url' => mel_cv_poster($t['poster']),
        'rate' => is_numeric($t['imdbRating']) && floatval($t['imdbRating']) > 0 ? mel_catv_rate_text($t['imdbRating']) : '',
        'parts' => 0, 'watched' => false, 'ep' => '', 'share' => -1.0, 'soon' => false, 'title' => mel_cv_title($t['name']),
        'facts' => intval($t['year']) > 0 ? strval(intval($t['year'])) : '', 'off' => mel_tr($lang, 'coll_not_on_disk'));
}

// The tick of the screen of franchise $url in state $S (sel_state $raw): the movies of the server asked
// (mel_cv_fr_srv), some not on the disk - the screen anew of memory in that state (MelCvFr::$load; the focus by the id
// of its tile), else nothing. A line of the log: the counts and the time, no title.
/**
 * @param string $url
 * @param MelCvState $S
 * @param string $raw
 * @return MelAction|null
 */
function mel_cv_fr_load($url, $S, $raw)
{
    $t = microtime(true);
    $srv = mel_cv_fr_srv($S['fr'], true);
    $v = mel_coll_fr_view($S['fr'], $srv !== null ? $srv : array());
    mel_log(sprintf('collection screen: franchise: %d movies of the server, %d not on the disk, %.0f ms',
        $srv !== null ? count($srv) : 0, count($v['srv']), (microtime(true) - $t) * 1000));
    if (!$v['srv'])
        return null;
    MelCvFr::$load[$url] = $raw;
    return mel_replace_act($url, mel_cv_fr_title($v, $S));
}

// POP UP of the screen of a franchise of view $v in state $st (screen $url): on a part on the disk of a pair the items
// of a title of the catalog (mel_catv_tile_menu, as on the wall of the collection), none of the screen; on a movie not
// on the disk, a part of no pair, the button: none.
/**
 * @param string $url
 * @param MelCvState $st
 * @param MelCollView $v
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_fr_menu($url, $st, $v, $lang)
{
    $at = mel_cv_on_tile($v, $st);
    $it = $at >= 0 ? $v['items'][$at] : null;
    $tile = is_int($it) ? mel_catv_tile_menu(MEL_DISK_RID . ':' . $v['recs'][$it]['mid'], $url, $lang) : array();
    mel_log(sprintf('collection screen: franchise: POP UP, %d items of the title', count($tile)));
    return $tile ? array(GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
        GuiAction::data => array(ShowPopupMenuActionData::menu_items => $tile)) : null;
}
