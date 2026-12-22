<?php
// The first screen of a series on the kit (stage 9 К3б, c6 series*): what it shows (mel_oc_series_kit, read once a
// layout), the line of its seasons (mel_oc_seasons_line, the adapter of the card for MelKit::seasons_line; the
// numbers of the seasons by the tabs are those of the meta, MelOcNav seasons) and the row of the episodes of the season
// open (MelKit::strip of mel_oc_eps_strip, its cells MelKit::still; its window round the focus and its steps:
// mel_oc_win, mel_oc_strip_step of view_card_rows_kit.php), or with no meta the tile of the retry, the one cell of that row (owner 04.12.2026, c6_retry (в)) - the blocks under the
// buttons of its page (mel_oc_series_blocks; the page is mel_oc_kit_page of view_card_kit.php); the group C1 of the
// page, the head of the episode in focus in the row in its place (mel_oc_c1_block); their changes by a step
// (mel_oc_series_changes). Measures and places of the kit only (MelKit); the episodes, the history and the keys of a
// series are of view_card_series.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// What the first screen of the series of card $c on the kit shows (MelOcKit, read once a layout): the block C1 of its
// tile as in the info panel (mel_catv_c1) - its line of facts the year and the seasons of the meta with an episode out
// ("2008 · 5 сезонов", "с 1999 · 23 сезона" of one still on by the meta; the meta with none: the runtime of an episode; no meta: the seasons of the tile, as the info panel,
// else the runtime), its description of mel_oc_desc -, its title and English name and whether the background has the logo (mel_catv_c1_places); no line of the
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
    if ($c['meta'])
    {
        $n = 0;
        foreach ($c['meta']['seasons'] as $s => $eps)
        {
            foreach ($eps as $ep)
            {
                if (mel_wh_main_season($s) && !$ep['soon'])
                {
                    $n++;
                    break;
                }
            }
        }
        $t['seasons'] = $n;
        $t['status'] = $c['meta']['status'];
    }
    $over = array('desc' => mel_oc_desc($c));
    $over['full'] = true;
    $card = mel_catv_card($t, true);
    $retry = mel_oc_retry_on($c);
    return array('d' => mel_catv_c1($t, $ui, $over), 'name' => mel_clean($t['name']), 'sub' => $t['englishTitle'],
        'logo' => $card['logo'], 'under' => null, 'lib' => null,
        'why' => !$c['meta'] && !$retry ? mel_tr($ui, 'cat_row_failed') : '',
        'head' => $retry && $more ? array('', mel_tr($ui, 'card_about_series'), '') : null);
}

// The line of seasons $seasons of card $c (MelKit::seasons_line $id, $w wide from the left of the word: the columns 1-12
// of the page): the word "Сезон", their numbers - of season 0 "Спецвыпуски" (card_specials, last in the meta) -, the
// count of each (mel_oc_count_text, the episodes on the disk of the copies of episodes $lib_eps). The specials alone: no
// word ("Спецвыпуски · 4 выпуска"). $seasons: of the layout (MelOcNav seasons, the keys of the seasons of the meta) - the
// numbers by its tabs (mel_oc_season_k).
/**
 * @param MelOcCard $c
 * @param list<int> $seasons
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @param int $w
 * @param string $id
 * @return MelKitSeasons
 */
function mel_oc_seasons_line($c, $seasons, $lib_eps, $w, $id = 'sn')
{
    $labels = array();
    $counts = array();
    foreach ($seasons as $s)
    {
        $labels[] = !mel_wh_main_season($s) ? mel_tr($c['ui'], 'card_specials') : strval($s);
        $counts[] = mel_oc_count_text($c, $s, $lib_eps);
    }
    return MelKit::seasons_line($id, $seasons === array(0) ? '' : mel_tr($c['ui'], 'card_season'), $labels, $counts, $w);
}

// The count of season $s: "13 серий", of the specials (season 0) "4 выпуска"; with episodes on the disk (of the copies of
// episodes $lib_eps, nav lib_eps; spec §7.4) " · 4 на диске" after it (card_on_disk).
/**
 * @param MelOcCard $c
 * @param int $s
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @return string
 */
function mel_oc_count_text($c, $s, $lib_eps)
{
    $n = count(mel_oc_eps($c, $s));
    $t = $n . ' ' . mel_gc_plural($c['ui'], $n, !mel_wh_main_season($s) ? 'card_specials' : 'card_eps');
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

// --- The row of the episodes.

// The strip of the row of the episodes of a season of $n (MelKit::strip "ep"): stills MEL_K_STILL_W x MEL_K_STILL_H
// (the cell MelKit::cell_h('still') high), m apart, 4 whole on the screen, the ring a cell off the edges of the window,
// then the row moves under it (MelKit::strip_off; c6 series_ep).
// The tile of the retry ($retry): the one cell of the row, a window of it alone (the hint of what DOWN shows at its
// right, mel_oc_series_blocks).
/**
 * @param int $n
 * @param bool $retry
 * @return MelKitStrip
 */
function mel_oc_eps_strip($n, $retry = false)
{
    return array('id' => 'ep', 'n' => $n, 'w' => MEL_K_STILL_W, 'h' => MEL_K_STILL_H, 'ch' => MelKit::cell_h('still'),
        'step' => MEL_K_STILL_W + MEL_K_GAP_M, 'vis' => $retry ? 1 : 4);
}

// The row of a series at place $pos: eps the episodes of its season, i the index of its episode (0 for none), off the
// cell at the left slot (MelKit::strip_off; the one there before: o "ep" of the place by its season, mel_oc_offs - of
// another season none, the row shown anew), lo..hi the cells of the panel (mel_oc_win), s the strip.
/**
 * @param MelOcCard $c
 * @param MelOcPos $pos
 * @return array{eps: list<MelCardEp>, i: int, off: int, lo: int, hi: int, s: MelKitStrip}
 */
function mel_oc_row($c, $pos)
{
    $eps = mel_oc_eps($c, $pos['s']);
    $s = mel_oc_eps_strip(count($eps));
    $i = max(0, mel_cm_ep_index($eps, $pos['e']));
    $ep = isset($pos['o']['ep']) && is_array($pos['o']['ep']) ? $pos['o']['ep'] : array();
    $off = MelKit::strip_off($s, $i, isset($ep[$pos['s']]) ? $ep[$pos['s']] : null);
    list($lo, $hi) = mel_oc_win($s, $off);
    return array('eps' => $eps, 'i' => $i, 'off' => $off, 'lo' => $lo, 'hi' => $hi, 's' => $s);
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
// description (MelKit::card_desc as that of C1: 4 lines, "…" and the icon of the full text on the last; not out yet
// none) and with its copy on the disk $copy (mel_oc_lib_ep_cur; B10 A) the description in 2 lines -s- the line of the
// copy (mel_oc_copy_line, one copy: no tail).
// cut (true): the description ends with "…" (as of MelKit::facts).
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
            array('w' => max(0, MelKit::room($w, array($se), $sp))))), $sp, 'ep facts');
    }
    if ($blocks)
        $gaps[] = 's';
    $blocks[] = $se;
    $desc = $ep['soon'] ? '' : mel_clean($ep['desc']);
    if ($desc !== '')
    {
        $gaps[] = 'm';
        $blocks[] = MelKit::card_desc($desc, $copy ? 2 : 4, $w, true);
    }
    $cut = $desc !== '' && !empty($blocks[count($blocks) - 1]['cut']);
    if ($copy)
    {
        $gaps[] = $desc !== '' ? 's' : 'm';
        $blocks[] = mel_oc_copy_line($ui, $copy, 1);
    }
    $out = MelKit::group($id, MelKit::stack($blocks, $gaps, 'ep head'), array('w' => $w, 'h' => MelKit::c1_h()));
    if ($cut)
        $out['cut'] = true;
    return $out;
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
        return mel_oc_ep_head(MEL_OC_C1, $c, $ep, mel_oc_lib_ep_cur($l, $ep['s'], $ep['e']));
    return MelKit::facts(MEL_OC_C1, $l['kit']['d']);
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
    $on = $pos['z'] === 'row';
    if ($l['tabs'])
    {
        $k = mel_oc_season_k($l, $pos['s']);
        $row = mel_oc_row($c, $pos);
        return array(array('m', MelKit::seasons($l['tabs'], $k, $pos['z'] === 'pill' ? $k : null)),
            array('s', MelKit::strip($row['s'], mel_oc_ep_cells($c, $l, $row['eps'], $row['lo'], $row['hi']), $row['i'],
            $on, $row['off'])));
    }
    if (!mel_oc_retry_on($c))
        return array();
    $cell = MelKit::still(array('icon' => 'k_icon_rotate-ccw', 'title' => mel_tr($c['ui'], 'card_eps_failed'),
        'line' => mel_tr($c['ui'], 'card_eps_retry')));
    $tile = MelKit::strip(mel_oc_eps_strip(1, true), array($cell), 0, $on);
    if (!$l['kit']['head'])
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
        $o = mel_oc_season_k($l, $old['s']);
        $n = mel_oc_season_k($l, $new['s']);
        foreach (MelKit::seasons_step($l['tabs'], $o, $old['z'] === 'pill' ? $o : null, $n, $new['z'] === 'pill' ? $n : null)
            as $id => $v)
            $ch[] = mel_gc_change($id, $v[0], GCOMP_TRANSITION_NONE, $v[1]);
    }
    $ch = array_merge($ch, mel_oc_row_changes($c, $l, $old, $new));
    if (mel_oc_ep_on($c, $new) !== mel_oc_ep_on($c, $old))
        $ch[] = mel_gc_change(MEL_OC_C1, null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_oc_c1_block($c, $l, $new), MEL_OC_C1));
    return $ch;
}

// The changes of the row of a series from $old to $new (mel_oc_strip_step; another season, or the left slot at $old not
// known - mel_oc_off_sure: the panel holds another strip). The tile of the retry: its ring alone, shown or hidden as the
// focus comes to the row or leaves it.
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
    $row = mel_oc_row($c, $new);
    $ow = mel_oc_row($c, $old);
    $eps = $row['eps'];
    $cells = function ($lo, $hi) use ($c, $l, $eps) {
        return mel_oc_ep_cells($c, $l, $eps, $lo, $hi);
    };
    $oi = $new['s'] === $old['s'] && mel_oc_off_sure($ow['s'], $ow['i'], $old) ? $ow['i'] : null;
    return mel_oc_strip_step($row['s'], array('i' => $oi, 'on' => $was, 'off' => $ow['off']),
        array('i' => $row['i'], 'on' => $on, 'off' => $row['off']), $cells);
}
