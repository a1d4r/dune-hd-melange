<?php
// The versioned JSON list files of data_dir ("Мой список" of my_list.php and the hidden titles of hidden_titles.php)
// and the copies of their fields in the backup (cgi/lib/hidden.php, my_list.php): the read of the file {"v": <v>,
// "items": [...]} with its checks, the text of the file and of the field of the copy, the version check of a copy.
// Both the plugin and the settings page load it: no main.php, no CGI functions, no logging, PHP 5.3.6. Types in the
// PHPDoc: phpstan-types.neon of the repository.

// The items of the list file $path of version $v, null when the file is not taken; $why ('' - read, or no file: an
// empty list): 'unreadable', 'v <n> newer' (of a later Melange) or, the file broken, 'too big' ($max bytes),
// 'not JSON', 'not a list' (mel_jl_broken). The items are as stored: the caller makes its entries of them and counts
// those not good.
/**
 * @param string $path
 * @param int $v
 * @param int $max
 * @param string $why
 * @return array<mixed>|null
 */
function mel_jl_read_file($path, $v, $max, &$why)
{
    $why = '';
    clearstatcache();
    if (!file_exists($path) && !is_link($path))
        return array();
    $size = is_file($path) ? filesize($path) : false;
    if ($size !== false && $size > $max)
    {
        $why = 'too big';
        return null;
    }
    $text = $size !== false && is_readable($path) ? @file_get_contents($path) : false;
    if (!is_string($text))
    {
        $why = 'unreadable';
        return null;
    }
    $j = json_decode($text, true);
    if (!is_array($j))
    {
        $why = 'not JSON';
        return null;
    }
    $fv = isset($j['v']) ? $j['v'] : null;
    if (is_int($fv) && $fv > $v)
    {
        $why = "v $fv newer";
        return null;
    }
    if ($fv !== $v || !isset($j['items']) || !is_array($j['items']) || $j['items'] !== array_values($j['items']))
    {
        $why = 'not a list';
        return null;
    }
    return $j['items'];
}

// $why of mel_jl_read_file is of a broken file (moved aside, a new one may be written).
/**
 * @param string $why
 * @return bool
 */
function mel_jl_broken($why)
{
    return in_array($why, array('too big', 'not JSON', 'not a list'), true);
}

// The text of the file of list $list of version $v; '' if json_encode failed.
/**
 * @param int $v
 * @param list<mixed> $list
 * @return string
 */
function mel_jl_json($v, $list)
{
    $j = json_encode(array('v' => $v, 'items' => $list));
    return is_string($j) ? $j : '';
}

// The part of the copy $copy in the text of the file of the export, after its other fields: ',"<field>":<the copy>';
// '' if json_encode failed.
/**
 * @param string $field
 * @param array<mixed> $copy
 * @return string
 */
function mel_jl_copy_part($field, $copy)
{
    $c = json_encode($copy);
    return is_string($c) ? ',"' . $field . '":' . $c : '';
}

// The version of the copy $c of a backup field (as json_decode gives it) is $v: true with $why ''; else false, $why
// 'v <n> newer' (of a later Melange) or 'not a list'. The caller checks its own fields (items, dirs).
/**
 * @param mixed $c
 * @param int $v
 * @param string $why
 * @return bool
 */
function mel_jl_copy_v($c, $v, &$why)
{
    $why = '';
    $cv = is_array($c) && isset($c['v']) ? $c['v'] : null;
    if (is_int($cv) && $cv > $v)
    {
        $why = "v $cv newer";
        return false;
    }
    if ($cv !== $v)
    {
        $why = 'not a list';
        return false;
    }
    return true;
}
