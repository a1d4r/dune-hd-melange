<?php
// The replies of the balancers of Lampac and the poll of them ("Онлайн", the client:
// lampac.php): a reply -> what it plays (mel_lp_parse, mel_lp_movie), the replies of
// the sources in their order (mel_lp_replies), the poll of a search window tick by
// tick (mel_lp_poll*), their rows shared among the sources (mel_lp_rows_share), the
// reasons of no answer in time (mel_lp_timed_out) and in the log (mel_lp_why_log).
// No firmware API, no screens: the plugin and the settings page call it. Needs
// lampac.php (its constants, requests mel_lp_ask/mel_lp_ask_many and helpers),
// mask.php (mel_mask_host) and net.php (MEL_HTTP_PAR); a log line only through
// mel_log, if there is one. PHP 5.3.6. Types in the PHPDoc (MelLpParsed,
// MelLpReplies and others): phpstan-types.neon.

// --- The replies of the balancers.

// The text of a field of item $x, '' for none.
/**
 * @param array<mixed> $x
 * @param string $k
 * @return string
 */
function mel_lp_str($x, $k)
{
    return isset($x[$k]) && is_string($x[$k]) ? $x[$k] : '';
}

// A reason of source $src.
/**
 * @param MelLpSource $src
 * @param string $why
 * @param string $detail
 * @return MelLpWhy
 */
function mel_lp_why($src, $why, $detail = '')
{
    return array('src' => $src['label'], 'path' => $src['path'], 'why' => $why, 'detail' => $detail);
}

// The quality links of an item: "2160p" => link, in its order.
/**
 * @param mixed $q
 * @return array<string, string>
 */
function mel_lp_quals($q)
{
    $out = array();
    foreach (is_array($q) ? $q : array() as $k => $u)
    {
        $u = mel_lp_link_ok($u);
        if (is_string($k) && $u !== '' && count($out) < 10)
            $out[mel_lp_text($k)] = $u;
    }
    return $out;
}

// Link $url of an item by its quality links $qual (mel_lp_quals; a quality by mel_lp_q_num: "2160p HEVC"): the
// link of the best quality when $url is there under a quality known below it (Kinoc: url 1080p, also 2160p HEVC);
// else $url - not there, or under a quality not known ("auto": an adaptive one), as it is.
/**
 * @param string $url
 * @param array<string, string> $qual
 * @return string
 */
function mel_lp_qual_best($url, $qual)
{
    $best = mel_lp_q_best(array_keys($qual));
    $n = mel_lp_q_num($best);
    $at = 0;
    foreach ($qual as $k => $u)
    {
        if ($u === $url)
            $at = max($at, mel_lp_q_num($k));
    }
    return $at > 0 && $at < $n ? $qual[$best] : $url;
}

// The reply ($code, $body) of the balancer of source $src -> array(kind: movie
// (rows), serial (a series: not in this version, a reason), similar (Lampac
// found several titles: skipped, counted), skip (nothing to play, reasons);
// rows; why; j: its JSON, null not JSON). A row (MelLpRow): path (mel_lp_path of the link of $src:
// "Continue" and the mark ask it again; the key has it), src (its label), voice
// (translate, else voice_name, else name not of a quality: some balancers keep the voice there; else ''), quality (maxquality, else the quality of the
// list), method (play: url plays; call: url gives the link, mel_lp_call),
// url (of play by "quality", mel_lp_qual_best; by "quality" when empty), stream (the link of "call" that plays at
// once, '' none), qual (quality => link), subs (subtitles of the item), key
// (mel_lp_key). url, stream and qual may be mirrors (" or "); the link of a
// row of call is one. An item with headers and a link not to Lampac
// (mel_lp_on_lampac: $base, the host of $src) is a reason, not a row: the
// player sends no headers.
/**
 * @param MelLpSource $src
 * @param int $code
 * @param string $body
 * @param string $base
 * @return MelLpParsed
 */
function mel_lp_parse($src, $code, $body, $base = '')
{
    $j = mel_lp_json($body);
    $out = array('kind' => 'skip', 'rows' => array(), 'why' => array(), 'j' => $j);
    $f = mel_lp_fail($code, $j);
    if ($f !== null)
        $out['why'][] = mel_lp_why($src, $f[0], $f[1]);
    else if (!$j || !isset($j['type']) || !isset($j['data']) || !is_array($j['data']) || !$j['data'])
        $out['why'][] = mel_lp_why($src, 'empty');
    else if ($j['type'] === 'similar')
        $out['kind'] = 'similar';
    else if ($j['type'] === 'episode' || $j['type'] === 'season')
    {
        $out['kind'] = 'serial';
        $out['why'][] = mel_lp_why($src, 'serial');
    }
    else if ($j['type'] !== 'movie')
        $out['why'][] = mel_lp_why($src, 'type', mel_lp_text(is_string($j['type']) ? $j['type'] : gettype($j['type'])));
    else
    {
        $out = mel_lp_movie($src, $j['data'], $base);
        $out['j'] = $j;
    }
    return $out;
}

// Item $x of data[] of a reply (a movie or an episode) of source $src on Lampac $base: what it plays
// -> array(method: play or call, url ('' with a reason; of call one link, else mirrors), stream,
// qual, subs (its subtitles), why: '' or the reason it is not played (blocked, method, long, no_link,
// headers: mel_lp_parse), detail).
/**
 * @param MelLpSource $src
 * @param array<mixed> $x
 * @param string $base
 * @return array{method: string, url: string, stream: string, qual: array<string, string>, subs: int, why: string, detail: string}
 */
function mel_lp_item($src, $x, $base = '')
{
    $method = mel_lp_str($x, 'method');
    $qual = mel_lp_quals(isset($x['quality']) ? $x['quality'] : null);
    $raw = isset($x['url']) ? $x['url'] : null;
    $url = $method === 'call' ? mel_lp_link1($raw) : mel_lp_link_ok($raw);
    if ($method === 'play')
        $url = mel_lp_qual_best($url, $qual);
    if ($url === '' && $qual)
        $url = $method === 'call' ? mel_lp_link1(reset($qual)) : reset($qual);
    $why = array('', '');
    if (mel_lp_blocked($x))
        $why = array('blocked', '');
    else if ($method !== 'play' && $method !== 'call')
        $why = array('method', mel_lp_text($method));
    else if ($url === '' && mel_lp_too_long($raw) !== '')
        $why = array('long', mel_lp_too_long($raw));
    else if ($url === '')
        $why = array('no_link', '');
    else if (!empty($x['headers']) && !mel_lp_on_lampac($url, $src, $base))
        $why = array('headers', '');
    return array('method' => $method, 'url' => $why[0] === '' ? $url : '',
        'stream' => mel_lp_link_ok(isset($x['stream']) ? $x['stream'] : null), 'qual' => $qual,
        'subs' => isset($x['subtitles']) && is_array($x['subtitles']) ? count($x['subtitles']) : 0,
        'why' => $why[0], 'detail' => $why[1]);
}

// Item $x is the stub of Filmix "Заблокировано правообладателем!" (its translate, voice_name, or title "<the
// title> (Заблокировано правообладателем!)"; case, "!" and spaces aside): a video of the notice, no voice.
/**
 * @param array<mixed> $x
 * @return bool
 */
function mel_lp_blocked($x)
{
    foreach (array('translate', 'voice_name', 'title') as $k)
    {
        $t = preg_replace('/[\s!]+/u', '', mb_strtolower(mel_lp_str($x, $k), 'UTF-8'));
        if (is_string($t) && ($k === 'title' ? strpos($t, '(заблокированоправообладателем)') !== false :
            $t === 'заблокированоправообладателем'))
            return true;
    }
    return false;
}

// Items $data of a reply "movie" of source $src on Lampac $base -> mel_lp_parse (kind, rows, why, without j).
/**
 * @param MelLpSource $src
 * @param array<mixed> $data
 * @param string $base
 * @return array{kind: string, rows: list<MelLpRow>, why: list<MelLpWhy>}
 */
function mel_lp_movie($src, $data, $base = '')
{
    $rows = array();
    $why = array();
    // The rows without a voice so far by their quality: their keys (mel_lp_key).
    $mute = array();
    // The voices and links of the rows so far: an item of the same twice is one row.
    $had = array();
    foreach ($data as $x)
    {
        if (!is_array($x))
            continue;
        $it = mel_lp_item($src, $x, $base);
        if ($it['why'] !== '')
            $why[] = mel_lp_why($src, $it['why'], $it['detail']);
        else if (count($rows) < MEL_LP_ROWS_MAX)
        {
            $voice = mel_lp_text(mel_lp_str($x, 'translate'));
            if ($voice === '')
                $voice = mel_lp_text(mel_lp_str($x, 'voice_name'));
            // A name of a quality ("1080p", "4K HDR", a badge "FHD") is none.
            $name = mel_lp_text(mel_lp_str($x, 'name'));
            if ($voice === '' && mel_lp_q_num($name) === 0 && mel_lp_badge_q($name) === '')
                $voice = $name;
            if (isset($had[$voice . "\n" . $it['url']]))
                continue;
            $had[$voice . "\n" . $it['url']] = true;
            $q = mel_lp_maxq($x);
            $q = $q !== '' ? $q : $src['q'];
            $n = 0;
            if (trim($voice) === '')
            {
                $n = isset($mute[$q]) ? $mute[$q] : 0;
                $mute[$q] = $n + 1;
            }
            $rows[] = array('path' => $src['path'], 'src' => $src['label'],
                'voice' => $voice, 'quality' => $q, 'method' => $it['method'], 'url' => $it['url'],
                'stream' => $it['stream'], 'qual' => $it['qual'], 'subs' => $it['subs'],
                'key' => mel_lp_key($src['path'], $voice, $q, $n));
        }
    }
    // The same reason of several items of a source: once.
    $one = array();
    foreach ($why as $w)
        $one[$w['why'] . "\n" . $w['detail']] = $w;
    if (!$rows && !$one)
        $one[] = mel_lp_why($src, 'empty');
    return array('kind' => $rows ? 'movie' : 'skip', 'rows' => $rows, 'why' => array_values($one));
}

// Ask the balancers of batch $batch (the indexes of sources $srcs) for title $q (mel_lp_query): the links of the batch
// and their replies (those of $held not asked), each up to $each s, all at once by mel_lp_ask_many while $multi (else one
// by one from $t1; $multi false after its fail - one by one from then on). -> array(the replies by the index of the
// source (MelLpReply and seconds), the links of each source of the batch, those asked (not held), seconds lost to no
// answer: the wait past the slowest that answered), or null: curl_multi failed (the batch not asked, one by one next).
/**
 * @param string $base
 * @param array<int, MelLpSource> $srcs
 * @param list<int> $batch
 * @param string $q
 * @param array<int, MelLpReply> $held
 * @param int $each
 * @param float $t1
 * @param bool $multi
 * @return array{array<int, array{MelLpReply, float}>, array<int, string>, array<int, string>, float}|null
 */
function mel_lp_replies_ask($base, $srcs, $batch, $q, $held, $each, $t1, &$multi)
{
    $got = array();
    // The links of the batch; those to ask (not held).
    $links = array();
    $urls = array();
    foreach ($batch as $i)
    {
        $links[$i] = mel_lp_url($srcs[$i]['url'], 'rjson=true&' . $q);
        if (isset($held[$i]))
            $got[$i] = array($held[$i], 0.0);
        else
            $urls[$i] = $links[$i];
    }
    if (count($urls) > 1)
    {
        $why = '';
        $many = mel_lp_ask_many($base, $urls, min(MEL_LP_CONNECT, $each), $each, MEL_LP_MAX_BYTES, $why);
        // It may fail at a redirect too: the replies so far kept, the next batches one by one all the same.
        if ($why !== '')
        {
            mel_lp_log("curl_multi failed ($why), one by one from now on", $base);
            $multi = false;
        }
        if ($many === null)
        {
            $multi = false;
            return null;
        }
        $got += $many;
    }
    foreach (count($urls) === 1 ? $urls : array() as $i => $url)
    {
        $r = mel_lp_ask($base, $url, min(MEL_LP_CONNECT, $each), $each, MEL_LP_MAX_BYTES);
        $got[$i] = array($r, mel_lp_now() - $t1);
    }
    // Lost to no answer: the wait past the slowest that answered (one by one: the time of the one of no answer).
    $down = 0.0;
    $ok = 0.0;
    foreach ($urls as $i => $url)
    {
        if ($got[$i][0]['err'] !== '')
            $down = max($down, $got[$i][1]);
        else
            $ok = max($ok, $got[$i][1]);
    }
    return array($got, $links, $urls, max(0.0, $down - $ok));
}

// The replies of sources $srcs (of a search: its index => the source) in their order, for title $q (its query
// mel_lp_query): asked while $total s have not gone (a tick of a window asks a part: mel_lp_poll), MEL_HTTP_PAR at once
// (mel_lp_ask_many; no curl_multi: one by one), each up to MEL_LP_REPLY_MAX s and up to $cap s from the start of the
// call ($cap below $total: $total; the replies of a search left, the tick may go over its part so: a server without a
// cache answers 0.2-4 s; Lampac has them in its cache after events: 0.01-0.23 s). $poll: the poll of a window this call
// is a tick of (mel_lp_poll; null none: no next call) - its held, the replies kept by the call before, by the index of
// the source, not asked again; its budget tells a next call. -> array(rows (MelLpRow, in the order of the sources,
// not of the replies), at (the index of the source of each row), why (MelLpWhy, at: the index of its source), done:
// the sources of $srcs gone through, in their order, left: those not (the screen says "N more"), similar, serial:
// sources that answered so, asked, lost: seconds of the requests of no answer (down; of a batch the time its slowest of
// no answer waited past the slowest that answered), again: the indexes of the sources of no answer in time
// (mel_lp_timed_out: asked once more, mel_lp_poll), held: when no time of the part was left for the season of a series
// and a next call of $poll will have time (mel_lp_poll_next), its reply and those of the sources after it in its batch
// (none: empty) - the next call takes them, its season first, none asked again).
// Season $s > 0 of a serial: a balancer of a series gives its season (mel_lp_serial: one more request, by the link of
// the season, one by one) and its rows a voice (mel_lp_season_rows), a movie the reason movie; $s 0: a series is the
// reason serial, as of a movie.
/**
 * @param string $base
 * @param array<int, MelLpSource> $srcs
 * @param string $q
 * @param int|float $total
 * @param int $s
 * @param int|float $cap
 * @param MelLpPoll|null $poll
 * @return MelLpReplies
 */
function mel_lp_replies($base, $srcs, $q, $total = MEL_LP_REPLIES_MAX, $s = 0, $cap = 0, $poll = null)
{
    $t0 = mel_lp_now();
    $held = $poll !== null ? $poll['held'] : array();
    $cap = max($total, $cap);
    $out = array('rows' => array(), 'at' => array(), 'why' => array(), 'done' => 0, 'left' => 0, 'similar' => 0,
        'serial' => 0, 'asked' => 0, 'lost' => 0.0, 'again' => array(), 'held' => array());
    $keys = array_keys($srcs);
    // curl_multi (none or it failed: one by one, "seq" in the log); the most at once, for the log.
    $multi = true;
    $par = 0;
    // No time for the season of a series: the rest of the call held ($keep: for the next call) or left.
    $hold = false;
    $keep = false;
    $k = 0;
    while (!$hold && $k < count($keys) && $total - (mel_lp_now() - $t0) >= MEL_LP_REPLY_MIN)
    {
        $t1 = mel_lp_now();
        $each = (int) min(MEL_LP_REPLY_MAX, floor($cap - ($t1 - $t0)));
        // The replies held by the call before first, alone (their seasons first), then MEL_HTTP_PAR at once.
        $batch = array();
        for ($j = $k; $j < count($keys) && isset($held[$keys[$j]]); $j++)
            $batch[] = $keys[$j];
        if (!$batch)
            $batch = array_slice($keys, $k, $multi ? MEL_HTTP_PAR : 1);
        $ask = mel_lp_replies_ask($base, $srcs, $batch, $q, $held, $each, $t1, $multi);
        if ($ask === null)
            continue;
        list($got, $links, $urls, $lost) = $ask;
        $out['asked'] += count($urls);
        $out['lost'] += $lost;
        if (count($urls) > 1)
            $par = max($par, count($urls));
        foreach ($batch as $i)
        {
            $r = $got[$i][0];
            if ($hold)
            {
                if ($keep)
                    $out['held'][$i] = $r;
                continue;
            }
            $src = $srcs[$i];
            $url = $links[$i];
            if ($r['err'] !== '')
            {
                $out['done']++;
                $out['why'][] = mel_lp_why($src, 'down', $r['err']) + array('at' => $i);
                if (mel_lp_timed_out($r['err']))
                    $out['again'][] = $i;
                continue;
            }
            $p = mel_lp_parse($src, $r['code'], $r['body'], $base);
            if ($p['kind'] === 'movie' && $s > 0)
            {
                $p['kind'] = 'skip';
                $p['rows'] = array();
                $p['why'] = array(mel_lp_why($src, 'movie'));
            }
            if ($p['kind'] === 'serial' && $s > 0)
            {
                // No time of the part left for its season: when a next call of the poll has time, the reply kept for
                // it (and those after it in the batch), no season request on top; else, after a source of this call,
                // it and the rest left (one by one they would not have been asked: "N more"). The first in the call
                // is gone through all the same when it is a kept one or there is no next call (its season of what is
                // left: no time - down, again). A request is not cut by the part (up to MEL_LP_REPLY_MAX s of the
                // time left): a tick may go ~5 s.
                if (($out['done'] > 0 || !isset($held[$i])) && $total - (mel_lp_now() - $t0) < MEL_LP_REPLY_MIN)
                {
                    $keep = $poll !== null && mel_lp_poll_next($poll, $out['lost']);
                    $hold = $keep || $out['done'] > 0;
                    if ($keep)
                        $out['held'][$i] = $r;
                    if ($hold)
                        continue;
                }
                $t2 = mel_lp_now();
                $sea = mel_lp_serial($base, $src, (array) $p['j'], $url, $s,
                    min(MEL_LP_REPLY_MAX, $cap - (mel_lp_now() - $t0)));
                $p['rows'] = $sea['why'] === '' ? mel_lp_season_rows($src, $sea, $s) : array();
                $p['why'] = $sea['why'] === '' ? array() : array(mel_lp_why($src, $sea['why'], $sea['detail']));
                // The stub of Filmix among the voices of the season: the other voices rows, it the reason.
                if ($sea['why'] === '' && !empty($sea['blocked']))
                    $p['why'][] = mel_lp_why($src, 'blocked');
                if ($sea['why'] === 'down')
                    $out['lost'] += mel_lp_now() - $t2;
                if ($sea['why'] === 'down' && mel_lp_timed_out($sea['detail']))
                    $out['again'][] = $i;
            }
            $out['done']++;
            if ($p['kind'] === 'similar')
                $out['similar']++;
            else if ($p['kind'] === 'serial')
                $out['serial']++;
            $out['rows'] = array_merge($out['rows'], $p['rows']);
            foreach ($p['rows'] as $x)
                $out['at'][] = $i;
            foreach ($p['why'] as $w)
                $out['why'][] = $w + array('at' => $i);
        }
        $k += count($batch);
    }
    $out['left'] = count($srcs) - $out['done'];
    mel_lp_log(sprintf('replies: %d rows of %d sources, %d not asked, similar: %d, serial: %d%s%s%s, %.2f s',
        count($out['rows']), $out['asked'], $out['left'], $out['similar'], $out['serial'], $par > 1 ? ", par $par" : '',
        $multi ? '' : ', seq', $out['why'] ? '; skipped: ' . mel_lp_why_log($out['why'], $base) : '', mel_lp_now() - $t0),
        $base);
    return $out;
}

// --- The poll of the replies of a search (a window, tick by tick): its policy here, the window draws it.

// A new poll of the replies of a view (MelLpView) of $before rows so far ("Ещё N": the rows of before first) ->
// MelLpPoll: t1 (its start, mel_lp_now), lost (seconds of the requests of no answer), again (the indexes of the sources
// of no answer in time, asked once more at the end), held (replies kept for the next tick, mel_lp_replies), at (the
// index of the source of each row of the view, -1 a row of before).
/**
 * @param int $before
 * @return MelLpPoll
 */
function mel_lp_poll_start($before)
{
    return array('t1' => mel_lp_now(), 'lost' => 0.0, 'again' => array(), 'held' => array(),
        'at' => $before > 0 ? array_fill(0, $before, -1) : array());
}

// The seconds of the replies of poll $poll left, without $pause s before the next tick: MEL_LP_REPLIES_LONG from its
// start while the balancers answer, MEL_LP_REPLIES_MAX lost to those of no answer. The pause is taken from the edge of
// the wall time only, not from the seconds lost.
/**
 * @param MelLpPoll $poll
 * @param float $pause
 * @return float
 */
function mel_lp_poll_left($poll, $pause = 0.0)
{
    return min(MEL_LP_REPLIES_LONG - $pause - (mel_lp_now() - $poll['t1']), MEL_LP_REPLIES_MAX - $poll['lost']);
}

// Poll $poll has a next tick when its tick now ends with $lost more seconds lost (mel_lp_poll_left): the time of the
// poll left has room for the pause between ticks (MEL_LP_POLL_PAUSE) and a request (MEL_LP_REPLY_MIN); the seconds
// lost do not grow in a pause, a request needs MEL_LP_REPLY_MIN of what is left of them.
/**
 * @param MelLpPoll $poll
 * @param float $lost
 * @return bool
 */
function mel_lp_poll_next($poll, $lost)
{
    $poll['lost'] += $lost;
    return mel_lp_poll_left($poll, MEL_LP_POLL_PAUSE) >= MEL_LP_REPLY_MIN;
}

// One tick of poll $poll of the replies of view $v (its sources, q, rows, why, next) on Lampac $base, season $s (0: a
// movie): the next sources (mel_lp_replies) for up to MEL_LP_TICK_MAX s, a request up to the time left
// (mel_lp_poll_left), a season of no time left in the tick at the next one (held); all asked, those of no answer in time
// (again) once more, the same way. The rows in the order of the sources (mel_lp_rows_by_source), the reasons of no
// answer of the sources asked replaced (by the index of the source, not its path and label: two sources of one path,
// "X ~ 2160p" and "X ~ 1080p", have one label). -> array(the poll, the view, over: all asked or no time left).
/**
 * @param string $base
 * @param MelLpPoll $poll
 * @param MelLpView $v
 * @param int $s
 * @return array{MelLpPoll, MelLpView, bool}
 */
function mel_lp_poll($base, $poll, $v, $s)
{
    $left = mel_lp_poll_left($poll);
    $again = $v['next'] >= count($v['sources']);
    $ask = array();
    if ($left >= MEL_LP_REPLY_MIN)
    {
        foreach ($again ? $poll['again'] : range($v['next'], count($v['sources']) - 1) as $i)
            $ask[$i] = $v['sources'][$i];
    }
    if ($ask)
    {
        if ($again)
            mel_lp_log('asked again: ' . implode(', ', array_map(function ($x) { return $x['path']; }, $ask)), $base);
        $rr = mel_lp_replies($base, $ask, $v['q'], min(MEL_LP_TICK_MAX, $left), $s, $left, $poll);
        $gone = array_flip(array_slice(array_keys($ask), 0, $rr['done']));
        $why = array();
        foreach ($v['why'] as $w)
        {
            if ($w['why'] !== 'down' || !isset($w['at']) || !isset($gone[$w['at']]))
                $why[] = $w;
        }
        $v['why'] = array_merge($why, $rr['why']);
        list($rows, $at) = mel_lp_rows_by_source(array_merge($v['rows'], $rr['rows']), array_merge($poll['at'], $rr['at']));
        list($v['rows'], $poll['at']) = mel_lp_rows_share($rows, $at);
        $poll['lost'] += $rr['lost'];
        // Those of no answer when asked again: not a third time.
        if ($again)
            $poll['again'] = array_slice($poll['again'], $rr['done']);
        else
        {
            $v['next'] += $rr['done'];
            $poll['again'] = array_merge($poll['again'], $rr['again']);
        }
        $poll['held'] = $rr['held'];
    }
    $over = ($v['next'] >= count($v['sources']) && !$poll['again']) || mel_lp_poll_left($poll) < MEL_LP_REPLY_MIN;
    // The cut once a poll, on its last tick of replies (the rows of all its sources).
    if ($over && isset($rows) && count($rows) > count($v['rows']))
        mel_lp_log(sprintf('list: %d rows -> %d, shared among the sources', count($rows), count($v['rows'])), $base);
    return array($poll, $v, $over);
}

// Rows $rows in the order of their sources, $at the index of the source of each (-1: a row of before, first), those of
// one source in their order (two sources of one path, "Phantom ~ 2160p" and "~ 1080p", stay apart). -> array(the rows,
// their indexes).
/**
 * @param list<MelLpRow> $rows
 * @param list<int> $at
 * @return array{list<MelLpRow>, list<int>}
 */
function mel_lp_rows_by_source($rows, $at)
{
    $by = array();
    foreach ($rows as $i => $r)
        $by[] = array(isset($at[$i]) ? $at[$i] : PHP_INT_MAX, $i);
    sort($by);
    $out = array(array(), array());
    foreach ($by as $x)
    {
        $out[0][] = $rows[$x[1]];
        $out[1][] = $x[0];
    }
    return $out;
}

// Rows $rows (in the order of their sources, mel_lp_rows_by_source), $at the index of the source of each, cut to $max
// shared among the sources: each source as many of its first rows as the others, those of fewer rows giving the room
// they leave to the rest (the last rows of the sources of the most go); the room left over by the division one row
// more to each of the first such sources. Every source of rows keeps one at least while there are no more of them than
// $max (MEL_LP_SOURCES_MAX). The rows of before ("Ещё N", -1) a source each path (the sources of one path there are
// one). A tick cuts the rows of the ticks before again: a source new in it gets its share all
// the same, and as the share only goes down with more sources, a source cut before keeps what it would of all the rows
// at once, but for the one row more of the division. Not over $max: as they are. -> array(the rows, their indexes).
/**
 * @param list<MelLpRow> $rows
 * @param list<int> $at
 * @param int $max
 * @return array{list<MelLpRow>, list<int>}
 */
function mel_lp_rows_share($rows, $at, $max = MEL_LP_LIST_MAX)
{
    if (count($rows) <= $max)
        return array($rows, $at);
    // The source of each row, its rows so far and its first row (the order of the sources).
    $of = array();
    $n = array();
    $first = array();
    foreach ($rows as $i => $r)
    {
        // The rows of before ("Ещё N", -1) of one path one share, as the list groups its rows by path (mel_lpv_lines);
        // their first rows kept, in their order.
        $g = $at[$i] >= 0 ? 's' . $at[$i] : 'p' . $r['path'];
        $of[$i] = $g;
        if (!isset($n[$g]))
        {
            $n[$g] = 0;
            $first[$g] = $i;
        }
        $n[$g]++;
    }
    // The fewest rows first (of as many, the later source first: the row more of the division goes to the first ones),
    // each the room left divided by the sources left, its rows at most.
    $by = array();
    foreach ($n as $g => $c)
        $by[] = array($c, -$first[$g], $g);
    sort($by);
    $keep = array();
    $room = $max;
    $left = count($by);
    foreach ($by as $x)
    {
        $keep[$x[2]] = min($x[0], (int) floor($room / $left));
        $room -= $keep[$x[2]];
        $left--;
    }
    $out = array(array(), array());
    foreach ($rows as $i => $r)
    {
        if ($keep[$of[$i]] <= 0)
            continue;
        $keep[$of[$i]]--;
        $out[0][] = $r;
        $out[1][] = $at[$i];
    }
    return $out;
}

// Detail $detail of the reason down is no answer in time: the timeout of curl (28), or no time left for the
// request ("no time", mel_lp_season_get) - not a connection refused.
/**
 * @param string $detail
 * @return bool
 */
function mel_lp_timed_out($detail)
{
    return $detail === 'no time' || strpos($detail, 'curl 28:') === 0;
}

// Reasons $why (MelLpWhy) for the log, by code and detail in their order: "down (curl 28: ...):
// spectre, mirage; http (403): vkmovie". Each reason counted, none lost: a detail masked
// (mel_lp_mask of Lampac $base: a cut host is not known to it) and cut to MEL_LP_WHY_DETAIL_MAX
// characters, MEL_LP_WHY_CODES_MAX codes with details and MEL_LP_WHY_NAMES_MAX balancers in all
// at most, the rest as "+N" (the screen shows no detail: the log is where it is).
/**
 * @param list<MelLpWhy> $why
 * @param string $base
 * @return string
 */
function mel_lp_why_log($why, $base)
{
    $by = array();
    foreach ($why as $w)
    {
        $d = mel_lp_mask(mel_lp_log_detail($w['why'], $w['detail']), $base);
        if (mb_strlen($d, 'UTF-8') > MEL_LP_WHY_DETAIL_MAX)
            $d = mb_substr($d, 0, MEL_LP_WHY_DETAIL_MAX, 'UTF-8') . '...';
        $by[$w['why'] . ($d !== '' ? " ($d)" : '')][] = $w['path'] !== '' ? $w['path'] : $w['src'];
    }
    $out = array();
    $names = 0;
    $rest = 0;
    foreach ($by as $k => $bals)
    {
        if (count($out) >= MEL_LP_WHY_CODES_MAX)
        {
            $rest += count($bals);
            continue;
        }
        $n = max(0, min(count($bals), MEL_LP_WHY_NAMES_MAX - $names));
        $names += $n;
        $out[] = "$k: " . implode(', ', array_slice($bals, 0, $n)) . ($n < count($bals) ? ($n > 0 ? ' ' : '') . '+' .
            (count($bals) - $n) : '');
    }
    return implode('; ', $out) . ($rest > 0 ? "; +$rest more" : '');
}
