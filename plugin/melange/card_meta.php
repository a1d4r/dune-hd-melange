<?php
// Data of the own card of a title: the meta of the catalog server (meta/<movie|series>/<id>.json),
// asked when the card opens, parsed to what the card shows and kept in the memory of php_server; asked anew, not kept,
// for the description of an episode whole (its window of the full text: mel_cm_ep_full).
// What is asked only by an action (a person, similar titles, a franchise): card_more.php. No screens. Needs catalog.php
// (mel_cat_get), catalog_card.php (mel_card_people, limits), main.php (mel_log, mel_cin_save, mel_cin_load) and
// cp_meta.php (mel_cpm_of_card).
// mel_cm_img serves the screen of TorrServer too (view_ts.php: the posters of NUM).
// Not through mel_catv_load_first: a 429 here must not stop the rows.
// Types in the PHPDoc (MelCardMeta and others): phpstan-types.neon of the repository.

// A series: up to 4 MB (One Piece 1.1 MB, cold 9.5 s, 12.11.2026) in 10 s. A movie: the
// limit of the catalog and MEL_CARD_META_TOTAL.
define('MEL_CM_SERIES_BYTES', 4194304);
define('MEL_CM_SERIES_TOTAL', 10);
// Titles kept in memory, their episodes at most in all, and for how long, s; the oldest written
// goes first. A title of more episodes is not kept.
define('MEL_CM_KEEP', 8);
define('MEL_CM_KEEP_EPS', 3000);
define('MEL_CM_TTL', 3600);
// A meta of a series with its tail late (imdbTail "late": the pairs of the tail did not make the wait of the server;
// the next request gets them) or of an anime numbered on (mel_cm_numbered_on, its runs file too) without the pairs of
// Cinemeta (imdbPairs there and not true) is kept for this long, s, always: once the server pairs it, the card and the
// history go by the pairs and not by TMDB or an old runs file (mel_cm_parse). Any other series without the pairs is
// kept this long on its first answer too: Cinemeta may have just timed out in 3 s and the next request gets the
// pairs; only a repeat without the pairs (the previous kept answer of the key was without them: the server remembers
// "does not know" for an hour) is kept MEL_CM_TTL.
define('MEL_CM_TTL_NO_PAIRS', 60);
// Limits of the texts, characters; episodes of a title at most (One Piece: 1180).
define('MEL_CM_DESC_MAX', 3000);
define('MEL_CM_TAGLINE_MAX', 300);
define('MEL_CM_EP_TITLE_MAX', 100);
// The description of an episode: its 3 lines of the head of the card take ~200 at most. Its window of the full text asks
// the meta anew for a longer one (mel_cm_ep_full), EP_FULL_S s at most: as the rows of posters by an action
// (MEL_CM_ROW_LIMIT), the screen waits for it.
define('MEL_CM_EP_DESC_MAX', 400);
define('MEL_CM_EP_FULL_S', 3);
define('MEL_CM_EPS_MAX', 3000);
define('MEL_CM_LIST_MAX', 5);
// Actors of the own card at most: the server gives up to 30 (aggregate_credits of a series, since
// 13.11.2026), the local card of the shell keeps MEL_CARD_ACTORS_MAX.
define('MEL_CM_CAST_MAX', 30);
// The id of a franchise (belongsToCollection of the meta of a movie).
define('MEL_CM_COLL_RE', '/^tmdb\.collection\.[1-9][0-9]{0,9}$/D');
// The cache of pictures of the catalog server, next to its addon path.
define('MEL_CM_IMG', preg_replace('~stremio/$~', '', MEL_CAT_BASE) . 'poster-cache/');

// The reply of the meta of a title, bytes at most: a series up to MEL_CM_SERIES_BYTES, a movie MEL_CAT_MAX_BYTES.
/**
 * @param bool $series
 * @return int
 */
function mel_cm_max_bytes($series)
{
    return $series ? MEL_CM_SERIES_BYTES : MEL_CAT_MAX_BYTES;
}

// Parsed metas by "<type>:<id>": memory of php_server only, gone with a restart.
class MelCm
{
    /** @var array<string, array{t: int, ttl: int, n: int, m: MelCardMeta, nop: bool}> n: episodes of m, ttl: kept for, s; nop: no pairs of Cinemeta */
    public static $cache = array();
}

// The id of the meta to ask for tile $t: its IMDb, else tmdb:<id>; '' for none (mal:..., no type).
/**
 * @param MelCatTile $t
 * @return string
 */
function mel_cm_id($t)
{
    if ($t['type'] !== 'movie' && $t['type'] !== 'series')
        return '';
    if ($t['imdb_id'] !== '')
        return $t['imdb_id'];
    return $t['_tmdbId'] !== '' ? 'tmdb:' . $t['_tmdbId'] : '';
}

// The tile of the meta of the own card of a title of type $type in memory (mel_cm_get kept it), by its IMDb $imdb, else
// its TMDB $tmdb ('' none: the keys of mel_cm_id), of that type; null for none. No request.
/**
 * @param string $type
 * @param string $imdb
 * @param string $tmdb
 * @return MelCatTile|null
 */
function mel_cm_mem_ids($type, $imdb, $tmdb)
{
    if ($type !== 'movie' && $type !== 'series')
        return null;
    foreach (array($imdb, $tmdb !== '' ? "tmdb:$tmdb" : '') as $id)
    {
        $key = "$type:$id";
        if ($id !== '' && isset(MelCm::$cache[$key]) && MelCm::$cache[$key]['m']['tile'])
        {
            $m = MelCm::$cache[$key]['m']['tile'];
            $m['type'] = $type;
            return $m;
        }
    }
    return null;
}

// The tile of the meta of the own card of tile $t in memory (mel_cm_mem_ids), of the type of $t; null for none.
/**
 * @param MelCatTile $t
 * @return MelCatTile|null
 */
function mel_cm_mem_tile($t)
{
    return mel_cm_mem_ids($t['type'], $t['imdb_id'], $t['_tmdbId']);
}

// A picture of the meta -> the address the Dune loads, '' for none. TMDB (blocked for many,
// straight or already in the cache of the server) goes through the cache of the server in
// class $class: background keeps the size and shape (a still 500x281, a face 276x350), w342/poster
// fits a 2:3 poster. Another host stays as it is; a TMDB address of another form is dropped.
/**
 * @param string $url
 * @param string $class
 * @return string
 */
function mel_cm_img($url, $class)
{
    if (preg_match('~(' . MEL_CAT_TMDB . '[A-Za-z0-9]{10,40}\.(?:jpg|png))$~D', $url, $m))
        return mel_img(MEL_CM_IMG . "$class/$m[1]");
    $u = mel_cat_img(array('u' => $url), 'u');
    return $u !== '' && stripos($u, 'image.tmdb.org') === false ? mel_img($u) : '';
}

// An ISO time of the server ("2026-11-16T01:00:00.000Z", UTC) -> array(unix time, "Y-m-d");
// array(0, '') for none or a wrong date.
/**
 * @param string $s
 * @return array{int, string}
 */
function mel_cm_time($s)
{
    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})(?:T([0-9]{2}):([0-9]{2})(?::([0-9]{2}))?)?/', $s, $x) ||
        !checkdate(intval($x[2]), intval($x[3]), intval($x[1])))
        return array(0, '');
    $t = gmmktime(isset($x[4]) ? intval($x[4]) : 0, isset($x[5]) ? intval($x[5]) : 0, isset($x[6]) ? intval($x[6]) : 0,
        intval($x[2]), intval($x[3]), intval($x[1]));
    return array(intval($t), "$x[1]-$x[2]-$x[3]");
}

// Short texts of a list of the meta (studios, networks, countries), no repeats.
/**
 * @param array<mixed> $list
 * @param int $max
 * @return list<string>
 */
function mel_cm_names($list, $max)
{
    $out = array();
    foreach (array_slice($list, 0, MEL_CARD_SCAN_MAX) as $v)
    {
        $v = mel_card_text($v);
        if ($v !== '' && !in_array($v, $out, true))
            $out[] = $v;
        if (count($out) >= $max)
            break;
    }
    return $out;
}

// A person of mel_card_people -> of the own card: the photo through the cache, tmdb: the id of TMDB
// (digits, the person screen asks by it), '' for none (a name only: meta.writer, a tvdb id).
/**
 * @param array<string, mixed> $p
 * @return MelCardCredit
 */
function mel_cm_credit_of($p)
{
    return array('name' => strval($p['name']), 'role' => isset($p['role']) ? strval($p['role']) : '',
        'photo' => isset($p['imgPhoto']) ? mel_cm_img(strval($p['imgPhoto']), 'background') : '',
        'tmdb' => preg_match('/^melange-tmdb-([1-9][0-9]*)$/D', strval($p['id']), $x) ? $x[1] : '');
}

// People of the meta, as mel_card_people finds them: cast (MEL_CM_CAST_MAX at most), directors,
// writers; creators of a series (app_extras.creators, MEL_CARD_CREW_MAX at most): their character
// is the name, so no role (the screen says card_creator). Crew: no role either.
/**
 * @param array<mixed> $m
 * @return array{cast: list<MelCardCredit>, directors: list<MelCardCredit>, writers: list<MelCardCredit>, creators: list<MelCardCredit>}
 */
function mel_cm_people($m)
{
    $out = array('cast' => array(), 'directors' => array(), 'writers' => array(), 'creators' => array());
    foreach (mel_card_people($m, MEL_CM_CAST_MAX) as $p)
    {
        $type = intval($p['type']);
        $out[$type === 0 ? 'cast' : ($type === 1 ? 'directors' : 'writers')][] = mel_cm_credit_of($p);
    }
    // As the cast of a meta: mel_card_people finds no creators itself.
    $c = array('app_extras' => array('cast' => mel_arr(mel_arr($m, 'app_extras'), 'creators')));
    foreach (mel_card_people($c, MEL_CARD_CREW_MAX) as $p)
        $out['creators'][] = array_merge(mel_cm_credit_of($p), array('role' => ''));
    return $out;
}

// The names of people of the own card, for a line of text.
/**
 * @param list<MelCardCredit> $list
 * @return list<string>
 */
function mel_cm_names_of($list)
{
    $out = array();
    foreach ($list as $p)
        $out[] = $p['name'];
    return $out;
}

// The title of an episode $e of the meta: one line, cut; '' for a stub of the server ("Эпизод 55", "Episode 55" of
// episode 55: the card shows "55", the player "S1 E55"). "[Filler] ..." and a real title "Episode 5" of another
// episode are titles.
/**
 * @param string $t
 * @param int $e
 * @return string
 */
function mel_cm_ep_title($t, $e)
{
    // A no-break space (U+00A0) too: trim does not take it.
    $t = strval(preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/Du', '', mel_one_line($t)));
    if (preg_match('/^(?:Эпизод|Episode)[\s\x{00A0}]+([0-9]+)$/Diu', $t, $x) && intval($x[1]) === $e)
        return '';
    return mel_cut($t, MEL_CM_EP_TITLE_MAX);
}

// videos of the meta of a series -> seasons: season => its episodes by number, ascending, season 0
// (specials) last (mel_cm_sorted); season_numbers: season => the last episode out by $now (released, UTC), as
// mel_seasons of play_action: the episodes are 1..N there (the playlist, the next episode). So a
// season whose E1 is not out is left out, numbered on from the last season too (One Piece: S2 is
// E62-E77): no playlist and no next episode for it. An episode not out (later or no date) is there
// with soon and its date. Repeats of an episode, seasons not 0 and up and episodes not 1 and up are dropped;
// MEL_CM_EPS_MAX episodes at most, in the order of the server. pairs: of each of them (season => episode =>
// array(absoluteEpisode, imdbSeason, imdbEpisode)) its number by TMDB with no specials (0 for none) and its
// pair of Cinemeta the server gives (mel_cm_pairs; season 0 too); 0, 0 for none (no such fields or bad ones: by its
// number of TMDB in the tail of a season or a new one, else left out, mel_cm_unpaired). tails: of an episode
// of no such pair the pair the server gives in another title of IMDb (TMDB took it from there: Bleach TYBW), season =>
// episode => "<tt>:<s>:<e>" (tailImdbId, not $imdb of the card; tailImdbSeason, tailImdbEpisode from 1). The description
// of an episode: $desc_max characters at most.
/**
 * @param array<mixed> $videos
 * @param int $now
 * @param int $desc_max
 * @param string $imdb
 * @return array{seasons: array<int, list<MelCardEp>>, season_numbers: array<int, int>, pairs: array<int, array<int, array{int, int, int}>>, tails: array<int, array<int, string>>}
 */
function mel_cm_eps($videos, $now, $desc_max = MEL_CM_EP_DESC_MAX, $imdb = '')
{
    $by = array();
    $pairs = array();
    $tails = array();
    $n = 0;
    foreach ($videos as $v)
    {
        if ($n >= MEL_CM_EPS_MAX)
            break;
        $s = mel_str($v, 'season');
        $e = mel_str($v, 'episode');
        if (!preg_match('/^[0-9]{1,5}$/D', $s) || !preg_match('/^[0-9]{1,5}$/D', $e))
            continue;
        $s = intval($s);
        $e = intval($e);
        if ($e < 1 || isset($by[$s][$e]))
            continue;
        list($t, $date) = mel_cm_time(mel_str($v, 'released'));
        $soon = $t === 0 || $t > $now;
        $by[$s][$e] = array('s' => $s, 'e' => $e,
            'title' => mel_cm_ep_title(mel_str($v, 'title'), $e), 'date' => $date,
            'img' => mel_cm_img(mel_str($v, 'thumbnail'), 'background'),
            'min' => mel_cat_runtime_min(mel_str($v, 'runtime')), 'soon' => $soon,
            'desc' => mel_cut(mel_one_line(mel_str($v, 'overview')), $desc_max));
        $ps = mel_str($v, 'imdbSeason');
        $pe = mel_str($v, 'imdbEpisode');
        $abs = mel_str($v, 'absoluteEpisode');
        $ok = preg_match('/^(0|[1-9][0-9]{0,3})$/D', $ps) && preg_match('/^[1-9][0-9]{0,4}$/D', $pe);
        $pairs[$s][$e] = array(preg_match('/^[1-9][0-9]{0,4}$/D', $abs) ? intval($abs) : 0, $ok ? intval($ps) : 0,
            $ok ? intval($pe) : 0);
        $tt = mel_str($v, 'tailImdbId');
        $ts = mel_str($v, 'tailImdbSeason');
        $te = mel_str($v, 'tailImdbEpisode');
        if (!$ok && $tt !== $imdb && preg_match('/^tt[0-9]{1,10}$/D', $tt) && preg_match('/^[1-9][0-9]{0,3}$/D', $ts) &&
            preg_match('/^[1-9][0-9]{0,4}$/D', $te))
            $tails[$s][$e] = "$tt:$ts:$te";
        $n++;
    }
    $seasons = mel_cm_sorted($by);
    return array('seasons' => $seasons, 'season_numbers' => mel_cm_out($seasons), 'pairs' => $pairs, 'tails' => $tails);
}

// Episodes by season and number (season => episode => it) -> seasons of the meta: ascending, season 0 (specials) last
// (the tab after the seasons), a list each.
/**
 * @param array<int, array<int, MelCardEp>> $by
 * @return array<int, list<MelCardEp>>
 */
function mel_cm_sorted($by)
{
    ksort($by);
    if (isset($by[0]))
    {
        $sp = $by[0];
        unset($by[0]);
        $by[0] = $sp;
    }
    $out = array();
    foreach ($by as $s => $eps)
    {
        ksort($eps);
        $out[$s] = array_values($eps);
    }
    return $out;
}

// season_numbers of seasons $seasons of the meta (mel_cm_eps): season => its last episode out, a season
// whose E1 is not out (or none) and season 0 (specials: a playlist of their own, mel_cm_specials_out; no next episode of
// the series) left out. Not
// the number of the seasons out: a season numbered on (One Piece: S2 from E63) is left out too, so "N сезонов" of
// the card counts the seasons of the meta, not these.
/**
 * @param array<int, list<MelCardEp>> $seasons
 * @return array<int, int>
 */
function mel_cm_out($seasons)
{
    $out = array();
    foreach ($seasons as $s => $eps)
    {
        if ($s === 0 || !$eps || $eps[0]['e'] !== 1 || $eps[0]['soon'])
            continue;
        foreach ($eps as $ep)
        {
            if (!$ep['soon'])
                $out[$s] = $ep['e'];
        }
    }
    return $out;
}

// The specials out of seasons $seasons of the meta (mel_cm_eps): the numbers of season 0 (of Cinemeta, mel_cm_pairs),
// ascending, with the gaps of its numbering - the playlist of a special and the left and right keys of its list
// (aio_specials of mel_oc_watch_in). None of no season 0.
/**
 * @param array<int, list<MelCardEp>> $seasons
 * @return list<int>
 */
function mel_cm_specials_out($seasons)
{
    $out = array();
    foreach (isset($seasons[0]) ? $seasons[0] : array() as $ep)
    {
        if (!$ep['soon'])
            $out[] = $ep['e'];
    }
    return $out;
}

// The TMDB of meta $m (mel_cm_parse): from the _tmdbId field of its tile, else of the id it was asked by (tmdb:<n>);
// '' none.
/**
 * @param MelCardMeta $m
 * @return string
 */
function mel_cm_tmdb($m)
{
    if ($m['tile'] && $m['tile']['_tmdbId'] !== '')
        return $m['tile']['_tmdbId'];
    return preg_match('/^tmdb:([0-9]{1,10})$/D', $m['id'], $x) ? $x[1] : '';
}

// The meta $m of the title asked as $id is of it: IMDb in imdb_id or id, tmdb:<n> in _tmdbId or id.
/**
 * @param array<mixed> $m
 * @param string $id
 * @return bool
 */
function mel_cm_same($m, $id)
{
    if (mel_str($m, 'id') === $id)
        return true;
    return strpos($id, 'tmdb:') === 0 ? mel_str($m, '_tmdbId') === substr($id, 5) : mel_str($m, 'imdb_id') === $id;
}

// The meta $m of a title of $type asked as $id -> what the card shows (MelCardMeta). imdb: $id,
// or for tmdb:<n> the IMDb of the meta ('' for none). status: on (Returning Series), ended (Ended),
// '' for another. released: "Y-m-d" (UTC). original: originalTitle. tile: the meta as a tile of the
// catalog (mel_cat_tile), the card of a title no row keeps (php_server restarted); null without a
// name. collection: the franchise of a movie (belongsToCollection: tmdb.collection.<n>, its name),
// id '' for none. anime: the franchise of an anime, a series or a movie (animeFranchise: the tt to ask its row by - not
// always that of its first part -, the name of the server: of the title itself at times), id '' for none.
// A series also seasons and season_numbers (mel_cm_eps): by TMDB, or by the pairs of
// Cinemeta (by_cin: imdbPairs of the meta true, mel_cm_pairs: an episode of no pair by TMDB only in the tail of a season
// or a new season; cin: the runs of an anime numbered on, none for any other). With no pairs (imdbPairs not true) an anime numbered on by TMDB goes by the runs file of its
// last opening with them (mel_cin_load: the pair of an episode by its number, mel_cin_pair), as with the pairs;
// with no file by TMDB. Season 0 (specials) only with the pairs: of S0 of Cinemeta. trailer: trailers[] not empty
// (the button "Трейлер", card_trailer.php). rel_tmdb: the IMDb ID is one Melange's AIOMetadata matched itself, TMDB
// knows none (mel_cat_rel_tmdb: meta.id "tmdb:<n>" with an IMDb, asked by it or by the tt): the releases by TMDB
// (mel_rel_id; AIOStreams knows that tt hours later only). tail: the episodes of the tail of another title (mel_cm_pairs),
// none for none. $ep_max: the description of an episode at most (mel_cm_eps).
/**
 * @param array<mixed> $m
 * @param string $type
 * @param string $id
 * @param int $now
 * @param int $ep_max
 * @return MelCardMeta
 */
function mel_cm_parse($m, $type, $id, $now, $ep_max = MEL_CM_EP_DESC_MAX)
{
    $imdb = $id;
    if (strpos($id, 'tmdb:') === 0)
    {
        $imdb = mel_str($m, 'imdb_id');
        if (!preg_match('/^tt[0-9]{1,10}$/D', $imdb))
            $imdb = preg_match('/^tt[0-9]{1,10}$/D', mel_str($m, 'id')) ? mel_str($m, 'id') : '';
    }
    $countries = mel_arr($m, 'countries');
    if (!$countries)
        $countries = explode(',', mel_str($m, 'country'));
    $status = mel_str($m, 'status');
    list(, $released) = mel_cm_time(mel_str($m, 'released'));
    $people = mel_cm_people($m);
    $coll = mel_arr($m, 'belongsToCollection');
    $coll = preg_match(MEL_CM_COLL_RE, mel_str($coll, 'id')) ?
        array('id' => mel_str($coll, 'id'), 'name' => mel_cut(mel_one_line(mel_str($coll, 'name')), MEL_CAT_NAME_MAX)) :
        array('id' => '', 'name' => '');
    $af = mel_arr($m, 'animeFranchise');
    $af = preg_match('/^tt[0-9]{1,10}$/D', mel_str($af, 'id')) ?
        array('id' => mel_str($af, 'id'), 'name' => mel_cut(mel_one_line(mel_str($af, 'name')), MEL_CAT_NAME_MAX)) :
        array('id' => '', 'name' => '');
    $eps = $type === 'series' ? mel_cm_eps(mel_arr($m, 'videos'), $now, $ep_max, $imdb) :
        array('seasons' => array(), 'season_numbers' => array(), 'pairs' => array(), 'tails' => array());
    $out = array('type' => $type, 'id' => $id, 'imdb' => $imdb, 'tile' => mel_cat_tile($m, $type),
        'original' => mel_cut(mel_one_line(mel_str($m, 'originalTitle')), MEL_CAT_NAME_MAX),
        'description' => mel_cut(mel_one_line(mel_str($m, 'description')), MEL_CM_DESC_MAX),
        'tagline' => mel_cut(mel_one_line(mel_str($m, 'tagline')), MEL_CM_TAGLINE_MAX), 'released' => $released,
        'studios' => mel_cm_names(mel_arr($m, 'studios'), MEL_CM_LIST_MAX),
        'networks' => mel_cm_names(mel_arr($m, 'networks'), MEL_CM_LIST_MAX),
        'status' => $status === 'Returning Series' ? 'on' : ($status === 'Ended' ? 'ended' : ''),
        'countries' => mel_cm_names($countries, MEL_CARD_COUNTRIES_MAX), 'cast' => $people['cast'],
        'directors' => $people['directors'], 'writers' => $people['writers'], 'creators' => $people['creators'],
        'collection' => $coll, 'anime' => $af, 'seasons' => $eps['seasons'], 'season_numbers' => $eps['season_numbers'],
        'trailer' => count(mel_arr($m, 'trailers')) > 0, 'by_cin' => false, 'cin' => array(), 'tail' => array(),
        'rel_tmdb' => $imdb !== '' && strpos(mel_str($m, 'id'), 'tmdb:') === 0);
    if ($type !== 'series')
        return $out;
    if (isset($m['imdbPairs']) && $m['imdbPairs'] === true)
        return mel_cm_pairs($out, $eps['pairs'], 'pairs', $eps['tails']);
    unset($out['seasons'][0]);
    $runs = $imdb !== '' && mel_cm_numbered_on($out) ? mel_cin_load($imdb) : array();
    return $runs ? mel_cm_pairs($out, mel_cm_run_pairs($out, $runs), 'runs file') : $out;
}

// The pairs of Cinemeta of the episodes of meta $m of an anime numbered on by TMDB (its episodes by their numbers
// of the meta, One Piece S21E923) by runs $runs (mel_cin_load), as mel_cm_eps gives them: season => episode =>
// array(its number, season, episode of Cinemeta by its run, mel_cin_pair; 0, 0 for none: a number of no pair or
// before the first run). A number after the last of the runs goes on in it (mel_cm_cin_runs).
/**
 * @param MelCardMeta $m
 * @param list<array{int, int, int}> $runs
 * @return array<int, array<int, array{int, int, int}>>
 */
function mel_cm_run_pairs($m, $runs)
{
    $out = array();
    foreach ($m['seasons'] as $s => $eps)
    {
        foreach ($eps as $ep)
        {
            $p = mel_cin_pair($runs, $ep['e']);
            $out[$s][$ep['e']] = $p ? array($ep['e'], $p[0], $p[1]) : array($ep['e'], 0, 0);
        }
    }
    return $out;
}

// Meta $m of a series by TMDB numbered by the pairs of Cinemeta $pairs of its episodes (mel_cm_eps: the server
// paired them, imdbPairs), as the native card of the Dune has it and AIOStreams asks: the seasons of Cinemeta, s
// and e of an episode its pair; one of a pair of another kind (One Piece E590 of S0E39 of Cinemeta) or of a pair taken
// left out, season 0 too, a special kept only with its pair in S0 of Cinemeta (no runs of it), season_numbers anew
// (mel_cm_out), by_cin set. An episode of no pair (not 0, not of the tail) by its number of TMDB only as mel_cm_unpaired
// has it, never by the runs file (left out). An anime numbered on by TMDB
// (mel_cm_numbered_on: One Piece S21E923) also cin: the runs of its numbers by the pairs (mel_cm_cin_runs; 923
// of S21E32, absoluteEpisode). The episodes of the tail of another title $tails (mel_cm_eps; the owner 14.12.2026,
// variant A): the season the last of Cinemeta of the title + the place of its season of TMDB among those of the tail
// (Bleach TMDB S2 is S17), the episode its number of TMDB; tail: "q:e" of them => their pair "<tt>:<s>:<e>", the streams
// are asked by it (mel_stream_ask). A special of TMDB of the tail left out. One line of the log, of $what: where the pairs
// are from; the episodes of no pair shown by TMDB and those left out in it.
/**
 * @param MelCardMeta $m
 * @param array<int, array<int, array{int, int, int}>> $pairs
 * @param string $what
 * @param array<int, array<int, string>> $tails
 * @return MelCardMeta
 */
function mel_cm_pairs($m, $pairs, $what, $tails = array())
{
    // Of the seasons of TMDB: before they and by_cin change (mel_cm_req_s with by_cin gives the season as it is).
    $on = mel_cm_numbered_on($m);
    $by = array();
    $abs = array();
    $map = array();
    $none = 0;
    $tail = array();
    // Of a season of TMDB (not 0): its episodes of no pair; its last episode with a pair (any) and the season of the pair.
    $unp = array();
    $last = array();
    foreach ($m['seasons'] as $s => $eps)
    {
        foreach ($eps as $ep)
        {
            // The tail apart first: its numbers are not of the title, no runs of them (mel_cm_cin_runs).
            if ($s > 0 && isset($tails[$s][$ep['e']]))
            {
                $tail[$s][$ep['e']] = $ep;
                continue;
            }
            list($n, $ps, $pe) = $pairs[$s][$ep['e']];
            if ($n > 0 && $s > 0)
                $abs[$n] = $n;
            if ($s > 0 && $pe > 0)
                $last[$s] = array($ep['e'], $ps);
            if ($s > 0 && $pe === 0)
            {
                $unp[$s][$ep['e']] = $ep;
                continue;
            }
            // $pe === 0: S0 only here (S1 and up of no pair in $unp)
            if ($pe === 0 || ($ps === 0) !== ($s === 0) || isset($by[$ps][$pe]))
            {
                $none++;
                continue;
            }
            $by[$ps][$pe] = array_merge($ep, array('s' => $ps, 'e' => $pe));
            if ($n > 0 && $s > 0)
                $map[$n] = array($ps, $pe);
        }
    }
    // In this order: the pairs, the tail after the last season of Cinemeta of them, then anything else put in $by.
    $cin_max = $by ? max(array_keys($by)) : 0;
    ksort($abs);
    $runs = $map && $on ? mel_cm_cin_runs(array_values($abs), $map) : array();
    list($m['tail'], $log) = mel_cm_tail_seasons($by, $tail, $tails, $cin_max);
    // The runs file (mel_cm_parse): all of no pair left out, mel_cm_unpaired not for it.
    $shown = 0;
    if ($what === 'runs file')
    {
        foreach ($unp as $eps)
            $none += count($eps);
    }
    else
    {
        list($shown, $left) = mel_cm_unpaired($by, $unp, $last, $tail, $on);
        $none += $left;
    }
    $m['seasons'] = mel_cm_sorted($by);
    $m['season_numbers'] = mel_cm_out($m['seasons']);
    $m['by_cin'] = true;
    $m['cin'] = $runs;
    $sp = isset($by[0]) ? count($by[0]) : 0;
    // $none: left out - of no pair (mel_cm_unpaired), a pair repeated (taken) or of another kind (S0 and up mixed).
    mel_log(sprintf('card: %s %s: %d seasons, %d specials, %d out, %d shown by TMDB, %d left out, %d runs', $what,
        $m['id'], count($m['seasons']) - ($sp > 0 ? 1 : 0), $sp, count($m['season_numbers']), $shown, $none, count($runs)) .
        $log);
    return $m;
}

// The episodes of the tail of another title $tail (mel_cm_pairs: TMDB season => episode => the episode) put in $by: a
// season each, by the order of TMDB, from $cin_max + 1 ($cin_max the last season of Cinemeta of the title), the episode
// its number of TMDB. -> array(tail: "q:e" => its pair "<tt>:<s>:<e>" of $tails, the end of the log line of the pairs:
// ", tail S17: 50 episodes of tt14986406", "" for none).
/**
 * @param array<int, array<int, MelCardEp>> $by
 * @param array<int, array<int, MelCardEp>> $tail
 * @param array<int, array<int, string>> $tails
 * @param int $cin_max
 * @return array{array<string, string>, string}
 */
function mel_cm_tail_seasons(&$by, $tail, $tails, $cin_max)
{
    ksort($tail);
    $q = $cin_max;
    $out = array();
    $log = array();
    foreach ($tail as $s => $eps)
    {
        $q++;
        foreach ($eps as $e => $ep)
        {
            $by[$q][$e] = array_merge($ep, array('s' => $q));
            $out["$q:$e"] = $tails[$s][$e];
        }
        $first = array_keys($eps);
        $tt = explode(':', $tails[$s][$first[0]]);
        $log[] = sprintf('S%d: %d episodes of %s', $q, count($eps), $tt[0]);
    }
    return array($out, $log ? ', tail ' . implode(', ', $log) : '');
}

// The episodes of no pair of Cinemeta $unp (mel_cm_pairs: TMDB season, not 0 => episode => the episode; not of the tail)
// put in $by (with the pairs and the tail) by their numbers of TMDB, after the tail, in two cases only (the owner
// 14.12.2026, variant B): the tail of its season (its last episode with a pair, $last: season => array(its number of
// TMDB, the season of Cinemeta of the pair), is of the same season of Cinemeta, the episode is after that one and next to
// the last number of that season of $by, as Cinemeta lags: S9E4-E5 after S9E1-E3) and a new season (none of its season
// of TMDB has a pair or is of the tail $tail, $by has no such season; its episodes from E1 on with no gap: S2 E1, E3 shows
// E1 only, S2 E5-E6 none; not for an anime numbered on $on, as One Piece S24 E1181 of no pair is no season of
// Cinemeta). Else left out: One Piece E590 (S0E39 of Cinemeta), a gap, a number taken, a season of Cinemeta of other
// episodes (Bleach TYBW, TMDB S2). Asked by it as by a pair (mel_stream_ask), an episode not out a tile "soon" as with a
// pair. Not for the runs file (mel_cm_parse, no pairs; mel_cm_pairs leaves its episodes of no pair out): a number after
// the last run goes on in it (a pair), and one of no pair (a run of season 0, before the first run) of an anime numbered
// on by TMDB in S1 has its number of Cinemeta there (a special of TMDB S1E4 after S1E1-E3 would show as S1E4).
// -> array(shown, left out).
/**
 * @param array<int, array<int, MelCardEp>> $by
 * @param array<int, array<int, MelCardEp>> $unp
 * @param array<int, array{int, int}> $last
 * @param array<int, array<int, MelCardEp>> $tail
 * @param bool $on
 * @return array{int, int}
 */
function mel_cm_unpaired(&$by, $unp, $last, $tail, $on)
{
    $shown = 0;
    $left = 0;
    foreach ($unp as $s => $eps)
    {
        ksort($eps);
        $new = !$on && !isset($last[$s]) && !isset($tail[$s]) && !isset($by[$s]);
        $cin_top = !empty($by[$s]) ? max(array_keys($by[$s])) : 0;
        foreach ($eps as $e => $ep)
        {
            $ok = $new;
            if (isset($last[$s]))
            {
                list($le, $ls) = $last[$s];
                $ok = $ls === $s && $e > $le;
            }
            if (!$ok || $e !== $cin_top + 1)
            {
                $left++;
                continue;
            }
            $by[$s][$e] = $ep;
            $cin_top = $e;
            $shown++;
        }
    }
    return array($shown, $left);
}

// The season the streams of season $s of meta $m are asked by: $s of the seasons of Cinemeta (by_cin); by TMDB
// 1 for one numbered on from season 1 (its first episode the last of the season before + 1, and so each season
// back to 1: One Piece S2 is E62-E77 after E1-E61, asked as :1:62, the episode as the absolute number), else
// $s (season 0 too). The history of such an episode is written so too.
/**
 * @param MelCardMeta $m
 * @param int $s
 * @return int
 */
function mel_cm_req_s($m, $s)
{
    if ($m['by_cin'] || $s < 1)
        return $s;
    for ($t = $s; $t > 1; $t--)
    {
        if (!isset($m['seasons'][$t][0], $m['seasons'][$t - 1][0]))
            return $s;
        $prev = $m['seasons'][$t - 1];
        if ($m['seasons'][$t][0]['e'] !== $prev[count($prev) - 1]['e'] + 1)
            return $s;
    }
    return 1;
}

// The key of episode $e of season $s of meta $m in the history and the marks: "q:e", q the season it is asked
// by (mel_cm_req_s; by the seasons of Cinemeta s, by_cin of mel_cm_pairs).
/**
 * @param MelCardMeta $m
 * @param int $s
 * @param int $e
 * @return string
 */
function mel_cm_hkey($m, $s, $e)
{
    return mel_cm_req_s($m, $s) . ":$e";
}

// The episodes of meta $m, those not out too, by the season they are asked by (mel_cm_req_s):
// season => episode numbers, ascending (mel_wh_pick: the next one in this order). No season 0: the next episode of
// the series is never a special.
/**
 * @param MelCardMeta $m
 * @return array<int, list<int>>
 */
function mel_cm_lists($m)
{
    $out = array();
    foreach ($m['seasons'] as $s => $eps)
    {
        if ($s === 0)
            continue;
        $q = mel_cm_req_s($m, $s);
        foreach ($eps as $ep)
            $out[$q][] = $ep['e'];
    }
    foreach ($out as $q => $list)
    {
        sort($list);
        $out[$q] = array_values(array_unique($list));
    }
    ksort($out);
    return $out;
}

// The titles of the episodes of meta $m for the player (mel_ser_name): the key of an episode as the list asks it
// (mel_cm_hkey, as the history) => its title, the episodes of no title (a stub of the server too, mel_cm_ep_title) left
// out. All the seasons: the lazy episodes go on into the next one (mel_next).
/**
 * @param MelCardMeta $m
 * @return array<string, string>
 */
function mel_cm_titles($m)
{
    $out = array();
    foreach ($m['seasons'] as $s => $eps)
    {
        foreach ($eps as $ep)
        {
            if ($ep['title'] !== '')
                $out[mel_cm_hkey($m, $s, $ep['e'])] = $ep['title'];
        }
    }
    return $out;
}

// Episode $e of season $q as asked (mel_cm_req_s) -> its season of meta $m: $q if it has it, else
// the one numbered on from the season before that has it; -1 for none (0 is the season of the specials).
/**
 * @param MelCardMeta $m
 * @param int $q
 * @param int $e
 * @return int
 */
function mel_cm_season_of($m, $q, $e)
{
    foreach ($m['seasons'] as $s => $eps)
    {
        if (($s === $q || ($q === 1 && mel_cm_req_s($m, $s) === 1)) && mel_cm_ep_index($eps, $e) >= 0)
            return $s;
    }
    return -1;
}

// The index of episode $e in $eps (a season of the meta), -1 for none.
/**
 * @param list<MelCardEp> $eps
 * @param int $e
 * @return int
 */
function mel_cm_ep_index($eps, $e)
{
    foreach ($eps as $i => $ep)
    {
        if ($ep['e'] === $e)
            return $i;
    }
    return -1;
}

// The episodes of meta $m in all.
/**
 * @param MelCardMeta $m
 * @return int
 */
function mel_cm_eps_count($m)
{
    $n = 0;
    foreach ($m['seasons'] as $list)
        $n += count($list);
    return $n;
}

// --- The numbering of Cinemeta (the pairs of the server, mel_cm_pairs).

// Meta $m of a series by TMDB has seasons after the first, each numbered on from season 1 (mel_cm_req_s: One
// Piece S2 is E62-E77, S23 E1156-E1180): an anime whose numbers (absoluteEpisode) the list and the own card show.
// Season 0 (specials) not counted.
/**
 * @param MelCardMeta $m
 * @return bool
 */
function mel_cm_numbered_on($m)
{
    $seasons = $m['seasons'];
    unset($seasons[0]);
    if (count($seasons) < 2)
        return false;
    foreach (array_keys($seasons) as $s)
    {
        if (mel_cm_req_s($m, $s) !== 1)
            return false;
    }
    return true;
}

// The numbers $a of the episodes of a series (absoluteEpisode, ascending) with their pairs of Cinemeta $map
// (number => array(season, episode)) -> runs of them: list of array(the first number, the season of Cinemeta,
// its episode), the next numbers the next episodes of the season up to the next run; season 0: numbers of no
// pair. The numbers after the last pair go on in its run (Cinemeta has no episode of the meta yet). The runs of
// One Piece: one a season of Cinemeta and one a number of no pair, under 40.
/**
 * @param list<int> $a
 * @param array<int, array{int, int}> $map
 * @return list<array{int, int, int}>
 */
function mel_cm_cin_runs($a, $map)
{
    $out = array();
    $last = '';
    $end = $map ? max(array_keys($map)) : 0;
    foreach ($a as $n)
    {
        if ($end > 0 && $n > $end)
            break;
        $p = isset($map[$n]) ? $map[$n] : array(0, 0);
        $k = $p[0] > 0 ? $p[0] . ':' . ($p[1] - $n) : '0';
        if ($k !== $last)
            $out[] = $p[0] > 0 ? array($n, $p[0], $p[1]) : array($n, 0, 0);
        $last = $k;
    }
    return $out;
}

// The meta of tile $t for its card: from memory if parsed less than MEL_CM_TTL ago (a series with its tail late, an
// anime numbered on without the pairs of Cinemeta, or any series without the pairs at its first answer:
// MEL_CM_TTL_NO_PAIRS), else asked.
// -> err: '' or why there is none: noid (nothing to ask by), the errors of mel_cat_get (net,
// timeout, big, rate, server, notfound, http, bad), other (the meta of another title); meta: the
// parsed one or null. Only a parsed meta is kept: a failure is asked again at the next opening.
// Kept: MEL_CM_KEEP titles and MEL_CM_KEEP_EPS episodes in all at most, the one expiring soonest (t + ttl) goes first. The runs of an anime
// numbered on (cin, mel_cm_pairs) to their file too (mel_cin_save): the ways in of the native card number its
// episodes by them. The tile of an asked meta of a title of the history to the meta of the row "Continue"
// (mel_cpm_of_card, cp_meta.php). The pairs of the tail of another title (tail, mel_cm_pairs) to their file too
// (mel_tail_save), for the same ways in.
/**
 * @param MelCatTile $t
 * @return array{err: string, meta: MelCardMeta|null}
 */
function mel_cm_get($t)
{
    $id = mel_cm_id($t);
    if ($id === '')
        return array('err' => 'noid', 'meta' => null);
    $type = $t['type'];
    $key = "$type:$id";
    $now = time();
    $prev_no = false;
    if (isset(MelCm::$cache[$key]))
    {
        $c = MelCm::$cache[$key];
        // The clock going back is not trusted.
        if ($now >= $c['t'] && $now - $c['t'] < $c['ttl'])
        {
            mel_log("card: meta $key cached");
            return array('err' => '', 'meta' => $c['m']);
        }
        $prev_no = !empty($c['nop']);
        unset(MelCm::$cache[$key]);
    }
    $series = $type === 'series';
    $g = mel_cat_get("meta/$type/$id.json", "meta $key", 'meta', $series ? MEL_CM_SERIES_TOTAL : MEL_CARD_META_TOTAL, true,
        mel_cm_max_bytes($series));
    if ($g['err'] !== '')
        return array('err' => $g['err'], 'meta' => null);
    if (!mel_cm_same($g['list'], $id))
    {
        mel_log("card: meta $key of another title");
        return array('err' => 'other', 'meta' => null);
    }
    $m = mel_cm_parse($g['list'], $type, $id, $now);
    $late = $series && mel_str($g['list'], 'imdbTail') === 'late';
    $no = $series && isset($g['list']['imdbPairs']) && $g['list']['imdbPairs'] !== true;
    // 60 s for a tail late of any series (the next request gets its pairs), an anime numbered on without the pairs
    // (its numbering changes with them; its runs file has the runs of its numbers, cin) and the first answer without
    // the pairs of any series (Cinemeta may have just timed out in 3 s; the next request gets them): another series
    // without the pairs is kept an hour only on a repeat (the previous kept answer of the key was without them: the
    // server remembers "does not know" for an hour).
    $ttl = $late || ($no && (mel_cm_numbered_on($m) || $m['cin'] || !$prev_no)) ? MEL_CM_TTL_NO_PAIRS : MEL_CM_TTL;
    unset($g);
    if ($m['cin'])
        mel_cin_save($m['imdb'], $m['cin']);
    if ($m['tail'])
        mel_tail_save($m['imdb'], $m['tail']);
    mel_cpm_of_card($t, $m['tile']);
    $eps = mel_cm_eps_count($m);
    // Seasons with no season 0, its episodes apart (as the log of the pairs, mel_cm_pairs).
    $sp = isset($m['seasons'][0]) ? count($m['seasons'][0]) : 0;
    mel_log(sprintf('card: meta %s: imdb %s, %d seasons, %d specials, %d episodes, %d seasons out, %d actors, %d directors, %d writers, %d creators, collection %s, anime %s',
        $key, $m['imdb'] !== '' ? $m['imdb'] : 'none', count($m['seasons']) - ($sp > 0 ? 1 : 0), $sp, $eps,
        count($m['season_numbers']),
        count($m['cast']), count($m['directors']), count($m['writers']), count($m['creators']),
        $m['collection']['id'] !== '' ? $m['collection']['id'] : 'none',
        $m['anime']['id'] !== '' ? $m['anime']['id'] : 'none'));
    if ($eps > MEL_CM_KEEP_EPS)
        return array('err' => '', 'meta' => $m);
    MelCm::$cache[$key] = array('t' => $now, 'ttl' => $ttl, 'n' => $eps, 'm' => $m, 'nop' => $no);
    $sum = 0;
    foreach (MelCm::$cache as $c)
        $sum += $c['n'];
    // The one that expires soonest goes first (a short-lived meta before the fresh hour ones), ties: the one inserted
    // first; the meta just kept is not evicted while there are others (a fresh 60 s one among hour ones stays).
    while (count(MelCm::$cache) > MEL_CM_KEEP || $sum > MEL_CM_KEEP_EPS)
    {
        $old_k = '';
        $old_at = 0;
        $others = count(MelCm::$cache) > 1;
        foreach (MelCm::$cache as $k => $c)
        {
            if ($others && $k === $key)
                continue;
            $at = $c['t'] + $c['ttl'];
            if ($old_k === '' || $at < $old_at)
            {
                $old_k = $k;
                $old_at = $at;
            }
        }
        $c = MelCm::$cache[$old_k];
        unset(MelCm::$cache[$old_k]);
        $sum -= $c['n'];
    }
    return array('err' => '', 'meta' => $m);
}

// The description of episode $ep of the meta of the series of tile $t whole (the window of the full text): that of the
// meta kept (mel_cm_get), when it is not cut there ("..." at its end: MEL_CM_EP_DESC_MAX, mel_cm_eps); else the meta
// asked anew (MEL_CM_EP_FULL_S s at most), parsed with descriptions of MEL_CM_DESC_MAX (the numbers of the episodes as
// the card has them: the pairs of Cinemeta, the runs file) and not kept - that of the same episode there. A failure, no
// such episode, its description empty there, or not starting with that kept (the numbers changed: the meta without the
// pairs of Cinemeta numbers by TMDB, with them by Cinemeta - another episode there; as mel_oc_desc): that kept.
/**
 * @param MelCatTile $t
 * @param MelCardEp $ep
 * @return string
 */
function mel_cm_ep_full($t, $ep)
{
    $id = mel_cm_id($t);
    if (substr($ep['desc'], -3) !== '...' || $id === '' || $t['type'] !== 'series')
        return $ep['desc'];
    $g = mel_cat_get("meta/series/$id.json", "meta series:$id for the episode S{$ep['s']}E{$ep['e']} whole", 'meta',
        MEL_CM_EP_FULL_S, true, MEL_CM_SERIES_BYTES);
    if ($g['err'] !== '' || !mel_cm_same($g['list'], $id))
        return $ep['desc'];
    $m = mel_cm_parse($g['list'], 'series', $id, time(), MEL_CM_DESC_MAX);
    unset($g);
    $eps = isset($m['seasons'][$ep['s']]) ? $m['seasons'][$ep['s']] : array();
    $i = mel_cm_ep_index($eps, $ep['e']);
    $desc = $i >= 0 ? $eps[$i]['desc'] : '';
    $kept = substr($ep['desc'], -3) === '...' ?
        rtrim(mb_substr($ep['desc'], 0, mb_strlen($ep['desc'], 'UTF-8') - 3, 'UTF-8')) : $ep['desc'];
    if ($desc !== '' && strpos($desc, $kept) !== 0)
    {
        mel_log("card: the episode S{$ep['s']}E{$ep['e']} of series:$id whole: the text of another episode there, that kept");
        return $ep['desc'];
    }
    mel_log("card: the episode S{$ep['s']}E{$ep['e']} of series:$id whole: " . ($desc !== '' ? mb_strlen($desc, 'UTF-8') .
        ' characters' : 'none there, that kept'));
    return $desc !== '' ? $desc : $ep['desc'];
}
