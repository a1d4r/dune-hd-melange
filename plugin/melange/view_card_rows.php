<?php
// The rows of the own card (view_card.php) at the bottom of its first screen and in "down": the
// cast and the rows of posters (similar titles, the movies of a franchise, mel_cm_posters) - their
// items, their strips laid one under the other, drawn and changed as the focus moves; over a row
// of posters at its stop the header of the poster in focus (mel_oc_ri); the stop of
// the same row on a screen laid out anew (mel_oc_stop_of); ENTER on a person or a poster; the timer
// asking the rows of posters (mel_oc_load).
// Needs view_card.php (the card, its layout and place), view_card_row.php (the strip, its cells),
// card_meta.php, catalog_card.php, view_person.php, gcomps.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// --- The cast.

// The people of the row of card $c, CAST_MAX at most: the creators first (of a movie its
// directors, of a series its creators) with the role "Режиссёр" ("Создатель"), then the actors
// with the first not empty part of a role "A / B"; one who is both - once, among the creators
// (the same id of TMDB; one of them without it: the same name). -> array(them, how many of them
// are creators).
/**
 * @param MelOcCard $c
 * @return array{list<MelCardCredit>, int}
 */
function mel_oc_people($c)
{
    $m = $c['meta'];
    if (!$m)
        return array(array(), 0);
    $series = $c['tile']['type'] === 'series';
    $label = mel_tr($c['ui'], $series ? 'card_creator' : 'card_director');
    $out = array();
    $nc = 0;
    foreach (array($series ? $m['creators'] : $m['directors'], $m['cast']) as $k => $list)
    {
        foreach ($list as $p)
        {
            $p['role'] = $k === 0 ? $label : mel_oc_first_role($p['role']);
            $dup = false;
            foreach ($out as $q)
                $dup = $dup || ($p['tmdb'] !== '' && $q['tmdb'] !== '' ? $p['tmdb'] === $q['tmdb'] : $p['name'] === $q['name']);
            if (!$dup)
                $out[] = $p;
        }
        if ($k === 0)
            $nc = count($out);
    }
    return array(array_slice($out, 0, MEL_OC_CAST_MAX), min($nc, MEL_OC_CAST_MAX));
}

// Of a role "A / B / C" its first not empty part.
/**
 * @param string $role
 * @return string
 */
function mel_oc_first_role($role)
{
    foreach (preg_split('~(?:^|\s)/(?:\s|$)~', $role) as $r)
    {
        if (($r = mel_clean($r)) !== '')
            return $r;
    }
    return '';
}

// The strip of the cast of $n people, $nc of them creators (a line after them), its title at the
// top of "down" (mel_oc_stack lays it): photos PHOTO_STEP apart, the frame round the photo;
// CAST_VIS whole, the frame up to the last but one, then the row. Id "c".
/**
 * @param int $n
 * @param int $nc
 * @return MelOcStrip
 */
function mel_oc_cast_strip($n, $nc)
{
    return array('n' => $n, 'nc' => $nc, 'w' => MEL_OC_PHOTO_W, 'h' => MEL_OC_PHOTO_H, 'cw' => MEL_OC_NAME_W, 'ch' => MEL_OC_CAST_H,
        'step' => MEL_OC_PHOTO_STEP, 'div' => MEL_OC_CAST_DIV, 'vis' => MEL_OC_CAST_VIS, 'lead' => MEL_OC_CAST_VIS - 2,
        'x' => MEL_CATV_CARD_X, 'y' => MEL_OC_DOWN_Y + MEL_OC_ROW_HEAD, 'id' => 'c');
}

// The strips of the rows ($strips, in their order) laid in "down" one under the other from DOWN_Y,
// ROW_GAP apart, the title of each ROW_HEAD over its items. -> array(the rows by their stops (1..),
// the strips by their ids, the y of what goes under them).
/**
 * @param list<MelOcStrip> $strips
 * @return array{array<int, string>, array<string, MelOcStrip>, int}
 */
function mel_oc_stack($strips)
{
    $y = MEL_OC_DOWN_Y;
    $rows = array();
    $out = array();
    foreach ($strips as $s)
    {
        $s['y'] = $y + MEL_OC_ROW_HEAD;
        $rows[count($rows) + 1] = $s['id'];
        $out[$s['id']] = $s;
        $y = $s['y'] + $s['ch'] + MEL_OC_ROW_GAP;
    }
    return array($rows, $out, $y);
}

// The strip in focus at place $pos: the one of its stop of the page (rows of the layout), '' for none.
/**
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return string
 */
function mel_oc_strip_on($l, $pos)
{
    return $pos['z'] === 'down' && isset($l['rows'][$pos['p']]) ? $l['rows'][$pos['p']] : '';
}

// The item of strip $id at place $pos (its memory, mel_oc_pos), 0 for none.
/**
 * @param MelOcPos $pos
 * @param string $id
 * @return int
 */
function mel_oc_strip_k($pos, $id)
{
    return isset($pos['r'][$id]) ? $pos['r'][$id] : 0;
}

// The colour of a name: white; the row in focus, grey but the one of the focus.
/**
 * @param bool $on
 * @param bool $lit
 * @return string
 */
function mel_oc_name_color($on, $lit)
{
    return !$on || $lit ? MEL_GC_TEXT : MEL_GC_TEXT2;
}

// The name of person $p in 2 lines, in its panel "pn<i>".
/**
 * @param MelCardCredit $p
 * @param string $color
 * @return list<array<string, mixed>>
 */
function mel_oc_cast_names($p, $color)
{
    $parts = explode(' ', $p['name'], 2);
    $d = array();
    foreach (array($parts[0], isset($parts[1]) ? $parts[1] : '') as $k => $s)
    {
        if (($s = mel_gc_cut_w(mel_clean($s), 24, MEL_OC_NAME_W)) !== '')
            $d[] = mel_oc_label(0, MEL_OC_CAP_LH * $k, MEL_OC_NAME_W, $s, 24, $color);
    }
    return $d;
}

// Person $p at $i in the strip ("p<i>"): the photo (none: the initials), the name, the role grey in
// 2 lines.
/**
 * @param int $i
 * @param int $x
 * @param MelCardCredit $p
 * @param string $color
 * @return MelGcComp
 */
function mel_oc_cast_cell($i, $x, $p, $color)
{
    $d = array(mel_gc_rect(mel_gc_at(MEL_OC_PHOTO_W, MEL_OC_PHOTO_H, 0, 0), MEL_OC_NO_PHOTO));
    if ($p['photo'] !== '')
        $d[] = mel_gc_image(mel_gc_at(MEL_OC_PHOTO_W, MEL_OC_PHOTO_H, 0, 0), $p['photo']);
    else
        $d[] = mel_oc_label(0, 40, MEL_OC_PHOTO_W, mel_oc_initials($p['name']), 48, MEL_GC_DIM,
            array(GCompTtfLabelDef::halign => HALIGN_CENTER));
    $d[] = mel_gc_panel("pn$i", mel_gc_at(MEL_OC_NAME_W, 60, 0, MEL_OC_NAME_DY), mel_oc_cast_names($p, $color));
    foreach (mel_gc_wrap($p['role'], 24, MEL_OC_NAME_W, 2, true) as $k => $s)
        $d[] = mel_oc_label(0, MEL_OC_NAME_DY + (2 + $k) * MEL_OC_CAP_LH, MEL_OC_NAME_W, $s, 24, MEL_GC_DIM);
    return mel_gc_panel("p$i", mel_gc_at(MEL_OC_NAME_W, MEL_OC_CAST_H, $x, 0), $d);
}

// The rows of posters of card $c (mel_cm_posters) by their ids, in their order on the page: tiles,
// nc (before the line), cur (the index of the movie of the card, -1 for none), the title and what
// goes grey after it. A franchise of PARTS_IN at most with similar titles: first in "s" "Части
// франшизы и похожие" after a line; else its own row "f" ("Части франшизы · Дюна · 2 фильма")
// and "s" "Похожие" under it. Some still asked (wait): the stubs "w" ("Части франшизы" while the
// franchise is asked or its few parts may go in it; "Похожие" when it came with none or failed),
// under the long franchise if it came.
/**
 * @param MelOcCard $c
 * @return array<string, array{tiles: list<MelCatTile>, nc: int, cur: int, title: string, rest: string}>
 */
function mel_oc_poster_rows($c)
{
    $m = $c['posters'];
    $ui = $c['ui'];
    $np = count($m['parts']);
    $short = $np > 0 && $np <= MEL_OC_PARTS_IN;
    $rows = array();
    // The similar ones are asked last: none known while some are asked.
    if ($short && $m['sim'])
        return array('s' => array('tiles' => array_merge($m['parts'], $m['sim']), 'nc' => $np, 'cur' => $m['cur'],
            'title' => mel_tr($ui, 'card_parts_sim'), 'rest' => ''));
    if ($np > 0 && (!$short || !$m['wait']))
    {
        $n = $np . ' ' . mel_gc_plural($ui, $np, 'card_movies');
        $rows['f'] = array('tiles' => $m['parts'], 'nc' => 0, 'cur' => $m['cur'], 'title' => mel_tr($ui, 'card_parts'),
            'rest' => $m['coll'] !== '' ? "{$m['coll']} · $n" : $n);
    }
    if ($m['sim'])
        $rows['s'] = array('tiles' => $m['sim'], 'nc' => 0, 'cur' => -1, 'title' => mel_tr($ui, 'card_sim'), 'rest' => '');
    if ($m['wait'])
    {
        $parts = $c['meta'] && $c['meta']['collection']['id'] !== '' && !isset($rows['f']) &&
            ($np > 0 || $m['wait'][0] === 'parts');
        $rows['w'] = array('tiles' => array(), 'nc' => 0, 'cur' => -1, 'title' => mel_tr($ui, $parts ? 'card_parts' : 'card_sim'),
            'rest' => '');
    }
    return $rows;
}

// The items of row $id of card $c: the people of the cast ("c", mel_oc_people), the tiles of a row
// of posters (mel_oc_poster_rows).
/**
 * @param MelOcCard $c
 * @param string $id
 * @return list<mixed>
 */
function mel_oc_row_items($c, $id)
{
    if ($id !== 'c')
    {
        $rows = mel_oc_poster_rows($c);
        return isset($rows[$id]) ? $rows[$id]['tiles'] : array();
    }
    list($people) = mel_oc_people($c);
    return $people;
}

// The colour of the name of item $i of row $s, item $k in focus, the row in focus ($on): the cast
// white, the row in focus grey but the one of the focus (mel_oc_name_color); a poster grey, white
// in focus; the stubs (no names) grey.
/**
 * @param MelOcStrip $s
 * @param int $i
 * @param int $k
 * @param bool $on
 * @return string
 */
function mel_oc_row_color($s, $i, $k, $on)
{
    if ($s['id'] !== 'c')
        return $on && $i === $k && $s['id'] !== 'w' ? MEL_GC_TEXT : MEL_GC_TEXT2;
    return mel_oc_name_color($on, $i === $k);
}

// The title of row $id of card $c and what goes grey after it ('' none): "В ролях", of a row of
// posters as mel_oc_poster_rows.
/**
 * @param MelOcCard $c
 * @param string $id
 * @return array{string, string}
 */
function mel_oc_row_head($c, $id)
{
    if ($id === 'c')
        return array(mel_tr($c['ui'], 'card_cast'), '');
    $rows = mel_oc_poster_rows($c);
    return isset($rows[$id]) ? array($rows[$id]['title'], $rows[$id]['rest']) : array('', '');
}

// The bands of the ink of the lines under the items of row $s (mel_oc_band): the names and the
// roles of the cast (mel_oc_cast_cell), 4 lines; the titles of the posters in 1 or 2 lines and the
// year under them (mel_oc_poster_titles).
/**
 * @param MelOcStrip $s
 * @return list<array{int, int}>
 */
function mel_oc_row_bands($s)
{
    $b = array();
    $y = $s['id'] === 'c' ? $s['y'] + MEL_OC_NAME_DY : $s['y'] + MEL_OC_POSTER_H + MEL_OC_POSTER_CAP_DY;
    $lh = MEL_OC_CAP_LH;
    $gap = MEL_OC_CAP_GAP;
    foreach ($s['id'] === 'c' ? array(0, $lh, 2 * $lh, 3 * $lh) : array(0, $lh, $lh + $gap, 2 * $lh + $gap) as $dy)
        $b[] = mel_oc_band($y + $dy, 24);
    return $b;
}

// The titles under tile $t of a row of posters in $color: its name, its year.
/**
 * @param MelCatTile $t
 * @param string $color
 * @param bool $on
 * @return list<MelGcComp>
 */
function mel_oc_tile_titles($t, $color, $on)
{
    return mel_oc_poster_titles($t['name'], $t['year'] !== '' ? array($t['year']) : array(), $color, $on);
}

// Item $i of $items of row $s, its name in $color: a person (mel_oc_cast_cell); a poster
// (mel_oc_poster_cell), the movie of the card ($cur) darkened, "Этот фильм" over it; a stub of the
// row "w" (mel_oc_poster_stub).
/**
 * @param MelOcStrip $s
 * @param list<mixed> $items
 * @param int $i
 * @param string $color
 * @param bool $on
 * @param int $cur
 * @param string $ui
 * @return MelGcComp
 */
function mel_oc_row_cell($s, $items, $i, $color, $on, $cur, $ui)
{
    if ($s['id'] === 'c')
        return mel_oc_cast_cell($i, mel_oc_strip_x($s, $i), $items[$i], $color);
    if ($s['id'] === 'w')
        return mel_oc_poster_stub($s, $i);
    $over = array();
    if ($i === $cur)
        $over = array(mel_gc_rect(mel_gc_at(MEL_OC_POSTER_W, MEL_OC_POSTER_H, 0, 0), MEL_OC_THIS),
            mel_oc_label(0, intval((MEL_OC_POSTER_H - MEL_CATV_LINE_H) / 2), MEL_OC_POSTER_W, mel_tr($ui, 'card_this_movie'),
                MEL_CATV_LINE_PX, MEL_GC_TEXT, array(GCompTtfLabelDef::halign => HALIGN_CENTER)));
    return mel_oc_poster_cell($s, $i, $items[$i], mel_oc_tile_titles($items[$i], $color, $on), $over);
}

// The change of the name of item $i of $items of row $s to $color.
/**
 * @param MelOcStrip $s
 * @param list<mixed> $items
 * @param int $i
 * @param string $color
 * @param bool $on
 * @return MelGcChange
 */
function mel_oc_row_name($s, $items, $i, $color, $on)
{
    if ($s['id'] !== 'c')
        return mel_gc_change("{$s['id']}n$i", null, GCOMP_TRANSITION_NONE, mel_oc_tile_titles($items[$i], $color, $on));
    return mel_gc_change("pn$i", null, GCOMP_TRANSITION_NONE, mel_oc_cast_names($items[$i], $color));
}

// The title of row $id of card $c with layout $l (mel_oc_row_title, at the top of its panel): TITLE_W
// at most; of the first row on the first screen ($first) tw of the layout, before the hint of what
// DOWN shows - it is not in "down"; tw 0 none there (a movie: the head is on the page of its first screen,
// mel_oc_kit_page).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param string $id
 * @param bool $first
 * @return list<MelGcComp>
 */
function mel_oc_row_titles($c, $l, $id, $first)
{
    $one = $first && $l['rows'][1] === $id;
    if ($one && $l['tw'] <= 0)
        return array();
    list($title, $rest) = mel_oc_row_head($c, $id);
    return mel_oc_row_title(0, $title, $rest, $one ? $l['tw'] : MEL_OC_TITLE_W);
}

// The rows of the layout of card $c at place $pos, each at the y of its strip in "down": the title
// ("<id>head", mel_oc_row_titles), the items
// (mel_oc_row_items) in a clip ("<id>cl") from the left edge of the screen to the right edge (the
// one after the last whole peeks there), the strip moved as
// mel_oc_strip_at; the frame of the focus (shown at the stop of the row).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return list<array<string, mixed>>
 */
function mel_oc_rows($c, $l, $pos)
{
    $d = array();
    $posters = mel_oc_poster_rows($c);
    mel_lib_tile_start();
    foreach ($l['strips'] as $id => $s)
    {
        $items = mel_oc_row_items($c, $id);
        $y = $s['y'] - MEL_OC_ROW_HEAD;
        $on = mel_oc_strip_on($l, $pos) === $id;
        list($k) = mel_oc_strip_at($s, mel_oc_strip_k($pos, $id));
        $cur = isset($posters[$id]) ? $posters[$id]['cur'] : -1;
        $cells = array();
        for ($i = 0; $i < $s['n']; $i++)
            $cells[] = mel_oc_row_cell($s, $items, $i, mel_oc_row_color($s, $i, $k, $on), $on && $i === $k, $cur, $c['ui']);
        $d[] = mel_gc_panel("{$id}head", mel_gc_at(1920, MEL_CATV_LINE_H, 0, $y), mel_oc_row_titles($c, $l, $id, $pos['z'] !== 'down'));
        $d[] = mel_gc_panel("{$id}cl", mel_gc_at(1920, $s['ch'], 0, $s['y']),
            array(mel_oc_strip_panel($s, $k, $cells)), 0);
        $d[] = mel_oc_strip_frame($s, $k, $on);
    }
    return $d;
}

// The poster in focus at place $pos: array(the id of its row, its index) at the stop of a row of posters, null at
// another place and on the stubs.
/**
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return array{string, int}|null
 */
function mel_oc_ri_of($l, $pos)
{
    $id = mel_oc_strip_on($l, $pos);
    if ($id === '' || $id === 'c' || $id === 'w')
        return null;
    list($k) = mel_oc_strip_at($l['strips'][$id], mel_oc_strip_k($pos, $id));
    return array($id, $k);
}

// The header of the poster in focus at place $pos (mel_oc_ri_of), the children of the panel "ri" over the clip: its
// title (none without), the line of facts of the panel of the catalog (what the tile has: "Похожие" give no KP,
// length, age), its description in RI_LINES lines, "…" on the last; under them black over the clip (as the clip
// moves down to the stop the page goes under it); none for no poster in focus.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return list<MelGcComp>
 */
function mel_oc_ri($c, $l, $pos)
{
    $at = mel_oc_ri_of($l, $pos);
    $items = $at ? mel_oc_row_items($c, $at[0]) : array();
    if (!$at || !isset($items[$at[1]]))
        return array();
    $t = $items[$at[1]];
    $x0 = MEL_CATV_CARD_X;
    $d = array(mel_gc_rect(mel_gc_at(1920, MEL_OC_RI_Y - MEL_OC_INK, 0, 0), '#FF000000'));
    $name = mel_clean($t['name']);
    if ($name !== '')
        $d[] = mel_gc_cut(null, mel_gc_at(MEL_OC_TITLE_W, 66, $x0, MEL_OC_RI_TITLE_Y),
            mel_gc_cut_w($name, MEL_CATV_TITLE2_PX, MEL_OC_TITLE_W), MEL_CATV_TITLE2_PX, MEL_CATV_TITLE_COLOR);
    $facts = mel_catv_facts($t, $c['ui']);
    if ($facts)
        $d[] = mel_gc_panel('rif', mel_gc_at(MEL_CATV_PANE_W, MEL_OC_RI_DESC_Y, $x0, 0),
            mel_catv_facts_labels($facts, MEL_OC_RI_FACTS_Y));
    foreach (mel_gc_wrap(mel_clean($t['description']), MEL_CATV_LINE_PX, MEL_OC_TITLE_W, MEL_OC_RI_LINES, true) as $i => $line)
        $d[] = mel_oc_label($x0, MEL_OC_RI_DESC_Y + $i * MEL_OC_DESC_LH, MEL_OC_TITLE_W, $line, MEL_CATV_LINE_PX,
            MEL_CATV_TEXT_COLOR);
    return $d;
}

// The changes of the rows from place $old to $new: the strip and the frame (mel_oc_strip_changes),
// the names of the focus lit or dimmed (mel_oc_row_color: of the cast all of them as the row gets
// the focus or loses it); the titles anew as the first screen comes or goes (mel_oc_row_titles).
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
    foreach ($l['strips'] as $id => $s)
    {
        $items = mel_oc_row_items($c, $id);
        $on = mel_oc_strip_on($l, $new) === $id;
        $oon = mel_oc_strip_on($l, $old) === $id;
        list($k) = mel_oc_strip_at($s, mel_oc_strip_k($new, $id));
        list($ok) = mel_oc_strip_at($s, mel_oc_strip_k($old, $id));
        $ch = array_merge($ch, mel_oc_strip_changes($s, $ok, $k, $oon, $on));
        for ($i = 0; $i < $s['n']; $i++)
        {
            $color = mel_oc_row_color($s, $i, $k, $on);
            if ($color !== mel_oc_row_color($s, $i, $ok, $oon))
                $ch[] = mel_oc_row_name($s, $items, $i, $color, $on && $i === $k);
        }
        $first = $new['z'] !== 'down';
        if ($first !== ($old['z'] !== 'down'))
        {
            $head = mel_oc_row_titles($c, $l, $id, $first);
            if ($head !== mel_oc_row_titles($c, $l, $id, !$first))
                $ch[] = mel_gc_change("{$id}head", null, GCOMP_TRANSITION_NONE, $head);
        }
    }
    return $ch;
}

// --- The place of the focus.

// Stop $p of a screen laid out with rows $was (their ids by the stops, rs of mel_oc_state) -> the
// stop of the same place among $rows: a screen of the card shown before its rows of posters came
// (mel_oc_enter made it anew, Back came to the old screen, its timer got them) stays at its row, at
// its stop of "About" after the rows; the stubs (row "w"): the first row not among $was (came); a
// row gone, the stubs with none: $p.
/**
 * @param list<string> $was
 * @param array<int, string> $rows
 * @param int $p
 * @return int
 */
function mel_oc_stop_of($was, $rows, $p)
{
    if ($p < 1)
        return $p;
    if ($p > count($was))
        return $p - count($was) + count($rows);
    $came = $was[$p - 1] === 'w' ? array_diff($rows, $was) : array();
    if ($came)
        return intval(key($came));
    $q = array_search($was[$p - 1], $rows, true);
    return $q !== false ? intval($q) : $p;
}

// --- Keys.

// ENTER on person $k of the row of card $c ($key): with an id of TMDB its page (view_person.php)
// with the profession the row shows (a creator's, else "Актёр"); without, nothing.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param int $k
 * @return MelAction|null
 */
function mel_oc_person($key, $c, $k)
{
    list($people, $nc) = mel_oc_people($c);
    $p = isset($people[$k]) ? $people[$k] : null;
    mel_log("card: own $key: ENTER on person $k" . ($p && $p['tmdb'] !== '' ? ", tmdb:{$p['tmdb']}" : ', no id of TMDB'));
    if (!$p || $p['tmdb'] === '')
        return null;
    $job = $k < $nc ? $p['role'] : mel_tr($c['ui'], 'person_job_actor');
    return mel_pp_open($p, $job, $c['lang'], $c['ui']);
}

// ENTER on poster $k of row $id of card $c ($key): the own card of its title (mel_card_enter, as
// a tile of the catalog); on the movie of the card ("Этот фильм") nothing. Back comes to this
// card at the same poster (its sel_state).
/**
 * @param string $key
 * @param MelOcCard $c
 * @param string $id
 * @param int $k
 * @return MelAction|null
 */
function mel_oc_tile_enter($key, $c, $id, $k)
{
    $rows = mel_oc_poster_rows($c);
    if (!isset($rows[$id]['tiles'][$k]))
        return null;
    $t = $rows[$id]['tiles'][$k];
    $this_one = $k === $rows[$id]['cur'];
    mel_log("card: own $key: ENTER on $id $k, {$t['type']}:" . mel_cm_id($t) . ($this_one ? ', this movie' : ''));
    return $this_one ? null : mel_card_enter($t, $c['lang']);
}

// The timer of card $c ($key) shown with layout $l: the next of its rows of posters asked
// (mel_cm_posters_step, ROW_LIMIT s), the screen anew with it at the same place (its sel_state none:
// the place of the card), at the same row (mel_oc_stop_of): from the stubs to the first row that
// came, with none to the row after them. Nothing to ask (a screen of the stubs whose card went of memory and was made
// anew with the rows in memory, mel_oc_get): no request, the screen anew all the same, its stubs gone, no timer.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @return MelAction
 */
function mel_oc_load($key, $c, $l)
{
    if (!$c['posters']['wait'])
        return mel_replace_act("card:$key", $c['tile']['name']);
    $c['posters'] = mel_cm_posters_step($key, $c['tile'], $c['meta'], $c['posters'], MEL_CM_ROW_LIMIT, true);
    if ($c['pos']['z'] === 'down')
    {
        list($list) = mel_oc_strip_list($c);
        list($rows) = mel_oc_stack($list);
        $c['pos']['p'] = mel_oc_stop_of(array_values($l['rows']), $rows, $c['pos']['p']);
    }
    unset($c['nav']);
    MelOc::$cards[$key] = $c;
    return mel_replace_act("card:$key", $c['tile']['name']);
}
