<?php
// The screen of an error and the wait screen of our own (UI kit, stage 6b-2): a GComps folder of the whole screen,
// mel_ks_screen on the card background of the title or on that of Melange. Where an error has no screen of ours
// under it (over the rows of the catalog, after the player, «no releases» in place of an empty list) and where a wait
// starts from the rows or the card of the Dune (owner 19.11; over a screen of ours: the window of kit_dlg.php).
// Required by main.php after kit_dlg.php. PHP 5.3.6, firmware API only; types (MelKsLook, MelKsScreen):
// phpstan-types.neon.
//
// A screen is opened by plugin_open_folder of "kscr:<id>" (mel_ks_error, mel_ks_wait), its description kept by id in
// MelKs::$scr (memory of php_server; the last MEL_KS_KEEP), so get_folder_view draws it again. The look of both
// (MelKsLook): bg, nl, logo, sub as mel_ks_screen takes them (mel_ks_look_of: of a tile of the catalog).
// - An error, mel_ks_error($d): its description, those of the own dialog (MelDlgDesc, kit_dlg.php: icon, tone, title,
//   text, buttons 1 to 3 with act, focus, cancel: RETURN) and detail, the small line under the buttons. The keys are
//   those of the dialog (mel_dlg_press): LEFT and RIGHT move the focus (no wrap); ENTER leaves the screen for the act
//   of the button in focus, RETURN for cancel (none: back where it came from, the rows, the card, the list). The three
//   cases: mel_ks_rows_error (over the rows), mel_ks_player_error (pe_stop of the player with its code),
//   mel_ks_no_releases (in place of an empty list).
// - A wait, mel_ks_wait($w): its description that of the wait window (MelWaitDesc, kit_dlg.php: stage, count, share,
//   foot_l, foot_r, elapsed; the text of late, see mel_ks_defs) and the same ticks (mel_wait_new, mel_wait_step): its timer MEL_KS_TICK_MS, the first tick at once. A tick replies post: the screen
//   leaves for it (the list of releases, the error screen); dialog: it leaves for the error screen of it, on the same
//   look; else its map and timer again, then the blocks that changed. A button (ENTER, or RETURN on its cancel) leaves
//   for its act, RETURN with no cancel button for the cancel of the description. Every key gives its map and its timer
//   again.
// To leave (mel_ks_leave): plugin_open_folder becomes plugin_replace_path of the same screen (Back from it goes where
// the error or the wait came from, not to them), anything else (none too) but plugin_replace_path runs after
// close_and_run. The contract of the path: the tick and the buttons of a screen count the stack as the screen that
// opened kscr sees it, without kscr - so the erase_count of a plugin_replace_path they give gets one more (kscr goes
// too), and plugin_open_folder (on top of that screen) erases kscr alone. The screen ends then: a key or a tick that
// comes after (sent before) gets no reply, its get_folder_view is «outdated», the data of its wait is dropped (a run
// of the search, stage 3). A key of an id not kept (a php_server restart): close_and_run, logged.

// The prefix of the ids of the components (mel_ks_screen) and of the media_url of a screen.
define('MEL_KS', 'ks');
define('MEL_KS_URL', 'kscr:');
// The ticks of a wait screen, ms: the first at once, the next as soon as the work of one is done (lead 19.11).
define('MEL_KS_TICK_MS', 100);
// Screens kept by id, the oldest made goes first (a screen of a key or Back may be older than the last one made).
define('MEL_KS_KEEP', 8);
// Own buttons of an error over the rows, «Назад» after them.
define('MEL_KS_ROWS_OWN', 2);

class MelKs
{
    // The screens by id (MelKsScreen): look, detail, dlg (an error) or wt (a wait), end (null live, else the id of the
    // button that left it, 'done' of a wait done, '' RETURN with no button).
    /** @var array<string, MelKsScreen> */
    public static $scr = array();
}

// The look of a screen of description $d: bg ('' that of Melange), nl, logo, sub.
/**
 * @param array<string, mixed> $d
 * @return MelKsLook
 */
function mel_ks_look($d)
{
    return array('bg' => mel_dlg_str($d, 'bg'), 'nl' => isset($d['nl']) && is_string($d['nl']) ? $d['nl'] : null,
        'logo' => !empty($d['logo']), 'sub' => mel_dlg_str($d, 'sub'));
}

// The look of the title of tile $t (MelCatTile; null none) named $name: its card background of the server with the
// logo, as the own card (mel_catv_card); with no logo the head of Melange with $name over it; no tile or no fanart
// (mel_catv_card gives its stand-in card0 as the background): bg '', the background of Melange, as an error over the
// rows.
/**
 * @param MelCatTile|null $t
 * @param string $name
 * @return MelKsLook
 */
function mel_ks_look_of($t, $name)
{
    $c = $t !== null ? mel_catv_card($t, true) : null;
    if (!mel_catv_card_pic($c))
        return array('bg' => '', 'nl' => null, 'logo' => false, 'sub' => mel_clean($name));
    return array('bg' => $c['bg'], 'nl' => $c['nl'], 'logo' => $c['logo'], 'sub' => mel_clean($name));
}

// Keep screen $s under a new id, the oldest beyond MEL_KS_KEEP gone -> plugin_open_folder of it, $caption (the path).
/**
 * @param MelKsScreen $s
 * @param string $caption
 * @return MelAction
 */
function mel_ks_put($s, $caption)
{
    // Not all digits: a key of digits would be an int, renumbered by array_shift.
    $id = 's' . mel_rid();
    MelKs::$scr[$id] = $s;
    while (count(MelKs::$scr) > MEL_KS_KEEP)
        array_shift(MelKs::$scr);
    return array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => MEL_KS_URL . $id,
            PluginOpenFolderActionData::caption => $caption));
}

// The error screen of description $d (see above) -> plugin_open_folder of it. Logged by its tone: ok (a success, «Лог
// отправлен») as "kit done screen", else "kit error screen".
/**
 * @param array<string, mixed> $d
 * @param string $caption
 * @return MelAction
 */
function mel_ks_error($d, $caption = '')
{
    $dlg = mel_dlg_new($d, 'error screen');
    $what = $dlg['tone'] === 'ok' ? 'done' : 'error';
    mel_log("kit $what screen: «" . $dlg['title'] . '», ' . count($dlg['buttons']) . ' buttons');
    return mel_ks_put(array('look' => mel_ks_look($d), 'detail' => mel_dlg_str($d, 'detail'), 'dlg' => $dlg, 'wt' => null,
        'end' => null), $caption !== '' ? $caption : $dlg['title']);
}

// The wait screen of description $w (see above) -> plugin_open_folder of it. No function tick: null, logged.
/**
 * @param array<string, mixed> $w
 * @param string $caption
 * @return MelAction|null
 */
function mel_ks_wait($w, $caption = '')
{
    $s = mel_wait_new($w, MEL_KS_TICK_MS);
    if ($s === null)
        return null;
    mel_log('kit wait screen: «' . $s['title'] . "», tick {$s['tick']}");
    return mel_ks_put(array('look' => mel_ks_look($w), 'detail' => '', 'dlg' => null, 'wt' => $s, 'end' => null),
        $caption !== '' ? $caption : $s['title']);
}

// --- The three cases of an error with no screen of ours under it. $lang: of the texts (mel_tr).

// Over the rows of the catalog, from their handle_user_input (in place of PLUGIN_SHOW_ERROR, owner 18.11): the
// background and the head of Melange with $sub («Каталог», «Поиск»), the icon triangle-alert in warn, title $title,
// text $text, the buttons of $d['buttons'] (MEL_KS_ROWS_OWN at most, the others left out, logged) then «Назад»; $d may
// give icon and tone too («Ничего не найдено»: search-x in text 2). RETURN and «Назад»: back to the rows.
/**
 * @param string $lang
 * @param string $sub
 * @param string $title
 * @param string $text
 * @param array<string, mixed> $d
 * @return MelAction
 */
function mel_ks_rows_error($lang, $sub, $title, $text, $d = array())
{
    $bs = isset($d['buttons']) && is_array($d['buttons']) ? array_values($d['buttons']) : array();
    if (count($bs) > MEL_KS_ROWS_OWN)
    {
        mel_log('kit error screen: «' . $title . '», ' . count($bs) . ' buttons of its own, the first ' . MEL_KS_ROWS_OWN);
        $bs = array_slice($bs, 0, MEL_KS_ROWS_OWN);
    }
    $bs[] = array('label' => mel_tr($lang, 'ks_back'), 'icon' => 'k_icon_arrow-left');
    return mel_ks_error(array_merge(array('icon' => 'k_icon_triangle-alert', 'tone' => 'warn'), $d,
        array('bg' => '', 'sub' => $sub, 'title' => $title, 'text' => $text, 'buttons' => $bs)));
}

// After the player, from its event pe_stop with playback_error_code $code (plugin_open_folder there opens the screen
// at once, with no window of the shell [device, ui_kit_probe 6a]): the look $look of the title (mel_ks_look_of),
// circle-x in err, «Видео не открылось», «Другая раздача» ($other; null: back to the list), «Повторить» ($retry),
// the detail «Код ошибки плеера: N». RETURN: back to the list.
/**
 * @param string $lang
 * @param MelKsLook $look
 * @param int $code
 * @param MelAction|null $other
 * @param MelAction|null $retry
 * @return MelAction
 */
function mel_ks_player_error($lang, $look, $code, $other, $retry)
{
    return mel_ks_error(array_merge($look, array('icon' => 'k_icon_circle-x', 'tone' => 'err',
        'title' => mel_tr($lang, 'ks_player'), 'text' => mel_tr($lang, 'ks_player_text'),
        'detail' => str_replace('{code}', strval($code), mel_tr($lang, 'ks_player_code')),
        'buttons' => array(array('label' => mel_tr($lang, 'ks_other_release'), 'icon' => 'k_icon_list', 'act' => $other),
            array('label' => mel_tr($lang, 'ks_retry'), 'icon' => 'k_icon_rotate-ccw', 'act' => $retry)))));
}

// «No releases», in place of an empty list (or the post of a wait screen): the look $look of the title, search-x in
// text 2, «Раздач нет», text $text (what found none and what to do), buttons $buttons («Искать в <the source>», «Откуда
// брать», …); none: «Назад» alone. RETURN: back where it came from.
/**
 * @param string $lang
 * @param MelKsLook $look
 * @param string $text
 * @param list<array<string, mixed>> $buttons
 * @return MelAction
 */
function mel_ks_no_releases($lang, $look, $text, $buttons = array())
{
    if (!$buttons)
        $buttons = array(array('label' => mel_tr($lang, 'ks_back'), 'icon' => 'k_icon_arrow-left'));
    return mel_ks_error(array_merge($look, array('icon' => 'k_icon_search-x', 'title' => mel_tr($lang, 'lp_no_releases'),
        'text' => $text, 'buttons' => $buttons)));
}

// --- The folder.

// Parts $parts but the empty ones as one line, « · » between them.
/**
 * @param list<string> $parts
 * @return string
 */
function mel_ks_line($parts)
{
    $out = array();
    foreach ($parts as $p)
    {
        if ($p !== '')
            $out[] = $p;
    }
    return implode(" \xC2\xB7 ", $out);
}

// --- The view of a screen: its builder, on the grid of a wide page (MelKit::page) and the builders of the kit with no
// coordinate - the only numbers of a place here are columns of the grid and sizes of components.

// A width of the column of a screen, px, of the grid of the wide page: col, the column itself - six columns (the
// buttons and the detail start at its left); text, of the texts after the place of the icon (the title, the text, the
// live line); bar, of the bar of a wait after that place - to the right of the fifth column.
/**
 * @param string $what
 * @return int
 */
function mel_ks_w($what)
{
    list(, $w) = MelKit::span('wide', 1, $what === 'bar' ? 5 : 6);
    return $what === 'col' ? $w : $w - MEL_K_ICON_PAGE - MEL_K_ICON_GAP_PAGE;
}

// The screen of an error, of «no releases» or of a wait (r6 E1-E3, N1-N3, W1; owner 19.11: the whole screen, a
// column on the left as the settings and the card; on the grid: spec ui-kit-layout Р4), a wide page (MelKit::page) -
// its panels, each of the whole screen:
//   {id}_bg   the background (MelKit::page_bg): of a title (bg, its card/v1 with the logo baked in; nl while it loads
//             and when it fails) under the mask k_mask_page; none (bg '') that of the screens with no title;
//   {id}_col  the column, the columns 1-6 from the line content down (under the logo of card/v1 and under the head
//             of Melange alike):
//             the place of the icon {id}_icon (MEL_K_ICON_PAGE; its strokes from the left of the column; no icon:
//             empty) -MEL_K_ICON_GAP_PAGE- the texts, a stack on the line of the text (the rhythm goes by it, the
//             icon on the line of the title):
//               the title {id}_head (MEL_K_PX_PAGE_TITLE, text 1, one line cut with «…» at its width);
//               -xs- the text {id}_text (MEL_K_PX_DESCRIPTION, text 2, 3 lines a step MEL_K_STEP_DIALOG_TEXT; with a
//               tip, the column not wider: the reason 2 lines at most, then the tip by words in the lines left of the
//               three);
//               -s- the bar {id}_bar (bar wait MEL_K_DIALOG_BAR_H high, mel_ks_w bar wide, done share of it);
//               -s- the live line {id}_live (MEL_K_PX_SECONDARY, text 3: «прошло 25 с»);
//             -m- the buttons {id}_b0, {id}_b1, … (button, MEL_K_DIALOG_BTN_GAP apart, from the left of the column; as
//             wide as the column: those that do not fit on the next row, -s- under)
//             -l- the detail {id}_detail (MEL_K_PX_CAPTION, text 3, from the left of the column: «Код ошибки
//             плеера: 99»). The gaps as named are those of a full column: under a text a gap is a step less than
//             under the bar or the buttons (the live line under a text -xs-, the buttons under the bar -l-, the detail
//             under a text -m-). A block '' or none (share null) is not there;
//   {id}_brand with no logo (bg '' or logo false): the head of Melange with sub («Каталог», the name of the title;
//             '' none), the place of MelKit::page_head.
// $v: id (default MEL_KS); bg, nl (null none), logo (bool), sub; icon (k_icon_*, '' none), tone (as dialog: '' text 2,
// warn, err, ok); title, text, tip (as dialog: set, '' too - the text a reason, the tip its own paragraph), live, share,
// detail; buttons (as dialog, 3 at most). Every block is a group of its id
// as wide as its column (the texts cut within it, a button from its left), so its geometry is of no text, focus or
// tick: a key or a tick changes a block by its children (mel_dlg_diff of {id}_col); the place of the icon alone goes
// by the strokes of its icon.
/**
 * @param array<string, mixed> $v
 * @return MelKitItem
 */
function mel_ks_screen($v)
{
    $p = isset($v['id']) ? (string) $v['id'] : MEL_KS;
    $str = array();
    foreach (array('bg', 'sub', 'icon', 'tone', 'title', 'text', 'live', 'detail') as $k)
        $str[$k] = isset($v[$k]) ? (string) $v[$k] : '';
    $tw = mel_ks_w('text');
    $texts = array(MelKit::group("{$p}_head", MelKit::text($str['title'], MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1,
        array('w' => $tw))));
    $tg = array();
    // The gaps: the step of the place, a step less under a block that ends with a text (MelKit::under).
    $text = $str['text'];
    if (isset($v['tip']))
    {
        // The column is not made wider for the tip, as the window is: the tip wraps in the lines left of the three.
        $text = MelKit::wrap(mel_clean($text), MEL_K_PX_DESCRIPTION, MEL_K_FACE_REGULAR, $tw, 2);
        if ((string) $v['tip'] !== '')
            $text = array_merge($text, MelKit::wrap(mel_clean((string) $v['tip']), MEL_K_PX_DESCRIPTION,
                MEL_K_FACE_REGULAR, $tw, 3 - count($text)));
    }
    if ($text !== '' && $text !== array())
    {
        $tg[] = MelKit::under(end($texts), 's');
        $texts[] = MelKit::group("{$p}_text", MelKit::text($text, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2,
            array('w' => $tw, 'lines' => 3, 'ls' => MEL_K_STEP_DIALOG_TEXT - MEL_K_PX_DESCRIPTION)));
    }
    if (isset($v['share']))
    {
        $tg[] = MelKit::under(end($texts), 'm');
        $texts[] = MelKit::group("{$p}_bar", MelKit::bar('wait', mel_ks_w('bar'), MEL_K_DIALOG_BAR_H,
            (float) $v['share']));
    }
    if ($str['live'] !== '')
    {
        $tg[] = MelKit::under(end($texts), 's');
        $texts[] = MelKit::group("{$p}_live", MelKit::text($str['live'], MEL_K_PX_SECONDARY, MEL_K_C_TEXT3,
            array('w' => $tw)));
    }
    // The texts start on one line whatever the icon (and with none): after its place, not after its strokes.
    // The row goes by its texts: its line is that of the title, its top and bottom those of the stack (MelKit::icon_texts).
    $col = array(MelKit::icon_texts($str['icon'], MEL_K_ICON_PAGE, MelKit::tone_color('page tone', $str['tone']),
        "{$p}_icon", $texts, $tg, $tw, 'ks head', 'ks texts'));
    $cg = array();
    $bs = isset($v['buttons']) && is_array($v['buttons']) ? array_values($v['buttons']) : array();
    if (count($bs) > 3)
        MelKit::once('page buttons', 'kit: error screen: ' . count($bs) . ' buttons, the first 3');
    $items = array();
    foreach (array_slice($bs, 0, 3) as $i => $b)
        $items[] = MelKit::group("{$p}_b$i", MelKit::button((string) $b['label'], isset($b['icon']) ? (string) $b['icon']
            : '', isset($b['state']) ? (string) $b['state'] : ''));
    if ($items)
    {
        // As the rows of a window (MelKit::frame): the buttons that fit the column on a row, the rest on the next.
        $room = mel_ks_w('col');
        $rows = array(array());
        $at = 0;
        foreach ($items as $it)
        {
            $w = $it['x1'] - $it['x0'];
            $j = count($rows) - 1;
            if ($rows[$j] && $at + $w > $room)
            {
                $rows[++$j] = array();
                $at = 0;
            }
            $rows[$j][] = $it;
            $at += $w + MEL_K_DIALOG_BTN_GAP;
        }
        if (count($rows) > 1)
            MelKit::once('page buttons wide', 'kit: error screen: buttons wider than the column, ' . count($rows) . ' lines');
        foreach ($rows as $j => $r)
        {
            $cg[] = MelKit::under(end($col), $j ? 's' : 'l');
            $col[] = MelKit::row($r, MEL_K_DIALOG_BTN_GAP, $j ? 'ks buttons ' . ($j + 1) : 'ks buttons');
        }
    }
    if ($str['detail'] !== '')
    {
        $cg[] = MelKit::under(end($col), 'l');
        $col[] = MelKit::group("{$p}_detail", MelKit::text($str['detail'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3,
            array('w' => mel_ks_w('col'))));
    }
    $places = array(array('id' => 'col', 'cols' => array(1, 6), 'line' => 'content', 'blocks' => $col, 'gap' => $cg));
    // The head of Melange l under the line top, unless the logo of the title is baked into its background.
    if ($str['bg'] === '' || empty($v['logo']))
        $places[] = MelKit::page_head($str['sub']);
    return MelKit::page('wide', $p, MelKit::page_bg($str['bg'], isset($v['nl']) && is_string($v['nl']) ? $v['nl'] : null),
        $places);
}

// The components of screen $s: mel_ks_screen of its look and of its error (its tip too) or wait. A wait, from the fields of
// the wait window (MelWait): its text the stage and the count (past the late time the text of late), its live line the
// time and the two facts of the foot; the bar when share is not null; the facts of the title are not shown (the look
// of the screen names it).
/**
 * @param MelKsScreen $s
 * @return list<MelGcComp>
 */
function mel_ks_defs($s)
{
    if ($s['wt'] !== null)
    {
        $w = $s['wt'];
        $v = array('icon' => $w['icon'], 'tone' => $w['tone'], 'title' => $w['title'],
            'text' => $w['late_text'] !== null ? $w['late_text'] : mel_ks_line(array($w['stage'], $w['count'])),
            'live' => mel_ks_line(array(mel_wait_time($w), $w['foot_l'], $w['foot_r'])), 'share' => $w['share'],
            'buttons' => mel_dlg_btn_views($w));
    }
    else
    {
        $e = $s['dlg'];
        $v = $e === null ? array() : array('icon' => $e['icon'], 'tone' => $e['tone'], 'title' => $e['title'],
            'text' => $e['text'], 'detail' => $s['detail'], 'buttons' => mel_dlg_btn_views($e));
        if (isset($e['tip']))
            $v['tip'] = $e['tip'];
    }
    $k = mel_ks_screen(array_merge($s['look'], $v, array('id' => MEL_KS)));
    return $k['defs'];
}

// The action map of screen $id: LEFT, RIGHT, ENTER, RETURN (ks_key); of a wait its tick too (ks_tick,
// show_dialog_delay MEL_WAIT_DELAY over any tick, as the wait window).
/**
 * @param string $id
 * @param bool $wait
 * @return array<string, MelAction>
 */
function mel_ks_map($id, $wait)
{
    $map = mel_dlg_map('ks_key', $id);
    if ($wait)
        $map[GUI_EVENT_TIMER] = mel_input('ks_tick', array('o' => $id), MEL_WAIT_DELAY);
    return $map;
}

// get_folder_view of "kscr:<id>": the screen kept, its map, of a wait its timer (the first tick at once). Not kept or
// ended: «outdated».
/**
 * @param string $media_url
 * @return array<string, mixed>
 */
function mel_ks_folder_view($media_url)
{
    $id = strval(substr($media_url, strlen(MEL_KS_URL)));
    if (!isset(MelKs::$scr[$id]) || MelKs::$scr[$id]['end'] !== null)
    {
        mel_log("kit screen $id: not kept or ended, outdated");
        return mel_lines_view(array(mel_expired_item()));
    }
    $s = MelKs::$scr[$id];
    $wait = $s['wt'] !== null;
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_gc_window_def(mel_ks_defs($s), ''),
            PluginGCompsFolderView::sel_state => null,
            PluginGCompsFolderView::actions => mel_ks_map($id, $wait),
            PluginGCompsFolderView::timer => $wait ? mel_wait_timer(MEL_KS_TICK_MS) : null));
}

// Leave screen $id for $act (see above), its end $end: the data of its wait dropped; plugin_open_folder ->
// plugin_replace_path of kscr; plugin_replace_path with its erase_count one more (the screen under kscr counted it
// without kscr); else close_and_run, then $act.
/**
 * @param string $id
 * @param string $end
 * @param MelAction|null $act
 * @return MelAction
 */
function mel_ks_leave($id, $end, $act)
{
    if (isset(MelKs::$scr[$id]))
    {
        $s = MelKs::$scr[$id];
        $s['end'] = $end;
        if ($s['wt'] !== null)
            $s['wt']['data'] = null;
        MelKs::$scr[$id] = $s;
    }
    $h = is_array($act) && isset($act[GuiAction::handler_string_id]) ? $act[GuiAction::handler_string_id] : '';
    $d = is_array($act) && isset($act[GuiAction::data]) && is_array($act[GuiAction::data]) ? $act[GuiAction::data] : array();
    if ($h === PLUGIN_OPEN_FOLDER_ACTION_ID && isset($d[PluginOpenFolderActionData::media_url]))
        return mel_replace_act((string) $d[PluginOpenFolderActionData::media_url],
            isset($d[PluginOpenFolderActionData::caption]) ? (string) $d[PluginOpenFolderActionData::caption] : '');
    if ($h === PLUGIN_REPLACE_PATH_ACTION_ID)
    {
        $n = isset($d[PluginReplacePathActionData::erase_count]) ? (int) $d[PluginReplacePathActionData::erase_count] : 0;
        $d[PluginReplacePathActionData::erase_count] = $n + 1;
        $act[GuiAction::data] = $d;
        return $act;
    }
    return array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
        GuiAction::data => array(CloseAndRunActionData::post_action => $act));
}

// The reply of a wait screen $id that goes on: its map and its timer again, then $post (null none). The map whole, as
// get_folder_view gave it: with the keys Fav 2, Fav 1 and search (mel_screen_key_acts; change_behaviour replaces it all).
/**
 * @param string $id
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_ks_again($id, $post)
{
    $ms = isset(MelKs::$scr[$id]['wt']) ? MelKs::$scr[$id]['wt']['ms'] : MEL_KS_TICK_MS;
    return mel_ovl_behaviour(mel_ks_map($id, true) + mel_screen_key_acts(MEL_KS_URL . $id), mel_wait_timer($ms), $post);
}

// A tick of wait screen $id (a wait): mel_wait_step, then its reply (see above).
/**
 * @param string $id
 * @return MelAction|null
 */
function mel_ks_tick($id)
{
    if (!isset(MelKs::$scr[$id]['wt']))
        return null;
    $s = MelKs::$scr[$id];
    $w = $s['wt'];
    list($now, $r) = mel_wait_step($w);
    if (isset($r['post']))
    {
        mel_log("kit wait screen: done, {$now['sec']} s");
        return mel_ks_leave($id, 'done', $r['post']);
    }
    if (isset($r['dialog']))
    {
        mel_log('kit wait screen: ' . (!empty($r['ok']) ? 'done, the screen of a dialog' : 'failed, the error screen') .
            ", {$now['sec']} s");
        return mel_ks_leave($id, 'done', mel_ks_error(array_merge($s['look'], $r['dialog'])));
    }
    $after = $s;
    $after['wt'] = $now;
    MelKs::$scr[$id] = $after;
    $ch = mel_dlg_diff(mel_ks_defs($s), mel_ks_defs($after), MEL_KS . '_col');
    return mel_ks_again($id, $ch ? mel_ovl_change($ch, null) : null);
}

// Key $k of screen $id -> the reply, null none (mel_dlg_press, as the dialog): left, right the focus a button, the
// children of the two; enter leaves for the act of the button in focus; return for the cancel of an error, of a wait
// for its button cancel (as enter on it; none: the cancel of the description, none: back). A key of a wait that goes
// on, of use or not: its map and its timer again.
/**
 * @param string $id
 * @param string $k
 * @return MelAction|null
 */
function mel_ks_key($id, $k)
{
    $s = MelKs::$scr[$id];
    $wait = true;
    if ($s['wt'] !== null)
        $v = $s['wt'];
    elseif ($s['dlg'] !== null)
    {
        $v = $s['dlg'];
        $wait = false;
    }
    else
        return null;
    $r = mel_dlg_press($v, $k, $wait);
    if ($r === null)
        return $wait ? mel_ks_again($id, null) : null;
    if (isset($r['cur']))
    {
        $after = $s;
        if ($after['wt'] !== null)
            $after['wt']['cur'] = $r['cur'];
        elseif ($after['dlg'] !== null)
            $after['dlg']['cur'] = $r['cur'];
        MelKs::$scr[$id] = $after;
        $ch = mel_ovl_change(mel_dlg_diff(mel_ks_defs($s), mel_ks_defs($after), MEL_KS . '_col'), null);
        return $wait ? mel_ks_again($id, $ch) : $ch;
    }
    $b = $r['button'];
    mel_log("kit screen $id: $k" . ($b !== null ? " on {$b['id']}" : '') . ', left');
    return mel_ks_leave($id, $b !== null ? $b['id'] : '', $b !== null ? $b['act'] : $v['cancel']);
}

// ks_key, ks_tick: a key or a tick of screen o. Not kept (a php_server restart): close_and_run, logged; ended (a key
// or a tick sent before it left): none.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_ks_input($in, $control)
{
    $id = isset($in->o) && is_string($in->o) ? $in->o : '';
    if (!isset(MelKs::$scr[$id]))
    {
        mel_log("kit screen $id: $control of a screen not kept, closed");
        return array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
            GuiAction::data => array(CloseAndRunActionData::post_action => null));
    }
    if (MelKs::$scr[$id]['end'] !== null)
    {
        mel_log("kit screen $id: $control after it left, none");
        return null;
    }
    if ($control === 'ks_tick')
        return mel_ks_tick($id);
    return mel_ks_key($id, isset($in->k) && is_string($in->k) ? $in->k : '');
}
