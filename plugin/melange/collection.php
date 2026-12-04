<?php
// The data of the section "Коллекция": a record of each title of the media library of the Dune Melange can play
// (mel_lib_titles: those of the row "На диске", a title the Dune knows no IMDb and no TMDB of too), of the index and
// folder_movies of the Dune and its history only - no request, no meta of Melange. The records made once for the index,
// folder_movies and the pairs (MelColl::$data), the badges of the history apart (MelColl::$seen: a mark "watched"
// changes only them); the count of the files of no card (unknown_files) and the folders being indexed beside them.
// No screen here. Needs library.php (mel_lib_titles, mel_lib_shown, mel_lib_years, mel_lib_tags, mel_lib_res,
// mel_lib_quality, mel_lib_read_index, mel_lib_sig_files, MelLib), links.php (mel_pg_links), progress.php
// (mel_pg_index, mel_pg_badge, MelPg), disk_row.php (mel_disk_type). PHP 5.3.6, firmware API only. Types in the PHPDoc:
// phpstan-types.neon of the repository.

// The flags of the quality of a title (MelCollRec q): of the media tags of any of its movie files or episodes.
define('MEL_COLL_Q_4K', 1);
define('MEL_COLL_Q_DV', 2);
define('MEL_COLL_Q_HDR10', 4);
define('MEL_COLL_Q_ATMOS', 8);
// The watch state of a title (MelCollSeen st): begun (a movie begun, a series of an episode watched or begun), watched (a
// movie, a series whole); none - not in MelColl::$seen.
define('MEL_COLL_BEGUN', 1);
define('MEL_COLL_WATCHED', 2);
// The letters of the column of the Russian alphabet (Ё is Е); a title of another first letter: its Latin letter, else
// MEL_COLL_OTHER.
define('MEL_COLL_RU', 'АБВГДЕЖЗИЙКЛМНОПРСТУФХЦЧШЩЭЮЯ');
define('MEL_COLL_OTHER', '0–9');
// The alphabet of the letter of a title (MelCollRec abc): Russian, Latin, other (MEL_COLL_OTHER).
define('MEL_COLL_ABC_RU', 0);
define('MEL_COLL_ABC_LAT', 1);
define('MEL_COLL_ABC_OTHER', 2);

class MelColl
{
    // The records (mel_coll_recs) and what they were made of: the index and folder_movies (sig), the pairs (links).
    // null: none made yet.
    /** @var array{sig: string, links: array<string, MelPgLink>, recs: list<MelCollRec>}|null */
    public static $data = null;
    // One more each time the records are made anew of a new index or folder_movies: what is made of them (the orders)
    // is old when it is another. Not of new pairs: only the pair and the type of the records change then.
    /** @var int */
    public static $gen = 0;
    // The badges of the history of the records (mel_coll_seen) and what they were made of: the signature of the history
    // (MelPg::$sig), the records (gen), the pairs (links), the day (UTC). null: none made yet.
    /** @var array{sig: string, gen: int, links: array<string, MelPgLink>, day: string, seen: array<string, MelCollSeen>}|null */
    public static $seen = null;
    // The count of the files of no card (mel_coll_unknown) and the stat of the files it is of. null: not counted yet.
    /** @var array{sig: string, n: int}|null */
    public static $unknown = null;
}

// The title without the spaces, quotes and brackets in front.
/**
 * @param string $title
 * @return string
 */
function mel_coll_strip($title)
{
    $t = preg_replace('/^[\\s«„“‘"\'(\\[]+/u', '', $title);
    return is_string($t) ? $t : $title;
}

// The letter of the column of a title, its alphabet and the key of the order by title -> array(letter, alphabet, key):
// А..Я (Ё as Е) and MEL_COLL_ABC_RU of a Russian first letter (mel_coll_strip), A..Z and MEL_COLL_ABC_LAT of a Latin
// one, MEL_COLL_OTHER and MEL_COLL_ABC_OTHER of anything else; the key - the alphabet, then the title in lower case, ё
// as е, no quotes and brackets in front: Russian, Latin, the rest (the bytes of а..я in UTF-8 are in the order of the alphabet).
/**
 * @param string $title
 * @return array{string, int, string}
 */
function mel_coll_letter_key($title)
{
    static $ru = null;
    if ($ru === null)
    {
        $l = preg_split('//u', MEL_COLL_RU, -1, PREG_SPLIT_NO_EMPTY);
        $ru = is_array($l) ? array_flip($l) : array();
    }
    $t = mel_coll_strip($title);
    $c = mb_strtoupper(mb_substr($t, 0, 1, 'UTF-8'), 'UTF-8');
    if ($c === 'Ё')
        $c = 'Е';
    if (isset($ru[$c]))
        $abc = MEL_COLL_ABC_RU;
    else if (preg_match('/^[A-Z]$/D', $c))
        $abc = MEL_COLL_ABC_LAT;
    else
    {
        $c = MEL_COLL_OTHER;
        $abc = MEL_COLL_ABC_OTHER;
    }
    return array($c, $abc, $abc . str_replace('ё', 'е', mb_strtolower($t, 'UTF-8')));
}

// The flags of the quality (MEL_COLL_Q_*) of a file of media tags $tags (mel_lib_tags) and resolution $res (mel_lib_res):
// 4K, Dolby Vision, HDR10 (HDR10+ too), Atmos.
/**
 * @param list<string> $tags
 * @param string $res
 * @return int
 */
function mel_coll_q_tags($tags, $res)
{
    return ($res === '4K' ? MEL_COLL_Q_4K : 0) | (in_array('DV', $tags, true) ? MEL_COLL_Q_DV : 0) |
        (in_array('HDR10', $tags, true) || in_array('HDR10+', $tags, true) ? MEL_COLL_Q_HDR10 : 0) |
        (in_array('ATMOS', $tags, true) ? MEL_COLL_Q_ATMOS : 0);
}

// The flags of the quality of the title $mid: of any of its movie files (MelLib::$by_mid) and episodes (MelLib::$eps);
// the tags of the episodes of one text looked at once (of none: each by the name of its file, mel_lib_res).
/**
 * @param string $mid
 * @return int
 */
function mel_coll_quality($mid)
{
    $q = 0;
    if (isset(MelLib::$by_mid[$mid]))
    {
        foreach (MelLib::$by_mid[$mid] as $f)
            $q |= mel_coll_q_tags($f['tags'], $f['res']);
    }
    if (!isset(MelLib::$eps[$mid]))
        return $q;
    $done = array();
    foreach (MelLib::$eps[$mid] as $f)
    {
        if (isset($done[$f['tg']]))
            continue;
        $tags = mel_lib_tags($f['tg']);
        $q |= mel_coll_q_tags($tags, mel_lib_res($tags, $f['path']));
        if ($tags)
            $done[$f['tg']] = true;
    }
    return $q;
}

// The record of the title $e of mel_lib_titles of the fields of folder_movies $f (MelLibShow; null: none there): its
// type (mel_disk_type: of its pair first, as in the row), the pair, the names, the years, the rating x10 (0 none), the
// length in minutes (of a series of an episode; 0 none), the genres (a bit of each), the collection of TMDB (c_*), the
// poster, the date (MelLib::$fresh), the flags of the quality, the letter and the key of the order by title (mel_coll_letter_key).
/**
 * @param MelLibEntry $e
 * @param MelLibShow|null $f
 * @return MelCollRec
 */
function mel_coll_rec($e, $f)
{
    $title = $f ? $f['title'] : '';
    list($y1, $y2) = mel_lib_years($f ? $f['years'] : '');
    $rate = $f && is_numeric($f['rate']) ? (int) round(floatval($f['rate']) * 10) : 0;
    list($letter, $abc, $key) = mel_coll_letter_key($title);
    return array('mid' => $e['mid'], 'type' => mel_disk_type($e['mid'], $e['type']), 'pair' => $e['pair'],
        'title' => $title, 'orig' => $f ? $f['orig'] : '', 'y1' => max(0, $y1), 'y2' => max(0, $y2),
        'rate' => $rate > 0 && $rate <= 100 ? $rate : 0, 'dur' => $f ? $f['dur'] : 0,
        'genres' => $f ? $f['genres'] : 0, 'c_id' => $f ? $f['c_id'] : '', 'c_title' => $f ? $f['c_title'] : '',
        'c_icon' => $f ? $f['c_icon'] : '', 'poster' => $f ? $f['poster'] : '', 'date' => $e['date'],
        'q' => mel_coll_quality($e['mid']), 'letter' => $letter, 'abc' => $abc, 'key' => $key);
}

// The records of the titles of the collection (mel_coll_rec), in the order of mel_lib_titles: all the titles Melange can
// play, of a pair, of none yet and of none for good. Made anew only when the index or folder_movies changed (then
// MelColl::$gen one more and a line of the log: the counts, the time and the memory, no title, no path); of new pairs
// alone only their pair and type (mel_disk_type) set again. folder_movies read only when there is a title
// (mel_lib_shown: the read of the row too, no other).
/**
 * @return list<MelCollRec>
 */
function mel_coll_recs()
{
    $titles = mel_lib_titles();
    $links = mel_pg_links();
    $show = $titles ? mel_lib_shown() : array();
    $sig = MelLib::$sig . '#' . ($titles ? MelLib::$movies_sig : '');
    $d = MelColl::$data;
    if ($d && $d['sig'] === $sig)
    {
        if ($d['links'] === $links)
            return $d['recs'];
        // New pairs alone: the same index, so the same titles in the same order (mel_lib_titles: by the date and
        // movie_id, not by the pairs); a record of no change not copied.
        $recs = $d['recs'];
        foreach ($d['recs'] as $i => $r)
        {
            $e = $titles[$i];
            $type = mel_disk_type($e['mid'], $e['type']);
            if ($r['pair'] !== $e['pair'] || $r['type'] !== $type)
            {
                $r['pair'] = $e['pair'];
                $r['type'] = $type;
                $recs[$i] = $r;
            }
        }
        MelColl::$data = array('sig' => $sig, 'links' => $links, 'recs' => $recs);
        return $recs;
    }
    $t = microtime(true);
    $mem = memory_get_usage();
    $recs = array();
    $bare = 0;
    foreach ($titles as $e)
    {
        $recs[] = mel_coll_rec($e, isset($show[$e['mid']]) ? $show[$e['mid']] : null);
        $bare += $e['pair'] === 'none' ? 1 : 0;
    }
    MelColl::$data = array('sig' => $sig, 'links' => $links, 'recs' => $recs);
    MelColl::$gen++;
    mel_log(sprintf('collection: %d titles (%d bare), data %.0f ms, %.1f MB', count($recs), $bare,
        (microtime(true) - $t) * 1000, (memory_get_usage() - $mem) / 1048576));
    return $recs;
}

// The watch state (MEL_COLL_BEGUN, MEL_COLL_WATCHED) of the badge $b of a title (mel_pg_badge): watched - a series whole
// (all), a movie watched; begun - else (a movie begun; of a series an episode watched or begun, the next one).
/**
 * @param MelPgBadge $b
 * @return int
 */
function mel_coll_state($b)
{
    return $b['all'] || ($b['watched'] && $b['e'] < 0) ? MEL_COLL_WATCHED : MEL_COLL_BEGUN;
}

// The badges of the history of the records (mel_coll_recs) by movie_id, only of a title with one: its card of the Dune in
// the history (mel_pg_index: a record of any supplier or file, a mark), of a pair or of none (mel_pg_badge by the type of
// the record) - st its state (mel_coll_state), b the badge. Made anew when the history, the records, the pairs or the day
// (UTC: the episodes out, mel_pg_eps, mel_pg_soon) changed (the records stay: a mark changes only these); a history not
// signed yet (a file younger than 2 s) - each time.
/**
 * @return array<string, MelCollSeen>
 */
function mel_coll_seen()
{
    $recs = mel_coll_recs();
    $idx = mel_pg_index();
    $links = mel_pg_links();
    $day = gmdate('Y-m-d');
    $s = MelColl::$seen;
    if ($s && MelPg::$sig !== null && $s['sig'] === MelPg::$sig && $s['gen'] === MelColl::$gen &&
        $s['links'] === $links && $s['day'] === $day)
        return $s['seen'];
    $t = microtime(true);
    $seen = array();
    foreach ($recs as $r)
    {
        $b = isset($idx[$r['mid']]) ? mel_pg_badge($idx[$r['mid']], $r['type'] === 'series', $r['mid']) : null;
        if ($b)
            $seen[$r['mid']] = array('st' => mel_coll_state($b), 'b' => $b);
    }
    MelColl::$seen = array('sig' => strval(MelPg::$sig), 'gen' => MelColl::$gen, 'links' => $links, 'day' => $day,
        'seen' => $seen);
    mel_log(sprintf('collection: %d of %d titles in the history, %.0f ms', count($seen), count($recs),
        (microtime(true) - $t) * 1000));
    return $seen;
}

// The count of the files of the media library of no card of the Dune: the paths of unknown_files.<id>.json of all its
// folders (as get_unknown_folder_files of data_model.php r25 lists them: a record of a path and a hash, each path once;
// unknown_series_files only adds the season to some of them). Each file up to MEL_LIB_MAX_BYTES, all up to
// MEL_LIB_BUDGET_BYTES (mel_lib_read_index); one not read, not JSON or not a list (a JSON object: none, as the shell) -
// none of it and a line of the log. Counted again
// only when the stat of these files changed.
/**
 * @return int
 */
function mel_coll_unknown()
{
    mel_lib_tile_start();
    $ids = array_keys(MelLib::$folders);
    $sig = mel_lib_sig_files($ids, 'unknown_files');
    if (MelColl::$unknown && MelColl::$unknown['sig'] === $sig)
        return MelColl::$unknown['n'];
    $n = 0;
    $left = MEL_LIB_BUDGET_BYTES;
    foreach ($ids as $id)
    {
        list($list, $why) = mel_lib_read_index($id, 'unknown_files', $left);
        if ($list !== null && array_values($list) !== $list)
            list($list, $why) = array(null, 'not a list');
        if ($why !== '' && $why !== 'no index')
            mel_log("collection: folder $id: unknown_files $why");
        $paths = array();
        foreach ($list !== null ? $list : array() as $f)
        {
            if (is_array($f) && isset($f['path'], $f['hash']) && is_string($f['path']))
                $paths[$f['path']] = true;
        }
        $n += count($paths);
    }
    MelColl::$unknown = array('sig' => $sig, 'n' => $n);
    mel_log("collection: $n unknown files");
    return $n;
}

// The media library is being indexed now: a folder of the config of it of the status running or canceling
// (MelLib::$busy) - what is in the index so far is shown.
/**
 * @return bool
 */
function mel_coll_busy()
{
    mel_lib_tile_start();
    return MelLib::$busy > 0;
}
