<?php
// The search screen of the catalog ("srch:<id>", view_catalog.php): the query line, the own keyboard 3 x 12 (Cyrillic,
// Latin and digits, layout L2 of the spec), the results under it. Each key press changes the state in memory of
// php_server (MelSrch, by the id of the screen) and answers invalidate_folders of the screen; the view whose query is
// to be searched (or whose old search is to be dropped) carries the pause timer (MEL_SRCH_PAUSE_MS, reset_on_keypress:
// true) and the number of the view in the tick action. A tick of the last view searches synchronously (movie and
// series, the first pages only, mel_cat_search) and answers invalidate_folders with the rows "Movies" and "Series"; a
// tick of an older view and a tick with the query already searched (and its search in memory) do nothing. The query is
// in no log and no file: the log gets its length and the state only. Background
// search, cache, "Nothing found", errors and recent queries are the next stages of the spec
// (knowledge/melange/spec/search-screen.md).
// Needs view_catalog.php (MelCat, mel_catv_row_defs, mel_catv_invalidate, mel_catv_open_act, mel_catv_pane_r,
// mel_catv_rows_titles, mel_catv_tab_name, mel_catv_rid, mel_catv_list, mel_catv_search_drop, mel_catv_enter,
// mel_catv_lang, mel_catv_in, mel_catv_input), catalog.php (mel_cat_search, mel_cat_query, MEL_CAT_QUERY_MAX,
// MEL_CATV_SEARCHES), kit.php (MelKit), main.php (mel_tr, mel_input, mel_rid, mel_log, mel_now). PHP 5.3.6, firmware
// API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The pause after the last key before the search, ms; the view with a query carries it (spec section 5).
define('MEL_SRCH_PAUSE_MS', 500);
// The query length the search starts from (spec decision 8).
define('MEL_SRCH_MIN', 2);
// The screens of the search in memory at most: the oldest is dropped with its search (mel_srch_open).
define('MEL_SRCH_SCREENS', 8);

class MelSrch
{
    // By the id of the screen (the part after "srch:"): the query as typed, the layout ('cyr', 'lat', 'num'), the
    // number of the last view (the tick action carries it), the id of the search of the results ('' none), the query
    // last searched (to not search the same text again on the next tick of the timer). Memory of php_server only.
    /** @var array<string, MelSrchScreen> */
    public static $screens = array();
}

// The keyboard layouts: one table, three rows of twelve keys each (spec section 4). A letter is stored lowercase (the
// query gets lowercase letters, the key shows it in uppercase); 'space' and 'del' are the two service keys, 'sw:<layout>'
// a switch key that opens that layout. All three layouts have the same ids and x positions.
/**
 * @return array<string, list<list<string>>>
 */
function mel_srch_layouts()
{
    static $t = null;
    if ($t === null)
        $t = array(
            'cyr' => array(
                array('й', 'ц', 'у', 'к', 'е', 'н', 'г', 'ш', 'щ', 'з', 'х', 'ъ'),
                array('ф', 'ы', 'в', 'а', 'п', 'р', 'о', 'л', 'д', 'ж', 'э', 'ё'),
                array('я', 'ч', 'с', 'м', 'и', 'т', 'ь', 'б', 'ю', 'space', 'del', 'sw:lat')),
            'lat' => array(
                array('q', 'w', 'e', 'r', 't', 'y', 'u', 'i', 'o', 'p', '-', '&'),
                array('a', 's', 'd', 'f', 'g', 'h', 'j', 'k', 'l', ':', '\'', 'sw:num'),
                array('z', 'x', 'c', 'v', 'b', 'n', 'm', ',', '.', 'space', 'del', 'sw:cyr')),
            'num' => array(
                array('1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '-', '+'),
                array(':', '\'', '&', '.', ',', '!', '?', '/', '(', ')', '"', 'sw:lat'),
                array('«', '»', '№', '#', '*', '%', '@', '=', ';', 'space', 'del', 'sw:cyr')));
    return $t;
}

// The label of the switch key to layout $to: the one place of the captions ("ABC", "123", "РУС"): the key is signed
// with the layout it opens (spec decisions 12 and 14, variant L2).
/**
 * @param string $to
 * @param string $lang
 * @return string
 */
function mel_srch_switch_label($to, $lang)
{
    $k = $to === 'lat' ? 'srch_kb_lat' : ($to === 'num' ? 'srch_kb_num' : 'srch_kb_cyr');
    return mel_tr($lang, $k);
}

// A cell is a letter or a digit (text 1, uppercase on the key) or a sign (text 2).
/**
 * @param string $cell
 * @return bool
 */
function mel_srch_is_alnum($cell)
{
    return $cell !== '' && preg_match('/^[0-9a-zа-яё]+$/uD', $cell) === 1;
}

// The text shown on the key of cell $cell; '' for the service keys with pictures.
/**
 * @param string $cell
 * @param string $lang
 * @return string
 */
function mel_srch_cell_label($cell, $lang)
{
    if (substr($cell, 0, 3) === 'sw:')
        return mel_srch_switch_label(strval(substr($cell, 3)), $lang);
    if ($cell === 'space' || $cell === 'del')
        return '';
    return mel_srch_is_alnum($cell) ? mb_strtoupper($cell, 'UTF-8') : $cell;
}

// The caption of the item of a key (for the shell): the text of the key or the name of its picture key.
/**
 * @param string $cell
 * @param string $lang
 * @return string
 */
function mel_srch_cell_caption($cell, $lang)
{
    if ($cell === 'space')
        return mel_tr($lang, 'srch_key_space');
    if ($cell === 'del')
        return mel_tr($lang, 'srch_key_del');
    return mel_srch_cell_label($cell, $lang);
}

// The name of the icon of a service key, '' for the other cells.
/**
 * @param string $cell
 * @return string
 */
function mel_srch_cell_icon($cell)
{
    return $cell === 'space' ? 'k_icon_space' : ($cell === 'del' ? 'k_icon_delete' : '');
}

// The font size of a key: 30 for a letter or a sign, 24 for a switch key.
/**
 * @param string $cell
 * @return int
 */
function mel_srch_cell_px($cell)
{
    return substr($cell, 0, 3) === 'sw:' ? MEL_K_PX_CAPTION : MEL_K_PX_ROW;
}

// The colour of a key: letters, digits and pictures text 1, signs and switch keys text 2.
/**
 * @param string $cell
 * @return string
 */
function mel_srch_cell_color($cell)
{
    if (substr($cell, 0, 3) === 'sw:')
        return MEL_K_C_TEXT2;
    return mel_srch_is_alnum($cell) || mel_srch_cell_icon($cell) !== '' ? MEL_K_C_TEXT1 : MEL_K_C_TEXT2;
}

/**
 * @param int $r
 * @param int $c
 * @return string
 */
function mel_srch_key_id($r, $c)
{
    return "k_{$r}_{$c}";
}

// The long form of sel_state with the focus on key $id (as KB rows--selection: row kb<r>, the item and pri:1).
/**
 * @param string $id
 * @return string
 */
function mel_srch_sel($id)
{
    $r = substr($id, 2, 1);
    return "1\n0\n\nkb$r\n$id\npri:1\n$id\n1\n1\n";
}

// The query line as a kit row (width of columns 1..12 of a wide page): the magnifier, the query with the cursor or
// the grey placeholder, at the right the grey hint about voice. Its line is at 0; the screen moves it by the grid
// and the rhythm.
/**
 * @param string $q
 * @param string $lang
 * @return MelKitItem
 */
function mel_srch_qitem($q, $lang)
{
    list(, $w) = MelKit::span('wide', 1, 12);
    $voice = mel_tr($lang, 'srch_voice');
    $vw = MelKit::w($voice, MEL_K_PX_SECONDARY);
    $icon = MelKit::icon_slot('k_icon_search', MEL_K_ICON_SEARCH, MEL_K_C_TEXT2);
    $cursor = MelKit::rect(MEL_K_C_ACCENT, MEL_K_SRCH_CURSOR_W, MEL_K_PX_PAGE_TITLE, array('id' => 'srch_cursor'));
    $vt = MelKit::text($voice, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3);
    if ($q !== '')
    {
        $room = max(0, $w - MEL_K_ICON_SEARCH - MEL_K_ICON_GAP_BUTTON - MEL_K_SRCH_CURSOR_W - 2 * MEL_K_GAP_XS - $vw);
        $t = MelKit::text(MelKit::cut($q, MEL_K_PX_PAGE_TITLE, MEL_K_FACE_REGULAR, $room), MEL_K_PX_PAGE_TITLE,
            MEL_K_C_TEXT1);
        $items = array($icon, $t, $cursor, MelKit::spring(), $vt);
    }
    else
    {
        $t = MelKit::text(mel_tr($lang, 'srch_placeholder'), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT3);
        $items = array($icon, $cursor, $t, MelKit::spring(), $vt);
    }
    $row = MelKit::row($items, array(MEL_K_ICON_GAP_BUTTON, MEL_K_GAP_XS, MEL_K_GAP_XS), 'srch_qline', array('w' => $w));
    return MelKit::cell($row, $w, 'left');
}

// The kit row of row $r (1..3) of layout $layout: twelve keys, id k_<r>_<c>, each with its focusable component.
/**
 * @param string $layout
 * @param int $r
 * @param string $lang
 * @return MelKitItem
 */
function mel_srch_kb_item($layout, $r, $lang)
{
    $layouts = mel_srch_layouts();
    if (!isset($layouts[$layout]))
        $layout = 'cyr';
    $items = array();
    foreach ($layouts[$layout][$r - 1] as $c => $cell)
    {
        $id = mel_srch_key_id($r, $c);
        $icon = mel_srch_cell_icon($cell);
        $items[] = MelKit::key_cap($icon === '' ? mel_srch_cell_label($cell, $lang) : '', $icon,
            mel_srch_cell_px($cell), mel_srch_cell_color($cell), MEL_K_SRCH_KEY, MEL_K_SRCH_KEY, array('id' => $id));
    }
    return MelKit::row($items, MEL_K_GAP_XS, 'kb' . $r);
}

// A row of GComps for a screen of rows.
/**
 * @param string $id
 * @param list<MelGcComp> $defs
 * @param int $h
 * @param bool|null $focusable
 * @param array<string, mixed>|null $ui
 * @return array<string, mixed>
 */
function mel_srch_gcomps_row($id, $defs, $h, $focusable = null, $ui = null)
{
    return array(
        PluginRow::type => PLUGIN_ROW_TYPE_GCOMPS,
        PluginRow::id => $id,
        PluginRow::title => null,
        PluginRow::ui_level => 0,
        PluginRow::height => $h,
        PluginRow::inactive_height => $h,
        PluginRow::focusable => $focusable,
        PluginRow::data => array(
            PluginGCompsRow::defs => $defs,
            PluginGCompsRow::ui_state => $ui,
            PluginGCompsRow::width => 1920));
}

/**
 * @param int $h
 * @return array<string, mixed>
 */
function mel_srch_vgap($h)
{
    return array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => $h, PluginRow::inactive_height => $h);
}

// The state of a new screen: empty query, Cyrillic layout, no view and no search yet.
/**
 * @param string $q
 * @return MelSrchScreen
 */
function mel_srch_state($q)
{
    return array('q' => $q, 'layout' => 'cyr', 'view' => 0, 'sid' => '', 'searched' => '');
}

// Opens the search screen: a new id ("srch:<id>"), a new state; $q the initial query (empty: the empty screen). With
// $q the search runs at once, synchronously (as the tick of the pause does). At most MEL_SRCH_SCREENS screens stay in
// memory: the oldest is dropped with its search. -> the action that opens the screen over the current one.
/**
 * @param string $q
 * @return MelAction
 */
function mel_srch_open($q = '')
{
    do
    {
        $id = substr(mel_rid(), 0, 8);
    }
    while (isset(MelSrch::$screens[$id]));
    $q = $q === '' ? '' : mel_cat_query($q);
    MelSrch::$screens[$id] = mel_srch_state($q);
    while (count(MelSrch::$screens) > MEL_SRCH_SCREENS)
    {
        reset(MelSrch::$screens);
        $old = strval(key(MelSrch::$screens));
        $sid = MelSrch::$screens[$old]['sid'];
        if ($sid !== '')
            mel_catv_search_drop($sid);
        unset(MelSrch::$screens[$old]);
    }
    $lang = mel_catv_lang();
    mel_log(sprintf('search: open, len %d, layout cyr', mb_strlen($q, 'UTF-8')));
    if ($q !== '')
        mel_srch_search($id, $lang, 'open');
    return mel_catv_open_act('srch:' . $id, mel_tr($lang, 'cat_search'));
}

// The search of the state $id of screen: the query after mel_cat_query; shorter than MEL_SRCH_MIN leaves no results.
// Otherwise the first pages of movies and then series (mel_cat_search, no fill: the short row as it is, spec decision
// 9); the listings go to MelCat::$lists and MelCat::$searches, the new search drops the previous id of the screen and
// the oldest searches past MEL_CATV_SEARCHES. $what: for the log ("tick", "open"). -> the number of rows.
/**
 * @param string $id
 * @param string $lang
 * @param string $what
 * @return int
 */
function mel_srch_search($id, $lang, $what)
{
    if (!isset(MelSrch::$screens[$id]))
        return 0;
    $s = &MelSrch::$screens[$id];
    $q = mel_cat_query($s['q']);
    if ($s['sid'] !== '')
    {
        mel_catv_search_drop($s['sid']);
        $s['sid'] = '';
    }
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
    {
        $s['searched'] = $q;
        mel_log(sprintf('search: %s: len %d, short, no rows', $what, mb_strlen($q, 'UTF-8')));
        return 0;
    }
    $start = mel_now();
    $sid = substr(mel_rid(), 0, 8);
    while (isset(MelCat::$searches[$sid]))
        $sid = substr(mel_rid(), 0, 8);
    $rids = array();
    foreach (array('movie', 'series') as $type)
    {
        $found = mel_cat_search($q, array($type => mel_catv_tab_name($type, $lang)), $start);
        if (!isset($found[$type]))
            continue;
        $f = $found[$type];
        $res = $f['res'];
        if (!$res['tiles'])
            continue;
        $st = $f['st'];
        $st['row']['sid'] = $sid;
        $rid = mel_catv_rid($st['row']);
        MelCat::$lists[$rid] = mel_catv_list($st, $res['tiles'], $res['stale']);
        $rids[] = $rid;
    }
    if ($rids)
    {
        MelCat::$searches[$sid] = $rids;
        $s['sid'] = $sid;
    }
    while (count(MelCat::$searches) > MEL_CATV_SEARCHES)
    {
        reset(MelCat::$searches);
        mel_catv_search_drop(strval(key(MelCat::$searches)));
    }
    $s['searched'] = $q;
    mel_log(sprintf('search: %s: len %d, rows %d, layout %s', $what, mb_strlen($q, 'UTF-8'), count($rids),
        $s['layout']));
    return count($rids);
}

// The rows of the results of the state $s: "Movies", "Series" (mel_catv_row_defs, an empty type hidden); a query
// shorter than MEL_SRCH_MIN has none even before the tick of the pause.
/**
 * @param MelSrchScreen $s
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_srch_result_defs($s, $lang)
{
    $defs = array();
    $sid = $s['sid'];
    if (mb_strlen(mel_cat_query($s['q']), 'UTF-8') < MEL_SRCH_MIN || $sid === '' || !isset(MelCat::$searches[$sid]))
        return $defs;
    foreach (MelCat::$searches[$sid] as $rid)
    {
        if (!isset(MelCat::$lists[$rid]))
            continue;
        $list = MelCat::$lists[$rid];
        if (!$list['tiles'])
            continue;
        $defs = array_merge($defs, mel_catv_row_defs($list, $lang));
    }
    return $defs;
}

// The actions of the view of screen $url with the number $view: ENTER on a key or a tile of the results (cat_srch_key),
// the menu, the info panel, the tick of the pause timer (cat_srch_tick with the number of the view), the egg keys.
/**
 * @param string $url
 * @param int $view
 * @return array<string, MelAction>
 */
function mel_srch_acts($url, $view)
{
    $p = array('from' => $url);
    $info = mel_input('cat_info');
    $info[GuiAction::data] = null;
    $tick = mel_input('cat_srch_tick', array('from' => $url, 'view' => strval($view)));
    $tick[GuiAction::data] = null;
    return array(
        GUI_EVENT_KEY_ENTER => mel_input('cat_srch_key', $p, MEL_CARD_DELAY),
        GUI_EVENT_KEY_POPUP_MENU => mel_input('cat_menu', $p),
        GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE => $info,
        GUI_EVENT_TIMER => $tick) + mel_egg_acts();
}

// get_folder_view of screen "srch:<id>": the query line, the three rows of keys, the results under them; the pause
// timer while the query is to be searched (or an old search is to be dropped: a short query after a search, or its
// search gone from MelCat::$searches); sel_state from the shell sent back (the focus stays on the key), else the
// focus on "A" (k_2_3).
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_srch_folder_view($media_url, $sel_state)
{
    $id = strval(substr($media_url, strlen('srch:')));
    if (!isset(MelSrch::$screens[$id]))
        MelSrch::$screens[$id] = mel_srch_state('');
    $s = &MelSrch::$screens[$id];
    $s['view']++;
    $view = $s['view'];
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $layouts = mel_srch_layouts();
    $rows = array();
    $rows[] = mel_srch_vgap(MEL_K_GRID_TOP);
    $q = MelKit::in_grid(mel_srch_qitem($s['q'], $lang), 'wide', 1, 12, MEL_K_GAP_L + MEL_K_GAP_XS);
    $rows[] = mel_srch_gcomps_row('srch_query', $q['defs'], MEL_K_SRCH_QUERY_H);
    for ($r = 1; $r <= 3; $r++)
    {
        $item = MelKit::in_grid(mel_srch_kb_item($s['layout'], $r, $lang), 'wide', 1, 12, 0);
        $ui = array();
        foreach ($layouts[$s['layout']][$r - 1] as $c => $cell)
        {
            $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => mel_srch_key_id($r, $c),
                GCompItemDef::caption => mel_srch_cell_caption($cell, $lang), GCompItemDef::icon_url => null);
        }
        $ui_state = array(GCompUiStateDef::items => $ui, GCompUiStateDef::title => null,
            GCompUiStateDef::bg_url => null, GCompUiStateDef::poster_url => null, GCompUiStateDef::view_params => null);
        $h = $r < 3 ? MEL_K_SRCH_KEY + MEL_K_GAP_XS : MEL_K_SRCH_KEY;
        $rows[] = mel_srch_gcomps_row('kb' . $r, $item['defs'], $h, true, $ui_state);
    }
    $rows[] = mel_srch_vgap(MEL_K_GAP_L * 2);
    $y2 = count($rows);
    $defs = mel_srch_result_defs($s, $lang);
    $rows = array_merge($rows, $defs);
    $rows[] = mel_srch_vgap(MEL_K_GAP_L * 2);
    $url = 'srch:' . $id;
    $r = mel_catv_pane_r(mel_catv_rows_titles($defs, $url));
    $pane = array(
        PluginRowsPane::rows => $rows,
        'row_dup_map' => null,
        PluginRowsPane::focus => array(
            GCompFocusDef::type => GCOMP_FOCUS_DEFAULT_CUT_IMAGE,
            GCompFocusDef::type2 => GCOMP_FOCUS_DEFAULT_RECT),
        PluginRowsPane::bg => null,
        PluginRowsPane::header_enabled => false,
        PluginRowsPane::single_list_navigation => false,
        PluginRowsPane::initial_focus_header => -1,
        PluginRowsPane::initial_focus_item_id => 'k_2_3',
        PluginRowsPane::initial_focus_row_id => 'kb2',
        PluginRowsPane::horizontal_focus_freedom_factor => 0.89,
        PluginRowsPane::horizontal_focus_end_min_offset => 130,
        PluginRowsPane::vertical_focus_freedom_factor => 0.0,
        PluginRowsPane::vertical_focus_gravity => -0.2,
        PluginRowsPane::vertical_focus_end_min_offset => 50,
        PluginRowsPane::screen_r => array('w' => 1920, 'h' => 1080, 'x' => 0, 'y' => 0),
        PluginRowsPane::screen_y2 => 600,
        PluginRowsPane::min_row_index_for_y2 => $y2,
        PluginRowsPane::info_r => $r['info_r'],
        PluginRowsPane::vod_r => $r['vod_r'],
        PluginRowsPane::up_arrow_dy => 0,
        PluginRowsPane::regular_item_params_templates => array('common' => mel_catv_item_tpl(array(3, 3, 3, 4))));
    $acts = mel_srch_acts($url, $view);
    $nq = mel_cat_query($s['q']);
    $search = $s['searched'] !== $nq && mb_strlen($nq, 'UTF-8') >= MEL_SRCH_MIN;
    $drop = $s['sid'] !== '' && ($s['searched'] !== $nq || !isset(MelCat::$searches[$s['sid']]));
    $timer = $search || $drop ? array(GuiTimerDef::delay_ms => MEL_SRCH_PAUSE_MS,
        GuiTimerDef::reset_on_keypress => true) : null;
    $sel = is_string($sel_state) && $sel_state !== '' ? $sel_state : mel_srch_sel('k_2_3');
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_ROWS,
        PluginFolderView::data => array(
            PluginRowsFolderView::pane => $pane,
            PluginRowsFolderView::sel_state => $sel,
            PluginRowsFolderView::actions => $acts,
            PluginRowsFolderView::timer => $timer));
}

// ENTER on key $key (k_<row>_<col>) of screen $url: a letter or a sign goes to the end of the query, "del" removes
// the last character, "space" adds a space (not at the start, not a second one in a row), a switch key changes the
// layout; the query is at most MEL_CAT_QUERY_MAX characters. -> invalidate_folders of the screen; null on an unknown
// key or screen.
/**
 * @param string $url
 * @param string $key
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_key($url, $key, $lang)
{
    $id = $url === '' ? '' : strval(substr($url, strlen('srch:')));
    if (!isset(MelSrch::$screens[$id]) || !preg_match('/^k_([1-3])_([0-9]{1,2})$/D', $key, $m))
        return null;
    $s = &MelSrch::$screens[$id];
    $layouts = mel_srch_layouts();
    $r = intval($m[1]);
    $c = intval($m[2]);
    if (!isset($layouts[$s['layout']][$r - 1][$c]))
        return null;
    $cell = $layouts[$s['layout']][$r - 1][$c];
    if (substr($cell, 0, 3) === 'sw:')
        $s['layout'] = strval(substr($cell, 3));
    else
    {
        $q = $s['q'];
        $len = mb_strlen($q, 'UTF-8');
        if ($cell === 'del')
            $s['q'] = $len > 0 ? mb_substr($q, 0, $len - 1, 'UTF-8') : '';
        elseif ($cell === 'space')
        {
            if ($q !== '' && $len < MEL_CAT_QUERY_MAX && mb_substr($q, $len - 1, 1, 'UTF-8') !== ' ')
                $s['q'] = $q . ' ';
        }
        elseif ($len < MEL_CAT_QUERY_MAX)
            $s['q'] = $q . $cell;
    }
    mel_log(sprintf('search: key, len %d, layout %s, view %d', mb_strlen($s['q'], 'UTF-8'), $s['layout'], $s['view']));
    return mel_catv_invalidate($url);
}

// The tick of the timer of screen $url from view $in->view: of an older view or the query already searched - null (a
// search gone from MelCat::$searches is searched again); shorter than MEL_SRCH_MIN - drops the old search and its
// sid, no result rows, invalidate_folders; else the synchronous search and invalidate_folders.
/**
 * @param string $url
 * @param stdClass $in
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_tick($url, $in, $lang)
{
    $id = strval(substr($url, strlen('srch:')));
    if (!isset(MelSrch::$screens[$id]))
        return null;
    $s = &MelSrch::$screens[$id];
    if (intval(mel_catv_in($in, 'view')) !== $s['view'])
    {
        mel_log(sprintf('search: tick stale view %s of %d, skipped', mel_catv_in($in, 'view'), $s['view']));
        return null;
    }
    if ($s['sid'] !== '' && !isset(MelCat::$searches[$s['sid']]))
    {
        $s['sid'] = '';
        $s['searched'] = '';
    }
    $q = mel_cat_query($s['q']);
    if ($s['searched'] === $q)
    {
        mel_log('search: tick same query, skipped');
        return null;
    }
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
    {
        if ($s['sid'] !== '')
        {
            mel_catv_search_drop($s['sid']);
            $s['sid'] = '';
        }
        $s['searched'] = $q;
        mel_log(sprintf('search: tick: len %d, short, no rows', mb_strlen($q, 'UTF-8')));
        return mel_catv_invalidate($url);
    }
    mel_srch_search($id, $lang, 'tick');
    return mel_catv_invalidate($url);
}

// Input of the screen: cat_srch_key (a key or a tile of the results, as ENTER of the catalog), cat_srch_tick.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_srch_input($in, $control)
{
    $from = mel_catv_in($in, 'from');
    if (strpos($from, 'srch:') !== 0)
        return null;
    $id = strval(substr($from, strlen('srch:')));
    if ($control === 'cat_srch_key')
    {
        $key = mel_catv_in($in, 'selected_item_id');
        if (preg_match('/^k_[1-3]_[0-9]{1,2}$/D', $key) && isset(MelSrch::$screens[$id]))
            return mel_srch_key($from, $key, mel_catv_lang());
        return mel_catv_enter($in);
    }
    if ($control === 'cat_srch_tick')
        return mel_srch_tick($from, $in, mel_catv_lang());
    return null;
}

// Whether screen "srch:<id>" has more than one result row (the strip of the row titles of the info panel, as
// mel_catv_key_titles of a "cat_search:<id>").
/**
 * @param string $url
 * @return bool
 */
function mel_srch_titles($url)
{
    $id = strval(substr($url, strlen('srch:')));
    $sid = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['sid'] : '';
    $groups = 0;
    foreach (isset(MelCat::$searches[$sid]) ? MelCat::$searches[$sid] : array() as $rid)
        $groups += isset(MelCat::$lists[$rid]) ? 1 : 0;
    return $groups > 1;
}
