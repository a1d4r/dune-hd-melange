<?php
// The first screen of the own card on the kit (stage 9 К2а, c6 movie*; of a series К3б, c6 series*): what a movie shows
// (mel_oc_movie_kit, read once a layout; a series: mel_oc_series_kit, view_card_series_kit.php), the page of it - the
// places of the info panel (mel_catv_c1_places), the line of the history, of the copy on the disk or the line why, the
// buttons, the head of the first row, of a series the line of its seasons and the row of its episodes (mel_oc_kit_page) -,
// a button of it for a step of the focus (mel_oc_kit_btn), the page built once a screen at its place
// (mel_oc_kit_page_once) and drawn (mel_oc_first), the page of the rows in its window (mel_oc_scroll), where the rows
// of "down" start (mel_oc_kit_row_y), the width of a row of it (mel_oc_row_w); the change_defs of a step of the whole card (mel_oc_step_changes, out of the trace of a
// test: mel_oc_changes), of a step along a row (mel_oc_strip_step, its window of cells mel_oc_win). Measures and places of the kit only (MelKit): the rest of the screen of the card is
// view_card.php. These live here, not there: a file with MelKit calls has none of the old width model (mel_gc_w, wrap,
// cut_w: melange_kitcomp_test.php), and view_card.php still measures with it.
// Needs view_card.php (the card, its buttons, layout, place and screen), view_card_lib.php (the line of a copy),
// view_card_rows.php (the changes of its rows), view_card_series_kit.php (of a series), view_catalog_info.php,
// view_catalog.php, progress.php, kit.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The id of the group C1 of the page of the card (MelKit::facts, mel_catv_c1_places): the block C1, of a series or the
// head of the episode in focus in its place (mel_oc_c1_block) - a step changes its children.
define('MEL_OC_C1', 'card_facts');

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

// The buttons of layout $l on the kit (A3, c6 movie, movie_focus_fav, movie_notrailer, series, series_unaired), each
// with its icon of mel_oc_buttons: "Смотреть" / "Продолжить", an episode not out yet and "Трейлер" - MelKit::button on
// the plate of the card -, the list the heart (MelKit::icon_button, as wide as «В избранное» / «В избранном»: fit),
// each a group "b<i>" (a step changes its children, MelKit::kids), s apart; $lit the one in focus (-1 none). $pre
// before the ids of the groups (the showcase: rows of buttons on one sheet).
/**
 * @param array{ui: string} $c
 * @param array{btns: list<array{string, string, string}>} $l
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
            $items[] = MelKit::icon_button("{$pre}b$i", $b[2], $b[1], $st,
                array(mel_tr($c['ui'], 'ml_add_btn'), mel_tr($c['ui'], 'ml_in')));
        else
            $items[] = MelKit::group("{$pre}b$i", MelKit::button($b[1], $b[2], $st, array('card' => true)));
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
// card) - the line of its seasons and the row of its episodes, or the tile of the retry -, the place c1 down to s over
// the line bottom at least (the rows of "down" under it, none of them seen on the first screen); its group C1 of
// mel_oc_c1_block (with the focus in the row the head of the episode in focus in its place). The group C1 of a movie:
// the block C1 of its kit (MelKit::facts), MEL_OC_C1 as of a series.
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
    if ($c['tile']['type'] === 'series')
    {
        $pos = $pos !== null ? $pos : $c['pos'];
        $tail = array_merge($tail, mel_oc_series_blocks($c, $l, $pos));
        $c1 = mel_oc_c1_block($c, $l, $pos);
        $to = array('bottom', 's');
    }
    else
    {
        $c1 = MelKit::facts(MEL_OC_C1, $k['d']);
        if ($k['head'])
        {
            $tail[] = array('', MelKit::spring());
            $tail[] = array('l', MelKit::row_head($k['head'][0], $k['head'][1], mel_oc_row_w(), $k['head'][2]));
            $to = array('row', 's');
        }
    }
    return MelKit::page('wide', 'card', array(), mel_catv_c1_places($k['name'], $k['sub'], $k['logo'], $c1, $tail, $to));
}

// The width of a row of the first screen, the columns 1-12 of the wide page (the head of the first row of a movie, the
// line of the seasons, the hint of what DOWN shows).
/**
 * @return int
 */
function mel_oc_row_w()
{
    list(, $w) = MelKit::span('wide', 1, 12);
    return $w;
}

// The page of layout $l at place $pos with its button lit (mel_oc_kit_page, mel_oc_btn_lit), built once a screen
// (mel_oc_layout: where the rows of "down" start, mel_oc_kit_row_y; the page drawn, mel_oc_first), out of the trace of a
// test (MelKit::untraced): there the page is built anew to be drawn.
/**
 * @param MelOcCard $c
 * @param MelOcPageIn $l
 * @param MelOcPos $pos
 * @return MelKitItem
 */
function mel_oc_kit_page_once($c, $l, $pos)
{
    /** @var MelKitItem $pg */
    $pg = MelKit::untraced('mel_oc_kit_page', array($c, $l, mel_oc_btn_lit($pos), $pos));
    return $pg;
}

// What the first screen alone shows at place $pos of layout $l of card $c, the children of the panel "first" over the
// clip: none at DOWN; the page of the kit at $pos (its button lit; of a series the line of its seasons, the row of its
// episodes and the head of the episode in focus by it) - $page, that of the layout built at that place
// (mel_oc_kit_page_once), else (a step, the layout kept) drawn anew (mel_oc_kit_page). In the trace of a test
// (MelKit::$trace) drawn anew, so the trace has the page drawn.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @param list<MelGcComp>|null $page
 * @return list<array<string, mixed>>
 */
function mel_oc_first($c, $l, $pos, $page = null)
{
    if ($pos['z'] === 'down')
        return array();
    if ($page !== null && MelKit::$trace === null)
        return $page;
    $pg = mel_oc_kit_page($c, $l, mel_oc_btn_lit($pos), $pos);
    return $pg['defs'];
}

// The page of the card of layout $l (the rows and "About", $page) in its window at the stop of place $pos: the window of
// the kit (MelKit::scroll) by the table of the stops (mel_oc_stops) - a step moves it, mel_oc_step_changes.
/**
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @param list<MelGcComp> $page
 * @return MelGcComp
 */
function mel_oc_scroll($l, $pos, $page)
{
    return MelKit::scroll($l['scroll'], $pos['p'], $page);
}

// The page of a card (MelKitScroll, mel_oc_scroll): its stops, the top and the bottom of its window at each, its height,
// by anchors (C1, D.5 1): 0 the first screen; a stop for each row of $at (mel_oc_stack, "down" $off lower in the page),
// its head l under the top of the window - the line top, at a row of posters (the stubs too) the bottom of the head of
// the poster in focus over the window (mel_oc_ri_bottom: its title and its block C1 are of one height); "About"
// ($about) a stop of its own, its head l under the line top, unless it is whole at the stop of the last row (T1: under
// the cast); then STEP further at most while the page goes on below the window, the last its end at the bottom of the
// window, MIN_STEP after the one before at least. The top of the window at the stops of STEP and its bottom (the line
// bottom at most) cut no line: they stand at the top of the box of a line (the bands from the tops of the boxes,
// mel_oc_clear) - a line cut at the top goes down whole, at the bottom it is not shown.
/**
 * @param array<string, array{y: int, sy: int, bands: list<array{int, int}>}> $at
 * @param array{head: int, bands: list<array{int, int}>}|null $about
 * @param int $off
 * @return MelKitScroll
 */
function mel_oc_stops($at, $about, $off)
{
    $top = MelKit::grid_line('wide', 'top');
    $bottom = MelKit::grid_line('wide', 'bottom');
    $stops = array(0);
    $tops = array($top);
    $all = array();
    foreach ($at as $id => $r)
    {
        $tops[] = mel_oc_row_kind($id) === 'person' ? $top : mel_oc_ri_bottom();
        $stops[] = $off + $r['y'] - $tops[count($tops) - 1] - MEL_K_GAP_L;
        $all = array_merge($all, $r['bands']);
    }
    $end = 0;
    if ($about)
    {
        $all = array_merge($all, $about['bands']);
        foreach ($about['bands'] as $b)
            $end = max($end, $b[1]);
        if (!$at || $off + $end - $stops[count($stops) - 1] > $bottom)
        {
            $stops[] = $off + $about['head'] - $top - MEL_K_GAP_L;
            $tops[] = $top;
        }
    }
    // The top of the window at stop $s in the coordinates of "down": $s + $d.
    $d = $top - $off;
    $max = $off + $end - $bottom;
    $s = $stops[count($stops) - 1];
    while ($s < $max)
    {
        $n = max($s + MEL_OC_MIN_STEP, mel_oc_clear($all, $s + MEL_OC_STEP + $d, true) - $d);
        if ($n > $max - MEL_OC_MIN_STEP)
            $n = mel_oc_clear($all, max($max, $s + MEL_OC_MIN_STEP) + $d, false) - $d;
        $stops[] = $s = $n;
        $tops[] = $top;
    }
    $clips = array();
    foreach ($stops as $p)
        $clips[] = mel_oc_clear($all, $bottom - $off + $p, true) + $off - $p;
    return array('h' => max(1080, $s + $bottom), 'stops' => $stops, 'tops' => $tops, 'clips' => $clips);
}

// $y off the bands: up to the top of the one it cuts ($up) or down to its bottom, again while it
// cuts one (of the other column) -> an edge of the clip that cuts no line.
/**
 * @param list<array{int, int}> $bands
 * @param int $y
 * @param bool $up
 * @return int
 */
function mel_oc_clear($bands, $y, $up)
{
    do
    {
        $moved = false;
        foreach ($bands as $b)
        {
            if ($b[0] < $y && $y < $b[1])
            {
                $y = $up ? $b[0] : $b[1];
                $moved = true;
            }
        }
    } while ($moved);
    return $y;
}

// The change_defs from place $old to $new: the lit buttons redrawn, of a series the line of its seasons, the row of its
// episodes and the head of the episode in focus (mel_oc_series_changes) - those of the page of the first screen, in
// "first": drawn anew there on the way to DOWN and back -, the header (mel_oc_head_changes), the rows
// (mel_oc_rows_changes), the page and the bottom of its clip moved, the background off or on, what the first screen
// alone shows off or on. Out of the trace of a test: mel_oc_changes.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $old
 * @param MelOcPos $new
 * @return list<MelGcChange>
 */
function mel_oc_step_changes($c, $l, $old, $new)
{
    $ch = array();
    $ob = mel_oc_btn_lit($old);
    $nb = mel_oc_btn_lit($new);
    $first = ($new['z'] === 'down') === ($old['z'] === 'down');
    // The row of the buttons built once a step (mel_oc_kit_btn).
    if ($nb !== $ob && $first)
    {
        $is = array_values(array_filter(array($ob, $nb), function ($i) {
            return $i >= 0;
        }));
        $kids = mel_oc_kit_btn($c, $l, $nb, $is);
        foreach ($is as $i)
            $ch[] = mel_gc_change("b$i", null, GCOMP_TRANSITION_NONE, $kids[$i]);
    }
    if ($first && $l['kind'] === 'series')
        $ch = array_merge($ch, mel_oc_series_changes($c, $l, $old, $new));
    $ch = array_merge($ch, mel_oc_head_changes($c, $l, $old, $new), mel_oc_rows_changes($c, $l, $old, $new));
    if ($new['p'] !== $old['p'])
    {
        list($view, $page) = MelKit::scroll_place($l['scroll'], $new['p']);
        $ch[] = mel_gc_change('view', $view, GCOMP_TRANSITION_DEFAULT);
        $ch[] = mel_gc_change('page', $page, GCOMP_TRANSITION_DEFAULT);
    }
    if (($new['z'] === 'down') !== ($old['z'] === 'down'))
    {
        $ch[] = mel_gc_change('bg', null, GCOMP_TRANSITION_NONE, mel_oc_bg($c, $new['z']));
        $ch[] = mel_gc_change('first', null, GCOMP_TRANSITION_NONE, mel_oc_first($c, $l, $new));
    }
    return $ch;
}

// The change_defs of a step of the card of layout $l from place $old to $new (mel_oc_step_changes), out of the trace
// of a test (MelKit::untraced): a step is no screen drawn.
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
    $ch = MelKit::untraced('mel_oc_step_changes', array($c, $l, $old, $new));
    return $ch;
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

// A season of more than WIN_MIN episodes has in the panel only the stills on screen and WIN more
// each side, added and dropped one by one as the row moves (as GCompList of the vendor). The probe
// (experiments/hrow_probe, 12.11.2026): a season of 13-16 stills shows its stubs 0.1 s after the
// key, one of 120 in 0.26 s (PHP 38 ms, 170 KB), its stills 0.56-0.9 s; so ~1.5 ms of the shell a
// still: 40 keep the change of a season near 0.15 s and the stills in 0.5 s, a window of 21 the
// same however long the season (One Piece: up to 197).
define('MEL_OC_WIN_MIN', 40);
define('MEL_OC_WIN', 8);

// The cells of strip $s in its panel with cell $off at the left slot: all; of a long one (more than WIN_MIN) those
// on the screen and WIN each side. -> array(first, last).
/**
 * @param MelKitStrip $s
 * @param int $off
 * @return array{int, int}
 */
function mel_oc_win($s, $off)
{
    if ($s['n'] <= MEL_OC_WIN_MIN)
        return array(0, $s['n'] - 1);
    return array(max(0, $off - MEL_OC_WIN), min($s['n'] - 1, $off + $s['vis'] + MEL_OC_WIN));
}

// The changes of strip $s (MelKit::strip of a row of the card) as its focus goes from $old to $new: the cell in focus
// (i) and whether the focus is on the strip (on); i null of $old - the panel holds another strip (another season). One
// change of a component a call (two of it jump with no motion, hrow_probe). Another strip, or a window (mel_oc_win)
// apart from the old one: the cells of the window ($cells_fn($lo, $hi): index => cell) at once in the panel at its
// place. Else the cells out of the window dropped, the new ones merged after one kept (the places are of the panel, the
// order of its children does not matter) in the change that moves the panel. The ring: shown or hidden as the focus
// comes to the strip or leaves it, at its place, at once; moved with it, in motion along the strip, at once to another
// one (hidden too: the screen at the new place has it there). $lit: a cell shows the focus (the title of a poster,
// MelKit::poster_cell lit) - in the window kept, the cells of the old and the new focus whose look changes get their children
// anew ($cells_fn of the new place), each the children of its group.
/**
 * @param MelKitStrip $s
 * @param array{i: int|null, on: bool} $old
 * @param array{i: int, on: bool} $new
 * @param callable(int, int): array<int, MelKitItem> $cells_fn
 * @param bool $lit
 * @return list<MelGcChange>
 */
function mel_oc_strip_step($s, $old, $new, $cells_fn, $lit = false)
{
    $ch = array();
    $i = $new['i'];
    $off = MelKit::strip_off($s, $i);
    list($lo, $hi) = mel_oc_win($s, $off);
    $st = MelKit::strip_panel_id($s);
    $moved = false;
    $smooth = false;
    $oi = $old['i'];
    $ooff = $oi === null ? 0 : MelKit::strip_off($s, $oi);
    list($olo, $ohi) = mel_oc_win($s, $ooff);
    if ($oi === null || $lo > $ohi || $hi < $olo)
    {
        $ch[] = mel_gc_change($st, MelKit::strip_place($s, $off), GCOMP_TRANSITION_NONE,
            MelKit::strip_cells($s, call_user_func($cells_fn, $lo, $hi)));
        $moved = true;
    }
    else
    {
        for ($k = $olo; $k <= $ohi; $k++)
        {
            if ($k < $lo || $k > $hi)
            {
                $x = mel_gc_change(MelKit::strip_cell_id($s, $k), null, GCOMP_TRANSITION_NONE);
                $x[ChangeGCompDef::remove] = true;
                $ch[] = $x;
            }
        }
        $add = array();
        for ($k = $lo; $k <= $hi; $k++)
        {
            if ($k < $olo || $k > $ohi)
                $add += call_user_func($cells_fn, $k, $k);
        }
        if ($add || $off !== $ooff)
        {
            $x = mel_gc_change($st, $off !== $ooff ? MelKit::strip_place($s, $off) : null, GCOMP_TRANSITION_DEFAULT,
                $add ? MelKit::strip_cells($s, $add) : null);
            if ($add)
            {
                $x[ChangeGCompDef::children_merge_mode] = true;
                $x[ChangeGCompDef::children_insert_after_id] = MelKit::strip_cell_id($s, min($hi, $ohi));
            }
            $ch[] = $x;
        }
        // The places of the ring, not its slots: the line going out at the left edge or back moves it in one slot.
        $moved = $smooth = MelKit::strip_ring_place($s, $i, $off) !== MelKit::strip_ring_place($s, $oi, $ooff);
        foreach ($lit ? array_unique(array($oi, $i)) : array() as $k)
        {
            if ($k >= max($lo, $olo) && $k <= min($hi, $ohi) && ($old['on'] && $k === $oi) !== ($new['on'] && $k === $i))
            {
                $id = MelKit::strip_cell_id($s, $k);
                $ch[] = mel_gc_change($id, null, GCOMP_TRANSITION_NONE, MelKit::kids(array('defs' =>
                    MelKit::strip_cells($s, call_user_func($cells_fn, $k, $k))), $id));
            }
        }
    }
    $rg = MelKit::strip_ring_id($s);
    if ($new['on'] !== $old['on'])
        $ch[] = mel_gc_change($rg, $new['on'] ? MelKit::strip_ring_place($s, $i, $off) : null, GCOMP_TRANSITION_NONE,
            MelKit::strip_ring($s, $new['on']));
    else if ($moved)
        $ch[] = mel_gc_change($rg, MelKit::strip_ring_place($s, $i, $off), $smooth ? GCOMP_TRANSITION_DEFAULT :
            GCOMP_TRANSITION_NONE);
    return $ch;
}
