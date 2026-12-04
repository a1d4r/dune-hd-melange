<?php
// The screen of the section "Коллекция" (layout B «Стена», knowledge of the data: collection.php): a GComps folder
// "coll" over the catalog, on the wide page of the UI kit - the title, the row of buttons «Подобрать», the order,
// «Наугад» with the counter at its right (the titles shown; « · медиатека обновляется» after it while the library is
// indexed), under that row the files of no card when there are some, the wall of posters (MelKit::poster)
// MEL_K_WALL_COLS a row.
// The way in: an icon on the strip of the catalog after "На TorrServer" and its item of POP UP, only when the collection
// has a title (mel_cv_on: of the index in memory, no read).
// The wall holds the rows top-2 .. top+4 of its window (2.5 on the screen); the ring of the focus moves over the two rows
// on the screen and the wall a row at its edge (G1, the owner 04.12.2026), with the animation of the shell: one
// change_gcomps a key - the rows that leave removed, those that come put in, the panel of the rows moved. The rows stand
// from a base MEL_CV_R rows above it, so no coordinate grows past ~31 000 px; a step farther than that, or of more than
// 2 rows, draws the window anew at the new base, with no animation. ENTER on a tile: the own card of its pair, of a title
// of no IMDb and no TMDB the card of the Dune (mel_cv_enter); a franchise, the buttons: none yet (stages 4-6). RETURN:
// from the wall not at its start - the wall to its start, the focus on «Подобрать»; else back to the catalog.
// The state of the screen is its sel_state (MelCvState: the filter, the order, the search, the id of the tile in focus -
// mel_coll_item_id, its place only a hint), the view of the data taken once a request (mel_coll_view).
// Needs collection.php, kit.php, view_catalog.php (mel_catv_lang, mel_catv_open_act, mel_catv_rate_text,
// mel_catv_runtime, mel_catv_invalidate), view_my_list.php (mel_mlv_is_screen, mel_mlv_key_acts), disk_row.php
// (mel_disk_enter), catalog_card.php (mel_card_open, MEL_CARD_DELAY), links.php (mel_pg_links), view_gcomps.php
// (mel_gc_plural), kit_ovl.php (mel_ovl_slot), parse.php (mel_img, mel_one_line), main.php. PHP 5.3.6,
// firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

define('MEL_CV_URL', 'coll');
// The icon of the strip and of its item of POP UP: Lucide hard-drive in the grey of the icons of the strip, 64x64, the
// glyph 48x48 at 8, 8 (the N of coll<N> goes up when it changes: the shell keeps a picture by its URL).
define('MEL_CV_ICON', 'plugin_file://img/coll1_logo.png');
define('MEL_CV_NO_POSTER', 'plugin_file://%shell_ext%/icons/no_movie_poster.png');
// The rows the window may go from its base before it is drawn anew (2 x 40 + 8 rows of 350: 30 800 px; 8 = MEL_CV_UP +
// MEL_CV_DOWN + 1).
define('MEL_CV_R', 40);
// The rows the window holds over the top and from it down (top-2 .. top+4).
define('MEL_CV_UP', 2);
define('MEL_CV_DOWN', 5);
// The rows of the wall on the screen the focus moves in (G1); the window of the wall is a row more (the facts under
// the second row, the third cut); a step of more rows draws the window anew.
define('MEL_CV_VIS', 2);
// num_steps of a change_gcomps.
define('MEL_CV_STEPS', 5);

class MelCv
{
    // By the address of a screen of the collection open (its keys tell it: from), the sel_state it was sent last
    // (mel_cv_sent) and the rev of the data (MelColl::$rev) it was built of: a key of another state (a php_server
    // started anew) or of other data - the screen built anew. Closed by RETURN - gone; those here are invalidated after
    // the player (mel_catv_mains_urls).
    /** @var array<string, array{st: string, rev: int}> */
    public static $shown = array();
}

// The collection has a title to show (mel_lib_titles: of the index in memory, of the pairs; no read of folder_movies).
/**
 * @return bool
 */
function mel_cv_on()
{
    return count(mel_lib_titles()) > 0;
}

// The open of the screen from screen $from: over it, in place of a screen of Fav (as mel_mlv_open).
/**
 * @param string $from
 * @return MelAction
 */
function mel_cv_open($from)
{
    $replace = mel_mlv_is_screen($from);
    mel_log('collection screen: open' . ($replace ? ' in place' : ''));
    $caption = mel_tr(mel_catv_lang(), 'coll_title');
    return $replace ? mel_replace_act(MEL_CV_URL, $caption) : mel_catv_open_act(MEL_CV_URL, $caption);
}

// The state of a new screen: no filter, by title, the focus on the first tile.
/**
 * @return MelCvState
 */
function mel_cv_state0()
{
    return array('f' => array(), 's' => 'title', 'q' => '', 'id' => '', 'at' => 0, 'z' => 'wall', 'b' => 0, 'c' => 0,
        'top' => 0, 'base' => 0);
}

// The state of sel_state $raw (JSON of mel_cv_state0), null for none or another.
/**
 * @param mixed $raw
 * @return MelCvState|null
 */
function mel_cv_parse($raw)
{
    $j = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($j))
        return null;
    $st = mel_cv_state0();
    foreach ($st as $k => $v)
    {
        if (!isset($j[$k]) || gettype($j[$k]) !== gettype($v))
            return null;
    }
    $f = array();
    foreach ($j['f'] as $k => $m)
    {
        if (is_string($k) && is_int($m))
            $f[$k] = $m;
    }
    if (!in_array($j['z'], array('wall', 'btn'), true))
        return null;
    return array('f' => $f, 's' => strval($j['s']), 'q' => strval($j['q']), 'id' => strval($j['id']),
        'at' => max(0, intval($j['at'])), 'z' => strval($j['z']), 'b' => max(0, intval($j['b'])),
        'c' => max(0, min(MEL_K_WALL_COLS - 1, intval($j['c']))), 'top' => max(0, intval($j['top'])),
        'base' => max(0, intval($j['base'])));
}

// The rows of the wall of view $v (mel_coll_view).
/**
 * @param MelCollView $v
 * @return int
 */
function mel_cv_nrows($v)
{
    return (int) ceil(count($v['items']) / MEL_K_WALL_COLS);
}

// The top a row may have: the last two rows on the screen.
/**
 * @param MelCollView $v
 * @return int
 */
function mel_cv_max_top($v)
{
    return max(0, mel_cv_nrows($v) - MEL_CV_VIS);
}

// The rows of the window at top $top of $n rows, [lo, hi).
/**
 * @param int $top
 * @param int $n
 * @return array{int, int}
 */
function mel_cv_win($top, $n)
{
    return array(max(0, $top - MEL_CV_UP), min($n, $top + MEL_CV_DOWN));
}

// State $st fitted to view $v in language $lang: the button one of mel_cv_btns; the place of the tile of its id
// (mel_coll_item_at, its place a hint; gone - that place), its id anew; the top kept when the row of the focus is on
// the screen with it, else that row first; the base the top; no tile - the focus on the buttons.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return MelCvState
 */
function mel_cv_fit($v, $st, $lang)
{
    $st['b'] = min($st['b'], count(mel_cv_btns($st, $lang)) - 1);
    $at = mel_coll_item_at($v, $st['id'], $st['at']);
    if ($at < 0)
        return array_merge($st, array('id' => '', 'at' => 0, 'z' => 'btn', 'top' => 0, 'base' => 0));
    $st['at'] = $at;
    $st['id'] = mel_coll_item_id($v, $v['items'][$at]);
    $row = intval($at / MEL_K_WALL_COLS);
    if ($st['top'] > mel_cv_max_top($v) || $row < $st['top'] || $row >= $st['top'] + MEL_CV_VIS)
        $st['top'] = min($row, mel_cv_max_top($v));
    $st['base'] = $st['top'];
    return $st;
}

// The picture of a poster of address $url: of http(s) with the cache of the shell (mel_img, as mel_catv_poster), any other
// (none, file://, plugin_file://, a path) that of the shell.
/**
 * @param string $url
 * @return string
 */
function mel_cv_poster($url)
{
    $u = mel_img($url);
    return $u !== '' ? $u : MEL_CV_NO_POSTER;
}

// The title of a tile of name $s: one line (mel_one_line), none or of spaces alone '-', as the row "На диске".
/**
 * @param string $s
 * @return string
 */
function mel_cv_title($s)
{
    $t = mel_one_line($s);
    return $t !== '' ? $t : '-';
}

// The description of the tile of item $it of view $v (MelKit::poster) in language $lang: of a record its poster
// (mel_cv_poster), the rating IMDb, the badges of the history as the stickers of the catalog (mel_pg_stickers: the
// episode, the tick, the bar, the clock of a next episode not out yet), the title (mel_cv_title), the facts - a movie
// the year and the length, a series the word and its years; of a franchise its poster, the parts on the disk, the tick
// when all are watched.
/**
 * @param MelCollView $v
 * @param int|string $it
 * @param string $lang
 * @return MelKitPoster
 */
function mel_cv_desc($v, $it, $lang)
{
    if (is_string($it))
    {
        $fr = $v['fr'][$it];
        $all = true;
        foreach ($fr['parts'] as $i)
            $all = $all && !mel_coll_unwatched($v['seen'], $v['recs'][$i]['mid']);
        return array('url' => mel_cv_poster($fr['icon']), 'rate' => '', 'parts' => count($fr['parts']), 'watched' => $all,
            'ep' => '', 'share' => -1.0, 'soon' => false, 'title' => mel_cv_title($fr['title']), 'facts' => '');
    }
    $r = $v['recs'][$it];
    $d = array('url' => mel_cv_poster($r['poster']),
        'rate' => $r['rate'] > 0 ? mel_catv_rate_text(sprintf('%d.%d', intval($r['rate'] / 10), $r['rate'] % 10)) : '',
        'parts' => 0, 'watched' => false, 'ep' => '', 'share' => -1.0, 'soon' => false, 'title' => mel_cv_title($r['title']));
    $years = $r['y1'] ? ($r['y2'] > $r['y1'] ? "{$r['y1']}\xE2\x80\x93{$r['y2']}" : strval($r['y1'])) : '';
    $facts = $r['type'] === 'series' ? array(mel_tr($lang, 'coll_series'), $years) :
        array($years, $r['dur'] > 0 ? mel_catv_runtime($r['dur'] . 'min', $lang) : '');
    $d['facts'] = implode(" \xC2\xB7 ", array_filter($facts, 'strlen'));
    if (isset($v['seen'][$r['mid']]))
    {
        $b = $v['seen'][$r['mid']]['b'];
        $ep = $b['e'] >= 0 && !$b['all'];
        $d['ep'] = $ep ? "S{$b['s']} E{$b['e']}" : '';
        $d['soon'] = $ep && isset($b['soon']);
        $d['watched'] = $b['all'] || ($b['watched'] && !$ep);
        if (!$ep || (!$b['watched'] && !$b['next']))
            $d['share'] = $b['watched'] || $b['all'] ? 1.0 : ($b['len'] > 0 ? min($b['pos'], $b['len']) / $b['len'] : 0.0);
    }
    return $d;
}

// The tile $j (a place of the items) of view $v, in focus $on: the group "t<j>" of its poster, as wide as the poster and
// as high as a row - a key changes its children.
/**
 * @param MelCollView $v
 * @param int $j
 * @param bool $on
 * @param string $lang
 * @return MelKitItem
 */
function mel_cv_tile($v, $j, $on, $lang)
{
    return MelKit::group("t$j", MelKit::poster(mel_cv_desc($v, $v['items'][$j], $lang), $on),
        array('w' => MEL_K_WALL_POSTER_W, 'h' => MEL_K_WALL_STEP));
}

// The children of the panel of item $it (a group: its one component).
/**
 * @param MelKitItem $it
 * @return list<MelGcComp>
 */
function mel_cv_kids($it)
{
    return $it['defs'][0][GComponentDef::specific_def][GCompPanelDef::children];
}

// The tile in focus of state $st on the wall of view $v: its place, -1 none (the buttons, no tile).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return int
 */
function mel_cv_on_tile($v, $st)
{
    return $st['z'] === 'wall' && $v['items'] ? $st['at'] : -1;
}

// The panel "r<k>" of row $k of the wall of view $v in state $st, at its line from the base (MEL_CV_R above it).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param int $k
 * @param string $lang
 * @return MelGcComp
 */
function mel_cv_row($v, $st, $k, $lang)
{
    $on = mel_cv_on_tile($v, $st);
    $tiles = array();
    for ($j = $k * MEL_K_WALL_COLS; $j < min(count($v['items']), ($k + 1) * MEL_K_WALL_COLS); $j++)
        $tiles[] = mel_cv_tile($v, $j, $j === $on, $lang);
    $row = MelKit::row($tiles, MEL_K_WALL_GAP, 'wall row');
    return mel_gc_panel("r$k", MelKit::list_line_place(MelKit::wall_list(), $k - $st['base'] + MEL_CV_R), $row['defs']);
}

// The geometry of the panel of the rows of the wall in state $st: its top row first, the rows from the base.
/**
 * @param MelCvState $st
 * @return MelGcGeom
 */
function mel_cv_rows_geom($st)
{
    return MelKit::list_place(MelKit::wall_list(), 2 * MEL_CV_R + MEL_CV_UP + MEL_CV_DOWN + 1,
        $st['top'] - $st['base'] + MEL_CV_R);
}

// The rows of the window of state $st (mel_cv_win): the children of the panel of the rows.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_cv_rows($v, $st, $lang)
{
    list($lo, $hi) = mel_cv_win($st['top'], mel_cv_nrows($v));
    $rows = array();
    for ($k = $lo; $k < $hi; $k++)
        $rows[] = mel_cv_row($v, $st, $k, $lang);
    return $rows;
}

// The geometry of the ring of the focus of state $st: the poster in focus on the screen (none: the first).
/**
 * @param MelCvState $st
 * @return MelGcGeom
 */
function mel_cv_ring_geom($st)
{
    return MelKit::wall_cell_place(intval($st['at'] / MEL_K_WALL_COLS) - $st['top'], $st['at'] % MEL_K_WALL_COLS);
}

// The children of the ring: the ring of a poster when a tile is in focus.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return list<MelGcComp>
 */
function mel_cv_ring_kids($v, $st)
{
    if (mel_cv_on_tile($v, $st) < 0)
        return array();
    $r = MelKit::bar('ring', MEL_K_WALL_POSTER_W, MEL_K_WALL_POSTER_H);
    return $r['defs'];
}

// The buttons of the row of the screen of state $st in language $lang, in their order: id (what ENTER on it asks, $do
// of mel_cv_step), label, icon - «Подобрать», the order (of $st: by title alone yet), «Наугад»; none of them works yet
// (stages 4 and 5). Of them the drawing, the widths, their count and ENTER.
/**
 * @param MelCvState $st
 * @param string $lang
 * @return list<array{id: string, label: string, icon: string}>
 */
function mel_cv_btns($st, $lang)
{
    return array(array('id' => 'pick', 'label' => mel_tr($lang, 'coll_pick'), 'icon' => 'k_icon_sliders-horizontal'),
        array('id' => 'sort', 'label' => mel_tr($lang, 'coll_sort_title'), 'icon' => 'k_icon_arrow-up-down'),
        array('id' => 'random', 'label' => mel_tr($lang, 'coll_random'), 'icon' => 'k_icon_shuffle'));
}

// The buttons of mel_cv_btns drawn, the one of $st['b'] in focus when the focus is on them.
/**
 * @param MelCvState $st
 * @param string $lang
 * @return list<MelKitItem>
 */
function mel_cv_buttons($st, $lang)
{
    $out = array();
    foreach (mel_cv_btns($st, $lang) as $i => $b)
        $out[] = MelKit::button($b['label'], $b['icon'], $st['z'] === 'btn' && $st['b'] === $i ? 'focus' : '');
    return $out;
}

// The row of the buttons as wide as the wall, the counter at its right: "831 фильм и сериал" (the titles shown, a
// franchise of the wall its parts), " · медиатека обновляется" after it while the library is indexed (owner 04.12.2026)
// - the group coll_btns. The counter is cut with "…" to what is left of the row past the buttons.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return MelKitItem
 */
function mel_cv_head_row($v, $st, $lang)
{
    $count = str_replace('{n}', strval($v['n']), mel_gc_plural($lang, $v['n'], 'coll_count'));
    if (mel_coll_busy())
        $count .= " \xC2\xB7 " . mel_tr($lang, 'coll_updating');
    $l = MelKit::wall_list();
    $buttons = mel_cv_buttons($st, $lang);
    // The gaps s of the row: between the buttons, the spring and the counter.
    $room = $l['w'] - (count($buttons) + 1) * MEL_K_GAP_S;
    foreach ($buttons as $b)
        $room -= $b['x1'] - $b['x0'];
    $items = array_merge($buttons, array(MelKit::spring(),
        MelKit::text($count, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => $room))));
    return MelKit::group('coll_btns', MelKit::row($items, 's', 'coll buttons', array('w' => $l['w'])));
}

// The line of the files of no card under the row of the buttons, whole, in the grey of a caption (owner 04.12.2026:
// "12 файлов не опознаны — привяжите их в «Моей коллекции» Дюны"); none of them - null, no line.
/**
 * @param string $lang
 * @return MelKitItem|null
 */
function mel_cv_unknown_line($lang)
{
    $n = mel_coll_unknown();
    if ($n <= 0)
        return null;
    return MelKit::text(str_replace('{n}', strval($n), mel_gc_plural($lang, $n, 'coll_unknown')), MEL_K_PX_CAPTION,
        MEL_K_C_TEXT3, array('id' => 'coll_unknown'));
}

// The window of the screen of state $st of view $v: on the wide page (MelKit::page) from the left margin the title
// «Коллекция», -m- the row of the buttons (mel_cv_head_row), -xs- the line of the files of no card when there are some
// (mel_cv_unknown_line: the wall lower by it), -l- the wall (MelKit::wall_box of MEL_CV_VIS + 1 rows: the
// panel of the rows, the ring; a column of the letters of stage 4 goes in that block too); an empty collection: the
// title and «В медиатеке Дюны пока нет фильмов» in the middle, no buttons. Last, the slot of an overlay (mel_ovl_slot:
// the panels of stage 4).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_cv_window($v, $st, $lang)
{
    $title = MelKit::text(mel_tr($lang, 'coll_title'), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1);
    if (!$v['total'])
        $places = array(array('id' => 'head', 'cols' => array(1, 12), 'blocks' => array($title)),
            array('id' => 'empty', 'cols' => array(1, 12), 'align' => 'center', 'line' => 'content',
                'blocks' => array(MelKit::text(mel_tr($lang, 'coll_empty'), MEL_K_PX_ROW, MEL_K_C_TEXT2))));
    else
    {
        $wall = MelKit::wall_box(MEL_CV_VIS + 1, array(
            mel_gc_panel('rows', mel_cv_rows_geom($st), mel_cv_rows($v, $st, $lang)),
            mel_gc_panel('ring', mel_cv_ring_geom($st), mel_cv_ring_kids($v, $st))));
        $unknown = mel_cv_unknown_line($lang);
        $blocks = $unknown !== null ? array($title, mel_cv_head_row($v, $st, $lang), $unknown, $wall)
            : array($title, mel_cv_head_row($v, $st, $lang), $wall);
        $places = array(array('id' => 'head', 'cols' => array(1, 12),
            'gap' => $unknown !== null ? array('m', 'xs', 'l') : array('m', 'l'), 'blocks' => $blocks));
    }
    $page = MelKit::page('wide', 'coll', array(), $places);
    $defs = $page['defs'];
    $defs[] = mel_ovl_slot();
    return array(
        GCompWindowDef::background_color => 'rgb(0,0,0)',
        GCompWindowDef::background_url => null,
        GCompWindowDef::async_loading_background => false,
        GCompWindowDef::comp_defs => $defs,
        GCompWindowDef::ui_state => null,
        GCompWindowDef::not_loaded_background_url => null,
        GCompWindowDef::playback_bg_alpha => -1,
        GCompWindowDef::background_fit_def => null,
        GCompWindowDef::small_state_text => null,
        GCompWindowDef::opaque_background => true);
}

// The keys of screen $url: the arrows, P+/P-, ENTER, RETURN, each with the address of its screen (from); ENTER (a card)
// "Подождите" after MEL_CARD_DELAY, as ENTER on a tile of the catalog. Then Fav 1, Fav 2 and the search key
// (mel_mlv_key_acts): a change_behaviour of these actions keeps them.
/**
 * @param string $url
 * @return array<string, MelAction>
 */
function mel_cv_acts($url)
{
    $acts = array();
    foreach (array(GUI_EVENT_KEY_UP => 'up', GUI_EVENT_KEY_DOWN => 'down', GUI_EVENT_KEY_LEFT => 'left',
        GUI_EVENT_KEY_RIGHT => 'right', GUI_EVENT_KEY_P_PLUS => 'pgup', GUI_EVENT_KEY_P_MINUS => 'pgdn',
        GUI_EVENT_KEY_ENTER => 'enter', GUI_EVENT_KEY_RETURN => 'return') as $ev => $k)
        $acts[$ev] = mel_input('coll_key', array('k' => $k, 'from' => $url),
            $k === 'enter' ? MEL_CARD_DELAY : MEL_DELAY_INPUT);
    return $acts + mel_mlv_key_acts($url);
}

// The state $st sent to screen $url (a view, a change_gcomps): its JSON, kept as the one of that screen (MelCv::$shown).
/**
 * @param string $url
 * @param MelCvState $st
 * @return string
 */
function mel_cv_sent($url, $st)
{
    $json = json_encode($st);
    MelCv::$shown[$url] = array('st' => $json, 'rev' => MelColl::$rev);
    return $json;
}

// The view of the data of state $st: the one call of mel_coll_view of a request.
/**
 * @param MelCvState $st
 * @return MelCollView
 */
function mel_cv_view($st)
{
    return mel_coll_view($st['f'], $st['s'], $st['q']);
}

// get_folder_view of screen $url ("coll"): the state of its sel_state $sel_state (back from a card: the same tile, the
// same filter; none - a new screen) fitted to the data now (mel_cv_fit). A line of the log: the counts, the components,
// the time and the memory, no title.
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_cv_folder_view($url, $sel_state)
{
    $t = microtime(true);
    $st = mel_cv_parse($sel_state);
    $st = $st !== null ? $st : mel_cv_state0();
    $v = mel_cv_view($st);
    $lang = mel_catv_lang();
    $st = mel_cv_fit($v, $st, $lang);
    $win = mel_cv_window($v, $st, $lang);
    $json = mel_cv_sent($url, $st);
    mel_log(sprintf('collection screen: %d of %d titles, %d tiles, %d comps, at %d top %d, %.0f ms, %.1f MB', $v['n'],
        $v['total'], count($v['items']), mel_cv_count($win[GCompWindowDef::comp_defs]), $st['at'], $st['top'],
        (microtime(true) - $t) * 1000, memory_get_usage() / 1048576));
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => $win,
            PluginGCompsFolderView::sel_state => $json,
            PluginGCompsFolderView::actions => mel_cv_acts($url),
            PluginGCompsFolderView::timer => null));
}

// The components of $defs, those in panels too.
/**
 * @param list<MelGcComp> $defs
 * @return int
 */
function mel_cv_count($defs)
{
    $n = 0;
    foreach ($defs as $d)
    {
        $n++;
        if ($d[GComponentDef::kind] === GCOMPONENT_PANEL)
            $n += mel_cv_count($d[GComponentDef::specific_def][GCompPanelDef::children]);
    }
    return $n;
}

// The top of the wall of view $v for the row in focus $row after a step of $drow rows from state $st (G1): as it was
// while that row is on the screen, else that row at the edge it went past; P+/P- move the top with the focus.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param int $row
 * @param int $drow
 * @return int
 */
function mel_cv_top($v, $st, $row, $drow)
{
    $t = abs($drow) > 1 ? $st['top'] + $drow : $st['top'];
    if ($row < $t)
        $t = $row;
    if ($row > $t + MEL_CV_VIS - 1)
        $t = $row - MEL_CV_VIS + 1;
    return max(0, min($t, mel_cv_max_top($v)));
}

// The button of the row over column $col of the wall: the one nearest to the middle of its poster (mel_cv_buttons, their
// gap s).
/**
 * @param MelCvState $st
 * @param int $col
 * @param string $lang
 * @return int
 */
function mel_cv_btn_over($st, $col, $lang)
{
    $mid = $col * (MEL_K_WALL_POSTER_W + MEL_K_WALL_GAP) + MEL_K_WALL_POSTER_W / 2;
    $x = 0;
    $best = 1e9;
    $out = 0;
    foreach (mel_cv_buttons($st, $lang) as $i => $b)
    {
        $w = $b['x1'] - $b['x0'];
        if (abs($x + $w / 2 - $mid) < $best)
            list($best, $out) = array(abs($x + $w / 2 - $mid), $i);
        $x += $w + MEL_K_GAP_S;
    }
    return $out;
}

// Key $k (an arrow, P+/P-) on the wall of view $v from state $st (the focus on tile $st['at']): the new place and top
// (mel_cv_top), or the edge the key leaves the wall by - 'up' (↑ from the first row), 'right' (→ from the last tile;
// the column of the letters of stage 4). ←/→ go across the ends of the rows; a key of no step: the place as it is.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $k
 * @return array{at: int, top: int}|string
 */
function mel_cv_wall_step($v, $st, $k)
{
    $n = count($v['items']);
    $cols = MEL_K_WALL_COLS;
    $i = $st['at'];
    $row = intval($i / $cols);
    $col = $i % $cols;
    $nr = mel_cv_nrows($v);
    $drow = 0;
    if ($k === 'up' && $row === 0)
        return 'up';
    if ($k === 'right' && $i >= $n - 1)
        return 'right';
    if ($k === 'up')
        list($i, $drow) = array($i - $cols, -1);
    elseif ($k === 'down' && $row < $nr - 1)
        list($i, $drow) = array(min($i + $cols, $n - 1), 1);
    elseif ($k === 'left' && $i > 0)
        $i--;
    elseif ($k === 'right')
        $i++;
    elseif ($k === 'pgdn' || $k === 'pgup')
    {
        $nrow = $k === 'pgdn' ? min($row + MEL_CV_VIS, $nr - 1) : max($row - MEL_CV_VIS, 0);
        list($i, $drow) = array(min($nrow * $cols + $col, $n - 1), $nrow - $row);
    }
    return array('at' => $i, 'top' => mel_cv_top($v, $st, intval($i / $cols), $drow));
}

// State $st of view $v after key $k, the zones of the screen over their steps: the new state and what the key asks
// beyond it in $do - enter (ENTER on a tile), the id of a button (ENTER on it, mel_cv_btns), close (RETURN back to the
// catalog), '' nothing more. The buttons: ←/→ along them, ↓ to the wall; the wall: mel_cv_wall_step, its edge up - to
// the button over the column, right - nothing yet.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $k
 * @param string $lang
 * @param string|null $do
 * @param-out string $do
 * @return MelCvState
 */
function mel_cv_step($v, $st, $k, $lang, &$do = null)
{
    $do = '';
    $n = count($v['items']);
    // An empty collection: no buttons on the screen, no wall - RETURN back, the other keys nothing.
    if (!$v['total'])
    {
        $do = $k === 'return' ? 'close' : '';
        return $st;
    }
    if ($k === 'return')
    {
        if ($st['z'] === 'btn' || $st['top'] === 0 || !$n)
        {
            $do = 'close';
            return $st;
        }
        return array_merge($st, array('z' => 'btn', 'b' => 0, 'c' => 0, 'at' => 0, 'top' => 0,
            'id' => mel_coll_item_id($v, $v['items'][0])));
    }
    if ($st['z'] === 'btn')
    {
        $btns = mel_cv_btns($st, $lang);
        if ($k === 'enter')
            $do = $btns[$st['b']]['id'];
        elseif ($k === 'left' || $k === 'right')
            $st['b'] = max(0, min(count($btns) - 1, $st['b'] + ($k === 'left' ? -1 : 1)));
        elseif ($k === 'down' && $n)
        {
            $st['z'] = 'wall';
            $st['at'] = min($st['top'] * MEL_K_WALL_COLS + $st['c'], $n - 1);
        }
        $st['id'] = $n ? mel_coll_item_id($v, $v['items'][$st['at']]) : '';
        return $st;
    }
    if ($k === 'enter')
    {
        $do = 'enter';
        return $st;
    }
    $w = mel_cv_wall_step($v, $st, $k);
    if ($w === 'up')
    {
        $col = $st['at'] % MEL_K_WALL_COLS;
        return array_merge($st, array('z' => 'btn', 'b' => mel_cv_btn_over($st, $col, $lang), 'c' => $col));
    }
    if (is_string($w))
        return $st;
    return array_merge($st, $w, array('id' => mel_coll_item_id($v, $v['items'][$w['at']])));
}

// The changes of the wall from the screen of state $S to that of $N of view $v; $N['base'] set; $info of them for the
// log. The top moved within the window: the rows that leave removed, those that come put in after the rows kept, the
// rows moved with the animation; farther (a jump of more than MEL_CV_VIS rows, past MEL_CV_R from the base): the window
// anew at the base of the new top, no animation. Then the tiles out of focus and in focus (a row put in is built so),
// the ring.
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @param string|null $info
 * @param-out string $info
 * @return list<MelGcChange>
 */
function mel_cv_wall_changes($v, $S, &$N, $lang, &$info = null)
{
    $ch = array();
    $info = '';
    $nr = mel_cv_nrows($v);
    $N['base'] = $S['base'];
    $full = abs($N['top'] - $S['top']) > MEL_CV_VIS || $N['top'] - MEL_CV_UP < $N['base'] - MEL_CV_R ||
        $N['top'] + MEL_CV_DOWN > $N['base'] + MEL_CV_R + MEL_CV_UP + MEL_CV_DOWN + 1;
    list($olo, $ohi) = mel_cv_win($S['top'], $nr);
    list($lo, $hi) = mel_cv_win($N['top'], $nr);
    if ($full)
    {
        $N['base'] = $N['top'];
        $ch[] = mel_gc_change('rows', mel_cv_rows_geom($N), GCOMP_TRANSITION_NONE, mel_cv_rows($v, $N, $lang));
        $info = 'redraw';
        $olo = $ohi = -1;
    }
    elseif ($N['top'] !== $S['top'])
    {
        $add = array();
        for ($k = $olo; $k < $ohi; $k++)
        {
            if ($k < $lo || $k >= $hi)
            {
                $x = mel_gc_change("r$k", null, GCOMP_TRANSITION_NONE);
                $x[ChangeGCompDef::remove] = true;
                $ch[] = $x;
            }
        }
        for ($k = $lo; $k < $hi; $k++)
        {
            if ($k < $olo || $k >= $ohi)
                $add[] = mel_cv_row($v, $N, $k, $lang);
        }
        $x = mel_gc_change('rows', mel_cv_rows_geom($N), GCOMP_TRANSITION_DEFAULT, $add ? $add : null);
        if ($add)
        {
            // The rows come in after the last row kept, up too: the place among the children is not that on the screen
            // (each row has its line), and after none (null) is not proven with the merge.
            $x[ChangeGCompDef::children_merge_mode] = true;
            $x[ChangeGCompDef::children_insert_after_id] = 'r' . (min($hi, $ohi) - 1);
        }
        $ch[] = $x;
        $info = sprintf('rows -%d +%d', count($ch) - 1, count($add));
    }
    $oon = mel_cv_on_tile($v, $S);
    $non = mel_cv_on_tile($v, $N);
    if (!$full && $oon !== $non)
    {
        foreach (array(array($oon, false), array($non, true)) as $q)
        {
            $k = intval($q[0] / MEL_K_WALL_COLS);
            if ($q[0] < 0 || $k < $lo || $k >= $hi || $k < $olo || $k >= $ohi)
                continue;
            $ch[] = mel_gc_change("t{$q[0]}", null, GCOMP_TRANSITION_NONE, mel_cv_kids(mel_cv_tile($v, $q[0], $q[1], $lang)));
        }
    }
    if ($non >= 0)
    {
        $tr = $oon >= 0 && !$full ? GCOMP_TRANSITION_DEFAULT : GCOMP_TRANSITION_NONE;
        $ch[] = mel_gc_change('ring', mel_cv_ring_geom($N), $tr, $oon >= 0 ? null : mel_cv_ring_kids($v, $N));
    }
    elseif ($oon >= 0)
        $ch[] = mel_gc_change('ring', null, GCOMP_TRANSITION_NONE, array());
    return $ch;
}

// The changes of the head from the screen of state $S to that of $N of view $v: the row of the buttons anew when the
// focus came onto them, left them or moved along them.
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @return list<MelGcChange>
 */
function mel_cv_head_changes($v, $S, $N, $lang)
{
    if ($S['z'] === $N['z'] && $S['b'] === $N['b'])
        return array();
    return array(mel_gc_change('coll_btns', null, GCOMP_TRANSITION_NONE, mel_cv_kids(mel_cv_head_row($v, $N, $lang))));
}

// The changes from the screen of state $S to that of $N of view $v: those of the wall (mel_cv_wall_changes: $N['base']
// set, $info), then those of the head.
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @param string|null $info
 * @param-out string $info
 * @return list<MelGcChange>
 */
function mel_cv_changes($v, $S, &$N, $lang, &$info = null)
{
    $ch = mel_cv_wall_changes($v, $S, $N, $lang, $info);
    return array_merge($ch, mel_cv_head_changes($v, $S, $N, $lang));
}

// ENTER on the tile of title $mid: the own card of its pair (mel_disk_enter of the row "На диске": no pair yet - of the
// shell, else one request now); the Dune knows no IMDb and no TMDB of it (a pair none, of before or of that request) -
// the card of the Dune (mel_card_open), not the error of the row.
/**
 * @param string $mid
 * @param string $lang
 * @return MelAction
 */
function mel_cv_enter($mid, $lang)
{
    $links = mel_pg_links();
    $a = isset($links[$mid]['none']) ? null : mel_disk_enter($mid, $lang);
    $links = mel_pg_links();
    if (isset($links[$mid]['none']))
    {
        mel_log('collection screen: ENTER: the card of the Dune (no IMDb, no TMDB)');
        return mel_card_open($mid);
    }
    return $a;
}

// RETURN back from screen $url: closed, no longer open (MelCv::$shown: not invalidated after the player).
/**
 * @param string $url
 * @return MelAction
 */
function mel_cv_close($url)
{
    unset(MelCv::$shown[$url]);
    return array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
        GuiAction::data => array(CloseAndRunActionData::post_action => null));
}

// coll_key ($in->k) on screen $in->from: its state of parent_sel_state (another than the one sent last to that screen,
// or the data changed since: the screen built anew, the key not done), the view taken once, the step, its changes in one change_gcomps;
// ENTER on a tile - its card, RETURN back - close_and_run. A line of the log: the key, the places, the changes, the
// time and the memory, no title.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_cv_input($in, $control)
{
    $k = isset($in->k) && is_string($in->k) ? $in->k : '';
    if ($control !== 'coll_key' || !in_array($k, array('up', 'down', 'left', 'right', 'pgup', 'pgdn', 'enter', 'return'), true))
        return null;
    $t = microtime(true);
    $url = isset($in->from) && is_string($in->from) && $in->from !== '' ? $in->from : MEL_CV_URL;
    $raw = isset($in->parent_sel_state) ? $in->parent_sel_state : null;
    $S = mel_cv_parse($raw);
    $v = mel_cv_view($S !== null ? $S : mel_cv_state0());
    $sent = isset(MelCv::$shown[$url]) ? MelCv::$shown[$url] : null;
    if ($S === null || !$sent || $sent['st'] !== $raw || $sent['rev'] !== MelColl::$rev)
    {
        if ($k === 'return')
            return mel_cv_close($url);
        mel_log("collection screen: key $k: the screen is old, built anew");
        return mel_catv_invalidate($url);
    }
    $lang = mel_catv_lang();
    $N = mel_cv_step($v, $S, $k, $lang, $do);
    if ($do === 'close')
    {
        mel_log('collection screen: back to the catalog');
        return mel_cv_close($url);
    }
    if ($do === 'enter')
    {
        $it = $v['items'][$S['at']];
        if (is_string($it))
        {
            mel_log('collection screen: ENTER on a franchise: not yet');
            return null;
        }
        return mel_cv_enter($v['recs'][$it]['mid'], $lang);
    }
    if ($do !== '')
    {
        mel_log("collection screen: ENTER on the button $do: not yet");
        return null;
    }
    $ch = mel_cv_changes($v, $S, $N, $lang, $info);
    $json = mel_cv_sent($url, $N);
    mel_log(sprintf('collection screen: key %s: at %d->%d top %d->%d%s, %d changes, %.1f ms, %.1f MB', $k, $S['at'],
        $N['at'], $S['top'], $N['top'], $info !== '' ? ", $info" : '', count($ch), (microtime(true) - $t) * 1000,
        memory_get_usage() / 1048576));
    return array(
        GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID,
        GuiAction::data => array(
            ChangeGCompsActionData::change_defs => $ch,
            ChangeGCompsActionData::num_steps => MEL_CV_STEPS,
            ChangeGCompsActionData::sel_state => $json));
}
