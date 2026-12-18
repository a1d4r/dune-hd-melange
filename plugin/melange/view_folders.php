<?php
// The screens of the tab "Подборки" of the catalog: the tab MEL_CATV_FOLDERS (the strip, its third part tab_folders,
// then the rows of the groups of the file of the folders in its order: the folders as tiles 16:9 "fold:<id>", the
// franchises as posters "fr:<rid>", "Show all" "fgrp:<id>" last), a folder MEL_CATV_FOLD<id> over it (its rows in the
// order of the file: of a pick as the rows of the catalog, of franchises as posters), the grid of a group
// MEL_CATV_FGRP<id> over it (its "Show all"); ENTER on a folder, a franchise and "Show all"; their info panel; «Жанр ›»
// of POP UP of a row of a pick of a folder. Data: folders.php.
// The one entry of the callers (view_catalog.php, view_catalog_info.php): each requires this file before a call
// (require_once, not main.php: mel_catv_row_by_rid, mel_catv_folder_view, mel_catv_enter, mel_catv_key_titles,
// mel_catv_info, mel_catv_menu, mel_catv_input); it requires folders.php.
require_once dirname(__FILE__) . '/folders.php';

// The template of the tiles 16:9 of a folder (mel_fv_tpl) and the heights of their row, active and inactive.
define('MEL_FV_TPL', 'fold');
define('MEL_FV_ROW_H', 212);
define('MEL_FV_ROW_H_OFF', 160);
// The picture of "Show all" of a row 16:9: more.png of the shell (a poster) on its plate widened to 16:9, the arrow not
// stretched (img/README.md).
define('MEL_FV_MORE', 'plugin_file://img/fold1_more.png');
// The box of the logo of a folder in its info panel, in place of its name (the picture in it, its aspect kept).
define('MEL_FV_LOGO_W', 480);
define('MEL_FV_LOGO_H', 120);
// The grid of a group of folders (MEL_CATV_FGRP): r25 the tiles 16:9 a row (the width of the MEL_CATV_ALL_COLS posters
// of "Show all"); r24 the columns and the rows of the grid, the picture of a cell and of the panel of the grid.
define('MEL_FV_ALL_COLS', 5);
define('MEL_FV_GRID_COLS', 4);
define('MEL_FV_GRID_ROWS', 3);
define('MEL_FV_GRID_W', 288);
define('MEL_FV_GRID_H', 162);
define('MEL_FV_GRID_INFO_W', 400);
define('MEL_FV_GRID_INFO_H', 225);

// The screen $media_url of the tab: MEL_CATV_FOLDERS ("catalog" too, mel_catv_is_folders), MEL_CATV_FOLD<id> or
// MEL_CATV_FGRP<id>.
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_fv_view($media_url, $sel_state)
{
    if (mel_catv_is_folders($media_url))
        return mel_fv_tab_view($media_url, $sel_state);
    if (strpos($media_url, MEL_CATV_FGRP) === 0)
        return mel_fv_group_view(strval(substr($media_url, strlen(MEL_CATV_FGRP))), $sel_state);
    return mel_fv_folder_view(strval(substr($media_url, strlen(MEL_CATV_FOLD))), $sel_state);
}

// The template of the tiles 16:9 of a folder: 320x180, 340x191 in focus (the channels of DUNE-HD.TV), its caption on the
// plate, white 32 (a caption under it is half under the next row, device r25); the pictures of loading and of a failure
// of the shell, as the posters (mel_catv_item_tpl).
/**
 * @return array<string, mixed>
 */
function mel_fv_tpl()
{
    $big = array(PluginRegularItemVariableParams::caption_font_size => 32);
    return array(
        PluginRegularItemParams::def => array_merge(mel_catv_item_vars(350, MEL_FV_ROW_H, 0, 320, 180, 6, -110, MEL_CATV_TEXT_COLOR), $big),
        PluginRegularItemParams::sel => array_merge(mel_catv_item_vars(350, MEL_FV_ROW_H, 0, 340, 191, 0, -110, MEL_CATV_TITLE_COLOR), $big),
        PluginRegularItemParams::inactive => mel_catv_item_vars(270, MEL_FV_ROW_H_OFF, 0, 250, 141, 0, 0, MEL_K_C_NONE),
        PluginRegularItemParams::loading_url => MEL_CATV_ICONS . 'loading_movie_poster.png',
        PluginRegularItemParams::load_failed_url => MEL_CATV_ICONS . 'no_movie_poster.png',
        PluginRegularItemParams::caption_max_num_lines => 2,
        PluginRegularItemParams::caption_line_spacing => 3,
        PluginRegularItemParams::sel_margins => array(
            PluginMargins::left => 3, PluginMargins::top => 3, PluginMargins::right => 3, PluginMargins::bottom => 4));
}

// The groups of the file to show: a request at most (mel_fold_get, MEL_CATV_MANIFEST_S: the screen waits for it), its
// failure of the server sets MelCat::$down; the server down (mel_catv_is_down) or no internet with a copy - the copy of any
// age, none asked. null: no file (no copy and a failure, or the server down).
/**
 * @return list<MelFoldGroup>|null
 */
function mel_fv_groups()
{
    $c = mel_fold_copy();
    if (mel_catv_is_down() || ($c && mel_net_skip('folders')))
        return $c ? mel_fold_parse($c['body']) : null;
    $f = mel_fold_get(MEL_CATV_MANIFEST_S);
    if (mel_cat_err_down($f['err']))
        MelCat::$down = time();
    return $f['ok'] ? $f['groups'] : null;
}

// A row of tiles $items of our own (a group of the tab, a row of franchises of a folder) by the key $key and the title
// $name: the title and the row (mel_catv_row_defs), no "Show all" (a group: mel_fv_group_defs); $wide: the tiles 16:9
// (MEL_FV_TPL), else posters.
/**
 * @param string $key
 * @param string $name
 * @param list<array<string, mixed>> $items
 * @param bool $wide
 * @param string $lang
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function mel_fv_defs($key, $name, $items, $wide, $lang)
{
    $row = array('key' => $key, 'type' => 'movie', 'id' => $key, 'name' => $name, 'genre' => '', 'home' => false, 'group' => '');
    $defs = mel_catv_row_defs(mel_catv_list(mel_cat_row_state($row), array(), false), $lang, $items);
    if ($wide)
    {
        $defs[1][PluginRow::data][PluginRegularRow::item_params_template_id] = MEL_FV_TPL;
        $defs[1][PluginRow::height] = MEL_FV_ROW_H;
        $defs[1][PluginRow::inactive_height] = MEL_FV_ROW_H_OFF;
    }
    return $defs;
}

// A row of one tile of message $note (cat_row_failed: "fail:<rid>", ENTER asks again; cat_row_empty) by the key $key and
// the title $name: a screen with no row to show.
/**
 * @param string $key
 * @param string $name
 * @param string $note
 * @param string $lang
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function mel_fv_note($key, $name, $note, $lang)
{
    return mel_catv_row_note(array('key' => $key, 'type' => 'movie', 'id' => $key, 'name' => $name, 'genre' => '',
        'home' => false, 'group' => ''), $lang, $note);
}

// The tile of franchise $fr: "fr:<rid of its row>" (mel_fold_fr_cat_row), its poster through poster-cache (w342, as the
// tiles of the catalog); null: no row of it.
/**
 * @param MelFoldFr $fr
 * @param string $lang
 * @return array<string, string>|null
 */
function mel_fv_fr_item($fr, $lang)
{
    $row = mel_fold_fr_cat_row($fr, $lang);
    return $row ? mel_fv_fr_tile($fr, $row, $lang) : null;
}

// The tile of franchise $fr of its row of the catalog $row (mel_fold_fr_cat_row), in the language $lang.
/**
 * @param MelFoldFr $fr
 * @param MelCatRow $row
 * @param string $lang
 * @return array<string, string>
 */
function mel_fv_fr_tile($fr, $row, $lang)
{
    return mel_catv_item(mel_catv_tile_id('fr:' . mel_catv_rid($row)), mel_fold_tr($fr['title'], $lang),
        mel_img(str_replace('/poster-cache/poster/', '/poster-cache/w342/poster/', $fr['poster'])));
}

// The tile of item $it of a group: a folder "fold:<id>", its cover in the language $lang with no caption (the name is on the
// picture; none: no_movie_poster.png of the shell, mel_catv_item, its name the caption), or a franchise (mel_fv_fr_item).
/**
 * @param MelFoldItem $it
 * @param string $lang
 * @return array<string, string>|null
 */
function mel_fv_item($it, $lang)
{
    if ($it['kind'] === 'fr')
        return mel_fv_fr_item($it, $lang);
    $cover = is_array($it['cover']) ? mel_fold_tr($it['cover'], $lang) : $it['cover'];
    return mel_catv_item(mel_catv_tile_id("fold:{$it['id']}"), $cover !== '' ? '' : mel_fold_tr($it['title'], $lang),
        $cover !== '' ? mel_img($cover) : '');
}

// The tab "Подборки": the strip (the focus on its part "ПОДБОРКИ" at an opening: the shell brings no sel_state; hidden - on
// the first tab shown, mel_catv_strip_sel), then a row a group in the order of the file, its title over it; a row by the
// kind of its first item (a folder: 16:9, a franchise: a poster), the items of the other kind in it the same. No file: one tile "did not load" (fail:<rid>, ENTER asks again,
// mel_catv_enter). No request of a row: the tiles are of the file. $from: its address, MEL_CATV_FOLDERS or "catalog".
/**
 * @param string $from
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_fv_tab_view($from, $sel_state)
{
    $start = mel_now();
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    if (!is_string($sel_state) || $sel_state === '')
        $sel_state = mel_catv_strip_sel('tab_folders');
    $groups = mel_fv_groups();
    $defs = mel_fv_group_defs($groups ? $groups : array(), $lang);
    if (!$defs)
        $defs = mel_fv_note('folders', mel_tr($lang, 'cat_part_folders'), 'cat_row_failed', $lang);
    mel_log(sprintf('folders: screen: %d groups, %.0f ms', $groups ? count($groups) : 0, (mel_now() - $start) * 1000));
    return mel_fv_rows_view($defs, $sel_state, $from);
}

// A screen of rows (mel_catv_rows_view) with the template of the tiles 16:9 (MEL_FV_TPL): the tab "Подборки" and its EPF.
/**
 * @param list<array<string, mixed>> $defs
 * @param mixed $sel_state
 * @param string $from
 * @return array<string, mixed>
 */
function mel_fv_rows_view($defs, $sel_state, $from)
{
    $view = mel_catv_rows_view($defs, $sel_state, $from);
    $view[PluginFolderView::data][PluginRowsFolderView::pane][PluginRowsPane::regular_item_params_templates][MEL_FV_TPL] =
        mel_fv_tpl();
    return $view;
}

// The rows of the groups $groups of the file, in its order: a row a group, its title over it; a row by the kind of its first
// item (a folder: 16:9, a franchise: a poster), the items of the other kind in it the same; last the tile "Show all"
// "fgrp:<id>", ENTER on the title of the row the same (show_all_action, cat_all): the grid of the group (mel_fv_enter),
// as a row of the catalog and the rows of the genres of the Dune (genre_rows_screen.php r24 and r25: both). Its picture:
// of posters more.png of the shell; of 16:9 MEL_FV_MORE with no caption (the template fold puts it on the plate).
/**
 * @param list<MelFoldGroup> $groups
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_fv_group_defs($groups, $lang)
{
    $defs = array();
    foreach ($groups as $grp)
    {
        $items = mel_fv_group_items($grp, $lang);
        if (!$items)
            continue;
        $all = mel_catv_tile_id("fgrp:{$grp['id']}");
        $wide = mel_fv_group_wide($grp);
        $items[] = $wide ? mel_catv_item($all, '', MEL_FV_MORE) :
            mel_catv_item($all, mel_tr($lang, 'cat_more'), MEL_CATV_ICONS . 'more.png');
        $row = mel_fv_defs("folders/{$grp['id']}", mel_fold_tr($grp['title'], $lang), $items, $wide, $lang);
        $row[1][PluginRow::show_all_action] = mel_input('cat_all', array('cat_more' => $all));
        $defs = array_merge($defs, $row);
    }
    return $defs;
}

// The tiles of the items of group $grp in its order (mel_fv_item; a franchise with no row left out).
/**
 * @param MelFoldGroup $grp
 * @param string $lang
 * @return list<array<string, string>>
 */
function mel_fv_group_items($grp, $lang)
{
    $items = array();
    foreach ($grp['items'] as $it)
    {
        $item = mel_fv_item($it, $lang);
        if ($item)
            $items[] = $item;
    }
    return $items;
}

// The tiles of group $grp 16:9 (MEL_FV_TPL): by the kind of its first item, a folder; else posters (a franchise).
/**
 * @param MelFoldGroup $grp
 * @return bool
 */
function mel_fv_group_wide($grp)
{
    return $grp['items'][0]['kind'] === 'folder';
}

// The grid of group $id (MEL_CATV_FGRP<id>; of the copy of the file, mel_fold_group_by_id; none: outdated), as "Show
// all" of the catalog: all its tiles of the tab (mel_fv_group_items: their ids, ENTER and the panel the same) in its
// order, of the kind of its first item (mel_fv_group_wide: a folder 16:9, a franchise a poster). r25: rows of
// MEL_FV_ALL_COLS tiles 16:9 (the template fold with no inactive one, as the template of movie_list_screen.php r25) or
// of MEL_CATV_ALL_COLS posters, in the pane of "Show all" (mel_catv_all_pane: the info panel, ENTER, POP UP); r24: the
// grid of "Show all" (mel_catv_grid_pane, mel_fv_grid), of 16:9 its cells and pictures (ViewItemParams::icon_width,
// icon_height: of any size, five_lines_screen.php r24 has square ones). No request.
/**
 * @param string $id
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_fv_group_view($id, $sel_state)
{
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $grp = mel_fold_group_by_id($id);
    $items = $grp ? mel_fv_group_items($grp, $lang) : array();
    if (!$grp || !$items)
    {
        mel_log('folders: group screen outdated');
        return mel_lines_view(array(mel_expired_item()));
    }
    $wide = mel_fv_group_wide($grp);
    $url = MEL_CATV_FGRP . $id;
    mel_log(sprintf('folders: group %s: %d tiles', $id, count($items)));
    if (!mel_catv_all_ok())
        return mel_fv_grid($grp, $wide, $url, $lang);
    $rows = array();
    foreach (array_chunk($items, $wide ? MEL_FV_ALL_COLS : MEL_CATV_ALL_COLS) as $k => $part)
    {
        $row = mel_catv_all_def("row$k", $part);
        if ($wide)
        {
            $row[PluginRow::data][PluginRegularRow::item_params_template_id] = MEL_FV_TPL;
            $row[PluginRow::height] = MEL_FV_ROW_H;
        }
        $rows[] = $row;
    }
    $view = mel_catv_all_pane($rows, null, $sel_state, $url);
    if ($wide)
    {
        $tpl = mel_fv_tpl();
        unset($tpl[PluginRegularItemParams::inactive]);
        $view[PluginFolderView::data][PluginRowsFolderView::pane][PluginRowsPane::regular_item_params_templates][MEL_FV_TPL] = $tpl;
    }
    return $view;
}

// r24: the grid of group $grp (mel_fv_group_view; its items, no other read of the file), 16:9 ($wide) or posters, of
// screen $url: a cell a tile of an item (mel_fv_item; one with none left out), the panel of the grid its picture, its
// name and the lines of its info panel (mel_fv_lines; the overview cut as the description of a movie of the grid of the
// catalog, MEL_CATV_DESC_CHARS) in one, "·" between them.
/**
 * @param MelFoldGroup $grp
 * @param bool $wide
 * @param string $url
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_fv_grid($grp, $wide, $url, $lang)
{
    $grid = array();
    foreach ($grp['items'] as $it)
    {
        $item = mel_fv_item($it, $lang);
        if (!$item)
            continue;
        $name = mel_fold_tr($it['title'], $lang);
        $icon = $item[PluginRegularItem::icon_url];
        $lines = mel_fv_lines($it, $lang);
        $lines[2] = mel_error_cut($lines[2], MEL_CATV_DESC_CHARS);
        $grid[] = array(
            PluginRegularFolderItem::media_url => $item[PluginRegularItem::id],
            PluginRegularFolderItem::caption => $name,
            PluginRegularFolderItem::view_item_params => array(
                ViewItemParams::icon_path => $icon,
                ViewItemParams::item_detailed_icon_path => $icon,
                ViewItemParams::item_detailed_info => mel_clean($name) . '|' .
                    mel_clean(implode(' · ', array_filter($lines, 'strlen')))));
    }
    $view = mel_catv_grid_pane(array(
        PluginRegularFolderRange::total => count($grid),
        PluginRegularFolderRange::more_items_available => false,
        PluginRegularFolderRange::from_ndx => 0,
        PluginRegularFolderRange::count => count($grid),
        PluginRegularFolderRange::items => $grid),
        array(GUI_EVENT_KEY_ENTER => mel_input('cat_enter', array('from' => $url))) + mel_egg_acts());
    if (!$wide)
        return $view;
    $d = &$view[PluginFolderView::data];
    $d[PluginRegularFolderView::view_params] = array_merge($d[PluginRegularFolderView::view_params], array(
        ViewParams::num_cols => MEL_FV_GRID_COLS,
        ViewParams::num_rows => MEL_FV_GRID_ROWS,
        ViewParams::icon_selection_box_width => intval(MEL_FV_GRID_W * 1.125),
        ViewParams::icon_selection_box_height => intval(MEL_FV_GRID_H * 1.125)));
    $d[PluginRegularFolderView::base_view_item_params] = array_merge($d[PluginRegularFolderView::base_view_item_params], array(
        ViewItemParams::icon_width => MEL_FV_GRID_W,
        ViewItemParams::icon_height => MEL_FV_GRID_H,
        ViewItemParams::item_detailed_icon_width => MEL_FV_GRID_INFO_W,
        ViewItemParams::item_detailed_icon_height => MEL_FV_GRID_INFO_H));
    return $view;
}

// The rows of the EPF of the sub-item "Подборки" of "TV" (tv_tab.php, mel_tv_views): the groups of the copy of the file of
// any age (mel_fold_copy), as on the tab with no strip; no request, the network may be down. No copy, none to show: none.
/**
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_fv_tv_defs($lang)
{
    $c = mel_fold_copy();
    $groups = $c ? mel_fold_parse($c['body']) : null;
    return mel_fv_group_defs($groups ? $groups : array(), $lang);
}

// The row of a pick $row of a folder on its screen, as a row of a main screen (mel_catv_main_view): r25 ($loading) the
// first row of the screen ($first) now, the others with tiles of a fresh listing as they are, of an old one flagged, of
// none stubs to ask (get_folder_rows, mel_catv_row_answer), one come empty within the hour hidden; r24 (after the
// opening, mel_catv_open) its tiles, else one tile "empty" or "did not load" (ENTER asks again).
/**
 * @param MelCatRow $row
 * @param string $lang
 * @param int $loading
 * @param bool $first
 * @param float $start
 * @return list<array<string, mixed>>
 */
function mel_fv_row_defs($row, $lang, $loading, $first, $start)
{
    $rid = mel_catv_rid($row);
    // r25: come empty within the hour - hidden, the first row too: the next one is the first (mel_catv_shown_rows).
    if ($loading && mel_catv_is_empty($rid))
        return array();
    if ($loading && $first)
        return mel_catv_row_now($row, $lang, max(MEL_CATV_MIN_S, min(MEL_CATV_ROW_S, MEL_CATV_OPEN_MAX_S - (mel_now() - $start))), false);
    if (isset(MelCat::$lists[$rid]) && MelCat::$lists[$rid]['tiles'])
    {
        $flag = mel_cat_state_fresh(MelCat::$lists[$rid]['st']) ? 0 : $loading;
        if ($flag)
            MelCat::$on_screen[$rid] = MelCat::$lists[$rid]['tiles'];
        return mel_catv_row_defs(MelCat::$lists[$rid], $lang, null, $flag);
    }
    if ($loading)
        return mel_catv_row_note($row, $lang, '');
    return mel_catv_row_note($row, $lang, mel_catv_is_empty($rid) ? 'cat_row_empty' : 'cat_row_failed');
}

// The screen of folder $id (of the copy of the file, mel_fold_by_id; none: outdated): its rows in the order of the file.
// Opened: the last of the screens whose listings stay (mel_fold_opened: the rids of its rows and of its franchises). The
// listings of its rows of a pick from memory and the copies of their first pages at once (mel_catv_open: r25 none
// asked, the shell asks the flagged ones; r24 the rest asked in MEL_CATV_OPEN_MAX_S). A row of franchises: their posters,
// ENTER - the "Show all" of one (mel_fv_enter).
/**
 * @param string $id
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_fv_folder_view($id, $sel_state)
{
    $start = mel_now();
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    $f = mel_fold_by_id($id);
    if (!$f)
    {
        mel_log('folders: folder screen outdated');
        return mel_lines_view(array(mel_expired_item()));
    }
    // One pass over the rows of the file: the rows of a pick, the tiles of the franchises, the rids of both.
    $rids = array();
    $picks = array();
    $frs = array();
    foreach ($f['rows'] as $n => $r)
    {
        if ($r['kind'] === 'pick')
        {
            $row = mel_fold_cat_row($id, $r, $lang);
            if (!$row)
                continue;
            $rids[] = mel_catv_rid($row);
            $picks[$n] = $row;
            continue;
        }
        $items = array();
        foreach ($r['fr'] as $fr)
        {
            $row = mel_fold_fr_cat_row($fr, $lang);
            if (!$row)
                continue;
            $rids[] = mel_catv_rid($row);
            $items[] = mel_fv_fr_tile($fr, $row, $lang);
        }
        if ($items)
            $frs[$n] = $items;
    }
    mel_fold_opened($id, $rids);
    $loading = mel_catv_loading_flag();
    $net = mel_catv_open(array_values($picks), $loading ? 0.0 : MEL_CATV_OPEN_MAX_S - (mel_now() - $start));
    // The rows in the order of the file.
    $order = $picks + $frs;
    ksort($order);
    $defs = array();
    foreach (array_keys($order) as $n)
    {
        if (isset($picks[$n]))
            $defs = array_merge($defs, mel_fv_row_defs($picks[$n], $lang, $loading, !$defs, $start));
        else
            $defs = array_merge($defs, mel_fv_defs("folders/$id/$n", mel_fold_tr($f['rows'][$n]['title'], $lang), $frs[$n],
                false, $lang));
    }
    mel_log(sprintf('folders: folder %s: %d rows of %d, %.0f ms%s', $id, count($defs) / 2, count($f['rows']),
        (mel_now() - $start) * 1000, $net ? ', asked' : ''));
    // r25: every row came empty within the hour.
    if (!$defs)
        $defs = mel_fv_note("folders/$id", mel_fold_tr($f['title'], $lang), 'cat_row_empty', $lang);
    MelCat::$fold_titles[MEL_CATV_FOLD . $id] = mel_catv_rows_titles($defs, MEL_CATV_FOLD . $id);
    return mel_catv_rows_view($defs, $sel_state, MEL_CATV_FOLD . $id);
}

// The screen of folder $id (MEL_CATV_FOLD<id>), its title the caption: ENTER on its tile, the link to=folder
// (deep_link.php). Of the copy of the file (any age, no request: mel_fold_by_id); null - not in it, or no copy.
/**
 * @param string $id
 * @return MelAction|null
 */
function mel_fv_fold_act($id)
{
    $f = mel_fold_by_id($id);
    return $f ? mel_catv_open_act(MEL_CATV_FOLD . $f['id'], mel_fold_tr($f['title'], mel_catv_ui_lang())) : null;
}

// The grid of group $id (MEL_CATV_FGRP<id>), its title the caption: ENTER on its tile "Show all" and on the title of its
// row, the link to=group (deep_link.php). Of the copy of the file (any age, no request: mel_fold_group_by_id); null -
// not in it, or no copy.
/**
 * @param string $id
 * @return MelAction|null
 */
function mel_fv_group_act($id)
{
    $g = mel_fold_group_by_id($id);
    return $g ? mel_catv_open_act(MEL_CATV_FGRP . $g['id'], mel_fold_tr($g['title'], mel_catv_ui_lang())) : null;
}

// ENTER on tile $id (no mode, mel_catv_id_mode) of the tab, a folder or the grid of a group $from: "fold:<id>" - the screen
// of the folder over it (RETURN: back on the same tile); "fr:<rid>" - the "Show all" of the franchise (mel_catv_all_open);
// "fgrp:<id>" - the grid of the group over it, named after it (mel_fv_group_view; ENTER on the title of its row too,
// cat_all). A franchise not of a folder (the tab, the grid, any other entry) is a screen of its own (mel_fold_opened by
// MEL_FOLD_FR and its blob); one of a folder is not: the folder under it keeps its place, its listings stay. Not in the
// copy of the file any more: outdated.
/**
 * @param string $id
 * @param string $from
 * @return MelAction
 */
function mel_fv_enter($id, $from)
{
    if (strpos($id, 'fold:') === 0)
        return mel_fv_fold_act(strval(substr($id, strlen('fold:')))) ?: mel_error('cat_outdated');
    if (strpos($id, 'fgrp:') === 0)
        return mel_fv_group_act(strval(substr($id, strlen('fgrp:')))) ?: mel_error('cat_outdated');
    $rid = strval(substr($id, strlen('fr:')));
    $row = mel_fv_fr_row($rid);
    if (!$row)
        return mel_error('cat_outdated');
    if (strpos($from, MEL_CATV_FOLD) !== 0)
        mel_fold_opened(MEL_FOLD_FR . $row['genre'], array($rid));
    // Named after the franchise: its listing is not in memory yet (mel_catv_all_open would name it "Каталог").
    return mel_catv_open_act("cat_grid:$rid", $row['name']);
}

// The row of the franchise of tile "fr:<rid>" by $rid (mel_fold_row_by_rid). null: not a rid of a folder, no such row, or a
// row of a folder that is not a franchise.
/**
 * @param string $rid
 * @return MelCatRow|null
 */
function mel_fv_fr_row($rid)
{
    $row = mel_catv_is_fold_rid($rid) ? mel_fold_row_by_rid($rid) : null;
    return $row && isset($row['fold']) && $row['fold'] === MEL_FOLD_FR ? $row : null;
}

// The texts of tile $bare (no mode, mel_catv_id_mode) of the copy of the file (not of the listings; of any age, no
// request): its item (a folder "fold:<id>", a franchise "fr:<rid>") and its lines (mel_fv_lines). null: not in the copy
// any more.
/**
 * @param string $bare
 * @param string $lang
 * @return array{MelFoldItem, array{string, string, string}}|null
 */
function mel_fv_texts($bare, $lang)
{
    if (strpos($bare, 'fold:') === 0)
        $x = mel_fold_by_id(strval(substr($bare, strlen('fold:'))));
    else
    {
        $row = mel_fv_fr_row(strval(substr($bare, strlen('fr:'))));
        $x = $row ? mel_fold_fr_by_blob($row['genre']) : null;
    }
    return $x ? array($x, mel_fv_lines($x, $lang)) : null;
}

// The lines of the info panel of item $x in the language $lang: its subtitle; what is in it - of a folder its about, of a
// franchise «Фильмы по порядку выхода» - none with an overview (what it is says more; its rows are seen on ENTER, owner
// 15.12.2026); its overview. '' a field it has not.
/**
 * @param MelFoldItem $x
 * @param string $lang
 * @return array{string, string, string}
 */
function mel_fv_lines($x, $lang)
{
    $sub = $x['subtitle'] ? mel_fold_tr($x['subtitle'], $lang) : '';
    if ($x['overview'])
        return array($sub, '', mel_fold_tr($x['overview'], $lang));
    if ($x['kind'] === 'fr')
        return array($sub, mel_tr($lang, 'cat_fr_order'), '');
    return array($sub, $x['about'] ? mel_fold_tr($x['about'], $lang) : '', '');
}

// How many lines of the overview $s (MelKit::card_desc) fit under $blocks of the info panel ($gaps between them, the last
// the one before it): from the line content down to the bottom of the block C1 of a movie with the line of its history
// under it (MelKit::c1_h + mel_catv_hist_slot) - the overview of a franchise and the description of a movie of its
// folder end on one line. One at least. Measured out of the trace (MelKit::untraced).
/**
 * @param list<MelKitItem> $blocks
 * @param list<string> $gaps
 * @param string $s
 * @return int
 */
function mel_fv_desc_lines($blocks, $gaps, $s)
{
    /** @var int $n */
    $n = MelKit::untraced('mel_fv_desc_fit', array($blocks, $gaps, $s));
    return $n;
}

// The count of mel_fv_desc_lines, measured in the trace (mel_fv_desc_lines takes it out).
/**
 * @param list<MelKitItem> $blocks
 * @param list<string> $gaps
 * @param string $s
 * @return int
 */
function mel_fv_desc_fit($blocks, $gaps, $s)
{
    $room = MelKit::c1_h() + mel_catv_hist_slot();
    for ($n = (int) floor($room / MEL_K_STEP_CARD_DESC); $n > 1; $n--)
    {
        $st = MelKit::stack(array_merge($blocks, array(MelKit::card_desc($s, $n, MEL_K_CARD_TEXT_W))), $gaps);
        if ($st['bottom'] - $st['top'] <= $room)
            break;
    }
    return $n;
}

// The info panel of tile $id (with the mode of the screen, mel_catv_id_mode) of the input $in (cat_info), of the copy of
// the file (mel_fv_texts): a folder "fold:<id>" - its logo (none: its name, 48), its subtitle (30, text 2), what is in it
// (about: 26, text 3), the background its picture; a franchise "fr:<rid>" - its name, its subtitle («Франшиза · 4
// фильма, 2012–2019»), «Фильмы по порядку выхода», the background its picture; either with an overview - it is under the
// subtitle in place of what is in it (owner 15.12.2026, variant A): as the description of a movie (MelKit::card_desc: 26,
// text 2, its step), in the lines left to the bottom of the block C1 (mel_fv_desc_lines), "…" on the last; "Show all"
// of a group "fgrp:<id>" - as the one of a row of the catalog (mel_catv_info): the name of the group, «Показать все», no
// background. No field: what there is, no empty line. null: not in the copy any more.
/**
 * @param stdClass $in
 * @param string $id
 * @return MelAction|null
 */
function mel_fv_info($in, $id)
{
    list($on, $bare) = mel_catv_id_mode($id);
    $lang = mel_catv_ui_lang();
    if (strpos($bare, 'fgrp:') === 0)
    {
        $g = mel_fold_group_by_id(strval(substr($bare, strlen('fgrp:'))));
        if (!$g)
            return null;
        $card = mel_catv_card(null, $on);
        $d = array('facts' => array(mel_tr($lang, 'cat_more')), 'more' => mel_catv_hist_slot());
        return mel_catv_info_act($in, $id, mel_catv_c1_places(mel_fold_tr($g['title'], $lang), '', $card['logo'],
            MelKit::facts('info_facts', $d)), $card, $on);
    }
    $t = mel_fv_texts($bare, $lang);
    if (!$t)
        return null;
    list($x, $lines) = $t;
    $head = $x['kind'] === 'folder' && $x['logo'] !== '' ? MelKit::image(mel_img($x['logo']), MEL_FV_LOGO_W, MEL_FV_LOGO_H) :
        MelKit::text(mel_fold_tr($x['title'], $lang), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, array('w' => MEL_K_CARD_TEXT_W, 'lines' => 2));
    $places = array(array('id' => 'title', 'cols' => array(1, 6), 'line' => 'logo', 'gap' => 's', 'blocks' => array($head)));
    $blocks = array();
    $gaps = array();
    foreach (array_slice($lines, 0, 2) as $k => $s)
    {
        if ($s === '')
            continue;
        if ($blocks)
            $gaps[] = 's';
        $blocks[] = $k ? MelKit::text($s, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, array('w' => MEL_K_CARD_TEXT_W, 'lines' => 3)) :
            MelKit::text($s, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, array('w' => MEL_K_CARD_TEXT_W, 'lines' => 2));
    }
    if ($lines[2] !== '')
    {
        if ($blocks)
            $gaps[] = 'm';
        $blocks[] = MelKit::card_desc($lines[2], mel_fv_desc_lines($blocks, $gaps, $lines[2]), MEL_K_CARD_TEXT_W);
    }
    if ($blocks)
        $places[] = array('id' => 'c1', 'cols' => array(1, 6), 'line' => 'content', 'gap' => $gaps ? $gaps : 's',
            'blocks' => $blocks);
    return mel_catv_info_act($in, $id, $places, mel_catv_bg_card($x['background'], '', $on), $on);
}

// The row of a pick of a folder of rid $rid that takes a genre (mel_fold_genre_ok) and has one to choose
// (mel_fold_genres), null none: «Жанр ›» of POP UP (not of a franchise, a row with a genre already).
/**
 * @param string $rid
 * @return MelCatRow|null
 */
function mel_fv_genre_row_of($rid)
{
    $row = mel_catv_is_fold_rid($rid) ? mel_fold_row_by_rid($rid) : null;
    return $row && mel_fold_genre_ok($row) && mel_fold_genres($row['type'], $row['genre']) ? $row : null;
}

// «Жанр ›» of POP UP of the screen of a folder $from (mel_catv_menu): on header $hid of a row ("h:<rid>") or, none, on
// tile $item ("<rid>:<id>") of a row of a pick of it (mel_fv_genre_row_of); none on another (a franchise, "Show all").
/**
 * @param string $hid
 * @param string $item
 * @param string $from
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_fv_genre_items($hid, $item, $from, $lang)
{
    list(, $bare) = mel_catv_id_mode($item);
    $p = explode(':', $bare, 2);
    $rid = $hid !== '' ? mel_catv_header_rid($hid) : (count($p) === 2 ? $p[0] : '');
    if ($rid === '' || !mel_fv_genre_row_of($rid))
        return array();
    return array(array(GuiMenuItemDef::caption => mel_tr($lang, 'cat_fold_genre'),
        GuiMenuItemDef::action => mel_input('cat_fold_genres', array('from' => $from, 'rid' => $rid))));
}

// The second POP UP of «Жанр ›» of row $rid: its genres (mel_fold_genres: of the table of the pick of its type, in its
// order, none of its x and g), each cat_fold_genre. The row gone: outdated.
/**
 * @param string $from
 * @param string $rid
 * @return MelAction
 */
function mel_fv_genre_menu($from, $rid)
{
    $row = mel_fv_genre_row_of($rid);
    if (!$row)
        return mel_error('cat_outdated');
    $lang = mel_catv_ui_lang();
    $items = array();
    foreach (mel_fold_genres($row['type'], $row['genre']) as $g)
        $items[] = array(GuiMenuItemDef::caption => mel_tr($lang, "pick_g_$g"),
            GuiMenuItemDef::action => mel_input('cat_fold_genre', array('from' => $from, 'rid' => $rid, 'g' => strval($g))));
    return array(GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
        GuiAction::data => array(ShowPopupMenuActionData::menu_items => $items));
}

// Genre $g of the second POP UP of «Жанр ›» of row $rid: the "Show all" of its row with the genre (mel_fold_genre_row:
// the one in memory), named "<the row> · <the genre>"; empty - as any "Show all" (mel_catv_all_*). The row gone, no
// such genre: outdated.
/**
 * @param string $rid
 * @param string $g
 * @return MelAction
 */
function mel_fv_genre_open($rid, $g)
{
    $row = mel_fv_genre_row_of($rid);
    $new = $row && ctype_digit($g) ? mel_fold_genre_row($row, intval($g), mel_catv_ui_lang()) : null;
    if (!$new)
        return mel_error('cat_outdated');
    return mel_catv_open_act('cat_grid:' . mel_catv_rid($new), $new['name']);
}
