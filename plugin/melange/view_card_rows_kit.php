<?php
// The rows of the own card below its first screen on the kit (stage 9 К4б, c6 below_posters, below_cast): the strips of
// the rows of posters and of the cast (mel_oc_row_strip; their items: view_card_rows.php), laid one under the other on
// a page of the kit in "down" (mel_oc_rows, mel_oc_stack: where each starts, for the stops of mel_oc_stops), their cells
// (MelKit::poster_cell, MelKit::person) and their steps (mel_oc_rows_changes: mel_oc_strip_step, its window of cells mel_oc_win); the
// head of the poster in focus over a row of posters at its stop (mel_oc_tile_head: the first screen of its own card, its title
// or the logo of its background and the block C1 of its tile); "About" under the rows on the same page (mel_oc_about, its body mel_oc_pairs_body). Measures and
// places of the kit only (MelKit): the old width model is not of this file.
// Needs view_card.php (the card, its layout and place), view_card_rows.php (the items, the titles of the rows, the
// strip in focus), view_card_kit.php, view_catalog.php, view_catalog_info.php (mel_catv_c1_places), library.php,
// progress.php (mel_pg_tile_badge, mel_pg_marks), kit.php. The page of a person takes its strips, their cells and steps, the stack of its shelves (mel_oc_stack) and
// the pairs of its head (mel_oc_pairs; view_person.php).
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The picture of the shell of a poster still asked (the stubs of the row "w", mel_oc_poster_rows).
define('MEL_OC_STUB_IMG', 'plugin_file://%shell_ext%/icons/loading_movie_poster.png');

// The kind of the cells of strip $s (MelKit::cell_h), as mel_oc_row_strip has it: person (the cast), poster; a strip of
// none, poster.
/**
 * @param MelKitStrip $s
 * @return 'person'|'poster'
 */
function mel_oc_row_kind($s)
{
    return isset($s['kind']) ? $s['kind'] : 'poster';
}

// The strip of row $id of cells of $kind (MelKit::strip, the columns 1-12 of the wide page): person, the cast of $n
// people, $nc creators before the line s apart (c6 below_cast); poster, a row of posters, $nc parts of a
// franchise before the line m apart (c6: 20, out of the rhythm). A cell and the next m apart (posters 264, c6 260); vis
// the cells whole to the right margin, the line in the window too; the ring a cell off the edges of the window, then
// the row moves under it (MelKit::strip_off).
/**
 * @param string $id
 * @param int $n
 * @param int $nc
 * @param 'person'|'poster' $kind
 * @return MelKitStrip
 */
function mel_oc_row_strip($id, $n, $nc, $kind)
{
    $cast = $kind === 'person';
    $w = $cast ? MEL_K_PERSON_W : MEL_K_POSTER_W;
    $div = $cast ? MEL_K_GAP_S : MEL_K_GAP_M;
    list(, $room) = MelKit::span('wide', 1, 12);
    $vis = intval(($room - $w - $div) / ($w + MEL_K_GAP_M)) + 1;
    return array('id' => $id, 'kind' => $kind, 'n' => $n, 'nc' => $nc, 'div' => $div, 'w' => $w,
        'h' => $cast ? MEL_K_PERSON_H : MEL_K_POSTER_H, 'ch' => MelKit::cell_h($kind),
        'step' => $w + MEL_K_GAP_M, 'vis' => $vis);
}

// The cell in focus of strip $s at place $pos (its memory, mel_oc_strip_k), within its cells.
/**
 * @param MelKitStrip $s
 * @param MelOcPos $pos
 * @return int
 */
function mel_oc_row_k($s, $pos)
{
    return max(0, min($s['n'] - 1, mel_oc_strip_k($pos, $s['id'])));
}

// The cell at the left slot of strip $s at place $pos (MelKit::strip_off of its cell in focus, mel_oc_row_k, and the
// one there before - o of the place, mel_oc_offs; none: the strip as shown anew).
/**
 * @param MelKitStrip $s
 * @param MelOcPos $pos
 * @return int
 */
function mel_oc_row_off($s, $pos)
{
    $o = isset($pos['o'][$s['id']]) ? $pos['o'][$s['id']] : null;
    return MelKit::strip_off($s, mel_oc_row_k($s, $pos), is_int($o) ? $o : null);
}

// Whether the cell at the left slot of strip $s with cell $k in focus at place $pos is the one on the screen: o of the
// place (mel_oc_offs) - with none the card was made anew (gone of MelOc, a restart of php_server) and its screen came
// back from the memory of the shell as it was left, no get_folder_view - or the one cell (MelKit::strip_off) the strip
// can have there. Not known: the step sets its panel at the new place at once (mel_oc_strip_step, i null).
/**
 * @param MelKitStrip $s
 * @param int $k
 * @param MelOcPos $pos
 * @return bool
 */
function mel_oc_off_sure($s, $k, $pos)
{
    return isset($pos['o']) || MelKit::strip_off($s, $k, 0) === MelKit::strip_off($s, $k, $s['n']);
}

// The cells $lo..$hi of the row of strip $s of card $c (index => item): a person (MelKit::person: the photo, else the initials, the
// name, the role), a stub of the row "w" (the poster of the shell), a poster (MelKit::poster_cell: the poster of the
// catalog, its IMDb rating with "Рейтинг IMDb на постерах" on, the disk with a copy on the disk, the marks of the history; the title of the card
// shaded, «Этот фильм» («Этот сериал» of a series); its title lit - text 1 - on cell $k with the focus on the row, $on).
/**
 * @param MelOcCard $c
 * @param MelKitStrip $s
 * @param int $lo
 * @param int $hi
 * @param int $k
 * @param bool $on
 * @return array<int, MelKitItem>
 */
function mel_oc_row_cells($c, $s, $lo, $hi, $k, $on)
{
    $id = $s['id'];
    $items = mel_oc_row_items($c, $id);
    $cast = mel_oc_row_kind($s) === 'person';
    $rows = $cast ? array() : mel_oc_poster_rows($c);
    $cur = isset($rows[$id]) ? $rows[$id]['cur'] : -1;
    $out = array();
    for ($i = $lo; $i <= $hi; $i++)
    {
        if ($id === 'w' || !isset($items[$i]))
            $out[$i] = $cast ? MelKit::person(array()) : MelKit::poster_cell(array('img' => MEL_OC_STUB_IMG));
        elseif ($cast)
            $out[$i] = MelKit::person(array('img' => $items[$i]['photo'], 'name' => $items[$i]['name'],
                'role' => $items[$i]['role']));
        else
            $out[$i] = mel_oc_poster_cell($items[$i], $on && $i === $k, array('mark' => $i === $cur ?
                mel_tr($c['ui'], $c['tile']['type'] === 'series' ? 'card_this_series' : 'card_this_movie') : ''));
    }
    return $out;
}

// The cell of the poster of tile $t (MelKit::poster_cell, a row of the card, a shelf of the page of a person): the
// poster of the catalog, its IMDb rating with "Рейтинг IMDb на постерах" on, the disk with a copy on the disk, the marks
// of the history of its card (mel_pg_tile_badge, as on the wall of «Что посмотреть»; owner 22.12.2026), its title
// (lit with $lit), its year; $more over those (mark, year).
/**
 * @param MelCatTile $t
 * @param bool $lit
 * @param array{mark?: string, year?: string} $more
 * @return MelKitItem
 */
function mel_oc_poster_cell($t, $lit, $more = array())
{
    return MelKit::poster_cell($more + array('img' => mel_catv_poster($t), 'disk' => mel_lib_tile_has($t),
        'rating' => Mel::$settings['cat_rating'] ? mel_catv_rate_text($t['imdbRating']) : '', 'title' => mel_clean($t['name']),
        'year' => $t['year'], 'lit' => $lit, 'marks' => mel_pg_marks(mel_pg_tile_badge($t))));
}

// The head of a row over its strip (MelKit::row_head of the columns 1-12, no hint), built once with a title of one
// line: what each head is as high as (its group, mel_oc_row_hd) - its height and the bands of its line from its top
// (from the top of its box, MelKit::bands: where an edge of the window stands over it).
/**
 * @return array{int, list<array{int, int}>}
 */
function mel_oc_row_hd_h()
{
    static $out = null;
    if ($out === null)
    {
        $h = MelKit::untraced(array('MelKit', 'row_head'), array('Й', '', mel_oc_row_w()));
        $b = array();
        foreach (MelKit::bands($h) as $x)
            $b[] = array($x[0] - $h['top'], $x[1] - $h['top']);
        $out = array($h['bottom'] - $h['top'], $b);
    }
    return $out;
}

// The head of row $id of card $c of layout $l (its title and what goes grey after it, mel_oc_row_head), the group
// <id>hd of one height (mel_oc_row_hd_h): empty for the first row of a movie on its first screen ($first) - its head
// is on the page of that screen, with the hint of what DOWN shows (mel_oc_kit_page).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param string $id
 * @param bool $first
 * @return MelKitItem
 */
function mel_oc_row_hd($c, $l, $id, $first)
{
    $w = mel_oc_row_w();
    list($hh) = mel_oc_row_hd_h();
    list($title, $rest) = mel_oc_row_head($c, $id);
    $it = $first && $l['kind'] === 'movie' && $l['rows'][1] === $id ? MelKit::image('', $w, 0) :
        MelKit::row_head($title, '', $w, $rest);
    return MelKit::group("{$id}hd", $it, array('w' => $w, 'h' => $hh));
}

// The strips $strips laid one under the other in "down" from the line top, the head of each (mel_oc_row_hd) -s- its
// strip, l to the next, and "About" ($about, mel_oc_about; null none) l under the last, as mel_oc_rows lays them ->
// MelOcStack: rows, the rows by their stops (1..); strips, the strips by their ids; at, where each starts by its id (y
// its head, sy its strip, bands those of the lines of both from the tops of their boxes, MelKit::cell_bands); about,
// "About" (null none: head the top of its head - the stop of "About" and the shift of "down" of "About" alone are of
// it -, its bands); gaps, the gaps of the blocks of the place - by the order of the blocks of mel_oc_rows and of the
// page of a person (a head and a strip each, then "About"): a third kind of block is laid here and there alike.
/**
 * @param list<MelKitStrip> $strips
 * @param MelKitItem|null $about
 * @return MelOcStack
 */
function mel_oc_stack($strips, $about = null)
{
    list($hh, $hb) = mel_oc_row_hd_h();
    $y = MelKit::grid_line('wide', 'top');
    $rows = array();
    $out = array();
    $at = array();
    $gaps = array();
    foreach ($strips as $s)
    {
        if ($gaps)
            $gaps[] = 'l';
        $gaps[] = 's';
        $sy = $y + $hh + MEL_K_GAP_S;
        $b = array();
        foreach ($hb as $x)
            $b[] = array($y + $x[0], $y + $x[1]);
        foreach (MelKit::cell_bands(mel_oc_row_kind($s)) as $x)
            $b[] = array($sy + $x[0], $sy + $x[1]);
        $rows[count($rows) + 1] = $s['id'];
        $out[$s['id']] = $s;
        $at[$s['id']] = array('y' => $y, 'sy' => $sy, 'bands' => $b);
        $y = $sy + $s['ch'] + MEL_K_GAP_L;
    }
    $ab = null;
    if ($about)
    {
        if ($gaps)
            $gaps[] = 'l';
        $ab = array('head' => $y, 'bands' => array());
        foreach (MelKit::bands($about) as $x)
            $ab['bands'][] = array($y + $x[0] - $about['top'], $y + $x[1] - $about['top']);
    }
    return array('rows' => $rows, 'strips' => $out, 'at' => $at, 'about' => $ab, 'gaps' => $gaps);
}

// The rows of layout $l of card $c at place $pos, the components of "down" (a page of the kit, its place "rows" from
// the line top, the columns 1-12): each the head (mel_oc_row_hd) -s- its strip (MelKit::strip: the cells of its window
// round the cell in focus, mel_oc_win; the ring round it at the stop of the row), then "About" of the layout, by the
// gaps of mel_oc_stack. The page is in "down", which moves in the window (mel_oc_stops): its lines move with it (a page
// in the frame scroll).
/**
 * @param MelOcCard $c
 * @param MelOcLayout $l
 * @param MelOcPos $pos
 * @return list<MelGcComp>
 */
function mel_oc_rows($c, $l, $pos)
{
    if (!$l['strips'] && !$l['about'])
        return array();
    mel_lib_tile_start();
    $blocks = array();
    foreach ($l['strips'] as $id => $s)
    {
        $on = mel_oc_strip_on($l, $pos) === $id;
        $k = mel_oc_row_k($s, $pos);
        $off = mel_oc_row_off($s, $pos);
        list($lo, $hi) = mel_oc_win($s, $off);
        $blocks[] = mel_oc_row_hd($c, $l, $id, $pos['z'] !== 'down');
        $blocks[] = MelKit::strip($s, mel_oc_row_cells($c, $s, $lo, $hi, $k, $on), $k, $on, $off);
    }
    if ($l['about'])
        $blocks[] = $l['about'];
    $pg = MelKit::page('wide', 'dn', array(), array(array('id' => 'rows', 'cols' => array(1, 12), 'gap' => $l['gaps'],
        'blocks' => $blocks)), 'scroll');
    return $pg['defs'];
}

// The changes of the rows from place $old to $new: of each strip (mel_oc_strip_step: the panel, the ring, the window of
// its cells; of a row of posters the titles of the cells of the old and the new focus; its left slot at $old not known,
// mel_oc_off_sure: the panel anew), the head of the first row of a movie as the first screen comes or goes
// (mel_oc_row_hd).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $old
 * @param MelOcPos $new
 * @return list<MelGcChange>
 */
function mel_oc_rows_changes($c, $l, $old, $new)
{
    $ch = array();
    $first = $new['z'] !== 'down';
    foreach ($l['strips'] as $id => $s)
    {
        $on = mel_oc_strip_on($l, $new) === $id;
        $k = mel_oc_row_k($s, $new);
        $cells = function ($lo, $hi) use ($c, $s, $k, $on) {
            return mel_oc_row_cells($c, $s, $lo, $hi, $k, $on);
        };
        $ok = mel_oc_row_k($s, $old);
        $was = array('i' => mel_oc_off_sure($s, $ok, $old) ? $ok : null, 'on' => mel_oc_strip_on($l, $old) === $id,
            'off' => mel_oc_row_off($s, $old));
        $at = array('i' => $k, 'on' => $on, 'off' => mel_oc_row_off($s, $new));
        $ch = array_merge($ch, mel_oc_strip_step($s, $was, $at, $cells, mel_oc_row_kind($s) === 'poster' && $id !== 'w'));
        if ($first !== ($old['z'] !== 'down') && $l['kind'] === 'movie' && $l['rows'][1] === $id)
            $ch[] = mel_gc_change("{$id}hd", null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_oc_row_hd($c, $l, $id, $first),
                "{$id}hd"));
    }
    return $ch;
}

// "About" of card $c under its rows (c6 below_cast; a series alike, T1 of c7): the head ("О фильме" / "О сериале",
// MelKit::row_head of the columns 1-12) -m- from one top (hang) the column of the text - the tagline (text 3) -s- the
// description whole (text 2, MEL_K_STEP_CARD_DESC a line), MEL_K_PX_CARD_DESC, MEL_K_CARD_TEXT_W wide - and from
// column 8 to the right margin the pairs (a label MEL_K_PX_CAPTION text 3 -xs- its value MEL_K_PX_SECONDARY text 1 in 2
// lines at most, m apart; one with no value not there): first the original title when it differs from the name (as
// in 0.75), then of a movie the director, the writers, the release, the countries, the studios (c6), of a series the
// creators, the first episode, the status, the networks, the countries (c7 text_T1_about_series); m from the column of the text to column 8 (till). Of the meta, the description of the
// tile without it (the countries alone of the pairs); nothing to show: null.
/**
 * @param MelOcCard $c
 * @return MelKitItem|null
 */
function mel_oc_about($c)
{
    $m = $c['meta'];
    $lang = $c['ui'];
    $series = $c['tile']['type'] === 'series';
    $desc = mel_oc_desc($c);
    $tagline = $m ? $m['tagline'] : '';
    $countries = array('card_countries', implode(', ', mel_oc_countries($c)));
    $rows = array($countries);
    if ($m && $series)
        $rows = array(array('card_creator', implode(', ', mel_cm_names_of($m['creators']))),
            array('card_first_aired', mel_oc_date($m['released'], $lang)),
            array('card_status', $m['status'] !== '' ? mel_tr($lang, "card_status_{$m['status']}") : ''),
            array('card_networks', implode(', ', $m['networks'])), $countries);
    elseif ($m)
        $rows = array(array('card_director', implode(', ', mel_cm_names_of($m['directors']))),
            array('card_writers', implode(', ', mel_cm_names_of($m['writers']))),
            array('card_released', mel_oc_date($m['released'], $lang)), $countries,
            array('card_studios', implode(', ', $m['studios'])));
    if ($m && $m['original'] !== '' && $m['original'] !== $c['tile']['name'])
        array_unshift($rows, array('card_original', $m['original']));
    $ls = MEL_K_STEP_CARD_DESC - MEL_K_PX_CARD_DESC;
    $text = array();
    $o = array('w' => MEL_K_CARD_TEXT_W, 'ls' => $ls);
    if ($tagline !== '')
        $text[] = MelKit::text($tagline, MEL_K_PX_CARD_DESC, MEL_K_C_TEXT3, $o + array('lines' => 2));
    if ($desc !== '')
        $text[] = MelKit::text($desc, MEL_K_PX_CARD_DESC, MEL_K_C_TEXT2, $o + array('lines' => 999));
    $body = mel_oc_pairs_body($lang, $text ? MelKit::stack($text, 's', 'about text') : null, $rows);
    if (!$body)
        return null;
    return MelKit::stack(array(MelKit::row_head(mel_tr($lang, $series ? 'card_about_series' : 'card_about_movie'), '',
        mel_oc_row_w()), $body), 'm', 'about');
}

// The description of the title of card $c, one for its block C1, "About" and the window of the full text
// (view_card_text.php): of its tile, as the info panel of the catalog shows it (the paragraph does not change on the way
// in, round c4); of the meta with none there, or when the tile is cut ("..." at its end, mel_cut: MEL_CAT_DESC_MAX at
// most) and the meta starts with the part before them (the meta keeps MEL_CM_DESC_MAX).
/**
 * @param MelOcCard $c
 * @return string
 */
function mel_oc_desc($c)
{
    $t = $c['tile']['description'];
    $m = $c['meta'] ? $c['meta']['description'] : '';
    $p = substr($t, -3) === '...' ? rtrim(mb_substr($t, 0, mb_strlen($t, 'UTF-8') - 3, 'UTF-8')) : '';
    if ($t === '' || ($m !== '' && $p !== '' && strpos($m, $p) === 0))
        return $m;
    return $t;
}

// The pairs of $rows (array(the key of the label, the value: a text, or its lines) each) in a column $pw wide: a label
// MEL_K_PX_CAPTION text 3 -xs- its value MEL_K_PX_SECONDARY text 1 in 2 lines at most (MEL_K_STEP_CARD_DESC a line), m
// apart; one with no value not there. A stack of the kit; null with none (mel_oc_pairs_body; the head of a person,
// view_person.php).
/**
 * @param string $lang
 * @param list<array{string, string|list<string>}> $rows
 * @param int $pw
 * @return MelKitItem|null
 */
function mel_oc_pairs($lang, $rows, $pw)
{
    $ls = MEL_K_STEP_CARD_DESC - MEL_K_PX_CARD_DESC;
    $pairs = array();
    foreach ($rows as $r)
    {
        if ($r[1] !== '' && $r[1] !== array())
            $pairs[] = MelKit::stack(array(MelKit::text(mel_tr($lang, $r[0]), MEL_K_PX_CAPTION, MEL_K_C_TEXT3),
                MelKit::text($r[1], MEL_K_PX_SECONDARY, MEL_K_C_TEXT1, array('w' => $pw, 'lines' => 2, 'ls' => $ls))),
                'xs', 'pair');
    }
    return $pairs ? MelKit::stack($pairs, 'm', 'pairs') : null;
}

// The body of "About": $left (null: none) in a place from the left margin till column 8 less m, m apart the pairs of
// $rows (mel_oc_pairs) from column 8 to the right margin. A row of the kit, both hung from its top; null with neither.
/**
 * @param string $lang
 * @param MelKitItem|null $left
 * @param list<array{string, string}> $rows
 * @return MelKitItem|null
 */
function mel_oc_pairs_body($lang, $left, $rows)
{
    $col = 8;
    list(, $tw) = MelKit::till('wide', $col, 'm');
    list(, $pw) = MelKit::span('wide', $col, MEL_K_GRID_COLS - $col + 1);
    $pairs = mel_oc_pairs($lang, $rows, $pw);
    if (!$left && !$pairs)
        return null;
    $cols = array(MelKit::hang(MelKit::cell($left, $tw)));
    if ($pairs)
        $cols[] = MelKit::hang($pairs);
    return MelKit::row($cols, 'm', 'pairs body');
}

// --- The head of the poster in focus.

// The block C1 of the head of the poster of tile $t in interface $lang (mel_oc_ri_page; the cut of the window of the
// full text, mel_oc_text_on): mel_catv_c1 of the tile as the first screen of its own card (owner 19.12.2026) - «В ролях»
// and the names of its cast that fit (MelKit::facts), the description in 3 lines, in 4 with no cast -, the description
// offered whole by INFO (full).
/**
 * @param MelCatTile $t
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_oc_ri_c1($t, $lang)
{
    return mel_catv_c1($t, $lang, array('full' => true));
}

// The places of the head of tile $t in interface $lang (null: none, the block C1 empty - its group as high): those of
// the first screen of a card (mel_catv_c1_places, as mel_oc_kit_page), the title with no Russian logo (the background
// of mel_oc_bg has it baked in, mel_catv_card) and its English name, the block C1 of mel_oc_ri_c1 (MelKit::facts) - no
// buttons, history or copy on the disk.
/**
 * @param MelCatTile|null $t
 * @param string $lang
 * @return list<array<string, mixed>>
 */
function mel_oc_ri_places($t, $lang)
{
    $card = mel_catv_card($t, true);
    return mel_catv_c1_places($t ? mel_clean($t['name']) : '', $t ? $t['englishTitle'] : '', $card['logo'],
        MelKit::facts('ri_facts', $t ? mel_oc_ri_c1($t, $lang) : array()));
}

// The head of a poster at the stop of its row (owner 19.12.2026: the first screen of its own card over the row, B5 of
// experiments/similar_bg_probe), a wide page "ri" over the window of the places of mel_oc_ri_places of tile $t; $t
// null: the places there, empty (no poster in focus) - no title, the block C1 a group of none as high (MelKit::facts).
/**
 * @param MelCatTile|null $t
 * @param string $lang
 * @return MelKitItem
 */
function mel_oc_ri_page($t, $lang)
{
    return MelKit::page('wide', 'ri', array(), mel_oc_ri_places($t, $lang));
}

// The head of the poster in focus at place $pos of layout $l of card $c (mel_oc_ri_tile, mel_oc_ri_page), the places
// empty with none.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelKitItem
 */
function mel_oc_tile_head($c, $l, $pos)
{
    return mel_oc_ri_page(mel_oc_ri_tile($c, $l, $pos), $c['ui']);
}

// The tile of the poster in focus at place $pos of layout $l of card $c, whose head is shown (mel_oc_ri_of), null none.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelCatTile|null
 */
function mel_oc_ri_tile($c, $l, $pos)
{
    $at = mel_oc_ri_of($l, $pos);
    $items = $at ? mel_oc_row_items($c, $at[0]) : array();
    return $at && isset($items[$at[1]]) ? $items[$at[1]] : null;
}

// Where the head of a poster ends on the screen (the bottom of its place c1: the block C1 is of one height whatever the
// title, mel_oc_ri_places - the empty head of mel_oc_ri_page too), built once: the top of the window at the stop of a
// row of posters, the head of the row l under it (mel_oc_stops).
/**
 * @return int
 */
function mel_oc_ri_bottom()
{
    static $y = null;
    if ($y === null)
    {
        /** @var MelKitItem $pg */
        $pg = MelKit::untraced('mel_oc_ri_page', array(null, 'en'));
        $o = $pg['origins'][MelKit::place_id('ri', 'c1')];
        $y = $o[2];
    }
    return $y;
}

// The changes of the head that follows the focus from place $old to $new, in the same call as the row moves: the head
// of the poster in focus (mel_oc_ri_tile, mel_oc_ri_changes).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $old
 * @param MelOcPos $new
 * @return list<MelGcChange>
 */
function mel_oc_head_changes($c, $l, $old, $new)
{
    if (mel_oc_ri_of($l, $new) === mel_oc_ri_of($l, $old))
        return array();
    return mel_oc_ri_changes(mel_oc_ri_tile($c, $l, $new), $c['ui']);
}

// The changes of the head to that of tile $t in interface $lang (mel_oc_ri_page; null: empty): the children of each of
// its places.
/**
 * @param MelCatTile|null $t
 * @param string $lang
 * @return list<MelGcChange>
 */
function mel_oc_ri_changes($t, $lang)
{
    $pg = mel_oc_ri_page($t, $lang);
    $ch = array();
    foreach (array_keys($pg['origins']) as $id)
        $ch[] = mel_gc_change($id, null, GCOMP_TRANSITION_NONE, MelKit::kids($pg, $id));
    return $ch;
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
// (i), whether the focus is on the strip (on) and the cell at the left slot (off, MelKit::strip_off: the panel and the
// window of the cells stand by it); i null of $old - the panel holds another strip (another season). One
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
 * @param array{i: int|null, on: bool, off: int} $old
 * @param array{i: int, on: bool, off: int} $new
 * @param callable(int, int): array<int, MelKitItem> $cells_fn
 * @param bool $lit
 * @return list<MelGcChange>
 */
function mel_oc_strip_step($s, $old, $new, $cells_fn, $lit = false)
{
    $ch = array();
    $i = $new['i'];
    $off = $new['off'];
    list($lo, $hi) = mel_oc_win($s, $off);
    $st = MelKit::strip_panel_id($s);
    $moved = false;
    $smooth = false;
    $oi = $old['i'];
    $ooff = $oi === null ? 0 : $old['off'];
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
                $ch[] = mel_gc_change($id, null, GCOMP_TRANSITION_NONE, MelKit::kids(MelKit::strip_cells($s,
                    call_user_func($cells_fn, $k, $k)), $id));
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
