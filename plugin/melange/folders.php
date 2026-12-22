<?php
// The file of the folders of the tab "Подборки" (a set of the server: groups of folders and franchises, its contract
// docs/pick.md of melange-vps, "format v2"): its request, the copy data_dir/folders.json, its parse; the rows of the
// catalog of the folders and the franchises, their rids, their listings in memory, the blob with a genre. No screen here.
// Needs http_client.php (mel_http_get), main.php (mel_log), settings_files.php (mel_write_file, mel_data_dir),
// common.php (mel_tr), parse.php (mel_str, mel_arr, mel_cut),
// catalog.php (mel_http_get_req, mel_cat_fresh_since, MEL_CAT_TMDB), view_catalog.php (MelCat, mel_catv_rid), pick.php
// (mel_pick_row, mel_pick_genres), tv_tab.php (mel_tv_fold_saved). PHP 5.3.6, firmware API only. Types in the PHPDoc
// (MelFoldGroup and others): phpstan-types.neon of the repository. Loaded lazily by view_folders.php (the one entry of its callers,
// require_once), not by main.php: loaded, it takes some 250 KB of memory (view_folders.php some 112 KB more; PHP of 64 bits)
// that would leave a big reply of streams no room under memory_limit (melange_gccap_test.php, melange_main3_test.php).

define('MEL_FOLD_URL', 'https://aiometadata.kompotik.com/folders/v2.json');
// A bigger reply is a failure: 82 KB on 13.12.2026.
define('MEL_FOLD_MAX_BYTES', 524288);
// The copy in data_dir, as pick.json (not in data_dir/catalog: the cache of the catalog is pruned by age, and on a
// failure a copy of any age is shown): the reply as it came, the time it came its mtime. Not asked again for
// MEL_CAT_FRESH (1 h, mel_cat_fresh_since): the set of the server changes seldom.
define('MEL_FOLD_FILE', 'folders.json');
// The lines of the drops of one parse at most, then one line of the rest.
define('MEL_FOLD_DROP_LOG', 20);
// The characters of an overview at most (mel_fold_overview): its lines are laid out on the focus of a tile, a text of a
// file under MEL_FOLD_MAX_BYTES with no space in it would take the memory there; the server has some 700 at most.
define('MEL_FOLD_OVERVIEW_MAX', 2000);
// The characters of a title, a subtitle, an about at most (mel_fold_text): a title is measured whole on the info panel
// (MelKit::title_display), one of 300 000 took the memory; the server has some 190 at most (an about), 4 times that.
define('MEL_FOLD_TEXT_MAX', 800);
// The sid of a row of a pick of a folder and of a franchise (fold.<blob>), of a row of a folder with a genre
// (fold+<blob>): not those of a pick of the same blob (mel_pick_row: the blob), nor of one another.
define('MEL_FOLD_SID', 'fold.');
define('MEL_FOLD_GSID', 'fold+');
// The field fold of the row of a franchise (of a folder: its id): not of the grammar of an id (mel_fold_id), a folder fr
// is no franchise.
define('MEL_FOLD_FR', '-fr');
// The folders whose rows keep their listings in memory: the last this many opened (as MEL_CATV_SEARCHES).
define('MEL_FOLD_SCREENS', 3);

class MelFold
{
    // The parse logs its drops (a reply just asked, mel_fold_fetch; not a read of the copy) and counts them (back to 0
    // at its end).
    /** @var bool */
    public static $log = false;
    /** @var int */
    public static $drops = 0;
    // The screens of the folders opened last (mel_fold_opened), the oldest first: by id, the rids of their rows.
    /** @var array<string, list<string>> */
    public static $open = array();
    // The row of a folder with a genre (mel_fold_genre_row): one, in memory only; null none.
    /** @var MelCatRow|null */
    public static $genre = null;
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

// The copy asked again if it is not fresh (or there is none), of the timer of "TV" in its budget -> log: '' fresh,
// "folders old, no time", "folders asked", "folders asked (<err>)"; err of mel_fold_fetch, '' none asked or a
// good reply.
/**
 * @param float|int $limit s the request may take at most; under 1 none asked (as mel_tv_refresh)
 * @return array{log: string, err: string}
 */
function mel_fold_refresh($limit)
{
    $c = mel_fold_copy();
    if ($c && mel_cat_fresh_since($c['t']))
        return array('log' => '', 'err' => '');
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

// The file from the server, its line of the log: a good one saved as the copy (the reply as it is; for the EPF of "TV",
// mel_tv_fold_saved) -> its groups (as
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
    if ($g !== null && $f !== '')
    {
        if (mel_write_file($f, $body))
            mel_tv_fold_saved();
        else
            mel_log('folders: not saved: write failed');
    }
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

// The text $k of $x ({ru, en}, both not empty; title, subtitle, about, overview) cut to $max characters in each
// language, null none or not of the form.
/**
 * @param mixed $x
 * @param string $k
 * @param int $max
 * @return MelFoldText|null
 */
function mel_fold_text($x, $k, $max = MEL_FOLD_TEXT_MAX)
{
    $t = mel_arr($x, $k);
    $ru = mel_str($t, 'ru');
    $en = mel_str($t, 'en');
    if ($ru === '' || $en === '')
        return null;
    return array('ru' => mb_substr($ru, 0, $max, 'UTF-8'), 'en' => mb_substr($en, 0, $max, 'UTF-8'));
}

// The overview of $x (mel_fold_text) cut to MEL_FOLD_OVERVIEW_MAX characters in each language, null none.
/**
 * @param mixed $x
 * @return MelFoldText|null
 */
function mel_fold_overview($x)
{
    return mel_fold_text($x, 'overview', MEL_FOLD_OVERVIEW_MAX);
}

// The picture $k of $x by its form: cover (covers of the server), poster (a poster of TMDB through poster-cache),
// fr_bg (the background of a franchise or a folder: a backdrop of TMDB through poster-cache or covers) -> the URL, ''
// none, null not of the form.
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
// The cover of folder $x: a URL of covers/ or an object of them by language {ru, en}, as title (one language alone: the
// other the same) -> the URL or {ru, en}, '' none, null not of the form.
/**
 * @param array<mixed> $x
 * @return string|MelFoldText|null
 */
function mel_fold_cover($x)
{
    if (!isset($x['cover']) || !is_array($x['cover']))
        return mel_fold_img($x, 'cover', 'cover');
    $ru = mel_fold_img($x['cover'], 'ru', 'cover');
    $en = mel_fold_img($x['cover'], 'en', 'cover');
    if ($ru === null || $en === null || $ru . $en === '')
        return null;
    return array('ru' => $ru !== '' ? $ru : $en, 'en' => $en !== '' ? $en : $ru);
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
    $cover = mel_fold_cover($x);
    if ($cover === null)
        return mel_fold_drop("item $where", 'cover');
    $img = array();
    foreach (array('logo', 'background') as $k)
    {
        $img[$k] = mel_fold_img($x, $k, $k === 'background' ? 'fr_bg' : 'cover');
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
        'about' => mel_fold_text($x, 'about'), 'overview' => mel_fold_overview($x), 'cover' => $cover,
        'logo' => strval($img['logo']), 'background' => strval($img['background']), 'rows' => $rows);
}

// A franchise $x (an item of a group or of a row of franchises; $where: its place) -> kind fr, blob (f…), title,
// subtitle, overview, poster, background; null dropped.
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
        'overview' => mel_fold_overview($x), 'poster' => $poster, 'background' => $bg);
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

// --- The rows of the catalog of the folders.

// The row of the catalog of blob $blob of the type of the address $type (mel_pick_row: custom.pick.<type>, genre=<blob>,
// the copy of its first page only) of a folder: sid $sid (MEL_FOLD_SID or MEL_FOLD_GSID and the blob: a rid of its own,
// mel_catv_rid - not the listing of the screen "Что посмотреть" of the same blob; the copy of the first page is one,
// mel_cat_page_key by the genre), name $name, fold $fold (the id of the folder, MEL_FOLD_FR of a franchise; its rid of
// the form of a folder, mel_catv_rid). null: not a row of a pick (mel_pick_row).
/**
 * @param string $type
 * @param string $blob
 * @param string $sid
 * @param string $name
 * @param string $fold
 * @return MelCatRow|null
 */
function mel_fold_pick_row($type, $blob, $sid, $name, $fold)
{
    $row = mel_pick_row($type, $blob);
    if (!$row)
        return null;
    $row['sid'] = $sid;
    $row['name'] = mel_cut(mel_one_line($name), MEL_CAT_NAME_MAX);
    $row['fold'] = $fold;
    return $row;
}

// The text $t of the file in the language $lang (en, else ru).
/**
 * @param MelFoldText $t
 * @param string $lang
 * @return string
 */
function mel_fold_tr($t, $lang)
{
    return $lang === 'en' ? $t['en'] : $t['ru'];
}

// The row of the catalog of row $r of a pick of folder $fid, its title in the language $lang.
/**
 * @param string $fid
 * @param MelFoldPickRow $r
 * @param string $lang
 * @return MelCatRow|null
 */
function mel_fold_cat_row($fid, $r, $lang)
{
    return mel_fold_pick_row($r['type'], $r['blob'], MEL_FOLD_SID . $r['blob'], mel_fold_tr($r['title'], $lang), $fid);
}

// The row of the catalog of franchise $fr (its "Show all": the movies in release order), fold MEL_FOLD_FR, its title in the
// language $lang.
/**
 * @param MelFoldFr $fr
 * @param string $lang
 * @return MelCatRow|null
 */
function mel_fold_fr_cat_row($fr, $lang)
{
    return mel_fold_pick_row('movie', $fr['blob'], MEL_FOLD_SID . $fr['blob'], mel_fold_tr($fr['title'], $lang), MEL_FOLD_FR);
}

// The rows of the catalog of folder $f in the language $lang: of its rows of a pick and of the franchises of its rows of
// franchises, in its order.
/**
 * @param MelFoldFolder $f
 * @param string $lang
 * @return list<MelCatRow>
 */
function mel_fold_cat_rows($f, $lang)
{
    $out = array();
    foreach ($f['rows'] as $r)
    {
        $rows = array();
        if ($r['kind'] === 'pick')
            $rows[] = mel_fold_cat_row($f['id'], $r, $lang);
        else
        {
            foreach ($r['fr'] as $fr)
                $rows[] = mel_fold_fr_cat_row($fr, $lang);
        }
        foreach ($rows as $row)
        {
            if ($row)
                $out[] = $row;
        }
    }
    return $out;
}

// The row of rid $rid of a folder (mel_catv_is_fold_rid; of mel_catv_row_by_rid): the row with a genre in memory
// (MelFold::$genre), else a row of a pick of a folder or a franchise (of a group or of a row of franchises) of the copy
// of the file, of any age, no request; its title in the language of the interface (mel_catv_ui_lang). null: none - a
// row with a genre after a restart of php_server too (it is in memory only: "outdated").
/**
 * @param string $rid
 * @return MelCatRow|null
 */
function mel_fold_row_by_rid($rid)
{
    if (MelFold::$genre && mel_catv_rid(MelFold::$genre) === $rid)
        return MelFold::$genre;
    $rows = mel_fold_rids(mel_catv_ui_lang());
    if (!isset($rows[$rid]))
        return null;
    $r = explode("\n", $rows[$rid], 4);
    return mel_fold_pick_row($r[0], $r[1], MEL_FOLD_SID . $r[1], $r[3], $r[2]);
}

// The folder $id of the copy of the file (of any age, no request; the first of the id), null none: the screen of a folder
// "cat_fold:<id>" (view_folders.php), ENTER on its tile.
/**
 * @param string $id
 * @return MelFoldFolder|null
 */
function mel_fold_by_id($id)
{
    $c = mel_fold_copy();
    $groups = $c ? mel_fold_parse($c['body']) : null;
    foreach ($groups ? $groups : array() as $grp)
    {
        foreach ($grp['items'] as $it)
        {
            if ($it['kind'] === 'folder' && $it['id'] === $id)
                return $it;
        }
    }
    return null;
}

// The group $id of the copy of the file (of any age, no request; the first of the id), null none: the grid of a group
// "cat_fgrp:<id>", its tile "Show all" (view_folders.php).
/**
 * @param string $id
 * @return MelFoldGroup|null
 */
function mel_fold_group_by_id($id)
{
    $c = mel_fold_copy();
    $groups = $c ? mel_fold_parse($c['body']) : null;
    foreach ($groups ? $groups : array() as $grp)
    {
        if ($grp['id'] === $id)
            return $grp;
    }
    return null;
}

// The franchise of blob $blob of the copy of the file (of any age, no request; the first of the blob: of a group or of a
// row of franchises of a folder), null none: the info panel of its tile "fr:<rid>" (view_folders.php).
/**
 * @param string $blob
 * @return MelFoldFr|null
 */
function mel_fold_fr_by_blob($blob)
{
    $c = mel_fold_copy();
    $groups = $c ? mel_fold_parse($c['body']) : null;
    foreach ($groups ? $groups : array() as $grp)
    {
        foreach ($grp['items'] as $it)
        {
            $frs = $it['kind'] === 'fr' ? array($it) : array();
            foreach ($it['kind'] === 'folder' ? $it['rows'] : array() as $r)
                $frs = array_merge($frs, $r['kind'] === 'fr' ? $r['fr'] : array());
            foreach ($frs as $fr)
            {
                if ($fr['blob'] === $blob)
                    return $fr;
            }
        }
    }
    return null;
}

// The rows of the folders and the franchises of the copy of the file in the language $lang by rid, each "<type>\n<blob>\n
// <fold>\n<name>" (mel_fold_pick_row of it; a string, not the row: ~60 KB in memory of 64 bits): the copy parsed once
// (82 KB, 254 rows, ~7 ms on a Mac) while its mtime, size and the language are the same, not at each rid not in memory.
/**
 * @param string $lang
 * @return array<string, string>
 */
function mel_fold_rids($lang)
{
    static $memo = array('key' => '', 'rows' => array());
    $f = mel_fold_path();
    clearstatcache();
    $key = $f !== '' && is_file($f) ? filemtime($f) . ' ' . filesize($f) . " $lang" : '';
    if ($key === $memo['key'])
        return $memo['rows'];
    $c = mel_fold_copy();
    $groups = $c ? mel_fold_parse($c['body']) : null;
    $out = array();
    foreach ($groups ? $groups : array() as $grp)
    {
        foreach ($grp['items'] as $it)
        {
            $rows = $it['kind'] === 'folder' ? mel_fold_cat_rows($it, $lang) : array(mel_fold_fr_cat_row($it, $lang));
            foreach ($rows as $row)
            {
                $rid = $row ? mel_catv_rid($row) : '';
                if ($row && isset($row['fold']) && !isset($out[$rid]))
                    $out[$rid] = "{$row['type']}\n{$row['genre']}\n{$row['fold']}\n{$row['name']}";
            }
        }
    }
    $memo = array('key' => $key, 'rows' => $out);
    return $out;
}

// The screen $id opened with the rows of rids $rids: of a folder (its id; the rids of mel_fold_cat_rows) or of a franchise
// not of a folder (MEL_FOLD_FR and its blob, out of the grammar of the id of a folder; its one rid), the last of
// MelFold::$open; those before the last MEL_FOLD_SCREENS go. Then every listing of a row of a folder in MelCat::$lists
// (mel_catv_is_fold_rid) of none of these screens goes, with the marks of its "Show all" (mel_catv_list_drop) and its
// tiles kept for the screen (MelCat::$on_screen): of a screen gone, restored of its copy (Back, mel_catv_list_restore),
// of a franchise; not the row with a genre in memory (MelFold::$genre). Back in such a screen, its rows come again of the
// copies of their first pages (mel_catv_open, mel_catv_list_restore by mel_catv_row_by_rid).
/**
 * @param string $id
 * @param list<string> $rids
 * @return void
 */
function mel_fold_opened($id, $rids)
{
    unset(MelFold::$open[$id]);
    MelFold::$open[$id] = $rids;
    // Not array_shift: an id of digits only is a key of int, it would renumber it.
    while (count(MelFold::$open) > MEL_FOLD_SCREENS)
    {
        reset(MelFold::$open);
        unset(MelFold::$open[key(MelFold::$open)]);
    }
    $keep = MelFold::$genre ? array(mel_catv_rid(MelFold::$genre) => true) : array();
    foreach (MelFold::$open as $list)
        $keep += array_fill_keys($list, true);
    foreach (array_keys(MelCat::$lists + MelCat::$all_failed + MelCat::$all_stubs + MelCat::$on_screen) as $rid)
    {
        if (!isset($keep[$rid]) && mel_catv_is_fold_rid(strval($rid)))
        {
            mel_catv_list_drop(strval($rid));
            mel_catv_on_screen_drop(strval($rid));
        }
    }
}

// --- The blob with a genre.

// The start of blob $blob of a row of a folder by the contract («Грамматика blob»): the kind (of mel_pick_types; none
// may be), then g, then x; the rest past them is not parsed (a new field of the server needs no change here). -> f: the
// fields (by "."), at: the place of g (of a new one: past the kind), has: g there, g and x: their ids. null: a franchise
// (f…: by itself only), g or x not of digits by "-".
/**
 * @param string $blob
 * @return array{f: list<string>, at: int, has: bool, g: list<int>, x: list<int>}|null
 */
function mel_fold_blob_head($blob)
{
    if ($blob === '' || $blob[0] === 'f')
        return null;
    $f = explode('.', $blob);
    $at = 0;
    foreach (mel_pick_types() as $t)
        $at = $t['kind'] === $f[0] ? 1 : $at;
    $ids = array('g' => array(), 'x' => array());
    $i = $at;
    foreach (array('g', 'x') as $k)
    {
        if (!isset($f[$i]) || substr($f[$i], 0, 1) !== $k)
            continue;
        if (!preg_match('/^' . $k . '[0-9]+(?:-[0-9]+)*$/D', $f[$i]))
            return null;
        $ids[$k] = array_map('intval', explode('-', substr($f[$i], 1)));
        $i++;
    }
    return array('f' => $f, 'at' => $at, 'has' => $ids['g'] !== array(), 'g' => $ids['g'], 'x' => $ids['x']);
}

// Blob $blob of a row of a folder of the type of the address $type (movie, series) with genre $gid: g in its place (past
// the kind), of a g there the id added (by number up, once each); the rest as it was. null: no such genre (not of
// mel_pick_genres of the type, in g or x of the row already: an empty row), a franchise, a start not of the contract
// (mel_fold_blob_head), not a blob of mel_pick_row (longer).
/**
 * @param string $type
 * @param string $blob
 * @param int $gid
 * @return string|null
 */
function mel_fold_genre_blob($type, $blob, $gid)
{
    $h = mel_fold_blob_head($blob);
    if (!$h || !in_array($gid, mel_pick_genres($type), true) || in_array($gid, $h['g'], true) ||
        in_array($gid, $h['x'], true))
        return null;
    $g = array_merge($h['g'], array($gid));
    sort($g, SORT_NUMERIC);
    $f = $h['f'];
    array_splice($f, $h['at'], $h['has'] ? 1 : 0, array('g' . implode('-', $g)));
    $out = implode('.', $f);
    return mel_pick_row($type, $out) ? $out : null;
}

// The genres to choose for a row of a folder of blob $blob of the type of the address $type, in the order of the table
// of the pick (mel_pick_genres): those mel_fold_genre_blob takes. None of a franchise.
/**
 * @param string $type
 * @param string $blob
 * @return list<int>
 */
function mel_fold_genres($type, $blob)
{
    $out = array();
    foreach (mel_fold_blob_head($blob) ? mel_pick_genres($type) : array() as $gid)
    {
        if (mel_fold_genre_blob($type, $blob, $gid) !== null)
            $out[] = $gid;
    }
    return $out;
}

// Row $row takes a genre (mel_fold_genre_row, «Жанр ›» of POP UP): a row of a pick of a folder (mel_fold_cat_row); not a
// franchise, a row not of a folder, a row with a genre already (MEL_FOLD_GSID: its genre would put the row it came of out
// of memory - Back "outdated" - and name it "… · Комедия · Боевик").
/**
 * @param MelCatRow $row
 * @return bool
 */
function mel_fold_genre_ok($row)
{
    return isset($row['fold']) && $row['fold'] !== MEL_FOLD_FR && !(isset($row['sid']) &&
        strpos($row['sid'], MEL_FOLD_GSID) === 0);
}

// The row with genre $gid of row $row of a folder (mel_fold_genre_ok; none of another),
// named "<the row> · <the genre>" (pick_g_<id> in the language $lang), of the same folder; sid MEL_FOLD_GSID: not the
// listing of a row of a folder of the same blob. It is the one in memory (MelFold::$genre): the listing of the one before
// goes out of MelCat::$lists, as that of a pick (mel_pick_load). null: no such genre (mel_fold_genre_blob).
/**
 * @param MelCatRow $row
 * @param int $gid
 * @param string $lang
 * @return MelCatRow|null
 */
function mel_fold_genre_row($row, $gid, $lang)
{
    // isset for PHPStan: fold of MelCatRow is optional, it does not see mel_fold_genre_ok check it.
    if (!isset($row['fold']) || !mel_fold_genre_ok($row))
        return null;
    $blob = mel_fold_genre_blob($row['type'], $row['genre'], $gid);
    $new = $blob !== null ? mel_fold_pick_row($row['type'], $blob, MEL_FOLD_GSID . $blob,
        $row['name'] . ' · ' . mel_tr($lang, "pick_g_$gid"), $row['fold']) : null;
    if (!$new)
        return null;
    $rid = mel_catv_rid($new);
    $old = MelFold::$genre ? mel_catv_rid(MelFold::$genre) : '';
    if ($old !== '' && $old !== $rid)
        mel_catv_list_drop($old);
    MelFold::$genre = $new;
    return $new;
}
