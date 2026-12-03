<?php
// The row "На диске" of the catalog: the titles of the media library of the Dune Melange can play (mel_lib_titles: those
// of the badge "on the disk", by the index and the config only, a share mounted or not), the freshest files first; a
// title the Dune knows no IMDb and no TMDB of (none of links.php) is not in it, one of no pair yet is (its pair asked
// at ENTER). A title of movie files and episodes is once, on the tab of the type of its pair. Its tiles "disk:<movie_id>";
// the tile of a title: of the meta of its pair (mel_cp_best_tile), else of the fields of folder_movies (mel_lib_shown,
// read only then) - those of a pair in $miss for the lazy meta.
// Needs library.php (mel_lib_titles, mel_lib_shown), links.php (mel_pg_links), continue.php (mel_cp_best_tile,
// mel_cp_tile_map, mel_cp_pair_type), catalog.php (mel_cat_tile), view_catalog.php (mel_catv_id_mode,
// MEL_CATV_ROW_TILES), main.php (MEL_DUNE_ID). PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of
// the repository.

// The rid of the row: its tiles are "disk:<movie_id>".
define('MEL_DISK_RID', 'disk');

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

// The titles of the row of tab $tab ('movie', 'series'; '' both) in its order (mel_lib_titles), none of a pair 'none';
// each of its type: a title of both types of the type of its pair (mel_cp_pair_type; no pair yet - a series).
/**
 * @param string $tab
 * @return list<MelLibEntry>
 */
function mel_disk_titles($tab)
{
    $links = mel_pg_links();
    $out = array();
    foreach (mel_lib_titles($tab) as $e)
    {
        if ($e['pair'] === 'none')
            continue;
        if ($e['type'] === '')
            $e['type'] = mel_cp_pair_type($e['pair'] === 'yes' ? $links[$e['mid']] : null, true);
        if ($tab === '' || $e['type'] === $tab)
            $out[] = $e;
    }
    return $out;
}

// The tile of the title $mid of type $type of the row: of its pair (links.php) the best tile of no request
// (mel_cp_best_tile: the meta kept, else a tile of a row in memory - $map, mel_cp_tile_map; null: one pass of them),
// else one of the fields of folder_movies ($show of mel_lib_shown; null: read now, the caller keeps them for the next
// tile) - id of the IMDb, else "tmdb:<TMDB>", else of no pair "dune:<movie_id>" (no ids: ENTER asks the pair), the
// poster icon_url, the rating rate_imdb; $rec: the tile is of those fields. null: not a tile (mel_cat_tile).
/**
 * @param string $mid
 * @param string $type
 * @param array<string, MelCatTile>|null $map
 * @param array<string, array{string, string, string, string}>|null $show
 * @param-out array<string, array{string, string, string, string}>|null $show
 * @param bool $rec
 * @param-out bool $rec
 * @return MelCatTile|null
 */
function mel_disk_tile($mid, $type, $map = null, &$show = null, &$rec = false)
{
    $rec = false;
    $links = mel_pg_links();
    $l = isset($links[$mid]) && !isset($links[$mid]['none']) && !isset($links[$mid]['fail']) ? $links[$mid] : array();
    $imdb = isset($l['imdb']) ? $l['imdb'] : '';
    $k = $type === 'series' ? 'tmdbtv' : 'tmdb';
    $tmdb = isset($l[$k]) ? $l[$k] : '';
    $t = $imdb !== '' || $tmdb !== '' ? mel_cp_best_tile($type, $imdb, $tmdb, $map) : null;
    if ($t)
        return $t;
    if ($show === null)
        $show = mel_lib_shown();
    $rec = true;
    $f = isset($show[$mid]) ? $show[$mid] : array('', '', '', '');
    return mel_cat_tile(array('id' => $imdb !== '' ? $imdb : ($tmdb !== '' ? "tmdb:$tmdb" : "dune:$mid"),
        'name' => $f[0] !== '' ? $f[0] : '-', 'type' => $type, 'imdb_id' => $imdb, '_tmdbId' => $tmdb, 'year' => $f[1],
        'poster' => $f[2], 'imdbRating' => $f[3]), $type);
}

// The tiles of the row of tab $tab ('' both), the first $max titles of mel_disk_titles, by "disk:<movie_id>" in its
// order; $miss: those of the fields of folder_movies with a pair, in their order (array(type, IMDb, TMDB): the lazy
// meta); $total: the titles of the row. folder_movies is read only for a tile with no meta.
/**
 * @param string $tab
 * @param int $max
 * @param list<array{string, string, string}>|null $miss
 * @param-out list<array{string, string, string}> $miss
 * @param int $total
 * @param-out int $total
 * @return array<string, MelCatTile>
 */
function mel_disk_tiles($tab, $max = MEL_CATV_ROW_TILES, &$miss = null, &$total = 0)
{
    $miss = array();
    $titles = mel_disk_titles($tab);
    $total = count($titles);
    $out = array();
    $map = null;
    $show = null;
    foreach ($titles as $e)
    {
        if (count($out) >= $max)
            break;
        if ($map === null && $e['pair'] === 'yes')
            $map = mel_cp_tile_map();
        $t = mel_disk_tile($e['mid'], $e['type'], $map, $show, $rec);
        if (!$t)
            continue;
        if ($rec && ($t['imdb_id'] !== '' || $t['_tmdbId'] !== ''))
            $miss[] = array($t['type'], $t['imdb_id'], $t['_tmdbId']);
        $out[MEL_DISK_RID . ':' . $e['mid']] = $t;
    }
    return $out;
}
