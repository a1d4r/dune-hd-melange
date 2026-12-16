<?php
// The item MELANGE of the top menu of the main screen: the file $FS_PREFIX/config/rows_menu_config.json, which replaces the
// menu of the firmware ($FS_PREFIX/firmware/config/rows_menu_config.json) as a whole. Its item is the EPF "tv" of
// Melange, the same files as the tab "TV" (tv_tab.php), with the sub-items of plugins_epfs/melange.
// Our file: a copy of the firmware menu with our item; the mark MEL_TM_OWN in data_dir holds the md5 of the file written
// (line 1) and of the firmware menu it was made of (line 2). Another md5 of the file now: the file of another writer
// (a plugin, a person; the firmware writes none), our item only put into it and cut from it.
// Every top-level item is a line of its own, ours never the first one and starting with MEL_TM_LINE: bin/uninstall.sh
// cuts it with grep. No file is written that does not parse back with our item once and an epf_id in every plugin item
// (an item without one crashes the shell r25 261101 at every start). The switch MEL_TM_OFF in data_dir: our item taken
// away and never written again (a way back if the shell fails on it; the owner makes it by hand).

define('MEL_TM_OWN', 'topmenu_own');
define('MEL_TM_OFF', 'topmenu_off');
// The id of our item in "Configure list…" of the top menu (lcfg_topmenu.txt).
define('MEL_TM_ID', 'plugin:melange:tv');
define('MEL_TM_LINE', ',{"type":"plugin","name":"melange","epf_id":"tv"');

// The files of the shell from FS_PREFIX ('' on old Android: from the root, as bin/uninstall.sh): 'cfg' the menu file,
// 'fw' the firmware menu, 'lcfg' the order and the marks of "Configure list…".
/**
 * @param string $what
 * @return string
 */
function mel_tm_path($what)
{
    $fs = rtrim(strval(getenv('FS_PREFIX')), '/');
    $paths = array('cfg' => '/config/rows_menu_config.json', 'fw' => '/firmware/config/rows_menu_config.json',
        'lcfg' => '/config/lcfg_topmenu.txt');
    return $fs . $paths[$what];
}

// Our item: no plugin_action_id (ENTER goes to the sub-items), the caption not translated.
/**
 * @return stdClass
 */
function mel_tm_item()
{
    return (object) array('type' => 'plugin', 'name' => 'melange', 'epf_id' => MEL_TV_EPF, 'caption' => 'Melange',
        'icon_url' => 'plugin_file://%melange%/icons/logo.png', 'left' => 50, 'sub_height' => 180,
        'sub_small_icon_height' => 100, 'sub_small_icon_scale_factor' => 1.33, 'sub_caption_with_small_icon' => true);
}

/**
 * @param mixed $it
 * @return bool
 */
function mel_tm_is_ours($it)
{
    return is_object($it) && isset($it->name, $it->epf_id) && $it->name === 'melange' && $it->epf_id === MEL_TV_EPF;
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

// A menu decoded into objects ({} and keys of its own kept) with a non-empty list rows_menu_items, else why not.
/**
 * @param string $path
 * @return stdClass|string
 */
function mel_tm_read($path)
{
    if (!is_file($path))
        return 'no file';
    $j = json_decode((string) file_get_contents($path));
    if (!($j instanceof stdClass) || !isset($j->rows_menu_items) || !is_array($j->rows_menu_items))
        return 'not a menu';
    return $j->rows_menu_items ? $j : 'no items';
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
    $j = json_decode($text);
    if (!($j instanceof stdClass) || !isset($j->rows_menu_items) || !is_array($j->rows_menu_items) || !$j->rows_menu_items)
        return 'not a menu with items';
    if (mel_tm_count($j) !== $ours || substr_count($text, "\n" . MEL_TM_LINE) !== $ours)
        return "our item not $ours times on a line of its own";
    $bad = mel_tm_no_epf($j->rows_menu_items);
    return $bad === null ? '' : "plugin item $bad without epf_id";
}

// The mark: array(md5 of our file, md5 of the firmware menu it was made of), null if none.
/**
 * @return array{0: string, 1: string}|null
 */
function mel_tm_mark()
{
    $f = mel_data_dir() . '/' . MEL_TM_OWN;
    $l = mel_data_dir() !== '' && is_file($f) ? explode("\n", (string) file_get_contents($f)) : array();
    return count($l) >= 2 && trim($l[0]) !== '' ? array(trim($l[0]), trim($l[1])) : null;
}

// The menu file is ours: its md5 is that of the mark.
/**
 * @return bool
 */
function mel_tm_own()
{
    $m = mel_tm_mark();
    return $m !== null && is_file(mel_tm_path('cfg')) && md5_file(mel_tm_path('cfg')) === $m[0];
}

/**
 * @return bool
 */
function mel_tm_off()
{
    return mel_data_dir() !== '' && file_exists(mel_data_dir() . '/' . MEL_TM_OFF);
}

// $text to the menu file, the shell reads it (0644); false on a failure.
/**
 * @param string $text
 * @return bool
 */
function mel_tm_write($text)
{
    return mel_write_file(mel_tm_path('cfg'), $text, 0644);
}

// Our item in the menu file: our file made of the firmware menu (again if that changed), or our item put into a file of
// another writer. 'changed' (the shell is to read the menu anew), 'same' (nothing written), 'fail' (nothing written,
// why in the log). With MEL_TM_OFF: mel_tm_remove.
/**
 * @return string
 */
function mel_tm_add()
{
    if (mel_tm_off())
        return mel_tm_remove();
    if (mel_data_dir() === '')
        return mel_tm_fail('add: no data_dir for the mark');
    $fw = mel_tm_path('fw');
    $fw_md5 = is_file($fw) ? md5_file($fw) : '';
    $mark = mel_tm_mark();
    $own = mel_tm_own();
    if ($own && $mark !== null && $mark[1] === $fw_md5)
        return 'same';
    $who = $own || !is_file(mel_tm_path('cfg')) ? 'own' : 'foreign';
    $menu = mel_tm_read($who === 'own' ? $fw : mel_tm_path('cfg'));
    if (is_string($menu))
        return mel_tm_fail("add $who: " . ($who === 'own' ? 'firmware menu' : 'menu file') . " $menu");
    $bad = mel_tm_no_epf($menu->rows_menu_items);
    if ($bad !== null)
        return mel_tm_fail("add $who: plugin item $bad without epf_id");
    if ($who === 'foreign' && mel_tm_count($menu) > 0)
        return 'same';
    $where = mel_tm_insert($menu);
    $text = mel_tm_text($menu);
    $bad = mel_tm_check($text, 1);
    if ($bad !== '')
        return mel_tm_fail("add $who: $bad");
    if (!mel_tm_write($text))
        return mel_tm_fail("add $who: not written");
    // The mark after the file: without it the file counts as another writer's, our item in it all the same.
    $marked = $who === 'own' && mel_write_file(mel_data_dir() . '/' . MEL_TM_OWN, md5($text) . "\n$fw_md5\n");
    mel_log("topmenu: add $who, $where" . ($who === 'own' && !$marked ? ', mark not written: the file counts as foreign' : ''));
    return 'changed';
}

// Our item out of the menu file: our file removed with the mark, our line cut from a file of another writer (not when
// no item would be left). 'changed', 'same' or 'fail' as mel_tm_add.
/**
 * @return string
 */
function mel_tm_remove()
{
    $cfg = mel_tm_path('cfg');
    if (mel_tm_own())
    {
        if (!unlink($cfg))
            return mel_tm_fail('remove own: not removed');
        unlink(mel_data_dir() . '/' . MEL_TM_OWN);
        mel_log('topmenu: remove own');
        return 'changed';
    }
    if (!is_file($cfg))
        return 'same';
    $menu = mel_tm_read($cfg);
    if (is_string($menu))
        return $menu === 'no items' ? 'same' : mel_tm_fail("remove foreign: menu file $menu");
    $bad = mel_tm_no_epf($menu->rows_menu_items);
    if ($bad !== null)
        return mel_tm_fail("remove foreign: plugin item $bad without epf_id");
    $keep = array();
    foreach ($menu->rows_menu_items as $it)
        if (!mel_tm_is_ours($it))
            $keep[] = $it;
    if (count($keep) === count($menu->rows_menu_items))
        return 'same';
    if (!$keep)
        return mel_tm_fail('remove foreign: no item would be left');
    $menu->rows_menu_items = $keep;
    $text = mel_tm_text($menu);
    $bad = mel_tm_check($text, 0);
    if ($bad !== '' || !mel_tm_write($text))
        return mel_tm_fail('remove foreign: ' . ($bad !== '' ? $bad : 'not written'));
    mel_log('topmenu: remove foreign, cut');
    return 'changed';
}

/**
 * @param string $why
 * @return string
 */
function mel_tm_fail($why)
{
    mel_log("topmenu: $why, nothing written");
    return 'fail';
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
