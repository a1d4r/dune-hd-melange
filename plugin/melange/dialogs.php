<?php
// The windows of an error (mel_error), the actions of input and of closing (mel_input, mel_close_and), the dialogs of
// Melange (mel_dialog, mel_msg, mel_ask, the rows dialog) and the texts of a size, a speed and the field "Сверка".
// Required by main.php after ts_info.php. PHP 5.3.6, firmware API only.

// The window of an error of the shell (plugin_show_error): its title - key $key of translations/ in the language of
// the shell ("%tr%"), or text $title - and its detail. $stop: also stops the player (a lazy episode; proven on the
// device). Only the action: nothing logged, nothing said of it to the dispatcher (to compare a reply with).
/**
 * @param string $key
 * @param string $detail
 * @param bool $stop
 * @param string|null $title
 * @return MelAction
 */
function mel_error_act($key, $detail = '', $stop = false, $title = null)
{
    // All fields, as ActionFactory::show_error of Online movies: the shell
    // fails on a missing field it expects (see the list items).
    return array(
        GuiAction::handler_string_id => PLUGIN_SHOW_ERROR_ACTION_ID,
        GuiAction::caption => null,
        GuiAction::data => array(
            PluginShowErrorActionData::fatal => false,
            PluginShowErrorActionData::title => $title !== null ? $title : "%tr%$key",
            PluginShowErrorActionData::msg_lines =>
                $detail !== '' ? mel_dialog_lines($detail) : null,
            PluginShowErrorActionData::stop_playback => $stop,
            PluginShowErrorActionData::retry_delay_ms => 0),
        GuiAction::params => null);
}

// The error of key $key with detail $detail (mel_error_act; $title: its title a text, not the key). It says what it
// is (Mel::$dlg): the title, the detail whole its text (the lines of the window of the shell are cut for its width;
// the dialog of ours wraps and cuts its own), Close (close) - over a screen of ours the dialog of ours in tone $tone (err, warn;
// null: err with a detail, warn without); one that stops the player ($stop) stays the window of the shell.
// $log false: an action shown later, if ever (not logged now).
/**
 * @param string $key
 * @param string $detail
 * @param bool $stop
 * @param bool $log
 * @param string|null $title
 * @param string|null $tone
 * @return MelAction
 */
function mel_error($key, $detail = '', $stop = false, $log = true, $title = null, $tone = null)
{
    if ($log)
        mel_error_log($key, $detail);
    $a = mel_error_act($key, $detail, $stop, $title);
    Mel::$dlg = array('shell' => $a, 'desc' => $stop ? null : array('key' => $title !== null ? '' : $key,
        'title' => strval($title), 'text' => trim(strval($detail)), 'tone' => $tone, 'ok' => mel_tr(mel_catv_lang(), 'close'), 'act' => null));
    return $a;
}

// --- The stream list screen.

// "51.6 ГБ" in the shell language ($lang of play_action: ru or another).
function mel_size_str($b, $lang)
{
    if ($b >= 1073741824.0)
        return number_format($b / 1073741824.0, 1, '.', '') . ' ' . mel_tr($lang, 'size_gb');
    return number_format($b / 1048576.0, 0, '.', '') . ' ' . mel_tr($lang, 'size_mb');
}

// "1.5 МБ/с" of the download speed of TorrServer (B/s): under 1 MB/s in KB/s,
// rounded up (over 50 B/s is never "0", as TorrServe); 50 B/s or less (unless
// $zero: from 0 on), negative, over 10 GB/s (nonsense), not a number (NAN,
// INF, a string) -> "—".
/**
 * @param mixed $bps
 * @param string $lang
 * @param bool $zero
 * @return string
 */
function mel_speed_str($bps, $lang, $zero = false)
{
    $b = is_int($bps) || is_float($bps) ? floatval($bps) : -1.0;
    // PHP 5.3: NAN > 50 is true.
    if (!is_finite($b) || $b < 0 || (!$zero && $b <= 50) || $b > 10737418240.0)
        return '—';
    return $b >= 1048576 ? number_format($b / 1048576, 1, '.', '') . ' ' . mel_tr($lang, 'speed_mbs') :
        number_format(ceil($b / 1024), 0, '.', '') . ' ' . mel_tr($lang, 'speed_kbs');
}

// --- Texts, actions and dialogs.

// The text of the field "Сверка" of a row of the tier: its reason $why (mel_tier_why) for a
// series ($series) or a film, in the language $lang. The years when the server gave both
// (the years of a series as "2022–2024"); "date" and "dub" by the series too; "part" with the title of
// the other part in the language of the screen (in Russian the Russian one, none - the English one), no
// title - without it; a code Melange does not know: the general text.
/**
 * @param MelTierWhy $why
 * @param bool $series
 * @param string $lang
 * @return string
 */
function mel_tier_text($why, $series, $lang)
{
    $c = $why['code'];
    $d = $why['data'];
    if ($c === 'year' && isset($d['ry'], $d['ty']))
        return str_replace(array('{r}', '{t}'), array(strval($d['ry']), $d['ty'] .
            (isset($d['te']) && $d['te'] > $d['ty'] ? '–' . $d['te'] : '')),
            mel_tr($lang, $series ? 'tier_why_year_series' : 'tier_why_year_film'));
    if ($c === 'date' || $c === 'dub')
        return mel_tr($lang, "tier_why_$c" . ($series ? '_series' : ''));
    if ($c === 'part')
    {
        $ru = isset($d['ru']) ? $d['ru'] : '';
        $en = isset($d['en']) ? $d['en'] : '';
        $p = $lang === 'ru' && $ru !== '' ? $ru : $en;
        return $p !== '' ? str_replace('{p}', $p, mel_tr($lang, 'tier_why_part')) : mel_tr($lang, 'tier_why_part_none');
    }
    return mel_tr($lang, in_array($c, array('year', 'title', 'pack', 'name'), true) ? "tier_why_$c" : 'tier_why_other');
}

// handle_user_input of our plugin, the shell waiting $timeout ms for it (60 s;
// more: the import of the Favorites of the Dune); "Please wait" after $delay
// ms (0: at once, a request to the internet for sure: the quick setup).
function mel_input($control, $params = array(), $delay = MEL_DELAY_INPUT, $timeout = 60000)
{
    return array(
        GuiAction::handler_string_id => PLUGIN_HANDLE_USER_INPUT_ACTION_ID,
        GuiAction::caption => null,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginHandleUserInputActionData::operation_timeout => $timeout,
            PluginHandleUserInputActionData::show_dialog_delay => $delay),
        GuiAction::params => array_merge(array('handler_id' => 'aio', 'control_id' => $control), $params));
}

function mel_close_and($post)
{
    return array(
        GuiAction::handler_string_id => CLOSE_DIALOG_AND_RUN_ACTION_ID,
        GuiAction::data => array(CloseDialogAndRunActionData::post_action => $post));
}

// The dialog over the player closed, the player stopped (waited for), then $post (null: nothing): "Stop" and "Choose a
// release" of the dialogs of a lazy episode. A list over a player waiting for the URL of the episode takes back to that
// player on RETURN - so the stop first.
function mel_stop_and($post)
{
    return mel_close_and(mel_stop_then($post));
}

// The player stopped (waited for), then $post: mel_stop_and; a lazy episode under the player, no dialog over it
// (mel_lazy_url).
function mel_stop_then($post)
{
    return array(
        GuiAction::handler_string_id => STOP_PLAYBACK_ACTION_ID,
        GuiAction::data => array(
            StopPlaybackActionData::wait_for_completion => true,
            StopPlaybackActionData::post_action => $post));
}

// Between the paragraphs of the text of a message in the dialog of ours (mel_msg): the reason, then its detail.
define('MEL_MSG_SEP', ' — ');

// Dialog over the stopped player or a screen: text lines and buttons
// (caption => action, named btn0, btn1, ...). A window of the shell everywhere (Mel::$dlg: no message said of it);
// the message with Close that is the dialog of ours over a screen of ours: mel_msg.
function mel_dialog($title, $lines, $buttons)
{
    $defs = array();
    foreach ($lines as $l)
        $defs[] = mel_ctl('', GUI_CONTROL_LABEL, array(GuiLabelDef::caption => $l));
    $n = 0;
    foreach ($buttons as $cap => $act)
        $defs[] = mel_ctl('btn' . $n++, GUI_CONTROL_BUTTON, array(GuiButtonDef::caption => $cap,
            GuiButtonDef::width => 500, GuiButtonDef::push_action => $act));
    $a = mel_dialog_act($title, $defs);
    Mel::$dlg = array('shell' => $a, 'desc' => null);
    return $a;
}

// A message that says one thing and only closes: title $title, the paragraphs $parts of its text (the reason, then
// its detail; '' none) and Close (close) - the dialog of the shell of their lines (mel_dialog_lines of each: cut for its width).
// It says what it is (Mel::$dlg): over a screen of ours the dialog of ours in tone $tone (err, warn; null: err with a
// text, warn without), its text the paragraphs whole, MEL_MSG_SEP between them (MelKit::dialog has one text, 3 lines
// without a tip and 4 with one, and no line break in it; it wraps and cuts its own). Another icon, more buttons:
// mel_ask. Close in language $lang, that of the title.
/**
 * @param string $lang
 * @param string $title
 * @param list<string> $parts
 * @param string|null $tone
 * @return MelAction
 */
function mel_msg($lang, $title, $parts = array(), $tone = null)
{
    list($lines, $text) = mel_msg_parts($parts);
    $close = mel_tr($lang, 'close');
    $a = mel_dialog($title, $lines, array($close => mel_close_and(null)));
    return mel_msg_say($a, $title, $text, $close, $tone);
}

// The paragraphs $parts of the text of a message for both its looks: the lines of the dialog of the shell
// (mel_dialog_lines of each: cut for its width) and the one text of the dialog of ours (MEL_MSG_SEP between those not
// empty).
/**
 * @param list<string> $parts
 * @return array{list<string>, string}
 */
function mel_msg_parts($parts)
{
    $lines = array();
    $text = array();
    foreach ($parts as $p)
    {
        $lines = array_merge($lines, mel_dialog_lines($p));
        if (trim($p) !== '')
            $text[] = trim($p);
    }
    return array($lines, implode(MEL_MSG_SEP, $text));
}

// Window $a of the shell, whole as it is returned, is a message that says one thing and only closes by its one
// button $ok: title $title, text $text ('' none) - said so (Mel::$dlg): over a screen of ours the dialog of ours in
// tone $tone (err, warn; null: err with a text, warn without). mel_msg, and a message whose window of the shell is
// not that of mel_msg (its lines cut another way, another label, keys of its own). $act: what the dialog of ours
// runs after its close, by its button or RETURN (the window of the shell has it in its own button). $tip: not null -
// $text is a reason and $tip its tip ('' none), two paragraphs of the dialog of ours (MelKit::dialog).
/**
 * @param MelAction $a
 * @param string $title
 * @param string $text
 * @param string $ok
 * @param string|null $tone
 * @param MelAction|null $act
 * @param string|null $tip
 * @return MelAction
 */
function mel_msg_say($a, $title, $text, $ok, $tone = null, $act = null, $tip = null)
{
    $d = array('key' => '', 'title' => $title, 'text' => $text, 'tone' => $tone, 'ok' => $ok, 'act' => $act);
    if ($tip !== null)
        $d['tip'] = $tip;
    Mel::$dlg = array('shell' => $a, 'desc' => $d);
    return $a;
}

// A button of a window that asks (mel_ask): its label, its icon in the dialog of ours (k_icon_*), what it runs after
// the close of the window (null: it only closes).
/**
 * @param string $label
 * @param string $icon
 * @param MelAction|null $act
 * @return array{label: string, icon: string, act: MelAction|null}
 */
function mel_btn($label, $icon, $act = null)
{
    return array('label' => $label, 'icon' => $icon, 'act' => $act);
}

// The button Close (close in language $lang, the icon x) of a window that asks: it only closes.
/**
 * @param string $lang
 * @return array{label: string, icon: string, act: MelAction|null}
 */
function mel_btn_close($lang)
{
    return mel_btn(mel_tr($lang, 'close'), 'k_icon_x');
}

// A window with an icon or buttons of its own: title $title, the paragraphs $parts of its text (as mel_msg) and
// $buttons (mel_btn, 1 to 3, the first in focus; RETURN only closes), said once for both its looks - the dialog of the
// shell, each button closes it, then its act (mel_close_and), and (mel_ask_say) over a screen of ours the dialog of
// ours with icon $icon (k_icon_*) in tone $tone ('' grey, warn, err, ok), the same buttons with their icons, the act
// after its close. $tip: not null - a paragraph of its own after the text in the dialog of ours (as of mel_msg_say),
// its lines after those of $parts in the dialog of the shell.
/**
 * @param string $title
 * @param list<string> $parts
 * @param string $icon
 * @param string $tone
 * @param list<array{label: string, icon: string, act: MelAction|null}> $buttons
 * @param string|null $tip
 * @return MelAction
 */
function mel_ask($title, $parts, $icon, $tone, $buttons, $tip = null)
{
    list($lines, $text) = mel_msg_parts($parts);
    if ($tip !== null)
        $lines = array_merge($lines, mel_dialog_lines($tip));
    $shell = array();
    foreach ($buttons as $b)
        $shell[$b['label']] = mel_close_and($b['act']);
    return mel_ask_say(mel_dialog($title, $lines, $shell), $title, $text, $icon, $tone, $buttons, null, $tip);
}

// Window $a of the shell, whole as it is returned, is a window with an icon or buttons of its own - said so
// (Mel::$dlg, the description whole: MelDlgAsk): over a screen of ours the dialog of ours of title $title, text $text
// ('' none), icon $icon (k_icon_*) in tone $tone ('' grey, warn, err, ok) and $buttons (mel_btn, 1 to 3, the first in
// focus; the act of each after the close). mel_ask, and a window whose look of the shell is not that of mel_ask (its
// buttons and keys its own). $cancel: what the dialog of ours runs after its close by RETURN (null: it only closes).
// $tip: not null - $text and $tip two paragraphs (MelKit::dialog). Its shade is that of the screen under it
// (mel_dlg_open).
/**
 * @param MelAction $a
 * @param string $title
 * @param string $text
 * @param string $icon
 * @param string $tone
 * @param list<array{label: string, icon: string, act: MelAction|null}> $buttons
 * @param MelAction|null $cancel
 * @param string|null $tip
 * @return MelAction
 */
function mel_ask_say($a, $title, $text, $icon, $tone, $buttons, $cancel = null, $tip = null)
{
    $d = array('icon' => $icon, 'tone' => $tone, 'title' => $title, 'text' => $text, 'buttons' => $buttons,
        'cancel' => $cancel);
    if ($tip !== null)
        $d['tip'] = $tip;
    Mel::$dlg = array('shell' => $a, 'desc' => $d);
    return $a;
}

// show_dialog of controls $defs; $more: fields of the dialog over the usual
// ones (width, timer).
function mel_dialog_act($title, $defs, $more = array())
{
    return array(
        GuiAction::handler_string_id => SHOW_DIALOG_ACTION_ID,
        GuiAction::data => array_merge(array(
            ShowDialogActionData::title => $title,
            ShowDialogActionData::defs => $defs,
            ShowDialogActionData::close_by_return => true,
            ShowDialogActionData::preferred_width => 1100), $more));
}

// The dialog of the search of the Dune: title $title, the text field q with the keyboard of the Dune (its start $q: the
// last query, '' none); its apply closes it and goes on as control $control of screen $from (the query is in no action
// to run and no address, only in what the shell sends back and in the field).
/**
 * @param string $title
 * @param string $q
 * @param string $control
 * @param string $from
 * @return MelAction
 */
function mel_search_dialog_act($title, $q, $control, $from)
{
    return mel_dialog_act($title, array(
        mel_ctl('q', GUI_CONTROL_TEXT_FIELD, array(
            GuiTextFieldDef::initial_value => $q,
            GuiTextFieldDef::numeric => 0,
            GuiTextFieldDef::password => 0,
            GuiTextFieldDef::has_osk => 1,
            GuiTextFieldDef::always_active => 1,
            GuiTextFieldDef::width => 1400,
            GuiTextFieldDef::apply_action => mel_input($control, array('from' => $from)),
            GuiTextFieldDef::confirm_action => null), ''),
        mel_ctl('', GUI_CONTROL_VGAP, array(GuiVGapDef::vgap => 500))),
        array(ShowDialogActionData::preferred_width => 0));
}

// The window of the reasons: up to MEL_ERRORS_MAX + 1 rows do not fit a dialog of
// labels (they get no focus, no key scrolls them), so left-aligned buttons of plain
// look, as "C" of knowledge/platform/dialog-scroll.md: ENTER on a row, Close and
// RETURN close it. A caption of smart_label is markup: without <text> the row is
// empty, a bare "<" empties it too.
/**
 * @param string $title
 * @param string $lang
 * @param MelErrors $errors
 * @return MelAction
 */
function mel_errors_dialog($title, $lang, $errors)
{
    $close = mel_close_and(null);
    $defs = array();
    foreach (mel_errors_rows($lang, $errors, MEL_ERRORS_MAX) as $i => $row)
        $defs[] = mel_row_button("row$i", $row, $close);
    $defs[] = mel_ctl('ok', GUI_CONTROL_BUTTON, array(GuiButtonDef::caption => mel_tr($lang, 'close'),
        GuiButtonDef::width => 500, GuiButtonDef::push_action => $close));
    return mel_rows_dialog($title, $defs);
}

// Characters of a row of a window of rows (mel_rows_dialog: the reasons, the voices of the online list), its own
// ellipsis included: the shell cuts a longer button at the right without one. A button MEL_ROW_WIDTH wide shows ~75
// of a voice (19 px a character, experiments/long_menu_probe F); 68 leaves room for wide capitals, the end of a row
// (" · сейчас") stays.
define('MEL_ROW_LINE', 68);
// The width of a row of a window of rows, px.
define('MEL_ROW_WIDTH', 1450);

// A window of rows $defs (mel_row_button; a button Close after them, maybe) with title $title: 1500 px wide, scrolled
// (max_height, P+/P- by 11 rows), the cursor on row $sel (null: the shell's, the first).
/**
 * @param string $title
 * @param list<array<string, mixed>> $defs
 * @param int|null $sel
 * @return MelAction
 */
function mel_rows_dialog($title, $defs, $sel = null)
{
    $more = array(ShowDialogActionData::preferred_width => 1500, ShowDialogActionData::max_height => 875);
    if ($sel !== null)
        $more[ShowDialogActionData::initial_sel_ndx] = $sel;
    $more[ShowDialogActionData::params] = array('page_size' => 11);
    return mel_dialog_act($title, $defs, $more);
}

// A row of a window of rows (mel_rows_dialog): a button MEL_ROW_WIDTH wide of plain look, its text left-aligned,
// $text escaped for its markup.
/**
 * @param string $name
 * @param string $text
 * @param MelAction $act
 * @return array<string, mixed>
 */
function mel_row_button($name, $text, $act)
{
    $c = mel_ctl($name, GUI_CONTROL_BUTTON, array(
        GuiButtonDef::caption => '<text>' . str_replace(array('&', '<', '>'), array('&amp;', '&lt;', '&gt;'), $text) . '</text>',
        GuiButtonDef::width => MEL_ROW_WIDTH, GuiButtonDef::push_action => $act));
    $c[GuiControlDef::params] = array('button_caption_centered' => 'no', 'button_style' => 'smart_label', 'button_height' => 44);
    return $c;
}

function mel_ctl($name, $kind, $def, $title = null)
{
    return array(GuiControlDef::name => $name, GuiControlDef::title => $title,
        GuiControlDef::kind => $kind, GuiControlDef::specific_def => $def,
        GuiControlDef::params => null);
}
