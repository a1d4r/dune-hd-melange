<?php
// The client of Lampac ("Онлайн", a source of video besides the releases):
// its address in the settings, the parameters of a title and /externalids,
// the search of the sources (/lite/events, its life mode by /lifeevents) in
// steps of a window's ticks, the replies of the balancers -> rows, "call" of a
// row, the link -> what to play, the key of a row in the watch history. No
// firmware API, no screens: the plugin and the settings page call it. Needs
// mask.php (mel_mask_host) and net.php (mel_lp_get, mel_lp_get_many, MEL_HTTP_PAR); mel_lp_check also
// mel_http_range of http_client.php. A log line only through mel_log, if there is one.
// PHP 5.3.6. Types in the PHPDoc (MelLpSearch and others): phpstan-types.neon.
//
// The reasons (MelLpWhy, why: a code, detail: its detail) go to "Source
// errors" by the screen of the plugin, its text by the code:
//   down - no answer (detail: the curl error); http - HTTP detail; forbidden -
//   403 of events ("check WAF in init.conf"); not_lampac - not JSON or not
//   its format (of events, a balancer, "call"); accsdb - the provider asks to log in (detail: its msg); rch -
//   "only through the Lampa app"; empty - nothing found ({}, no data);
//   type - unknown type (detail); method - unknown method (detail); headers -
//   "turn on streamproxy of the balancer in init.conf"; serial - a series asked
//   without a season; no_season - no such season at the balancer; no_episode -
//   no such episode in the voice (detail: the episodes there are);
//   no_episodes - the voice has no episode of the season; movie - a movie in
//   the list of a serial (mel_lp_replies of a season);
//   season_list - "call" of an episode gave a list, not its link; other_episode -
//   it gave another episode (mel_lp_call_ep); no_voice - the voice of a key of
//   the history is not in the season; bad_key - not a key of a balancer
//   (mel_lp_find); no_link - no link in the reply; long - "the link is too
//   long for Lampac, choose another source"; long_variant - the same inside a
//   playlist; not_hls - a playlist without #EXTM3U; html - a web page instead
//   of a video; blocked - the stub of Filmix "Заблокировано правообладателем!"
//   (mel_lp_blocked).

// Seconds of a connection to Lampac: a hung one is as one not answering.
define('MEL_LP_CONNECT', 2);
// Seconds of one call of a tick (events with life, /lifeevents, /externalids):
// the remote must not hang. /lifeevents waits up to 1.5 s for news itself.
define('MEL_LP_STEP', 3);
// Seconds of the whole search, events without life (the fallback, one call) too.
define('MEL_LP_SEARCH_MAX', 12);
// Seconds of the replies of the balancers: of a search those lost to the balancers of no answer, all of
// "Continue" (mel_lp_find); all of a search while they answer (mel_lp_poll: a server without a cache
// answers in 0.2-4 s each); each.
define('MEL_LP_REPLIES_MAX', 8);
define('MEL_LP_REPLIES_LONG', 24);
define('MEL_LP_REPLY_MAX', 3);
// Seconds of the replies of the balancers in one tick of a window (mel_lp_poll): no request started with less than
// MEL_LP_REPLY_MIN s of it left; a request started is not cut by it (up to MEL_LP_REPLY_MAX s), so a tick may go ~5 s.
define('MEL_LP_TICK_MAX', 3);
// A balancer is not asked with less time left than this (s).
define('MEL_LP_REPLY_MIN', 1);
// The timer of the window between its ticks, ms: a tick is a request itself.
define('MEL_LPV_TICK_MS', 100);
// Seconds of the pause between the ticks of a poll: the timer of the window (MEL_LPV_TICK_MS) and the round of
// php_server (0.5-0.7 s above a list on the device). mel_lp_poll_next asks for it on top of MEL_LP_REPLY_MIN, so a
// reply held for the next tick is not lost at the edge.
define('MEL_LP_POLL_PAUSE', MEL_LPV_TICK_MS / 1000 + 0.7);
// Redirects of a request followed at most (mel_lp_ask).
define('MEL_LP_HOPS', 3);
// Seconds of "call" (Chromium balancers are slow), by default; the pause before its one repeat (us).
define('MEL_LP_CALL_MAX', 20);
define('MEL_LP_CALL_PAUSE', 1000000);
// Bytes of a reply of Lampac at most (VK Видео: 21 variants, ~150 KB).
define('MEL_LP_MAX_BYTES', 1048576);
// A longer link is refused by Kestrel of Lampac (414): not played.
define('MEL_LP_LINK_MAX', 8000);
// Mirrors of a link (" or ") kept at most; a longer value of a link of a reply is
// not parsed (long).
define('MEL_LP_MIRRORS_MAX', 5);
define('MEL_LP_LINKS_MAX', MEL_LP_MIRRORS_MAX * (MEL_LP_LINK_MAX + 4));
// The check of a link: seconds of all its mirrors and of each; bytes of the
// head of a playlist (Collaps: 14 audio groups of ~1.4 KB before the first
// variant).
define('MEL_LP_CHECK_MAX', 12);
define('MEL_LP_CHECK_EACH', 6);
define('MEL_LP_HLS_HEAD', 65536);
// Characters of a name of a source or a voice kept.
define('MEL_LP_NAME_MAX', 100);
// The characters of the path of a balancer (mel_lp_path_ok, the key of the history).
define('MEL_LP_PATH_CHARS', 'A-Za-z0-9_\-');
// Characters of the path of a balancer in the key of the history at most (mel_lp_key).
define('MEL_LP_KEY_PATH_MAX', 24);
// Sources of a search kept, at most.
define('MEL_LP_SOURCES_MAX', 60);
// Rows of a reply of a balancer kept at most (mel_lp_movie).
define('MEL_LP_ROWS_MAX', 100);
// Voices of a season kept at most (mel_lp_season).
define('MEL_LP_VOICES_MAX', 100);
// Rows of the online list at most (mel_lp_poll), shared among its balancers (mel_lp_rows_share).
define('MEL_LP_LIST_MAX', 500);
// Sources of lampac_sources at most (mel_lp_srcs_ok): those found on this Dune for all titles (Lampac has some
// tens of balancers), and characters of the name of one: the export of settings.json fits MEL_CGI_BAK_SETTINGS_MAX.
define('MEL_LP_SEEN_MAX', 60);
define('MEL_LP_SEEN_NAME_MAX', 40);
// Tracks of a balancer without voices (details of Collaps) at most.
define('MEL_LP_TRACKS_MAX', 30);
// Episodes of a season of a balancer kept, at most (a long anime has some hundreds).
define('MEL_LP_EPS_MAX', 2000);
// Characters of the episodes there are (mel_lp_ranges), its "…" included: "нет S12E10, есть " and
// they fit a label of a dialog (MEL_ERROR_LABEL of errors.php, 48), with the name of a balancer a
// line of the window of the reasons (MEL_ROW_LINE, 68).
define('MEL_LP_RANGES_LEN', 30);
// The reasons of mel_lp_why_log: characters of a detail kept, codes with details and balancers in all at most.
define('MEL_LP_WHY_DETAIL_MAX', 100);
define('MEL_LP_WHY_CODES_MAX', 10);
define('MEL_LP_WHY_NAMES_MAX', 20);
// The User-Agent of "Представляться приложением Lampa": the web Lampa sends that of its browser.
define('MEL_LP_UA',
    'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36');

// What the requests to the Lampac of the settings take (mel_lp_send): token - lampac_token ('' none);
// lampa - lampac_as_lampa; uid - the id of this Dune of it ('' none). mel_op_settings of op_settings.php sets
// it, "Проверить" of the settings page (mel_cgi_lp_check_post) - from the form; unset, nothing is added.
class MelLp
{
    /** @var array{token: string, lampa: bool, uid: string} */
    public static $auth = array('token' => '', 'lampa' => false, 'uid' => '');
}

// The auth of MelLp::$auth of the token $token of the provider ('' none), "as Lampa" $lampa and the uid of this Dune
// $uid (only as Lampa): the one maker of it - the settings of an operation (mel_op_settings), "Проверить" of the page.
/**
 * @param string $token
 * @param bool $lampa
 * @param string $uid
 * @return array{token: string, lampa: bool, uid: string}
 */
function mel_lp_auth($token, $lampa, $uid)
{
    return array('token' => $token, 'lampa' => $lampa, 'uid' => $lampa ? $uid : '');
}

// Tests define their own mel_lp_now() and mel_lp_wait(): the clock of the
// budgets and the pause before a repeat.
if (!function_exists('mel_lp_now'))
{
    /**
     * @return float
     */
    function mel_lp_now()
    {
        return microtime(true);
    }
}
if (!function_exists('mel_lp_wait'))
{
    /**
     * @param int $us
     * @return void
     */
    function mel_lp_wait($us)
    {
        if ($us > 0)
            usleep($us);
    }
}

// --- The address.

// The Lampac of settings $s (lampac_url of settings.json): '' when off or not
// an address.
/**
 * @param array<mixed> $s
 * @return string
 */
function mel_lp_base($s)
{
    $a = mel_lp_addr(isset($s['lampac_url']) ? $s['lampac_url'] : '');
    return is_string($a) ? $a : '';
}

// The version of Lampac of its /version?type=build (without type it sends to
// another site): "1.90.1", '' when the reply is not that.
/**
 * @param string $body
 * @return string
 */
function mel_lp_version($body)
{
    $j = mel_lp_json($body);
    return is_array($j) && isset($j['version']) && is_string($j['version']) &&
        preg_match('/^[0-9]{1,4}(?:\.[0-9]{1,6}){1,3}\z/', $j['version']) ? $j['version'] : '';
}

// --- The requests.

// Link $url as it goes to Lampac $base (MelLp::$auth): to the host:port of $base token= and, as
// Lampa, uid= added when the link has none (Lampac 1.90.1 takes them only from the query and puts
// them in no link of a row, a season, a voice or "call"), the User-Agent of Lampa; to another host
// as it is. Not the link to play nor its check (mel_lp_check): those go as the player asks them. ->
// array(the link, the User-Agent: '' that of Melange).
/**
 * @param string $url
 * @param string $base
 * @return array{string, string}
 */
function mel_lp_send($url, $base)
{
    $a = MelLp::$auth;
    $h = mel_lp_hostport($url);
    if ($h === '' || $h !== mel_lp_hostport($base))
        return array($url, '');
    $q = array();
    if ($a['token'] !== '' && !preg_match('/[?&]token=/i', $url))
        $q['token'] = $a['token'];
    if ($a['lampa'] && $a['uid'] !== '' && !preg_match('/[?&]uid=/i', $url))
        $q['uid'] = $a['uid'];
    return array(mel_lp_url($url, mel_lp_query($q)), $a['lampa'] ? MEL_LP_UA : '');
}

// The link redirect $r (a reply of link $url) goes to when it is to follow: 301, 302, 303, 307 or 308 with a Location
// of a path ("/lite/...") or a link of the scheme, host and port of $url; '' for none (another host: the reply stays,
// its reason http). Lampac 1.90.1: a balancer of the one title it found sends to its own link of that title (AniLiberty,
// Animevost, Dreamerscast and other anime ones; Kodik of no title by the ids to its search by the name), ZetflixDB to
// /lite/videodb; the link keeps rjson, token and uid. Lampa follows them (XHR).
/**
 * @param string $url
 * @param MelLpReply $r
 * @return string
 */
function mel_lp_redirect($url, $r)
{
    $loc = $r['loc'];
    if ($r['err'] !== '' || !in_array($r['code'], array(301, 302, 303, 307, 308), true) || $loc === '' ||
        strlen($loc) > MEL_LP_LINK_MAX || !preg_match('~^(https?)://[^/?#]+~i', $url, $m))
        return '';
    if (preg_match('~^/(?!/)~', $loc))
        $loc = $m[0] . $loc;
    $to = mel_lp_link1($loc);
    $h = mel_lp_hostport($url);
    return $to !== '' && $h !== '' && stripos($to, $m[1] . '://') === 0 && mel_lp_hostport($to) === $h ? $to : '';
}

// Reply $r of link $url, the $hop-th of a request of $total s from $t0 (mel_lp_now) on Lampac $base -> array(the link of
// its redirect to follow (mel_lp_redirect, MEL_LP_HOPS at most; logged: its code and path, no query - the title, the
// tokens) and its seconds, the time left (of a whole $total whole s, as ever; of a fraction - the background,
// online_eps.php - a fraction, mel_net_time_opts); '' and 0: none, the reply is the one; the reply: $r, or down "no time"
// when less than MEL_LP_REPLY_MIN s are left for its redirect (of a fraction $total: a third of it, MEL_LP_REPLY_MIN at
// most) (mel_lp_timed_out: asked again as one of no answer in time)).
/**
 * @param string $url
 * @param MelLpReply $r
 * @param int $hop
 * @param int|float $total
 * @param float $t0
 * @param string $base
 * @return array{string, int|float, MelLpReply}
 */
function mel_lp_hop_to($url, $r, $hop, $total, $t0, $base)
{
    $to = $hop < MEL_LP_HOPS ? mel_lp_redirect($url, $r) : '';
    if ($to === '')
        return array('', 0, $r);
    $whole = $total == floor($total);
    $left = $total - (mel_lp_now() - $t0);
    if ($whole)
        $left = (int) floor($left);
    $log = "redirect {$r['code']}: " . (string) parse_url($to, PHP_URL_PATH);
    if ($left < ($whole ? MEL_LP_REPLY_MIN : min(MEL_LP_REPLY_MIN, $total / 3)))
    {
        mel_lp_log("$log, no time", $base);
        return array('', 0, mel_lp_reply_fail('no time', 0));
    }
    mel_lp_log($log, $base);
    return array($to, $left, $r);
}

// mel_lp_get of link $url of Lampac $base as mel_lp_send makes it; its redirects followed as mel_lp_hop_to tells, each
// in the time of the $total s left: the reply of the last link (a redirect not followed - as it is; of no time - down).
/**
 * @param string $base
 * @param string $url
 * @param int|float $connect
 * @param int|float $total
 * @param int $max
 * @return MelLpReply
 */
function mel_lp_ask($base, $url, $connect, $total, $max)
{
    $t0 = mel_lp_now();
    $left = $total;
    for ($hop = 0; ; $hop++)
    {
        list($u, $ua) = mel_lp_send($url, $base);
        $r = mel_lp_get($u, $hop > 0 ? min($connect, $left) : $connect, $left, $max, $ua);
        list($to, $left, $r) = mel_lp_hop_to($url, $r, $hop, $total, $t0, $base);
        if ($to === '')
            return $r;
        $url = $to;
    }
}

// mel_lp_get_many of links $urls (key => link) of Lampac $base as mel_lp_send makes them, each as mel_lp_ask: the
// redirects to follow asked at once again, in the time of the $total s left. -> key => array(the reply, s from the
// start it took); null: no curl_multi ($why: mel_net_multi). It failing at a redirect: the replies so far, as they are,
// $why its reason.
/**
 * @param string $base
 * @param array<int, string> $urls
 * @param int|float $connect
 * @param int|float $total
 * @param int $max
 * @param string $why
 * @return array<int, array{MelLpReply, float}>|null
 */
function mel_lp_ask_many($base, $urls, $connect, $total, $max, &$why)
{
    $t0 = mel_lp_now();
    $out = array();
    $ask = $urls;
    $left = array();
    for ($hop = 0; $ask; $hop++)
    {
        $t1 = mel_lp_now() - $t0;
        $reqs = array();
        foreach ($ask as $k => $url)
        {
            list($u, $ua) = mel_lp_send($url, $base);
            $reqs[$k] = $hop > 0 ? array($u, min($connect, $left[$k]), $left[$k], $max, $ua) :
                array($u, $connect, $total, $max, $ua);
        }
        $got = mel_lp_get_many($reqs, $why);
        if ($got === null)
            return $hop > 0 ? $out : null;
        $next = array();
        foreach ($got as $k => $x)
        {
            list($to, $left[$k], $r) = mel_lp_hop_to($ask[$k], $x[0], $hop, $total, $t0, $base);
            $out[$k] = array($r, $t1 + $x[1]);
            if ($to !== '')
                $next[$k] = $to;
        }
        $ask = $next;
    }
    return $out;
}

// --- The log.

// $s with the address $base of Lampac as "<lampac>" (of an address with a path
// its scheme://host[:port] and its host alone too: curl errors name the host), the
// links of its proxy and the tokens of the balancers hidden.
/**
 * @param string $s
 * @param string $base
 * @return string
 */
function mel_lp_mask($s, $base)
{
    if ($base !== '')
    {
        $s = mel_mask_host($s, $base, '<lampac>');
        $o = (string) preg_replace('~^([a-z]+://[^/]+).*\z~is', '$1', $base);
        if ($o !== $base)
            $s = mel_mask_host($s, $o, '<lampac>');
    }
    $s = preg_replace('~/proxy/[^\s"\'?&#]+~', '/proxy/***', $s);
    $s = preg_replace('~\b((?:token[a-z_]*|id_file|uid|account_email|memkey)=)[^\s"\'&#]+~i', '$1***', $s);
    // The token and the uid of the settings anywhere (the msg of accsdb may have them), of any length.
    foreach (array(MelLp::$auth['token'], MelLp::$auth['uid']) as $v)
    {
        if ($v !== '')
            $s = str_ireplace(array_unique(array($v, rawurlencode($v), urlencode($v))), '***', $s);
    }
    return $s;
}

// Detail $detail of reason $why for the log, as $fmt makes it ('' none): never the msg of accsdb
// (Lampac 1.90.1 puts the uid or the id of the account in it, Accsdb.cs): the window shows it.
/**
 * @param string $why
 * @param string $detail
 * @param string $fmt
 * @return string
 */
function mel_lp_log_detail($why, $detail, $fmt = '%s')
{
    return $detail === '' || $why === 'accsdb' ? '' : sprintf($fmt, $detail);
}

/**
 * @param string $msg
 * @param string $base
 * @return void
 */
function mel_lp_log($msg, $base)
{
    if (function_exists('mel_log'))
        mel_log('lampac: ' . mel_lp_mask($msg, $base));
}

// --- The title.

// A text of a title: one line, trimmed, cut.
/**
 * @param mixed $v
 * @return string
 */
function mel_lp_text($v)
{
    if (!is_string($v) && !is_int($v))
        return '';
    $v = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $v), MEL_TRIM);
    if (!preg_match('//u', $v))
        return '';
    return mb_strlen($v, 'UTF-8') > MEL_LP_NAME_MAX ? mb_substr($v, 0, MEL_LP_NAME_MAX, 'UTF-8') : $v;
}

// A title -> the parameters of Lampac, in its order. $t: tmdb (TMDB id),
// imdb (tt...), kp (KinoPoisk id), title, original_title, year, serial
// (bool or 0/1), original_language (2-3 letters); any may be missing, a bad
// one is left empty. source is always tmdb.
/**
 * @param array<mixed> $t
 * @return MelLpTitle
 */
function mel_lp_title($t)
{
    $g = function ($k) use ($t)
    {
        return isset($t[$k]) && (is_string($t[$k]) || is_int($t[$k])) ? trim((string) $t[$k]) : '';
    };
    $tmdb = $g('tmdb');
    $imdb = $g('imdb');
    $kp = $g('kp');
    $year = $g('year');
    $lang = strtolower($g('original_language'));
    $serial = isset($t['serial']) && ($t['serial'] === true || $t['serial'] === 1 || $t['serial'] === '1');
    return array('id' => preg_match('/^[1-9][0-9]{0,9}\z/', $tmdb) ? $tmdb : '',
        'imdb_id' => preg_match('/^tt[0-9]{1,10}\z/', $imdb) ? $imdb : '',
        'kinopoisk_id' => preg_match('/^[1-9][0-9]{0,9}\z/', $kp) ? $kp : '',
        'title' => mel_lp_text(isset($t['title']) ? $t['title'] : ''),
        'original_title' => mel_lp_text(isset($t['original_title']) ? $t['original_title'] : ''),
        'serial' => $serial ? '1' : '0',
        'year' => preg_match('/^[12][0-9]{3}\z/', $year) ? $year : '',
        'original_language' => preg_match('/^[a-z]{2,3}\z/', $lang) ? $lang : '',
        'source' => 'tmdb');
}

// The query of parameters $p (and $more after them): "k=v&...", empty ones too.
/**
 * @param array<string, string> $p
 * @param array<string, string> $more
 * @return string
 */
function mel_lp_query($p, $more = array())
{
    $q = array();
    foreach (array_merge($p, $more) as $k => $v)
        $q[] = rawurlencode($k) . '=' . rawurlencode($v);
    return implode('&', $q);
}

// $url with query $q added: after its own query by '&', else by '?', before its #fragment.
/**
 * @param string $url
 * @param string $q
 * @return string
 */
function mel_lp_url($url, $q)
{
    if ($q === '')
        return $url;
    $i = strpos($url, '#');
    $frag = $i === false ? '' : substr($url, $i);
    $url = $i === false ? $url : substr($url, 0, $i);
    return $url . (strpos($url, '?') === false ? '?' : (substr($url, -1) === '?' || substr($url, -1) === '&' ? '' : '&')) .
        $q . $frag;
}

// A decoded JSON object of a body, null when it is not one.
/**
 * @param string $body
 * @return array<mixed>|null
 */
function mel_lp_json($body)
{
    $j = json_decode($body, true);
    return is_array($j) ? $j : null;
}

// The ids the title lacks (no KinoPoisk or IMDb id, a TMDB or an IMDb one
// known: Lampac 1.90.1 takes either; both known - both, as Lampa) by /externalids of Lampac $base: without
// the KinoPoisk id the balancers find almost nothing. -> array(the parameters, '' or the reason code of a failure:
// down, http, not_lampac; its ids stay as they were). An id it sends is taken only where there is none.
/**
 * @param string $base
 * @param MelLpTitle $p
 * @return array{MelLpTitle, string}
 */
function mel_lp_externalids($base, $p)
{
    if (($p['id'] === '' && $p['imdb_id'] === '') || ($p['kinopoisk_id'] !== '' && $p['imdb_id'] !== ''))
        return array($p, '');
    $t = mel_lp_now();
    $ask = array();
    foreach (array('id', 'imdb_id') as $k)
    {
        if ($p[$k] !== '')
            $ask[$k] = $p[$k];
    }
    $r = mel_lp_ask($base, "$base/externalids?" . mel_lp_query($ask + array('serial' => $p['serial'])),
        MEL_LP_CONNECT, MEL_LP_STEP, 65536);
    $j = $r['err'] === '' && $r['code'] === 200 ? mel_lp_json($r['body']) : null;
    if ($j === null)
    {
        // Its codes are read by mel_lpv_kp_ask (online_play.php): http and not_lampac (not JSON, over the size limit) -
        // a reply of the server, the catalog server asked; down (curl, no time) - not.
        $why = $r['err'] === '' ? ($r['code'] !== 200 ? 'http' : 'not_lampac') :
            ($r['err'] === MEL_LP_TOO_BIG ? 'not_lampac' : 'down');
        $detail = $r['err'] !== '' ? $r['err'] : ($r['code'] !== 200 ? strval($r['code']) : 'not JSON');
        mel_lp_log(sprintf('externalids: %s%s, %.2f s', $why, mel_lp_log_detail($why, $detail, ' (%s)'),
            mel_lp_now() - $t), $base);
        return array($p, $why);
    }
    $new = mel_lp_title(array('imdb' => isset($j['imdb_id']) ? $j['imdb_id'] : '',
        'kp' => isset($j['kinopoisk_id']) ? $j['kinopoisk_id'] : ''));
    foreach (array('imdb_id', 'kinopoisk_id') as $k)
    {
        if ($p[$k] === '')
            $p[$k] = $new[$k];
    }
    mel_lp_log(sprintf('externalids: imdb %s, kp %s, %.2f s', $p['imdb_id'] !== '' ? $p['imdb_id'] : '-',
        $p['kinopoisk_id'] !== '' ? $p['kinopoisk_id'] : '-', mel_lp_now() - $t), $base);
    return array($p, '');
}

// --- The search of the sources.

// One link: http(s), no spaces or control characters, else ''.
/**
 * @param mixed $u
 * @return string
 */
function mel_lp_link1($u)
{
    return is_string($u) && preg_match('~^https?://[^\x00-\x20\x7F]+\z~i', $u) ? $u : '';
}

// A link of a reply to play: its mirrors (mel_lp_links) joined by " or " again,
// '' for none or a value over MEL_LP_LINKS_MAX bytes.
/**
 * @param mixed $u
 * @return string
 */
function mel_lp_link_ok($u)
{
    return is_string($u) && strlen($u) <= MEL_LP_LINKS_MAX ? implode(' or ', mel_lp_links($u)) : '';
}

// A value of a link of a reply over MEL_LP_LINKS_MAX bytes: its length (the
// reason long), '' for another one.
/**
 * @param mixed $u
 * @return string
 */
function mel_lp_too_long($u)
{
    return is_string($u) && strlen($u) > MEL_LP_LINKS_MAX ? strval(strlen($u)) : '';
}

// "host:port" (lower case, the port of the scheme when none) of a link, '' for
// none (a user in it too).
/**
 * @param string $url
 * @return string
 */
function mel_lp_hostport($url)
{
    if (!preg_match('~^(https?)://([^/?#@:]+)(?::([0-9]{1,5}))?(?:[/?#]|\z)~i', $url, $m))
        return '';
    // Groups not matched at the end are not in $m (PHP 5.3).
    list(, $scheme, $host, $port) = array_pad($m, 4, '');
    return strtolower($host) . ':' . ($port !== '' ? intval($port) : (strtolower($scheme) === 'https' ? 443 : 80));
}

// All mirrors of link $url go to Lampac: its address $base (of the settings) or
// the host of source $src (events gives links of its own host). Only there the
// headers of a row are sent (its /proxy/ fetches with them).
/**
 * @param string $url
 * @param MelLpSource $src
 * @param string $base
 * @return bool
 */
function mel_lp_on_lampac($url, $src, $base)
{
    $own = array();
    foreach (array($base, $src['url']) as $b)
    {
        $h = mel_lp_hostport($b);
        if ($h !== '')
            $own[$h] = true;
    }
    $links = mel_lp_links($url);
    foreach ($links as $u)
    {
        if (!isset($own[mel_lp_hostport($u)]))
            return false;
    }
    return (bool) $links;
}

// Item $o of the list of events -> its source, or the reason it is hidden:
// 'show' (show false: the balancer found nothing), 'bad' (no link). rch true is
// asked all the same: some Lampac-compatible servers mark so balancers that
// answer as any; a refusal of RCH comes at once as {"rch":true,"nws":...}, and
// mel_lp_parse takes that for the reason rch; rch of the source is that rch
// true. No show at all: the source is tried. The name of the list ("Phantom ~
// 2160p" in the life mode, "vkmovie 「4K」" of some Lampac-compatible servers):
// label is it without the quality, q the quality (of a badge 「…」: mel_lp_badge_q).
/**
 * @param mixed $o
 * @param int $pos
 * @return MelLpSource|string
 */
function mel_lp_source($o, $pos)
{
    if (!is_array($o))
        return 'bad';
    if (isset($o['show']) && $o['show'] === false)
        return 'show';
    $url = isset($o['url']) && is_string($o['url']) && strlen($o['url']) <= MEL_LP_LINK_MAX ? mel_lp_link1($o['url']) : '';
    if ($url === '')
        return 'bad';
    $path = mel_lp_path($url);
    $name = mel_lp_text(isset($o['name']) ? $o['name'] : '');
    $q = '';
    if (preg_match('/^(.*\S)\s+[~\-]\s+([0-9]{3,4}p|[0-9]K)\z/u', $name, $m))
        list($label, $q) = array($m[1], $m[2]);
    else if (preg_match('/^(.*\S)\s*\x{300C}([^\x{300D}]{1,20})\x{300D}\z/u', $name, $m))
        list($label, $q) = array($m[1], mel_lp_badge_q($m[2]));
    else
        $label = $name;
    return array('name' => $name !== '' ? $name : $path, 'label' => $label !== '' ? $label : $path, 'q' => $q,
        'url' => $url, 'path' => $path, 'index' => isset($o['index']) && is_int($o['index']) ? $o['index'] : 0,
        'pos' => $pos, 'rch' => isset($o['rch']) && $o['rch'] === true);
}

// A quality badge ("4K" of the source "vkmovie 「4K」" of events, the name "FHD" of an item of a film) -> as
// a row shows it: "2160p", "4K" as they are; the badges 4K, 2K, FHD, HD, SD "4K", "1440p", "1080p", "720p", "SD";
// '' for another one.
/**
 * @param string $q
 * @return string
 */
function mel_lp_badge_q($q)
{
    $q = trim($q);
    $by = array('4K' => '4K', '2K' => '1440p', 'FHD' => '1080p', 'HD' => '720p', 'SD' => 'SD');
    $k = strtoupper($q);
    if (isset($by[$k]))
        return $by[$k];
    return preg_match('/^(?:[0-9]{3,4}p|[0-9]K)\z/', $q) ? $q : '';
}

// The path of a balancer in the link of its source ("phantom" of
// http://host/lite/phantom): what "Continue" asks again without events, '' for none.
/**
 * @param string $url
 * @return string
 */
function mel_lp_path($url)
{
    $path = (string) parse_url($url, PHP_URL_PATH);
    $b = basename($path);
    return mel_lp_path_ok($b, MEL_LP_NAME_MAX) ? $b : '';
}

// $p is a path of a balancer of 1 to $max characters of MEL_LP_PATH_CHARS.
/**
 * @param string $p
 * @param int $max
 * @return bool
 */
function mel_lp_path_ok($p, $max)
{
    return preg_match('/^[' . MEL_LP_PATH_CHARS . ']{1,' . $max . '}\z/', $p) === 1;
}

// A source of balancer path $path (mel_lp_path) on Lampac $base, as events
// would give it (its label the path with a capital: events gives the name):
// "Continue" asks it alone. null for a bad path.
/**
 * @param string $base
 * @param string $path
 * @return MelLpSource|null
 */
function mel_lp_source_of($base, $path)
{
    if ($base === '' || !mel_lp_path_ok($path, MEL_LP_NAME_MAX))
        return null;
    return array('name' => $path, 'label' => ucfirst($path), 'q' => '', 'url' => "$base/lite/$path", 'path' => $path,
        'index' => 0, 'pos' => 0);
}

// The sources Lampac has found on this Dune, for all titles (lampac_sources of settings.json, the window
// "Источники…" of online_sources.php), as stored: in their order, each path (mel_lp_src_path_ok), name
// (mel_lp_src_name; '' - the path, cut so too) and on (not a bool - true); the first of a path kept, at most
// MEL_LP_SEEN_MAX; not a list - none.
/**
 * @param mixed $v
 * @return list<MelLpChoice>
 */
function mel_lp_srcs_ok($v)
{
    $out = array();
    foreach (is_array($v) ? $v : array() as $x)
    {
        $p = is_array($x) && isset($x['path']) && is_string($x['path']) ? $x['path'] : '';
        if (!mel_lp_src_path_ok($p) || isset($out[$p]) || count($out) >= MEL_LP_SEEN_MAX)
            continue;
        $name = mel_lp_src_name(isset($x['name']) ? $x['name'] : '');
        $out[$p] = array('path' => $p, 'name' => $name !== '' ? $name : mel_lp_src_name($p),
            'on' => !isset($x['on']) || $x['on'] !== false);
    }
    return array_values($out);
}

// $p is a path of a source of lampac_sources: of a balancer (mel_lp_path_ok) beginning with a letter or a digit
// (off, "--x" would be the line "---x" of the file of the window, read as its "---").
/**
 * @param string $p
 * @return bool
 */
function mel_lp_src_path_ok($p)
{
    return mel_lp_path_ok($p, MEL_LP_NAME_MAX) && preg_match('/^[A-Za-z0-9]/', $p) === 1;
}

// The name of a source of lampac_sources: mel_lp_text, at most MEL_LP_SEEN_NAME_MAX characters.
/**
 * @param mixed $v
 * @return string
 */
function mel_lp_src_name($v)
{
    $v = mel_lp_text($v);
    return mb_strlen($v, 'UTF-8') > MEL_LP_SEEN_NAME_MAX ? mb_substr($v, 0, MEL_LP_SEEN_NAME_MAX, 'UTF-8') : $v;
}

// Items $list of events, added to the sources $have of the search, $gone its
// items hidden (a key of the item => the reason of mel_lp_source): none
// twice, by link - a life list comes again whole. An item hidden by show false
// that comes with show true later is a source (a server may send all its items
// at every /lifeevents and turn show on as its balancers answer). ->
// array(the sources by index, then by arrival; the items hidden).
/**
 * @param mixed $list
 * @param list<MelLpSource> $have
 * @param array<string, string> $gone
 * @return array{list<MelLpSource>, array<string, string>}
 */
function mel_lp_sources($list, $have, $gone)
{
    $by = array();
    foreach ($have as $s)
        $by[$s['url']] = $s;
    foreach (is_array($list) ? array_values($list) : array() as $o)
    {
        $s = mel_lp_source($o, count($by) + count($gone));
        if (is_string($s))
        {
            $k = is_array($o) && isset($o['url']) && is_string($o['url']) ? $o['url'] : md5(serialize($o));
            if (!isset($by[$k]) && !isset($gone[$k]))
                $gone[$k] = $s;
        }
        else if (!isset($by[$s['url']]) && (!isset($gone[$s['url']]) || $gone[$s['url']] === 'show') &&
            count($by) < MEL_LP_SOURCES_MAX)
        {
            unset($gone[$s['url']]);
            $by[$s['url']] = $s;
        }
    }
    $out = array_values($by);
    usort($out, function ($a, $b)
    {
        return $a['index'] !== $b['index'] ? ($a['index'] < $b['index'] ? -1 : 1) : $a['pos'] - $b['pos'];
    });
    return array($out, $gone);
}

// The reason and detail of a reply of Lampac refused: an error object of its JSON $j (rch, accsdb), HTTP $code not
// 200, $j not JSON (detail 'not JSON') -> array(why, detail), null: none of these. $rch: rch is a reason of its
// own (events: not).
/**
 * @param int $code
 * @param array<mixed>|null $j
 * @param bool $rch
 * @return array{string, string}|null
 */
function mel_lp_fail($code, $j, $rch = true)
{
    if ($rch && is_array($j) && !empty($j['rch']))
        return array('rch', '');
    if (is_array($j) && !empty($j['accsdb']))
        return array('accsdb', mel_lp_text(isset($j['msg']) ? $j['msg'] : ''));
    if ($code !== 200)
        return array('http', strval($code));
    if ($j === null)
        return array('not_lampac', 'not JSON');
    return null;
}

// The list of sources of a reply $j of events that is a list at once (a Lampac that has no life): a list of items, an
// empty one, or its "online" list -> array; null: not one.
/**
 * @param array<mixed>|null $j
 * @return array<mixed>|null
 */
function mel_lp_events_list($j)
{
    if (!is_array($j))
        return null;
    if (isset($j['online']) && is_array($j['online']))
        return $j['online'];
    return isset($j[0]) || $j === array() ? $j : null;
}

// The reason of a reply of events that is not its list: an error object of
// Lampac (accsdb) or not JSON.
/**
 * @param MelLpReply $r
 * @param array<mixed>|null $j
 * @return array{string, string}
 */
function mel_lp_events_why($r, $j)
{
    if ($r['err'] !== '')
        return array('down', $r['err']);
    if ($r['code'] === 403)
        return array('forbidden', '');
    $f = mel_lp_fail($r['code'], $j, false);
    return $f !== null ? $f : array('not_lampac', 'no list');
}

// A new search of title $p (mel_lp_title, its ids by mel_lp_externalids) in
// Lampac $base: events in the life mode (Lampac asks the balancers itself,
// its answers come by mel_lp_search_step). -> the state of the search
// (MelLpSearch), kept by the caller between the ticks and given to the next
// step: base, q (the query of the title; its title the one of Lampac when events gives one), mode (life: /lifeevents next; plain:
// one events without life next, Lampac has no life mode), memkey, seen
// (items of /lifeevents had), t0 (its start, mel_lp_now), sources (by index;
// MelLpSource: name, label, q, url, path (mel_lp_path of url), index, pos), gone (items hidden:
// a key => show or bad), hidden (their counts by reason), tasks and pending (of the last
// /lifeevents), shown (its items of show not false when all its tasks came and no pending was sent, -1 not so), fails (/lifeevents of no answer in a row), done, capped (the
// time of the search ran out), why and detail (a reason, '' none: the search
// failed only if no source came), title (the title of Lampac in q, '' none). One search at a time: two events at once
// make Lampac answer 500.
/**
 * @param string $base
 * @param MelLpTitle $p
 * @return MelLpSearch
 */
function mel_lp_search_start($base, $p)
{
    $st = array('base' => $base, 'q' => mel_lp_query($p), 'mode' => 'life', 'memkey' => '', 'seen' => 0,
        't0' => mel_lp_now(), 'sources' => array(), 'gone' => array(),
        'hidden' => array('show' => 0, 'bad' => 0),
        'tasks' => 0, 'pending' => 0, 'shown' => -1, 'fails' => 0, 'done' => false, 'capped' => false, 'why' => '',
        'detail' => '', 'title' => '');
    mel_lp_log("search: {$p['id']}/{$p['imdb_id']}/{$p['kinopoisk_id']}, serial {$p['serial']}", $base);
    $r = mel_lp_ask($base, "$base/lite/events?" . mel_lp_query($p, array('life' => 'true')), MEL_LP_CONNECT, MEL_LP_STEP,
        MEL_LP_MAX_BYTES);
    $j = $r['err'] === '' && $r['code'] === 200 ? mel_lp_json($r['body']) : null;
    if ($j !== null && isset($j['memkey']) && is_string($j['memkey']) && preg_match('/^[A-Za-z0-9_\-]{1,200}\z/', $j['memkey']))
    {
        $st['memkey'] = $j['memkey'];
        // A title of ja, ko, zh or cn in hieroglyphs or hangul: Lampac 1.90.1 asks the balancers by its English name of
        // TMDB and sends it back (fix_title; null none), Lampa asks them by it too (title of the card, online.js).
        $fix = isset($j['title']) && is_string($j['title']) ? mel_lp_text($j['title']) : '';
        if ($fix !== '' && $fix !== $p['title'])
        {
            $p['title'] = $fix;
            $st['q'] = mel_lp_query($p);
            $st['title'] = $fix;
        }
        mel_lp_log(sprintf('events: life%s, %.2f s', $fix !== '' ? ', the title of Lampac' : '', mel_lp_now() - $st['t0']),
            $base);
        return $st;
    }
    // A list at once: a Lampac that does not know life answered without it.
    $list = mel_lp_events_list($j);
    if ($list !== null)
        return mel_lp_search_end(mel_lp_search_add($st, $list));
    // Errors and refusals: no point asking without life.
    if ($j === null || !empty($j['accsdb']))
    {
        list($st['why'], $st['detail']) = mel_lp_events_why($r, $j);
        return mel_lp_search_end($st);
    }
    $st['mode'] = 'plain';
    mel_lp_log(sprintf('events: no life, %.2f s', mel_lp_now() - $st['t0']), $base);
    return $st;
}

// Items $list of events added to the sources of search $st.
/**
 * @param MelLpSearch $st
 * @param mixed $list
 * @return MelLpSearch
 */
function mel_lp_search_add($st, $list)
{
    list($st['sources'], $st['gone']) = mel_lp_sources($list, $st['sources'], $st['gone']);
    $n = array_count_values($st['gone']);
    $st['hidden'] = array('show' => isset($n['show']) ? $n['show'] : 0, 'bad' => isset($n['bad']) ? $n['bad'] : 0);
    return $st;
}

// Search $st done, logged: sources, the hidden, its time.
/**
 * @param MelLpSearch $st
 * @return MelLpSearch
 */
function mel_lp_search_end($st)
{
    $st['done'] = true;
    $h = $st['hidden'];
    mel_lp_log(sprintf('search: %d sources (hidden: show %d, bad %d)%s%s, %.2f s', count($st['sources']),
        $h['show'], $h['bad'], $st['capped'] ? ', out of time' : '',
        $st['why'] !== '' ? ", {$st['why']}" . mel_lp_log_detail($st['why'], $st['detail'], ' (%s)') : '',
        mel_lp_now() - $st['t0']), $st['base']);
    return $st;
}

// One step of search $st (mel_lp_search_start), a tick of the window: life -
// one /lifeevents (up to MEL_LP_STEP s) with what came so far; plain - the one
// events without life (up to the time of the search left). Done at ready, or
// when all its tasks came (online of tasks items: a server may not send ready) -
// with pending, none pending (Lampac); with no pending, the items of show true
// the same at two /lifeevents in a row (a server may send all its items at once
// and turn show on later; then a /lifeevents of no answer in time is the end too),
// at MEL_LP_SEARCH_MAX s from the start (capped), at a
// failure; a /lifeevents of no answer is asked once more at the next step (a
// slow server holds one over 3 s at times), a second one in a row is the
// failure. -> the new state. A done search is returned as it is.
/**
 * @param MelLpSearch $st
 * @return MelLpSearch
 */
function mel_lp_search_step($st)
{
    if ($st['done'])
        return $st;
    $left = MEL_LP_SEARCH_MAX - (mel_lp_now() - $st['t0']);
    if ($left < MEL_LP_REPLY_MIN)
    {
        $st['capped'] = true;
        return mel_lp_search_end($st);
    }
    if ($st['mode'] === 'plain')
    {
        $r = mel_lp_ask($st['base'], "{$st['base']}/lite/events?{$st['q']}", MEL_LP_CONNECT, (int) ceil($left),
            MEL_LP_MAX_BYTES);
        $j = $r['err'] === '' && $r['code'] === 200 ? mel_lp_json($r['body']) : null;
        $list = mel_lp_events_list($j);
        if ($list !== null)
            return mel_lp_search_end(mel_lp_search_add($st, $list));
        list($st['why'], $st['detail']) = mel_lp_events_why($r, $j);
        return mel_lp_search_end($st);
    }
    $r = mel_lp_ask($st['base'], "{$st['base']}/lifeevents?" . mel_lp_query(array('memkey' => $st['memkey'],
        'seen' => strval($st['seen']))), MEL_LP_CONNECT, (int) min(MEL_LP_STEP, ceil($left)), MEL_LP_MAX_BYTES);
    $j = $r['err'] === '' && $r['code'] === 200 ? mel_lp_json($r['body']) : null;
    if ($j === null || !isset($j['online']) || !is_array($j['online']))
    {
        // All came, no pending: a server holds /lifeevents till news (over the time of the call) - the end, no reason.
        if ($st['shown'] >= 0 && mel_lp_timed_out($r['err']))
        {
            mel_lp_log(sprintf('lifeevents: %s, all came, the end, %.2f s', $r['err'], mel_lp_now() - $st['t0']), $st['base']);
            return mel_lp_search_end($st);
        }
        if ($r['err'] !== '' && $st['fails'] < 1)
        {
            $st['fails']++;
            mel_lp_log(sprintf('lifeevents: %s, asked again, %.2f s', $r['err'], mel_lp_now() - $st['t0']), $st['base']);
            return $st;
        }
        list($st['why'], $st['detail']) = mel_lp_events_why($r, $j);
        return mel_lp_search_end($st);
    }
    $st['fails'] = 0;
    // online is the whole list so far (Lampac 1.90.1); seen: how many came.
    $st = mel_lp_search_add($st, $j['online']);
    $st['seen'] = max($st['seen'], count($j['online']));
    $st['tasks'] = isset($j['tasks']) && is_int($j['tasks']) ? $j['tasks'] : 0;
    $st['pending'] = isset($j['pending']) && is_array($j['pending']) ? count($j['pending']) : 0;
    $all = $st['tasks'] > 0 && count($j['online']) >= $st['tasks'];
    $on = 0;
    foreach ($j['online'] as $o)
    {
        if (!is_array($o) || !isset($o['show']) || $o['show'] !== false)
            $on++;
    }
    $was = $st['shown'];
    $hasp = isset($j['pending']) && is_array($j['pending']);
    $st['shown'] = $all && !$hasp ? $on : -1;
    if (!empty($j['ready']) || ($all && ($hasp ? $st['pending'] === 0 : $was === $on)))
        return mel_lp_search_end($st);
    if (MEL_LP_SEARCH_MAX - (mel_lp_now() - $st['t0']) < MEL_LP_REPLY_MIN)
    {
        $st['capped'] = true;
        return mel_lp_search_end($st);
    }
    return $st;
}

// --- "call" and the link.

// Reply $j of "call" of episode $e of season $s (spec §5.3 p. 4: Phantom in the player of Lampa
// played E1 for E2, VeoVeo always S1E1) -> array(why: '' or season_list (a list of episodes, not
// one link: data[] of more than one item, playlist[], type episode or season) or other_episode (e
// or s of the reply, or "(N серия)" at the end of its title, of another episode; detail: which),
// detail). Lampac 1.90.1 sends none of these in a reply of "call" (Phantom, HDVB, VideoHUB,
// AniDub, 16.11.2026): only a plain case is caught, the episode in the stream is not seen.
/**
 * @param array<mixed> $j
 * @param int $s
 * @param int $e
 * @return array{string, string}
 */
function mel_lp_call_ep($j, $s, $e)
{
    $type = mel_lp_str($j, 'type');
    if ((isset($j['data']) && is_array($j['data']) && count($j['data']) > 1) ||
        (isset($j['playlist']) && is_array($j['playlist'])) || $type === 'episode' || $type === 'season')
        return array('season_list', $type !== '' ? $type : (isset($j['playlist']) ? 'playlist' : 'data'));
    $je = mel_lp_num(isset($j['e']) ? $j['e'] : null);
    $js = mel_lp_num(isset($j['s']) ? $j['s'] : null);
    if ($je >= 0 && $je !== $e)
        return array('other_episode', "e $je");
    if ($s > 0 && $js > 0 && $js !== $s)
        return array('other_episode', "s $js");
    if (preg_match('/\(([0-9]{1,5}) серия\)\s*\z/u', mel_lp_text(mel_lp_str($j, 'title')), $m) && intval($m[1]) !== $e)
        return array('other_episode', "title {$m[1]}");
    return array('', '');
}

// "call" of row link $url (a row of method call; by ENTER only): its reply
// {"method":"play","url":...} -> array(url: the link (by quality, mel_lp_qual_best; '' on a failure), qual:
// quality => link, why: '' or the reason (MelLpWhy codes: down, http, rch,
// accsdb, not_lampac, no_link, method; of an episode $e > 0 of season $s also
// season_list and other_episode, mel_lp_call_ep), detail, tries). A failure, an empty
// link or HTTP 416 (Filmix answers it every other time) -> one more try after
// $pause us; not when the failure came from the cache of Lampac
// (X-Invoke-Cache: HIT: it keeps errors) nor for rch, accsdb and another
// episode. $total s for both tries.
/**
 * @param string $base
 * @param string $url
 * @param int $total
 * @param int $pause
 * @param int $s
 * @param int $e
 * @return MelLpLink
 */
function mel_lp_call($base, $url, $total = MEL_LP_CALL_MAX, $pause = MEL_LP_CALL_PAUSE, $s = 0, $e = 0)
{
    $t0 = mel_lp_now();
    if (!preg_match('/[?&]rjson=/i', $url))
        $url = mel_lp_url($url, 'rjson=true');
    $out = array('url' => '', 'qual' => array(), 'why' => '', 'detail' => '', 'tries' => 0);
    while (true)
    {
        $left = (int) floor($total - (mel_lp_now() - $t0));
        if ($left < MEL_LP_REPLY_MIN)
            break;
        $out['tries']++;
        $r = mel_lp_ask($base, $url, min(MEL_LP_CONNECT, $left), $left, MEL_LP_MAX_BYTES);
        $j = $r['err'] === '' ? mel_lp_json($r['body']) : null;
        $ep = $e > 0 && is_array($j) ? mel_lp_call_ep($j, $s, $e) : array('', '');
        $again = true;
        $f = $r['err'] !== '' ? array('down', $r['err']) : mel_lp_fail($r['code'], $j);
        if ($f !== null)
            list($out['why'], $out['detail'], $again) = array($f[0], $f[1], $f[0] !== 'rch' && $f[0] !== 'accsdb');
        else if ($ep[0] !== '')
            list($out['why'], $out['detail'], $again) = array($ep[0], $ep[1], false);
        else if (mel_lp_str($j, 'method') !== '' && mel_lp_str($j, 'method') !== 'play')
            list($out['why'], $out['detail'], $again) = array('method', mel_lp_text(mel_lp_str($j, 'method')), false);
        else
        {
            $out['qual'] = mel_lp_quals(isset($j['quality']) ? $j['quality'] : null);
            $raw = isset($j['url']) ? $j['url'] : null;
            $out['url'] = mel_lp_qual_best(mel_lp_link_ok($raw), $out['qual']);
            if ($out['url'] === '' && $out['qual'])
                $out['url'] = reset($out['qual']);
            if ($out['url'] === '' && mel_lp_too_long($raw) !== '')
                list($out['why'], $out['detail'], $again) = array('long', mel_lp_too_long($raw), false);
            else
                list($out['why'], $out['detail']) = $out['url'] !== '' ? array('', '') : array('no_link', '');
        }
        if ($out['why'] === '' || !$again || $r['hit'] || $out['tries'] > 1)
            break;
        mel_lp_wait($pause);
    }
    if ($out['tries'] === 0)
        list($out['why'], $out['detail']) = array('down', 'no time');
    mel_lp_log(sprintf('call: %s%s, %d tries, %.2f s', $out['why'] !== '' ? $out['why'] : 'link',
        mel_lp_log_detail($out['why'], $out['detail'], ' (%s)'), $out['tries'], mel_lp_now() - $t0), $base);
    return $out;
}

// The mirrors of a link: its parts joined by " or ", in order, those that are
// links, the first MEL_LP_MIRRORS_MAX parts only.
/**
 * @param string $url
 * @return list<string>
 */
function mel_lp_links($url)
{
    $out = array();
    foreach (array_slice(explode(' or ', $url, MEL_LP_MIRRORS_MAX + 1), 0, MEL_LP_MIRRORS_MAX) as $u)
    {
        $u = mel_lp_link1(trim($u));
        if ($u !== '')
            $out[] = $u;
    }
    return $out;
}

// The first variant of master playlist $body ('' none in it) as the player
// asks it: relative to the playlist $url.
/**
 * @param string $url
 * @param string $body
 * @return string
 */
function mel_lp_variant($url, $body)
{
    $inf = false;
    foreach (preg_split('/\r?\n/', $body) as $line)
    {
        $line = trim($line);
        if (strpos($line, '#EXT-X-STREAM-INF') === 0)
            $inf = true;
        else if ($inf && $line !== '' && $line[0] !== '#')
        {
            if (preg_match('~^[a-z][a-z0-9+.\-]*://~i', $line))
                return $line;
            if ($line[0] === '/')
                return (string) preg_replace('~^([a-z]+://[^/]+).*\z~is', '$1', $url) . $line;
            return (string) preg_replace('~[^/?#]*(?:[?#].*)?\z~s', '', $url) . $line;
        }
    }
    return '';
}

// A check of a link $url -> MelLpCheck: its class (stream, bad, unclear), why (MelLpWhy codes or '' for stream),
// detail, hls, no_seek.
/**
 * @param string $class
 * @param string $url
 * @param string $why
 * @param string $detail
 * @param bool $hls
 * @param bool $no_seek
 * @return MelLpCheck
 */
function mel_lp_check_new($class, $url, $why, $detail = '', $hls = false, $no_seek = false)
{
    return array('class' => $class, 'url' => $url, 'why' => $why, 'detail' => $detail, 'hls' => $hls,
        'no_seek' => $no_seek);
}

// The verdict of a head of a link: what $url ($code, the first bytes $body)
// is -> array(class: stream, bad or unclear (the check tells nothing: no
// answer), why (MelLpWhy codes: long_variant, not_hls, html, http, down;
// '' for stream), detail, hls, no_seek: a file that answered 200 to a Range
// (rewinding may not work)).
/**
 * @param string $url
 * @param int $code
 * @param string $body
 * @param bool $hls
 * @return MelLpCheck
 */
function mel_lp_head_class($url, $code, $body, $hls)
{
    $out = mel_lp_check_new('bad', $url, '', '', $hls);
    $b = ltrim(substr($body, 0, 3) === "\xEF\xBB\xBF" ? substr($body, 3) : $body);
    if ($code !== 200 && $code !== 206)
        list($out['why'], $out['detail']) = array('http', strval($code));
    else if ($hls && strpos($b, '#EXTM3U') !== 0)
        $out['why'] = $b !== '' && $b[0] === '<' ? 'html' : 'not_hls';
    else if (!$hls && $b !== '' && $b[0] === '<')
        $out['why'] = 'html';
    else if ($hls && strlen(mel_lp_variant($url, $body)) > MEL_LP_LINK_MAX)
        list($out['why'], $out['detail']) = array('long_variant', strval(strlen(mel_lp_variant($url, $body))));
    else
        list($out['class'], $out['no_seek']) = array('stream', !$hls && $code === 200);
    return $out;
}

// The check of link $url before the player (by ENTER only): its mirrors (" or
// ") in turn, the first that plays wins. A mirror over MEL_LP_LINK_MAX bytes
// is not asked (long). HLS (.m3u8 in the path, or a head of "#"): GET of its
// first MEL_LP_HLS_HEAD bytes, 200/206 and #EXTM3U, the first variant of a
// master playlist not longer either; a file: Range 0-0, 206, or 200 with
// no_seek. -> mel_lp_head_class of the mirror that plays; else of the first
// unclear one (no answer: the caller may play it, as mel_precheck), else of
// the first one. $total s for all: with no time left the rest is not tried.
/**
 * @param string $base
 * @param string $url
 * @param int $total
 * @return MelLpCheck
 */
function mel_lp_check($base, $url, $total = MEL_LP_CHECK_MAX)
{
    $t0 = mel_lp_now();
    $first = null;
    $unclear = null;
    $links = mel_lp_links($url);
    foreach ($links as $i => $u)
    {
        $left = (int) floor($total - (mel_lp_now() - $t0));
        $stop = false;
        if (strlen($u) > MEL_LP_LINK_MAX)
            $c = mel_lp_check_new('bad', $u, 'long', strval(strlen($u)));
        else if ($left < MEL_LP_REPLY_MIN)
        {
            $c = mel_lp_check_new('unclear', $u, 'down', 'no time');
            $stop = true;
        }
        else
        {
            $each = min(MEL_LP_CHECK_EACH, $left);
            $hls = (bool) preg_match('~\.m3u8?(?:[?#]|\z)~i', $u);
            $err = '';
            list($code, $body) = mel_http_range($u, $hls ? MEL_LP_HLS_HEAD : 1, $err, min(MEL_LP_CONNECT, $each), $each);
            // A file of "#": a playlist after all (a link without .m3u8, a redirect to one).
            if (!$hls && $err === '' && $body === '#')
            {
                $hls = true;
                list($code, $body) = mel_http_range($u, MEL_LP_HLS_HEAD, $err, min(MEL_LP_CONNECT, $each), $each);
            }
            if ($err !== '' && $code === 0)
                $c = mel_lp_check_new('unclear', $u, 'down', $err, $hls);
            else
                $c = mel_lp_head_class($u, $code, $body, $hls);
        }
        mel_lp_log(sprintf('check %d/%d: %s%s%s, %d bytes', $i + 1, count($links), $c['class'],
            $c['why'] !== '' ? " {$c['why']}" : '', $c['detail'] !== '' ? " ({$c['detail']})" : '', strlen($u)), $base);
        if ($c['class'] === 'stream')
            return $c;
        if ($c['class'] === 'unclear' && $unclear === null)
            $unclear = $c;
        if ($first === null)
            $first = $c;
        if ($stop)
            break;
    }
    if ($unclear !== null)
        return $unclear;
    return $first !== null ? $first : mel_lp_check_new('bad', '', 'no_link', '');
}

// --- The watch history.

// The key of a row in the uid of the watch history ("aio:<dune_id>:<s>:<e>:<key>"):
// "lp-<path>-<8 hex of the voice>", e.g. lp-phantom-5f2a91c0, the path of the
// balancer as mel_lp_path ("Continue" and the mark ask it again; not the field
// "balanser" of events): no ':', may have '-', the hex is the last 8 after the
// last '-'. Never "m" nor a number; the same for the same balancer and voice (no
// link or token of Lampac in it: those expire). A bad path or one longer than
// MEL_LP_KEY_PATH_MAX: "lp--<hex>", no balancer to ask. No voice: the 8 hex of
// quality $q and $n, the number of the row among those of the balancer without a
// voice of that quality (three Phantom rows without one: three keys, the same at
// the next reply). A row of a movie only: an episode takes mel_lp_season_key.
/**
 * @param string $path
 * @param string $voice
 * @param string $q
 * @param int $n
 * @return string
 */
function mel_lp_key($path, $voice, $q = '', $n = 0)
{
    $p = mel_lp_path_ok($path, MEL_LP_KEY_PATH_MAX) ? $path : '';
    $v = trim($voice);
    return "lp-$p-" . substr(md5($v !== '' ? $v : "\n" . trim($q) . "\n$n"), 0, 8);
}

// The key of an episode of a serial (spec §7): as mel_lp_key, the 8 hex of $voice, the name of the
// voice of the season (mel_lp_text of the name of the item of voice[] the episodes of the reply are
// of, the active one), not "translate" of the episode; '' for a serial without voices: md5("").
// One key for each episode of that voice of the season (no $q, no number of a row): the next
// episode (lampac_next:) and "Continue" take the hex of the key (mel_lp_key_parse) and find the
// voice again among voice[] of the season by mel_lp_season_key of each name, e.g.
// aio:<dune_id>:1:3:lp-phantom-5f2a91c0; no link or t=<id> of the voice in the key. A voice of the
// same name in a movie: the same hex.
/**
 * @param string $path
 * @param string $voice
 * @return string
 */
function mel_lp_season_key($path, $voice)
{
    $p = mel_lp_path_ok($path, MEL_LP_KEY_PATH_MAX) ? $path : '';
    return "lp-$p-" . substr(md5(trim($voice)), 0, 8);
}

// A key of mel_lp_key or mel_lp_season_key -> array(path of the balancer, '' none; 8 hex), null for
// another one.
/**
 * @param mixed $key
 * @return array{string, string}|null
 */
function mel_lp_key_parse($key)
{
    if (!is_string($key) || !preg_match('/^lp-([' . MEL_LP_PATH_CHARS . ']{0,' . MEL_LP_KEY_PATH_MAX . '})-([0-9a-f]{8})\z/',
        $key, $m))
        return null;
    return array($m[1], $m[2]);
}

// Row $row is of voice hex $hex (of mel_lp_key_parse): "Continue" finds its voice (or its row
// without one) again.
/**
 * @param MelLpRow $row
 * @param string $hex
 * @return bool
 */
function mel_lp_voice_is($row, $hex)
{
    $k = mel_lp_key_parse($row['key']);
    return $k !== null && $k[1] === $hex;
}
