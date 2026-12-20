<?php
// The screen of a franchise of «Коллекция» (view_coll.php; spec §1 (г)): "coll_fr:<c_id>" over the collection, opened
// by ENTER on the tile of a franchise - the same wall (view_coll_wall.php) of its parts by year (mel_cv_fr_view), no
// column of the marks, no row of the buttons of the collection, one row of the wall whole on the screen (mel_cv_vis);
// under each tile its title and its year (owner 04.12.2026), the title with no head the parts share (mel_coll_fr_subs:
// «Сундук мертвеца» of «Пираты Карибского моря: Сундук мертвеца»; owner 14.12.2026). Over the wall the panel of the
// part in focus, view A «как у Дюны» (owner 04.12.2026, design-franchise-panel.md of the kitchen): the places of the
// info panel of the catalog (mel_catv_c1_places - the title with no logo on the line logo, the block C1 and the line of the history from the
// line content), the block C1 (of a part on the disk the line of the plates of its copy at its bottom, as the catalog)
// and that line in the group fr_info of one height whatever the part (mel_cv_fr_info_h: the wall under it does not
// move), the card of the server of the part (fanart and logo, mel_catv_card) the background of
// the top of the screen (MelKit::page_cut_bg) - a step changes these three (mel_cv_fr_changes), of the data of the view
// alone (no meta asked a step). No name of the franchise, no count of its parts (owner 04.12 and 06.12.2026). No
// button: the wall l under the panel (owner 14.12.2026: the button «Продолжить» went to the first part by year, the
// panel showed another); opened anew, the focus on the tile of the first part by year not watched (mel_coll_fr_next,
// begun too), all watched - on the first tile. No tile at all: «Нет фильмов франшизы на диске» in the place of the wall
// (mel_cv_nothing), RETURN back. The movies of the franchise not on the disk: those of the server (mel_cm_parts of
// tmdb.collection.<n> of the c_id TheMovieDB_<n> of the index), dim with «Нет на диске» at their places by year; ENTER
// on one - its own card (mel_card_enter, as a tile of the catalog). Asked as the own card asks its rows of posters: on
// r24 as the screen opens (MEL_CM_ROW_LIMIT s at most), from r25 by the timer of the screen (MEL_OC_TICK_MS after it is
// shown, then the screen anew of memory, the same focus); in memory (a failure too, for its ttl) - at once, no timer.
// No reply: the parts on the disk alone, a line of the log. The movies of the server a screen was built with are kept
// for its life (MelCvFr::$srv: the keys see the view they were drawn of when the memory of mel_cm_more_get is gone),
// let go by RETURN (mel_cv_close). RETURN: back to the collection, on the tile of the franchise as it was (its screen
// is under this one).
// Needs view_coll.php, view_coll_wall.php (mel_cv_desc, mel_cv_title, mel_cv_rate_text), collection.php
// (mel_coll_fr_view), links.php (mel_pg_links), card_more.php (mel_cm_parts, mel_cm_parts_key, mel_cm_more_get),
// view_catalog_info.php (mel_catv_c1_places, mel_catv_hist_row, mel_catv_hist_slot), view_catalog.php (mel_catv_c1,
// mel_catv_card, mel_catv_card_pic), catalog.php (mel_cat_tile), view_coll_pick.php (mel_cv_genre_label), library.php
// (mel_lib_genre_keys, mel_lib_tile_file), view_card_lib.php (mel_lib_disk_line), kit.php, main.php. PHP 5.3.6,
// firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

define('MEL_CV_FR_URL', 'coll_fr:');

class MelCvFr
{
    // By the address of a screen of a franchise open, the movies of the server its view was built with (mel_cv_fr_hold;
    // none yet: an empty list).
    /** @var array<string, list<MelCatTile>> */
    public static $srv = array();
    // Calls of mel_cv_fr_srv so far (tests count the calls by it).
    /** @var int */
    public static $calls = 0;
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

// The franchise ("c:<c_id>") of the collection of TMDB $n (digits, no leading 0): the c_id TheMovieDB_<n> the index of
// the Dune has, as mel_cv_fr_coll reads it.
/**
 * @param string $n
 * @return string
 */
function mel_cv_fr_of_tmdb($n)
{
    return "c:TheMovieDB_$n";
}

// The address of the screen of franchise $c ("c:<c_id>" -> "coll_fr:<c_id>"; mel_cv_fr_key the other way).
/**
 * @param string $c
 * @return string
 */
function mel_cv_fr_url($c)
{
    return MEL_CV_FR_URL . substr($c, 2);
}

// The open of the screen of franchise $c over the one in focus, caption $title (mel_cv_fr_title): ENTER on its tile
// of the collection, the link to=coll_fr.
/**
 * @param string $c
 * @param string $title
 * @return MelAction
 */
function mel_cv_fr_open($c, $title)
{
    return mel_catv_open_act(mel_cv_fr_url($c), $title);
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
    MelCvFr::$calls++;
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

// The view of the screen of franchise $c: its parts on the disk (mel_coll_fr_view) and the movies of the server its
// screen was built with (mel_cv_fr_hold; $srv given - the view of the tick, else the kept ones): those none of the
// parts on the disk - by the IMDb or TMDB of their pairs (mel_pg_links); of a part of no pair ('' yet, none) the one
// movie of the server of its year, when there is one and the part is the one of no pair of that year, taken for it -
// each "s:<IMDb or tmdb:n>" (srv: its tile); own: the movie of the server of each part on the disk (the one matched -
// by the IMDb each part of it, by the TMDB a part of none yet unless both have an IMDb -, or taken for it), by the
// place of its record - the panel of the part (mel_cv_fr_pane). sub: by item the caption under its tile
// (mel_coll_fr_subs of the titles of all the items, those of the server too).
/**
 * @param string $c
 * @param list<MelCatTile>|null $srv
 * @return MelCollView
 */
function mel_cv_fr_view($c, $srv = null)
{
    $v = mel_coll_fr_view($c);
    if ($srv === null)
    {
        $url = mel_cv_fr_url($c);
        $srv = isset(MelCvFr::$srv[$url]) ? MelCvFr::$srv[$url] : array();
    }
    if (!$srv)
        return $v;
    $recs = $v['recs'];
    $parts = isset($v['fr'][$c]) ? $v['fr'][$c]['parts'] : array();
    $links = mel_pg_links();
    $ids = $lone = array();
    foreach ($parts as $i)
    {
        $l = isset($links[$recs[$i]['mid']]) ? $links[$recs[$i]['mid']] : array();
        $ids[$i] = array();
        if (isset($l['imdb']) && $l['imdb'] !== '')
            $ids[$i][] = $l['imdb'];
        if (isset($l['tmdb']) && $l['tmdb'] !== '')
            $ids[$i][] = 'tmdb:' . $l['tmdb'];
        if (!$ids[$i] && $recs[$i]['y1'] > 0)
            $lone[$i] = $recs[$i]['y1'];
    }
    // Two passes: by the IMDb a movie of the server to each part of it; then by the TMDB only to a part with none
    // yet, and not when both the part and the movie have an IMDb (so a movie taken by its IMDb never by the TMDB to a
    // part of another IMDb).
    $more = $of = $own = $took = array();
    foreach ($srv as $k => $t)
    {
        foreach ($ids as $i => $x)
        {
            if (mel_cm_id($t) !== '' && $t['imdb_id'] !== '' && in_array($t['imdb_id'], $x, true))
            {
                $took[$k] = true;
                if (!isset($own[$i]))
                    $own[$i] = $t;
            }
        }
    }
    foreach ($srv as $k => $t)
    {
        if (mel_cm_id($t) === '')
            continue;
        foreach ($ids as $i => $x)
        {
            if (!isset($own[$i]) && $t['_tmdbId'] !== '' && in_array('tmdb:' . $t['_tmdbId'], $x, true) &&
                ($t['imdb_id'] === '' || strpos($x[0], 'tmdb:') === 0))
            {
                $took[$k] = true;
                $own[$i] = $t;
            }
        }
        if (!isset($took[$k]))
        {
            $more['s:' . mel_cm_id($t)] = $t;
            $of[intval($t['year'])][] = 's:' . mel_cm_id($t);
        }
    }
    $years = array_count_values($lone);
    foreach ($lone as $i => $y)
    {
        if ($years[$y] === 1 && isset($of[$y]) && count($of[$y]) === 1 && isset($more[$of[$y][0]]))
        {
            $own[$i] = $more[$of[$y][0]];
            unset($more[$of[$y][0]]);
        }
    }
    // The two lists by year merged, a part on the disk first of the same year; no year last. The movies of the server
    // are by their year (not by the date out of mel_cm_parts: a tile with a year and no date out stands in its year),
    // of the same year in the order of the server.
    $ys = $ord = array();
    foreach ($more as $t)
    {
        $ys[] = intval($t['year']) > 0 ? intval($t['year']) : 9999;
        $ord[] = count($ord);
    }
    $keys = array_keys($more);
    if ($keys)
        array_multisort($ys, SORT_NUMERIC, $ord, SORT_NUMERIC, $keys, SORT_STRING);
    $items = array();
    $disk = $parts;
    while ($disk || $keys)
    {
        $yd = $disk ? ($recs[$disk[0]]['y1'] > 0 ? $recs[$disk[0]]['y1'] : 9999) : PHP_INT_MAX;
        $ys0 = $keys ? $ys[0] : PHP_INT_MAX;
        if ($yd <= $ys0)
        {
            $items[] = $disk[0];
            array_shift($disk);
        }
        else
        {
            $items[] = $keys[0];
            array_shift($keys);
            array_shift($ys);
        }
    }
    // The titles of the field the tiles show (mel_cv_desc: the record's title; mel_cv_fr_desc: the server's name), so
    // the captions follow it if the source changes.
    $titles = $sub = array();
    foreach ($items as $it)
        $titles[] = mel_one_line(is_int($it) ? $recs[$it]['title'] : $more[$it]['name']);
    foreach (mel_coll_fr_subs($titles) as $j => $t)
        $sub[$items[$j]] = $t;
    $v['items'] = $items;
    $v['srv'] = $more;
    $v['own'] = $own;
    $v['sub'] = $sub;
    return $v;
}

// The caption of the screen of franchise $c of view $v: its name (one line, mel_cv_title) when $v has the franchise,
// else (none of it on the disk: the movies of the server alone, or none) that of the plugin.
/**
 * @param MelCollView $v
 * @param string $c
 * @return string
 */
function mel_cv_fr_title($v, $c)
{
    return isset($v['fr'][$c]) ? mel_cv_title($v['fr'][$c]['title']) : '%tr%plugin_caption';
}

// The blocks of the head of the screen of a franchise of view $v in state $st and their gaps (as mel_cv_head_blocks),
// from the line content: the group fr_info of the panel ($info; null - that of the part of $st, mel_cv_fr_pane), -l-
// the posters of the wall (the ring m from it at least).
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
    return array(array($info), array('l'));
}

// The item of view $v whose part the panel of the screen of a franchise in state $st shows: the tile in focus; none (no
// tile) - null.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return int|string|null
 */
function mel_cv_fr_at($v, $st)
{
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
    foreach (mel_lib_genre_keys($r['genres']) as $name)
    {
        if ($name !== 'other')
            $g[] = mel_cv_genre_label($name, $lang);
    }
    return mel_cat_tile(array('id' => 'disk', 'name' => mel_cv_title($r['title']), 'type' => $r['type'],
        'year' => $r['y1'] > 0 ? strval($r['y1']) : '', 'runtime' => $r['dur'] > 0 ? $r['dur'] . 'min' : '',
        'imdbRating' => mel_cv_rate_text($r['rate']),
        'genres' => $g, 'englishTitle' => $r['orig']), $r['type']);
}

// The part of item $it of view $v the panel shows in language $lang: array(its tile of the catalog - of a movie not on
// the disk that of the server, of a part on the disk the one of the server matched to it (own of mel_cv_fr_view),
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
    return mel_catv_card_pic($c) ? array($c['bg'], $c['logo']) : array('', false);
}

// How high the group fr_info is: the block C1 (MelKit::c1_h) and the place of the line of the history under it
// (mel_catv_hist_slot) - one height whatever the part, so the wall under it never moves (review of stage 7).
/**
 * @return int
 */
function mel_cv_fr_info_h()
{
    return MelKit::c1_h() + mel_catv_hist_slot();
}

// The panel of the part of item $it of view $v (null: none - an empty place) in language $lang, as the info panel of
// the catalog shows its tile (mel_catv_info): array(the place title of the page - the title with no logo and the
// English name under it, none when the card has the logo -, the group fr_info - the block C1 (mel_catv_c1; MelKit::facts)
// with the line of the plates of the disk at its bottom of a part on the disk (mel_catv_disk_c1, as
// the catalog: owner 04.12.2026, the line wherever the disk is; none of a movie not on the disk) -s- the line of the
// history of a part on the disk watched or begun (mel_catv_hist_row; none - the block C1 takes its place, the
// description longer, as the catalog: owner 11.12.2026), mel_cv_fr_info_h high -, the picture of the card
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
    $d = $t ? mel_catv_disk_c1($t, is_int($it) ? $v['recs'][$it]['mid'] : null, $b, $lang) : array();
    if (!$under)
        $d['more'] = mel_catv_hist_slot();
    $places = mel_catv_c1_places($t ? $t['name'] : '', $t ? $t['englishTitle'] : '', $logo,
        MelKit::facts('info_facts', $d), $under ? array(array('s', $under)) : array());
    $info = MelKit::group('fr_info', MelKit::stack($places[1]['blocks'], $places[1]['gap'], 'franchise info'),
        array('w' => MEL_K_CARD_TEXT_W, 'h' => mel_cv_fr_info_h()));
    return array($places[0], $info, $bg);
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
        $ch[] = mel_gc_change('fr_bg', null, GCOMP_TRANSITION_NONE,
            MelKit::kids(MelKit::page_cut_bg('fr_bg', 'wide', 'row', $bg), 'fr_bg'));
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
// (mel_cv_fr_srv), some not on the disk or some of the parts on the disk (their panels: mel_cv_fr_pane) - the screen
// anew of memory in that state (MelCv::$load; the focus by the id of its tile), else nothing. A line of the log: the counts and the time, no title.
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
    // Kept for the screen: the screen built after the tick takes them (mel_cv_fr_hold), not asked again.
    MelCvFr::$srv[$url] = $srv !== null ? $srv : array();
    $v = mel_cv_fr_view($S['fr'], $srv !== null ? $srv : array());
    mel_log(sprintf('collection screen: franchise: %d movies of the server, %d not on the disk, %.0f ms',
        $srv !== null ? count($srv) : 0, count($v['srv']), (microtime(true) - $t) * 1000));
    if (!$v['srv'] && !$v['own'])
        return null;
    MelCv::$load[$url] = $raw;
    return mel_replace_act($url, mel_cv_fr_title($v, $S['fr']));
}

// POP UP of the screen of a franchise of view $v in state $st (screen $url): on a part on the disk of a pair the items
// of a title of the catalog (mel_catv_tile_menu, as on the wall of the collection: of no IMDb and no TMDB those of the
// row), none of the screen; on a movie not on the disk, a part of no item of a title (a pair none): none.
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
