<?php
// The file of the folders of the tab "Подборки" (a set of the server: groups of folders and franchises, its contract
// docs/pick.md of melange-vps, "format v2"): its request, the copy data_dir/folders.json, its parse. No screen here.
// Needs main.php (mel_http_get, mel_log, mel_write_file, mel_data_dir), parse.php (mel_str, mel_arr), catalog.php
// (mel_http_get_req, mel_cat_fresh_since, MEL_CAT_TMDB). PHP 5.3.6, firmware API only. Types in the PHPDoc
// (MelFoldGroup and others): phpstan-types.neon of the repository. Loaded lazily by its callers (require_once), not by
// main.php: its 130 KB would leave a big reply of streams no room under memory_limit (melange_main_test.php).

define('MEL_FOLD_URL', 'https://aiometadata.kompotik.com/folders/v2.json');
// A bigger reply is a failure: 82 KB on 13.12.2026.
define('MEL_FOLD_MAX_BYTES', 524288);
// The copy in data_dir, as pick.json (not in data_dir/catalog: the cache of the catalog is pruned by age, and on a
// failure a copy of any age is shown): the reply as it came, the time it came its mtime. Not asked again for
// MEL_CAT_FRESH (1 h, mel_cat_fresh_since): the set of the server changes seldom.
define('MEL_FOLD_FILE', 'folders.json');
// The lines of the drops of one parse at most, then one line of the rest.
define('MEL_FOLD_DROP_LOG', 20);

class MelFold
{
    // The parse logs its drops (a reply just asked, mel_fold_fetch; not a read of the copy) and counts them (back to 0
    // at its end).
    /** @var bool */
    public static $log = false;
    /** @var int */
    public static $drops = 0;
}

// The path of the copy, '' with no data_dir.
/**
 * @return string
 */
function mel_fold_path()
{
    return mel_data_dir() !== '' ? mel_data_dir() . '/' . MEL_FOLD_FILE : '';
}

// The copy: the reply saved (body) and when (t), null none (or over MEL_FOLD_MAX_BYTES).
/**
 * @return array{body: string, t: int}|null
 */
function mel_fold_copy()
{
    $f = mel_fold_path();
    clearstatcache();
    if ($f === '' || !is_file($f) || filesize($f) > MEL_FOLD_MAX_BYTES)
        return null;
    $body = file_get_contents($f);
    return is_string($body) ? array('body' => $body, 't' => intval(filemtime($f))) : null;
}

// The file of the folders to show: a fresh copy with no request, else from the server (the copy saved), on a failure
// the copy of any age (no stale mark: err tells). ok false: no file (no copy and a failure), groups empty. err: of the
// request (mel_fold_fetch; mel_cat_err_down tells the server down), also when the copy is shown; '' none asked or a
// good reply.
/**
 * @param float|int $limit s the request may take at most; 0 (or less) no budget: the usual timeouts (MEL_CAT_CONNECT,
 *     MEL_CAT_TOTAL)
 * @return MelFolders
 */
function mel_fold_get($limit = 0)
{
    $c = mel_fold_copy();
    if ($c && mel_cat_fresh_since($c['t']))
    {
        $g = mel_fold_parse($c['body']);
        if ($g !== null)
            return array('ok' => true, 'groups' => $g, 'err' => '');
        $c = null;
    }
    $new = mel_fold_fetch($limit);
    $g = $new['groups'];
    if ($g === null && $c)
        $g = mel_fold_parse($c['body']);
    return array('ok' => $g !== null, 'groups' => $g !== null ? $g : array(), 'err' => $new['err']);
}

// The copy asked again if it is not fresh (or there is none), of the timer of "TV" in its budget -> log: "folders
// fresh", "folders old, no time", "folders asked", "folders asked (<err>)"; err of mel_fold_fetch, '' none asked or a
// good reply.
/**
 * @param float|int $limit s the request may take at most; under 1 none asked (as mel_tv_refresh)
 * @return array{log: string, err: string}
 */
function mel_fold_refresh($limit)
{
    $c = mel_fold_copy();
    if ($c && mel_cat_fresh_since($c['t']))
        return array('log' => 'folders fresh', 'err' => '');
    if ($limit < 1)
        return array('log' => 'folders old, no time', 'err' => '');
    $new = mel_fold_fetch($limit);
    return array('log' => 'folders asked' . ($new['err'] !== '' ? " ({$new['err']})" : ''), 'err' => $new['err']);
}

// Why a reply (array(HTTP code, err, connected) of mel_http_get) failed, '' not: the words of mel_cat_reply of
// catalog.php (big, timeout, net, rate, notfound, server, http) and nofile: 503 is no file on the server by the
// contract, not the server down (mel_cat_err_down false: the rows of the catalog, on the same host, still asked).
/**
 * @param int $code
 * @param string $err
 * @param bool $connected
 * @return string
 */
function mel_fold_why($code, $err, $connected)
{
    if ($err === MEL_HTTP_TOO_BIG)
        return 'big';
    if ($err !== '')
        return strpos($err, 'curl 28:') === 0 && $connected ? 'timeout' : 'net';
    if ($code === 200)
        return '';
    if ($code === 503)
        return 'nofile';
    return $code === 429 ? 'rate' : ($code === 404 ? 'notfound' : ($code >= 500 ? 'server' : 'http'));
}

// The file from the server, its line of the log: a good one saved as the copy (the reply as it is) -> its groups (as
// mel_fold_parse, the drops logged) and err ''; a failure: groups null, err of mel_fold_why (503: no file on the
// server - nofile) or bad (not JSON, version not 2). $limit: as of mel_fold_get.
/**
 * @param float|int $limit
 * @return array{groups: list<MelFoldGroup>|null, err: string}
 */
function mel_fold_fetch($limit)
{
    $total = $limit > 0 ? min($limit, MEL_CAT_TOTAL) : MEL_CAT_TOTAL;
    list($code, $body, $err, $connected, $s) = mel_http_get_req(array(MEL_FOLD_URL, min(MEL_CAT_CONNECT, $total),
        $total, MEL_FOLD_MAX_BYTES));
    $why = mel_fold_why($code, $err, $connected);
    $g = $why === '' ? mel_fold_parse($body, true) : null;
    if ($why === '' && $g === null)
        $why = 'bad';
    mel_log(sprintf('folders: %s, %d bytes, %d groups, %.0f ms%s', $err !== '' ? $err : "HTTP $code", strlen($body),
        $g ? count($g) : 0, $s * 1000, $why !== '' ? ", failed: $why" : ''));
    $f = mel_fold_path();
    if ($g !== null && $f !== '' && !mel_write_file($f, $body))
        mel_log('folders: not saved: write failed');
    return array('groups' => $g, 'err' => $why);
}

// --- The parse.

// The groups of the file $body that are shown, in its order; null: not the file (not JSON, version not 2, groups not a
// list). Unknown fields are skipped. A group, an item, a row, a franchise not as the contract has it (a list of it -
// items, rows, franchises - not a list too) is dropped by itself, the rest stays; a folder with no good row, a group
// with no good item are dropped too. $log: a line of the log of each drop (MEL_FOLD_DROP_LOG at most, then one of the
// rest), of a reply just asked; a read of the copy logs none.
/**
 * @param string $body
 * @param bool $log
 * @return list<MelFoldGroup>|null
 */
function mel_fold_parse($body, $log = false)
{
    // As mel_cat_reply: over this many objects and lists json_decode could take all the memory.
    $j = substr_count($body, '{') + substr_count($body, '[') <= MEL_CAT_MAX_NODES ? json_decode($body, true) : null;
    $groups = is_array($j) && isset($j['version']) && $j['version'] === 2 ? mel_fold_list($j, 'groups') : null;
    if ($groups === null)
        return null;
    MelFold::$log = $log;
    $out = array();
    foreach ($groups as $i => $g)
    {
        $grp = mel_fold_group($g, "#$i");
        if ($grp)
            $out[] = $grp;
    }
    $more = MelFold::$drops - MEL_FOLD_DROP_LOG;
    if ($more > 0)
        mel_log(sprintf('folders: dropped ... and %d more', $more));
    MelFold::$log = false;
    MelFold::$drops = 0;
    return $out;
}

// The list $k of $x (its keys 0..n-1; [] or {} of JSON empty), null none or not a list (an object of JSON).
/**
 * @param mixed $x
 * @param string $k
 * @return array<mixed>|null
 */
function mel_fold_list($x, $k)
{
    if (!is_array($x) || !isset($x[$k]) || !is_array($x[$k]))
        return null;
    $a = $x[$k];
    return array_keys($a) === ($a ? range(0, count($a) - 1) : array()) ? $a : null;
}

// A part dropped ($where: group/item/row, $why: the field), its line of the log with MelFold::$log -> null.
/**
 * @param string $where
 * @param string $why
 * @return null
 */
function mel_fold_drop($where, $why)
{
    if (MelFold::$log && ++MelFold::$drops <= MEL_FOLD_DROP_LOG)
        mel_log("folders: dropped $where: $why");
    return null;
}

// The id of a group or a folder ([a-z0-9][a-z0-9-]{0,39}), '' none or not of the form.
/**
 * @param mixed $x
 * @return string
 */
function mel_fold_id($x)
{
    $id = is_array($x) && isset($x['id']) && is_string($x['id']) ? $x['id'] : '';
    return preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/D', $id) ? $id : '';
}

// The text $k of $x ({ru, en}, both not empty; title, subtitle, about), null none or not of the form.
/**
 * @param mixed $x
 * @param string $k
 * @return MelFoldText|null
 */
function mel_fold_text($x, $k)
{
    $t = mel_arr($x, $k);
    $ru = mel_str($t, 'ru');
    $en = mel_str($t, 'en');
    return $ru !== '' && $en !== '' ? array('ru' => $ru, 'en' => $en) : null;
}

// The picture $k of $x by its form: cover (covers of the server), poster (a poster of TMDB through poster-cache),
// fr_bg (the background of a franchise: a backdrop of TMDB through poster-cache or covers) -> the URL, '' none, null
// not of the form.
/**
 * @param mixed $x
 * @param string $k
 * @param string $form
 * @return string|null
 */
function mel_fold_img($x, $k, $form)
{
    if (!is_array($x) || !isset($x[$k]))
        return '';
    $u = $x[$k];
    $host = 'https://aiometadata\.kompotik\.com/';
    $cover = $host . 'folders/covers/[a-z0-9][a-z0-9-]{0,39}\.(?:jpg|png)';
    $tmdb = MEL_CAT_TMDB . '[A-Za-z0-9_-]{1,100}\.jpg';
    $re = array('cover' => $cover, 'poster' => $host . 'poster-cache/poster/' . $tmdb,
        'fr_bg' => "{$host}poster-cache/background/$tmdb|$cover");
    return is_string($u) && preg_match('~^(?:' . $re[$form] . ')$~D', $u) ? $u : null;
}
// A group $g ($where: its place, for the log) -> id, title, items; null dropped.
/**
 * @param mixed $g
 * @param string $where
 * @return MelFoldGroup|null
 */
function mel_fold_group($g, $where)
{
    $id = mel_fold_id($g);
    if ($id === '')
        return mel_fold_drop("group $where", 'id');
    $title = mel_fold_text($g, 'title');
    if (!$title)
        return mel_fold_drop("group $id", 'title');
    $list = mel_fold_list($g, 'items');
    if ($list === null)
        return mel_fold_drop("group $id", 'items');
    $items = array();
    foreach ($list as $k => $x)
    {
        $it = is_array($x) && isset($x['rows']) ? mel_fold_folder($x, "$id/#$k") :
            (is_array($x) && isset($x['blob']) ? mel_fold_franchise($x, "$id/#$k") :
            mel_fold_drop("item $id/#$k", 'neither rows nor blob'));
        if ($it)
            $items[] = $it;
    }
    if (!$items)
        return mel_fold_drop("group $id", 'no items');
    return array('id' => $id, 'title' => $title, 'items' => $items);
}

// A folder $x ($where: its place) -> an item of the group of kind folder, its rows; null dropped.
/**
 * @param array<mixed> $x
 * @param string $where
 * @return MelFoldFolder|null
 */
function mel_fold_folder($x, $where)
{
    $id = mel_fold_id($x);
    if ($id === '')
        return mel_fold_drop("item $where", 'id');
    $where = substr($where, 0, strrpos($where, '/') + 1) . $id;
    $title = mel_fold_text($x, 'title');
    if (!$title)
        return mel_fold_drop("item $where", 'title');
    $img = array();
    foreach (array('cover', 'logo', 'background') as $k)
    {
        $img[$k] = mel_fold_img($x, $k, 'cover');
        if ($img[$k] === null)
            return mel_fold_drop("item $where", $k);
    }
    $list = mel_fold_list($x, 'rows');
    if ($list === null)
        return mel_fold_drop("item $where", 'rows');
    $rows = array();
    foreach ($list as $n => $r)
    {
        $row = is_array($r) && isset($r['franchises']) ? mel_fold_fr_row($r, "$where/#$n") : mel_fold_row($r, "$where/#$n");
        if ($row)
            $rows[] = $row;
    }
    if (!$rows)
        return mel_fold_drop("item $where", 'no rows');
    return array('kind' => 'folder', 'id' => $id, 'title' => $title, 'subtitle' => mel_fold_text($x, 'subtitle'),
        'about' => mel_fold_text($x, 'about'), 'cover' => strval($img['cover']), 'logo' => strval($img['logo']),
        'background' => strval($img['background']), 'rows' => $rows);
}

// A franchise $x (an item of a group or of a row of franchises; $where: its place) -> kind fr, blob (f…), title,
// subtitle, poster, background; null dropped.
/**
 * @param mixed $x
 * @param string $where
 * @return MelFoldFr|null
 */
function mel_fold_franchise($x, $where)
{
    $blob = mel_str($x, 'blob');
    if (!preg_match('/^f[0-9-]{1,199}$/D', $blob))
        return mel_fold_drop("franchise $where", 'blob');
    $where .= " $blob";
    $title = mel_fold_text($x, 'title');
    if (!$title)
        return mel_fold_drop("franchise $where", 'title');
    $poster = mel_fold_img($x, 'poster', 'poster');
    // The poster is not optional.
    if ($poster === null || $poster === '')
        return mel_fold_drop("franchise $where", 'poster');
    $bg = mel_fold_img($x, 'background', 'fr_bg');
    if ($bg === null)
        return mel_fold_drop("franchise $where", 'background');
    return array('kind' => 'fr', 'blob' => $blob, 'title' => $title, 'subtitle' => mel_fold_text($x, 'subtitle'),
        'poster' => $poster, 'background' => $bg);
}

// A row of a pick of a folder $r ($where: its place) -> kind pick, title, type (movie, series), blob (as it is: the
// fields past the kind are not parsed here); null dropped.
/**
 * @param mixed $r
 * @param string $where
 * @return MelFoldPickRow|null
 */
function mel_fold_row($r, $where)
{
    $title = mel_fold_text($r, 'title');
    if (!$title)
        return mel_fold_drop("row $where", 'title');
    $type = mel_str($r, 'type');
    if ($type !== 'movie' && $type !== 'series')
        return mel_fold_drop("row $where", 'type');
    $blob = mel_str($r, 'blob');
    if (!preg_match('/^[a-z0-9.-]{1,200}$/D', $blob))
        return mel_fold_drop("row $where", 'blob');
    return array('kind' => 'pick', 'title' => $title, 'type' => $type, 'blob' => $blob);
}

// A row of franchises of a folder $r ({title, franchises}; $where: its place) -> kind fr, title, its franchises (fr): a
// bad one dropped by itself, the row with none left too; null dropped.
/**
 * @param array<mixed> $r
 * @param string $where
 * @return MelFoldFrRow|null
 */
function mel_fold_fr_row($r, $where)
{
    $title = mel_fold_text($r, 'title');
    if (!$title)
        return mel_fold_drop("row $where", 'title');
    $list = mel_fold_list($r, 'franchises');
    if ($list === null)
        return mel_fold_drop("row $where", 'franchises');
    $fr = array();
    foreach ($list as $k => $x)
    {
        $one = mel_fold_franchise($x, "$where/#$k");
        if ($one)
            $fr[] = $one;
    }
    if (!$fr)
        return mel_fold_drop("row $where", 'no franchises');
    return array('kind' => 'fr', 'title' => $title, 'fr' => $fr);
}
