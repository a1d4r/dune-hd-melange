<?php
// Settings screen (media_url "setup", over a catalog "setup::<catalog>", on a first run the catalog itself; GComps by
// MelKit::setup_screen: the state of the sources, its buttons one under another and a QR with the address of the
// settings page, cgi/settings.php). The page writes data_dir/settings.json, the plugin reads it. The one write of the
// plugin: "Quick setup: torrents" (0.51.0, mel_setup_quick), as the page saves "Торренты". The token of the page is
// permanent (a bookmark keeps working): data_dir/web_token, made here when there is none, new on "Change the link",
// and written by the import of a backup on the page (its token back, 0.51.0); read at each view, never rewritten by
// it (a file of another uid: mel_token_fix). Neither the token nor the page address goes to the log.
//
// The keys of the screen (mel_setup_scr; RETURN is the shell's): UP and DOWN move the focus among the buttons
// (setup_move), ENTER presses the one in focus (setup_enter, mel_setup_press). The focus is the key of its button
// (open, relink, quick), the sel_state of the screen: the buttons change with the state of the sources. The screen has
// an overlay (kit_ovl.php; its owner is its media_url, the param u of every input of its own, mel_setup_own): its
// errors and messages are the dialogs of ours over it (mel_dlg_of, main.php), «Сменить ссылку» asks in one (mel_ask)
// and then changes the code and the address in place.
//
// The screen follows the page by the timer of its folder (MEL_SETUP_TICK_MS, mel_setup_tick): a save of the page (the
// signature of settings.json) changes the status, the sources and the buttons in place (mel_setup_redraw: only the
// blocks that differ from the description shown last, MelSetup::$shown), the catalog under it is read again; on a
// first run a ready source puts the catalog in place of the screen. Nothing new: the tick only arms the timer again -
// of the screen it reads the signature of settings.json alone (one stat; with the code on the screen web_token too:
// its link may be dead) and logs nothing; settings.json itself is read at every operation of the plugin all the same
// (mel_settings_load). Under another screen (MelSetup::$under) the shell sends the screen no tick; back on top, its
// tick or a key of it goes on.

// The config of AIOStreams the quick setup makes (mel_conf_create; its request:
// mel_user_req of main.php): shared with the settings page. Plain PHP, no firmware API.
require_once dirname(__FILE__) . '/cgi/aio_conf.php';

// The prefix of the ids of the screen: its panels MEL_SET . '_col' and MEL_SET . '_phone' change in place.
define('MEL_SET', 'set');
// The timer of the screen, ms (mel_setup_tick).
define('MEL_SETUP_TICK_MS', 1500);
// Seconds the tick (mel_setup_tick) waits after a save for the config the page makes
// next (a=aio_sync: up to 2 requests of 20 s); a failed one writes nothing.
define('MEL_SETUP_WAIT_S', 45);
// play_action without an address: true - a dialog with "Set up"; false -
// the settings screen right away (if a dialog from play_action fails).
if (!defined('MEL_NO_ADDR_DIALOG'))
    define('MEL_NO_ADDR_DIALOG', true);
// Sources of random bytes for the token. Tests may define them first.
if (!defined('MEL_OPENSSL'))
    define('MEL_OPENSSL', true);
if (!defined('MEL_URANDOM'))
    define('MEL_URANDOM', '/dev/urandom');

class MelSetup
{
    // The settings screen drawn last: url, its media_url; v, its description (mel_setup_desc) as drawn - a key and a
    // tick of the screen read no file for it; sig, the signature of settings.json (mel_settings_sig) taken before the
    // settings of v were read; wait, time() of a save after which the page makes the config (the screen not touched
    // till then, mel_setup_tick), 0: not waiting; why, the key of the reason its block of the phone has no code
    // (mel_setup_phone), '': it has one; tok, the token of the link of that code, '': no code. null: none drawn (a
    // php_server restart). One at a time: a key of another settings screen (the shell shows one from under another
    // from its memory, with no get_folder_view), or its tick after a restart, draws that one anew and takes the
    // record. Memory of php_server only.
    /** @var MelSetupShown|null */
    public static $shown = null;
    // The settings screens another screen was asked over (mel_setup_view_asked), by media_url. The shell sends no
    // tick to a folder under another; it keeps the timer and sends one tick when the folder is on top again. That
    // tick, a key of the screen (Back asks no view) or its view takes it out; the key sets the timer again
    // (mel_setup_input).
    /** @var array<string, bool> */
    public static $under = array();
    // The media_url of the settings screen replaced last by the catalog (mel_setup_apply), '' none: the shell shows
    // the catalog there now, a key or a tick of that screen sent before is not done (mel_setup_input). Its view asked
    // again (the same address, the settings in place of the catalog anew): '' again.
    /** @var string */
    public static $gone = '';
}

// The settings screen; $from: the screen of the catalog it is opened over,
// "setup::<from>", so a save reads that one again (mel_setup_apply), and its
// caption is "Settings" (the path is "Melange > Settings", not "Melange > Melange").
function mel_setup_open_act($from = '')
{
    $cat = mel_catv_is_main($from);
    return array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => $cat ? "setup::$from" : 'setup',
            PluginOpenFolderActionData::caption => $cat ? '%tr%setup_menu' : '%tr%plugin_caption'));
}

// The item "Настройки Melange" of a side panel "Действия" (kit_panel.php) in language $lang: the settings screen.
/**
 * @param string $lang
 * @return MelKpItem
 */
function mel_setup_item($lang)
{
    return array('id' => 'setup', 'label' => mel_tr($lang, 'setup_melange'), 'icon' => 'k_icon_settings',
        'act' => mel_setup_open_act());
}

// The one grammar of the address of a settings screen: media_url $url -> its params, null - not one. "setup": none;
// "setup::<catalog>" (mel_setup_open_act): 'from', the main screen of the catalog under it, read again after a save; a
// main screen of the catalog: 'from' it and 'first' - the screen is that catalog itself (a first run: it shows the
// settings while no source is ready, mel_folder_view). By the address alone: a restart of php_server under the
// screen loses nothing.
/**
 * @param mixed $url
 * @return array<string, string>|null
 */
function mel_setup_params($url)
{
    if (!is_string($url))
        return null;
    if (mel_catv_is_main($url))
        return array('from' => $url, 'first' => '1');
    if ($url === 'setup')
        return array();
    $from = strpos($url, 'setup::') === 0 ? strval(substr($url, 7)) : '';
    return mel_catv_is_main($from) ? array('from' => $from) : null;
}

// play_action without a config: none made on the chosen server, or no link
// to the own one.
function mel_no_address($lang)
{
    $key = Mel::$settings['own'] ? 'err_no_manifest_own' : 'err_no_manifest';
    mel_log("error: $key -> " . (MEL_NO_ADDR_DIALOG ? 'dialog' : 'settings screen'));
    if (!MEL_NO_ADDR_DIALOG)
        return mel_setup_open_act();
    // The quick setup from a card: its dialog says what next, in the language of the card.
    return mel_dialog(mel_tr($lang, $key), array(), array(
        mel_tr($lang, 'setup_quick') => mel_close_and(mel_input('setup_quick',
            array('card' => '1', 'lang' => $lang === 'ru' ? 'ru' : 'en'), 0)),
        mel_tr($lang, 'setup_open') => mel_close_and(mel_setup_open_act()),
        mel_tr($lang, 'setup_close') => mel_close_and(null)));
}

// What keeps a source from being watched by, by its code st of mel_sources_state -> the keys of translations/ of its
// words: title and hint, the status of the screen when the source is the main one; chip, its mark in the list. null:
// a code with no words here ('ok', a new one).
/**
 * @param string $st
 * @return array{title: string, hint: string, chip: string}|null
 */
function mel_setup_st_keys($st)
{
    $t = array(
        'key' => array('title' => 'setup_need_key', 'hint' => 'setup_need_key_hint', 'chip' => 'setup_chip_key'),
        'conf' => array('title' => 'setup_no_conf', 'hint' => 'setup_no_conf_hint', 'chip' => 'setup_chip_conf'));
    return isset($t[$st]) ? $t[$st] : null;
}

// The description of the settings screen for MelKit::setup_screen in language $lang, of the state of the sources
// $state (mel_sources_state) and the block of the phone $phone (mel_setup_phone): the words, icons and marks by the
// codes are here, the kit knows none. Nothing read, written or logged (mel_setup_read does that).
// The status by the main source: ready - «Готово к просмотру»; not - what it lacks (mel_setup_st_keys: a key of
// Debrid, a config; a code with no words: «Не настроено» alone; Торренты (p2p) with no config while no source is
// ready: the quick setup below turns torrents on, so its line names that button, not the phone), and the source
// titles are watched by meanwhile, when there is one; no source at all - «Не настроено». The sources: three at most,
// the main one first, then «и ещё N»;
// under them, when the main one is ready (else the status says what is to do, one message), the note of the first one
// shown that lacks a key. The name of a source in a line of the status and in the note is cut to leave the rest of
// the text whole (MelKit::setup_named). The buttons, each with its key
// 'key' (what ENTER on it does: mel_setup_press) and no state (the focus: mel_setup_cur, mel_setup_defs): a ready
// source - open, «Открыть каталог», and relink, «Сменить ссылку»; none ready - quick, «Быстрая настройка: торренты»,
// alone.
/**
 * @param MelSourcesState $state
 * @param array<string, mixed> $phone
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_setup_desc($state, $phone, $lang)
{
    $list = $state['list'];
    $main = $state['order'] ? $list[$state['order'][0]] : null;
    $v = array('id' => MEL_SET, 'sub' => str_replace('{v}', MEL_VERSION, mel_tr($lang, 'setup_version')),
        'icon' => 'k_icon_triangle-alert', 'tone' => 'warn');
    if (!$main)
    {
        $v['title'] = mel_tr($lang, 'setup_none');
        $v['lines'] = array(mel_tr($lang, 'setup_none_hint'));
    }
    else if ($main['ready'])
    {
        $v['icon'] = 'k_icon_circle-check';
        $v['tone'] = 'ok';
        $v['title'] = mel_tr($lang, 'setup_ready');
    }
    else
    {
        $w = mel_setup_st_keys($main['st']);
        $v['title'] = mel_tr($lang, $w ? $w['title'] : 'setup_none');
        $v['lines'] = $w ? array(mel_tr($lang, $w['hint'])) : array();
        if ($main['st'] === 'conf' && $main['kind'] === 'p2p' && !$state['ready'])
            $v['lines'] = array(mel_tr($lang, 'setup_no_conf_quick'));
        if ($state['now'] >= 0)
            $v['lines'][] = MelKit::setup_named(mel_tr($lang, 'setup_via'), $list[$state['now']]['name'], 'line');
    }
    $v['sources'] = array();
    foreach (array_slice($state['order'], 0, 3) as $i)
    {
        $src = $list[$i];
        $w = mel_setup_st_keys($src['st']);
        $chips = $src['main'] ? array(array(mel_tr($lang, 'setup_chip_main'), 'ok')) : array();
        if ($w)
            $chips[] = array(mel_tr($lang, $w['chip']), 'warn');
        $v['sources'][] = array('icon' => mel_src_icon($src['kind']), 'name' => $src['name'], 'chips' => $chips);
        if (!isset($v['note']) && $main['ready'] && $src['st'] === 'key')
            $v['note'] = MelKit::setup_named(mel_tr($lang, 'setup_key_note'), $src['name'], 'note');
    }
    $v['sources_title'] = mel_tr($lang, 'setup_sources');
    $more = count($state['order']) - 3;
    if ($more > 0)
        $v['more'] = str_replace('{n}', (string) $more, mel_tr($lang, 'setup_more'));
    if ($state['ready'])
        $v['buttons'] = array(
            array('key' => 'open', 'label' => mel_tr($lang, 'ks_open_catalog'), 'icon' => 'k_icon_film'),
            array('key' => 'relink', 'label' => mel_tr($lang, 'setup_relink'), 'icon' => 'k_icon_refresh-cw'));
    else
        $v['buttons'] = array(array('key' => 'quick', 'label' => mel_tr($lang, 'setup_quick'), 'icon' => 'k_icon_zap',
            'caption' => mel_tr($lang, 'setup_quick_hint')));
    $v['phone'] = $phone;
    return $v;
}

// One line of the log of the screen of description $v by the state of the sources $state, $how drawn (', in place'):
// the number of the sources and the codes, never a name.
/**
 * @param MelSourcesState $state
 * @param array<string, mixed> $v
 * @param string $how
 * @return void
 */
function mel_setup_log($state, $v, $how = '')
{
    $main = $state['order'] ? $state['list'][$state['order'][0]] : null;
    mel_log("setup: screen$how, " . count($state['list']) . ' sources' . ($main ? ', the main one ' . $main['st'] : '') .
        ($state['ready'] ? ', ready' : ', none ready') . (isset($v['phone']['qr']) ? ', the code' : ', no code'));
}

// The description (mel_setup_desc) of the settings screen as it is now, in the language of the Dune: one read of the
// state of the sources (mel_sources_state of settings.json), the block of the phone made (mel_setup_phone; $why: the
// reason it has no code; $tok: the token of its link), logged.
/**
 * @param string|null $why
 * @param string|null $tok
 * @param-out string $why
 * @param-out string $tok
 * @return array<string, mixed>
 */
function mel_setup_read(&$why = null, &$tok = null)
{
    $lang = mel_catv_lang();
    $state = mel_sources_state(mel_settings_read_logged());
    $v = mel_setup_desc($state, mel_setup_phone($lang, $why, null, $tok), $lang);
    mel_setup_log($state, $v);
    return $v;
}

// The scale of the code of an address of $len bytes on the plate of the kit (MEL_K_SETUP_QR): the picture has no
// quiet zone, the plate is one, 4 modules a side at least. The address is 82-96 bytes: version 5 (37 modules, up to
// 84 bytes at level M), 6 (41, up to 106) or 7 (45, up to 122).
/**
 * @param int $len
 * @return int
 */
function mel_setup_qr_scale($len)
{
    $n = $len <= 84 ? 37 : ($len <= 106 ? 41 : 45);
    return (int) floor(MEL_K_SETUP_QR / ($n + 8));
}

// The block of the phone of the screen (MelKit::setup_screen 'phone') in $lang: the code of the address of the page
// (mel_setup_url, the token made when there is none) and the address; no code - the reason in its place (no data_dir,
// no IP, a file not written), no window of an error; $why: the key of that reason, '' with the code; $tok: the token of the link of the code, ''
// without one. $ip: the address
// of the Dune when the caller has asked it (null: asked here, an exec of ifconfig). One picture per address in
// tmp_dir, of its own group: the pictures of 0.71.0 ("qr_", a quiet zone in them) are not taken. Not for a tick or a
// key of a screen with the code on it (ifconfig, the files of tmp_dir): they take the block of the description shown.
/**
 * @param string $lang
 * @param string|null $why
 * @param string|null $ip
 * @param string|null $tok
 * @param-out string $why
 * @param-out string $tok
 * @return array<string, mixed>
 */
function mel_setup_phone($lang, &$why = null, $ip = null, &$tok = null)
{
    $ph = array('title' => mel_tr($lang, 'setup_ph_title'));
    $dir = mel_data_dir();
    $url = '';
    $qr = null;
    $tok = '';
    if ($dir === '' || !is_dir($dir))
        $why = 'err_setup_dir';
    else if (($ip = $ip !== null ? $ip : mel_setup_ip()) === '')
        $why = 'setup_no_ip';
    else if (($tok = mel_setup_token(false)) === '')
        $why = 'err_setup_write';
    else
    {
        $url = mel_setup_url($ip, $tok);
        $qr = mel_qr_file('sqr_', '', $url, mel_setup_qr_scale(strlen($url)), 0, -1, 'setup screen', 0);
        $why = $qr ? '' : 'err_setup_write';
    }
    if (!$qr)
    {
        $tok = '';
        mel_log("setup: screen: no code, $why");
        return $ph + array('reason' => mel_tr($lang, $why));
    }
    return $ph + array('sub' => mel_tr($lang, 'setup_ph_sub'), 'qr' => 'file://' . $qr[0], 'side' => $qr[1], 'url' => $url,
        'mark' => mel_tr($lang, 'setup_bookmark'));
}

// $url is the media_url of a settings screen (mel_setup_params).
/**
 * @param mixed $url
 * @return bool
 */
function mel_setup_is($url)
{
    return mel_setup_params($url) !== null;
}

// The button of key $key of description $v (mel_setup_desc): its index, -1 - it has none such (the buttons changed
// with the sources, a key of another screen). The one place the focus is told.
/**
 * @param array<string, mixed> $v
 * @param string $key
 * @return int
 */
function mel_setup_cur($v, $key)
{
    foreach ($v['buttons'] as $i => $b)
    {
        if ($b['key'] === $key)
            return $i;
    }
    return -1;
}

// sel_state $raw of the shell -> the key of the button in focus (the sel_state of the screen is that key alone: the
// sets of its buttons, open and relink or quick, share none); not one: ''.
/**
 * @param mixed $raw
 * @return string
 */
function mel_setup_sel_in($raw)
{
    return is_string($raw) && preg_match('/^[a-z]+\z/', $raw) ? $raw : '';
}

// The components of the screen of description $v with the focus on button $i (MelKit::setup_screen: the panels
// MEL_SET _bg, _col, _phone).
/**
 * @param array<string, mixed> $v
 * @param int $i
 * @return list<MelGcComp>
 */
function mel_setup_defs($v, $i)
{
    foreach ($v['buttons'] as $j => $b)
        $v['buttons'][$j]['state'] = $j === $i ? 'focus' : '';
    $k = MelKit::setup_screen($v);
    return $k['defs'];
}

// The record of the settings screen $url of description $v with the focus on button $i (MelOvlScreen, kit_ovl.php),
// of its view and of what opens over it alike: owner its media_url; its action map - UP and DOWN (setup_move), ENTER
// (setup_enter: "Please wait" of the shell at once when it is the quick setup, a request to the internet; that button
// is the only one of its state), the tick of its timer (setup_tick; its show_dialog_delay over any tick, as of a
// wait: no "Please wait" when it makes a code), each with u, its media_url (the gate of the overlay knows the keys and
// the tick of the screen by it), the keys Fav 2, Fav 1 and search mel_mlv_keys adds, no RETURN (the shell leaves the
// screen by it), no colour keys; its timer, off while an overlay is open; its sel_state, the key of the button in
// focus. The approved frames of the screen have no hint line: the record is its keys alone.
/**
 * @param string $url
 * @param array<string, mixed> $v
 * @param int $i
 * @return MelOvlScreen
 */
function mel_setup_scr($url, $v, $i)
{
    $k = array('u' => $url);
    $quick = mel_setup_cur($v, 'quick') >= 0;
    $map = array(
        GUI_EVENT_KEY_UP => mel_input('setup_move', $k + array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_input('setup_move', $k + array('d' => 'down')),
        GUI_EVENT_KEY_ENTER => mel_input('setup_enter', $k, $quick ? 0 : MEL_DELAY_INPUT),
        GUI_EVENT_TIMER => mel_input('setup_tick', $k, MEL_WAIT_DELAY));
    return array('owner' => $url, 'map' => $map + mel_mlv_key_acts($url),
        'timer' => array(GuiTimerDef::delay_ms => MEL_SETUP_TICK_MS), 'sel' => $v['buttons'][$i]['key']);
}

// The settings screen $url (mel_setup_is) with the focus of $sel_state of the shell (none, a fresh open, or a button
// it has no more: the first button): its description read now (mel_setup_read) and kept as the one shown, the overlay
// it had gone (mel_ovl_drop: the close would put back the map of the old view), the slot of the overlay last; its
// timer (mel_setup_tick).
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_setup_folder_view($url, $sel_state = null)
{
    // Before the read: a save in between is seen by the first tick.
    $sig = mel_settings_sig();
    $v = mel_setup_read($why, $tok);
    $i = max(0, mel_setup_cur($v, mel_setup_sel_in($sel_state)));
    MelSetup::$shown = array('url' => $url, 'v' => $v, 'sig' => $sig, 'wait' => 0, 'why' => $why, 'tok' => $tok);
    if (MelSetup::$gone === $url)
        MelSetup::$gone = '';
    unset(MelSetup::$under[$url]);
    mel_ovl_drop($url);
    $scr = mel_setup_scr($url, $v, $i);
    $defs = mel_setup_defs($v, $i);
    $defs[] = mel_ovl_slot();
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_gc_window_def($defs, ''),
            PluginGCompsFolderView::sel_state => $scr['sel'],
            PluginGCompsFolderView::actions => $scr['map'],
            PluginGCompsFolderView::timer => $scr['timer']));
}

// The controls of the own inputs of the settings screen (mel_setup_scr_in): the keys and the tick of its map,
// «Сменить» of its window «Сменить ссылку» and the OK of the window of its quick setup (after the close). Each
// carries u, the media_url of the screen.
/**
 * @return list<string>
 */
function mel_setup_own()
{
    return array('setup_move', 'setup_enter', 'setup_tick', 'setup_relink_do', 'setup_refresh');
}

// The record kept of the settings screen $url as it is shown (MelSetup::$shown), null: none of this screen
// (php_server restarted, another settings screen drawn since).
/**
 * @param string $url
 * @return MelSetupShown|null
 */
function mel_setup_shown($url)
{
    return MelSetup::$shown && MelSetup::$shown['url'] === $url ? MelSetup::$shown : null;
}

// The record (mel_setup_scr) of the settings screen whose own input $in of control $control is - the reply to it is
// shown over the screen itself (mel_scr_of, main.php): by the description kept and the sel_state of the shell; none
// kept - by the settings read now, with no block of the phone. null: not an own input (mel_setup_own: the quick setup
// of the window of a card), or its u is no settings screen.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelOvlScreen|null
 */
function mel_setup_scr_in($in, $control)
{
    $url = mel_catv_in($in, 'u');
    if (!in_array($control, mel_setup_own(), true) || !mel_setup_is($url))
        return null;
    $kept = mel_setup_shown($url);
    $v = $kept ? $kept['v'] : mel_setup_desc(mel_sources_state(mel_settings_read_logged()), array(), mel_catv_lang());
    return mel_setup_scr($url, $v, max(0, mel_setup_cur($v, mel_setup_sel_in(isset($in->parent_sel_state) ?
        $in->parent_sel_state : null))));
}

// The one way the settings screen $url changes in place: drawn as record $rec (MelSetup::$shown: its description v
// and sig, wait, why, tok), kept as the one shown from now. $raw: the sel_state of the shell, the button in
// focus on the screen; $to: the key of the button to focus (null: the one in focus; a button the description has not:
// the first one). Only what differs from the description kept as shown goes to the shell (mel_dlg_diff of the column
// and of the block of the phone: a block by its children); none kept of this screen, or its focus not known (no
// sel_state, a button the one kept has not) - both panels whole. The reply: change_gcomps with the sel_state; before
// it change_behaviour with the map and the timer of the screen when the map changes with the buttons (ENTER of the
// quick setup) or is not known to be the one of the shell, and always for $arm (a tick: the timer of the shell is
// one-shot); nothing to change and no $arm: null.
/**
 * @param string $url
 * @param MelSetupShown $rec
 * @param mixed $raw
 * @param string|null $to
 * @param bool $arm
 * @return MelAction|null
 */
function mel_setup_redraw($url, $rec, $raw, $to = null, $arm = false)
{
    $kept = mel_setup_shown($url);
    $key = mel_setup_sel_in($raw);
    $v = $rec['v'];
    $i = $kept ? mel_setup_cur($kept['v'], $key) : -1;
    $j = max(0, mel_setup_cur($v, $to !== null ? $to : $key));
    $old = $kept && $i >= 0 ? mel_setup_scr($url, $kept['v'], $i) : null;
    $was = $kept && $i >= 0 ? mel_setup_defs($kept['v'], $i) : array();
    $now = mel_setup_defs($v, $j);
    $ch = array_merge(mel_dlg_diff($was, $now, MEL_SET . '_col'), mel_dlg_diff($was, $now, MEL_SET . '_phone'));
    $rec['url'] = $url;
    MelSetup::$shown = $rec;
    $scr = mel_setup_scr($url, $v, $j);
    $post = $ch ? mel_ovl_change($ch, $scr['sel']) : null;
    if ($arm || !$old || $old['map'] !== $scr['map'])
        return mel_ovl_behaviour($scr['map'], $scr['timer'], $post);
    return $post;
}

// The settings screen $url brought to the state of the sources $state (mel_sources_state of the settings read after
// the signature $sig of settings.json was taken), all by that one state:
//   - a first run (the screen is the catalog itself) and a source is ready: the catalog in place of the screen;
//   - over a catalog and none is ready any more: that catalog shows the settings too, so both go for one such
//     screen, no settings over settings;
//     either way the screen is no more: not kept, its address remembered (MelSetup::$gone) - its keys and ticks sent
//     before get no reply;
//   - else in place (mel_setup_redraw; $raw, $arm: its), the block of the phone the one shown (none kept: made); the
//     description not the one shown: logged. The catalog under the screen is read again first: its rows may have
//     changed, and Back does not ask for it (the shell finds a screen by its exact media_url).
/**
 * @param string $url
 * @param mixed $raw
 * @param string $sig
 * @param MelSourcesState $state
 * @param bool $arm
 * @return MelAction|null
 */
function mel_setup_apply($url, $raw, $sig, $state, $arm = false)
{
    $p = mel_setup_params($url);
    $from = isset($p['from']) ? $p['from'] : '';
    $first = isset($p['first']);
    if ($from !== '' && $first === $state['ready'])
    {
        mel_log('setup: ' . ($first ? 'a source is ready, the catalog in place of the settings of a first run' :
            'no source is ready any more, one screen in place of the settings and the catalog under them'));
        mel_ovl_drop($url);
        if (mel_setup_shown($url))
            MelSetup::$shown = null;
        MelSetup::$gone = $url;
        return mel_replace_act(mel_catv_main_url(mel_catv_tab($from), substr(mel_rid(), 0, 8)), '%tr%plugin_caption',
            $first ? 1 : 2);
    }
    $kept = mel_setup_shown($url);
    $lang = mel_catv_lang();
    $why = $kept ? $kept['why'] : '';
    $tok = $kept ? $kept['tok'] : '';
    $v = mel_setup_desc($state, $kept ? $kept['v']['phone'] : mel_setup_phone($lang, $why, null, $tok), $lang);
    if (!$kept || $kept['v'] !== $v)
        mel_setup_log($state, $v, ' in place');
    $a = mel_setup_redraw($url, array('url' => $url, 'v' => $v, 'sig' => $sig, 'wait' => 0, 'why' => $why, 'tok' => $tok),
        $raw, null, $arm);
    if ($from === '' || $first)
        return $a;
    return array(
        GuiAction::handler_string_id => PLUGIN_INVALIDATE_FOLDERS_ACTION_ID,
        GuiAction::data => array(
            PluginInvalidateFoldersActionData::media_urls => array($from),
            PluginInvalidateFoldersActionData::post_action => $a,
            PluginInvalidateFoldersActionData::all_except => false));
}

// The settings screen $url brought to the settings as they are now (mel_setup_apply of one read): a key of a screen
// that is not the one kept, the quick setup done or not needed, a tick after a restart of php_server.
/**
 * @param string $url
 * @param mixed $raw
 * @param bool $arm
 * @return MelAction|null
 */
function mel_setup_now($url, $raw, $arm = false)
{
    $sig = mel_settings_sig();
    return mel_setup_apply($url, $raw, $sig, mel_sources_state(mel_settings_read_logged()), $arm);
}

// The timer of the settings screen $url of record $kept (MelSetup::$shown) again, then $post (null: nothing else): its
// map and its timer (the timer of the shell is one-shot), by the sel_state $raw of the shell.
/**
 * @param string $url
 * @param MelSetupShown $kept
 * @param mixed $raw
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_setup_arm($url, $kept, $raw, $post = null)
{
    $scr = mel_setup_scr($url, $kept['v'], max(0, mel_setup_cur($kept['v'], mel_setup_sel_in($raw))));
    return mel_ovl_behaviour($scr['map'], $scr['timer'], $post);
}

// A screen of Melange $url is asked of get_folder_view (mel_folder_view): the settings screen shown is under it from
// now (MelSetup::$under) - unless it is that screen itself, or the catalog under it (its from: read again by its own
// tick, mel_setup_apply, the settings still on top).
/**
 * @param string $url
 * @return void
 */
function mel_setup_view_asked($url)
{
    $kept = MelSetup::$shown;
    if (!$kept || $kept['url'] === $url || isset(MelSetup::$under[$kept['url']]))
        return;
    $p = mel_setup_params($kept['url']);
    if (isset($p['from']) && $p['from'] === $url)
        return;
    // The addresses of the screens left under: a few, the oldest out.
    if (count(MelSetup::$under) >= 8)
        array_shift(MelSetup::$under);
    MelSetup::$under[$kept['url']] = true;
}

// The tick of the timer of the settings screen $url ($raw: the sel_state of the shell), every MEL_SETUP_TICK_MS:
//   - none kept of this screen (php_server restarted, another settings screen drawn since): brought to the settings
//     as they are now, whole (mel_setup_now);
//   - settings.json as it was (its signature) and no wait over: the timer again, nothing written or logged. A
//     screen with no code for want of an address of the Dune asks ifconfig (only that one) - the network there: the
//     block of the phone with the code in place; one with the code reads web_token - not the token of its link
//     (tok of the record; "Change the link" of another settings screen over this one, an import of a backup on the
//     page: the link shown is dead): the block of the phone anew;
//   - a save, and the main source waits for its config (st conf: the page makes it by a second write, a=aio_sync):
//     the screen not touched, the wait starts anew. Not on a first run with a source ready (not the main one): the
//     catalog comes in place of the screen whatever the config, at once;
//   - a save else, or no config MEL_SETUP_WAIT_S after the last such save (the clock gone back: over too, never an
//     endless wait): the screen brought to that state (mel_setup_apply).
/**
 * @param string $url
 * @param mixed $raw
 * @return MelAction|null
 */
function mel_setup_tick($url, $raw)
{
    $kept = mel_setup_shown($url);
    if (!$kept)
    {
        mel_log('setup: a tick of a screen not the one kept, anew');
        return mel_setup_now($url, $raw, true);
    }
    $sig = mel_settings_sig();
    $late = $kept['wait'] > 0 && (time() - $kept['wait'] >= MEL_SETUP_WAIT_S || time() < $kept['wait']);
    if ($sig === $kept['sig'] && !$late)
    {
        $ip = $kept['why'] === 'setup_no_ip' ? mel_setup_ip() : null;
        if ($ip !== null && $ip !== '')
            mel_log('setup: the Dune has an address in the network, the code');
        else if ($kept['tok'] !== '' && $kept['tok'] !== mel_token_read())
            mel_log('setup: the link on the screen is not that of web_token, the code anew');
        else
            return mel_setup_arm($url, $kept, $raw);
        $kept['v']['phone'] = mel_setup_phone(mel_catv_lang(), $kept['why'], $ip, $kept['tok']);
        return mel_setup_redraw($url, $kept, $raw, null, true);
    }
    $state = mel_sources_state(mel_settings_read_logged());
    $main = $state['order'] ? $state['list'][$state['order'][0]] : null;
    $p = mel_setup_params($url);
    if ($sig !== $kept['sig'] && $main && $main['st'] === 'conf' && !(isset($p['first']) && $state['ready']))
    {
        mel_log('setup: settings.json changed, waiting for the config');
        $kept['sig'] = $sig;
        $kept['wait'] = time();
        MelSetup::$shown = $kept;
        return mel_setup_arm($url, $kept, $raw);
    }
    if ($sig === $kept['sig'])
        mel_log('setup: no config in ' . MEL_SETUP_WAIT_S . ' s');
    return mel_setup_apply($url, $raw, $sig, $state, true);
}

// ENTER on the button of key $key of the settings screen $url ($raw: the sel_state of the shell): open - over a
// catalog ("setup::<catalog>") back to it, as RETURN does (close_and_run), else (the icon, a card or "TV": none
// under the screen; a first run) the catalog opened, as the icon of Melange does; relink - the window that asks
// (mel_setup_relink); quick - the quick setup (mel_setup_quick), in this very input: the settings read again first -
// a source ready already (saved on the page, the screen not redrawn yet) - nothing added, the screen brought to them
// (mel_setup_apply).
/**
 * @param string $url
 * @param string $key
 * @param mixed $raw
 * @return MelAction|null
 */
function mel_setup_press($url, $key, $raw)
{
    $p = mel_setup_params($url);
    mel_log("setup: ENTER on $key");
    if ($key === 'open')
        return isset($p['from']) && !isset($p['first']) ? array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
            GuiAction::data => array(CloseAndRunActionData::post_action => null)) :
            mel_catv_open_act('catalog', '%tr%plugin_caption');
    if ($key === 'relink')
        return mel_setup_relink($url);
    if ($key !== 'quick')
        return null;
    $sig = mel_settings_sig();
    $state = mel_sources_state(mel_settings_read_logged());
    if ($state['ready'])
    {
        mel_log('setup: quick: a source is ready already, nothing added');
        return mel_setup_apply($url, $raw, $sig, $state);
    }
    return mel_setup_quick(array('u' => $url), $raw);
}

// setup_move ($d: up, down) and setup_enter of the settings screen $url, by the sel_state $raw of the shell. The
// button in focus is none of the description kept, or none is kept of this screen (php_server restarted, another
// settings screen drawn or the settings saved since): the screen brought to the settings as they are now
// (mel_setup_now), the key not done. A move: the focus to the next button, none past the first and the last - only
// the two buttons change (mel_setup_redraw); ENTER: mel_setup_press of the one in focus.
/**
 * @param string $url
 * @param string $control
 * @param mixed $raw
 * @param string $d
 * @return MelAction|null
 */
function mel_setup_key($url, $control, $raw, $d)
{
    $kept = mel_setup_shown($url);
    $key = mel_setup_sel_in($raw);
    $i = $kept ? mel_setup_cur($kept['v'], $key) : -1;
    if (!$kept || $i < 0)
    {
        mel_log('setup: a key of a screen not the one kept, anew');
        return mel_setup_now($url, $raw);
    }
    if ($control === 'setup_enter')
        return mel_setup_press($url, $key, $raw);
    $to = $i + ($d === 'up' ? -1 : ($d === 'down' ? 1 : 0));
    if ($to === $i || !isset($kept['v']['buttons'][$to]))
        return null;
    return mel_setup_redraw($url, $kept, $raw, $kept['v']['buttons'][$to]['key']);
}

// 32 hex of openssl or urandom; '' without them.
function mel_setup_rand_hex()
{
    $b = MEL_OPENSSL && function_exists('openssl_random_pseudo_bytes') ? (string) openssl_random_pseudo_bytes(16) : '';
    if (strlen($b) !== 16 && is_readable(MEL_URANDOM))
        $b = (string) file_get_contents(MEL_URANDOM, false, null, 0, 16);
    if (strlen($b) !== 16)
        return '';
    return bin2hex($b);
}

// The token of the page: the one in data_dir, read and not written (mel_token_read; a file of another uid is
// rewritten where the settings are read, mel_token_fix), a new one when there is none (or $renew). '' on failure.
function mel_setup_token($renew)
{
    if (mel_data_dir() === '')
        return '';
    $t = $renew ? '' : mel_token_read();
    if ($t !== '')
        return $t;
    $t = mel_setup_rand_hex();
    if ($t === '')
    {
        // A token of md5(uniqid) could be guessed from the LAN.
        mel_log('setup: no source of random bytes, no link');
        return '';
    }
    mel_log('setup: ' . ($renew ? 'new link' : 'first link'));
    return mel_write_file(mel_data_dir() . '/' . MEL_TOKEN_FILE, $t) ? $t : '';
}

// IP of the Dune for the phone, from ifconfig: eth0, else wlan0, else the
// first other interface but loopback and VPNs (tun*, ppp*, wg*). busybox lists
// interfaces by name, so on Wi-Fi a VPN tun0 comes before wlan0. Else the
// source address of a UDP socket (connect sends nothing; may be a VPN's too).
function mel_setup_ip()
{
    $o = array();
    exec('ifconfig 2>/dev/null', $o);
    $ips = array();
    $if = '';
    foreach ($o as $line)
    {
        // A block starts with the interface name at the line start.
        if (preg_match('/^([^\s:]+)/', $line, $m))
            $if = $m[1];
        if ($if !== '' && !isset($ips[$if]) &&
            preg_match('/inet addr: ?([0-9]{1,3}(?:\.[0-9]{1,3}){3})/', $line, $m) && strpos($m[1], '127.') !== 0)
            $ips[$if] = $m[1];
    }
    foreach (array('eth0', 'wlan0') as $if)
    {
        if (isset($ips[$if]))
            return $ips[$if];
    }
    foreach ($ips as $if => $ip)
    {
        if (!preg_match('/^(tun|ppp|wg)/', $if))
            return $ip;
    }
    $ip = '';
    if (function_exists('socket_create'))
    {
        hd_silence_warnings();
        $s = socket_create(AF_INET, SOCK_DGRAM, 0);
        if (is_resource($s))
        {
            if (!socket_connect($s, '8.8.8.8', 53) || !socket_getsockname($s, $ip))
                $ip = '';
            socket_close($s);
        }
        hd_restore_warnings();
    }
    return preg_match('/^[0-9]{1,3}(\.[0-9]{1,3}){3}$/', (string) $ip) && $ip !== '0.0.0.0' ? $ip : '';
}

// The address of the settings page with the token; the port of httpd only
// if it is not 80 (ATV: 11080).
function mel_setup_url($ip, $tok)
{
    $port = getenv('HD_HTTP_LOCAL_PORT');
    $host = is_string($port) && $port !== '80' && ctype_digit($port) ? "$ip:$port" : $ip;
    return "http://$host/cgi-bin/plugins/" . MEL_PLUGIN . "/settings?t=$tok";
}

// The quick setup failed by the reply $r of mel_conf_create (null: no
// template in the plugin) -> its error; the message of the server is shown,
// never logged.
/**
 * @param array{int, int, mixed}|null $r
 * @return array<string, mixed>
 */
function mel_quick_fail($r)
{
    if (!$r)
        return mel_error('err_quick_server', 'no template in the plugin');
    list($e, $code, $j) = $r;
    list($ec, $msg) = mel_conf_err($j);
    if ($ec !== '')
        mel_log("setup: quick: $ec");
    if ($e)
        return mel_error('err_quick_net', $e > 0 ? "curl $e" : '');
    if ($code === 429)
        return mel_error('err_quick_limit');
    if ($msg === '')
        return mel_error('err_quick_server', "HTTP $code");
    mel_log('error: err_quick_server (its message)');
    return mel_error('err_quick_server', $msg, false, false);
}

// The mode "Торренты" on the server of Melange, as the page saves it (the
// answer "Торренты" of "Где брать фильмы", the server of the list): the rest
// of $s as it is (aio_tpl_p2p, its default p2p_jacred; the Debrid keys,
// no_torrents - in this mode only kept).
/**
 * @param MelSettings $s
 * @return MelSettings
 */
function mel_quick_settings($s)
{
    $s['source'] = 'made';
    $s['aio_server'] = MEL_AIO_SERVER_MELANGE;
    $s['aio_mode'] = MEL_MODE_P2P;
    return $s;
}

// The profile of the quick setup in the settings $s (v2, spec §2.10): Торренты on the server of Melange - its index,
// -1 none.
/**
 * @param MelSettings $s
 * @return int
 */
function mel_quick_profile($s)
{
    foreach ($s['profiles'] as $i => $p)
    {
        if (isset($p['base']) && $p['base'] === MEL_AIO_SERVER_MELANGE && $p['mode'] === MEL_MODE_P2P)
            return $i;
    }
    return -1;
}

// The settings $s with the config $conf of the quick setup in its profile (mel_quick_profile; v2, spec §2.10): one
// without a config gets it; none - a new one at the end of those of releases, named by its kind
// (mel_profile_word, mel_profile_free_name), of the settings of mel_quick_settings (the template of P2P, the JacRed,
// the keys of the top). It is the main one when there is none or the main one is not ready. -> array(the settings,
// '') or array(null, the key of the error: src_full - the profiles full).
/**
 * @param MelSettings $s
 * @param MelConf $conf
 * @return array{0: MelSettings|null, 1: string}
 */
function mel_quick_put($s, $conf)
{
    $k = mel_quick_profile($s);
    if ($k >= 0 && !$s['profiles'][$k]['conf'])
        $s['profiles'][$k]['conf'] = $conf;
    if ($k < 0)
    {
        $q = mel_quick_settings($s);
        $p = mel_profile_ok(array('name' => mel_profile_free_name($s, mel_profile_word('p2p')),
            'base' => MEL_AIO_SERVER_MELANGE, 'mode' => MEL_MODE_P2P, 'tpl' => $q['aio_tpl_p2p'], 'jacred' => $s['jacred'],
            'jacred_own_url' => $s['jacred_own_url'], 'jacred_own_key' => $s['jacred_own_key'], 'conf' => $conf), $s);
        if (!$p || count($s['profiles']) >= MEL_PROFILES_MAX)
            return array(null, 'src_full');
        $p['id'] = mel_profile_new_id($s, $p['name']);
        list($s, $k) = mel_profile_add($s, $p);
    }
    $m = mel_profile_main($s);
    if ($m < 0 || !mel_profile_ready($s['profiles'][$m]))
        $s['src_main'] = $s['profiles'][$k]['id'];
    return array($s, '');
}

// "Quick setup: torrents" (0.51.0) of the settings screen ($p['u']: its media_url;
// $raw: the sel_state of the shell) and of the window "No config" of play_action ($p['card'],
// $p['lang']: the language of the card). TorrServer is asked first
// (mel_ts_alive): none is no stop, the catalog and search work without it -
// said after (TorrServe Silo there: said so). The config of its profile (mel_quick_profile; none - the one of
// the cell of the server of Melange in P2P no other profile has; none - made by
// mel_conf_create with the settings of mel_quick_settings). settings.json is
// written only after it, read again just before (as the page), the profile in
// it (mel_quick_put); a failure, a file not read too, writes nothing. Then
// mel_quick_done. On the settings screen a source ready in the settings read again (saved on the page while the
// server answered) - nothing written, the screen brought to them, as before the request (mel_setup_press); the
// window of a card adds its profile all the same.
/**
 * @param array<string, string> $p
 * @param mixed $raw
 * @return array<string, mixed>|null
 */
function mel_setup_quick($p, $raw = null)
{
    $dir = mel_data_dir();
    if ($dir === '' || !is_dir($dir))
        return mel_error('err_setup_dir');
    // A file there not read (mel_settings_load logged why): not overwritten with the defaults.
    $s = mel_settings_read($dir, $why);
    if ($why !== '')
        return mel_error('err_quick_read');
    $ts = mel_ts_alive($silo);
    $k = mel_quick_profile($s);
    $conf = $k >= 0 ? $s['profiles'][$k]['conf'] : null;
    $cell = mel_settings_conf(mel_quick_settings($s));
    if (!$conf && $cell && !mel_profile_held($s, $cell))
        $conf = $cell;
    $made = !$conf;
    if ($conf)
        mel_log('setup: quick: a config of P2P there, no request');
    else
    {
        if ($k < 0 && count($s['profiles']) >= MEL_PROFILES_MAX)
        {
            mel_log('setup: quick: the profiles full, no request');
            return mel_error('src_full');
        }
        $pass = substr(mel_setup_rand_hex(), 0, 24);
        if ($pass === '')
        {
            mel_log('setup: quick: no source of random bytes');
            return mel_error('err_setup_write');
        }
        $t = microtime(true);
        list($conf, $r) = mel_conf_create(mel_quick_settings($s), null, $pass, 'mel_user_req');
        mel_log(sprintf('setup: quick: create: %s%s, %.2f s', !$r ? 'no template' : ($r[0] ? "curl $r[0]" : "HTTP $r[1]"),
            $conf ? ', made' : '', microtime(true) - $t));
        if (!$conf)
            return mel_quick_fail($r);
    }
    // Read again: the page may have saved while the server answered; a file
    // not read then is not overwritten with the defaults either.
    $s = mel_settings_read($dir, $why);
    if ($why !== '')
    {
        mel_log("setup: quick: settings.json $why, not written");
        return mel_error('err_quick_read');
    }
    $state = mel_sources_state($s);
    if (!isset($p['card']) && $state['ready'])
    {
        mel_log('setup: quick: a source is ready by now, nothing written');
        return mel_setup_now(isset($p['u']) ? $p['u'] : '', $raw);
    }
    list($s, $err) = mel_quick_put($s, $conf);
    if (!$s)
    {
        mel_log('setup: quick: the profiles full, not written');
        return mel_error($err);
    }
    if (!mel_settings_write($s))
    {
        mel_log('setup: quick: settings.json not written');
        return mel_error('err_quick_write');
    }
    // Made by the template now: no migration to run.
    if ($made && !mel_mig_mark($conf['uuid'], $s))
        mel_log('setup: quick: the migration mark not written');
    $k = mel_quick_profile($s);
    mel_log('setup: quick: saved' . ($ts ? '' : ', TorrServer does not answer') . ', profile ' .
        mel_profile_tag($k, $s['profiles'][$k]) . ($s['profiles'][$k]['id'] === $s['src_main'] ? ', the main one' : ''));
    // The screen of the catalog under it is read by this operation too.
    mel_settings_load();
    return mel_quick_done($p, $ts, $silo, $raw);
}

// What the quick setup ($p, $raw of mel_setup_quick) shows when done; $ts:
// TorrServer answered; $silo: TorrServe Silo did (its text, ts_err_silo, in
// place of quick_no_ts). The window of a card: set up, play again (TorrServe
// first, if none). The settings screen: brought to the new settings at once (mel_setup_now: in place, on a first
// run the catalog); no TorrServer - a dialog first, in the language of the Dune, that after its close (setup_refresh).
/**
 * @param array<string, string> $p
 * @param bool $ts
 * @param bool $silo
 * @param mixed $raw
 * @return array<string, mixed>|null
 */
function mel_quick_done($p, $ts, $silo, $raw = null)
{
    $card = isset($p['card']);
    $lang = $card && isset($p['lang']) ? $p['lang'] : mel_catv_lang();
    $lines = $ts ? array() : mel_dialog_lines(mel_tr($lang, $silo ? 'ts_err_silo' : 'quick_no_ts'));
    if ($card)
        return mel_dialog(mel_tr($lang, 'quick_done'), array_merge($lines, mel_dialog_lines(mel_tr($lang, 'quick_again'))),
            array('OK' => mel_close_and(null)));
    $url = isset($p['u']) ? $p['u'] : '';
    if ($ts)
        return mel_setup_now($url, $raw);
    // OK or Back of the dialog of ours over the settings screen (mel_dlg_of: set up, with a warning): the screen
    // brought to the new settings after its close. The window of the shell (the dialog of ours not opened): its OK
    // the same, after its Back the next tick of the screen does it.
    $title = mel_tr($lang, 'quick_done');
    $after = mel_input('setup_refresh', array('u' => $url));
    return mel_msg_say(mel_dialog($title, $lines, array('OK' => mel_close_and($after))), $title,
        mel_tr($lang, $silo ? 'ts_err_silo' : 'quick_no_ts'), 'OK', 'warn', $after);
}

// «Сменить ссылку» of the settings screen $url asks first, in the language of the Dune: the old bookmarks stop
// working; «Сменить» (in focus, as in the window of the shell before) - then setup_relink_do; «Отмена» and RETURN
// only close.
/**
 * @param string $url
 * @return MelAction
 */
function mel_setup_relink($url)
{
    $lang = mel_catv_lang();
    return mel_ask(mel_tr($lang, 'setup_relink'), array(mel_tr($lang, 'setup_relink_warn')), 'k_icon_triangle-alert', 'warn',
        array(mel_btn(mel_tr($lang, 'setup_relink_ok'), 'k_icon_refresh-cw', mel_input('setup_relink_do', array('u' => $url))),
        mel_btn(mel_tr($lang, 'setup_cancel'), 'k_icon_x')));
}

// «Сменить» of that window on the settings screen $url (sel_state $raw of the shell, null none): a new token (the old
// link works no more), then the block of the phone anew in place - the code and the address of the new link
// (mel_setup_redraw; none kept of this screen: the screen whole, by the settings read now). No data_dir, no address
// of the Dune in the network (a link nobody could read from the screen), the token not written: the error, nothing
// changed.
/**
 * @param string $url
 * @param mixed $raw
 * @return MelAction|null
 */
function mel_setup_relink_do($url, $raw)
{
    $dir = mel_data_dir();
    if ($dir === '' || !is_dir($dir))
        return mel_error('err_setup_dir');
    $ip = mel_setup_ip();
    if ($ip === '')
        return mel_error('setup_no_ip');
    if (mel_setup_token(true) === '')
        return mel_error('err_setup_write');
    $kept = mel_setup_shown($url);
    if (!$kept)
        return mel_setup_now($url, $raw);
    $kept['v']['phone'] = mel_setup_phone(mel_catv_lang(), $kept['why'], $ip, $kept['tok']);
    return mel_setup_redraw($url, $kept, $raw);
}

// handle_user_input of the settings: -> action or null.
function mel_setup_input($in, $control)
{
    if ($control === 'setup')
    {
        // The "Settings" item of the popup menu of the Applications icon.
        mel_log('setup: from the popup menu');
        return mel_setup_open_act();
    }
    if (in_array($control, mel_setup_own(), true))
    {
        $u = mel_catv_in($in, 'u');
        if (!mel_setup_is($u))
            return null;
        // Sent before the screen was replaced by the catalog, or before the map of its overlay was applied (the
        // gate of the overlay stops the keys and the tick of its map; here the inputs that come after a window too:
        // setup_relink_do, setup_refresh sent twice).
        if ($u === MelSetup::$gone || mel_ovl_open_on($u))
        {
            mel_log("setup: $control of a screen " . ($u === MelSetup::$gone ? 'replaced by the catalog' :
                'under its overlay') . ', none');
            return null;
        }
        $raw = isset($in->parent_sel_state) ? $in->parent_sel_state : null;
        $under = isset(MelSetup::$under[$u]);
        if ($control === 'setup_tick')
        {
            // A tick: the screen is on top (the shell sends none to a folder under another).
            unset(MelSetup::$under[$u]);
            return mel_setup_tick($u, $raw);
        }
        if ($control === 'setup_relink_do')
            return mel_setup_relink_do($u, $raw);
        // The OK of the window of the quick setup done, after its close.
        if ($control === 'setup_refresh')
            return mel_setup_now($u, $raw);
        // A key: the screen is on top (Back to it asks no view of it).
        unset(MelSetup::$under[$u]);
        $a = mel_setup_key($u, $control, $raw, mel_catv_in($in, 'd'));
        $kept = mel_setup_shown($u);
        // It was under another screen and has not ticked since: its timer again before the reply. Not for the screen
        // replaced by the catalog, nor for a window (Mel::$dlg: the dialog of ours over the screen, its close puts the
        // timer back).
        if (!$under || !$kept || (Mel::$dlg && $a === Mel::$dlg['shell']))
            return $a;
        return mel_setup_arm($u, $kept, $raw, $a);
    }
    // The quick setup from the window of a card: that, and its language.
    if ($control === 'setup_quick' && mel_catv_in($in, 'card') === '1')
        return mel_setup_quick(array('card' => '1') + (in_array(mel_catv_in($in, 'lang'), array('ru', 'en'), true) ?
            array('lang' => mel_catv_in($in, 'lang')) : array()));
    return null;
}
