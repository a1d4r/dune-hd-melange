<?php
// Audio tracks from ffprobe of the JacRed of the settings in place of those
// of the rows, the resolution of its video and the trackers of JacRed for rows
// without them; tracks of an old list carried over by infoHash.
// Reads Mel::$settings, Mel::$t0. Functions are global; the require order is
// in main.php.
// Types in the PHPDoc (MelRow and others): phpstan-types.neon of the repository.

// Audio tracks from ffprobe of JacRed (its address in the settings) for
// streams without their own. false: no request, as 0.5.2.
// Tests may define it first.
if (!defined('MEL_JACRED'))
    define('MEL_JACRED', true);
// JacRed timeouts, s: connect, total of one request. No request once
// play_action has run MEL_JR_AFTER s (its limit is 60 s). The JacRed of the
// list are asked one by one until one answers, MEL_JR_BUDGET s for all of
// them: the first gets the whole MEL_JR_TIMEOUT, the next ones what is left
// (at least 1 s), so the worst wait is 2 s over that of a single JacRed.
define('MEL_JR_CONNECT', 2);
define('MEL_JR_TIMEOUT', 6);
define('MEL_JR_BUDGET', 8);
define('MEL_JR_AFTER', 20);
// A bigger JacRed reply is cut off while it loads (a large series without a season is ~1.3 MB).
define('MEL_JR_MAX_BYTES', 4000000);

// ISO 639-2 of ffprobe -> the language name of AIOStreams (as audioTracks
// have it); other codes as they are, '' for none.
/**
 * @param string $code
 * @return string
 */
function mel_jr_lang($code)
{
    static $names = array('rus' => 'Russian', 'eng' => 'English', 'ukr' => 'Ukrainian', 'jpn' => 'Japanese',
        'kor' => 'Korean', 'chi' => 'Chinese', 'zho' => 'Chinese', 'fre' => 'French', 'fra' => 'French',
        'ger' => 'German', 'deu' => 'German', 'ita' => 'Italian', 'spa' => 'Spanish', 'por' => 'Portuguese',
        'pol' => 'Polish', 'cze' => 'Czech', 'ces' => 'Czech', 'tur' => 'Turkish', 'ara' => 'Arabic',
        'hin' => 'Hindi', 'heb' => 'Hebrew', 'tha' => 'Thai', 'vie' => 'Vietnamese', 'swe' => 'Swedish',
        'nor' => 'Norwegian', 'dan' => 'Danish', 'fin' => 'Finnish', 'dut' => 'Dutch', 'nld' => 'Dutch',
        'hun' => 'Hungarian', 'rum' => 'Romanian', 'ron' => 'Romanian', 'bul' => 'Bulgarian',
        'srp' => 'Serbian', 'hrv' => 'Croatian', 'slv' => 'Slovenian', 'slo' => 'Slovak', 'slk' => 'Slovak',
        'gre' => 'Greek', 'ell' => 'Greek', 'lit' => 'Lithuanian', 'lav' => 'Latvian', 'est' => 'Estonian',
        'per' => 'Persian', 'fas' => 'Persian', 'ind' => 'Indonesian', 'may' => 'Malay', 'msa' => 'Malay');
    $code = strtolower($code);
    if (isset($names[$code]))
        return $names[$code];
    return preg_match('/^[a-z]{2,3}$/', $code) && $code !== 'und' ? $code : '';
}

// ffprobe of one file -> array(audio tracks as mel_tracks() makes them,
// subtitle language codes, the resolution of its first video stream that is no
// cover (mel_jr_res), '' for none). JacRed keeps no disposition: a cover is a
// video stream of a picture codec.
/**
 * @param array<mixed> $ff
 * @return array{list<MelTrack>, list<string>, string}
 */
function mel_jr_media($ff)
{
    static $codecs = array('ac3' => 'DD', 'eac3' => 'DD+', 'truehd' => 'TrueHD', 'dts' => 'DTS',
        'aac' => 'AAC', 'flac' => 'FLAC', 'opus' => 'OPUS', 'mp3' => 'MP3');
    static $chs = array(1 => '1.0', 2 => '2.0', 6 => '5.1', 8 => '7.1');
    static $pics = array('mjpeg' => true, 'png' => true, 'bmp' => true, 'gif' => true, 'webp' => true);
    $audio = array();
    $subs = array();
    $res = '';
    foreach ($ff as $x)
    {
        $type = mel_str($x, 'codec_type');
        $tags = mel_arr($x, 'tags');
        $dis = mel_arr($x, 'disposition');
        if ($type === 'video' && $res === '' && !isset($pics[strtolower(mel_str($x, 'codec_name'))]) &&
            empty($dis['attached_pic']))
            $res = mel_jr_res(mel_num(mel_str($x, 'width')), mel_num(mel_str($x, 'height')));
        $lang = mel_jr_lang(mel_str($tags, 'language'));
        if ($type === 'subtitle' && $lang !== '' && count($subs) < 30)
            $subs[mel_lang_code($lang)] = mel_lang_code($lang);
        if ($type !== 'audio')
            continue;
        $title = mel_str($tags, 'title');
        $codec = strtolower(mel_str($x, 'codec_name'));
        $tag = isset($codecs[$codec]) ? $codecs[$codec] : (strpos($codec, 'pcm_') === 0 ? 'PCM' : '');
        // Atmos and DTS-HD MA are not in ffprobe: Atmos only by the title, MA
        // by the bit rate (the DTS core is at most 1.5 Mbit/s) or the title.
        if (($tag === 'TrueHD' || $tag === 'DD+') && preg_match('/atmos(?!\p{L})|\bJOC\b/iu', $title))
            $tag .= ' Atmos';
        if ($tag === 'DTS' && preg_match('/DTS[:\-]X(?![\p{L}\p{N}])/i', $title))
            $tag = 'DTS:X';
        if ($tag === 'DTS' && (max(mel_num(mel_str($tags, 'BPS')), mel_num(mel_str($x, 'bit_rate'))) > 1.6e6 ||
            preg_match('/DTS-?HD\s*MA|Master\s*Audio/i', $title)))
            $tag = 'DTS-HD MA';
        $ch = intval(mel_str($x, 'channels'));
        $audio[] = array('lang' => $lang, 'tag' => $tag, 'codec' => $codec,
            'channels' => isset($chs[$ch]) ? $chs[$ch] : '', 'title' => mel_jr_title($title));
    }
    return array(mel_tracks(array('audioTracks' => $audio)), array_values(array_filter($subs, 'strlen')), $res);
}

// The frame $w x $h of a video stream -> its resolution as AIOStreams makes it of a probe (normaliseResolution of
// utils/media-info.ts): the nearest of the heights by the height, of the widths by the width, the bigger of the two
// ("1080p" of 1920x800); '' for none. The ids of mel_badges take it as parsedFile.resolution.
/**
 * @param float $w
 * @param float $h
 * @return string
 */
function mel_jr_res($w, $h)
{
    static $hs = array(2160, 1440, 1080, 720, 576, 480, 360, 240, 144);
    static $ws = array(3840, 2560, 1920, 1280, 1024, 854, 640, 426, 256);
    $best = 0;
    foreach (array(array(round($h), $hs), array(round($w), $ws)) as $p)
    {
        if ($p[0] <= 0 || $p[0] > 100000)
            continue;
        $k = 0;
        foreach ($p[1] as $i => $l)
        {
            if (abs($l - $p[0]) < abs($p[1][$k] - $p[0]))
                $k = $i;
        }
        $best = max($best, $hs[$k]);
    }
    return $best > 0 ? $best . 'p' : '';
}

// The audio badge of tracks (mel_badges, of their codecs as audioTags): the best codec of the release, as of a row
// of AIOStreams; array() for none (MP2: no rule).
/**
 * @param list<MelTrack> $tracks
 * @return list<string>
 */
function mel_jr_audio_badge($tracks)
{
    $tags = array();
    foreach ($tracks as $t)
    {
        $c = $t['codec'];
        if (substr($c, -6) === ' Atmos')
        {
            $tags[] = 'Atmos';
            $c = substr($c, 0, -6);
        }
        $tags[] = $c;
    }
    $b = mel_badges(array('audioTags' => $tags));
    return $b['audio'];
}

// The trackers of a result of JacRed ("rutracker, kinozal" of one merged), each once ignoring case, added to $have.
/**
 * @param list<string> $have
 * @param mixed $s
 * @return list<string>
 */
function mel_jr_trackers($have, $s)
{
    $seen = array();
    foreach ($have as $t)
        $seen[mb_strtolower($t, 'UTF-8')] = true;
    // Up to the 9th comma only: a reply of 4 MB may have a Tracker of megabytes.
    $parts = explode(',', is_string($s) ? $s : '', 9);
    foreach (array_slice($parts, 0, 8) as $t)
    {
        $t = mel_cut(mel_one_line($t), 60);
        $key = mb_strtolower($t, 'UTF-8');
        if ($t === '' || isset($seen[$key]) || count($have) >= 8)
            continue;
        $seen[$key] = true;
        $have[] = $t;
    }
    return $have;
}

// Audio of the card from tracks of JacRed: codecs from the best down, then
// channel layouts from the most, as mel_audio_text ("DD+ · DD · 7.1 / 5.1").
/**
 * @param list<MelTrack> $tracks
 * @return string
 */
function mel_jr_audio_text($tracks)
{
    static $rank = array('TrueHD Atmos' => 1, 'DTS:X' => 2, 'DTS-HD MA' => 3, 'TrueHD' => 4, 'DD+ Atmos' => 5,
        'DTS' => 6, 'DD+' => 7, 'DD' => 8);
    $codecs = array();
    $ch = array();
    foreach ($tracks as $i => $t)
    {
        // Rank first, then file order (ksort, not an unstable sort).
        if ($t['codec'] !== '' && !in_array($t['codec'], $codecs, true))
            $codecs[sprintf('%d%03d', isset($rank[$t['codec']]) ? $rank[$t['codec']] : 9, $i)] = $t['codec'];
        if ($t['ch'] !== '')
            $ch[$t['ch']] = $t['ch'];
    }
    ksort($codecs);
    rsort($ch);
    $codecs = array_values($codecs);
    if ($ch)
        $codecs[] = implode(' / ', $ch);
    return mel_cut(implode(' · ', $codecs), MEL_TEXT_MAX);
}

// One card search in JacRed $conf (mel_jacred_list) -> its Results with
// timing in ['dec'], or null when it did not answer with them.
/**
 * @param MelJacred $conf
 * @param string $path
 * @param int $connect
 * @param int $total
 * @return array{Results: array<mixed>, dec: float}|null
 */
function mel_jacred_ask($conf, $path, $connect, $total)
{
    $url = $conf['base'] . ($conf['key_url'] !== '' ? $path . 'apikey=' . $conf['key_url'] : rtrim($path, '&'));
    $t = microtime(true);
    $err = '';
    list($code, $body) = mel_http_get($url, $err, $connect, $total, MEL_JR_MAX_BYTES);
    // The key stays out of the log; the own JacRed is "<jacred>" there (mel_mask).
    mel_log(sprintf('jacred: request %s%s: %s, %d bytes, %.0f ms', $conf['base'], rtrim($path, '&'),
        $err !== '' ? $err : "HTTP $code", strlen($body), (microtime(true) - $t) * 1000));
    if ($err === MEL_HTTP_TOO_BIG)
    {
        mel_log('jacred: reply over ' . MEL_JR_MAX_BYTES . ' bytes, not decoded');
        return null;
    }
    if ($err !== '' || $code !== 200)
        return null;
    $t = microtime(true);
    $j = json_decode($body, true);
    $dec = (microtime(true) - $t) * 1000;
    unset($body);
    if (!is_array($j) || !isset($j['Results']) || !is_array($j['Results']))
    {
        mel_log(sprintf('jacred: bad reply, json_decode %.0f ms', $dec));
        return null;
    }
    return array('Results' => $j['Results'], 'dec' => $dec);
}

// Rows get the audio tracks of the same release (infoHash) from ffprobe of a
// JacRed of the settings and its subtitle languages (mel_fill_tracks: in place
// of their own too), the resolution of its video when they have none, the
// trackers of JacRed when they have none: one card search, after the AIOStreams reply,
// in the chosen JacRed, else MEL_JACRED_DEFAULT (mel_jacred_list), by season $s of a series; an
// episode $e of an anime numbered on with a number of its own (mel_cin_n) by none: its packs of the
// numbers ("1-990 серии") have no season of Cinemeta, JacRed would leave them out; an episode of the tail of
// another title (tail of mel_movie: Bleach S17) by none too - its releases name the parts of that title ("04x01"),
// not S17. Any failure leaves the rows as they are. Mel::$t0: start of the operation.
/**
 * @param list<MelRow> $rows
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return list<MelRow>
 */
function mel_jacred($rows, $mv, $s, $e)
{
    // The infoHashes of every release of a row (mel_row_hashes).
    $need = array();
    foreach ($rows as $r)
    {
        foreach (mel_row_hashes($r) as $h)
            $need[$h] = true;
    }
    if (!$need)
        return $rows;
    if (microtime(true) - Mel::$t0 > MEL_JR_AFTER)
    {
        mel_log(sprintf('jacred: skipped, the operation took %.1f s', microtime(true) - Mel::$t0));
        return $rows;
    }
    $list = Mel::$settings['jrs'];
    if (!$list)
    {
        mel_log('jacred: no address in the settings, skipped');
        return $rows;
    }
    // Numbered on or of the tail: a number of its own (mel_ep_want).
    list(, , $own) = mel_ep_want($mv, $s, $e);
    $q = array('title' => $mv['title'], 'title_original' => $mv['native'],
        'year' => preg_match('/^[0-9]{4}$/', $mv['year']) ? $mv['year'] : '', 'is_serial' => $mv['series'] ? '2' : '1',
        'season' => $mv['series'] && $own === 0 ? strval($s) : '');
    $path = '/api/v2.0/indexers/all/results?';
    foreach ($q as $k => $v)
    {
        if ($v !== '')
            $path .= "$k=" . rawurlencode($v) . '&';
    }
    $end = microtime(true) + MEL_JR_BUDGET;
    $mem = memory_get_usage();
    $j = null;
    foreach ($list as $i => $conf)
    {
        $left = (int) floor($end - microtime(true));
        if ($left < 1)
        {
            mel_log('jacred: out of time, ' . (count($list) - $i) . ' not asked');
            break;
        }
        $j = mel_jacred_ask($conf, $path, min(MEL_JR_CONNECT, $left), min(MEL_JR_TIMEOUT, $left));
        if ($j)
            break;
    }
    if (!$j)
        return $rows;
    $dec = $j['dec'];
    $t = microtime(true);
    $n = count($j['Results']);
    // infoHash => what JacRed tells of the release (mel_fill_tracks); $probed: those of an ffprobe.
    $media = array();
    $probed = array();
    foreach ($j['Results'] as $x)
    {
        // rutracker gives the hash in upper case.
        if (!is_array($x) || !isset($x['MagnetUri']) || !is_string($x['MagnetUri']) ||
            !preg_match('/btih:([0-9a-fA-F]{40})(?![0-9a-zA-Z])/', $x['MagnetUri'], $m) ||
            !isset($need[$h = strtolower($m[1])]))
            continue;
        if (!isset($media[$h]))
            $media[$h] = array('tracks' => array(), 'subs' => array(), 'res' => '', 'trackers' => array(),
                'tracks_jr' => true);
        // The trackers of every result of the release.
        if (isset($x['Tracker']))
            $media[$h]['trackers'] = mel_jr_trackers($media[$h]['trackers'], $x['Tracker']);
        if (isset($x['ffprobe']) && is_array($x['ffprobe']) && !isset($probed[$h]))
        {
            $jm = mel_jr_media($x['ffprobe']);
            $media[$h]['tracks'] = $jm[0];
            $media[$h]['subs'] = $jm[1];
            $media[$h]['res'] = $jm[2];
            $probed[$h] = true;
        }
    }
    $peak = memory_get_peak_usage();
    unset($j);
    $filled = mel_fill_tracks($rows, $media);
    $got = $swap = $gres = $gtrk = 0;
    foreach ($filled as $i => $r)
    {
        $o = $rows[$i];
        $got += $r['tracks'] && !$o['tracks'] ? 1 : 0;
        $swap += $o['tracks'] && $r['tracks'] !== $o['tracks'] ? 1 : 0;
        $gres += $r['resolution'] !== $o['resolution'] || $r['badges']['res'] !== $o['badges']['res'] ? 1 : 0;
        $gtrk += $r['trackers'] !== $o['trackers'] ? 1 : 0;
    }
    $rows = $filled;
    mel_log(sprintf('jacred: json_decode %.0f ms, %d results, %d of %d releases found, %d rows got tracks, ' .
        '%d replaced theirs, %d got the resolution, %d the trackers, match %.1f ms, memory %.1f MB before, peak %.1f MB',
        $dec, $n, count($probed), count($need), $got, $swap, $gres, $gtrk, (microtime(true) - $t) * 1000,
        $mem / 1048576, $peak / 1048576));
    return $rows;
}

// Rows get what an old row with the same hash has (mel_fill_tracks; JacRed of
// the season: a release has the same tracks, resolution and trackers in every
// episode): the first old row of the hash with tracks, else the first of it - by every infoHash of the row
// (mel_row_hashes), the trackers of that release only (mel_rel_trackers). Those of JacRed (tracks_jr) take the place of
// the own tracks too, as mel_jacred.
/**
 * @param list<MelRow> $rows
 * @param list<MelRow> $old
 * @return list<MelRow>
 */
function mel_carry_tracks($rows, $old)
{
    $by = array();
    foreach ($old as $r)
    {
        foreach (mel_row_hashes($r) as $h)
        {
            if (isset($by[$h]) && ($by[$h]['tracks'] || !$r['tracks']))
                continue;
            $by[$h] = array('tracks' => $r['tracks'], 'subs' => $r['tracks'] ? $r['subs'] : array(),
                'res' => $r['resolution'], 'trackers' => mel_rel_trackers($r, $h), 'tracks_jr' => !empty($r['tracks_jr']));
        }
    }
    return mel_fill_tracks($rows, $by);
}

// The trackers of the release of infoHash $h of row $r: of a row of several releases those of its snapshot
// (mel_twin_row, JacRed added by mel_fill_tracks), else those of the row.
/**
 * @param MelRow $r
 * @param string $h
 * @return list<string>
 */
function mel_rel_trackers($r, $h)
{
    foreach (isset($r['releases']) ? $r['releases'] : array() as $x)
    {
        if ($x['hash'] === $h)
            return $x['trackers'];
    }
    return $r['trackers'];
}

// Tracks of JacRed (tracks_jr) of $m (MelTracks) that tell a language or a title (mel_jr_tracks_tell): they take the
// place of other tracks (mel_fill_tracks, mel_fill_of).
/**
 * @param MelTracks $m
 * @return bool
 */
function mel_jr_tells($m)
{
    return !empty($m['tracks_jr']) && mel_jr_tracks_tell($m['tracks']);
}

// Tracks $tracks tell something of the audio: a language or a title of one of
// them (an ffprobe of "und" tracks without titles does not).
/**
 * @param list<MelTrack> $tracks
 * @return bool
 */
function mel_jr_tracks_tell($tracks)
{
    foreach ($tracks as $t)
    {
        if ($t['lang'] !== '' || $t['title'] !== '')
            return true;
    }
    return false;
}

// Subtitle languages the names of row $r tell: parsedFile.subtitles, as mel_row reads them, and the subtitle lists of
// its file and folder (mel_voices_subs_langs).
/**
 * @param MelRow $r
 * @return list<string>
 */
function mel_jr_name_subs($r)
{
    $out = array();
    $raw = mel_arr($r, 'raw');
    $sd = mel_arr($raw, 'streamData');
    foreach (mel_arr(mel_arr($sd, 'parsedFile'), 'subtitles') as $l)
    {
        $c = is_string($l) ? mel_lang_code($l) : '';
        if ($c !== '')
            $out[$c] = $c;
    }
    list($ls) = mel_voices_subs_langs(array(mel_st_file($raw), mel_str($sd, 'folderName')));
    return array_values(array_unique(array_merge(array_values($out), $ls)));
}

// Rows get what $by_hash (infoHash => MelTracks: of JacRed, mel_jacred, or of
// an old row, mel_carry_tracks) has of their release. Its audio tracks when
// they have none, or in place of their own when they are of JacRed (tracks_jr)
// and tell a language or a title (mel_jr_tracks_tell); then the languages of
// the tracks (mel_track_langs), confirmed (mel_row_langs), the audio of the
// card if none (mel_jr_audio_text). Tracks of JacRed mark the row tracks_jr
// (the owner 06.12.2026: whole, not matched to the own ones), their subtitles
// in place of those of its own tracks, but for the languages of its names; a
// row of no tracks keeps all its own; other tracks bring their subtitles to a
// row of none, JacRed its own to a row of no subtitles whose tracks it does not
// take. The audio badge of the tracks taken or of
// JacRed, its resolution and its trackers whatever the tracks: each when the
// row has none. A row of several releases of its file: what $by_hash has of any of them (mel_fill_of); the trackers
// of $by_hash to each release of none in its snapshot (releases[x]), the row those of all (mel_twin_trackers).
/**
 * @param list<MelRow> $rows
 * @param array<string, MelTracks> $by_hash
 * @return list<MelRow>
 */
function mel_fill_tracks($rows, $by_hash)
{
    foreach ($rows as $i => $r)
    {
        $m = mel_fill_of($r, $by_hash);
        if (!$m)
            continue;
        $jr = !empty($m['tracks_jr']);
        $took = $m['tracks'] && (!$r['tracks'] || mel_jr_tells($m));
        if ($took)
        {
            $rows[$i]['tracks'] = $m['tracks'];
            $rows[$i]['langs'] = mel_track_langs($m['tracks'], $r['langs']);
            if ($r['audio_full'] === '')
                $rows[$i]['audio_full'] = mel_jr_audio_text($m['tracks']);
            if ($jr)
            {
                $rows[$i]['subs'] = array_slice(array_values(array_unique(array_merge($m['subs'],
                    $r['tracks'] ? mel_jr_name_subs($r) : $r['subs']))), 0, 30);
                $rows[$i]['tracks_jr'] = true;
            }
            else if (!$r['subs'])
                $rows[$i]['subs'] = $m['subs'];
            // Tracks of a language confirm the voices anew: the original of the title counts only without them.
            if (mel_track_langs($m['tracks'], array()))
                $rows[$i]['voice_langs'] = mel_row_langs($rows[$i], '');
        }
        else if ((!$r['tracks'] || $jr) && !$r['subs'])
            $rows[$i]['subs'] = $m['subs'];
        if (!$r['badges']['audio'] && $m['tracks'] && ($took || $jr))
            $rows[$i]['badges']['audio'] = mel_jr_audio_badge($m['tracks']);
        // The resolution of the release (no badge of the row's own).
        if ($r['badges']['res'] === '' && $m['res'] !== '')
        {
            $b = mel_badges(array(), $m['res']);
            $rows[$i]['resolution'] = $m['res'];
            $rows[$i]['badges']['res'] = $b['res'];
        }
        // Its trackers (an add-on that names no tracker: its name stood there).
        if (isset($r['releases']))
        {
            $rels = array();
            foreach ($r['releases'] as $x)
            {
                if (!$x['trackers'] && isset($by_hash[$x['hash']]))
                    $x['trackers'] = $by_hash[$x['hash']]['trackers'];
                $rels[] = $x;
            }
            $rows[$i]['releases'] = $rels;
            $rows[$i]['trackers'] = mel_twin_trackers($rows[$i]);
        }
        else if (!$r['trackers'] && $m['trackers'])
            $rows[$i]['trackers'] = $m['trackers'];
    }
    return $rows;
}

// What $by_hash (mel_fill_tracks) has of the release of row $r, null none. A row of several releases of its file
// (mel_twin_row): of the first of them $by_hash has (the one on top first, mel_row_hashes), the tracks with their
// subtitles of the first with tracks - of JacRed that tell a language or a title (mel_jr_tells) before others -,
// the resolution of the first with one.
/**
 * @param MelRow $r
 * @param array<string, MelTracks> $by_hash
 * @return MelTracks|null
 */
function mel_fill_of($r, $by_hash)
{
    $m = null;
    foreach (mel_row_hashes($r) as $h)
    {
        if (!isset($by_hash[$h]))
            continue;
        $x = $by_hash[$h];
        if (!$m)
        {
            $m = $x;
            continue;
        }
        if ($x['tracks'] && (!$m['tracks'] || (mel_jr_tells($x) && !mel_jr_tells($m))))
        {
            $m['tracks'] = $x['tracks'];
            $m['subs'] = $x['subs'];
            $m['tracks_jr'] = $x['tracks_jr'];
        }
        if ($m['res'] === '')
            $m['res'] = $x['res'];
    }
    return $m;
}
