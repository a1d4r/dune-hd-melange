<?php
// The background search of the search screen ("srch:<id>", view_search.php): bg/search_get.php in a process of its own
// (php-cgi started by php_server with mel_pg_bg_exec, as pick.php: nice 19, timeout KILL, the request in the
// environment, not in the command line), one GET of the first page of movies and one of series at once (curl_multi
// with the options of net.php), its reply in one file of tmp_dir named by the pid of php_server and the job number
// (MelSrchBg::$gen). A letter changes the query - the job is let go (its reply, arriving later, is deleted, not
// shown); a tick of the view timer polls the file of the current job, the deadline is MEL_CAT_TOTAL (15 s) - the error of
// the server. The answers of the last MEL_SRCH_CACHE_N queries are kept in memory by the normalized query (the first
// pages themselves stay in the cache of catalog.php): the status of each type (rows, empty, failed). The query is in
// no log and no file name; the log gets its length and the state only. Needs catalog.php (mel_cat_search_row,
// mel_cat_page_path, mel_cat_req, mel_cat_more, mel_cat_reply, the cache), view_catalog.php (MelCat, mel_catv_*),
// links_bg.php (mel_pg_bg_can, mel_pg_bg_exec), main.php (mel_log, mel_tr, microtime functions), view_search.php
// (MelSrch). PHP 5.3.6, firmware API only.

// The script of the job (bg/search_get.php) and the names of its files in tmp_dir: the reply (the pid of php_server and
// the job number: the reply of a job let go is never taken for another one), the output of php-cgi and of timeout.
if (!defined('MEL_SRCH_BG_SCRIPT'))
    define('MEL_SRCH_BG_SCRIPT', 'search_get.php');
define('MEL_SRCH_BG_RES', 'srch_bg_');
define('MEL_SRCH_BG_OUT', 'srch_bg.log');
// The process is killed past this many s (its curl gives up within MEL_CAT_TOTAL); the deadline of a reply is
// MEL_CAT_TOTAL.
define('MEL_SRCH_BG_KILL_S', MEL_CAT_TOTAL + 1);
// A bigger reply file is not read: two bodies of at most MEL_CAT_MAX_BYTES each, the line of the header and its JSON.
define('MEL_SRCH_BG_RES_MAX', 2 * MEL_CAT_MAX_BYTES + 8192);
// The answers of the last queries in memory (MelSrchCache::$items) at most.
define('MEL_SRCH_CACHE_N', 10);

class MelSrchBg
{
    // Why the background is not used in this php_server: null not known yet, '' it is (mel_srch_bg_why); else the
    // reason of mel_pg_bg_can ('no exec', 'no tmp_dir', 'no php-cgi', 'no script', 'exec failed').
    /** @var string|null */
    public static $why = null;
    // The number of the last job of this php_server (in the name of its file).
    /** @var int */
    public static $gen = 0;
    // The jobs on their way, by number: the screen id, the file of the reply, the start (microtime).
    /** @var array<int, array{id: string, file: string, t0: float}> */
    public static $jobs = array();
    // The jobs let go (a new query, the screen gone, the deadline): the file of a late reply to delete and the time
    // while the process may still write it.
    /** @var array<int, array{file: string, until: float}> */
    public static $gone = array();
}

class MelSrchCache
{
    // The answers of the last queries in memory, by mb_strtolower of mel_cat_query: t (time()), types - status of
    // 'movie' and 'series': 'rows' (the fresh first page is in the cache of catalog.php), 'empty' (answered, no tiles),
    // 'failed' (no reply: an error code or a timeout). The data of rows is not here: the first pages stay in
    // data_dir/catalog.
    /** @var array<string, array{t: int, types: array<string, string>}> */
    public static $items = array();
}

// Can php_server start the job: '' yes, else why not (mel_pg_bg_can of links_bg.php); looked at once, a line of the log
// of why not.
/**
 * @return string
 */
function mel_srch_bg_why()
{
    if (MelSrchBg::$why !== null)
        return MelSrchBg::$why;
    $why = mel_pg_bg_can(MEL_SRCH_BG_SCRIPT);
    MelSrchBg::$why = $why;
    if ($why !== '')
        mel_log("search: bg: off, $why; the search synchronously");
    return $why;
}

// The reply file $file of a job and its .part in the write removed, if there.
/**
 * @param string $file
 * @return void
 */
function mel_srch_bg_rm($file)
{
    foreach (array($file, $file . '.part') as $f)
    {
        if (is_file($f))
            unlink($f);
    }
}

// The file of a job $gen let go: its reply, if there, removed; a late reply is removed by mel_srch_bg_cleanup. The
// process ends by itself (timeout of mel_pg_bg_exec). A line of the log: no query.
/**
 * @param int $gen
 * @param string $why
 * @return void
 */
function mel_srch_bg_abandon($gen, $why)
{
    if (!isset(MelSrchBg::$jobs[$gen]))
        return;
    $job = MelSrchBg::$jobs[$gen];
    unset(MelSrchBg::$jobs[$gen]);
    mel_srch_bg_rm($job['file']);
    MelSrchBg::$gone[$gen] = array('file' => $job['file'], 'until' => microtime(true) + MEL_SRCH_BG_KILL_S + 1);
    mel_log(sprintf('search: bg: job %d let go, %s', $gen, $why));
}

// The jobs let go: a late reply file there is removed (not shown); the records past the time of the process are
// dropped.
/**
 * @return void
 */
function mel_srch_bg_cleanup()
{
    if (!MelSrchBg::$gone)
        return;
    $now = microtime(true);
    foreach (array_keys(MelSrchBg::$gone) as $gen)
    {
        $g = MelSrchBg::$gone[$gen];
        if (is_file($g['file']) || is_file($g['file'] . '.part'))
        {
            mel_srch_bg_rm($g['file']);
            mel_log(sprintf('search: bg: reply of job %d let go, removed', $gen));
        }
        if ($now >= $g['until'])
            unset(MelSrchBg::$gone[$gen]);
    }
}

// The screen's job let go (its number dropped).
/**
 * @param MelSrchScreen $s
 * @param string $why
 * @return void
 */
function mel_srch_bg_forget(&$s, $why)
{
    $gen = intval($s['job']);
    $s['job'] = 0;
    if ($gen !== 0)
        mel_srch_bg_abandon($gen, $why);
}

// The job of screen $id for query $q started in the background: mel_pg_bg_exec with the two URLs of the first pages of
// movie and series (mel_cat_search_row, mel_cat_page_path, mel_cat_req) in the environment (MEL_BG_URL_MOVIE,
// MEL_BG_URL_SERIES, not in the command line or the files) -> the job in MelSrchBg::$jobs and $s['job']. No background,
// exec failed: false (a line of the log; mel_srch_bg_why keeps the reason).
/**
 * @param string $id
 * @param MelSrchScreen $s
 * @param string $q
 * @return bool
 */
function mel_srch_bg_start($id, &$s, $q)
{
    if (intval($s['job']) !== 0)
        mel_srch_bg_forget($s, 'a new search');
    if (mel_srch_bg_why() !== '')
        return false;
    $lang = mel_catv_lang();
    $req = array();
    foreach (array('movie', 'series') as $type)
    {
        $row = mel_cat_search_row($type, $q, mel_catv_tab_name($type, $lang));
        if (!$row)
            return false;
        $req[$type] = mel_cat_req(mel_cat_page_path($row, 0), MEL_CAT_TOTAL, MEL_CAT_MAX_BYTES);
    }
    $t = microtime(true);
    $tmp = mel_tmp_dir();
    // The replies of the jobs before not on their way (of a closed screen, of another php_server) out, as pick.php.
    $old = glob("$tmp/" . MEL_SRCH_BG_RES . '*');
    foreach (is_array($old) ? $old : array() as $f)
    {
        $keep = false;
        foreach (MelSrchBg::$jobs as $j)
        {
            if ($j['file'] === $f || $j['file'] . '.part' === $f)
                $keep = true;
        }
        if (!$keep && is_file($f))
            unlink($f);
    }
    $gen = MelSrchBg::$gen + 1;
    $file = "$tmp/" . MEL_SRCH_BG_RES . getmypid() . '_' . $gen;
    $env = array('MEL_BG_URL_MOVIE' => $req['movie'][0], 'MEL_BG_URL_SERIES' => $req['series'][0],
        'MEL_BG_CONNECT' => strval($req['movie'][1]), 'MEL_BG_TOTAL' => strval($req['movie'][2]),
        'MEL_BG_MAX' => strval($req['movie'][3]), 'MEL_BG_RES' => $file,
        'MEL_BG_NICE' => is_file(MEL_PG_BG_BIN . '/nice') ? '1' : '0', 'MEL_BG_PHP' => MEL_PG_BG_PHP,
        'MEL_BG_INI' => MEL_PG_BG_DIR, 'MEL_BG_SCRIPT' => MEL_PG_BG_DIR . '/' . MEL_SRCH_BG_SCRIPT,
        'MEL_BG_OUT' => "$tmp/" . MEL_SRCH_BG_OUT);
    $rc = mel_pg_bg_exec($env, MEL_SRCH_BG_KILL_S);
    if ($rc !== 0)
    {
        MelSrchBg::$why = 'exec failed';
        mel_log("search: bg: off, exec rc $rc; the search synchronously");
        return false;
    }
    MelSrchBg::$gen = $gen;
    MelSrchBg::$jobs[$gen] = array('id' => $id, 'file' => $file, 't0' => microtime(true));
    $s['job'] = $gen;
    mel_log(sprintf('search: bg: asked, len %d, %.0f ms', mb_strlen($q, 'UTF-8'), (microtime(true) - $t) * 1000));
    return true;
}

// The reply file $file of a job (bg/search_get.php): the line of JSON {v 1, movie: {code, err, connected, s, len},
// series: {...}}, then the body of movie and the body of series (len bytes each). The file is removed. -> array(movie
// => array(HTTP code, body, err, connected, s), series => the same) as a reply of mel_http_get_req; null not read
// (too big, no header, bad fields, the lengths do not fit).
/**
 * @param string $file
 * @return array<string, array{int, string, string, bool, float}>|null
 */
function mel_srch_bg_read($file)
{
    clearstatcache();
    $size = is_file($file) ? intval(filesize($file)) : 0;
    if ($size <= 0 || $size > MEL_SRCH_BG_RES_MAX)
    {
        mel_srch_bg_rm($file);
        return null;
    }
    $raw = strval(file_get_contents($file));
    mel_srch_bg_rm($file);
    $nl = strpos($raw, "\n");
    if ($nl === false)
        return null;
    $h = json_decode(substr($raw, 0, $nl), true);
    if (!is_array($h) || !isset($h['v'], $h['movie'], $h['series']) || $h['v'] !== 1 || !is_array($h['movie']) ||
        !is_array($h['series']))
        return null;
    $out = array();
    $pos = $nl + 1;
    $rem = strlen($raw) - $pos;
    foreach (array('movie', 'series') as $type)
    {
        $m = $h[$type];
        if (!is_array($m) || !isset($m['code'], $m['err'], $m['connected'], $m['s'], $m['len']) ||
            !is_int($m['code']) || !is_string($m['err']) || !is_bool($m['connected']) ||
            !(is_int($m['s']) || is_float($m['s'])) || !is_int($m['len']) || $m['len'] < 0 || $m['len'] > $rem)
            return null;
        $body = strval(substr($raw, $pos, $m['len']));
        $pos += $m['len'];
        $rem -= $m['len'];
        $out[$type] = array($m['code'], $body, $m['err'], $m['connected'], floatval($m['s']));
    }
    if ($rem !== 0)
        return null;
    return $out;
}

// The answer of a search of no type: both types failed (a reply not read, the deadline); a new sid none, the note
// cat_search_failed (mel_srch_apply).
/**
 * @param string $q
 * @param string $lang
 * @return array<string, array{st: MelCatState, res: MelCatResult}>
 */
function mel_srch_bg_fail($q, $lang)
{
    $found = array();
    foreach (array('movie', 'series') as $type)
    {
        $row = mel_cat_search_row($type, $q, mel_catv_tab_name($type, $lang));
        if (!$row)
            continue;
        $res = mel_cat_result();
        $res['err'] = 'bad';
        $found[$type] = array('st' => mel_cat_row_state($row), 'res' => $res);
    }
    return $found;
}

// The poll of the job of screen $id in state $s: none (no job), wait (no reply yet, before MEL_CAT_TOTAL), done (the
// reply read and taken into the results, or the deadline / a reply not read - the error of the server). A job let go
// is not polled; its late reply is removed by mel_srch_bg_cleanup. No line of the log of a wait; a line of the
// deadline and of a reply not read, no query.
/**
 * @param string $id
 * @param MelSrchScreen $s
 * @param string $lang
 * @return string
 */
function mel_srch_bg_poll($id, &$s, $lang)
{
    $gen = intval($s['job']);
    if ($gen === 0)
        return 'none';
    if (!isset(MelSrchBg::$jobs[$gen]))
    {
        $s['job'] = 0;
        return 'none';
    }
    $job = MelSrchBg::$jobs[$gen];
    $q = mel_cat_query($s['q']);
    if (!is_file($job['file']))
    {
        if (microtime(true) - $job['t0'] < MEL_CAT_TOTAL)
            return 'wait';
        unset(MelSrchBg::$jobs[$gen]);
        $s['job'] = 0;
        MelSrchBg::$gone[$gen] = array('file' => $job['file'], 'until' => microtime(true) + MEL_SRCH_BG_KILL_S + 1);
        mel_log(sprintf('search: bg: job %d no reply in %d s, failed', $gen, MEL_CAT_TOTAL));
        mel_srch_apply($id, $lang, mel_srch_bg_fail($q, $lang), 'bg');
        return 'done';
    }
    unset(MelSrchBg::$jobs[$gen]);
    $s['job'] = 0;
    $replies = mel_srch_bg_read($job['file']);
    if ($replies === null)
    {
        mel_log(sprintf('search: bg: job %d reply not read, failed', $gen));
        mel_srch_apply($id, $lang, mel_srch_bg_fail($q, $lang), 'bg');
        return 'done';
    }
    $found = array();
    foreach (array('movie', 'series') as $type)
    {
        $row = mel_cat_search_row($type, $q, mel_catv_tab_name($type, $lang));
        if (!$row)
            continue;
        $st = mel_cat_row_state($row);
        $ready = array(mel_cat_page_path($row, 0) => $replies[$type]);
        $res = mel_cat_more($st, MEL_CAT_TOTAL, MEL_CAT_FILTER_PAGES, null, $ready);
        $found[$type] = array('st' => $st, 'res' => $res);
    }
    mel_srch_apply($id, $lang, $found, 'bg');
    return 'done';
}

// The first page of type $type of query $q from the cache of catalog.php (fresh, mel_cat_is_fresh): MelCatState and
// MelCatResult as of mel_cat_search; null not cached or stale.
/**
 * @param string $type
 * @param string $q
 * @param string $name
 * @return array{st: MelCatState, res: MelCatResult}|null
 */
function mel_srch_cached_type($type, $q, $name)
{
    $row = mel_cat_search_row($type, $q, $name);
    if (!$row)
        return null;
    $c = mel_cat_page_cached($row, 0);
    if (!$c || !mel_cat_is_fresh($c))
        return null;
    $pair = mel_cat_state_of_copy($row, $c);
    $res = mel_cat_result();
    $res['tiles'] = $pair['tiles'];
    $res['end'] = $pair['st']['end'] !== '';
    return array('st' => $pair['st'], 'res' => $res);
}

// The results of query $q ready in the cache without a request: the status of the types in MelSrchCache (an empty
// type or a failed one has no page in catalog.php) or, with no record yet, both first pages fresh in catalog.php. ->
// array(movie => ..., series => ...) as mel_cat_search; null not ready (the background job).
/**
 * @param string $q
 * @param string $lang
 * @return array<string, array{st: MelCatState, res: MelCatResult}>|null
 */
function mel_srch_cache_found($q, $lang)
{
    $q = mel_cat_query($q);
    if ($q === '')
        return null;
    $names = array('movie' => mel_catv_tab_name('movie', $lang), 'series' => mel_catv_tab_name('series', $lang));
    $key = mb_strtolower($q, 'UTF-8');
    if (isset(MelSrchCache::$items[$key]))
    {
        $entry = MelSrchCache::$items[$key];
        if (mel_cat_fresh_since($entry['t']))
        {
            $found = array();
            $ok = true;
            $answered = 0;
            foreach (array('movie', 'series') as $type)
            {
                $status = isset($entry['types'][$type]) ? $entry['types'][$type] : 'failed';
                if ($status === 'rows')
                {
                    $f = mel_srch_cached_type($type, $q, $names[$type]);
                    if ($f === null)
                        $ok = false;
                    else
                    {
                        $found[$type] = $f;
                        $answered++;
                    }
                }
                else
                {
                    $row = mel_cat_search_row($type, $q, $names[$type]);
                    if (!$row)
                        $ok = false;
                    else
                    {
                        $res = mel_cat_result();
                        if ($status === 'empty')
                        {
                            $res['end'] = true;
                            $answered++;
                        }
                        else
                            $res['err'] = 'bad';
                        $found[$type] = array('st' => mel_cat_row_state($row), 'res' => $res);
                    }
                }
            }
            if ($ok && $answered > 0)
                return $found;
        }
    }
    $found = array();
    foreach (array('movie', 'series') as $type)
    {
        $f = mel_srch_cached_type($type, $q, $names[$type]);
        if ($f === null)
            return null;
        $found[$type] = $f;
    }
    return $found;
}

// The answer of query $q into MelSrchCache: the status of each type; the first pages with rows stay in catalog.php.
// Both types failed: nothing kept (a new letter or Del searches again). At most MEL_SRCH_CACHE_N queries, the oldest
// dropped. No log, no file: memory of php_server only.
/**
 * @param string $q
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @return void
 */
function mel_srch_cache_put($q, $found)
{
    $q = mel_cat_query($q);
    if ($q === '')
        return;
    $types = array();
    $answered = 0;
    foreach (array('movie', 'series') as $type)
    {
        if (!isset($found[$type]))
        {
            $types[$type] = 'failed';
            continue;
        }
        $res = $found[$type]['res'];
        if ($res['err'] !== '' && !$res['tiles'])
            $types[$type] = 'failed';
        elseif ($res['tiles'])
        {
            $types[$type] = 'rows';
            $answered++;
        }
        else
        {
            $types[$type] = 'empty';
            $answered++;
        }
    }
    if ($answered === 0)
        return;
    $key = mb_strtolower($q, 'UTF-8');
    if (isset(MelSrchCache::$items[$key]))
        unset(MelSrchCache::$items[$key]);
    MelSrchCache::$items[$key] = array('t' => time(), 'types' => $types);
    while (count(MelSrchCache::$items) > MEL_SRCH_CACHE_N)
    {
        reset(MelSrchCache::$items);
        unset(MelSrchCache::$items[strval(key(MelSrchCache::$items))]);
    }
}

// Takes the results $found of query $q of screen $id (as mel_cat_search: type => array(st, res)) into the screen:
// the previous search of the screen dropped, the listings of the types that answered with tiles in MelCat::$lists and
// MelCat::$searches under a new sid (the oldest searches past MEL_CATV_SEARCHES dropped); both types failed - the note
// cat_search_failed, no tiles - the note cat_search_none; the answer kept in MelSrchCache. $what: for the log
// ("open", "tick", "bg", "cache"). -> the number of rows. A line of the log: the length, the rows, the layout, never
// the query.
/**
 * @param string $id
 * @param string $lang
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @param string $what
 * @return int
 */
function mel_srch_apply($id, $lang, $found, $what)
{
    if (!isset(MelSrch::$screens[$id]))
        return 0;
    $s = &MelSrch::$screens[$id];
    $q = mel_cat_query($s['q']);
    if ($s['sid'] !== '')
    {
        mel_catv_search_drop($s['sid']);
        $s['sid'] = '';
    }
    $sid = substr(mel_rid(), 0, 8);
    while (isset(MelCat::$searches[$sid]))
        $sid = substr(mel_rid(), 0, 8);
    $rids = array();
    $answered = 0;
    foreach (array('movie', 'series') as $type)
    {
        if (!isset($found[$type]))
            continue;
        $f = $found[$type];
        $res = $f['res'];
        if ($res['err'] !== '' && !$res['tiles'])
            continue;
        $answered++;
        if (!$res['tiles'])
            continue;
        $st = $f['st'];
        $st['row']['sid'] = $sid;
        $rid = mel_catv_rid($st['row']);
        MelCat::$lists[$rid] = mel_catv_list($st, $res['tiles'], $res['stale']);
        $rids[] = $rid;
    }
    if ($rids)
    {
        MelCat::$searches[$sid] = $rids;
        $s['sid'] = $sid;
    }
    while (count(MelCat::$searches) > MEL_CATV_SEARCHES)
    {
        reset(MelCat::$searches);
        mel_catv_search_drop(strval(key(MelCat::$searches)));
    }
    $s['searched'] = $q;
    $s['note'] = $answered === 0 ? 'cat_search_failed' : ($rids ? '' : 'cat_search_none');
    mel_srch_cache_put($q, $found);
    $why = $s['note'] === 'cat_search_failed' ? ', failed' : ($s['note'] === 'cat_search_none' ? ', none' : '');
    mel_log(sprintf('search: %s: len %d, rows %d, layout %s%s', $what, mb_strlen($q, 'UTF-8'), count($rids),
        $s['layout'], $why));
    return count($rids);
}
