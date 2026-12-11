<?php
// The screen of a franchise of «Коллекция» (view_coll.php; spec §1 (г)): "coll_fr:<c_id>" over the collection, opened
// by ENTER on the tile of a franchise - the same wall (view_coll_wall.php) of its parts by year (mel_coll_fr_view), no
// column of the marks, no row of the buttons of the collection, one row of the wall whole on the screen (mel_cv_vis);
// under each tile its title and its year (owner 04.12.2026). Over the wall the panel of the part in focus, view A «как
// у Дюны» (owner 04.12.2026, design-franchise-panel.md of the kitchen): the places of the info panel of the catalog
// (mel_catv_c1_places - the title with no logo on the line logo, the block C1 and the line of the history from the
// line content), the block C1 (of a part on the disk the line of the plates of its copy at its bottom, as the catalog)
// and that line in the group fr_info of one height whatever the part (mel_cv_fr_info_h: the wall under it does not
// move), the card of the server of the part (fanart and logo, mel_catv_card) the background of
// the top of the screen (mel_cv_fr_back) - a step changes these three (mel_cv_fr_changes), of the data of the view
// alone (no meta asked a step). No name of the franchise, no count of its parts (owner 04.12 and 06.12.2026). Under the
// panel the button «Продолжить: <часть>» (xs under the panel, s over the wall; the owner 04.12.2026: s each side - the
// wall within the line bottom) - the first part by year not watched (mel_coll_fr_next), the panel on it while the
// focus is on the button (its bar and «Осталось» in the line of the history); all watched: no button, the focus on the
// wall. No tile at all: «Нет фильмов франшизы на диске» in the place of the wall (mel_cv_nothing), RETURN back. The
// movies of the
// franchise not on the disk: those of the server (mel_cm_parts of tmdb.collection.<n> of the c_id TheMovieDB_<n> of the
// index), dim with «Нет на диске» at their places by year; ENTER on one - its own card (mel_card_enter, as a tile of
// the catalog). Asked as the own card asks its rows of posters: on r24 as the screen opens (MEL_CM_ROW_LIMIT s at most),
// from r25 by the timer of the screen (MEL_OC_TICK_MS after it is shown, then the screen anew of memory, the same
// focus); in memory (a failure too, for its ttl) - at once, no timer. No reply: the parts on the disk alone, a line of
// the log. The movies of the server a screen was built with are kept for its life (MelCvFr::$srv: the keys see the
// view they were drawn of when the memory of mel_cm_more_get is gone), let go by RETURN (mel_cv_close). RETURN: back
// to the collection, on the tile of the franchise as it was (its screen is under this one).
// Needs view_coll.php, view_coll_wall.php (mel_cv_desc, mel_cv_title), collection.php (mel_coll_fr_view,
// mel_coll_fr_next), card_more.php (mel_cm_parts, mel_cm_parts_key, mel_cm_more_get), view_catalog_info.php
// (mel_catv_c1_places, mel_catv_hist_row), view_catalog.php (mel_catv_c1, mel_catv_card), catalog.php (mel_cat_tile),
// view_coll_pick.php (mel_cv_genre_label), library.php (mel_lib_genres, mel_lib_tile_file), view_card_lib.php
// (mel_lib_disk_line), kit.php, main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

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

// The name of the franchise of view $v of screen state $st (one line, '-' none): the caption of its screen.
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
// the focus is on it), no bar under it (owner 04.12.2026: the panel has the bar of its part); no button - null.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return MelKitItem|null
 */
function mel_cv_fr_head_row($v, $st, $lang)
{
    $btns = mel_cv_fr_btns($v, $st, $lang);
    return $btns ? MelKit::group('coll_btns', mel_cv_btn_item($btns[0], $st['z'] === 'btn' ? 'focus' : '')) : null;
}

// The blocks of the head of the screen of a franchise of view $v in state $st and their gaps (as mel_cv_head_blocks),
// from the line content: the group fr_info of the panel ($info; null - that of the part of $st, mel_cv_fr_pane), -xs-
// the button (mel_cv_fr_head_row), -s- the posters of the wall (owner 04.12.2026: s, not m, round the button; xs over
// it since the panel of the part is there - the titles and years under the posters within the line bottom, spec §1
// (г); gaps of the rhythm alone, the ring of the focus in the gap under the button); no button: the wall l under the
// panel (the ring m from it at least).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @param MelKitItem|null $info
 * @return array{list<MelKitItem>, list<string>}
 */
function mel_cv_fr_head_blocks($v, $st, $lang, $info = null)
{
    if ($info === null)
        list(, $info) = mel_cv_fr_pane($v, mel_cv_fr_at($v, $st), $lang);
    $row = mel_cv_fr_head_row($v, $st, $lang);
    return $row !== null ? array(array($info, $row), array('xs', 's')) : array(array($info), array('l'));
}

// The item of view $v whose part the panel of the screen of a franchise in state $st shows: on the button the part it
// goes on with (mel_coll_fr_next), on the wall the tile in focus; none (no tile) - null.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return int|string|null
 */
function mel_cv_fr_at($v, $st)
{
    if ($st['z'] === 'btn')
    {
        $i = mel_coll_fr_next($v, $st['fr']);
        return $i >= 0 ? $i : null;
    }
    $at = mel_cv_on_tile($v, $st);
    return $at >= 0 ? $v['items'][$at] : null;
}

// The tile of the catalog of record $r of the index (MelCollRec) in language $lang, of the short panel of a part on the
// disk the server has not given (not asked yet, a failure, a c_id not of TMDB): its title, its original name, the year,
// the length, the genres of its mask (the words of «Подобрать», mel_cv_genre_label; not «Другое»), the rating IMDb of
// the Dune - no description, no cast, no age, no picture (design-franchise-panel.md, «Данные панели»).
/**
 * @param MelCollRec $r
 * @param string $lang
 * @return MelCatTile|null
 */
function mel_cv_fr_rec_tile($r, $lang)
{
    $g = array();
    foreach (array_values(mel_lib_genres()) as $k => $name)
    {
        if ($r['genres'] & (1 << $k))
            $g[] = mel_cv_genre_label($name, $lang);
    }
    return mel_cat_tile(array('id' => 'disk', 'name' => mel_cv_title($r['title']), 'type' => $r['type'],
        'year' => $r['y1'] > 0 ? strval($r['y1']) : '', 'runtime' => $r['dur'] > 0 ? $r['dur'] . 'min' : '',
        'imdbRating' => $r['rate'] > 0 ? sprintf('%d.%d', intval($r['rate'] / 10), $r['rate'] % 10) : '',
        'genres' => $g, 'englishTitle' => $r['orig']), $r['type']);
}

// The part of item $it of view $v the panel shows in language $lang: array(its tile of the catalog - of a movie not on
// the disk that of the server, of a part on the disk the one of the server matched to it (own of mel_coll_fr_view),
// none yet its record (mel_cv_fr_rec_tile) -, the badge of the history of a part on the disk, null none; a movie not on
// the disk none, as its tile).
/**
 * @param MelCollView $v
 * @param int|string $it
 * @param string $lang
 * @return array{MelCatTile|null, MelPgBadge|null}
 */
function mel_cv_fr_part($v, $it, $lang)
{
    if (is_string($it))
        return array(isset($v['srv'][$it]) ? $v['srv'][$it] : null, null);
    $r = $v['recs'][$it];
    return array(isset($v['own'][$it]) ? $v['own'][$it] : mel_cv_fr_rec_tile($r, $lang),
        isset($v['seen'][$r['mid']]) ? $v['seen'][$r['mid']]['b'] : null);
}

// The card of the server of tile $t (mel_catv_card: the fanart and the logo of the part in one picture) and whether the
// logo is in it; no tile or no fanart of TMDB - array('', false): no picture, the title as text.
/**
 * @param MelCatTile|null $t
 * @return array{string, bool}
 */
function mel_cv_fr_card($t)
{
    $c = $t ? mel_catv_card($t, true) : null;
    return $c && $c['bg'] !== $c['nl'] ? array($c['bg'], $c['logo']) : array('', false);
}

// How high the group fr_info is: the block C1 (MelKit::c1_h) -s- the highest line of the history (mel_catv_hist_row of
// a movie begun, of one watched: its tick) - one height whatever the part, so the wall under it never moves (review of
// stage 7). Measured once, out of the trace.
/**
 * @return int
 */
function mel_cv_fr_info_h()
{
    static $h = 0;
    if ($h > 0)
        return $h;
    $hist = 0;
    foreach (array(false, true) as $w)
    {
        /** @var MelKitItem $row */
        $row = MelKit::untraced('mel_catv_hist_row', array(array('pos' => 1.0, 'len' => 2.0, 'watched' => $w, 's' => -1,
            'e' => -1, 'all' => false, 'next' => false), 'en'));
        $hist = max($hist, $row['bottom'] - $row['top']);
    }
    $h = MelKit::c1_h() + MEL_K_GAP_S + $hist;
    return $h;
}

// The panel of the part of item $it of view $v (null: none - an empty place) in language $lang, as the info panel of
// the catalog shows its tile (mel_catv_info): array(the place title of the page - the title with no logo and the
// English name under it, none when the card has the logo -, the group fr_info - the block C1 (mel_catv_c1; MelKit::facts)
// with the line of the plates of the disk at its bottom of a part on the disk (mel_lib_tile_file, mel_lib_disk_line, as
// the catalog: owner 04.12.2026, the line wherever the disk is; none of a movie not on the disk) -s- the line of the
// history of a part on the disk watched or begun (mel_catv_hist_row), mel_cv_fr_info_h high -, the picture of the card
// of the background fr_bg, 1920 x 1080 with no stand-in, black while it loads (owner, probe fr_bg_probe 05.12.2026), ''
// of no card).
/**
 * @param MelCollView $v
 * @param int|string|null $it
 * @param string $lang
 * @return array{array<string, mixed>, MelKitItem, string}
 */
function mel_cv_fr_pane($v, $it, $lang)
{
    list($t, $b) = $it !== null ? mel_cv_fr_part($v, $it, $lang) : array(null, null);
    list($bg, $logo) = mel_cv_fr_card($t);
    $under = $b ? mel_catv_hist_row($b, $lang) : null;
    $file = $t && is_int($it) ? mel_lib_tile_file($t, $v['recs'][$it]['mid'], $b) : null;
    $places = mel_catv_c1_places($t ? $t['name'] : '', $t ? $t['englishTitle'] : '', $logo,
        MelKit::facts('info_facts', $t ? mel_catv_c1($t, $lang, $file ?
            array('disk' => mel_lib_disk_line($lang, $file[0], $file[1], 'disk_copies')) : array()) : array()),
        $under ? array(array('s', $under)) : array());
    $info = MelKit::group('fr_info', MelKit::stack($places[1]['blocks'], $places[1]['gap'], 'franchise info'),
        array('w' => MEL_K_CARD_TEXT_W, 'h' => mel_cv_fr_info_h()));
    return array($places[0], $info, $bg);
}

// The background of the page of the screen of a franchise (MelKit::page_cut_bg): the clip fr_bgc, the screen wide, down
// to the line row of the grid (under it the cards of the server are black: the wall is on black,
// design-franchise-panel.md) and in it the panel fr_bg of the whole screen with picture $bg (mel_cv_fr_pane; '' none) -
// a step replaces its children (mel_cv_fr_changes).
/**
 * @param string $bg
 * @return list<MelGcComp>
 */
function mel_cv_fr_back($bg)
{
    return MelKit::page_cut_bg('fr_bg', 'wide', 'row', $bg);
}

// The children of the place title of page "coll" (MelKit::page, the place $place of mel_cv_fr_pane): what a step puts
// in the panel coll_title.
/**
 * @param array<string, mixed> $place
 * @return list<MelGcComp>
 */
function mel_cv_fr_title_kids($place)
{
    $id = MelKit::place_id('coll', 'title');
    return MelKit::kids(MelKit::page('wide', 'coll', array(), array($place)), $id);
}

// The changes of the panel of the screen of a franchise from state $S to $N of view $v (none of the collection): the
// part shown another (mel_cv_fr_at), or $all - the card (fr_bg) when its picture is another, the place of the title
// and the group fr_info anew.
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @param bool $all
 * @return list<MelGcChange>
 */
function mel_cv_fr_changes($v, $S, $N, $lang, $all = false)
{
    $was = mel_cv_fr_at($v, $S);
    $it = mel_cv_fr_at($v, $N);
    if ($N['fr'] === '' || (!$all && $was === $it))
        return array();
    list($title, $info, $bg) = mel_cv_fr_pane($v, $it, $lang);
    list($old) = $was !== null ? mel_cv_fr_part($v, $was, $lang) : array(null);
    list($pic) = mel_cv_fr_card($old);
    $ch = array();
    if ($all || $pic !== $bg)
        $ch[] = mel_gc_change('fr_bg', null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_cv_fr_back($bg), 'fr_bg'));
    $ch[] = mel_gc_change(MelKit::place_id('coll', 'title'), null, GCOMP_TRANSITION_NONE, mel_cv_fr_title_kids($title));
    $ch[] = mel_gc_change('fr_info', null, GCOMP_TRANSITION_NONE, mel_cv_kids($info));
    return $ch;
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
