<?php
// The file of the folders of the tab "Подборки" (a set of the server: groups of folders and franchises, its contract
// docs/pick.md of melange-vps, "format v2"): its request, the copy data_dir/catalog/folders.json, its parse. No screen
// here. Needs main.php (mel_http_get, mel_log, mel_write_file), parse.php (mel_str, mel_arr), catalog.php
// (mel_http_get_req, mel_cat_cache_dir, MEL_CAT_TMDB). PHP 5.3.6, firmware API only. Types in the PHPDoc
// (MelFoldGroup and others): phpstan-types.neon of the repository. Loaded lazily by its callers (require_once), not by
// main.php: its 130 KB would leave a big reply of streams no room under memory_limit (melange_main_test.php).

define('MEL_FOLD_URL', 'https://aiometadata.kompotik.com/folders/v2.json');
// The copy is not asked again for 1 h: the set of the server changes seldom.
define('MEL_FOLD_FRESH', 3600);
// A bigger reply is a failure: 82 KB on 13.12.2026.
define('MEL_FOLD_MAX_BYTES', 524288);
// The copy in data_dir/catalog: the reply as it came, the time it came its mtime. mel_cat_cache_prune of catalog.php
// keeps it whatever its age: on a failure a copy of any age is shown.
define('MEL_FOLD_FILE', 'folders.json');

// The path of the copy, '' none (mel_cat_cache_dir: no data_dir).
/**
 * @return string
 */
function mel_fold_path()
{
    $dir = mel_cat_cache_dir();
    return $dir === '' ? '' : "$dir/" . MEL_FOLD_FILE;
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

// A copy saved at $t is fresh: less than MEL_FOLD_FRESH ago. A time ahead of the clock (a clock not set after a
// reboot) is not.
/**
 * @param int $t
 * @return bool
 */
function mel_fold_fresh($t)
{
    return time() >= $t && time() - $t < MEL_FOLD_FRESH;
}

// The file of the folders to show: a fresh copy with no request, else from the server (the copy saved), on a failure
// the copy of any age, no mark of it. ok false: no file (no copy and a failure), groups empty. $limit: s the request
// may take at most, 0 the usual timeouts.
/**
 * @param float|int $limit
 * @return MelFolders
 */
function mel_fold_get($limit = 0)
{
    $c = mel_fold_copy();
    if ($c && mel_fold_fresh($c['t']))
    {
        $g = mel_fold_parse($c['body']);
        if ($g !== null)
            return array('ok' => true, 'groups' => $g);
        $c = null;
    }
    $g = mel_fold_fetch($limit);
    if ($g === null && $c)
        $g = mel_fold_parse($c['body']);
    return array('ok' => $g !== null, 'groups' => $g !== null ? $g : array());
}

// The copy asked again if it is not fresh (or there is none): of the timer of "TV" in its budget, $limit s at most (as
// mel_fold_get). -> for the log: "folders fresh", "folders asked", "folders asked (failed)".
/**
 * @param float|int $limit
 * @return string
 */
function mel_fold_refresh($limit)
{
    $c = mel_fold_copy();
    if ($c && mel_fold_fresh($c['t']))
        return 'folders fresh';
    return 'folders asked' . (mel_fold_fetch($limit) === null ? ' (failed)' : '');
}

// The file from the server, its line of the log: a good one saved as the copy (the reply as it is) -> its groups (as
// mel_fold_parse); null a failure: no reply, a status not 200 (503: no file on the server), over MEL_FOLD_MAX_BYTES,
// not JSON, version not 2. $limit: as of mel_fold_get.
/**
 * @param float|int $limit
 * @return list<MelFoldGroup>|null
 */
function mel_fold_fetch($limit)
{
    $total = $limit > 0 ? min($limit, MEL_CAT_TOTAL) : MEL_CAT_TOTAL;
    list($code, $body, $err, , $s) = mel_http_get_req(array(MEL_FOLD_URL, min(MEL_CAT_CONNECT, $total), $total,
        MEL_FOLD_MAX_BYTES));
    $why = $err === MEL_HTTP_TOO_BIG ? 'big' : ($err !== '' ? 'net' : ($code !== 200 ? 'http' : ''));
    $g = $why === '' ? mel_fold_parse($body) : null;
    if ($why === '' && $g === null)
        $why = 'bad';
    mel_log(sprintf('folders: %s, %d bytes, %d groups, %.0f ms%s', $err !== '' ? $err : "HTTP $code", strlen($body),
        $g ? count($g) : 0, $s * 1000, $why !== '' ? ", failed: $why" : ''));
    $f = mel_fold_path();
    if ($g !== null && $f !== '' && !mel_write_file($f, $body))
        mel_log('folders: not saved: write failed');
    return $g;
}

// --- The parse.

// The groups of the file $body that are shown, in its order; null: not the file (not JSON, version not 2, no list of
// groups). Unknown fields are skipped. A group, an item, a row, a franchise not as the contract has it is dropped by
// itself with a line of the log (mel_fold_drop), the rest stays; a folder with no good row, a group with no good item
// are dropped too.
/**
 * @param string $body
 * @return list<MelFoldGroup>|null
 */
function mel_fold_parse($body)
{
    // As mel_cat_reply: over this many objects and lists json_decode could take all the memory.
    $j = substr_count($body, '{') + substr_count($body, '[') <= MEL_CAT_MAX_NODES ? json_decode($body, true) : null;
    if (!is_array($j) || !isset($j['version']) || $j['version'] !== 2 || !isset($j['groups']) || !is_array($j['groups']))
        return null;
    $out = array();
    foreach ($j['groups'] as $i => $g)
    {
        $grp = mel_fold_group($g, "#$i");
        if ($grp)
            $out[] = $grp;
    }
    return $out;
}

// A line of the log of a part dropped ($where: group/item/row, $why: the field) -> null.
/**
 * @param string $where
 * @param string $why
 * @return null
 */
function mel_fold_drop($where, $why)
{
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
    return preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $id) ? $id : '';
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
    return is_string($u) && preg_match('~^(?:' . $re[$form] . ')$~', $u) ? $u : null;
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
    $items = array();
    foreach (mel_arr($g, 'items') as $k => $x)
    {
        $it = is_array($x) && isset($x['rows']) ? mel_fold_folder($x, "$id/#$k") :
            (is_array($x) && isset($x['blob']) ? mel_fold_fr($x, "$id/#$k") :
            mel_fold_drop("item $id/#$k", 'neither rows nor blob'));
        if ($it)
            $items[] = $it;
    }
    if (!$items)
        return mel_fold_drop("group $id", 'no items');
    return array('id' => $id, 'title' => $title, 'items' => $items);
}

// A folder $x ($where: its place) -> an item of the group, its rows; null dropped.
/**
 * @param array<mixed> $x
 * @param string $where
 * @return MelFoldItem|null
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
    $rows = array();
    foreach (mel_arr($x, 'rows') as $n => $r)
    {
        $row = is_array($r) && isset($r['franchises']) ? mel_fold_fr_row($r, "$where/#$n") : mel_fold_row($r, "$where/#$n");
        if ($row)
            $rows[] = $row;
    }
    if (!$rows)
        return mel_fold_drop("item $where", 'no rows');
    return array('id' => $id, 'blob' => '', 'title' => $title, 'subtitle' => mel_fold_text($x, 'subtitle'),
        'about' => mel_fold_text($x, 'about'), 'cover' => strval($img['cover']), 'logo' => strval($img['logo']),
        'poster' => '', 'background' => strval($img['background']), 'rows' => $rows);
}

// A franchise of a group $x ($where: its place) -> an item of the group, its blob and poster; null dropped.
/**
 * @param array<mixed> $x
 * @param string $where
 * @return MelFoldItem|null
 */
function mel_fold_fr($x, $where)
{
    $fr = mel_fold_fr_one($x, $where);
    if (!$fr)
        return null;
    return array('id' => '', 'blob' => $fr['blob'], 'title' => $fr['title'], 'subtitle' => $fr['subtitle'], 'about' => null,
        'cover' => '', 'logo' => '', 'poster' => $fr['poster'], 'background' => $fr['background'], 'rows' => array());
}

// A franchise $x (of a group or of a row of franchises; $where: its place) -> blob (f…), title, subtitle, poster,
// background; null dropped.
/**
 * @param mixed $x
 * @param string $where
 * @return MelFoldFr|null
 */
function mel_fold_fr_one($x, $where)
{
    $blob = mel_str($x, 'blob');
    if (!preg_match('/^f[0-9-]{1,199}$/', $blob))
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
    return array('blob' => $blob, 'title' => $title, 'subtitle' => mel_fold_text($x, 'subtitle'), 'poster' => $poster,
        'background' => $bg);
}

// A row of a pick of a folder $r ($where: its place) -> title, type (movie, series), blob (as it is: the fields past the
// kind are not parsed here), no franchises; null dropped.
/**
 * @param mixed $r
 * @param string $where
 * @return MelFoldRow|null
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
    if (!preg_match('/^[a-z0-9.-]{1,200}$/', $blob))
        return mel_fold_drop("row $where", 'blob');
    return array('title' => $title, 'type' => $type, 'blob' => $blob, 'fr' => array());
}

// A row of franchises of a folder $r ({title, franchises}; $where: its place) -> title, its franchises (type and blob
// ''): a bad one dropped by itself, the row with none left too; null dropped.
/**
 * @param array<mixed> $r
 * @param string $where
 * @return MelFoldRow|null
 */
function mel_fold_fr_row($r, $where)
{
    $title = mel_fold_text($r, 'title');
    if (!$title)
        return mel_fold_drop("row $where", 'title');
    $fr = array();
    foreach (mel_arr($r, 'franchises') as $k => $x)
    {
        $one = mel_fold_fr_one($x, "$where/#$k");
        if ($one)
            $fr[] = $one;
    }
    if (!$fr)
        return mel_fold_drop("row $where", 'no franchises');
    return array('title' => $title, 'type' => '', 'blob' => '', 'fr' => $fr);
}
