<?php
// "Watch via TorrServer" (0.31.0): the magnet of a row to TorrServer MatriX
// (POST /torrents add, save_to_db = ts_save), its file list awaited by a dialog
// with a timer (over a list: by the wait window of ours, mel_ts_wait_kit), then vod_play of
// /stream/<name>?link=<hash>&index=<id>&play:
// the Dune player buffers a TorrServer stream itself. An "add" with no answer
// in its 5 s: the same wait, TorrServer takes the torrent later. The episodes of the
// pack go to the playlist as such URLs, the player switching them alone, or
// lazy, each with its markers (markers of the settings, mel_play).
// TorrServer drops a torrent nobody reads after its own timeout: no drop/rem.
// Reads Mel (state, settings), writes Mel::$tswait, Mel::$ts_pack. Functions are global; the
// require order is in main.php.

// Dialog ticks: every MEL_TS_TICK_MS a "get"; the file list awaited
// MEL_TS_WAIT s at most (Online movies: 60 ticks of 950 ms), and MEL_TS_TICKS
// ticks at most: the clock of the Dune may jump (NTP).
define('MEL_TS_TICK_MS', 1000);
define('MEL_TS_WAIT', 60);
define('MEL_TS_TICKS', 60);
// A start from 0: before the player the preload of its file (mel_ts_preload), the window till
// MEL_TS_BUF of it in the cache of TorrServer - the player of the Dune waits for as much itself, on a black
// screen. Or till MEL_TS_BUF_SHARE of a smaller preload_size; none after MEL_TS_PRE_TICKS ticks: the player.
// The request of the preload waits MEL_TS_PRE_S: it only has to reach TorrServer (https: after the handshake, MEL_TS_TLS_S
// at most; TorrServer holds the request - the tick takes all MEL_TS_TLS_S + MEL_TS_PRE_S there).
define('MEL_TS_BUF', 33554432);
define('MEL_TS_BUF_SHARE', 0.98);
define('MEL_TS_PRE_TICKS', 5);
define('MEL_TS_PRE_S', 0.3);
// TorrServer MatriX answers /echo within a second ("Continue watching" asks
// before it goes there). Answered by another program: TorrServe Silo or not (mel_ts_what: ping only for 404, 1 s more at
// most) - to the log and to $silo (the quick setup says it).
/**
 * @param bool|null $silo
 * @param-out bool $silo
 * @return bool
 */
function mel_ts_alive(&$silo = null)
{
    $w = mel_ts_what(Mel::$settings['ts'], 1);
    $r = $w['r'];
    $ok = $w['what'] === 'matrix';
    $silo = $w['what'] === 'silo';
    mel_log('ts: ' . Mel::$settings['ts'] . ' echo: ' .
        ($ok ? 'MatriX' : ($r['err'] !== '' ? $r['err'] : "HTTP {$r['code']}" . ($silo ? ', silo' : ''))));
    return $ok;
}

// A TorrentStatus of TorrServer -> array or null. Sizes over 2 GB are quoted
// first: json_decode of PHP 5.3 on the 32-bit Dune clamps them.
/**
 * @param string $body
 * @return array<mixed>|null
 */
function mel_ts_decode($body)
{
    $body = preg_replace('/("(?:length|torrent_size|loaded_size|preloaded_bytes|preload_size|bytes_[a-z_]+)"\s*:\s*)' .
        '([0-9]{10,})/', '$1"$2"', $body);
    $j = json_decode($body, true);
    return is_array($j) ? $j : null;
}

// "get" of torrent $hash from the TorrServer of the settings, 2 s ->
// array(the reply, its TorrentStatus or null): the waiting dialog and the
// window of TorrServer in the player (ts_info.php).
/**
 * @param string $hash
 * @return array{MelTsReply, array<mixed>|null}
 */
function mel_ts_get($hash)
{
    $rg = mel_ts_call(Mel::$settings['ts'] . '/torrents', (string) json_encode(array('action' => 'get', 'hash' => $hash)), 2,
        Mel::$settings['ts_auth']);
    return array($rg, $rg['err'] === '' && $rg['code'] === 200 ? mel_ts_decode($rg['body']) : null);
}

// file_stats of a TorrentStatus -> list of array('id' => int, 'path' =>
// string, 'size' => float), as TorrServer sorts them (ids from 1).
/**
 * @param array<mixed>|null $j
 * @return list<MelTsFile>
 */
function mel_ts_files($j)
{
    $out = array();
    foreach (mel_arr($j, 'file_stats') as $f)
    {
        $id = is_array($f) && isset($f['id']) && is_int($f['id']) ? $f['id'] : 0;
        $path = mel_str($f, 'path');
        if ($id >= 1 && $path !== '')
            $out[] = array('id' => $id, 'path' => $path, 'size' => mel_num(mel_str($f, 'length')));
    }
    return $out;
}

/**
 * @param string $path
 * @return string
 */
function mel_ts_basename($path)
{
    $p = strrpos($path, '/');
    return $p === false ? $path : substr($path, $p + 1);
}

/**
 * @param string $path
 * @return string
 */
function mel_ts_dirname($path)
{
    $p = strrpos($path, '/');
    return $p === false ? '' : substr($path, 0, $p);
}

// File $path (a number with no season in its name, no folder naming season $s) lies in a folder of another season:
// not taken by the number of the card. "Season 1/Show - 05" for S3E5, "Show.S02.1080p/Show - 05" for S1E5,
// "Specials/Show - 03" or "Спецвыпуски/Show - 03" (season 0) for S2E3. A folder of season 0 is another season
// before the exception below; a range of seasons ("S01-S03", "1-3 сезон") is its own only for its first season
// (mel_ts_dir_own). Not so when the card's season is 1 and the numbers of that folder do not start at 1 (an anime
// numbered through the seasons: "Season 2/Show - 26..50" for S1E30), and for an episode of the tail of another
// title $pair_s (its pair's season; 0 none) is no other season ("Season 3/Bleach TYBW - 30" for S17E30, the pair
// S3E4; the pair's season in a range is still its season). $low: the least number (1 or more) with no season of the
// folder.
/**
 * @param string $path
 * @param int $s
 * @param int $low
 * @param int $pair_s
 * @return bool
 */
function mel_ts_other_season($path, $s, $low, $pair_s = 0)
{
    if ($s !== 0 && mel_ts_dir_zero($path))
        return true;
    if (mel_ts_dir_own($path, $s) || ($pair_s > 0 && mel_ts_dir_season($path, $pair_s)))
        return false;
    if (!mel_ts_dir_season($path, null))
        return false;
    return !($low > 1 && $s === 1);
}

// The least and the greatest number with no season of each folder by mel_ts_eps, and its numbers: the least
// counts 1 or more (a "Show - 00" is no start). Extras (mel_ts_ep_extra, a file named Extras) are no episode
// number of the folder: neither the least number, nor the greatest number, nor its numbers count them.
// -> array(array(folder => low), array(folder => high), array(folder => array(number => true))).
/**
 * @param list<MelTsFile> $files
 * @param array<int, array{int|null, int}> $all
 * @return array{array<string, int>, array<string, int>, array<string, array<int, bool>>}
 */
function mel_ts_dir_stats($files, $all)
{
    $low = array();
    $high = array();
    $nums = array();
    foreach ($all as $k => $ep)
    {
        if ($ep[0] !== null)
            continue;
        if (mel_ts_ep_extra($files[$k]['path']) || mel_ts_file_extras($files[$k]['path']))
            continue;
        $d = mel_ts_dirname($files[$k]['path']);
        if ($ep[1] > 0 && (!isset($low[$d]) || $ep[1] < $low[$d]))
            $low[$d] = $ep[1];
        $high[$d] = max(isset($high[$d]) ? $high[$d] : 0, $ep[1]);
        $nums[$d][$ep[1]] = true;
    }
    return array($low, $high, $nums);
}

// The number of an episode in the name of a file: up to 4 digits (One Piece - 1000), not a year 1900-2099, not
// a resolution ("1080p", "2160i").
define('MEL_TS_EP_N', '(?!(?:19|20)[0-9]{2}(?![0-9])|[0-9]{4}[pi])[0-9]{1,4}');

// Season and episode by the name of a file -> array(season or null, episode)
// or null: S01E02, s1.e2, s01ep02, S01E.02, 1x02; else E02 / EP02 / "Серия 2" /
// "2 серия" / " - 07" (season unknown); an episode up to 4 digits (MEL_TS_EP_N,
// 1x02: 3). Only to find a file in a known pack.
// The number leading the name is mel_ts_ep_lead, weaker (mel_ts_eps).
/**
 * @param string $path
 * @return array{int|null, int}|null
 */
function mel_ts_ep($path)
{
    // A CRC of a release in brackets is no episode: "[E1234ABC]", "(A1B2C3D4)", "{E1234ABC}" ("E05v2" is
    // the episode 5); cut to a space, not nothing: "Show[1234ABCD]S01E05" stays "Show S01E05".
    $n = preg_replace('/\[[0-9a-f]{8}\]|\([0-9a-f]{8}\)|\{[0-9a-f]{8}\}/i', ' ', mel_ts_basename($path));
    $x = MEL_TS_EP_N;
    // Not a resolution, bit depth or letters before a closing bracket: "E720p", "S01E.10bit", "[E2E]" ("E05a", "E12FINAL" are episodes).
    $end = '(?![0-9])(?!(?:p|i|bit)(?![a-z]))';
    if (preg_match('/(?<![a-z0-9])s([0-9]{1,2})[ ._\-]?e(?:p(?:isode)?)?(' . $x . ')' . $end . '/i', $n, $m) ||
        preg_match('/(?<![a-z0-9])s([0-9]{1,2})[ ._\-]?e(?:p(?:isode)?)?[ ._\-](?=[0-9]{2})(' . $x . ')' . $end . '/i', $n, $m) ||
        preg_match('/(?<![a-z0-9])([0-9]{1,2})x([0-9]{1,3})(?![0-9])/i', $n, $m))
        return array(intval($m[1]), intval($m[2]));
    if (preg_match('/(?<![a-z0-9])ep?(?:isode)?[ ._\-]?(' . $x . ')(?:v[0-9])?' . $end . '(?![a-z]+[\])}])/i', $n, $m) ||
        preg_match('/(?<![\pL0-9])серия[ ._\-]*(' . $x . ')(?![0-9])/iu', $n, $m) ||
        preg_match('/(?<![0-9])(' . $x . ')[ ._\-]*серия/iu', $n, $m) ||
        // Anime: "[Group] Title - 07 [1080p].mkv", "Title - 07v2.mkv".
        preg_match('/ - (' . $x . ')(?:v[0-9])?(?=[ ._\[(]|$)/i', $n, $m))
        return array(null, intval($m[1]));
    return null;
}

// The number leading the name: "01. Title.mkv", "01.mkv", "1000.mkv" (not
// "2024.", "1080p.") -> array(null, episode) or null.
/**
 * @param string $path
 * @return array{null, int}|null
 */
function mel_ts_ep_lead($path)
{
    return preg_match('/^(' . MEL_TS_EP_N . ')(?=[ ._\-])/', mel_ts_basename($path), $m) ? array(null, intval($m[1])) : null;
}

// The number of an episode by the name of a file, the strong one first: mel_ts_ep, else mel_ts_ep_lead.
/**
 * @param string $path
 * @return array{int|null, int}|null
 */
function mel_ts_ep_any($path)
{
    $n = mel_ts_ep($path);
    return $n !== null ? $n : mel_ts_ep_lead($path);
}

// The weakest: in each folder, the number right after the start common to the
// names of its videos: "[Group] Title 01 [1080p].mkv". A folder gives none with
// a letter before the number ("SP01"), a repeated number or a date in a name; a
// file none with a separate number right after it ("5.1"). If any folder of
// videos has a season in the path, only such folders; else the rest, none if a
// number is in two of them.
// -> array(key of $files => array(null, episode)).
/**
 * @param array<int, MelTsFile> $files
 * @return array<int, array{null, int}>
 */
function mel_ts_eps_prefix($files)
{
    $dirs = array();
    foreach ($files as $k => $f)
    {
        if (mel_ts_video($f['path']))
            $dirs[mel_ts_dirname($f['path'])][$k] = mel_ts_basename($f['path']);
    }
    $season = array();
    $other = array();
    $used = array();
    $twice = false;
    $any_season = false;
    foreach ($dirs as $dir => $names)
    {
        $in_season = mel_ts_dir_season("$dir/", null);
        $any_season = $any_season || $in_season;
        if (count($names) < 2)
            continue;
        // The start common to all the names is that of the least and the greatest.
        $min = $max = reset($names);
        foreach ($names as $n)
        {
            if (strcmp($n, $min) < 0)
                $min = $n;
            if (strcmp($n, $max) > 0)
                $max = $n;
        }
        // Back over the digits: "1" and "12", "01" and "09" are whole numbers.
        $start = strlen(rtrim(substr($min, 0, strspn($min ^ $max, "\0")), '0123456789'));
        if ($start > 0 && preg_match('/[a-z\x80-\xff]/i', $min[$start - 1]))
            continue;
        $eps = array();
        $seen = array();
        foreach ($names as $k => $n)
        {
            if (preg_match('/(?<![0-9])(?:(?:19|20)[0-9]{2}[ ._\-][0-9]{1,2}[ ._\-][0-9]{1,2}|' .
                '[0-9]{1,2}[ ._\-][0-9]{1,2}[ ._\-](?:19|20)[0-9]{2})(?![0-9])/', $n))
                continue 2;
            if (preg_match('/^(' . MEL_TS_EP_N . ')(?:v[0-9])?(?![0-9a-z])(?![ ._\-][0-9]{1,2}(?![0-9a-z]))/i', substr($n, $start), $m))
            {
                $e = intval($m[1]);
                if (isset($seen[$e]))
                    continue 2;
                $seen[$e] = true;
                $eps[$k] = array(null, $e);
            }
        }
        if ($in_season)
            $season += $eps;
        else
        {
            $other += $eps;
            $twice = $twice || array_intersect_key($seen, $used);
            $used += $seen;
        }
    }
    return $any_season ? $season : ($twice ? array() : $other);
}

// The season and the episode in the number leading the name (mel_ts_ep_lead),
// "101 Pilot.mkv" of folder "S01": the last two digits the episode, the rest the
// season, both from 1; no separate number right after it ("101.5"). Only by
// folder: its name is of that season (mel_ts_dir_season) and every video of it
// with a leading number has one of that season, no episode twice. So not
// "Season 1/001.mkv ... 150.mkv", nor a pack with no folders of seasons.
// -> array(key of $files => array(season, episode)).
/**
 * @param array<int, MelTsFile> $files
 * @return array<int, array{int, int}>
 */
function mel_ts_eps_lead_season($files)
{
    $dirs = array();
    foreach ($files as $k => $f)
    {
        if (mel_ts_video($f['path']) && ($ep = mel_ts_ep_lead($f['path'])))
            $dirs[mel_ts_dirname($f['path'])][$k] = $ep[1];
    }
    $out = array();
    foreach ($dirs as $dir => $nums)
    {
        $s = intval(reset($nums) / 100);
        if ($s < 1 || !mel_ts_dir_season(mel_ts_basename("$dir") . '/', $s))
            continue;
        $eps = array();
        foreach ($nums as $k => $n)
        {
            $e = $n % 100;
            if (intval($n / 100) !== $s || $e < 1 || isset($eps[$e]) ||
                preg_match('/^[0-9]+[ ._\-][0-9]{1,2}(?![0-9a-z])/i', mel_ts_basename($files[$k]['path'])))
                continue 2;
            $eps[$e] = $k;
        }
        foreach ($eps as $e => $k)
            $out[$k] = array($s, $e);
    }
    return $out;
}

// The words of a folder of bonuses. Not here: "Sample"; "Specials", "OVA", "SP" - those are episodes of season 0.
define('MEL_TS_BONUS', '(?:bonus|special|extra)[ ._\-]*features?|(?:bonus|extra)[ ._\-]*materials?|bonus(?:es)?|' .
    'extras?|featurettes?|trailers?|' .
    'бонус(?:ы|(?:ные)?[ ._\-]*материалы?)?|трейлеры?|доп(?:олнительны[ей])?[ ._\-]*материалы?');

// The folder name $dir is that of bonuses: words of MEL_TS_BONUS and no other, but for the marks of a season and an
// "and" ("и") between those words ("Extras", "02. Bonus", "S2 Bonus", "Season 2 Extras", "Бонусы 2 сезона", "Extras and
// Trailers"; not "Show + Bonus", "Bonus Edition", "Bonus Disc"). No name over 255 bytes, the limit of file systems:
// on a name of tens of KB the second regex overflows the stack of PCRE, and PHP 5.3 crashes.
/**
 * @param string $dir
 * @return bool
 */
function mel_ts_dir_bonus($dir)
{
    if (strlen($dir) > 255)
        return false;
    $rest = preg_replace('/(?:' . mel_ts_season_re('[0-9]{1,3}') . ')(?:а(?!\pL))?/iu', ' ', $dir);
    $word = '(?:' . MEL_TS_BONUS . ')(?!\pL)[^\pL]*';
    return preg_match('/^[^\pL]*' . $word . '(?:(?:(?:and|и)[^\pL]+)?' . $word . ')*$/iu', (string) $rest) === 1;
}

// The name of a file is that of an episode of the series "Extras": that word alone before the mark of its season and
// episode ("Extras.S01E01.mkv", "Extras (2005) S01E01.mkv"; not "S01E01 Extras.mkv", nor another word of bonuses:
// "Trailer.S01E01.mkv" is a bonus of the episode).
/**
 * @param string $path
 * @return bool
 */
function mel_ts_name_extras($path)
{
    $n = mel_ts_basename($path);
    return preg_match('/(?<![a-z0-9])(?:s[0-9]{1,2}[ ._\-]?e(?:p(?:isode)?)?[ ._\-]?|[0-9]{1,2}x)[0-9]/i', $n, $m,
        PREG_OFFSET_CAPTURE) === 1 && preg_match('/^[^\pL]*extras[^\pL]*$/iu', strval(substr($n, 0, $m[0][1]))) === 1;
}

// The videos of $files in folders of bonuses (mel_ts_dir_bonus, any folder of the path but those all the videos share:
// a series "Extras"): no episodes of a card of season $s. None when there is no other video, nor for season 0: its
// episodes may lie there ("Extras/Show.S00E01.mkv"). None too when the file $chosen (its key, -1 none), the one played,
// is among them: the series "Extras" of a collection (mel_ts_name_extras), its other files are episodes.
// -> array(key of $files => true).
/**
 * @param list<MelTsFile> $files
 * @param int|null $s
 * @param int $chosen
 * @return array<int, bool>
 */
function mel_ts_bonus($files, $s, $chosen = -1)
{
    $dirs = array();
    foreach ($s === 0 ? array() : $files as $k => $f)
    {
        if (mel_ts_video($f['path']))
            $dirs[mel_ts_dirname($f['path'])][$k] = true;
    }
    $shared = null;
    foreach (array_keys($dirs) as $dir)
    {
        $p = explode('/', strval($dir));
        $n = 0;
        while ($shared !== null && isset($shared[$n], $p[$n]) && $shared[$n] === $p[$n])
            $n++;
        $shared = $shared === null ? $p : array_slice($shared, 0, $n);
    }
    $out = array();
    $other = false;
    foreach ($dirs as $dir => $keys)
    {
        if (!array_filter(array_slice(explode('/', strval($dir)), count((array) $shared)), 'mel_ts_dir_bonus'))
            $other = true;
        else
            $out += $keys;
    }
    return $other && !isset($out[$chosen]) ? $out : array();
}

// Episodes of the videos of $files, but for the bonuses of a card of season $s (mel_ts_bonus, $chosen as there), by
// mel_ts_ep; only when it knows none of them, by mel_ts_ep_lead, with the season where mel_ts_eps_lead_season reads it
// in that number; only when that knows none, by mel_ts_eps_prefix.
// -> array(key of $files => its episode, by one of the last two).
/**
 * @param list<MelTsFile> $files
 * @param int|null $s
 * @param int $chosen
 * @return array{array<int, array{int|null, int}>, bool}
 */
function mel_ts_eps($files, $s, $chosen = -1)
{
    $files = array_diff_key($files, mel_ts_bonus($files, $s, $chosen));
    $out = array();
    foreach ($files as $k => $f)
    {
        if (mel_ts_video($f['path']) && ($ep = mel_ts_ep($f['path'])))
            $out[$k] = $ep;
    }
    if ($out)
        return array($out, false);
    $seasons = mel_ts_eps_lead_season($files);
    foreach ($files as $k => $f)
    {
        if (mel_ts_video($f['path']) && ($ep = mel_ts_ep_lead($f['path'])))
            $out[$k] = isset($seasons[$k]) ? $seasons[$k] : $ep;
    }
    return array($out ? $out : mel_ts_eps_prefix($files), true);
}

// What starts a mark of a season before its number: "S", "Season ", "Сезон ".
define('MEL_TS_SEASON_MARK', '(?:(?<![a-z0-9])(?:s|season[ ._\-]?)|сезон[ ._\-]*)');

// The marks of a season numbered by the regex $n: "S01", "Season 1", "Сезон 1", "1 сезон".
/**
 * @param string $n
 * @return string
 */
function mel_ts_season_re($n)
{
    return MEL_TS_SEASON_MARK . '0*' . $n . '(?![0-9])|(?<![0-9])0*' . $n . '[ ._\-]*сезон';
}

// A folder of the path names season $s ("Season 1", "S01", "1 сезон"); $s null: any season. Season 0: its marks
// ("S00", "Season 0") in any folder, "Specials" ("Спецвыпуски") in the last one alone - not "Show.Complete.+Specials"
// over "Season 01"; never a path whose last folder names a season of 1 or more (mel_ts_dir_numbered).
/**
 * @param string $path
 * @param int|null $s
 * @return bool
 */
function mel_ts_dir_season($path, $s)
{
    $dir = mel_ts_dirname($path);
    if ($s === 0 && mel_ts_dir_numbered($path))
        return false;
    if ($s === 0 && preg_match('/(?<![a-z])specials?(?![a-z])|(?<!\pL)спецвыпуски?(?!\pL)/iu', mel_ts_basename($dir)))
        return true;
    return preg_match('/' . mel_ts_season_re($s === null ? '[0-9]{1,3}' : strval($s)) . '/iu', $dir) === 1;
}

// The last folder of the path names a season of 1 or more ("Season 01", "Сезон 1"): no file of season 0 there.
/**
 * @param string $path
 * @return bool
 */
function mel_ts_dir_numbered($path)
{
    return preg_match('/' . mel_ts_season_re('[1-9][0-9]{0,2}') . '/iu', mel_ts_basename(mel_ts_dirname($path))) === 1;
}

// Season 0 of the old pick: marks "S00", "Season 0", "Сезон 0" in the path, or the last folder named "Specials",
// "Special", "Спецвыпуски" or "Спецвыпуск" alone but for non-letters (not "Show + Specials", the title of a
// release); never over a last folder naming a season of 1 or more (mel_ts_dir_numbered). Unlike
// mel_ts_dir_season($path, 0): the word in a root folder is no season 0.
/**
 * @param string $path
 * @return bool
 */
function mel_ts_dir_zero($path)
{
    if (mel_ts_dir_numbered($path))
        return false;
    if (preg_match('/' . mel_ts_season_re('0') . '/iu', mel_ts_dirname($path)) === 1)
        return true;
    return preg_match('/^[^\pL]*(?:specials?|спецвыпуски?)[^\pL]*$/iu', mel_ts_basename(mel_ts_dirname($path))) === 1;
}

// A range of seasons in a folder name ("S01-S03", "S1-3", "1-3 сезон", "Season 1 - 3", "Season 1 and 2"): the one
// pattern of ranges (mel_ts_range_first, mel_ts_range_mask, mel_ts_one_season). Groups: 1 the whole, 2 the mark
// before the first season, 3 the first season, 4 the first season of "<n>-<m> сезон", 5 its "сезон".
define('MEL_TS_RANGE_RE', '/((' . MEL_TS_SEASON_MARK . ')([0-9]{1,3})(?:[ ._]*[\-–—,+&][ ._]*|[ ._]+(?:and|и)[ ._]+)' .
    '(?:s|season[ ._\-]?)?[0-9]{1,3}(?![0-9a-zа-я])|([0-9]{1,3})(?:[ ._]*[\-–—,+&][ ._]*|[ ._]+(?:and|и)[ ._]+)' .
    '[0-9]{1,3}([ ._\-]*сезон))/iu');

// The first season of a range of seasons in the name $dir, else null.
/**
 * @param string $dir
 * @return int|null
 */
function mel_ts_range_first($dir)
{
    if (!preg_match(MEL_TS_RANGE_RE, $dir, $m))
        return null;
    return intval(isset($m[3]) && $m[3] !== '' ? $m[3] : (isset($m[4]) ? $m[4] : 0));
}

// The name $dir with each range of seasons cut to its first season ("S01-S03" -> "S01", "1-3 сезон" ->
// "1 сезон"): a range is the season of its first season alone.
/**
 * @param string $dir
 * @return string
 */
function mel_ts_range_mask($dir)
{
    return preg_replace_callback(MEL_TS_RANGE_RE, 'mel_ts_range_keep', $dir);
}

/**
 * @param array<int, string> $m
 * @return string
 */
function mel_ts_range_keep($m)
{
    return isset($m[2]) && $m[2] !== '' ? $m[2] . $m[3] :
        (isset($m[4]) ? $m[4] . (isset($m[5]) ? $m[5] : '') : '');
}

// The folder of $path names season $s as its own: a range of seasons ("S01-S03", "1-3 сезон") is its own only for
// its first season; season 0 as mel_ts_dir_season.
/**
 * @param string $path
 * @param int $s
 * @return bool
 */
function mel_ts_dir_own($path, $s)
{
    if ($s === 0)
        return mel_ts_dir_season($path, 0);
    return preg_match('/' . mel_ts_season_re(strval($s)) . '/iu', mel_ts_range_mask(mel_ts_dirname($path))) === 1;
}

// The one season the folder name $dir names: "S2", "Season 2", "2 сезон",
// "Show.S02.1080p" -> its number, else null: none ("Extras"), more than one
// ("сезон 1-8", "S01-S08", "S1-3", "Season 1 and 2") or marks that differ, which
// one is the season is unclear ("911 Сезон 4", "2 сезон 3 озвучки"). Unlike
// mel_ts_dir_season: one folder, no ranges.
/**
 * @param string $dir
 * @return int|null
 */
function mel_ts_one_season($dir)
{
    if (mel_ts_range_first($dir) !== null)
        return null;
    // Every mark, overlapping ones too ("911 Сезон 4": two), so a lookahead. A
    // number with a letter after is no mark ("сезон 720p"), but "S02E01" is.
    if (!preg_match_all('/(?=' . MEL_TS_SEASON_MARK . '0*([0-9]{1,3})(?![0-9]|(?!e[0-9])\pL)|(?<![0-9])([0-9]+)[ ._\-]*сезон(?!\pL))/iu', $dir, $m, PREG_SET_ORDER))
        return null;
    $found = array();
    // The group that matched is the last of the set.
    foreach ($m as $x)
        $found[intval(end($x))] = true;
    return count($found) === 1 ? key($found) : null;
}

// The season of file $path, episode $ep of mel_ts_eps: in its name, else in its last folder.
/**
 * @param string $path
 * @param array{int|null, int} $ep
 * @return int|null
 */
function mel_ts_file_season($path, $ep)
{
    return $ep[0] !== null ? $ep[0] : mel_ts_one_season(mel_ts_basename(mel_ts_dirname($path)));
}

// The episodes of the other seasons of the pack, by the seasons of their files
// (mel_ts_file_season), $s the one played: season => episode => key of $files,
// both ascending. Only from the folder of $played or a neighbour of it: the same
// parent and the same name but for its numbers after the mark of a season, if any
// ("S1" -> "S2", "Сезон 1 (2011)" -> "Сезон 2 (2012)", not "Show 2 S01" -> "Show 3 S02"),
// so no extras, other shows or other copies. A season takes one kind of folder: its
// own, else one that differs by the number of the season alone ("Show.S01.720p" ->
// "Show.S02.720p"), else other neighbours; of several files of an episode, the first.
// A folder whose numbers do not start at 1 numbers across seasons ("S2/11.mkv"): left out.
/**
 * @param list<MelTsFile> $files
 * @param array<int, array{int|null, int}> $all
 * @param string $played
 * @param int $s
 * @return array<int, array<int, int>>
 */
function mel_ts_pack_map($files, $all, $played, $s)
{
    $home = mel_ts_dirname($played);
    $name = mel_ts_basename($home);
    $title = preg_match('/' . mel_ts_season_re('[0-9]{1,3}') . '/iu', $name, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : 0;
    $like = '/^' . preg_quote(strval(substr($name, 0, $title)), '/') . preg_replace('/[0-9]+/', '[0-9]+', preg_quote(strval(substr($name, $title)), '/')) . '$/iu';
    preg_match_all('/[0-9]+/', $name, $nums);
    $out = array();
    $kinds = array();
    $low = array();
    foreach ($all as $k => $ep)
    {
        $path = $files[$k]['path'];
        $q = mel_ts_file_season($path, $ep);
        $d = mel_ts_dirname($path);
        $base = mel_ts_basename($d);
        if ($q === null || $q === $s || ($d !== $home && ($home === '' || mel_ts_dirname($d) !== mel_ts_dirname($home) || !preg_match($like, $base))))
            continue;
        preg_match_all('/[0-9]+/', $base, $m);
        $diff = array_diff_assoc($m[0], $nums[0]);
        $kind = $d === $home ? 2 : (count($diff) === 1 && intval(reset($diff)) === $q ? 1 : 0);
        if (isset($kinds[$q]) && $kind < $kinds[$q])
            continue;
        if (!isset($kinds[$q]) || $kind > $kinds[$q])
        {
            $kinds[$q] = $kind;
            $out[$q] = array();
            unset($low[$q]);
        }
        $n = $ep[1];
        if ($ep[0] === null && (!isset($low[$q]) || $n < $low[$q]))
            $low[$q] = $n;
        if (!isset($out[$q][$n]))
            $out[$q][$n] = $k;
    }
    foreach ($low as $q => $n)
    {
        if ($n > 1)
            unset($out[$q]);
    }
    ksort($out);
    foreach (array_keys($out) as $q)
        ksort($out[$q]);
    return $out;
}

// The number of episode $e of season $s through the seasons of the meta $seasons (season => episodes): the
// episodes of the seasons before $s and $e; 0: no such number (season or episode below 1, a season up to $s
// unknown or empty).
/**
 * @param array<int, mixed> $seasons
 * @param int $s
 * @param int $e
 * @return int
 */
function mel_ts_abs_num($seasons, $s, $e)
{
    if ($s < 1 || $e < 1)
        return 0;
    $n = $e;
    for ($q = 1; $q <= $s; $q++)
    {
        if (!isset($seasons[$q]) || !is_int($seasons[$q]) || $seasons[$q] < 1)
            return 0;
        if ($q < $s)
            $n += $seasons[$q];
    }
    return $n;
}

// The flat folder of $path (no season in the path, not season 0, not extras) is numbered through the seasons of the
// meta $counts ($high, $nums: mel_ts_dir_stats) past the season $s of the meta: the folder has more distinct episode
// numbers than season $s plus 2 (a bonus BD episode or a recap is no through numbering), the numbers reach the
// season, and the number through the seasons of episode $e is among them or absent ("Show - 01..30", 3x12, S3E7:
// no 31, so "Show - 07" is not the episode). $force: the add-on named the file of that through number (mel_ts_pick),
// so the folder is numbered through for this start though its count does not pass.
/**
 * @param string $path
 * @param int $s
 * @param int $e
 * @param array<int, mixed> $counts
 * @param array<string, int> $high
 * @param array<string, array<int, bool>> $nums
 * @param bool $force
 * @return bool
 */
function mel_ts_flat_over($path, $s, $e, $counts, $high, $nums, $force = false)
{
    $abs = $s > 1 ? mel_ts_abs_num($counts, $s, $e) : 0;
    $d = mel_ts_dirname($path);
    // More numbers than the season $s plus 2: a folder of one season with a bonus BD episode or a recap is not
    // numbered through the seasons.
    return $abs > 0 && isset($nums[$d]) && ($force || count($nums[$d]) > $counts[$s] + 2) &&
        (isset($nums[$d][$abs]) || (isset($high[$d]) && $high[$d] >= mel_ts_abs_num($counts, $s, 1))) &&
        !mel_ts_dir_season($path, null) && !mel_ts_dir_zero($path) && !mel_ts_ep_extra($path) &&
        !mel_ts_file_extras($path);
}

// Files of episode $e of season $s among $files (video only): its season in
// the name, else an unknown season with the season in the folder, else any
// unknown season. By a number with no mark (the last two of mel_ts_eps): not in
// a folder of another season (mel_ts_other_season), and only from one folder; of
// several with the season in the path ("S1-3/Season 1"), the one whose last
// folder names it, none if the last folder of any names no season ("S01/Extras").
// A flat folder (not season 0, not extras) numbered through the seasons of the
// meta ($counts: season => episodes; $s > 1 and all the seasons before it known):
// its numbers past the count of season $s are not season $s, and the episode is
// the file of its number through the seasons ("Show - 01..36", 3x12, S2E3 ->
// "Show - 15"); $through: that number when the keys are such files, else 0.
// A folder of the card's season $s (mel_ts_dir_season) whose numbers start at the
// first number through the seasons of the meta is numbered through as well (R2s):
// "Show S2/Show - 25..48", 2x24, S2E11 -> "Show - 35", with the same $through.
// Its file of the number $e stays the episode when the number through is not in it
// ("Show S2 Part 2/Show - 13..24", 12/24, S2E13 -> "Show - 13").
// $name_through: the add-on named the file of that through number (mel_ts_pick),
// so the folder is numbered through for this start (mel_ts_flat_over).
// A file with no season in a flat folder that is an extra (mel_ts_ep_extra) is
// the last resort: another candidate of the episode stays over it, and it does
// not block the number through the seasons.
// -> array(keys of $files, the season in their names: 2 by a mark (mel_ts_ep), 1 in the
// leading number (mel_ts_eps_lead_season), 0 none).
/**
 * @param list<MelTsFile> $files
 * @param int $s
 * @param int $e
 * @param array<int, mixed> $counts
 * @param int $pair_s
 * @param int|null $through
 * @param bool $name_through
 * @param-out int $through
 * @return array{list<int>, 0|1|2}
 */
function mel_ts_ep_files($files, $s, $e, $counts = array(), $pair_s = 0, &$through = null, $name_through = false)
{
    $through = 0;
    list($all, $weak) = mel_ts_eps($files, $s);
    $named = array();
    $dir = array();
    $any = array();
    $extra = array();
    $dirs = array();
    $extra_dirs = array();
    $season_dirs = array();
    // The least and the greatest number with no season of each folder, its numbers; the number through the seasons
    // of the meta ($abs): only when the card's season is not 1 and all the seasons before it are known.
    list($low, $high, $nums) = mel_ts_dir_stats($files, $all);
    $abs = $s > 1 ? mel_ts_abs_num($counts, $s, $e) : 0;
    $abs_start = $s > 1 ? mel_ts_abs_num($counts, $s, 1) : 0;
    $abs_any = array();
    foreach ($all as $k => $ep)
    {
        $path = $files[$k]['path'];
        $d = mel_ts_dirname($path);
        // A flat folder numbered past the season $s of the meta, with the number through the seasons in it.
        $over = $ep[0] === null && mel_ts_flat_over($path, $s, $e, $counts, $high, $nums, $name_through);
        // A folder of the card's season numbered from the first number through the seasons of the meta (R2s).
        $r2s = $ep[0] === null && $abs_start > 0 && mel_ts_dir_season($path, $s) &&
            isset($low[$d]) && $low[$d] === $abs_start && !mel_ts_ep_extra($path) &&
            !mel_ts_file_extras($path);
        if (($over || $r2s) && $ep[1] === $abs)
            $abs_any[] = $k;
        if ($ep[1] !== $e || ($ep[0] !== null && $ep[0] !== $s) ||
            ($s === 0 && $ep[0] === null && mel_ts_dir_numbered($path)))
            continue;
        // No file of season $s by that number in the flat folder numbered through the seasons; and none when the
        // numbers of the flat folder reach the season $s by the count of the meta, though its number through is absent
        // ("Show - 01..30", 3x12, S3E7: not "Show - 07" of season 1).
        $ex = mel_ts_ep_extra($path) || mel_ts_file_extras($path);
        if ($ep[0] !== null)
            $named[] = $k;
        else if (mel_ts_dir_season($path, $s))
        {
            if (!$r2s || !isset($nums[$d][$abs]))
            {
                $dir[] = $k;
                $season_dirs[mel_ts_dirname($path)] = true;
            }
        }
        else if (!$weak)
        {
            if (!mel_ts_other_season($path, $s, isset($low[$d]) ? $low[$d] : 0, $pair_s) && !$over)
            {
                if ($ex)
                    $extra[] = $k;
                else
                    $any[] = $k;
            }
        }
        else if (!mel_ts_dir_season($path, null) && !$over && !mel_ts_other_season($path, $s, isset($low[$d]) ? $low[$d] : 0, $pair_s))
        {
            if ($ex)
            {
                $extra[] = $k;
                $extra_dirs[$d] = true;
            }
            else
            {
                $any[] = $k;
                $dirs[mel_ts_dirname($path)] = true;
            }
        }
    }
    if ($named)
        return array($named, $weak ? 1 : 2);
    if ($dir)
    {
        if (!$weak || count($season_dirs) < 2)
            return array($dir, 0);
        $last = array();
        $last_dirs = array();
        foreach ($dir as $k)
        {
            $d = mel_ts_dirname($files[$k]['path']);
            if (!mel_ts_dir_season(mel_ts_basename($d) . '/', null))
                return array(array(), 0);
            if (mel_ts_dir_season(mel_ts_basename($d) . '/', $s))
            {
                $last[] = $k;
                $last_dirs[$d] = true;
            }
        }
        return array(count($last_dirs) === 1 ? $last : array(), 0);
    }
    // A flat folder or a folder of the season numbered through the seasons of the meta: the file of the number
    // through the seasons.
    if (!$any && $abs_any)
    {
        $through = $abs;
        return array($abs_any, 0);
    }
    if ($any)
        return array(count($dirs) > 1 ? array() : $any, 0);
    // An extra alone: the last resort; extras from several folders (weak parsing) are ambiguous.
    return array(count($extra_dirs) > 1 ? array() : $extra, 0);
}

// Files $keys of $files (mel_ts_ep_files, no season in their names) of season $s
// for sure: it is the one season of the folder of the file (mel_ts_one_season:
// "Season 21/032.mkv", not "S01-S21/032.mkv" nor "1-21 сезон/032.mkv").
/**
 * @param list<MelTsFile> $files
 * @param list<int> $keys
 * @param int $s
 * @return list<int>
 */
function mel_ts_ep_sure($files, $keys, $s)
{
    $out = array();
    foreach ($keys as $k)
    {
        if (mel_ts_one_season(mel_ts_basename(mel_ts_dirname($files[$k]['path']))) === $s)
            $out[] = $k;
    }
    return $out;
}

// Files $keys of $files (mel_ts_ep_files) of season $s: the last folder is its
// one season (mel_ts_one_season: "Season 3", not a range "S01-S03") or no folder
// of the path names a season (not "Season 2/Extras").
/**
 * @param list<MelTsFile> $files
 * @param list<int> $keys
 * @param int $s
 * @return list<int>
 */
function mel_ts_ep_own_dir($files, $keys, $s)
{
    $out = array();
    foreach ($keys as $k)
    {
        $path = $files[$k]['path'];
        $one = mel_ts_one_season(mel_ts_basename(mel_ts_dirname($path)));
        if ($one === $s || ($one === null && !mel_ts_dir_season($path, null)))
            $out[] = $k;
    }
    return $out;
}

// The file $path is an extra of the release (its name or a folder): "OVA",
// "OAD", "SP", "Special(s)", "NC(OP|ED)", "OP"/"ED" as a word, "Trailer", "PV",
// "Menu", "Preview"; an episode number with a fraction ("Show - 04.5.mkv",
// "Show - 04.5v2.mkv", "3x04.555", "Серия 4.5") is no episode 4. A fraction
// followed by a letter or a digit is no fraction: "Show.S01E05.1080p-GROUP.mkv"
// ("1080p" is a resolution), not an episode. The words are looked for in the name
// of the file and in the folders but the first one (the name of the release):
// "Show (TV + OVA)/Show - 03.mkv" is no extra, "Show (TV + OVA)/OVA/Show - 01.mkv"
// is; the first folder alone counts only when its name is such a word and no
// other letters ("Specials/Show - 01.mkv", "OVA/03.mkv", not "Show OVA/03.mkv").
/**
 * @param string $path
 * @return bool
 */
function mel_ts_ep_extra($path)
{
    $dir = mel_ts_dirname($path);
    $rest = '';
    if ($dir !== '')
    {
        $p = strpos($dir, '/');
        $first = $p === false ? $dir : substr($dir, 0, $p);
        $rest = $p === false ? '' : substr($dir, $p + 1);
        if (preg_match('/^[^\pL]*(?:ovas?|oads?|sp|specials?|nc(?:op|ed)|op|ed|trailers?|pv|menus?|previews?)[^\pL]*$/iu', $first))
            return true;
    }
    $name = ($rest === '' ? '' : $rest . '/') . mel_ts_basename($path);
    if (preg_match('/(?<!\p{L})(?:ovas?|oads?|sp|specials?|nc(?:op|ed)|op|ed|trailers?|pv|menus?|previews?)(?!\p{L})/iu', $name))
        return true;
    return preg_match('/(?<![a-z0-9])s[0-9]{1,2}[ ._\-]?e(?:p(?:isode)?)?[ ._\-]?[0-9]+[.,][0-9]+(?:v[0-9]+)?(?![0-9a-z\pL])' .
        '|(?<![a-z0-9])[0-9]{1,2}x[0-9]{1,3}[.,][0-9]+(?:v[0-9]+)?(?![0-9a-z\pL])' .
        '|(?<![a-z0-9])ep?(?:isode)?[ ._\-]?[0-9]+[.,][0-9]+(?:v[0-9]+)?(?![0-9a-z\pL])' .
        '|(?<![\pL0-9])серия[ ._\-]*[0-9]+[.,][0-9]+(?:v[0-9]+)?(?![0-9a-z\pL])' .
        '|(?<![0-9])[0-9]+[.,][0-9]+[ ._\-]*серия' .
        '| - [0-9]+[.,][0-9]+(?:v[0-9]+)?(?![0-9a-z\pL])' .
        '|^[0-9]+[.,][0-9]+(?:v[0-9]+)?(?![0-9a-z\pL])/iu', mel_ts_basename($path)) === 1;
}

// The name of file $path has "Extras" or "Extra" as a word: no episode number of a flat folder numbered through
// the seasons (R2), as mel_ts_ep_extra. The folders are not read: "Show + Extras/Show - 04" is a file of the release,
// not an extra.
/**
 * @param string $path
 * @return bool
 */
function mel_ts_file_extras($path)
{
    return preg_match('/(?<!\pL)extras?(?!\pL)/iu', mel_ts_basename($path)) === 1;
}

// The name of file $path, the one AIOStreams chose for S$s E$e of an anime
// numbered on (its number of the meta $n), names no other episode: no episode in
// it (mel_ts_ep_any), S$s E$e, or $n with no season or season 1. Not
// "One Piece - 032.mkv" for S21E32, the 923rd. A season in the number leading the
// name (mel_ts_eps_lead_season) is not read here: mel_ts_pick does not ask this of
// the files it found for the episode by a season in the name, only of the rest.
/**
 * @param string $path
 * @param int $s
 * @param int $e
 * @param int $n
 * @return bool
 */
function mel_ts_name_ok($path, $s, $e, $n)
{
    $ep = mel_ts_ep_any($path);
    return !$ep || ($ep[0] === $s && $ep[1] === $e) || (($ep[0] === null || $ep[0] === 1) && $ep[1] === $n) ||
        ($ep[0] === null && $ep[1] === $e && mel_ts_one_season(mel_ts_basename(mel_ts_dirname($path))) === $s);
}

// The file $k of $files named by AIOStreams for S$s E$e with no number of the meta ($n 0) names no other episode:
// a number with no season equal to $e in a folder of another season is not taken (as mel_ts_other_season):
// "Show/S2/01.mkv" for S1E1 of a pack with no S1, "Specials/Show - 03" for S2E3. Not so for the folder of season 1
// whose numbers do not start at 1 ("Season 2/Show - 26..50" for S1E30), the folder of the tail pair's season, or a
// name with a season or the card's number in the folder of the season itself. The number is the one of mel_ts_eps
// ($all: weak parsing too, "[G] Show 03 [1080p].mkv"), else mel_ts_ep_any. $abs: the number through the seasons
// when the files are those of R2 or R2s (0 none): a name with no season of another number is not taken then ("Show - 03"
// for S2E3 of "Show - 01..36", 3x12: the file is "Show - 15"); $counts: a flat folder numbered through the seasons
// with no through number of the episode (mel_ts_flat_over) takes no file of its number $e either.
/**
 * @param list<MelTsFile> $files
 * @param int $k
 * @param int $s
 * @param int $e
 * @param int $pair_s
 * @param int $abs
 * @param array<int, mixed> $counts
 * @return bool
 */
function mel_ts_name_season_ok($files, $k, $s, $e, $pair_s = 0, $abs = 0, $counts = array())
{
    $path = $files[$k]['path'];
    list($all) = mel_ts_eps($files, $s);
    $ep = isset($all[$k]) ? $all[$k] : mel_ts_ep_any($path);
    if (!$ep || $ep[0] !== null)
        return true;
    if ($abs > 0 && $ep[1] !== $abs)
        return false;
    if ($ep[1] !== $e)
        return true;
    list($low, $high, $nums) = mel_ts_dir_stats($files, $all);
    if (mel_ts_flat_over($path, $s, $e, $counts, $high, $nums))
        return false;
    $d = mel_ts_dirname($path);
    return !mel_ts_other_season($path, $s, isset($low[$d]) ? $low[$d] : 0, $pair_s);
}

// The file of row $r in $files -> array(key of $files or -1, why). The one
// AIOStreams chose: its name (behaviorHints.filename) and size (videoSize);
// else an episode by the name of the file; else, for a movie, the biggest video,
// for an episode of a card of season 1 alone ($one_season), the only video if
// it has no mark. An episode of an anime numbered on, its number of the meta $n
// (mel_cin_n: 923 for S21E32 of One Piece): its season and episode only with the
// season in the name or as the one season of its own folder (mel_ts_ep_sure:
// "032" of a pack "1-130" or "1-21 сезон" is another episode, mel_cin_wrong),
// else by that number in season 1 (an old pack of the absolute numbering
// "1-990", "S01-S21/923.mkv"); the file named by AIOStreams only if its name has
// no other episode (mel_ts_name_ok), or with no number of the meta ($n 0) if it
// names no other episode by the folder of another season (mel_ts_name_season_ok);
// for an episode never a bonus beside other videos (mel_ts_bonus), even with its size, but for that very season and
// episode (mel_ts_ep) of the series "Extras" (mel_ts_name_extras: a collection "Extras/Extras.S01E01.mkv",
// "Show/Show.S01E01.mkv").
// $counts: episodes of each season of the meta; a flat folder or a folder of the season
// numbered through the seasons (R2, R2s) is understood only when $n is 0 (the card's own
// numbering) and all the seasons before $s are known: its file of episode $e is the
// number through the seasons (mel_ts_ep_files), and a name with no season of another
// number is not taken. $pair_s: the season of the pair of a tail episode, 0 none.
// $through: the number through the seasons when the file is chosen from those of
// R2 or R2s, else 0.
/**
 * @param list<MelTsFile> $files
 * @param MelRow $r
 * @param int $s
 * @param int $e
 * @param bool $one_season
 * @param int $n
 * @param array<int, mixed> $counts
 * @param int $pair_s
 * @param int|null $through
 * @param-out int $through
 * @return array{int, string}
 */
function mel_ts_pick($files, $r, $s, $e, $one_season = false, $n = 0, $counts = array(), $pair_s = 0, &$through = null)
{
    $through = 0;
    $raw = $r['raw'];
    $sd = mel_arr($raw, 'streamData');
    $bh = mel_arr($raw, 'behaviorHints');
    $name = mel_str($bh, 'filename') !== '' ? mel_str($bh, 'filename') : mel_str($sd, 'filename');
    $size = mel_str($bh, 'videoSize') !== '' ? mel_num(mel_str($bh, 'videoSize')) : $r['size'];
    // The add-on named a file with no season of the number through the seasons of the meta, not the episode's number:
    // a flat folder is numbered through for this start though its count is not past the season plus 2 (mel_ts_flat_over).
    $abs_name = $n < 1 && $s > 1 && $e > 0 && $name !== '' ? mel_ts_abs_num($counts, $s, $e) : 0;
    $ep_name = $abs_name > 0 ? mel_ts_ep_any($name) : null;
    $name_through = $ep_name !== null && $ep_name[0] === null && $ep_name[1] === $abs_name && $abs_name !== $e;
    // The files of the episode, $level: how the season is in their names (mel_ts_ep_files); $r2: the number through
    // the seasons when they are the files of R2.
    $r2 = 0;
    list($eps, $level) = $e > 0 ? mel_ts_ep_files($files, $s, $e, $n > 0 ? array() : $counts, $pair_s, $r2, $name_through) :
        array(array(), 0);
    $q = $s;
    if ($n > 0 && $e > 0)
    {
        if (!$level)
            $eps = mel_ts_ep_sure($files, $eps, $s);
        if (!$eps)
        {
            list($eps, $level) = mel_ts_ep_files($files, 1, $n, array(), $pair_s);
            $q = 1;
        }
    }
    // A range of seasons in the folder ("S01-S03") is the season of its first season alone: its file of another
    // season of the range is not the episode (mel_ts_dir_own).
    if ($level === 0 && $eps)
    {
        $keep = array();
        foreach ($eps as $k)
        {
            if (!mel_ts_dir_season($files[$k]['path'], $q) || mel_ts_dir_own($files[$k]['path'], $q))
                $keep[] = $k;
        }
        $eps = $keep;
    }
    $by_name = array();
    $by_bonus = array();
    $bonus = $e > 0 ? mel_ts_bonus($files, $s) : array();
    foreach ($files as $k => $f)
    {
        if ($name === '' || !mel_ts_video($f['path']) || strcasecmp(mel_ts_basename($f['path']), $name) != 0)
            continue;
        if (isset($bonus[$k]))
        {
            if (mel_ts_ep($f['path']) === array($s, $e) && mel_ts_name_extras($f['path']))
                $by_bonus[] = $k;
        }
        else if (($level && in_array($k, $eps, true)) || ($n < 1 ?
            mel_ts_name_season_ok($files, $k, $s, $e, $pair_s, $r2, $counts) : mel_ts_name_ok($f['path'], $s, $e, $n)))
            $by_name[] = $k;
    }
    // Numbered on: the file named with $n leading its name stays over a season read in
    // such numbers ("219.mkv" of "Season 2/210.mkv ... 240.mkv", the 219th is S2E10).
    $abs = array();
    foreach ($level === 1 && $n > 0 ? $by_name : array() as $k)
    {
        if (($ep = mel_ts_ep_lead($files[$k]['path'])) && $ep[1] === $n)
            $abs[] = $k;
    }
    if ($abs)
        list($by_name, $level) = array($abs, 0);
    // An episode: the file named by AIOStreams is left out for a file of this
    // episode with its season in the name, or in a folder when its own last
    // folder names another season and is not above that file. The rest stay:
    // absolute numbering ("- 13" for S02E01), a range of seasons in the root.
    if ($level)
        $by_name = array_values(array_intersect($by_name, $eps));
    else if ($eps && mel_ts_dir_own($files[$eps[0]]['path'], $q))
    {
        foreach ($by_name as $i => $k)
        {
            $d = mel_ts_basename(mel_ts_dirname($files[$k]['path'])) . '/';
            if (mel_ts_dir_season($d, null) && !mel_ts_dir_season($d, $q) &&
                strpos($files[$eps[0]]['path'], mel_ts_dirname($files[$k]['path']) . '/') !== 0)
                unset($by_name[$i]);
        }
        $by_name = array_values($by_name);
    }
    // A bonus so named is after the other files of that name: over them by the size alone.
    $by_name = array_merge($by_name, $by_bonus);
    foreach ($by_name as $k)
    {
        if ($size > 0 && $files[$k]['size'] == $size)
        {
            if ($r2 > 0 && in_array($k, $eps, true))
                $through = $r2;
            return array($k, 'name and size');
        }
    }
    if (count($by_name) === 1)
    {
        if ($r2 > 0 && in_array($by_name[0], $eps, true))
            $through = $r2;
        return array($by_name[0], 'name');
    }
    if ($e > 0)
    {
        if ($by_name)
        {
            if ($r2 > 0 && in_array($by_name[0], $eps, true))
                $through = $r2;
            return array($by_name[0], 'name and episode');
        }
        if ($eps)
        {
            $through = $r2;
            return array($eps[0], 'episode in the name');
        }
        // A movie in one file that IMDb lists as a miniseries ($one_season, the
        // card has season 1 alone): the only video of the release, with no mark
        // of a season or an episode in its path, for every episode.
        if ($one_season && $s === 1)
        {
            $n = 0;
            $only = -1;
            foreach ($files as $k => $f)
            {
                if (mel_ts_video($f['path']))
                {
                    $n++;
                    $only = $k;
                }
            }
            list($marked) = mel_ts_eps($files, $s);
            // The path with "/": mel_ts_dir_season reads its folders, so the name too.
            if ($n === 1 && !isset($marked[$only]) && !mel_ts_dir_season($files[$only]['path'] . '/', null))
                return array($only, 'the only video');
        }
        return array(-1, 'no file of the episode');
    }
    if ($by_name)
        return array($by_name[0], 'name, the first of ' . count($by_name));
    $big = -1;
    foreach ($files as $k => $f)
    {
        if (mel_ts_video($f['path']) && ($big < 0 || $f['size'] > $files[$big]['size']))
            $big = $k;
    }
    return $big >= 0 ? array($big, 'the biggest video') : array(-1, 'no video');
}

// The file of the pair S$s E$e of a tail episode of another title (mel_ep_want)
// in $files, when mel_ts_pick with the card's season and episode found none: the
// pair sure with its season in the name or as the one season of its folder
// (mel_ts_ep_sure: not a range "S01-S03"); a number with no season only from a
// file whose last folder names no season or season $s (mel_ts_ep_own_dir), none
// of an extra (mel_ts_ep_extra: OVA, SP, Specials, "04.5", ...) nor of season 0
// (mel_ts_dir_season: "Спецвыпуски", "S00") nor a bonus (mel_ts_bonus). The file named by AIOStreams only
// among them: its name with its size, else the only one named, else the first.
/**
 * @param list<MelTsFile> $files
 * @param MelRow $r
 * @param int $s
 * @param int $e
 * @return array{int, string}
 */
function mel_ts_tail_pick($files, $r, $s, $e)
{
    $raw = $r['raw'];
    $sd = mel_arr($raw, 'streamData');
    $bh = mel_arr($raw, 'behaviorHints');
    $name = mel_str($bh, 'filename') !== '' ? mel_str($bh, 'filename') : mel_str($sd, 'filename');
    $size = mel_str($bh, 'videoSize') !== '' ? mel_num(mel_str($bh, 'videoSize')) : $r['size'];
    $clean = array();
    $keys = array();
    $bonus = mel_ts_bonus($files, $s);
    foreach ($files as $k => $f)
    {
        if (!isset($bonus[$k]) && !mel_ts_ep_extra($f['path']) && !mel_ts_dir_season($f['path'], 0))
        {
            $keys[] = $k;
            $clean[] = $f;
        }
    }
    list($eps, $level) = mel_ts_ep_files($clean, $s, $e);
    $found = array();
    foreach ($eps as $k)
        $found[] = $keys[$k];
    $eps = $found;
    if ($level === 0)
    {
        $sure = mel_ts_ep_sure($files, $eps, $s);
        $eps = $sure ? $sure : mel_ts_ep_own_dir($files, $eps, $s);
    }
    if (!$eps)
        return array(-1, 'no file of the episode');
    $by_name = array();
    foreach ($eps as $k)
    {
        if ($name !== '' && strcasecmp(mel_ts_basename($files[$k]['path']), $name) == 0)
            $by_name[] = $k;
    }
    foreach ($by_name as $k)
    {
        if ($size > 0 && $files[$k]['size'] == $size)
            return array($k, 'name and size');
    }
    if (count($by_name) === 1)
        return array($by_name[0], 'name');
    if ($by_name)
        return array($by_name[0], 'name and episode');
    return array($eps[0], 'episode in the name');
}

// The stream URL of file $f of torrent $hash for the player ($what 'play'), or the one of its preload ('preload').
// To the player only through mel_ts_player_url(), else the login of the TorrServer and the segment of https are lost.
/**
 * @param string $base
 * @param string $hash
 * @param MelTsFile $f
 * @param string $what
 * @return string
 */
function mel_ts_url($base, $hash, $f, $what = 'play')
{
    return "$base/stream/" . rawurlencode(mel_ts_basename($f['path'])) . "?link=$hash&index={$f['id']}&$what";
}

// Stream URL $url (mel_ts_url) as it goes to the player, $auth the login of the settings (Mel::$settings['ts_auth'],
// "login:password"; '' none - $url as it is): scheme://login:password@host..., each rawurlencoded. The smart start of
// the player pauses till TorrServer says the buffer is full, asking its /settings and /cache with the login of the
// stream URL only: none there - 401, the pause never ends (TorrServer with --httpauth; Dune 06.12.2026). Only in
// vod_play: the requests of Melange send the login by Basic auth (mel_ts_call), the URLs it keeps and logs have none.
// By https one more segment, /stream/m/<name>?...: the player of r25 takes /stream/<name with no '/'>?link=&index=&play
// for TorrServer and, before the start, reads it for the hash of OpenSubtitles with its own HTTP client; by https it
// hung with no timeout (likely in the TLS handshake: no SNI, no timeout), STOP does not end it (r25, 09.12.2026).
// TorrServer serves /stream/*fname the same, its name unread. By http as it is: the hash works there, with
// "Онлайн-субтитры" and the smart start of the player. Only a URL of the TorrServer of the settings: mel_play passes any
// stream URL here, of Debrid or an addon too - as it is.
/**
 * @param string $url
 * @param string $auth
 * @return string
 */
function mel_ts_player_url($url, $auth)
{
    $ts = Mel::$settings['ts'] . '/stream/';
    if (strncasecmp($ts, 'https://', 8) === 0 && strncmp($url, $ts, strlen($ts)) === 0)
        $url = $ts . 'm/' . substr($url, strlen($ts));
    $c = strpos($auth, ':');
    $p = strpos($url, '://');
    if ($auth === '' || $c === false || $p === false)
        return $url;
    return substr($url, 0, $p + 3) . rawurlencode(substr($auth, 0, $c)) . ':' . rawurlencode((string) substr($auth, $c + 1)) .
        '@' . substr($url, $p + 3);
}

// Episodes of season $s in the pack up to $max, besides $e (the file $chosen):
// episode => key of $files. $parsed: mel_ts_eps of $files (a pack may have
// thousands of files). Its season in the name first, then a file of the folder
// of $chosen; an unknown season counts only in that folder. By a number with no
// mark, none unless $chosen has number $e: AIOStreams may name another numbering.
/**
 * @param list<MelTsFile> $files
 * @param array{array<int, array{int|null, int}>, bool} $parsed
 * @param int $s
 * @param int $e
 * @param int $chosen
 * @param int $max
 * @return array<int, int>
 */
function mel_ts_episodes($files, $parsed, $s, $e, $chosen, $max)
{
    $dir = mel_ts_dirname($files[$chosen]['path']);
    $best = array();
    list($all, $weak) = $parsed;
    if ($weak && (!isset($all[$chosen]) || $all[$chosen][1] !== $e))
        return array();
    foreach ($all as $k => $ep)
    {
        if ($ep[1] < 1 || $ep[1] > $max || $ep[1] === $e || ($ep[0] !== null && $ep[0] !== $s))
            continue;
        $same = mel_ts_dirname($files[$k]['path']) === $dir;
        if ($ep[0] === null && !$same)
            continue;
        $rank = ($ep[0] !== null ? 2 : 0) + ($same ? 1 : 0);
        if (!isset($best[$ep[1]]) || $rank > $best[$ep[1]][0])
            $best[$ep[1]] = array($rank, $k);
    }
    ksort($best);
    $out = array();
    foreach ($best as $i => $b)
        $out[$i] = $b[1];
    return $out;
}

// The map of a start, file $k of row $r: season => episode => id of the file,
// the one source of the files of the playlist. Season $st['s']: mel_ts_episodes
// (a special: up to the last of the specials out, those alone), the other seasons: mel_ts_pack_map, only if the file has the season asked for;
// no season known: the season alone. Kept (Mel::$ts_pack) only if the file has the
// number and that season, or no season at all: else a lazy episode asks AIOStreams.
// The file of an anime numbered on by its number of the meta (mel_cin_n: "923"
// for S21E32): mel_ts_map_abs. The file of a flat folder numbered through the
// seasons ($through > 0, R2, R2s): mel_ts_map_through.
/**
 * @param MelState $st
 * @param MelRow $r
 * @param list<MelTsFile> $files
 * @param int $k
 * @param int $through
 * @return array<int, array<int, int>>
 */
function mel_ts_map_start($st, $r, $files, $k, $through = 0)
{
    Mel::$ts_pack = null;
    $s = $st['s'];
    $e = $st['e'];
    if ($e <= 0)
        return array();
    $seasons = $st['movie']['seasons'];
    $parsed = mel_ts_eps($files, $s, $k);
    $all = $parsed[0];
    $abs = mel_cin_n($st['movie']['cin'], $s, $e);
    if ($abs > 0 && isset($all[$k]) && $all[$k][1] === $abs && ($all[$k][0] === null || $all[$k][0] === 1))
        return mel_ts_map_abs($st, $r, $files, $all, $k);
    if ($through > 0 && isset($all[$k]) && $all[$k][0] === null && $all[$k][1] === $through)
        return mel_ts_map_through($st, $r, $files, $all, $k);
    // A special: the specials out (the numbers of Cinemeta, as the one started); season_numbers has no season 0.
    $sp = $s === 0 && isset($st['movie']['specials']) ? array_slice($st['movie']['specials'], 0, MEL_EPISODES_MAX) : array();
    $max = $s === 0 ? ($sp ? $sp[count($sp) - 1] : 0) : (isset($seasons[$s]) ? min($seasons[$s], MEL_EPISODES_MAX) : 0);
    $map = array();
    foreach (mel_ts_episodes($files, $parsed, $s, $e, $k, $max) as $n => $f)
    {
        if ($s !== 0 || in_array($n, $sp, true))
            $map[$s][$n] = $files[$f]['id'];
    }
    if (!isset($all[$k]) || $all[$k][1] !== $e)
        return $map;
    $fs = mel_ts_file_season($files[$k]['path'], $all[$k]);
    if ($fs !== null && $fs !== $s)
        return $map;
    $map[$s][$e] = $files[$k]['id'];
    ksort($map[$s]);
    if ($fs !== null)
    {
        foreach (mel_ts_pack_map($files, $all, $files[$k]['path'], $s) as $q => $m)
        {
            foreach ($m as $n => $f)
            {
                if (isset($seasons[$q]) && $n >= 1 && $n <= $seasons[$q])
                    $map[$q][$n] = $files[$f]['id'];
            }
        }
    }
    Mel::$ts_pack = array('key' => $st['movie']['dune_id'], 'hash' => $r['hash'], 'row' => mel_ts_pack_row($r), 'map' => $map);
    return $map;
}

// The map of a start of an anime numbered on, file $k of row $r with the number of the
// meta of the episode (the 923rd of One Piece for S21E32 in a pack "1-990"): the
// episodes of its season by their numbers (mel_cin_abs), the files of the folder of $k
// with such a number and no season or season 1 ($all: mel_ts_eps), the first of
// several; up to MEL_EPISODES_MAX. Kept (Mel::$ts_pack) for the lazy ones.
/**
 * @param MelState $st
 * @param MelRow $r
 * @param list<MelTsFile> $files
 * @param array<int, array{int|null, int}> $all
 * @param int $k
 * @return array<int, array<int, int>>
 */
function mel_ts_map_abs($st, $r, $files, $all, $k)
{
    $s = $st['s'];
    $mv = $st['movie'];
    $dir = mel_ts_dirname($files[$k]['path']);
    $by = array();
    foreach ($all as $j => $ep)
    {
        if (($ep[0] === null || $ep[0] === 1) && !isset($by[$ep[1]]) && mel_ts_dirname($files[$j]['path']) === $dir)
            $by[$ep[1]] = $j;
    }
    $max = isset($mv['seasons'][$s]) ? min($mv['seasons'][$s], MEL_EPISODES_MAX) : 0;
    $map = array($s => array());
    for ($i = 1; $i <= $max; $i++)
    {
        $a = mel_cin_abs($mv['cin'], $s, $i);
        if ($a > 0 && isset($by[$a]))
            $map[$s][$i] = $files[$by[$a]]['id'];
    }
    $map[$s][$st['e']] = $files[$k]['id'];
    ksort($map[$s]);
    Mel::$ts_pack = array('key' => $mv['dune_id'], 'hash' => $r['hash'], 'row' => mel_ts_pack_row($r), 'map' => $map);
    return $map;
}

// The map of a start of a flat folder or a folder of the season numbered through the seasons of the meta (R2,
// R2s, file $k with the number $through of the episode): season $q, episode $i -> the file of its number through
// the seasons (mel_ts_abs_num) in the folder of $k, the chosen file at its place; up to MEL_EPISODES_MAX of a
// season. Kept (Mel::$ts_pack) for the lazy ones as the other maps.
/**
 * @param MelState $st
 * @param MelRow $r
 * @param list<MelTsFile> $files
 * @param array<int, array{int|null, int}> $all
 * @param int $k
 * @return array<int, array<int, int>>
 */
function mel_ts_map_through($st, $r, $files, $all, $k)
{
    $s = $st['s'];
    $mv = $st['movie'];
    $seasons = $mv['seasons'];
    $dir = mel_ts_dirname($files[$k]['path']);
    $by = array();
    foreach ($all as $j => $ep)
    {
        if ($ep[0] === null && !isset($by[$ep[1]]) && !mel_ts_ep_extra($files[$j]['path']) &&
            !mel_ts_file_extras($files[$j]['path']) && mel_ts_dirname($files[$j]['path']) === $dir)
            $by[$ep[1]] = $j;
    }
    $map = array();
    foreach (array_keys($seasons) as $q)
    {
        $cnt = $seasons[$q];
        if ($cnt < 1)
            continue;
        $max = min($cnt, MEL_EPISODES_MAX);
        for ($i = 1; $i <= $max; $i++)
        {
            $a = mel_ts_abs_num($seasons, $q, $i);
            if ($a > 0 && isset($by[$a]))
                $map[$q][$i] = $files[$by[$a]]['id'];
        }
    }
    $map[$s][$st['e']] = $files[$k]['id'];
    ksort($map);
    foreach (array_keys($map) as $q)
        ksort($map[$q]);
    Mel::$ts_pack = array('key' => $mv['dune_id'], 'hash' => $r['hash'], 'row' => mel_ts_pack_row($r), 'map' => $map);
    return $map;
}

// The URLs of $map, but for episode $e of season $s -> array(episode => URL of
// season $s, season => episode => URL of the others), for mel_play.
/**
 * @param string $base
 * @param string $hash
 * @param list<MelTsFile> $files
 * @param array<int, array<int, int>> $map
 * @param int $s
 * @param int $e
 * @return array{array<int, string>, array<int, array<int, string>>}
 */
function mel_ts_map_urls($base, $hash, $files, $map, $s, $e)
{
    $byid = array();
    foreach ($files as $f)
        $byid[$f['id']] = $f;
    $eps = array();
    $others = array();
    foreach ($map as $q => $m)
    {
        foreach ($m as $n => $id)
        {
            if (!isset($byid[$id]) || ($q === $s && $n === $e))
                continue;
            if ($q === $s)
                $eps[$n] = mel_ts_url($base, $hash, $byid[$id]);
            else
                $others[$q][$n] = mel_ts_url($base, $hash, $byid[$id]);
        }
    }
    return array($eps, $others);
}

// --- The chain.

// The address of TorrServer of the settings as a message shows it: host:port, no scheme, no login of it (not a URL:
// '' - none shown, a login may be in it) -> array(it, is it the Dune itself: 127.0.0.1, localhost).
/**
 * @return array{string, bool}
 */
function mel_ts_shown_addr()
{
    $u = parse_url(Mel::$settings['ts']);
    if (!is_array($u) || !isset($u['host']))
        return array('', false);
    return array($u['host'] . (isset($u['port']) ? ":{$u['port']}" : ''),
        in_array(strtolower($u['host']), array('127.0.0.1', 'localhost'), true));
}

// "Could not open via TorrServer": the reason, its detail, Close; over the
// stopped player of a lazy episode ($lazy) - "Stop", as mel_next_failed. No answer (ts_err_down; owner 27.11.2026):
// "TorrServer is not responding", what to do - the app TorrServe "on the Dune" when the address is the Dune itself -
// and the address (mel_ts_shown_addr; none to show: the text of its own, ts_down_noaddr), the detail of curl in the log alone; with $retry (the start again, run after the
// close; null: nothing to start again) - "Повторить" first and "Отмена", else Close.
/**
 * @param string $lang
 * @param string $key
 * @param string $detail
 * @param bool $lazy
 * @param MelAction|null $retry
 * @return MelAction
 */
function mel_ts_fail($lang, $key, $detail = '', $lazy = false, $retry = null)
{
    mel_log("ts: -> dialog: $key" . ($detail !== '' ? " ($detail)" : ''));
    $title = mel_tr($lang, 'ts_failed');
    $parts = array(mel_tr($lang, $key), $detail);
    if ($key === 'ts_err_down')
    {
        list($addr, $dune) = mel_ts_shown_addr();
        $title = mel_tr($lang, 'tsl_down_title');
        $parts = array($addr === '' ? mel_tr($lang, 'ts_down_noaddr') :
            str_replace('{addr}', $addr, mel_tr($lang, $dune ? 'ts_down_dune' : 'ts_down_other')));
    }
    if ($lazy)
    {
        list($lines) = mel_msg_parts($parts);
        return mel_next_dialog($lang, $title, $lines);
    }
    if ($retry)
        return mel_ask($title, $parts, 'k_icon_circle-x', 'err', array(
            mel_btn(mel_tr($lang, 'cat_retry'), 'k_icon_refresh-cw', $retry), mel_btn(mel_tr($lang, 'ks_cancel'), 'k_icon_x')));
    return mel_msg($lang, $title, $parts);
}

// "No torrents" and a row of a list opened before it was set: this dialog, nothing
// sent anywhere.
/**
 * @param string $lang
 * @return MelAction
 */
function mel_torrents_off($lang)
{
    mel_log('no torrents: -> dialog');
    return mel_msg($lang, mel_tr($lang, 'ts_err_off'));
}

// 401 of TorrServer: no login set -> it asks for one, else it refused ours.
/**
 * @return string
 */
function mel_ts_auth_err()
{
    return Mel::$settings['ts_auth'] === '' ? 'ts_err_auth' : 'ts_err_auth_bad';
}

// The error of reply $r of TorrServer with no transport error (401 - the login; another code not 200 - $bad, $bad '' none;
// 200 - none) -> array('key' => the key of the error ('' none), 'detail' => '', 'code' => the code of a reply not 200,
// 0 none). The HTTP code is apart from the detail: the text of the error and the line of the address (mel_tsl_err_texts,
// mel_tsl_addr) take it from the code alone.
/**
 * @param MelTsReply $r
 * @param string $bad
 * @return array{key: string, detail: string, code: int}
 */
function mel_ts_reply_err($r, $bad = 'tsl_err_bad')
{
    if ($r['code'] === 401)
        return array('key' => mel_ts_auth_err(), 'detail' => '', 'code' => 401);
    if ($r['code'] !== 200 && $bad !== '')
        return array('key' => $bad, 'detail' => '', 'code' => $r['code']);
    return array('key' => '', 'detail' => '', 'code' => 0);
}

// "add" of link $link (a magnet) to TorrServer with title $title and poster $poster ('' none), saved as the setting says
// -> its reply (5 s).
/**
 * @param string $link
 * @param string $title
 * @param string $poster
 * @return MelTsReply
 */
function mel_ts_add($link, $title, $poster)
{
    $req = json_encode(array('action' => 'add', 'link' => $link, 'title' => $title, 'poster' => $poster,
        'save_to_db' => Mel::$settings['ts_save']));
    return mel_ts_call(Mel::$settings['ts'] . '/torrents', $req, 5, Mel::$settings['ts_auth']);
}

// Reply $r of an "add" (mel_ts_add) that went and had no answer in its time (curl 28) -> its error of curl: TorrServer goes
// on with it when the client leaves and may have the torrent later, the start waits (mel_ts_wait_err). '' any other
// reply, a time out of the connection too (curl 28, the "add" never went).
/**
 * @param MelTsReply $r
 * @return string
 */
function mel_ts_add_late($r)
{
    return $r['errno'] === 28 && $r['sent'] ? $r['err'] : '';
}

// Row $i of list $st through TorrServer from position $pos (s); $from: rid of
// the list screen under the player, '' for play_action. $l of the wait data:
// '0' a start, '1' a lazy episode of the player (mel_next): no file of it ->
// mel_next_missing; '2' "Continue" to the next episode: no file of it -> the
// list of $st; '3' "Release files" (gc_tsf): no preload and no player, the
// files at once or after the wait open the screen of files of the release
// with the file of mel_ts_file in focus (mel_ts_files_screen).
// -> vod_play when the files are known at once and $pos > 0, else the dialog that
// waits for them or, from 0, for the preload of the file (its state in
// Mel::$tswait when $st is not the list on screen); an error dialog. An "add" with no
// answer (mel_ts_add_late): the dialog that waits (mel_ts_wait_err). $alive:
// mel_ts_alive() has just answered, no echo again.
// $scr: the record of the screen of the list the start is from (mel_gc_scr_live; ENTER on a P2P row, "Watch via
// TorrServer" of its panel, "Release files") - the wait is the window of ours over it (mel_ts_wait_kit); null, or no
// window of ours opened: the dialog of the shell.
/**
 * @param MelState $st
 * @param int $i
 * @param int $pos
 * @param string $from
 * @param MelOvlScreen|null $scr
 * @param string $l
 * @param bool $alive
 * @return MelAction
 */
function mel_ts_open($st, $i, $pos, $from, $scr = null, $l = '0', $alive = false)
{
    $lazy = $l === '1';
    $miss_list = $l === '2';
    $files_only = $l === '3';
    $r = $st['rows'][$i];
    $lang = mel_st_lang($st);
    if (Mel::$settings['no_torrents'])
        return mel_torrents_off($lang);
    $base = Mel::$settings['ts'];
    $tag = mel_ep_tag($st) . ", row $i, hash {$r['hash']}";
    if (!$alive)
    {
        $t = microtime(true);
        $w = mel_ts_what($base, 2);
        $re = $w['r'];
        $err = $re['err'];
        $code = $re['code'];
        $ver = mel_cut($w['ver'], 40);
        mel_log(sprintf('ts: %s: %s echo: %s, %.2f s', $tag, $base, $err !== '' ? $err : "HTTP $code \"$ver\"",
            microtime(true) - $t));
        if ($w['what'] !== 'matrix')
        {
            // Answered by another program: pinged only for 404 (mel_ts_what); TorrServe Silo (ts_err_silo) has its own
            // text, no detail.
            if ($w['ping'] !== null)
                mel_log(sprintf('ts: %s: %s ping: %s, %.2f s', $tag, $base, $w['what'] === 'silo' ? 'silo' : 'no',
                    $w['ping']));
            if ($w['what'] === 'silo')
                return mel_ts_fail($lang, 'ts_err_silo', '', $lazy);
            // No answer (its curl error or a code not 200); "Повторить" over the list the start is from ($scr): gc_ts of
            // the row - this start again (gc_tsf in the files mode). Answered by another MatriX? - an old TorrServer.
            if ($w['what'] === 'silent' || $code !== 200)
                return mel_ts_fail($lang, 'ts_err_down', $err !== '' ? $err : "HTTP $code", $lazy,
                    $scr ? mel_gc_act($files_only ? 'gc_tsf' : 'gc_ts', $st['rid'], array('i' => strval($i))) : null);
            return mel_ts_fail($lang, 'ts_err_old', $ver, $lazy);
        }
    }
    else
        mel_log("ts: $tag: $base answered just now");

    list($mg, $n, $src) = mel_magnet($r);
    // An address only: a path of a picture on the Dune (of its Favorites, mel_ml_url) means nothing to TorrServer.
    $poster = preg_match('~^https?://~', $st['movie']['poster']) ? $st['movie']['poster'] : '';
    $t = microtime(true);
    $ra = mel_ts_add($mg, mel_ep_name($st['movie'], $st['s'], $st['e']), $poster);
    $err = $ra['err'];
    $code = $ra['code'];
    $j = $err === '' && $code === 200 ? mel_ts_decode($ra['body']) : null;
    $files = mel_ts_files($j);
    // The magnet is not logged: a private tracker carries a passkey.
    mel_log(sprintf('ts: add, save %d, %d trackers (%s): %s, %d files, %.2f s', Mel::$settings['ts_save'], $n, $src,
        $err !== '' ? $err : "HTTP $code", count($files), microtime(true) - $t));
    if ($err === '' && $code === 401)
        return mel_ts_fail($lang, mel_ts_auth_err(), '', $lazy);
    $late = mel_ts_add_late($ra);
    if ($late === '' && ($err !== '' || $code !== 200 || !$j))
        return mel_ts_fail($lang, 'ts_err_add', $err !== '' ? $err : "HTTP $code", $lazy);
    if ($files_only)
    {
        if ($files)
            return mel_ts_files_screen($st, $i, $files);
    }
    else if ($files && ($pos > 0 || mel_ts_preload($st, $i, $files, $j) !== ''))
        return mel_ts_play($st, $i, $files, $pos, $from, $lazy, $miss_list);
    Mel::$tswait = $st;
    // l: 1 lazy, 2 $miss_list, 3 the files screen; b: the tick of the start of the preload, '' none yet; a: $late
    // of mel_ts_wait_err, '' none.
    $p = array('rid' => $st['rid'], 'i' => strval($i), 'pos' => strval($pos), 'f' => $from, 'l' => $l,
        't' => strval(time()), 'n' => '0', 'b' => $files ? '0' : '', 'a' => $late);
    mel_log($files ? 'ts: -> the dialog of the preload' : 'ts: no files yet -> waiting dialog');
    $kit = $scr !== null && !$lazy ? mel_ts_wait_kit($scr, $st, $i, $p, $j) : null;
    if ($kit)
        return $kit;
    return mel_shell_wait_open($lang, mel_ts_wait_defs($st, $r, 0, $j, $lazy, $p['b'] !== ''), mel_ts_wait_acts($p));
}

// The wait of a start through TorrServer of row $i of list $st as the wait window of ours (mel_wait_open, kit_dlg.php;
// the owner 27.11.2026) over the screen of record $scr, the list of releases: the title of the dialog of the shell,
// the facts of the row under it (mel_gc_facts), the fields of TorrentStatus $j now (mel_ts_wait_view: the bar and the
// line under it from the first second), «прошло N с», one button «Отмена» (RETURN too) that only closes - the torrent
// stays in TorrServer as it is, what «Отмена» of the window of the shell leaves (ts_cancel) -, no late look.
// Its tick is the step of the wait (mel_ts_wait_tick) with data $p, the params of a tick of the shell but its t.
// Not opened (no record): null.
/**
 * @param MelOvlScreen $scr
 * @param MelState $st
 * @param int $i
 * @param array<string, string> $p
 * @param array<mixed>|null $j
 * @return MelAction|null
 */
function mel_ts_wait_kit($scr, $st, $i, $p, $j)
{
    $lang = mel_st_lang($st);
    unset($p['t']);
    $v = mel_ts_wait_view($lang, $st['rows'][$i]['rate'], $j, $p['b'] !== '');
    return mel_wait_open($scr, array_merge($v, array('icon' => 'k_icon_monitor-play', 'title' => mel_tr($lang, 'ts_wait'),
        'facts' => mel_gc_facts($st, $i), 'foot' => true, 'elapsed' => mel_tr($lang, 'ks_wait_elapsed'),
        'tick' => 'mel_ts_wait_tick', 'data' => $p,
        'buttons' => array(array('id' => 'cancel', 'label' => mel_tr($lang, 'ts_cancel'), 'icon' => 'k_icon_x',
            'cancel' => true, 'log' => 'ts: waiting cancelled')))));
}

// The preload of the file of row $i of $st among $files (mel_ts_file), a start from 0, $j the
// TorrentStatus where the files came: a GET of its &preload with a timeout of MEL_TS_PRE_S, the reply not
// awaited - TorrServer holds the request till the end of the preload and goes on when the client leaves
// (device, knowledge melange-preload-buffer.md); its error ignored, the ticks see none (mel_ts_buf_done).
// No shell: the name of the file is in the URL. -> why the player at once, '' the preload asked (the window):
// no file (mel_ts_play tells why); MEL_TS_BUF in the cache already - the request all the same, no window
// (preloaded_bytes is the cache of the whole torrent: a lazy episode of the pack, a torrent alive - the head of
// its file may be cold, TorrServer loads it beside the player); a 200 at once with no preload_size in $j - the
// preload is off in TorrServer (PreloadCache 0 %: it returns at once).
/**
 * @param MelState $st
 * @param int $i
 * @param list<MelTsFile> $files
 * @param array<mixed>|null $j
 * @return string
 */
function mel_ts_preload($st, $i, $files, $j)
{
    list($k) = mel_ts_file($st, $i, $files);
    if ($k < 0)
        return 'no file';
    return mel_ts_preload_file($st['rows'][$i]['hash'], $files[$k], $j);
}

// The preload of file $f of torrent $hash, $j its TorrentStatus (see mel_ts_preload) -> why the player at once, ''
// the preload asked. The section "На TorrServer" (view_ts_play.php) too.
/**
 * @param string $hash
 * @param MelTsFile $f
 * @param array<mixed>|null $j
 * @return string
 */
function mel_ts_preload_file($hash, $f, $j)
{
    $t = microtime(true);
    $rp = mel_ts_call(mel_ts_url(Mel::$settings['ts'], $hash, $f, 'preload'), null, MEL_TS_PRE_S, Mel::$settings['ts_auth']);
    mel_log(sprintf('ts: preload of file %d: %s, %.2f s: %s', $f['id'], $rp['err'] !== '' ? $rp['err'] : "HTTP {$rp['code']}",
        microtime(true) - $t, mel_cut($f['path'], 200)));
    $got = mel_num(mel_str($j, 'preloaded_bytes'));
    if ($got >= MEL_TS_BUF)
    {
        mel_log(sprintf('ts: -> the player: the cache warm, preloaded %.0f', $got));
        return 'the cache warm';
    }
    if ($rp['err'] !== '' || $rp['code'] !== 200 || mel_num(mel_str($j, 'preload_size')) > 0)
        return '';
    mel_log('ts: -> the player: no preload in TorrServer');
    return 'no preload in TorrServer';
}

// TorrentStatus $j of a tick $ticks after the start of the preload -> why the player now, '' not yet:
// MEL_TS_BUF in the cache; MEL_TS_BUF_SHARE of its preload_size (a small cache or file); the preload over
// ("Torrent working" with a preload_size); no preload_size after MEL_TS_PRE_TICKS (an old TorrServer, the
// request lost).
/**
 * @param array<mixed>|null $j
 * @param int $ticks
 * @return string
 */
function mel_ts_buf_done($j, $ticks)
{
    $got = mel_num(mel_str($j, 'preloaded_bytes'));
    $size = mel_num(mel_str($j, 'preload_size'));
    if ($got >= MEL_TS_BUF)
        return 'the buffer';
    if ($size > 0 && $got >= MEL_TS_BUF_SHARE * $size)
        return '98 % of the preload';
    if ($size > 0 && strtolower(mel_str($j, 'stat_string')) === 'torrent working')
        return 'the preload over';
    return $size <= 0 && $ticks >= MEL_TS_PRE_TICKS ? 'no preload' : '';
}

// The waiting dialog of the shell, a start through TorrServer: «Открываю через TorrServer», controls $defs
// (mel_ts_wait_ctls), the actions $acts (its timer: the tick), a tick every MEL_TS_TICK_MS. A start from the list of
// releases and from the section alike. Another wait (fallback.php): the title of key $title, a tick every $ms. With
// GUI_EVENT_KEY_RETURN in $acts RETURN does not close it (with the close the player under it would wait for its URL on).
/**
 * @param string $lang
 * @param list<array<string, mixed>> $defs
 * @param array<string, MelAction> $acts
 * @param string $title
 * @param int $ms
 * @return MelAction
 */
function mel_shell_wait_open($lang, $defs, $acts, $title = 'ts_wait', $ms = MEL_TS_TICK_MS)
{
    return mel_dialog_act(mel_tr($lang, $title), $defs, array(
        ShowDialogActionData::close_by_return => !isset($acts[GUI_EVENT_KEY_RETURN]),
        ShowDialogActionData::actions => $acts,
        ShowDialogActionData::timer => array(GuiTimerDef::delay_ms => $ms)));
}

// The waiting dialog (mel_shell_wait_open) after a tick that waits on: its actions $acts again, the timer again ($ms), its
// controls redrawn as $defs (reset_controls, no focus).
/**
 * @param list<array<string, mixed>> $defs
 * @param array<string, MelAction> $acts
 * @param int $ms
 * @return MelAction
 */
function mel_shell_wait_again($defs, $acts, $ms = MEL_TS_TICK_MS)
{
    return array(
        GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID,
        GuiAction::data => array(
            ChangeBehaviourActionData::actions => $acts,
            ChangeBehaviourActionData::timer => array(GuiTimerDef::delay_ms => $ms),
            ChangeBehaviourActionData::post_action => array(
                GuiAction::handler_string_id => RESET_CONTROLS_ACTION_ID,
                GuiAction::data => array(
                    ResetControlsActionData::defs => $defs,
                    ResetControlsActionData::initial_sel_ndx => -1,
                    ResetControlsActionData::post_action => null))));
}

// Actions of the waiting dialog of params $p: the timer - the tick; of a lazy episode (l 1) RETURN - its «Отмена»
// (mel_stop_return).
/**
 * @param array<string, string> $p
 * @return array<string, MelAction>
 */
function mel_ts_wait_acts($p)
{
    return array(GUI_EVENT_TIMER => mel_input('ts_tick', $p)) + ($p['l'] === '1' ? mel_stop_return() : array());
}

// stat_string of TorrServer -> the key of its words, as TorrServe says it.
/**
 * @return array<string, string>
 */
function mel_ts_stats()
{
    return array('torrent added' => 'ts_st_added', 'torrent getting info' => 'ts_st_info', 'torrent preload' => 'ts_st_preload',
        'torrent working' => 'ts_st_working', 'torrent closed' => 'ts_st_closed', 'torrent in db' => 'ts_st_in_db');
}

// An int field of a TorrentStatus: none (omitempty) or not an int -> 0.
/**
 * @param array<mixed>|null $j
 * @param string $k
 * @return int
 */
function mel_ts_int($j, $k)
{
    return is_array($j) && isset($j[$k]) && is_int($j[$k]) ? $j[$k] : 0;
}

// The target of a preload in bytes: MEL_TS_BUF, a smaller preload_size of TorrentStatus $j.
/**
 * @param array<mixed>|null $j
 * @return float
 */
function mel_ts_buf_need($j)
{
    $size = mel_num(mel_str($j, 'preload_size'));
    return $size > 0 && $size < MEL_TS_BUF ? $size : (float) MEL_TS_BUF;
}

// "42 Мбит/с" of the download speed of TorrServer (B/s) in the waiting dialog, as the bit rate next to it
// (mel_gc_rate); over 50 B/s never "0": 0.1 at least. No speed - as mel_speed_str: "—".
/**
 * @param mixed $bps
 * @param string $lang
 * @return string
 */
function mel_ts_speed($bps, $lang)
{
    $s = mel_speed_str($bps, $lang);
    return $s === "\xE2\x80\x94" ? $s : mel_gc_rate(max(8.0 * $bps, 1e5), false, $lang);
}

// The status of TorrentStatus $j in words, as TorrServe says it; none: the file list awaited.
/**
 * @param array<mixed>|null $j
 * @param string $lang
 * @return string
 */
function mel_ts_wait_status($j, $lang)
{
    $stat = mel_one_line(mel_str($j, 'stat_string'));
    $keys = mel_ts_stats();
    $low = strtolower($stat);
    return $stat === '' ? mel_tr($lang, 'ts_wait_files') : (isset($keys[$low]) ? mel_tr($lang, $keys[$low]) :
        mel_cut($stat, 30));
}

// What a wait of a start through TorrServer shows by TorrentStatus $j, the fields of a wait window (MelWaitTick,
// kit_dlg.php) - the window of ours takes them as they are, the dialog of the shell makes its lines of them
// (mel_ts_wait_ctls): stage, the status in words (mel_ts_wait_status), with the preload ($buf) «Буфер»; count, the MB
// of the preload of its target (mel_ts_buf_need), '' with none; share of the bar, 0 with no preload; foot_l, the
// download speed (mel_ts_speed), always («Скорость —» with none yet): with $buf and the speed known the bit rate
// $rate needed beside it, if known (> 0), and foot_tone warn when the speed is under it (the owner 27.11.2026: the
// need comes with the speed); shell_l, that line as the dialog of the shell has it - the need with $buf, the speed
// known or not; foot_r, the peers and the connected seeders. The start from the list of releases and from the
// section "На TorrServer" alike.
/**
 * @param string $lang
 * @param float $rate
 * @param array<mixed>|null $j
 * @param bool $buf
 * @return MelTsWaitView
 */
function mel_ts_wait_view($lang, $rate, $j, $buf)
{
    $v = array('stage' => mel_ts_wait_status($j, $lang), 'count' => '', 'share' => 0.0);
    if ($buf)
    {
        $need = mel_ts_buf_need($j);
        $got = min(mel_num(mel_str($j, 'preloaded_bytes')), $need);
        $v = array('stage' => mel_tr($lang, 'ts_wait_buf'), 'count' => str_replace(array('{got}', '{need}'),
            array(strval(intval(floor($got / 1048576))), strval(intval(ceil($need / 1048576)))),
            mel_tr($lang, 'ts_wait_buf_count')), 'share' => max(0.0, $got / $need));
    }
    $bps = is_array($j) && isset($j['download_speed']) ? $j['download_speed'] : null;
    $speed = mel_ts_speed($bps, $lang);
    $need = $buf && $rate > 0;
    $known = $speed !== "\xE2\x80\x94";
    $v['shell_l'] = str_replace(array('{speed}', '{rate}'), array($speed, $need ? mel_gc_rate($rate, false, $lang) : ''),
        mel_tr($lang, $need ? 'ts_wait_speed_need' : 'ts_wait_speed'));
    $v['foot_l'] = $need && !$known ? str_replace('{speed}', $speed, mel_tr($lang, 'ts_wait_speed')) : $v['shell_l'];
    $v['foot_tone'] = $need && $known && 8.0 * $bps < $rate ? 'warn' : '';
    $v['foot_r'] = str_replace(array('{peers}', '{all}', '{seeds}'), array(mel_ts_int($j, 'active_peers'),
        mel_ts_int($j, 'total_peers'), mel_ts_int($j, 'connected_seeders')), mel_tr($lang, 'ts_wait_peers'));
    return $v;
}

// Controls of the waiting dialog (0.45.0) of row $r of $st (mel_ts_wait_ctls; $lazy: «Отмена» stops the player).
/**
 * @param MelState $st
 * @param MelRow $r
 * @param int $sec
 * @param array<mixed>|null $j
 * @param bool $lazy
 * @param bool $buf
 * @return list<array<string, mixed>>
 */
function mel_ts_wait_defs($st, $r, $sec, $j, $lazy = false, $buf = false)
{
    $lang = mel_st_lang($st);
    return mel_ts_wait_ctls($lang, $r['label'], mel_ts_wait_view($lang, $r['rate'], $j, $buf), $sec,
        mel_input($lazy ? 'next_stop' : 'ts_cancel'));
}

// Controls of the waiting dialog of the shell, of the fields $v of the wait (mel_ts_wait_view): the label $label of
// what opens; the stage with its count and the seconds $sec; the peers; the speed (shell_l), always: the window keeps its
// height; "Cancel" with action $cancel. The start from the list of releases and from the section "На TorrServer" alike.
/**
 * @param string $lang
 * @param string $label
 * @param MelTsWaitView $v
 * @param int $sec
 * @param MelAction $cancel
 * @return list<array<string, mixed>>
 */
function mel_ts_wait_ctls($lang, $label, $v, $sec, $cancel)
{
    $defs = array();
    foreach (mel_dialog_lines($label) as $l)
        $defs[] = mel_ctl('', GUI_CONTROL_LABEL, array(GuiLabelDef::caption => $l));
    $defs[] = mel_ctl('', GUI_CONTROL_LABEL, array(GuiLabelDef::caption => str_replace(array('{status}', '{sec}'),
        array(trim("{$v['stage']} {$v['count']}"), $sec), mel_tr($lang, 'ts_wait_line'))));
    $defs[] = mel_ctl('', GUI_CONTROL_LABEL, array(GuiLabelDef::caption => $v['foot_r']));
    $defs[] = mel_ctl('', GUI_CONTROL_LABEL, array(GuiLabelDef::caption => $v['shell_l']));
    $defs[] = mel_ctl('cancel', GUI_CONTROL_BUTTON, array(GuiButtonDef::caption => mel_tr($lang, 'ts_cancel'),
        GuiButtonDef::width => 300, GuiButtonDef::push_action => $cancel));
    return $defs;
}

// The list of rid $rid a wait of a start through TorrServer is of: the one on screen, or the one of a lazy episode
// (Mel::$tswait, mel_next) - whatever its rid is, the caller checks it; null none.
/**
 * @param string $rid
 * @return MelState|null
 */
function mel_ts_wait_st($rid)
{
    return Mel::$state && Mel::$state['rid'] === $rid ? Mel::$state : Mel::$tswait;
}

// State of the wait of rid $rid, row $i: the release chosen for the start (Mel::$tswait, mel_ts_menu) when the list on
// screen holds another one; else the row on screen (its rate or label may have been read anew meanwhile). Null none.
/**
 * @param string $rid
 * @param int $i
 * @return MelState|null
 */
function mel_ts_wait_state($rid, $i)
{
    $st = mel_ts_wait_st($rid);
    if (!$st || $st['rid'] !== $rid)
        return $st;
    $p = Mel::$tswait;
    if ($p && $p['rid'] === $rid && isset($st['rows'][$i], $p['rows'][$i]) &&
        $p['rows'][$i]['hash'] !== $st['rows'][$i]['hash'])
        $st['rows'][$i] = $p['rows'][$i];
    return $st;
}

// The error of a step of the wait of a start through TorrServer with no files yet, by reply $rg, the time out $out and
// the key $gone of a torrent TorrServer has no more (ts_err_gone; tsl_err_gone of the section) -> array(key, detail):
// 401 - the login, 404 - $gone, the time out - ts_err_timeout with the error of curl ('' none); '' none. $late: the error
// of curl of an "add" with no answer (mel_ts_add_late), '' none; the caller drops it at the first "get" answered 200. With
// it TorrServer may not have the torrent yet: 404 and no answer, of the first "get" too, are no error but the wait, the
// time out - ts_err_add with $late. Without it no answer to the first "get" is the error of the caller (mel_tsl_step of
// the section; the list of releases asks /echo before).
/**
 * @param MelTsReply $rg
 * @param bool $out
 * @param string $gone
 * @param string $late
 * @return array{string, string}
 */
function mel_ts_wait_err($rg, $out, $gone, $late)
{
    if ($rg['err'] === '')
    {
        $e = mel_ts_reply_err($rg, '');
        if ($e['key'] !== '')
            return array($e['key'], $e['detail']);
        if ($rg['code'] === 404 && $late === '')
            return array($gone, '');
    }
    if ($out && $late !== '')
        return array('ts_err_add', $late);
    if ($out)
        return array('ts_err_timeout', $rg['err']);
    return array('', '');
}

// One step of the wait of a start through TorrServer, the tick of a wait window (MelWaitTick, kit_dlg.php: the window
// of ours over the list calls it by name; the dialog of the shell by mel_ts_tick), $sec s after its open. Its data
// $p, strings as the params of a tick of the shell: rid and i, the row of the list; pos; f, from; l: 1 lazy, 2
// $miss_list, 3 the files screen of mel_ts_open; n, the ticks so far; b, the tick of the start of the preload, '' none
// yet; a, $late of mel_ts_wait_err. A "get" of the torrent; its files -> playback, from 0 the preload of the file first
// (mel_ts_preload), then playback when it is done (mel_ts_buf_done) or the time is out; in the files mode (l 3) the
// screen of files at once (mel_ts_files_screen); gone or too long with no files (mel_ts_wait_err) -> the error
// (mel_wait_end, kit_dlg.php); else the fields of the window (mel_ts_wait_view) and the data with its ticks.
/**
 * @param array<string, string> $p
 * @param int $sec
 * @return array{post: MelAction}|array{dialog: array<string, mixed>, shell: MelAction}|array{stage: string, count: string, share: float, shell_l: string, foot_l: string, foot_tone: string, foot_r: string, data: array<string, string>}
 */
function mel_ts_wait_tick($p, $sec)
{
    $i = intval($p['i']);
    $st = mel_ts_wait_state($p['rid'], $i);
    if (!$st || $p['rid'] !== $st['rid'] || !isset($st['rows'][$i]) || $st['rows'][$i]['hash'] === '')
    {
        mel_log('ts: tick of a list gone');
        return mel_wait_end(mel_error('err_list_expired'));
    }
    // The list of the dialog, not always the one on screen (mel_op_of_screen): the pair of its profiles - the record, the
    // links of the next episodes and the markers of its source, not of the main one (spec v2 §1.9).
    mel_op_use($st['prof'], $st['lp_prof']);
    $r = $st['rows'][$i];
    $lang = mel_st_lang($st);
    $p['n'] = strval(intval($p['n']) + 1);
    list($rg, $j) = mel_ts_get($r['hash']);
    $err = $rg['err'];
    $code = $rg['code'];
    $files = mel_ts_files($j);
    if ($err === '' && $code === 200)
        $p['a'] = '';
    mel_log(sprintf('ts: tick %s, %d s: %s, stat %s, peers %s/%s, seeders %s, %d files', $p['n'], $sec,
        $err !== '' ? $err : "HTTP $code", is_array($j) && isset($j['stat']) ? json_encode($j['stat']) : '-',
        is_array($j) && isset($j['active_peers']) ? json_encode($j['active_peers']) : '-',
        is_array($j) && isset($j['total_peers']) ? json_encode($j['total_peers']) : '-',
        is_array($j) && isset($j['connected_seeders']) ? json_encode($j['connected_seeders']) : '-', count($files)) .
        ($p['b'] !== '' ? sprintf(', preloaded %.0f of %.0f', mel_num(mel_str($j, 'preloaded_bytes')),
        mel_num(mel_str($j, 'preload_size'))) : ''));
    $out = $sec >= MEL_TS_WAIT || intval($p['n']) >= MEL_TS_TICKS;
    if ($files && $p['l'] === '3')
        return mel_wait_end(mel_ts_files_screen($st, $i, $files));
    $play = '';
    if ($files && $p['b'] === '')
    {
        if (intval($p['pos']) > 0 || $out || mel_ts_preload($st, $i, $files, $j) !== '')
            $play = 'the files';
        else
            $p['b'] = $p['n'];
    }
    else if ($files)
        $play = $out ? 'the time out' : mel_ts_buf_done($j, intval($p['n']) - intval($p['b']));
    if ($play !== '')
    {
        if ($p['b'] !== '')
            mel_log("ts: -> the player: $play");
        return mel_wait_end(mel_ts_play($st, $i, $files, intval($p['pos']), $p['f'], $p['l'] === '1', $p['l'] === '2'));
    }
    // The same rules of the wait (401, 404, the time out) as the section: mel_ts_wait_err; 404: TorrServer has it
    // neither in memory nor in its DB (closed).
    $w = mel_ts_wait_err($rg, $out, 'ts_err_gone', $p['a']);
    if ($w[0] !== '')
        return mel_wait_end(mel_ts_fail($lang, $w[0], $w[1], $p['l'] === '1'));
    $v = mel_ts_wait_view($lang, $r['rate'], $j, $p['b'] !== '');
    $v['data'] = $p;
    return $v;
}

// Timer of the waiting dialog of the shell (a start not over the list of releases: a lazy episode over the player,
// "Continue" of play_action; the row of the section has its own, mel_tsl_tick): the params of the tick checked, one
// step of the wait (mel_ts_wait_tick) t s after its open, then its reply as the shell takes it - the end: the dialog
// closed, then the player or the message as its window of the shell; else the timer again with the data of the step,
// the lines redrawn of its fields.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_ts_tick($in)
{
    $p = array();
    foreach (array('rid' => '/^[0-9a-f]{12}$/D', 'i' => '/^[0-9]{1,3}$/D', 'pos' => '/^[0-9]{1,7}$/D',
        'f' => '/^([0-9a-f]{12})?$/D', 'l' => '/^[0123]$/D', 't' => '/^[0-9]{1,12}$/D', 'n' => '/^[0-9]{1,4}$/D',
        'b' => '/^([0-9]{1,4})?$/D', 'a' => '/^(curl 28: [^\x00-\x1f]{0,256})?$/D') as $k => $re)
    {
        if (!isset($in->$k) || !is_string($in->$k) || !preg_match($re, $in->$k))
        {
            mel_log("ts: tick with a bad $k");
            return mel_close_and(mel_error('err_list_expired'));
        }
        $p[$k] = $in->$k;
    }
    $t = $p['t'];
    unset($p['t']);
    $sec = max(0, time() - intval($t));
    $r = mel_ts_wait_tick($p, $sec);
    if (isset($r['post']))
        return mel_close_and($r['post']);
    if (isset($r['shell']))
        return mel_close_and($r['shell']);
    // The step went on: the list and the row are there.
    $st = mel_ts_wait_state($p['rid'], intval($p['i']));
    return mel_shell_wait_again(mel_ts_wait_ctls(mel_st_lang($st), $st['rows'][intval($p['i'])]['label'], $r, $sec,
        mel_input($p['l'] === '1' ? 'next_stop' : 'ts_cancel')), mel_ts_wait_acts(array_merge($r['data'], array('t' => $t))));
}

// The row of a start through TorrServer for its lazy episodes: without the name,
// the size and the length of the file played, of another episode: mel_markers
// would drop the markers past its end.
/**
 * @param MelRow $r
 * @return MelRow
 */
function mel_ts_pack_row($r)
{
    $raw = $r['raw'];
    $bh = mel_arr($raw, 'behaviorHints');
    $sd = mel_arr($raw, 'streamData');
    $pf = mel_arr($sd, 'parsedFile');
    unset($bh['filename'], $bh['videoSize'], $sd['filename'], $sd['duration'], $pf['duration']);
    $sd['parsedFile'] = $pf;
    $raw['behaviorHints'] = $bh;
    $raw['streamData'] = $sd;
    $r['raw'] = $raw;
    return $r;
}

// The list state of a lazy episode from the row and the map of the last start, no
// AIOStreams: of that card and release, an episode of the map. Else null.
/**
 * @param string $key
 * @param int $s
 * @param int $e
 * @param string $hash
 * @return MelState|null
 */
function mel_ts_pack_state($key, $s, $e, $hash)
{
    $p = Mel::$ts_pack;
    $saved = $p && $p['key'] === $key && $p['hash'] === $hash && isset($p['map'][$s][$e]) ? mel_movie_load($key) : null;
    if (!$saved)
        return null;
    $st = mel_list_state($saved['movie'], $s, $e, array($p['row']), $saved['lang'], mel_no_errors());
    $st['pack_only'] = true;
    $st['pack_map'] = $p['map'];
    return $st;
}

// The file of row $i of $st among $files -> array(key of $files or -1, why, the map of a state of
// mel_ts_pack_state or null). That state: the file of its map; else the file of the card's season and
// episode by mel_ts_pick (its number of the meta mel_cin_n), else, for an episode of the tail of another
// title, the file of its pair there (mel_ts_tail_pick: mel_ep_want). $through: the number through the
// seasons when mel_ts_pick chose the file of R2, else 0.
/**
 * @param MelState $st
 * @param int $i
 * @param list<MelTsFile> $files
 * @param int|null $through
 * @param-out int $through
 * @return array{int, string, array<int, array<int, int>>|null}
 */
function mel_ts_file($st, $i, $files, &$through = null)
{
    $through = 0;
    $map = isset($st['pack_map']) ? $st['pack_map'] : null;
    if ($map !== null)
    {
        $k = -1;
        foreach ($files as $n => $f)
        {
            if ($f['id'] === $map[$st['s']][$st['e']])
                $k = $n;
        }
        return array($k, $k >= 0 ? 'the map' : 'no file of the map', $map);
    }
    $tail = mel_tail_pair($st['movie'], $st['s'], $st['e']);
    list($k, $by) = mel_ts_pick($files, $st['rows'][$i], $st['s'], $st['e'], count($st['movie']['seasons']) === 1,
        mel_cin_n($st['movie']['cin'], $st['s'], $st['e']), $st['movie']['seasons'], $tail ? $tail[1] : 0, $through);
    if ($k < 0)
    {
        $through = 0;
        if ($tail)
            list($k, $by) = mel_ts_tail_pick($files, $st['rows'][$i], $tail[1], $tail[2]);
    }
    return array($k, $by, null);
}

// The screen of files of row $i of $st in the files mode (gc_tsf) by the files $files of TorrentStatus: no video file ->
// "The release has no video" (ts_err_no_video); else the pack of the row kept (mel_tsf_card_keep) with pick - the id of
// the file mel_ts_file chose for the episode (the one ENTER plays), -1 none - and the screen of files opened.
/**
 * @param MelState $st
 * @param int $i
 * @param list<MelTsFile> $files
 * @return MelAction
 */
function mel_ts_files_screen($st, $i, $files)
{
    if (!mel_tsl_videos_of($files))
        return mel_ts_fail(mel_st_lang($st), 'ts_err_no_video');
    list($k, $by) = mel_ts_file($st, $i, $files);
    $pick = $k >= 0 ? $files[$k]['id'] : -1;
    mel_log(sprintf('ts: files of %s: file %d (%s), %d files', $st['rows'][$i]['hash'], $pick, $by, count($files)));
    mel_tsf_card_keep($st, $i, $files, $pick);
    return mel_tsf_card_open();
}

// The file of the row among $files (mel_ts_file) -> vod_play (the files of its map as ready
// URLs, mel_ts_map_start), or the dialog "no video" ($lazy: "not in this release"
// of a lazy episode; $miss_list: the list, as mel_ts_open); no file of an episode in a release with a video file:
// the screen of its files (view_ts_files.php), of a lazy episode a button of the dialog to it. A state of
// mel_ts_pack_state: the file and the playlist of its map, the map stays; else
// a new map.
/**
 * @param MelState $st
 * @param int $i
 * @param list<MelTsFile> $files
 * @param int $pos
 * @param string $from
 * @param bool $lazy
 * @param bool $miss_list
 * @return MelAction
 */
function mel_ts_play($st, $i, $files, $pos, $from, $lazy = false, $miss_list = false)
{
    $r = $st['rows'][$i];
    list($k, $by, $map) = mel_ts_file($st, $i, $files, $through);
    if ($k < 0)
    {
        mel_log("ts: {$by}, " . count($files) . ' files');
        // An episode, a video file or more (one too: the user may know it is the episode): the screen of the files of
        // the release (mel_tsf_card_open) in place of the message, a button of it in the dialog of a lazy episode.
        $pack = !$miss_list && $st['e'] > 0 && count(mel_tsl_videos_of($files)) > 0;
        if ($pack)
            mel_tsf_card_keep($st, $i, $files);
        if ($lazy)
            return mel_next_missing($st, $r['hash'], mel_no_errors(), $pack);
        if ($miss_list)
            return mel_open_list(mel_list_cursor($st, $r['hash']));
        return $pack ? mel_tsf_card_open() : mel_ts_fail(mel_st_lang($st), 'ts_err_no_video');
    }
    if ($map === null)
        $map = mel_ts_map_start($st, $r, $files, $k, $through);
    $base = Mel::$settings['ts'];
    list($eps, $others) = mel_ts_map_urls($base, $r['hash'], $files, $map, $st['s'], $st['e']);
    mel_log("ts: file {$files[$k]['id']} of " . count($files) . " ($by): " . mel_cut($files[$k]['path'], 200) .
        ($st['e'] > 0 ? ', other episodes in the pack: ' . (count($eps) ? implode(' ', array_keys($eps)) : 'none') : ''));
    if ($others)
        mel_log('ts: other seasons in the pack: ' . implode(' ', array_keys($others)));
    $a = mel_play($st, $r, $pos, array('url' => mel_ts_url($base, $r['hash'], $files[$k]), 'eps' => $eps, 'others' => $others,
        'file' => $files[$k]['path']));
    mel_play_playing($a, $from, $st, $i, false);
    return $a;
}

// The prologue of gc_ts and gc_tsf (MENU of row i of a live list): the list of the request is live, its row i has an
// infoHash, $scr - the screen of the list for the start. array($st, $i, $scr, $err): $err is the action to return (the
// list gone or outdated), null - all is well; $tag names the handler in the log lines ("menu", "files menu").
/**
 * @param stdClass $in
 * @param string $tag
 * @return array{MelState|null, int, MelOvlScreen|null, MelAction|null}
 */
function mel_ts_row_in($in, $tag)
{
    $st = Mel::$state;
    $i = isset($in->i) && is_string($in->i) && preg_match('/^[0-9]{1,3}$/D', $in->i) ? intval($in->i) : -1;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log("ts: $tag of no live list");
        return array($st, $i, null, mel_list_gone($in));
    }
    if (!isset($st['rows'][$i]) || $st['rows'][$i]['hash'] === '')
    {
        mel_log("ts: $tag of no live row with infoHash");
        return array($st, $i, null, mel_error('err_list_expired'));
    }
    list($scr) = mel_gc_scr_live($st, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    return array($st, $i, $scr, null);
}

// gc_ts (MENU "Watch via TorrServer") of row i of a live list, from the place (mel_place); a row of several releases
// of its file: the one of the most seeders (mel_row_seeded).
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_ts_menu($in)
{
    list($st, $i, $scr, $err) = mel_ts_row_in($in, 'menu');
    if ($err !== null)
        return $err;
    $st['rows'][$i] = mel_row_seeded($st['rows'][$i]);
    return mel_ts_open($st, $i, mel_place($st, mel_row_rel($st['rows'][$i])), $st['rid'], $scr);
}

// gc_tsf (MENU "Release files") of row i of a live list: the row as it is (the release ENTER played, not mel_row_seeded);
// mel_ts_open in the files mode - the files of the release at once or after the wait, then its screen of files with
// the file mel_ts_file chose in focus. No player, no preload.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_ts_files_menu($in)
{
    list($st, $i, $scr, $err) = mel_ts_row_in($in, 'files menu');
    if ($err !== null)
        return $err;
    return mel_ts_open($st, $i, 0, $st['rid'], $scr, '3');
}
