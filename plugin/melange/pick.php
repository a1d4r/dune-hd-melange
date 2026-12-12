<?php
// The data of the screen "Что посмотреть" (a filter of the catalog on the server, the service custom.pick of
// AIOMetadata): the tables of its fields, the state of the filter (MelPickState), the file data_dir/pick.json of the
// last choice, the type on the way in, the change of type, the reset, the blob of the address, the row of a blob and the
// listing of the screen (one in MelCat::$lists). No screen here. Needs main.php (mel_data_dir, mel_write_file, mel_log),
// catalog.php and view_catalog.php (mel_cat_more, MelCat). PHP 5.3.6, firmware API only. Types in the PHPDoc:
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
// 3, the last 5, the decades, before 1980), r - the rating of TMDB from (75: 7.5), c - the countries (nordic: DK, FI,
// IS, NO, SE), s - the order (by rating, popular, new first).
/**
 * @return array{y: list<string>, r: list<string>, c: list<string>, s: list<string>}
 */
function mel_pick_opts()
{
    return array('y' => array('1', '3', '5', '2020s', '2010s', '2000s', '1990s', '1980s', 'old'),
        'r' => array('6', '7', '75', '8'),
        'c' => array('us', 'gb', 'ru', 'fr', 'de', 'it', 'es', 'kr', 'jp', 'cn', 'in', 'ca', 'au', 'tr', 'nordic'),
        's' => array('rate', 'pop', 'new'));
}

// The state of the first way in (no pick.json): the movies, no condition, by rating.
/**
 * @return MelPickState
 */
function mel_pick_state0()
{
    return array('type' => 'movie', 'g' => array(), 'y' => '', 'r' => '', 'c' => array(), 's' => 'rate');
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
// a country), the default of the field (a type not of the five - the movies, an order - by rating); the genres by the
// table of the type of the address. $dropped: the fields not taken as they were, for the log ('' none).
/**
 * @param mixed $j
 * @param string $dropped
 * @return MelPickState
 */
function mel_pick_norm($j, &$dropped)
{
    $st = mel_pick_state0();
    $o = mel_pick_opts();
    $j = is_array($j) ? $j : array();
    $bad = array();
    $types = mel_pick_types();
    $t = isset($j['type']) ? mel_pick_one($j['type'], array_keys($types)) : null;
    if ($t !== null)
        $st['type'] = $t;
    elseif (array_key_exists('type', $j))
        $bad[] = 'type';
    if (array_key_exists('g', $j))
    {
        $st['g'] = mel_pick_pick($j['g'], mel_pick_genres(mel_pick_addr($st['type'])));
        if (!is_array($j['g']) || count($st['g']) !== count($j['g']))
            $bad[] = 'g';
    }
    if (array_key_exists('c', $j))
    {
        $st['c'] = mel_pick_pick($j['c'], $o['c']);
        if (!is_array($j['c']) || count($st['c']) !== count($j['c']))
            $bad[] = 'c';
    }
    foreach (array('y', 'r', 's') as $k)
    {
        if (!array_key_exists($k, $j))
            continue;
        $x = $j[$k] === '' && $k !== 's' ? '' : mel_pick_one($j[$k], $o[$k]);
        if ($x !== null)
            $st[$k] = $x;
        else
            $bad[] = $k;
    }
    $dropped = implode(', ', $bad);
    return $st;
}

// The state $st of the type $type (mel_pick_types; another - $st as it is): of another type of the address the genres
// not in its table go; the years, the rating, the countries and the order stay.
/**
 * @param MelPickState $st
 * @param string $type
 * @return MelPickState
 */
function mel_pick_retype($st, $type)
{
    $types = mel_pick_types();
    if (!isset($types[$type]))
        return $st;
    $st['type'] = $type;
    $st['g'] = mel_pick_pick($st['g'], mel_pick_genres($types[$type]['addr']));
    return $st;
}

// The state $st with no condition (the genres, the years, the rating, the countries); the type and the order stay.
/**
 * @param MelPickState $st
 * @return MelPickState
 */
function mel_pick_reset($st)
{
    $st['g'] = array();
    $st['y'] = '';
    $st['r'] = '';
    $st['c'] = array();
    return $st;
}

// The canonical blob of the filter $st (the contract of custom.pick): the kind, g - the genres by number up, y - the
// years, r - the rating, c - the countries by code up, s - the order (none: by rating), by "." in this order, an empty
// field left out; only of the tables here (a value not in them dropped), once each. Another spelling the server gives
// as an empty list with no error.
/**
 * @param MelPickState $st
 * @return string
 */
function mel_pick_blob($st)
{
    $types = mel_pick_types();
    $t = isset($types[$st['type']]) ? $types[$st['type']] : $types['movie'];
    $o = mel_pick_opts();
    $f = array($t['kind']);
    $g = mel_pick_pick($st['g'], mel_pick_genres($t['addr']));
    sort($g, SORT_NUMERIC);
    if ($g)
        $f[] = 'g' . implode('-', $g);
    $y = mel_pick_one($st['y'], $o['y']);
    if ($y !== null)
        $f[] = 'y' . $y;
    $r = mel_pick_one($st['r'], $o['r']);
    if ($r !== null)
        $f[] = 'r' . $r;
    $c = mel_pick_pick($st['c'], $o['c']);
    sort($c, SORT_STRING);
    if ($c)
        $f[] = 'c' . implode('-', $c);
    $s = mel_pick_one($st['s'], $o['s']);
    if ($s === 'pop' || $s === 'new')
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

// The text of pick.json of the state $st; '' if json_encode failed.
/**
 * @param MelPickState $st
 * @return string
 */
function mel_pick_json($st)
{
    $j = json_encode(array_merge(array('v' => MEL_PICK_V), $st));
    return is_string($j) ? $j : '';
}

// The state $st chosen: in memory (MelPick::$state, no longer the first way in) and in pick.json; false - not written
// (logged), the choice lives in memory till php_server starts again.
/**
 * @param MelPickState $st
 * @return bool
 */
function mel_pick_save($st)
{
    MelPick::$state = $st;
    MelPick::$first = false;
    $path = mel_pick_path();
    $data = mel_pick_json($st);
    $ok = $path !== '' && $data !== '' && mel_write_file($path, $data);
    if (!$ok)
        mel_log('pick: ' . MEL_PICK_FILE . ' not written, the choice kept in memory');
    return $ok;
}

// --- The row and its listing.

// The row of the pick $blob (mel_pick_blob) of the type of the address $type (movie, series): id custom.pick.<type>, the
// blob its genre (mel_cat_page_path: genre=<blob>&skip=N); a rid of its own for every blob (sid, mel_catv_rid) and a copy
// of its first page only (page1, mel_cat_more): each change of the filter is a new blob, its pages further on would push
// the copies of the rows out of MEL_CAT_CACHE_FILES. The server pages by MEL_CAT_PICK_PAGE (page20): a shorter page
// is the end. null: another type, a blob not of [a-z0-9.-].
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
        $row['page20'] = true;
    }
    return $row;
}

// The row of the filter $st (mel_pick_row of its type of the address and its blob).
/**
 * @param MelPickState $st
 * @return MelCatRow|null
 */
function mel_pick_row_of($st)
{
    return mel_pick_row(mel_pick_addr($st['type']), mel_pick_blob($st));
}

// The listing of the row of a pick $row (mel_pick_row) in MelCat::$lists, loaded to $want tiles or its end within
// MEL_CATV_GRID_S from $start (one operation of the screen; the requests by what is left, none under MEL_CATV_MIN_S). It
// is the one listing of a pick there: that of another blob goes. $anew (the wall from its start): a listing older than
// MEL_CAT_FRESH (in memory, restored after a restart of php_server, mel_catv_list_restore, or of a copy after a failure)
// or ended empty (a failure of the server is an empty reply too, a page in the middle as well) begins anew, its tiles
// to MelCat::$on_screen for the screen built of them. -> rid: of the listing; err: '' (all asked for, or the end), of
// mel_cat_more (none got: a failure; got from the copy: stale of the listing) or 'out of time'. Nothing found (an empty
// reply, a blob not canonical, the filter took all): no tile, the end, no err. A line of the log of the blob, no
// titles.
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
        if (strval($r) !== $rid && isset($l['st']['row']['sid']) &&
            $l['st']['row']['id'] === 'custom.pick.' . $l['st']['row']['type'])
            unset(MelCat::$lists[$r]);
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
    return array('rid' => $rid, 'err' => $err);
}
