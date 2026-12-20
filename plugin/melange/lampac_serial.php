<?php
// The serials of the balancers of Lampac ("Онлайн", the client: lampac.php): a
// season of a balancer, its voices and episodes (mel_lp_season*, mel_lp_serial,
// mel_lp_eps*, mel_lp_find*, mel_lp_voice*), the query and its best quality
// (mel_lp_maxq, mel_lp_q_num, mel_lp_q_best). No firmware API, no screens: the
// plugin and the settings page call it. Needs lampac.php (its constants,
// requests mel_lp_ask and helpers) and lampac_poll.php (mel_lp_parse, mel_lp_str
// and others); a log line only through mel_log, if there is one. PHP 5.3.6.
// Types in the PHPDoc (MelLpSeason, MelLpRow and others): phpstan-types.neon.

// --- Serials (spec §5.2, §5.3): a season of a balancer, its voices and episodes.

// A number of a season or an episode of a reply: an int 0-99999 or its digits, -1 for another value.
/**
 * @param mixed $v
 * @return int
 */
function mel_lp_num($v)
{
    if (is_int($v))
        return $v >= 0 && $v <= 99999 ? $v : -1;
    return is_string($v) && preg_match('/^[0-9]{1,5}\z/', $v) ? intval($v) : -1;
}

// The link of season $s in reply $j of a balancer without s (type season: data[] of {method link,
// id, url, name "1 сезон"}): the item of id $s, else the first of a name "<s> ..."; '' for none.
// Lampac gives a season by this link only: AniDub has its page (u=) in it, Filmix its postid, the
// title query with &s=N alone gets 503 from AniDub (Lampac 1.90.1, 16.11.2026).
/**
 * @param array<mixed> $j
 * @param int $s
 * @return string
 */
function mel_lp_season_link($j, $s)
{
    $by_name = '';
    foreach (isset($j['data']) && is_array($j['data']) ? $j['data'] : array() as $x)
    {
        if (!is_array($x))
            continue;
        $u = strlen(mel_lp_str($x, 'url')) <= MEL_LP_LINK_MAX ? mel_lp_link1(mel_lp_str($x, 'url')) : '';
        if ($u === '')
            continue;
        if (mel_lp_num(isset($x['id']) ? $x['id'] : null) === $s)
            return $u;
        if ($by_name === '' && preg_match('/^\s*([0-9]{1,5})(?:\s|\z)/u', mel_lp_text(mel_lp_str($x, 'name')), $m) &&
            intval($m[1]) === $s)
            $by_name = $u;
    }
    return $by_name;
}

// Reply $j of a season (type episode) of source $src on Lampac $base, asked by link $url ->
// MelLpSeason: url ($url), voices (voice[]: name (mel_lp_text), url (its season), active (true
// strictly, of the first such alone); a voice without a name or a link, or of a name twice, left
// out; MEL_LP_VOICES_MAX at most; the stub of Filmix (mel_lp_blocked by its name) left out, blocked
// true), eps (data[]: MelLpEp - s and e (mel_lp_num; -1 s none), name,
// what mel_lp_item gives; an item of no number e or of s and e twice left out, MEL_LP_EPS_MAX at most, in the order of the reply), quality (maxquality
// of the reply, else the best of the quality of its episodes (Vibix), else the quality of the source), why and
// detail '' (mel_lp_season_reply sets them); no voice[]: tracks - by the number of an episode the names of its
// details, once each, MEL_LP_TRACKS_MAX at most (none: no key); no tracks either: voice - the translate of all its
// episodes when one (none: no key), the name of its one row (mel_lp_season_rows).
/**
 * @param MelLpSource $src
 * @param array<mixed> $j
 * @param string $url
 * @param string $base
 * @return MelLpSeason
 */
function mel_lp_season($src, $j, $url, $base = '')
{
    $q = mel_lp_maxq($j);
    $out = array('url' => $url, 'voices' => array(), 'eps' => array(), 'quality' => $q !== '' ? $q : $src['q'],
        'why' => '', 'detail' => '');
    $names = array();
    $active = false;
    foreach (isset($j['voice']) && is_array($j['voice']) ? $j['voice'] : array() as $v)
    {
        if (!is_array($v) || count($out['voices']) >= MEL_LP_VOICES_MAX)
            continue;
        $name = mel_lp_text(mel_lp_str($v, 'name'));
        if (mel_lp_blocked(array('voice_name' => $name)))
        {
            $out['blocked'] = true;
            continue;
        }
        $u = strlen(mel_lp_str($v, 'url')) <= MEL_LP_LINK_MAX ? mel_lp_link1(mel_lp_str($v, 'url')) : '';
        if ($name === '' || $u === '' || isset($names[$name]))
            continue;
        $names[$name] = true;
        $on = !$active && isset($v['active']) && $v['active'] === true;
        $active = $active || $on;
        $out['voices'][] = array('name' => $name, 'url' => $u, 'active' => $on);
    }
    $seen = array();
    foreach (isset($j['data']) && is_array($j['data']) ? $j['data'] : array() as $x)
    {
        if (count($out['eps']) >= MEL_LP_EPS_MAX)
            break;
        $e = is_array($x) ? mel_lp_num(isset($x['e']) ? $x['e'] : null) : -1;
        $es = is_array($x) ? mel_lp_num(isset($x['s']) ? $x['s'] : null) : -1;
        // e 0: a special or a trailer, no episode of the card.
        if ($e < 1 || isset($seen["$es:$e"]))
            continue;
        $seen["$es:$e"] = true;
        $out['eps'][] = array('s' => $es, 'e' => $e,
            'name' => mel_lp_text(mel_lp_str($x, 'name'))) + mel_lp_item($src, $x, $base);
    }
    if ($q === '')
    {
        $qs = array();
        foreach ($out['eps'] as $x)
            $qs = array_merge($qs, array_keys($x['qual']));
        $best = mel_lp_q_best($qs);
        if (mel_lp_q_num($best) > 0)
            $out['quality'] = $best;
    }
    // No voice[] (Collaps): the voices are the tracks of one HLS, named by details of each episode.
    if (!$out['voices'])
    {
        $by = array();
        foreach (isset($j['data']) && is_array($j['data']) ? $j['data'] : array() as $x)
        {
            $e = is_array($x) ? mel_lp_num(isset($x['e']) ? $x['e'] : null) : -1;
            if ($e < 1 || isset($by[$e]) || count($by) >= MEL_LP_EPS_MAX)
                continue;
            $tracks = array();
            foreach (explode(',', mel_lp_str($x, 'details')) as $t)
            {
                $t = mel_lp_text($t);
                if ($t !== '' && count($tracks) < MEL_LP_TRACKS_MAX)
                    $tracks[$t] = true;
            }
            if ($tracks)
                $by[$e] = array_map('strval', array_keys($tracks));
        }
        if ($by)
            $out['tracks'] = $by;
        $one = array();
        foreach ($by ? array() : (isset($j['data']) && is_array($j['data']) ? $j['data'] : array()) as $x)
        {
            if (is_array($x) && mel_lp_num(isset($x['e']) ? $x['e'] : null) >= 1)
                $one[mel_lp_text(mel_lp_str($x, 'translate'))] = true;
        }
        if (count($one) === 1 && key($one) !== '')
            $out['voice'] = strval(key($one));
    }
    return $out;
}

// maxquality of item $j of a reply, a bare number of lines ("1080" of ZetflixDB) as "1080p": mel_lp_q_num keeps "1080" no
// quality (a name as a voice).
/**
 * @param array<mixed> $j
 * @return string
 */
function mel_lp_maxq($j)
{
    $q = mel_lp_text(mel_lp_str($j, 'maxquality'));
    return preg_match('/^[0-9]{3,4}\z/', $q) ? $q . 'p' : $q;
}

// The number of quality $q ("1080p", "1080p60", "2K", "4K"; by its first word: "2160p HEVC", "4K HDR"): its lines,
// 0 for none. The one rule of a quality of a string: links, the quality of a season, a name as a voice, the badges.
/**
 * @param string $q
 * @return int
 */
function mel_lp_q_num($q)
{
    $w = explode(' ', trim($q));
    $q = $w[0];
    $k = array('2' => 1440, '4' => 2160, '8' => 4320);
    if (preg_match('/^([0-9])K\z/i', $q, $m))
        return isset($k[$m[1]]) ? $k[$m[1]] : 0;
    return preg_match('/^([0-9]{3,4})p(?:[0-9]{2,3})?\z/i', $q, $m) ? intval($m[1]) : 0;
}

// The best quality of the strings $qs (mel_lp_q_num): the first of equals; '' of none or only empty strings. An
// unknown quality counts as one when it is the first, a known one beats it.
/**
 * @param list<string> $qs
 * @return string
 */
function mel_lp_q_best($qs)
{
    $best = '';
    $n = 0;
    foreach ($qs as $q)
    {
        if ($q === '')
            continue;
        $k = mel_lp_q_num($q);
        if ($best === '' || $k > $n)
            list($best, $n) = array($q, $k);
    }
    return $best;
}

// The reply ($code, $body) of season link $url of source $src -> MelLpSeason, why '' or the reason
// (of mel_lp_parse: rch, accsdb, http, not_lampac, empty; type - not an episode list (detail: its
// kind); no_season - a list of seasons again, or episodes of another season $s when $s > 0).
/**
 * @param MelLpSource $src
 * @param int $code
 * @param string $body
 * @param string $url
 * @param string $base
 * @param int $s
 * @return MelLpSeason
 */
function mel_lp_season_reply($src, $code, $body, $url, $base = '', $s = 0)
{
    return mel_lp_season_parsed($src, mel_lp_parse($src, $code, $body, $base), $url, $base, $s);
}

// The season of source $src (link $url) from the reply $p of mel_lp_parse -> MelLpSeason, why '' or the reason
// (as mel_lp_season_reply).
/**
 * @param MelLpSource $src
 * @param MelLpParsed $p
 * @param string $url
 * @param string $base
 * @param int $s
 * @return MelLpSeason
 */
function mel_lp_season_parsed($src, $p, $url, $base, $s)
{
    if ($p['kind'] !== 'serial' || !is_array($p['j']))
    {
        list($why, $detail) = mel_lp_parsed_why($p);
        return mel_lp_season_no($src, $url, $why, $detail);
    }
    return mel_lp_season_of($src, $p['j'], $url, $base, $s);
}

// A season of source $src (link $url) that is none: no voice nor episode, reason $why, $detail.
/**
 * @param MelLpSource $src
 * @param string $url
 * @param string $why
 * @param string $detail
 * @return MelLpSeason
 */
function mel_lp_season_no($src, $url, $why, $detail)
{
    return array('url' => $url, 'voices' => array(), 'eps' => array(), 'quality' => $src['q'], 'why' => $why,
        'detail' => $detail);
}

// The reason of reply $p (mel_lp_parse) of a serial that is not one: its first reason, else type
// (detail: its kind). -> array(why, detail).
/**
 * @param MelLpParsed $p
 * @return array{string, string}
 */
function mel_lp_parsed_why($p)
{
    return $p['kind'] === 'skip' && $p['why'] ? array($p['why'][0]['why'], $p['why'][0]['detail']) : array('type', $p['kind']);
}

// Reply $j of source $src, a list of seasons or an episode list (mel_lp_season), with why: no_season
// (a list of seasons; episodes all of another season than $s > 0, detail: "s <theirs>"), blocked (its
// voices all the stub of Filmix, mel_lp_blocked), empty (no episode nor voice).
/**
 * @param MelLpSource $src
 * @param array<mixed> $j
 * @param string $url
 * @param string $base
 * @param int $s
 * @return MelLpSeason
 */
function mel_lp_season_of($src, $j, $url, $base, $s)
{
    if (!isset($j['type']) || $j['type'] !== 'episode')
        return mel_lp_season_no($src, $url, 'no_season', strval($s));
    $out = mel_lp_season($src, $j, $url, $base);
    $other = 0;
    foreach ($out['eps'] as $x)
        $other += $s > 0 && $x['s'] >= 0 && $x['s'] !== $s ? 1 : 0;
    if (!$out['voices'] && !empty($out['blocked']))
        $out = mel_lp_season_no($src, $url, 'blocked', '');
    else if (!$out['eps'] && !$out['voices'])
        $out['why'] = 'empty';
    else if ($out['eps'] && $other === count($out['eps']))
        $out = mel_lp_season_no($src, $url, 'no_season', "s {$out['eps'][0]['s']}");
    return $out;
}

// Link $url with rjson=true (a link of Lampac has it or not): mel_lp_season_get, the background (online_eps.php).
/**
 * @param string $url
 * @return string
 */
function mel_lp_rjson($url)
{
    return preg_match('/[?&]rjson=/i', $url) ? $url : mel_lp_url($url, 'rjson=true');
}

// Reply $rep of link $url of source $src on Lampac $base as the season $s of a voice -> array(MelLpSeason, ''): no answer
// down (its detail), else mel_lp_season_parsed; array(null, the link of season $s, mel_lp_rjson) - a list of seasons with
// it, when $list (Rezka: a link of voice[] has no s); no such season - no_season. mel_lp_season_get (its list of seasons
// its own: mel_lp_serial), the background (online_eps.php).
/**
 * @param string $base
 * @param MelLpSource $src
 * @param string $url
 * @param MelLpReply $rep
 * @param int $s
 * @param bool $list
 * @return array{MelLpSeason|null, string}
 */
function mel_lp_season_rep($base, $src, $url, $rep, $s, $list)
{
    if ($rep['err'] !== '')
        return array(mel_lp_season_no($src, $url, 'down', $rep['err']), '');
    $p = mel_lp_parse($src, $rep['code'], $rep['body'], $base);
    $j = $list && $rep['code'] === 200 ? $p['j'] : null;
    if (isset($j['type']) && $j['type'] === 'season')
    {
        $link = mel_lp_season_link($j, $s);
        return $link !== '' ? array(null, mel_lp_rjson($link)) :
            array(mel_lp_season_no($src, $url, 'no_season', strval($s)), '');
    }
    return array(mel_lp_season_parsed($src, $p, $url, $base, $s), '');
}

// Season link $url of source $src (mel_lp_season_link, a link of voice[]) on Lampac $base, asked
// in up to $total s (MEL_LP_REPLY_MAX at most) -> mel_lp_season_reply; down when no answer. A list of
// seasons by it for $s > 0 and $list (Rezka: a link of voice[] has no s, 11.12.2026) - season $s of it
// (mel_lp_serial: its link of that voice, asked once more, never again a list), via $url (mel_lp_voice_season).
/**
 * @param string $base
 * @param MelLpSource $src
 * @param string $url
 * @param int|float $total
 * @param int $s
 * @param bool $list
 * @return MelLpSeason
 */
function mel_lp_season_get($base, $src, $url, $total = MEL_LP_REPLY_MAX, $s = 0, $list = true)
{
    $t0 = mel_lp_now();
    $each = (int) min(MEL_LP_REPLY_MAX, floor($total));
    $url = mel_lp_rjson($url);
    if ($each < MEL_LP_REPLY_MIN)
        $out = mel_lp_season_no($src, $url, 'down', 'no time');
    else
    {
        $r = mel_lp_ask($base, $url, min(MEL_LP_CONNECT, $each), $each, MEL_LP_MAX_BYTES);
        if ($r['err'] !== '')
            $out = mel_lp_season_no($src, $url, 'down', $r['err']);
        else
        {
            $p = mel_lp_parse($src, $r['code'], $r['body'], $base);
            $j = $list && $s > 0 && $r['code'] === 200 ? $p['j'] : null;
            if (isset($j['type']) && $j['type'] === 'season')
            {
                mel_lp_log("season: {$src['path']}, a list of seasons by the link -> season $s", $base);
                $out = mel_lp_serial($base, $src, $j, $url, $s, $total - (mel_lp_now() - $t0));
                $out['via'] = $url;
                return $out;
            }
            $out = mel_lp_season_parsed($src, $p, $url, $base, $s);
        }
    }
    mel_lp_log(sprintf('season: %s, %d voices, %d episodes%s, %.2f s', $src['path'], count($out['voices']),
        count($out['eps']), $out['why'] !== '' ? ", {$out['why']}" . mel_lp_log_detail($out['why'], $out['detail'], ' (%s)') :
        '', mel_lp_now() - $t0), $base);
    return $out;
}

// Season $s of source $src from reply $j of its balancer without s (asked by link $url): of a
// list of seasons (type season) - its link (mel_lp_season_link) asked in up to $total s, no
// such season - no_season; maxquality of the list (Filmix) the quality of the source for it (mel_lp_season);
// episodes at once (type episode) - those, if of season $s. -> MelLpSeason.
/**
 * @param string $base
 * @param MelLpSource $src
 * @param array<mixed> $j
 * @param string $url
 * @param int $s
 * @param int|float $total
 * @return MelLpSeason
 */
function mel_lp_serial($base, $src, $j, $url, $s, $total = MEL_LP_REPLY_MAX)
{
    if (isset($j['type']) && $j['type'] === 'episode')
        return mel_lp_season_of($src, $j, $url, $base, $s);
    $link = isset($j['type']) && $j['type'] === 'season' ? mel_lp_season_link($j, $s) : '';
    if ($link === '')
    {
        mel_lp_log("season: {$src['path']}, no season $s", $base);
        return mel_lp_season_no($src, $url, 'no_season', strval($s));
    }
    $q = mel_lp_maxq($j);
    if ($q !== '')
        $src['q'] = $q;
    return mel_lp_season_get($base, $src, $link, $total, $s, false);
}

// The rows of the online list of season $sea of source $src (spec §5.2): one a voice of voice[],
// the active first, then in the order of Lampac; a balancer without voices (Collaps, AniDub) - one,
// voice '' (the voice of the season, mel_lp_season), the tracks of the episodes with it (tracks_by; tracks of one episode: mel_lpv_of_ep). A row (MelLpRow) of method "season": url is the link of the season in that voice (of
// the active one, the first alone, $sea['url'], the link asked), no stream, qual or subs, quality of the season, key
// mel_lp_season_key (one for each episode of the voice). Its episode by ENTER: the season of url
// (mel_lp_season_get), mel_lp_episode, mel_lp_ep_row. Of season $s > 0 the row of the active voice (its episodes are
// those of the reply) has eps: the numbers of its episodes of $s (mel_lp_episode: have; array() none), eps_t the time of
// the reply (mel_lp_now) - the list hides a voice without the episode (mel_lpv_no_e), not after MEL_LPV_EPS_FRESH
// (mel_lpv_of_ep, at the next rebuild); of a reply that may be cut (mel_lp_eps_known) eps_why cut instead, eps_t: not
// known, not asked again in the background (online_eps.php).
/**
 * @param MelLpSource $src
 * @param MelLpSeason $sea
 * @param int $s
 * @return list<MelLpRow>
 */
function mel_lp_season_rows($src, $sea, $s = 0)
{
    $voices = $sea['voices'] ? $sea['voices'] : array(array('name' => isset($sea['voice']) ? $sea['voice'] : '',
        'url' => $sea['url'], 'active' => true));
    $first = array();
    $rest = array();
    foreach ($voices as $v)
    {
        $on = $v['active'] === true && !$first;
        $row = array('path' => $src['path'], 'src' => $src['label'], 'voice' => $v['name'], 'quality' => $sea['quality'],
            'method' => 'season', 'url' => $on ? $sea['url'] : $v['url'], 'stream' => '', 'qual' => array(),
            'subs' => 0, 'key' => mel_lp_season_key($src['path'], $v['name']));
        if (!$sea['voices'] && !empty($sea['tracks']))
            $row['tracks_by'] = $sea['tracks'];
        if ($on && $s > 0)
            $row = mel_lp_eps_put($row, $sea, $s);
        if ($on)
            $first[] = $row;
        else
            $rest[] = $row;
    }
    return array_merge($first, $rest);
}

// The episodes of season $s > 0 in season $sea of a voice are known: not a reply of MEL_LP_EPS_MAX episodes - Lampac may
// have more, cut by mel_lp_season.
/**
 * @param MelLpSeason $sea
 * @param int $s
 * @return bool
 */
function mel_lp_eps_known($sea, $s)
{
    return $s > 0 && count($sea['eps']) < MEL_LP_EPS_MAX;
}

// Row $r with the episodes of season $s of its voice from season $sea (that voice's: active in it) as of now (eps_t,
// mel_lp_now): eps, the numbers (mel_lp_episode: have) when known (mel_lp_eps_known), else eps_why cut. The row of the
// active voice of a list (mel_lp_season_rows) and a row asked in the background (online_eps.php).
/**
 * @param MelLpRow $r
 * @param MelLpSeason $sea
 * @param int $s
 * @return MelLpRow
 */
function mel_lp_eps_put($r, $sea, $s)
{
    $r = mel_lp_eps_drop($r);
    if (mel_lp_eps_known($sea, $s))
    {
        $f = mel_lp_episode($sea, $s, 0);
        $r['eps'] = $f['have'];
    }
    else
        $r['eps_why'] = 'cut';
    $r['eps_t'] = mel_lp_now();
    return $r;
}

// Row $r with no state of its episodes (mel_lp_eps_put; online_eps.php): eps, eps_t, eps_why, eps_bg gone. The one place
// that knows these fields.
/**
 * @param MelLpRow $r
 * @return MelLpRow
 */
function mel_lp_eps_drop($r)
{
    unset($r['eps'], $r['eps_t'], $r['eps_why'], $r['eps_bg']);
    return $r;
}

// Episode $e of season $s (0: any) in season $sea of a voice (mel_lp_season_reply) -> array(ep: the
// episode (MelLpEp) or null; why: '' or no_episode (none of that number: detail "<e>, have <its
// numbers>"), no_episodes (no episode of the season at all: detail "<e>"), or the reason of the episode (mel_lp_item: method, long, no_link, headers); detail;
// have: the numbers of the episodes of the season there are, in order, for the screen "нет S1E9,
// есть 1–7" (mel_lp_ranges)). An episode of another season in the reply is not one of $s.
/**
 * @param MelLpSeason $sea
 * @param int $s
 * @param int $e
 * @return array{ep: MelLpEp|null, why: string, detail: string, have: list<int>}
 */
function mel_lp_episode($sea, $s, $e)
{
    $have = array();
    $hit = null;
    foreach ($sea['eps'] as $x)
    {
        if ($s > 0 && $x['s'] >= 0 && $x['s'] !== $s)
            continue;
        $have[] = $x['e'];
        if ($hit === null && $x['e'] === $e)
            $hit = $x;
    }
    sort($have);
    if ($hit === null)
    {
        $no = mel_lp_ep_why($have, $e);
        return array('ep' => null, 'why' => $no['why'], 'detail' => $no['detail'], 'have' => $have);
    }
    if ($hit['why'] !== '')
        return array('ep' => null, 'why' => $hit['why'], 'detail' => $hit['detail'], 'have' => $have);
    return array('ep' => $hit, 'why' => '', 'detail' => '', 'have' => $have);
}

// Episode $e among the numbers $have of the episodes of a season (in order; mel_lp_episode: have) -> array(why: ''
// there, no_episode (detail "<e>, have <its numbers>", mel_lp_ranges), no_episodes (none at all: detail "<e>"); detail).
// One rule for the reply of a season (mel_lp_episode) and the episodes of a voice kept on its row (eps: the list,
// mel_lpv_no_e, mel_lpv_episode).
/**
 * @param list<int> $have
 * @param int $e
 * @return array{why: string, detail: string}
 */
function mel_lp_ep_why($have, $e)
{
    if (!$have)
        return array('why' => 'no_episodes', 'detail' => strval($e));
    if (!in_array($e, $have, true))
        return array('why' => 'no_episode', 'detail' => "$e, have " . mel_lp_ranges($have));
    return array('why' => '', 'detail' => '');
}

// Numbers $n (in order) as ranges: "1–7, 9, 11–12" (an en dash); '' for none; up to $len
// characters: the ranges that fit, then "…" (", …" after them).
/**
 * @param list<int> $n
 * @param int $len
 * @return string
 */
function mel_lp_ranges($n, $len = MEL_LP_RANGES_LEN)
{
    $out = '';
    $i = 0;
    $c = count($n);
    while ($i < $c)
    {
        $j = $i;
        while ($j + 1 < $c && $n[$j + 1] <= $n[$j] + 1)
            $j++;
        $one = ($out !== '' ? ', ' : '') . ($n[$i] === $n[$j] ? strval($n[$i]) : "{$n[$i]}\xE2\x80\x93{$n[$j]}");
        if (mb_strlen($out . $one . ($j + 1 < $c ? ', …' : ''), 'UTF-8') > $len)
            return $out . ($out !== '' ? ', …' : '…');
        $out .= $one;
        $i = $j + 1;
    }
    return $out;
}

// Row $row of a voice of a season (mel_lp_season_rows) as the row of its episode $ep: what it plays
// (method, url, stream, qual, subs of the episode), the rest and the key of the row: mel_lpv_link
// and the history take it as a row of a movie.
/**
 * @param MelLpRow $row
 * @param MelLpEp $ep
 * @return MelLpRow
 */
function mel_lp_ep_row($row, $ep)
{
    $row['method'] = $ep['method'];
    $row['url'] = $ep['url'];
    $row['stream'] = $ep['stream'];
    $row['qual'] = $ep['qual'];
    $row['subs'] = $ep['subs'];
    return $row;
}

// The voice of row $r by itself: its voice, else its one track (Collaps); '' none (several tracks: the screen names
// them by its filter, mel_lpv_voice_text). The screen and the name of the file (mel_lp_file_names) take it.
/**
 * @param MelLpRow $r
 * @return string
 */
function mel_lp_row_voice($r)
{
    if ($r['voice'] !== '')
        return $r['voice'];
    return isset($r['tracks']) && count($r['tracks']) === 1 ? $r['tracks'][0] : '';
}

// The row of episode $e of season $s of history key $key (mel_lp_season_key: the path of the
// balancer and the hex of the voice) for title query $q (mel_lp_query) on Lampac $base, without
// events: "Continue" and the next episode (lampac_next:). $s -1: a movie (a key of mel_lp_key), the
// row of the reply of the hex of the key (mel_lp_voice_is; none: no_voice). The balancer of the path
// alone (mel_lp_source_of): its reply, its season (mel_lp_serial), the voice of the key among
// voice[] of the season (mel_lp_season_rows, by key; no voices: the key of md5("")), the season in
// that voice when it is not the active one (a list of seasons by it: its season, mel_lp_season_get), the episode
// (mel_lp_episode). Up to $total s, up to 4 requests. -> array(row: the row of the episode (mel_lp_ep_row: method
// play or call, the key $key) or null; why: '' or bad_key (not a key of a balancer, s 0), no_voice (the voice of
// the key is not in the season), a reason of the reply, the season or the episode (down, http,
// type, no_season, no_episode...); detail; have: the episodes of the voice (mel_lp_episode); voice:
// its name, '' none; sea: the season of the voice (the next episodes take it), null without one).
/**
 * @param string $base
 * @param string $key
 * @param string $q
 * @param int $s
 * @param int $e
 * @param int|float $total
 * @return MelLpFound
 */
function mel_lp_find($base, $key, $q, $s, $e, $total = MEL_LP_REPLIES_MAX)
{
    $t0 = mel_lp_now();
    $out = mel_lp_not_found('', '');
    $k = mel_lp_key_parse($key);
    $src = $k !== null && $k[0] !== '' ? mel_lp_source_of($base, $k[0]) : null;
    $each = (int) min(MEL_LP_REPLY_MAX, floor($total));
    if ($src === null || ($s >= 0 && ($s < 1 || $e < 0)))
        $out['why'] = 'bad_key';
    else if ($each < MEL_LP_REPLY_MIN)
        list($out['why'], $out['detail']) = array('down', 'no time');
    else
    {
        $url = mel_lp_url($src['url'], 'rjson=true&' . $q);
        $r = mel_lp_ask($base, $url, min(MEL_LP_CONNECT, $each), $each, MEL_LP_MAX_BYTES);
        $p = $r['err'] === '' ? mel_lp_parse($src, $r['code'], $r['body'], $base) : null;
        if ($p === null)
            list($out['why'], $out['detail']) = array('down', $r['err']);
        else if ($s < 0 && $p['kind'] === 'movie')
        {
            $row = null;
            foreach ($p['rows'] as $x)
            {
                if ($row === null && mel_lp_voice_is($x, $k[1]))
                    $row = $x;
            }
            $out = mel_lp_found($row, null, $s, $e);
        }
        else if ($p['kind'] !== 'serial' || $s < 0)
            list($out['why'], $out['detail']) = mel_lp_parsed_why($p);
        else
        {
            $sea = mel_lp_serial($base, $src, (array) $p['j'], $url, $s, $total - (mel_lp_now() - $t0));
            $out = mel_lp_voice_ep($base, $src, $key, $sea, $s, $e, $total - (mel_lp_now() - $t0));
        }
    }
    mel_lp_log(sprintf('find: %s S%dE%d: %s%s, %.2f s', $src ? $src['path'] : '-', $s, $e,
        $out['why'] !== '' ? $out['why'] : 'row', mel_lp_log_detail($out['why'], $out['detail'], ' (%s)'),
        mel_lp_now() - $t0), $base);
    return $out;
}

// Episode $e of season $s (mel_lp_serial, mel_lp_season_get of source $src) in the voice of key $key
// (mel_lp_voice_season), in up to $total s -> MelLpFound (mel_lp_find; ENTER of a row of a season).
/**
 * @param string $base
 * @param MelLpSource $src
 * @param string $key
 * @param MelLpSeason $sea
 * @param int $s
 * @param int $e
 * @param int|float $total
 * @return MelLpFound
 */
function mel_lp_voice_ep($base, $src, $key, $sea, $s, $e, $total)
{
    list($row, $sea) = mel_lp_voice_season($base, $src, $key, $sea, $s, $total);
    return mel_lp_found($row, $sea, $s, $e);
}

// Episode $e of season $s in season $sea of the voice of row $row (mel_lp_voice_season: a reason of
// the season, or no row - the reason) -> MelLpFound: the row of the episode (mel_lp_ep_row), its
// reason (mel_lp_episode), the episodes of the voice, the voice, the season. $sea null: $row is
// played as it is, no season (null: no_voice).
/**
 * @param MelLpRow|null $row
 * @param MelLpSeason|null $sea
 * @param int $s
 * @param int $e
 * @return MelLpFound
 */
function mel_lp_found($row, $sea, $s, $e)
{
    if ($sea === null)
        return $row ? array('row' => $row, 'why' => '', 'detail' => '', 'have' => array(), 'voice' => $row['voice'],
            'sea' => null) : mel_lp_not_found('no_voice', '');
    if ($row === null || $sea['why'] !== '')
        return mel_lp_not_found($sea['why'], $sea['detail'], $row ? $row['voice'] : '');
    $f = mel_lp_episode($sea, $s, $e);
    return array('row' => $f['ep'] ? mel_lp_ep_row($row, $f['ep']) : null, 'why' => $f['why'], 'detail' => $f['detail'],
        'have' => $f['have'], 'voice' => $row['voice'], 'sea' => $sea);
}

// No row (MelLpFound) for reason $why, $detail, of voice $voice ('' none known).
/**
 * @param string $why
 * @param string $detail
 * @param string $voice
 * @return MelLpFound
 */
function mel_lp_not_found($why, $detail, $voice = '')
{
    return array('row' => null, 'why' => $why, 'detail' => $detail, 'have' => array(), 'voice' => $voice, 'sea' => null);
}

// Season $sea of source $src (s $s) in the voice of key $key (mel_lp_season_key): its row of
// mel_lp_season_rows and the season of that voice - $sea when its episodes are of it (the active
// voice of the reply; no voices: the one row), else the link of the voice asked in up to $total s (not when $sea
// is season $s of the list of seasons by that link, via: just asked).
// The active voice of a reply may be another than that of its link: Lampac makes another one active
// after its cache of 10 min. -> array(the row or null, the season; why no_voice: not in voice[]
// (detail: the number of voices) or another voice active by its link (detail: "active <name>")).
/**
 * @param string $base
 * @param MelLpSource $src
 * @param string $key
 * @param MelLpSeason $sea
 * @param int $s
 * @param int|float $total
 * @return array{MelLpRow|null, MelLpSeason}
 */
function mel_lp_voice_season($base, $src, $key, $sea, $s, $total)
{
    $t0 = mel_lp_now();
    $row = null;
    foreach ($sea['why'] === '' ? mel_lp_season_rows($src, $sea) : array() as $x)
    {
        if ($x['key'] === $key)
        {
            $row = $x;
            break;
        }
    }
    if ($sea['why'] === '' && $row === null)
        return array(null, mel_lp_season_no($src, $sea['url'], 'no_voice', count($sea['voices']) . ' voices'));
    if ($row === null)
        return array(null, $sea);
    $other = mel_lp_voice_other($sea, $row);
    if ($row['url'] !== $sea['url'] && !(isset($sea['via']) && $sea['via'] === $row['url']))
    {
        $sea = mel_lp_season_get($base, $src, $row['url'], $total - (mel_lp_now() - $t0), $s);
        $other = $sea['why'] === '' ? mel_lp_voice_other($sea, $row) : '';
    }
    if ($other !== '')
    {
        mel_lp_log("season: {$src['path']}, the voice of the link not active, $other is", $base);
        $sea = mel_lp_season_no($src, $sea['url'], 'no_voice', "active $other");
    }
    return array($row, $sea);
}

// The name of the voice active in season $sea when it is another than that of row $row ($sea has the
// episodes of that one), '' when it is that of the row or none is active.
/**
 * @param MelLpSeason $sea
 * @param MelLpRow $row
 * @return string
 */
function mel_lp_voice_other($sea, $row)
{
    foreach ($sea['voices'] as $v)
    {
        if ($v['active'] && $v['name'] !== $row['voice'])
            return $v['name'];
    }
    return '';
}

// Whether season $sea is of the voice of row $row: that voice active in it, no other one (mel_lp_voice_other) - the
// episodes of the reply are of that voice (the background, online_eps.php).
/**
 * @param MelLpSeason $sea
 * @param MelLpRow $row
 * @return bool
 */
function mel_lp_voice_own($sea, $row)
{
    $own = false;
    foreach ($sea['voices'] as $v)
        $own = $own || ($v['active'] && $v['name'] === $row['voice']);
    return $own && mel_lp_voice_other($sea, $row) === '';
}

