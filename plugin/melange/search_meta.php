<?php
// The meta of a short tile of the search screen (view_search.php). A tile of the suggestions is short while no page of
// the full search had it (its id is not in seen of its listing): often no description, no background, never the
// runtime, the age, the cast. Not told by an empty description: some titles have none anywhere. The tick with the focus
// resting on it (mel_srch_tile_step) asks the meta of its title in the background (bg/meta_get.php), one at a time in
// php_server; the reply stays in memory by the title, and mel_srch_meta_fill completes the short tiles by it: when it
// comes and when a row is laid later (mel_srch_apply). A tile completed is still short: its id is not put in seen,
// mel_srch_merge_next would add the title of the next page beside it.
// Its card on the screen changes once: the state of the screen keeps the tile the shell took the panel of (short of
// MelSrch), the panels are cleared when the tile under the focus is not that one any more.
// A job of its own: a new letter does not let it go, a failure of it is of its title alone and turns off nothing of the
// search (MelSrchBg::$why). With no background nothing is asked: a synchronous request would hold the remote.
// Needs catalog.php (mel_cat_req, mel_cat_reply, mel_cat_tile, the limits), catalog_card.php (MEL_CARD_META_TOTAL),
// card_meta.php (mel_cm_id, mel_cm_same, mel_cm_max_bytes), view_catalog.php (MelCat, mel_catv_tile_id), net.php
// (mel_net_read_file), platform.php (mel_tmp_dir, mel_pg_bg_can, mel_pg_bg_exec, mel_pg_bg_env, mel_pg_bg_out_tail),
// main.php (mel_log). PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The script, the names of its files in tmp_dir (not of MEL_SRCH_BG_RES: mel_srch_bg_start does not clear them), the
// body bg/meta_get.php writes for a title the server does not know.
if (!defined('MEL_SRCH_META_SCRIPT'))
    define('MEL_SRCH_META_SCRIPT', 'meta_get.php');
define('MEL_SRCH_META_RES', 'srch_meta_');
define('MEL_SRCH_META_OUT', 'srch_meta.log');
define('MEL_SRCH_META_NONE', '{"meta":null}');
// The request of a movie takes this many s at most (MEL_CARD_META_TOTAL of the card when longer), of a series
// MEL_CM_SERIES_TOTAL; the process is killed 2 s past it, its reply is waited for 3 s past it.
define('MEL_SRCH_META_S', 6);
// A bigger reply file is not read: the body is cut at MEL_CAT_MAX_BYTES (of a series - its episodes dropped), its line
// before it is short.
define('MEL_SRCH_META_RES_MAX', MEL_CAT_MAX_BYTES + 4096);
// The titles kept in memory at most, and for how long a failure that may pass (the net, a timeout, 429, 5xx) is: the
// title is not asked again. A meta, and a title the server does not know - MEL_CAT_FRESH.
define('MEL_SRCH_META_N', 40);
define('MEL_SRCH_META_FAIL_S', 60);

class MelSrchMeta
{
    // Why the background of the meta is not used in this php_server: null not known yet, '' it is (mel_srch_meta_why).
    /** @var string|null */
    public static $why = null;
    // The number of the last job of this php_server (in the name of its file).
    /** @var int */
    public static $gen = 0;
    // The job on its way, null none: the title (mel_srch_meta_key), the file of the reply, the start (microtime), the
    // deadline of the reply in s from it.
    /** @var array{key: string, file: string, t0: float, dead: int}|null */
    public static $job = null;
    // The titles asked, by mel_srch_meta_key, the last at the end: the tile of the meta (null - none: a failure), when
    // and for how long it is kept, s.
    /** @var array<string, array{t: int, ttl: int, tile: MelCatTile|null}> */
    public static $mem = array();
}

// The title of tile $t as its meta is asked and kept: "<type>:<mel_cm_id>"; '' nothing to ask by.
/**
 * @param MelCatTile $t
 * @return string
 */
function mel_srch_meta_key($t)
{
    $id = mel_cm_id($t);
    return $id !== '' ? $t['type'] . ':' . $id : '';
}

// Can php_server start the job of a meta: '' yes, else why not; looked at once, a line of the log of why not.
/**
 * @return string
 */
function mel_srch_meta_why()
{
    if (MelSrchMeta::$why === null)
    {
        MelSrchMeta::$why = mel_pg_bg_can(MEL_SRCH_META_SCRIPT);
        if (MelSrchMeta::$why !== '')
            mel_log('search: meta: off, ' . MelSrchMeta::$why);
    }
    return MelSrchMeta::$why;
}

// The entry of title $key (mel_srch_meta_key) in memory, its time not over (the clock gone back is not trusted); null
// none: the title may be asked.
/**
 * @param string $key
 * @return array{t: int, ttl: int, tile: MelCatTile|null}|null
 */
function mel_srch_meta_known($key)
{
    if (!isset(MelSrchMeta::$mem[$key]))
        return null;
    $m = MelSrchMeta::$mem[$key];
    if (time() >= $m['t'] && time() - $m['t'] < $m['ttl'])
        return $m;
    unset(MelSrchMeta::$mem[$key]);
    return null;
}

// The meta of tile $t asked in the background (MelSrchMeta::$job): the files of the jobs before out (of this php_server,
// of another one past the deadline of any request: a newer one may be a reply it has not taken yet), mel_pg_bg_exec with
// the request of the own card (mel_cm_get: the path, the bytes at most). A job on its way, nothing to ask by, no
// background: nothing. exec failed: none in this php_server from now. A line of the log.
/**
 * @param MelCatTile $t
 * @return void
 */
function mel_srch_meta_start($t)
{
    $key = mel_srch_meta_key($t);
    if ($key === '' || MelSrchMeta::$job || mel_srch_meta_why() !== '')
        return;
    $series = $t['type'] === 'series';
    $q = mel_cat_req('meta/' . $t['type'] . '/' . mel_cm_id($t) . '.json',
        $series ? MEL_CM_SERIES_TOTAL : max(MEL_CARD_META_TOTAL, MEL_SRCH_META_S), mel_cm_max_bytes($series));
    $tmp = mel_tmp_dir();
    $own = "$tmp/" . MEL_SRCH_META_RES . getmypid() . '_';
    $dead = time() - max(MEL_CM_SERIES_TOTAL, MEL_CARD_META_TOTAL, MEL_SRCH_META_S) - 3;
    $old = glob("$tmp/" . MEL_SRCH_META_RES . '*');
    foreach (array_merge(is_array($old) ? $old : array(), array("$tmp/" . MEL_SRCH_META_OUT)) as $f)
    {
        // Another php_server may take its reply between these calls.
        $mine = strpos($f, $own) === 0 || $f === "$tmp/" . MEL_SRCH_META_OUT;
        if (is_file($f) && ($mine || intval(@filemtime($f)) < $dead))
            @unlink($f);
    }
    $file = $own . ++MelSrchMeta::$gen;
    $env = mel_pg_bg_env(MEL_SRCH_META_SCRIPT, $file, $q[1], $q[2], $q[3],
        array('MEL_BG_URL' => $q[0], 'MEL_BG_NODES' => strval(MEL_CAT_MAX_NODES)), "$tmp/" . MEL_SRCH_META_OUT);
    $rc = mel_pg_bg_exec($env, intval($q[2]) + 2);
    if ($rc !== 0)
    {
        MelSrchMeta::$why = 'exec failed';
        mel_log("search: meta: off, exec rc $rc");
        return;
    }
    MelSrchMeta::$job = array('key' => $key, 'file' => $file, 't0' => microtime(true), 'dead' => intval($q[2]) + 3);
    mel_log("search: meta: $key asked");
}

// The reply of the job on its way taken into memory (MelSrchMeta::$mem, MEL_SRCH_META_N titles at most, the oldest go):
// the tile of the meta; none - no reply by the deadline, a failure (mel_cat_reply), a title the server does not know, the
// meta of another title (mel_cm_same). No line of the log of a wait. A tile came: the short tiles of its title in the
// rows of all the search screens completed (mel_srch_meta_fill), whatever screen asked it. The panel of such a tile may
// be in the shell though no tick saw the focus on it (passed by faster than a tick): of a tile not in short of its
// screen in $screens (MelSrch::$screens) yet the tile as it was goes there.
/**
 * @param array<string, MelSrchScreen> $screens
 * @param-out array<string, MelSrchScreen> $screens
 * @return void
 */
function mel_srch_meta_poll(&$screens)
{
    $job = MelSrchMeta::$job;
    if (!$job)
        return;
    clearstatcache();
    $there = is_file($job['file']);
    $age = microtime(true) - $job['t0'];
    if (!$there && $age >= 0 && $age < $job['dead'])
        return;
    MelSrchMeta::$job = null;
    $key = $job['key'];
    list($type, $id) = explode(':', $key, 2);
    $r = $there ? mel_net_read_file($job['file'], MEL_SRCH_META_RES_MAX) : null;
    $tile = null;
    $err = 'timeout';
    if (!$there)
        mel_log("search: meta: $key: no reply in {$job['dead']} s" . mel_pg_bg_out_tail(MEL_SRCH_META_OUT));
    elseif ($r === null)
    {
        $err = 'bad';
        mel_log("search: meta: $key: the reply not read");
    }
    elseif ($r[0] === 200 && $r[1] === MEL_SRCH_META_NONE)
    {
        $err = 'notfound';
        mel_log("search: meta: $key: the server does not know it");
    }
    else
    {
        $g = mel_cat_reply($r, "meta $key", 'meta', true);
        $err = $g['err'];
        if ($err === '' && !mel_cm_same($g['list'], $id))
        {
            $err = 'other';
            mel_log("search: meta: $key: of another title");
        }
        if ($err === '')
            $tile = mel_cat_tile($g['list'], $type);
    }
    unset(MelSrchMeta::$mem[$key]);
    MelSrchMeta::$mem[$key] = array('t' => time(),
        'ttl' => in_array($err, array('', 'notfound', 'other'), true) ? MEL_CAT_FRESH : MEL_SRCH_META_FAIL_S, 'tile' => $tile);
    if (count(MelSrchMeta::$mem) > MEL_SRCH_META_N)
        MelSrchMeta::$mem = array_slice(MelSrchMeta::$mem, -MEL_SRCH_META_N, MEL_SRCH_META_N, true);
    if ($tile === null)
        return;
    foreach (MelCat::$lists as $rid => $list)
    {
        $id = isset($list['st']['row']['srch']) ? $list['st']['row']['srch'] : '';
        if (!isset($screens[$id]))
            continue;
        foreach (mel_srch_meta_fill($list) as $k => $was)
        {
            $item = mel_catv_tile_id("$rid:$k");
            if (!isset($screens[$id]['short'][$item]))
                $screens[$id]['short'][$item] = $was;
        }
        MelCat::$lists[$rid] = $list;
    }
}

// Whether tile $t of listing $list of the search screen is short (the head of this file).
/**
 * @param MelCatList $list
 * @param MelCatTile $t
 * @return bool
 */
function mel_srch_tile_short($list, $t)
{
    return !isset($list['st']['seen'][$t['id']]);
}

// Tile $t completed by the tile $m of the meta of its title. Its own stay: the ids (the three of them decide what the
// releases are looked for by, mel_cat_rel_tmdb), the type, the name, the year and the poster it is on the screen with,
// the ratings and the votes it has. The rest is of the meta; what the meta has empty stays.
/**
 * @param MelCatTile $t
 * @param MelCatTile $m
 * @return MelCatTile
 */
function mel_srch_meta_tile($t, $m)
{
    $own = array('id', 'imdb_id', '_tmdbId', 'type', 'name', 'year', 'poster');
    foreach (array('imdbRating', 'kpRating', 'kpVotes') as $f)
    {
        if ($t[$f])
            $own[] = $f;
    }
    foreach ($m as $f => $v)
    {
        if ($v && !in_array($f, $own, true))
            $t[$f] = $v;
    }
    return $t;
}

// The short tiles of listing $list whose title has a meta in memory completed (mel_srch_meta_tile), found by the title
// of the tile, not by its key (it may be the id of another title: mel_catv_list). No request. -> the tiles changed as
// they were, by their keys.
/**
 * @param MelCatList $list
 * @param-out MelCatList $list
 * @return array<int|string, MelCatTile>
 */
function mel_srch_meta_fill(&$list)
{
    $out = array();
    foreach ($list['tiles'] as $k => $t)
    {
        $key = mel_srch_meta_key($t);
        $m = $key !== '' && mel_srch_tile_short($list, $t) ? mel_srch_meta_known($key) : null;
        if (!$m || !$m['tile'])
            continue;
        $new = mel_srch_meta_tile($t, $m['tile']);
        if ($new === $t)
            continue;
        $out[$k] = $t;
        $list['tiles'][$k] = $new;
    }
    return $out;
}
