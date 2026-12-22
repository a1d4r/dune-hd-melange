<?php
// The numbering of Cinemeta of an anime numbered on and the pairs of the tail of another title: the runs file
// cin_<imdb>.json and the tail file tail_<imdb>.json in data_dir, their checks, and the ids of the streams and files of
// the episodes by them (mel_rel_id, mel_stream_ask, mel_ep_want); the titles and specials of a list of the own card.
// Functions are global; the require order is in main.php. PHP 5.3.6, firmware API only.
// Types in the PHPDoc: phpstan-types.neon of the repository.

// Runs of the numbering of Cinemeta of a list at most (mel_cin_valid): One Piece has under 40.
define('MEL_CIN_RUNS_MAX', 1000);

// The runs file of the series of IMDb $imdb in data_dir (mel_cin_save), '' without data_dir.
/**
 * @param string $imdb
 * @return string
 */
function mel_cin_path($imdb)
{
    return mel_data_dir() !== '' && preg_match('/^tt[0-9]{1,10}$/D', $imdb) ? mel_data_dir() . "/cin_$imdb.json" : '';
}

// Runs $runs (mel_cin_valid) of the numbering of Cinemeta of an anime numbered on, IMDb $imdb, to its file in
// data_dir (~1 KB; written again only when they change): the ways in of the native card and "Continue" number the
// episodes of the list by them with no meta and no network (mel_movie: "S21E32 (923)", the file 923 of a pack).
// Logged when written.
/**
 * @param string $imdb
 * @param list<array{int, int, int}> $runs
 * @return void
 */
function mel_cin_save($imdb, $runs)
{
    $path = mel_cin_path($imdb);
    $data = json_encode($runs);
    if ($path === '' || !$runs || (is_file($path) && file_get_contents($path) === $data))
        return;
    mel_log("cinemeta: runs of $imdb " . (mel_write_file($path, $data) ? 'saved' : 'not saved'));
}

// The runs of the series of IMDb $imdb from its file (mel_cin_save), none for none or a bad one.
/**
 * @param string $imdb
 * @return list<array{int, int, int}>
 */
function mel_cin_load($imdb)
{
    $path = mel_cin_path($imdb);
    $size = $path !== '' && is_file($path) ? filesize($path) : 0;
    return $size > 0 && $size <= 65536 ? mel_cin_valid(json_decode(strval(file_get_contents($path)), true)) : array();
}

// The runs of the numbering of Cinemeta of a list from the own card (aio_cin of movie_str, mel_oc_watch;
// mel_cm_cin_runs) checked: each array(the first number of episodes, ascending from 1; a season of Cinemeta,
// 0 for numbers of no pair; its episode, 0 with season 0), MEL_CIN_RUNS_MAX at most; anything else: none.
// Season 0 is "no pair", not the specials: the server pairs S0 of Cinemeta, and the plugin keeps it out of the
// runs (an episode paired with a special is a number of no pair, mel_cm_eps).
/**
 * @param mixed $v
 * @return list<array{int, int, int}>
 */
function mel_cin_valid($v)
{
    if (!is_array($v) || count($v) > MEL_CIN_RUNS_MAX)
        return array();
    $out = array();
    $last = 0;
    foreach ($v as $r)
    {
        if (!is_array($r) || count($r) !== 3 || !isset($r[0], $r[1], $r[2]) || !is_int($r[0]) || !is_int($r[1]) ||
            !is_int($r[2]) || $r[0] <= $last || $r[1] < 0 || $r[1] > 9999 || $r[2] < 0 || $r[2] > 99999 ||
            ($r[1] > 0) !== ($r[2] > 0))
            return array();
        $out[] = array($r[0], $r[1], $r[2]);
        $last = $r[0];
    }
    return $out;
}

// The file of the pairs of the tail of the series of IMDb $imdb in data_dir (mel_tail_save), '' without data_dir.
/**
 * @param string $imdb
 * @return string
 */
function mel_tail_path($imdb)
{
    return mel_data_dir() !== '' && preg_match('/^tt[0-9]{1,10}$/D', $imdb) ? mel_data_dir() . "/tail_$imdb.json" : '';
}

// The pairs of the tail of another title $tail of the series of IMDb $imdb (tail of mel_cm_pairs: Bleach S17E30 is
// tt14986406:3:4) to their file in data_dir (written again only when they change): the ways in of the native card and
// "Continue" ask the streams of such an episode by them with no meta (mel_movie, mel_stream_ask). Logged when written.
/**
 * @param string $imdb
 * @param array<string, string> $tail
 * @return void
 */
function mel_tail_save($imdb, $tail)
{
    $path = mel_tail_path($imdb);
    $data = json_encode($tail);
    if ($path === '' || !$tail || (is_file($path) && file_get_contents($path) === $data))
        return;
    mel_log("tail: of $imdb " . (mel_write_file($path, $data) ? 'saved' : 'not saved'));
}

// The pairs of the tail of the series of IMDb $imdb from its file (mel_tail_save), none for none or a bad one.
/**
 * @param string $imdb
 * @return array<string, string>
 */
function mel_tail_load($imdb)
{
    $path = mel_tail_path($imdb);
    $size = $path !== '' && is_file($path) ? filesize($path) : 0;
    return $size > 0 && $size <= 262144 ? mel_tail_valid(json_decode(strval(file_get_contents($path)), true)) : array();
}

// The pairs of the tail of a list (aio_tail of movie_str, mel_oc_watch_in; its file, mel_tail_load) checked: "<season>:
// <episode>" of the card => "<tt>:<season>:<episode>" of the other title, MEL_CM_EPS_MAX at most; anything else: none.
/**
 * @param mixed $v
 * @return array<string, string>
 */
function mel_tail_valid($v)
{
    if (!is_array($v) || count($v) > MEL_CM_EPS_MAX)
        return array();
    $out = array();
    foreach ($v as $k => $p)
    {
        if (!is_string($p) || !preg_match('/^[1-9][0-9]{0,3}:[1-9][0-9]{0,4}$/D', strval($k)) ||
            !preg_match('/^tt[0-9]{1,10}:[1-9][0-9]{0,3}:[1-9][0-9]{0,4}$/D', $p))
            return array();
        $out[strval($k)] = $p;
    }
    return $out;
}

// The titles of the episodes of a list from the own card (aio_titles of movie_str, mel_oc_watch) checked:
// "<season>:<episode>" as the list asks them (season 0: a special) => one line, not empty, MEL_CM_EPS_MAX at most;
// anything else left out.
/**
 * @param mixed $v
 * @return array<string, string>
 */
function mel_titles_valid($v)
{
    $out = array();
    if (!is_array($v) || count($v) > MEL_CM_EPS_MAX)
        return $out;
    foreach ($v as $k => $t)
    {
        $t = is_string($t) ? mel_one_line($t) : '';
        if ($t !== '' && preg_match('/^(0|[1-9][0-9]{0,3}):[1-9][0-9]{0,4}$/D', strval($k)))
            $out[strval($k)] = $t;
    }
    return $out;
}

// The specials out of a list from the own card (aio_specials of movie_str, mel_oc_watch_in; mel_cm_specials_out)
// checked: their numbers of Cinemeta, ascending, MEL_CM_EPS_MAX at most; anything else: none.
/**
 * @param mixed $v
 * @return list<int>
 */
function mel_specials_valid($v)
{
    if (!is_array($v) || count($v) > MEL_CM_EPS_MAX)
        return array();
    $out = array();
    $last = 0;
    foreach ($v as $e)
    {
        if (!is_int($e) || $e <= $last || $e > 99999)
            return array();
        $out[] = $e;
        $last = $e;
    }
    return $out;
}

// Number $n of an episode of a series numbered on (season 1 of its meta) -> array(season, episode) of Cinemeta by
// runs $runs (mel_cin_valid): by the run of $n; null for none (a number of no pair, no runs).
/**
 * @param list<array{int, int, int}> $runs
 * @param int $n
 * @return array{int, int}|null
 */
function mel_cin_pair($runs, $n)
{
    $run = null;
    foreach ($runs as $r)
    {
        if ($r[0] > $n)
            break;
        $run = $r;
    }
    return $run && $run[1] > 0 ? array($run[1], $run[2] + $n - $run[0]) : null;
}

// Episode $e of season $s of Cinemeta -> its number of the meta by runs $runs (mel_cin_valid), the back of
// mel_cin_pair; 0 for none. A run goes up to the next one, the last one on.
/**
 * @param list<array{int, int, int}> $runs
 * @param int $s
 * @param int $e
 * @return int
 */
function mel_cin_abs($runs, $s, $e)
{
    foreach ($runs as $i => $r)
    {
        $len = isset($runs[$i + 1]) ? $runs[$i + 1][0] - $r[0] : PHP_INT_MAX;
        if (mel_wh_main_season($s) && $r[1] === $s && $e >= $r[2] && $e - $r[2] < $len)
            return $r[0] + $e - $r[2];
    }
    return 0;
}

// The number of the meta of episode S$s E$e of an anime numbered on by the runs $runs of the numbering of
// Cinemeta (mel_cin_valid: cin of a list, of the own card or its runs file; cin of the meta): 923 for S21E32
// of One Piece; 0 for none, without runs, or the same as the episode (S1E5 is the 5th).
/**
 * @param list<array{int, int, int}> $runs
 * @param int $s
 * @param int $e
 * @return int
 */
function mel_cin_n($runs, $s, $e)
{
    $n = $e > 0 ? mel_cin_abs($runs, $s, $e) : 0;
    return $n > 0 && !($s === 1 && $n === $e) ? $n : 0;
}

// The id of the releases of card $mv: its IMDb, else "tmdb:<id>" of its TMDB (a series too: AIOStreams takes no
// "tmdbtv:"; owner 20.11.2026); '' none - no releases (Lampac only). An IMDb the catalog matched (rel_tmdb, mel_movie):
// its TMDB (owner 21.11.2026; AIOStreams knows that tt hours later only), the numbering of the episodes as it is.
/**
 * @param array{imdb: string, tmdb?: string, rel_tmdb?: bool} $mv
 * @return string
 */
function mel_rel_id($mv)
{
    $tmdb = isset($mv['tmdb']) ? $mv['tmdb'] : '';
    if ($mv['imdb'] !== '' && ($tmdb === '' || empty($mv['rel_tmdb'])))
        return $mv['imdb'];
    return $tmdb !== '' ? "tmdb:$tmdb" : '';
}

// The id of the streams of S$s E$e of $mv (mel_rel_id; a movie: the id alone): "<id>:<s>:<e>"; an episode of the tail of
// another title (tail of mel_movie) its pair there, "<tt>:<s>:<e>" (logged). -> array(id, for mel_fetch: array(its number
// of the meta, season, episode) for a list of an anime numbered on (mel_cin_n; logged), else null).
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return array{string, array{int, int, int}|null}
 */
function mel_stream_ask($mv, $s, $e)
{
    $id = mel_rel_id($mv);
    if (!$mv['series'])
        return array($id, null);
    $tail = mel_tail_pair($mv, $s, $e);
    if ($tail)
    {
        $tid = implode(':', $tail);
        mel_log(sprintf('tail: S%02dE%02d is %s', $s, $e, $tid));
        return array($tid, null);
    }
    $n = mel_cin_n($mv['cin'], $s, $e);
    if ($n > 0)
        mel_log(sprintf('cinemeta: S%02dE%02d is the episode %d', $s, $e, $n));
    return array("$id:$s:$e", $n > 0 ? array($n, $s, $e) : null);
}

// The pair of S$s E$e of $mv in the tail of another title (tail of mel_movie, mel_tail_valid) -> array(its IMDb, season,
// episode); null: not an episode of the tail.
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return array{string, int, int}|null
 */
function mel_tail_pair($mv, $s, $e)
{
    if (!isset($mv['tail']["$s:$e"]))
        return null;
    $p = explode(':', $mv['tail']["$s:$e"]);
    return array($p[0], intval($p[1]), intval($p[2]));
}

// The episode S$s E$e of $mv as the file of a row names it (mel_has_ep, mel_release_pick, mel_release_row) -> array(season,
// episode, number). An episode of the tail of another title: its pair there (mel_tail_pair: S17E30 of Bleach is S3E4 of
// Bleach: Thousand-Year Blood War), the number the negative of the episode of the card, its number through the tail
// (-30: "- 30" of a pack of it); else S$s E$e and its number of the meta of an anime numbered on (mel_cin_n), 0 none.
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return array{int, int, int}
 */
function mel_ep_want($mv, $s, $e)
{
    $tail = mel_tail_pair($mv, $s, $e);
    return $tail ? array($tail[1], $tail[2], -$e) : array($s, $e, mel_cin_n($mv['cin'], $s, $e));
}

// Row $r of a reply of an episode of an anime numbered on ($cin of mel_stream_ask) has a wrong file of a pack:
// no season in its name, the episode of Cinemeta there and not its number ("032" of a pack "1-130" for S21E32,
// the 923rd episode of One Piece; AIOStreams counts a pack without a season so).
/**
 * @param MelRow $r
 * @param array{int, int, int}|null $cin
 * @return bool
 */
function mel_cin_wrong($r, $cin)
{
    return $cin !== null && $cin[2] !== $cin[0] && $r['pf_seasons'] === null &&
        in_array($cin[2], $r['pf_episodes'], true) && !in_array($cin[0], $r['pf_episodes'], true);
}

