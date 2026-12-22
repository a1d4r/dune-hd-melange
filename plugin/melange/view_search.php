<?php
// The search screen of the catalog ("srch:<id>" and after a jump of the keyboard "srch:<id>.<n>", view_catalog.php):
// the query line, the own keyboard 4 x 12 (the digits over Cyrillic or Latin, spec decision 16), the results under it.
// Each key press changes the state in memory of php_server (MelSrch, by the id of the screen) and answers
// invalidate_folders of the screen. The keyboard has an invisible focusable guard past each edge of every row
// (k_<row>_L, k_<row>_R): a key of the edge size shifted 1 px outward from the edge key (the focus frame barely moves
// when RIGHT or LEFT on the edge key goes to the guard). The first tick with the focus on a guard moves the focus with
// run_default of the keys inside the same rows fragment (the scroll of the result rows stays): from the right guard
// key_rew then key_right to the far key of the row, from the left key_fwd then key_left; from a poster or a key of
// another row to the near key (key_left / key_right). The next tick on a guard of the same row (either side, the
// shell did not move the focus to a key between them) answers plugin_replace_path to the same screen under a new
// media_url (srch:<id>.<n>) with own sel_state on the target key (spec decision 13, probe 8h). ENTER on a guard is the
// action of the same target key. The view timer is one for all ({MEL_SRCH_TICK_MS,
// reset_on_keypress: true} in every view, re-armed by change_behaviour): the tick
// jumps from a guard, polls the background search of the screen (search_bg.php, mel_srch_poll: wait, a reply, or
// past the deadline the background died - the search synchronously, not before the pause below), starts the search at
// once when the query is not searched yet and no job is on its way (mel_srch_launch: the answer in the cache, the job
// of the background or, with no background, the search synchronously; the open with a query calls it too), or waits
// MEL_SRCH_SYNC_PAUSE_MS since the last action before the synchronous search with no background and no answer in the
// cache, else re-arms the timer; an idle screen without a search (the focus unchanged for MEL_SRCH_IDLE_AFTER_MS)
// ticks less often (MEL_SRCH_IDLE_MS). A search stays in memory as long as its screen (MEL_CATV_SEARCHES screens, the
// oldest used goes with its search: mel_srch_add).
// A typed query asks the suggestions of the server (search_bg.php, the job of kind 'suggest', spec decision 17): their
// rows have no "Show all", an empty answer shows no note, a failed one (429, 503, the net) leaves the rows as they
// were; a chip, the window "Search" and the open with a query ask the full search (kind 'full': the first pages, the
// notes). A new letter keeps the job of the suggestions on its way (one job in flight; a query shorter than
// MEL_SRCH_MIN lets it go, a job of the full search is let go by any new query):
// the reply of the job of an older query goes to the screen at once (its rows), an empty answer or an error of the
// older query is not shown, and the current query starts in the same tick. The suggestions of the query shown and the
// query unchanged for MEL_SRCH_SYNC_PAUSE_MS (the arrows do not count), the tick asks the full search
// (mel_srch_full_due), the one that shows the suggestions too; with no background a later one, as long since the
// suggestions were shown: its answer merges into the rows of the suggestions (the tiles keep their places and the ids
// of their items, the new ones at the end, "Show all" of the full answer); a failed one keeps them with no note;
// "Nothing found" only when it is empty and no suggestions are shown.
// The focus in the result rows after the typing (mel_srch_in_rows, spec decision 19): any invalidate_folders there
// fades the info panel out and in and holds the timer for 2-3 s, so the screen is rebuilt once, by the full answer. The
// suggestions not shown yet only wait in memory (MelSrchCache::$sug), the full search starts after the pause without
// them (their job let go), a tick that shows nothing answers change_behaviour. The rows of the same query keep their
// tiles under the full answer (mel_srch_base); the rows of another query go whole, as with the focus on the keyboard
// (spec decision 22), only the keys of their tiles stay for the focus (mel_srch_rekey).
// A tile of the suggestions the full answer does not have is short (no description, background, runtime...): the focus
// resting on it, its meta is asked in the background and its card completed once, the rows and the focus as they are
// (mel_srch_tile_step).
// The query is in no log: the log gets its length and the state only (not every tick: a jump, a search, an idle
// change). The recent queries (data_dir/search_recent.json, at most 3: spec section 6, decision 10) are the GComps row
// of chips under the keyboard when the query is shorter than MEL_SRCH_MIN and there are records; a chip starts its
// query at once (cache, background, synchronously) and turns the focus to the kb3 key nearest by x to it; ENTER on a
// tile of the results remembers the query; POP UP on a chip clears the recent queries and puts the focus on "A".
// A search on its way is not shown (spec decision 20): a tick that only starts a job answers change_behaviour. "Nothing
// found" and the error of the server are a title row without tiles.
// The query line from r25 (mel_srch_field_on) is the text field of the shell (spec decision 20): the microphone of the
// remote anywhere on the screen moves the focus to it and starts the voice (mel_srch_mic), ENTER on it too; its apply
// (mel_srch_field_apply) is as typing. After the voice (spec decision 21) the reply that shows the first rows of the
// query said moves the focus from the field to their first tile (mel_srch_to_rows); a press or the focus gone from the
// field before that leaves it where it is (to_rows of MelSrch). On older firmware the line starts with the microphone
// key srch_mic over "1": ENTER on it and the microphone of the remote open the window "Search" of the shell with the
// query of the screen, its apply sets the query and searches at once (spec section 7). CLEAR of the remote is the key
// "del". The server, the cache of answers and the job get the query lowercased with the runs of spaces one
// (mel_srch_norm of search_bg.php), the line and the chips show it as typed. Needs view_catalog.php (MelCat,
// mel_catv_row_defs, mel_catv_title_row, mel_catv_invalidate, mel_catv_open_act, mel_catv_pane_r,
// mel_catv_rows_titles, mel_catv_tab_name, mel_catv_rid, mel_catv_list, mel_catv_search_drop, mel_catv_enter,
// mel_catv_menu, mel_catv_lang, mel_catv_in, mel_catv_input, MEL_CATV_SEARCHES), catalog.php (mel_cat_search,
// mel_cat_query, MEL_CAT_QUERY_MAX), search_bg.php (the background job and the cache of answers; mel_srch_norm),
// search_recent.php (the recent queries: data_dir/search_recent.json), kit.php (MelKit), gcomps.php (mel_gc_geom,
// mel_gc_align), common.php (mel_fw_r), playback.php (mel_replace_act), main.php (mel_tr, mel_input, mel_rid, mel_log,
// mel_now, mel_data_dir, mel_write_file, mel_screen_key_acts, mel_search_dialog_act, mel_close_and). PHP 5.3.6,
// firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/search_bg.php';
require_once dirname(__FILE__) . '/search_recent.php';

// The timer of the views of the screen, ms (guards, the search and the poll count on it) and the one in idle; the
// focus unchanged for MEL_SRCH_IDLE_AFTER_MS, ms, is idle.
define('MEL_SRCH_TICK_MS', 150);
define('MEL_SRCH_IDLE_MS', 1000);
define('MEL_SRCH_IDLE_AFTER_MS', 300000);
// The attempts in a row from one guard row (either side) with no other focus between them at most (a loop if the
// shell does not apply sel_state): further ticks on it do not jump, the timer stays.
define('MEL_SRCH_JUMP_MAX', 3);
// The pause after the last action before the synchronous search with no background, ms (spec section 5 item 7): a
// synchronous search holds php_server 2.4-4.7 s; the background job starts at once (decision 3).
define('MEL_SRCH_SYNC_PAUSE_MS', 500);
// The query length the search starts from (spec decision 8).
define('MEL_SRCH_MIN', 2);
// The id of the text field of the query line: the shell sends its text under this key (as the search of the Dune).
define('MEL_SRCH_FIELD', 'pattern');
// The strip of the text of the field from the left of the field, px: the shell draws the microphone button (121) and a
// gap (14) before it (measured on the device, r25). It starts at the left edge of the second column of the keys.
define('MEL_SRCH_FIELD_STRIP', 135);
// The apply of the field this long after the screen asked for the voice (mel_srch_say) is of the voice, s: the window
// of the voice with nothing said closes by itself in 5.3 s (seen on the device, r25), a phrase takes longer.
define('MEL_SRCH_SAY_S', 15);
// The focus rests on a short tile this long before its meta is asked, ms (mel_srch_tile_step): the tiles passed by are not.
define('MEL_SRCH_REST_MS', 400);

class MelSrch
{
    // The states by the id of the screen (the part after "srch:"). Memory of php_server only. The fields:
    // q - the query as typed;
    // layout - the layout of the keys: 'cyr', 'lat';
    // view - the number of the last view (the tick action carries it);
    // sid - the id of the search of the results, '' none;
    // searched - the query last searched (not searched again by the next tick);
    // rev - the revision of the media_url (srch:<id>.<rev>);
    // jump - the target key of a replace_path jump, for sel_state of the next view, '' none;
    // t_last - the time of the last action (a key, a jump, a focus change between ticks): the idle, the pause of the
    //   synchronous search with no background;
    // focus - the focus the screen expects on the next tick (a jump writes there its target key, not seen yet);
    // guard - the last guard jumped from, '' none;
    // streak - the attempts in a row from the row of that guard (either side);
    // idle - whether the screen is idle;
    // job - the number of its background job, 0 none;
    // job_q - the query of that job after mel_srch_norm, '' none (a new letter keeps the job, its reply is parsed by
    //   its own query);
    // job_kind - the kind of that job: 'full', 'suggest', '' none;
    // shown - the kind of the answer shown for searched: 'suggest', 'full', '' none yet (only mel_srch_apply writes
    //   it);
    // rows_q - the query of the rows on the screen, '' none yet: not searched when its suggestions failed (the rows
    //   stay, spec decision 17) (only mel_srch_apply writes it);
    // rekeyed - whether the rows last shown have keys of mel_srch_rekey: the next rows of the screen clear the panels of
    //   the shell too, it keeps them by the id of the item (only mel_srch_apply writes it);
    // note - the title row under the keyboard: its translation key ("Nothing found", the error of the server), '' rows;
    // recent - the recent queries at the last view: the chips rc_<n> and the menu work by it, not by the file, which
    //   another screen may change while this view is cached;
    // t_q - the time the query last changed (the pause before the full search, mel_srch_full_due);
    // t_sug - the time the suggestions were last shown (the same pause);
    // typed - whether the query is typed: the tick asks its suggestions first; false (of a chip, the window "Search" or
    //   the open with a query, mel_srch_run_now) - the full search at once, its answer replaces the rows with the focus
    //   in them too;
    // focus_rows - the ids of the rows of the last view that take the focus, from the query line down (the way of the
    //   focus to the field and back);
    // to_rows - whether the first rows of the query said take the focus (mel_srch_to_rows): any apply of the field, a
    //   press that comes to mel_srch_input_act (not Fav and not the color keys, which go past it, nor LEFT and RIGHT
    //   inside the field) and a tick with the focus out of the field drop it;
    // t_say - the time the screen itself asked for the voice (mel_srch_say), 0 not asked: any apply of the field and
    //   the same presses drop it, a tick does not;
    // short - the items of the rows (selected_item_id) whose panel the shell keeps short: a tick saw the focus on them
    //   with a short tile (mel_srch_tile_short); all dropped with the panels of the shell (mel_srch_input).
    /** @var array<string, MelSrchScreen> */
    public static $screens = array();
    // Clear the panels of the shell with the answer to this input of the screen (a tick, a chip, the window "Search"):
    // an item of the rows changed its data or its title under the same id (mel_srch_apply, mel_srch_tile_step). The answer
    // (mel_srch_input, mel_srch_rows_clear) drops it.
    /** @var bool */
    public static $clear_panels = false;
}

// The keyboard layouts: one table, four rows of twelve keys each (spec section 4, decision 16): row 0 (kb0) the digits,
// "-" and ":", the same in both layouts; rows 1..3 the letters. A letter is stored lowercase (the query gets lowercase
// letters, the key shows it in uppercase); 'space' and 'del' are the two service keys, 'sw:<layout>' a switch key that
// opens that layout. Both layouts have the same ids and x positions.
/**
 * @return array<string, list<list<string>>>
 */
function mel_srch_layouts()
{
    static $t = null;
    if ($t === null)
        $t = array(
            'cyr' => array(
                array('1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '-', ':'),
                array('й', 'ц', 'у', 'к', 'е', 'н', 'г', 'ш', 'щ', 'з', 'х', 'ъ'),
                array('ф', 'ы', 'в', 'а', 'п', 'р', 'о', 'л', 'д', 'ж', 'э', 'ё'),
                array('я', 'ч', 'с', 'м', 'и', 'т', 'ь', 'б', 'ю', 'space', 'del', 'sw:lat')),
            'lat' => array(
                array('1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '-', ':'),
                array('q', 'w', 'e', 'r', 't', 'y', 'u', 'i', 'o', 'p', '\'', '&'),
                array('a', 's', 'd', 'f', 'g', 'h', 'j', 'k', 'l', '!', '?', '+'),
                array('z', 'x', 'c', 'v', 'b', 'n', 'm', ',', '.', 'space', 'del', 'sw:cyr')));
    return $t;
}

// The label of the switch key to layout $to: the one place of the captions ("ABC", "РУС"): the key is signed with the
// layout it opens (spec decisions 12, 14 and 16).
/**
 * @param string $to
 * @param string $lang
 * @return string
 */
function mel_srch_switch_label($to, $lang)
{
    return mel_tr($lang, $to === 'lat' ? 'srch_kb_lat' : 'srch_kb_cyr');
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

// The width of a key of the search keyboard (decision 18, mock R4): twelve keys MEL_K_GAP_XS apart fill columns 1..12
// of a wide page (MelKit::span), from the left margin to the right one; the keys, the guards, the microphone key and
// the x of a column go by it, the height stays MEL_K_SRCH_KEY.
/**
 * @return int
 */
function mel_srch_key_w()
{
    list(, $w) = MelKit::span('wide', 1, 12);
    return intval(($w - 11 * MEL_K_GAP_XS) / 12);
}

// The query line as a kit row (width of columns 1..12 of a wide page): the microphone key srch_mic (a key of the
// keyboard: mel_srch_key_w x MEL_K_SRCH_KEY, the icon k_icon_mic, focusable; over the first column, so DOWN from it
// goes to "1"), MEL_K_GAP_S from it the query with the cursor or the grey placeholder (spec decision 15, mock M1): the
// line before r25 (mel_srch_field_on). Its line is at 0 (the key centred on it); the screen moves it by the grid and
// the rhythm.
/**
 * @param string $q
 * @param string $lang
 * @return MelKitItem
 */
function mel_srch_qitem($q, $lang)
{
    list(, $w) = MelKit::span('wide', 1, 12);
    $kw = mel_srch_key_w();
    $mic = MelKit::key_cap('', 'k_icon_mic', MEL_K_PX_ROW, MEL_K_C_TEXT1, $kw, MEL_K_SRCH_KEY,
        array('id' => 'srch_mic'));
    $cursor = MelKit::rect(MEL_K_C_ACCENT, MEL_K_SRCH_CURSOR_W, MEL_K_PX_PAGE_TITLE, array('id' => 'srch_cursor'));
    if ($q !== '')
    {
        $room = max(0, $w - $kw - MEL_K_GAP_S - MEL_K_SRCH_CURSOR_W - MEL_K_GAP_XS);
        $t = MelKit::text(MelKit::cut($q, MEL_K_PX_PAGE_TITLE, MEL_K_FACE_REGULAR, $room), MEL_K_PX_PAGE_TITLE,
            MEL_K_C_TEXT1);
        $items = array($mic, $t, $cursor);
    }
    else
    {
        $t = MelKit::text(mel_tr($lang, 'srch_placeholder'), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT3);
        $items = array($mic, $cursor, $t);
    }
    $row = MelKit::row($items, array(MEL_K_GAP_S, MEL_K_GAP_XS), 'srch_qline', array('w' => $w));
    return MelKit::cell($row, $w, 'left');
}

// Whether the query line is the text field of the shell (MEL_FW_SRCH_FIELD_R).
/**
 * @return bool
 */
function mel_srch_field_on()
{
    return mel_fw_r() >= MEL_FW_SRCH_FIELD_R;
}

// The query line of screen $url as the text field of the shell with query $q (spec decision 20, mock F1): the field of
// the search of the Dune (search_screen.php of shell_ext r25) with no keyboard of its own (has_osk 0: then the shell
// takes "width"; the height, the font and the microphone button are its own, so w and h are -1). Its strip starts at
// the second column of the keys, its right edge is theirs, its centre on the line of the row (as mel_srch_qitem).
// -> array(the component, its item of ui_state with the text).
/**
 * @param string $q
 * @param string $url
 * @param string $lang
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function mel_srch_field($q, $url, $lang)
{
    list($left, $w) = MelKit::span('wide', 1, 12);
    $x = $left + mel_srch_key_w() + MEL_K_GAP_XS - MEL_SRCH_FIELD_STRIP;
    $def = array(
        GComponentDef::id => MEL_SRCH_FIELD,
        GComponentDef::geom_def => mel_gc_geom(-1, -1, mel_gc_align($x,
            MEL_K_GAP_L + MEL_K_GAP_XS - intval(MEL_K_SRCH_QUERY_H / 2), false, false, HALIGN_LEFT, VALIGN_CENTER,
            HALIGN_LEFT, VALIGN_CENTER, null)),
        GComponentDef::margins_def => null,
        GComponentDef::kind => GCOMPONENT_TEXT_FIELD,
        GComponentDef::specific_def => array(
            GCompTextFieldDef::def => array(
                GuiTextFieldDef::initial_value => $q,
                GuiTextFieldDef::numeric => false,
                GuiTextFieldDef::password => false,
                GuiTextFieldDef::has_osk => 0,
                GuiTextFieldDef::width => $left + $w - $x,
                GuiTextFieldDef::apply_action => mel_input('cat_srch_apply', array('from' => $url))),
            GCompTextFieldDef::params => array(
                'low_osk' => 1,
                'text_field_move_changed' => 1,
                'text_field_osk_layout_has_background' => 0,
                'text_field_osk_exit_on_move_down' => 1,
                'text_field_apply_on_edit' => 1,
                'text_field_apply_on_enter' => 1,
                'text_field_apply_on_move' => 0,
                'text_field_apply_unchanged' => 1,
                'text_field_apply_unchanged_on_move' => 0,
                'mic_mode' => 1,
                'empty_value_caption' => mel_tr($lang, 'srch_placeholder'))),
        GComponentDef::focusable_def => array(
            GCompFocusableDef::sel_margins => null,
            GCompFocusableDef::background_url => null));
    return array($def, array(GCompItemDef::type => GCOMP_ITEM_TEXT_FIELD, GCompItemDef::id => MEL_SRCH_FIELD,
        GCompItemDef::left_caption => null, GCompItemDef::caption => $q));
}

// The kit row of row $r (0..3) of layout $layout: twelve keys mel_srch_key_w x MEL_K_SRCH_KEY, MEL_K_GAP_XS apart,
// id k_<r>_<c>, each with its focusable component, and the invisible focusable guards at its edges, id
// mel_srch_guard_id (MelKit::key_guarded_row): each guard is a key box shifted 1 px outward from the edge key (left
// x = first key x - 1, right x = last key x + 1).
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
    $kw = mel_srch_key_w();
    $items = array();
    foreach ($layouts[$layout][$r] as $c => $cell)
    {
        $id = mel_srch_key_id($r, $c);
        $icon = mel_srch_cell_icon($cell);
        $items[] = MelKit::key_cap($icon === '' ? mel_srch_cell_label($cell, $lang) : '', $icon,
            mel_srch_cell_px($cell), mel_srch_cell_color($cell), $kw, MEL_K_SRCH_KEY, array('id' => $id));
    }
    return MelKit::key_guarded_row($items, MEL_K_GAP_XS, $kw, MEL_K_SRCH_KEY,
        mel_srch_guard_id($r, 'L'), mel_srch_guard_id($r, 'R'), 'kb' . $r);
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

// The id of the screen and the revision of its media_url from "srch:<id>" or "srch:<id>.<rev>": array(id, rev).
/**
 * @param string $media_url
 * @return array{string, int}
 */
function mel_srch_url_parts($media_url)
{
    $rest = strval(substr($media_url, strlen('srch:')));
    $dot = strpos($rest, '.');
    if ($dot === false)
        return array($rest, 0);
    return array(substr($rest, 0, $dot), intval(substr($rest, $dot + 1)));
}

// The id of the screen by its media_url ("srch:<id>" or "srch:<id>.<rev>").
/**
 * @param string $media_url
 * @return string
 */
function mel_srch_id($media_url)
{
    $p = mel_srch_url_parts($media_url);
    return $p[0];
}

// The guard of row $r at the edge $side ('L' or 'R'): k_<r>_L, k_<r>_R.
/**
 * @param int $r
 * @param string $side
 * @return string
 */
function mel_srch_guard_id($r, $side)
{
    return "k_{$r}_{$side}";
}

// What key id $id means on layout $layout: array($r, $c, $side) of a key k_<r>_<c> (side '') or a guard k_<r>_L /
// k_<r>_R (side 'L' or 'R', $c the far key of the row on $layout); null if $id is no key and no guard.
/**
 * @param string $id
 * @param string $layout
 * @return array{int, int, string}|null
 */
function mel_srch_key_parts($id, $layout)
{
    if (!preg_match('/^k_([0-3])_([0-9]{1,2}|[LR])$/D', $id, $m))
        return null;
    $r = intval($m[1]);
    if ($m[2] === 'L' || $m[2] === 'R')
    {
        $lays = mel_srch_layouts();
        if (!isset($lays[$layout]))
            $layout = 'cyr';
        return array($r, $m[2] === 'L' ? count($lays[$layout][$r]) - 1 : 0, $m[2]);
    }
    return array($r, intval($m[2]), '');
}

// The row of guard id $id (k_<row>_L / k_<row>_R): 0..3, or -1 if $id is not a guard.
/**
 * @param string $id
 * @return int
 */
function mel_srch_guard_row($id)
{
    return preg_match('/^k_([0-3])_[LR]$/D', $id, $m) === 1 ? intval($m[1]) : -1;
}

// The target key of guard $side ('L' or 'R') of row $r on $layout when the focus came from $from (the tick T and
// ENTER on a guard): the near key of the row (key_left from the right guard, key_right from the left) when $from is
// not empty and not a key k_<r>_<col> of the same row (a poster or a key of another row); the far key round the row
// when $from is empty or a key of the same row. -> array($col, $id, $to_near).
/**
 * @param int $r
 * @param string $side
 * @param string $layout
 * @param string $from
 * @return array{int, string, bool}
 */
function mel_srch_guard_target($r, $side, $layout, $from)
{
    $layouts = mel_srch_layouts();
    $lay = isset($layouts[$layout]) ? $layout : 'cyr';
    $n = count($layouts[$lay][$r]);
    $far = $side === 'L' ? $n - 1 : 0;
    $near = $side === 'L' ? 0 : $n - 1;
    $to_near = $from !== '' && preg_match('/^k_' . $r . '_[0-9]{1,2}$/D', $from) !== 1;
    $col = $to_near ? $near : $far;
    return array($col, mel_srch_key_id($r, $col), $to_near);
}

// The state of a new screen: empty query, Cyrillic layout, no view and no search yet, revision $rev of the media_url,
// the time of the last action now.
/**
 * @param int $rev
 * @return MelSrchScreen
 */
function mel_srch_state($rev = 0)
{
    return array('q' => '', 'layout' => 'cyr', 'view' => 0, 'sid' => '', 'searched' => '',
        'rev' => intval($rev), 'jump' => '', 't_last' => mel_now(), 'focus' => '', 'guard' => '', 'streak' => 0,
        'idle' => false, 'job' => 0, 'job_q' => '', 'job_kind' => '', 'shown' => '', 'rows_q' => '', 'rekeyed' => false,
        'note' => '', 'recent' => array(), 't_q' => mel_now(), 't_sug' => 0.0, 'typed' => true,
        'focus_rows' => array(), 'to_rows' => false, 't_say' => 0.0, 'short' => array());
}

// Moves the screen $id to the end of MelSrch::$screens (the last used; no reference to its state is kept here).
// Never call it while holding a reference to the state ($s = &MelSrch::$screens[$id]): unset detaches that reference
// from the entry written back.
/**
 * @param string $id
 * @return void
 */
function mel_srch_touch($id)
{
    if (!isset(MelSrch::$screens[$id]))
        return;
    $s = MelSrch::$screens[$id];
    unset(MelSrch::$screens[$id]);
    MelSrch::$screens[$id] = $s;
}

// The screen of $url (srch:<id>, srch:<id>.<rev>) as the last used one; gone from memory (evicted while in the stack) -
// a new empty state with the revision of $url and, with $what, a line of the log. Take the reference to the state after
// it (mel_srch_touch). -> the id of the screen.
/**
 * @param string $url
 * @param string $what
 * @return string
 */
function mel_srch_screen($url, $what = '')
{
    list($id, $rev) = mel_srch_url_parts($url);
    if (isset(MelSrch::$screens[$id]))
        mel_srch_touch($id);
    else
    {
        mel_srch_add($id, $rev);
        if ($what !== '')
            mel_log("search: $what, screen gone, reset");
    }
    return $id;
}

// Drops the search of screen state $s: its sid with its listings (no result rows); no sid - nothing.
/**
 * @param MelSrchScreen $s
 * @return void
 */
function mel_srch_drop_sid(&$s)
{
    if ($s['sid'] !== '')
    {
        mel_catv_search_drop($s['sid']);
        $s['sid'] = '';
    }
}

// The background job of screen state $s let go (its number dropped): a reply of it is never taken.
/**
 * @param MelSrchScreen $s
 * @param string $why
 * @return void
 */
function mel_srch_bg_forget(&$s, $why)
{
    $gen = intval($s['job']);
    $s['job'] = 0;
    $s['job_q'] = '';
    $s['job_kind'] = '';
    if ($gen !== 0)
        mel_srch_bg_abandon($gen, $why);
}

// Sets the query of screen state $s to $q as is (the typed text); mel_srch_norm tells whether the normalized query
// changed: then the job of the screen is let go if the query became shorter than MEL_SRCH_MIN (no rows then, spec
// section 3) or the job is of the full search (kind 'full': 3-4 s of an outdated query; a job of the suggestions is
// kept, decision 3), searched and note reset, the time of the last action and of the change of the query now (t_last
// for the idle, t_q for the pause before the full search), the query typed (mel_srch_run_now drops it). -> changed.
/**
 * @param MelSrchScreen $s
 * @param string $q
 * @return bool
 */
function mel_srch_set_query(&$s, $q)
{
    $q = strval($q);
    $was = mel_srch_norm($s['q']);
    $s['q'] = $q;
    $now = mel_srch_norm($q);
    if ($now === $was)
        return false;
    if ($s['job'] !== 0 && mb_strlen($now, 'UTF-8') < MEL_SRCH_MIN)
        mel_srch_bg_forget($s, 'a short query');
    elseif ($s['job'] !== 0 && $s['job_kind'] === 'full')
        mel_srch_bg_forget($s, 'a new query');
    $s['searched'] = '';
    $s['note'] = '';
    $s['t_last'] = mel_now();
    $s['t_q'] = $s['t_last'];
    $s['typed'] = true;
    return true;
}

// A query shorter than MEL_SRCH_MIN: no results, the old search dropped, the job of the screen (if any) let go,
// searched = query, no note. A line of the log when the state changed (or not the tick). -> changed.
/**
 * @param MelSrchScreen $s
 * @param string $what
 * @return bool
 */
function mel_srch_short(&$s, $what)
{
    $q = mel_srch_norm($s['q']);
    $changed = $s['searched'] !== $q || $s['sid'] !== '' || $s['note'] !== '';
    mel_srch_bg_forget($s, 'a short query');
    mel_srch_drop_sid($s);
    $s['searched'] = $q;
    $s['note'] = '';
    if ($changed || $what !== 'tick')
        mel_log(sprintf('search: %s: len %d, short, no rows', $what, mb_strlen($q, 'UTF-8')));
    return $changed;
}

// Adds a new empty state of screen $id (media_url revision $rev) and keeps at most MEL_CATV_SEARCHES screens: the
// oldest used is dropped with its search (the only way a search of a screen goes but its own new one).
/**
 * @param string $id
 * @param int $rev
 * @return void
 */
function mel_srch_add($id, $rev)
{
    MelSrch::$screens[$id] = mel_srch_state($rev);
    while (count(MelSrch::$screens) > MEL_CATV_SEARCHES)
    {
        reset(MelSrch::$screens);
        $old = strval(key(MelSrch::$screens));
        mel_srch_drop_sid(MelSrch::$screens[$old]);
        mel_srch_bg_forget(MelSrch::$screens[$old], 'the screen gone');
        unset(MelSrch::$screens[$old]);
    }
}

// Opens the search screen: a new id ("srch:<id>"), a new state; $q the initial query (empty: the empty screen). With
// $q the search starts at once through mel_srch_run_now (an answer in the cache, the background job and
// the poll on the view timer, or synchronously with no background). At most MEL_CATV_SEARCHES screens stay in
// memory: the oldest used is dropped with its search. -> the action that opens the screen over the current one.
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
    mel_srch_add($id, 0);
    $s = &MelSrch::$screens[$id];
    $lang = mel_catv_lang();
    mel_log(sprintf('search: open, len %d, layout cyr', mb_strlen($q, 'UTF-8')));
    if ($q !== '')
        mel_srch_run_now($s, $id, $q, $lang, 'open');
    return mel_catv_open_act('srch:' . $id, mel_tr($lang, 'cat_search'));
}

// The search of screen $id by its query after mel_srch_norm, of kind $kind ('full' the first pages of the search,
// 'suggest' the suggestions of a typed query, spec decision 17): shorter than MEL_SRCH_MIN leaves no results; an answer
// ready in the cache (mel_srch_cached: of 'full' for each type a fresh first page of catalog.php or a fresh mark of an
// empty answer; of 'suggest' the suggestions in memory) is the rows at once without a request; else the job of the
// background (mel_srch_bg_start: the poll on the view timer), with no background (or it died) the
// search synchronously (mel_srch_search). Called by the tick, mel_srch_run_now and the tick after the background died.
// $what: for the log ("open", "tick"). $at: the item under the focus when it is in the result rows after the typing
// (the tick), else ''; what it changes in the rows - mel_srch_base, mel_srch_rekey. -> whether the
// screen has changed (a job only started: no).
/**
 * @param string $id
 * @param string $lang
 * @param string $what
 * @param string $kind
 * @param string $at
 * @return bool
 */
function mel_srch_launch($id, $lang, $what, $kind, $at)
{
    if (!isset(MelSrch::$screens[$id]))
        return false;
    $s = &MelSrch::$screens[$id];
    $q = mel_srch_norm($s['q']);
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
    {
        return mel_srch_short($s, $what);
    }
    $found = mel_srch_cached($q, $lang, $kind);
    if ($found !== null)
        return mel_srch_apply($id, $lang, $found, 'cache', $q, $at);
    // A new job or the synchronous search replaces the note of the previous answer (its old rows stay).
    $noted = $s['note'] !== '';
    $s['note'] = '';
    mel_srch_bg_forget($s, 'a new search');
    if (mel_srch_bg_why() === '')
    {
        $gen = mel_srch_bg_start($q, $kind);
        if ($gen !== 0)
        {
            $s['job'] = $gen;
            $s['job_q'] = $q;
            $s['job_kind'] = $kind;
            return $noted;
        }
    }
    return mel_srch_search($id, $lang, $what, $kind, $at) || $noted;
}

// Query $q (as typed) of state $s of screen $id searched now, not typing (a chip, the window "Search", the open with a
// query: a new screen, no job): the query line set (mel_srch_set_query), the job on its way let go ($what for its line
// of the log: 'chip' - "a chip", else "the window of the search"), the full search at once (mel_srch_launch: cache,
// background, synchronously with no background; no pause).
/**
 * @param MelSrchScreen $s
 * @param string $id
 * @param string $q
 * @param string $lang
 * @param string $what
 * @return void
 */
function mel_srch_run_now(&$s, $id, $q, $lang, $what)
{
    $s['idle'] = false;
    mel_srch_set_query($s, $q);
    $s['typed'] = false;
    $s['t_last'] = mel_now();
    mel_srch_bg_forget($s, $what === 'chip' ? 'a chip' : 'the window of the search');
    mel_srch_launch($id, $lang, $what, 'full', '');
}

// Whether the synchronous search of kind $kind (as mel_srch_launch) of query $q of state $s must wait for the pause
// MEL_SRCH_SYNC_PAUSE_MS after the last action $now: true with no background (mel_srch_bg_why non-empty, the same check
// as mel_srch_launch), no answer of the kind in the cache and less than the pause since t_last (a letter or a focus
// change); false with the background, an answer in the cache (it shows at once even with no background) or the pause
// passed.
/**
 * @param MelSrchScreen $s
 * @param string $q
 * @param string $lang
 * @param float $now
 * @param string $kind
 * @return bool
 */
function mel_srch_sync_wait($s, $q, $lang, $now, $kind)
{
    if (mel_srch_bg_why() === '')
        return false;
    if (($now - floatval($s['t_last'])) * 1000 >= MEL_SRCH_SYNC_PAUSE_MS)
        return false;
    return mel_srch_cached($q, $lang, $kind) === null;
}

// Whether the tick asks the full search of query $q (after mel_srch_norm) of state $s at $now (spec decision 17): the
// suggestions of the query are on the screen (or their answer was empty or failed: searched, shown 'suggest'; so also
// after a full job of it died or failed to start), the query
// unchanged for MEL_SRCH_SYNC_PAUSE_MS (t_q: a letter, a backspace, CLEAR, a space; the arrows do not count) and, with
// no background, as long since the suggestions were shown (t_sug) and since the last action (t_last: an arrow too; the
// synchronous search holds the remote, not right after a press - spec section 5 item 7). $at (as mel_srch_launch) not
// '': the suggestions need not be shown (spec decision 19), the pauses are the same.
/**
 * @param MelSrchScreen $s
 * @param string $q
 * @param float $now
 * @param string $at
 * @return bool
 */
function mel_srch_full_due($s, $q, $now, $at)
{
    if ($s['searched'] === $q ? $s['shown'] !== 'suggest' : $at === '')
        return false;
    if (($now - $s['t_q']) * 1000 < MEL_SRCH_SYNC_PAUSE_MS)
        return false;
    return mel_srch_bg_why() === '' || (($now - $s['t_sug']) * 1000 >= MEL_SRCH_SYNC_PAUSE_MS &&
        ($now - floatval($s['t_last'])) * 1000 >= MEL_SRCH_SYNC_PAUSE_MS);
}

// Item $item (selected_item_id) of a result row, with the mode of the panel before it (mel_catv_tile_id) -> array(the
// rid of its row, the key of its tile in the listing); the key is '' for "Show all" ("more:<rid>:<sid>"), the rid is ''
// for an id with no ":". The key of a tile has a ":" of its own ("tmdb:603").
/**
 * @param string $item
 * @return array{string, string}
 */
function mel_srch_item_parts($item)
{
    list(, $id) = mel_catv_id_mode($item);
    $p = explode(':', $id, 2);
    if (count($p) !== 2)
        return array('', '');
    if ($p[0] !== 'more')
        return array($p[0], $p[1]);
    $p = explode(':', $p[1], 2);
    return array($p[0], '');
}

// The key of the tile under the focus $at (as mel_srch_launch) when it is in the row of listing $list, else ''.
/**
 * @param string $at
 * @param MelCatList $list
 * @return string
 */
function mel_srch_at_key($at, $list)
{
    list($rid, $key) = mel_srch_item_parts($at);
    return $rid !== '' && $rid === mel_catv_rid($list['st']['row']) ? $key : '';
}

// Whether item $item (selected_item_id of a tick) is in the result rows of screen state $s: a tile or "Show all" of one
// of its rows (mel_srch_item_parts); a key, a guard, the microphone key, a chip and '' are not.
/**
 * @param MelSrchScreen $s
 * @param string $item
 * @return bool
 */
function mel_srch_in_rows($s, $item)
{
    if ($s['sid'] === '' || !isset(MelCat::$searches[$s['sid']]))
        return false;
    list($rid) = mel_srch_item_parts($item);
    return in_array($rid, MelCat::$searches[$s['sid']], true);
}

// The listings with tiles of the rows on the screen of state $s, by type.
/**
 * @param MelSrchScreen $s
 * @return array<string, MelCatList>
 */
function mel_srch_lists($s)
{
    $out = array();
    foreach (isset(MelCat::$searches[$s['sid']]) ? MelCat::$searches[$s['sid']] : array() as $rid)
    {
        if (isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'])
            $out[MelCat::$lists[$rid]['st']['row']['type']] = MelCat::$lists[$rid];
    }
    return $out;
}

// The rows the full answer of query $q (after mel_srch_norm) is laid into on screen state $s (mel_srch_apply): the
// listings by type, of $q alone. $at: as in mel_srch_launch.
// $at '': the rows of the suggestions of $q on the screen (spec decision 17); none of a full search.
// $at in the rows of $q (spec decision 19): all their tiles, the tile under the focus keeps its place, key and data;
// the suggestions of $q in memory with no pair at the end (mel_srch_uniq: a title known for one by its ids once), a type
// not on the screen - the row of its suggestions.
// $at in the rows of another query (spec decision 22): the suggestions of $q in memory, as the focus on the keyboard
// has them on the screen.
/**
 * @param MelSrchScreen $s
 * @param string $q
 * @param string $lang
 * @param string $at
 * @return array<string, MelCatList>
 */
function mel_srch_base($s, $q, $lang, $at)
{
    $out = array();
    foreach ($s['rows_q'] === $q ? mel_srch_lists($s) : array() as $type => $list)
    {
        if ($at !== '' || $list['st']['end'] === 'suggest')
            $out[$type] = $list;
    }
    $sug = $at !== '' ? mel_srch_cached($q, $lang, 'suggest') : null;
    foreach ($sug !== null ? $sug : array() as $type => $f)
    {
        if (!$f['res']['tiles'])
            continue;
        if (!isset($out[$type]))
        {
            $out[$type] = mel_catv_list($f['st'], $f['res']['tiles'], false);
            continue;
        }
        foreach ($f['res']['tiles'] as $t)
            mel_srch_put($out[$type]['tiles'], $t);
        $out[$type]['tiles'] = mel_srch_uniq($out[$type]['tiles'], mel_srch_at_key($at, $out[$type]));
    }
    return $out;
}

// The tiles $tiles of the new row in place of the row $was of another query (spec decision 22), the same tiles in the
// same order, under keys that keep the focus: the shell looks for it by the id of the item (the key of the tile), an id
// gone moves it to the keyboard. $at: as in mel_srch_launch. The key of the tile under the focus goes to the tile of
// its title in the new row, none - to the first tile; the other keys of the old row move by as many places, those past
// an end of the row go. So a press over the old row while the view is built (110-230 ms, a synchronous search - seconds)
// finds its item: to the right wherever the new row has a tile. "Show all" under the focus: the last key goes to the
// last tile; the focus in the other row: the keys keep their places. Only the tiles on the screen count
// (MEL_CATV_ROW_TILES). A tile whose own key is taken so gets a free one (the keys: mel_catv_list).
/**
 * @param array<int|string, MelCatTile> $tiles
 * @param MelCatList $was
 * @param string $at
 * @return array<int|string, MelCatTile>
 */
function mel_srch_rekey($tiles, $was, $at)
{
    $new = array_slice($tiles, 0, MEL_CATV_ROW_TILES, true);
    $own = array_keys($new);
    $keys = array_keys(array_slice($was['tiles'], 0, MEL_CATV_ROW_TILES, true));
    // The places the old keys move by.
    $d = 0;
    list($rid, $key) = mel_srch_item_parts($at);
    if ($rid === mel_catv_rid($was['st']['row']))
    {
        $p = $key === '' ? false : array_search($key, array_map('strval', $keys), true);
        if ($key === '')
            $d = count($own) - count($keys);
        elseif ($p !== false)
        {
            $n = mel_srch_pair_key(mel_srch_pair_ix($new), $was['tiles'][$keys[$p]], array());
            $d = ($n === null ? 0 : intval(array_search($n, $own, true))) - $p;
        }
    }
    // The own key of a tile => the old key it gets.
    $to = array();
    foreach ($keys as $i => $k)
    {
        if (isset($own[$i + $d]))
            $to[$own[$i + $d]] = $k;
    }
    $taken = array_flip($to);
    $out = array();
    foreach ($tiles as $n => $t)
    {
        $k = $n;
        if (isset($to[$n]))
            $k = $to[$n];
        else
        {
            while (isset($taken[$k]) || isset($out[$k]))
                $k .= '~';
        }
        $out[$k] = $t;
    }
    return $out;
}

// The search of kind $kind (as mel_srch_launch) of the state $id of screen synchronously (mel_srch_launch with no
// background: no php-cgi, exec failed, died; also the poll of a dead job): the query after mel_srch_norm asked by
// mel_srch_fetch, its placement into the screen (mel_srch_apply, $at of it). $what: for the log ("open", "tick"). ->
// whether the screen has changed.
/**
 * @param string $id
 * @param string $lang
 * @param string $what
 * @param string $kind
 * @param string $at
 * @return bool
 */
function mel_srch_search($id, $lang, $what, $kind, $at)
{
    if (!isset(MelSrch::$screens[$id]))
        return false;
    $q = MelSrch::$screens[$id]['q'];
    return mel_srch_apply($id, $lang, mel_srch_fetch($q, $lang, $kind), $what, $q, $at);
}

// Whether the answer $found (as mel_cat_search: type => array(st, res)) has at least one tile in some type.
/**
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @return bool
 */
function mel_srch_found_has_rows($found)
{
    foreach (array('movie', 'series') as $type)
        if (isset($found[$type]) && $found[$type]['res']['tiles'])
            return true;
    return false;
}

// Takes the results $found of query $q of screen $id (as mel_cat_search: type => array(st, res)) into the screen: the
// previous search of the screen dropped (mel_srch_drop_sid), the listings of the types that answered with tiles in
// MelCat::$lists and MelCat::$searches under a new sid (the searches go with their screens: mel_srch_add); a type
// failed (no reply) and no type with tiles - the note cat_search_failed (even when the other type answered empty), a
// type with tiles while one failed - the rows of the answered type; both types answered and no tiles - the note
// cat_search_none; the empty answers kept in MelSrchCache (mel_srch_cache_put: no record for a query with a failed
// type, a hit in the cache keeps the time of the server's answer). $what: for the log ("open", "tick", "bg", "cache").
// $q: the query of the answer (the reply of the job of an older query comes with its own). The kind of the answer by
// its state (mel_srch_is_sug) goes to shown with searched. An answer of the suggestions (mel_srch_sug_found): a type
// failed (429, 503, the net) - the rows of the screen stay as they were, no note; no tiles - no rows and no note (the
// final word is of the full search); no marks of empty answers. A full answer merges into the rows mel_srch_base gives
// by $at (as mel_srch_launch; mel_srch_merge: the tiles shown keep their places and the ids of their items, the new
// ones at the end, a title once, the state and "Show all" of the full answer; MelSrch::$clear_panels); a type of it
// failed or empty keeps the row given, with no note. With $at in the rows of another query the rows are the same as with $at ''
// after the suggestions of $q in memory, the keys of the tiles alone are of mel_srch_rekey (spec decision 22). With $at
// in the rows the sid stays: "Show all" under the focus keeps its id. The short tiles whose meta is in memory are
// completed (mel_srch_meta_fill). -> whether the screen has changed (no rows and no
// note before and after, the suggestions failed: no). A line of the log: the length, the rows, the layout, never the
// query.
/**
 * @param string $id
 * @param string $lang
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @param string $what
 * @param string $q
 * @param string $at
 * @return bool
 */
function mel_srch_apply($id, $lang, $found, $what, $q, $at)
{
    if (!isset(MelSrch::$screens[$id]))
        return false;
    $s = &MelSrch::$screens[$id];
    $q = mel_srch_norm($q);
    $sug = mel_srch_is_sug($found);
    if ($sug)
    {
        foreach (array('movie', 'series') as $type)
        {
            if (isset($found[$type]) && $found[$type]['res']['err'] === '')
                continue;
            $s['searched'] = $q;
            $s['shown'] = 'suggest';
            $s['t_sug'] = mel_now();
            mel_log(sprintf('search: %s: len %d, suggest failed, rows kept', $what, mb_strlen($q, 'UTF-8')));
            return false;
        }
    }
    $shown = $sug ? array() : mel_srch_base($s, $q, $lang, $at);
    // The rows of another query with the focus in them.
    $was = $at !== '' && $s['rows_q'] !== $q ? mel_srch_lists($s) : array();
    $clear_panels = $was !== array();
    $had = $s['sid'] !== '' || $s['note'] !== '';
    $sid = $at !== '' ? $s['sid'] : '';
    mel_srch_drop_sid($s);
    while ($sid === '' || isset(MelCat::$searches[$sid]))
        $sid = substr(mel_rid(), 0, 8);
    $rids = array();
    $failed = false;
    foreach (array('movie', 'series') as $type)
    {
        $res = isset($found[$type]) ? $found[$type]['res'] : null;
        if ($res === null || ($res['err'] !== '' && !$res['tiles']))
            $failed = true;
        if ($res !== null && $res['tiles'])
        {
            // The state of the full answer (its end, "Show all" with its sid); the tiles shown keep their places and
            // keys, paired ones get the data of the full answer, the new ones at the end.
            $list = mel_catv_list($found[$type]['st'], $res['tiles'], $res['stale']);
            if (isset($shown[$type]))
            {
                $list['tiles'] = mel_srch_merge($shown[$type]['tiles'], $res['tiles'],
                    $was ? '' : mel_srch_at_key($at, $shown[$type]));
                if (isset($shown[$type]['filled']))
                    $list['filled'] = $shown[$type]['filled'];
                $clear_panels = true;
            }
        }
        elseif (isset($shown[$type]))
            // The full answer of the type failed or empty: the row given as it is.
            $list = $shown[$type];
        else
            continue;
        if (isset($was[$type]))
            $list['tiles'] = mel_srch_rekey($list['tiles'], $was[$type], $at);
        $list['st']['row']['sid'] = $sid;
        // The rid of the row by the screen and the type (mel_catv_rid), not the sid: the id of an item (the rid and the
        // key of its tile) outlives the answer, whatever title the key is on (mel_catv_list). The sid ("Show all" of
        // the row has it) is new for every answer, but one taken with the focus in the rows.
        $list['st']['row']['srch'] = $id;
        $rid = mel_catv_rid($list['st']['row']);
        mel_srch_meta_fill($list);
        MelCat::$lists[$rid] = $list;
        $rids[] = $rid;
    }
    if ($rids)
    {
        MelCat::$searches[$sid] = $rids;
        $s['sid'] = $sid;
    }
    $s['searched'] = $q;
    $s['shown'] = $sug ? 'suggest' : 'full';
    $s['rows_q'] = $q;
    if ($sug)
    {
        $s['note'] = '';
        $s['t_sug'] = mel_now();
    }
    elseif ($failed)
        $s['note'] = $rids ? '' : 'cat_search_failed';
    else
        $s['note'] = $rids ? '' : 'cat_search_none';
    if (!$sug)
        mel_srch_cache_put($q, $found);
    $why = $s['note'] === 'cat_search_failed' ? ', failed' : ($s['note'] === 'cat_search_none' ? ', none' : '');
    $why .= ($sug ? ', suggest' : '') . ($shown ? ', merged' : '') . ($was ? ', the keys kept' : '');
    mel_log(sprintf('search: %s: len %d, rows %d, layout %s%s', $what, mb_strlen($q, 'UTF-8'), count($rids),
        $s['layout'], $why));
    if (!$had && !$rids && $s['note'] === '')
        return false;
    if ($clear_panels || $s['rekeyed'])
        MelSrch::$clear_panels = true;
    // The rows given ($shown) keep the keys they had.
    $s['rekeyed'] = $was || ($shown && $s['rekeyed']);
    return true;
}

// The rows of the results of the state $s: "Movies", "Series" (mel_catv_row_defs, an empty type hidden); a query
// shorter than MEL_SRCH_MIN has none even before the tick. A completed search with no rows shows its note
// (cat_search_none, cat_search_failed) as one title row without tiles, while the query is the one searched.
/**
 * @param MelSrchScreen $s
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_srch_result_defs($s, $lang)
{
    $defs = array();
    $q = mel_srch_norm($s['q']);
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
        return $defs;
    if ($s['note'] !== '' && $s['searched'] === $q)
        return array(mel_catv_title_row('srch_note', mel_tr($lang, $s['note'])));
    $sid = $s['sid'];
    if ($sid === '' || !isset(MelCat::$searches[$sid]))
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

// --- Recent queries: the storage of the queries is in search_recent.php.

// The number n of a chip id "rc_<n>", or -1 for another id.
/**
 * @param string $id
 * @return int
 */
function mel_srch_chip_index($id)
{
    return preg_match('/^rc_([0-9]{1,2})$/D', $id, $m) === 1 ? intval($m[1]) : -1;
}

// The GComps row of the recent queries $texts (at most MEL_SRCH_RECENT_N, the ids rc_<n> of the indexes of $texts):
// the heading (MEL_K_PX_SRCH_RECENT_TITLE 36, text 1) over MelKit::recent_row of the chips that fit the width of the
// wide page (MelKit::span('wide', 1, 12)), the stack s apart (16, from the descenders) in the grid moved MEL_K_GAP_S
// down (16, the top of the text under its line), as the mock A_empty: the top of the capitals 1 px under the top of the
// row and the pill top 52 below it (the mock: 0 and 50, the kit rounding and the rhythm s); ui_state items only for
// the chips shown. -> array(item, ui_state, height in px), or null when no chip fits.
/**
 * @param list<string> $texts
 * @param string $lang
 * @return array{MelKitItem, array<string, mixed>, int}|null
 */
function mel_srch_recent_row($texts, $lang)
{
    $chips = array();
    foreach ($texts as $i => $t)
        $chips[] = MelKit::recent_chip($t, 'rc_' . $i);
    list(, $max_w) = MelKit::span('wide', 1, 12);
    $row = MelKit::recent_row($chips, $max_w, MEL_SRCH_RECENT_N, 'srch_recent');
    if (!$row['defs'])
        return null;
    $head = MelKit::text(mel_tr($lang, 'srch_recent_title'), MEL_K_PX_SRCH_RECENT_TITLE, MEL_K_C_TEXT1,
        array('w' => $max_w));
    $item = MelKit::in_grid(MelKit::stack(array($head, $row), 's', 'srch_recent'), 'wide', 1, 12, MEL_K_GAP_S);
    $ui = array();
    foreach ($row['ids'] as $id)
    {
        $i = mel_srch_chip_index($id);
        if ($i < 0 || !isset($texts[$i]))
            continue;
        $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => $id,
            GCompItemDef::caption => $texts[$i], GCompItemDef::icon_url => null);
    }
    return array($item, array(GCompUiStateDef::items => $ui, GCompUiStateDef::title => null,
        GCompUiStateDef::bg_url => null, GCompUiStateDef::poster_url => null, GCompUiStateDef::view_params => null),
        intval(ceil($item['bottom'])));
}

// The kb3 key nearest by x to chip $n of the recent queries $texts, at the places MelKit::recent_fit gives the chips
// that fit (the ids are the indexes of $texts); the nearest of the twelve columns by the centre of the chip and the
// centre of the key, a tie to the left key. -> k_3_<col>, '' when that chip is not shown.
/**
 * @param list<string> $texts
 * @param int $n
 * @return string
 */
function mel_srch_recent_key($texts, $n)
{
    list($left, $max_w) = MelKit::span('wide', 1, 12);
    $centre = null;
    foreach (MelKit::recent_fit($texts, $max_w, MEL_SRCH_RECENT_N) as $p)
    {
        if ($p[0] === $n)
        {
            $centre = $left + $p[1] + $p[2] / 2;
            break;
        }
    }
    if ($centre === null)
        return '';
    $kw = mel_srch_key_w();
    $best = 0;
    $best_d = null;
    for ($c = 0; $c < 12; $c++)
    {
        $kx = $left + $c * ($kw + MEL_K_GAP_XS) + $kw / 2;
        $d = abs($centre - $kx);
        if ($best_d === null || $d < $best_d)
        {
            $best_d = $d;
            $best = $c;
        }
    }
    return mel_srch_key_id(3, $best);
}

// ENTER on chip $chip ("rc_<n>") of screen $url: its query (from the snapshot of the screen, not the file) into the
// query line (mel_srch_set_query), the job on its way let go (as a new query does), the search at once
// (mel_srch_launch: cache, background, synchronously with no background; no pause - it is not typing), the layout
// stays, the focus on the kb3 key nearest by x to the chip via plugin_replace_path (the revision of the media_url,
// own sel_state on the key as the jump from a guard). -> the action; null for no such chip, the screen anew by
// invalidate_folders when the chip is not shown (a stale view).
/**
 * @param string $url
 * @param string $chip
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_chip($url, $chip, $lang)
{
    $n = mel_srch_chip_index($chip);
    if ($n < 0)
        return null;
    $id = mel_srch_screen($url);
    $s = &MelSrch::$screens[$id];
    $texts = $s['recent'];
    if (!isset($texts[$n]))
        return mel_catv_invalidate($url);
    $key = mel_srch_recent_key($texts, $n);
    if ($key === '')
        return mel_catv_invalidate($url);
    mel_srch_run_now($s, $id, $texts[$n], $lang, 'chip');
    return mel_srch_jump($s, $id, $lang, $chip, $key);
}

// POP UP of screen "srch:<id>" (mel_catv_input): on a chip "rc_<n>" of the recent queries (when the snapshot of the
// screen has it) one item "Clear recent" (cat_srch_clear); on anything else as before (mel_catv_menu: a title of the
// results its items, a key none). The log: the chip id, never its text.
/**
 * @param stdClass $in
 * @param string $from
 * @return MelAction|null
 */
function mel_srch_menu($in, $from)
{
    $item = mel_catv_in($in, 'selected_item_id');
    if ($item === '')
        $item = mel_catv_in($in, 'selected_media_url');
    $n = mel_srch_chip_index($item);
    if ($n >= 0)
    {
        $id = mel_srch_id($from);
        $texts = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['recent'] : array();
        if (!isset($texts[$n]))
            return null;
        $lang = mel_catv_lang();
        mel_log("search: POP UP: chip $item");
        return array(
            GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
            GuiAction::data => array(ShowPopupMenuActionData::menu_items => array(array(
                GuiMenuItemDef::caption => mel_tr($lang, 'srch_recent_clear'),
                GuiMenuItemDef::action => mel_input('cat_srch_clear', array('from' => $from))))));
    }
    return mel_catv_menu($in, $from);
}

// The key of the letter "a" of layout $layout: by its cell in the layout (k_2_3 for Cyrillic, k_2_0 for Latin; a
// layout with no such letter - as Cyrillic).
/**
 * @param string $layout
 * @return string
 */
function mel_srch_a_key($layout)
{
    $layouts = mel_srch_layouts();
    if (!isset($layouts[$layout]))
        $layout = 'cyr';
    foreach (array($layout, 'cyr') as $lay)
    {
        foreach ($layouts[$lay] as $r => $row)
        {
            foreach ($row as $c => $cell)
                if ($cell === 'а' || $cell === 'a')
                    return mel_srch_key_id($r, $c);
        }
    }
    return mel_srch_key_id(2, 3);
}

// cat_srch_clear: the file of the recent queries removed (mel_srch_recent_clear); the view anew without the chips and
// the focus on the letter "а"/"a" of the current layout (mel_srch_a_key) by a jump as ENTER on a chip: a new revision
// of the media_url and own sel_state on the key (mel_srch_jump; the shell does not apply sel_state of
// invalidate_folders, the probe of 0.7.0); the query and its rows stay. An unknown screen (evicted while in the stack)
// gets a new empty state. -> plugin_replace_path of the same screen under a new revision. The log: no query.
/**
 * @param string $url
 * @return MelAction
 */
function mel_srch_clear($url)
{
    mel_srch_recent_clear();
    $id = mel_srch_screen($url);
    $s = &MelSrch::$screens[$id];
    $key = mel_srch_a_key($s['layout']);
    $s['guard'] = '';
    $s['streak'] = 0;
    $s['recent'] = array();
    return mel_srch_jump($s, $id, mel_catv_lang(), 'clear', $key);
}

// The actions of the view of screen $url with the number $view: ENTER on a key, the microphone key or a tile of the
// results (cat_srch_key), CLEAR of the remote as the key "del" (cat_srch_del), the menu, the info panel, the tick of
// the view timer (cat_srch_tick with the number of the view), the egg keys; a change_behaviour of the tick re-arms the
// view with this map and the screen keys (mel_screen_key_acts). The microphone of the remote: with the field of the
// shell cat_srch_mic (mel_srch_mic; this map comes before the screen keys), else their cat_search, that opens the window
// "Search" here (mel_catv_search_ask).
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
    $mic = mel_srch_field_on() ? array(GUI_EVENT_KEY_SEARCH => mel_input('cat_srch_mic', $p)) : array();
    return $mic + array(
        GUI_EVENT_KEY_ENTER => mel_input('cat_srch_key', $p, MEL_CARD_DELAY),
        GUI_EVENT_KEY_CLEAR => mel_input('cat_srch_del', $p),
        GUI_EVENT_KEY_POPUP_MENU => mel_input('cat_menu', $p),
        GUI_EVENT_PLUGIN_ROWS_INFO_UPDATE => $info,
        GUI_EVENT_TIMER => $tick) + mel_egg_acts();
}

// Applies the cell of key $r, column $c of the layout of state $s to its query $q: a letter or a sign goes to the end
// of the query, "del" removes the last character, "space" adds a space (not at the start, not a second one in a row),
// a switch key changes the layout; the query is at most MEL_CAT_QUERY_MAX characters. false if no such key.
/**
 * @param MelSrchScreen $s
 * @param int $r
 * @param int $c
 * @param string $q
 * @param-out string $q
 * @return bool
 */
function mel_srch_apply_key(&$s, $r, $c, &$q)
{
    $layouts = mel_srch_layouts();
    if (!isset($layouts[$s['layout']][$r][$c]))
        return false;
    $cell = $layouts[$s['layout']][$r][$c];
    if (substr($cell, 0, 3) === 'sw:')
        $s['layout'] = strval(substr($cell, 3));
    else
    {
        $len = mb_strlen($q, 'UTF-8');
        if ($cell === 'del')
            $q = mel_srch_backspace($q);
        elseif ($cell === 'space')
        {
            if ($q !== '' && $len < MEL_CAT_QUERY_MAX && mb_substr($q, $len - 1, 1, 'UTF-8') !== ' ')
                $q .= ' ';
        }
        elseif ($len < MEL_CAT_QUERY_MAX)
            $q .= $cell;
    }
    return true;
}

// Query $q without its last character ('' stays ''): the key "del" of the layout and CLEAR of the remote.
/**
 * @param string $q
 * @return string
 */
function mel_srch_backspace($q)
{
    $len = mb_strlen($q, 'UTF-8');
    return $len > 0 ? mb_substr($q, 0, $len - 1, 'UTF-8') : '';
}

// CLEAR of the remote on screen $url (spec section 4): as ENTER on the key "del" of the layout - the last character of
// the query removed (mel_srch_backspace), the focus stays where it is; an empty query or a screen gone from memory -
// nothing (null). -> invalidate_folders of the screen. The log: the length, never the query.
/**
 * @param string $url
 * @return MelAction|null
 */
function mel_srch_del($url)
{
    $id = mel_srch_id($url);
    if (!isset(MelSrch::$screens[$id]) || MelSrch::$screens[$id]['q'] === '')
        return null;
    mel_srch_touch($id);
    $s = &MelSrch::$screens[$id];
    $s['idle'] = false;
    $s['t_last'] = mel_now();
    mel_srch_set_query($s, mel_srch_backspace($s['q']));
    mel_log(sprintf('search: clear, len %d', mb_strlen($s['q'], 'UTF-8')));
    return mel_catv_invalidate($url);
}

// The window "Search" of the shell over screen $url (ENTER on its microphone key srch_mic, the microphone of the remote
// there: mel_catv_search_ask; spec section 7): the field with the query of the screen as typed ('' for a screen gone
// from memory), the voice by the second press in it; its apply goes on as cat_srch_voice (mel_srch_window). The log:
// the length, never the query.
/**
 * @param string $url
 * @return MelAction
 */
function mel_srch_window_ask($url)
{
    $id = mel_srch_id($url);
    $q = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['q'] : '';
    mel_log(sprintf('search: the window of the search, len %d', mb_strlen($q, 'UTF-8')));
    return mel_search_dialog_act(mel_tr(mel_catv_lang(), 'cat_search'), $q, 'cat_srch_voice', $url);
}

// The apply of the window "Search" of screen $url (mel_srch_window_ask) with its field $q: the text (mel_cat_query:
// trimmed, one line, at most MEL_CAT_QUERY_MAX) into the query line as typed (mel_srch_set_query), the job on its way
// let go (as a chip does), the search at once (mel_srch_launch: cache, background, synchronously with no background;
// no pause - it is not typing); an empty field - the empty query, the screen as on entry (the recent queries). The
// layout stays; the focus too: invalidate_folders keeps the focus of the shell (the microphone key the window opened
// from, or the key the remote's microphone was pressed on). A screen gone from memory while the window was open gets a
// new state. -> invalidate_folders of the screen. The log: the length, never the query.
/**
 * @param string $url
 * @param string $q
 * @param string $lang
 * @return MelAction
 */
function mel_srch_window($url, $q, $lang)
{
    $id = mel_srch_screen($url, 'voice');
    $s = &MelSrch::$screens[$id];
    $q = mel_cat_query($q);
    mel_log(sprintf('search: voice, len %d, layout %s', mb_strlen($q, 'UTF-8'), $s['layout']));
    mel_srch_run_now($s, $id, $q, $lang, 'voice');
    return mel_catv_invalidate($url);
}

// The action run_default of key event $event with $post after it (ActionFactory::run_default of the firmware: the
// screen of rows applies the key as its own and then runs $post). The action and the key events are of the r22 API.
/**
 * @param string $event
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_srch_run_default($event, $post)
{
    return array(
        GuiAction::handler_string_id => RUN_DEFAULT_ACTION_ID,
        GuiAction::data => array(
            RunDefaultActionData::event => $event,
            RunDefaultActionData::post_action => $post));
}

// Asks for the voice of the text field: the keys $keys that bring the focus to it, then key_search. An active field
// takes key_search and starts the voice; run_default passes by the map of the screen, so key_search does not come back
// here. The time is kept: the apply after it is of the voice (MEL_SRCH_SAY_S).
/**
 * @param MelSrchScreen $s
 * @param list<string> $keys
 * @return MelAction
 */
function mel_srch_say(&$s, $keys)
{
    $s['t_say'] = mel_now();
    $a = mel_srch_run_default(GUI_EVENT_KEY_SEARCH, null);
    foreach (array_reverse($keys) as $k)
        $a = mel_srch_run_default($k, $a);
    return $a;
}

// The microphone of the remote on screen $url with the text field, the focus in row $row (selected_row_id), and ENTER
// on the field: the focus up to the field, a key_up a row (the rows of the last view), and the voice (mel_srch_say). On
// the field itself: an active one takes both keys, so one that came here is not active (a screen just opened on it) -
// key_down and key_up, the focus out and back, make it active. A row not known, a screen gone from memory: the window
// "Search" as before. The log: the rows and the length, never the query.
/**
 * @param string $url
 * @param string $row
 * @return MelAction
 */
function mel_srch_mic($url, $row)
{
    $id = mel_srch_id($url);
    $up = isset(MelSrch::$screens[$id]) ? array_search($row, MelSrch::$screens[$id]['focus_rows'], true) : false;
    if ($up === false)
        return mel_srch_window_ask($url);
    mel_srch_touch($id);
    $s = &MelSrch::$screens[$id];
    $s['idle'] = false;
    $s['t_last'] = mel_now();
    mel_log(sprintf('search: the voice, %s, len %d', $up ? "$up up to the field" : 'the field not active',
        mb_strlen($s['q'], 'UTF-8')));
    return mel_srch_say($s, $up ? array_fill(0, $up, GUI_EVENT_KEY_UP) : array(GUI_EVENT_KEY_DOWN, GUI_EVENT_KEY_UP));
}

// Whether the rows on the screen of state $s are of its query as it is now.
/**
 * @param MelSrchScreen $s
 * @return bool
 */
function mel_srch_rows_now($s)
{
    $q = mel_srch_norm($s['q']);
    return $s['sid'] !== '' && $s['rows_q'] === $q && mb_strlen($q, 'UTF-8') >= MEL_SRCH_MIN;
}

// The focus from the field to the first tile of the first row of results (spec decision 21), then $post: a key_down a
// row (the rows of the last view down to the last one of keys, the results are next) and key_rew, the start of the row
// wherever it was scrolled to. After invalidate_folders (its post_action) the rows are the new ones: the shell reloads
// the view first, as the search of the Dune does it with key_p_minus (search_screen.php of shell_ext r25), which goes
// one row from the field, to the keys here. The wait for the rows is over.
/**
 * @param MelSrchScreen $s
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_srch_to_rows(&$s, $post)
{
    $s['to_rows'] = false;
    $a = mel_srch_run_default(GUI_EVENT_KEY_REW, $post);
    for ($i = intval(array_search('kb3', $s['focus_rows'], true)); $i >= 0; $i--)
        $a = mel_srch_run_default(GUI_EVENT_KEY_DOWN, $a);
    mel_log('search: the focus to the first tile after the voice');
    return $a;
}

// Whether text $b is text $a after one key: the last character added, removed or another one (the digits of the remote
// in the field; the voice brings a whole text).
/**
 * @param string $a
 * @param string $b
 * @return bool
 */
function mel_srch_one_key($a, $b)
{
    $la = mb_strlen($a, 'UTF-8');
    $lb = mb_strlen($b, 'UTF-8');
    $n = max($la, $lb) - 1;
    return abs($la - $lb) <= 1 && mb_substr($a, 0, $n, 'UTF-8') === mb_substr($b, 0, $n, 'UTF-8');
}

// The apply of the text field of screen $url ($in: the text under MEL_SRCH_FIELD, apply_kind "edit" of the voice and
// of the keys of the remote in the field, none of ENTER; from_extcmd of set_text), the text as mel_cat_query. Another
// text is as typed (mel_srch_set_query: the tick asks the suggestions at once, the full search after the pause); of
// the voice - mel_srch_to_rows with the first rows of it, at once when they are on the screen. The voice is an "edit"
// within MEL_SRCH_SAY_S after the screen asked for it, else (the microphone on the active field: the plugin does not
// see it) one that is not one key of the remote (mel_srch_one_key). The same text: of ENTER - the voice (mel_srch_say,
// the field is active); of the voice - nothing is asked anew, the focus as after another text. Any apply ends the wait
// for the rows of the one before. A screen gone from memory gets a new state. The log: the length, never the query.
/**
 * @param string $url
 * @param stdClass $in
 * @return MelAction
 */
function mel_srch_field_apply($url, $in)
{
    $id = mel_srch_screen($url, 'field');
    $s = &MelSrch::$screens[$id];
    $q = mel_cat_query(mel_catv_in($in, MEL_SRCH_FIELD));
    $was = mel_cat_query($s['q']);
    $kind = mel_catv_in($in, 'apply_kind');
    $ext = !empty($in->from_extcmd);
    $now = mel_now();
    $asked = $s['t_say'] > 0 && $now - $s['t_say'] <= MEL_SRCH_SAY_S;
    $s['t_say'] = 0.0;
    $s['to_rows'] = false;
    $s['idle'] = false;
    $s['t_last'] = $now;
    if ($q === $was && $kind === '' && !$ext)
    {
        mel_log(sprintf('search: field, ENTER, len %d, the voice', mb_strlen($q, 'UTF-8')));
        return mel_srch_say($s, array());
    }
    $s['to_rows'] = $kind === 'edit' && !$ext && $q !== '' &&
        ($asked || $q === $was || !mel_srch_one_key($was, $q));
    mel_log(sprintf('search: field, len %d%s%s', mb_strlen($q, 'UTF-8'), $q === $was ? ', the same' : '',
        $s['to_rows'] ? ', voice' : ''));
    if ($q === $was)
    {
        $a = mel_srch_rearm($s, $url, $now);
        return $s['to_rows'] && mel_srch_rows_now($s) ? mel_srch_to_rows($s, $a) : $a;
    }
    mel_srch_set_query($s, $q);
    return mel_srch_anew($s, $url);
}

// invalidate_folders of screen $url, mel_srch_to_rows after it when it is time.
/**
 * @param MelSrchScreen $s
 * @param string $url
 * @return MelAction
 */
function mel_srch_anew(&$s, $url)
{
    $a = mel_catv_invalidate($url);
    if ($s['to_rows'] && mel_srch_rows_now($s))
        $a[GuiAction::data][PluginInvalidateFoldersActionData::post_action] = mel_srch_to_rows($s, null);
    return $a;
}

// The jump from guard $guard to key $far of the row of screen $id: the revision of its media_url goes up
// (srch:<id>.<rev>), the next view takes own sel_state on the far key; the idle counts anew, the screen is active.
// -> plugin_replace_path (erase_count 1, as probe 8h) of the same screen. In no log: the query, only its length.
/**
 * @param MelSrchScreen $s
 * @param string $id
 * @param string $lang
 * @param string $guard
 * @param string $far
 * @return MelAction
 */
function mel_srch_jump(&$s, $id, $lang, $guard, $far)
{
    $s['rev'] = intval($s['rev']) + 1;
    $s['jump'] = $far;
    if ($s['focus'] !== $far)
        $s['focus'] = $far;
    $s['t_last'] = mel_now();
    $s['idle'] = false;
    $url = 'srch:' . $id . '.' . $s['rev'];
    mel_log(sprintf('search: jump %s -> %s, replace, rev %d, len %d', $guard, $far, $s['rev'],
        mb_strlen($s['q'], 'UTF-8')));
    return mel_replace_act($url, mel_tr($lang, 'cat_search'));
}

// The timer of the views of the screen: MEL_SRCH_TICK_MS, or MEL_SRCH_IDLE_MS in idle, reset on a keypress (one
// timer for the guards, the search and the idle; the poll of the background search joins it).
/**
 * @param MelSrchScreen $s
 * @return array<string, mixed>
 */
function mel_srch_timer($s)
{
    return array(GuiTimerDef::delay_ms => $s['job'] === 0 && $s['idle'] ? MEL_SRCH_IDLE_MS : MEL_SRCH_TICK_MS,
        GuiTimerDef::reset_on_keypress => true);
}

// Gives the view its timer again (change_behaviour with the map of the screen and its keys): the tick of the last view
// keeps coming; in idle (the time of the last action MEL_SRCH_IDLE_AFTER_MS ago) the timer is MEL_SRCH_IDLE_MS long,
// else MEL_SRCH_TICK_MS; no idle while a search or the meta of a tile (MelSrchMeta::$job) is on its way. The transition
// to idle is logged once.
/**
 * @param MelSrchScreen $s
 * @param string $url
 * @param float $now
 * @return MelAction
 */
function mel_srch_rearm(&$s, $url, $now)
{
    if ($s['job'] === 0 && !MelSrchMeta::$job && !$s['idle'] && ($now - $s['t_last']) * 1000 >= MEL_SRCH_IDLE_AFTER_MS)
    {
        $s['idle'] = true;
        mel_log(sprintf('search: idle, delay %d', MEL_SRCH_IDLE_MS));
    }
    return array(
        GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID,
        GuiAction::data => array(
            ChangeBehaviourActionData::actions => mel_srch_acts($url, intval($s['view'])) +
                mel_screen_key_acts($url),
            ChangeBehaviourActionData::timer => mel_srch_timer($s)));
}

// get_folder_view of screen "srch:<id>" (or "srch:<id>.<rev>" after a jump of the keyboard): the query line (a
// focusable row: the text field of the shell or its microphone key srch_mic before r25), the four rows of keys with the
// invisible guards past their edges, the results under them; the view timer ({MEL_SRCH_TICK_MS or MEL_SRCH_IDLE_MS,
// reset_on_keypress: true} always); sel_state: own on the far key after a jump, else the shell sent back (the focus
// stays on the key), else on "A" (k_2_3). The screen is moved to the end of MelSrch::$screens; an unknown id (evicted
// while in the stack) gets a new empty state with the revision of $media_url.
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_srch_folder_view($media_url, $sel_state)
{
    $id = mel_srch_screen($media_url);
    $s = &MelSrch::$screens[$id];
    $s['view']++;
    $view = $s['view'];
    $s['recent'] = mel_srch_recent_list();
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $layouts = mel_srch_layouts();
    // A layout gone from the table (the old 'num'): Cyrillic.
    if (!isset($layouts[$s['layout']]))
        $s['layout'] = 'cyr';
    $rows = array();
    $rows[] = mel_srch_vgap(MEL_K_GRID_TOP);
    // The query row has one item in focus, the field or the microphone key (UP from the digits row lands on it).
    if (mel_srch_field_on())
    {
        list($field, $q_item) = mel_srch_field($s['q'], $media_url, $lang);
        $q_defs = array($field);
    }
    else
    {
        $q = MelKit::in_grid(mel_srch_qitem($s['q'], $lang), 'wide', 1, 12, MEL_K_GAP_L + MEL_K_GAP_XS);
        $q_defs = $q['defs'];
        $q_item = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => 'srch_mic',
            GCompItemDef::caption => mel_tr($lang, 'cat_search'), GCompItemDef::icon_url => null);
    }
    $rows[] = mel_srch_gcomps_row('srch_query', $q_defs, MEL_K_SRCH_QUERY_H, true, array(
        GCompUiStateDef::items => array($q_item),
        GCompUiStateDef::title => null, GCompUiStateDef::bg_url => null, GCompUiStateDef::poster_url => null,
        GCompUiStateDef::view_params => null));
    for ($r = 0; $r <= 3; $r++)
    {
        $item = MelKit::in_grid(mel_srch_kb_item($s['layout'], $r, $lang), 'wide', 1, 12, 0);
        $ui = array();
        $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => mel_srch_guard_id($r, 'L'),
            GCompItemDef::caption => '', GCompItemDef::icon_url => null);
        foreach ($layouts[$s['layout']][$r] as $c => $cell)
        {
            $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => mel_srch_key_id($r, $c),
                GCompItemDef::caption => mel_srch_cell_caption($cell, $lang), GCompItemDef::icon_url => null);
        }
        $ui[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => mel_srch_guard_id($r, 'R'),
            GCompItemDef::caption => '', GCompItemDef::icon_url => null);
        $ui_state = array(GCompUiStateDef::items => $ui, GCompUiStateDef::title => null,
            GCompUiStateDef::bg_url => null, GCompUiStateDef::poster_url => null, GCompUiStateDef::view_params => null);
        $h = $r < 3 ? MEL_K_SRCH_KEY + MEL_K_GAP_XS : MEL_K_SRCH_KEY;
        $rows[] = mel_srch_gcomps_row('kb' . $r, $item['defs'], $h, true, $ui_state);
    }
    $rows[] = mel_srch_vgap(MEL_K_GAP_L * 2);
    // The recent queries under the keyboard when the query is shorter than MEL_SRCH_MIN: one GComps row (the heading
    // and the chips); no records - no row. While the query is shorter, there are no result rows.
    if (mb_strlen(mel_srch_norm($s['q']), 'UTF-8') < MEL_SRCH_MIN)
    {
        $recent = $s['recent'];
        $rec = $recent ? mel_srch_recent_row($recent, $lang) : null;
        if ($rec !== null)
            $rows[] = mel_srch_gcomps_row('srch_recent', $rec[0]['defs'], $rec[2], true, $rec[1]);
    }
    $y2 = count($rows);
    $defs = mel_srch_result_defs($s, $lang);
    $rows = array_merge($rows, $defs);
    $rows[] = mel_srch_vgap(MEL_K_GAP_L * 2);
    // The rows that take the focus: of GComps with their items and of tiles, not a title.
    $s['focus_rows'] = array();
    foreach ($rows as $row)
        if ($row[PluginRow::type] === PLUGIN_ROW_TYPE_REGULAR || !empty($row[PluginRow::focusable]))
            $s['focus_rows'][] = strval($row[PluginRow::id]);
    $url = $media_url;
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
        PluginRowsPane::up_arrow_dy => 1080,
        PluginRowsPane::regular_item_params_templates => array('common' => mel_catv_item_tpl(array(3, 3, 3, 4))));
    $acts = mel_srch_acts($url, $view);
    if ($s['jump'] !== '')
    {
        $sel = mel_srch_sel($s['jump']);
        $s['jump'] = '';
    }
    else
        $sel = is_string($sel_state) && $sel_state !== '' ? $sel_state : mel_srch_sel('k_2_3');
    $timer = mel_srch_timer($s);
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

// ENTER on key $key (k_<row>_<col>, or a guard k_<row>_L/R) of screen $url: a letter or a sign goes to the end of the
// query, "del" removes the last character, "space" adds a space (not at the start, not a second one in a row), a
// switch key changes the layout; the query is at most MEL_CAT_QUERY_MAX characters. ENTER on a guard is the action of
// the target key of the guard (as the tick T: the near key from a poster or a key of another row, the far key round
// the row from an empty focus or a key of the same row; mel_srch_guard_target) and the jump to it (mel_srch_jump).
// When the normalized query (mel_srch_norm) changes, the last search and note are dropped; the job on its way is
// kept (let go only if the query becomes shorter than
// MEL_SRCH_MIN), a trailing space keeps them. -> invalidate_folders of
// the screen; null on an unknown key. An unknown screen (evicted while in the stack) gets a new empty state and the
// key works on it.
/**
 * @param string $url
 * @param string $key
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_key($url, $key, $lang)
{
    $id = mel_srch_id($url);
    $layout = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['layout'] : 'cyr';
    $parts = mel_srch_key_parts($key, $layout);
    if ($parts === null)
        return null;
    list($r, $c, $side) = $parts;
    $layouts = mel_srch_layouts();
    if (!isset($layouts[$layout]))
        $layout = 'cyr';
    if ($c >= count($layouts[$layout][$r]))
        return null;
    mel_srch_screen($url, 'key');
    $s = &MelSrch::$screens[$id];
    $s['layout'] = $layout;
    $was_idle = $s['idle'];
    $far = '';
    if ($side !== '')
    {
        // ENTER on a guard goes to the same key as the tick of the guard (T): the near key from a poster or a key of
        // another row, the far key round the row from an empty focus or a key of the same row.
        list($c, $far) = mel_srch_guard_target($r, $side, $layout, $s['focus']);
    }
    $s['guard'] = '';
    $s['streak'] = 0;
    $s['idle'] = false;
    $s['t_last'] = mel_now();
    $q = $s['q'];
    if (!mel_srch_apply_key($s, $r, $c, $q))
        return null;
    mel_srch_set_query($s, $q);
    $s['focus'] = $far === '' ? $key : $far;
    mel_log(sprintf('search: key, len %d, layout %s, view %d', mb_strlen($s['q'], 'UTF-8'), $s['layout'],
        $s['view']));
    if ($was_idle)
        mel_log('search: active after key');
    if ($far === '')
        return mel_catv_invalidate($url);
    return mel_srch_jump($s, $id, $lang, $key, $far);
}

// The tick of the view timer of screen $url from view $in->view: of an older view - null; an unknown screen (evicted
// while in the stack) gets a new empty state and invalidate_folders; a job of the screen on its way (mel_srch_poll,
// by the query of the job): wait - the timer again, a reply - the results taken into the screen by their own query,
// null (past MEL_SRCH_BG_DEAD_S the background died) - the query of the screen synchronously, with no background not
// before MEL_SRCH_SYNC_PAUSE_MS since the last action (the pause holds a death of a job of the same query too); when a
// new letter came while the job was on its way, the reply of the job of the older query goes to the screen at once
// (its rows; an empty answer or an error of the older query is not shown, the previous rows stay) and the query of the
// screen starts in the same tick (the cache at once or its own job - one job in flight); a tick on a guard jumps:
// run_default to the target key of the row (the near key from a poster or a key of another row, the far key
// round the row), the next tick on a guard of the same row (either side, no key focused between them)
// plugin_replace_path to the target key of the first guard of the row (the side of the repeat does not change it), at
// most MEL_SRCH_JUMP_MAX attempts in a row from the row (then the timer again, no jump; the limit is logged once; a
// changed state jumps with replace_path at once, a job on its way goes on, the view built anew); the focus moved since
// the previous tick - the idle counts from now; a short query - the old search
// dropped and invalidate_folders; the query to search (not searched yet, no job on its way) - mel_srch_launch at
// once with the background or the answer in the cache, with no background and no answer in the cache not before
// MEL_SRCH_SYNC_PAUSE_MS since the last action (only the timer again); the suggestions of the query shown and the pause
// since the query changed passed (mel_srch_full_due) - mel_srch_launch of the full search, with the background in the
// tick that shows them too; the focus in the result rows and the query typed - spec
// decisions 19 and 22 (the head of this file); the first rows of the query said - mel_srch_to_rows by the same reply
// (mel_srch_anew); else the view timer again (change_behaviour, less often in idle without a job). A changed screen is
// invalidated (the new view brings its timer; a merge of the full answer also clears the panels of the shell:
// mel_srch_input). The meta of a short tile: its reply, for whatever title, goes into the rows first; asked and shown
// before the view timer again (mel_srch_tile_step).
/**
 * @param string $url
 * @param stdClass $in
 * @param string $lang
 * @return MelAction|null
 */
function mel_srch_tick($url, $in, $lang)
{
    list($id, $rev) = mel_srch_url_parts($url);
    $view_in = intval(mel_catv_in($in, 'view'));
    if (!isset(MelSrch::$screens[$id]))
    {
        mel_srch_add($id, $rev);
        mel_log(sprintf('search: tick, screen gone, reset, view %d', $view_in));
        return mel_catv_invalidate($url);
    }
    mel_srch_touch($id);
    $s = &MelSrch::$screens[$id];
    if ($view_in !== intval($s['view']))
    {
        mel_log(sprintf('search: tick stale view %s of %d, skipped', mel_catv_in($in, 'view'), $s['view']));
        return null;
    }
    $now = mel_now();
    $item = mel_catv_in($in, 'selected_item_id');
    $changed = false;
    $q_now = mel_srch_norm($s['q']);
    // A typed query asks the suggestions (spec decision 17).
    $kind = $s['typed'] ? 'suggest' : 'full';
    $in_rows = mel_srch_in_rows($s, $item);
    // The panel of a short tile in the shell: noted before the reply below completes the tile.
    if ($in_rows && mel_srch_item_short($item))
        $s['short'][$item] = true;
    if (mel_srch_meta_poll())
        mel_srch_fill_rows($s);
    // The item in the rows after the typing (spec decision 19).
    $at = $s['typed'] && $in_rows ? $item : '';
    // The focus out of the field (mel_srch_to_rows).
    if ($item !== '' && $item !== MEL_SRCH_FIELD)
        $s['to_rows'] = false;
    // The reply shows nothing yet: the synchronous search waits for the pause, or it is kept in memory.
    $held = false;
    if ($s['job'] !== 0)
    {
        $job_q = $s['job_q'];
        $job_kind = $s['job_kind'];
        $poll = mel_srch_poll(intval($s['job']), $job_q, $lang, $job_kind);
        if ($poll !== 'wait')
        {
            $s['job'] = 0;
            $s['job_q'] = '';
            $s['job_kind'] = '';
            // The suggestions (of any query) kept in memory by mel_srch_sug_poll.
            if ($at !== '' && $job_kind === 'suggest')
                $held = true;
            elseif ($poll === null)
            {
                if (mel_srch_sync_wait($s, $q_now, $lang, $now, $job_kind))
                    $held = true;
                else
                    $changed = mel_srch_search($id, $lang, 'tick', $job_kind, $at);
            }
            elseif ($job_q === $q_now)
                $changed = mel_srch_apply($id, $lang, $poll, 'bg', $job_q, $at);
            else
            {
                if (mel_srch_found_has_rows($poll))
                    $changed = mel_srch_apply($id, $lang, $poll, 'bg', $job_q, '');
                if (mb_strlen($q_now, 'UTF-8') >= MEL_SRCH_MIN && $s['searched'] !== $q_now)
                {
                    if (mel_srch_sync_wait($s, $q_now, $lang, $now, 'suggest'))
                        $held = true;
                    elseif (mel_srch_launch($id, $lang, 'tick', 'suggest', ''))
                        $changed = true;
                }
            }
            if (!$held)
                $s['t_last'] = $now;
            $s['idle'] = false;
        }
    }
    $parts = mel_srch_key_parts($item, $s['layout']);
    if ($parts !== null && $parts[2] !== '')
    {
        $r = $parts[0];
        $same_row = mel_srch_guard_row($s['guard']) === $r;
        if ($same_row && $s['streak'] >= MEL_SRCH_JUMP_MAX)
        {
            if (mel_srch_guard_row($s['focus']) !== $r)
                mel_log(sprintf('search: jump limit, %d in a row from %s, skipped', $s['streak'], $item));
            $s['focus'] = $item;
            if ($changed)
                return mel_catv_invalidate($url);
            return mel_srch_rearm($s, $url, $now);
        }
        // T: the focus came from a poster or a key of another row - to the near key of the row; empty or a key of
        // the same row - round the keyboard. A repeat on the other side of the row keeps the side and the target of
        // the first guard of the row ($s['guard']) and does not overwrite it: the focus stays on the starting key of
        // the jumped row, the row goes round by one step.
        $side = $same_row ? substr($s['guard'], -1) : $parts[2];
        list(, $target, $to_near) = mel_srch_guard_target($r, $side, $s['layout'], $s['focus']);
        if (!$same_row && !$changed)
        {
            // The first tick on a guard row moves the focus with run_default in the same rows fragment: the scroll of
            // the result rows stays. The next tick on a guard of the same row (either side) rolls back to
            // plugin_replace_path below.
            $s['guard'] = $item;
            $s['streak'] = 1;
            $s['t_last'] = $now;
            $s['idle'] = false;
            mel_log(sprintf('search: jump %s -> %s, run_default, len %d', $item, $target,
                mb_strlen($s['q'], 'UTF-8')));
            $post = mel_srch_rearm($s, $url, $now);
            if ($to_near)
                return mel_srch_run_default($parts[2] === 'R' ? GUI_EVENT_KEY_LEFT : GUI_EVENT_KEY_RIGHT, $post);
            if ($parts[2] === 'R')
                return mel_srch_run_default(GUI_EVENT_KEY_REW, mel_srch_run_default(GUI_EVENT_KEY_RIGHT, $post));
            return mel_srch_run_default(GUI_EVENT_KEY_FWD, mel_srch_run_default(GUI_EVENT_KEY_LEFT, $post));
        }
        $s['streak'] = $same_row ? $s['streak'] + 1 : 1;
        if (!$same_row)
            $s['guard'] = $item;
        return mel_srch_jump($s, $id, $lang, $item, $target);
    }
    if ($s['guard'] !== '')
    {
        $s['guard'] = '';
        $s['streak'] = 0;
    }
    if ($item !== '' && $s['focus'] !== '' && $s['focus'] !== $item)
    {
        $was_idle = $s['idle'];
        $s['focus'] = $item;
        $s['t_last'] = $now;
        $s['idle'] = false;
        if ($was_idle)
            mel_log('search: active, focus changed');
    }
    elseif ($item !== '')
        $s['focus'] = $item;
    if ($s['job'] !== 0 && ($at === '' || $s['job_kind'] !== 'suggest'))
        return $changed ? mel_srch_anew($s, $url) : mel_srch_rearm($s, $url, $now);
    $q = mel_srch_norm($s['q']);
    if (mb_strlen($q, 'UTF-8') < MEL_SRCH_MIN)
    {
        if (mel_srch_short($s, 'tick'))
            $changed = true;
    }
    elseif ($at !== '')
    {
        // The full search without waiting for the suggestions.
        if (mel_srch_full_due($s, $q, $now, $at))
        {
            $s['idle'] = false;
            mel_srch_bg_forget($s, 'the full search');
            if (mel_srch_launch($id, $lang, 'tick', 'full', $at))
                $changed = true;
        }
    }
    else
    {
        // With no background and no answer in the cache the synchronous search waits for the pause after the last
        // action.
        if ($s['searched'] !== $q && !mel_srch_sync_wait($s, $q, $lang, $now, $kind))
        {
            $s['idle'] = false;
            if (mel_srch_launch($id, $lang, 'tick', $kind, ''))
                $changed = true;
        }
        // The suggestions of the query shown (with the background by this tick too) and the typing stopped: the full
        // search (the cache at once, the job, with no background synchronously), its answer merges into their rows
        // (mel_srch_apply).
        if ($s['job'] === 0 && (!$changed || mel_srch_bg_why() === '') && mel_srch_full_due($s, $q, $now, ''))
        {
            $s['idle'] = false;
            if (mel_srch_launch($id, $lang, 'tick', 'full', ''))
                $changed = true;
        }
    }
    if ($changed)
        return mel_srch_anew($s, $url);
    if ($in_rows)
        mel_srch_tile_step($s, $item, $q, $now);
    return mel_srch_rearm($s, $url, $now);
}

// Whether item $item (selected_item_id) of the result rows is a short tile (mel_srch_tile_short); "Show all" is not.
/**
 * @param string $item
 * @return bool
 */
function mel_srch_item_short($item)
{
    list($rid, $key) = mel_srch_item_parts($item);
    return $key !== '' && isset(MelCat::$lists[$rid]['tiles'][$key]) &&
        mel_srch_tile_short(MelCat::$lists[$rid], MelCat::$lists[$rid]['tiles'][$key]);
}

// The short tiles of the rows on the screen of state $s completed from memory (mel_srch_meta_fill).
/**
 * @param MelSrchScreen $s
 * @return void
 */
function mel_srch_fill_rows($s)
{
    foreach (isset(MelCat::$searches[$s['sid']]) ? MelCat::$searches[$s['sid']] : array() as $rid)
    {
        if (isset(MelCat::$lists[$rid]))
            mel_srch_meta_fill(MelCat::$lists[$rid]);
    }
}

// The tile under the focus $item (in the result rows of state $s) at tick $now: the rows of the query $q typed with its
// full answer in them and no search on its way, else nothing (the full answer brings the data and clears the panels).
// Short (mel_srch_item_short), the focus on it for MEL_SRCH_REST_MS, the screen not idle: its meta asked in the
// background (mel_srch_meta_start), unless asked lately (mel_srch_meta_known; one in memory completes the row at
// once: another screen of the search got it). Complete, its panel in the shell still short (short of MelSrch): the panels
// of the shell cleared by the answer of this tick (MelSrch::$clear_panels) - it asks the one of the tile in focus anew,
// the rows, the focus and the timer stay. So once a title, when the reply comes or when the focus is back on it.
/**
 * @param MelSrchScreen $s
 * @param string $item
 * @param string $q
 * @param float $now
 * @return void
 */
function mel_srch_tile_step(&$s, $item, $q, $now)
{
    list($rid, $key) = mel_srch_item_parts($item);
    if ($s['job'] !== 0 || $s['shown'] !== 'full' || $s['searched'] !== $q || $s['rows_q'] !== $q ||
        !isset($s['short'][$item]) || !isset(MelCat::$lists[$rid]['tiles'][$key]))
        return;
    $t = MelCat::$lists[$rid]['tiles'][$key];
    $title = mel_srch_meta_key($t);
    if (mel_srch_item_short($item))
    {
        $m = mel_srch_meta_known($title);
        if ($m === null && !$s['idle'] && ($now - $s['t_last']) * 1000 >= MEL_SRCH_REST_MS && mel_srch_bg_why() === '')
            mel_srch_meta_start($t);
        if ($m === null || !$m['tile'])
            return;
        mel_srch_fill_rows($s);
    }
    unset($s['short'][$item]);
    $filled = isset(MelCat::$lists[$rid]['filled'][$title]) ? MelCat::$lists[$rid]['filled'][$title] : true;
    if (!$filled)
        return;
    MelSrch::$clear_panels = true;
    mel_log("search: meta: $title shown");
}

// Action $a of an input of the screen that is to clear the panels of the shell (MelSrch::$clear_panels):
// invalidate_folders (a tick, the window "Search"), plugin_replace_path (a chip, the jump of a tick from a guard) or
// change_behaviour (a tick that shows the meta of the tile in focus: the rows are not built anew; seen on the device,
// r25) with
// post_action plugin_update_rows_info {clear_cache, no info} and the post_action $a had after it - the shell keeps
// the panels (rows_info) by the id of the item, so the panel and the background of what the item was
// before would stay; clear_cache drops the panels of the screen and asks the one of
// the item in focus anew (cat_info: the data of the full answer). r25 by the code of the shell (out of an answer to
// rows_info the action is taken by itself: info not read). Another action - as it is.
/**
 * @param MelAction|null $a
 * @return MelAction|null
 */
function mel_srch_rows_clear($a)
{
    $id = is_array($a) && isset($a[GuiAction::handler_string_id]) ? $a[GuiAction::handler_string_id] : '';
    if ($id === PLUGIN_INVALIDATE_FOLDERS_ACTION_ID)
        $key = PluginInvalidateFoldersActionData::post_action;
    elseif ($id === PLUGIN_REPLACE_PATH_ACTION_ID)
        $key = PluginReplacePathActionData::post_action;
    elseif ($id === CHANGE_BEHAVIOUR_ACTION_ID)
        $key = ChangeBehaviourActionData::post_action;
    else
        return $a;
    $a[GuiAction::data][$key] = array(
        GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,
        GuiAction::data => array(
            PluginUpdateRowsInfoActionData::clear_cache => true,
            PluginUpdateRowsInfoActionData::post_action => isset($a[GuiAction::data][$key]) ?
                $a[GuiAction::data][$key] : null));
    return $a;
}

// Input of the screen: cat_srch_key (a key or a guard k_*, the microphone key srch_mic - the window "Search", the text
// field not active - mel_srch_mic, a chip
// rc_<n> of the recent queries, or a tile of the results as ENTER of the catalog: the query is remembered when a tile
// opens its card, not on "Show all", a key or a chip), cat_srch_tick, cat_srch_clear (the recent queries cleared),
// cat_srch_del (CLEAR of the remote), cat_srch_mic (the microphone of the remote with the text field), cat_srch_apply
// (the apply of the text field), cat_srch_voice (the apply of the window: closed, then cat_srch_voice_run with its
// field q, the query not in the action), cat_menu (POP UP: mel_srch_menu). A key of an
// unknown screen (evicted while in the stack) gets a new empty state (mel_srch_key). The panels of the shell to
// be cleared (MelSrch::$clear_panels) - the answer goes with it (mel_srch_rows_clear); the flag is dropped before and
// after, so it goes on to no other answer; the short panels noted (short of MelSrch) go with them.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_srch_input($in, $control)
{
    $a = mel_srch_input_act($in, $control);
    if (!MelSrch::$clear_panels)
        return $a;
    MelSrch::$clear_panels = false;
    $clear = mel_srch_rows_clear($a);
    $id = mel_srch_id(mel_catv_in($in, 'from'));
    if ($clear !== $a && isset(MelSrch::$screens[$id]))
        MelSrch::$screens[$id]['short'] = array();
    return $clear;
}

// The action of input $control of the screen (mel_srch_input); MelSrch::$clear_panels dropped first.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_srch_input_act($in, $control)
{
    MelSrch::$clear_panels = false;
    $from = mel_catv_in($in, 'from');
    if (strpos($from, 'srch:') !== 0)
        return null;
    // A press ends the wait for the voice and for the rows after it (an apply does it itself, mel_srch_field_apply).
    $id = mel_srch_id($from);
    if (isset(MelSrch::$screens[$id]) && $control !== 'cat_srch_apply' && $control !== 'cat_srch_tick')
    {
        MelSrch::$screens[$id]['t_say'] = 0.0;
        MelSrch::$screens[$id]['to_rows'] = false;
    }
    if ($control === 'cat_srch_key')
    {
        $key = mel_catv_in($in, 'selected_item_id');
        if ($key === 'srch_mic')
            return mel_srch_window_ask($from);
        if ($key === MEL_SRCH_FIELD)
            return mel_srch_mic($from, 'srch_query');
        $layout = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['layout'] : 'cyr';
        if (mel_srch_key_parts($key, $layout) !== null)
            return mel_srch_key($from, $key, mel_catv_lang());
        if (mel_srch_chip_index($key) >= 0)
            return mel_srch_chip($from, $key, mel_catv_lang());
        $tile = mel_catv_tile_of($key, $from) !== null;
        $a = mel_catv_enter($in);
        if ($tile && $a !== null && (!isset($a[GuiAction::handler_string_id]) ||
            $a[GuiAction::handler_string_id] !== PLUGIN_SHOW_ERROR_ACTION_ID))
        {
            if (isset(MelSrch::$screens[$id]))
                mel_srch_recent_add(MelSrch::$screens[$id]['q']);
        }
        return $a;
    }
    if ($control === 'cat_srch_tick')
        return mel_srch_tick($from, $in, mel_catv_lang());
    if ($control === 'cat_srch_clear')
        return mel_srch_clear($from);
    if ($control === 'cat_srch_del')
        return mel_srch_del($from);
    if ($control === 'cat_srch_mic')
        return mel_srch_mic($from, mel_catv_in($in, 'selected_row_id'));
    if ($control === 'cat_srch_apply')
        return mel_srch_field_apply($from, $in);
    if ($control === 'cat_srch_voice')
        return mel_close_and(mel_input('cat_srch_voice_run', array('from' => $from)));
    if ($control === 'cat_srch_voice_run')
        return mel_srch_window($from, mel_catv_in($in, 'q'), mel_catv_lang());
    if ($control === 'cat_menu')
        return mel_srch_menu($in, $from);
    return null;
}

// Whether screen "srch:<id>" (or "srch:<id>.<rev>") has more than one result row (the strip of the row titles of the
// info panel, mel_catv_key_titles).
/**
 * @param string $url
 * @return bool
 */
function mel_srch_titles($url)
{
    $id = mel_srch_id($url);
    $sid = isset(MelSrch::$screens[$id]) ? MelSrch::$screens[$id]['sid'] : '';
    $groups = 0;
    foreach (isset(MelCat::$searches[$sid]) ? MelCat::$searches[$sid] : array() as $rid)
        $groups += isset(MelCat::$lists[$rid]) ? 1 : 0;
    return $groups > 1;
}
