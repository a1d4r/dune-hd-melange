<?php
// The rows of the own card (view_card.php) at the bottom of its first screen and in "down": the
// cast and the rows of posters (similar titles, the movies of a franchise, mel_cm_posters) - their
// items, titles and the strip in focus (their strips, cells and steps on the kit: view_card_rows_kit.php); the stop of
// the same row on a screen laid out anew (mel_oc_stop_of); ENTER on a person or a poster; the timer
// asking the rows of posters (mel_oc_load).
// Needs view_card.php (the card, its layout and place), view_card_rows_kit.php (the stack of the rows),
// card_meta.php, catalog_card.php, view_person.php.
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

// The rows of posters of card $c (mel_cm_posters) by their ids, in their order on the page: tiles,
// nc (before the line), cur (the index of the movie of the card, -1 for none), the title and what
// goes grey after it. A franchise of PARTS_IN at most with similar titles: first in "s" "Части
// франшизы и похожие" after a line; else its own row "f" ("Части франшизы · Дюна · 2 фильма"; of an anime with a
// series among them "Части франшизы · Блич · 6 частей") and "s" "Похожие" under it. Some still asked (wait): the
// stubs "w" ("Части франшизы" while the franchise is asked or its few parts may go in it; "Похожие" when it came
// with none or failed), under the long franchise if it came.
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
        $movies = true;
        foreach ($m['parts'] as $t)
            $movies = $movies && $t['type'] === 'movie';
        $n = $np . ' ' . mel_gc_plural($ui, $np, $movies ? 'card_movies' : 'card_part');
        $rows['f'] = array('tiles' => $m['parts'], 'nc' => 0, 'cur' => $m['cur'], 'title' => mel_tr($ui, 'card_parts'),
            'rest' => $m['coll'] !== '' ? "{$m['coll']} · $n" : $n);
    }
    if ($m['sim'])
        $rows['s'] = array('tiles' => $m['sim'], 'nc' => 0, 'cur' => -1, 'title' => mel_tr($ui, 'card_sim'), 'rest' => '');
    if ($m['wait'])
    {
        $parts = !isset($rows['f']) && ($np > 0 || $m['wait'][0] === 'parts');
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
    return array($id, mel_oc_row_k($l['strips'][$id], $pos));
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
// (mel_cm_posters_step, in its limit: mel_cm_posters_limit), the screen anew with it at the same place (its sel_state none:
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
    $c['posters'] = mel_cm_posters_step($key, $c['tile'], $c['meta'], $c['posters'],
        mel_cm_posters_limit($c['tile'], $c['meta'], $c['posters']), true);
    if ($c['pos']['z'] === 'down')
    {
        list($list) = mel_oc_strip_list($c);
        $st = mel_oc_stack($list);
        $c['pos']['p'] = mel_oc_stop_of(array_values($l['rows']), $st['rows'], $c['pos']['p']);
    }
    unset($c['nav']);
    MelOc::$cards[$key] = $c;
    return mel_replace_act("card:$key", $c['tile']['name']);
}
