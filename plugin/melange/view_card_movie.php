<?php
// The first screen of the own card on the kit (stage 9 К2а, c6 movie*; of a series К3б, c6 series*): what a movie shows
// (mel_oc_movie_kit, read once a layout; a series: mel_oc_series_kit, view_card_series_kit.php), the page of it - the
// places of the info panel (mel_catv_c1_places), the line of the history, of the copy on the disk or the line why, the
// buttons, the head of the first row, of a series the line of its seasons and the row of its episodes (mel_oc_kit_page) -,
// a button of it for a step of the focus (mel_oc_kit_btn), the page built once a layout (mel_oc_kit_page_once), of a
// movie drawn with a button lit (mel_oc_kit_lit), where the rows of "down" start (mel_oc_kit_row_y). Measures and places of the kit only (MelKit): the
// old screen of the card is view_card.php.
// Needs view_card.php (the card, its buttons and layout), view_card_lib.php (the line of a copy), view_card_rows.php,
// view_catalog_info.php, view_catalog.php, progress.php, kit.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// What the first screen of the movie of card $c on the kit shows (stage 9 К2а, c6 movie*), read once a layout
// (MelOcKit): the block C1 of its tile as in the info panel (mel_catv_c1; the description of the meta when the tile has
// none), its title and English name and whether the background has the logo (mel_catv_c1_places); the line of the
// history of badge $hb (mel_catv_hist_row, null none); of copies on the disk (mel_oc_lib, $ol) the line of that of its
// latest record (mel_oc_lib_cur), else of the best (owner 18-19.11.2026), with the count of two copies or more - the line
// Q1 of the kit (mel_oc_copy_line); with no copy and no "Смотреть" (mel_oc_can_watch: the meta failed)
// the line why "Не загрузилось" (no line of a title with no card of the Dune: owner 04.12.2026); the head of the first
// row of $rows when something is below ($more): its title, the hint of what DOWN shows ("Похожие, в ролях и о фильме",
// by the rows after it) and what goes grey after the title ("Дюна · 8 фильмов", mel_oc_row_head), null none.
/**
 * @param MelOcCard $c
 * @param array{lib: list<MelLibCopy>, hid: string} $ol
 * @param MelPgBadge|null $hb
 * @param array<int, string> $rows
 * @param bool $more
 * @return MelOcKit
 */
function mel_oc_movie_kit($c, $ol, $hb, $rows, $more)
{
    $ui = $c['ui'];
    $t = $c['tile'];
    $lib = null;
    $why = '';
    if ($ol['lib'])
    {
        $cur = mel_oc_lib_cur($ol['lib'], $ol['hid']);
        $lib = mel_oc_copy_line($ui, $cur ? $cur : $ol['lib'][0], count($ol['lib']));
    }
    else if (!mel_oc_can_watch($c))
        $why = mel_tr($ui, 'cat_row_failed');
    $head = null;
    if ($more)
    {
        $below = array_slice($rows, 1);
        $more_cast = in_array('c', $below, true);
        $k = in_array('s', $below, true) || in_array('w', $below, true) ?
            ($more_cast ? 'card_sim_cast_about_movie' : 'card_sim_about_movie') :
            ($more_cast ? 'card_cast_about_movie' : 'card_about_movie');
        $first = isset($rows[1]) ? mel_oc_row_head($c, $rows[1]) : array('', '');
        $head = array($first[0], mel_tr($ui, $k), $first[1]);
    }
    $card = mel_catv_card($t, true);
    $desc = $t['description'] === '' && $c['meta'] ? $c['meta']['description'] : '';
    return array('d' => mel_catv_c1($t, $ui, $desc !== '' ? array('desc' => $desc) : array()), 'name' => mel_clean($t['name']),
        'sub' => $t['englishTitle'], 'logo' => $card['logo'], 'under' => $hb ? mel_catv_hist_row($hb, $ui) : null,
        'lib' => $lib, 'why' => $why, 'head' => $head);
}

// The buttons of layout $l on the kit (A3, c6 movie, movie_focus_fav, movie_notrailer, series, series_unaired):
// "Смотреть" / "Продолжить" (k_icon_play), an episode not out yet (k_icon_clock) and "Трейлер" (k_icon_film) -
// MelKit::button on the plate of the card -, the list the
// heart (MelKit::icon_button, as wide as «В избранное» / «В избранном»: fit), each a group "b<i>" (a step changes its
// children, MelKit::kids), s apart; $lit the one in focus (-1 none). $pre before the ids of the groups (the showcase:
// rows of buttons on one sheet).
/**
 * @param array{ui: string} $c
 * @param array{btns: list<array{string, string, string}>, kit: MelOcKit|null} $l
 * @param int $lit
 * @param string $pre
 * @return MelKitItem
 */
function mel_oc_kit_btns($c, $l, $lit, $pre = '')
{
    $items = array();
    $gaps = array();
    foreach ($l['btns'] as $i => $b)
    {
        $st = $i === $lit ? 'focus' : '';
        if ($b[0] === 'list')
            $items[] = MelKit::icon_button("{$pre}b$i", $b[2] === MEL_OC_ML_IN ? 'k_icon_heart-filled' : 'k_icon_heart', $b[1], $st,
                array(mel_tr($c['ui'], 'ml_add_btn'), mel_tr($c['ui'], 'ml_in')));
        else
            $items[] = MelKit::group("{$pre}b$i", MelKit::button($b[1], $b[0] === 'trailer' ? 'k_icon_film' :
                ($b[0] === 'soon' ? 'k_icon_clock' : 'k_icon_play'), $st, array('card' => true)));
        if ($i > 0)
            $gaps[] = 's';
    }
    return MelKit::row($items, $gaps ? $gaps : 's', 'buttons');
}

// The first screen of layout $l on the kit (stage 9 К2а, c6 movie*; К3б, c6 series*), a wide page "card": the places of the
// info panel (mel_catv_c1_places: the title with no logo, its English name, the block C1 - nothing jumps on the way from
// the catalog) and -m- under C1 the line of the history, -s- that of the copy on the disk, or the line why at the place
// of the line of the history (owner 04.12.2026: over the buttons, as in 0.74.0; MEL_K_PX_SECONDARY text 2 as that line,
// cut to the column), -l- the buttons (mel_oc_kit_btns, $lit in focus) - the first of them m under C1 -, and with
// something below -l- the head of the first row (MelKit::row_head, columns 1-12, wider than the column) s over the line
// row at least (to: a spring over it) - the bottom of the place c1, s under it the top of the row (origins,
// mel_oc_kit_row_y). A series: under the buttons the blocks of mel_oc_series_blocks at place $pos (null: that of the
// card) - the line of its seasons and the row of its episodes, or the tile of the retry -, the rows of "down" under them;
// its group C1 of mel_oc_c1_block (with the focus in the row the head of the episode in focus in its place).
/**
 * @param MelOcCard $c
 * @param MelOcPageIn $l
 * @param int $lit
 * @param MelOcPos|null $pos
 * @return MelKitItem
 */
function mel_oc_kit_page($c, $l, $lit, $pos = null)
{
    $k = $l['kit'];
    if (!$k)
        return MelKit::page('wide', 'card', array(), array());
    $tail = array();
    if ($k['under'])
        $tail[] = array('m', $k['under']);
    if ($k['lib'])
        $tail[] = array($tail ? 's' : 'm', $k['lib']);
    if ($k['why'] !== '')
        $tail[] = array($tail ? 's' : 'm', MelKit::text($k['why'], MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
            array('w' => MEL_K_CARD_TEXT_W)));
    $tail[] = array($tail ? 'l' : 'm', mel_oc_kit_btns($c, $l, $lit));
    $to = '';
    $c1 = null;
    if ($c['tile']['type'] === 'series')
    {
        $pos = $pos !== null ? $pos : $c['pos'];
        $tail = array_merge($tail, mel_oc_series_blocks($c, $l, $pos));
        $c1 = mel_oc_c1_block($c, $l, $pos);
    }
    else if ($k['head'])
    {
        list(, $w) = MelKit::span('wide', 1, 12);
        $tail[] = array('', MelKit::spring());
        $tail[] = array('l', MelKit::row_head($k['head'][0], $k['head'][1], $w, $k['head'][2]));
        $to = array('row', 's');
    }
    return MelKit::page('wide', 'card', array(), mel_catv_c1_places('card', $k['name'], $k['sub'], $k['logo'], $k['d'], $tail,
        $to, $c1));
}

// What function $f gives of $args built out of the trace of a test (MelKit::$trace: what is no screen drawn - a step,
// a page to measure - is not of it; the ids of its components would tell two builds of the same apart).
/**
 * @param callable $f
 * @param list<mixed> $args
 * @return mixed
 */
function mel_oc_untraced($f, $args)
{
    $t = MelKit::$trace;
    MelKit::$trace = null;
    $out = call_user_func_array($f, $args);
    MelKit::$trace = $t;
    return $out;
}

// The page of layout $l with no button lit (mel_oc_kit_page), built once a layout (mel_oc_layout: where the rows of
// "down" start, mel_oc_kit_row_y; a movie drawn with a button lit, mel_oc_kit_lit), out of the trace of a test
// (mel_oc_untraced): the page is built anew to be drawn there.
/**
 * @param MelOcCard $c
 * @param MelOcPageIn $l
 * @return MelKitItem
 */
function mel_oc_kit_page_once($c, $l)
{
    /** @var MelKitItem $pg */
    $pg = mel_oc_untraced('mel_oc_kit_page', array($c, $l, -1));
    return $pg;
}

// The change_defs of a step of the card of layout $l from place $old to $new (mel_oc_step_changes of view_card.php), out
// of the trace of a test (mel_oc_untraced): a step is no screen drawn.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $old
 * @param MelOcPos $new
 * @return list<MelGcChange>
 */
function mel_oc_changes($c, $l, $old, $new)
{
    /** @var list<MelGcChange> $ch */
    $ch = mel_oc_untraced('mel_oc_step_changes', array($c, $l, $old, $new));
    return $ch;
}

// The components of page $page of the movie of layout $l (mel_oc_kit_page_once) with button $lit in focus (-1 none):
// the children of its group "b<lit>" those of the row of the buttons built anew (mel_oc_kit_btns) - what a step of
// the focus changes (mel_oc_changes), the rest of the page as it is. In the trace of a test (MelKit::$trace) the page
// built anew with $lit, so the trace has the page drawn.
/**
 * @param MelOcCard $c
 * @param array{btns: list<array{string, string, string}>, kit: MelOcKit|null} $l
 * @param list<MelGcComp> $page
 * @param int $lit
 * @return list<MelGcComp>
 */
function mel_oc_kit_lit($c, $l, $page, $lit)
{
    if (MelKit::$trace !== null)
    {
        $pg = mel_oc_kit_page($c, $l, $lit);
        return $pg['defs'];
    }
    return $lit < 0 ? $page : mel_oc_kit_put($page, "b$lit", MelKit::kids(mel_oc_kit_btns($c, $l, $lit), "b$lit"));
}

// Components $defs with the children of their panel $id at any depth $kids.
/**
 * @param list<MelGcComp> $defs
 * @param string $id
 * @param list<MelGcComp> $kids
 * @return list<MelGcComp>
 */
function mel_oc_kit_put($defs, $id, $kids)
{
    foreach ($defs as $i => $d)
    {
        if ($d[GComponentDef::kind] !== GCOMPONENT_PANEL)
            continue;
        $in = $d[GComponentDef::specific_def][GCompPanelDef::children];
        $defs[$i][GComponentDef::specific_def][GCompPanelDef::children] = isset($d[GComponentDef::id]) &&
            $d[GComponentDef::id] === $id ? $kids : mel_oc_kit_put($in, $id, $kids);
    }
    return $defs;
}

// The children of buttons $is of layout $l with button $lit in focus (-1 none; mel_oc_kit_btns, the row
// built once): what a step of the focus (the button left and the one lit) or the button of the list changes in each
// group "b<i>" -> i => its children.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param int $lit
 * @param list<int> $is
 * @return array<int, list<MelGcComp>>
 */
function mel_oc_kit_btn($c, $l, $lit, $is)
{
    $row = mel_oc_kit_btns($c, $l, $lit);
    $out = array();
    foreach ($is as $i)
        $out[$i] = MelKit::kids($row, "b$i");
    return $out;
}

// The y of the screen where the first row of a card starts: s under the place c1 of its page $pg (mel_oc_kit_page,
// origins) - the line row at least.
/**
 * @param MelKitItem $pg
 * @return int
 */
function mel_oc_kit_row_y($pg)
{
    $id = MelKit::place_id('card', 'c1');
    return isset($pg['origins'][$id]) ? $pg['origins'][$id][2] + MEL_K_GAP_S : MEL_K_GRID_ROW;
}
