<?php
// The screen "Что посмотреть" (a filter of the catalog on the server; the data, the row and its listing: pick.php): a
// GComps folder "pick" over the catalog, on the wide page of the UI kit as «Коллекция» - the title by the type of the
// filter («Что посмотреть: фильмы»), the row of the buttons «Подобрать», the order («По рейтингу») and the chips of
// the conditions on (in the order of the fields, the options in the order of their tables; those that do not fit one
// chip «+N»), the wall of the tiles of the listing (view_coll_wall.php, its tile of the catalog: mel_cv_cat_desc).
// The way in: the icon on the strip of the catalog before the magnifier and its item of POP UP (of the tab "TV" too);
// the type and the fields are those chosen last (MelPick::$state, pick.json), whatever the tab.
// The first page is loaded by get_folder_view of the screen within MEL_CATV_GRID_S (mel_pick_load, a fresh copy of
// it with no request), the shell shows «Подключение…» meanwhile (probe 12.12.2026). No tile: in the middle of the place
// of the wall «Ничего не нашлось» and «Сбросить фильтр» (no condition: no button), or after a failure with no copy «Не
// загрузилось» and «Повторить» - both the screen anew by the way of the open.
// Keys: the wall as that of «Коллекция» (mel_cv_wall_step), ↑ from its first row onto the button over the column;
// ENTER on a tile - its card (mel_card_enter), POP UP on it the items of a title of the catalog (mel_catv_tile_menu),
// then «Сбросить фильтр» with conditions; RETURN from the wall not at its start - to its start, the focus on
// «Подобрать», else back. The state of the screen is its sel_state (MelCvState of the wall with the blob it was built
// of): another blob than that of the filter now - the screen from the start of the wall.
// Needs pick.php, view_coll_wall.php, view_coll.php (mel_cv_state0, mel_cv_parse, mel_cv_btn_item, mel_cv_btn_w,
// mel_cv_more, mel_cv_change_act), view_catalog.php, view_my_list.php (mel_mlv_is_screen, mel_mlv_key_acts),
// catalog_card.php (mel_card_enter, MEL_CARD_DELAY), playback.php (mel_replace_act), kit.php, main.php. PHP 5.3.6,
// firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

define('MEL_PK_URL', 'pick');
// The icon of the strip and of its item of POP UP: Lucide sliders-horizontal in the grey of the icons of the strip,
// 64x64, the glyph 48x48 at 8, 8 (as MEL_CV_ICON).
define('MEL_PK_ICON', 'plugin_file://img/pick1_logo.png');
// The tiles the open asks at most: the first page (lead 12.12.2026, the operation within MEL_CATV_GRID_S).
define('MEL_PK_PAGE', 20);

class MelPk
{
    // By the address of the screen open, the sel_state it was sent last (st) and the one the shell gave its view
    // (given; null none): another state - the screen built anew.
    /** @var array<string, array{st: string, given: string|null}> */
    public static $shown = array();
}

// The open of the screen from screen $from: over it, in place of a screen of Fav (as mel_cv_open).
/**
 * @param string $from
 * @return MelAction
 */
function mel_pk_open($from)
{
    $replace = mel_mlv_is_screen($from);
    mel_log('pick screen: open' . ($replace ? ' in place' : ''));
    $caption = mel_tr(mel_catv_lang(), 'pick_title');
    return $replace ? mel_replace_act(MEL_PK_URL, $caption) : mel_catv_open_act(MEL_PK_URL, $caption);
}

// The state of sel_state $raw: the state of the wall (mel_cv_parse) and the blob it was built of; null none or another.
/**
 * @param mixed $raw
 * @return array{MelCvState, string}|null
 */
function mel_pk_parse($raw)
{
    $st = mel_cv_parse($raw);
    $j = $st !== null ? json_decode(strval($raw), true) : null;
    return $st !== null && $st['fr'] === '' && isset($j['blob']) && is_string($j['blob']) ? array($st, $j['blob']) : null;
}

// The state $st of the wall of the blob $blob sent to screen $url (a view, a change_gcomps): its JSON, kept as the one
// of that screen (MelPk::$shown); $given - of a view, the sel_state the shell gave it.
/**
 * @param string $url
 * @param MelCvState $st
 * @param string $blob
 * @param string|null $given
 * @return string
 */
function mel_pk_sent($url, $st, $blob, $given = null)
{
    $json = json_encode(array_merge($st, array('blob' => $blob)));
    MelPk::$shown[$url] = array('st' => $json, 'given' => $given);
    return $json;
}

// The rid of the listing of the filter $ps (mel_pick_row_of), '' none.
/**
 * @param MelPickState $ps
 * @return string
 */
function mel_pk_rid($ps)
{
    $row = mel_pick_row_of($ps);
    return $row ? mel_catv_rid($row) : '';
}

// The view of the wall of the listing $rid (MelCat::$lists): its tiles (cat) by their keys (items), as the wall of
// «Коллекция» takes it.
/**
 * @param string $rid
 * @return MelCollView
 */
function mel_pk_view($rid)
{
    $tiles = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid]['tiles'] : array();
    return array('recs' => array(), 'seen' => array(), 'fr' => array(), 'sort' => '', 'q' => '', 'items' => array_keys($tiles),
        'n' => count($tiles), 'total' => count($tiles), 'counts' => array(), 'marks' => array(), 'chips' => array(),
        'srv' => array(), 'own' => array(), 'had' => 0, 'cat' => $tiles);
}

// What the place of the wall of the listing $rid shows of no tile: '' tiles; empty - nothing found (the end); fail -
// not loaded (no end: a failure, out of time).
/**
 * @param string $rid
 * @return string
 */
function mel_pk_note_of($rid)
{
    if (!empty(MelCat::$lists[$rid]['tiles']))
        return '';
    return isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['st']['end'] !== '' ? 'empty' : 'fail';
}

// The filter $ps has a condition (a genre, the years, the rating, a country; not the type, not the order).
/**
 * @param MelPickState $ps
 * @return bool
 */
function mel_pk_has_cond($ps)
{
    return $ps['g'] || $ps['y'] !== '' || $ps['r'] !== '' || $ps['c'];
}

// The note $note (mel_pk_note_of) of the filter $ps has a button: «Повторить», «Сбросить фильтр» with a condition.
/**
 * @param string $note
 * @param MelPickState $ps
 * @return bool
 */
function mel_pk_note_btn($note, $ps)
{
    return $note === 'fail' || ($note === 'empty' && mel_pk_has_cond($ps));
}

// The label of option $o of field $f (y, r, c, g of mel_pick_opts, mel_pick_genres) in language $lang: pick_<f>_<o>, a
// decade by coll_decade («2010-е»).
/**
 * @param string $f
 * @param string $o
 * @param string $lang
 * @return string
 */
function mel_pk_label($f, $o, $lang)
{
    if ($f === 'y' && preg_match('/^([0-9]{4})s$/D', $o, $m))
        return str_replace('{y}', $m[1], mel_tr($lang, 'coll_decade'));
    return mel_tr($lang, "pick_{$f}_$o");
}

// The chips of the conditions of the filter $ps in language $lang, in the order of the fields (genres, years, rating,
// countries): the options on in the order of their table (not of the checks) by ", ", of the rating «Рейтинг 7+»; cut
// with "…" to MEL_K_WALL_CHIP_TEXT_W in the text of a chip (as mel_cv_chip_label).
/**
 * @param MelPickState $ps
 * @param string $lang
 * @return list<MelCvBtn>
 */
function mel_pk_chips($ps, $lang)
{
    $o = mel_pick_opts();
    $out = array();
    foreach (array('g' => mel_pick_genres(mel_pick_addr($ps['type'])), 'y' => $o['y'], 'r' => $o['r'], 'c' => $o['c']) as $f => $opts)
    {
        $on = array_map('strval', is_array($ps[$f]) ? $ps[$f] : array($ps[$f]));
        $l = array();
        foreach ($opts as $x)
        {
            if (in_array(strval($x), $on, true))
                $l[] = mel_pk_label($f, strval($x), $lang);
        }
        $s = $f === 'r' ? str_replace('{v}', implode(', ', $l), mel_tr($lang, 'pick_chip_r')) : implode(', ', $l);
        if ($l)
            $out[] = array('id' => "chip:$f", 'label' => MelKit::cut($s, MEL_K_PX_BTN_SM, '', MEL_K_WALL_CHIP_TEXT_W),
                'icon' => '', 'line' => true);
    }
    return $out;
}

// The buttons of the row of the filter $ps in language $lang, in their order: «Подобрать», the order of $ps, then the
// chips (mel_pk_chips) that fit in the row as wide as the wall, MEL_K_GAP_S apart, the rest one chip «+N» last.
/**
 * @param MelPickState $ps
 * @param string $lang
 * @return list<MelCvBtn>
 */
function mel_pk_btns($ps, $lang)
{
    $out = array(
        array('id' => 'pick', 'label' => mel_tr($lang, 'coll_pick'), 'icon' => 'k_icon_sliders-horizontal', 'line' => false),
        array('id' => 'sort', 'label' => mel_tr($lang, $ps['s'] === 'rate' ? 'coll_sort_rate' : "pick_sort_{$ps['s']}"),
            'icon' => 'k_icon_arrow-up-down', 'line' => false));
    $l = MelKit::wall_list();
    $room = $l['w'] + MEL_K_GAP_S;
    foreach ($out as $b)
        $room -= mel_cv_btn_w($b) + MEL_K_GAP_S;
    $chips = mel_pk_chips($ps, $lang);
    $n = count($chips);
    foreach ($chips as $i => $b)
    {
        $room -= mel_cv_btn_w($b) + MEL_K_GAP_S;
        if ($room - ($i < $n - 1 ? mel_cv_btn_w(mel_cv_more($n - $i - 1, $lang)) + MEL_K_GAP_S : 0) < 0)
        {
            $out[] = mel_cv_more($n - $i, $lang);
            break;
        }
        $out[] = $b;
    }
    return $out;
}

// The button of the row of the filter $ps over column $col of the wall: the one nearest to the middle of its poster.
/**
 * @param MelPickState $ps
 * @param int $col
 * @param string $lang
 * @return int
 */
function mel_pk_btn_over($ps, $col, $lang)
{
    $mid = $col * (MEL_K_WALL_POSTER_W + MEL_K_WALL_GAP) + MEL_K_WALL_POSTER_W / 2;
    $x = 0;
    $best = 1e9;
    $out = 0;
    foreach (mel_pk_btns($ps, $lang) as $i => $b)
    {
        $w = mel_cv_btn_w($b);
        if (abs($x + $w / 2 - $mid) < $best)
            list($best, $out) = array(abs($x + $w / 2 - $mid), $i);
        $x += $w + MEL_K_GAP_S;
    }
    return $out;
}

// The row of the buttons (mel_pk_btns) of the filter $ps, the one of $st['b'] in focus when the focus is on them: the
// group pick_btns.
/**
 * @param MelPickState $ps
 * @param MelCvState $st
 * @param string $lang
 * @return MelKitItem
 */
function mel_pk_head_row($ps, $st, $lang)
{
    $items = array();
    foreach (mel_pk_btns($ps, $lang) as $i => $b)
        $items[] = mel_cv_btn_item($b, $st['z'] === 'btn' && $st['b'] === $i ? 'focus' : '');
    $l = MelKit::wall_list();
    return MelKit::group('pick_btns', MelKit::row($items, 's', 'pick buttons', array('w' => $l['w'])));
}

// The blocks of the head of the filter $ps in state $st: the title by its type («Что посмотреть: фильмы»), the row of
// the buttons; and how high the wall is on the screen under them (MelKit::room_below).
/**
 * @param MelPickState $ps
 * @param MelCvState $st
 * @param string $lang
 * @return array{list<MelKitItem>, int}
 */
function mel_pk_head($ps, $st, $lang)
{
    $blocks = array(MelKit::text(mel_tr($lang, 'pick_title_' . $ps['type']), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1),
        mel_pk_head_row($ps, $st, $lang));
    return array($blocks, MelKit::room_below('wide', $blocks, array('m', 'l')));
}

// The place of the wall of no tile, $h high (MelKit::wall_note pick_note): of the note $note «Не загрузилось» and
// «Повторить», «Ничего не нашлось» and «Сбросить фильтр» (no condition of $ps: the text alone), the button in focus
// when the focus is there (nothing); of tiles empty.
/**
 * @param string $note
 * @param MelPickState $ps
 * @param MelCvState $st
 * @param int $h
 * @param string $lang
 * @return MelGcComp
 */
function mel_pk_note($note, $ps, $st, $h, $lang)
{
    $blocks = array();
    if ($note !== '')
        $blocks[] = MelKit::text(mel_tr($lang, $note === 'fail' ? 'cat_row_failed' : 'coll_nothing'), MEL_K_PX_ROW, MEL_K_C_TEXT2);
    if (mel_pk_note_btn($note, $ps))
        $blocks[] = MelKit::button(mel_tr($lang, $note === 'fail' ? 'cat_retry' : 'coll_reset_filter'),
            $note === 'fail' ? 'k_icon_refresh-cw' : 'k_icon_rotate-ccw', $st['z'] === 'nothing' ? 'focus' : '');
    return MelKit::wall_note('pick_note', $blocks, $h);
}

// The window of the screen of the filter $ps in state $st of view $v (the note of no tile $note): on the wide page from
// the left margin the head (mel_pk_head) and the wall (MelKit::wall_box of MEL_CV_VIS + 1 rows: the rows, the ring, the
// note).
/**
 * @param MelPickState $ps
 * @param MelCvState $st
 * @param MelCollView $v
 * @param string $note
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_pk_window($ps, $st, $v, $note, $lang)
{
    list($blocks, $h) = mel_pk_head($ps, $st, $lang);
    $blocks[] = MelKit::wall_box(MEL_CV_VIS + 1, array(
        mel_gc_panel('rows', mel_cv_rows_geom($st), mel_cv_rows($v, $st, $lang)),
        mel_gc_panel('ring', mel_cv_ring_geom($st), mel_cv_ring_kids($v, $st)), mel_pk_note($note, $ps, $st, $h, $lang)));
    $page = MelKit::page('wide', 'pick', array(), array(array('id' => 'head', 'cols' => array(1, 12), 'line' => 'top',
        'gap' => array('m', 'l'), 'blocks' => $blocks)));
    return array(
        GCompWindowDef::background_color => 'rgb(0,0,0)',
        GCompWindowDef::background_url => null,
        GCompWindowDef::async_loading_background => false,
        GCompWindowDef::comp_defs => $page['defs'],
        GCompWindowDef::ui_state => null,
        GCompWindowDef::not_loaded_background_url => null,
        GCompWindowDef::playback_bg_alpha => -1,
        GCompWindowDef::background_fit_def => null,
        GCompWindowDef::small_state_text => null,
        GCompWindowDef::opaque_background => true);
}

// The keys of screen $url, each with its address (from): the arrows, P+/P-, ENTER (a card: «Подождите» after
// MEL_CARD_DELAY), RETURN, POP UP; then Fav 1, Fav 2 and the search of the catalog (mel_mlv_key_acts).
/**
 * @param string $url
 * @return array<string, MelAction>
 */
function mel_pk_acts($url)
{
    $acts = array();
    foreach (array(GUI_EVENT_KEY_UP => 'up', GUI_EVENT_KEY_DOWN => 'down', GUI_EVENT_KEY_LEFT => 'left',
        GUI_EVENT_KEY_RIGHT => 'right', GUI_EVENT_KEY_P_PLUS => 'pgup', GUI_EVENT_KEY_P_MINUS => 'pgdn',
        GUI_EVENT_KEY_ENTER => 'enter', GUI_EVENT_KEY_RETURN => 'return') as $ev => $k)
        $acts[$ev] = mel_input('pick_key', array('k' => $k, 'from' => $url), $k === 'enter' ? MEL_CARD_DELAY : MEL_DELAY_INPUT);
    $acts[GUI_EVENT_KEY_POPUP_MENU] = mel_input('pick_menu', array('from' => $url));
    return $acts + mel_mlv_key_acts($url);
}

// State $st fitted to view $v (the note of no tile $note, the filter $ps): a tile beyond those loaded - the wall from
// its start; the row in focus on the screen (the top that row else), the base the top. No tile: the focus on the
// buttons stays there, else on the button of the note (mel_pk_note_btn), none - on «Подобрать».
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $note
 * @param MelPickState $ps
 * @param string $lang
 * @return MelCvState
 */
function mel_pk_fit($v, $st, $note, $ps, $lang)
{
    $st['b'] = max(0, min($st['b'], count(mel_pk_btns($ps, $lang)) - 1));
    if (!$v['items'])
        return array_merge($st, array('at' => 0, 'top' => 0, 'base' => 0,
            'z' => $st['z'] !== 'btn' && mel_pk_note_btn($note, $ps) ? 'nothing' : 'btn', 'b' => $st['z'] === 'btn' ? $st['b'] : 0));
    if ($st['at'] >= count($v['items']))
        $st = array_merge($st, array('at' => 0, 'top' => 0, 'z' => $st['z'] === 'btn' ? 'btn' : 'wall'));
    $st['z'] = $st['z'] === 'nothing' ? 'wall' : $st['z'];
    $row = intval($st['at'] / MEL_K_WALL_COLS);
    if ($st['top'] > mel_cv_max_top($v, $st) || $row < $st['top'] || $row >= $st['top'] + MEL_CV_VIS)
        $st['top'] = min($row, mel_cv_max_top($v, $st));
    $st['base'] = $st['top'];
    return $st;
}

// get_folder_view of screen $url: the filter of now (mel_pick_state); the state of its sel_state $sel_state of the same
// blob (back from a card: the same tile), else the wall from its start, the listing loaded to the tile in focus within
// MEL_CATV_GRID_S from now (mel_pick_load: at most the first page from the start, its fresh copy with no request), fitted
// (mel_pk_fit). A line of the log: the blob, the tiles, the place, the time; no title.
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_pk_folder_view($url, $sel_state)
{
    $t = microtime(true);
    $given = is_string($sel_state) ? $sel_state : null;
    $ps = mel_pick_state();
    $blob = mel_pick_blob($ps);
    $p = mel_pk_parse($sel_state);
    $anew = $p === null || $p[1] !== $blob;
    $st = $anew ? mel_cv_state0() : $p[0];
    $row = mel_pick_row_of($ps);
    $r = $row ? mel_pick_load($row, max(MEL_PK_PAGE, $st['at'] + 1), $t, $anew) : array('rid' => '', 'err' => 'no row');
    $v = mel_pk_view($r['rid']);
    $note = mel_pk_note_of($r['rid']);
    $lang = mel_catv_lang();
    $st = mel_pk_fit($v, $st, $note, $ps, $lang);
    $json = mel_pk_sent($url, $st, $blob, $given);
    mel_log(sprintf('pick screen: %s: %d tiles%s%s, %s at %d top %d, %.0f ms', $blob, count($v['items']),
        $note !== '' ? ", $note" : '', $r['err'] !== '' ? ", {$r['err']}" : '', $st['z'], $st['at'], $st['top'],
        (microtime(true) - $t) * 1000));
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_pk_window($ps, $st, $v, $note, $lang),
            PluginGCompsFolderView::sel_state => $json,
            PluginGCompsFolderView::actions => mel_pk_acts($url),
            PluginGCompsFolderView::timer => null));
}

// State $st of view $v (the note $note, the filter $ps) after key $k: the new state and what the key asks beyond it in
// $do - enter (ENTER on a tile), the id of a button (mel_pk_btns), retry / reset (ENTER on the button of the note),
// close (RETURN back), '' nothing more. The buttons: ←/→ along them, ↓ to the wall (no tile: to the button of the note,
// whose ↑ is back); the wall: mel_cv_wall_step, its edge up - to the button over the column, right - nothing.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $k
 * @param string $note
 * @param MelPickState $ps
 * @param string $lang
 * @param string|null $do
 * @param-out string $do
 * @return MelCvState
 */
function mel_pk_step($v, $st, $k, $note, $ps, $lang, &$do = null)
{
    $do = '';
    $n = count($v['items']);
    if ($k === 'return')
    {
        if ($st['z'] === 'btn' || $st['top'] === 0 || !$n)
        {
            $do = 'close';
            return $st;
        }
        return array_merge($st, array('z' => 'btn', 'b' => 0, 'c' => 0, 'at' => 0, 'top' => 0));
    }
    if ($st['z'] === 'nothing')
    {
        $do = $k === 'enter' ? ($note === 'fail' ? 'retry' : 'reset') : '';
        $st['z'] = $k === 'up' ? 'btn' : 'nothing';
        return $st;
    }
    if ($st['z'] === 'btn')
    {
        $btns = mel_pk_btns($ps, $lang);
        if ($k === 'enter')
            $do = $btns[$st['b']]['id'];
        elseif ($k === 'left' || $k === 'right')
            $st['b'] = max(0, min(count($btns) - 1, $st['b'] + ($k === 'left' ? -1 : 1)));
        elseif ($k === 'down' && $n)
            $st = array_merge($st, array('z' => 'wall', 'at' => min($st['top'] * MEL_K_WALL_COLS + $st['c'], $n - 1)));
        elseif ($k === 'down' && mel_pk_note_btn($note, $ps))
            $st['z'] = 'nothing';
        return $st;
    }
    if (!$n)
        return $st;
    if ($k === 'enter')
    {
        $do = 'enter';
        return $st;
    }
    $w = mel_cv_wall_step($v, $st, $k);
    if ($w === 'up')
        return array_merge($st, array('z' => 'btn', 'b' => mel_pk_btn_over($ps, $st['at'] % MEL_K_WALL_COLS, $lang),
            'c' => $st['at'] % MEL_K_WALL_COLS));
    return is_array($w) ? array_merge($st, $w) : $st;
}

// The changes from the screen of state $S to that of $N of view $v (the note $note, the filter $ps): those of the wall
// (mel_cv_wall_changes: $N['base'] set, $info), of the note when the focus came onto it or left it, of the row of the
// buttons when the focus came onto them, left them or moved along them.
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $note
 * @param MelPickState $ps
 * @param string $lang
 * @param string|null $info
 * @param-out string $info
 * @return list<MelGcChange>
 */
function mel_pk_changes($v, $S, &$N, $note, $ps, $lang, &$info = null)
{
    $ch = mel_cv_wall_changes($v, $S, $N, $lang, $info);
    list(, $h) = mel_pk_head($ps, $N, $lang);
    if (($S['z'] === 'nothing') !== ($N['z'] === 'nothing'))
    {
        $p = mel_pk_note($note, $ps, $N, $h, $lang);
        $ch[] = mel_gc_change('pick_note', null, GCOMP_TRANSITION_NONE, $p[GComponentDef::specific_def][GCompPanelDef::children]);
    }
    if (($S['z'] === 'btn') !== ($N['z'] === 'btn') || $S['b'] !== $N['b'])
        $ch[] = mel_gc_change('pick_btns', null, GCOMP_TRANSITION_NONE, mel_cv_kids(mel_pk_head_row($ps, $N, $lang)));
    return $ch;
}

// POP UP of screen $url in state $st of view $v (the listing $rid, the filter $ps): on a tile the items of a title of
// the catalog (mel_catv_tile_menu), a separator, then those of the screen - «Сбросить фильтр» with a condition; none
// of them: nothing.
/**
 * @param string $url
 * @param MelCvState $st
 * @param MelCollView $v
 * @param string $rid
 * @param MelPickState $ps
 * @param string $lang
 * @return MelAction|null
 */
function mel_pk_menu($url, $st, $v, $rid, $ps, $lang)
{
    $at = mel_cv_on_tile($v, $st);
    $tile = $at >= 0 ? mel_catv_tile_menu($rid . ':' . $v['items'][$at], $url, $lang) : array();
    $screen = array();
    if (mel_pk_has_cond($ps))
        $screen[] = array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_reset_filter'),
            GuiMenuItemDef::action => mel_input('pick_reset', array('from' => $url)));
    mel_log(sprintf('pick screen: POP UP, %d items of the title, %d of the screen', count($tile), count($screen)));
    if (!$tile && !$screen)
        return null;
    return array(GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
        GuiAction::data => array(ShowPopupMenuActionData::menu_items => mel_catv_menu_join($tile, $screen)));
}

// RETURN back from screen $url: closed, no longer open (MelPk::$shown: not invalidated after the player).
/**
 * @param string $url
 * @return MelAction
 */
function mel_pk_close($url)
{
    unset(MelPk::$shown[$url]);
    return array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
        GuiAction::data => array(CloseAndRunActionData::post_action => null));
}

// Why the screen of an input is old: its state ($p of mel_pk_parse of the sel_state $raw; null none) is not the one
// sent last to it ($sent, MelPk::$shown; null no screen kept), of another blob than the filter of now $blob (chosen on
// another screen), or its listing $rid is not in memory (a screen of another pick took its place); null - current.
/**
 * @param array{st: string, given: string|null}|null $sent
 * @param array{MelCvState, string}|null $p
 * @param mixed $raw
 * @param string $blob
 * @param string $rid
 * @return string|null
 */
function mel_pk_old_why($sent, $p, $raw, $blob, $rid)
{
    if (!$sent)
        return 'no screen kept';
    if ($p === null)
        return 'no state';
    if ($sent['st'] !== $raw)
        return 'the state';
    if ($p[1] !== $blob)
        return 'another blob';
    return isset(MelCat::$lists[$rid]) ? null : 'no listing';
}

// The input $control of screen $in->from: pick_key ($in->k) and pick_menu (POP UP) of its map, with parent_sel_state;
// pick_reset («Сбросить фильтр» of POP UP) of the state sent last (MelPk::$shown). An old screen (mel_pk_old_why): built
// anew, the input not done (RETURN: back). Else a key - its step, its changes in one change_gcomps; ENTER on a tile its
// card, «Повторить» the screen anew by the way of the open (mel_replace_act: its view asks the first page again),
// «Сбросить фильтр» the conditions off (mel_pick_save) and the screen anew so; «Подобрать», the order and the chips:
// not yet (stage 5). A line of the log of a key: the key, the places, the changes, the time; no title.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_pk_input($in, $control)
{
    $k = isset($in->k) && is_string($in->k) ? $in->k : '';
    $key = $control === 'pick_key';
    if (($key && !in_array($k, array('up', 'down', 'left', 'right', 'pgup', 'pgdn', 'enter', 'return'), true)) ||
        !in_array($control, array('pick_key', 'pick_menu', 'pick_reset'), true))
        return null;
    $t = microtime(true);
    $url = isset($in->from) && is_string($in->from) && $in->from !== '' ? $in->from : MEL_PK_URL;
    $sent = isset(MelPk::$shown[$url]) ? MelPk::$shown[$url] : null;
    $raw = $control === 'pick_reset' ? ($sent ? $sent['st'] : null) : (isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    // The sel_state the view was given: the state it sent (the shell built anew keeps the one before, as mel_cv_input).
    if ($sent && isset($sent['given']) && $raw === $sent['given'])
        $raw = $sent['st'];
    $p = mel_pk_parse($raw);
    $ps = mel_pick_state();
    $rid = mel_pk_rid($ps);
    $why = mel_pk_old_why($sent, $p, $raw, mel_pick_blob($ps), $rid);
    if ($why !== null || $p === null)
    {
        if ($key && $k === 'return')
            return mel_pk_close($url);
        mel_log("pick screen: $control $k: the screen is old ($why), built anew");
        return mel_catv_invalidate($url);
    }
    $S = $p[0];
    $lang = mel_catv_lang();
    $v = mel_pk_view($rid);
    $note = mel_pk_note_of($rid);
    if ($control === 'pick_menu')
        return mel_pk_menu($url, $S, $v, $rid, $ps, $lang);
    $do = 'reset';
    $N = $key ? mel_pk_step($v, $S, $k, $note, $ps, $lang, $do) : $S;
    if ($do === 'close')
        return mel_pk_close($url);
    if ($do === 'enter')
    {
        $tile = mel_catv_tile($rid . ':' . $v['items'][$S['at']]);
        mel_log('pick screen: ENTER on a tile' . ($tile ? '' : ', none in memory'));
        return $tile ? mel_card_enter($tile, $lang) : null;
    }
    if ($do === 'retry' || $do === 'reset')
    {
        if ($do === 'reset' && !mel_pk_has_cond($ps))
            return null;
        if ($do === 'reset')
            mel_pick_save(mel_pick_reset($ps));
        mel_log("pick screen: $do, the screen anew");
        return mel_replace_act($url, mel_tr($lang, 'pick_title'));
    }
    if ($do !== '')
    {
        mel_log("pick screen: ENTER on $do: not yet");
        return null;
    }
    $ch = mel_pk_changes($v, $S, $N, $note, $ps, $lang, $info);
    $json = mel_pk_sent($url, $N, $p[1]);
    mel_log(sprintf('pick screen: key %s: %s at %d->%d top %d->%d%s, %d changes, %.1f ms', $k, $N['z'], $S['at'], $N['at'],
        $S['top'], $N['top'], $info !== '' ? ", $info" : '', count($ch), (microtime(true) - $t) * 1000));
    return mel_cv_change_act($ch, $json);
}
