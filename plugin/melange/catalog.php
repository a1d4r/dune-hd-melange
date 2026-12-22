<?php
// Client of the catalog: rows of the shared AIOMetadata instance (Stremio addon
// protocol), its search, a cache on the device and the last good copy on a
// failure. Data only, no screens. Needs parse.php, http_client.php (mel_http_get, mel_http_get_many), main.php
// (mel_log) and settings_files.php (mel_write_file, mel_data_dir), on the settings page cgi/lib/rows.php; a listing
// of php_server hidden_titles.php too (mel_ht_now, mel_ht_off: the filter of mel_cat_take).
// Types in the PHPDoc (MelCatRow and others): phpstan-types.neon of the repository.

define('MEL_CAT_BASE', 'https://aiometadata.kompotik.com/stremio/');
// The shared config of the instance: public, as the apikey of the own JacRed, and
// read-only without its password. CI of this repository
// allows this one value.
define('MEL_CAT_UUID', 'e3778c33-0d0e-4d2e-a4db-a817b2d506f4');
// The suggestions of the same server while a query is typed (the search screen, search_bg.php): a GET of
// <type>/<query>.json, no UUID; {"metas": [up to 20 tiles], "partial": bool}.
define('MEL_CAT_SUGGEST', 'https://aiometadata.kompotik.com/suggest/v1/');

// Timeouts of a request, s: a cold row of the server takes up to 4.5 s.
define('MEL_CAT_CONNECT', 5);
define('MEL_CAT_TOTAL', 15);
// A bigger reply (decoded) is cut off while it loads: 3 times the largest seen
// (344 KB). Over this many objects and lists it is not decoded: 1 MB of "{}," takes
// more than the 128 MB of PHP in json_decode, a Fatal; a real page of 50 tiles has
// ~1600 of them, its links aside.
define('MEL_CAT_MAX_BYTES', 1048576);
define('MEL_CAT_MAX_NODES', 40000);
// Tiles kept of a page, the rest only counts for skip: the server sends up to 50.
define('MEL_CAT_PAGE_TILES', 200);

// Listing of a row. skip of 1000 and more is a 404 of the server, so the row ends
// there. The state lives 5 h: the cursor of the server lives 6 h, and a lost one
// silently loses tiles.
define('MEL_CAT_SKIP_MAX', 1000);
define('MEL_CAT_STATE_TTL', 18000);
// Pages past the first one call of mel_cat_more asks at most while the filter ("Скрыть", the age, the IMDb rating:
// mel_ht_off) takes all their new tiles; then the listing ends (end "filter"): a strict age would page a row of trends
// to the limit of skip.
define('MEL_CAT_FILTER_PAGES', 3);
// skip of a search goes by pages: the server asks its engine for page
// ceil(skip / size) + 1 and sends what of it passed the filters, so skip by the tiles
// got would ask for the same page again. 20 is the smallest page of the search engines
// of the server (TMDB, Kitsu 20; MAL, TVDB 25; Trakt 30): with a bigger one a page
// only comes twice (repeats are dropped), a step over the page would silently skip
// results. Not fitted to the engine on purpose.
define('MEL_CAT_SEARCH_PAGE', 20);
// s from the start of a search after which no pages past the first are asked (those the filter of the age goes on to
// either: mel_cat_search): a page takes 0.2-1.9 s, the first pages keep MEL_CAT_TOTAL each, so the worst case of a
// search stays that of its first pages alone.
define('MEL_CAT_SEARCH_WAIT', 10);

// Cache in data_dir/catalog: a failure right after a reboot has it too, tmp_dir
// (RAM) would not. Fresh for 1 h: first pages are not asked again (the server
// keeps rows for a day). Kept for 30 days as the last good
// copy: an older row is of little use, and TMDB allows 6 months at most. 8 MB,
// 400 files: ~80 pages of 100 KB (json_encode makes Cyrillic 6 bytes a letter),
// the oldest go first.
// The version of the copies, and the oldest one still read. Raise MEL_CAT_CACHE_V for a new key of the tile the code
// needs at once (ageUs of 3: the filter of the age): a copy of an older version from MEL_CAT_CACHE_V_MIN on is shown as
// saved long ago (mel_cat_cache_read), asked anew before the other old ones, mel_cat_tile makes its key empty until
// then. Raise MEL_CAT_CACHE_V_MIN to it when mel_cat_tile makes a wrong tile of an older copy (a key of another
// meaning, another layout): those under it are dropped. A new key that may stay empty: neither. The copies of the
// manifest and of the cards (catalog_card.php) have the same version: for them a raise of MEL_CAT_CACHE_V is "old, ask
// anew", another layout of their data one of MEL_CAT_CACHE_V_MIN. The index of the copies (mel_cat_cache_keys) reads
// only MEL_CAT_CACHE_V.
define('MEL_CAT_CACHE_V', 3);
define('MEL_CAT_CACHE_V_MIN', 2);
define('MEL_CAT_FRESH', 3600);
// The copy of the manifest is not asked again for 10 min (mel_cat_manifest_recent): rows added or
// removed on the server show within it, an opening or a switch of the tab does not wait ~1 s for it.
define('MEL_CAT_MANIFEST_FRESH', 600);
define('MEL_CAT_KEEP', 2592000);
define('MEL_CAT_CACHE_BYTES', 8388608);
define('MEL_CAT_CACHE_FILES', 400);
define('MEL_CAT_MANIFEST_KEY', 'manifest');

define('MEL_CAT_NAME_MAX', 200);
define('MEL_CAT_DESC_MAX', 1200);
define('MEL_CAT_URL_MAX', 1000);
// A TMDB address in the URLs of the tiles (the logo, the fanart of the card backgrounds, mel_catv_card).
define('MEL_CAT_TMDB', 'https://image\.tmdb\.org/t/p/[a-z0-9_]+/');
define('MEL_CAT_GENRES_MAX', 8);
define('MEL_CAT_CAST_MAX', 3);
define('MEL_CAT_QUERY_MAX', 100);
// err of mel_cat_more with the replies ready ($ready) for a page not among them: not asked.
define('MEL_CAT_WAIT', 'wait');

class MelCatCopies
{
    // The index of the copies of the rows on the disk (mel_cat_cache_index): each file (mel_cat_cache_dir) as it was
    // when its keys were read ("mtime:size") and its mtime, its keys ("<type>|imdb:<IMDb>", "<type>|tmdb:<TMDB>"), and
    // the file of each key (of the newest file). Memory of php_server.
    /** @var array<string, string> */
    public static $sig = array();
    /** @var array<string, int> */
    public static $mtime = array();
    /** @var array<string, list<string>> */
    public static $keys = array();
    /** @var array<string, string> */
    public static $map = array();

    // The index forgotten (a new php_server).
    /**
     * @return void
     */
    public static function reset()
    {
        self::$sig = array();
        self::$mtime = array();
        self::$keys = array();
        self::$map = array();
    }
}

// --- Requests.

// The only place that adds the UUID to an address: no log or cache gets this URL.
/**
 * @param string $path
 * @return string
 */
function mel_cat_url($path)
{
    return MEL_CAT_BASE . MEL_CAT_UUID . '/' . $path;
}

// The clock of a budget: mel_now of main.php (a test's clock too); the settings page's rows.php has no main.php.
/**
 * @return float
 */
function mel_cat_now()
{
    return function_exists('mel_now') ? mel_now() : microtime(true);
}

// One GET -> array(err: '' or why it failed, list: the JSON list in $field, curl28: a timeout of curl, connected or not).
// err: net (transport; a timeout before a connection too: the server out of reach),
// timeout (curl 28 once connected: a slow reply), big (over the limit), rate (429), server (5xx),
// notfound (404), http (another status), bad (not the JSON expected). A failure
// is never an empty list. $what: for the log, no URL and no reply there; '' no line (the
// caller logs a sum of its requests). $limit: s
// the request may take at most (a fraction too: mel_http_get), 0 for the usual timeouts; over
// MEL_CAT_TOTAL (15 s) it is cut to that, silently. $one: $field holds one
// object (the meta of a title), not a list; null or a list there is bad. $max: bytes of the
// decoded reply at most (big over it).
/**
 * @param string $path
 * @param string $what
 * @param string $field
 * @param float|int $limit
 * @param bool $one
 * @param int $max
 * @return array{err: string, list: array<mixed>, curl28: bool} list: the object itself when $one
 */
function mel_cat_get($path, $what, $field, $limit = 0, $one = false, $max = MEL_CAT_MAX_BYTES)
{
    return mel_cat_reply(mel_http_get_req(mel_cat_req($path, $limit, $max)), $what, $field, $one);
}

// One GET $q (array(URL, connect, total, max), as a request of mel_http_get_many) by mel_http_get -> array(HTTP code,
// body, err, connected, s it took), as a reply of mel_http_get_many. Here, not in http_client.php: the settings page
// (cgi/lib/rows.php) has its own mel_http_get and no http_client.php.
/**
 * @param array{string, float|int, float|int, int} $q
 * @return array{int, string, string, bool, float}
 */
function mel_http_get_req($q)
{
    $t = microtime(true);
    $err = '';
    $connected = true;
    list($code, $body) = mel_http_get($q[0], $err, $q[1], $q[2], $q[3], $connected);
    return array($code, $body, $err, (bool) $connected, microtime(true) - $t);
}

// The GETs of paths $paths (key => array(path, what)) at once (mel_http_get_many; the caller keeps to MEL_HTTP_PAR),
// each as mel_cat_get with the same $field, $limit, $one, $max (or those of its key: $field, $limit, $one, $max arrays;
// each request its own timeout, the batch the longest of them) and its line of the log -> key => array(err, list) in the order of $paths; null: no curl_multi (the caller asks one by one,
// mel_cat_get).
/**
 * @param array<array-key, array{string, string}> $paths
 * @param string|array<array-key, string> $field per path when an array
 * @param float|int|array<array-key, float|int> $limit per path when an array
 * @param bool|array<array-key, bool> $one per path when an array
 * @param int|array<array-key, int> $max per path when an array
 * @return array<array-key, array{err: string, list: array<mixed>, curl28: bool}>|null
 */
function mel_cat_get_many($paths, $field, $limit = 0, $one = false, $max = MEL_CAT_MAX_BYTES)
{
    $reqs = array();
    foreach ($paths as $k => $p)
        $reqs[$k] = mel_cat_req($p[0], is_array($limit) ? $limit[$k] : $limit, is_array($max) ? $max[$k] : $max);
    $res = mel_http_get_many($reqs);
    if ($res === null)
        return null;
    $out = array();
    foreach ($paths as $k => $p)
    {
        $out[$k] = mel_cat_reply($res[$k], $p[1], is_array($field) ? $field[$k] : $field, is_array($one) ? $one[$k] : $one);
        // The body of each freed as it is parsed.
        unset($res[$k]);
    }
    return $out;
}

// The GET of $path (mel_cat_get) -> array(URL, connect, total, max) of mel_http_get.
/**
 * @param string $path
 * @param float|int $limit
 * @param int $max
 * @return array{string, float|int, float|int, int}
 */
function mel_cat_req($path, $limit, $max)
{
    $total = $limit > 0 ? min($limit, MEL_CAT_TOTAL) : MEL_CAT_TOTAL;
    return array(mel_cat_url($path), min(MEL_CAT_CONNECT, $total), $total, $max);
}

// The reply $r (array(HTTP code, body, err, connected, s it took) of mel_http_get) of a GET of mel_cat_get, its line
// of the log -> array(err, list, curl28) as mel_cat_get.
/**
 * @param array{int, string, string, bool, float} $r
 * @param string $what
 * @param string $field
 * @param bool $one
 * @return array{err: string, list: array<mixed>, curl28: bool}
 */
function mel_cat_reply($r, $what, $field, $one)
{
    list($code, $body, $err, $connected, $s) = $r;
    unset($r);
    $size = strlen($body);
    $status = $err !== '' ? $err : "HTTP $code";
    $why = '';
    $list = array();
    if ($err === MEL_HTTP_TOO_BIG)
        $why = 'big';
    else if (strpos($err, 'curl 28:') === 0 && $connected)
        $why = 'timeout';
    else if ($err !== '')
        $why = 'net';
    else if ($code === 429)
        $why = 'rate';
    else if ($code === 404)
        $why = 'notfound';
    else if ($code >= 500)
        $why = 'server';
    else if ($code !== 200)
        $why = 'http';
    else
    {
        $j = substr_count($body, '{') + substr_count($body, '[') <= MEL_CAT_MAX_NODES ? json_decode($body, true) : null;
        // An array in PHP may be an object in JSON: only a list goes on.
        // No ternary on the array: PHP 5.3 would copy it.
        $ok = is_array($j) && isset($j[$field]) && is_array($j[$field]);
        if ($ok)
        {
            $is_list = !$j[$field] || isset($j[$field][0]) || array_key_exists(0, $j[$field]);
            $ok = $one ? $j[$field] && !$is_list : $is_list;
        }
        if ($ok)
            $list = $j[$field];
        else
            $why = 'bad';
    }
    unset($body, $j);
    if ($what !== '')
        mel_log(sprintf('catalog: %s: %s, %d bytes, %d items, %.0f ms%s', $what, $status, $size, $one ? ($list ? 1 : 0) : count($list),
            $s * 1000, $why !== '' ? ", failed: $why" : ''));
    return array('err' => $why, 'list' => $list, 'curl28' => strpos($err, 'curl 28:') === 0);
}

// The err of mel_cat_reply is the server down: no request of the next row after it. A timeout is not: a slow row or the
// end of the limit (mel_catv_open, mel_tv_refresh).
/**
 * @param string $err
 * @return bool
 */
function mel_cat_err_down($err)
{
    return in_array($err, array('net', 'rate', 'server'), true);
}

// --- Rows.

// The group of a row, by its id: the manifest has no such field. 'other' for the
// rest; a group new to the plugin comes as it is, its name on the screen is not here.
/**
 * @param string $id
 * @return string
 */
function mel_cat_group($id)
{
    if (preg_match('/^tmdb\.discover\.[^.]+\.([^.]+)\./', $id, $m))
        return $m[1];
    if (strpos($id, 'anilist.') === 0)
        return 'anime';
    // The rows the server makes itself (fresh.py): custom.<group>.<...> (custom.fresh.kt-new,
    // custom.top.kp-top250-movies); a server row gets its group with no new version.
    if (preg_match('/^custom\.([^.]+)\./', $id, $m))
        return $m[1];
    // A list of MDBList with a group: mdblist.<list>.<group>.<...> (mdblist.254247.runtime.short).
    if (preg_match('/^mdblist\.[0-9]+\.([^.]+)\./', $id, $m))
        return $m[1];
    return $id === 'tmdb.trending' || $id === 'tmdb.top' || $id === 'tmdb.top_rated' || strpos($id, 'letterboxd.') === 0 ? 'top' : 'other';
}

// The groups of the screens in their order: GROUPS of web/src/rows.ts, the menu of the rows
// (mel_catv_lcfg_groups). A group of mel_cat_group not here is "other" there.
/**
 * @return list<string>
 */
function mel_cat_groups()
{
    return array('top', 'fresh', 'ru', 'ru-services', 'genres', 'theme', 'studios', 'decades', 'years',
        'streaming', 'world', 'runtime', 'anime', 'other');
}

// The group of the row $r on the screens: its own (mel_cat_group), if one of mel_cat_groups, else "other".
/**
 * @param array{group: string} $r
 * @return string
 */
function mel_cat_block($r)
{
    return in_array($r['group'], mel_cat_groups(), true) ? $r['group'] : 'other';
}

// The rows $rows by groups (mel_cat_block): group => its rows, the groups in the order of their
// first row, the rows of each in their order. The same rule as blocksOf of web/src/rows.ts.
/**
 * @param list<MelCatRow> $rows
 * @return array<string, list<MelCatRow>>
 */
function mel_cat_blocks($rows)
{
    $out = array();
    foreach ($rows as $r)
        $out[mel_cat_block($r)][] = $r;
    return $out;
}

// The rows $rows with those of a group together (mel_cat_blocks, one after another).
/**
 * @param list<MelCatRow> $rows
 * @return list<MelCatRow>
 */
function mel_cat_by_groups($rows)
{
    $out = array();
    foreach (mel_cat_blocks($rows) as $b)
        $out = array_merge($out, $b);
    return $out;
}

// A row of the screen, or null when it can not be asked for. key: type and id
// (names repeat between the types, an id too; of a search: search/<type>,
// mel_cat_search_row), name for the screen (mel_cat_short_name), genre: the
// value to send, '' for none, home: a start row, group: mel_cat_group. $short: false for a
// name of the plugin (a search row), not one of the manifest. An id with @ first is not one: the
// keys <tab>/@<name> are of the rows of Melange (mel_cat_pseudo).
/**
 * @param mixed $type
 * @param mixed $id
 * @param string $name
 * @param string $genre
 * @param bool $home
 * @param bool $short
 * @return MelCatRow|null
 */
function mel_cat_row($type, $id, $name, $genre, $home, $short = true)
{
    static $types = array('movie' => true, 'series' => true, 'anime' => true);
    if (!is_string($type) || !isset($types[$type]) || !is_string($id) || !preg_match('/^[\x21-\x7e]{1,200}$/', $id) || $id[0] === '@')
        return null;
    $row = array('key' => "$type/$id", 'type' => $type, 'id' => $id, 'name' => '', 'genre' => $genre,
        'home' => $home, 'group' => mel_cat_group($id));
    $name = mel_one_line($name !== '' ? $name : $id);
    $row['name'] = mel_cut($short ? mel_cat_short_name($name, mel_cat_row_tab($row)) : $name, MEL_CAT_NAME_MAX);
    return $row;
}

// The tab of the catalog of a row: movie on "Movies"; series and anime (the AniList rows,
// their tiles are series) on "Series". One rule for the screen and the settings page.
/**
 * @param array{type: string} $row
 * @return string
 */
function mel_cat_row_tab($row)
{
    return $row['type'] === 'movie' ? 'movie' : 'series';
}

// The tabs in their order: movies, then series. The settings page keeps the keys of
// cat_rows in this order too (commit() of web/src/rows.ts): the start rows compare by it.
/**
 * @return list<string>
 */
function mel_cat_tabs()
{
    return array('movie', 'series');
}

// The name of a row without the type its tab ($tab: mel_cat_row_tab) already says:
// "Боевик: фильмы" -> "Боевик", "Фильмы в тренде" -> "В тренде", "2025: фильмы" -> "2025 год".
// The first letter capital after a cut. Nothing left: the name as it is. A short name stays
// as it is (the copy of the manifest keeps the short names: the rule may be tightened at
// once, to loosen it the manifest is taken anew - MEL_CAT_MANIFEST_FRESH - or the copies
// are dropped by a raise of MEL_CAT_CACHE_V). The words are of the shared config in
// Russian: with another manifest the rule finds nothing and leaves the names.
/**
 * @param string $name
 * @param string $tab
 * @return string
 */
function mel_cat_short_name($name, $tab)
{
    $w = $tab === 'movie' ? 'фильмы' : 'сериалы';
    $s = strval(preg_replace("/\\s*:\\s*$w\\z/iu", '', $name));
    $rest = trim(strval(preg_replace("/^$w\\s+/iu", '', $s)));
    if ($rest === '' || $rest === $name)
        return $name;
    if (preg_match('/^[0-9]{4}\z/', $rest))
        return "$rest год";
    return mb_strtoupper(mb_substr($rest, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($rest, 1, mb_strlen($rest, 'UTF-8'), 'UTF-8');
}

// The only place that chooses rows from the catalogs of the manifest, in its order
// (the order of the screen): rows of a known type without a required extra but
// genre. That leaves out search, calendar-videos and aiom.similar by what they are,
// not by a list of ids. A required genre goes as its first option, an optional one
// not at all ("default" of the manifest is a trap: it narrows a row to one genre).
// A start row: showInHome strictly true (service rows have no such field).
/**
 * @param array<mixed> $catalogs
 * @return list<MelCatRow>
 */
function mel_cat_pick_rows($catalogs)
{
    $rows = array();
    foreach ($catalogs as $c)
    {
        if (!is_array($c))
            continue;
        $req = array();
        foreach (mel_arr($c, 'extraRequired') as $name)
            $req[mel_str(array($name), 0)] = true;
        $genre = '';
        foreach (mel_arr($c, 'extra') as $x)
        {
            $name = mel_str($x, 'name');
            if (is_array($x) && isset($x['isRequired']) && $x['isRequired'] === true)
                $req[$name] = true;
            if ($name === 'genre')
            {
                $opts = mel_arr($x, 'options');
                $genre = mel_str($opts, 0);
            }
        }
        if (array_diff(array_keys($req), array('genre')))
            continue;
        $row = mel_cat_row(isset($c['type']) ? $c['type'] : null, isset($c['id']) ? $c['id'] : null,
            mel_str($c, 'name'), isset($req['genre']) ? $genre : '', isset($c['showInHome']) && $c['showInHome'] === true);
        if ($row && !isset($rows[$row['key']]))
            $rows[$row['key']] = $row;
    }
    return array_values($rows);
}

// The saved rows of any age within MEL_CAT_KEEP, no request -> rows, t: when saved
// (0: no copy). $raw: no prune before the read (tv_tab.php sees the copies over MEL_CAT_KEEP first).
/**
 * @param bool $raw
 * @return array{rows: list<MelCatRow>, t: int}
 */
function mel_cat_manifest_copy($raw = false)
{
    $c = mel_cat_cache_read(MEL_CAT_MANIFEST_KEY, $raw);
    $rows = array();
    foreach ($c ? $c['data'] : array() as $r)
    {
        $row = mel_cat_row(isset($r['type']) ? $r['type'] : null, isset($r['id']) ? $r['id'] : null,
            mel_str($r, 'name'), mel_str($r, 'genre'), isset($r['home']) && $r['home'] === true);
        if ($row)
            $rows[] = $row;
    }
    return array('rows' => $rows, 't' => $c ? $c['t'] : 0);
}

// The rows from the server, saved as the copy -> rows, err ('' none; mel_cat_get).
// $limit: as of mel_cat_get.
/**
 * @param int $limit
 * @return array{rows: list<MelCatRow>, err: string}
 */
function mel_cat_manifest_fetch($limit = 0)
{
    $g = mel_cat_get('manifest.json', 'manifest', 'catalogs', $limit);
    $new = mel_cat_pick_rows($g['list']);
    if ($new)
    {
        mel_cat_cache_write(MEL_CAT_MANIFEST_KEY, count($new), $new);
        return array('rows' => $new, 'err' => '');
    }
    // A manifest without rows is broken too.
    return array('rows' => array(), 'err' => $g['err'] !== '' ? $g['err'] : 'bad');
}

// The copy $c of mel_cat_manifest_copy has rows saved less than MEL_CAT_MANIFEST_FRESH ago:
// no request for the manifest. A time ahead of the clock is not recent (mel_cat_fresh_since).
/**
 * @param array{rows: list<MelCatRow>, t: int} $c
 * @return bool
 */
function mel_cat_manifest_recent($c)
{
    return $c['rows'] && time() >= $c['t'] && time() - $c['t'] < MEL_CAT_MANIFEST_FRESH;
}

// Rows of the catalog: from the cache for MEL_CAT_MANIFEST_FRESH, else from the server; on
// a failure the last good copy with stale set, err tells why ('' none; mel_cat_get).
// No copy either: no rows and err.
/**
 * @return MelCatRows
 */
function mel_cat_manifest()
{
    $c = mel_cat_manifest_copy();
    if (mel_cat_manifest_recent($c))
        return array('rows' => $c['rows'], 'stale' => false, 'err' => '');
    $new = mel_cat_manifest_fetch();
    if ($new['rows'])
        return array('rows' => $new['rows'], 'stale' => false, 'err' => '');
    return array('rows' => $c['rows'], 'stale' => (bool) $c['rows'], 'err' => $new['err']);
}

// The rows of length of movies moved from TMDB discover (with_runtime matches the runtime of any translation: films
// of 2.5 h in "up to 90 min") to lists of MDBList. The name of such a row by its key of cat_rows: runtime.<x> of
// movie/tmdb.discover.movie.runtime.<x> and of movie/mdblist.<list>.runtime.<x>, '' for any other key.
/**
 * @param mixed $key
 * @return string
 */
function mel_cat_runtime_name($key)
{
    if (is_string($key) && preg_match('~^movie/(?:tmdb\.discover\.movie|mdblist\.[0-9]+)\.(runtime\.(?:short|standard|long|epic))$~', $key, $m))
        return $m[1];
    return '';
}

// cat_rows $chosen by the rows $rows of the manifest: a row of length (mel_cat_runtime_name) not in $rows is the one
// row of $rows with its name, at its place: old -> new, new -> old (the server went back), list N -> list M (the list
// made anew). Two rows of the name or none: kept. A key twice then once, at its first place. None moved: $chosen as
// it is. settings.json is not rewritten on purpose: the server may go back. Remove this only when a version rewrites
// cat_rows, or when it is decided that the rows of length may go for those who never opened the choice of rows.
// None of the chosen keys is of a row of length (the usual case, also the second call of mel_cat_tab_slots):
// $chosen as it is, the rows not read.
/**
 * @param mixed $chosen
 * @param list<array{key: string}> $rows
 * @return ($chosen is array<mixed> ? array<mixed> : mixed)
 */
function mel_cat_rows_moved($chosen, $rows)
{
    if (!is_array($chosen))
        return $chosen;
    $runtime = false;
    foreach ($chosen as $k)
    {
        if (mel_cat_runtime_name($k) !== '')
        {
            $runtime = true;
            break;
        }
    }
    if (!$runtime)
        return $chosen;
    $has = array();
    $named = array();
    foreach ($rows as $r)
    {
        $has[$r['key']] = true;
        $n = mel_cat_runtime_name($r['key']);
        if ($n !== '')
            $named[$n][$r['key']] = true;
    }
    $out = array();
    $seen = array();
    $moved = false;
    foreach ($chosen as $k)
    {
        $n = mel_cat_runtime_name($k);
        if ($n !== '' && !isset($has[$k]) && isset($named[$n]) && count($named[$n]) === 1)
        {
            $k = key($named[$n]);
            $moved = true;
        }
        if (is_string($k) && isset($seen[$k]))
            continue;
        if (is_string($k))
            $seen[$k] = true;
        $out[] = $k;
    }
    return $moved ? $out : $chosen;
}

// The rows of the tab $tab (mel_cat_row_tab) by the choice of the user (Mel::$settings['cat_rows']):
// the chosen ones of the tab in the order of the user; a key not in the manifest goes, a new row
// does not come by itself. None of the tab (not a list, nothing chosen, a choice of before 0.54.0
// with only movies): the start rows of the tab, in the order of the manifest, never an empty tab.
// Either way the rows of a group together (mel_cat_by_groups): a choice made before may mix them.
// Only the rows of the server: with those of Melange at their places, mel_cat_tab_slots. A moved key: mel_cat_rows_moved.
/**
 * @param list<MelCatRow> $rows
 * @param mixed $chosen
 * @param string $tab
 * @return list<MelCatRow>
 */
function mel_cat_user_rows($rows, $chosen, $tab)
{
    $chosen = mel_cat_rows_moved($chosen, $rows);
    $by = array();
    foreach ($rows as $r)
    {
        if (mel_cat_row_tab($r) === $tab)
            $by[$r['key']] = $r;
    }
    $out = array();
    foreach (is_array($chosen) ? $chosen : array() as $k)
    {
        if (is_string($k) && isset($by[$k]))
        {
            $out[] = $by[$k];
            unset($by[$k]);
        }
    }
    if ($out)
        return mel_cat_by_groups($out);
    foreach ($by as $r)
    {
        if ($r['home'])
            $out[] = $r;
    }
    return mel_cat_by_groups($out);
}

// The place of $name in the order $order by the canonical order $canon (with $name in it): right after the nearest one
// before it in $canon that is in $order, none - first. -> the index to put it at.
/**
 * @param list<string> $order
 * @param string $name
 * @param list<string> $canon
 * @return int
 */
function mel_cat_place_at($order, $name, $canon)
{
    $at = 0;
    foreach ($canon as $p)
    {
        if ($p === $name)
            break;
        $k = array_search($p, $order, true);
        if ($k !== false)
            $at = intval($k) + 1;
    }
    return $at;
}

// The slots of the tab $tab on its screen, in order, only those shown: a row of the server (mel_cat_user_rows of $rows
// by cat_rows $chosen) or a row of Melange by its name with @ ('@continue'; mel_cat_pseudo). A row of Melange stands
// where its key <tab>/@<name> is among the keys of the tab; one between the rows of a group goes after the group, as a
// group goes where its first row is. <tab>/@<name>:off: hidden. The first key of a name counts, the others of it go.
// No key of it: shown when on by default, right after the nearest one before it in the canonical order that is shown,
// none - first (mel_cat_place_at). No row of the server of the tab chosen: the start rows, after those of Melange. The same rule as
// chosenKeys of web/src/rows.ts, which gets $chosen moved (mel_cat_rows_moved) by a=cat_rows of the page.
/**
 * @param list<MelCatRow> $rows
 * @param mixed $chosen
 * @param string $tab
 * @return list<MelCatRow|string>
 */
function mel_cat_tab_slots($rows, $chosen, $tab)
{
    $chosen = mel_cat_rows_moved($chosen, $rows);
    $user = mel_cat_user_rows($rows, $chosen, $tab);
    $block = array();
    foreach ($user as $r)
        $block[$r['key']] = mel_cat_block($r);
    $pseudo = mel_cat_pseudo();
    // The blocks in their order: a group by its first row, a row of Melange by its key; name => shown of those with a key.
    $order = array();
    $seen = array();
    foreach (is_array($chosen) ? $chosen : array() as $k)
    {
        if (!is_string($k))
            continue;
        $pk = mel_cat_pseudo_key($k);
        if (isset($block[$k]))
            $id = $block[$k];
        else if ($pk !== null && $pk['tab'] === $tab && !isset($seen[$pk['name']]))
        {
            $seen[$pk['name']] = !$pk['off'];
            if ($pk['off'])
                continue;
            $id = $pk['name'];
        }
        else
            continue;
        if (!in_array($id, $order, true))
            $order[] = $id;
    }
    foreach ($pseudo as $name => $p)
    {
        if (!isset($seen[$name]) && $p['on'])
        {
            array_splice($order, mel_cat_place_at($order, $name, array_keys($pseudo)), 0, array($name));
            $seen[$name] = true;
        }
    }
    $blocks = mel_cat_blocks($user);
    $order = array_merge($order, array_values(array_diff(array_keys($blocks), $order)));
    $out = array();
    foreach ($order as $id)
        $out = array_merge($out, $id[0] === '@' ? array($id) : $blocks[$id]);
    return $out;
}

// The rows of the server of slots $slots (mel_cat_tab_slots), in their order.
/**
 * @param list<MelCatRow|string> $slots
 * @return list<MelCatRow>
 */
function mel_cat_slot_rows($slots)
{
    $out = array();
    foreach ($slots as $s)
    {
        if (!is_string($s))
            $out[] = $s;
    }
    return $out;
}

// The names of the rows of Melange of slots $slots (mel_cat_tab_slots; mel_catv_tab_copy_defs), those shown: '@continue'
// (mel_cat_pseudo), in their order.
/**
 * @param list<string|array<mixed>> $slots
 * @return list<string>
 */
function mel_cat_slot_names($slots)
{
    $out = array();
    foreach ($slots as $s)
    {
        if (is_string($s))
            $out[] = $s;
    }
    return $out;
}

// --- Tiles.

// http(s) address of a picture as the server gave it, else ''. The size in the
// address is up to the screen.
/**
 * @param mixed $m
 * @param string $k
 * @return string
 */
function mel_cat_img($m, $k)
{
    $u = mel_str($m, $k);
    return strlen($u) <= MEL_CAT_URL_MAX && preg_match('~^https?://\S+$~', $u) ? $u : '';
}

// The first country of the server ("Spain", "United States of America, Canada", ISO-3
// "jpn" of anime, any case) -> its English name; an unknown code: ''.
/**
 * @param string $s
 * @return string
 */
function mel_cat_country($s)
{
    static $iso = array('usa' => 'United States of America', 'gbr' => 'United Kingdom', 'fra' => 'France', 'deu' => 'Germany',
        'esp' => 'Spain', 'ita' => 'Italy', 'jpn' => 'Japan', 'kor' => 'South Korea', 'chn' => 'China', 'ind' => 'India',
        'can' => 'Canada', 'aus' => 'Australia', 'nzl' => 'New Zealand', 'rus' => 'Russia', 'bra' => 'Brazil', 'mex' => 'Mexico',
        'bel' => 'Belgium', 'nld' => 'Netherlands', 'swe' => 'Sweden', 'nor' => 'Norway', 'dnk' => 'Denmark', 'fin' => 'Finland',
        'irl' => 'Ireland', 'pol' => 'Poland', 'prt' => 'Portugal', 'aut' => 'Austria', 'che' => 'Switzerland', 'cze' => 'Czech Republic',
        'hun' => 'Hungary', 'grc' => 'Greece', 'tur' => 'Turkey', 'isr' => 'Israel', 'arg' => 'Argentina', 'hkg' => 'Hong Kong',
        'twn' => 'Taiwan', 'tha' => 'Thailand', 'idn' => 'Indonesia', 'phl' => 'Philippines', 'zaf' => 'South Africa',
        'isl' => 'Iceland', 'ukr' => 'Ukraine', 'kaz' => 'Kazakhstan');
    $first = explode(',', mel_one_line($s));
    $c = mel_cut(trim($first[0]), 60);
    if (!preg_match('/^[a-z]{3}$/i', $c))
        return $c;
    $k = strtolower($c);
    return isset($iso[$k]) ? $iso[$k] : '';
}

// runtime of a tile ("1h38min", "30min", "2h") in minutes, 0 for none.
/**
 * @param string $r
 * @return int
 */
function mel_cat_runtime_min($r)
{
    if (!preg_match('/^(?:([0-9]+)h)?(?:([0-9]+)min)?$/', $r, $x))
        return 0;
    return (isset($x[1]) ? intval($x[1]) * 60 : 0) + (isset($x[2]) ? intval($x[2]) : 0);
}

// A rating of Kinopoisk or of IMDb ("7.93", "6.49", "6.6666") -> "7.9", "6.5", "6.7" as shown (the poster, the filter of IMDb: one
// value); '' for none, not a number, 0 or over 10. Of Kinopoisk of any number of votes (the owner's choice 23.11.2026:
// the votes of the server are live now), none of them too.
/**
 * @param string $r
 * @return string
 */
function mel_cat_rate($r)
{
    $r = preg_match('/^[0-9]{1,2}(\.[0-9]+)?$/D', $r) && (float) $r <= 10 ? sprintf('%.1F', (float) $r) : '';
    // "0.04" is "0.0": none.
    return (float) $r > 0 ? $r : '';
}

// Tile $t has an IMDb ID Melange's AIOMetadata matched itself, TMDB knows none (its id "tmdb:<n>" with an IMDb, as
// rel_tmdb of mel_cm_parse; owner 21.11.2026): the releases by TMDB (aio_rel_tmdb of movie_str, mel_rel_id). Only of
// a movie or a series: of a tile with no type its TMDB may be of either (mel_card_enter), so by the IMDb.
/**
 * @param MelCatTile $t
 * @return bool
 */
function mel_cat_rel_tmdb($t)
{
    $type = mel_str($t, 'type');
    return ($type === 'movie' || $type === 'series') && mel_str($t, 'imdb_id') !== '' &&
        strpos(mel_str($t, 'id'), 'tmdb:') === 0;
}

// A tile of the server -> only what is needed (links with the UUID, app_extras,
// a logo not in Russian and the rest are gone from here on), or null without an id or a name.
// All values strings, genres and cast lists. imdb_id and _tmdbId: also from the id itself,
// '' for none (mal:...). type: of the tile (rows of anime hold movie and series),
// else of the row, '' when neither says. year: 4 digits or ''. imdbRating: "6.5" as shown ('' for none, 0 or over
// 10; mel_cat_rate: the poster and the filter of the IMDb rating read one value). country: the English
// name of the first one (mel_cat_country), '' for none. runtime: "1h38min" or "30min" (of an
// episode for series). age: the Russian rating "16+" of app_extras.certifications.RU. ageUs: the rating of the US
// of app_extras.certifications.US on the Russian scale (mel_cat_us_age), for the filter of the age (mel_cat_age_of).
// cast: the first names of app_extras.cast. englishTitle: the English name of the title
// (a field of our patch of the server; none: ''), as name. kpRating, kpVotes, kpId: of our
// patch too: the rating "7.9" ('' for none, 0 or over 10; mel_cat_rate), its votes (0 for none), the id of
// Kinopoisk (digits, '' for none). kpVotes decides nothing now; kept as a field of the tile and of the file of
// My list (my_list.php), which older versions read.
// logo, logoLang: of our patch too, the logo of the title in place of its name (the card background of
// the server, mel_catv_card, sizes it): kept only of "ru", its address https, the plain characters of
// a path, ending in a file of TMDB, PNG or SVG (the server takes an SVG as its PNG of TMDB); else none
// ('', ''): another language, null, not of TMDB. originalLanguage: mel_cat_orig_lang. seasons: of our patch too,
// app_extras.seasons - the seasons out of a series built by TMDB (numbered over 0, an episode out in each); 0 for none
// (a series not of TMDB, a movie, a page of before it) and for a value not a whole number 1..999. status:
// mel_cat_status.
// Run again on what the cache holds (age, cast, seasons, status: its own keys; a copy of before them: '', none, 0 and
// ''): the same result.
/**
 * @param mixed $m
 * @param string $row_type
 * @return MelCatTile|null
 */
function mel_cat_tile($m, $row_type)
{
    $id = mel_str($m, 'id');
    $name = mel_cut(mel_one_line(mel_str($m, 'name')), MEL_CAT_NAME_MAX);
    if ($name === '' || !preg_match('/^[\x21-\x7e]{1,100}$/', $id))
        return null;
    $imdb = mel_str($m, 'imdb_id');
    if (!preg_match('/^tt[0-9]{1,10}$/', $imdb))
        $imdb = preg_match('/^tt[0-9]{1,10}$/', $id) ? $id : '';
    $tmdb = mel_str($m, '_tmdbId');
    if (!preg_match('/^[0-9]{1,10}$/', $tmdb))
        $tmdb = preg_match('/^tmdb:([0-9]{1,10})$/', $id, $x) ? $x[1] : '';
    $type = mel_str($m, 'type');
    if ($type !== 'movie' && $type !== 'series')
        $type = $row_type === 'movie' || $row_type === 'series' ? $row_type : '';
    $year = '';
    if (preg_match('/^[0-9]{4}/', mel_str($m, 'year'), $x) || preg_match('/^[0-9]{4}/', mel_str($m, 'releaseInfo'), $x))
        $year = $x[0];
    $rating = mel_str($m, 'imdbRating');
    $votes = mel_str($m, 'kpVotes');
    $votes = preg_match('/^[0-9]{1,9}$/D', $votes) ? intval($votes) : 0;
    $kp = mel_cat_rate(mel_str($m, 'kpRating'));
    $kp_id = mel_str($m, 'kpId');
    $genres = array();
    foreach (mel_arr($m, 'genres') as $g)
    {
        $g = mel_cut(mel_one_line(mel_str(array($g), 0)), 40);
        if ($g !== '' && count($genres) < MEL_CAT_GENRES_MAX)
            $genres[] = $g;
    }
    $country = mel_str($m, 'country');
    $country = mel_cat_country($country !== '' ? $country : mel_str(mel_arr($m, 'countries'), 0));
    $runtime = mel_str($m, 'runtime');
    $extras = mel_arr($m, 'app_extras');
    $age = mel_str(mel_arr($extras, 'certifications'), 'RU');
    $us = mel_cat_us_age(mel_str(mel_arr($extras, 'certifications'), 'US'));
    if (!isset($extras['certifications']))
    {
        $age = mel_str($m, 'age');
        $us = mel_str($m, 'ageUs');
    }
    $logo = mel_str($m, 'logo');
    $ru = mel_str($m, 'logoLang') === 'ru' && strlen($logo) <= MEL_CAT_URL_MAX &&
        preg_match('~^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?/[A-Za-z0-9._/%:+-]*$~D', $logo) &&
        preg_match('~(^|/)' . MEL_CAT_TMDB . '[A-Za-z0-9]{10,40}\.(png|svg)$~D', $logo);
    $cast = array();
    foreach (isset($extras['cast']) ? mel_arr($extras, 'cast') : mel_arr($m, 'cast') as $c)
    {
        $c = mel_cut(mel_one_line(is_array($c) ? mel_str($c, 'name') : mel_str(array($c), 0)), 40);
        if ($c !== '' && count($cast) < MEL_CAT_CAST_MAX)
            $cast[] = $c;
    }
    $seasons = isset($extras['seasons']) ? $extras['seasons'] : (is_array($m) && isset($m['seasons']) ? $m['seasons'] : 0);
    // The first keys in this order: the index of the copies on the disk reads them so (mel_cat_cache_keys).
    return array('id' => $id, 'imdb_id' => $imdb, '_tmdbId' => $tmdb, 'type' => $type, 'name' => $name, 'year' => $year,
        'imdbRating' => mel_cat_rate($rating),
        'description' => mel_cut(mel_one_line(mel_str($m, 'description')), MEL_CAT_DESC_MAX), 'genres' => $genres,
        'poster' => mel_cat_img($m, 'poster'), 'background' => mel_cat_img($m, 'background'), 'country' => $country,
        'runtime' => preg_match('/^(?=[0-9])([0-9]{1,2}h)?([0-9]{1,3}min)?$/', $runtime) ? $runtime : '',
        'age' => preg_match('/^[0-9]{1,2}\+$/', $age) ? $age : '', 'ageUs' => preg_match('/^[0-9]{1,2}\+$/D', $us) ? $us : '',
        'cast' => $cast,
        'englishTitle' => mel_cut(mel_one_line(mel_str($m, 'englishTitle')), MEL_CAT_NAME_MAX),
        'kpRating' => $kp, 'kpVotes' => $votes, 'kpId' => preg_match('/^[1-9][0-9]{0,9}$/D', $kp_id) ? $kp_id : '',
        'logo' => $ru ? $logo : '', 'logoLang' => $ru ? 'ru' : '', 'originalLanguage' => mel_cat_orig_lang($m),
        'seasons' => is_int($seasons) && $seasons > 0 && $seasons <= 999 ? $seasons : 0, 'status' => mel_cat_status($m));
}

// The status of title $m of the server (a tile, a meta; a tile of the cache: as it is): on (Returning Series of TMDB,
// Continuing of TVDB, Currently Airing of MyAnimeList), ended (Ended, Finished Airing), '' for another (Canceled) or none.
/**
 * @param mixed $m
 * @return string
 */
function mel_cat_status($m)
{
    static $of = array('Returning Series' => 'on', 'Continuing' => 'on', 'Currently Airing' => 'on', 'on' => 'on',
        'Ended' => 'ended', 'Finished Airing' => 'ended', 'ended' => 'ended');
    $s = mel_str($m, 'status');
    return isset($of[$s]) ? $of[$s] : '';
}

// A rating of the US (G, PG-13, TV-MA...) on the Russian scale, by its stricter side: G, TV-Y, TV-G 0+; TV-Y7, PG,
// TV-PG 6+; PG-13 12+; TV-14 16+; R, NC-17, TV-MA 18+. Another (NR, an empty one): '' - no age.
/**
 * @param string $us
 * @return string
 */
function mel_cat_us_age($us)
{
    static $ages = array('G' => '0+', 'TV-Y' => '0+', 'TV-G' => '0+', 'TV-Y7' => '6+', 'PG' => '6+', 'TV-PG' => '6+',
        'PG-13' => '12+', 'TV-14' => '16+', 'R' => '18+', 'NC-17' => '18+', 'TV-MA' => '18+');
    $us = strtoupper(trim($us));
    return isset($ages[$us]) ? $ages[$us] : '';
}

// The age of tile $t for the filter: its Russian one, else that of the US (ageUs); -1 for none.
/**
 * @param MelCatTile $t
 * @return int
 */
function mel_cat_age_of($t)
{
    $a = $t['age'] !== '' ? $t['age'] : $t['ageUs'];
    return $a !== '' ? intval($a) : -1;
}

// The original language of the title of tile $m (not the language of the interface): two letters as TMDB gives it
// ("ja"), '' none. _providerArt.originalLanguage of AIOMetadata, else originalLanguage (a copy of the cache,
// mel_cat_tile), else _originalLanguage (rows of anime: ISO 639-2, "jpn"). Of the three letters only the languages
// Lampac 1.90.1 turns its balancers of anime on by: ja, zh all of them (OnlineApi.cs isanime); ko, th, vi, tl Kodik and
// AniDub alone (their ModInit.cs).
/**
 * @param mixed $m
 * @return string
 */
function mel_cat_orig_lang($m)
{
    $l = strtolower(mel_str(mel_arr($m, '_providerArt'), 'originalLanguage'));
    if ($l === '')
        $l = strtolower(mel_str($m, 'originalLanguage'));
    if ($l === '')
        $l = strtolower(mel_str($m, '_originalLanguage'));
    static $three = array('jpn' => 'ja', 'chi' => 'zh', 'zho' => 'zh', 'kor' => 'ko', 'tha' => 'th', 'vie' => 'vi', 'tgl' => 'tl');
    if (isset($three[$l]))
        $l = $three[$l];
    return preg_match('/^[a-z]{2}$/D', $l) ? $l : '';
}

// Items of a page -> the tiles among them; what is not a tile is dropped.
/**
 * @param array<mixed> $items
 * @param string $row_type
 * @return list<MelCatTile>
 */
function mel_cat_tiles($items, $row_type)
{
    $tiles = array();
    foreach (array_slice($items, 0, MEL_CAT_PAGE_TILES) as $m)
    {
        $t = mel_cat_tile($m, $row_type);
        if ($t)
            $tiles[] = $t;
    }
    return $tiles;
}

// --- Listing of a row.

// The address of a page of a row: the query of a search, its genre if any, skip if not 0;
// values encoded.
/**
 * @param MelCatRow $row
 * @param int $skip
 * @return string
 */
function mel_cat_page_path($row, $skip)
{
    $extra = array();
    if (isset($row['q']))
        $extra[] = 'search=' . rawurlencode($row['q']);
    if ($row['genre'] !== '')
        $extra[] = 'genre=' . rawurlencode($row['genre']);
    if ($skip > 0)
        $extra[] = sprintf('skip=%d', $skip);
    return 'catalog/' . rawurlencode($row['type']) . '/' . rawurlencode($row['id']) .
        ($extra ? '/' . implode('&', $extra) : '') . '.json';
}

// The state of a new listing of row $row (mel_cat_manifest), the argument of
// mel_cat_more. The caller keeps it where the tiles are and changes it only by the
// functions here: t0: when its first page was got (0: none yet), skip: all tiles got,
// repeats too (of a search: MEL_CAT_SEARCH_PAGE a page), end: why it ended ('' not yet;
// empty, skip, filter: MEL_CAT_FILTER_PAGES), seen: ids (those the filter took too).
/**
 * @param MelCatRow $row
 * @return MelCatState
 */
function mel_cat_row_state($row)
{
    return array('row' => $row, 't0' => 0, 'skip' => 0, 'end' => '', 'seen' => array());
}

// A listing from the saved first page of a row (mel_cat_page_cached), as if just got.
/**
 * @param MelCatRow $row
 * @param MelCatCached $c
 * @return array{st: MelCatState, tiles: list<MelCatTile>}
 */
function mel_cat_state_of_copy($row, $c)
{
    $st = mel_cat_row_state($row);
    $res = mel_cat_result();
    $st['t0'] = $c['t'];
    mel_cat_take($st, $res, $c['n'], $c['data']);
    return array('st' => $st, 'tiles' => $res['tiles']);
}

// $tiles the caller keeps after a reset: they do not come as new again.
/**
 * @param MelCatState $st
 * @param array<int|string, MelCatTile> $tiles
 * @param-out MelCatState $st
 * @return void
 */
function mel_cat_keep_seen(&$st, $tiles)
{
    foreach ($tiles as $t)
        $st['seen'][$t['id']] = true;
}

/**
 * @return MelCatResult
 */
function mel_cat_result()
{
    return array('tiles' => array(), 'reset' => false, 'end' => false, 'stale' => false, 'err' => '');
}

// A page taken into the listing: new tiles to $res, skip counts all $n got (of a
// search: MEL_CAT_SEARCH_PAGE a page), end set at its limits. A new tile the filter does not
// show (mel_ht_off: hidden, the age, the IMDb rating) is seen, not taken; a search (a row with q) is not filtered
// (the owner 26.11.2026: it shows all it finds). -> the number of new tiles.
/**
 * @param MelCatState $st
 * @param MelCatResult $res
 * @param int $n
 * @param list<MelCatTile> $tiles
 * @param-out MelCatState $st
 * @param-out MelCatResult $res
 * @return int
 */
function mel_cat_take(&$st, &$res, $n, $tiles)
{
    $new = 0;
    $f = isset($st['row']['q']) ? null : mel_ht_now();
    foreach ($tiles as $t)
    {
        if (isset($st['seen'][$t['id']]))
            continue;
        $st['seen'][$t['id']] = true;
        if ($f !== null && mel_ht_off($f, $t))
            continue;
        $res['tiles'][] = $t;
        $new++;
    }
    $st['skip'] += isset($st['row']['q']) ? MEL_CAT_SEARCH_PAGE : $n;
    if ($st['skip'] >= MEL_CAT_SKIP_MAX)
        $st['end'] = 'skip';
    $res['end'] = $st['end'] !== '';
    return $new;
}

// Listing $st past MEL_CAT_STATE_TTL (the clock going back is not trusted either): mel_cat_more begins it anew from
// skip=0 at its next call.
/**
 * @param MelCatState $st
 * @return bool
 */
function mel_cat_expired($st)
{
    $now = time();
    return $st['t0'] > 0 && ($now < $st['t0'] || $now - $st['t0'] >= MEL_CAT_STATE_TTL);
}

// Listing $st past MEL_CAT_STATE_TTL with no fresh copy of its first page: its next mel_cat_more begins it anew from
// skip=0 with a request (a fresh copy of the first page is taken without one).
/**
 * @param MelCatState $st
 * @return bool
 */
function mel_cat_anew($st)
{
    return mel_cat_expired($st) && !mel_cat_is_fresh(mel_cat_page_cached($st['row'], 0));
}

// The cached copy of a page -> array(t, n, tiles) or null.
/**
 * @param MelCatRow $row
 * @param int $skip
 * @return MelCatCached|null
 */
function mel_cat_page_cached($row, $skip)
{
    $c = mel_cat_cache_read(mel_cat_page_key($row, $skip));
    if (!$c)
        return null;
    $c['data'] = mel_cat_tiles($c['data'], $row['type']);
    return $c['data'] ? $c : null;
}

/**
 * @param MelCatRow $row
 * @param int $skip
 * @return string
 */
function mel_cat_page_key($row, $skip)
{
    return isset($row['q']) ? "search|{$row['type']}|{$row['q']}|$skip" : "{$row['key']}|{$row['genre']}|$skip";
}

// The next tiles of a row: at least one new unless it failed, ended or ran out of
// $limit (then call again, the state goes on). Moves $st on.
// -> tiles: the new ones (no repeats of this listing); reset: the listing began
// anew after 5 h, the tiles replace those of the caller; end: nothing more to ask
// for; err: why it failed ('' none; mel_cat_get, or empty: a first page came empty
// though the row had tiles); stale: tiles from the last good copy. On a failure the
// state stays for a retry, unless the copy moved it on: a failure is never the end of
// a row. A short page or a page of repeats is not the end either.
// $limit: s for this call, no next request after it, requests cut to what is left of it.
// $pages: pages past the first of this call whose new tiles the filter took all (mel_cat_take) asked at most, then
// the end (filter; the tab "TV" asks only first pages for their copies: 0). $past: s from the start of this call
// after which no page past its first one is asked (not the end: the next call goes on; null - $limit). $ready: the replies of GETs done elsewhere (the next page of «Что посмотреть»
// got by a process of its own, pick.php) by the path of mel_cat_get - none asked then, a page there taken from it
// (once), one not there fails with MEL_CAT_WAIT (its caller asks it its own way); null - the requests as usual.
/**
 * @param MelCatState $st
 * @param float $limit
 * @param int $pages
 * @param float|null $past
 * @param array<string, array{int, string, string, bool, float}>|null $ready
 * @param-out MelCatState $st
 * @return MelCatResult
 */
function mel_cat_more(&$st, $limit, $pages = MEL_CAT_FILTER_PAGES, $past = null, $ready = null)
{
    $row = $st['row'];
    $res = mel_cat_result();
    $start = mel_cat_now();
    $cut = 0;
    while (true)
    {
        $expired = mel_cat_expired($st);
        if ($st['end'] !== '' && !$expired)
        {
            $res['end'] = true;
            return $res;
        }
        $skip = $expired ? 0 : $st['skip'];
        $first = $skip === 0 ? mel_cat_page_cached($row, 0) : null;
        if ($first && mel_cat_is_fresh($first))
            $page = array('err' => '', 'n' => $first['n'], 't' => $first['t'], 'tiles' => $first['data']);
        else
        {
            // curl takes whole seconds.
            $left = max(1, intval(ceil($limit - (mel_cat_now() - $start))));
            $path = mel_cat_page_path($row, $skip);
            if ($ready === null)
                $g = mel_cat_get($path, "{$row['key']} skip=$skip", 'metas', $left);
            else if (isset($ready[$path]))
            {
                $g = mel_cat_reply($ready[$path], "{$row['key']} skip=$skip", 'metas', false);
                unset($ready[$path]);
            }
            else
                $g = array('err' => MEL_CAT_WAIT, 'list' => array(), 'curl28' => false);
            $tiles = mel_cat_tiles($g['list'], $row['type']);
            $page = array('err' => $g['err'], 'n' => count($g['list']), 't' => time(), 'tiles' => $tiles);
            // Empty though the row had tiles: more likely a trouble of the server.
            if ($page['err'] === '' && $page['n'] === 0 && $first)
                $page['err'] = 'empty';
            // Of a search and of a row of page1 (a pick, mel_pick_row) the first page only: their pages further on
            // would push the copies of the first pages of rows out of MEL_CAT_CACHE_FILES.
            if ($tiles && ($skip === 0 || (!isset($row['q']) && empty($row['page1']))))
                mel_cat_cache_write(mel_cat_page_key($row, $skip), $page['n'], $tiles, $skip);
        }
        if ($page['err'] !== '')
        {
            // The tiles of the caller stay: a copy of the position it is at, not of the first page.
            $res['err'] = $page['err'];
            // Not asked ($ready): no failure, no copy.
            $c = $page['err'] !== MEL_CAT_WAIT ? mel_cat_page_cached($row, $st['skip']) : null;
            if (!$c)
                return $res;
            $res['stale'] = true;
            if ($st['skip'] === 0)
                $st['t0'] = $c['t'];
            mel_cat_take($st, $res, $c['n'], $c['data']);
            return $res;
        }
        if ($expired)
        {
            $st = mel_cat_row_state($row);
            $res['reset'] = true;
        }
        if ($st['skip'] === 0)
            $st['t0'] = $page['t'];
        if ($page['n'] === 0)
        {
            $st['end'] = 'empty';
            $res['end'] = true;
            return $res;
        }
        $seen = count($st['seen']);
        // The pages past the first of this call.
        if ($past !== null)
            $limit = min($limit, $past);
        // No new tiles and not the end: the next portion at once.
        if (mel_cat_take($st, $res, $page['n'], $page['tiles']) > 0 || $st['end'] !== '' ||
            mel_cat_now() - $start >= $limit)
            return $res;
        // The filter took all the new ones, $pages times past the first: the end for this filter.
        if (count($st['seen']) > $seen && ++$cut > $pages)
        {
            $st['end'] = 'filter';
            $res['end'] = true;
            return $res;
        }
    }
}

// --- Search.

// The row of a search by $q of $type, a listing of mel_cat_more as of other rows: its
// first page is cached, a failure gives the last good copy. Its key is not that of the
// catalog of the server (id: for its address). The query stays out of the key, so out
// of the log (mel_cat_more), and out of the file names (mel_cat_cache_path).
/**
 * @param string $type
 * @param string $q
 * @param string $name
 * @return MelCatRow|null
 */
function mel_cat_search_row($type, $q, $name)
{
    $row = mel_cat_row($type, "search.$type", $name, '', false, false);
    if ($row)
    {
        $row['key'] = "search/$type";
        $row['q'] = $q;
    }
    return $row;
}

// A query as the search sends it: one line, at most MEL_CAT_QUERY_MAX characters.
/**
 * @param string $q
 * @return string
 */
function mel_cat_query($q)
{
    return mb_substr(mel_one_line($q), 0, MEL_CAT_QUERY_MAX, 'UTF-8');
}

// Search by $q in $names: by type, the listing of its first page and the result of it (mel_cat_more). Which types
// are asked is decided by the caller (keys of $names: movie, series); their order is fixed. None past a failure or the
// copy (stale) of the first page: as mel_cat_more gives. The pages past the first of a type are asked only while
// MEL_CAT_SEARCH_WAIT from the start of the search lasts (a type's first page keeps MEL_CAT_TOTAL). An empty query: nothing asked, nothing found.
/**
 * @param string $q
 * @param array{movie?: string, series?: string} $names
 * @return array<string, array{st: MelCatState, res: MelCatResult}>
 */
function mel_cat_search($q, $names)
{
    $q = mel_cat_query($q);
    $found = array();
    if ($q === '')
        return $found;
    $start = mel_cat_now();
    foreach (array('movie', 'series') as $type)
    {
        if (!isset($names[$type]))
            continue;
        $row = mel_cat_search_row($type, $q, $names[$type]);
        if (!$row)
            continue;
        $st = mel_cat_row_state($row);
        // The first page in MEL_CAT_TOTAL; a page past it only for repeats (mel_cat_more: a search is not filtered), while
        // MEL_CAT_SEARCH_WAIT from the start of the search lasts (not the end: the screen's fill goes on).
        $res = mel_cat_more($st, MEL_CAT_TOTAL, MEL_CAT_FILTER_PAGES, MEL_CAT_SEARCH_WAIT - (mel_cat_now() - $start));
        $found[$type] = array('st' => $st, 'res' => $res);
    }
    return $found;
}

// --- Cache: <data_dir>/catalog/<md5 of the key>.json, no secrets in the names. Only
// trimmed data goes in, and the UUID never does (mel_cat_cache_write).

// '' when there is no data_dir or the folder can not be made: all works, uncached.
/**
 * @return string
 */
function mel_cat_cache_dir()
{
    static $pruned = '';
    $data = mel_data_dir();
    if ($data === '' || !is_dir($data))
        return '';
    $dir = "$data/catalog";
    // The settings page runs as root and only reads: a folder or a file of its own
    // would lock out php_server.
    if (defined('MEL_CAT_READ_ONLY'))
        return !is_link($dir) && is_dir($dir) ? $dir : '';
    if (!is_dir($dir) && !mkdir($dir, 0700))
        return '';
    // Once a run: old files go even if nothing is ever written again.
    if ($pruned !== $dir)
    {
        $pruned = $dir;
        mel_cat_cache_prune($dir);
    }
    return $dir;
}

/**
 * @param string $key
 * @return string
 */
function mel_cat_cache_path($key)
{
    $dir = mel_cat_cache_dir();
    return $dir === '' ? '' : "$dir/" . ($key === MEL_CAT_MANIFEST_KEY ? $key : md5($key)) . '.json';
}

// The path of the copy $key on the disk without the prune of mel_cat_cache_dir (mel_cat_cache_expired); '' when there is
// no data_dir or the folder is not there.
/**
 * @param string $key
 * @return string
 */
function mel_cat_cache_raw_path($key)
{
    $data = mel_data_dir();
    if ($data === '' || !is_dir($data))
        return '';
    $dir = "$data/catalog";
    if (defined('MEL_CAT_READ_ONLY') && (is_link($dir) || !is_dir($dir)))
        return '';
    return "$dir/" . ($key === MEL_CAT_MANIFEST_KEY ? $key : md5($key)) . '.json';
}

// Whether the copy $key is on the disk older than MEL_CAT_KEEP by its mtime (mel_cat_cache_prune would remove it): no
// prune runs here, so a caller sees a copy before the first mel_cat_cache_path takes it away.
/**
 * @param string $key
 * @return bool
 */
function mel_cat_cache_expired($key)
{
    $f = mel_cat_cache_raw_path($key);
    if ($f === '')
        return false;
    clearstatcache();
    return is_file($f) && time() - intval(filemtime($f)) >= MEL_CAT_KEEP;
}

// -> array(t: when saved, n: items of the reply, data) or null; a broken or expired file
// is removed, unless MEL_CAT_READ_ONLY.
/**
 * @param string $key
 * @param bool $raw
 * @return array{t: int, n: int, data: array<mixed>}|null
 */
function mel_cat_cache_read($key, $raw = false)
{
    $f = $raw ? mel_cat_cache_raw_path($key) : mel_cat_cache_path($key);
    if ($f === '' || !is_file($f))
        return null;
    clearstatcache();
    // Over MEL_CAT_KEEP by the mtime of the file as by mel_cat_cache_prune: the same age without waiting for the saved t.
    $c = time() - intval(filemtime($f)) >= MEL_CAT_KEEP ? null : json_decode(strval(file_get_contents($f)), true);
    // Of an older version: saved at 1 (0 is "none yet" of MelCatState): not fresh, the oldest of the copies.
    if (mel_cat_cache_good($c))
        return array('t' => $c['v'] === MEL_CAT_CACHE_V ? $c['t'] : 1, 'n' => $c['n'], 'data' => $c['data']);
    if (!defined('MEL_CAT_READ_ONLY'))
        unlink($f);
    return null;
}

// A copy $c as decoded is good: of a version read (mel_cat_v_ok), its fields, saved less than MEL_CAT_KEEP ago.
/**
 * @param mixed $c
 * @return bool
 * @phpstan-assert-if-true array{v: int, t: int, n: int, data: array<mixed>} $c
 */
function mel_cat_cache_good($c)
{
    return is_array($c) && isset($c['v'], $c['t'], $c['n'], $c['data']) && mel_cat_v_ok($c['v']) && is_int($c['t']) &&
        is_int($c['n']) && $c['n'] >= 1 && is_array($c['data']) && time() - $c['t'] < MEL_CAT_KEEP;
}

// $v is a version of the copies read: MEL_CAT_CACHE_V_MIN to MEL_CAT_CACHE_V.
/**
 * @param mixed $v
 * @return bool
 */
function mel_cat_v_ok($v)
{
    return is_int($v) && $v >= MEL_CAT_CACHE_V_MIN && $v <= MEL_CAT_CACHE_V;
}

// Saved less than MEL_CAT_FRESH ago. A saved time ahead of the clock (a clock not
// set after a reboot) is not fresh, but still a last good copy.
/**
 * @param int $t
 * @return bool
 */
function mel_cat_fresh_since($t)
{
    return time() >= $t && time() - $t < MEL_CAT_FRESH;
}

/**
 * @param array{t: int}|null $c
 * @return bool
 */
function mel_cat_is_fresh($c)
{
    return $c !== null && mel_cat_fresh_since($c['t']);
}

// $keys by $times (the time of the copy of each, in the same order), the oldest first, of the same time in the order of
// $keys (asort is not stable).
/**
 * @template T of int|string
 * @param list<T> $keys
 * @param list<int> $times
 * @return list<T>
 */
function mel_cat_oldest_first($keys, $times)
{
    $pos = array_keys($keys);
    array_multisort($times, SORT_ASC, $pos, SORT_ASC, $keys);
    return $keys;
}

// The first page of the listing was got less than MEL_CAT_FRESH ago.
/**
 * @param MelCatState $st
 * @return bool
 */
function mel_cat_state_fresh($st)
{
    return mel_cat_fresh_since($st['t0']);
}

/**
 * @param string $key
 * @param int $n
 * @param array<mixed> $data
 * @param int $skip 0: a first page or another copy; > 0: a page further on, a copy for a failure only (pruned first)
 * @return void
 */
function mel_cat_cache_write($key, $n, $data, $skip = 0)
{
    $f = mel_cat_cache_path($key);
    if ($f === '' || defined('MEL_CAT_READ_ONLY'))
        return;
    $json = json_encode($skip > 0 ? array('v' => MEL_CAT_CACHE_V, 's' => $skip, 't' => time(), 'n' => $n, 'data' => $data) :
        array('v' => MEL_CAT_CACHE_V, 't' => time(), 'n' => $n, 'data' => $data));
    // The trimmed fields do not hold it; should the server put it there, no copy on the disk.
    if (!is_string($json) || stripos($json, MEL_CAT_UUID) !== false)
    {
        mel_log('catalog: not cached: bad data');
        return;
    }
    if (!mel_write_file($f, $json))
    {
        mel_log('catalog: not cached: write failed');
        return;
    }
    // A copy written anew may have a row or tile a screen looked for before (mel_catv_tile).
    if (class_exists('MelCat', false))
        MelCat::$tile_miss = array();
    // The tab "TV" of the main screen may be built of it (tv_tab.php; not loaded by the settings page).
    if (function_exists('mel_tv_copy_saved'))
        mel_tv_copy_saved($key);
    mel_cat_cache_prune(dirname($f));
}

// Removes what is left of an interrupted write and files over MEL_CAT_KEEP, then the
// oldest while over the limits. The manifest goes only by age: rows need it. The pages
// further on (skip > 0, marked by mel_cat_cache_write) go first: they are copies for a
// failure only, while a first page is what a screen opens from. Then the others, the
// oldest first; the first pages of the rows of the tabs (mel_cat_user_rows of the copy
// of the manifest) go only when the others are gone: the tab "TV" is built of them
// (mel_catv_tab_copy_defs), the copies of the rows of the folders (folders.php, ~70 KB
// each) would push them out.
/**
 * @param string $dir
 * @return void
 */
function mel_cat_cache_prune($dir)
{
    clearstatcache();
    $list = glob("$dir/*");
    $times = array();
    $sizes = array();
    foreach ($list ? $list : array() as $f)
    {
        $m = intval(filemtime($f));
        if (substr($f, -5) !== '.json' || time() - $m >= MEL_CAT_KEEP)
        {
            unlink($f);
            continue;
        }
        $times[$f] = $m;
        $sizes[$f] = intval(filesize($f));
    }
    asort($times);
    $total = array_sum($sizes);
    $count = count($times);
    if ($total <= MEL_CAT_CACHE_BYTES && $count <= MEL_CAT_CACHE_FILES)
        return;
    $tabs = array();
    $copy = mel_cat_manifest_copy();
    foreach (mel_cat_tabs() as $tab)
    {
        foreach (mel_cat_user_rows($copy['rows'], Mel::$settings['cat_rows'], $tab) as $row)
            $tabs[md5(mel_cat_page_key($row, 0)) . '.json'] = true;
    }
    // The copy of a page further on by the mark of its head (mel_cat_cache_write); the manifest and the first pages of
    // the tabs are not of them. A head is read when the file's turn comes: the first old copy of a page further on
    // usually frees the place, the heads of the rest are not read.
    $deep = array();
    $mark = '{"v":' . MEL_CAT_CACHE_V . ',"s":';
    $mark_len = strlen($mark);
    foreach (array(0, 1, 2) as $tier)
    {
        foreach ($times as $f => $m)
        {
            if ($total <= MEL_CAT_CACHE_BYTES && $count <= MEL_CAT_CACHE_FILES)
                return;
            $b = basename($f);
            if ($b === MEL_CAT_MANIFEST_KEY . '.json')
                continue;
            if (isset($tabs[$b]))
                $kind = 2;
            else
            {
                if (!isset($deep[$f]))
                {
                    $h = @file_get_contents($f, false, null, 0, $mark_len + 12);
                    $deep[$f] = is_string($h) && strncmp($h, $mark, $mark_len) === 0;
                }
                $kind = $deep[$f] ? 0 : 1;
            }
            if ($kind !== $tier)
                continue;
            unlink($f);
            $total -= $sizes[$f];
            $count--;
        }
    }
}

// --- The tiles of the copies on the disk by IMDb or TMDB (the meta of the rows "Continue" and "Мой список",
// mel_cpm_build of cp_meta.php), no request.

// The keys of the tiles of the text $text of a copy (mel_cat_cache_write: {"v":..,"t":..,"n":..,"data":[tiles of
// mel_cat_tile]}) of a movie or a series, "<type>|imdb:<IMDb>" and "<type>|tmdb:<TMDB>" (as mel_cp_tile_map): by the
// fields of a tile in the order mel_cat_tile makes them, no json_decode; none of another version (an older one too:
// the index goes by the mtime, mel_cpm_build would keep its tile a day instead of asking), of the manifest, of a card
// (catalog_card.php). The id a run of no quote or backslash at a time: PCRE of PHP 5.3.6 recurses on each repeat of
// a group, one a character would crash it on a long id.
/**
 * @param string $text
 * @return list<string>
 */
function mel_cat_cache_keys($text)
{
    $head = '{"v":' . MEL_CAT_CACHE_V . ',';
    if (strncmp($text, $head, strlen($head)) !== 0 || !preg_match_all('/\{"id":"(?:[^"\\\\]++|\\\\.)*+","imdb_id":"(tt[0-9]{1,10}|)",' .
        '"_tmdbId":"([0-9]{0,10})","type":"(movie|series)"/', $text, $m, PREG_SET_ORDER))
        return array();
    $out = array();
    foreach ($m as $one)
    {
        if ($one[1] !== '')
            $out[] = "$one[3]|imdb:$one[1]";
        if ($one[2] !== '')
            $out[] = "$one[3]|tmdb:$one[2]";
    }
    return $out;
}

// The index of the copies on the disk: key ("<type>|imdb:<IMDb>", "<type>|tmdb:<TMDB>") => the file of the newest copy
// with it. The keys of a file are read once while it is the same (its mtime and size; mel_cat_cache_keys: no
// json_decode), the files looked at each call (a stat each): the copies of the owner, 240 files of 8 MB, ~3000 tiles -
// all read ~15 ms on a Mac (docker), the Dune ~6 times that, once a php_server; then a stat of each.
/**
 * @return array<string, string>
 */
function mel_cat_cache_index()
{
    $dir = mel_cat_cache_dir();
    $list = $dir !== '' ? glob("$dir/*.json") : array();
    clearstatcache();
    $sigs = array();
    $times = array();
    foreach ($list ? $list : array() as $f)
    {
        $s = @stat($f);
        if (!$s)
            continue;
        $sigs[$f] = $s['mtime'] . ':' . $s['size'];
        $times[$f] = $s['mtime'];
    }
    if ($sigs === MelCatCopies::$sig)
        return MelCatCopies::$map;
    $keys = array();
    foreach ($sigs as $f => $sig)
    {
        $keys[$f] = isset(MelCatCopies::$sig[$f]) && MelCatCopies::$sig[$f] === $sig ? MelCatCopies::$keys[$f] :
            mel_cat_cache_keys(strval(@file_get_contents($f)));
    }
    // The newest copy of a title last: its key is of it.
    asort($times);
    $map = array();
    foreach ($times as $f => $t)
    {
        foreach ($keys[$f] as $k)
            $map[$k] = $f;
    }
    MelCatCopies::$sig = $sigs;
    MelCatCopies::$mtime = $times;
    MelCatCopies::$keys = $keys;
    MelCatCopies::$map = $map;
    return $map;
}

// The tiles of titles $want (key => array(type, IMDb, TMDB, since)) of the copies on the disk (mel_cat_cache_index: by
// IMDb, else by TMDB; the newest copy with it, saved after since by its mtime - 0: any), no request: only the files with
// them decoded, each once (a copy mel_cat_cache_read would not take: none of it), its tile parsed again (mel_cat_tile),
// of the type asked. -> key => tile, of those found.
/**
 * @param array<string, array{string, string, string, int}> $want
 * @return array<string, MelCatTile>
 */
function mel_cat_cache_tiles($want)
{
    $idx = mel_cat_cache_index();
    $files = array();
    foreach ($want as $key => $m)
    {
        list($type, $imdb, $tmdb, $since) = $m;
        foreach (array('imdb' => $imdb, 'tmdb' => $tmdb) as $by => $v)
        {
            if ($v === '' || !isset($idx["$type|$by:$v"]))
                continue;
            $f = $idx["$type|$by:$v"];
            if (MelCatCopies::$mtime[$f] > $since)
                $files[$f][strval($key)] = array($type, $by === 'imdb' ? 'imdb_id' : '_tmdbId', $v);
            break;
        }
    }
    $out = array();
    foreach ($files as $f => $of)
    {
        $j = json_decode(strval(@file_get_contents($f)), true);
        foreach (mel_cat_cache_good($j) ? $j['data'] : array() as $m)
        {
            foreach ($of as $key => $w)
            {
                if (!is_array($m) || mel_str($m, 'type') !== $w[0] || mel_str($m, $w[1]) !== $w[2])
                    continue;
                $t = mel_cat_tile($m, $w[0]);
                if ($t)
                {
                    $t['type'] = $w[0];
                    $out[$key] = $t;
                }
                unset($of[$key]);
            }
        }
    }
    return $out;
}
