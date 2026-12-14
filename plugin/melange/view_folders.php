<?php
// The screens of the tab "Подборки" of the catalog: the tab MEL_CATV_FOLDERS (the strip, its third part tab_folders,
// then the rows of the groups of the file of the folders in its order: the folders as tiles 16:9 "fold:<id>", the
// franchises as posters "fr:<rid>"), a folder MEL_CATV_FOLD<id> over it (its rows in the order of the file: of a pick as
// the rows of the catalog, of franchises as posters); ENTER on a folder and a franchise. Data: folders.php.
// The one entry of the callers (view_catalog.php): each requires this file before a call (require_once, not main.php:
// mel_catv_row_by_rid, mel_catv_folder_view, mel_catv_enter, mel_catv_key_titles); it requires folders.php.
require_once dirname(__FILE__) . '/folders.php';

// The template of the tiles 16:9 of a folder (mel_fv_tpl) and the heights of their row, active and inactive.
define('MEL_FV_TPL', 'fold');
define('MEL_FV_ROW_H', 212);
define('MEL_FV_ROW_H_OFF', 160);

// The screen $media_url of the tab: MEL_CATV_FOLDERS or MEL_CATV_FOLD<id>.
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_fv_view($media_url, $sel_state)
{
    if ($media_url === MEL_CATV_FOLDERS)
        return mel_fv_tab_view($sel_state);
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
// $name: the title and the row (mel_catv_row_defs), no "Show all"; $wide: the tiles 16:9 (MEL_FV_TPL), else posters.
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

// The tile of item $it of a group: a folder "fold:<id>", its cover (none: no_movie_poster.png of the shell, mel_catv_item),
// or a franchise (mel_fv_fr_item).
/**
 * @param MelFoldItem $it
 * @param string $lang
 * @return array<string, string>|null
 */
function mel_fv_item($it, $lang)
{
    if ($it['kind'] === 'fr')
        return mel_fv_fr_item($it, $lang);
    return mel_catv_item(mel_catv_tile_id("fold:{$it['id']}"), mel_fold_tr($it['title'], $lang),
        $it['cover'] !== '' ? mel_img($it['cover']) : '');
}

// The tab "Подборки": the strip (the focus on its part "ПОДБОРКИ" at an opening: the shell brings no sel_state), then a row a
// group in the order of the file, its title over it; a row by the kind of its first item (a folder: 16:9, a franchise:
// a poster), the items of the other kind in it the same. No file: one tile "did not load" (fail:<rid>, ENTER asks again,
// mel_catv_enter). No request of a row: the tiles are of the file.
/**
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_fv_tab_view($sel_state)
{
    $start = mel_now();
    $lang = mel_catv_lang();
    MelCat::$lang = $lang;
    if (!is_string($sel_state) || $sel_state === '')
        $sel_state = mel_catv_strip_sel('tab_folders');
    $groups = mel_fv_groups();
    $defs = array();
    foreach ($groups ? $groups : array() as $grp)
    {
        $items = array();
        foreach ($grp['items'] as $it)
        {
            $item = mel_fv_item($it, $lang);
            if ($item)
                $items[] = $item;
        }
        if ($items)
            $defs = array_merge($defs, mel_fv_defs("folders/{$grp['id']}", mel_fold_tr($grp['title'], $lang), $items,
                $grp['items'][0]['kind'] === 'folder', $lang));
    }
    if (!$defs)
        $defs = mel_fv_note('folders', mel_tr($lang, 'cat_part_folders'), 'cat_row_failed', $lang);
    mel_log(sprintf('folders: screen: %d groups, %.0f ms', $groups ? count($groups) : 0, (mel_now() - $start) * 1000));
    $view = mel_catv_rows_view($defs, $sel_state, MEL_CATV_FOLDERS);
    $view[PluginFolderView::data][PluginRowsFolderView::pane][PluginRowsPane::regular_item_params_templates][MEL_FV_TPL] =
        mel_fv_tpl();
    return $view;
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

// ENTER on tile $id (no mode, mel_catv_id_mode) of the tab or a folder $from: "fold:<id>" - the screen of the folder over
// it (RETURN: back on the same tile); "fr:<rid>" - the "Show all" of the franchise (mel_catv_all_open). A franchise not of
// a folder (the tab, any other entry) is a screen of its own (mel_fold_opened by MEL_FOLD_FR and its blob); one of a
// folder is not: the folder under it keeps its place, its listings stay. Not in the copy of the file any more: outdated.
/**
 * @param string $id
 * @param string $from
 * @return MelAction
 */
function mel_fv_enter($id, $from)
{
    if (strpos($id, 'fold:') === 0)
    {
        $f = mel_fold_by_id(strval(substr($id, strlen('fold:'))));
        if (!$f)
            return mel_error('cat_outdated');
        return mel_catv_open_act(MEL_CATV_FOLD . $f['id'], mel_fold_tr($f['title'], mel_catv_ui_lang()));
    }
    $rid = strval(substr($id, strlen('fr:')));
    $row = mel_catv_is_fold_rid($rid) ? mel_fold_row_by_rid($rid) : null;
    if (!$row || !isset($row['fold']) || $row['fold'] !== MEL_FOLD_FR)
        return mel_error('cat_outdated');
    if (strpos($from, MEL_CATV_FOLD) !== 0)
        mel_fold_opened(MEL_FOLD_FR . $row['genre'], array($rid));
    // Named after the franchise: its listing is not in memory yet (mel_catv_all_open would name it "Каталог").
    return mel_catv_open_act("cat_grid:$rid", $row['name']);
}
