<?php
// The wall of posters of the section "Коллекция" (view_coll.php; the screen of a franchise, view_coll_fr.php): its
// rows, tiles (MelKit::poster of a title or a franchise) and the ring of the focus in the box of the kit
// (MelKit::wall_box), the steps of the keys on it and their changes.
// The wall holds the rows top-2 .. top+4 of its window (2.5 on the screen); the ring of the focus moves over the two rows
// on the screen and the wall a row at its edge (G1, the owner 04.12.2026), with the animation of the shell: one
// change_gcomps a key - the rows that leave removed, those that come put in, the panel of the rows moved. The rows stand
// from a base MEL_CV_R rows above it, so no coordinate grows past ~31 000 px; a step farther than that, or of more than
// 2 rows, draws the window anew at the new base, with no animation.
// The state is that of the screen (MelCvState: at, top, base, z), the data its view (MelCollView, mel_coll_view).
// Needs collection.php (mel_coll_unwatched, mel_coll_item_id), view_coll_fr.php (mel_cv_fr_desc), kit.php, view_catalog.php (mel_catv_rate_text,
// mel_catv_runtime, mel_catv_fact_parts, mel_catv_poster, mel_catv_rating_on), progress.php (mel_pg_tile_badge), library.php (mel_lib_tile_has, mel_lib_tile_start), parse.php (mel_img, mel_one_line), main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc:
// phpstan-types.neon of the repository.

define('MEL_CV_NO_POSTER', 'plugin_file://%shell_ext%/icons/no_movie_poster.png');
// The rows the window holds over the top and from it down (top-2 .. top+4).
define('MEL_CV_UP', 2);
define('MEL_CV_DOWN', 5);
// The rows the window may go from its base before it is drawn anew: of the step of the wall (MEL_K_WALL_STEP), so the
// rows 2 x MEL_CV_R and those of the window (MEL_CV_UP + MEL_CV_DOWN + 1) stay under 31 000 px.
define('MEL_CV_R', intval((31000 / MEL_K_WALL_STEP - MEL_CV_UP - MEL_CV_DOWN - 1) / 2));
// The rows of the wall on the screen the focus moves in (G1; of the screen of a franchise one, mel_cv_vis); the window
// of the wall is a row more (the facts under the second row, the third cut); a step of more rows draws the window anew.
define('MEL_CV_VIS', 2);

// The rows of the wall of view $v (mel_coll_view).
/**
 * @param MelCollView $v
 * @return int
 */
function mel_cv_nrows($v)
{
    return (int) ceil(count($v['items']) / MEL_K_WALL_COLS);
}

// The rows of the wall the focus moves in on the screen of state $st: MEL_CV_VIS; of a franchise one - the panel of
// the part over the wall leaves room for one row whole (view_coll_fr.php), the next one a strip at the bottom.
/**
 * @param MelCvState $st
 * @return int
 */
function mel_cv_vis($st)
{
    return $st['fr'] !== '' ? 1 : MEL_CV_VIS;
}

// The top a row of the wall of view $v in state $st may have: the last rows on the screen (mel_cv_vis).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return int
 */
function mel_cv_max_top($v, $st)
{
    return max(0, mel_cv_nrows($v) - mel_cv_vis($st));
}

// The rows of the window at top $top of $n rows, [lo, hi).
/**
 * @param int $top
 * @param int $n
 * @return array{int, int}
 */
function mel_cv_win($top, $n)
{
    return array(max(0, $top - MEL_CV_UP), min($n, $top + MEL_CV_DOWN));
}

// The picture of a poster of address $url: of http(s) with the cache of the shell (mel_img, as mel_catv_poster), any other
// (none, file://, plugin_file://, a path) that of the shell; a picture of «Моя коллекция» (mel_lib_pic) as it is.
/**
 * @param string $url
 * @return string
 */
function mel_cv_poster($url)
{
    if (mel_lib_pic($url) !== '')
        return $url;
    $u = mel_img($url);
    return $u !== '' ? $u : MEL_CV_NO_POSTER;
}

// The title of a tile of name $s: one line (mel_one_line), none or of spaces alone '-', as the row "На диске".
/**
 * @param string $s
 * @return string
 */
function mel_cv_title($s)
{
    $t = mel_one_line($s);
    return $t !== '' ? $t : '-';
}

// The description of the tile of item $it of view $v (MelKit::poster) in language $lang: of a record its poster
// (mel_cv_poster), the rating IMDb, the badges of the history as the stickers of the catalog (mel_pg_stickers: the
// episode, the tick, the bar, the clock of a next episode not out yet), the title (mel_cv_title), the facts - a movie
// the year and the length, a series the word and its years; of a franchise its poster, the parts on the disk, the tick
// when all are watched; of a movie of the server not on the disk (the screen of a franchise) mel_cv_fr_desc.
/**
 * @param MelCollView $v
 * @param int|string $it
 * @param string $lang
 * @return MelKitPoster
 */
function mel_cv_desc($v, $it, $lang)
{
    if (is_string($it) && isset($v['srv'][$it]))
        return mel_cv_fr_desc($v['srv'][$it], $lang);
    if (is_string($it))
    {
        $fr = $v['fr'][$it];
        $all = true;
        foreach ($fr['parts'] as $i)
            $all = $all && !mel_coll_unwatched($v['seen'], $v['recs'][$i]['mid']);
        return array('url' => mel_cv_poster($fr['icon']), 'rate' => '', 'parts' => count($fr['parts']), 'watched' => $all,
            'ep' => '', 'share' => -1.0, 'soon' => false, 'title' => mel_cv_title($fr['title']), 'facts' => '', 'off' => '');
    }
    $r = $v['recs'][$it];
    $d = array('url' => mel_cv_poster($r['poster']), 'rate' => mel_cv_rate_text($r['rate']),
        'parts' => 0, 'watched' => false, 'ep' => '', 'share' => -1.0, 'soon' => false, 'title' => mel_cv_title($r['title']),
        'off' => '');
    $years = $r['y1'] ? ($r['y2'] > $r['y1'] ? "{$r['y1']}\xE2\x80\x93{$r['y2']}" : strval($r['y1'])) : '';
    $facts = $r['type'] === 'series' ? array(mel_tr($lang, 'coll_series'), $years) :
        array($years, $r['dur'] > 0 ? mel_catv_runtime($r['dur'] . 'min', $lang) : '');
    $d['facts'] = implode(" \xC2\xB7 ", array_filter($facts, 'strlen'));
    return isset($v['seen'][$r['mid']]) ? mel_cv_badge($d, $v['seen'][$r['mid']]['b']) : $d;
}

// The description $d of a tile with the badge of the history $b, as the stickers of the catalog (mel_pg_stickers): the
// episode, the clock of a next episode not out yet, the tick, the bar.
/**
 * @param MelKitPoster $d
 * @param MelPgBadge $b
 * @return MelKitPoster
 */
function mel_cv_badge($d, $b)
{
    $ep = $b['e'] >= 0 && !$b['all'];
    $d['ep'] = $ep ? "S{$b['s']} E{$b['e']}" : '';
    $d['soon'] = $ep && isset($b['soon']);
    $d['watched'] = $b['all'] || ($b['watched'] && !$ep);
    if (!$ep || (!$b['watched'] && !$b['next']))
        $d['share'] = $b['watched'] || $b['all'] ? 1.0 : ($b['len'] > 0 ? min($b['pos'], $b['len']) / $b['len'] : 0.0);
    return $d;
}

// The description of the poster of tile $t of the catalog (the wall of «Что посмотреть», view_pick.php) in language
// $lang, as in the rows of the catalog: its poster (mel_catv_poster), the rating IMDb by cat_rating of the settings now
// (as mel_oc_poster_cell; not MelCat::$rating, kept of the last screen of rows), the badge "on the disk" (mel_lib_tile_has:
// a look in memory, mel_lib_tile_start once a row, mel_cv_row; owner 12.12.2026), the badges of the history of its card
// (mel_pg_tile_badge); the facts - the year and the length, of a series its seasons when known (year, len of
// mel_catv_fact_parts).
/**
 * @param MelCatTile $t
 * @param string $lang
 * @return MelKitPoster
 */
function mel_cv_cat_desc($t, $lang)
{
    $p = mel_catv_fact_parts($t, $lang);
    $d = array('url' => mel_catv_poster($t), 'rate' => Mel::$settings['cat_rating'] ? mel_catv_rate_text($t['imdbRating']) : '',
        'parts' => 0, 'watched' => false, 'ep' => '', 'share' => -1.0, 'soon' => false, 'title' => mel_cv_title($t['name']),
        'facts' => implode(" \xC2\xB7 ", array_filter(array($p['year'], $p['len']), 'strlen')),
        'off' => '', 'disk' => mel_lib_tile_has($t));
    $b = mel_pg_tile_badge($t);
    return $b ? mel_cv_badge($d, $b) : $d;
}

// The key of frame $i of a page on its way after the tiles of the wall of a pick (mel_pk_frames): "~<i>", not in cat.
/**
 * @param int $i
 * @return string
 */
function mel_cv_frame($i)
{
    return '~' . $i;
}

// Whether $id is the key of such a frame (mel_cv_frame).
/**
 * @param mixed $id
 * @return bool
 */
function mel_cv_is_frame($id)
{
    return is_string($id) && substr($id, 0, 1) === '~';
}

// The tile $j (a place of the items) of view $v, in focus $on: the group "t<j>" of its poster, as wide as the poster and
// as high as a row - a key changes its children. $fr (the screen of a franchise; owner 04.12.2026): under the title of
// each tile its year alone, the facts of the part in focus are in the panel. A view of tiles of the catalog (cat, the
// wall of «Что посмотреть»): the tile of its item there (mel_cv_cat_desc); an item not there - the frame of a tile of
// a page coming (the empty frame of a cell, MelKit::cell_frame: a grey poster, no title): its frame (mel_cv_is_frame),
// else a lost key, a notice of it (its frame stays for the screen).
/**
 * @param MelCollView $v
 * @param int $j
 * @param bool $on
 * @param string $lang
 * @param bool $fr
 * @return MelKitItem
 */
function mel_cv_tile($v, $j, $on, $lang, $fr = false)
{
    $W = MEL_K_WALL_POSTER_W;
    $H = MEL_K_WALL_POSTER_H;
    $id = $v['items'][$j];
    if (isset($v['cat']) && !isset($v['cat'][$id]))
    {
        if (!mel_cv_is_frame($id))
            trigger_error('catalog: wall: no tile ' . (is_scalar($id) ? strval($id) : gettype($id)), E_USER_NOTICE);
        // Its line through the middle of the frame, as that of a poster (its box): in a row of posters it stands at
        // their top, not with its top on their line.
        $it = MelKit::cell_frame('frame', '', $W, $H);
        $it['mid'] = $H / 2;
    }
    else
        $it = MelKit::poster(isset($v['cat']) ? mel_cv_cat_desc($v['cat'][$id], $lang) :
            mel_cv_tile_desc($v, $j, $lang, $fr), $on);
    return MelKit::group("t$j", $it, array('w' => $W, 'h' => MEL_K_WALL_STEP));
}

// The text of the IMDb rating $rate of a record of the index (x10, 0 none), as on a tile ("8.5", "10"), '' none:
// mel_catv_rate_text of it.
/**
 * @param int $rate
 * @return string
 */
function mel_cv_rate_text($rate)
{
    return $rate > 0 ? mel_catv_rate_text(sprintf('%d.%d', intval($rate / 10), $rate % 10)) : '';
}

// The description of the poster of tile $j of view $v (mel_cv_desc); $fr (the screen of a franchise): the caption of
// the part (sub of the view, mel_coll_fr_subs: no head the parts share) and the year under the poster, of a part on
// the disk its year alone (mel_cv_tile).
/**
 * @param MelCollView $v
 * @param int $j
 * @param string $lang
 * @param bool $fr
 * @return MelKitPoster
 */
function mel_cv_tile_desc($v, $j, $lang, $fr)
{
    $it = $v['items'][$j];
    $d = mel_cv_desc($v, $it, $lang);
    if ($fr)
    {
        $d['facts_all'] = true;
        if (isset($v['sub'][$it]))
            $d['title'] = mel_cv_title($v['sub'][$it]);
        if (is_int($it))
            $d['facts'] = $v['recs'][$it]['y1'] > 0 ? strval($v['recs'][$it]['y1']) : '';
    }
    return $d;
}

// The children of the panel of item $it (a group: its one component).
/**
 * @param MelKitItem $it
 * @return list<MelGcComp>
 */
function mel_cv_kids($it)
{
    return $it['defs'][0][GComponentDef::specific_def][GCompPanelDef::children];
}

// The tile in focus of state $st on the wall of view $v: its place, -1 none (the buttons, no tile).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return int
 */
function mel_cv_on_tile($v, $st)
{
    return $st['z'] === 'wall' && $v['items'] ? $st['at'] : -1;
}

// The panel "r<k>" of row $k of the wall of view $v in state $st, at its line from the base (MEL_CV_R above it). Tiles of
// the catalog (cat): the index of the library ready for their badges "on the disk" once a row, as a row of the catalog.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param int $k
 * @param string $lang
 * @return MelGcComp
 */
function mel_cv_row($v, $st, $k, $lang)
{
    $on = mel_cv_on_tile($v, $st);
    if (isset($v['cat']))
        mel_lib_tile_start();
    $tiles = array();
    for ($j = $k * MEL_K_WALL_COLS; $j < min(count($v['items']), ($k + 1) * MEL_K_WALL_COLS); $j++)
        $tiles[] = mel_cv_tile($v, $j, $j === $on, $lang, $st['fr'] !== '');
    $row = MelKit::row($tiles, MEL_K_WALL_GAP, 'wall row');
    return mel_gc_panel("r$k", MelKit::list_line_place(MelKit::wall_list(), $k - $st['base'] + MEL_CV_R), $row['defs']);
}

// The geometry of the panel of the rows of the wall in state $st: its top row first, the rows from the base.
/**
 * @param MelCvState $st
 * @return MelGcGeom
 */
function mel_cv_rows_geom($st)
{
    return MelKit::list_place(MelKit::wall_list(), 2 * MEL_CV_R + MEL_CV_UP + MEL_CV_DOWN + 1,
        $st['top'] - $st['base'] + MEL_CV_R);
}

// The rows of the window of state $st (mel_cv_win): the children of the panel of the rows.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_cv_rows($v, $st, $lang)
{
    list($lo, $hi) = mel_cv_win($st['top'], mel_cv_nrows($v));
    $rows = array();
    for ($k = $lo; $k < $hi; $k++)
        $rows[] = mel_cv_row($v, $st, $k, $lang);
    return $rows;
}

// The geometry of the ring of the focus of state $st: the poster in focus on the screen (none: the first).
/**
 * @param MelCvState $st
 * @return MelGcGeom
 */
function mel_cv_ring_geom($st)
{
    return MelKit::wall_cell_place(intval($st['at'] / MEL_K_WALL_COLS) - $st['top'], $st['at'] % MEL_K_WALL_COLS);
}

// The children of the ring: the ring of a poster when a tile is in focus.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return list<MelGcComp>
 */
function mel_cv_ring_kids($v, $st)
{
    if (mel_cv_on_tile($v, $st) < 0)
        return array();
    $r = MelKit::bar('ring', MEL_K_WALL_POSTER_W, MEL_K_WALL_POSTER_H);
    return $r['defs'];
}

// The top of the wall of view $v for the row in focus $row after a step of $drow rows from state $st (G1): as it was
// while that row is on the screen (mel_cv_vis), else that row at the edge it went past; P+/P- move the top with the
// focus.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param int $row
 * @param int $drow
 * @return int
 */
function mel_cv_top($v, $st, $row, $drow)
{
    $t = abs($drow) > 1 ? $st['top'] + $drow : $st['top'];
    if ($row < $t)
        $t = $row;
    if ($row > $t + mel_cv_vis($st) - 1)
        $t = $row - mel_cv_vis($st) + 1;
    return max(0, min($t, mel_cv_max_top($v, $st)));
}

// Key $k (an arrow, P+/P-) on the wall of view $v from state $st (the focus on tile $st['at']): the new place and top
// (mel_cv_top), or the edge the key leaves the wall by - 'up' (↑ from the first row), 'right' (→ from the last column
// or the last tile: the column of the marks). ← from the first column: no step, as the probe the owner took (04.12);
// a key of no step: the place as it is.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $k
 * @return array{at: int, top: int}|string
 */
function mel_cv_wall_step($v, $st, $k)
{
    $n = count($v['items']);
    $cols = MEL_K_WALL_COLS;
    $i = $st['at'];
    $row = intval($i / $cols);
    $col = $i % $cols;
    $nr = mel_cv_nrows($v);
    $drow = 0;
    if ($k === 'up' && $row === 0)
        return 'up';
    if ($k === 'right' && ($col === $cols - 1 || $i >= $n - 1))
        return 'right';
    if ($k === 'up')
        list($i, $drow) = array($i - $cols, -1);
    elseif ($k === 'down' && $row < $nr - 1)
        list($i, $drow) = array(min($i + $cols, $n - 1), 1);
    elseif ($k === 'left' && $col > 0)
        $i--;
    elseif ($k === 'right')
        $i++;
    elseif ($k === 'pgdn' || $k === 'pgup')
    {
        $nrow = $k === 'pgdn' ? min($row + mel_cv_vis($st), $nr - 1) : max($row - mel_cv_vis($st), 0);
        list($i, $drow) = array(min($nrow * $cols + $col, $n - 1), $nrow - $row);
    }
    return array('at' => $i, 'top' => mel_cv_top($v, $st, intval($i / $cols), $drow));
}

// The changes of the wall from the screen of state $S to that of $N of view $v; $N['base'] set; $info of them for the
// log. The top moved within the window: the rows that leave removed, those that come put in after the rows kept, the
// rows moved with the animation; farther (a jump of more than mel_cv_vis rows, past MEL_CV_R from the base): the window
// anew at the base of the new top, no animation. Then the tiles out of focus and in focus (a row put in is built so),
// the ring. $shown_n (-1: all of $v): the items on the screen of $S, the first of $v - the rows past them put in as those
// that come, the last row of them in part built anew (the frames of a page coming after it, view_pick.php).
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @param string|null $info
 * @param-out string $info
 * @param int $shown_n
 * @return list<MelGcChange>
 */
function mel_cv_wall_changes($v, $S, &$N, $lang, &$info = null, $shown_n = -1)
{
    $ch = array();
    $info = '';
    $nr = mel_cv_nrows($v);
    $shown_n = $shown_n < 0 ? count($v['items']) : $shown_n;
    $N['base'] = $S['base'];
    $full = abs($N['top'] - $S['top']) > mel_cv_vis($N) || $N['top'] - MEL_CV_UP < $N['base'] - MEL_CV_R ||
        $N['top'] + MEL_CV_DOWN > $N['base'] + MEL_CV_R + MEL_CV_UP + MEL_CV_DOWN + 1;
    list($olo, $ohi) = mel_cv_win($S['top'], (int) ceil($shown_n / MEL_K_WALL_COLS));
    list($lo, $hi) = mel_cv_win($N['top'], $nr);
    if ($full)
    {
        $N['base'] = $N['top'];
        $ch[] = mel_gc_change('rows', mel_cv_rows_geom($N), GCOMP_TRANSITION_NONE, mel_cv_rows($v, $N, $lang));
        $info = 'redraw';
        $olo = $ohi = -1;
    }
    elseif ($N['top'] !== $S['top'] || $shown_n !== count($v['items']))
    {
        $add = array();
        for ($k = $olo; $k < $ohi; $k++)
        {
            if ($k < $lo || $k >= $hi)
            {
                $x = mel_gc_change("r$k", null, GCOMP_TRANSITION_NONE);
                $x[ChangeGCompDef::remove] = true;
                $ch[] = $x;
            }
        }
        for ($k = $lo; $k < $hi; $k++)
        {
            if ($k < $olo || $k >= $ohi)
                $add[] = mel_cv_row($v, $N, $k, $lang);
        }
        $k = intval($shown_n / MEL_K_WALL_COLS);
        $part = $shown_n % MEL_K_WALL_COLS !== 0 && $shown_n < count($v['items']) && $k >= max($lo, $olo) && $k < min($hi, $ohi);
        if ($part)
        {
            $r = mel_cv_row($v, $N, $k, $lang);
            $ch[] = mel_gc_change("r$k", null, GCOMP_TRANSITION_NONE, $r[GComponentDef::specific_def][GCompPanelDef::children]);
        }
        $x = mel_gc_change('rows', mel_cv_rows_geom($N), GCOMP_TRANSITION_DEFAULT, $add ? $add : null);
        if ($add)
        {
            // The rows come in after the last row kept, up too: the place among the children is not that on the screen
            // (each row has its line), and after none (null) is not proven with the merge.
            $x[ChangeGCompDef::children_merge_mode] = true;
            $x[ChangeGCompDef::children_insert_after_id] = 'r' . (min($hi, $ohi) - 1);
        }
        $ch[] = $x;
        $info = sprintf('rows -%d +%d', count($ch) - 1 - ($part ? 1 : 0), count($add));
    }
    $oon = mel_cv_on_tile($v, $S);
    $non = mel_cv_on_tile($v, $N);
    if (!$full && $oon !== $non)
    {
        foreach (array(array($oon, false), array($non, true)) as $q)
        {
            $k = intval($q[0] / MEL_K_WALL_COLS);
            if ($q[0] < 0 || $k < $lo || $k >= $hi || $k < $olo || $k >= $ohi)
                continue;
            $ch[] = mel_gc_change("t{$q[0]}", null, GCOMP_TRANSITION_NONE,
                mel_cv_kids(mel_cv_tile($v, $q[0], $q[1], $lang, $N['fr'] !== '')));
        }
    }
    if ($non >= 0)
    {
        $tr = $oon >= 0 && !$full ? GCOMP_TRANSITION_DEFAULT : GCOMP_TRANSITION_NONE;
        $ch[] = mel_gc_change('ring', mel_cv_ring_geom($N), $tr, $oon >= 0 ? null : mel_cv_ring_kids($v, $N));
    }
    elseif ($oon >= 0)
        $ch[] = mel_gc_change('ring', null, GCOMP_TRANSITION_NONE, array());
    return $ch;
}
