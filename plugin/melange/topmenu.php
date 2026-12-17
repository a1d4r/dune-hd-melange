<?php
// The item MELANGE of the top menu of the main screen: the file $FS_PREFIX/config/rows_menu_config.json, which replaces the
// menu of the firmware ($FS_PREFIX/firmware/config/rows_menu_config.json) as a whole. Its item is the EPF "tv" of
// Melange, the same files as the tab "TV" (tv_tab.php), with the sub-items of plugins_epfs/melange.
// Our file: a copy of the firmware menu with our item; the mark MEL_TM_OWN in data_dir holds the md5 of the file written
// (line 1) and of the firmware menu it was made of (line 2). Another md5 of the file now: the file of another writer
// (a plugin, a person; the firmware writes none), our item only put into it and cut from it.
// Every top-level item is a line of its own, ours never the first one and starting with MEL_TM_LINE: bin/uninstall.sh
// and mel_tm_remove cut it as that line, only when the line is our item alone (MEL_TM_LINE, no '}' up to the one that
// ends it, "\r" at most after it: our item has no nested object), not with an item of another writer put after it. No
// file is written that does not parse back with our item once (none after a cut) and an epf_id in every plugin item (an
// item without one crashes the shell r25 261101 at every start). The switch
// MEL_TM_OFF in data_dir (mel_tm_off): our item not wanted whatever the settings (a way back if the shell fails on it;
// the owner makes it by hand); the caller reads it, mel_tm_add does not.
// mel_tm_add and mel_tm_remove ('new', 'same', 'failed' as mel_tv_put) are called only where the answer sends
// reload_topmenu at once: the shell reads the menu file only then. They need main.php (mel_data_dir, mel_write_file,
// mel_log). The settings page (CGI, no main.php nor tv_tab.php, data_dir its own) has the rest, which log and write
// nothing: mel_tm_path, mel_tm_lcfg, mel_tm_mark, mel_tm_own, mel_tm_off, mel_tm_read, mel_tm_count, mel_tm_state.
// The switch of the plugin (mel_tm_sync and the rest after mel_tm_lcfg; they need main.php and tv_tab.php too): the key
// topmenu of settings.json against what is - the line "melange:tv = melange" of epf_mapping.txt (mel_tv_tm_mapped) and
// our item in the menu file; an action needed - the files, then the chain of the answer of the place.
// PHP 5.3.6. Types in the PHPDoc: phpstan-types.neon of the repository.

define('MEL_TM_OWN', 'topmenu_own');
define('MEL_TM_OFF', 'topmenu_off');
// The id of our item in "Configure list…" of the top menu (lcfg_topmenu.txt).
define('MEL_TM_ID', 'plugin:melange:tv');
define('MEL_TM_LINE', ',{"type":"plugin","name":"melange","epf_id":"tv"');

// The files of the shell from FS_PREFIX ('' on old Android: from the root, as bin/uninstall.sh): 'cfg' the menu file,
// 'fw' the firmware menu, 'lcfg' the order and the marks of "Configure list…".
/**
 * @param 'cfg'|'fw'|'lcfg' $what
 * @return string
 */
function mel_tm_path($what)
{
    $fs = rtrim(strval(getenv('FS_PREFIX')), '/');
    $paths = array('cfg' => '/config/rows_menu_config.json', 'fw' => '/firmware/config/rows_menu_config.json',
        'lcfg' => '/config/lcfg_topmenu.txt');
    return $fs . $paths[$what];
}

// Our item: the EPF "tv" (MEL_TV_EPF of tv_tab.php), no plugin_action_id (ENTER goes to the sub-items), the caption not
// translated.
/**
 * @return stdClass
 */
function mel_tm_item()
{
    return (object) array('type' => 'plugin', 'name' => 'melange', 'epf_id' => 'tv', 'caption' => 'Melange',
        'icon_url' => 'plugin_file://%melange%/icons/logo.png', 'left' => 50, 'sub_height' => 180,
        'sub_small_icon_height' => 100, 'sub_small_icon_scale_factor' => 1.33, 'sub_caption_with_small_icon' => true);
}

/**
 * @param mixed $it
 * @return bool
 */
function mel_tm_is_ours($it)
{
    return is_object($it) && isset($it->name, $it->epf_id) && $it->name === 'melange' && $it->epf_id === 'tv';
}

/**
 * @param stdClass $menu
 * @return int
 */
function mel_tm_count($menu)
{
    $n = 0;
    foreach ($menu->rows_menu_items as $it)
        $n += mel_tm_is_ours($it) ? 1 : 0;
    return $n;
}

// $text decoded into objects ({} and keys of its own kept), a menu with a non-empty list rows_menu_items, else why not.
/**
 * @param string $text
 * @return stdClass|string
 */
function mel_tm_decode($text)
{
    $j = json_decode($text);
    if (!($j instanceof stdClass) || !isset($j->rows_menu_items) || !is_array($j->rows_menu_items))
        return 'not a menu';
    return $j->rows_menu_items ? $j : 'no items';
}

/**
 * @param string $path
 * @return stdClass|string
 */
function mel_tm_read($path)
{
    return is_file($path) ? mel_tm_decode((string) file_get_contents($path)) : 'no file';
}

// The text of a menu: its other keys as they are, every item a line of its own, items after the first with ',' first.
/**
 * @param stdClass $menu
 * @return string
 */
function mel_tm_text($menu)
{
    $parts = array();
    foreach (get_object_vars($menu) as $k => $v)
    {
        if ($k !== 'rows_menu_items')
        {
            $parts[] = json_encode($k) . ':' . json_encode($v);
            continue;
        }
        $lines = array();
        foreach ($v as $it)
            $lines[] = json_encode($it);
        $parts[] = json_encode($k) . ":[\n" . implode("\n,", $lines) . "\n]";
    }
    // No "\/" of json_encode (PHP 5.3 has no JSON_UNESCAPED_SLASHES): it escapes every slash and a backslash as "\\",
    // so a "\" right before a "/" is always that of a slash.
    return str_replace('\\/', '/', '{' . implode(",\n", $parts) . "}\n");
}

// Our item after the top-level shell_ext/tv ("TV"), else after the group "series", else at the end; where it went.
/**
 * @param stdClass $menu
 * @return string
 */
function mel_tm_insert($menu)
{
    $at = -1;
    $where = 'at the end';
    foreach ($menu->rows_menu_items as $i => $it)
        if (is_object($it) && isset($it->name, $it->epf_id) && $it->name === 'shell_ext' && $it->epf_id === 'tv')
            list($at, $where) = array($i, 'after tv');
    if ($at < 0)
    {
        foreach ($menu->rows_menu_items as $i => $it)
            if (is_object($it) && isset($it->type, $it->name) && $it->type === 'group' && $it->name === 'series')
                list($at, $where) = array($i, 'after series');
    }
    array_splice($menu->rows_menu_items, $at < 0 ? count($menu->rows_menu_items) : $at + 1, 0, array(mel_tm_item()));
    return $where;
}

// The name of the first plugin item (top level or sub_items) without a non-empty epf_id, else null.
/**
 * @param array<mixed> $items
 * @return string|null
 */
function mel_tm_no_epf($items)
{
    foreach ($items as $it)
    {
        if (!is_object($it))
            continue;
        if (isset($it->type) && $it->type === 'plugin' && (!isset($it->epf_id) || !is_string($it->epf_id) || trim($it->epf_id) === ''))
            return isset($it->name) && is_scalar($it->name) ? strval($it->name) : '?';
        $bad = isset($it->sub_items) && is_array($it->sub_items) ? mel_tm_no_epf($it->sub_items) : null;
        if ($bad !== null)
            return $bad;
    }
    return null;
}

// '' if $text is a menu with items, our item $ours times and a line of its own, an epf_id in every plugin item.
/**
 * @param string $text
 * @param int $ours
 * @return string
 */
function mel_tm_check($text, $ours)
{
    $j = mel_tm_decode($text);
    if (is_string($j))
        return 'not a menu with items';
    if (mel_tm_count($j) !== $ours || substr_count($text, "\n" . MEL_TM_LINE) !== $ours)
        return "our item not $ours times on a line of its own";
    $bad = mel_tm_no_epf($j->rows_menu_items);
    return $bad === null ? '' : "plugin item $bad without epf_id";
}

// The mark in data_dir $dir: array(md5 of our file, md5 of the firmware menu it was made of), null if none.
/**
 * @param string $dir
 * @return array{0: string, 1: string}|null
 */
function mel_tm_mark($dir)
{
    $f = "$dir/" . MEL_TM_OWN;
    $l = $dir !== '' && is_file($f) ? explode("\n", (string) file_get_contents($f)) : array();
    return count($l) >= 2 && trim($l[0]) !== '' ? array(trim($l[0]), trim($l[1])) : null;
}

// The menu file is ours: its md5 is that of the mark in data_dir $dir.
/**
 * @param string $dir
 * @return bool
 */
function mel_tm_own($dir)
{
    $m = mel_tm_mark($dir);
    return $m !== null && is_file(mel_tm_path('cfg')) && md5_file(mel_tm_path('cfg')) === $m[0];
}

/**
 * @param string $dir
 * @return bool
 */
function mel_tm_off($dir)
{
    return $dir !== '' && file_exists("$dir/" . MEL_TM_OFF);
}

// What mel_tm_add would do with the mark in data_dir $dir, nothing written nor logged. state: 'same' (our item is
// there: our file of this firmware menu, or a file of another writer with it), 'own' (our file to be made of the
// firmware menu: none or ours of another firmware menu), 'foreign' (our item to be put into a file of another writer),
// 'failed' (why: the reason); text: the file to write and where: where our item went (own, foreign); fw: the md5 of
// the firmware menu (own).
/**
 * @param string $dir
 * @return MelTmState
 */
function mel_tm_state($dir)
{
    if ($dir === '')
        return mel_tm_failed('add: no data_dir for the mark');
    $fw = mel_tm_path('fw');
    $fw_md5 = is_file($fw) ? strval(md5_file($fw)) : '';
    $mark = mel_tm_mark($dir);
    $own = mel_tm_own($dir);
    $same = array('state' => 'same', 'why' => '', 'where' => '', 'text' => '', 'fw' => '');
    if ($own && $mark !== null && $mark[1] === $fw_md5)
        return $same;
    $who = $own || !is_file(mel_tm_path('cfg')) ? 'own' : 'foreign';
    $menu = mel_tm_read($who === 'own' ? $fw : mel_tm_path('cfg'));
    if (is_string($menu))
        return mel_tm_failed("add $who: " . ($who === 'own' ? 'firmware menu' : 'menu file') . " $menu");
    $bad = mel_tm_no_epf($menu->rows_menu_items);
    if ($bad !== null)
        return mel_tm_failed("add $who: plugin item $bad without epf_id");
    if ($who === 'foreign' && mel_tm_count($menu) > 0)
        return $same;
    $where = mel_tm_insert($menu);
    $text = mel_tm_text($menu);
    $bad = mel_tm_check($text, 1);
    if ($bad !== '')
        return mel_tm_failed("add $who: $bad");
    return array('state' => $who, 'why' => '', 'where' => $where, 'text' => $text, 'fw' => $who === 'own' ? $fw_md5 : '');
}

/**
 * @param string $why
 * @return MelTmState
 */
function mel_tm_failed($why)
{
    return array('state' => 'failed', 'why' => $why, 'where' => '', 'text' => '', 'fw' => '');
}

// $text to the menu file, the shell reads it (0644); false on a failure.
/**
 * @param string $text
 * @return bool
 */
function mel_tm_write($text)
{
    mel_tm_tmp_clean();
    return mel_write_file(mel_tm_path('cfg'), $text, 0644);
}

// What a write cut short left beside the menu file: <file>.<8>.tmp of mel_write_file, <file>.tmp of bin/uninstall.sh.
/**
 * @return void
 */
function mel_tm_tmp_clean()
{
    $cfg = mel_tm_path('cfg');
    foreach (array_merge(glob("$cfg.*.tmp") ?: array(), glob("$cfg.tmp") ?: array()) as $f)
        unlink($f);
}

// The menu file removed, with the mark in data_dir $dir if there is one; false if the file stays.
/**
 * @param string $dir
 * @return bool
 */
function mel_tm_drop($dir)
{
    mel_tm_tmp_clean();
    if (!unlink(mel_tm_path('cfg')))
        return false;
    if ($dir !== '' && is_file("$dir/" . MEL_TM_OWN))
        unlink("$dir/" . MEL_TM_OWN);
    return true;
}

// Our item in the menu file (mel_tm_state): our file made of the firmware menu (again if that changed), or our item put
// into a file of another writer. Our file of another firmware menu that no copy can be made of: our file removed with
// the mark (our item gone, the menu of the firmware whole). 'new' (the shell is to read the menu anew), 'same' (nothing
// written), 'failed' (nothing written, why in the log).
/**
 * @return string
 */
function mel_tm_add()
{
    $dir = mel_data_dir();
    $s = mel_tm_state($dir);
    if ($s['state'] === 'same')
        return 'same';
    if ($s['state'] === 'failed')
    {
        if (!mel_tm_own($dir))
            return mel_tm_fail($s['why']);
        if (!mel_tm_drop($dir))
            return mel_tm_fail($s['why'] . ', our file not removed');
        mel_log("topmenu: {$s['why']}, our file removed");
        return 'new';
    }
    $who = $s['state'];
    if (!mel_tm_write($s['text']))
        return mel_tm_fail("add $who: not written");
    // The mark after the file: without it the file counts as another writer's, our item in it all the same.
    $marked = $who === 'own' && mel_write_file("$dir/" . MEL_TM_OWN, md5($s['text']) . "\n{$s['fw']}\n");
    mel_log("topmenu: add $who, {$s['where']}" . ($who === 'own' && !$marked ? ', mark not written: the file counts as foreign' : ''));
    return 'new';
}

// Our item out of the menu file: our file removed with the mark; from a file of another writer our line cut as
// bin/uninstall.sh does, the other bytes as they were (not when no item would be left nor when an item of another writer
// is on our line: 'failed'); what is left the copy of the firmware menu (our file, its mark lost) - the file removed.
// 'new', 'same' or 'failed' as mel_tm_add.
/**
 * @return string
 */
function mel_tm_remove()
{
    $dir = mel_data_dir();
    $cfg = mel_tm_path('cfg');
    if (mel_tm_own($dir))
    {
        if (!mel_tm_drop($dir))
            return mel_tm_fail('remove own: not removed');
        mel_log('topmenu: remove own');
        return 'new';
    }
    if (!is_file($cfg))
        return 'same';
    $text = (string) file_get_contents($cfg);
    $menu = mel_tm_decode($text);
    if (is_string($menu))
        return $menu === 'no items' ? 'same' : mel_tm_fail("remove foreign: menu file $menu");
    $bad = mel_tm_no_epf($menu->rows_menu_items);
    if ($bad !== null)
        return mel_tm_fail("remove foreign: plugin item $bad without epf_id");
    $n = mel_tm_count($menu);
    if ($n === 0)
        return 'same';
    if ($n === count($menu->rows_menu_items))
        return mel_tm_fail('remove foreign: no item would be left');
    $cut = (string) preg_replace('/\n' . preg_quote(MEL_TM_LINE, '/') . '[^}\n]*}\r?(?=\n)/', '', $text);
    $bad = mel_tm_check($cut, 0);
    if ($bad !== '')
        return mel_tm_fail("remove foreign: $bad");
    $left = mel_tm_decode($cut);
    if (is_string($left) || count($left->rows_menu_items) !== count($menu->rows_menu_items) - $n)
        return mel_tm_fail('remove foreign: not only our items cut');
    $fw = mel_tm_read(mel_tm_path('fw'));
    if (!is_string($fw) && json_encode(json_decode($cut)) === json_encode(json_decode(mel_tm_text($fw))))
    {
        if (!mel_tm_drop($dir))
            return mel_tm_fail('remove foreign: the firmware menu left, not removed');
        mel_log('topmenu: remove foreign: the firmware menu left, removed');
        return 'new';
    }
    if (!mel_tm_write($cut))
        return mel_tm_fail('remove foreign: not written');
    mel_log('topmenu: remove foreign, cut');
    return 'new';
}

/**
 * @param string $why
 * @return string
 */
function mel_tm_fail($why)
{
    mel_log("topmenu: $why, nothing written");
    return 'failed';
}

// lcfg_topmenu.txt of "Configure list…": null without the file, else the marks ("+id" shown, "-id" hidden) and the ids
// in the order of the user after "---" (none: the order of the menu file).
/**
 * @return MelTmLcfg|null
 */
function mel_tm_lcfg()
{
    $f = mel_tm_path('lcfg');
    if (!is_file($f))
        return null;
    $out = array('flags' => array(), 'order' => array());
    $k = 'flags';
    foreach (preg_split('/\r?\n/', (string) file_get_contents($f)) as $line)
    {
        $line = trim($line);
        if ($line === '---')
            $k = 'order';
        else if ($line !== '')
            $out[$k][] = $line;
    }
    return $out;
}

// --- The switch of the plugin: the places are an input of Melange after a save (mel_tm_input, the tick of the settings
// screen with it), the update_action (mel_tv_update: each call, the firmware menu by its hash) and the timer (mel_tv_timer:
// at a change of its state only the flag, mel_tm_need).

class MelTm
{
    // MelTv::$sig (mel_settings_sig of the operation) of the last input checked (mel_tm_input); null: none since a start
    // of php_server or the opening of the settings screen (its first tick checks).
    /** @var string|null */
    public static $seen = null;
    // mel_settings_sig and the md5 of the firmware menu of the last action (mel_tm_sync): none again for them in this
    // php_server - a chain the shell did not do is not sent at every tick.
    /** @var string|null */
    public static $done = null;
}

// Our item can be shown at once: r24 or newer (MEL_TV_SUB_MIN_R, as the sub-items) and reload_topmenu in the API (none in
// r22). Else the switch does nothing.
/**
 * @return bool
 */
function mel_tm_can()
{
    return mel_fw_r() >= MEL_TV_SUB_MIN_R && defined('PluginUpdateRowsMenuActionData::reload_topmenu');
}

// Our line in the menu file (ours always has it).
/**
 * @return bool
 */
function mel_tm_has()
{
    $f = mel_tm_path('cfg');
    clearstatcache();
    return is_file($f) && strpos((string) file_get_contents($f), "\n" . MEL_TM_LINE) !== false;
}

// What is wanted against what is, nothing written: null - nothing to do; else want (topmenu of the settings, no
// topmenu_off), map (the line of epf_mapping.txt to be added, wanted, with our item there or to be put in; to go, not
// wanted), file (mel_tm_add: our item to be put in, our file made anew of another firmware menu or removed when no copy
// can be made; mel_tm_remove: our line in the file, not wanted). A file of another writer our item can not go into: none.
/**
 * @return array{want: bool, map: bool, file: bool}|null
 */
function mel_tm_plan()
{
    $dir = mel_data_dir();
    $want = Mel::$settings['topmenu'] && !mel_tm_off($dir);
    $mapped = mel_tv_tm_mapped();
    if ($want)
    {
        $s = mel_tm_state($dir);
        $st = $s['state'];
        $map = !$mapped && $st !== 'failed';
        $file = $st === 'own' || $st === 'foreign' || ($st === 'failed' && mel_tm_own($dir));
    }
    else
    {
        $map = $mapped;
        $file = mel_tm_has();
    }
    return $map || $file ? array('want' => $want, 'map' => $map, 'file' => $file) : null;
}

// An action wanted (the timer sets the flag for the update_action then).
/**
 * @return bool
 */
function mel_tm_need()
{
    return mel_tm_can() && mel_tm_plan() !== null;
}

// $post, the answer of the place $where (for the log), after the action the switch wants (mel_tm_plan): on - the EPF of
// the item when no item is mapped to Melange yet (mel_tv_write in the language of $in, mel_tv_lang: the first show of the
// item is not empty), our item (mel_tm_add), the chain epf_mapping tv -> melange (when the line is not there) ->
// reload_topmenu -> $post; off - our item out (mel_tm_remove), epf_mapping tv -> '' (when the line is there) ->
// reload_topmenu -> $post. Nothing changed (our item not added, nothing removed): $post. Once for the settings and the
// firmware menu (MelTm::$done).
/**
 * @param mixed $post
 * @param string $where
 * @param stdClass $in
 * @return mixed
 */
function mel_tm_sync($post, $where, $in)
{
    if (!mel_tm_can())
        return $post;
    $p = mel_tm_plan();
    if ($p === null)
        return $post;
    $fw = mel_tm_path('fw');
    $key = mel_settings_sig() . ' ' . (is_file($fw) ? md5_file($fw) : '');
    $on = $p['want'] ? 'on' : 'off';
    if (MelTm::$done === $key)
    {
        mel_log("topmenu: $where: $on, done already for these settings, none");
        return $post;
    }
    MelTm::$done = $key;
    $epf = '';
    if ($p['want'])
    {
        if ($p['map'] && !mel_tv_mapped())
        {
            $new = null;
            $epf = ', EPF' . mel_tv_write(mel_tv_lang($in), $new, true);
        }
        $file = $p['file'] ? mel_tm_add() : 'same';
        $map = $p['map'] && $file !== 'failed' ? MEL_PLUGIN : null;
    }
    else
    {
        $file = $p['file'] ? mel_tm_remove() : 'same';
        $map = $p['map'] ? '' : null;
    }
    $send = $map !== null || $file === 'new';
    mel_log("topmenu: $where: $on, mapping " . ($map === null ? 'kept' : ($map === '' ? "''" : $map)) . ", file $file$epf" .
        ($send ? '' : ', no chain'));
    return $send ? mel_tm_chain($map, $post) : $post;
}

// plugin_update_epf_mapping tv -> $map (null: no such step) -> plugin_update_rows_menu reload_topmenu -> $post. The order
// of the probe on the device (experiments/topmenu_probe): the mapping first, then the menu read anew.
/**
 * @param string|null $map
 * @param mixed $post
 * @return MelAction
 */
function mel_tm_chain($map, $post)
{
    $a = array(GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_MENU_ACTION_ID, GuiAction::data => array(
        PluginUpdateRowsMenuActionData::post_action => $post,
        strval(constant('PluginUpdateRowsMenuActionData::reload_topmenu')) => true));
    if ($map === null)
        return $a;
    return array(GuiAction::handler_string_id => PLUGIN_UPDATE_EPF_MAPPING_ACTION_ID, GuiAction::data => array(
        PluginUpdateEpfMappingActionData::epf_id => MEL_TV_EPF,
        PluginUpdateEpfMappingActionData::mapped_plugin_name => $map,
        PluginUpdateEpfMappingActionData::sync_epfs => false,
        PluginUpdateEpfMappingActionData::post_action => $a));
}

// The answer $a of the input $in of Melange (handle_user_input) after the action of the switch (mel_tm_sync), when the
// settings are others than at the input checked last (MelTv::$sig of mel_tv_settings_seen: no file read here) - saved
// with the settings screen of the Dune closed, the first input after it (ENTER, POP UP; the tick of the settings screen
// too). Not the update_action and the timer (their own), a focus move (cat_info), the next episode, the end of the player
// nor an answer that starts the player (a vod_play in it anywhere): the input after them.
/**
 * @param stdClass $in
 * @param mixed $a
 * @return mixed
 */
function mel_tm_input($in, $a)
{
    $c = isset($in->control_id) && is_string($in->control_id) ? $in->control_id : '';
    if (!isset($in->handler_id) || $in->handler_id !== 'aio' || MelTv::$sig === MelTm::$seen || in_array($c,
        array('tv_update', 'tv_timer', 'cat_info', 'next', 'lp_next', 'lib_next', 'lazy_reply', 'finish'), true) ||
        mel_tm_vod($a))
        return $a;
    MelTm::$seen = MelTv::$sig;
    return mel_tm_sync($a, 'input ' . substr((string) preg_replace('/[^0-9A-Za-z_]/', '', $c), 0, 20), $in);
}

/**
 * @param mixed $a
 * @return bool
 */
function mel_tm_vod($a)
{
    if (!is_array($a))
        return false;
    if (isset($a[GuiAction::handler_string_id]) && $a[GuiAction::handler_string_id] === PLUGIN_VOD_PLAY_ACTION_ID)
        return true;
    foreach ($a as $v)
    {
        if (is_array($v) && mel_tm_vod($v))
            return true;
    }
    return false;
}
