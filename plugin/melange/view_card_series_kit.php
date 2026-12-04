<?php
// The first screen of a series on the kit (stage 9 К3б, c6 series*): what it shows (mel_oc_series_kit, read once a
// layout), the line of its seasons (mel_oc_seasons_line, the adapter of the card for MelKit::seasons_line; the
// numbers of the seasons by the tabs are those of the meta, MelOcNav seasons) or the tile of the retry with no meta
// (owner 04.12.2026, c6_retry (в)) - the blocks under the buttons of its page (mel_oc_series_blocks; the page is
// mel_oc_kit_page of view_card_movie.php) and their changes by a step (mel_oc_series_changes), the group C1 emptied
// under the head of an episode (mel_oc_c1_kids). Measures and places of the kit only (MelKit); the row of the episodes
// and the head of an episode are of view_card_series.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// What the first screen of the series of card $c on the kit shows (MelOcKit, read once a layout): the block C1 of its
// tile as in the info panel (mel_catv_c1) - its line of facts the year and the seasons of the meta with an episode out
// ("2008 · 5 сезонов"; none: the runtime of an episode, as the info panel), the description of the meta when the tile
// has none -, its title and English name and whether the background has the logo (mel_catv_c1_places); no line of the
// history or of a copy (the head of the episode in focus has it, mel_oc_ep_head); with no meta the line why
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

// The strip of the tile of the retry (MelKit::strip "rt"): one cell of the size of a still, so the focus comes to it
// as to an episode (owner 04.12.2026, c6_retry (в)).
/**
 * @return MelKitStrip
 */
function mel_oc_retry_strip()
{
    return array('id' => 'rt', 'n' => 1, 'w' => MEL_K_STILL_W, 'h' => MEL_K_STILL_H, 'step' => MEL_K_STILL_W + MEL_K_GAP_M,
        'vis' => 1, 'lead' => 0);
}

// The blocks of the series of card $c under its buttons at place $pos, each array(its gap to the block over it, the
// block), for mel_oc_kit_page: -m- the line of its seasons (MelKit::seasons of layout $l, tabs: the season of $pos
// open, in focus in the zone of the tabs; none of no season); with no meta (mel_oc_retry_on) -m- the hint of what DOWN
// shows (MelKit::row_head with no title, columns 1-12; of the kit $l, head) and the tile of the retry under it: the
// frame of a still with k_icon_rotate-ccw, "Серии не загрузились" and "ENTER — загрузить снова" (MelKit::still), the
// ring of the focus round it in the zone of the tabs (mel_oc_retry_strip; ENTER - mel_oc_retry).
/**
 * @param MelOcCard $c
 * @param array{btns: list<array{string, string, string}>, kit: MelOcKit|null, tabs?: MelKitSeasons|null, seasons?: list<int>} $l
 * @param MelOcPos $pos
 * @return list<array{string, MelKitItem}>
 */
function mel_oc_series_blocks($c, $l, $pos)
{
    if (!empty($l['tabs']) && isset($l['seasons']))
    {
        $k = intval(array_search($pos['s'], $l['seasons'], true));
        return array(array('m', MelKit::seasons($l['tabs'], $k, $pos['z'] === 'pill' ? $k : null)));
    }
    if (!mel_oc_retry_on($c))
        return array();
    $out = array();
    if ($l['kit'] && $l['kit']['head'])
    {
        $out[] = array('m', MelKit::row_head('', $l['kit']['head'][1], mel_oc_row_w()));
    }
    $cell = MelKit::still(array('icon' => 'k_icon_rotate-ccw', 'title' => mel_tr($c['ui'], 'card_eps_failed'),
        'line' => mel_tr($c['ui'], 'card_eps_retry')));
    $out[] = array($out ? 's' : 'm', MelKit::strip(mel_oc_retry_strip(), array($cell), 0, $pos['z'] === 'pill'));
    return $out;
}

// The changes of the line of the seasons of layout $l from place $old to $new (MelKit::seasons_step: the window, the
// tabs whose state changes, the count as the season changes), or of the ring of the tile of the retry as the focus
// comes to it or leaves it.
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
    else if (mel_oc_retry_on($c) && ($old['z'] === 'pill') !== ($new['z'] === 'pill'))
        $ch[] = mel_gc_change('rtrg', null, GCOMP_TRANSITION_NONE, MelKit::strip_ring(mel_oc_retry_strip(),
            $new['z'] === 'pill'));
    return $ch;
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

// The children of the group C1 (card_facts) of the page of layout $l: the block of its kit (MelKit::facts), empty with
// the head of an episode over it ($ep; mel_oc_head_changes) - of one height either way.
/**
 * @param MelOcNav $l
 * @param bool $ep
 * @return list<MelGcComp>
 */
function mel_oc_c1_kids($l, $ep)
{
    return MelKit::kids(MelKit::facts('card_facts', $ep || !$l['kit'] ? array() : $l['kit']['d']), 'card_facts');
}
