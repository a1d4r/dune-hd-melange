<?php
// The UI kit, the class its callers name (MelKit::): the builders of whole screens and overlays - the side panel, the
// own dialog and the wait window, the screen of an error or a wait, the settings screen - over the components
// (kit_comp.php, MelKitComp) and the layout core (kit_layout.php, MelKitLayout: the item and its edges, text, icon,
// box, row, stack) it inherits: MelKit <- MelKitComp <- MelKitLayout, one static state, that of the core. The core
// calls no component and no builder, a component no builder.
// Required by main.php after gcomps.php. PHP 5.3.6, firmware API only.
// Types in the PHPDoc (MelKitItem): phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/kit_comp.php';

class MelKit extends MelKitComp
{
    // --- The side panel on the right (stage 6a): the builders. The keys, the state of an open panel and its changes:
    // kit_panel.php. Coordinates of the panel (its left 0, the top of the screen 0).

    // A line of the panel MEL_K_STEP_PANEL high and MEL_K_PANEL_W wide as the group $id (a panel whose id goes by the
    // key of its content, not its place: «Переместить» moves it by its geometry), its top at $y. One geometry in every
    // state, so a screen changes the state by its children. $r:
    //   state     '' text 1; focus white on the plate panel_row_on (the whole line high, as r5; MEL_K_PANEL_INSET
    //             from both sides); move, a line taken by «Переместить»: focus and ⇅ on the right (k_icon_arrow-up-down
    //             MEL_K_ICON_PANEL_MOVE);
    //   label     MEL_K_PX_ROW, MEL_K_PANEL_INSET + MEL_K_PANEL_INNER from the left, after the icon or the square:
    //   icon      k_icon_* ('' or none: no icon), or check (true or false: k_icon_square-check, k_icon_square; an
    //             unchecked square text 3 off focus), MEL_K_ICON_PANEL (its strokes from the left, its place that
    //             wide: slot) -MEL_K_ICON_GAP_PANEL- the label;
    //   detail    after the label « · detail» in text 2 («Debrid · Real-Debrid»), cut first;
    // on the right, as far from the right edge, one of: value (text 2) -xs- the chevron › MEL_K_ICON_PANEL_CHEVRON
    // when chevron (a submenu); count (MEL_K_PX_CAPTION, text 3: «6» balancers of a voice); picked, the chosen one
    // (k_icon_check MEL_K_ICON_PANEL), before it -s- the direction way (an icon, MEL_K_ICON_SORT). The count stands on
    // the baseline of the label, the rest on the line. The label and its detail are cut with "…" MEL_K_GAP_M before
    // the right part. Edges: the box of the line.
    /**
     * @param string $id
     * @param MelKitPanelRow $r
     * @param int $y
     * @return MelKitItem
     */
    public static function panel_row($id, $r, $y = 0)
    {
        $state = self::state('panel row', isset($r['state']) ? (string) $r['state'] : '', array('focus', 'move'));
        $on = $state !== '';
        $fg = $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1;
        $fg2 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2;
        $fg3 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT3;
        $h = MEL_K_STEP_PANEL;
        $cy = $y + intval($h / 2);
        $cx0 = MEL_K_PANEL_INSET + MEL_K_PANEL_INNER;
        $cx1 = MEL_K_PANEL_W - $cx0;
        $parts = array(self::box(array(), 0, $y, MEL_K_PANEL_W, $h));
        if ($on)
            $parts[] = self::plate_at('panel_row_on', MEL_K_PANEL_INSET, $y, MEL_K_PANEL_W - 2 * MEL_K_PANEL_INSET, $h);
        // The right part, set from the right edge of the content.
        $right = array();
        $rgap = array();
        if ($state === 'move')
            $right[] = self::icon('k_icon_arrow-up-down', MEL_K_ICON_PANEL_MOVE, $fg2);
        elseif (!empty($r['picked']))
        {
            if (isset($r['way']) && $r['way'] !== '')
            {
                $right[] = self::icon($r['way'], MEL_K_ICON_SORT, $fg2);
                $rgap[] = MEL_K_GAP_S;
            }
            $right[] = self::icon('k_icon_check', MEL_K_ICON_PANEL, $fg);
        }
        elseif (isset($r['count']) && $r['count'] !== '')
            $right[] = self::text($r['count'], MEL_K_PX_CAPTION, $fg3);
        else
        {
            if (isset($r['value']) && $r['value'] !== '')
            {
                $right[] = self::text($r['value'], MEL_K_PX_ROW, $fg2);
                $rgap[] = MEL_K_GAP_XS;
            }
            if (!empty($r['chevron']))
                $right[] = self::icon('k_icon_chevron-right', MEL_K_ICON_PANEL_CHEVRON, $fg2);
            else
                $rgap = array();
        }
        // Its width first: row sets it from its left, and the trace has it where it stands.
        $rw = array_sum($rgap);
        foreach ($right as $it)
            $rw += $it['x1'] - $it['x0'];
        $edge = $right ? $cx1 - $rw - MEL_K_GAP_M : $cx1;
        $left = array();
        if (isset($r['check']))
            $left[] = self::slot(self::icon($r['check'] ? 'k_icon_square-check' : 'k_icon_square', MEL_K_ICON_PANEL,
                $r['check'] ? $fg : $fg3));
        elseif (isset($r['icon']) && $r['icon'] !== '')
            $left[] = self::slot(self::icon($r['icon'], MEL_K_ICON_PANEL, $fg));
        $gaps = $left ? array(MEL_K_ICON_GAP_PANEL) : array();
        $lx = $cx0 + ($left ? MEL_K_ICON_PANEL + MEL_K_ICON_GAP_PANEL : 0);
        $room = max(0, $edge - $lx);
        $label = self::text($r['label'], MEL_K_PX_ROW, $fg, array('w' => $room));
        $left[] = $label;
        // « · detail» after the label: a space as the gap (a label loses its spaces at the ends, mel_clean).
        $sp = self::w(' ', MEL_K_PX_ROW);
        $rest = $room - ($label['x1'] - $label['x0']) - $sp;
        if (isset($r['detail']) && $r['detail'] !== '' && $rest > 0)
        {
            $det = self::cut("\xC2\xB7 " . $r['detail'], MEL_K_PX_ROW, MEL_K_FACE_REGULAR, $rest);
            if ($det !== "\xE2\x80\xA6")
            {
                $left[] = self::text($det, MEL_K_PX_ROW, $fg2);
                $gaps[] = $sp;
            }
        }
        $lrow = self::row_at($left, $gaps, $cx0, $cy, 'panel row');
        if ($right)
        {
            // A text on the right (the count, smaller) on the baseline of the label, as two texts of a row; two rows,
            // not one: the icons of the right part stay on the centre of the line.
            $text = isset($right[0]['base'], $lrow['base']);
            $rrow = self::row_at($right, $rgap, $cx1 - $rw, $text ? $right[0]['cy'] + $lrow['base'] - $right[0]['base'] : $cy,
                'panel row right');
            if ($text && self::$trace !== null)
                self::trace('row', array($lrow, $rrow), 0, 'panel row sides');
            $parts[] = $rrow;
        }
        $parts[] = $lrow;
        $it = self::join('panel_row', $parts);
        $it['mid'] = $cy;
        $it['cy'] = $cy;
        return self::group($id, $it);
    }

    // Value $value of a line of the panel (panel_row) of label $label with an icon and a chevron, cut with "…" to what
    // the label whole leaves of the line: panel_row cuts the label, not the value (a long value would eat it).
    /**
     * @param string $label
     * @param string $value
     * @return string
     */
    public static function panel_value($label, $value)
    {
        $room = MEL_K_PANEL_W - 2 * (MEL_K_PANEL_INSET + MEL_K_PANEL_INNER) - MEL_K_ICON_PANEL - MEL_K_ICON_GAP_PANEL -
            self::w($label, MEL_K_PX_ROW) - MEL_K_GAP_M - MEL_K_GAP_XS - MEL_K_ICON_PANEL_CHEVRON;
        return self::cut($value, MEL_K_PX_ROW, MEL_K_FACE_REGULAR, max(0, $room));
    }

    // The head of a panel: the title (MEL_K_PX_PANEL_HEAD, text 1) with its line at
    // MEL_K_PANEL_TITLE_Y + MEL_K_PANEL_TITLE_H / 2, from the left of the content, cut to its width; $back (a submenu
    // in the place of the panel): ‹ before it (k_icon_chevron-left MEL_K_ICON_PANEL_BACK, text 2), the content edge
    // at its strokes, -s- the title (r6 panel_title).
    /**
     * @param string $title
     * @param bool $back
     * @return MelKitItem
     */
    public static function panel_head($title, $back = false)
    {
        $cx0 = MEL_K_PANEL_INSET + MEL_K_PANEL_INNER;
        $w = MEL_K_PANEL_W - 2 * $cx0;
        $y = MEL_K_PANEL_TITLE_Y + MEL_K_PANEL_TITLE_H / 2;
        if (!$back)
            return self::text_at($title, MEL_K_PX_PANEL_HEAD, MEL_K_C_TEXT1, $cx0, $y, array('w' => $w));
        $b = self::icon('k_icon_chevron-left', MEL_K_ICON_PANEL_BACK, MEL_K_C_TEXT2, array('tight' => true));
        $t = self::text($title, MEL_K_PX_PANEL_HEAD, MEL_K_C_TEXT1,
            array('w' => max(0, $w - ($b['x1'] - $b['x0']) - MEL_K_GAP_S)));
        return self::row_at(array($b, $t), 's', $cx0, $y, 'panel head');
    }

    // The line «Готово» of a check list as the group $id: the button $label (k_icon_check; $state '' or focus, see
    // button) MEL_K_GAP_XS left of the content (r5), its centre at $cy; on the baseline of its label $count
    // (MEL_K_PX_CAPTION, text 3: «Выбрано: 2 из 9»; '' none) to the right edge of the content. Edges: those of the
    // button and the count.
    /**
     * @param string $id
     * @param string $label
     * @param string $count
     * @param string $state
     * @param int $cy
     * @return MelKitItem
     */
    public static function panel_done($id, $label, $count, $state = '', $cy = 0)
    {
        $cx0 = MEL_K_PANEL_INSET + MEL_K_PANEL_INNER;
        $b = self::button_at($label, 'k_icon_check', $state, $cx0 - MEL_K_GAP_XS, $cy);
        $parts = array($b);
        if ($count !== '')
        {
            // On the baseline of the label of the button, not on its line.
            $c = self::text($count, MEL_K_PX_CAPTION, MEL_K_C_TEXT3);
            $parts[] = self::move($c, MEL_K_PANEL_W - $cx0 - $c['x1'], isset($b['label_base'], $c['base']) ?
                $b['label_base'] - $c['base'] : 0);
        }
        $it = self::join('panel_done', $parts);
        $it['mid'] = $b['mid'];
        $it['cy'] = $b['cy'];
        $it['caps'] = true;
        return self::group($id, $it);
    }

    // The side panel V2 over a screen (r5 panel, r6 sub_panel) from the top down by stack: the head (panel_head)
    // [-xs- sub] -m- (after sub -s-) the groups of lines, -s- a rule (MEL_K_C_LINE, 1 px) -s- between them; the last
    // group is the list: its lines in the panel {id}_rows inside the clipping panel {id}_list, MEL_K_PANEL_VIS of them
    // shown from line top, more: the scroll bar (bar scroll, MEL_K_PANEL_SCROLL_W, MEL_K_GAP_XS from the right edge of
    // the panel, its thumb {id}_thumb) on the right of the list; then -s- the hint «› hint» (the key of RIGHT: hint),
    // -m- the line done (panel_done, the group {id}_done) and -m- the note (MEL_K_PX_CAPTION, text 3, 2 lines a step
    // MEL_K_STEP_PANEL_NOTE). $v:
    //   id      the prefix of the ids (default kp): {id}_dim, the dim of the screen (a panel of the screen with its
    //           rect: a submenu changes its colour by its children), and the panel {id}_pnl;
    //   title, back, sub  the title, ‹ before it (a submenu) and the subtitle (MEL_K_PX_SECONDARY, text 2; '' none);
    //   dim     dim (MEL_K_C_DIM: «Действия») or dim_strong (MEL_K_C_DIM_STRONG: «Озвучка», «Балансеры»);
    //   x       the left of the panel (default 1920 - MEL_K_PANEL_W; 1920: off the screen, to slide in);
    //   groups  lists of lines, a line array('id' => the id of its group, …$r of panel_row);
    //   top     the first line of the list shown (default 0; kept within the list); of a text the first one shown;
    //   text    a panel of texts, no groups: the texts with no cursor (panel_text) -m- under the head;
    //   hint, note  '' or none: none; done: null or array('label', 'count', 'state') of panel_done.
    // Its edges: the screen; ids: those of its components with ids.
    /**
     * @param MelKitPanel $v
     * @return MelKitItem
     */
    public static function panel($v)
    {
        $p = isset($v['id']) ? (string) $v['id'] : 'kp';
        $W = MEL_K_PANEL_W;
        $cx0 = MEL_K_PANEL_INSET + MEL_K_PANEL_INNER;
        $blocks = array(self::panel_head($v['title'], !empty($v['back'])));
        $gaps = array();
        $sub = isset($v['sub']) ? (string) $v['sub'] : '';
        if ($sub !== '')
        {
            $blocks[] = self::text_at($sub, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, $cx0, 0, array('w' => $W - 2 * $cx0));
            $gaps[] = 'xs';
        }
        $groups = $v['groups'];
        $last = count($groups) - 1;
        foreach ($groups as $g => $lines)
        {
            if ($g)
            {
                $blocks[] = self::box(array(mel_gc_rect(mel_gc_at($W - 2 * $cx0, 1, $cx0, 0), MEL_K_C_LINE)), $cx0, 0,
                    $W - 2 * $cx0, 1);
                $gaps[] = 's';
                $gaps[] = 's';
            }
            else
                $gaps[] = $sub !== '' ? 's' : 'm';
            $rows = array();
            foreach ($lines as $k => $r)
                $rows[] = self::panel_row(isset($r['id']) ? $r['id'] : '', $r, $k * MEL_K_STEP_PANEL);
            $blocks[] = $g < $last ? self::join('panel_group', $rows)
                : self::panel_list($p, $rows, isset($v['top']) ? (int) $v['top'] : 0);
        }
        if (isset($v['text']))
        {
            $t = self::panel_text($p, $v['text'], isset($v['top']) ? (int) $v['top'] : 0);
            $blocks[] = $t['it'];
            $gaps[] = 'm';
        }
        if (isset($v['hint']) && $v['hint'] !== '')
        {
            $blocks[] = self::hint(array(array('k_icon_chevron-right', (string) $v['hint'])), $cx0, 0, 'panel hint');
            $gaps[] = 's';
        }
        if (!empty($v['done']))
        {
            $d = $v['done'];
            $blocks[] = self::panel_done("{$p}_done", $d['label'], $d['count'], $d['state']);
            $gaps[] = 'm';
        }
        if (isset($v['note']) && $v['note'] !== '')
        {
            $blocks[] = self::text_at((string) $v['note'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $cx0, 0, array('w' => $W - 2 * $cx0,
                'lines' => 2, 'ls' => MEL_K_STEP_PANEL_NOTE - MEL_K_PX_CAPTION));
            $gaps[] = 'm';
        }
        // The first block stays: the head is set by its line.
        $body = self::stack($blocks, array_slice($gaps, 0, max(0, count($blocks) - 1)), 'panel');
        $x = isset($v['x']) ? (int) $v['x'] : 1920 - $W;
        $dim = isset($v['dim']) && $v['dim'] === 'dim_strong' ? MEL_K_C_DIM_STRONG : MEL_K_C_DIM;
        $pnl = mel_gc_panel("{$p}_pnl", mel_gc_at($W, 1080, $x, 0), array_merge(array(
            mel_gc_rect(mel_gc_at($W, 1080, 0, 0), MEL_K_C_PANEL), mel_gc_rect(mel_gc_at(1, 1080, 0, 0), MEL_K_C_LINE)),
            $body['defs']));
        $full = mel_gc_at(1920, 1080, 0, 0);
        $out = self::box(array(mel_gc_panel("{$p}_dim", $full, array(mel_gc_rect($full, $dim))), $pnl), 0, 0, 1920, 1080);
        $out['kind'] = 'panel';
        return $out;
    }

    // The list of a panel: $rows (lines at y 0, 64, …) in the panel {$p}_rows moved up by $top lines inside the
    // clipping panel {$p}_list of MEL_K_PANEL_VIS lines at most, the scroll bar over its right when they are more
    // (panel_scroll).
    /**
     * @param string $p
     * @param list<MelKitItem> $rows
     * @param int $top
     * @return MelKitItem
     */
    private static function panel_list($p, $rows, $top)
    {
        $W = MEL_K_PANEL_W;
        $n = count($rows);
        $h = min($n, MEL_K_PANEL_VIS) * MEL_K_STEP_PANEL;
        $s = self::panel_scroll($p, $n, $top);
        $defs = array();
        foreach ($rows as $r)
            $defs = array_merge($defs, $r['defs']);
        $in = array_merge(array(mel_gc_panel("{$p}_rows", $s['rows'], $defs)), $s['bar']);
        // Options 0: the panel clips its children (the lines out of the window).
        $out = self::box(array(mel_gc_panel("{$p}_list", mel_gc_at($W, $h, 0, 0), $in, 0)), 0, 0, $W, $h);
        $out['kind'] = 'panel_list';
        return $out;
    }

    // The scroll of the list of a panel, $n lines from line $top (kept within the list): rows, the geometry of the
    // panel of its lines {$p}_rows (moved up by top lines); bar, the scroll bar (bar scroll, MEL_K_PANEL_SCROLL_W,
    // MEL_K_GAP_XS from the right edge of the panel) when more than MEL_K_PANEL_VIS, else none; thumb, the geometry of
    // its thumb {$p}_thumb or null. A key of an open panel moves the list by them, without its lines (kit_panel.php).
    /**
     * @param string $p
     * @param int $n
     * @param int $top
     * @return array{rows: MelGcGeom, bar: list<MelGcComp>, thumb: MelGcGeom|null}
     */
    public static function panel_scroll($p, $n, $top)
    {
        $W = MEL_K_PANEL_W;
        $vis = min($n, MEL_K_PANEL_VIS);
        $top = max(0, min($top, $n - $vis));
        $out = array('rows' => mel_gc_at($W, $n * MEL_K_STEP_PANEL, 0, -$top * MEL_K_STEP_PANEL), 'bar' => array(),
            'thumb' => null);
        if ($n > $vis)
        {
            $bar = self::bar_at('scroll', $W - MEL_K_GAP_XS - MEL_K_PANEL_SCROLL_W, 0, MEL_K_PANEL_SCROLL_W,
                $vis * MEL_K_STEP_PANEL, $top / ($n - $vis), array('part' => $vis / $n, 'id' => "{$p}_thumb"));
            $out['bar'] = $bar['defs'];
            foreach ($bar['defs'] as $d)
            {
                if (isset($d[GComponentDef::id]) && $d[GComponentDef::id] === "{$p}_thumb")
                    $out['thumb'] = $d[GComponentDef::geom_def];
            }
        }
        return $out;
    }

    // The texts of a panel with no cursor and no action (the reasons of the errors; owner 27.11.2026), a page of them
    // from text $top (kept within what pages there are): each MEL_K_PX_SECONDARY, text 1, from the left of the content,
    // wrapped in 2 lines a step MEL_K_STEP_PANEL_TEXT (more: the second ends with "…"), -s- between them; as many whole
    // ones as fit MEL_K_PANEL_TEXT_H from the top of the capitals of the first to the bottom of the last (one at least),
    // what does not fit whole is of the next page. The last page is full: it ends with the last text. More than a
    // page: the scroll bar (bar scroll, as that of the list, MEL_K_PANEL_TEXT_H high) with its thumb at the page.
    // -> it, the group {$p}_text (the panel wide, MEL_K_PANEL_TEXT_H high whatever the page: a key changes the page by
    // its children; its top the top of the capitals of the first text, its bottom of a single page that of the last);
    // top, the first text shown; up, down: the first text of the page before and after (top itself: none).
    /**
     * @param string $p
     * @param list<string> $texts
     * @param int $top
     * @return array{it: MelKitItem, top: int, up: int, down: int}
     */
    public static function panel_text($p, $texts, $top)
    {
        $W = MEL_K_PANEL_W;
        $H = MEL_K_PANEL_TEXT_H;
        $cx0 = MEL_K_PANEL_INSET + MEL_K_PANEL_INNER;
        $n = count($texts);
        $its = array();
        // The top of each text from that of the first, as stack sets them; $at[$n]: where one more would be.
        $at = array(0);
        foreach ($texts as $i => $s)
        {
            $its[] = self::text_at($s, MEL_K_PX_SECONDARY, MEL_K_C_TEXT1, $cx0, 0, array('w' => $W - 2 * $cx0, 'lines' => 2,
                'ls' => MEL_K_STEP_PANEL_TEXT - MEL_K_PX_SECONDARY));
            $at[] = $at[$i] + $its[$i]['bottom'] - $its[$i]['top'] + MEL_K_GAP_S;
        }
        // The first text of the last page: the rest fits from it.
        for ($max = 0; $max < $n - 1 && $at[$n] - MEL_K_GAP_S - $at[$max] > $H; $max++);
        $top = max(0, min($top, $max));
        for ($end = $top + 1; $end < $n && $at[$end + 1] - MEL_K_GAP_S - $at[$top] <= $H; $end++);
        for ($up = $top; $up > 0 && $at[$top] - MEL_K_GAP_S - $at[$up - 1] <= $H; $up--);
        $parts = array(self::box(array(), 0, 0, $W, $H));
        if ($n)
            $parts[] = self::stack_at(array_slice($its, $top, $end - $top), 's', 0, 'panel text');
        if ($max > 0)
            $parts[] = self::bar_at('scroll', $W - MEL_K_GAP_XS - MEL_K_PANEL_SCROLL_W, 0, MEL_K_PANEL_SCROLL_W, $H,
                $at[$top] / $at[$max], array('part' => ($at[$end] - $at[$top]) / $at[$n], 'id' => "{$p}_thumb"));
        $it = self::group("{$p}_text", self::join('panel_text', $parts));
        // Its visible bottom: that of the last text of a single page (no bar down to the end of the page).
        if (!$max && $n)
            $it['bottom'] = $it['top'] + $at[$n] - MEL_K_GAP_S;
        return array('it' => $it, 'top' => $top, 'up' => $top > 0 ? min($up, $top - 1) : 0,
            'down' => min($end, $max));
    }

    // --- The own dialog and the wait window over a screen (stage 6b-1): the builders. The keys, the state and the
    // ticks: kit_dlg.php. Coordinates of the screen.

    // The own dialog (r6 D1-D3; owner 19.11: the buttons in a line on the left, under the text): the shade {id}_dim
    // (MEL_K_C_SCRIM, one for all the screens) over the screen and the window {id}_win, MEL_K_DIALOG_W wide, centred on
    // the screen: the plate dialog and over it its outline dialog_line. In it from the top down by stack, -l- from its
    // top: the head {id}_head, the title (MEL_K_PX_STATUS_TITLE, text 1, 2 lines a step MEL_K_STEP_DIALOG_TITLE) after
    // the icon (MEL_K_ICON_DIALOG, in a column that wide, its strokes from MEL_K_DIALOG_PAD -MEL_K_ICON_GAP_DIALOG- the
    // title, on the centre of the
    // capitals of its first line; the rhythm goes by the title, the icon stands over it, as r6) -s- the text {id}_text
    // (MEL_K_PX_DESCRIPTION, text 2, 3 lines a step MEL_K_STEP_DIALOG_TEXT) -m- the buttons {id}_b0, {id}_b1, …
    // (button, MEL_K_DIALOG_BTN_GAP apart, from MEL_K_DIALOG_PAD) -l- the bottom of the window (no buttons: -m-). The text and what
    // follows it start where the title does. A line of buttons wider than the window: the window wider, up to
    // MEL_K_DIALOG_W_MAX (the title and the text with it); wider still, the buttons that do not fit on a second line,
    // from the left too, -s- under the first (lead 19.11, in «the buttons in a line on the left» of the owner). $v:
    //   id       the prefix of the ids (default dlg);
    //   icon     k_icon_* ('' or none: no icon, the title from MEL_K_DIALOG_PAD); tone: its colour, '' text 2, warn,
    //            err, ok (another: logged once, '');
    //   title, text  the text '' or none: no block;
    //   buttons  list of array('label', 'icon' (k_icon_*, '' none), 'state' ('' or focus, see button)); 3 at most
    //            (more: logged once, the first 3); none: no line of buttons.
    // Every block is a group of its id, the head and the text as wide as the content: a key or a tick changes a block
    // by its children (one geometry in every state of the buttons). Edges: the screen.
    /**
     * @param array<string, mixed> $v
     * @return MelKitItem
     */
    public static function dialog($v)
    {
        $f = self::frame($v);
        $blocks = array();
        $gaps = array();
        $text = isset($v['text']) ? (string) $v['text'] : '';
        if ($text !== '')
        {
            $blocks[] = self::wide("{$f['p']}_text", self::text_at($text, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, $f['tx'], 0,
                array('w' => $f['tw'], 'lines' => 3, 'ls' => MEL_K_STEP_DIALOG_TEXT - MEL_K_PX_DESCRIPTION)), $f['tx'],
                $f['W'] - MEL_K_DIALOG_PAD);
            $gaps[] = 's';
        }
        return self::framed($f, $blocks, $gaps, 'm');
    }

    // The wait window over a screen (owner 19.11: the wait of a screen of ours is a window over it; owner 27.11.2026,
    // frames P1: the bar is the main thing, nothing wraps): the frame of the dialog (see dialog: the shade, the window,
    // the head, the buttons), its title one line, and on its line at the right pad the time {id}_time
    // (MEL_K_PX_SECONDARY, text 3: «прошло 25 с»; the title cut MEL_K_GAP_M before it). Under the head by stack:
    //   -s- the facts {id}_facts (MEL_K_PX_SECONDARY, text 3: «Джентльмены (2019) · 4K · Remux · 24.2 ГБ»; '' or
    //       none: no block);
    //   -m- (with no facts -s-) the stage {id}_stage: the stage on the left («Буфер»), the count at the right pad
    //       («28 из 32 МБ»), both MEL_K_PX_DESCRIPTION, text 2; always there, either may be '';
    //   -xs- the bar {id}_bar (bar wait MEL_K_DIALOG_BAR_H high, done share of it), always there: the empty track at 0;
    //   -m- the foot {id}_foot: two facts at the edges (MEL_K_PX_SECONDARY), foot_l on the left in the colour of
    //       foot_tone («Скорость 17 Мбит/с, нужно ~69 Мбит/с» in warn), foot_r at the right pad in text 3 («Пиров 9 из
    //       31, сидов 8»); there by foot (bool: what the wait said at its open - a tick with both '' leaves the
    //       line empty, the window keeps its height); foot not given: there when either fact is;
    //   -m- the buttons (under the bar, with no foot: -l-).
    // Every text is one line: the facts cut with «…» at the width of the content; of two at the edges the right one
    // whole (wider than the content: cut), the left one cut MEL_K_GAP_M before it. $v: id, icon, tone, title, buttons
    // (as dialog), time, facts, stage, count, share (0..1; none: 0), foot, foot_l, foot_r, foot_tone ('' text 3, warn,
    // err, ok). The blocks from the title to the right pad, each a group of its id as wide as the content: a tick changes
    // them by their children, the window whole only when the facts, the foot or a button come or go.
    /**
     * @param array<string, mixed> $v
     * @return MelKitItem
     */
    public static function wait_box($v)
    {
        $f = self::frame($v, 1, isset($v['time']) ? (string) $v['time'] : '');
        $p = $f['p'];
        $x0 = $f['tx'];
        $x1 = $f['W'] - MEL_K_DIALOG_PAD;
        $blocks = array();
        $gaps = array();
        $facts = isset($v['facts']) ? (string) $v['facts'] : '';
        if ($facts !== '')
        {
            $blocks[] = self::wide("{$p}_facts", self::text_at($facts, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, $x0, 0,
                array('w' => $f['tw'])), $x0, $x1);
            $gaps[] = 's';
        }
        $blocks[] = self::wide("{$p}_stage", self::sides(isset($v['stage']) ? (string) $v['stage'] : '',
            isset($v['count']) ? (string) $v['count'] : '', MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, MEL_K_C_TEXT2, $x0, $x1,
            'wait stage'), $x0, $x1);
        $gaps[] = $facts !== '' ? 'm' : 's';
        $blocks[] = self::group("{$p}_bar", self::bar_at('wait', $x0, 0, $f['tw'], MEL_K_DIALOG_BAR_H,
            isset($v['share']) ? (float) $v['share'] : 0));
        $gaps[] = 'xs';
        $fl = isset($v['foot_l']) ? (string) $v['foot_l'] : '';
        $fr = isset($v['foot_r']) ? (string) $v['foot_r'] : '';
        $foot = isset($v['foot']) ? (bool) $v['foot'] : $fl !== '' || $fr !== '';
        if ($foot)
        {
            $blocks[] = self::wide("{$p}_foot", self::sides($fl, $fr, MEL_K_PX_SECONDARY, self::tone_color(
                'wait foot tone', isset($v['foot_tone']) ? (string) $v['foot_tone'] : '', MEL_K_C_TEXT3), MEL_K_C_TEXT3,
                $x0, $x1, 'wait foot'), $x0, $x1);
            $gaps[] = 'm';
        }
        return self::framed($f, $blocks, $gaps, $foot ? 'm' : 'l');
    }

    // --- The screen of an error or a wait of the whole screen (stage 6b-2): the builder. Its folder, keys and ticks:
    // kit_scr.php. Coordinates of the screen.

    // The screen of an error, of «no releases» or of a wait (r6 E1-E3, N1-N3, W1; owner 19.11: the whole screen, a
    // column on the left as the settings and the card), two components:
    //   {id}_bg   the background: of a title (bg, its card/v1 with the logo baked in; nl while it loads and when it
    //             fails) under the mask k_mask_page; none (bg '') the background of the screens with no
    //             title (page_back). With no logo (bg '' or logo false) the head of Melange (page_bg): its logo
    //             MEL_K_PAGE_LOGO (the icon of the plugin) by what is painted of it from the left margin of the wide
    //             page, its top l under the line top, -m- the block of «Melange» (MEL_K_PX_PAGE_TITLE, text 1) -xs-
    //             sub (MEL_K_PX_CAPTION, text 3: «Каталог», the name of the title; '' none) on the centre of that
    //             drawing;
    //   {id}_col  the column, from the top down by stack: the bottom of the logo of card/v1 (MEL_K_PAGE_LOGO_BOTTOM) -l-
    //             (no logo: from MEL_K_PAGE_TOP) the head {id}_head, the icon (MEL_K_ICON_PAGE, in a column that
    //             wide, its strokes from
    //             MEL_K_PAGE_X -MEL_K_ICON_GAP_PAGE- the title, on its line; the rhythm goes by the
    //             title) and the title (MEL_K_PX_PAGE_TITLE, text 1, one line cut with «…» at MEL_K_PAGE_TEXT_W) -xs- the
    //             text {id}_text (MEL_K_PX_DESCRIPTION, text 2, 3 lines a step MEL_K_STEP_DIALOG_TEXT) -s- the bar
    //             {id}_bar (bar wait MEL_K_DIALOG_BAR_H high, MEL_K_PAGE_BAR_W wide, done share of it) -s- the live
    //             line {id}_live (MEL_K_PX_SECONDARY, text 3: «прошло 25 с») -m- the buttons {id}_b0, {id}_b1, …
    //             (button, MEL_K_DIALOG_BTN_GAP apart, from MEL_K_PAGE_X) -l- the detail {id}_detail
    //             (MEL_K_PX_CAPTION, text 3, from MEL_K_PAGE_X: «Код ошибки плеера: 99»). The gaps as named are
    //             those of a full column: under a text a gap is a step less than under the bar or the buttons (the
    //             live line under a text -xs-, the buttons under the bar -l-, the detail under a text -m-). The text,
    //             the bar and the live line start where the title does; a block '' or none (share null) is not there.
    // $v: id (default err); bg, nl (null none), logo (bool), sub; icon (k_icon_*, '' none), tone (as dialog: '' text 2,
    // warn, err, ok); title, text, live, share, detail; buttons (as dialog, 3 at most). Every block of the column is a group of
    // its id, the head, the text and the live line as wide as the column: a key or a tick changes a block by its
    // children (mel_dlg_diff of the two components). Edges: the screen.
    /**
     * @param array<string, mixed> $v
     * @return MelKitItem
     */
    public static function error_screen($v)
    {
        $p = isset($v['id']) ? (string) $v['id'] : 'err';
        $bg = isset($v['bg']) ? (string) $v['bg'] : '';
        $logo = $bg !== '' && !empty($v['logo']);
        $x = MEL_K_PAGE_X;
        $icon = isset($v['icon']) ? (string) $v['icon'] : '';
        // The texts start on one line whatever the icon (and with none): after its column, not after its strokes.
        $ic = $icon !== '' ? self::slot(self::icon($icon, MEL_K_ICON_PAGE, self::tone_color('page tone',
            isset($v['tone']) ? (string) $v['tone'] : ''))) : null;
        $tx = $x + MEL_K_ICON_PAGE + MEL_K_ICON_GAP_PAGE;
        $x1 = $tx + MEL_K_PAGE_TEXT_W;
        $back = self::page_bg($bg, isset($v['nl']) && is_string($v['nl']) ? $v['nl'] : null, $logo,
            isset($v['sub']) ? (string) $v['sub'] : '');
        $blocks = array();
        $gaps = array();
        if ($logo)
        {
            // The logo is of the picture: only its bottom, for the rhythm.
            $blocks[] = self::box(array(), $x, MEL_K_PAGE_LOGO_BOTTOM, 0, 0);
            $gaps[] = 'l';
        }
        $t = self::text_at(isset($v['title']) ? (string) $v['title'] : '', MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, $tx, 0,
            array('w' => MEL_K_PAGE_TEXT_W));
        // The row sets the title where it is (the first text), the icon on its line; the rhythm goes by the title.
        $head = $ic !== null ? self::row_at(array($ic, $t), MEL_K_ICON_GAP_PAGE, $x, null, 'page head', true) : $t;
        $blocks[] = self::wide("{$p}_head", $head, $x, $x1);
        // The last block ends with a text: the gap under it a step less (its bottom has the descenders).
        $txt = true;
        $text = isset($v['text']) ? (string) $v['text'] : '';
        if ($text !== '')
        {
            $blocks[] = self::wide("{$p}_text", self::text_at($text, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, $tx, 0,
                array('w' => MEL_K_PAGE_TEXT_W, 'lines' => 3, 'ls' => MEL_K_STEP_DIALOG_TEXT - MEL_K_PX_DESCRIPTION)),
                $tx, $x1);
            $gaps[] = 'xs';
        }
        if (isset($v['share']))
        {
            $blocks[] = self::group("{$p}_bar", self::bar_at('wait', $tx, 0, MEL_K_PAGE_BAR_W, MEL_K_DIALOG_BAR_H,
                (float) $v['share']));
            $gaps[] = 's';
            $txt = false;
        }
        $live = isset($v['live']) ? (string) $v['live'] : '';
        if ($live !== '')
        {
            $blocks[] = self::wide("{$p}_live", self::text_at($live, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, $tx, 0,
                array('w' => MEL_K_PAGE_TEXT_W)), $tx, $x1);
            $gaps[] = $txt ? 'xs' : 's';
            $txt = true;
        }
        $bs = isset($v['buttons']) && is_array($v['buttons']) ? $v['buttons'] : array();
        if (count($bs) > 3)
            self::once('page buttons', 'kit: error screen: ' . count($bs) . ' buttons, the first 3');
        $items = array();
        foreach (array_slice($bs, 0, 3) as $i => $b)
            $items[] = self::group("{$p}_b$i", self::button((string) $b['label'], isset($b['icon']) ? (string) $b['icon']
                : '', isset($b['state']) ? (string) $b['state'] : ''));
        if ($items)
        {
            $blocks[] = self::row_at($items, MEL_K_DIALOG_BTN_GAP, $x, null, 'page buttons');
            $gaps[] = $txt ? 'm' : 'l';
            $txt = false;
        }
        $detail = isset($v['detail']) ? (string) $v['detail'] : '';
        if ($detail !== '')
        {
            $blocks[] = self::group("{$p}_detail", self::text_at($detail, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $x, 0,
                array('w' => $x1 - $x)));
            $gaps[] = $txt ? 'm' : 'l';
        }
        $body = self::stack_at($blocks, $gaps, $logo ? MEL_K_PAGE_LOGO_BOTTOM : MEL_K_PAGE_TOP, 'page');
        $out = self::box(array(mel_gc_panel("{$p}_bg", mel_gc_at(1920, 1080, 0, 0), $back),
            mel_gc_panel("{$p}_col", mel_gc_at(1920, 1080, 0, 0), $body['defs'])), 0, 0, 1920, 1080);
        $out['kind'] = 'error_screen';
        return $out;
    }

    // --- The settings screen on the TV (stage 3.4): the builder. Its folder, keys and timer: view_setup.php.
    // Coordinates of the screen.

    // The settings of Melange on the TV (frames of the owner 27.11.2026: the left part r5 A_settings_* without the
    // detail of a source, the block of the phone P_p441_*), three components, each a panel of the whole screen:
    //   {id}_bg     the background of a screen with no title and the head of Melange with sub («версия 0.71.0»), as
    //               error_screen;
    //   {id}_col    the left column, from MEL_K_PAGE_TOP down by stack:
    //               the status {id}_status, the icon (MEL_K_ICON_SETUP_STATUS, its strokes from MEL_K_PAGE_X in a
    //               column that wide
    //               -MEL_K_ICON_GAP_PAGE- the title, on its line; the rhythm goes by the title) and
    //               the title (MEL_K_PX_STATUS_TITLE, text 1);
    //               -xs- its lines {id}_l0, {id}_l1 (MEL_K_PX_SECONDARY, text 2; two at most);
    //               -m- the sources {id}_src (sources: the caption sources_title, the lines MEL_K_SETUP_SOURCES_W wide,
    //               more; the caption and more cut with «…» at that width too), none with no source;
    //               -s- the note under the list {id}_note (MEL_K_PX_CAPTION, text 2, cut with «…» at
    //               MEL_K_SETUP_NOTE_W: «Ключ для «TorBox» — на телефоне…»; -xs- when the last line of the list has
    //               no chip: it ends with a text);
    //               -m- (under a list that ends with a chip -l-) the buttons one under another, {id}_b0 -s- {id}_b1 … (button, from
    //               MEL_K_PAGE_X), under a button -s- its caption {id}_c<n> (MEL_K_PX_CAPTION, text 2, from
    //               MEL_K_PAGE_X), under a caption the next button -xs-: under a text a gap is a step less than under
    //               a plate, its bottom has the descenders.
    //               The status, its lines and the note start where the title does and are one line each, the status
    //               and its lines cut with «…» at MEL_K_PAGE_TEXT_W;
    //   {id}_phone  the block of the phone, from MEL_K_PAGE_TOP down by stack, from MEL_K_SETUP_PHONE_X: the title
    //               {id}_ph_title (MEL_K_PX_STATUS_TITLE, text 1) -xs- the caption {id}_ph_sub (MEL_K_PX_CAPTION, text 2)
    //               -s- the code {id}_qr: the white plate qr MEL_K_SETUP_QR a side and the picture in its middle -m- the
    //               address {id}_url whole (MEL_K_PX_CAPTION, text 1, as wide as the plate: fill, a label a line, the
    //               step MEL_K_STEP_SETUP_URL) -s- the mark {id}_ph_mark (MEL_K_PX_CAPTION, text 3). With no picture:
    //               the title -xs- the reason {id}_ph_reason (MEL_K_PX_SECONDARY, text 1, 3 lines a step
    //               MEL_K_STEP_SETUP_REASON, MEL_K_SETUP_PHONE_W wide), no caption, code, address or mark.
    // $v:
    //   id       the prefix of the ids (default set); sub;
    //   icon     of the status, k_icon_* ('' or none: no icon); tone, its colour: ok, warn, err, '' text 2 (as dialog);
    //   title    of the status; lines, the texts under it (more than two: logged once, the first two);
    //   sources  the lines of sources (icon, name, chips: the words, the kinds and the states are the screen's);
    //            sources_title, more, note ('' or none: not there);
    //   buttons  list of array('label', 'icon' (k_icon_*, '' none), 'state' ('' or focus, off: see button; as dialog),
    //            'caption' ('' or none: no caption, else one line cut with «…» at the width of the column));
    //   phone    array('title', 'sub', 'qr', the url of the picture of the code with no quiet zone (the plate is one:
    //            41 modules by 9 px leave 4 modules a side), 'side', its side in px (more than the plate: the plate),
    //            'url', the address, 'mark'); 'qr' '' or none: 'reason' instead. A picture with no side ('side' none,
    //            not a number or less than 1): logged once, the block with no code (the reason, when there is one).
    // Every block of a column is a group of its id: the texts as wide as their column, a button and the code by their
    // plates, so a key or a tick changes a block by its children - mel_dlg_diff of {id}_col and of {id}_phone, as the
    // screen of kit_scr.php; one geometry in every state of the buttons (the focus moves by two groups {id}_b<n>).
    // Edges: the screen.
    /**
     * @param array<string, mixed> $v
     * @return MelKitItem
     */
    public static function setup_screen($v)
    {
        $p = isset($v['id']) ? (string) $v['id'] : 'set';
        $x = MEL_K_PAGE_X;
        $tw = MEL_K_PAGE_TEXT_W;
        $str = array();
        foreach (array('sub', 'icon', 'tone', 'title', 'sources_title', 'more', 'note') as $k)
            $str[$k] = isset($v[$k]) ? (string) $v[$k] : '';
        // The texts start on one line whatever the icon (and with none): after its column, not after its strokes.
        $ic = $str['icon'] !== '' ? self::slot(self::icon($str['icon'], MEL_K_ICON_SETUP_STATUS,
            self::tone_color('setup tone', $str['tone']))) : null;
        $tx = $x + MEL_K_ICON_SETUP_STATUS + MEL_K_ICON_GAP_PAGE;
        $x1 = $tx + $tw;
        $head = self::text_at($str['title'], MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1, $tx, 0, array('w' => $tw));
        if ($ic !== null)
            // The row sets the title where it is (the first text), the icon on its line; the rhythm goes by the title.
            $head = self::row_at(array($ic, $head), MEL_K_ICON_GAP_PAGE, $x, null, 'setup status', true);
        $blocks = array(self::wide("{$p}_status", $head, $x, $x1));
        $gaps = array();
        $lines = isset($v['lines']) && is_array($v['lines']) ? array_values($v['lines']) : array();
        if (count($lines) > 2)
            self::once('setup lines', 'kit: setup screen: ' . count($lines) . ' lines of the status, the first 2');
        foreach (array_slice($lines, 0, 2) as $i => $l)
        {
            $blocks[] = self::wide("{$p}_l$i", self::text_at((string) $l, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, $tx, 0,
                array('w' => $tw)), $tx, $x1);
            $gaps[] = 'xs';
        }
        // The last block ends with a text: the gap under it a step less (its bottom has the descenders).
        $txt = true;
        $items = isset($v['sources']) && is_array($v['sources']) ? $v['sources'] : array();
        if ($items)
        {
            // sources cuts its lines, not its caption and «и ещё N»: here, at the width of a line.
            $sw = MEL_K_SETUP_SOURCES_W;
            $blocks[] = self::wide("{$p}_src", self::sources($items, $sw, array('x' => $tx,
                'title' => self::cut(mel_clean($str['sources_title']), MEL_K_PX_CAPTION, MEL_K_FACE_REGULAR, $sw),
                'more' => self::cut(mel_clean($str['more']), MEL_K_PX_SECONDARY, MEL_K_FACE_REGULAR, $sw -
                MEL_K_ICON_SETUP_SOURCE - MEL_K_ICON_GAP_SETUP_SOURCE))), $tx, $tx + $sw);
            $gaps[] = 'm';
            // The list ends with a plate when its last line has a chip, else with the text of that line.
            $last = end($items);
            $txt = $str['more'] !== '' || empty($last['chips']);
        }
        if ($str['note'] !== '')
        {
            $blocks[] = self::wide("{$p}_note", self::text_at($str['note'], MEL_K_PX_CAPTION, MEL_K_C_TEXT2, $tx, 0,
                array('w' => MEL_K_SETUP_NOTE_W)), $tx, $x1);
            $gaps[] = $txt ? 'xs' : 's';
            $txt = true;
        }
        $bs = isset($v['buttons']) && is_array($v['buttons']) ? array_values($v['buttons']) : array();
        foreach ($bs as $i => $b)
        {
            $blocks[] = self::group("{$p}_b$i", self::button_at((string) $b['label'], isset($b['icon']) ? (string) $b['icon']
                : '', isset($b['state']) ? (string) $b['state'] : '', $x));
            if ($i)
                $gaps[] = $txt ? 'xs' : 's';
            else
                $gaps[] = $txt ? 'm' : 'l';
            $txt = false;
            $cap = isset($b['caption']) ? (string) $b['caption'] : '';
            if ($cap !== '')
            {
                $blocks[] = self::wide("{$p}_c$i", self::text_at($cap, MEL_K_PX_CAPTION, MEL_K_C_TEXT2, $x, 0,
                    array('w' => $x1 - $x)), $x, $x1);
                $gaps[] = 's';
                $txt = true;
            }
        }
        $col = self::stack_at($blocks, $gaps, MEL_K_PAGE_TOP, 'setup');
        $phone = self::setup_phone($p, isset($v['phone']) && is_array($v['phone']) ? $v['phone'] : array());
        $full = mel_gc_at(1920, 1080, 0, 0);
        $out = self::box(array(mel_gc_panel("{$p}_bg", $full, self::page_bg('', null, false, $str['sub'])),
            mel_gc_panel("{$p}_col", $full, $col['defs']), mel_gc_panel("{$p}_phone", $full, $phone['defs'])), 0, 0, 1920,
            1080);
        $out['kind'] = 'setup_screen';
        return $out;
    }

    // Text $tpl of setup_screen with the name $name of a source in place of its {name} - a line of the status ($what
    // 'line') or the note under the sources ('note'): the name cut with «…» so that the text whole fits its one line
    // (a line MEL_K_PAGE_TEXT_W, the note MEL_K_SETUP_NOTE_W, at its size). setup_screen cuts a line at its end: after
    // a long name the words that follow it and the closing quote would go.
    /**
     * @param string $tpl
     * @param string $name
     * @param string $what
     * @return string
     */
    public static function setup_named($tpl, $name, $what)
    {
        $px = $what === 'note' ? MEL_K_PX_CAPTION : MEL_K_PX_SECONDARY;
        $w = $what === 'note' ? MEL_K_SETUP_NOTE_W : MEL_K_PAGE_TEXT_W;
        $rest = self::w(mel_clean(self::utf8(str_replace('{name}', '', $tpl))), $px, MEL_K_FACE_REGULAR);
        return str_replace('{name}', self::cut(mel_clean(self::utf8($name)), $px, MEL_K_FACE_REGULAR,
            $w - $rest), $tpl);
    }

    // The block of the phone of setup_screen (see there) of the ids {$p}_…: $ph its 'phone'.
    /**
     * @param string $p
     * @param array<string, mixed> $ph
     * @return MelKitItem
     */
    private static function setup_phone($p, $ph)
    {
        $x = MEL_K_SETUP_PHONE_X;
        $w = MEL_K_SETUP_PHONE_W;
        $side = MEL_K_SETUP_QR;
        $str = array();
        foreach (array('title', 'sub', 'qr', 'url', 'mark', 'reason') as $k)
            $str[$k] = isset($ph[$k]) ? (string) $ph[$k] : '';
        $blocks = array(self::wide("{$p}_ph_title", self::text_at($str['title'], MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1, $x, 0,
            array('w' => $w)), $x, $x + $w));
        $gaps = array();
        $qs = isset($ph['side']) && is_numeric($ph['side']) ? (int) $ph['side'] : 0;
        if ($str['qr'] !== '' && $qs < 1)
        {
            // A picture of no side is not drawn, and a white plate alone says nothing: the block with no code.
            self::once('setup qr side', 'kit: setup screen: the code has no side, the block with no code');
            $str['qr'] = '';
        }
        if ($str['qr'] === '')
        {
            if ($str['reason'] !== '')
            {
                $blocks[] = self::wide("{$p}_ph_reason", self::text_at($str['reason'], MEL_K_PX_SECONDARY, MEL_K_C_TEXT1, $x, 0,
                    array('w' => $w, 'lines' => 3, 'ls' => MEL_K_STEP_SETUP_REASON - MEL_K_PX_SECONDARY)), $x, $x + $w);
                $gaps[] = 'xs';
            }
            return self::stack_at($blocks, $gaps, MEL_K_PAGE_TOP, 'setup phone');
        }
        if ($str['sub'] !== '')
        {
            $blocks[] = self::wide("{$p}_ph_sub", self::text_at($str['sub'], MEL_K_PX_CAPTION, MEL_K_C_TEXT2, $x, 0,
                array('w' => $w)), $x, $x + $w);
            $gaps[] = 'xs';
        }
        // The picture in the middle of the plate: its white quiet zone is the plate, whose corners are round.
        $qs = min($side, $qs);
        $in = intval(($side - $qs) / 2);
        $plate = self::plate_at('qr', $x, 0, $side, $side);
        $blocks[] = self::group("{$p}_qr", self::box(array_merge($plate['defs'], array(mel_gc_image(mel_gc_at($qs, $qs,
            $x + $in, $in), $str['qr']))), $x, 0, $side, $side));
        $gaps[] = 's';
        if ($str['url'] !== '')
        {
            $blocks[] = self::wide("{$p}_url", self::text_at(self::fill($str['url'], MEL_K_PX_CAPTION, MEL_K_FACE_REGULAR,
                $side), MEL_K_PX_CAPTION, MEL_K_C_TEXT1, $x, 0, array('ls' => MEL_K_STEP_SETUP_URL - MEL_K_PX_CAPTION)),
                $x, $x + $side);
            $gaps[] = 'm';
        }
        if ($str['mark'] !== '')
        {
            $blocks[] = self::wide("{$p}_ph_mark", self::text_at($str['mark'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $x, 0,
                array('w' => $w)), $x, $x + $w);
            $gaps[] = $str['url'] !== '' ? 's' : 'm';
        }
        return self::stack_at($blocks, $gaps, MEL_K_PAGE_TOP, 'setup phone');
    }

    // --- The root of a page: the grid (grid, span, grid_line of kit_layout.php) to the coordinates of the screen.

    // A page of $kind (one word: wide or dense, see grid) - blocks in the places of its grid, the only builder that
    // sets a coordinate of the screen: what it takes is laid out by row and stack and stands nowhere yet.
    // $id: the prefix of the ids of its panels. $back: the components of its background (page_back; array() none),
    // the panel {$id}_bg. $places, each a column of blocks set by stack from a line of the page:
    //   id      its blocks are the children of the panel {$id}_{id}, of the whole screen (its geometry is of no text,
    //           focus or tick: change_gcomps replaces its children, mel_dlg_diff). With no blocks the panel is there,
    //           empty: a place that lost its blocks is a change of its panel;
    //   blocks  the items, from the top down; gap, between them (as of stack: a name of the rhythm, or one a pair;
    //           two blocks and more with none: logged once, s);
    //   cols    array(i, n): n columns from column i (span) - the column of the stack, its x and its width; or
    //   right   px (a size of the kit: the plate of the code): a column that wide, its right on the right margin;
    //   align   of its blocks in the column, as of stack: left (default), right, center, fill; another: logged once,
    //           left. A group among the blocks is as wide as the column (stack);
    //   line    the line of the page its first block has its top on: top (default), content; bottom - its last
    //           block has its bottom on it. No such line of this page: logged, top (grid_line).
    // A bad place is logged once and not there: no id, the id bg (the panel of the background) or one a place before
    // it has; not one of cols and right; right not a number, not above 0 or wider than the page between its margins.
    // In a test the trace gets the entry of the page: kind page, name $id, grid (the kind), els the places and
    // places, of each x0, x1 (its column), align, line and y, by (cols, right: what it stands by) and cols (i, n) or
    // w (px) as asked - check_align holds its blocks to the lines of the grid, the showcase draws the grid over the
    // frame. Edges: the screen.
    /**
     * @param string $kind
     * @param string $id
     * @param list<MelGcComp> $back
     * @param list<array<string, mixed>> $places
     * @return MelKitItem
     */
    public static function page($kind, $id, $back, $places)
    {
        $g = self::grid($kind);
        $full = mel_gc_at(1920, 1080, 0, 0);
        $panels = array();
        $items = array();
        $at = array();
        $seen = array('bg' => true);
        foreach ($places as $n => $pl)
        {
            $pid = isset($pl['id']) && is_scalar($pl['id']) ? (string) $pl['id'] : '';
            $cols = isset($pl['cols']) && is_array($pl['cols']) && isset($pl['cols'][0]) ? $pl['cols'] : null;
            $right = isset($pl['right']) ? $pl['right'] : null;
            $why = '';
            if ($pid === '')
                $why = 'has no id';
            elseif (isset($seen[$pid]))
                $why = "has the id '$pid', taken";
            elseif (($cols === null) === ($right === null))
                $why = 'has not one of cols and right';
            elseif ($right !== null && (!is_numeric($right) || (int) $right <= 0 || (int) $right > $g['x1'] - $g['x0']))
                $why = 'has a right that is no width within the margins';
            if ($why !== '')
            {
                self::once("page place $id $n $why", "kit: page '$id': the place $n $why, not there");
                continue;
            }
            $seen[$pid] = true;
            $name = "{$id}_$pid";
            if ($cols !== null)
            {
                $more = array('by' => 'cols', 'cols' => array((int) $cols[0], isset($cols[1]) ? (int) $cols[1] : 1));
                list($x, $w) = self::span($g['kind'], $more['cols'][0], $more['cols'][1]);
            }
            else
            {
                $w = (int) $right;
                $x = $g['x1'] - $w;
                $more = array('by' => 'right', 'w' => $w);
            }
            $align = isset($pl['align']) ? $pl['align'] : 'left';
            if (!in_array($align, array('left', 'right', 'center', 'fill'), true))
            {
                self::once("page align $name", "kit: page '$id': the place '$name' has no align '"
                    . (is_scalar($align) ? $align : gettype($align)) . "', left");
                $align = 'left';
            }
            $line = isset($pl['line']) ? (string) $pl['line'] : 'top';
            $y = self::grid_line($g['kind'], $line);
            if (!isset($g['lines'][$line]))
                $line = 'top';
            $blocks = isset($pl['blocks']) && is_array($pl['blocks']) ? array_values($pl['blocks']) : array();
            $gap = isset($pl['gap']) ? $pl['gap'] : 's';
            if (!isset($pl['gap']) && count($blocks) > 1)
                self::once("page gap $name", "kit: page '$id': the place '$name' has " . count($blocks) . ' blocks and no gap, s');
            // No block: the place as a point of its line, its panel empty.
            $st = self::box(array(), $x, $y, 0, 0);
            if ($blocks && $line === 'bottom')
            {
                $st = self::stack_at($blocks, $gap, null, $name, array('align' => $align, 'x' => $x, 'w' => $w));
                $st = self::move($st, 0, $y - $st['bottom']);
            }
            elseif ($blocks)
                $st = self::stack_at($blocks, $gap, $y, $name, array('align' => $align, 'x' => $x, 'w' => $w));
            $panels[] = mel_gc_panel($name, $full, $st['defs']);
            $items[] = $st;
            $at[] = array('x0' => $x, 'x1' => $x + $w, 'align' => $align, 'line' => $line, 'y' => $y) + $more;
        }
        if ($back)
            array_unshift($panels, mel_gc_panel("{$id}_bg", $full, $back));
        if (self::$trace !== null)
            self::trace('page', $items, array(), $id, array('grid' => $g['kind'], 'places' => $at));
        $out = self::box($panels, 0, 0, 1920, 1080);
        $out['kind'] = 'page';
        return $out;
    }

    // The background of a screen with no title, of the whole screen: the picture $pic of mel_k_pic() (its role:
    // [pic.role] page_bg of the tokens) and over it the shade $shade (#AARRGGBB), its own token, not the one under the
    // windows; with the alpha 00 there is no shade, the picture is dark as it is.
    /**
     * @param string $pic
     * @param string $shade
     * @return list<MelGcComp>
     */
    public static function page_back($pic = MEL_K_PIC_PAGE_BG, $shade = MEL_K_C_PAGE_SHADE)
    {
        $full = mel_gc_at(1920, 1080, 0, 0);
        $c = self::pic($pic);
        $d = array(mel_gc_image($full, $c['url']));
        if (substr($shade, 1, 2) !== '00')
            $d[] = mel_gc_rect($full, $shade);
        return $d;
    }

    // The components of the background of error_screen (see there) and of setup_screen: of a title $bg ($nl while it
    // loads and when it fails) under the mask, with $logo baked into it or the head of Melange with $sub; none ($bg '')
    // the picture $pic (page_back) and the head.
    /**
     * @param string $bg
     * @param string|null $nl
     * @param bool $logo
     * @param string $sub
     * @param string $pic
     * @return list<MelGcComp>
     */
    private static function page_bg($bg, $nl, $logo, $sub, $pic = MEL_K_PIC_PAGE_BG)
    {
        $full = mel_gc_at(1920, 1080, 0, 0);
        if ($bg !== '')
        {
            $img = mel_gc_image($full, $bg);
            $img[GComponentDef::specific_def][GCompImageDef::not_loaded_url] = $nl;
            $img[GComponentDef::specific_def][GCompImageDef::load_failed_url] = $nl;
            $m = self::pic('k_mask_page');
            $d = array($img);
            if ($m['url'] !== '')
                $d[] = mel_gc_image(mel_gc_at($m['w'], $m['h'], MEL_K_PAGE_MASK_X, MEL_K_PAGE_MASK_Y), $m['url']);
        }
        else
            $d = self::page_back($pic);
        $back = self::box($d, 0, 0, 1920, 1080);
        if ($logo)
            return $back['defs'];
        // The head, of the page and not of a place of the screen: the logo by what is painted of it (tight) from the
        // left margin, its top l under the line top; the name and $sub one block on the centre of that drawing
        // (block: the top of the capitals of the name to the baseline of $sub), within the six columns of the left.
        list($x, $w) = self::span('wide', 1, 6);
        $mark = self::icon(MEL_K_PIC_LOGO, MEL_K_PAGE_LOGO, '', array('tight' => true));
        $name = array(self::text('Melange', MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1));
        if ($sub !== '')
            $name[] = self::text($sub, MEL_K_PX_CAPTION, MEL_K_C_TEXT3,
                array('w' => $w - ($mark['x1'] - $mark['x0']) - MEL_K_GAP_M));
        $head = self::row_at(array($mark, self::block(self::stack($name, 'xs', 'page brand'))), 'm', $x,
            self::grid_line('wide', 'top') + MEL_K_GAP_L + $mark['mid'] - $mark['top'], 'page logo');
        return array_merge($back['defs'], $head['defs']);
    }

    // $it as the group $id from $x0 to $x1 (the width of the content: a text that changes keeps its geometry).
    /**
     * @param string $id
     * @param MelKitItem $it
     * @param int $x0
     * @param int $x1
     * @return MelKitItem
     */
    private static function wide($id, $it, $x0, $x1)
    {
        $it['x0'] = $x0;
        $it['x1'] = $x1;
        return self::group($id, $it);
    }

    // The colour of tone $tone of an icon ($what: for the log): warn, err, ok; '' $none; another: logged once, $none.
    /**
     * @param string $what
     * @param string $tone
     * @param string $none
     * @return string
     */
    private static function tone_color($what, $tone, $none = MEL_K_C_TEXT2)
    {
        $c = array('warn' => MEL_K_C_WARN, 'err' => MEL_K_C_ERR, 'ok' => MEL_K_C_OK);
        $tone = self::state($what, $tone, array_keys($c));
        return $tone !== '' ? $c[$tone] : $none;
    }

    // The frame of the window of dialog and wait_box, what does not depend on its middle. $v: id, icon, tone, title,
    // buttons (see dialog); the title in $lines lines at most; $side: the text at the right pad on the line of the
    // title (the time of a wait; '' none), the title cut MEL_K_GAP_M before it. ->
    //   p     the prefix of the ids;
    //   W     the width of the window: MEL_K_DIALOG_W, wider by its buttons up to MEL_K_DIALOG_W_MAX;
    //   tx, tw  the left of the title, where the blocks of the middle start, and their width up to the right pad;
    //   head  the block {p}_head, from the pad to the right pad, at its place in the window (-l- from its top);
    //   side  the block {p}_time of $side (null none), from the title to the right pad: on the line of the title, not
    //         in the stack of the window (the rhythm goes by the title);
    //   rows  the lines of the buttons {p}_b<n>: as many as fit in the window from the pad, the rest on the next line.
    /**
     * @param array<string, mixed> $v
     * @param int $lines
     * @param string $side
     * @return array{p: string, W: int, tx: int, tw: int, head: MelKitItem, side: MelKitItem|null, rows: list<MelKitItem>}
     */
    private static function frame($v, $lines = 2, $side = '')
    {
        $p = isset($v['id']) ? (string) $v['id'] : 'dlg';
        $pad = MEL_K_DIALOG_PAD;
        $bs = isset($v['buttons']) && is_array($v['buttons']) ? $v['buttons'] : array();
        if (count($bs) > 3)
            self::once('dialog buttons', 'kit: dialog: ' . count($bs) . ' buttons, the first 3');
        $items = array();
        $need = 0;
        foreach (array_slice($bs, 0, 3) as $i => $b)
        {
            $it = self::group("{$p}_b$i", self::button((string) $b['label'], isset($b['icon']) ? (string) $b['icon']
                : '', isset($b['state']) ? (string) $b['state'] : ''));
            $need += ($i ? MEL_K_DIALOG_BTN_GAP : 0) + $it['x1'] - $it['x0'];
            $items[] = $it;
        }
        $W = max(MEL_K_DIALOG_W, min(MEL_K_DIALOG_W_MAX, $need + 2 * $pad));
        $icon = isset($v['icon']) ? (string) $v['icon'] : '';
        // The title and the blocks start on one line whatever the icon: after its column, not after its strokes.
        $ic = $icon !== '' ? self::slot(self::icon($icon, MEL_K_ICON_DIALOG, self::tone_color('dialog tone',
            isset($v['tone']) ? (string) $v['tone'] : ''))) : null;
        $tx = $pad + ($ic !== null ? MEL_K_ICON_DIALOG + MEL_K_ICON_GAP_DIALOG : 0);
        $tw = $W - $pad - $tx;
        $time = $side !== '' ? self::text($side, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, array('w' => $tw)) : null;
        $t = self::text_at(isset($v['title']) ? (string) $v['title'] : '', MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1, $tx, 0,
            array('w' => max(0, $tw - ($time !== null ? $time['x1'] - $time['x0'] + MEL_K_GAP_M : 0)), 'lines' => $lines,
                'ls' => MEL_K_STEP_DIALOG_TITLE - MEL_K_PX_STATUS_TITLE));
        // The row sets the title where it is (the first text), the icon on its line; the rhythm goes by the title.
        $head = $ic !== null ? self::row_at(array($ic, $t), MEL_K_ICON_GAP_DIALOG, $pad, null, 'dialog head', true) : $t;
        $rows = array(array());
        $at = $pad;
        foreach ($items as $it)
        {
            $w = $it['x1'] - $it['x0'];
            $j = count($rows) - 1;
            if ($rows[$j] && $at + $w > $W - $pad)
            {
                $rows[++$j] = array();
                $at = $pad;
            }
            $rows[$j][] = $it;
            $at += $w + MEL_K_DIALOG_BTN_GAP;
        }
        $lined = array();
        foreach ($items ? $rows : array() as $j => $r)
            $lined[] = self::row_at($r, MEL_K_DIALOG_BTN_GAP, $pad, null, $j ? 'dialog buttons ' . ($j + 1) : 'dialog buttons');
        $head = self::move($head, 0, MEL_K_GAP_L - $head['top']);
        if ($time !== null)
        {
            // By hand, not by row: the block of the title keeps its edges (the gap under the head is from the title).
            // On the baseline of the title, as two texts of a row.
            $time = self::move($time, $W - $pad - $time['x1'], isset($head['base'], $time['base']) ? $head['base'] -
                $time['base'] : 0);
            if (self::$trace !== null)
                self::trace('row', array(array_merge($head, array('ids' => $t['ids'])), $time), 0, 'dialog head side');
            $time = self::wide("{$p}_time", $time, $tx, $W - $pad);
        }
        return array('p' => $p, 'W' => $W, 'tx' => $tx, 'tw' => $tw, 'head' => self::wide("{$p}_head", $head, $pad,
            $W - $pad), 'side' => $time, 'rows' => $lined);
    }

    // Two texts of one line at the edges $x0 and $x1, $px: $l from the left in $cl, $r to the right in $cr; $r whole
    // (wider than the line: cut with «…»), $l cut MEL_K_GAP_M before it, not there when $r leaves it no room for «…»;
    // '' no text ($r alone stands at $x1 all the same), both '' an empty line of its height. A row $name as wide as the line,
    // a spring between the two; its top and bottom those of the text.
    /**
     * @param string $l
     * @param string $r
     * @param int $px
     * @param string $cl
     * @param string $cr
     * @param int $x0
     * @param int $x1
     * @param string $name
     * @return MelKitItem
     */
    private static function sides($l, $r, $px, $cl, $cr, $x0, $x1, $name)
    {
        $room = $x1 - $x0;
        $rt = $r !== '' ? self::text($r, $px, $cr, array('w' => $room)) : null;
        $left = $rt === null ? $room : max(0, $room - ($rt['x1'] - $rt['x0']) - MEL_K_GAP_M);
        $items = array();
        $lt = $rt === null || ($l !== '' && $left) ? self::text($l, $px, $cl, array('w' => $left)) : null;
        // Room for less than «…»: the cut text would be wider than its room and push $r past $x1.
        if ($lt !== null && ($rt === null || $lt['x1'] - $lt['x0'] <= $left))
            $items[] = $lt;
        $items[] = self::spring($room);
        if ($rt !== null)
            $items[] = $rt;
        return self::row_at($items, MEL_K_GAP_M, $x0, null, $name, true);
    }

    // The window of frame $f with the middle $blocks, from the top down by stack: -l- from its top the head, the
    // middle ($gaps: the gap before each of its blocks), -$under- the lines of the buttons (-s- between two), -l- the
    // bottom (no buttons: -$under-); $under: m under a text, l under a bar. After them the side of the head (see
    // frame); the plate dialog and its outline dialog_line under them,
    // the window {p}_win centred on the screen over the shade {p}_dim.
    /**
     * @param array{p: string, W: int, tx: int, tw: int, head: MelKitItem, side: MelKitItem|null, rows: list<MelKitItem>} $f
     * @param list<MelKitItem> $blocks
     * @param list<string> $gaps
     * @param string $under
     * @return MelKitItem
     */
    private static function framed($f, $blocks, $gaps, $under)
    {
        $p = $f['p'];
        $W = $f['W'];
        array_unshift($blocks, $f['head']);
        foreach ($f['rows'] as $j => $r)
        {
            $blocks[] = $r;
            $gaps[] = $j ? 's' : $under;
        }
        $body = self::stack_at($blocks, $gaps, MEL_K_GAP_L, 'dialog');
        $h = $body['bottom'] + ($f['rows'] || $under === 'l' ? MEL_K_GAP_L : MEL_K_GAP_M);
        $bg = self::plate('dialog', $W, $h);
        $line = self::plate('dialog_line', $W, $h);
        $win = mel_gc_panel("{$p}_win", mel_gc_at($W, $h, intval((1920 - $W) / 2), (int) round(540 - $h / 2)),
            array_merge($bg['defs'], $line['defs'], $body['defs'], $f['side'] !== null ? $f['side']['defs'] : array()));
        $out = self::box(array(mel_gc_rect(mel_gc_at(1920, 1080, 0, 0), MEL_K_C_SCRIM, "{$p}_dim"), $win), 0, 0, 1920,
            1080);
        $out['kind'] = 'dialog';
        return $out;
    }
}

