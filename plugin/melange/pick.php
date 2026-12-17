<?php
// The data of the screen "Что посмотреть" (a filter of the catalog on the server, the service custom.pick of
// AIOMetadata): the tables of its fields, the state of the filter (MelPickState), the file data_dir/pick.json of the
// last choice, the type on the way in, the change of type, the reset, the blob of the address, the row of a blob and the
// listing of the screen (one in MelCat::$lists). No screen here. Needs main.php (mel_data_dir, mel_write_file, mel_log),
// catalog.php and view_catalog.php (mel_cat_more, MelCat), links_bg.php (the start of php-cgi: mel_pg_bg_can,
// mel_pg_bg_exec, mel_tmp_dir, mel_pg_bg_out_tail). PHP 5.3.6, firmware API only. Types in the PHPDoc:
// phpstan-types.neon of the repository.

// The version of pick.json (MEL_PICK_FILE of common.php); a file of another one is not taken.
define('MEL_PICK_V', 1);
// A bigger pick.json is not read (the longest choice is below 1 KB).
define('MEL_PICK_FILE_MAX', 4096);

class MelPick
{
    // The state of the filter: read from pick.json once a php_server (mel_pick_state), then as chosen; null not read.
    /** @var MelPickState|null */
    public static $state = null;
    // No pick.json was taken at the read (none, unreadable, broken, of another v): the first way in.
    /** @var bool */
    public static $first = false;
}

// The types of the field "Тип" in the order of its list: the kind of the blob (live, toon, anime) and the type of the
// address (movie, series). Anime - its series: the anime movies are among the cartoons (owner 12.12.2026).
/**
 * @return array<string, MelPickType>
 */
function mel_pick_types()
{
    return array('movie' => array('kind' => 'live', 'addr' => 'movie'),
        'toon' => array('kind' => 'toon', 'addr' => 'movie'),
        'series' => array('kind' => 'live', 'addr' => 'series'),
        'toonseries' => array('kind' => 'toon', 'addr' => 'series'),
        'anime' => array('kind' => 'anime', 'addr' => 'series'));
}

// The type of the address of the type $type (mel_pick_types): movie or series; a type not of them - movie.
/**
 * @param string $type
 * @return string
 */
function mel_pick_addr($type)
{
    $t = mel_pick_types();
    return isset($t[$type]) ? $t[$type]['addr'] : 'movie';
}

// The genres of TMDB of the type of the address $addr (movie, series) in the order of their list: of the movies by how
// often they are chosen, 16 (animation) not among them (a kind); of the series 13 of 15, no news (10763) and no talk
// shows (10767) (owner 12.12.2026).
/**
 * @param string $addr
 * @return list<int>
 */
function mel_pick_genres($addr)
{
    if ($addr === 'series')
        return array(18, 35, 80, 9648, 10765, 10759, 10751, 10762, 10768, 37, 99, 10766, 10764);
    return array(28, 35, 18, 878, 53, 27, 12, 14, 80, 10749, 9648, 10751, 36, 10752, 37, 10402, 99, 10770);
}

// The options of the fields but the type and the genres, in the order of their lists: y - the years (this one, the last
// 3, the last 5, the decades, before 1940; backwards the order of the span of the contract, mel_pick_y_up), r - the
// rating of TMDB from (75: 7.5), c - the countries (nordic: DK, FI, IS, NO, SE), s - the orders (by rating, popular,
// by box office, new first, old first: the order of the panel «Сортировка», owner 17.12.2026; those of a type -
// mel_pick_sorts).
/**
 * @return array{y: list<string>, r: list<string>, c: list<string>, s: list<string>}
 */
function mel_pick_opts()
{
    return array('y' => array('1', '3', '5', '2020s', '2010s', '2000s', '1990s', '1980s', '1970s', '1960s', '1950s',
        '1940s', 'old'),
        'r' => array('6', '7', '75', '8'),
        'c' => array('us', 'gb', 'ru', 'fr', 'de', 'it', 'es', 'kr', 'jp', 'cn', 'in', 'ca', 'au', 'tr', 'nordic'),
        's' => array('rate', 'pop', 'rev', 'new', 'old'));
}

// The orders of the type $type (mel_pick_types; another - the movies) in the order of the panel: by box office (rev) of
// the type of the address movie alone (the movies, the cartoons; owner 14.12.2026).
/**
 * @param string $type
 * @return list<string>
 */
function mel_pick_sorts($type)
{
    $o = mel_pick_opts();
    return mel_pick_addr($type) === 'movie' ? $o['s'] : array_values(array_diff($o['s'], array('rev')));
}

// The state of the first way in (no pick.json): the movies, no condition, by rating.
/**
 * @return MelPickState
 */
function mel_pick_state0()
{
    return array('type' => 'movie', 'g' => array(), 'y' => array(), 'r' => '', 'c' => array(), 's' => 'rate');
}

// The value of the table $opts that $x is (int or string, compared as strings: kp_on of the kit gives the ids as JSON
// strings or numbers), null none.
/**
 * @template T of int|string
 * @param mixed $x
 * @param list<T> $opts
 * @return T|null
 */
function mel_pick_one($x, $opts)
{
    if (!is_int($x) && !is_string($x))
        return null;
    foreach ($opts as $o)
    {
        if (strval($o) === strval($x))
            return $o;
    }
    return null;
}

// Of the list $have only what $opts has (mel_pick_one: the value of the table), once each, in the order of $have.
/**
 * @template T of int|string
 * @param mixed $have
 * @param list<T> $opts
 * @return list<T>
 */
function mel_pick_pick($have, $opts)
{
    $out = array();
    if (!is_array($have))
        return $out;
    foreach ($have as $x)
    {
        $o = mel_pick_one($x, $opts);
        if ($o !== null && !in_array($o, $out, true))
            $out[] = $o;
    }
    return $out;
}

// The state of $j (pick.json decoded, any value): each field of its own - a value not of its table dropped (a genre,
// a country, a year), the default of the field (a type not of the five - the movies, an order - by rating, by box
// office of a series type too: mel_pick_sorts); the genres by the table of the type of the address; the years of a pick.json before their checks (one code, '' none) a list of
// one, of none, those of a list one span (mel_pick_y_fill: the middle filled). $dropped: the fields not taken as they were, for the log ('' none).
/**
 * @param mixed $j
 * @param string $dropped
 * @return MelPickState
 */
function mel_pick_norm($j, &$dropped)
{
    $ps = mel_pick_state0();
    $o = mel_pick_opts();
    $j = is_array($j) ? $j : array();
    $bad = array();
    $types = mel_pick_types();
    $t = isset($j['type']) ? mel_pick_one($j['type'], array_keys($types)) : null;
    if ($t !== null)
        $ps['type'] = $t;
    elseif (array_key_exists('type', $j))
        $bad[] = 'type';
    if (array_key_exists('g', $j))
    {
        $ps['g'] = mel_pick_pick($j['g'], mel_pick_genres(mel_pick_addr($ps['type'])));
        if (!is_array($j['g']) || count($ps['g']) !== count($j['g']))
            $bad[] = 'g';
    }
    if (array_key_exists('c', $j))
    {
        $ps['c'] = mel_pick_pick($j['c'], $o['c']);
        if (!is_array($j['c']) || count($ps['c']) !== count($j['c']))
            $bad[] = 'c';
    }
    if (array_key_exists('y', $j))
    {
        $y = is_string($j['y']) ? ($j['y'] === '' ? array() : array($j['y'])) : $j['y'];
        $ps['y'] = mel_pick_y_fill($y);
        if (!is_array($y) || count($ps['y']) !== count($y))
            $bad[] = 'y';
    }
    foreach (array('r', 's') as $k)
    {
        if (!array_key_exists($k, $j))
            continue;
        $x = $j[$k] === '' && $k !== 's' ? '' : mel_pick_one($j[$k], $k === 's' ? mel_pick_sorts($ps['type']) : $o[$k]);
        if ($x !== null)
            $ps[$k] = $x;
        else
            $bad[] = $k;
    }
    $dropped = implode(', ', $bad);
    return $ps;
}

// The state $ps of the type $type (mel_pick_types; another - $ps as it is): of another type of the address the genres
// not in its table go, an order not of the type (by box office of a series type, mel_pick_sorts) is by rating (owner
// 14.12.2026: by rating back at the movies too); the years, the rating, the countries and another order stay.
/**
 * @param MelPickState $ps
 * @param string $type
 * @return MelPickState
 */
function mel_pick_retype($ps, $type)
{
    $types = mel_pick_types();
    if (!isset($types[$type]))
        return $ps;
    $ps['type'] = $type;
    $ps['g'] = mel_pick_pick($ps['g'], mel_pick_genres($types[$type]['addr']));
    if (!in_array($ps['s'], mel_pick_sorts($type), true))
        $ps['s'] = 'rate';
    return $ps;
}

// The state $ps with no condition (the genres, the years, the rating, the countries); the type and the order stay.
/**
 * @param MelPickState $ps
 * @return MelPickState
 */
function mel_pick_reset($ps)
{
    $ps['g'] = array();
    $ps['y'] = array();
    $ps['r'] = '';
    $ps['c'] = array();
    return $ps;
}

// The years $ys (those of mel_pick_opts alone) made one span, as the list of the screen always has them (owner
// 14.12.2026): the lines from the first one on to the last one on, the middle filled, in the order of the list; none -
// none.
/**
 * @param mixed $ys
 * @return list<string>
 */
function mel_pick_y_fill($ys)
{
    $o = mel_pick_opts();
    $at = array_keys(array_intersect($o['y'], mel_pick_pick($ys, $o['y'])));
    return $at ? array_slice($o['y'], $at[0], $at[count($at) - 1] - $at[0] + 1) : array();
}

// The years of the list after a change of its checks from the span $was to $now (kp_on of the kit): one line off in
// the middle or at the bottom of the span - it and all the lines below it (the older ones) off; else the span of those
// on (mel_pick_y_fill): a line checked out of the span checks all those between, the top one off narrows it, «Любые»
// none.
/**
 * @param list<string> $was
 * @param mixed $now
 * @return list<string>
 */
function mel_pick_y_check($was, $now)
{
    $o = mel_pick_opts();
    $was = mel_pick_y_fill($was);
    $now = mel_pick_pick($now, $o['y']);
    $off = array_values(array_diff($was, $now));
    if (count($off) === 1 && !array_diff($now, $was) && $off[0] !== $was[0])
        return array_slice($was, 0, intval(array_search($off[0], $was, true)));
    return mel_pick_y_fill($now);
}

// The years of the span of the codes $ys (mel_pick_y_up: the first and the last of it) - array(from, to), the first
// and the last year in it: a decade from its first year to its last, «Раньше 1940» to 1939 (the contract: yold to
// 1939-12-31) with no start (from null), «этот год», «последние 3» and «5 лет» from the year of now (UTC, as on the
// server), 2 and 4 years before it, with no end (to null). null: no code, or one not of the list.
/**
 * @param list<string> $ys
 * @return array{int|null, int|null}|null
 */
function mel_pick_y_years($ys)
{
    $o = mel_pick_opts();
    foreach ($ys as $x)
    {
        if (mel_pick_one($x, $o['y']) === null)
            return null;
    }
    $y = mel_pick_y_up($ys);
    if (!$y)
        return null;
    $back = array('1' => 0, '3' => 2, '5' => 4);
    $a = $y[0];
    $b = $y[count($y) - 1];
    $from = $a === 'old' ? null : (isset($back[$a]) ? intval(gmdate('Y')) - $back[$a] : intval(substr($a, 0, 4)));
    $to = isset($back[$b]) ? null : ($b === 'old' ? 1939 : intval(substr($b, 0, 4)) + 9);
    return array($from, $to);
}

// The years $ys checked (those of mel_pick_opts alone, once each) from the earliest to the latest: in the order of the
// span of the contract (old, 1940s … 2020s, 5, 3, 1; its 12m not on the screen) - the list of the screen backwards.
/**
 * @param list<string> $ys
 * @return list<string>
 */
function mel_pick_y_up($ys)
{
    $o = mel_pick_opts();
    return array_values(array_intersect(array_reverse($o['y']), mel_pick_pick($ys, $o['y'])));
}

// The canonical blob of the filter $ps (the contract of custom.pick): the kind, g - the genres by number up, y - the
// years (one: its code; several: the span y<first>-<last> by mel_pick_y_up, the middle not sent), r - the rating, c - the
// countries by code up, s - the order (none: by rating; s<key>: spop, srev, snew, sold; one not of the type,
// mel_pick_sorts, none), by "." in this order, an empty field left out; only of the
// tables here (a value not in them dropped), once each. Another spelling the server gives as an empty list with no
// error.
/**
 * @param MelPickState $ps
 * @return string
 */
function mel_pick_blob($ps)
{
    $types = mel_pick_types();
    $t = isset($types[$ps['type']]) ? $types[$ps['type']] : $types['movie'];
    $o = mel_pick_opts();
    $f = array($t['kind']);
    $g = mel_pick_pick($ps['g'], mel_pick_genres($t['addr']));
    sort($g, SORT_NUMERIC);
    if ($g)
        $f[] = 'g' . implode('-', $g);
    $y = mel_pick_y_up($ps['y']);
    if ($y)
        $f[] = 'y' . $y[0] . (count($y) > 1 ? '-' . $y[count($y) - 1] : '');
    $r = mel_pick_one($ps['r'], $o['r']);
    if ($r !== null)
        $f[] = 'r' . $r;
    $c = mel_pick_pick($ps['c'], $o['c']);
    sort($c, SORT_STRING);
    if ($c)
        $f[] = 'c' . implode('-', $c);
    $s = mel_pick_one($ps['s'], mel_pick_sorts($ps['type']));
    if ($s !== null && $s !== 'rate')
        $f[] = 's' . $s;
    return implode('.', $f);
}

// The path of pick.json, '' with no data_dir.
/**
 * @return string
 */
function mel_pick_path()
{
    return mel_data_dir() !== '' ? mel_data_dir() . '/' . MEL_PICK_FILE : '';
}

// The state of the filter: of pick.json, read once a php_server (MelPick::$state), then as last chosen. None there -
// the first way in (MelPick::$first): the movies, no condition, by rating. The tab the screen is opened from does not
// matter (owner 12.12.2026): the type is the one chosen last.
/**
 * @return MelPickState
 */
function mel_pick_state()
{
    if (MelPick::$state !== null)
        return MelPick::$state;
    $path = mel_pick_path();
    $why = '';
    $j = null;
    clearstatcache();
    if ($path === '' || !file_exists($path))
        $why = 'none';
    else
    {
        $size = is_file($path) ? filesize($path) : false;
        $text = $size !== false && $size <= MEL_PICK_FILE_MAX && is_readable($path) ? @file_get_contents($path) : false;
        $j = is_string($text) ? json_decode($text, true) : null;
        if ($size !== false && $size > MEL_PICK_FILE_MAX)
            $why = 'too big';
        elseif (!is_string($text))
            $why = 'unreadable';
        elseif (!is_array($j) || $j === array_values($j))
            $why = 'not JSON';
        elseif (!isset($j['v']) || $j['v'] !== MEL_PICK_V)
            // json_encode: "1" and true are not 1; a float marked, json_encode of PHP 5.3 gives 1.0 as 1.
            $why = 'v ' . (!isset($j['v']) ? '?' : (is_float($j['v']) ? 'float ' : '') . json_encode($j['v']));
    }
    MelPick::$first = $why !== '';
    if ($why !== '')
    {
        if ($why !== 'none')
            mel_log("pick: " . MEL_PICK_FILE . " not taken ($why), the first way in");
        MelPick::$state = mel_pick_state0();
        return MelPick::$state;
    }
    $dropped = '';
    MelPick::$state = mel_pick_norm($j, $dropped);
    if ($dropped !== '')
        mel_log("pick: " . MEL_PICK_FILE . ": $dropped not taken as they were");
    return MelPick::$state;
}

// The text of pick.json of the state $ps; '' if json_encode failed.
/**
 * @param MelPickState $ps
 * @return string
 */
function mel_pick_json($ps)
{
    $j = json_encode(array_merge(array('v' => MEL_PICK_V), $ps));
    return is_string($j) ? $j : '';
}

// The state $ps chosen: in memory (MelPick::$state, no longer the first way in) and in pick.json; false - not written
// (logged), the choice lives in memory till php_server starts again.
/**
 * @param MelPickState $ps
 * @return bool
 */
function mel_pick_save($ps)
{
    MelPick::$state = $ps;
    MelPick::$first = false;
    $path = mel_pick_path();
    $data = mel_pick_json($ps);
    $ok = $path !== '' && $data !== '' && mel_write_file($path, $data);
    if (!$ok)
        mel_log('pick: ' . MEL_PICK_FILE . ' not written, the choice kept in memory');
    return $ok;
}

// --- The row and its listing.

// The row of the pick $blob (mel_pick_blob) of the type of the address $type (movie, series): id custom.pick.<type>, the
// blob its genre (mel_cat_page_path: genre=<blob>&skip=N); a rid of its own for every blob (sid, mel_catv_rid) and a copy
// of its first page only (page1, mel_cat_more): each change of the filter is a new blob, its pages further on would push
// the copies of the rows out of MEL_CAT_CACHE_FILES. null: another type, a blob not of [a-z0-9.-].
/**
 * @param string $type
 * @param string $blob
 * @return MelCatRow|null
 */
function mel_pick_row($type, $blob)
{
    if (($type !== 'movie' && $type !== 'series') || !preg_match('/^[a-z0-9.-]{1,200}$/D', $blob))
        return null;
    $row = mel_cat_row($type, "custom.pick.$type", '', $blob, false, false);
    if ($row)
    {
        $row['sid'] = $blob;
        $row['page1'] = true;
    }
    return $row;
}

// The row of the filter $ps (mel_pick_row of its type of the address and its blob).
/**
 * @param MelPickState $ps
 * @return MelCatRow|null
 */
function mel_pick_row_of($ps)
{
    return mel_pick_row(mel_pick_addr($ps['type']), mel_pick_blob($ps));
}

// The listing of the row of a pick $row (mel_pick_row) in MelCat::$lists, loaded to $want tiles or its end within
// MEL_CATV_GRID_S from $start (one operation of the screen; the requests by what is left, none under MEL_CATV_MIN_S). It
// is the one listing of a pick there: that of another blob goes (mel_catv_list_drop), not those of the rows of folders
// (fold, folders.php: they are of the same id custom.pick.<type>). $anew (the wall from its start): a listing older than
// MEL_CAT_FRESH (in memory, restored after a restart of php_server, mel_catv_list_restore, or of a copy after a failure)
// or ended empty (a failure of the server is an empty reply too, a page in the middle as well) begins anew, its tiles
// to MelCat::$on_screen for the screen built of them. -> rid: of the listing; err: '' (all asked for, or the end), of
// mel_cat_more (none got: a failure; got from the copy: stale of the listing) or 'out of time'. Nothing found (an empty
// reply, a blob not canonical, the filter took all): no tile, the end, no err. A line of the log of the blob, no
// titles. A page asked after a reply of the background that failed: mel_pick_bg_more.
/**
 * @param MelCatRow $row
 * @param int $want
 * @param float $start
 * @param bool $anew
 * @return array{rid: string, err: string}
 */
function mel_pick_load($row, $want, $start, $anew = false)
{
    $rid = mel_catv_rid($row);
    foreach (MelCat::$lists as $r => $l)
    {
        // A rid of digits only is a number as a key.
        if (strval($r) !== $rid && isset($l['st']['row']['sid']) && !isset($l['st']['row']['fold']) &&
            $l['st']['row']['id'] === 'custom.pick.' . $l['st']['row']['type'])
            mel_catv_list_drop(strval($r));
    }
    $list = isset(MelCat::$lists[$rid]) ? MelCat::$lists[$rid] : null;
    if ($list && $anew && ($list['st']['end'] === 'empty' || !mel_cat_state_fresh($list['st'])))
    {
        MelCat::$on_screen[$rid] = $list['tiles'];
        $list = null;
    }
    if (!$list)
        $list = mel_catv_list(mel_cat_row_state($row), array(), false);
    $t = microtime(true);
    $skip = $list['st']['skip'];
    $had = count($list['tiles']);
    $asked = false;
    $err = '';
    $copy = false;
    while (count($list['tiles']) < $want && $list['st']['end'] === '')
    {
        $left = MEL_CATV_GRID_S - (microtime(true) - $start);
        if ($left < MEL_CATV_MIN_S)
        {
            $err = 'out of time';
            break;
        }
        $asked = true;
        $res = mel_cat_more($list['st'], $left);
        mel_catv_add($list, $res);
        $copy = $res['stale'];
        $list['stale'] = $list['stale'] || $copy;
        // Page by page: a repeat of a call cancelled is at once.
        MelCat::$lists[$rid] = $list;
        if ($res['err'] !== '')
        {
            $err = $res['err'];
            break;
        }
    }
    MelCat::$lists[$rid] = $list;
    if ($asked || $err !== '')
        mel_log(sprintf('pick: %s skip=%d: %d tiles, %.0f ms%s%s%s', $row['genre'], $skip, count($list['tiles']) - $had,
            (microtime(true) - $t) * 1000, $list['st']['end'] !== '' ? ", end: {$list['st']['end']}" : '',
            $err !== '' ? ", failed: $err" : '', $copy ? ', the copy' : ''));
    if ($asked)
        mel_pick_bg_more($err);
    return array('rid' => $rid, 'err' => $err);
}

// --- The next page in the background.

// The next page of the listing of the screen in a process of its own (bg/pick_get.php: php-cgi of the firmware started
// by php_server with exec, as the pass of links_bg.php: nice 19, timeout KILL, the paths in the environment, one '&'),
// its reply in a file of tmp_dir taken by a tick of the screen (mel_pick_bg_poll), so the keys do not wait for the
// request (probe 13.12.2026: exec 8-19 ms, the file in ~0.4 s). With no php-cgi, no exec, after a process that died
// or a reply that failed where pick_more got the page: the page in pick_more as before (view_pick.php).
// The script and the file names of tmp_dir: the reply of a job (with the pid of php_server and its number: that of a
// job let go is never taken for another one; those before cleared at each start), the output of php-cgi and of
// timeout (of the last job only). Tests may define the script first.
if (!defined('MEL_PICK_BG_SCRIPT'))
    define('MEL_PICK_BG_SCRIPT', 'pick_get.php');
define('MEL_PICK_BG_RES', 'pick_bg_');
define('MEL_PICK_BG_OUT', 'pick_bg.log');
// The process is killed past this many s (its curl gives up within MEL_CATV_GRID_S); no reply this long after the
// start - it died.
define('MEL_PICK_BG_KILL_S', 10);
define('MEL_PICK_BG_DEAD_S', 12);
// A bigger reply file is not read: the body is cut at MEL_CAT_MAX_BYTES, its line before it is short.
define('MEL_PICK_BG_RES_MAX', 1052672);
// Pages of repeats only (no new id: a server of the same page at any skip) asked in a row with no key, past it the end
// "repeats": one more than the pages the filter may take all of (those end on the one past MEL_CAT_FILTER_PAGES).
define('MEL_PICK_BG_REPEATS', MEL_CAT_FILTER_PAGES + 1);

class MelPickBg
{
    // Why the background is not used in this php_server: null not known yet, '' it is (mel_pick_bg_why); 'exec
    // failed', 'died' after a job that failed so; 'failed' - a reply failed in transport and pick_more got its page
    // (mel_pick_bg_more).
    /** @var string|null */
    public static $why = null;
    // The jobs this php_server started: the number of the file of the next one.
    /** @var int */
    public static $gen = 0;
    // The page on its way, null none (one at a time: the listing of a pick is one): of the screen url, the listing
    // rid at skip, its path (mel_cat_page_path), the file of the reply, started t0 (microtime), the frames of its tiles on
    // the screen (frames: view_pick.php), the pages in a row before it the filter took all of (cut), of repeats only (rep).
    /** @var array{url: string, rid: string, skip: int, path: string, file: string, t0: float, frames: bool, cut: int, rep: int}|null */
    public static $job = null;
    // The reply of the last job failed (mel_pick_bg_poll: failed), '' none: 'transport' - not read, an error of curl
    // (no connection, its CA, past the limit), 'http' - the server answered with a status not 200, or a timeout once
    // connected (curl 28: a slow page). No job till the page is asked by pick_more (mel_pick_bg_more) or the job let go
    // (mel_pick_bg_forget).
    /** @var string */
    public static $failed = '';
}

// Can php_server start the job: '' yes, else why not (mel_pg_bg_can of links_bg.php: no exec, no tmp_dir, no php-cgi,
// no script; then 'exec failed', 'died', 'failed'). Looked at once in php_server; a line of the log of why not.
/**
 * @return string
 */
function mel_pick_bg_why()
{
    if (MelPickBg::$why !== null)
        return MelPickBg::$why;
    $why = mel_pg_bg_can(MEL_PICK_BG_SCRIPT);
    MelPickBg::$why = $why;
    if ($why !== '')
        mel_log("pick: bg: off, $why; the pages in pick_more");
    return $why;
}

// Listing $rid asks its first page anew at the next mel_cat_more: past MEL_CAT_STATE_TTL (mel_cat_expired) with no fresh
// copy of the first page. A reply of the page at its skip is not taken then (mel_cat_more asks skip=0: MEL_CAT_WAIT,
// as if the filter took all): such a page in pick_more, the listing anew there.
/**
 * @param string $rid
 * @return bool
 */
function mel_pick_bg_anew($rid)
{
    $st = MelCat::$lists[$rid]['st'];
    return mel_cat_expired($st) && !mel_cat_is_fresh(mel_cat_page_cached($st['row'], 0));
}

// The next page of listing $rid of screen $url started in the background (MelPickBg::$job, $cut: the pages in a row
// before it the filter took all of, $rep: of repeats only): the files of the jobs before out, mel_pg_bg_exec
// (links_bg.php: nice 19, timeout KILL past MEL_PICK_BG_KILL_S) with the request of mel_cat_req (within MEL_CATV_GRID_S,
// as a page of mel_pick_load) in the environment. No listing, its end, a job on its way, a reply that failed not asked again in pick_more yet
// (MelPickBg::$failed), the listing to begin anew (mel_pick_bg_anew), no background (mel_pick_bg_why): nothing. exec
// failed: none in this php_server from now. A line of the log: the blob, skip, the ms of the start; no URL. -> started.
/**
 * @param string $url
 * @param string $rid
 * @param int $cut
 * @param int $rep
 * @return bool
 */
function mel_pick_bg_start($url, $rid, $cut = 0, $rep = 0)
{
    $t = microtime(true);
    if (MelPickBg::$job || MelPickBg::$failed !== '' || !isset(MelCat::$lists[$rid]) ||
        MelCat::$lists[$rid]['st']['end'] !== '' || mel_pick_bg_anew($rid) || mel_pick_bg_why() !== '')
        return false;
    $st = MelCat::$lists[$rid]['st'];
    $tmp = mel_tmp_dir();
    $old = glob("$tmp/" . MEL_PICK_BG_RES . '*');
    foreach (array_merge(is_array($old) ? $old : array(), array("$tmp/" . MEL_PICK_BG_OUT)) as $f)
    {
        if (is_file($f))
            unlink($f);
    }
    $file = "$tmp/" . MEL_PICK_BG_RES . getmypid() . '_' . ++MelPickBg::$gen;
    $path = mel_cat_page_path($st['row'], $st['skip']);
    $q = mel_cat_req($path, MEL_CATV_GRID_S, MEL_CAT_MAX_BYTES);
    $env = array('MEL_BG_URL' => $q[0], 'MEL_BG_CONNECT' => strval($q[1]), 'MEL_BG_TOTAL' => strval($q[2]),
        'MEL_BG_MAX' => strval($q[3]), 'MEL_BG_RES' => $file, 'MEL_BG_NICE' => is_file(MEL_PG_BG_BIN . '/nice') ? '1' : '0',
        'MEL_BG_PHP' => MEL_PG_BG_PHP, 'MEL_BG_INI' => MEL_PG_BG_DIR, 'MEL_BG_SCRIPT' => MEL_PG_BG_DIR . '/' . MEL_PICK_BG_SCRIPT,
        'MEL_BG_OUT' => "$tmp/" . MEL_PICK_BG_OUT);
    $rc = mel_pg_bg_exec($env, MEL_PICK_BG_KILL_S);
    if ($rc !== 0)
    {
        MelPickBg::$why = 'exec failed';
        mel_log("pick: bg: off, exec rc $rc; the pages in pick_more");
        return false;
    }
    MelPickBg::$job = array('url' => $url, 'rid' => $rid, 'skip' => $st['skip'], 'path' => $path, 'file' => $file,
        't0' => microtime(true), 'frames' => false, 'cut' => $cut, 'rep' => $rep);
    mel_log(sprintf('pick: bg: %s skip=%d asked, %.0f ms', $st['row']['genre'], $st['skip'], (microtime(true) - $t) * 1000));
    return true;
}

// The job on its way let go ($why for the log): its reply is never taken, its file (and the .part of it) out if there;
// the process ends by itself (a file it writes later: out at the next start). A reply that failed not asked again
// (MelPickBg::$failed) forgotten too: the next listing with the background.
/**
 * @param string $why
 * @return void
 */
function mel_pick_bg_forget($why)
{
    MelPickBg::$failed = '';
    $job = MelPickBg::$job;
    if (!$job)
        return;
    MelPickBg::$job = null;
    foreach (array($job['file'], $job['file'] . '.part') as $f)
    {
        if (is_file($f))
            unlink($f);
    }
    mel_log(sprintf('pick: bg: skip=%d let go, %s', $job['skip'], $why));
}

// The job on its way not of listing $rid at its skip now (another filter, the listing begun anew, at its end, gone): let
// go. -> a job of it on its way.
/**
 * @param string $rid
 * @return bool
 */
function mel_pick_bg_check($rid)
{
    $job = MelPickBg::$job;
    if (!$job)
        return false;
    if ($job['rid'] === $rid && isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['st']['skip'] === $job['skip'] &&
        MelCat::$lists[$rid]['st']['end'] === '')
        return true;
    mel_pick_bg_forget($job['rid'] === $rid ? 'the listing moved on' : 'another listing');
    return false;
}

// The reply in file $file of a job (mel_net_get_file), the file out -> array(HTTP code, body, err, connected, s) as a
// reply of mel_http_get_req; null not read (too big, no line of the reply).
/**
 * @param string $file
 * @return array{int, string, string, bool, float}|null
 */
function mel_pick_bg_reply($file)
{
    $size = intval(filesize($file));
    $raw = $size > 0 && $size <= MEL_PICK_BG_RES_MAX ? strval(file_get_contents($file)) : '';
    unlink($file);
    $nl = strpos($raw, "\n");
    $h = $nl !== false ? json_decode(substr($raw, 0, $nl), true) : null;
    if (!is_array($h) || !isset($h['v'], $h['code'], $h['err'], $h['connected'], $h['s']) || $h['v'] !== 2 ||
        !is_int($h['code']) || !is_string($h['err']))
        return null;
    $body = strval(substr($raw, $nl + 1));
    unset($raw);
    return array($h['code'], $body, $h['err'], (bool) $h['connected'], floatval($h['s']));
}

// The page of reply $reply of path $path (mel_pick_bg_reply) into listing $rid, as a page of mel_pick_load: mel_cat_more
// with the reply ready (no request; the cache, the filter of the hidden, the end as of any page; $pages: as there, the
// pages the filter may take all of yet). A line of the log of the blob, no titles. -> n: the new tiles; err: of
// mel_cat_more, MEL_CAT_WAIT - no tile of the page, the next one not asked; cut: the filter took all of the new ones of
// it (a page of repeats only: not).
/**
 * @param string $rid
 * @param string $path
 * @param array{int, string, string, bool, float} $reply
 * @param int $pages
 * @return array{n: int, err: string, cut: bool}
 */
function mel_pick_take($rid, $path, $reply, $pages)
{
    $list = MelCat::$lists[$rid];
    $had = count($list['tiles']);
    $seen = count($list['st']['seen']);
    $skip = $list['st']['skip'];
    $ready = array($path => $reply);
    unset($reply);
    $res = mel_cat_more($list['st'], MEL_CATV_GRID_S, $pages, null, $ready);
    unset($ready);
    mel_catv_add($list, $res);
    $list['stale'] = $list['stale'] || $res['stale'];
    MelCat::$lists[$rid] = $list;
    $n = count($list['tiles']) - $had;
    mel_log(sprintf('pick: %s skip=%d (bg): %d tiles%s%s', $list['st']['row']['genre'], $skip, $n,
        $list['st']['end'] !== '' ? ", end: {$list['st']['end']}" : '',
        $res['err'] !== '' ? ($res['err'] === MEL_CAT_WAIT ? ', the filter took all' : ", failed: {$res['err']}") : ''));
    return array('n' => $n, 'err' => $res['err'], 'cut' => $n === 0 && count($list['st']['seen']) > $seen);
}

// The job of listing $rid now -> array(how, the new tiles, err): none (no job of it: mel_pick_bg_check); anew (the
// listing to begin anew, mel_pick_bg_anew: the job let go, its reply not taken; the page in pick_more); wait (no reply
// yet; a page the filter took all of: the next one asked at once, as mel_cat_more, MEL_CAT_FILTER_PAGES of them in a
// row past the first at most - then the end "filter" of mel_cat_more; a page of repeats only too, past
// MEL_PICK_BG_REPEATS in a row - the end "repeats"); died (no reply MEL_PICK_BG_DEAD_S after the
// start: none in this php_server from now, a line with the output of php-cgi); failed (the reply not read, with an
// error of curl - the background in php-cgi may not reach the server where php_server does -, or not 200: not taken,
// the page in pick_more, MelPickBg::$failed; err: why); took - the reply into the listing (mel_pick_take; err '' - tiles or
// the end, else a failure of the page; wait - the next not started).
/**
 * @param string $rid
 * @return array{string, int, string}
 */
function mel_pick_bg_poll($rid)
{
    $job = MelPickBg::$job;
    if (!$job || !mel_pick_bg_check($rid))
        return array('none', 0, '');
    if (mel_pick_bg_anew($rid))
    {
        mel_pick_bg_forget('the listing past MEL_CAT_STATE_TTL, anew in pick_more');
        return array('anew', 0, '');
    }
    clearstatcache();
    if (!is_file($job['file']))
    {
        $ago = microtime(true) - $job['t0'];
        if ($ago >= 0 && $ago < MEL_PICK_BG_DEAD_S)
            return array('wait', 0, '');
        MelPickBg::$job = null;
        MelPickBg::$why = 'died';
        mel_log(sprintf('pick: bg: skip=%d no reply in %d s (died?); the pages in pick_more%s', $job['skip'],
            MEL_PICK_BG_DEAD_S, mel_pg_bg_out_tail(MEL_PICK_BG_OUT)));
        return array('died', 0, '');
    }
    MelPickBg::$job = null;
    $reply = mel_pick_bg_reply($job['file']);
    $err = $reply === null ? 'bad' : ($reply[2] !== '' ? $reply[2] : ($reply[0] !== 200 ? "HTTP {$reply[0]}" : ''));
    if ($reply === null || $err !== '')
    {
        // A timeout once connected (curl 28: a page not built in time, the server builds it on) - as a status of it.
        MelPickBg::$failed = $reply === null || ($reply[2] !== '' && !(strpos($reply[2], 'curl 28:') === 0 && $reply[3])) ?
            'transport' : 'http';
        mel_log(sprintf('pick: bg: skip=%d failed (%s); the page in pick_more', $job['skip'],
            $reply === null ? 'a reply not read' : $err));
        return array('failed', 0, $err);
    }
    $r = mel_pick_take($rid, $job['path'], $reply, MEL_CAT_FILTER_PAGES - $job['cut']);
    if ($r['err'] !== MEL_CAT_WAIT)
        return array('took', $r['n'], $r['err']);
    // A page of repeats only (no new id): past MEL_PICK_BG_REPEATS of them in a row - the end, no request more.
    $rep = $r['cut'] ? 0 : $job['rep'] + 1;
    if ($rep > MEL_PICK_BG_REPEATS)
    {
        $st = MelCat::$lists[$rid]['st'];
        $st['end'] = 'repeats';
        MelCat::$lists[$rid]['st'] = $st;
        mel_log(sprintf('pick: bg: skip=%d end: repeats, %d pages of repeats only in a row', $job['skip'], $rep));
        return array('took', $r['n'], '');
    }
    if (!mel_pick_bg_start($job['url'], $rid, $job['cut'] + ($r['cut'] ? 1 : 0), $rep))
        return array('took', $r['n'], MEL_CAT_WAIT);
    mel_pick_bg_frames($job['frames']);
    return array('wait', $r['n'], '');
}

// The page asked by pick_more after a reply of the background that failed (MelPickBg::$failed; $err of mel_pick_load,
// '' got): got after a failure of transport - the background off in this php_server (its process does not reach what
// php_server does: curl, its CA, the network), a line of the log; after a status of the server (a 502, a 429 once: the
// lead 13.12.2026) or its timeout once connected (curl 28), not got either - the background stays (the next page with
// it again). None failed: nothing.
/**
 * @param string $err
 * @return void
 */
function mel_pick_bg_more($err)
{
    $failed = MelPickBg::$failed;
    if ($failed === '')
        return;
    MelPickBg::$failed = '';
    if ($err !== '' || $failed !== 'transport')
    {
        mel_log($err !== '' ? "pick: bg: pick_more failed too ($err), the background stays" :
            'pick: bg: pick_more got the page of a status of the server, the background stays');
        return;
    }
    MelPickBg::$why = 'failed';
    mel_log('pick: bg: off, a reply failed where pick_more got the page; the pages in pick_more');
}

// The frames of the page on its way on the screen ($on) or not (MelPickBg::$job frames; none on its way: nothing).
/**
 * @param bool $on
 * @return void
 */
function mel_pick_bg_frames($on)
{
    $job = MelPickBg::$job;
    if (!$job)
        return;
    $job['frames'] = $on;
    MelPickBg::$job = $job;
}
