<?php
// The strip on top of the main screens of the catalog (view_catalog.php): its parts, their order and those hidden by
// cat_strip of the settings (mel_cat_strip_ok), its rows, its parts as items of POP UP, the window "Меню" of the shell
// that sets cat_strip (edit_list_config, as that of the rows: view_catalog_rows.php). The moves between the parts
// (mel_catv_strip_tab, mel_catv_strip_sel, mel_catv_strip_enter) stay in view_catalog.php. Needs view_catalog.php,
// view_my_list.php (mel_mlv_kinds), view_gcomps.php, view_lcfg.php, main.php. PHP 5.3.6, firmware API only. Types in
// the PHPDoc: phpstan-types.neon.

// The config_id of the window "Меню". The config_id of every window of Melange starts with "melange_": mel_uninstall
// (main.php) removes their files by it.
define('MEL_CATV_STRIP_LCFG', 'melange_strip');

// The focusable_def of a part of the strip. $m: sel_margins, left, top, right, bottom; the frame of
// the shell is a 5 px line across the edges of the part grown by them, with a glow of ~6 px.
/**
 * @param array{int, int, int, int} $m
 * @return array<string, mixed>
 */
function mel_catv_strip_focusable($m)
{
    return array(
        GCompFocusableDef::sel_margins => array(
            PluginMargins::left => $m[0], PluginMargins::top => $m[1], PluginMargins::right => $m[2], PluginMargins::bottom => $m[3]),
        GCompFocusableDef::background_url => null);
}

// The tabs of the strip in their factory order (mel_cat_strip_tabs), id => (key of the caption on the strip, key of the
// caption in POP UP and of the sub-item under "TV" (mel_tv_menu_json), small icon of POP UP: "Подборки" the grey folder
// of the shell).
/**
 * @return array<string, array{0: string, 1: string, 2: string}>
 */
function mel_catv_strip_tabs()
{
    return array(
        'tab_movie' => array('cat_tab_movies', 'cat_part_movies', MEL_CATV_ICONS . 'movies_small.png'),
        'tab_series' => array('cat_tab_series', 'cat_part_series', MEL_CATV_ICONS . 'tv_small.png'),
        'tab_folders' => array('cat_tab_folders', 'cat_part_folders', MEL_CATV_ICONS . 'menu_folder_small.png'));
}

// The icons of the strip in its order, id => (key of the caption, picture, alpha), for the strip and its
// items of POP UP (mel_catv_menu). Their glyphs 48x48 at 8, 8 of the PNG; grey #AAAAAA as the
// native ones: the magnifier is white at most (alpha 170), the clock #F8F8F8 (alpha 175), the gear
// and the heart #BBBBBB (alpha 232). "На TorrServer" (view_ts.php) after the heart, ours, grey as it; «Коллекция»
// (view_coll.php) after it, when the collection has a title; «Что посмотреть» (view_pick.php) before the magnifier,
// always.
/**
 * @return array<string, array{0: string, 1: string, 2: int}>
 */
function mel_catv_strip_icons()
{
    $kinds = mel_mlv_kinds();
    $icons = array(
        $kinds['continue']['tab'] => array($kinds['continue']['tr'], MEL_CATV_ICONS . MEL_CATV_ICON_CONT, 175),
        $kinds['list']['tab'] => array($kinds['list']['tr'], MEL_CATV_ICONS . MEL_CATV_ICON_MYLIST, 232));
    if (mel_tsl_on())
        $icons['tab_ts'] = array('tsl_title', MEL_TSL_ICON, 232);
    if (mel_cv_on())
        $icons['tab_coll'] = array('coll_title', MEL_CV_ICON, 232);
    return $icons + array(
        'tab_pick' => array('pick_title', MEL_PK_ICON, 232),
        'tab_search' => array('cat_search', MEL_CATV_ICONS . MEL_CATV_ICON_SEARCH, 170),
        'tab_setup' => array('setup_menu', MEL_CATV_ICONS . MEL_CATV_ICON_SETUP, 232));
}

// All the parts of the strip in the order of the choice of the user (cat_strip; none: the factory one, mel_cat_strip_ids):
// a part not in it (one of a new version) right after the part before it in the factory order, the first one first.
/**
 * @return list<string>
 */
function mel_catv_strip_order()
{
    $ids = mel_cat_strip_ids();
    $s = Mel::$settings['cat_strip'];
    if ($s === null)
        return $ids;
    $out = $s['order'];
    foreach ($ids as $id)
    {
        if (!in_array($id, $out, true))
            array_splice($out, mel_cat_place_at($out, $id, $ids), 0, array($id));
    }
    return $out;
}

// The parts hidden by the choice of the user (cat_strip; none: the factory strip).
/**
 * @return list<string>
 */
function mel_catv_strip_off()
{
    return Mel::$settings['cat_strip'] !== null ? Mel::$settings['cat_strip']['off'] : array();
}

// The tabs the strip shows, in its order (mel_catv_strip_order): not those hidden (cat_strip). No icon read
// (mel_catv_strip_icons reads the index of the library).
/**
 * @return list<string>
 */
function mel_catv_strip_tabs_shown()
{
    return array_values(array_diff(array_intersect(mel_catv_strip_order(), mel_cat_strip_tabs()), mel_catv_strip_off()));
}

// The types of the tabs the strip shows, in its order (mel_catv_strip_tabs_shown): "movie", "series", "folders".
/**
 * @return list<string>
 */
function mel_catv_strip_types()
{
    $types = array();
    foreach (mel_catv_strip_tabs_shown() as $id)
        $types[] = strval(substr($id, strlen('tab_')));
    return $types;
}

// The parts the strip shows, in its order: array(the tabs, mel_catv_strip_tabs_shown; the icons, id => as of
// mel_catv_strip_icons). Not shown: those hidden (cat_strip) and the icons not on the strip now; those keep their place
// in the order.
/**
 * @return array{list<string>, array<string, array{0: string, 1: string, 2: int}>}
 */
function mel_catv_strip_layout()
{
    $all = mel_catv_strip_icons();
    $off = mel_catv_strip_off();
    $icons = array();
    foreach (mel_catv_strip_order() as $id)
    {
        if (isset($all[$id]) && !in_array($id, $off, true))
            $icons[$id] = $all[$id];
    }
    return array(mel_catv_strip_tabs_shown(), $icons);
}

// The strip of the main screen of the tab $tab: its title row, a focusable row of GComps and a
// gap. With the panel of titles on, a row without a title before the rows with one hangs the
// screen, so the strip has a title and a group as a row of posters. Its parts (those shown, in the order of
// mel_catv_strip_layout): the tabs as text from the left, the open one underlined, and the icons of the shell to the
// right edge, all focusable; the margins of the frame leave ~15 px at the sides of a word or a glyph and 7-9 px above
// and below.
/**
 * @param string $tab
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_catv_strip_rows($tab, $lang)
{
    $defs = array();
    $items = array();
    list($shown, $icons) = mel_catv_strip_layout();
    $tabs = mel_catv_strip_tabs();
    // A label of 38 px is 38 high, the caps from 6 down to the baseline at 33: the baseline at
    // 83, ~150 of the screen as the native menu. The first tab at 128, the next 46 px right of the box of the one
    // before, the words ~50 apart as in the native menu, in any language.
    foreach ($shown as $k => $id)
    {
        $caption = mel_tr($lang, $tabs[$id][0]);
        $geom = $k === 0 ? mel_gc_at(-1, -1, 128, 50) : mel_gc_geom(-1, -1, mel_gc_next_right(46));
        $def = mel_gc_ttf($id, $geom, $caption, MEL_CATV_TAB_PX, $id === "tab_$tab" ? MEL_CATV_TITLE_COLOR : MEL_CATV_TEXT_COLOR);
        $def[GComponentDef::focusable_def] = mel_catv_strip_focusable(array(16, 4, 16, 8));
        $defs[] = $def;
        $items[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => $id,
            GCompItemDef::caption => $caption, GCompItemDef::icon_url => null);
    }
    // The line under the open tab: as wide as its word, 3 px under the baseline, inside the frame. The open tab hidden:
    // none (an align to an id of no part was never seen on the shell).
    if (in_array("tab_$tab", $shown, true))
        $defs[] = mel_gc_rect(mel_gc_geom(0, 4, mel_gc_align(0, 36, true, false, 0, 0, 0, 0, "tab_$tab")), MEL_CATV_UNDERLINE);
    // The icons (mel_catv_strip_icons) 75 apart as the native ones, from the right: the last one
    // ends at 1660, its frame at 1670.
    $i = 0;
    $n = count($icons);
    foreach ($icons as $id => $t)
    {
        $defs[] = array(
            GComponentDef::id => $id,
            GComponentDef::geom_def => mel_gc_at(64, 64, 1596 - 75 * ($n - 1 - $i++), 34),
            GComponentDef::focusable_def => mel_catv_strip_focusable(array(10, 2, 10, 3)),
            GComponentDef::kind => GCOMPONENT_IMAGE,
            GComponentDef::specific_def => array(
                GCompImageDef::url => $t[1],
                GCompImageDef::keep_aspect_ratio => true,
                GCompImageDef::upscale_enabled => false,
                GCompImageDef::alpha => $t[2]));
        $items[] = array(GCompItemDef::type => GCOMP_ITEM_REGULAR, GCompItemDef::id => $id,
            GCompItemDef::caption => mel_tr($lang, $t[0]), GCompItemDef::icon_url => $t[1]);
    }
    $title = mel_tr($lang, 'cat_tab_menu');
    return array(
        mel_catv_title_row(MEL_CATV_STRIP, $title),
        array(
            PluginRow::type => PLUGIN_ROW_TYPE_GCOMPS,
            PluginRow::id => MEL_CATV_STRIP,
            PluginRow::title => $title,
            PluginRow::group_id => 'row:' . MEL_CATV_STRIP,
            PluginRow::ui_level => 0,
            PluginRow::height => 90,
            PluginRow::inactive_height => 90,
            PluginRow::focusable => true,
            PluginRow::data => array(
                PluginGCompsRow::defs => $defs,
                PluginGCompsRow::ui_state => array(
                    GCompUiStateDef::items => $items,
                    GCompUiStateDef::title => null,
                    GCompUiStateDef::bg_url => null,
                    GCompUiStateDef::poster_url => null,
                    GCompUiStateDef::view_params => null),
                PluginGCompsRow::width => 1920)),
        array(PluginRow::type => PLUGIN_ROW_TYPE_VGAP, PluginRow::height => 20, PluginRow::inactive_height => 50));
}

// The parts of the strip as items of POP UP of the screen $from, each as ENTER on it (cat_part, mel_catv_strip_enter):
// the tabs with icons of their own (mel_catv_strip_tabs), then the icons of the strip (mel_catv_strip_icons) -> part
// id => item.
/**
 * @param string $from
 * @param string $lang
 * @return array<string, array<string, mixed>>
 */
function mel_catv_part_items($from, $lang)
{
    $parts = array();
    foreach (mel_catv_strip_tabs() as $id => $t)
        $parts[$id] = array($t[1], $t[2]);
    foreach (mel_catv_strip_icons() as $id => $t)
        $parts[$id] = array($t[0], $t[1]);
    $out = array();
    foreach ($parts as $id => $p)
    {
        $out[$id] = array(
            GuiMenuItemDef::caption => mel_tr($lang, $p[0]),
            GuiMenuItemDef::icon_url => $p[1],
            GuiMenuItemDef::action => mel_input('cat_part', array('from' => $from, 'part' => $id)));
    }
    return $out;
}

// The window "Меню" over the parts on the strip now (mel_catv_strip_icons: TorrServer and «Коллекция» only when there),
// its captions in the language $lang -> ids: its items in the factory order (all_items: "Reset to defaults" gives it
// back); group: id => 'tabs' or 'icons'; captions: id => that of POP UP (mel_catv_part_items); order: the ids in the
// order of the strip, the tabs first; on: those not hidden (id => true).
/**
 * @param string $lang
 * @return array{ids: list<string>, group: array<string, string>, captions: array<string, string>, order: list<string>, on: array<string, true>}
 */
function mel_catv_strip_dialog($lang)
{
    $d = array('ids' => array(), 'group' => array(), 'captions' => array(), 'order' => array(), 'on' => array());
    $off = mel_catv_strip_off();
    foreach (mel_catv_part_items('', $lang) as $id => $x)
    {
        $d['ids'][] = $id;
        $d['group'][$id] = in_array($id, mel_cat_strip_tabs(), true) ? 'tabs' : 'icons';
        $d['captions'][$id] = strval($x[GuiMenuItemDef::caption]);
        if (!in_array($id, $off, true))
            $d['on'][$id] = true;
    }
    foreach (array('tabs', 'icons') as $g)
    {
        foreach (mel_catv_strip_order() as $id)
        {
            if (isset($d['group'][$id]) && $d['group'][$id] === $g)
                $d['order'][] = $id;
        }
    }
    return $d;
}

// The item "Configure menu..." of POP UP of $from: the window "Меню" (mel_catv_strip_edit), its cursor on the part $sel.
/**
 * @param string $from
 * @param string $sel
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_catv_strip_menu_item($from, $sel, $lang)
{
    return array(
        GuiMenuItemDef::caption => mel_tr($lang, 'cat_strip_edit'),
        GuiMenuItemDef::icon_url => MEL_CATV_ICONS . 'menu_small.png',
        GuiMenuItemDef::action => mel_input('cat_strip_edit', array('from' => $from, 'sel' => $sel)));
}

// "Configure menu..." (mel_catv_strip_menu_item) of POP UP of the screen $from (one with the strip) on a part of the
// strip (selected_row_id) or on its header in the panel (selected_header_id H0); the cursor of the window on the part in
// focus. Else none.
/**
 * @param stdClass $in
 * @param string $from
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_catv_strip_menu_items($in, $from, $lang)
{
    if (mel_catv_in($in, 'selected_header_id') !== MEL_CATV_STRIP_HEADER && mel_catv_in($in, 'selected_row_id') !== MEL_CATV_STRIP)
        return array();
    return array(mel_catv_strip_menu_item($from, mel_catv_in($in, 'selected_item_id'), $lang));
}

// The window "Меню" of the screen $from (mel_catv_strip_tab) or of an EPF of "TV" (mel_tv_is_from), the cursor on the
// part $sel if in it: two groups of the shell, the tabs and the icons ("Move" stays within a group), every item checked
// by default, no options (a tab at least is kept after the close: mel_catv_strip_apply; no item by default: the first
// tab shown opens Melange). Its file written from cat_strip first; not written: an error, no window (its close would
// write the last state of the shell over cat_strip).
/**
 * @param string $from
 * @param string $sel
 * @return MelAction|null
 */
function mel_catv_strip_edit($from, $sel)
{
    if (mel_catv_strip_tab($from) === '' && !mel_tv_is_from($from))
        return null;
    if (!class_exists('EditListConfigActionData') || !defined('EDIT_LIST_CONFIG_ACTION_ID'))
        return mel_error('cat_rows_no_dialog');
    $lang = mel_catv_lang();
    $d = mel_catv_strip_dialog($lang);
    if (!mel_write_file(mel_catv_lcfg_path(MEL_CATV_STRIP_LCFG), mel_catv_lcfg_text($d['ids'], $d['on'], $d['order']), 0644))
    {
        mel_log('catalog: strip: the file of the dialog not written');
        return mel_error('cat_strip_not_opened');
    }
    $items = array();
    foreach ($d['ids'] as $id)
        $items[] = array(GuiItem::id => $id, GuiItem::caption => mel_catv_lcfg_caption($d['captions'][$id]), GuiItem::group_id => $d['group'][$id]);
    $data = array(
        EditListConfigActionData::config_id => MEL_CATV_STRIP_LCFG,
        EditListConfigActionData::title => mel_tr($lang, 'cat_tab_menu'),
        EditListConfigActionData::all_items => $items,
        EditListConfigActionData::groups => array(
            array(GuiItem::id => 'tabs', GuiItem::caption => mel_tr($lang, 'cat_strip_tabs')),
            array(GuiItem::id => 'icons', GuiItem::caption => mel_tr($lang, 'cat_strip_icons'))),
        EditListConfigActionData::checked_ids => $d['ids'],
        EditListConfigActionData::post_action => mel_input('cat_strip_apply', array('from' => $from)));
    if (isset($d['group'][$sel]))
        $data[EditListConfigActionData::sel_id] = $sel;
    mel_log('catalog: strip: dialog, ' . count($d['ids']) . ' parts, ' . (count($d['ids']) - count($d['on'])) . ' hidden');
    return array(GuiAction::handler_string_id => EDIT_LIST_CONFIG_ACTION_ID, GuiAction::data => $data);
}

// The file $text of the window with the line of a group ("+tabs", "-icons"; the shell may write it after the toggle of
// the group, not seen) as the lines of its items $group (id => group), only with no line of an item of that group in
// the file, as the line "All" of the rows (mel_catv_lcfg_read); the last line of a group counts.
/**
 * @param string $text
 * @param array<string, string> $group
 * @return string
 */
function mel_catv_strip_lcfg_groups($text, $group)
{
    $by = array();
    $has = array();
    foreach (explode("\n", $text) as $line)
    {
        $line = trim($line);
        if (strpos($line, '---') === 0)
            break;
        if ($line === '' || ($line[0] !== '+' && $line[0] !== '-'))
            continue;
        $k = strval(substr($line, 1));
        if ($k === 'tabs' || $k === 'icons')
            $by[$k] = $line[0];
        elseif (isset($group[$k]))
            $has[$group[$k]] = true;
    }
    $add = '';
    foreach ($by as $g => $sign)
    {
        foreach ($group as $id => $of)
            $add .= $of === $g && !isset($has[$g]) ? "$sign$id\n" : '';
    }
    return $add . $text;
}

// cat_strip after the window $d (mel_catv_strip_dialog) wrote $text: its items in the order of the file
// (mel_catv_lcfg_sorted; the order may go through both groups, each group by the place of its ids), the tabs first; a part
// not in the window (an icon not on the strip now) by the order of before (mel_cat_place_at), hidden as it was ->
// MelStrip; null: the factory strip. No "---" in the file ("Reset to defaults", checks after it): a part not in the window
// by the factory order, not hidden. An empty file or none ("Reset to defaults" and no change after it): null, the parts
// not in the window too.
/**
 * @param string $text
 * @param array{ids: list<string>, group: array<string, string>, captions: array<string, string>, order: list<string>, on: array<string, true>} $d
 * @return MelStrip|null
 */
function mel_catv_strip_got($text, $d)
{
    if (trim($text) === '')
        return null;
    $text = mel_catv_strip_lcfg_groups($text, $d['group']);
    list($all, $state) = mel_catv_lcfg_sorted($text, $d['ids'], array_fill_keys($d['ids'], true));
    list(, , $has_order) = mel_catv_lcfg_read($text, $d['ids'], array());
    $order = array();
    foreach (array('tabs', 'icons') as $g)
    {
        foreach ($all as $id)
        {
            if ($d['group'][$id] === $g)
                $order[] = $id;
        }
    }
    $was = $has_order ? mel_catv_strip_order() : mel_cat_strip_ids();
    foreach ($was as $id)
    {
        if (!isset($d['group'][$id]))
            array_splice($order, mel_cat_place_at($order, $id, $was), 0, array($id));
    }
    $off = array();
    foreach ($order as $id)
    {
        if (isset($d['group'][$id]) ? !$state[$id] : $has_order && in_array($id, mel_catv_strip_off(), true))
            $off[] = $id;
    }
    return $order === mel_cat_strip_ids() && !$off ? null : array('order' => $order, 'off' => $off);
}

// post_action of the window "Меню" of the screen $from at every close; the shell has written its file by then (none or
// empty after "Reset to defaults": the factory strip). Changed: cat_strip of the file (mel_catv_strip_got) to
// settings.json as the rows (mel_settings_put), the screen replaced by its tab (cat_tab:<type>, cat_folders: the focus
// on its name, mel_catv_strip_sel), by the first tab shown if its tab is hidden now; the next operation flags "TV"
// (mel_tv_settings_seen), its update writes the sub-items. Of an EPF of "TV" ($from "tv:<epf>"): the sub-items written
// at once (mel_tv_write; the EPF the same), the flag for the shell to read them, null: no screen of Melange under the EPF. No tab left, the file not
// read or the settings not written: an error, nothing written. Not changed or the same choice: nothing, the focus stays.
/**
 * @param stdClass $in
 * @param string $from
 * @return MelAction|null
 */
function mel_catv_strip_apply($in, $from)
{
    $tab = mel_catv_strip_tab($from);
    $tv = mel_tv_is_from($from);
    if (($tab === '' && !$tv) || mel_catv_in($in, 'list_config_id') !== MEL_CATV_STRIP_LCFG)
        return null;
    $changed = isset($in->list_config_changed) && is_scalar($in->list_config_changed) ? strval($in->list_config_changed) : '';
    if ($changed !== '1')
    {
        mel_log('catalog: strip: dialog closed, no change');
        return null;
    }
    list($text, $no) = mel_catv_lcfg_load(mel_catv_lcfg_path(MEL_CATV_STRIP_LCFG));
    if ($no === 'bad' || $no === 'unread')
    {
        mel_log('catalog: strip: the file of the dialog ' . ($no === 'bad' ? 'not a file or too big' : 'not read') . ', nothing changed');
        return mel_error('cat_strip_not_saved');
    }
    $v = mel_catv_strip_got($text, mel_catv_strip_dialog(mel_catv_lang()));
    if ($v !== null && !mel_cat_strip_has_tab($v))
    {
        mel_log('catalog: strip: no tab left, nothing changed');
        return mel_error('cat_strip_empty');
    }
    $dir = mel_data_dir();
    $why = 'no data_dir';
    $s = $dir !== '' ? mel_settings_read($dir, $why) : null;
    if (!$s || $why !== '')
    {
        mel_log('catalog: strip: settings.json not read, not written');
        return mel_error('cat_strip_not_saved');
    }
    $what = $v === null ? 'the factory one' : implode(' ', $v['order']) . ', hidden: ' . ($v['off'] ? implode(' ', $v['off']) : 'none');
    if ($s['cat_strip'] === $v)
    {
        mel_log("catalog: strip: the same ($what)");
        return null;
    }
    $s['cat_strip'] = $v;
    if (!mel_settings_put($s, 'cat_strip', $tv))
    {
        mel_log('catalog: strip: settings.json not written');
        return mel_error('cat_strip_not_saved');
    }
    mel_log("catalog: strip: saved ($what)");
    if ($tv)
    {
        mel_log('tv: strip: written' . mel_tv_write(mel_catv_lang(), $new, false, $menu));
        // The flag even with the sub-items written: the shell reads the file of the sub-items anew (by its mtime) only after
        // an update_action (acceptance 18.12); the update of the flag finds them the same, or writes them again when not
        // written (mel_tv_menu_put). No flag when Melange is mapped to no item (mel_tv_flag) or the sub-items are off.
        if (strpos($menu, 'off') !== 0)
            mel_tv_flag("strip: the menu $menu");
        return null;
    }
    $types = mel_catv_strip_types();
    if (!in_array($tab, $types, true))
        $tab = $types[0];
    return mel_replace_act($tab === 'folders' ? MEL_CATV_FOLDERS : mel_catv_main_url($tab), '%tr%plugin_caption');
}
