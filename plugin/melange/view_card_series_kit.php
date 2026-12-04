<?php
// The first screen of a series on the kit (stage 9 К3б, c6 series*): what it shows (mel_oc_series_kit, read once a
// layout), the line of its seasons (mel_oc_seasons_line, the adapter of the card for MelKit::seasons_line; the
// numbers of the seasons by the tabs are those of the meta, MelOcNav seasons) and the row of the episodes of the season
// open (MelKit::strip of mel_oc_eps_strip, its cells MelKit::still, a window of them round the focus: mel_oc_win), or
// with no meta the tile of the retry, the one cell of that row (owner 04.12.2026, c6_retry (в)) - the blocks under the
// buttons of its page (mel_oc_series_blocks; the page is mel_oc_kit_page of view_card_movie.php); the group C1 of the
// page, the head of the episode in focus in the row in its place (mel_oc_c1_block); their changes by a step
// (mel_oc_series_changes). Measures and places of the kit only (MelKit); the episodes, the history and the keys of a
// series are of view_card_series.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The id of the group C1 of the page of the card (MelKit::facts of mel_catv_c1_places, "card_facts"): the block C1, or
// the head of the episode in focus in its place - a step changes its children.
define('MEL_OC_C1', 'card_facts');

// What the first screen of the series of card $c on the kit shows (MelOcKit, read once a layout): the block C1 of its
// tile as in the info panel (mel_catv_c1) - its line of facts the year and the seasons of the meta with an episode out
// ("2008 · 5 сезонов"; none: the runtime of an episode, as the info panel), the description of the meta when the tile
// has none -, its title and English name and whether the background has the logo (mel_catv_c1_places); no line of the
// history or of a copy (the head of the episode in focus has it, mel_oc_c1_block); with no meta the line why
// "Не загрузилось" only with nothing to ask it by (mel_cm_id: the retry never gets it), else the tile of the retry
// says it (owner 04.12.2026, c6_retry (в)) and with something below ($more) the hint of what DOWN shows over the tile
// ("О сериале", as of a movie with no meta).
/**
 * @param MelOcCard $c
 * @param bool $more
 * @return MelOcKit
 */
function mel_oc_series_kit($c, $more)
{
    $ui = $c['ui'];
    $t = $c['tile'];
    $p = mel_catv_fact_parts($t, $ui);
    $n = 0;
    foreach ($c['meta'] ? $c['meta']['seasons'] : array() as $s => $eps)
    {
        foreach ($eps as $ep)
        {
            if ($s > 0 && !$ep['soon'])
            {
                $n++;
                break;
            }
        }
    }
    $over = array('facts' => array_values(array_filter(array($p['year'], $n > 0 ? $n . ' ' . mel_gc_plural($ui, $n,
        'card_seasons') : $p['len']), 'strlen')));
    if ($t['description'] === '' && $c['meta'])
        $over['desc'] = $c['meta']['description'];
    $card = mel_catv_card($t, true);
    $retry = mel_oc_retry_on($c);
    return array('d' => mel_catv_c1($t, $ui, $over), 'name' => mel_clean($t['name']), 'sub' => $t['englishTitle'],
        'logo' => $card['logo'], 'under' => null, 'lib' => null,
        'why' => !$c['meta'] && !$retry ? mel_tr($ui, 'cat_row_failed') : '',
        'head' => $retry && $more ? array('', mel_tr($ui, 'card_about_series'), '') : null);
}

// The line of the seasons of the meta of card $c (MelKit::seasons_line $id, $w wide from the left of the word: the
// columns 1-12 of the page): the word "Сезон", the numbers of its seasons, the count of each (mel_oc_count_text, the
// episodes on the disk of the copies of episodes $lib_eps). The numbers of the seasons by its tabs: the keys of the
// seasons of the meta, MelOcNav seasons.
/**
 * @param MelOcCard $c
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @param int $w
 * @param string $id
 * @return MelKitSeasons
 */
function mel_oc_seasons_line($c, $lib_eps, $w, $id = 'sn')
{
    $labels = array();
    $counts = array();
    foreach (array_keys($c['meta'] ? $c['meta']['seasons'] : array()) as $s)
    {
        $labels[] = strval($s);
        $counts[] = mel_oc_count_text($c, $s, $lib_eps);
    }
    return MelKit::seasons_line($id, mel_tr($c['ui'], 'card_season'), $labels, $counts, $w);
}

// The count of season $s: "13 серий"; with episodes on the disk (of the copies of episodes $lib_eps, nav lib_eps; spec
// §7.4) " · 4 на диске" after it (card_on_disk).
/**
 * @param MelOcCard $c
 * @param int $s
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @return string
 */
function mel_oc_count_text($c, $s, $lib_eps)
{
    $n = count(mel_oc_eps($c, $s));
    $t = $n . ' ' . mel_gc_plural($c['ui'], $n, 'card_eps');
    $k = mel_oc_lib_on_disk($lib_eps, $s);
    return $k > 0 ? $t . ' · ' . str_replace('{n}', strval($k), mel_tr($c['ui'], 'card_on_disk')) : $t;
}

// Does the series of card $c show the tile of the retry: no meta, an id to ask it by (mel_cm_id).
/**
 * @param MelOcCard $c
 * @return bool
 */
function mel_oc_retry_on($c)
{
    return !$c['meta'] && mel_cm_id($c['tile']) !== '';
}

// The width of a row of the first screen, the columns 1-12 of the wide page (the line of the seasons, the hint of what
// DOWN shows).
/**
 * @return int
 */
function mel_oc_row_w()
{
    list(, $w) = MelKit::span('wide', 1, 12);
    return $w;
}

// --- The row of the episodes.

// The strip of the row of the episodes of a season of $n (MelKit::strip "ep"): stills MEL_K_STILL_W x MEL_K_STILL_H,
// m apart, 4 whole on the screen, the ring in the first two slots, then the row moves under it (lead 2, c6 series_ep).
// The tile of the retry ($retry): the one cell of the row, a window of it alone (the hint of what DOWN shows at its
// right, mel_oc_series_blocks).
/**
 * @param int $n
 * @param bool $retry
 * @return MelKitStrip
 */
function mel_oc_eps_strip($n, $retry = false)
{
    return array('id' => 'ep', 'n' => $n, 'w' => MEL_K_STILL_W, 'h' => MEL_K_STILL_H, 'step' => MEL_K_STILL_W + MEL_K_GAP_M,
        'vis' => $retry ? 1 : 4, 'lead' => $retry ? 0 : 2);
}

// The cells of strip $s in its panel with cell $off at the left slot: all; of a long season (more than WIN_MIN) those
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

// The row of a series at place $pos: array(the episodes of its season, the index of its episode (0 for none), the
// cell at the left slot (MelKit::strip_off), the cells of the panel (mel_oc_win), the strip).
/**
 * @param MelOcCard $c
 * @param MelOcPos $pos
 * @return array{list<MelCardEp>, int, int, int, int, MelKitStrip}
 */
function mel_oc_row($c, $pos)
{
    $eps = mel_oc_eps($c, $pos['s']);
    $s = mel_oc_eps_strip(count($eps));
    $i = max(0, mel_cm_ep_index($eps, $pos['e']));
    $off = MelKit::strip_off($s, $i);
    list($lo, $hi) = mel_oc_win($s, $off);
    return array($eps, $i, $off, $lo, $hi, $s);
}

// The line under the title of an episode: not out - "выйдет 16 ноября 2026" (no date: "ещё не
// вышла"); begun - "осталось 29 мин из 48 мин"; else "6 апр 2009 · 48 мин" (what of it is known; not $short:
// "6 апреля 2009").
/**
 * @param MelCardEp $ep
 * @param array{float, float, bool}|null $pr
 * @param string $lang
 * @param bool $short
 * @return string
 */
function mel_oc_ep_line($ep, $pr, $lang, $short = true)
{
    if ($ep['soon'])
        return $ep['date'] !== '' ? str_replace('{d}', mel_oc_day($ep['date'], $lang), mel_tr($lang, 'card_ep_coming')) :
            mel_tr($lang, 'card_ep_not_out');
    if ($pr && $pr[0] > 0 && !$pr[2] && $pr[1] > 0)
        return str_replace(array('{l}', '{t}'), array(mel_catv_runtime(intval(ceil(max(0, $pr[1] - $pr[0]) / 60)) . 'min', $lang),
            mel_catv_runtime(intval(round($pr[1] / 60)) . 'min', $lang)), mel_tr($lang, 'card_ep_left'));
    return implode(' · ', array_filter(array(mel_oc_day($ep['date'], $lang, $short),
        $ep['min'] > 0 ? mel_catv_runtime($ep['min'] . 'min', $lang) : ''), 'strlen'));
}

// The title of episode $ep of card $c: "5. Бой товара", of an anime numbered on with its number of the meta (mel_cin_n)
// "32 · 923. Бой товара"; no title: the numbers alone.
/**
 * @param MelOcCard $c
 * @param MelCardEp $ep
 * @return string
 */
function mel_oc_ep_title($c, $ep)
{
    $abs = $c['meta'] ? mel_cin_n($c['meta']['cin'], $ep['s'], $ep['e']) : 0;
    $n = $ep['e'] . ($abs > 0 ? " · $abs" : '');
    return mel_clean($ep['title'] !== '' ? "$n. {$ep['title']}" : $n);
}

// The cells $lo..$hi of the episodes $eps of card $c (MelKit::still): the still of the server (not out yet or none: the
// empty one, its line "выйдет …"), the mark "watched" or the bar of the progress (of $l, prog), the disk in its line
// with a copy on the disk (of $l, lib_eps; Z3, spec §7.2), the title (mel_oc_ep_title) and the line (mel_oc_ep_line).
/**
 * @param MelOcCard $c
 * @param array{prog: array<string, array{float, float, bool}>, lib_eps: array<string, list<MelLibCopy>>} $l
 * @param list<MelCardEp> $eps
 * @param int $lo
 * @param int $hi
 * @return array<int, MelKitItem>
 */
function mel_oc_ep_cells($c, $l, $eps, $lo, $hi)
{
    $out = array();
    for ($i = $lo; $i <= $hi; $i++)
    {
        $ep = $eps[$i];
        $pr = mel_oc_prog($c, $l['prog'], $ep);
        $out[$i] = MelKit::still(array('img' => $ep['img'], 'soon' => $ep['soon'], 'watched' => $pr && $pr[2],
            'share' => $pr && $pr[0] > 0 && $pr[1] > 0 ? min(1, $pr[0] / $pr[1]) : 0,
            'disk' => !empty($l['lib_eps'][mel_lib_se($ep['s'], $ep['e'])]), 'title' => mel_oc_ep_title($c, $ep),
            'line' => mel_oc_ep_line($ep, $pr, $c['ui'])));
    }
    return $out;
}

// The head of episode $ep of card $c in the focus of the row (H3; c6 series_ep), the group $id in the place of the
// block C1, of its height (MelKit::c1_h: the buttons stay): its title (mel_oc_ep_title, MEL_K_PX_EP_TITLE, text 1; none
// without) -s- "S1 E3" (mel_se, text 1) and "· 11 февраля 2008 · 49 мин" (mel_oc_ep_line, text 2) after it -m- its
// description (as that of C1: 4 lines, "…" on the last; not out yet none) and with its copy on the disk $copy
// (mel_oc_lib_ep_cur; B10 A) the description in 2 lines -s- the line of the copy (mel_oc_copy_line, one copy: no tail).
/**
 * @param string $id
 * @param MelOcCard $c
 * @param MelCardEp $ep
 * @param MelLibCopy|null $copy
 * @return MelKitItem
 */
function mel_oc_ep_head($id, $c, $ep, $copy)
{
    $ui = $c['ui'];
    $w = MEL_K_CARD_TEXT_W;
    $blocks = array();
    $gaps = array();
    if ($ep['title'] !== '')
        $blocks[] = MelKit::text(mel_oc_ep_title($c, $ep), MEL_K_PX_EP_TITLE, MEL_K_C_TEXT1, array('w' => $w));
    $se = MelKit::text(mel_se($ep['s'], $ep['e']), MEL_K_PX_SECONDARY, MEL_K_C_TEXT1);
    $when = mel_oc_ep_line($ep, null, $ui, false);
    if ($when !== '')
    {
        $sp = MelKit::w(' ', MEL_K_PX_SECONDARY);
        $se = MelKit::row(array($se, MelKit::text("· $when", MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
            array('w' => max(0, $w - ($se['x1'] - $se['x0']) - $sp)))), $sp, 'ep facts');
    }
    if ($blocks)
        $gaps[] = 's';
    $blocks[] = $se;
    $desc = $ep['soon'] ? '' : mel_clean($ep['desc']);
    if ($desc !== '')
    {
        $gaps[] = 'm';
        $blocks[] = MelKit::text($desc, MEL_K_PX_CARD_DESC, MEL_K_C_TEXT2, array('lines' => $copy ? 2 : 4, 'w' => $w,
            'ls' => MEL_K_STEP_CARD_DESC - MEL_K_PX_CARD_DESC));
    }
    if ($copy)
    {
        $gaps[] = $desc !== '' ? 's' : 'm';
        $blocks[] = mel_oc_copy_line($ui, $copy, 1);
    }
    return MelKit::group($id, MelKit::stack($blocks, $gaps, 'ep head'), array('w' => $w, 'h' => MelKit::c1_h()));
}

// The group C1 of the page of layout $l at place $pos (MEL_OC_C1, of one height): with the focus in the row the head of
// the episode in focus (mel_oc_ep_head; its copy, mel_oc_lib_ep_cur), else the block C1 of its kit (MelKit::facts).
/**
 * @param MelOcCard $c
 * @param MelOcPageIn $l
 * @param MelOcPos $pos
 * @return MelKitItem
 */
function mel_oc_c1_block($c, $l, $pos)
{
    $ep = mel_oc_ep_on($c, $pos);
    if ($ep)
        return mel_oc_ep_head(MEL_OC_C1, $c, $ep, mel_oc_lib_ep_cur(mel_oc_page_in($l), $ep['s'], $ep['e']));
    return MelKit::facts(MEL_OC_C1, $l['kit'] ? $l['kit']['d'] : array());
}

// What the series part of the page reads of $l (MelOcPageIn), none: empty.
/**
 * @param MelOcPageIn $l
 * @return array{tabs: MelKitSeasons|null, seasons: list<int>, prog: array<string, array{float, float, bool}>, lib_eps: array<string, list<MelLibCopy>>, lib_cur: array<string, string>}
 */
function mel_oc_page_in($l)
{
    return array('tabs' => isset($l['tabs']) ? $l['tabs'] : null, 'seasons' => isset($l['seasons']) ? $l['seasons'] : array(),
        'prog' => isset($l['prog']) ? $l['prog'] : array(), 'lib_eps' => isset($l['lib_eps']) ? $l['lib_eps'] : array(),
        'lib_cur' => isset($l['lib_cur']) ? $l['lib_cur'] : array());
}

// The blocks of the series of card $c under its buttons at place $pos, each array(its gap to the block over it, the
// block), for mel_oc_kit_page: -m- the line of its seasons (MelKit::seasons of layout $l, tabs: the season of $pos
// open, in focus in the zone of the tabs) -s- the row of the episodes of that season (MelKit::strip of mel_oc_eps_strip,
// the cells of the window round the episode of $pos, mel_oc_ep_cells; the ring round it in the zone of the row); none
// of no season. With no meta (mel_oc_retry_on) -m- the tile of the retry, the one cell of that row: the frame of a still
// with k_icon_rotate-ccw, "Серии не загрузились" and "ENTER — загрузить снова" (MelKit::still; ENTER - mel_oc_retry)
// and at its right, with something below, the hint of what DOWN shows (of the kit $l, head; the columns 1-12) on the
// line the line of the seasons would have: its middle MEL_K_TAB_H / 2 under the top of the tile (c6_retry c_open).
/**
 * @param MelOcCard $c
 * @param MelOcPageIn $l
 * @param MelOcPos $pos
 * @return list<array{string, MelKitItem}>
 */
function mel_oc_series_blocks($c, $l, $pos)
{
    $in = mel_oc_page_in($l);
    $on = $pos['z'] === 'row';
    if ($in['tabs'])
    {
        $k = intval(array_search($pos['s'], $in['seasons'], true));
        list($eps, $i, , $lo, $hi, $s) = mel_oc_row($c, $pos);
        return array(array('m', MelKit::seasons($in['tabs'], $k, $pos['z'] === 'pill' ? $k : null)),
            array('s', MelKit::strip($s, mel_oc_ep_cells($c, $in, $eps, $lo, $hi), $i, $on)));
    }
    if (!mel_oc_retry_on($c))
        return array();
    $cell = MelKit::still(array('icon' => 'k_icon_rotate-ccw', 'title' => mel_tr($c['ui'], 'card_eps_failed'),
        'line' => mel_tr($c['ui'], 'card_eps_retry')));
    $tile = MelKit::strip(mel_oc_eps_strip(1, true), array($cell), 0, $on);
    if (!$l['kit'] || !$l['kit']['head'])
        return array(array('m', $tile));
    $hint = MelKit::row(array(MelKit::image('', 0, MEL_K_TAB_H), MelKit::text($l['kit']['head'][1], MEL_K_PX_ROW_HINT,
        MEL_K_C_TEXT2), MelKit::icon('k_icon_chevron-down', MEL_K_ICON_ROW_HINT, MEL_K_C_TEXT2)), array(0, 'xs'), 'retry hint');
    return array(array('m', MelKit::row(array(MelKit::hang($tile), MelKit::spring(), MelKit::hang($hint)), 'm', 'retry',
        array('w' => mel_oc_row_w()))));
}

// The changes of the series of card $c of layout $l from place $old to $new on its first screen (not on the way to DOWN
// and back: mel_oc_first draws it anew): of the line of its seasons (MelKit::seasons_step: the window, the tabs whose
// state changes, the count as the season changes), of the row (mel_oc_row_changes) and, as the episode of the head
// changes, the children of the group C1 (mel_oc_c1_block).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $old
 * @param MelOcPos $new
 * @return list<MelGcChange>
 */
function mel_oc_series_changes($c, $l, $old, $new)
{
    $ch = array();
    if ($l['tabs'])
    {
        $o = intval(array_search($old['s'], $l['seasons'], true));
        $n = intval(array_search($new['s'], $l['seasons'], true));
        foreach (MelKit::seasons_step($l['tabs'], $o, $old['z'] === 'pill' ? $o : null, $n, $new['z'] === 'pill' ? $n : null)
            as $id => $v)
            $ch[] = mel_gc_change($id, $v[0], GCOMP_TRANSITION_NONE, $v[1]);
    }
    $ch = array_merge($ch, mel_oc_row_changes($c, $l, $old, $new));
    if (mel_oc_ep_on($c, $new) !== mel_oc_ep_on($c, $old))
        $ch[] = mel_gc_change(MEL_OC_C1, null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_oc_c1_block($c, $l, $new), MEL_OC_C1));
    return $ch;
}

// The changes of the row of a series from $old to $new (mel_oc_row; one change of a component a call: two of it jump
// with no motion, hrow_probe). Another season, or a window apart from the old one (ENTER on the button of an episode
// not out yet): the cells of the window at once in the panel at its place. The same season: the cells out of the
// window dropped, the new ones merged after one kept (the places are of the panel, the order of its children does not
// matter) in the change that moves the panel. The ring: shown or hidden as the focus comes to the row or leaves it, at
// its place, at once; moved with it, in motion along the season, at once to another one (hidden too: the screen at the
// new place has it there). The tile of the retry: its ring alone.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $old
 * @param MelOcPos $new
 * @return list<MelGcChange>
 */
function mel_oc_row_changes($c, $l, $old, $new)
{
    $on = $new['z'] === 'row';
    $was = $old['z'] === 'row';
    if (!$l['seasons'])
    {
        $s = mel_oc_eps_strip(1, true);
        return mel_oc_retry_on($c) && $on !== $was ? array(mel_gc_change(MelKit::strip_ring_id($s), null,
            GCOMP_TRANSITION_NONE, MelKit::strip_ring($s, $on))) : array();
    }
    $ch = array();
    list($eps, $i, $off, $lo, $hi, $s) = mel_oc_row($c, $new);
    list(, $oi, $ooff, $olo, $ohi) = mel_oc_row($c, $old);
    $st = MelKit::strip_panel_id($s);
    $moved = false;
    $smooth = false;
    if ($new['s'] !== $old['s'] || $lo > $ohi || $hi < $olo)
    {
        $ch[] = mel_gc_change($st, MelKit::strip_place($s, $off), GCOMP_TRANSITION_NONE,
            MelKit::strip_cells($s, mel_oc_ep_cells($c, $l, $eps, $lo, $hi)));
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
                $add += mel_oc_ep_cells($c, $l, $eps, $k, $k);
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
        $moved = $smooth = $i - $off !== $oi - $ooff;
    }
    $rg = MelKit::strip_ring_id($s);
    if ($on !== $was)
        $ch[] = mel_gc_change($rg, $on ? MelKit::strip_ring_place($s, $i, $off) : null, GCOMP_TRANSITION_NONE,
            MelKit::strip_ring($s, $on));
    else if ($moved)
        $ch[] = mel_gc_change($rg, MelKit::strip_ring_place($s, $i, $off), $smooth ? GCOMP_TRANSITION_DEFAULT :
            GCOMP_TRANSITION_NONE);
    return $ch;
}
