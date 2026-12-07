<?php
// The row "На TorrServer" of the catalog on a main screen (its data: the copy of ts_row.php, no request here): its tiles
// in the order of the copy, "tors:<hash>" as the lines of the section (view_ts.php: ENTER and POP UP take them as
// theirs). A torrent known by the history of Melange (mel_tsr_mid) is the tile of its movie (mel_cp_tile: its poster,
// its rating, the badges of the disk and the history) and its panel is that of the catalog with the line of TorrServer
// (the icon L2 and mel_tsr_line_text) the last line of its block C1, over the line of the history, the description a
// line shorter (owner 26.11.2026, (в) of the designer, decision 11); another one is its poster (none - the plate 2E),
// its panel 2C over the picture of TorrServer (B4 of the designer, owner 26.11.2026). ENTER on the title of the row: the
// section. Needs ts_row.php, ts_list.php (mel_tsl_poster), view_ts.php, view_catalog.php, continue.php, progress.php,
// kit.php, main.php. PHP 5.3.6, firmware API only.

// The pictures of the panel of a tile not known (the N of tsr<N> goes up when one changes: the shell keeps a picture by
// its URL; made by experiments/ts-row-placeholder of the kitchen): cat_logo on - the whole screen, our mask in it; off -
// vod_r on the right, under our mask.
define('MEL_TSR_CARD', 'plugin_file://img/tsr1_card.jpg');
define('MEL_TSR_BG', 'plugin_file://img/tsr1_bg.jpg');
// The icon of the line of TorrServer of the panel of a known tile (L2 of the designer, 26 px: MelKit::facts, foot_icon).
define('MEL_TSR_LINE_ICON', 'plugin_file://img/tsr2_line.png');

// The row of tab $tab ('movie', 'series') of main screen $from in language $lang: its title (tsl_title), its tiles of the
// copy (MEL_TSR_MAX at most), no "Show all" tile, no flag; ENTER on its title - the section over $from (mel_tsl_open_act).
// None: «Без торрентов» or no copy (an empty list, no answer ever, 401); the caller builds it for its slot alone (shown
// on the tab, mel_tsr_on). One map of the movies by the history for all of it (mel_tsr_mids): the one source of a known
// tile, its panel too (mel_catv_info, on "TV" as well: no tile of it in tv_tiles.json). $miss: those of a record with no
// meta (array(type, IMDb, TMDB), in their order: the lazy meta, MelCpm::$ts).
/**
 * @param string $tab
 * @param string $lang
 * @param string $from
 * @param list<array{string, string, string}>|null $miss
 * @param-out list<array{string, string, string}> $miss
 * @return list<array<string, mixed>>
 */
function mel_tsr_row_defs($tab, $lang, $from, &$miss = null)
{
    $known = 0;
    $miss = array();
    $items = array();
    // Its slot is shown (the caller): «Без торрентов» alone hides it here.
    $copy = mel_tsr_shown_tiles();
    $mids = $copy ? mel_tsr_mids() : array();
    $map = null;
    mel_lib_tile_start();
    foreach ($copy as $hash => $c)
    {
        $hash = strval($hash);
        $mid = isset($mids[$hash]) ? $mids[$hash] : '';
        if ($mid !== '' && $map === null)
            $map = mel_cp_tile_map();
        $t = $mid !== '' ? mel_cp_tile($mid, $map, $rec) : null;
        if (!$t)
        {
            $items[] = mel_tsr_item($c['e']);
            continue;
        }
        if ($rec && ($t['imdb_id'] !== '' || $t['_tmdbId'] !== ''))
            $miss[] = array($t['type'], $t['imdb_id'], $t['_tmdbId']);
        $items[] = mel_catv_title_item(MEL_TSL_RID, $t, $hash, $mid);
        $known++;
    }
    if (!$items)
        return array();
    $name = mel_tr($lang, 'tsl_title');
    $row = array('key' => MEL_TSL_RID, 'type' => $tab !== '' ? $tab : 'movie', 'id' => MEL_TSL_RID, 'name' => $name,
        'genre' => '', 'home' => false, 'group' => '');
    $defs = mel_catv_row_defs(mel_catv_list(mel_cat_row_state($row), array(), false), $lang, $items, 0, MEL_TSL_RID);
    $defs[1][PluginRow::show_all_action] = mel_tsl_open_act($from);
    mel_log(sprintf('ts row: %s: %d tiles, %d known, %d with no meta', $tab, count($items), $known, count($miss)));
    return $defs;
}

// The tile of entry $e not known: its title, its poster (mel_tsl_poster); none - on r25 the plate with the title (2E),
// on r24 the picture of none of the shell (stickers there not seen).
/**
 * @param MelTsEntry $e
 * @return array<string, mixed>
 */
function mel_tsr_item($e)
{
    $poster = mel_tsl_poster($e);
    $item = mel_catv_item(mel_catv_tile_id(MEL_TSL_RID . ':' . $e['hash']), $e['title'], $poster);
    if ($poster === '' && mel_catv_loading_flag())
        $item[PluginRegularItem::stickers] = mel_tsr_plate($e['title']);
    return $item;
}

// The stickers of the plate 2E over the whole tile (MEL_PG_W x MEL_PG_H, the shell scales them in focus): the colour of
// the tiles with no picture (MEL_K_C_NO_PHOTO), the icon of the section of 40 px in the top left corner, $text in lines
// of MEL_CATV_RATE_PX (the size of the stickers of the template) 33 apart under it from the left, 6 at most, measured by
// the kit (MelKit::wrap: broken after spaces and separators, names of files too). The shell puts a text at the left of
// its r and a pixel over its middle (mel_catv_rate_stickers).
/**
 * @param string $text
 * @return list<array<string, mixed>>
 */
function mel_tsr_plate($text)
{
    // The glyph is 3/4 of the picture: r of 54 is a glyph of 40 at 14.
    $out = array(array(PluginRegularSticker::r => mel_pg_r(0, 0, MEL_PG_W, MEL_PG_H), PluginRegularSticker::color => MEL_K_C_NO_PHOTO),
        array(PluginRegularSticker::r => mel_pg_r(7, 7, 54, 54), PluginRegularSticker::icon_url => MEL_TSL_ICON));
    foreach (MelKit::wrap($text, MEL_CATV_RATE_PX, MEL_K_FACE_REGULAR, MEL_PG_W - 28, 6) as $j => $l)
        $out[] = array(PluginRegularSticker::r => mel_pg_r(14, 63 + 33 * $j, MEL_PG_W - 14, 33), PluginRegularSticker::text => $l);
    return $out;
}

// The panel of a tile not known, $tile of the copy (null: not in it - an empty panel, not the one of the tile before)
// in language $lang (2C, owner 23.11.2026) -> array(title, the rest of the name, the data of the block C1 of the panel,
// MelKit::facts) of mel_tsl_texts by the copy (no list read), as in the section: the title; the rest of the name (under
// the title, small); the line of facts «3 файла · 61.3 ГБ» (the video files from two) and under it «Добавлено
// 3 октября».
/**
 * @param MelTsrTile|null $tile
 * @param string $lang
 * @return array{string, string, array{facts?: list<string>, lines?: list<string>}}
 */
function mel_tsr_info($tile, $lang)
{
    if ($tile === null)
        return array('', '', array());
    $t = mel_tsl_texts($tile, $lang);
    return array($t['head'], $t['rest'], array('facts' => array($t['facts']), 'lines' => array($t['added'])));
}

// The text of the line of TorrServer of the panel of a known tile, $tile of the copy, in language $lang: «1 файл ·
// 61.3 ГБ · добавлено 3 октября»; the video files from one (nv; not known - none), the size, the day; none of them -
// left out. No name of the torrent, no "На TorrServer" - the title of the row under it (owner 26.11.2026).
/**
 * @param MelTsrTile $tile
 * @param string $lang
 * @return string
 */
function mel_tsr_line_text($tile, $lang)
{
    $parts = array();
    if ($tile['nv'] > 0)
        $parts[] = $tile['nv'] . ' ' . mel_gc_plural($lang, $tile['nv'], 'tsl_files');
    if ($tile['e']['size'] > 0)
        $parts[] = mel_size_str($tile['e']['size'], $lang);
    $parts[] = mel_tsl_added($tile['e'], $lang, 'tsl_added_lc');
    return implode(' · ', array_filter($parts, 'strlen'));
}

// The background of the panel of a tile not known (the shape of mel_catv_card) in the mode $on (cat_logo): the picture
// of TorrServer, one for all of them, local (no second step as the focus comes from a fanart). On: of the whole screen,
// the mask in it; off: of vod_r on the right under our mask, as any fanart there. nl_bg_url: card0.jpg (the shell takes
// it after a failed bg_url only when it is another address).
/**
 * @param bool $on
 * @return array{bg: string, nl: string|null, mask: string|null, logo: bool}
 */
function mel_tsr_card($on)
{
    return array('bg' => $on ? MEL_TSR_CARD : MEL_TSR_BG, 'nl' => MEL_CATV_IMG . 'card0.jpg',
        'mask' => $on ? null : MEL_CATV_IMG . 'mask.png', 'logo' => false);
}
