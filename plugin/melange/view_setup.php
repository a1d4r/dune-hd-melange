<?php
// Settings screen (media_url "setup", GComps by MelKit::setup_screen: the state of the
// sources, its buttons one under another and a QR with the address of the settings page, cgi/settings.php). The page
// writes data_dir/settings.json, the plugin reads it. The one write of the plugin: "Quick setup: torrents"
// (0.51.0, mel_setup_quick), as the page saves "Торренты". The token of the
// page is permanent (a bookmark keeps working): data_dir/web_token, written
// here (new on "Change the link") and by the import of a backup on the page
// (its token back, 0.51.0); read anew at each QR, never kept in memory.
// Neither the token nor the page address goes to the log. Reads Mel::$settings.
//
// The keys of the screen (mel_setup_scr; RETURN is the shell's): UP and DOWN move the focus among the buttons
// (setup_move), ENTER presses the one in focus (setup_enter, mel_setup_press). The focus is the key of its button
// (open, relink, quick) in the sel_state of the screen with the keys of the buttons shown (mel_setup_sel): the buttons
// change with the state of the sources. The screen has an overlay (kit_ovl.php; its owner is its media_url, the
// param u of every input of its own, mel_setup_own): its errors and messages are the dialogs of ours over it
// (mel_dlg_of, main.php), «Сменить ссылку» asks in one (mel_ask) and then changes the code and the address in place.

// The config of AIOStreams the quick setup makes (mel_conf_create; its request:
// mel_user_req of main.php): shared with the settings page. Plain PHP, no firmware API.
require_once dirname(__FILE__) . '/cgi/aio_conf.php';

// The prefix of the ids of the screen: its panels MEL_SET . '_col' and MEL_SET . '_phone' change in place.
define('MEL_SET', 'set');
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
    // ino:mtime:size of settings.json the timer of the screen compares (mel_setup_tick); null: none yet (or
    // php_server restarted).
    public static $sig = null;
    // time() of a save after which the page makes the config; 0: not waiting.
    public static $wait = 0;
    // The settings screen drawn last: url, its media_url; v, its description (mel_setup_desc) as drawn - a key of
    // the screen reads no file for it; key, the key of the button in focus for an input with no sel_state of the
    // shell. null: none drawn (a php_server restart). Memory of php_server only.
    /** @var array{url: string, v: array<string, mixed>, key: string}|null */
    public static $shown = null;
}

// The settings screen; $from: the screen of the catalog it is opened over,
// "setup::<from>", so a save reads that one again (mel_setup_refresh), and its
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

// Params of the settings screen $url, by its address alone (a restart
// of php_server under it): 'from' - the screen of the catalog to read again
// after a save; 'first' - the screen is that catalog itself (a first run).
function mel_setup_params($url)
{
    if (mel_catv_is_main($url))
        return array('from' => $url, 'first' => '1');
    $p = explode(':', $url, 3);
    return isset($p[2]) && mel_catv_is_main($p[2]) ? array('from' => $p[2]) : array();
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
// Debrid, a config; a code with no words: «Не настроено» alone), and the source titles are watched by meanwhile, when
// there is one; no source at all - «Не настроено». The sources: three at most, the main one first, then «и ещё N»;
// under them the note of the first one shown, not the main one, that lacks a key. The buttons, each with its key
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
        if ($state['now'] >= 0)
            $v['lines'][] = str_replace('{name}', $list[$state['now']]['name'], mel_tr($lang, 'setup_via'));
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
        if (!isset($v['note']) && !$src['main'] && $src['st'] === 'key')
            $v['note'] = str_replace('{name}', $src['name'], mel_tr($lang, 'setup_key_note'));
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

// The description (mel_setup_desc) of the settings screen as it is now, in the language of the Dune: one read of the
// state of the sources (mel_sources_state of settings.json), the block of the phone made (mel_setup_phone), logged.
/**
 * @return array<string, mixed>
 */
function mel_setup_read()
{
    $lang = mel_catv_lang();
    $state = mel_sources_state(mel_settings_read_logged());
    $v = mel_setup_desc($state, mel_setup_phone($lang), $lang);
    $main = $state['order'] ? $state['list'][$state['order'][0]] : null;
    mel_log('setup: screen, ' . count($state['list']) . ' sources' . ($main ? ', the main one ' . $main['st'] : '') .
        ($state['ready'] ? ', ready' : ', none ready') . (isset($v['phone']['qr']) ? ', the code' : ', no code'));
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
// no IP, a file not written), no window of an error. One picture per address in tmp_dir, of its own group: the
// pictures of 0.71.0 ("qr_", a quiet zone in them) are not taken.
/**
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_setup_phone($lang)
{
    $ph = array('title' => mel_tr($lang, 'setup_ph_title'));
    $dir = mel_data_dir();
    $url = '';
    $qr = null;
    if ($dir === '' || !is_dir($dir))
        $why = 'err_setup_dir';
    else if (($ip = mel_setup_ip()) === '')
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
        mel_log("setup: screen: no code, $why");
        return $ph + array('reason' => mel_tr($lang, $why));
    }
    return $ph + array('sub' => mel_tr($lang, 'setup_ph_sub'), 'qr' => 'file://' . $qr[0], 'side' => $qr[1], 'url' => $url,
        'mark' => mel_tr($lang, 'setup_bookmark'));
}

// $url is the media_url of a settings screen: "setup", "setup:<n>", "setup:<n>:<catalog>", or a main screen of the
// catalog (it shows the settings with no ready source).
/**
 * @param string $url
 * @return bool
 */
function mel_setup_is($url)
{
    return $url === 'setup' || strpos($url, 'setup:') === 0 || mel_catv_is_main($url);
}

// The button of description $v (mel_setup_desc) in focus by key $key: its index; no such button (none yet, the
// buttons changed) - the first one. The one place the focus is told: the view, a move and ENTER take it from here.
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
    return 0;
}

// The keys of the buttons of description $v, in order: "open,relink".
/**
 * @param array<string, mixed> $v
 * @return string
 */
function mel_setup_set($v)
{
    $keys = array();
    foreach ($v['buttons'] as $b)
        $keys[] = $b['key'];
    return implode(',', $keys);
}

// The sel_state of the screen of description $v with the focus on button $i: "<its key>|<the keys of the buttons>".
/**
 * @param array<string, mixed> $v
 * @param int $i
 * @return string
 */
function mel_setup_sel($v, $i)
{
    return $v['buttons'][$i]['key'] . '|' . mel_setup_set($v);
}

// sel_state $raw of the shell -> array(the key of the button in focus, the keys of the buttons shown); not one of
// mel_setup_sel: null.
/**
 * @param mixed $raw
 * @return array{string, string}|null
 */
function mel_setup_sel_in($raw)
{
    if (!is_string($raw) || !preg_match('/^([a-z]+)\|([a-z,]+)$/', $raw, $m))
        return null;
    return array($m[1], $m[2]);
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
// is the only one of its state), the keys Fav 2, Fav 1 and search mel_mlv_keys adds, no RETURN (the shell leaves the
// screen by it), no colour keys; no timer; its sel_state (mel_setup_sel). The approved frames of the screen have no
// hint line: the record is its keys alone.
/**
 * @param string $url
 * @param array<string, mixed> $v
 * @param int $i
 * @return MelOvlScreen
 */
function mel_setup_scr($url, $v, $i)
{
    $k = array('u' => $url);
    $quick = strpos(',' . mel_setup_set($v) . ',', ',quick,') !== false;
    $map = array(
        GUI_EVENT_KEY_UP => mel_input('setup_move', $k + array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_input('setup_move', $k + array('d' => 'down')),
        GUI_EVENT_KEY_ENTER => mel_input('setup_enter', $k, $quick ? 0 : MEL_DELAY_INPUT));
    return array('owner' => $url, 'map' => $map + mel_mlv_key_acts($url), 'timer' => null, 'sel' => mel_setup_sel($v, $i));
}

// The settings screen $url (mel_setup_is) with the focus of $sel_state of the shell (none, a fresh open: the first
// button): its description read now (mel_setup_read) and kept as the one shown, the overlay it had gone (mel_ovl_drop:
// the close would put back the map of the old view), the slot of the overlay last.
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_setup_folder_view($url, $sel_state = null)
{
    $v = mel_setup_read();
    $sel = mel_setup_sel_in($sel_state);
    $i = mel_setup_cur($v, $sel ? $sel[0] : '');
    MelSetup::$shown = array('url' => $url, 'v' => $v, 'key' => $v['buttons'][$i]['key']);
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
            PluginGCompsFolderView::window_def => array(
                GCompWindowDef::background_color => 'rgb(0,0,0)',
                GCompWindowDef::background_url => null,
                GCompWindowDef::async_loading_background => true,
                GCompWindowDef::comp_defs => $defs,
                GCompWindowDef::ui_state => null,
                GCompWindowDef::not_loaded_background_url => null,
                GCompWindowDef::playback_bg_alpha => -1,
                GCompWindowDef::background_fit_def => array(
                    ImageFitDef::base_halign_ratio => 0.5,
                    ImageFitDef::base_valign_ratio => 0.5),
                GCompWindowDef::small_state_text => null,
                GCompWindowDef::opaque_background => false),
            PluginGCompsFolderView::sel_state => $scr['sel'],
            PluginGCompsFolderView::actions => $scr['map'],
            PluginGCompsFolderView::timer => null));
}

// The controls of the own inputs of the settings screen (mel_setup_scr_in): the keys of its map and «Сменить» of its
// window «Сменить ссылку» (after the close). Each carries u, the media_url of the screen.
/**
 * @return list<string>
 */
function mel_setup_own()
{
    return array('setup_move', 'setup_enter', 'setup_relink_do');
}

// The settings screen $url as it is shown, for an input of its own with sel_state $raw of the shell (null none) ->
// array(its description, the index of the button in focus, the keys of the buttons shown or null: not known). The
// description: the one kept of its view (MelSetup::$shown); none of this screen (php_server restarted, another
// settings screen drawn since) - by the settings read now, with no block of the phone, not kept. The focus: of $raw,
// else the one kept, else the first button.
/**
 * @param string $url
 * @param mixed $raw
 * @return array{array<string, mixed>, int, string|null}
 */
function mel_setup_at($url, $raw)
{
    $kept = MelSetup::$shown && MelSetup::$shown['url'] === $url ? MelSetup::$shown : null;
    $v = $kept ? $kept['v'] : mel_setup_desc(mel_sources_state(mel_settings_read_logged()), array(), mel_catv_lang());
    $sel = mel_setup_sel_in($raw);
    $key = $sel ? $sel[0] : ($kept ? $kept['key'] : '');
    return array($v, mel_setup_cur($v, $key), $sel ? $sel[1] : null);
}

// The record (mel_setup_scr) of the settings screen whose own input $in of control $control is - the reply to it is
// shown over the screen itself (mel_scr_of, main.php). null: not an own input (mel_setup_own: the timer, setup_refresh,
// the quick setup of the window of a card), or its u is no settings screen.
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
    list($v, $i) = mel_setup_at($url, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    return mel_setup_scr($url, $v, $i);
}

// ENTER on the button of key $key of the settings screen $url: open - over a catalog ("setup::<catalog>") back to it,
// as RETURN does (close_and_run), else (the icon, a card or "TV": none under the screen; a first run) the catalog
// opened, as the icon of Melange does; relink - the window that asks (mel_setup_relink); quick - the quick setup
// (mel_setup_quick), in this very input.
/**
 * @param string $url
 * @param string $key
 * @return MelAction|null
 */
function mel_setup_press($url, $key)
{
    $p = mel_setup_params($url);
    mel_log("setup: ENTER on $key");
    if ($key === 'open')
        return isset($p['from']) && !isset($p['first']) ? array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
            GuiAction::data => array(CloseAndRunActionData::post_action => null)) :
            mel_catv_open_act('catalog', '%tr%plugin_caption');
    if ($key === 'relink')
        return mel_setup_relink($url);
    return $key === 'quick' ? mel_setup_quick($p) : null;
}

// setup_move ($in->d: up, down) and setup_enter of the settings screen $url, by the sel_state of the shell
// (mel_setup_at). The buttons on the screen not those of the description (php_server restarted and the settings saved
// since the screen was drawn): the column anew with its map, the key not done. A move: the focus to the next button,
// none past the first and the last - only the two buttons change (mel_dlg_diff of the column); ENTER: mel_setup_press
// of the one in focus.
/**
 * @param string $url
 * @param string $control
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_setup_key($url, $control, $in)
{
    list($v, $i, $set) = mel_setup_at($url, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    if ($set !== null && $set !== mel_setup_set($v))
    {
        mel_log('setup: the buttons of the screen are not those of now, the column anew');
        $scr = mel_setup_scr($url, $v, $i);
        return mel_ovl_behaviour($scr['map'], $scr['timer'], mel_ovl_change(mel_dlg_diff(array(), mel_setup_defs($v, $i),
            MEL_SET . '_col'), $scr['sel']));
    }
    if ($control === 'setup_enter')
        return mel_setup_press($url, $v['buttons'][$i]['key']);
    $d = mel_catv_in($in, 'd');
    $to = $i + ($d === 'up' ? -1 : ($d === 'down' ? 1 : 0));
    if ($to === $i || !isset($v['buttons'][$to]))
        return null;
    if (MelSetup::$shown && MelSetup::$shown['url'] === $url)
        MelSetup::$shown['key'] = $v['buttons'][$to]['key'];
    return mel_ovl_change(mel_dlg_diff(mel_setup_defs($v, $i), mel_setup_defs($v, $to), MEL_SET . '_col'),
        mel_setup_sel($v, $to));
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

// The token of the page: the one in data_dir (mel_token_rewrite), a new one
// when there is none (or $renew). '' on failure.
function mel_setup_token($renew)
{
    if (mel_data_dir() === '')
        return '';
    $t = $renew ? '' : mel_token_rewrite();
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

// $p: mel_setup_params of the screen, on to setup_refresh.
function mel_setup_timer_acts($p)
{
    return array(GUI_EVENT_TIMER => mel_input('setup_tick', $p));
}

function mel_setup_timer()
{
    return array(GuiTimerDef::delay_ms => MEL_SETUP_TICK_MS);
}

// After a save the page makes the config of the chosen server in a second
// write (cgi/settings.php mel_cgi_aio_sync): the main profile (v2) a config of
// Melange (Debrid, Торренты) with none of its own yet, P2P or a Debrid key of it.
function mel_setup_config_due()
{
    $s = mel_settings_read_logged();
    $m = mel_profile_main($s);
    $p = $m >= 0 ? $s['profiles'][$m] : null;
    return $p && isset($p['base']) && !$p['conf'] && ($p['mode'] === MEL_MODE_P2P || $p['rd_key'] !== '' || $p['tb_key'] !== '');
}

// The tick of the timer of the dialog of the code of 0.71.0 (the dialog is gone; the timer of the screen is to send
// it): a new settings.json closes it and redraws the
// screen; a save before the config is made - at the write with the config or
// MEL_SETUP_WAIT_S after the last such save (the config failed).
function mel_setup_tick($p)
{
    $sig = mel_settings_sig();
    // The clock gone back: over too, never an endless wait.
    $late = MelSetup::$wait > 0 && (time() - MelSetup::$wait >= MEL_SETUP_WAIT_S || time() < MelSetup::$wait);
    if (MelSetup::$sig === null)
    {
        MelSetup::$sig = $sig;
        MelSetup::$wait = 0;
    }
    else if ($sig !== MelSetup::$sig && mel_setup_config_due())
    {
        MelSetup::$sig = $sig;
        MelSetup::$wait = time();
        mel_log('setup: settings.json changed, waiting for the config');
    }
    else if ($sig !== MelSetup::$sig || $late)
    {
        mel_log('setup: ' . ($sig !== MelSetup::$sig ? 'settings.json changed' : 'no config in ' . MEL_SETUP_WAIT_S . ' s') .
            ', dialog closed');
        MelSetup::$sig = null;
        MelSetup::$wait = 0;
        // reset_controls right in close_dialog_and_run is run by the shell but
        // does not redraw the screen (device, 0.14.0): our own input after
        // the dialog, which replaces the screen (mel_setup_refresh).
        return mel_close_and(mel_input('setup_refresh', $p));
    }
    return array(
        GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID,
        GuiAction::data => array(
            ChangeBehaviourActionData::actions => mel_setup_timer_acts($p),
            ChangeBehaviourActionData::timer => mel_setup_timer()));
}

// The settings screen replaced by a fresh one; $p of mel_setup_params. The catalog under
// it ($p['from']) is read again: its rows may have changed, and Back does not ask for it
// (the shell finds a screen by its exact media_url). A first run: the catalog itself, the
// settings until a source is ready (v2: Lampac too); none any more: the catalog under them shows the
// settings too, so both go for one such screen, no settings over settings.
function mel_setup_refresh($p)
{
    mel_log('setup: screen redrawn');
    $id = substr(mel_rid(), 0, 8);
    $from = isset($p['from']) && mel_catv_is_main($p['from']) ? $p['from'] : '';
    if ($from === '')
        return mel_replace_act("setup:$id", '%tr%plugin_caption');
    if (isset($p['first']) || !Mel::$settings['ready'])
        return mel_replace_act(mel_catv_main_url(mel_catv_tab($from), $id), '%tr%plugin_caption', isset($p['first']) ? 1 : 2);
    return array(
        GuiAction::handler_string_id => PLUGIN_INVALIDATE_FOLDERS_ACTION_ID,
        GuiAction::data => array(
            PluginInvalidateFoldersActionData::media_urls => array($from),
            PluginInvalidateFoldersActionData::post_action => mel_replace_act("setup:$id:$from", '%tr%setup_menu'),
            PluginInvalidateFoldersActionData::all_except => false));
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

// "Quick setup: torrents" (0.51.0) of the settings screen ($p of
// mel_setup_params) and of the window "No config" of play_action ($p['card'],
// $p['lang']: the language of the card). TorrServer is asked first
// (mel_ts_alive): none is no stop, the catalog and search work without it -
// said after (TorrServe Silo there: said so). The config of its profile (mel_quick_profile; none - the one of
// the cell of the server of Melange in P2P no other profile has; none - made by
// mel_conf_create with the settings of mel_quick_settings). settings.json is
// written only after it, read again just before (as the page), the profile in
// it (mel_quick_put); a failure, a file not read too, writes nothing. Then
// mel_quick_done.
/**
 * @param array<string, string> $p
 * @return array<string, mixed>
 */
function mel_setup_quick($p)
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
    return mel_quick_done($p, $ts, $silo);
}

// What the quick setup ($p of mel_setup_quick) shows when done; $ts:
// TorrServer answered; $silo: TorrServe Silo did (its text, ts_err_silo, in
// place of quick_no_ts). The window of a card: set up, play again (TorrServe
// first, if none). The settings screen: replaced at once (mel_setup_refresh);
// no TorrServer - a dialog first, in the language of the Dune.
/**
 * @param array<string, string> $p
 * @param bool $ts
 * @param bool $silo
 * @return array<string, mixed>
 */
function mel_quick_done($p, $ts, $silo)
{
    $card = isset($p['card']);
    $lang = $card && isset($p['lang']) ? $p['lang'] : mel_catv_lang();
    $lines = $ts ? array() : mel_dialog_lines(mel_tr($lang, $silo ? 'ts_err_silo' : 'quick_no_ts'));
    if ($card)
        return mel_dialog(mel_tr($lang, 'quick_done'), array_merge($lines, mel_dialog_lines(mel_tr($lang, 'quick_again'))),
            array('OK' => mel_close_and(null)));
    if ($ts)
        return mel_setup_refresh($p);
    // OK or Back: the screen replaced after the dialog. Over the settings screen the dialog of ours (mel_dlg_of: set
    // up, with a warning), the same after its close; else the window of the shell, its Back caught.
    $title = mel_tr($lang, 'quick_done');
    $after = mel_input('setup_refresh', $p);
    $a = mel_dialog($title, $lines, array('OK' => mel_close_and($after)));
    $a[GuiAction::data][ShowDialogActionData::close_by_return] = false;
    $a[GuiAction::data][ShowDialogActionData::actions] = array(GUI_EVENT_KEY_RETURN => mel_input('setup_quick_ok', $p));
    return mel_msg_say($a, $title, mel_tr($lang, $silo ? 'ts_err_silo' : 'quick_no_ts'), 'OK', 'warn', $after);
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
// link works no more, with no address of the Dune in the network too), then the block of the phone anew in place -
// the code and the address of the new link, or the reason there is no code (mel_setup_phone); the description kept
// with it. No data_dir, the token not written: the error, nothing changed.
/**
 * @param string $url
 * @param mixed $raw
 * @return MelAction
 */
function mel_setup_relink_do($url, $raw)
{
    $dir = mel_data_dir();
    if ($dir === '' || !is_dir($dir))
        return mel_error('err_setup_dir');
    if (mel_setup_token(true) === '')
        return mel_error('err_setup_write');
    list($v, $i) = mel_setup_at($url, $raw);
    $v['phone'] = mel_setup_phone(mel_catv_lang());
    if (MelSetup::$shown && MelSetup::$shown['url'] === $url)
        MelSetup::$shown['v'] = $v;
    return mel_ovl_change(mel_dlg_diff(array(), mel_setup_defs($v, $i), MEL_SET . '_phone'), is_string($raw) ? $raw : null);
}

// handle_user_input of the settings: -> action or null.
function mel_setup_input($in, $control)
{
    $p = array();
    foreach (array('from', 'first') as $k)
    {
        if (mel_catv_in($in, $k) !== '')
            $p[$k] = mel_catv_in($in, $k);
    }
    // The quick setup from the window of a card: that, and its language.
    if (mel_catv_in($in, 'card') === '1')
        $p['card'] = '1';
    if (in_array(mel_catv_in($in, 'lang'), array('ru', 'en'), true))
        $p['lang'] = mel_catv_in($in, 'lang');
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
        if ($control === 'setup_relink_do')
            return mel_setup_relink_do($u, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
        return mel_setup_key($u, $control, $in);
    }
    if ($control === 'setup_tick')
        return mel_setup_tick($p);
    if ($control === 'setup_refresh')
        return mel_setup_refresh($p);
    if ($control === 'setup_quick')
        return mel_setup_quick($p);
    // Back in the dialog of the quick setup: closed, the screen replaced.
    if ($control === 'setup_quick_ok')
        return mel_close_and(mel_input('setup_refresh', $p));
    return null;
}
