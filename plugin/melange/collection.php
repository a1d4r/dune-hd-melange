<?php
// The data of the section "Коллекция": a record of each title of the media library of the Dune Melange can play
// (mel_lib_titles: those of the row "На диске", a title the Dune knows no IMDb and no TMDB of too), of the index and
// folder_movies of the Dune and its history only - no request, no meta of Melange. The records made once for the index,
// folder_movies and the pairs (MelColl::$data), the badges of the history apart (MelColl::$seen: a mark "watched"
// changes only them); the count of the files of no card (unknown_files) and the folders being indexed beside them.
// No screen here. Needs library.php (mel_lib_titles, mel_lib_shown, mel_lib_years, mel_lib_tags, mel_lib_res,
// mel_lib_quality, mel_lib_read_index, mel_lib_sig_files, MelLib), links.php (mel_pg_links), progress.php
// (mel_pg_index, mel_pg_badge, MelPg), disk_row.php (mel_disk_type), card_meta.php (mel_cm_id), main.php
// (mel_data_dir, mel_write_file). PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the
// repository.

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
// The letters of the column (mel_coll_marks): more of them - the smaller alphabet one mark.
define('MEL_COLL_MARKS_MAX', 28);
// The marks the column holds at most, its step then ~24 px (owner 04.12.2026): more of the scale by date - the oldest
// years one mark "<year>" (mel_coll_marks).
define('MEL_COLL_MARKS_FIT', 34);
// The titles of "Наугад" not given again while there is another (mel_coll_random).
define('MEL_COLL_RAND_KEEP', 10);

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
    // One more each time the records or the badges change (of new pairs too): the last view (mel_coll_view) is old then.
    /** @var int */
    public static $rev = 0;
    // What is made once of the records of a gen (mel_coll_prep): the franchises, the names of the search, the masks of
    // the options of the records (of seen: once for the rev, ms_rev), the options of years with a title (had), the orders
    // made so far (mel_coll_order). null: none made yet.
    /** @var array{gen: int, fr: array<string, MelCollFr>, names: array<string, list<string>>, ms: list<list<int>>, ms_rev: int, had: int, o: array<string, list<int|string>>}|null */
    public static $prep = null;
    // The last view (mel_coll_view) and what it is of: the filter, the order, the search, the fold, the rev.
    /** @var array{k: string, v: MelCollView}|null */
    public static $view = null;
    // The movie_ids of the last titles of "Наугад" (mel_coll_random), the newest last; till php_server starts again.
    /** @var list<string> */
    public static $rand = array();
    // The offset of the local time from UTC in s (mel_coll_tz_off: date +%z; null - not read) and when it was read.
    /** @var array{t: int, off: int|null}|null */
    public static $tz = null;
    // The franchises folded where they can be (mel_coll_fold; the owner's choice of POP UP), null not read yet.
    /** @var bool|null */
    public static $fold = null;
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
        MelColl::$rev++;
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
    MelColl::$rev++;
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
    if (!$s || $s['seen'] !== $seen)
        MelColl::$rev++;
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

// --- The selection: the filter, the orders, the franchises, the search, the marks of the column.

// The fields of the filter, in the order of the panel: one - one option at a time (else some), opts - the ids of its
// options; an option is the bit 1 << its place in the mask of its field (the state of the filter: field => mask; 0 or
// none - the field off, any; every option on too). seen: not watched, begun, watched (one); genre: of mel_lib_genres,
// other last; years: the decades, before the oldest of them (old); rate: IMDb from 6, 7, 8 (one); dur: up to the
// minutes of the id (one; the time it ends: mel_coll_until of them); q: MEL_COLL_Q_*; type: movies, series (one).
/**
 * @return array<string, MelCollField>
 */
function mel_coll_fields()
{
    static $f = null;
    if ($f === null)
        $f = array('seen' => array('one' => true, 'opts' => array('new', 'begun', 'watched')),
            'genre' => array('one' => false, 'opts' => array_merge(array_values(mel_lib_genres()), array('other'))),
            'years' => array('one' => false, 'opts' => array('2020', '2010', '2000', '1990', '1980', '1970', '1960',
                '1950', '1940', 'old')),
            'rate' => array('one' => true, 'opts' => array('6', '7', '8')),
            'dur' => array('one' => true, 'opts' => array('90', '105', '120', '150')),
            'q' => array('one' => false, 'opts' => array('4k', 'dv', 'hdr10', 'atmos')),
            'type' => array('one' => true, 'opts' => array('movie', 'series')));
    return $f;
}

// The orders of the view (mel_coll_view; mel_coll_order), in the order of the menu: by title, rating, year, date of the
// files, length.
/**
 * @return list<string>
 */
function mel_coll_sorts()
{
    return array('title', 'rate', 'year', 'date', 'dur');
}

// The title of movie_id $mid is not watched (begun too) by the badges $seen (mel_coll_seen).
/**
 * @param array<string, MelCollSeen> $seen
 * @param string $mid
 * @return bool
 */
function mel_coll_unwatched($seen, $mid)
{
    return !isset($seen[$mid]) || $seen[$mid]['st'] !== MEL_COLL_WATCHED;
}

// The mask of the field seen (mel_coll_fields) of the title of movie_id $mid by the badges $seen: its option by the id.
/**
 * @param string $mid
 * @param array<string, MelCollSeen> $seen
 * @return int
 */
function mel_coll_seen_mask($mid, $seen)
{
    static $bit = null;
    if ($bit === null)
    {
        $f = mel_coll_fields();
        $bit = array_flip($f['seen']['opts']);
    }
    $st = isset($seen[$mid]) ? $seen[$mid]['st'] : 0;
    return 1 << $bit[$st === MEL_COLL_WATCHED ? 'watched' : ($st === MEL_COLL_BEGUN ? 'begun' : 'new')];
}

// The masks of the options $opts of the field $f (mel_coll_fields; not seen) each record of $recs goes with, each option
// by its id -> by the place of the record: a series in all the decades of its years, of its length of an episode; no
// year, rating, length - none of that field.
/**
 * @param string $f
 * @param list<string> $opts
 * @param list<MelCollRec> $recs
 * @return list<int>
 */
function mel_coll_field_masks($f, $opts, $recs)
{
    static $flags = array('4k' => MEL_COLL_Q_4K, 'dv' => MEL_COLL_Q_DV, 'hdr10' => MEL_COLL_Q_HDR10,
        'atmos' => MEL_COLL_Q_ATMOS);
    $out = array();
    // The bits of the genres are the places of mel_lib_genres, as the options.
    if ($f === 'genre')
    {
        foreach ($recs as $r)
            $out[] = $r['genres'];
        return $out;
    }
    // The bound of each option by its bit: years - the decade (old: before the oldest of them), rate - x10, dur - the
    // minutes, q - the flag; type - the type.
    $b = $types = array();
    $old = 0;
    $low = PHP_INT_MAX;
    foreach ($opts as $i => $o)
    {
        if ($f === 'type')
            $types[1 << $i] = $o;
        else if ($f === 'q')
            $b[1 << $i] = isset($flags[$o]) ? $flags[$o] : 0;
        else if ($o === 'old')
            $old = 1 << $i;
        else
            $b[1 << $i] = intval($o) * ($f === 'rate' ? 10 : 1);
        $low = $f === 'years' && $o !== 'old' ? min($low, intval($o)) : $low;
    }
    foreach ($recs as $r)
    {
        $m = 0;
        if ($f === 'years' && $r['y1'] > 0)
        {
            $y2 = max($r['y1'], $r['y2']);
            foreach ($b as $bit => $d)
                $m |= $r['y1'] < $d + 10 && $y2 >= $d ? $bit : 0;
            $m |= $r['y1'] < $low ? $old : 0;
        }
        else if ($f === 'rate' && $r['rate'] > 0)
        {
            foreach ($b as $bit => $v)
                $m |= $r['rate'] >= $v ? $bit : 0;
        }
        else if ($f === 'dur' && $r['dur'] > 0)
        {
            foreach ($b as $bit => $v)
                $m |= $r['dur'] <= $v ? $bit : 0;
        }
        else if ($f === 'q')
        {
            foreach ($b as $bit => $v)
                $m |= ($r['q'] & $v) !== 0 ? $bit : 0;
        }
        foreach ($types as $bit => $t)
            $m |= $r['type'] === $t ? $bit : 0;
        $out[] = $m;
    }
    return $out;
}

// A number of the screen (its state, of JSON maybe a string of digits) -> int; not a number - 0.
/**
 * @param mixed $x
 * @return int
 */
function mel_coll_int($x)
{
    return is_int($x) || (is_string($x) && preg_match('/^-?[0-9]+$/D', $x)) ? intval($x) : 0;
}

// What is made once of the records $recs (mel_coll_recs) of the gen (MelColl::$prep): the franchises - the collections
// of TMDB (c_id) of 2 titles on the disk or more, by "c:<c_id>": the name (c_title, else of its first part), the poster,
// the letter and the key of the order (mel_coll_letter_key), the parts (the places of the records) by the first year
// (none last), then the key; the names of each movie_id of the search (MelLib::$movies, normalized there: the first
// title of it, as MelLib::$show), the name of its collection of TMDB too (c_title, normalized here: a franchise is found
// by it); the masks of the records by field (mel_coll_fields) - of each the masks by the place
// of the record (mel_coll_field_masks; of seen none yet: of the badges, mel_coll_view, ms_rev); had: the options of
// years with a title of them (the mask of their bits); the orders made so far.
/**
 * @param list<MelCollRec> $recs
 * @return array{gen: int, fr: array<string, MelCollFr>, names: array<string, list<string>>, ms: list<list<int>>, ms_rev: int, had: int, o: array<string, list<int|string>>}
 */
function mel_coll_prep($recs)
{
    if (MelColl::$prep && MelColl::$prep['gen'] === MelColl::$gen)
        return MelColl::$prep;
    $by = array();
    foreach ($recs as $i => $r)
    {
        if ($r['c_id'] !== '')
            $by['c:' . $r['c_id']][] = $i;
    }
    $fr = array();
    foreach ($by as $c => $parts)
    {
        if (count($parts) >= 2)
            $fr[strval($c)] = mel_coll_fr_of($recs, $parts);
    }
    $names = array();
    foreach (MelLib::$movies !== null ? MelLib::$movies : array() as $m)
    {
        if (!isset($names[$m[0]]))
            $names[$m[0]] = $m[1];
    }
    foreach ($recs as $r)
    {
        $n = $r['c_title'] !== '' ? mel_lib_norm($r['c_title']) : '';
        if ($n !== '' && (!isset($names[$r['mid']]) || !in_array($n, $names[$r['mid']], true)))
            $names[$r['mid']][] = $n;
    }
    $ms = array();
    $had = 0;
    foreach (mel_coll_fields() as $f => $d)
    {
        $ms[] = $col = $f === 'seen' ? array() : mel_coll_field_masks($f, $d['opts'], $recs);
        foreach ($f === 'years' ? $col : array() as $x)
            $had |= $x;
    }
    MelColl::$prep = array('gen' => MelColl::$gen, 'fr' => $fr, 'names' => $names, 'ms' => $ms, 'ms_rev' => -1,
        'had' => $had, 'o' => array());
    return MelColl::$prep;
}

// The franchise of the records $recs at the places $parts (of one c_id; mel_coll_prep): its name (c_title, else of its
// first part), poster, letter and key of the order (mel_coll_letter_key), the parts by the first year (none last), then
// the key.
/**
 * @param list<MelCollRec> $recs
 * @param list<int> $parts
 * @return MelCollFr
 */
function mel_coll_fr_of($recs, $parts)
{
    $y = $k = array();
    foreach ($parts as $i)
    {
        $y[] = $recs[$i]['y1'] > 0 ? $recs[$i]['y1'] : 9999;
        $k[] = $recs[$i]['key'];
    }
    array_multisort($y, SORT_NUMERIC, $k, SORT_STRING, $parts);
    $r = $recs[$parts[0]];
    $title = $r['c_title'] !== '' ? $r['c_title'] : $r['title'];
    list($letter, $abc, $key) = mel_coll_letter_key($title);
    return array('title' => $title, 'icon' => $r['c_icon'], 'letter' => $letter, 'abc' => $abc, 'key' => $key,
        'parts' => $parts);
}

// The order $sort of the records $recs (mel_coll_recs; their places): title (the key, А-Я, A-Z, the rest), rate, year
// (the first), date (of the files), dur (the length) - the best, the newest, the longest first, none last; equal ones
// by the key, then movie_id. fr: by title, a franchise (mel_coll_prep: "c:<c_id>") at the place of its name for its
// parts. Made once for the gen (MelColl::$prep).
/**
 * @param string $sort
 * @param list<MelCollRec> $recs
 * @return list<int|string>
 */
function mel_coll_order($sort, $recs)
{
    $p = mel_coll_prep($recs);
    if (isset($p['o'][$sort]))
        return $p['o'][$sort];
    $t = microtime(true);
    $f = array('rate' => 'rate', 'year' => 'y1', 'date' => 'date', 'dur' => 'dur');
    $v = $keys = $ties = $o = array();
    foreach ($recs as $i => $r)
    {
        if ($sort === 'fr' && isset($p['fr']['c:' . $r['c_id']]))
            continue;
        $v[] = isset($f[$sort]) ? $r[$f[$sort]] : 0;
        $keys[] = $r['key'];
        $ties[] = $r['mid'];
        $o[] = $i;
    }
    if ($sort === 'fr')
    {
        foreach ($p['fr'] as $c => $fr)
        {
            $v[] = 0;
            $keys[] = $fr['key'];
            $ties[] = $c;
            $o[] = $c;
        }
    }
    array_multisort($v, SORT_DESC, SORT_NUMERIC, $keys, SORT_STRING, $ties, SORT_STRING, $o);
    $p['o'][$sort] = $o;
    MelColl::$prep = $p;
    mel_log(sprintf('collection: sort %s, %.0f ms', $sort, (microtime(true) - $t) * 1000));
    return $o;
}

// How the names $names (normalized: mel_lib_norm) go with the search $q (normalized, not '') -> 2: one of them starts
// with it, 1: a word of one does, 0: none.
/**
 * @param list<string> $names
 * @param string $q
 * @return int
 */
function mel_coll_match($names, $q)
{
    $m = 0;
    foreach ($names as $n)
    {
        $at = strpos(" $n", " $q");
        if ($at === 0)
            return 2;
        $m = $at !== false ? 1 : $m;
    }
    return $m;
}

// How the record $r goes with the search $q (normalized; '' - none) by its names of the search (mel_coll_prep $p: of
// title, orig and c_title) -> mel_coll_match; no search - 2.
/**
 * @param array{names: array<string, list<string>>} $p
 * @param MelCollRec $r
 * @param string $q
 * @return int
 */
function mel_coll_hit($p, $r, $q)
{
    return $q === '' ? 2 : mel_coll_match(isset($p['names'][$r['mid']]) ? $p['names'][$r['mid']] : array(), $q);
}

// The mark of the column of the record or franchise $r in the order $sort: by title - its letter; by rating 8.5 (and
// more) 8 7.5 7 6.5 6 <6; by year the decade (2010); by date the month (2026-12) from $since on (the month of this one
// and the 11 before it, mel_coll_marks), the year before; by length 3:00+ 2:30 2:00 1:30 <1:30; none - '—'.
/**
 * @param MelCollRec|MelCollFr $r
 * @param string $sort
 * @param int $since
 * @return string
 */
function mel_coll_mark($r, $sort, $since)
{
    if ($sort === 'rate' && isset($r['rate']) && $r['rate'] > 0)
        return $r['rate'] < 60 ? '<6' : ($r['rate'] >= 85 ? '8.5' : strval(floor($r['rate'] / 5) / 2));
    if ($sort === 'year' && isset($r['y1']) && $r['y1'] > 0)
        return strval(10 * intval($r['y1'] / 10));
    if ($sort === 'date' && isset($r['date']) && $r['date'] > 0)
        return gmdate($r['date'] >= $since ? 'Y-m' : 'Y', $r['date']);
    if ($sort === 'dur' && isset($r['dur']) && $r['dur'] > 0)
    {
        foreach (array(180 => '3:00+', 150 => '2:30', 120 => '2:00', 90 => '1:30') as $min => $mark)
        {
            if ($r['dur'] >= $min)
                return $mark;
        }
        return '<1:30';
    }
    return $sort === 'title' ? $r['letter'] : '—';
}

// The marks of the column of the shown $items (mel_coll_view) in the order $sort: each mark once (its id, mel_coll_mark;
// the screen makes the label of it), the place of its first item. More of them than MEL_COLL_MARKS_MAX by title - the
// letters of the smaller alphabet (Latin of as many) one mark A–Z or А–Я at the place of its first; more than
// MEL_COLL_MARKS_FIT by date - the oldest years one mark "<year>" ("<2004": before 2004, the oldest year kept) at the
// place of its first, the column MEL_COLL_MARKS_FIT marks (owner 04.12.2026: «<год>», as «<6»; the titles of no date
// their mark last).
/**
 * @param list<int|string> $items
 * @param string $sort
 * @param list<MelCollRec> $recs
 * @param array<string, MelCollFr> $fr
 * @return list<array{string, int}>
 */
function mel_coll_marks($items, $sort, $recs, $fr)
{
    $marks = $abc = array();
    $n = array(0, 0, 0);
    $since = $sort === 'date' ? intval(gmmktime(0, 0, 0, intval(gmdate('n')) - 11, 1)) : 0;
    foreach ($items as $at => $it)
    {
        $r = is_int($it) ? $recs[$it] : $fr[$it];
        $m = mel_coll_mark($r, $sort, $since);
        if (isset($marks[$m]))
            continue;
        $marks[$m] = array($m, $at);
        $abc[$m] = $r['abc'];
        $n[$r['abc']]++;
    }
    if ($sort === 'date' && count($marks) > MEL_COLL_MARKS_FIT)
    {
        // The titles of no date ('—', last) stay a mark of their own.
        $none = isset($marks['—']) ? $marks['—'] : null;
        unset($marks['—']);
        $k = MEL_COLL_MARKS_FIT - ($none ? 1 : 0);
        $out = array_slice(array_values($marks), 0, $k);
        $out[$k - 1] = array('<' . $out[$k - 2][0], $out[$k - 1][1]);
        if ($none)
            $out[] = $none;
        return $out;
    }
    if ($sort !== 'title' || count($marks) <= MEL_COLL_MARKS_MAX)
        return array_values($marks);
    $fold = $n[MEL_COLL_ABC_LAT] <= $n[MEL_COLL_ABC_RU] ? MEL_COLL_ABC_LAT : MEL_COLL_ABC_RU;
    $out = array();
    foreach ($marks as $m => $mk)
    {
        if ($abc[$m] !== $fold)
            $out[] = $mk;
        else if (!isset($first))
            $out[] = $first = array($fold === MEL_COLL_ABC_LAT ? 'A–Z' : 'А–Я', $mk[1]);
    }
    return $out;
}

// The mask $x of field $f (mel_coll_fields) of a filter as it filters, by the options of years with a title $had
// (mel_coll_prep): not a number (mel_coll_int) or below 0 - none (but of genre: "other" is bit 31, of the sign on a 32-bit
// PHP); cut to the options of the field; every one on, of years every one of a title - none (0: the field off; else a
// title of none of them, no year, no genre, would be left out; the panel of the years shows only those of a title,
// mel_cv_pick_opts).
/**
 * @param string $f
 * @param mixed $x
 * @param int $had
 * @return int
 */
function mel_coll_mask($f, $x, $had)
{
    $fields = mel_coll_fields();
    // All the options by bits: (1 << 32) - 1 of the 32 genres is 0 on a 32-bit PHP.
    $all = 0;
    foreach ($fields[$f]['opts'] as $i => $o)
        $all |= 1 << $i;
    $m = mel_coll_int($x);
    $m = $m < 0 && $f !== 'genre' ? 0 : $m & $all;
    return $m === $all || ($f === 'years' && ($m & $had) === $had) ? 0 : $m;
}

// The view of the collection for a screen, all a request needs at once: the records and the badges (mel_coll_recs,
// mel_coll_seen), the franchises (mel_coll_prep), the titles shown of the filter $state (field => mask of its options,
// mel_coll_fields: some of a field - any of them, the fields - all of them; the screen keeps it), in the order $sort
// (mel_coll_order; mel_coll_sorts, another - title) of those of the search $q (a word of title or orig starts with it,
// case and ё not minded, the name of the collection of TMDB of a title too; those whose name starts with it first; ''
// - none). A mask of a field as mel_coll_mask has it. Where the franchises fold (mel_coll_foldable) and they are folded
// (mel_coll_fold), the parts of a franchise one item ("c:<c_id>", there when a part of it is shown), else each one.
// sort, q - the order taken and the search normalized ('' - no search: "!!!" too); items - the places of the records
// and the franchises shown (their ids: mel_coll_item_id); n - the titles shown, total - all; counts - of each option
// of each field the titles shown if it were the one of its field (one pass: of no field failed - to all its options,
// of one - to its options of that field); marks - mel_coll_marks, none with a search (its order is not by
// them: lead 04.12.2026); chips - the fields on and their options (the
// line "what is shown"). The same filter, order, search, data and month (the marks by date) as the last - the last view;
// else a line of the log of the counts and the time.
/**
 * @param array<string, int> $state
 * @param string $sort
 * @param string $q
 * @return MelCollView
 */
function mel_coll_view($state, $sort, $q)
{
    $recs = mel_coll_recs();
    $seen = mel_coll_seen();
    $p = mel_coll_prep($recs);
    $q = mel_lib_norm($q);
    $sort = in_array($sort, mel_coll_sorts(), true) ? $sort : 'title';
    $fields = mel_coll_fields();
    $sel = $chips = array();
    $js = 0;
    foreach ($fields as $f => $d)
    {
        if ($f === 'seen')
            $js = count($sel);
        $sel[] = $m = mel_coll_mask($f, isset($state[$f]) ? $state[$f] : 0, $p['had']);
        $on = array();
        foreach ($d['opts'] as $i => $o)
        {
            if ($m & (1 << $i))
                $on[] = $o;
        }
        if ($on)
            $chips[] = array($f, $on);
    }
    $k = serialize(array($sel, $sort, $q, gmdate('Y-m'), mel_coll_fold())) . '#' . MelColl::$rev;
    if (MelColl::$view && MelColl::$view['k'] === $k)
        return MelColl::$view['v'];
    $t = microtime(true);
    // The masks of seen of the badges: once for the rev.
    if ($p['ms_rev'] !== MelColl::$rev)
    {
        $col = array();
        foreach ($recs as $r)
            $col[] = mel_coll_seen_mask($r['mid'], $seen);
        $p['ms'][$js] = $col;
        $p['ms_rev'] = MelColl::$rev;
        MelColl::$prep = $p;
    }
    $ms = $p['ms'];
    $fn = array_keys($fields);
    $nf = count($fn);
    $counts = array();
    foreach ($fields as $f => $d)
    {
        foreach ($d['opts'] as $o)
            $counts[$f][] = 0;
    }
    $fold = mel_coll_fold() && mel_coll_foldable($sort, $chips, $q);
    // The places of the bits of each byte.
    static $bits = null;
    if ($bits === null)
    {
        for ($i = 0; $i < 256; $i++)
        {
            $bits[$i] = array();
            for ($b = 0; $b < 8; $b++)
            {
                if ($i & (1 << $b))
                    $bits[$i][] = $b;
            }
        }
    }
    $shown = $hit = array();
    foreach (mel_coll_order($sort, $recs) as $i)
    {
        $i = intval($i);
        $r = $recs[$i];
        $hit[$i] = mel_coll_hit($p, $r, $q);
        if (!$hit[$i])
            continue;
        $miss = -1;
        for ($j = 0; $j < $nf; $j++)
        {
            if ($sel[$j] && !($ms[$j][$i] & $sel[$j]))
            {
                if ($miss >= 0)
                    continue 2;
                $miss = $j;
            }
        }
        if ($miss < 0)
            $shown[] = $i;
        for ($j = $miss < 0 ? 0 : $miss; $j < ($miss < 0 ? $nf : $miss + 1); $j++)
        {
            // The options of the mask by its bytes, the low first (>> keeps the low bits of a mask of bit 31 on a
            // 32-bit PHP as they are).
            for ($m = $ms[$j][$i], $sh = 0; $m !== 0 && $sh < 32; $m >>= 8, $sh += 8)
            {
                foreach ($bits[$m & 255] as $b)
                    $counts[$fn[$j]][$sh + $b]++;
            }
        }
    }
    $items = $shown;
    if ($fold)
    {
        $in = array_flip($shown);
        $items = array();
        foreach (mel_coll_order('fr', $recs) as $it)
        {
            $h = 0;
            foreach (is_int($it) ? array($it) : $p['fr'][$it]['parts'] as $i)
                $h = isset($in[$i]) ? max($h, $hit[$i]) : $h;
            if ($h)
                $items[] = $it;
            if ($h && is_string($it))
                $hit[$it] = $h;
        }
    }
    if ($q !== '')
    {
        $first = $rest = array();
        foreach ($items as $it)
        {
            if ($hit[$it] === 2)
                $first[] = $it;
            else
                $rest[] = $it;
        }
        $items = array_merge($first, $rest);
    }
    foreach ($counts as $f => $c)
        $counts[$f] = array_values($c);
    $v = array('recs' => $recs, 'seen' => $seen, 'fr' => $p['fr'], 'sort' => $sort, 'q' => $q, 'items' => $items,
        'n' => count($shown),
        'total' => count($recs), 'counts' => $counts,
        'marks' => $q === '' ? mel_coll_marks($items, $sort, $recs, $p['fr']) : array(), 'chips' => $chips,
        'srv' => array(), 'own' => array(), 'had' => $p['had']);
    MelColl::$view = array('k' => $k, 'v' => $v);
    mel_log(sprintf('collection: filter %d fields%s: %d of %d, %.0f ms; sort %s', count($chips), $q !== '' ? ', search' : '',
        $v['n'], $v['total'], (microtime(true) - $t) * 1000, $sort));
    return $v;
}

// Whether the franchises fold in a view (mel_coll_view) of order $sort, the fields on $chips (its chips) and search $q
// (normalized): by title, of no field on or of the type alone, with no search then (owner 06.12.2026). Folded there or
// not - mel_coll_fold.
/**
 * @param string $sort
 * @param list<array{string, list<string>}> $chips
 * @param string $q
 * @return bool
 */
function mel_coll_foldable($sort, $chips, $q)
{
    return $sort === 'title' && (!$chips || ($chips[0][0] === 'type' && count($chips) === 1 && $q === ''));
}

// The franchises folded where they fold (mel_coll_foldable): the choice of POP UP of the screen (owner 11.12.2026),
// kept in data_dir/coll_fold - "parts" by parts, none or else folded; read once (MelColl::$fold).
/**
 * @return bool
 */
function mel_coll_fold()
{
    if (MelColl::$fold === null)
    {
        $f = mel_data_dir() . '/' . MEL_COLL_FOLD_FILE;
        MelColl::$fold = !(mel_data_dir() !== '' && is_file($f) &&
            trim((string) @file_get_contents($f, false, null, 0, 16), MEL_TRIM) === 'parts');
    }
    return MelColl::$fold;
}

// The franchises folded $on or by parts from now on; false - not kept in data_dir (the caller logs it).
/**
 * @param bool $on
 * @return bool
 */
function mel_coll_fold_set($on)
{
    MelColl::$fold = $on;
    return mel_data_dir() !== '' && mel_write_file(mel_data_dir() . '/' . MEL_COLL_FOLD_FILE, $on ? 'one' : 'parts');
}

// The next part of the franchise $c ("c:<c_id>") of the view $v (mel_coll_view) to watch: the first by year not
// watched (begun too) -> the place of its record; all watched (or no such franchise) - -1.
/**
 * @param MelCollView $v
 * @param string $c
 * @return int
 */
function mel_coll_fr_next($v, $c)
{
    foreach (isset($v['fr'][$c]) ? $v['fr'][$c]['parts'] : array() as $i)
    {
        if (mel_coll_unwatched($v['seen'], $v['recs'][$i]['mid']))
            return $i;
    }
    return -1;
}

// The screen of the franchise $c ("c:<c_id>") as a view of its own (as mel_coll_view, no filter, no marks): the items its
// parts on the disk by the first year (one part, none too: what is left of it), among them by year the movies of the
// server $srv (mel_cm_parts: by the date out) that are none of them - by the IMDb or TMDB of their pairs (mel_pg_links);
// of a part of no pair ('' yet, none) the one movie of the server of its year, when there is one and the part is the
// one of no pair of that year, taken for it - each "s:<IMDb or tmdb:n>" (srv: its tile); own: the movie of the server
// of each part on the disk (the one matched - by the IMDb each part of it, by the TMDB a part of none yet unless both
// have an IMDb -, or taken for it), by the place of its record - the panel of the part (view_coll_fr.php); n the parts
// on the disk; fr: the franchise of them alone; sub: by item the caption under its tile (mel_coll_fr_subs of the titles
// of all the items, those of the server too).
/**
 * @param string $c
 * @param list<MelCatTile> $srv
 * @return MelCollView
 */
function mel_coll_fr_view($c, $srv)
{
    $recs = mel_coll_recs();
    $seen = mel_coll_seen();
    $p = mel_coll_prep($recs);
    $parts = array();
    foreach ($recs as $i => $r)
    {
        if ('c:' . $r['c_id'] === $c && $r['c_id'] !== '')
            $parts[] = $i;
    }
    $fr = isset($p['fr'][$c]) ? array($c => $p['fr'][$c]) : ($parts ? array($c => mel_coll_fr_of($recs, $parts)) : array());
    $parts = $fr ? $fr[$c]['parts'] : array();
    $links = mel_pg_links();
    $ids = $lone = array();
    foreach ($parts as $i)
    {
        $l = isset($links[$recs[$i]['mid']]) ? $links[$recs[$i]['mid']] : array();
        $ids[$i] = array();
        if (isset($l['imdb']) && $l['imdb'] !== '')
            $ids[$i][] = $l['imdb'];
        if (isset($l['tmdb']) && $l['tmdb'] !== '')
            $ids[$i][] = 'tmdb:' . $l['tmdb'];
        if (!$ids[$i] && $recs[$i]['y1'] > 0)
            $lone[$i] = $recs[$i]['y1'];
    }
    // Two passes: by the IMDb a movie of the server to each part of it; then by the TMDB only to a part with none
    // yet, and not when both the part and the movie have an IMDb (so a movie taken by its IMDb never by the TMDB to a
    // part of another IMDb).
    $more = $of = $own = $took = array();
    foreach ($srv as $k => $t)
    {
        foreach ($ids as $i => $x)
        {
            if (mel_cm_id($t) !== '' && $t['imdb_id'] !== '' && in_array($t['imdb_id'], $x, true))
            {
                $took[$k] = true;
                if (!isset($own[$i]))
                    $own[$i] = $t;
            }
        }
    }
    foreach ($srv as $k => $t)
    {
        if (mel_cm_id($t) === '')
            continue;
        foreach ($ids as $i => $x)
        {
            if (!isset($own[$i]) && $t['_tmdbId'] !== '' && in_array('tmdb:' . $t['_tmdbId'], $x, true) &&
                ($t['imdb_id'] === '' || strpos($x[0], 'tmdb:') === 0))
            {
                $took[$k] = true;
                $own[$i] = $t;
            }
        }
        if (!isset($took[$k]))
        {
            $more['s:' . mel_cm_id($t)] = $t;
            $of[intval($t['year'])][] = 's:' . mel_cm_id($t);
        }
    }
    $years = array_count_values($lone);
    foreach ($lone as $i => $y)
    {
        if ($years[$y] === 1 && isset($of[$y]) && count($of[$y]) === 1 && isset($more[$of[$y][0]]))
        {
            $own[$i] = $more[$of[$y][0]];
            unset($more[$of[$y][0]]);
        }
    }
    // The two lists by year merged, a part on the disk first of the same year; no year last.
    $items = array();
    $disk = $parts;
    $keys = array_keys($more);
    while ($disk || $keys)
    {
        $yd = $disk ? ($recs[$disk[0]]['y1'] > 0 ? $recs[$disk[0]]['y1'] : 9999) : PHP_INT_MAX;
        $ys = $keys ? (intval($more[$keys[0]]['year']) > 0 ? intval($more[$keys[0]]['year']) : 9999) : PHP_INT_MAX;
        if ($yd <= $ys)
        {
            $items[] = $disk[0];
            array_shift($disk);
        }
        else
        {
            $items[] = $keys[0];
            array_shift($keys);
        }
    }
    // The titles of the field the tiles show (mel_cv_desc: the record's title; mel_cv_fr_desc: the server's name), so the
    // captions follow it if the source changes.
    $titles = $sub = array();
    foreach ($items as $it)
        $titles[] = mel_one_line(is_int($it) ? $recs[$it]['title'] : $more[$it]['name']);
    foreach (mel_coll_fr_subs($titles) as $j => $t)
        $sub[$items[$j]] = $t;
    return array('recs' => $recs, 'seen' => $seen, 'fr' => $fr, 'sort' => 'title', 'q' => '', 'items' => $items,
        'n' => count($parts), 'total' => count($recs), 'counts' => array(), 'marks' => array(), 'chips' => array(),
        'srv' => $more, 'own' => $own, 'had' => $p['had'], 'sub' => $sub);
}

// The captions of the parts of a franchise of titles $titles (one line each; owner 14.12.2026, variant «г» of
// design-coll-tile-caption.md of the kitchen): a title "head<sep>tail" (sep the first of ": ", ". ", " - ", " — ") is
// its tail, the first letter capital, when another title has the same head or is that head (case aside) and the tail
// has a letter («Чудо-женщина: 1984» would read as a year); else the title whole. No head: one of less than 3 letters
// (an abbreviation, «Dr. Dolittle 2»), nor one word whose titles all go on with the same word («Mission: Impossible
// II», «... - Fallout»: the separator inside the name; «Звёздные войны: Эпизод ...» two words, cut). The rule of the
// text alone, no names.
/**
 * @param list<string> $titles
 * @return list<string>
 */
function mel_coll_fr_subs($titles)
{
    $split = $heads = array();
    foreach ($titles as $t)
    {
        $p = preg_split('/: |\. | - | \x{2014} /u', $t, 2);
        $split[] = $p !== false && count($p) === 2 && $p[1] !== '' ? $p : array($t, '');
        $heads[] = mb_strtolower($split[count($split) - 1][0], 'UTF-8');
    }
    $n = array_count_values($heads);
    // By head the first word all its tails start with (case aside); false when they differ or a title is the head.
    $next = array();
    foreach ($split as $j => $p)
    {
        $w = preg_match('/^[\pL\pN\'\x{2019}]+/u', $p[1], $m) ? mb_strtolower($m[0], 'UTF-8') : false;
        $next[$heads[$j]] = isset($next[$heads[$j]]) && $next[$heads[$j]] !== $w ? false : $w;
    }
    $out = array();
    foreach ($split as $j => $p)
    {
        $h = $heads[$j];
        $out[] = $p[1] !== '' && $n[$h] > 1 && preg_match('/\pL/u', $p[1]) && mb_strlen($h, 'UTF-8') >= 3 &&
            ($next[$h] === false || strpos($h, ' ') !== false) ?
            mb_strtoupper(mb_substr($p[1], 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($p[1], 1, mb_strlen($p[1], 'UTF-8'), 'UTF-8') :
            $titles[$j];
    }
    return $out;
}

// "Наугад": a title of the items shown of the view $v (mel_coll_view; of a franchise its parts, with a search those found
// alone: mel_coll_hit, with the type on those of the type) not watched (all watched
// - any), not one of the last MEL_COLL_RAND_KEEP given while there is another (all of them: the one given the longest
// ago, so never the last again) -> the place of its record; no item - -1.
/**
 * @param MelCollView $v
 * @return int
 */
function mel_coll_random($v)
{
    $recs = $v['recs'];
    $seen = $v['seen'];
    $p = $v['q'] !== '' ? mel_coll_prep($recs) : null;
    // A franchise of the type on (mel_coll_view: the one field then).
    $type = $v['chips'] && $v['chips'][0][0] === 'type' ? $v['chips'][0][1][0] : '';
    $all = $new = array();
    foreach ($v['items'] as $it)
    {
        foreach (is_int($it) ? array($it) : (isset($v['fr'][$it]) ? $v['fr'][$it]['parts'] : array()) as $i)
        {
            if (is_string($it) && (($p !== null && !mel_coll_hit($p, $recs[$i], $v['q'])) ||
                ($type !== '' && $recs[$i]['type'] !== $type)))
                continue;
            $all[] = $i;
            if (mel_coll_unwatched($seen, $recs[$i]['mid']))
                $new[] = $i;
        }
    }
    $pool = $new ? $new : $all;
    if (!$pool)
        return -1;
    $keep = array_flip(MelColl::$rand);
    $fresh = array();
    $old = $pool[0];
    $first = PHP_INT_MAX;
    foreach ($pool as $i)
    {
        $mid = $recs[$i]['mid'];
        if (!isset($keep[$mid]))
            $fresh[] = $i;
        else if ($keep[$mid] < $first)
            list($old, $first) = array($i, $keep[$mid]);
    }
    $i = $fresh ? $fresh[mt_rand(0, count($fresh) - 1)] : $old;
    MelColl::$rand = array_slice(array_merge(array_diff(MelColl::$rand, array($recs[$i]['mid'])),
        array($recs[$i]['mid'])), -MEL_COLL_RAND_KEEP);
    return $i;
}

// The id of the item $it of the view $v (mel_coll_view: the place of a record or the key of a franchise), as the screen
// keeps it (the places shift when the records are made anew): the movie_id of the record, the key "c:<c_id>" of the
// franchise.
/**
 * @param MelCollView $v
 * @param int|string $it
 * @return string
 */
function mel_coll_item_id($v, $it)
{
    return is_int($it) ? $v['recs'][$it]['mid'] : $it;
}

// The place in the items of the view $v of the item of id $id (mel_coll_item_id), first looked at the place $at it had
// (of the screen: of JSON maybe a string, mel_coll_int; within the items); not there (the title gone) - $at; no items - -1.
/**
 * @param MelCollView $v
 * @param string $id
 * @param mixed $at
 * @return int
 */
function mel_coll_item_at($v, $id, $at)
{
    $n = count($v['items']);
    if (!$n)
        return -1;
    $at = max(0, min(mel_coll_int($at), $n - 1));
    if (mel_coll_item_id($v, $v['items'][$at]) === $id)
        return $at;
    foreach ($v['items'] as $i => $it)
    {
        if (mel_coll_item_id($v, $it) === $id)
            return $i;
    }
    return $at;
}

// The offset of the local time from UTC of a line of date +%z ("+0300") -> s; another line - null.
/**
 * @param string $s
 * @return int|null
 */
function mel_coll_tz_parse($s)
{
    if (!preg_match('/^([+-])([01][0-9])([0-5][0-9])$/D', trim($s), $m))
        return null;
    return ($m[1] === '-' ? -1 : 1) * (intval($m[2]) * 3600 + intval($m[3]) * 60);
}

// The offset of the local time from UTC in s, of date +%z of the system (date() of PHP 5.3.6 on the Dune: the time zones
// of 2011, an hour off in summer): read once and again each hour (MelColl::$tz); not read - null.
/**
 * @return int|null
 */
function mel_coll_tz_off()
{
    $now = time();
    if (MelColl::$tz === null || abs($now - MelColl::$tz['t']) >= 3600)
    {
        $out = array();
        // "X=Y" keeps libphp5 of the Dune from rewriting a command that starts with a path.
        exec('X=Y /system/bin/date +%z 2>/dev/null', $out);
        MelColl::$tz = array('t' => $now, 'off' => mel_coll_tz_parse(isset($out[0]) ? strval($out[0]) : ''));
    }
    return MelColl::$tz['off'];
}

// The local time $min minutes from now ("23:20", "0:20"; "Сколько есть времени": "до 2 ч — к 23:50", $min of the id of
// the option of dur, mel_coll_fields); the offset not read - ''.
/**
 * @param int $min
 * @return string
 */
function mel_coll_until($min)
{
    $off = mel_coll_tz_off();
    return $off === null ? '' : gmdate('G:i', time() + $off + $min * 60);
}
