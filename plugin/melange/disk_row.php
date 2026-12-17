<?php
// The row "На диске" of the catalog: the titles of the media library of the Dune Melange can play (mel_lib_titles: those
// of the badge "on the disk", by the index and the config only, a share mounted or not), the freshest files first; a
// title the Dune knows no IMDb and no TMDB of (none of links.php) is not in it, one of no pair yet is (its pair asked
// at ENTER). A title of movie files and episodes is once, on the tab of the type of its pair. Its tiles "disk:<movie_id>";
// the tile of a title: of the meta of its pair (mel_cp_best_tile), else of the fields of folder_movies (mel_lib_shown) -
// those of a pair in $miss for the lazy meta; that tile is of the info panel and ENTER, the item of it (the poster, the
// name, the rating) of the fields of folder_movies whatever the meta (mel_disk_tiles: $shown; of the meta only the
// poster or the name the Dune has none of), so the meta got changes no item and no screen is built again for it, but
// for such a tile (MelDisk::$bare).
// On a main screen of the catalog (mel_disk_row_defs): MEL_CATV_ROW_TILES tiles, then "Show all" past them; no badge
// "on the disk" on them (the whole row is). ENTER: the own card by its movie_id (mel_disk_enter), POP UP that of a title
// (mel_catv_tile_menu: no "Скрыть"), the lazy meta of its tiles of a pair (MelCpm::$disk, cp_meta.php). "Show all" and
// ENTER on its title: «Коллекция» (view_coll.php), of a tab with its type picked (mel_disk_all_act); the tab "TV"
// (tv_tab.php) and the link of a row (mel_dl_row) have the row as the catalog.
// Needs library.php (mel_lib_titles, mel_lib_shown), links.php (mel_pg_links, mel_pg_link_now), continue.php
// (mel_cp_best_tile, mel_cp_tile_map, mel_cp_pair_type, mel_cp_badge), catalog.php (mel_cat_tile), view_catalog.php
// (mel_catv_id_mode, mel_catv_row_defs, MEL_CATV_ROW_TILES, mel_catv_is_down), card_meta.php (mel_cm_id), view_card.php (mel_oc_pair_enter),
// progress.php (mel_pg_tile_badge, mel_pg_index), cp_meta.php (mel_cpm_key), view_coll.php (mel_cv_open), parse.php
// (mel_one_line), catalog_card.php (mel_card_open), main.php (MEL_DUNE_ID, mel_input). PHP 5.3.6, firmware API only.
// Types in the PHPDoc: phpstan-types.neon of the repository.

// The rid of the row: its tiles are "disk:<movie_id>".
define('MEL_DISK_RID', 'disk');
// The tile "Show all" of the row, "disk_all[:movie|:series]".
define('MEL_DISK_ALL', 'disk_all');

class MelDisk
{
    // mel_cpm_key => true: a title of no meta whose item has no poster or no name of folder_movies (mel_disk_tiles, as
    // of the tiles it built last): its meta got changes its item (mel_disk_bare).
    /** @var array<string, bool> */
    public static $bare = array();
}

// The movie_id of an id of a tile of the row ("disk:<movie_id>", with the mode of the screen or without), '' for another.
/**
 * @param string $id
 * @return string
 */
function mel_disk_mid_of($id)
{
    list(, $id) = mel_catv_id_mode($id);
    $p = MEL_DISK_RID . ':';
    $mid = strncmp($id, $p, strlen($p)) === 0 ? strval(substr($id, strlen($p))) : '';
    return preg_match('/^' . MEL_DUNE_ID . '$/D', $mid) ? $mid : '';
}

// The pair of the title $mid (links.php), null for none: none yet (not asked, a failed request) or none for good.
/**
 * @param string $mid
 * @return MelPgLink|null
 */
function mel_disk_pair($mid)
{
    $links = mel_pg_links();
    return isset($links[$mid]) && !isset($links[$mid]['none']) && !isset($links[$mid]['fail']) ? $links[$mid] : null;
}

// The type in the row of the title $mid of type $t of MelLib::$play: of its pair first, as a card of the row "Continue"
// (mel_cp_pair_type: its type, a TMDB of a series alone), else its own; of both ('') with no type by the pair a series.
/**
 * @param string $mid
 * @param string $t
 * @return string
 */
function mel_disk_type($mid, $t)
{
    return mel_cp_pair_type(mel_disk_pair($mid), $t !== 'movie');
}

// The titles of the row of tab $tab ('movie', 'series'; '' both) in its order (mel_lib_titles), none of a pair 'none';
// each of its type (mel_disk_type: of its pair first, so of any type of the index).
/**
 * @param string $tab
 * @return list<MelLibEntry>
 */
function mel_disk_titles($tab)
{
    $out = array();
    foreach (mel_lib_titles() as $e)
    {
        if ($e['pair'] === 'none')
            continue;
        $e['type'] = mel_disk_type($e['mid'], $e['type']);
        if ($tab === '' || $e['type'] === $tab)
            $out[] = $e;
    }
    return $out;
}

// The ids of the title $mid of type $type of the row by its pair (links.php): array(type, IMDb, TMDB - of a series its
// TMDB of series; '' none); no pair (none yet, none for good) - no ids. A series with a TMDB in the pair: no IMDb - its
// tile, the lazy meta (asked, kept and found by the key of mel_cpm_key) and the tile of a row in memory by that TMDB
// alone, as the own card of the row (mel_oc_pair_enter: an IMDb parts of an anthology share gives the meta of another).
/**
 * @param string $mid
 * @param string $type
 * @return array{string, string, string}
 */
function mel_disk_ids($mid, $type)
{
    $l = mel_disk_pair($mid);
    $k = $type === 'series' ? 'tmdbtv' : 'tmdb';
    $tmdb = isset($l[$k]) ? $l[$k] : '';
    return array($type, isset($l['imdb']) && ($type !== 'series' || $tmdb === '') ? $l['imdb'] : '', $tmdb);
}

// The ids (mel_disk_ids) of the first MEL_CATV_ROW_TILES titles of the row of type $type of a pair, in its order: the
// meta of a build of a main screen (mel_cpm_build_titles) and the titles kept in the file of the meta (mel_cpm_kept).
/**
 * @param string $type
 * @return list<array{string, string, string}>
 */
function mel_disk_row_ids($type)
{
    $out = array();
    foreach (array_slice(mel_disk_titles($type), 0, MEL_CATV_ROW_TILES) as $e)
    {
        if ($e['pair'] === 'yes')
            $out[] = mel_disk_ids($e['mid'], $e['type']);
    }
    return $out;
}

// The tile of the title $mid of type $type of the row: of its pair (links.php) the best tile of no request
// (mel_cp_best_tile: the meta kept, else a tile of a row in memory - $map, mel_cp_tile_map; null: one pass of them),
// else one of the fields of folder_movies (mel_disk_lib_tile, $bare as it gives it); $rec: the tile
// is of those fields. null: not a tile (mel_cat_tile).
/**
 * @param string $mid
 * @param string $type
 * @param array<string, MelCatTile>|null $map
 * @param bool $rec
 * @param-out bool $rec
 * @param bool $bare
 * @param-out bool $bare
 * @return MelCatTile|null
 */
function mel_disk_tile($mid, $type, $map = null, &$rec = false, &$bare = false)
{
    $rec = false;
    $bare = false;
    list(, $imdb, $tmdb) = mel_disk_ids($mid, $type);
    $t = $imdb !== '' || $tmdb !== '' ? mel_cp_best_tile($type, $imdb, $tmdb, $map) : null;
    if ($t)
        return $t;
    $rec = true;
    return mel_disk_lib_tile($mid, $type, null, $bare);
}

// The tile of the title $mid of type $type of the row of the fields of folder_movies (mel_lib_shown: read at the first
// build, again only when its files changed) - id of the IMDb of its pair, else "tmdb:<TMDB>", else of no pair
// "dune:<movie_id>" (no ids: ENTER asks the pair), the name title, the poster icon_url (http(s) or mel_lib_pic), the
// rating rate_imdb; no poster, no name (no record of it, a file not read, an empty title): those of tile $m (the meta),
// else none and "-". $bare: no poster or no name of those fields. null: not a tile (mel_cat_tile).
/**
 * @param string $mid
 * @param string $type
 * @param MelCatTile|null $m
 * @param bool $bare
 * @param-out bool $bare
 * @return MelCatTile|null
 */
function mel_disk_lib_tile($mid, $type, $m = null, &$bare = false)
{
    list(, $imdb, $tmdb) = mel_disk_ids($mid, $type);
    $show = mel_lib_shown();
    $f = isset($show[$mid]) ? $show[$mid] : array('title' => '', 'years' => '', 'poster' => '', 'rate' => '');
    $named = mel_one_line($f['title']) !== '';
    $t = mel_cat_tile(array('id' => $imdb !== '' ? $imdb : ($tmdb !== '' ? "tmdb:$tmdb" : "dune:$mid"),
        'name' => $named ? $f['title'] : '-', 'type' => $type, 'imdb_id' => $imdb, '_tmdbId' => $tmdb,
        'year' => $f['years'], 'poster' => $f['poster'], 'imdbRating' => $f['rate']), $type);
    if ($t && mel_lib_pic($f['poster']) !== '')
        $t['poster'] = $f['poster'];
    $bare = $t && (!$named || $t['poster'] === '');
    if ($t && $m && !$named)
        $t['name'] = $m['name'];
    if ($t && $m && $t['poster'] === '')
        $t['poster'] = $m['poster'];
    return $t;
}

// The tiles of the row of tab $tab ('' both), the first $max titles of mel_disk_titles, by "disk:<movie_id>" in its
// order; $miss: those of the fields of folder_movies with a pair, in their order (array(type, IMDb, TMDB): the lazy
// meta); $total: the titles of the row. $shown: by the same ids the tiles of their items, of the fields of folder_movies
// whatever the meta (mel_disk_lib_tile: the poster and the name of the meta when the Dune has none): a tick of the meta
// changes no item (no screen built again, no poster changed) but of a tile of no meta with none of them (MelDisk::$bare,
// of the tiles here), the meta is of the panel and ENTER (mel_disk_tile_of) and of the tiles returned.
/**
 * @param string $tab
 * @param int $max
 * @param list<array{string, string, string}>|null $miss
 * @param-out list<array{string, string, string}> $miss
 * @param int $total
 * @param-out int $total
 * @param array<string, MelCatTile>|null $shown
 * @param-out array<string, MelCatTile> $shown
 * @return array<string, MelCatTile>
 */
function mel_disk_tiles($tab, $max = MEL_CATV_ROW_TILES, &$miss = null, &$total = 0, &$shown = null)
{
    $miss = array();
    $shown = array();
    $titles = mel_disk_titles($tab);
    $total = count($titles);
    $out = array();
    $map = null;
    foreach ($titles as $e)
    {
        if (count($out) >= $max)
            break;
        if ($map === null && $e['pair'] === 'yes')
            $map = mel_cp_tile_map();
        $t = mel_disk_tile($e['mid'], $e['type'], $map, $rec, $bare);
        if (!$t)
            continue;
        if ($rec && ($t['imdb_id'] !== '' || $t['_tmdbId'] !== ''))
        {
            $miss[] = array($t['type'], $t['imdb_id'], $t['_tmdbId']);
            $key = mel_cpm_key($t['type'], $t['imdb_id'], $t['_tmdbId']);
            if ($bare)
                MelDisk::$bare[$key] = true;
            else
                unset(MelDisk::$bare[$key]);
        }
        $id = MEL_DISK_RID . ':' . $e['mid'];
        $out[$id] = $t;
        $s = $rec ? $t : mel_disk_lib_tile($e['mid'], $e['type'], $t);
        $shown[$id] = $s ? $s : $t;
    }
    return $out;
}

// The cells of the row of tab $tab ('' both), the first $max titles, by "disk:<movie_id>" in its order: the item
// (mel_disk_item of its tile of the fields of folder_movies, $shown of mel_disk_tiles) and its tile (of the meta first:
// the panel, the tiles of the tab "TV"; $miss, $total as mel_disk_tiles gives them). Of the row of a main screen.
/**
 * @param string $tab
 * @param int $max
 * @param list<array{string, string, string}>|null $miss
 * @param-out list<array{string, string, string}> $miss
 * @param int $total
 * @param-out int $total
 * @return array<string, array{item: array<string, mixed>, tile: MelCatTile}>
 */
function mel_disk_tile_items($tab, $max, &$miss = null, &$total = 0)
{
    $out = array();
    foreach (mel_disk_tiles($tab, $max, $miss, $total, $shown) as $id => $t)
        $out[$id] = array('item' => mel_disk_item(mel_disk_mid_of($id), $shown[$id]), 'tile' => $t);
    return $out;
}

// The tile of the title $mid of the row now (mel_catv_tile: ENTER, POP UP, the info panel), of its type in the row
// (mel_disk_type) as mel_disk_tile gives it; null: not a title of the row (not in MelLib::$play, a pair none).
/**
 * @param string $mid
 * @return MelCatTile|null
 */
function mel_disk_tile_of($mid)
{
    mel_lib_tile_start();
    $links = mel_pg_links();
    if (!isset(MelLib::$play[$mid]) || isset($links[$mid]['none']))
        return null;
    return mel_disk_tile($mid, mel_disk_type($mid, MelLib::$play[$mid]));
}

// The Dune knows no IMDb and no TMDB of title $mid: a pair none, or a pair of no id of its type (mel_cm_id of its tile
// of the row '': a movie of the library made by hand, owner 12.12.2026). No pair yet: not known, false. No request.
// Of the row, the tab "TV" and «Коллекция» alike: ENTER the card of the Dune (mel_disk_enter), POP UP no item of an id.
/**
 * @param string $mid
 * @return bool
 */
function mel_disk_no_ids($mid)
{
    $links = mel_pg_links();
    if (isset($links[$mid]['none']))
        return true;
    $t = mel_disk_pair($mid) ? mel_disk_tile_of($mid) : null;
    return $t !== null && mel_cm_id($t) === '';
}

// The badges of the history of tile $t of the title $mid of the row: of its card of the Dune $mid when the history has
// it (mel_cp_badge) - the card "Отметить просмотренным" marks (mel_cp_mark: by mel_catv_card_mid), so the badge and the
// mark are of one card; else of the first card of its pair in the history (mel_pg_tile_badge). null: none.
/**
 * @param string $mid
 * @param MelCatTile $t
 * @return MelPgBadge|null
 */
function mel_disk_badge($mid, $t)
{
    $idx = mel_pg_index();
    return isset($idx[$mid]) ? mel_cp_badge($mid, $t['type']) : mel_pg_tile_badge($t);
}

// The item of tile $t of the title $mid of the row ("disk:<movie_id>"): its name and poster, the rating, the badges of
// the history (mel_disk_badge); no badge "on the disk" (the whole row is).
/**
 * @param string $mid
 * @param MelCatTile $t
 * @return array<string, mixed>
 */
function mel_disk_item($mid, $t)
{
    $item = mel_catv_item(mel_catv_tile_id(MEL_DISK_RID . ':' . $mid), $t['name'], mel_catv_poster($t));
    $stickers = mel_catv_title_stickers($t, '', mel_disk_badge($mid, $t), false);
    if ($stickers)
        $item[PluginRegularItem::stickers] = $stickers;
    return $item;
}

// The type of the tile "Show all" $id of the row (MEL_DISK_ALL[:<tab>], of any mode): 'movie', 'series', '' of a screen
// of both; null for another tile.
/**
 * @param string $id
 * @return string|null
 */
function mel_disk_all_type($id)
{
    list(, $id) = mel_catv_id_mode($id);
    return preg_match('/^' . MEL_DISK_ALL . '(?::(movie|series))?$/D', $id, $m) ? (isset($m[1]) ? $m[1] : '') : null;
}

// "Show all" $id of the row (its tile, ENTER on its title: mel_disk_all_type) on screen $from: «Коллекция» (mel_cv_open),
// of a tab with its type picked; null for another tile.
/**
 * @param string $id
 * @param string $from
 * @return MelAction|null
 */
function mel_disk_all_act($id, $from)
{
    $type = mel_disk_all_type($id);
    return $type !== null ? mel_cv_open($from, $type) : null;
}

// The row of tab $tab ('movie', 'series'; '' both) for a screen of rows: its title and its first MEL_CATV_ROW_TILES
// tiles (mel_disk_tile_items), past them the tile "Show all" (MEL_DISK_ALL); ENTER on its title the same (cat_all,
// mel_disk_all_act); none when it is empty (no library, none Melange plays). $tiles: its
// tiles by "disk:<movie_id>"; $miss: those of the fields of folder_movies with a pair, in its order (the lazy meta of a
// main screen, MelCpm::$disk). A line of the log: no title, no path.
/**
 * @param string $tab
 * @param string $lang
 * @param array<string, MelCatTile>|null $tiles
 * @param-out array<string, MelCatTile> $tiles
 * @param list<array{string, string, string}>|null $miss
 * @param-out list<array{string, string, string}> $miss
 * @return list<array<string, mixed>>
 */
function mel_disk_row_defs($tab, $lang, &$tiles = null, &$miss = null)
{
    // The index looked at first: the reads after it are of folder_movies alone (MEL_LIB_TILE_S): read at the first build
    // (the items of its tiles), then of memory till its files change.
    mel_lib_tile_start();
    $reads = MelLib::$reads;
    $tiles = array();
    $items = array();
    $bare = 0;
    foreach (mel_disk_tile_items($tab, MEL_CATV_ROW_TILES, $miss, $total) as $id => $c)
    {
        $tiles[$id] = $c['tile'];
        $items[] = $c['item'];
        $bare += $c['tile']['imdb_id'] === '' && $c['tile']['_tmdbId'] === '' ? 1 : 0;
    }
    if (!$tiles)
        return array();
    $of = $tab !== '' ? ":$tab" : '';
    if ($total > MEL_CATV_ROW_TILES)
        $items[] = mel_catv_item(mel_catv_tile_id(MEL_DISK_ALL . $of), mel_tr($lang, 'cat_more'), MEL_CATV_ICONS . 'more.png');
    $name = mel_tr($lang, 'disk_row');
    $row = array('key' => MEL_DISK_RID, 'type' => $tab !== '' ? $tab : 'movie', 'id' => MEL_DISK_RID, 'name' => $name,
        'genre' => '', 'home' => false, 'group' => '');
    $defs = mel_catv_row_defs(mel_catv_list(mel_cat_row_state($row), array(), false), $lang, $items, 0, MEL_DISK_RID);
    $defs[1][PluginRow::show_all_action] = mel_input('cat_all', array('cat_more' => MEL_DISK_ALL . $of));
    mel_log(sprintf('disk row: %s: %d of %d tiles, %d with no meta, %d with no pair, folder_movies %s',
        $tab !== '' ? $tab : 'all', count($tiles), $total, count($miss) + $bare, $bare, MelLib::$reads > $reads ? 'read' : 'in memory'));
    return $defs;
}

// The state of the row for the timer of the tab "TV" (mel_tv_timer_state): of its titles of both types
// (mel_disk_titles: the index, their dates, their pairs) - another when the library is indexed anew or a title of it
// got a pair; '' with no title (no library, none Melange plays). md5 of the whole list, not MelLib::$sig: that one is a
// stat of the files of the index alone (no pair in it) and another at each index anew, a title of no change to the row
// too, while the state is kept in tv_timer_state over a restart of php_server and the files of "TV" built again at each
// change of it.
/**
 * @return string
 */
function mel_disk_sig()
{
    $titles = mel_disk_titles('');
    return $titles ? md5(serialize($titles)) : '';
}

// The tiles of the row of tab $tab ('' both) of a pair with no meta, as mel_disk_row_defs gives them ($miss of
// mel_disk_tiles, in its order): MelCpm::$disk again after a tick of the main screen paired titles (mel_pg_tick).
/**
 * @param string $tab
 * @return list<array{string, string, string}>
 */
function mel_disk_row_miss($tab)
{
    mel_disk_tiles($tab, MEL_CATV_ROW_TILES, $miss);
    return $miss;
}

// The titles of $titles (array(type, IMDb, TMDB), of tiles of the row with no meta) whose item has no poster or no name
// of folder_movies (MelDisk::$bare): their meta got changes their items, their screens to build again.
/**
 * @param list<array{string, string, string}> $titles
 * @return list<array{string, string, string}>
 */
function mel_disk_bare($titles)
{
    $out = array();
    foreach ($titles as $m)
    {
        if (isset(MelDisk::$bare[mel_cpm_key($m[0], $m[1], $m[2])]))
            $out[] = $m;
    }
    return $out;
}

// ENTER on the tile of title $mid of the row (of «Коллекция» too): the own card with its card of the Dune $mid
// (mel_oc_pair_enter: a series that of the TMDB of its pair, else the card of the Dune; "С диска" of it at once). Gone from the library (not in MelLib::$play: a tile of an old screen) - the
// screen is old, first: no request, not the card of the Dune of a movie_id gone. No pair yet: the card of the shell,
// else one request of it now (mel_pg_link_now, kept for good); failed - the message cp_err_link; the Dune knows no IMDb
// and no TMDB of it (mel_disk_no_ids: a pair none, of no id of its type; of before or of that request) - the card of
// the Dune (mel_card_open), owner 12.12.2026.
/**
 * @param string $mid
 * @param string $lang
 * @return MelAction
 */
function mel_disk_enter($mid, $lang)
{
    mel_lib_tile_start();
    if (!isset(MelLib::$play[$mid]))
    {
        mel_log('disk row: ENTER: not a title of the library');
        return mel_error('cat_outdated');
    }
    $links = mel_pg_links();
    $l = isset($links[$mid]) ? $links[$mid] : null;
    if (!$l || isset($l['fail']))
    {
        $r = mel_pg_link_now($mid, MEL_PG_LINK_S);
        mel_log("disk row: ENTER: the pair asked: {$r['st']}");
        if ($r['st'] === 'fail')
            return mel_error('cp_err_link');
    }
    if (mel_disk_no_ids($mid))
    {
        mel_log('disk row: ENTER: the card of the Dune (no IMDb, no TMDB)');
        return mel_card_open($mid);
    }
    $t = mel_disk_tile_of($mid);
    if (!$t)
    {
        mel_log('disk row: ENTER: not a title of the row');
        return mel_error('cat_outdated');
    }
    return mel_oc_pair_enter($t, $lang, $mid);
}
