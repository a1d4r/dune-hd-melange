<?php
// The window of the shell edit_list_config shared by the window of the rows (view_catalog_rows.php) and that of the
// strip (view_catalog_strip.php): the captions of its items, its file <FS_PREFIX>/config/lcfg_<config_id>.txt
// (list_utils.php) written before it opens and read after it closes. PHP 5.3.6, firmware API only.

// The file of the window of the config_id $id.
/**
 * @param string $id
 * @return string
 */
function mel_catv_lcfg_path($id)
{
    return getenv('FS_PREFIX') . '/config/lcfg_' . $id . '.txt';
}

// The caption of an item of a dialog from $s. The shell puts it into JSON as is ({"type":"text","text":"%s"}, r24, r25):
// a " or \ breaks it, the row empty. So " -> « and » in turn, \ -> /, control characters -> a space; not \" (a shell
// that escapes it itself would show \").
/**
 * @param string $s
 * @return string
 */
function mel_catv_lcfg_caption($s)
{
    $parts = explode('"', strtr(strval(preg_replace('/[\x00-\x1F\x7F]/', ' ', $s)), '\\', '/'));
    $out = array_shift($parts);
    foreach ($parts as $i => $p)
        $out .= ($i % 2 ? '»' : '«') . $p;
    return $out;
}

// The text of the file of a dialog over its items $ids, those chosen $on (id => true), the order
// shown $order: the state of every item, then the order.
/**
 * @param list<string> $ids
 * @param array<string, true> $on
 * @param list<string> $order
 * @return string
 */
function mel_catv_lcfg_text($ids, $on, $order)
{
    $state = '';
    foreach ($ids as $id)
        $state .= (isset($on[$id]) ? '+' : '-') . $id . "\n";
    return $state . "---\n" . ($order ? implode("\n", $order) . "\n" : '');
}

// The file $text of a dialog over its items $ids, its checked_ids $checked (mel_catv_lcfg_dialog)
// -> the state of every item: by its line (the last line of an item wins), an item with no line
// as $checked; the place of an item in the order after "---" (its first line); whether there is
// "---" (the shell writes it after "Move" only); the count of the lines "+" and "-" of items; whether
// the line of the group "All" $all_id ('': none, "Group order") gave the state. Lines not of an item go;
// the line "+$all_id"/"-$all_id" (its last) checks or unchecks every item only with no line of an item in
// the file (the shell may write it alone after the toggle "All"), else it goes too.
/**
 * @param string $text
 * @param list<string> $ids
 * @param array<string, bool> $checked
 * @param string $all_id
 * @return array{array<string, bool>, array<string, int>, bool, int, int, bool}
 */
function mel_catv_lcfg_read($text, $ids, $checked, $all_id = '')
{
    $known = array_flip($ids);
    $state = $checked;
    $rank = array();
    $in_order = false;
    $plus = 0;
    $minus = 0;
    $by_all = null;
    foreach (explode("\n", $text) as $line)
    {
        $line = trim($line);
        if ($line === '')
            continue;
        if ($in_order)
        {
            if (isset($known[$line]) && !isset($rank[$line]))
                $rank[$line] = count($rank);
            continue;
        }
        if (strpos($line, '---') === 0)
        {
            $in_order = true;
            continue;
        }
        $k = strval(substr($line, 1));
        if (($line[0] === '+' || $line[0] === '-') && isset($known[$k]))
        {
            $state[$k] = $line[0] === '+';
            $plus += $line[0] === '+' ? 1 : 0;
            $minus += $line[0] === '-' ? 1 : 0;
        }
        elseif (($line[0] === '+' || $line[0] === '-') && $all_id !== '' && $k === $all_id)
            $by_all = $line[0] === '+';
    }
    $by_all = $by_all !== null && $plus + $minus === 0 ? $by_all : null;
    if ($by_all !== null)
    {
        foreach ($ids as $id)
            $state[$id] = $by_all;
    }
    return array($state, $rank, $in_order, $plus, $minus, $by_all !== null);
}

// All items after a dialog over $ids, its checked_ids $checked, the order shown when it opened
// $shown: in the order of the file after "---"; no "---" but lines "+"/"-" (checks, no "Move"), in
// the order of $shown; neither ("Reset to defaults", no file), in the order of $ids (all_items). An
// item with no place in that order after, in the order of $ids. The line of the group "All" $all_id as
// lines "+"/"-" (mel_catv_lcfg_read). -> array(ids, id => checked).
/**
 * @param string $text
 * @param list<string> $ids
 * @param array<string, bool> $checked
 * @param list<string> $shown
 * @param string $all_id
 * @return array{list<string>, array<string, bool>}
 */
function mel_catv_lcfg_sorted($text, $ids, $checked, $shown, $all_id = '')
{
    list($state, $rank, $has_order, $plus, $minus, $by_all) = mel_catv_lcfg_read($text, $ids, $checked, $all_id);
    if (!$has_order && ($plus + $minus > 0 || $by_all))
        $rank = array_flip($shown);
    $pos = array();
    $n = count($rank);
    foreach ($ids as $i => $id)
        $pos[$id] = isset($rank[$id]) ? $rank[$id] : $n + $i;
    asort($pos);
    $out = array();
    foreach (array_keys($pos) as $id)
        $out[] = strval($id);
    return array($out, $state);
}

// The file of a dialog at $path after it closed -> array(its text, '' or why there is none: 'none' -
// no file, as an empty one (list_utils.php r25: no change against checked_ids); 'bad' - not a file
// or too big; 'unread' - not read, not as an empty one: that puts the dialog back to checked_ids).
/**
 * @param string $path
 * @return array{string, string}
 */
function mel_catv_lcfg_load($path)
{
    clearstatcache();
    if (!is_link($path) && !file_exists($path))
        return array('', 'none');
    if (is_link($path) || !is_file($path) || filesize($path) > 65536)
        return array('', 'bad');
    $text = @file_get_contents($path);
    return $text === false ? array('', 'unread') : array($text, '');
}
