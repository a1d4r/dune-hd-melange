<?php
// The strip on top of the main screens of the catalog (view_catalog.php): its parts, their order and those hidden by
// cat_strip of the settings (mel_cat_strip_ok), its rows, its parts as items of POP UP. The moves between the parts
// (mel_catv_strip_tab, mel_catv_strip_sel, mel_catv_strip_enter) stay in view_catalog.php. Needs view_catalog.php,
// view_gcomps.php, main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon.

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
// caption in POP UP, small icon of POP UP: "Подборки" the grey folder of the shell). Of the same tabs: the sub-items of
// "TV" (mel_tv_menu_json).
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
    $icons = array(
        'tab_continue' => array('cp_row_continue', MEL_CATV_ICONS . MEL_CATV_ICON_CONT, 175),
        'tab_mylist' => array('ml_title', MEL_CATV_ICONS . MEL_CATV_ICON_MYLIST, 232));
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
    foreach ($ids as $k => $id)
    {
        if (!in_array($id, $out, true))
            array_splice($out, $k > 0 ? intval(array_search($ids[$k - 1], $out, true)) + 1 : 0, 0, array($id));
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
