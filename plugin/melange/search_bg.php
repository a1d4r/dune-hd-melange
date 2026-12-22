<?php
// The background search of the search screen ("srch:<id>", view_search.php): bg/search_get.php in a process of its own
// (php-cgi started by php_server with mel_pg_bg_exec, as pick.php: nice 19, timeout KILL, the request in the
// environment, not in the command line), one GET of the first page of movies and one of series at once (or, of a typed
// query, the suggestions of both types: the end of this file; curl_multi with the options of net.php), its reply in one file of tmp_dir named by the pid of php_server and the job number
// (MelSrchBg::$gen). A letter longer than one character keeps the job (a query shorter than MEL_SRCH_MIN lets it go,
// its reply, arriving later, is deleted, not shown; a new launch replaces the job); a tick of the view timer polls
// the file of the current job by mel_srch_poll, the deadline is of its kind (mel_srch_bg_dead: of the full search
// MEL_SRCH_BG_DEAD_S, past MEL_CAT_TOTAL and the timeout of the process; of the suggestions MEL_SRCH_SUG_TOTAL + 3): no
// reply by then - the background died (MelSrchBg::$why 'died', the tail of its output in the log), the screen searches
// synchronously; the clock moved (the start ahead of now or past the deadline + MEL_CAT_FRESH) - the error of the
// server this query, the background stays. A reply file with an error of the server (both types failed) is taken as it is (mel_srch_bg_fail).
// The empty answers of the types are kept in memory by "<type>|<mel_srch_norm of the query>" (here too
// mel_srch_norm, the query as the screen asks the server and compares its recent queries; the first pages with rows
// stay in the cache of catalog.php): the time of the answer of the server, never a record of a query with a failed
// type. The query is in no log and no file name; the log gets its length and the state only. This file does not
// write the screen state (MelSrch): the view takes the reply into it (mel_srch_apply in view_search.php). Needs
// catalog.php (mel_cat_query, mel_cat_search_row, mel_cat_page_path, mel_cat_req, mel_cat_more, mel_cat_reply,
// mel_cat_page_cached, mel_cat_is_fresh, mel_cat_fresh_since, mel_cat_tiles, mel_http_get_req, MEL_CAT_SUGGEST, the
// cache), http_client.php (mel_http_get_many), view_catalog.php (MelCat,
// mel_catv_tab_name), platform.php (mel_catv_lang, mel_pg_bg_can, mel_pg_bg_exec, mel_pg_bg_env,
// mel_pg_bg_out_tail), pick.php (mel_pick_bg_reply), card_meta.php (mel_cm_id, mel_cm_same), main.php (mel_log, mel_tr, microtime functions). PHP 5.3.6, firmware API only.

// The script of the job (bg/search_get.php) and the names of its files in tmp_dir: the reply (the pid of php_server
// and the job number: the reply of a job let go is never taken for another one), the output of php-cgi and timeout
// of the last job (MEL_SRCH_BG_OUT, overwritten by each start while no job of another screen is on its way; its tail
// goes to the log when the job died).
if (!defined('MEL_SRCH_BG_SCRIPT'))
    define('MEL_SRCH_BG_SCRIPT', 'search_get.php');
define('MEL_SRCH_BG_RES', 'srch_bg_');
define('MEL_SRCH_BG_OUT', 'srch_bg.log');
// The process of the full search is killed past this many s (its curl gives up within MEL_CAT_TOTAL); the deadline of
// its reply is MEL_SRCH_BG_DEAD_S, past it the job is dead and the search goes synchronously. A job of the suggestions:
// the same past MEL_SRCH_SUG_TOTAL (mel_srch_bg_dead).
define('MEL_SRCH_BG_KILL_S', MEL_CAT_TOTAL + 2);
define('MEL_SRCH_BG_DEAD_S', MEL_CAT_TOTAL + 3);
// A bigger reply file is not read: two bodies of at most MEL_CAT_MAX_BYTES each, the line of the header and its JSON.
define('MEL_SRCH_BG_RES_MAX', 2 * MEL_CAT_MAX_BYTES + 8192);
// The queries with an empty answer of a type kept in memory (MelSrchCache::$empty) at most: at most 2 * N marks "type
// empty" (mel_srch_cache_put drops the oldest past it); the same for the answers of the suggestions (MelSrchCache::$sug).
define('MEL_SRCH_CACHE_N', 10);
// A request of the suggestions takes s at most (the server answers in ~0.15 s, gives up on TMDB in 1.2 s): their job
// keeps the next letters waiting (one job in flight), with no background the remote.
define('MEL_SRCH_SUG_TOTAL', 5);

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

class MelSrchBg
{
    // Why the background is not used in this php_server: null not known yet, '' it is (mel_srch_bg_why); else the
    // reason of mel_pg_bg_can ('no exec', 'no tmp_dir', 'no php-cgi', 'no script', 'exec failed', 'died').
    /** @var string|null */
    public static $why = null;
    // The number of the last job of this php_server (in the name of its file).
    /** @var int */
    public static $gen = 0;
    // The jobs on their way, by number: the file of the reply, the start (microtime), the deadline of its reply in s
    // from the start (of its kind, mel_srch_bg_dead).
    /** @var array<int, array{file: string, t0: float, dead: int}> */
    public static $jobs = array();
}

class MelSrchCache
{
    // The marks of the types answered empty, by "<type>|<mel_srch_norm of the query>": the time of the answer of the
    // server (a hit in the cache does not change it). The rows are not here: the first pages with tiles stay in
    // data_dir/catalog. A query with a failed type leaves no mark.
    /** @var array<string, int> */
    public static $empty = array();
    // The whole answers of the suggestions (no error, not partial), by "suggest|<type>|<mel_srch_norm of the query>":
    // the time of the answer and its tiles. Memory only: no file of catalog.php gets them (mel_srch_sug_keep).
    /** @var array<string, array{t: int, tiles: list<MelCatTile>}> */
    public static $sug = array();
}

// Can php_server start the job: '' yes, else why not (mel_pg_bg_can of platform.php); looked at once, a line of the log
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

// The file of a job $gen let go: its reply, if there, removed (a late reply not there yet is removed by the glob of
// the next start). The process ends by itself (timeout of mel_pg_bg_exec). A line of the log: no query.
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
    mel_log(sprintf('search: bg: job %d let go, %s', $gen, $why));
}

// The deadline of the reply of a job of kind $kind, s from its start: of the suggestions (their request gives up
// within MEL_SRCH_SUG_TOTAL) -> array(the deadline, the timeout of the process).
/**
 * @param string $kind
 * @return array{int, int}
 */
function mel_srch_bg_dead($kind)
{
    if ($kind === 'suggest')
        return array(MEL_SRCH_SUG_TOTAL + 3, MEL_SRCH_SUG_TOTAL + 2);
    return array(MEL_SRCH_BG_DEAD_S, MEL_SRCH_BG_KILL_S);
}

// The job of query $q of kind $kind started in the background: mel_pg_bg_exec with the two URLs in the environment
// (MEL_BG_URL_MOVIE, MEL_BG_URL_SERIES, not in the command line or the files; mel_pg_bg_env): of kind 'full' the
// first pages of the search of movie and series (mel_cat_search_row, mel_cat_page_path, mel_cat_req), of kind
// 'suggest' the suggestions of both types (mel_srch_sug_req); the timeout of the process and the deadline of the reply
// of its kind (mel_srch_bg_dead) -> the number of the job (MelSrchBg::$jobs). No background, exec failed: 0 (a line of
// the log; mel_srch_bg_why keeps the reason).
/**
 * @param string $q
 * @param string $kind
 * @return int
 */
function mel_srch_bg_start($q, $kind)
{
    if (mel_srch_bg_why() !== '')
        return 0;
    $lang = mel_catv_lang();
    $req = array();
    foreach (array('movie', 'series') as $type)
    {
        if ($kind === 'suggest')
        {
            $req[$type] = mel_srch_sug_req($type, $q);
            continue;
        }
        $row = mel_cat_search_row($type, $q, mel_catv_tab_name($type, $lang));
        if (!$row)
            return 0;
        $req[$type] = mel_cat_req(mel_cat_page_path($row, 0), MEL_CAT_TOTAL, MEL_CAT_MAX_BYTES);
    }
    $t = microtime(true);
    $tmp = mel_tmp_dir();
    // The replies of the jobs before not on their way (of a closed screen, of another php_server) out, as pick.php;
    // the output of the last job goes too.
    $old = glob("$tmp/" . MEL_SRCH_BG_RES . '*');
    $old = is_array($old) ? $old : array();
    // A job on its way: started not ahead of now and before its deadline (a job of a closed screen stays in
    // MelSrchBg::$jobs until dropped, its timer does not tick, it is not on its way).
    // The output of the last job stays while a live job of another screen is on its way (its output goes there);
    // the reply files of all jobs in MelSrchBg::$jobs stay (a closed screen still polls its reply).
    $now = microtime(true);
    $live = array();
    foreach (MelSrchBg::$jobs as $g => $j)
    {
        $age = $now - $j['t0'];
        if ($age >= 0 && $age < $j['dead'])
            $live[$g] = $j;
    }
    if (!$live)
        $old[] = "$tmp/" . MEL_SRCH_BG_OUT;
    foreach ($old as $f)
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
    $env = mel_pg_bg_env(MEL_SRCH_BG_SCRIPT, $file, $req['movie'][1], $req['movie'][2], $req['movie'][3],
        array('MEL_BG_URL_MOVIE' => $req['movie'][0], 'MEL_BG_URL_SERIES' => $req['series'][0]),
        "$tmp/" . MEL_SRCH_BG_OUT);
    list($dead, $kill) = mel_srch_bg_dead($kind);
    $rc = mel_pg_bg_exec($env, $kill);
    if ($rc !== 0)
    {
        MelSrchBg::$why = 'exec failed';
        mel_log("search: bg: off, exec rc $rc; the search synchronously");
        return 0;
    }
    MelSrchBg::$gen = $gen;
    MelSrchBg::$jobs[$gen] = array('file' => $file, 't0' => microtime(true), 'dead' => $dead);
    mel_log(sprintf('search: bg: asked, len %d, %.0f ms, %s', mb_strlen($q, 'UTF-8'), (microtime(true) - $t) * 1000,
        $kind));
    return $gen;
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

// The reply of job $gen: wait (no reply yet, before the deadline of the job: dead in MelSrchBg::$jobs) | the replies of both types
// (mel_srch_bg_read) | false (the deadline of the clock gone back or moved ahead past MEL_CAT_FRESH / a reply not read:
// the error of the server) | null (the job died past its deadline: MelSrchBg::$why 'died', the tail of its output in
// the log; the job not in MelSrchBg::$jobs, not reached now: the tick searches synchronously on both). No line of the
// log of a wait; a line of the deadline and of a reply not read, no query. A reply of the full search at 15..18 s
// (curl gave up, the process wrote both types) is still taken.
/**
 * @param int $gen
 * @return array<string, array{int, string, string, bool, float}>|'wait'|false|null
 */
function mel_srch_bg_reply($gen)
{
    if (!isset(MelSrchBg::$jobs[$gen]))
        return null;
    $job = MelSrchBg::$jobs[$gen];
    if (!is_file($job['file']))
    {
        $age = microtime(true) - $job['t0'];
        if ($age >= 0 && $age < $job['dead'])
            return 'wait';
        unset(MelSrchBg::$jobs[$gen]);
        if ($age < 0 || $age > $job['dead'] + MEL_CAT_FRESH)
        {
            mel_log(sprintf('search: bg: job %d no reply, the clock moved, failed', $gen));
            return false;
        }
        MelSrchBg::$why = 'died';
        mel_log(sprintf('search: bg: job %d no reply in %d s (died?); the search synchronously%s', $gen,
            $job['dead'], mel_pg_bg_out_tail(MEL_SRCH_BG_OUT)));
        return null;
    }
    unset(MelSrchBg::$jobs[$gen]);
    $replies = mel_srch_bg_read($job['file']);
    if ($replies === null)
    {
        mel_log(sprintf('search: bg: job %d reply not read, failed', $gen));
        return false;
    }
    return $replies;
}

// The poll of job $gen of kind 'full' of query $q (after mel_srch_norm), mel_srch_bg_reply: wait | the replies parsed
// as the first pages of the search (a failure of mel_srch_bg_reply - the error of the server, mel_srch_bg_fail) | null
// (the job died).
/**
 * @param int $gen
 * @param string $q
 * @param string $lang
 * @return array<string, array{st: MelCatState, res: MelCatResult}>|'wait'|null
 */
function mel_srch_bg_poll($gen, $q, $lang)
{
    $replies = mel_srch_bg_reply($gen);
    if ($replies === 'wait' || $replies === null)
        return $replies;
    $q = mel_srch_norm($q);
    if ($replies === false)
        return mel_srch_bg_fail($q, $lang);
    $found = array();
    foreach (array('movie', 'series') as $type)
    {
        $row = mel_cat_search_row($type, $q, mel_catv_tab_name($type, $lang));
        if (!$row)
            continue;
        $st = mel_cat_row_state($row);
        $ready = array(mel_cat_page_path($row, 0) => $replies[$type]);
        $res = mel_cat_more($st, MEL_CAT_TOTAL, MEL_CAT_FILTER_PAGES, null, $ready);
        if ($res['err'] === MEL_CAT_WAIT)
        {
            // Elements but no tile accepted (a page past the first asked on with no reply): the answer of the type
            // is ended, empty. The state of an empty type has no listing: only res and t0 (the mark) are read.
            $res['err'] = '';
            $res['end'] = true;
        }
        $found[$type] = array('st' => $st, 'res' => $res);
    }
    return $found;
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

// The time of the server's answer "empty" for type $type of query $q, null not marked or the mark stale.
/**
 * @param string $type
 * @param string $q
 * @return int|null
 */
function mel_srch_cache_empty_t($type, $q)
{
    $key = $type . '|' . mel_srch_norm($q);
    if (!isset(MelSrchCache::$empty[$key]))
        return null;
    $t = intval(MelSrchCache::$empty[$key]);
    if (!mel_cat_fresh_since($t))
    {
        unset(MelSrchCache::$empty[$key]);
        return null;
    }
    return $t;
}

// The results of query $q ready in the cache without a request: for each type a fresh first page in catalog.php
// (rows) or a fresh mark of an empty answer (MelSrchCache::$empty); null not ready (the background job). Both types
// known - the rows without a job; one unknown - the job (it asks both).
/**
 * @param string $q
 * @param string $lang
 * @return array<string, array{st: MelCatState, res: MelCatResult}>|null
 */
function mel_srch_cache_found($q, $lang)
{
    $q = mel_srch_norm($q);
    if ($q === '')
        return null;
    $names = array('movie' => mel_catv_tab_name('movie', $lang), 'series' => mel_catv_tab_name('series', $lang));
    $found = array();
    foreach (array('movie', 'series') as $type)
    {
        $f = mel_srch_cached_type($type, $q, $names[$type]);
        if ($f === null)
        {
            $t = mel_srch_cache_empty_t($type, $q);
            if ($t === null)
                return null;
            $row = mel_cat_search_row($type, $q, $names[$type]);
            if (!$row)
                return null;
            $st = mel_cat_row_state($row);
            $st['t0'] = $t;
            $st['end'] = 'empty';
            $res = mel_cat_result();
            $res['end'] = true;
            // As in mel_srch_bg_poll: the state of an empty type has no listing, only res and t0 (the mark) are read.
            $f = array('st' => $st, 'res' => $res);
        }
        $found[$type] = $f;
    }
    return $found;
}

// The answer of query $q into MelSrchCache: the marks "empty" of the types answered empty, each with the time of the
// answer of the server (st t0). A type with tiles stays in the file cache of catalog.php (a mark of it is dropped); a
// query with a failed type (no tiles and an error) leaves no mark and drops none. At most MEL_SRCH_CACHE_N queries,
// the oldest dropped. No log, no file: memory of php_server only.
/**
 * @param string $q
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @return void
 */
function mel_srch_cache_put($q, $found)
{
    $q = mel_srch_norm($q);
    if ($q === '')
        return;
    $times = array();
    $clear = array();
    foreach (array('movie', 'series') as $type)
    {
        if (!isset($found[$type]))
            return;
        $res = $found[$type]['res'];
        if ($res['tiles'])
        {
            $clear[] = $type;
            continue;
        }
        if ($res['err'] !== '')
            return;
        $t = intval($found[$type]['st']['t0']);
        $times[$type] = $t > 0 ? $t : time();
    }
    foreach ($clear as $type)
        unset(MelSrchCache::$empty[$type . '|' . $q]);
    foreach ($times as $type => $t)
    {
        $key = $type . '|' . $q;
        unset(MelSrchCache::$empty[$key]);
        MelSrchCache::$empty[$key] = $t;
    }
    while (count(MelSrchCache::$empty) > 2 * MEL_SRCH_CACHE_N)
    {
        reset(MelSrchCache::$empty);
        unset(MelSrchCache::$empty[strval(key(MelSrchCache::$empty))]);
    }
}

// --- The suggestions while the query is typed (MEL_CAT_SUGGEST of catalog.php, spec decision 17): the job of kind
// 'suggest' (or with no background mel_srch_sug_get) asks them instead of the first pages of the search. Their tiles
// stay in memory (the rows of the screen, MelSrchCache::$sug), never in the cache of catalog.php: the copies there are
// the tiles of the full search, which the rows "Continue" and "Мой список" take (mel_cat_cache_tiles), and the
// suggestions lack its fields (no logo, runtime, country, age, cast, seasons).

// The GET of the suggestions of type $type for query $q (after mel_srch_norm: at most MEL_CAT_QUERY_MAX characters, one
// line) -> array(URL, connect, total, max) of mel_http_get.
/**
 * @param string $type
 * @param string $q
 * @return array{string, float|int, float|int, int}
 */
function mel_srch_sug_req($type, $q)
{
    return array(MEL_CAT_SUGGEST . rawurlencode($type) . '/' . rawurlencode($q) . '.json',
        min(MEL_CAT_CONNECT, MEL_SRCH_SUG_TOTAL), MEL_SRCH_SUG_TOTAL, MEL_CAT_MAX_BYTES);
}

// The reply $r (as of mel_http_get_req) of the suggestions of type $type -> err ('' or why as mel_cat_reply: net,
// timeout, big, rate - 429, server - 503 too, http, bad), tiles (mel_cat_tiles of metas, the order of the server),
// partial (true: shown, not cached). The line of the log of mel_cat_reply (the status, no query), one more of partial.
/**
 * @param array{int, string, string, bool, float} $r
 * @param string $type
 * @return MelSrchSug
 */
function mel_srch_sug_parse($r, $type)
{
    $g = mel_cat_reply($r, "suggest $type", 'metas', false);
    $partial = false;
    if ($g['err'] === '')
    {
        // mel_cat_reply keeps the list alone.
        $j = json_decode($r[1], true);
        $partial = is_array($j) && isset($j['partial']) && $j['partial'] === true;
        unset($j);
        if ($partial)
            mel_log("search: suggest $type: partial, not cached");
    }
    return array('err' => $g['err'], 'tiles' => mel_cat_tiles($g['list'], $type), 'partial' => $partial);
}

// The answers $answers (type => MelSrchSug) of the suggestions of query $q (after mel_srch_norm) as mel_cat_search
// gives them (type => st, res), for mel_srch_apply: the state of the row of the search of the type with end "suggest"
// (no "Show all": mel_catv_list_more; no next page), its tiles and its error.
/**
 * @param string $q
 * @param string $lang
 * @param array<string, MelSrchSug> $answers
 * @return array<string, array{st: MelCatState, res: MelCatResult}>
 */
function mel_srch_sug_found($q, $lang, $answers)
{
    $found = array();
    foreach (array('movie', 'series') as $type)
    {
        $row = mel_cat_search_row($type, $q, mel_catv_tab_name($type, $lang));
        if (!$row || !isset($answers[$type]))
            continue;
        $st = mel_cat_row_state($row);
        $st['t0'] = time();
        $st['end'] = 'suggest';
        $res = mel_cat_result();
        $res['tiles'] = $answers[$type]['tiles'];
        $res['end'] = true;
        $res['err'] = $answers[$type]['err'];
        $found[$type] = array('st' => $st, 'res' => $res);
    }
    return $found;
}

// The answers $answers of the suggestions of query $q taken: the whole ones (no error, not partial) into
// MelSrchCache::$sug with the time now (at most 2 * MEL_SRCH_CACHE_N, the oldest dropped) -> mel_srch_sug_found.
/**
 * @param string $q
 * @param string $lang
 * @param array<string, MelSrchSug> $answers
 * @return array<string, array{st: MelCatState, res: MelCatResult}>
 */
function mel_srch_sug_keep($q, $lang, $answers)
{
    $q = mel_srch_norm($q);
    foreach ($answers as $type => $a)
    {
        if ($q === '' || $a['err'] !== '' || $a['partial'])
            continue;
        $key = "suggest|$type|$q";
        unset(MelSrchCache::$sug[$key]);
        MelSrchCache::$sug[$key] = array('t' => time(), 'tiles' => $a['tiles']);
    }
    while (count(MelSrchCache::$sug) > 2 * MEL_SRCH_CACHE_N)
    {
        reset(MelSrchCache::$sug);
        unset(MelSrchCache::$sug[strval(key(MelSrchCache::$sug))]);
    }
    return mel_srch_sug_found($q, $lang, $answers);
}

// The suggestions of query $q ready in MelSrchCache::$sug (both types, fresh: MEL_CAT_FRESH) as mel_srch_sug_found;
// null not ready (the job).
/**
 * @param string $q
 * @param string $lang
 * @return array<string, array{st: MelCatState, res: MelCatResult}>|null
 */
function mel_srch_sug_cached($q, $lang)
{
    $q = mel_srch_norm($q);
    if ($q === '')
        return null;
    $answers = array();
    foreach (array('movie', 'series') as $type)
    {
        $key = "suggest|$type|$q";
        if (!isset(MelSrchCache::$sug[$key]))
            return null;
        if (!mel_cat_fresh_since(MelSrchCache::$sug[$key]['t']))
        {
            unset(MelSrchCache::$sug[$key]);
            return null;
        }
        $answers[$type] = array('err' => '', 'tiles' => MelSrchCache::$sug[$key]['tiles'], 'partial' => false);
    }
    return mel_srch_sug_found($q, $lang, $answers);
}

// The poll of job $gen of kind 'suggest' of query $q (mel_srch_bg_reply): wait | its answers kept (mel_srch_sug_keep; a
// failure of mel_srch_bg_reply - both types failed, err "bad") | null (the job died).
/**
 * @param int $gen
 * @param string $q
 * @param string $lang
 * @return array<string, array{st: MelCatState, res: MelCatResult}>|'wait'|null
 */
function mel_srch_sug_poll($gen, $q, $lang)
{
    $replies = mel_srch_bg_reply($gen);
    if ($replies === 'wait' || $replies === null)
        return $replies;
    $answers = array();
    foreach (array('movie', 'series') as $type)
    {
        $answers[$type] = $replies === false ? array('err' => 'bad', 'tiles' => array(), 'partial' => false) :
            mel_srch_sug_parse($replies[$type], $type);
    }
    return mel_srch_sug_keep($q, $lang, $answers);
}

// The suggestions of query $q asked synchronously (no background): both types at once (mel_http_get_many), one by one
// with no curl_multi -> mel_srch_sug_keep.
/**
 * @param string $q
 * @param string $lang
 * @return array<string, array{st: MelCatState, res: MelCatResult}>
 */
function mel_srch_sug_get($q, $lang)
{
    $q = mel_srch_norm($q);
    $reqs = array('movie' => mel_srch_sug_req('movie', $q), 'series' => mel_srch_sug_req('series', $q));
    $res = mel_http_get_many($reqs);
    $answers = array();
    foreach ($reqs as $type => $req)
        $answers[$type] = mel_srch_sug_parse($res !== null ? $res[$type] : mel_http_get_req($req), $type);
    return mel_srch_sug_keep($q, $lang, $answers);
}

// --- The kind of the search ('full' the first pages of the search, 'suggest' the suggestions of a typed query) chosen
// here for the screen (view_search.php): the answer in the cache, the poll of the job, the synchronous request.

// The answer of query $q of kind $kind ready in the cache without a request (of 'full' mel_srch_cache_found, of
// 'suggest' mel_srch_sug_cached); null not ready.
/**
 * @param string $q
 * @param string $lang
 * @param string $kind
 * @return array<string, array{st: MelCatState, res: MelCatResult}>|null
 */
function mel_srch_cached($q, $lang, $kind)
{
    return $kind === 'suggest' ? mel_srch_sug_cached($q, $lang) : mel_srch_cache_found($q, $lang);
}

// The poll of job $gen of kind $kind of query $q (of 'full' mel_srch_bg_poll, of 'suggest' mel_srch_sug_poll): wait |
// the answer | null (the job died).
/**
 * @param int $gen
 * @param string $q
 * @param string $lang
 * @param string $kind
 * @return array<string, array{st: MelCatState, res: MelCatResult}>|'wait'|null
 */
function mel_srch_poll($gen, $q, $lang, $kind)
{
    return $kind === 'suggest' ? mel_srch_sug_poll($gen, $q, $lang) : mel_srch_bg_poll($gen, $q, $lang);
}

// The search of query $q of kind $kind synchronously (no background): of 'full' the first pages of movies and series
// by mel_cat_search (no fill: the short row as it is, spec decision 9), of 'suggest' mel_srch_sug_get.
/**
 * @param string $q
 * @param string $lang
 * @param string $kind
 * @return array<string, array{st: MelCatState, res: MelCatResult}>
 */
function mel_srch_fetch($q, $lang, $kind)
{
    $q = mel_srch_norm($q);
    if ($kind === 'suggest')
        return mel_srch_sug_get($q, $lang);
    return mel_cat_search($q, array('movie' => mel_catv_tab_name('movie', $lang),
        'series' => mel_catv_tab_name('series', $lang)));
}

// Whether answer $found (as mel_cat_search) is of the suggestions: the end of the state of its types "suggest"
// (mel_srch_sug_found); else of the full search.
/**
 * @param array<string, array{st: MelCatState, res: MelCatResult}> $found
 * @return bool
 */
function mel_srch_is_sug($found)
{
    foreach ($found as $f)
    {
        if ($f['st']['end'] === 'suggest')
            return true;
    }
    return false;
}

// The ids of tile $t that tell its title, field => value, the stronger first: _tmdbId, imdb_id, kpId (the id of
// Kinopoisk: a tile of the suggestions often has one of the first two only, "tmdb:603" or "tt0133093", docs/suggest.md
// of melange-vps), its own id (of another base; not the key of the tile: mel_catv_list). None empty or of zeros alone
// ("0", "tt0000000"): no id of a title.
/**
 * @param MelCatTile $t
 * @return array<string, string>
 */
function mel_srch_pair_ids($t)
{
    $out = array();
    foreach (array('_tmdbId', 'imdb_id', 'kpId', 'id') as $f)
    {
        if (trim($t[$f], 't0') !== '')
            $out[$f] = $t[$f];
    }
    return $out;
}

// The pair of a tile of the suggestions and a tile of the full search of the same title: by the first of the ids of
// mel_srch_pair_ids both have. The index of tiles $tiles (key => tile) by these fields: the first key of each value.
/**
 * @param array<int|string, MelCatTile> $tiles
 * @return array<string, array<string, int|string>>
 */
function mel_srch_pair_ix($tiles)
{
    $by = array();
    foreach ($tiles as $k => $t)
    {
        foreach (mel_srch_pair_ids($t) as $f => $v)
        {
            if (!isset($by[$f][$v]))
                $by[$f][$v] = $k;
        }
    }
    return $by;
}

// The key in index $by (mel_srch_pair_ix) of the tile paired with tile $t, not one of $used (key => true); null none.
/**
 * @param array<string, array<string, int|string>> $by
 * @param MelCatTile $t
 * @param array<int|string, bool> $used
 * @return int|string|null
 */
function mel_srch_pair_key($by, $t, $used)
{
    foreach (mel_srch_pair_ids($t) as $f => $v)
    {
        if (isset($by[$f][$v]) && !isset($used[$by[$f][$v]]))
            return $by[$f][$v];
    }
    return null;
}

// Adds tile $t to tiles $tiles (the listing: key => tile) at the end under its id; that key taken (mel_catv_list) -
// under a free one. Whether the title is there already is for the caller.
/**
 * @param array<int|string, MelCatTile> $tiles
 * @param MelCatTile $t
 * @param-out array<int|string, MelCatTile> $tiles
 * @return void
 */
function mel_srch_put(&$tiles, $t)
{
    $k = $t['id'];
    while (isset($tiles[$k]))
        $k .= '~';
    $tiles[$k] = $t;
}

// Tiles $tiles (the listing: key => tile) with a title once: of the tiles that share an id (mel_srch_pair_ids) the
// first one stays, but the one with key $at (the tile under the focus, '' none) before all. Two tiles of the
// suggestions, "tt…" and "tmdb:…" (in two answers, in one too), are known for one title by kpId, with none only by a
// tile with both ids, of the full search.
/**
 * @param array<int|string, MelCatTile> $tiles
 * @param string $at
 * @return array<int|string, MelCatTile>
 */
function mel_srch_uniq($tiles, $at = '')
{
    $seen = array();
    $drop = array();
    foreach (isset($tiles[$at]) ? array($at => $tiles[$at]) + $tiles : $tiles as $k => $t)
    {
        foreach (mel_srch_pair_ids($t) as $f => $v)
        {
            if (isset($seen[$f][$v]))
                $drop[$k] = true;
            $seen[$f][$v] = true;
        }
    }
    return array_diff_key($tiles, $drop);
}

// The tiles $shown of a row on the screen (the listing: key => tile, the key is the id of the item on the screen)
// with the tiles $full of the first page of the full search of the same type and query (the order of the server):
// each shown tile in its place, the tile of $full paired with it (mel_srch_pair_key) in place of its data (its id,
// "tt…", is the card's) under the same key (the focus of the shell stays on it); the tiles of $full with no pair at
// the end, in their order; a shown tile with no pair stays (spec decision 17), but not a second tile of a title
// (mel_srch_uniq). $at: the key of the tile under the focus, '' none: it is paired first and always stays. The next
// pages of the row ("Show all"): mel_srch_merge_next.
/**
 * @param array<int|string, MelCatTile> $shown
 * @param list<MelCatTile> $full
 * @param string $at
 * @return array<int|string, MelCatTile>
 */
function mel_srch_merge($shown, $full, $at = '')
{
    $by = mel_srch_pair_ix($full);
    $used = array();
    $out = $shown;
    foreach (isset($shown[$at]) ? array($at => $shown[$at]) + $shown : $shown as $k => $t)
    {
        $i = mel_srch_pair_key($by, $t, $used);
        if ($i === null)
            continue;
        $out[$k] = $full[$i];
        $used[$i] = true;
    }
    foreach ($full as $i => $t)
    {
        if (!isset($used[$i]))
            mel_srch_put($out, $t);
    }
    return mel_srch_uniq($out, $at);
}

// The tiles of the next pages $res of the full search (mel_cat_more) into listing $list, a row of the search screen
// (mel_catv_add of view_catalog.php), after mel_srch_merge: a new tile paired (mel_srch_pair_key) with a tile of the
// suggestions left in it (not seen in the pages of the full search) takes its data under its key, not a second place;
// on reset also a tile merged before (its key, the id of the suggestion, is not its id: "tmdb:603" with "tt0133093"),
// whose id the new first page has seen again. Two tiles left of one title ("tt…" and "tmdb:…") both take its data: they
// are on the screen by their places, the second one goes when "Show all" is built anew (mel_catv_all_uniq). The cell of
// the id of a new tile has the same title - its data too; else a tile with no pair is added (mel_srch_put).
/**
 * @param MelCatList $list
 * @param MelCatResult $res
 * @param-out MelCatList $list
 * @return void
 */
function mel_srch_merge_next(&$list, $res)
{
    $left = array();
    foreach ($list['tiles'] as $k => $t)
    {
        if (!isset($list['st']['seen'][$t['id']]) || ($res['reset'] && strval($k) !== strval($t['id'])))
            $left[$k] = $t;
    }
    $by = mel_srch_pair_ix($left);
    $used = array();
    foreach ($res['tiles'] as $t)
    {
        $k = mel_srch_pair_key($by, $t, $used);
        if ($k !== null)
        {
            $used[$k] = true;
            $list['tiles'][$k] = $t;
        }
        $at = isset($list['tiles'][$t['id']]) ? $list['tiles'][$t['id']] : null;
        if ($at !== null && ($at['id'] === $t['id'] ||
            mel_srch_pair_key(mel_srch_pair_ix(array($at)), $t, array()) !== null))
            $list['tiles'][$t['id']] = $t;
        elseif ($k === null)
            mel_srch_put($list['tiles'], $t);
    }
}

// --- The meta of the tile under the focus. A tile of the suggestions the full answer does not have is short: often no
// description, no background, never the runtime, the age, the cast. The tick of the screen with the focus resting on it
// (mel_srch_tile_step of view_search.php) asks the meta of its title in the background (bg/meta_get.php), one at a time
// in php_server; the reply stays in memory by the title, and mel_srch_meta_fill completes the tiles of a row by it: when
// it comes and when a row is laid later (mel_srch_apply). A job of its own: a new letter does not let it go, a failure
// of it is of its title alone and turns off nothing of the search (MelSrchBg::$why). With no background nothing is
// asked: a synchronous request would hold the remote.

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

// The meta of tile $t asked in the background (MelSrchMeta::$job): the files of the jobs before out, mel_pg_bg_exec with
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
    $old = glob("$tmp/" . MEL_SRCH_META_RES . '*');
    foreach (array_merge(is_array($old) ? $old : array(), array("$tmp/" . MEL_SRCH_META_OUT)) as $f)
    {
        if (is_file($f))
            unlink($f);
    }
    $file = "$tmp/" . MEL_SRCH_META_RES . getmypid() . '_' . ++MelSrchMeta::$gen;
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
// meta of another title (mel_cm_same). No line of the log of a wait. -> whether a tile came.
/**
 * @return bool
 */
function mel_srch_meta_poll()
{
    $job = MelSrchMeta::$job;
    if (!$job)
        return false;
    clearstatcache();
    $there = is_file($job['file']);
    $age = microtime(true) - $job['t0'];
    if (!$there && $age >= 0 && $age < $job['dead'])
        return false;
    MelSrchMeta::$job = null;
    $key = $job['key'];
    list($type, $id) = explode(':', $key, 2);
    $r = $there ? mel_pick_bg_reply($job['file']) : null;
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
    return $tile !== null;
}

// Whether tile $t of listing $list of the search screen is short: no page of the full search had it (its id is not in
// seen of the listing) and mel_srch_meta_fill did not complete it. Not told by an empty description: some titles have
// none anywhere.
/**
 * @param MelCatList $list
 * @param MelCatTile $t
 * @return bool
 */
function mel_srch_tile_short($list, $t)
{
    return !isset($list['st']['seen'][$t['id']]) && !isset($list['filled'][mel_srch_meta_key($t)]);
}

// Tile $t completed by the tile $m of the meta of its title. Its own stay: the ids (the three of them decide what the
// releases are looked for by, mel_cat_rel_tmdb), the type, the name, the year and the poster it is on the screen with,
// the ratings it has. The rest is of the meta; what the meta has empty stays.
/**
 * @param MelCatTile $t
 * @param MelCatTile $m
 * @return MelCatTile
 */
function mel_srch_meta_tile($t, $m)
{
    foreach (array('description', 'background', 'country', 'runtime', 'age', 'ageUs', 'englishTitle', 'kpId',
        'originalLanguage', 'status') as $f)
    {
        if ($m[$f] !== '')
            $t[$f] = $m[$f];
    }
    if ($m['genres'])
        $t['genres'] = $m['genres'];
    if ($m['cast'])
        $t['cast'] = $m['cast'];
    if ($m['seasons'] > 0)
        $t['seasons'] = $m['seasons'];
    if ($m['logo'] !== '')
    {
        $t['logo'] = $m['logo'];
        $t['logoLang'] = $m['logoLang'];
    }
    if ($t['imdbRating'] === '')
        $t['imdbRating'] = $m['imdbRating'];
    if ($t['kpRating'] === '')
    {
        $t['kpRating'] = $m['kpRating'];
        $t['kpVotes'] = $m['kpVotes'];
    }
    return $t;
}

// The short tiles of listing $list whose title has a meta in memory completed (mel_srch_meta_tile), found by the title
// of the tile, not by its key (it may be the id of another title: mel_catv_list). Noted in filled of the listing by
// mel_srch_meta_key: true the tile changed, false the meta had nothing for it. Not in seen: mel_srch_merge_next would
// add the title of the next page beside it. No request.
/**
 * @param MelCatList $list
 * @param-out MelCatList $list
 * @return void
 */
function mel_srch_meta_fill(&$list)
{
    foreach ($list['tiles'] as $k => $t)
    {
        $key = mel_srch_meta_key($t);
        $m = $key !== '' && mel_srch_tile_short($list, $t) ? mel_srch_meta_known($key) : null;
        if (!$m || !$m['tile'])
            continue;
        $list['tiles'][$k] = mel_srch_meta_tile($t, $m['tile']);
        $list['filled'][$key] = $list['tiles'][$k] !== $t;
    }
}
