<?php
// The watch state of every card of the history of the Dune (one pass, memory of php_server) for the badges of
// the tiles of the catalog and the tab "TV" and the text of the line of the info panel (mel_pg_info_text; the line itself:
// mel_catv_hist_row of view_catalog_info.php) and our records of the releases (mel_wh_ours_all). Read only of the
// history (history.php has the rules); the pairs card ->
// IMDb / TMDB of the tiles: links.php. Needs history.php, links.php (mel_pg_tile_cards), main.php (mel_log, MEL_SUP_ID,
// MEL_DUNE_ID), settings_files.php (mel_write_file), common.php (mel_fw_r, mel_tr), font_w.php (mel_gc_sum),
// view_catalog.php (MEL_CATV_RATE_PX), view_card.php (mel_oc_day).

require_once dirname(__FILE__) . '/font_w.php';

// The state is checked against the files once a second at most: r25 asks ~28 rows a screen.
define('MEL_PG_SIG_S', 1.0);
// Begun, of an episode: this many s or % of it watched (mel_pg_begun); a movie is begun at any place (mel_pg_begun_movie).
define('MEL_PG_BEGUN_S', 120);
define('MEL_PG_BEGUN_PCT', 2);
// A record with no number of an episode of a video shorter than this many s (a trailer, a clip of 30 s under the id of
// the card) is not of the state (mel_pg_visit): no tile of "Continue", no badge, no line of the panel by it (decision of
// the owner 16.11.2026); of no length (0, none) it is; an episode of any length is (a short anime). The own card and the
// marks do not go by it.
define('MEL_PG_SHORT_S', 600);
// The badges, in px of the poster 190x285 of a row (movies/movie_helper.php r25, add_movie_ritem;
// the plate of "S1 E3" a tab of the bar, P-B of the designer, decision of the owner 15.11.2026): the bar at the
// bottom, the line over it, the tick over the bar right.
define('MEL_PG_W', 190);
define('MEL_PG_H', 285);
define('MEL_PG_BAR_H', 8);
define('MEL_PG_BAR_ON', '#FFFFFFFF');
define('MEL_PG_BAR_OFF', '#FF404040');
define('MEL_PG_BAR_LINE', '#FF000000');
define('MEL_PG_TICK', 'plugin_file://%shell_ext%/icons/watched_poster.png');
// r24 and older have no watched_poster.png: the small tick of the same look.
define('MEL_PG_TICK_OLD', 'plugin_file://%shell_ext%/icons/watched_small.png');
// The tick: this wide and high, this many px in from the right edge and over the bar (the wall of MelKit::poster too).
define('MEL_PG_TICK_W', 41);
define('MEL_PG_TICK_H', 31);
define('MEL_PG_TICK_IN', 12);
define('MEL_PG_TICK_OVER', 5);
define('MEL_PG_EP_DARK', '#E6000000');
define('MEL_PG_EP_H', 32);
define('MEL_PG_EP_PAD', 8);
// The clock of a series waiting for its next episode (variant B of the designer, decision of the owner 29.11.2026): on
// a plate as that of "S1 E3", as high, in the bottom right corner, where the tick of a watched one is.
define('MEL_PG_SOON', 'plugin_file://img/rate1_soon.png');
define('MEL_PG_SOON_W', 36);
class MelPg
{
    // The state by movie_id (mel_pg_index) and the signature of the history files it is of.
    /** @var array<string, MelPgEntry> */
    public static $idx = array();
    /** @var string|null */
    public static $sig = null;
    // When the signature was last checked (microtime); 0: never, the state not built.
    /** @var float */
    public static $sig_t = 0.0;
    // What the last line of the log said of an empty state ('no folder', '0 cards'; '': cards), so once.
    /** @var string */
    public static $said = '';
}

// The accumulators of the one pass over the history for both MelPg::$idx and MelWh::$all (mel_pg_history_read).
class MelPgScan
{
    /** @var array<int|string, int> */
    public $set = array();
    /** @var array<string, array<string, int>> */
    public $own = array();
    /** @var array{string, array<int|string, int>} */
    public $ours = array('', array());
    /** @var array<string, array<string, mixed>> */
    public $cards = array();
    /** @var array<string, float> */
    public $all = array();
}

// --- The state of the history.

// The record $w of the history the shell keeps for a card (mel_wh_kept) -> a copy of the fields the
// badges, the line of the panel and mel_wh_pick read.
/**
 * @param stdClass $w
 * @return stdClass
 */
function mel_pg_slim($w)
{
    $o = new stdClass();
    foreach (array('uid', 'url', 's', 'e', 'pos', 'len', 'start', 'watched', 'title', 'icon', 'series') as $k)
    {
        if (isset($w->$k) && is_scalar($w->$k))
            $o->$k = $w->$k;
    }
    return $o;
}

// The records of the history, the latest first, into $acc by movie_id: the latest record of any kind
// (w, with its end and whether it is watched by itself), the state of a series of its episode records
// as mel_wh_series_visit makes it, the latest episode record of the main seasons watched or begun (ep: the record, seen:
// watched, mel_wh_ep_watched; null: none). A record of no episode of a video under MEL_PG_SHORT_S is passed over, as if
// none.
// $arg: array(mel_wh_marked_set(), the marks of the own card by movie_id).
/**
 * @param mixed $w
 * @param array{array<int|string, int>, array<string, array<string, int>>} $arg
 * @param array<string, array<string, mixed>> $acc
 * @return bool
 */
function mel_pg_visit($w, $arg, &$acc)
{
    $mid = mel_wh_kept($w);
    if ($mid === '' || !($w instanceof stdClass))
        return false;
    list(, , , $len) = mel_wh_rec($w);
    $ep = isset($w->e) && is_numeric($w->e) && intval($w->e) >= 1;
    if (!$ep && $len > 0 && $len < MEL_PG_SHORT_S)
        return false;
    if (!isset($acc[$mid]))
    {
        list(, , $pos, $len, $uid) = mel_wh_rec($w);
        $end = mel_wh_end($w);
        $mark = isset($arg[0][$uid]) ? $arg[0][$uid] : 0;
        $acc[$mid] = array('w' => mel_pg_slim($w), 'end' => $end,
            'seen' => mel_wh_full($pos, $len) || mel_wh_mark_on($mark, $end), 'st' => array(), 'ep' => null);
    }
    $marks = isset($arg[1][$mid]) ? $arg[1][$mid] : array();
    if ($ep)
    {
        $st = $acc[$mid]['st'];
        $had = isset($st['last']);
        mel_wh_series_visit($w, array($mid, $arg[0], $marks, array()), $st);
        if (!$had && isset($st['last']))
            $st['last'] = mel_pg_slim($st['last']);
        $acc[$mid]['st'] = $st;
        // An episode under the threshold, not watched, is passed over (15 s of the next one after a
        // watched one: the badge of the watched one); a special (season 0) too, as by the own card (decision 3 of the
        // owner 11.12.2026).
        if ($acc[$mid]['ep'] === null)
        {
            list($s, , $pos, $len) = mel_wh_rec($w);
            $seen = mel_wh_ep_watched($w, $arg[0], $marks);
            if (mel_wh_main_season($s) && ($seen || mel_pg_begun($pos, $len)))
                $acc[$mid]['ep'] = array('w' => mel_pg_slim($w), 'seen' => $seen);
        }
    }
    return false;
}

// The marks of the own card in $set (mel_wh_marked_set) by the movie_id of their uids, one pass: movie_id =>
// what mel_wh_marks gives of it.
/**
 * @param array<int|string, int> $set
 * @return array<string, array<string, int>>
 */
function mel_pg_own_marks($set)
{
    $out = array();
    $p = '/^' . MEL_SUP_ID . ':(' . MEL_DUNE_ID . '):(-?[0-9]{1,5}):(-?[0-9]{1,5}):m$/D';
    foreach ($set as $uid => $ts)
    {
        if (preg_match($p, strval($uid), $m) && intval($m[2]) >= 0 && intval($m[3]) >= 0)
            $out[$m[1]][intval($m[2]) . ':' . intval($m[3])] = $ts;
    }
    return $out;
}

// A line of the log of an empty state $what ('no folder', '0 cards') only when it was not the last one said.
/**
 * @param string $what
 * @param string $line
 * @return void
 */
function mel_pg_say($what, $line)
{
    if ($what === '' || MelPg::$said !== $what)
        mel_log($line);
    MelPg::$said = $what;
}

// The state of every card of the history, read again when its files change (mel_wh_sig, watched_movies.txt
// too), the signature checked once in MEL_PG_SIG_S: movie_id => w (the latest record of any supplier or a
// local file, null: none), end (of it), seen (it watched: by position or its uid marked, mel_wh_mark_on),
// movie_mark (the card marked in watched_movies.txt: watched at any time, as watch_history.php r24 and r25
// read it), series (MelWhSeries of its episode records and the marks of the own card, as mel_wh_series; null:
// no episode record and no mark), ep (the latest episode record watched or begun and whether it is watched,
// mel_pg_visit; null: none).
/**
 * @return array<string, MelPgEntry>
 */
function mel_pg_index()
{
    $now = mel_now();
    if (MelPg::$sig_t > 0 && $now - MelPg::$sig_t >= 0 && $now - MelPg::$sig_t < MEL_PG_SIG_S)
        return MelPg::$idx;
    MelPg::$sig_t = $now;
    if (!is_dir(MEL_WH_PATH) || !is_readable(MEL_WH_PATH))
    {
        MelPg::$sig = null;
        MelPg::$idx = array();
        mel_pg_say('no folder', 'progress: ' . (is_dir(MEL_WH_PATH) ? 'folder not readable' : 'no folder'));
        return MelPg::$idx;
    }
    $sig = mel_wh_sig();
    if ($sig !== null && $sig === MelPg::$sig)
        return MelPg::$idx;
    list($idx, ) = mel_pg_history_read($sig, true);
    mel_pg_say($idx ? '' : '0 cards', sprintf('progress: %d cards, %.0f ms', count($idx), (mel_now() - $now) * 1000));
    return $idx;
}

// The history in one pass for the state of the cards (MelPg::$idx) and our records of the releases (MelWh::$all,
// $last, $lib, $lib_ep; mel_wh_ours_all): the files are read once (mel_wh_find). $sig: the signature mel_wh_sig gave
// (null: read again next time). $index: the pass is of mel_pg_index (its tag of the log and the count of cards in the
// line); else of mel_wh_ours_all. -> array($idx, $all).
/**
 * @param string|null $sig
 * @param bool $index
 * @return array{array<string, MelPgEntry>, array<string, float>}
 */
function mel_pg_history_read($sig, $index)
{
    $scan = new MelPgScan();
    $scan->set = mel_wh_marked_set();
    $scan->own = mel_pg_own_marks($scan->set);
    $scan->ours = array(MEL_SUP_ID . ':', $scan->set);
    MelWh::$last_new = array();
    MelWh::$lib_new = array();
    MelWh::$lib_ep_new = array();
    $acc = $index ? mel_wh_find('progress: index', 'mel_pg_visit_cards', $scan) :
        mel_wh_find('progress', 'mel_wh_ours_visit_all', $scan);
    // No folder or not readable: no state of the cards (as mel_pg_index), the marks alone too.
    $dir = is_dir(MEL_WH_PATH) && is_readable(MEL_WH_PATH);
    /** @var array<string, array<string, mixed>> $cards */
    $cards = $dir ? ($index ? $acc : $scan->cards) : array();
    $own = $dir ? $scan->own : array();
    $idx = array();
    foreach ($cards as $mid => $a)
    {
        $st = $a['st'];
        $last = isset($st['last']) && $st['last'] instanceof stdClass ? $st['last'] : null;
        unset($st['last']);
        // Episodes of specials alone: a series of no latest record (mel_wh_series_visit), not a movie.
        $idx[strval($mid)] = array('w' => $a['w'], 'end' => $a['end'], 'seen' => $a['seen'], 'movie_mark' => false,
            'series' => $last || $st ? array('w' => $last, 'prog' => $st, 'marks' => isset($own[$mid]) ? $own[$mid] : array()) : null,
            'ep' => $a['ep']);
    }
    // The marks of the own card with no record of their series, as mel_wh_series.
    foreach ($own as $mid => $marks)
    {
        if (!isset($idx[$mid]))
            $idx[$mid] = array('w' => null, 'end' => 0, 'seen' => false, 'movie_mark' => false, 'series' => null, 'ep' => null);
        $st = $idx[$mid]['series'] ? $idx[$mid]['series'] : array('w' => null, 'prog' => array(), 'marks' => $marks);
        $st['prog'] = mel_wh_series_fill($st['prog'], $marks);
        $idx[$mid]['series'] = $st;
    }
    if ($dir)
    {
        foreach (mel_wh_marked_set('watched_movies.txt') as $mid => $ts)
        {
            $mid = strval($mid);
            if (!isset($idx[$mid]))
                $idx[$mid] = array('w' => null, 'end' => 0, 'seen' => false, 'movie_mark' => true, 'series' => null, 'ep' => null);
            else
                $idx[$mid]['movie_mark'] = true;
        }
    }
    /** @var array<string, float> $all */
    $all = $index ? $scan->all : $acc;
    MelWh::$sig = $sig;
    MelWh::$all = $all;
    MelWh::$last = MelWh::$last_new;
    MelWh::$last_new = array();
    MelWh::$lib = MelWh::$lib_new;
    MelWh::$lib_new = array();
    MelWh::$lib_ep = MelWh::$lib_ep_new;
    MelWh::$lib_ep_new = array();
    MelPg::$sig = $sig;
    MelPg::$idx = $idx;
    return array($idx, $all);
}

// Our records (uid "aio:..."): uid => share of its latest record, 0 without
// progress, 1 once watched (by position or marked). Read again only when the
// history files change, in the same pass as the state of the cards (mel_pg_history_read).
/**
 * @return array<string, float>
 */
function mel_wh_ours_all()
{
    $t = microtime(true);
    $sig = mel_wh_sig();
    if ($sig !== null && $sig === MelWh::$sig)
    {
        mel_log(sprintf('progress: cache hit, %d releases, %.0f ms', count(MelWh::$all), (microtime(true) - $t) * 1000));
        return MelWh::$all;
    }
    list(, $all) = mel_pg_history_read($sig, false);
    MelPg::$sig_t = mel_now();
    return $all;
}

// The history in one pass, the cards its accumulator ($acc of mel_wh_find): the state of the cards (mel_pg_visit)
// and our records (mel_wh_ours_visit) into $scan->all; $acc: the cards.
/**
 * @param mixed $w
 * @param MelPgScan $scan
 * @param array<string, array<string, mixed>> $acc
 * @return bool
 */
function mel_pg_visit_cards($w, $scan, &$acc)
{
    mel_pg_visit($w, array($scan->set, $scan->own), $acc);
    mel_wh_ours_visit($w, $scan->ours, $scan->all);
    return false;
}

// The history in one pass, our records its accumulator ($acc of mel_wh_find): our records (mel_wh_ours_visit) and
// the state of the cards (mel_pg_visit) into $scan->cards; $acc: our records.
/**
 * @param mixed $w
 * @param MelPgScan $scan
 * @param array<string, float> $acc
 * @return bool
 */
function mel_wh_ours_visit_all($w, $scan, &$acc)
{
    mel_wh_ours_visit($w, $scan->ours, $acc);
    mel_pg_visit($w, array($scan->set, $scan->own), $scan->cards);
    return false;
}

// The state is old: the next mel_pg_index reads the history again (a mark just made).
/**
 * @return void
 */
function mel_pg_stale()
{
    MelPg::$sig = null;
    MelPg::$sig_t = 0.0;
}

// --- Marks "watched" (update_watched_marks of the shell): the row "Continue", POP UP of a tile, MENU of the own card.

// What a mark of card $mid of the type $type would do, of the state of the history only (no request): 'on' (not
// watched), 'off' (watched by a mark: a movie marked in watched_movies.txt or by the mark of its record; a series
// watched whole by its badge, mel_pg_badge: all its episodes out, or marked in watched_movies.txt with no list of
// them, and marked: in watched_movies.txt or a uid of it in watched_files.txt, mel_wh_marked_of), '' (a movie or a
// series watched by its position, no mark: no mark takes it off, as an episode of the own card).
/**
 * @param string $mid
 * @param string $type
 * @return string
 */
function mel_pg_mark_kind($mid, $type)
{
    $idx = mel_pg_index();
    $ent = $mid !== '' && isset($idx[$mid]) ? $idx[$mid] : null;
    if (!$ent)
        return 'on';
    if ($type === 'series')
    {
        $b = mel_pg_badge($ent, true, $mid);
        // One waiting for its next episode (soon): as one watched whole.
        if (!$b || !($b['all'] || isset($b['soon'])))
            return 'on';
        return $ent['movie_mark'] || mel_wh_marked_of($mid) ? 'off' : '';
    }
    if ($ent['movie_mark'])
        return 'off';
    if (!$ent['seen'])
        return 'on';
    list(, , $pos, $len) = mel_wh_rec($ent['w'] ? $ent['w'] : new stdClass());
    return mel_wh_full($pos, $len) ? '' : 'off';
}

// The uids "Снять отметку" of the movie of card $mid takes off with its movie_ids: of its latest record (mel_pg_index)
// if marked.
/**
 * @param string $mid
 * @return list<string>
 */
function mel_wh_movie_off_ids($mid)
{
    $idx = mel_pg_index();
    $rec = isset($idx[$mid]['w']) ? mel_wh_rec($idx[$mid]['w']) : null;
    return $rec && $rec[4] !== '' && mel_wh_marked($rec[4]) ? array($rec[4]) : array();
}

// update_watched_marks of uids $ids and cards $movie_ids, watched $on, then $post; the badges read the history anew
// (mel_pg_stale: the shell writes the files before $post).
/**
 * @param list<string> $ids
 * @param list<string> $movie_ids
 * @param bool $on
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_pg_mark_act($ids, $movie_ids, $on, $post)
{
    mel_pg_stale();
    return array(
        GuiAction::handler_string_id => UPDATE_WATCHED_MARKS_ACTION_ID,
        GuiAction::data => array(
            UpdateWatchedMarksActionData::item_ids => $ids,
            UpdateWatchedMarksActionData::movie_ids => $movie_ids,
            UpdateWatchedMarksActionData::watched => $on,
            UpdateWatchedMarksActionData::post_action => $post));
}

// --- Watched by its closing credits: an episode stopped or switched over within them ("Next episode" at from + 7 s of
// its countdown or by OK, P+, STOP) is watched by the mark of update_watched_marks, as "Отметить просмотренной" of the own
// card (the shell and mel_wh_full count it watched at 90 % and 30 s to the end only; decision of the owner 21.11.2026).
// The episodes played with credits (mel_cw_note): <tmp_dir>/MEL_CW_FILE, uid => array(the start of the credits, s; the
// time of the note; the uids to mark), the MEL_CW_MAX newest, none older than MEL_CW_AGE s; all gone once applied
// (mel_cw_take), those limits for a file never applied.
define('MEL_CW_FILE', 'credits_watched.json');
define('MEL_CW_MAX', 20);
define('MEL_CW_AGE', 604800);
// A record begun up to MEL_CW_SLACK s before its note is of that start (mel_cw_take): the shell keeps the start of a
// record 0-2 s before the one of its log line ((ADD) start), and a file of the disk starts at once - its record may be
// begun before the note; a record of a play before, older by more, is not.
if (!defined('MEL_CW_SLACK'))
    define('MEL_CW_SLACK', 10);

// The file of the episodes noted; '' without tmp_dir.
/**
 * @return string
 */
function mel_cw_path()
{
    $tmp = mel_tmp_dir();
    return $tmp !== '' ? "$tmp/" . MEL_CW_FILE : '';
}

// The episodes noted (mel_cw_note) of their file; none: array().
/**
 * @return array<string, array{int, int, list<string>}>
 */
function mel_cw_read()
{
    $f = mel_cw_path();
    $j = $f !== '' && is_file($f) ? json_decode(strval(file_get_contents($f, false, null, 0, 65536)), true) : null;
    $out = array();
    foreach (is_array($j) ? $j : array() as $uid => $x)
    {
        // abs: the clock may be set after the note (the date of the firmware at a boot).
        if (is_array($x) && isset($x[0], $x[1], $x[2]) && is_int($x[0]) && is_int($x[1]) && is_array($x[2]) &&
            abs(time() - $x[1]) < MEL_CW_AGE)
            $out[strval($uid)] = array($x[0], $x[1], array_values(array_map('strval', $x[2])));
    }
    return $out;
}

// The episodes $all to their file, the MEL_CW_MAX newest; tmp_dir made when not there (none after a reboot, and the
// note of mel_play goes before mel_movie_save).
/**
 * @param array<string, array{int, int, list<string>}> $all
 * @return void
 */
function mel_cw_write($all)
{
    $f = mel_cw_path();
    if ($f === '' || (!is_dir(dirname($f)) && !mkdir(dirname($f), 0755, true)) ||
        !mel_write_file($f, json_encode(array_slice($all, -MEL_CW_MAX, MEL_CW_MAX, true))))
        mel_log('credits: not written to tmp_dir');
}

// The type of the closing credits marker of the firmware (STREAM_MARKER_CLOSING_CREDITS), or null when the firmware
// has no markers: the one place that reads it (mel_credits of playback.php, mel_cw_note here).
/**
 * @return string|null
 */
function mel_closing_credits_marker()
{
    return defined('STREAM_MARKER_CLOSING_CREDITS') ? strval(constant('STREAM_MARKER_CLOSING_CREDITS')) : null;
}

// Item $ser of a vod_play with its markers $mk, episode $q:$e (the season as in its recent_uid, as asked: mel_cm_hkey)
// of card $dune_id: the start of its closing credits noted by its recent_uid, the uids to mark it as card_mark does -
// the mark of the own card (mel_wh_mark_uid: the native "Continue" of mel_wh_resume_ep sees it with wh_len), its
// recent_uid and $also (the native ones of its files on the disk). No credits, no uid (not linked): nothing.
/**
 * @param array<string, mixed> $ser
 * @param list<array<string, int|string>> $mk
 * @param string $dune_id
 * @param int|string $q
 * @param int $e
 * @param list<string> $also
 * @return void
 */
function mel_cw_note($ser, $mk, $dune_id, $q, $e, $also = array())
{
    $uid = isset($ser[PluginVodSeriesInfo::recent_uid]) ? strval($ser[PluginVodSeriesInfo::recent_uid]) : '';
    $type = mel_closing_credits_marker();
    foreach ($mk as $m)
    {
        if ($uid !== '' && $type !== null && $m[StreamMarker::type] === $type)
        {
            $all = mel_cw_read();
            unset($all[$uid]);
            $all[$uid] = array(intval($m[StreamMarker::from]), time(),
                array_values(array_unique(array_merge(array(mel_wh_mark_uid($dune_id, $q, $e), $uid), $also))));
            mel_cw_write($all);
            return;
        }
    }
}

// The uids to mark of the episodes noted (mel_cw_read) whose latest record (mel_cw_visit: of their uids, the native
// ones of their files too, the one begun last) began after their note (up to MEL_CW_SLACK s before it too), at the
// start of their credits or past it, not watched by its position (mel_wh_full) and the credits in its second half (no
// length: any) -> update_watched_marks of them; then all the notes gone (applied never while one of them plays: its
// record is there by then). The log: the counts. None noted, none to mark: array().
/**
 * @return list<string>
 */
function mel_cw_take()
{
    $all = mel_cw_read();
    if (!$all)
        return array();
    $of = array();
    foreach ($all as $x)
        $of += array_fill_keys($x[2], true);
    $recs = mel_wh_find('history: credits', 'mel_cw_visit', array($all, $of));
    $ids = array();
    $n = 0;
    foreach ($all as $x)
    {
        $w = null;
        foreach ($x[2] as $u)
        {
            if (isset($recs[$u]) && (!$w || mel_cw_start($recs[$u]) > mel_cw_start($w)))
                $w = $recs[$u];
        }
        if (!$w || mel_cw_start($w) < $x[1] - MEL_CW_SLACK)
            continue;
        list(, , $pos, $len) = mel_wh_rec($w);
        if ($pos >= $x[0] && !mel_wh_full($pos, $len) && ($len <= 0 || $x[0] >= $len / 2))
        {
            $ids = array_merge($ids, $x[2]);
            $n++;
        }
    }
    mel_cw_write(array());
    if ($ids)
        mel_log("credits: $n episodes stopped in their credits marked watched, of " . count($all) . ' noted');
    return array_values(array_unique($ids));
}

// Before $post (back from the player: card_finish, finish of the list; the own card opened; null: none): the episodes
// stopped in their credits (mel_cw_take) -> update_watched_marks of them, then $post; none: $post.
/**
 * @param MelAction|null $post
 * @return ($post is null ? MelAction|null : MelAction)
 */
function mel_cw_apply($post)
{
    $ids = mel_cw_take();
    return $ids ? mel_pg_mark_act($ids, array(), true, $post) : $post;
}

// The start of record $w; none: 0.
/**
 * @param stdClass $w
 * @return int
 */
function mel_cw_start($w)
{
    return isset($w->start) && is_numeric($w->start) ? intval($w->start) : 0;
}

// The latest record of each uid of the notes (array(the notes of mel_cw_read, their uids => true)), not deleted; done
// once each note has its own (its recent_uid): the records of the history go in time, a later one of a native uid of
// its file is met by then.
/**
 * @param mixed $w
 * @param array{array<string, array{int, int, list<string>}>, array<string, true>} $arg
 * @param array<string, stdClass> $acc
 * @return bool
 */
function mel_cw_visit($w, $arg, &$acc)
{
    $uid = $w instanceof stdClass && isset($w->uid) && is_string($w->uid) ? $w->uid : '';
    if ($uid === '' || !isset($arg[1][$uid]) || isset($acc[$uid]) || (isset($w->deleted) && $w->deleted == 1))
        return false;
    $acc[$uid] = $w;
    foreach ($arg[0] as $k => $x)
    {
        if (!isset($acc[$k]))
            return false;
    }
    return true;
}

// Begun, of an episode (the badge, the row "Continue"): MEL_PG_BEGUN_S or MEL_PG_BEGUN_PCT of $len watched.
/**
 * @param float $pos
 * @param float $len
 * @return bool
 */
function mel_pg_begun($pos, $len)
{
    return $len > 0 && ($pos >= MEL_PG_BEGUN_S || $pos * 100 >= MEL_PG_BEGUN_PCT * $len);
}

// Begun, of a movie: any place past its start, as the row "Continue" of the Dune (decision of the owner 11.12.2026); of no
// length (0, none) not, the bar has nothing to go by. An episode goes by mel_pg_begun: the badge passes over those under it.
/**
 * @param float $pos
 * @param float $len
 * @return bool
 */
function mel_pg_begun_movie($pos, $len)
{
    return $len > 0 && $pos > 0;
}

// What the badges and the line of the panel show of the state $ent of a card, as add_movie_ritem of
// movie_helper.php r25 for a card not of "My collection": marks of the own card made after the latest episode
// record watched or begun ends - the last of them by S/E watched (mel_wh_mark_last); a tile of a series ($series,
// by the type of the tile, not of the card of the Dune: a film in two parts is a card "series") or the latest
// record an episode: the latest episode record watched or begun (ep), the episodes under the threshold passed over,
// for a tile of a series whatever the latest record (a file or a trailer with no S/E); none such: a tile of a
// series none, else the latest record with no S/E as of a movie, watched (by itself) or begun (mel_pg_begun_movie). An
// episode watched, $mid (the card) given: the next one by the pair (mel_pg_badge_next). The card marked in
// watched_movies.txt: watched; a series (episodes in the history, or $series: the tile is one) - all of it, no episode,
// unless its episodes watched and the list of them (the pair) give the next one and it is over the mark
// (mel_pg_mark_over: a season out after the mark, "all out watched", decision of the owner; the mark is the way only
// with no list of them).
// -> pos, len (s, 0: none), watched (the movie or the episode), s and e (-1: none), all (a series watched whole: all its
// episodes out or marked whole), next (s, e: the episode after the watched one), soon (only of a next one not out yet:
// its date, mel_pg_badge_next; the mark of the card in watched_movies.txt stays over it); null: none.
/**
 * @param MelPgEntry $ent
 * @param bool $series
 * @param string $mid
 * @return MelPgBadge|null
 */
function mel_pg_badge($ent, $series = false, $mid = '')
{
    $st = $ent['series'];
    $p = $ent['ep'];
    $w = $ent['w'];
    $ep = $w && isset($w->e) && is_numeric($w->e) && intval($w->e) >= 1;
    $b = null;
    $mk = $st ? mel_wh_mark_last($st['marks'], $p ? mel_wh_end($p['w']) : 0) : null;
    if ($mk)
        $b = array('pos' => 0.0, 'len' => 0.0, 'watched' => true, 's' => $mk[0], 'e' => $mk[1], 'all' => false, 'next' => false);
    else if ($p && ($series || $ep))
    {
        list($s, $e, $pos, $len) = mel_wh_rec($p['w']);
        $b = array('pos' => max(0.0, $pos), 'len' => $len, 'watched' => $p['seen'], 's' => $s, 'e' => $e, 'all' => false, 'next' => false);
    }
    else if ($w && !$ep && !$series)
    {
        list(, , $pos, $len) = mel_wh_rec($w);
        if ($ent['seen'] || mel_pg_begun_movie($pos, $len))
            $b = array('pos' => max(0.0, $pos), 'len' => $len, 'watched' => $ent['seen'], 's' => -1, 'e' => -1, 'all' => false, 'next' => false);
    }
    $nb = $b && $mid !== '' && $st && $b['e'] >= 0 && $b['watched'] ? mel_pg_badge_next($b, $st, $mid) : $b;
    if ($ent['movie_mark'] && !($nb && $nb['next'] && !isset($nb['soon']) && mel_pg_mark_over($nb, $st, $mid)))
        return array('pos' => 0.0, 'len' => 0.0, 'watched' => true, 's' => -1, 'e' => -1, 'all' => $series || $st || $ep,
            'next' => false);
    return $nb;
}

// The badge $b of a watched episode of the series of card $mid of state $st (MelWhSeries) by the episodes of its pair
// out today (mel_pg_eps): the episode the own card offers after it (mel_wh_pick, as the row "Continue" and the button
// "Продолжить S1 E2"), next, not begun; none of them left - the next one of the season announced with a date
// (mel_pg_soon), next with soon its date: the series goes on, in the row "Continue" and not watched (decision of the
// owner 29.11.2026), else the series watched (all, as a movie); no episodes in the pair, the season of the record not
// in them: $b as it is.
/**
 * @param MelPgBadge $b
 * @param MelWhSeries $st
 * @param string $mid
 * @return MelPgBadge
 */
function mel_pg_badge_next($b, $st, $mid)
{
    $links = mel_pg_links();
    $l = isset($links[$mid]) ? $links[$mid] : null;
    $eps = mel_pg_eps($l, $b['s'], $b['e']);
    if (!$eps)
        return $b;
    $p = mel_wh_pick($st, $mid, $eps);
    $soon = $p['kind'] === 'first' ? mel_pg_soon($l, $eps, $b['s'], $b['e']) : null;
    if ($soon)
        return array('pos' => 0.0, 'len' => 0.0, 'watched' => false, 's' => $soon[0], 'e' => $soon[1], 'all' => false, 'next' => true,
            'soon' => $soon[2]);
    if ($p['kind'] === 'first')
        return array('pos' => 0.0, 'len' => 0.0, 'watched' => true, 's' => -1, 'e' => -1, 'all' => true, 'next' => false);
    if ($p['kind'] !== 'next' && $p['kind'] !== 'record')
        return $b;
    return array('pos' => 0.0, 'len' => 0.0, 'watched' => false, 's' => $p['s'], 'e' => $p['e'], 'all' => false, 'next' => true);
}

// The next episode of badge $nb (mel_pg_badge_next) of the series of card $mid of state $st takes the place of the mark of
// the card in watched_movies.txt: not if it is watched by $st (its record or a mark of the own card: S1 E1 watched again,
// S1 E2 marked - the series stays watched), nor if it is S<n> E1 of a season with no episode in $st by a pair with no
// dates (no src, no soon: season_numbers of play_action count the episodes not out yet - a season announced; better a
// new season missed than the tick lost for good, as "Отметить" marks only those of the meta out).
/**
 * @param MelPgBadge $nb
 * @param MelWhSeries $st
 * @param string $mid
 * @return bool
 */
function mel_pg_mark_over($nb, $st, $mid)
{
    $s = $nb['s'];
    if (isset($st['prog']["$s:{$nb['e']}"]) && $st['prog']["$s:{$nb['e']}"][2])
        return false;
    if ($nb['e'] !== 1)
        return true;
    $links = mel_pg_links();
    $l = isset($links[$mid]) ? $links[$mid] : array();
    if (isset($l['src']) || !empty($l['soon']))
        return true;
    foreach (array_keys($st['prog']) as $k)
    {
        if (intval($k) === $s)
            return true;
    }
    return false;
}

// The badge of the card of tile $t of the catalog: of the first of its cards (mel_pg_tile_cards) in the
// history, null for none.
/**
 * @param MelCatTile $t
 * @return MelPgBadge|null
 */
function mel_pg_tile_badge($t)
{
    $idx = mel_pg_index();
    if (!$idx)
        return null;
    $mid = mel_pg_tile_card($t, $idx);
    return $mid !== '' && isset($idx[$mid]) ? mel_pg_badge($idx[$mid], $t['type'] === 'series', $mid) : null;
}

// The card of tile $t: the first of its cards by the pairs (mel_pg_tile_cards) in the state $idx (mel_pg_index),
// else the first of them, '' for none.
/**
 * @param MelCatTile $t
 * @param array<string, MelPgEntry> $idx
 * @return string
 */
function mel_pg_tile_card($t, $idx)
{
    $cards = mel_pg_tile_cards($t);
    foreach ($cards as $mid)
    {
        if (isset($idx[$mid]))
            return $mid;
    }
    return $cards ? $cards[0] : '';
}

// --- Badges.

/**
 * @param int $x
 * @param int $y
 * @param int $w
 * @param int $h
 * @return array{w: int, h: int, x: int, y: int}
 */
function mel_pg_r($x, $y, $w, $h)
{
    return array('w' => $w, 'h' => $h, 'x' => $x, 'y' => $y);
}

// The stickers of badge $b on a poster of a row, after the rating: "S1 E3" of an episode on a plate as wide as the text,
// a tab of the bar (P-B): from the left edge, its bottom on the line of the bar, on the bottom edge with no bar; the tick
// of a watched movie or a series watched whole, the bar (full when watched) with the black line over it. A watched
// episode (no list of the episodes to tell the next one) and the next one have no bar and no tick: "S1 E10" stays true
// when a new season comes out (decisions of the owner). A next one not out yet (soon): the clock in the bottom right
// corner too.
/**
 * @param MelPgBadge $b
 * @return list<array<string, mixed>>
 */
function mel_pg_stickers($b)
{
    $out = array();
    $bar = MEL_PG_H - MEL_PG_BAR_H;
    $ep = $b['e'] >= 0 && !$b['all'];
    if ($ep)
    {
        $text = "S{$b['s']} E{$b['e']}";
        $tw = intval(mel_gc_sum($text, MEL_CATV_RATE_PX));
        $w = $tw + 2 * MEL_PG_EP_PAD;
        $y = ($b['watched'] || $b['next'] ? MEL_PG_H : $bar - 1) - MEL_PG_EP_H;
        $out[] = array(PluginRegularSticker::r => mel_pg_r(0, $y, $w, MEL_PG_EP_H), PluginRegularSticker::color => MEL_PG_EP_DARK);
        // The shell puts the text at the left of its r and a pixel over the middle (mel_catv_rate_stickers).
        $out[] = array(PluginRegularSticker::r => mel_pg_r(MEL_PG_EP_PAD, $y + 1, $w - MEL_PG_EP_PAD, MEL_PG_EP_H),
            PluginRegularSticker::text => $text);
    }
    if ($b['all'] || ($b['watched'] && !$ep))
    {
        $out[] = array(PluginRegularSticker::r => mel_pg_r(MEL_PG_W - MEL_PG_TICK_IN - MEL_PG_TICK_W,
            $bar - MEL_PG_TICK_OVER - MEL_PG_TICK_H, MEL_PG_TICK_W, MEL_PG_TICK_H), PluginRegularSticker::icon_url => mel_pg_tick_url());
    }
    if ($ep && isset($b['soon']))
        $out[] = array(PluginRegularSticker::r => mel_pg_r(MEL_PG_W - MEL_PG_SOON_W, MEL_PG_H - MEL_PG_EP_H, MEL_PG_SOON_W, MEL_PG_EP_H),
            PluginRegularSticker::icon_url => MEL_PG_SOON);
    if ($ep && ($b['watched'] || $b['next']))
        return $out;
    $x1 = $b['watched'] || $b['all'] ? MEL_PG_W : intval((MEL_PG_W * min($b['pos'], $b['len']) + $b['len'] / 2) / $b['len']);
    if ($x1 > 0)
        $out[] = array(PluginRegularSticker::r => mel_pg_r(0, $bar, $x1, MEL_PG_BAR_H), PluginRegularSticker::color => MEL_PG_BAR_ON);
    if ($x1 < MEL_PG_W)
        $out[] = array(PluginRegularSticker::r => mel_pg_r($x1, $bar, MEL_PG_W - $x1, MEL_PG_BAR_H),
            PluginRegularSticker::color => MEL_PG_BAR_OFF);
    $out[] = array(PluginRegularSticker::r => mel_pg_r(0, $bar - 1, MEL_PG_W, 1), PluginRegularSticker::color => MEL_PG_BAR_LINE);
    return $out;
}

// The marks of badge $b (null: none) on a poster the kit draws (MelKit::poster, MelKit::poster_cell), what mel_pg_stickers
// shows on one of a row: ep, "S1 E3" of an episode; soon, the clock of a next one not out yet; watched, the tick; share,
// that of the bar (-1: no bar).
/**
 * @param MelPgBadge|null $b
 * @return array{ep: string, soon: bool, watched: bool, share: float}
 */
function mel_pg_marks($b)
{
    if (!$b)
        return array('ep' => '', 'soon' => false, 'watched' => false, 'share' => -1.0);
    $ep = $b['e'] >= 0 && !$b['all'];
    $share = -1.0;
    if (!$ep || (!$b['watched'] && !$b['next']))
        $share = $b['watched'] || $b['all'] ? 1.0 : ($b['len'] > 0 ? min($b['pos'], $b['len']) / $b['len'] : 0.0);
    return array('ep' => $ep ? "S{$b['s']} E{$b['e']}" : '', 'soon' => $ep && isset($b['soon']),
        'watched' => $b['all'] || ($b['watched'] && !$ep), 'share' => $share);
}

// The picture of the tick of a watched poster: the shell's of this firmware.
/**
 * @return string
 */
function mel_pg_tick_url()
{
    $r = mel_fw_r();
    return $r > 0 && $r < 25 ? MEL_PG_TICK_OLD : MEL_PG_TICK;
}

// The text of the line of the panel of badge $b: "Просмотрено" (a movie, a series watched whole), "S1 E10
// просмотрена" (an episode), "Следующая: S1 E2" (the next one), "S1 E2 выйдет 4 декабря" (the next one not out yet;
// with the year when it is not this one), or "Осталось H:MM" (the minutes up) with ", S1 E3" of an episode.
/**
 * @param MelPgBadge $b
 * @param string $lang
 * @return string
 */
function mel_pg_info_text($b, $lang)
{
    $ep = "S{$b['s']} E{$b['e']}";
    if ($b['all'] || ($b['watched'] && $b['e'] < 0))
        return mel_tr($lang, 'cp_watched');
    if (isset($b['soon']))
        return str_replace('{d}', mel_oc_day($b['soon'], $lang, false, substr($b['soon'], 0, 4) !== gmdate('Y')),
            mel_tr($lang, 'cp_soon', $ep));
    if ($b['next'])
        return sprintf(mel_tr($lang, 'cp_next'), $ep);
    if ($b['watched'])
        return sprintf(mel_tr($lang, 'cp_ep_watched'), $ep);
    // Minutes up: 45 s left is "0:01".
    $min = intval(ceil(max(0.0, $b['len'] - min($b['pos'], $b['len'])) / 60));
    $s = sprintf(mel_tr($lang, 'cp_left'), sprintf('%d:%02d', intval($min / 60), $min % 60));
    // A no-break space after the comma, as the native line.
    return $b['e'] >= 0 ? "$s,\xC2\xA0$ep" : $s;
}
