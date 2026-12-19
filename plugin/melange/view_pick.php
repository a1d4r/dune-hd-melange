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
// загрузилось» and «Повторить». A new pick (another order, «Повторить», «Сбросить фильтр», the panel «Подобрать» closed
// with another choice) in two steps (probe 12.12.2026): a change with «Ищу…» in the place of the wall, then in its
// post_action the first page (pick_load: the whole MEL_CATV_GRID_S, at most MEL_PK_PAGE tiles) and the wall from its
// start. The next pages in the background (pick.php, mel_pick_bg_start: a process of its own), on all the firmwares: the
// second one right after the first (the open, pick_load), the next ones at a step down MEL_PK_BG_ROWS rows from the end
// of those loaded; the keys go on meanwhile. While a page is on its way the screen has a timer (MEL_PK_TICK_MS): its
// tick takes the reply when it is there (mel_pk_tick) and puts its tiles in by the tiles and the rows of the window
// (mel_pk_tick_changes), the window not drawn anew. A step down to the row before the last loaded (MEL_PK_FRAMES_ROWS),
// the end not known: the frames of the next page after the tiles at once, the focus may go onto them; the tick puts the
// tiles in their place; the reply failed (not read, not 200, an error of curl: mel_pick_bg_poll) - the page in
// pick_more, got there after a failure of transport (not of a status): the background off in this php_server; a 200 not taken (not the JSON expected) - the frames
// gone, the next step down asks it again. With no background (no php-cgi, no exec, a process that died): as before - the frames with that step, the page in the post_action of that
// change (pick_more), the keys pressed meanwhile wait for its end. «Подобрать» and the order open the side panels of the kit (view_pick_panel.php): the fields
// chosen with no request, the pick at the close; a chip - the panel on the list of its field, «+N» on the fields. The
// first way in (no pick.json): the wall of the empty filter of the movies, the panel open on «Жанр» by the post_action
// of the open (pick_first), pick.json written at once.
// Keys: the wall as that of «Коллекция» (mel_cv_wall_step), ↑ from its first row onto the button over the column;
// ENTER on a tile - its card (mel_card_enter), POP UP on it the items of a title of the catalog (mel_catv_tile_menu),
// then «Подобрать», «Сортировка ›», «Сбросить фильтр» with conditions; RETURN from the wall not at its start - to its
// start, the focus on «Подобрать», else back. The state of the screen is its sel_state (MelCvState of the wall with
// the type and the blob of the filter it was built of; its id - the key of the tile at its place, of a frame "~<i>"):
// another filter than that now (mel_pk_same) - the screen from the start of the wall.
// Needs pick.php, view_coll_wall.php, view_coll.php (mel_cv_state0, mel_cv_parse, mel_cv_btn_item, mel_cv_btn_w,
// mel_cv_fit_more, mel_cv_btn_over, mel_cv_change_act), view_catalog.php, view_my_list.php (mel_mlv_is_screen),
// main.php (mel_screen_key_acts), catalog_card.php (mel_card_enter, MEL_CARD_DELAY), playback.php (mel_replace_act), kit.php,
// kit_ovl.php, view_pick_panel.php (mel_pk_panel, mel_pk_panel_input), main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

define('MEL_PK_URL', 'pick');
// The icon of the strip and of its item of POP UP: Lucide sliders-horizontal in the grey of the icons of the strip,
// 64x64, the glyph 48x48 at 8, 8 (as MEL_CV_ICON).
define('MEL_PK_ICON', 'plugin_file://img/pick1_logo.png');
// The tiles the open asks at most: the first page (lead 12.12.2026, the operation within MEL_CATV_GRID_S).
define('MEL_PK_PAGE', 20);
// The tick of the screen while a page is on its way in the background, ms (probe 13.12.2026: the page in ~0.4 s, a tick
// of no reply ~50 ms of the shell; keys that move the wall put it off by ~250 ms).
define('MEL_PK_TICK_MS', 250);
// The rows from the last loaded one (that row and the next ones up to it) a step down asks the next page in the
// background at (the owner 13.12.2026: three rows before the end), and the frames of the page come at (as before the
// background; with none, the page itself in pick_more).
define('MEL_PK_BG_ROWS', 3);
define('MEL_PK_FRAMES_ROWS', 2);

class MelPk
{
    // By the address of the screen open, the sel_state it was sent last (st) and the one the shell gave its view
    // (given; null none), of a tick the one before it (was: a key sent before the tick came is of the screen of the
    // tick): another state - the screen built anew.
    /** @var array<string, array{st: string, given: string|null, was?: string}> */
    public static $shown = array();
    // By the address of the screen, the filter of its panel «Подобрать» open (the fields chosen there), the one of the
    // wall at the open: another at the close (shut) - a new pick.
    /** @var array<string, MelPickState> */
    public static $draft = array();
    // By the address of the screen, its view of the first way in built (no pick.json till then): its post_action
    // pick_first opens the panel «Подобрать» on «Жанр» (MelPick::$first: pick.json not read).
    /** @var array<string, bool> */
    public static $panel_on_open = array();
}

// The open of the screen from screen $from: over it, in place of a screen of Fav (as mel_cv_open). The first way in (no
// pick.json, mel_pick_state): its post_action pick_first opens the panel «Подобрать» over the screen built (not seen
// on the Dune yet: with none the screen is the same, the panel closed).
/**
 * @param string $from
 * @return MelAction
 */
function mel_pk_open($from)
{
    $replace = mel_mlv_is_screen($from);
    mel_pick_state();
    $first = MelPick::$first;
    mel_log('pick screen: open' . ($replace ? ' in place' : '') . ($first ? ', the first way in' : ''));
    $caption = mel_tr(mel_catv_lang(), 'pick_title');
    $a = $replace ? mel_replace_act(MEL_PK_URL, $caption) : mel_catv_open_act(MEL_PK_URL, $caption);
    if ($first)
        $a[GuiAction::data][$replace ? PluginReplacePathActionData::post_action : PluginOpenFolderActionData::post_action] =
            mel_input('pick_first', array('from' => MEL_PK_URL));
    return $a;
}

// The state of sel_state $raw: the state of the wall (mel_cv_parse), the blob and the type of the filter it was built
// of; null none or another (a sel_state with no type, of the screen before an update, too).
/**
 * @param mixed $raw
 * @return array{MelCvState, string, string}|null
 */
function mel_pk_parse($raw)
{
    $st = mel_cv_parse($raw);
    $j = $st !== null ? json_decode(strval($raw), true) : null;
    return $st !== null && $st['fr'] === '' && isset($j['blob']) && is_string($j['blob']) && isset($j['type']) &&
        is_string($j['type']) ? array($st, $j['blob'], $j['type']) : null;
}

// The state $p (mel_pk_parse) is of the filter $ps: the same type and blob (the blob does not tell movie from series).
/**
 * @param array{MelCvState, string, string} $p
 * @param MelPickState $ps
 * @return bool
 */
function mel_pk_same($p, $ps)
{
    return $p[2] === $ps['type'] && $p[1] === mel_pick_blob($ps);
}

// The state $st of the wall of the filter $ps sent to screen $url (a view, a change_gcomps): its JSON with the blob and
// the type of $ps, kept as the one of that screen (MelPk::$shown); $given - of a view, the sel_state the shell gave it;
// $was - of a tick, the sel_state of the screen before it.
/**
 * @param string $url
 * @param MelCvState $st
 * @param MelPickState $ps
 * @param string|null $given
 * @param string|null $was
 * @return string
 */
function mel_pk_sent($url, $st, $ps, $given = null, $was = null)
{
    $json = json_encode(array_merge($st, array('blob' => mel_pick_blob($ps), 'type' => $ps['type'])));
    MelPk::$shown[$url] = array('st' => $json, 'given' => $given);
    if ($was !== null)
        MelPk::$shown[$url]['was'] = $was;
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
// «Коллекция» takes it; the page of it on its way in the background with its frames on the screen
// (MelPickBg::$job): the frames after them (mel_pk_frames).
/**
 * @param string $rid
 * @return MelCollView
 */
function mel_pk_view($rid)
{
    $tiles = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid]['tiles'] : array();
    $v = array('recs' => array(), 'seen' => array(), 'fr' => array(), 'sort' => '', 'q' => '', 'items' => array_keys($tiles),
        'n' => count($tiles), 'total' => count($tiles), 'counts' => array(), 'marks' => array(), 'chips' => array(),
        'srv' => array(), 'own' => array(), 'had' => 0, 'cat' => $tiles);
    $job = MelPickBg::$job;
    return $job && $job['rid'] === $rid && $job['frames'] ? mel_pk_frames($v) : $v;
}

// View $v with the frames of the next page after its tiles: MEL_PK_PAGE items "~<i>" not in cat (mel_cv_tile).
/**
 * @param MelCollView $v
 * @return MelCollView
 */
function mel_pk_frames($v)
{
    for ($i = 0; $i < MEL_PK_PAGE; $i++)
        $v['items'][] = "~$i";
    return $v;
}

// $id is that of a frame (mel_pk_frames).
/**
 * @param string $id
 * @return bool
 */
function mel_pk_is_frame($id)
{
    return substr($id, 0, 1) === '~';
}

// The tiles of the listing $rid loaded (no frames).
/**
 * @param string $rid
 * @return int
 */
function mel_pk_loaded($rid)
{
    return isset(MelCat::$lists[$rid]) ? count(MelCat::$lists[$rid]['tiles']) : 0;
}

// The focus of state $st (its place; on the buttons the first row) is $rows rows from the last of the $n tiles loaded or
// nearer.
/**
 * @param MelCvState $st
 * @param int $n
 * @param int $rows
 * @return bool
 */
function mel_pk_near($st, $n, $rows)
{
    return intval($st['at'] / MEL_K_WALL_COLS) >= (int) ceil($n / MEL_K_WALL_COLS) - $rows;
}

// The next page of the listing $rid of screen $url in state $st in the background (mel_pick_bg_start): its end not
// known, tiles there, none on its way and the focus MEL_PK_BG_ROWS rows from the end of those loaded or nearer (the
// first page alone: always - the second page right after the first). -> started.
/**
 * @param string $url
 * @param string $rid
 * @param MelCvState $st
 * @return bool
 */
function mel_pk_bg_next($url, $rid, $st)
{
    $n = mel_pk_loaded($rid);
    return $n > 0 && mel_pk_near($st, $n, MEL_PK_BG_ROWS) && mel_pick_bg_start($url, $rid);
}

// The timer of screen $url: a page of its listing $rid on its way (MelPickBg::$job) - its tick every MEL_PK_TICK_MS,
// else none.
/**
 * @param string $url
 * @param string $rid
 * @return array<string, int>|null
 */
function mel_pk_timer($url, $rid)
{
    $job = MelPickBg::$job;
    return $job && $job['url'] === $url && $job['rid'] === $rid ? array(GuiTimerDef::delay_ms => MEL_PK_TICK_MS) : null;
}

// Action $a of screen $url (the listing $rid) with the timer on when a page is on its way (mel_pk_timer): change_behaviour
// (the map, the timer), then $a; none on its way - $a.
/**
 * @param string $url
 * @param string $rid
 * @param MelAction $a
 * @return MelAction
 */
function mel_pk_armed($url, $rid, $a)
{
    $timer = mel_pk_timer($url, $rid);
    return $timer ? mel_ovl_behaviour(mel_pk_acts($url), $timer, $a) : $a;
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
    return $ps['g'] || $ps['y'] || $ps['r'] !== '' || $ps['c'];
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
// countries): the options on in the order of their table (not of the checks; the years from the earliest: «1990-е,
// 2000-е», mel_pick_y_up) by ", ", of the rating «Рейтинг 7+»; cut with "…" to MEL_K_WALL_CHIP_TEXT_W in the text of
// a chip (as mel_cv_chip_label).
/**
 * @param MelPickState $ps
 * @param string $lang
 * @return list<MelCvBtn>
 */
function mel_pk_chips($ps, $lang)
{
    $o = mel_pick_opts();
    $out = array();
    foreach (array('g' => mel_pick_genres(mel_pick_addr($ps['type'])), 'y' => mel_pick_y_up($ps['y']), 'r' => $o['r'],
        'c' => $o['c']) as $f => $opts)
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
    return array_merge($out, mel_cv_fit_more(mel_pk_chips($ps, $lang), $room, $lang));
}

// The ids of the buttons of the filter $ps in their order (mel_pk_btns).
/**
 * @param MelPickState $ps
 * @param string $lang
 * @return list<string>
 */
function mel_pk_btn_ids($ps, $lang)
{
    $ids = array();
    foreach (mel_pk_btns($ps, $lang) as $b)
        $ids[] = $b['id'];
    return $ids;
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

// The title of the filter $ps by its type («Что посмотреть: фильмы»): the group pick_title.
/**
 * @param MelPickState $ps
 * @param string $lang
 * @return MelKitItem
 */
function mel_pk_title($ps, $lang)
{
    return MelKit::group('pick_title', MelKit::text(mel_tr($lang, 'pick_title_' . $ps['type']), MEL_K_PX_PAGE_TITLE,
        MEL_K_C_TEXT1));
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
    $blocks = array(mel_pk_title($ps, $lang), mel_pk_head_row($ps, $st, $lang));
    return array($blocks, MelKit::room_below('wide', $blocks, array('m', 'l')));
}

// The place of the wall of no tile, $h high (MelKit::wall_note pick_note): of the note $note «Не загрузилось» and
// «Повторить», «Ничего не нашлось» and «Сбросить фильтр» (no condition of $ps: the text alone), the button in focus
// when the focus is there (nothing), of busy «Ищу…»; of tiles empty.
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
    $texts = array('fail' => 'cat_row_failed', 'empty' => 'coll_nothing', 'busy' => 'pick_busy');
    if ($note !== '')
        $blocks[] = MelKit::text(mel_tr($lang, $texts[$note]), MEL_K_PX_ROW, MEL_K_C_TEXT2);
    if (mel_pk_note_btn($note, $ps))
        $blocks[] = MelKit::button(mel_tr($lang, $note === 'fail' ? 'cat_retry' : 'coll_reset_filter'),
            $note === 'fail' ? 'k_icon_refresh-cw' : 'k_icon_rotate-ccw', $st['z'] === 'nothing' ? 'focus' : '');
    return MelKit::wall_note('pick_note', $blocks, $h);
}

// The window of the screen of the filter $ps in state $st of view $v (the note of no tile $note): on the wide page from
// the left margin the head (mel_pk_head) and the wall (MelKit::wall_box of MEL_CV_VIS + 1 rows: the rows, the ring, the
// note); the slot of the overlay last (mel_ovl_slot: the panels).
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
    $page['defs'][] = mel_ovl_slot();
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
// MEL_CARD_DELAY), RETURN, POP UP, the tick of its timer (pick_tick); then Fav 1, Fav 2 and the search of the catalog
// (mel_screen_key_acts).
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
    $acts[GUI_EVENT_TIMER] = mel_input('pick_tick', array('from' => $url));
    return $acts + mel_screen_key_acts($url);
}

// The key of the tile at the place of state $st in view $v (its id), '' none.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return string
 */
function mel_pk_id($v, $st)
{
    return isset($v['items'][$st['at']]) ? strval($v['items'][$st['at']]) : '';
}

// State $st fitted to view $v (the note of no tile $note, the filter $ps): a tile beyond those loaded - the wall from
// its start; the row in focus on the screen (the top that row else), the base the top, the id that of the tile at the
// place (mel_pk_id). No tile: the focus on the buttons stays there, else on the button of the note (mel_pk_note_btn),
// none - on «Подобрать».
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
        return array_merge($st, array('id' => '', 'at' => 0, 'top' => 0, 'base' => 0,
            'z' => $st['z'] !== 'btn' && mel_pk_note_btn($note, $ps) ? 'nothing' : 'btn', 'b' => $st['z'] === 'btn' ? $st['b'] : 0));
    if ($st['at'] >= count($v['items']))
        $st = array_merge($st, array('at' => 0, 'top' => 0, 'z' => $st['z'] === 'btn' ? 'btn' : 'wall'));
    $st['z'] = $st['z'] === 'nothing' ? 'wall' : $st['z'];
    $row = intval($st['at'] / MEL_K_WALL_COLS);
    if ($st['top'] > mel_cv_max_top($v, $st) || $row < $st['top'] || $row >= $st['top'] + MEL_CV_VIS)
        $st['top'] = min($row, mel_cv_max_top($v, $st));
    $st['base'] = $st['top'];
    $st['id'] = mel_pk_id($v, $st);
    return $st;
}

// The listing of the filter $ps loaded to $want tiles or its end within MEL_CATV_GRID_S from $t (mel_pick_load; $anew
// the wall from its start), its view and note, state $st fitted to them (mel_pk_fit) and sent to screen $url
// (mel_pk_sent, $given). A line of the log ($what before it): the blob, the tiles, the place, the time; no title.
// -> array(the state, the view, the note, its JSON).
/**
 * @param string $url
 * @param MelPickState $ps
 * @param MelCvState $st
 * @param int $want
 * @param float $t
 * @param bool $anew
 * @param string $lang
 * @param string $what
 * @param string|null $given
 * @return array{MelCvState, MelCollView, string, string}
 */
function mel_pk_build($url, $ps, $st, $want, $t, $anew, $lang, $what = '', $given = null)
{
    $blob = mel_pick_blob($ps);
    $row = mel_pick_row_of($ps);
    $r = $row ? mel_pick_load($row, $want, $t, $anew) : array('rid' => '', 'err' => 'no row');
    $v = mel_pk_view($r['rid']);
    $note = mel_pk_note_of($r['rid']);
    $st = mel_pk_fit($v, $st, $note, $ps, $lang);
    $json = mel_pk_sent($url, $st, $ps, $given);
    mel_log(sprintf('pick screen: %s%s: %d tiles%s%s, %s at %d top %d, %.0f ms', $what, $blob, count($v['items']),
        $note !== '' ? ", $note" : '', $r['err'] !== '' ? ", {$r['err']}" : '', $st['z'], $st['at'], $st['top'],
        (microtime(true) - $t) * 1000));
    return array($st, $v, $note, $json);
}

// get_folder_view of screen $url: the filter of now (mel_pick_state); the state of its sel_state $sel_state of the same
// filter (mel_pk_same; back from a card: the same tile), else the wall from its start, the listing loaded to the tile in focus
// (mel_pk_build: at most the first page from the start, its fresh copy with no request; a page that came in the
// background meanwhile taken first, one on its way not asked again); a panel of the screen before
// gone (mel_ovl_drop) and its draft (MelPk::$draft: the choice of a panel left open is lost). The first way in: the
// filter of now saved at once (the next way in not the first, whatever the panel), the screen marked for pick_first.
// The next page in the background (mel_pk_bg_next: after the first page alone - the second), the timer while one is on
// its way (mel_pk_timer).
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_pk_folder_view($url, $sel_state)
{
    $t = microtime(true);
    mel_ovl_drop($url);
    unset(MelPk::$draft[$url]);
    $ps = mel_pick_state();
    if (MelPick::$first)
    {
        mel_pick_save($ps);
        MelPk::$panel_on_open[$url] = true;
    }
    $p = mel_pk_parse($sel_state);
    $anew = $p === null || !mel_pk_same($p, $ps);
    $st = $anew ? mel_cv_state0() : $p[0];
    $lang = mel_catv_lang();
    $rid = mel_pk_rid($ps);
    mel_pick_bg_poll($rid);
    $wait = MelPickBg::$job && MelPickBg::$job['rid'] === $rid;
    list($st, $v, $note, $json) = mel_pk_build($url, $ps, $st, max(MEL_PK_PAGE, $wait ? min($st['at'] + 1,
        mel_pk_loaded($rid)) : $st['at'] + 1), $t, $anew, $lang, '', is_string($sel_state) ? $sel_state : null);
    mel_pick_bg_check($rid);
    mel_pk_bg_next($url, $rid, $st);
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_pk_window($ps, $st, $v, $note, $lang),
            PluginGCompsFolderView::sel_state => $json,
            PluginGCompsFolderView::actions => mel_pk_acts($url),
            PluginGCompsFolderView::timer => mel_pk_timer($url, $rid)));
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
        return array_merge($st, array('z' => 'btn', 'b' => mel_cv_btn_over(mel_pk_btns($ps, $lang), $st['at'] % MEL_K_WALL_COLS),
            'c' => $st['at'] % MEL_K_WALL_COLS));
    return is_array($w) ? array_merge($st, $w) : $st;
}

// The changes from the screen of state $S to that of $N of view $v (the note $note, the filter $ps): those of the wall
// (mel_cv_wall_changes: $N['base'] set, $info), of the note when the focus came onto it or left it, of the row of the
// buttons when the focus came onto them, left them or moved along them. $shown_n (-1: all of $v): the items of $v on the
// screen of $S, those after them put in (the frames of the next page, mel_pk_frames: items not in cat, mel_cv_tile).
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $note
 * @param MelPickState $ps
 * @param string $lang
 * @param string|null $info
 * @param-out string $info
 * @param int $shown_n
 * @return list<MelGcChange>
 */
function mel_pk_changes($v, $S, &$N, $note, $ps, $lang, &$info = null, $shown_n = -1)
{
    $ch = mel_cv_wall_changes($v, $S, $N, $lang, $info, $shown_n);
    if (($S['z'] === 'nothing') !== ($N['z'] === 'nothing'))
    {
        list(, $h) = mel_pk_head($ps, $N, $lang);
        $p = mel_pk_note($note, $ps, $N, $h, $lang);
        $ch[] = mel_gc_change('pick_note', null, GCOMP_TRANSITION_NONE, $p[GComponentDef::specific_def][GCompPanelDef::children]);
    }
    if (($S['z'] === 'btn') !== ($N['z'] === 'btn') || $S['b'] !== $N['b'])
        $ch[] = mel_gc_change('pick_btns', null, GCOMP_TRANSITION_NONE, mel_cv_kids(mel_pk_head_row($ps, $N, $lang)));
    return $ch;
}

// The changes of the screen to state $N of view $v of a new pick or of a page more (the note $note, the filter $ps): the
// window of the wall anew at the base of its top, no animation ($N['base'] set), the ring, the note, the row of the
// buttons; $title the title too (another type).
/**
 * @param MelCollView $v
 * @param MelCvState $N
 * @param string $note
 * @param MelPickState $ps
 * @param string $lang
 * @param bool $title
 * @return list<MelGcChange>
 */
function mel_pk_anew_changes($v, &$N, $note, $ps, $lang, $title = false)
{
    $N['base'] = $N['top'];
    list(, $h) = mel_pk_head($ps, $N, $lang);
    $p = mel_pk_note($note, $ps, $N, $h, $lang);
    $ch = array(mel_gc_change('rows', mel_cv_rows_geom($N), GCOMP_TRANSITION_NONE, mel_cv_rows($v, $N, $lang)),
        mel_gc_change('ring', mel_cv_on_tile($v, $N) >= 0 ? mel_cv_ring_geom($N) : null, GCOMP_TRANSITION_NONE,
            mel_cv_ring_kids($v, $N)),
        mel_gc_change('pick_note', null, GCOMP_TRANSITION_NONE, $p[GComponentDef::specific_def][GCompPanelDef::children]),
        mel_gc_change('pick_btns', null, GCOMP_TRANSITION_NONE, mel_cv_kids(mel_pk_head_row($ps, $N, $lang))));
    if ($title)
        $ch[] = mel_gc_change('pick_title', null, GCOMP_TRANSITION_NONE, mel_cv_kids(mel_pk_title($ps, $lang)));
    return $ch;
}

// A new pick of the filter $ps (chosen, saved) on screen $url of state $S ($why for the log), the first step: the title,
// the buttons and «Ищу…» in the place of the wall in one change_gcomps, the state $S with $patch at the start of the
// wall (the focus where it was: of the wall and of the note none meanwhile; on a button of the ids of the row before
// $was the same one, gone - the nearest left of it, as mel_cv_fit), its post_action pick_load the second. A page of the
// filter before on its way let go.
/**
 * @param string $url
 * @param MelCvState $S
 * @param MelPickState $ps
 * @param array<string, mixed> $patch
 * @param string $lang
 * @param string $why
 * @param list<string> $was
 * @return MelAction
 */
function mel_pk_busy($url, $S, $ps, $patch, $lang, $why, $was = array())
{
    mel_pick_bg_forget('a new pick');
    /** @var MelCvState $N */
    $N = array_merge($S, array('id' => '', 'at' => 0, 'top' => 0, 'c' => 0), $patch);
    $N['b'] = mel_cv_btn_keep($N['b'], $was, mel_pk_btn_ids($ps, $lang));
    $ch = mel_pk_anew_changes(mel_pk_view(''), $N, 'busy', $ps, $lang, true);
    mel_log("pick screen: $why: " . mel_pick_blob($ps) . ', searching');
    return mel_cv_change_act($ch, mel_pk_sent($url, $N, $ps), mel_input('pick_load', array('from' => $url)));
}

// The filter $new chosen on screen $url of state $p (mel_pk_parse; $why for the log): of the same type and
// blob as the wall (mel_pk_same) - nothing; else saved (mel_pick_save) and a new pick (mel_pk_busy, $patch; the
// buttons of the filter of the wall its row before).
/**
 * @param string $url
 * @param array{MelCvState, string, string} $p
 * @param MelPickState $new
 * @param array<string, mixed> $patch
 * @param string $lang
 * @param string $why
 * @return MelAction|null
 */
function mel_pk_apply($url, $p, $new, $patch, $lang, $why)
{
    if (mel_pk_same($p, $new))
    {
        mel_log("pick screen: $why, the same filter");
        return null;
    }
    $was = mel_pk_btn_ids(mel_pick_state(), $lang);
    mel_pick_save($new);
    return mel_pk_busy($url, $p[0], $new, $patch, $lang, $why, $was);
}

// POP UP of screen $url in state $st of view $v (the listing $rid, the filter $ps): on a tile the items of a title of
// the catalog (mel_catv_tile_menu), a separator, then those of the screen - «Подобрать» (pick_open), «Сортировка ›»
// (pick_sort_open), «Сбросить фильтр» (pick_reset) with a condition.
/**
 * @param string $url
 * @param MelCvState $st
 * @param MelCollView $v
 * @param string $rid
 * @param MelPickState $ps
 * @param string $lang
 * @return MelAction
 */
function mel_pk_menu($url, $st, $v, $rid, $ps, $lang)
{
    $at = mel_cv_on_tile($v, $st);
    $tile = $at >= 0 ? mel_catv_tile_menu($rid . ':' . $v['items'][$at], $url, $lang) : array();
    $screen = array(array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_pick'),
        GuiMenuItemDef::action => mel_input('pick_open', array('from' => $url))),
        array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_sort_menu'),
        GuiMenuItemDef::action => mel_input('pick_sort_open', array('from' => $url))));
    if (mel_pk_has_cond($ps))
        $screen[] = array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_reset_filter'),
            GuiMenuItemDef::action => mel_input('pick_reset', array('from' => $url)));
    mel_log(sprintf('pick screen: POP UP, %d items of the title, %d of the screen', count($tile), count($screen)));
    return array(GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
        GuiAction::data => array(ShowPopupMenuActionData::menu_items => mel_catv_menu_join($tile, $screen)));
}

// RETURN back from screen $url: closed, no longer open (MelPk::$shown: not invalidated after the player), a page on its
// way let go.
/**
 * @param string $url
 * @return MelAction
 */
function mel_pk_close($url)
{
    unset(MelPk::$shown[$url]);
    mel_pick_bg_forget('the screen closed');
    return array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
        GuiAction::data => array(CloseAndRunActionData::post_action => null));
}

// Why the screen of an input is old: its state ($p of mel_pk_parse of the sel_state $raw; null none) is not the one
// sent last to it ($sent, MelPk::$shown; null no screen kept), of another filter than that of now $ps (mel_pk_same:
// chosen on another screen), its listing $rid is not in memory (a screen of another pick took its place), or the tile at its
// place in the view of the listing $v is not that of its id (a title out of the listing under the screen, a hidden one
// on r24: mel_catv_drop_title; the place past the tiles); null - current. Its id of a frame ("~<i>", a page on its way):
// whatever is at its place - a frame or the tile a tick put there (mel_pk_tick; so a key is not lost whether it comes
// before the tick or after). $busy (the post_action of «Ищу…»): no listing or another one is as it should be.
/**
 * @param array{st: string, given: string|null, was?: string}|null $sent
 * @param array{MelCvState, string, string}|null $p
 * @param mixed $raw
 * @param MelPickState $ps
 * @param string $rid
 * @param MelCollView $v
 * @param bool $busy
 * @return string|null
 */
function mel_pk_old_why($sent, $p, $raw, $ps, $rid, $v, $busy = false)
{
    if (!$sent)
        return 'no screen kept';
    if ($p === null)
        return 'no state';
    if ($sent['st'] !== $raw)
        return 'the state';
    if (!mel_pk_same($p, $ps))
        return 'another filter';
    if ($busy)
        return null;
    if (!isset(MelCat::$lists[$rid]))
        return 'no listing';
    $id = mel_pk_id($v, $p[0]);
    return $id === $p[0]['id'] || ($id !== '' && mel_pk_is_frame($p[0]['id'])) ? null : 'another tile';
}

// The input $control of screen $in->from: pick_key ($in->k) and pick_menu (POP UP) of its map, with parent_sel_state;
// of the state sent last (MelPk::$shown): pick_reset («Сбросить фильтр» of POP UP), pick_open and pick_sort_open (the
// items of POP UP), pick_first (the post_action of the open of the first way in), pick_live, pick_shut, pick_sort,
// pick_panel_reset («Сбросить» of «Подобрать») of the panels, pick_load (the post_action of «Ищу…»: the first page, the wall
// from its start; the second in the background, mel_pk_bg_next, the timer on), pick_more (the post_action of the frames
// with no background: the next page in their place), pick_tick (the tick of the timer, with parent_sel_state:
// mel_pk_tick). An old screen (mel_pk_old_why): built anew, the input not done (RETURN: back; pick_first: nothing; a
// tick: nothing, the timer off). Else a key - its step, its changes in one change_gcomps; a step down MEL_PK_BG_ROWS rows
// from the end of those loaded, the end not known, none on its way: the next page in the background, the timer on with
// it; MEL_PK_FRAMES_ROWS rows: the frames of the next page with it (no background: pick_more after); ENTER on a tile its card, «Повторить»: «Ищу…» (mel_pk_busy); «Сбросить фильтр»
// (the conditions off): the same filter - nothing, else saved and «Ищу…» (mel_pk_apply); «Подобрать», «+N» and the
// order: their panels, a chip - «Подобрать» on the list of its field (mel_pk_panel); the inputs of the panels
// (mel_pk_panel_input, view_pick_panel.php). A line of the log of a key: the key, the places, the changes, the time; no
// title.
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
        !in_array($control, array('pick_key', 'pick_menu', 'pick_reset', 'pick_shut', 'pick_sort', 'pick_load',
        'pick_more', 'pick_live', 'pick_first', 'pick_open', 'pick_sort_open', 'pick_panel_reset', 'pick_tick'), true))
        return null;
    $t = microtime(true);
    $url = isset($in->from) && is_string($in->from) && $in->from !== '' ? $in->from : MEL_PK_URL;
    $sent = isset(MelPk::$shown[$url]) ? MelPk::$shown[$url] : null;
    $own = $key || $control === 'pick_menu' || $control === 'pick_tick';
    $raw = $own ? (isset($in->parent_sel_state) ? $in->parent_sel_state : null) : ($sent ? $sent['st'] : null);
    // The sel_state the view was given: the state it sent (the shell built anew keeps the one before, as mel_cv_input).
    if ($sent && isset($sent['given']) && $raw === $sent['given'])
        $raw = $sent['st'];
    // Of the screen before the last tick: a key sent before the tick came is of the screen the tick made.
    if ($sent && isset($sent['was']) && $raw === $sent['was'])
        $raw = $sent['st'];
    $p = mel_pk_parse($raw);
    $ps = mel_pick_state();
    $rid = mel_pk_rid($ps);
    $v = mel_pk_view($rid);
    $why = mel_pk_old_why($sent, $p, $raw, $ps, $rid, $v, $control === 'pick_load');
    if ($why !== null || $p === null)
    {
        if ($key && $k === 'return')
            return mel_pk_close($url);
        if ($control === 'pick_first')
        {
            unset(MelPk::$panel_on_open[$url]);
            mel_log("pick screen: pick_first: the screen is old ($why), no panel");
            return null;
        }
        if ($control === 'pick_tick')
        {
            mel_log("pick screen: a tick: the screen is old ($why), the timer off");
            return null;
        }
        mel_log("pick screen: $control $k: the screen is old ($why), built anew");
        return mel_catv_invalidate($url);
    }
    $S = $p[0];
    $lang = mel_catv_lang();
    $note = mel_pk_note_of($rid);
    if ($control === 'pick_menu')
        return mel_pk_menu($url, $S, $v, $rid, $ps, $lang);
    if ($control === 'pick_tick')
        return mel_pk_tick($url, $S, $v, $rid, $ps, $lang, strval($raw), $t);
    if ($control === 'pick_load' || $control === 'pick_more')
    {
        $load = $control === 'pick_load';
        list($N, $w, $note, $json) = mel_pk_build($url, $ps, $S, $load ? MEL_PK_PAGE : mel_pk_loaded($rid) + MEL_PK_PAGE,
            $t, $load, $lang, $load ? 'searching: ' : 'more: ');
        $a = mel_cv_change_act(mel_pk_anew_changes($w, $N, $note, $ps, $lang), $json);
        return $load && mel_pk_bg_next($url, $rid, $N) ? mel_pk_armed($url, $rid, $a) : $a;
    }
    if ($control === 'pick_first')
    {
        $first = isset(MelPk::$panel_on_open[$url]);
        unset(MelPk::$panel_on_open[$url]);
        mel_log('pick screen: pick_first' . ($first ? '' : ': not the first way in, no panel'));
        return $first ? mel_pk_panel($url, strval($raw), $ps, $lang, 'pick', 'g', false) : null;
    }
    if (in_array($control, array('pick_shut', 'pick_sort', 'pick_live', 'pick_panel_reset'), true))
        return mel_pk_panel_input($url, $p, strval($raw), $ps, $in, $control, $lang);
    if ($control === 'pick_open' || $control === 'pick_sort_open')
        return mel_pk_panel($url, strval($raw), $ps, $lang, $control === 'pick_open' ? 'pick' : 'sort');
    $do = $control === 'pick_reset' ? 'reset' : '';
    $N = $key ? mel_pk_step($v, $S, $k, $note, $ps, $lang, $do) : $S;
    if ($do === 'close')
        return mel_pk_close($url);
    if ($do === 'enter')
    {
        $tile = mel_catv_tile($rid . ':' . $v['items'][$S['at']]);
        mel_log('pick screen: ENTER on a tile' . ($tile ? '' : ', none in memory'));
        return $tile ? mel_card_enter($tile, $lang) : null;
    }
    if ($do === 'reset')
        return mel_pk_apply($url, $p, mel_pick_reset($ps), array(), $lang, 'reset');
    if ($do === 'retry')
        return mel_pk_busy($url, $S, $ps, array(), $lang, 'retry');
    if ($do === 'pick' || $do === 'sort' || $do === 'more')
        return mel_pk_panel($url, strval($raw), $ps, $lang, $do === 'sort' ? 'sort' : 'pick');
    if (preg_match('/^chip:(.+)$/D', $do, $m))
        return mel_pk_panel($url, strval($raw), $ps, $lang, 'pick', $m[1]);
    $N['id'] = mel_pk_id($v, $N);
    $info = '';
    $down = ($k === 'down' || $k === 'pgdn') && $N['z'] === 'wall' && MelCat::$lists[$rid]['st']['end'] === '';
    $bg = $down && mel_pk_bg_next($url, $rid, $N);
    $job = MelPickBg::$job && MelPickBg::$job['rid'] === $rid ? MelPickBg::$job : null;
    // The frames of the next page (with none on its way: the page in pick_more after, as before the background).
    $edge = $down && (!$job || !$job['frames']) && mel_pk_near($N, mel_pk_loaded($rid), MEL_PK_FRAMES_ROWS);
    if ($edge && $job)
        mel_pick_bg_frames(true);
    $more = $edge && !$job;
    $ch = mel_pk_changes($edge ? mel_pk_frames($v) : $v, $S, $N, $note, $ps, $lang, $info, $edge ? count($v['items']) : -1);
    $json = mel_pk_sent($url, $N, $ps);
    mel_log(sprintf('pick screen: key %s: %s at %d->%d top %d->%d%s%s%s, %d changes, %.1f ms', $k, $N['z'], $S['at'],
        $N['at'], $S['top'], $N['top'], $info !== '' ? ", $info" : '', $bg ? ', the next page in the background' : '',
        $edge ? ', the frames of the next page' : '', count($ch), (microtime(true) - $t) * 1000));
    $a = mel_cv_change_act($ch, $json, $more ? mel_input('pick_more', array('from' => $url)) : null);
    return $bg ? mel_pk_armed($url, $rid, $a) : $a;
}

// pick_tick, the tick of the timer of screen $url in state $S ($raw its sel_state, current: mel_pk_input) of view $v
// (the listing $rid, the filter $ps), from $t: the page on its way (mel_pick_bg_poll) - none: nothing, the timer off; no
// reply yet: the timer again; the listing to begin anew, a reply that failed (not taken: mel_pick_bg_poll): the timer
// off, the frames on the screen kept with pick_more after (none: the next ↓ to them - pick_more, no job meanwhile); the reply taken (or the process died) - its tiles in place of the frames, the rows of the
// window as the view now is (mel_pk_tick_changes), the state of the screen sent with them (the id of the tile at the
// place of a frame; the one before it kept: MelPk::$shown was), the next page in the background when the focus is near
// the end of those loaded (mel_pk_bg_next; at its last rows its frames at once), the timer while one is on its way. A
// change_behaviour (the map, the timer) with the change_gcomps after it (the form of a tick of a GComps folder, probe
// 13.12.2026). A line of the log of a reply: the tiles, the place, the changes, the time; no title.
/**
 * @param string $url
 * @param MelCvState $S
 * @param MelCollView $v
 * @param string $rid
 * @param MelPickState $ps
 * @param string $lang
 * @param string $raw
 * @param float $t
 * @return MelAction|null
 */
function mel_pk_tick($url, $S, $v, $rid, $ps, $lang, $raw, $t)
{
    list($how, $n, $err) = mel_pick_bg_poll($rid);
    if ($how === 'none')
    {
        mel_log('pick screen: a tick, no page on its way, the timer off');
        return null;
    }
    if ($how === 'wait')
        return mel_ovl_behaviour(mel_pk_acts($url), mel_pk_timer($url, $rid), null);
    if ($how === 'anew' || $how === 'failed')
    {
        // The frames on the screen stay, their page in pick_more (as with no background); none - only the timer off.
        $frames = count($v['items']) > mel_pk_loaded($rid);
        $N = $S;
        $N['id'] = mel_pk_id(mel_pk_view($rid), $N);
        $json = mel_pk_sent($url, $N, $ps, null, $raw);
        mel_log(sprintf('pick screen: a tick: %s, %s, %.1f ms', $how === 'anew' ? 'the listing anew' :
            "the page failed ($err)", $frames ? 'the frames - pick_more' : 'no frames', (microtime(true) - $t) * 1000));
        return mel_ovl_behaviour(mel_pk_acts($url), null, mel_cv_change_act(array(), $json,
            $frames ? mel_input('pick_more', array('from' => $url)) : null));
    }
    $next = $how === 'took' && $err === '' && mel_pk_bg_next($url, $rid, $S);
    if ($next && $S['z'] === 'wall' && mel_pk_near($S, mel_pk_loaded($rid), MEL_PK_FRAMES_ROWS))
        mel_pick_bg_frames(true);
    $w = mel_pk_view($rid);
    $note = mel_pk_note_of($rid);
    $N = $S;
    $ch = mel_pk_tick_changes($v, $w, $S, $N, $note, $ps, $lang);
    $json = mel_pk_sent($url, $N, $ps, null, $raw);
    mel_log(sprintf('pick screen: a tick: the page %s, %d tiles more, %s at %d->%d top %d->%d%s, %d changes, %.1f ms',
        $how === 'died' ? 'not come' : ($err !== '' ? "failed ($err)" : 'came'), $n, $N['z'], $S['at'], $N['at'],
        $S['top'], $N['top'], $next ? ', the next page in the background' : '', count($ch), (microtime(true) - $t) * 1000));
    return mel_ovl_behaviour(mel_pk_acts($url), mel_pk_timer($url, $rid), mel_cv_change_act($ch, $json));
}

// The changes of a tick from the screen of state $S of view $v (what it shows: the frames of a page on its way too) to
// view $w (the page taken: its tiles; or the frames gone - a failure, the end, a process that died; the frames of the
// next one), state $N of it ($S, the note $note, the filter $ps): the focus on a place past the items of $w (a frame
// gone) on the last one; the top as it was while the row in focus is on the screen and within the wall of $w. The top
// the same: in the rows of the window those gone removed, those new put in (after the rows kept, as mel_cv_wall_changes),
// a row of other length built anew, in the others each tile whose item is not the same (a frame - a tile) and those the
// focus came onto or left; the ring when the focus moved; the window of the wall not drawn anew (its base and top as
// they were). Another top, no item before or after: the window anew (mel_pk_anew_changes).
/**
 * @param MelCollView $v
 * @param MelCollView $w
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $note
 * @param MelPickState $ps
 * @param string $lang
 * @param-out MelCvState $N
 * @return list<MelGcChange>
 */
function mel_pk_tick_changes($v, $w, $S, &$N, $note, $ps, $lang)
{
    $n = count($w['items']);
    $N = $S;
    if (!$v['items'] || !$n)
    {
        $N = mel_pk_fit($w, $S, $note, $ps, $lang);
        return mel_pk_anew_changes($w, $N, $note, $ps, $lang);
    }
    $cols = MEL_K_WALL_COLS;
    if ($N['z'] === 'wall' && $N['at'] >= $n)
        $N['at'] = $n - 1;
    $row = intval($N['at'] / $cols);
    $max = mel_cv_max_top($w, $N);
    if ($N['top'] > $max || ($N['z'] === 'wall' && ($row < $N['top'] || $row >= $N['top'] + mel_cv_vis($N))))
        $N['top'] = $N['z'] === 'wall' ? max(0, min($row, $max)) : min($N['top'], $max);
    $N['id'] = mel_pk_id($w, $N);
    if ($N['top'] !== $S['top'])
        return mel_pk_anew_changes($w, $N, $note, $ps, $lang);
    $N['base'] = $S['base'];
    list($olo, $ohi) = mel_cv_win($S['top'], mel_cv_nrows($v));
    list($lo, $hi) = mel_cv_win($N['top'], mel_cv_nrows($w));
    $son = mel_cv_on_tile($v, $S);
    $on = mel_cv_on_tile($w, $N);
    $ch = array();
    $add = array();
    for ($k = min($lo, $olo); $k < max($hi, $ohi); $k++)
    {
        $was = $k >= $olo && $k < $ohi;
        $is = $k >= $lo && $k < $hi;
        if ($was && !$is)
        {
            $x = mel_gc_change("r$k", null, GCOMP_TRANSITION_NONE);
            $x[ChangeGCompDef::remove] = true;
            $ch[] = $x;
            continue;
        }
        if (!$was)
        {
            if ($is)
                $add[] = mel_cv_row($w, $N, $k, $lang);
            continue;
        }
        $a = array_slice($v['items'], $k * $cols, $cols);
        $b = array_slice($w['items'], $k * $cols, $cols);
        if (count($a) !== count($b))
        {
            $r = mel_cv_row($w, $N, $k, $lang);
            $ch[] = mel_gc_change("r$k", null, GCOMP_TRANSITION_NONE, $r[GComponentDef::specific_def][GCompPanelDef::children]);
            continue;
        }
        foreach ($b as $i => $it)
        {
            $j = $k * $cols + $i;
            if (strval($it) !== strval($a[$i]) || ($j === $on) !== ($j === $son))
                $ch[] = mel_gc_change("t$j", null, GCOMP_TRANSITION_NONE, mel_cv_kids(mel_cv_tile($w, $j, $j === $on, $lang)));
        }
    }
    if ($add)
    {
        // As mel_cv_wall_changes: after the last row kept, the panel of the rows where it is.
        $x = mel_gc_change('rows', mel_cv_rows_geom($N), GCOMP_TRANSITION_DEFAULT, $add);
        $x[ChangeGCompDef::children_merge_mode] = true;
        $x[ChangeGCompDef::children_insert_after_id] = 'r' . (min($hi, $ohi) - 1);
        $ch[] = $x;
    }
    if ($on >= 0 && $on !== $son)
        $ch[] = mel_gc_change('ring', mel_cv_ring_geom($N), GCOMP_TRANSITION_NONE, $son >= 0 ? null : mel_cv_ring_kids($w, $N));
    return $ch;
}
