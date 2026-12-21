<?php
// Markers of an episode (0.46.0): the player's "Skip intro" (intro, recap)
// and "Next episode" with a countdown (closing credits; dropped by the player
// on the last item of the playlist). Timecodes: GET /api/v1/segments of the
// AIOStreams server of the streams (Melange's fork; other servers have no
// such route: 404, no markers, and no more asking: Mel::$seg_no_route). mel_play (playback.php) asks for the episode
// that starts; a file of no known length is read first: the server's timecodes
// are of the file only with its duration, else 10-20 s late on some releases.
// Reads Mel::$settings; the time left of the operation: mel_op_total
// (playback.php). Functions are global; the require order is in main.php.
// Types in the PHPDoc: phpstan-types.neon of the repository.

// Seconds: the server of the streams has just answered, so the connection
// is quick; a reply from its cache takes a fraction of a second. A slower
// one leaves this episode without markers rather than delay the video.
define('MEL_SEG_CONNECT', 2);
define('MEL_SEG_TOTAL', 3);
// A reply this big is not a list of three segments.
define('MEL_SEG_MAX_BYTES', 65536);
// A marker ending this far past the end of the file is of another release
// (the same rule as the server's); a closer one is cut at the end.
define('MEL_SEG_SLACK', 20);
// A longer file is taken for an unknown length: the server refuses such a
// duration (400) and would give no markers at all.
define('MEL_SEG_DUR_MAX', 86400);
// The length of the file unknown: credits starting earlier, s, are garbage
// (an episode is 20 min or more, its credits near the end). A false one
// would switch to the next episode in the middle of this one.
define('MEL_SEG_OUTRO_MIN', 600);
// Credits not matched to the file by the server (matchesFile not true: a
// source that does not know the length, IntroDB) ending more than this many
// seconds before the end of a file of known length are of a shorter release:
// "Next episode" would count down and switch over the end of this one.
define('MEL_SEG_OUTRO_TAIL', 60);
// The head of the file for its length: seconds, as the markers, and at most
// this many bytes (mkvmerge puts Info within the first 7 KB).
define('MEL_MKV_CONNECT', 2);
define('MEL_MKV_TOTAL', 3);
define('MEL_MKV_MAX_BYTES', 65536);
// EBML IDs of Matroska, with their length marks.
define('MEL_MKV_ID_EBML', "\x1A\x45\xDF\xA3");
define('MEL_MKV_ID_SEGMENT', "\x18\x53\x80\x67");
define('MEL_MKV_ID_INFO', "\x15\x49\xA9\x66");
define('MEL_MKV_ID_CLUSTER', "\x1F\x43\xB6\x75");
define('MEL_MKV_ID_SCALE', "\x2A\xD7\xB1");
define('MEL_MKV_ID_DURATION', "\x44\x89");

// Manifest base $base -> the root of its AIOStreams server (what is before
// /stremio/), '' when the address has no /stremio/.
/**
 * @param string $base
 * @return string
 */
function mel_seg_root($base)
{
    return preg_match('~^(https?://[^/]+(?:/[^/]+)*?)/stremio/~', $base, $m) ? $m[1] : '';
}

// Body of /api/v1/segments, duration of the file $dur (s, 0: unknown) ->
// markers for PluginVodSeriesInfo::markers (recap, intro, closing credits),
// or null when the body is not the reply of the route. Whole seconds: from
// rounded up, to down (a button never covers the episode); 0 <= from < to; a
// type of no marker is skipped. Then the plausible ones only, the others to
// $drop ("outro 10-60 (before half)"): a type of more than one is dropped
// whole; intro and recap end by the half of a known length; the credits
// start after the end of the intro and the recap kept, from the half of a
// known length, from MEL_SEG_OUTRO_MIN s of an unknown one. A segment not
// matched to the file by the server (matchesFile not true) is dropped first:
// with $exact ("Только точные" of the settings) any one, else the credits of
// it ending more than MEL_SEG_OUTRO_TAIL s before the end of a known length.
/**
 * @param string $body
 * @param float $dur
 * @param list<string> $drop
 * @param bool $exact
 * @return list<array<string, int|string>>|null
 */
function mel_seg_markers($body, $dur, &$drop, $exact = false)
{
    $drop = array();
    $j = json_decode($body, true);
    if (!is_array($j) || !isset($j['success']) || $j['success'] !== true || !isset($j['data']['segments']) ||
        !is_array($j['data']['segments']))
        return null;
    $types = array('recap' => STREAM_MARKER_RECAP, 'intro' => STREAM_MARKER_INTRO,
        'outro' => STREAM_MARKER_CLOSING_CREDITS);
    $by = array();
    foreach ($j['data']['segments'] as $sg)
    {
        if (!is_array($sg) || !isset($sg['type'], $sg['start'], $sg['end']) || !is_string($sg['type']) ||
            !isset($types[$sg['type']]) || !(is_int($sg['start']) || is_float($sg['start'])) ||
            !(is_int($sg['end']) || is_float($sg['end'])) || $sg['start'] < 0 || $sg['start'] >= $sg['end'] ||
            $sg['end'] > 1e6)
            continue;
        $to = $sg['end'];
        if ($dur > 0)
        {
            if ($to > $dur + MEL_SEG_SLACK)
                continue;
            $to = min($to, $dur);
        }
        $from = (int) ceil($sg['start']);
        $to = (int) floor($to);
        if ($from >= $to)
            continue;
        $matched = isset($sg['matchesFile']) && $sg['matchesFile'] === true;
        $tail = $dur - $sg['end'];
        if (!$matched && $exact)
            $drop[] = "{$sg['type']} $from-$to (not matched)";
        else if (!$matched && $sg['type'] === 'outro' && $dur > 0 && $tail > MEL_SEG_OUTRO_TAIL)
            $drop[] = sprintf('outro %d-%d (%d s before the end, not matched)', $from, $to, ceil($tail));
        else
            $by[$sg['type']][] = array($from, $to);
    }
    $out = array();
    // The end of the intro and the recap kept.
    $after = 0;
    foreach ($types as $t => $type)
    {
        if (!isset($by[$t]))
            continue;
        list($from, $to) = $by[$t][0];
        $why = '';
        if (count($by[$t]) > 1)
            $why = count($by[$t]) . " of $t";
        else if ($t !== 'outro')
            $why = $dur > 0 && $to > $dur / 2 ? 'after half' : '';
        else if ($from < $after)
            $why = 'before the end of intro/recap';
        else if ($dur > 0)
            $why = $from < $dur / 2 ? 'before half' : '';
        else if ($from < MEL_SEG_OUTRO_MIN)
            $why = 'before ' . MEL_SEG_OUTRO_MIN . ' s';
        if ($why !== '')
        {
            foreach ($by[$t] as $m)
                $drop[] = "$t {$m[0]}-{$m[1]} ($why)";
            continue;
        }
        if ($t !== 'outro')
            $after = max($after, $to);
        $out[] = array(StreamMarker::type => $type, StreamMarker::from => $from, StreamMarker::to => $to);
    }
    return $out;
}

// The header of the EBML element at $p of $b, up to $end -> array(its ID as
// bytes with the length mark, its size or -1.0 unknown), $p moved to its data;
// null when broken or cut, $p as it was. The size is a float: 8 bytes do not
// fit the int of the 32-bit PHP of the Dune, a huge one just fails "past the
// buffer". Moves $p at least 2 bytes: a walk always ends.
/**
 * @param string $b
 * @param int $p
 * @param int $end
 * @return array{string, float}|null
 */
function mel_mkv_el($b, &$p, $end)
{
    if ($p >= $end)
        return null;
    $c = ord($b[$p]);
    $l = $c >= 0x80 ? 1 : ($c >= 0x40 ? 2 : ($c >= 0x20 ? 3 : ($c >= 0x10 ? 4 : 0)));
    if ($l === 0 || $p + $l >= $end)
        return null;
    $id = substr($b, $p, $l);
    $q = $p + $l;
    $c = ord($b[$q]);
    $l = 1;
    $bit = 0x80;
    while ($bit > 0 && !($c & $bit))
    {
        $l++;
        $bit >>= 1;
    }
    if ($bit === 0 || $q + $l > $end)
        return null;
    $size = (float) ($c & ($bit - 1));
    $all = ($c & ($bit - 1)) === $bit - 1;
    for ($i = 1; $i < $l; $i++)
    {
        $c = ord($b[$q + $i]);
        $size = $size * 256 + $c;
        $all = $all && $c === 255;
    }
    $p = $q + $l;
    return array($id, $all ? -1.0 : $size);
}

// Info of a Matroska file (its data) -> seconds, 0.0 without a finite
// Duration in 1..MEL_SEG_DUR_MAX.
/**
 * @param string $b
 * @return float
 */
function mel_mkv_info($b)
{
    $n = strlen($b);
    $p = 0;
    $scale = 1000000.0;
    $dur = 0.0;
    while (($el = mel_mkv_el($b, $p, $n)) !== null)
    {
        if ($el[1] < 0 || $p + $el[1] > $n)
            return 0.0;
        $size = (int) $el[1];
        if ($el[0] === MEL_MKV_ID_SCALE)
        {
            // TimestampScale, an unsigned of 1..8 bytes.
            if ($size < 1 || $size > 8)
                return 0.0;
            $scale = 0.0;
            for ($i = 0; $i < $size; $i++)
                $scale = $scale * 256 + ord($b[$p + $i]);
        }
        else if ($el[0] === MEL_MKV_ID_DURATION)
        {
            if ($size !== 4 && $size !== 8)
                return 0.0;
            // Big-endian; unpack of PHP 5.3 has the order of the machine only.
            $raw = substr($b, $p, $size);
            $u = unpack($size === 4 ? 'f' : 'd', pack('d', 1.0) === "\x3F\xF0\0\0\0\0\0\0" ? $raw : strrev($raw));
            if ($u)
                $dur = $u[1];
        }
        $p += $size;
    }
    $sec = $dur * $scale / 1e9;
    // is_finite first: PHP 5.3 may take a comparison with NaN for true.
    return is_finite($sec) && $sec >= 1 && $sec <= MEL_SEG_DUR_MAX ? $sec : 0.0;
}

// The first bytes $b of a file -> its length from the Info of a Matroska file,
// s; 0.0 when it is not there, $why says what is missing. A plain walk of the
// top level of the Segment up to Info: a Cluster, the end of the buffer or an
// element past it end it.
/**
 * @param string $b
 * @param string|null $why
 * @param-out string $why
 * @return float
 */
function mel_mkv_duration($b, &$why = null)
{
    $why = 'not MKV';
    $n = strlen($b);
    $p = 0;
    $el = mel_mkv_el($b, $p, $n);
    if ($el === null || $el[0] !== MEL_MKV_ID_EBML || $el[1] < 0 || $p + $el[1] > $n)
        return 0.0;
    $p += (int) $el[1];
    $el = mel_mkv_el($b, $p, $n);
    if ($el === null || $el[0] !== MEL_MKV_ID_SEGMENT)
        return 0.0;
    $why = 'no Info';
    // Its size may be unknown, and it is usually past the buffer.
    $end = $el[1] < 0 ? $n : (int) min($n, $p + $el[1]);
    while (($el = mel_mkv_el($b, $p, $end)) !== null && $el[0] !== MEL_MKV_ID_CLUSTER && $el[1] >= 0 && $p + $el[1] <= $end)
    {
        if ($el[0] === MEL_MKV_ID_INFO)
        {
            $why = 'no Duration';
            return mel_mkv_info((string) substr($b, $p, (int) $el[1]));
        }
        $p += (int) $el[1];
    }
    return 0.0;
}

// The length of the file at stream URL $url (Basic auth $auth, '' none) from
// its first bytes, also those of a transfer ended by an error, $ep for the log
// -> s, 0.0 when it did not work: the video matters more than the length, no
// dialog. Never the URL in the log: its tokens.
/**
 * @param string $url
 * @param string $ep
 * @param string $auth
 * @return float
 */
function mel_mkv_read($url, $ep, $auth)
{
    $total = mel_op_total(MEL_MKV_TOTAL, 1, "mkv length: $ep");
    if ($total === 0)
        return 0.0;
    $t = microtime(true);
    $err = '';
    list($code, $b) = mel_http_range($url, MEL_MKV_MAX_BYTES, $err, min(MEL_MKV_CONNECT, $total), $total, $auth);
    $t = microtime(true) - $t;
    $why = "HTTP $code";
    $sec = $code === 200 || $code === 206 ? mel_mkv_duration($b, $why) : 0.0;
    if ($err !== '')
        $why = mel_cut(mel_mask($err), 120);
    if ($sec > 0)
        mel_log(sprintf('mkv length: %s, %.1f s, %.2f s', $ep, $sec, $t));
    else
        mel_log(sprintf('mkv length: %s: none (%s), %.2f s', $ep, $why, $t));
    return $sec;
}

// The file name $file says a container the head of the file is not read for:
// a known video extension other than Matroska (.mkv, .webm). A name without
// one ('' too, a folder or a release) stays read as before.
/**
 * @param string $file
 * @return bool
 */
function mel_seg_not_mkv($file)
{
    return $file !== '' && preg_match('/\.(?!mkv$|webm$)(?:' . MEL_VIDEO_EXT . ')$/iD', $file) === 1;
}

// Markers of episode $s/$e of IMDb id $imdb, the file $dur s long (0:
// unknown, then not sent) from the server of the streams -> the list (with
// markers_exact of the settings only those matched to the file), array()
// on any failure (logged), or with the markers of the settings off, a server
// known to have no route or markers_exact with no length: no request at all. A length not in 1..MEL_SEG_DUR_MAX
// and a stream URL $stream ('': none to read; $auth: its Basic auth): the length
// comes from its head (mel_mkv_read), unless the known file name $file ('': unknown)
// is of another container (mel_seg_not_mkv): then no read and no length.
/**
 * @param string $imdb
 * @param int $s
 * @param int $e
 * @param float $dur
 * @param string $stream
 * @param string $auth
 * @param string $file
 * @return list<array<string, int|string>>
 */
function mel_markers($imdb, $s, $e, $dur, $stream, $auth, $file = '')
{
    $ep = sprintf('S%02dE%02d', $s, $e);
    if (!Mel::$settings['markers'])
    {
        mel_log("markers: $ep: off in the settings");
        return array();
    }
    // A firmware PHP API without markers (older models): nothing to ask for.
    if (!class_exists('StreamMarker') || !defined('PluginVodSeriesInfo::markers'))
        return array();
    $root = mel_seg_root(Mel::$settings['base']);
    if ($root === '' || $root === Mel::$seg_no_route || !preg_match('/^tt[0-9]{1,10}$/D', $imdb))
        return array();
    if (!($dur >= 1 && $dur <= MEL_SEG_DUR_MAX))
        $dur = $stream !== '' && !mel_seg_not_mkv($file) ? mel_mkv_read($stream, $ep, $auth) : 0.0;
    // The server matches a segment to the file only by the duration sent: with
    // markers_exact and no length every one would be dropped, not worth the wait.
    if (Mel::$settings['markers_exact'] && !($dur > 0))
    {
        mel_log("markers: $ep, duration unknown: exact only, not asked");
        return array();
    }
    $total = mel_op_total(MEL_SEG_TOTAL, 1, "markers: $ep");
    if ($total === 0)
        return array();
    $sec = (int) round($dur);
    $url = "$root/api/v1/segments?idType=imdbId&idValue=$imdb&season=$s&episode=$e" . ($sec > 0 ? "&duration=$sec" : '');
    $t = microtime(true);
    $err = '';
    list($code, $body) = mel_http_get($url, $err, min(MEL_SEG_CONNECT, $total), $total, MEL_SEG_MAX_BYTES);
    $t = microtime(true) - $t;
    $drop = array();
    $mk = $err === '' && $code === 200 ? mel_seg_markers($body, $dur, $drop, Mel::$settings['markers_exact']) : null;
    $what = array();
    foreach ($mk ? $mk : array() as $m)
        $what[] = $m[StreamMarker::type] . ' ' . $m[StreamMarker::from] . '-' . $m[StreamMarker::to];
    if ($drop)
        $what[] = 'dropped ' . implode(', ', $drop);
    mel_log(sprintf('markers: %s, duration %s: %s, %s, %.2f s', $ep, $sec > 0 ? "$sec s" : 'unknown',
        $err !== '' ? $err : "HTTP $code", $mk === null ? 'none' : ($what ? implode(', ', $what) : 'no segments'), $t));
    if ($err === '' && $code === 404)
    {
        Mel::$seg_no_route = $root;
        mel_log('markers: no route on this server, not asked again');
    }
    return $mk ? $mk : array();
}
