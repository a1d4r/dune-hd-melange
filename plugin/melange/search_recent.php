<?php
// The recent queries of the search screen (view_search.php, spec/search-screen.md section 6, decision 10):
// data_dir/search_recent.json {"v": 1, "items": [...]}, at most MEL_SRCH_RECENT_N queries, the newest first; a query
// as typed, trimmed and one line (mel_cat_query); a repeat (the same mel_srch_norm: the case and the runs of spaces
// aside) is moved to the top, not doubled. Here too mel_srch_norm, the query as the search screen asks the server and
// keys its cache by. A broken or empty file is as none, no warning of PHP; the query is in no log (its length only).
// The versioned list file: the shared json_list.php. Needs main.php (mel_data_dir, mel_write_file, mel_log) and
// catalog.php (mel_cat_query). PHP 5.3.6. Types in the PHPDoc: phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/json_list.php';

// The recent queries of the screen (spec section 6, decision 10): data_dir/search_recent.json {"v": 1, "items": [...]},
// at most MEL_SRCH_RECENT_N queries, the newest first; a query as typed, trimmed and one line (mel_cat_query); a
// repeat (the same mel_srch_norm) is moved to the top, not doubled. A broken or empty file is as none.
define('MEL_SRCH_RECENT_FILE', 'search_recent.json');
define('MEL_SRCH_RECENT_V', 1);
define('MEL_SRCH_RECENT_N', 3);
define('MEL_SRCH_RECENT_MAX', 8192);

// The path of the file of the recent queries in data_dir; '' without data_dir.
/**
 * @return string
 */
function mel_srch_recent_path()
{
    $dir = mel_data_dir();
    return $dir !== '' ? $dir . '/' . MEL_SRCH_RECENT_FILE : '';
}

// Query $q as the search screen asks the server, keys its cache of answers and its background job, and compares the
// recent queries: mel_cat_query (one line, trimmed, cut), the runs of spaces one space, lowercase (a voice query comes
// "Матрица", the keys type "матрица"; the record of a search of the server tells the case). "ё" stays: the server
// makes the variants itself.
/**
 * @param string $q
 * @return string
 */
function mel_srch_norm($q)
{
    return mb_strtolower(strval(preg_replace('/ {2,}/', ' ', mel_cat_query($q))), 'UTF-8');
}

// The items $items of the file (as mel_jl_read_file gives them): the queries that are strings after mel_cat_query
// (trimmed, one line, cut), at most MEL_SRCH_RECENT_N, no empty and no repeat by mel_srch_norm, the order kept.
/**
 * @param array<mixed> $items
 * @return list<string>
 */
function mel_srch_recent_items($items)
{
    $out = array();
    $keys = array();
    foreach ($items as $v)
    {
        if (!is_string($v))
            continue;
        $q = mel_cat_query($v);
        if ($q === '' || in_array(mel_srch_norm($q), $keys, true))
            continue;
        $out[] = $q;
        $keys[] = mel_srch_norm($q);
        if (count($out) >= MEL_SRCH_RECENT_N)
            break;
    }
    return $out;
}

// The recent queries of the file $path: at most MEL_SRCH_RECENT_N, each after mel_cat_query, no empty and no repeat,
// the order kept. No file, an empty or unreadable file, too big or broken: array(), no warning of PHP (mel_jl_read_file;
// the reason is not kept: the queries file is in no log).
/**
 * @param string $path
 * @return list<string>
 */
function mel_srch_recent_read($path)
{
    if ($path === '')
        return array();
    $why = '';
    $items = mel_jl_read_file($path, MEL_SRCH_RECENT_V, MEL_SRCH_RECENT_MAX, $why);
    return $items === null ? array() : mel_srch_recent_items($items);
}

// The recent queries of data_dir.
/**
 * @return list<string>
 */
function mel_srch_recent_list()
{
    return mel_srch_recent_read(mel_srch_recent_path());
}

// The recent queries $list (cleaned as mel_srch_recent_read) written as the file (v 1, items, mel_jl_json) atomically
// (mel_write_file, 0600): '' written, else why not: 'no dir', 'json', 'write'.
/**
 * @param list<string> $list
 * @return string
 */
function mel_srch_recent_save($list)
{
    $path = mel_srch_recent_path();
    if ($path === '')
        return 'no dir';
    $json = mel_jl_json(MEL_SRCH_RECENT_V, mel_srch_recent_items($list));
    if ($json === '')
        return 'json';
    return mel_write_file($path, $json) ? '' : 'write';
}

// The query $q (as typed; trimmed, one line, mel_cat_query) added to the top of the recent queries: the same
// mel_srch_norm is moved to the top with the text as typed now, not doubled; at most MEL_SRCH_RECENT_N, the oldest
// dropped; the file written anew (mel_srch_recent_save). -> the list after it (array() if $q is empty). A line of the
// log with its length, never the query.
/**
 * @param string $q
 * @return list<string>
 */
function mel_srch_recent_add($q)
{
    $q = mel_cat_query($q);
    if ($q === '')
        return array();
    $out = array($q);
    foreach (mel_srch_recent_list() as $o)
    {
        if (mel_srch_norm($o) === mel_srch_norm($q))
            continue;
        $out[] = $o;
        if (count($out) >= MEL_SRCH_RECENT_N)
            break;
    }
    $why = mel_srch_recent_save($out);
    mel_log(sprintf('search: recent: added, len %d, %d entries%s', mb_strlen($q, 'UTF-8'), count($out),
        $why !== '' ? ", not saved ($why)" : ''));
    return $out;
}

// The file of the recent queries removed: no recent queries after it; no warning of PHP. A file that can not be
// removed (a folder, no permission): the log "not cleared" and an empty list written. A line of the log (no query).
/**
 * @return void
 */
function mel_srch_recent_clear()
{
    $path = mel_srch_recent_path();
    if ($path !== '')
    {
        clearstatcache();
        if (file_exists($path) || is_link($path))
        {
            if (!@unlink($path))
            {
                mel_srch_recent_save(array());
                mel_log('search: recent: not cleared');
                return;
            }
        }
    }
    mel_log('search: recent: cleared');
}
