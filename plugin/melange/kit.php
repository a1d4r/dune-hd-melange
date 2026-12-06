<?php
// The UI kit, the class its callers name (MelKit::): the builders of overlays and the root of a page - the side panel,
// the own dialog and the wait window, the page on its grid and its background (the screens on it build themselves:
// mel_ks_screen of kit_scr.php, mel_setup_screen of view_setup.php) - over the components
// (kit_comp.php, MelKitComp) and the layout core (kit_layout.php, MelKitLayout: the item and its edges, text, icon,
// box, row, stack) it inherits: MelKit <- MelKitComp <- MelKitLayout, one static state, that of the core. The core
// calls no component and no builder, a component no builder.
// Required by main.php after gcomps.php. PHP 5.3.6, firmware API only.
// Types in the PHPDoc (MelKitItem): phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/kit_comp.php';

class MelKit extends MelKitComp
{
    // --- The side panel on the right (stage 6a): the builders. The keys, the state of an open panel and its changes:
    // kit_panel.php. A builder of a panel takes no coordinate and sets none: its items are laid out by row and stack,
    // and where one stands in the panel is of its root alone - the eight below (panel_cols, panel_w, panel_line,
    // panel_set, panel_place; of them kit_panel.php calls panel_line_place and panel_shown alone).

    // --- The root of a panel: its columns, of its tokens, and the only place a block of a panel gets a coordinate.

    // The columns of a panel, of each x0 and x1 in it (its left 0) and the side a block stands at (left, right: the
    // align of across): full, the panel, MEL_K_PANEL_W wide; plate, the plate of the focus of a line,
    // MEL_K_PANEL_INSET from its edges; in, the content, MEL_K_PANEL_INNER inside the plate - the icon and the texts
    // of a line, the title, the hint, the note; end, the content from its right - the right part of a line; done, the
    // line «Готово», its button MEL_K_GAP_XS left of the content (r5); bar, the scroll bar of a list,
    // MEL_K_PANEL_SCROLL_W wide, MEL_K_GAP_XS from the right edge of the panel.
    /**
     * @return array<string, array{int, int, string}>
     */
    private static function panel_cols()
    {
        $c0 = MEL_K_PANEL_INSET + MEL_K_PANEL_INNER;
        $c1 = MEL_K_PANEL_W - $c0;
        $b1 = MEL_K_PANEL_W - MEL_K_GAP_XS;
        return array('full' => array(0, MEL_K_PANEL_W, 'left'), 'plate' => array(MEL_K_PANEL_INSET,
            MEL_K_PANEL_W - MEL_K_PANEL_INSET, 'left'), 'in' => array($c0, $c1, 'left'), 'end' => array($c0, $c1, 'right'),
            'done' => array($c0 - MEL_K_GAP_XS, $c1, 'left'), 'bar' => array($b1 - MEL_K_PANEL_SCROLL_W, $b1, 'left'));
    }

    // The width of the column $col of a panel (panel_cols): what a builder gives its row, its text or its plate.
    /**
     * @param string $col
     * @return int
     */
    private static function panel_w($col)
    {
        $c = self::panel_cols();
        return $c[$col][1] - $c[$col][0];
    }

    // The list of a panel as list_place and list_line_place take it: its lines MEL_K_STEP_PANEL high, MEL_K_PANEL_W
    // wide, the plate of the focus MEL_K_PANEL_INSET from their ends.
    /**
     * @return MelKitList
     */
    private static function panel_lines()
    {
        return array('w' => MEL_K_PANEL_W, 'step' => MEL_K_STEP_PANEL, 'inset' => MEL_K_PANEL_INSET);
    }

    // How far under the top of its list line $k stands, MEL_K_STEP_PANEL a line: where panel sets a line and where
    // «Переместить» moves it to (panel_line_place).
    /**
     * @param int $k
     * @return int
     */
    private static function panel_line($k)
    {
        return $k * MEL_K_STEP_PANEL;
    }

    // $b, built with no coordinate, where it stands in a panel - the only place of a panel that sets one. Across:
    // at the side of the column $col (panel_cols; at its left a group is as wide as the column, its geometry of no
    // text: across); '' where it is. Down, $on: top (the default) its visible top $pad under the top of its parent
    // (0: at it - what a stack then sets under another; panel_line of a line of a list; MEL_K_PANEL_HEAD_PAD of the
    // whole of a panel, whose top is that of the capitals of its title); row, its line (mid) on the middle of a line
    // of the panel.
    /**
     * @param MelKitItem $b
     * @param string $col
     * @param string $on
     * @param int $pad
     * @return MelKitItem
     */
    private static function panel_set($b, $col, $on = 'top', $pad = 0)
    {
        $c = self::panel_cols();
        if ($on === 'row')
            $dy = intval(MEL_K_STEP_PANEL / 2) - $b['mid'];
        else
            $dy = $pad - $b['top'];
        $at = $col === '' ? array(0, 0, '') : $c[$col];
        return self::across($b, $at[2], $at[0], $at[1], (int) round($dy));
    }

    // The geometry of a panel of a panel, $part - what its root builds them with: screen, the screen whole (the
    // shade); pnl, the panel itself, MEL_K_PANEL_W wide and as high as the screen at its right edge; out, the same
    // off the screen at its right (it slides in from there); back, the panel in itself (its ground); edge, the line
    // 1 px wide at its left; list, the window of a list of $n lines shown; rows, the lines of a list, $n of them,
    // moved up by $top lines. A line is MEL_K_STEP_PANEL high. Another part: logged once, the screen.
    /**
     * @param string $part
     * @param int $n
     * @param int $top
     * @return MelGcGeom
     */
    private static function panel_place($part, $n = 0, $top = 0)
    {
        $W = MEL_K_PANEL_W;
        if ($part === 'pnl' || $part === 'out')
            return mel_gc_at($W, 1080, $part === 'out' ? 1920 : 1920 - $W, 0);
        if ($part === 'back' || $part === 'edge')
            return mel_gc_at($part === 'edge' ? 1 : $W, 1080, 0, 0);
        if ($part === 'list' || $part === 'rows')
            return self::list_place(self::panel_lines(), $n, $top);
        if ($part !== 'screen')
            self::miss('part of a panel', (string) $part);
        return mel_gc_at(1920, 1080, 0, 0);
    }

    // What a key changes with no child built (kit_panel.php), the two geometries of a panel it may name.

    // The geometry of the group of line $k of a list among its lines: where «Переместить» moves a line to (panel
    // sets it there by the same panel_line).
    /**
     * @param int $k
     * @return MelGcGeom
     */
    public static function panel_line_place($k)
    {
        return self::list_line_place(self::panel_lines(), $k);
    }

    // The geometry of the panel in its place, at the right edge of the screen: where one built off the screen (out
    // of panel) slides in to.
    /**
     * @return MelGcGeom
     */
    public static function panel_shown()
    {
        return self::panel_place('pnl');
    }

    // --- The builders of a panel.

    // The parts of a line $r of the panel in $state (see panel_row) but its label and its detail - the one rule of
    // the width of a line: panel_row draws by it, panel_value measures by it. lead: the icon or the square at its
    // left (none: array(); $slot: the place of an icon with none drawn - a line whose icon the caller does not
    // name), lead_gap: the gap after it; right, right_gap: the items of its right part and the gaps between them;
    // room: what is left of the content for the label and its detail - less the lead and its gap and, with a right
    // part, less it and MEL_K_GAP_M before it (below 0: no room at all); fg, fg2: the colours of the label and of
    // the detail.
    /**
     * @param MelKitPanelRow $r
     * @param string $state
     * @param bool $slot
     * @return array{lead: list<MelKitItem>, lead_gap: list<int>, right: list<MelKitItem>, right_gap: list<int>, room: int, fg: string, fg2: string}
     */
    private static function panel_parts($r, $state, $slot = false)
    {
        $on = $state !== '';
        $fg = $on ? MEL_K_C_ON_ACCENT : (!empty($r['dim']) ? MEL_K_C_TEXT3 : MEL_K_C_TEXT1);
        $fg2 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2;
        $fg3 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT3;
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
        elseif (isset($r['key']) && $r['key'] !== '')
            $right[] = self::text($r['key'], MEL_K_PX_HINT, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT3);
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
        $lead = array();
        if (isset($r['check']))
            $lead[] = self::icon_slot($r['check'] ? 'k_icon_square-check' : 'k_icon_square', MEL_K_ICON_PANEL,
                $r['check'] ? $fg : $fg3);
        elseif ($slot)
            $lead[] = self::blank(MEL_K_ICON_PANEL);
        elseif (isset($r['icon']) && $r['icon'] !== '')
            $lead[] = self::icon_slot($r['icon'], MEL_K_ICON_PANEL, $fg);
        $lgap = $lead ? array(MEL_K_ICON_GAP_PANEL) : array();
        $room = self::panel_w('in') - array_sum($lgap) - array_sum($rgap) - ($right ? MEL_K_GAP_M : 0);
        foreach (array_merge($lead, $right) as $it)
            $room -= $it['x1'] - $it['x0'];
        return array('lead' => $lead, 'lead_gap' => $lgap, 'right' => $right, 'right_gap' => $rgap, 'room' => $room,
            'fg' => $fg, 'fg2' => $fg2);
    }

    // A line of the panel MEL_K_STEP_PANEL high and MEL_K_PANEL_W wide as the group $id (a panel whose id goes by the
    // key of its content, not its place: «Переместить» moves it by its geometry), at the top of its parent - a list
    // sets it on its line. One geometry in every state, so a screen changes the state by its children. $r:
    //   state     '' text 1; focus white on the plate panel_row_on (the whole line high, as r5; MEL_K_PANEL_INSET
    //             from both sides); move, a line taken by «Переместить»: focus and ⇅ on the right (k_icon_arrow-up-down
    //             MEL_K_ICON_PANEL_MOVE);
    //   label     MEL_K_PX_ROW, MEL_K_PANEL_INSET + MEL_K_PANEL_INNER from the left, after the icon or the square;
    //             dim (an item that leads to nothing, greyed but there): in text 3 off focus;
    //   icon      k_icon_* ('' or none: no icon), or check (true or false: k_icon_square-check, k_icon_square; an
    //             unchecked square text 3 off focus), MEL_K_ICON_PANEL (its strokes from the left, its place that
    //             wide: icon_slot) -MEL_K_ICON_GAP_PANEL- the label;
    //   detail    after the label « · detail» in text 2 («Debrid · Real-Debrid»), cut first;
    // on the right, as far from the right edge, one of: value (text 2) -xs- the chevron › MEL_K_ICON_PANEL_CHEVRON
    // when chevron (a submenu); count (MEL_K_PX_CAPTION, text 3: «6» balancers of a voice); key, the key of the remote
    // that does the same (MEL_K_PX_HINT, text 3, on focus as the label: «INFO» of «Описание серии»); picked, the chosen one
    // (k_icon_check MEL_K_ICON_PANEL), before it -s- the direction way (an icon, MEL_K_ICON_SORT). Two rows, each on
    // the middle of the line: the left one from the left of the content, the right one to its right; a text on the
    // right (the value, the count, smaller) on the baseline of the label, as two texts of one row (beside) - icons
    // alone stay on the middle of the line. The icons of the right part by their strokes, as every icon: the last one
    // ends at the right edge of the content, as a text does. The label and its detail are cut with "…" MEL_K_GAP_M before
    // the right part (panel_parts). Edges: the box of the line.
    /**
     * @param string $id
     * @param MelKitPanelRow $r
     * @return MelKitItem
     */
    public static function panel_row($id, $r)
    {
        $state = self::state('panel row', isset($r['state']) ? (string) $r['state'] : '', array('focus', 'move'));
        $defs = array();
        if ($state !== '')
        {
            $plate = self::panel_set(self::plate('panel_row_on', self::panel_w('plate'), MEL_K_STEP_PANEL), 'plate');
            $defs = $plate['defs'];
        }
        $p = self::panel_parts($r, $state);
        $room = max(0, $p['room']);
        $label = self::text($r['label'], MEL_K_PX_ROW, $p['fg'], array('w' => $room));
        $items = array_merge($p['lead'], array($label));
        $gaps = $p['lead_gap'];
        // « · detail» after the label: a space as the gap (a label loses its spaces at the ends, mel_clean).
        $sp = self::w(' ', MEL_K_PX_ROW);
        $rest = self::room($room, array($label), $sp);
        if (isset($r['detail']) && $r['detail'] !== '' && $rest > 0)
        {
            $det = self::cut("\xC2\xB7 " . $r['detail'], MEL_K_PX_ROW, MEL_K_FACE_REGULAR, $rest);
            if ($det !== "\xE2\x80\xA6")
            {
                $items[] = self::text($det, MEL_K_PX_ROW, $p['fg2']);
                $gaps[] = $sp;
            }
        }
        $left = self::panel_set(self::row($items, $gaps, 'panel row'), 'in', 'row');
        if ($p['right'])
        {
            $right = self::panel_set(self::row($p['right'], $p['right_gap'], 'panel row right'), 'end', 'row');
            if (isset($right['base'], $left['base']))
                $right = self::beside($right, $left, 'panel row sides');
            $defs = array_merge($defs, $right['defs']);
        }
        return self::group($id, self::area(MEL_K_PANEL_W, MEL_K_STEP_PANEL, array_merge($defs, $left['defs'])));
    }

    // Value $value of a line of the panel (panel_row) of label $label with an icon and a chevron, cut with "…" to what
    // the label whole leaves of the line: panel_row cuts the label, not the value (a long value would eat it). By the
    // parts of that line with the value whole (panel_parts): what its label then lacks, the value gives.
    /**
     * @param string $label
     * @param string $value
     * @return string
     */
    public static function panel_value($label, $value)
    {
        $p = self::panel_parts(array('label' => $label, 'value' => $value, 'chevron' => true), '', true);
        // The value is the first of the right part; none ('') has nothing to cut.
        $w = count($p['right']) > 1 ? $p['right'][0]['x1'] - $p['right'][0]['x0'] : 0;
        return self::cut($value, MEL_K_PX_ROW, MEL_K_FACE_REGULAR,
            max(0, $p['room'] + $w - self::w($label, MEL_K_PX_ROW)));
    }

    // The head of a panel: the title (MEL_K_PX_PANEL_HEAD, text 1), cut to the width of the content; $back (a
    // submenu in the place of the panel): ‹ before it (k_icon_chevron-left MEL_K_ICON_PANEL_BACK, text 2, by its
    // strokes) -s- the title (r6 panel_title), a row by the title, its top and bottom those of the title. The panel
    // sets it: from the left of the content, the top of its capitals the pad of the head under the top of the panel.
    /**
     * @param string $title
     * @param bool $back
     * @return MelKitItem
     */
    public static function panel_head($title, $back = false)
    {
        $w = self::panel_w('in');
        if (!$back)
            return self::text($title, MEL_K_PX_PANEL_HEAD, MEL_K_C_TEXT1, array('w' => $w));
        $b = self::icon('k_icon_chevron-left', MEL_K_ICON_PANEL_BACK, MEL_K_C_TEXT2);
        $t = self::text($title, MEL_K_PX_PANEL_HEAD, MEL_K_C_TEXT1,
            array('w' => max(0, self::room($w, array($b), 's'))));
        return self::row(array($b, $t), 's', 'panel head', array('by_text' => true));
    }

    // The line «Готово» of a check list as the group $id: the button $label (k_icon_check; $state '' or focus, see
    // button) and, on the baseline of its label, $count (MEL_K_PX_CAPTION, text 3: «Выбрано: 2 из 9»; '' none) - a
    // row as wide as the column done of the panel, a spring between the two: the count ends at the right edge of the
    // content, cut with "…" to what the button and -m- leave of the column. Edges: those of the button and the count.
    /**
     * @param string $id
     * @param string $label
     * @param string $count
     * @param string $state
     * @return MelKitItem
     */
    public static function panel_done($id, $label, $count, $state = '')
    {
        $w = self::panel_w('done');
        $items = array(self::button($label, 'k_icon_check', $state));
        if ($count !== '')
        {
            $items[] = self::spring();
            $items[] = self::text($count, MEL_K_PX_CAPTION, MEL_K_C_TEXT3,
                array('w' => max(0, self::room($w, array($items[0]), 'm'))));
        }
        return self::group($id, self::row($items, 'm', 'panel done', array('w' => $w)));
    }

    // The side panel V2 over a screen (r5 panel, r6 sub_panel) from the top down by stack: the head (panel_head)
    // [-xs- sub] -m- (after sub -s-) the groups of lines, -s- a rule (MEL_K_C_LINE, 1 px) -s- between them; the last
    // group is the list: its lines in the panel {id}_rows inside the clipping panel {id}_list, MEL_K_PANEL_VIS of them
    // shown from line top, more: the scroll bar (bar scroll, MEL_K_PANEL_SCROLL_W, MEL_K_GAP_XS from the right edge of
    // the panel, its thumb {id}_thumb) on the right of the list; then -s- the hint «› hint» (the key of RIGHT: hint),
    // -m- the line done (panel_done, the group {id}_done) and -m- the note (MEL_K_PX_CAPTION, text 3, 2 lines a step
    // MEL_K_STEP_PANEL_NOTE). Every block in its column of the panel (panel_set: the texts and the rule in the
    // content, the lines the panel wide), the whole MEL_K_PANEL_HEAD_PAD under the top of the panel: the top of the
    // capitals of its title there, as the first block of a window is its pad under its top (framed). $v:
    //   id      the prefix of the ids (default kp): {id}_dim, the dim of the screen (a panel of the screen with its
    //           rect: a submenu changes its colour by its children), and the panel {id}_pnl;
    //   title, back, sub  the title, ‹ before it (a submenu) and the subtitle (MEL_K_PX_SECONDARY, text 2; '' none);
    //   dim     dim (MEL_K_C_DIM: «Действия») or dim_strong (MEL_K_C_DIM_STRONG: «Озвучка», «Балансеры»);
    //   out     the panel off the screen at its right, to slide in (default: at the right edge of the screen);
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
        $w = self::panel_w('in');
        $blocks = array(self::panel_set(self::panel_head($v['title'], !empty($v['back'])), 'in'));
        $gaps = array();
        $sub = isset($v['sub']) ? (string) $v['sub'] : '';
        if ($sub !== '')
        {
            $blocks[] = self::panel_set(self::text($sub, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => $w)), 'in');
            $gaps[] = 'xs';
        }
        $groups = $v['groups'];
        $last = count($groups) - 1;
        foreach ($groups as $g => $lines)
        {
            if ($g)
            {
                $blocks[] = self::panel_set(self::area($w, 1, MEL_K_C_LINE), 'in');
                $gaps[] = 's';
                $gaps[] = 's';
            }
            else
                $gaps[] = $sub !== '' ? 's' : 'm';
            $rows = array();
            foreach ($lines as $k => $r)
                $rows[] = self::panel_set(self::panel_row(isset($r['id']) ? $r['id'] : '', $r), 'full', 'top',
                    self::panel_line($k));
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
            $blocks[] = self::panel_set(self::hint(array(array('k_icon_chevron-right', (string) $v['hint']))), 'in');
            $gaps[] = 's';
        }
        if (!empty($v['done']))
        {
            $d = $v['done'];
            $blocks[] = self::panel_set(self::panel_done("{$p}_done", $d['label'], $d['count'], $d['state']), 'done');
            $gaps[] = 'm';
        }
        if (isset($v['note']) && $v['note'] !== '')
        {
            $blocks[] = self::panel_set(self::text((string) $v['note'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3, array('w' => $w,
                'lines' => 2, 'ls' => MEL_K_STEP_PANEL_NOTE - MEL_K_PX_CAPTION)), 'in');
            $gaps[] = 'm';
        }
        $body = self::panel_set(self::stack($blocks, array_slice($gaps, 0, max(0, count($blocks) - 1)), 'panel'), '',
            'top', MEL_K_PANEL_HEAD_PAD);
        $dim = isset($v['dim']) && $v['dim'] === 'dim_strong' ? MEL_K_C_DIM_STRONG : MEL_K_C_DIM;
        $pnl = mel_gc_panel("{$p}_pnl", self::panel_place(empty($v['out']) ? 'pnl' : 'out'), array_merge(array(
            mel_gc_rect(self::panel_place('back'), MEL_K_C_PANEL), mel_gc_rect(self::panel_place('edge'), MEL_K_C_LINE)),
            $body['defs']));
        $full = self::panel_place('screen');
        $out = self::area(1920, 1080, array(mel_gc_panel("{$p}_dim", $full, array(mel_gc_rect($full, $dim))), $pnl));
        $out['kind'] = 'panel';
        return $out;
    }

    // The list of a panel: $rows (each on its line: panel_set, panel_line) in the panel {$p}_rows moved up by $top lines inside
    // the clipping panel {$p}_list of MEL_K_PANEL_VIS lines at most, the scroll bar over its right when they are more
    // (panel_scroll).
    /**
     * @param string $p
     * @param list<MelKitItem> $rows
     * @param int $top
     * @return MelKitItem
     */
    private static function panel_list($p, $rows, $top)
    {
        $n = count($rows);
        $vis = min($n, MEL_K_PANEL_VIS);
        $s = self::panel_scroll($p, $n, $top);
        $defs = array();
        foreach ($rows as $r)
            $defs = array_merge($defs, $r['defs']);
        $in = array_merge(array(mel_gc_panel("{$p}_rows", $s['rows'], $defs)), $s['bar']);
        // Options 0: the panel clips its children (the lines out of the window).
        $out = self::area(MEL_K_PANEL_W, $vis * MEL_K_STEP_PANEL, array(mel_gc_panel("{$p}_list",
            self::panel_place('list', $vis), $in, 0)));
        $out['kind'] = 'panel_list';
        return $out;
    }

    // The scroll of the list of a panel, $n lines from line $top (kept within the list): rows, the geometry of the
    // panel of its lines {$p}_rows (moved up by top lines); bar, the scroll bar (bar scroll, in the column bar of the
    // panel: MEL_K_PANEL_SCROLL_W, MEL_K_GAP_XS from its right edge) when more than MEL_K_PANEL_VIS, else none; thumb,
    // the geometry of its thumb {$p}_thumb or null. A key of an open panel moves the list by them, without its lines
    // (kit_panel.php).
    /**
     * @param string $p
     * @param int $n
     * @param int $top
     * @return array{rows: MelGcGeom, bar: list<MelGcComp>, thumb: MelGcGeom|null}
     */
    public static function panel_scroll($p, $n, $top)
    {
        $vis = min($n, MEL_K_PANEL_VIS);
        $top = max(0, min($top, $n - $vis));
        $out = array('rows' => self::panel_place('rows', $n, $top), 'bar' => array(), 'thumb' => null);
        if ($n > $vis)
        {
            $bar = self::panel_set(self::bar('scroll', self::panel_w('bar'), $vis * MEL_K_STEP_PANEL,
                $top / ($n - $vis), array('part' => $vis / $n, 'id' => "{$p}_thumb")), 'bar');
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
        $H = MEL_K_PANEL_TEXT_H;
        $n = count($texts);
        $its = array();
        $hs = array();
        foreach ($texts as $i => $s)
        {
            $its[] = self::text($s, MEL_K_PX_SECONDARY, MEL_K_C_TEXT1, array('w' => self::panel_w('in'), 'lines' => 2,
                'ls' => MEL_K_STEP_PANEL_TEXT - MEL_K_PX_SECONDARY));
            $hs[] = $its[$i]['bottom'] - $its[$i]['top'];
        }
        $pg = self::pages($hs, MEL_K_GAP_S, $H, $top);
        $top = $pg['top'];
        $parts = array(self::area(MEL_K_PANEL_W, $H));
        if ($n)
            $parts[] = self::panel_set(self::stack(array_slice($its, $top, $pg['end'] - $top), 's', 'panel text'), 'in');
        if ($pg['max'] > 0)
            $parts[] = self::panel_set(self::bar('scroll', self::panel_w('bar'), $H, $pg['share'],
                array('part' => $pg['part'], 'id' => "{$p}_thumb")), 'bar');
        $it = self::group("{$p}_text", self::join('panel_text', $parts));
        // Its visible bottom: that of the last text of a single page (no bar down to the end of the page).
        if (!$pg['max'] && $n)
            $it['bottom'] = $it['top'] + $pg['h'];
        return array('it' => $it, 'top' => $top, 'up' => $pg['up'], 'down' => $pg['down']);
    }

    // The pages of blocks $hs high each (from the top of the first visible line to the bottom of the last), $gap apart
    // as a stack sets them, a page $H high: as many whole blocks as fit from the top of the first to the bottom of the
    // last (one at least), what does not fit whole is of the next page; the last page is full - it ends with the last
    // block. From block $top (kept within what pages there are) -> top, the first block shown; end, the one after the
    // last shown; up, down: the first block of the page before and after (top itself: none); max, the first block of
    // the last page (0: a single page); h, all of them high; share, part: the place and the size of the thumb of the
    // scroll bar at the page (of a single page 0 and 1). The panel of texts (panel_text) and the window of a long text
    // (text_box: its lines).
    /**
     * @param list<int> $hs
     * @param int $gap
     * @param int $H
     * @param int $top
     * @return array{top: int, end: int, up: int, down: int, max: int, h: int, share: int|float, part: int|float}
     */
    private static function pages($hs, $gap, $H, $top)
    {
        $n = count($hs);
        // The top of each block from that of the first, as stack sets them; $at[$n]: where one more would be.
        $at = array(0);
        foreach ($hs as $i => $h)
            $at[] = $at[$i] + $h + $gap;
        // The first block of the last page: the rest fits from it.
        for ($max = 0; $max < $n - 1 && $at[$n] - $gap - $at[$max] > $H; $max++);
        $top = max(0, min($top, $max));
        for ($end = $top + 1; $end < $n && $at[$end + 1] - $gap - $at[$top] <= $H; $end++);
        for ($up = $top; $up > 0 && $at[$top] - $gap - $at[$up - 1] <= $H; $up--);
        return array('top' => $top, 'end' => $end, 'up' => $top > 0 ? min($up, $top - 1) : 0, 'down' => min($end, $max),
            'max' => $max, 'h' => $at[$n] - $gap, 'share' => $max > 0 ? $at[$top] / $at[$max] : 0.0,
            'part' => $max > 0 ? ($at[$end] - $at[$top]) / $at[$n] : 1.0);
    }

    // --- A list of a screen (the list of releases, view_gcomps.php): its lines one after another in the panel rows
    // that moves up to scroll inside the clipping panel list - the window of the list. Where a line and the rows stand
    // is of these alone (the list of the side panel stands by them too: panel_place); what is in a line is laid out by
    // row (list_line), its rule and its bar here. The list $l (MelKitList), one value of its caller: w, its lines that
    // wide; step, that high; inset, the bar and the rules that far from both ends of a line.

    // The geometry of $n lines of list $l from line $top up: of the panel of its lines (rows: moved up by $top lines),
    // of its window ($top 0, $n the lines on the screen).
    /**
     * @param MelKitList $l
     * @param int $n
     * @param int $top
     * @return MelGcGeom
     */
    public static function list_place($l, $n, $top)
    {
        return mel_gc_at($l['w'], $n * $l['step'], 0, -$top * $l['step']);
    }

    // The geometry of line $k of list $l among its lines (in rows): where a line and the plate of the focus on it
    // stand, and where a step of the cursor moves that plate to.
    /**
     * @param MelKitList $l
     * @param int $k
     * @return MelGcGeom
     */
    public static function list_line_place($l, $k)
    {
        return mel_gc_at($l['w'], $l['step'], 0, $k * $l['step']);
    }

    // The window of list $l as a block of a page: the clipping panel $id, its lines wide and $n of them high, its top
    // left that of the block, the panel of its lines $rows in it (list_place: its lines, the plate of the focus, the
    // rules; a step moves it).
    /**
     * @param MelKitList $l
     * @param int $n
     * @param MelGcComp $rows
     * @param string $id
     * @return MelKitItem
     */
    public static function list_box($l, $n, $rows, $id = 'list')
    {
        $h = $n * $l['step'];
        $out = self::area($l['w'], $h, array(mel_gc_panel($id, mel_gc_at($l['w'], $h, 0, 0), array($rows), 0)));
        $out['kind'] = 'list';
        return $out;
    }

    // The bar of what is watched of the release of a line of list $l (bar progress, done $share), $h high at the
    // bottom of the plate of the focus of the line (row_on, MEL_K_ROW_ON_H in its middle), inset from both its ends -
    // in the coordinates of the line.
    /**
     * @param MelKitList $l
     * @param int $h
     * @param float|int $share
     * @return MelKitItem
     */
    public static function list_bar($l, $h, $share)
    {
        $b = self::bar('progress', $l['w'] - 2 * $l['inset'], $h, $share);
        return self::across($b, 'left', $l['inset'], $l['w'] - $l['inset'],
            intval(($l['step'] + MEL_K_ROW_ON_H) / 2) - $h);
    }

    // The rule $id of list $l (MEL_K_LIST_RULE high, MEL_K_C_LINE) on the top edge of its line $k, inset from both
    // ends of the line - in the coordinates of the panel of the lines (rows), over the plate of the focus.
    /**
     * @param MelKitList $l
     * @param string $id
     * @param int $k
     * @return MelKitItem
     */
    public static function list_rule($l, $id, $k)
    {
        return self::across(self::rule($id, $l['w'] - 2 * $l['inset'], MEL_K_LIST_RULE), 'left', $l['inset'],
            $l['w'] - $l['inset'], $k * $l['step']);
    }

    // The rule $id, $w x $h of MEL_K_C_LINE from (0, 0): of a list across its line (list_rule), of a strip down
    // between its cells (strip_groups).
    /**
     * @param string $id
     * @param int $w
     * @param int $h
     * @return MelKitItem
     */
    private static function rule($id, $w, $h)
    {
        $r = self::area($w, $h, MEL_K_C_LINE);
        $d = $r['defs'][0];
        $d[GComponentDef::id] = $id;
        $r['defs'] = array($d);
        $r['ids'] = array($id);
        return $r;
    }

    // --- The wall of posters of «Коллекция» (view_coll.php): its rows are the lines of a list (list_place and
    // list_line_place of wall_list), the tiles of a row (poster) laid in it by row, MEL_K_WALL_GAP apart; here the list,
    // the place of a tile in it (the ring of the focus) and the window.

    // The list of the rows of the wall (MelKitList): MEL_K_WALL_COLS tiles wide, a row MEL_K_WALL_STEP high.
    /**
     * @return MelKitList
     */
    public static function wall_list()
    {
        return array('w' => MEL_K_WALL_COLS * (MEL_K_WALL_POSTER_W + MEL_K_WALL_GAP) - MEL_K_WALL_GAP,
            'step' => MEL_K_WALL_STEP, 'inset' => 0);
    }

    // The geometry of the poster of tile $i of line $k of the wall among its rows: where the ring of the focus stands
    // (its plate: bar ring of the poster) and where a step moves it to.
    /**
     * @param int $k
     * @param int $i
     * @return MelGcGeom
     */
    public static function wall_cell_place($k, $i)
    {
        return mel_gc_at(MEL_K_WALL_POSTER_W, MEL_K_WALL_POSTER_H, $i * (MEL_K_WALL_POSTER_W + MEL_K_WALL_GAP),
            $k * MEL_K_WALL_STEP);
    }

    // The window of the wall as a block of a page, its edges those of $n rows of tiles: the clipping panel wall, from
    // MEL_K_RING_W left of and over the posters (the ring of the focus on the first row and column) to two gaps past
    // the last column (the facts of a tile there), in it $kids at the top left of the posters - the panel of the rows
    // (list_place: a step moves it) and the ring of the focus (wall_cell_place of its row on the screen). A block of a
    // size of its own (fixed, as a group of w and h): its edges are of the posters, not of what it draws past them (the
    // ring over the first row, the rows under the screen, the column of the marks) - the gaps of a stack go by them.
    // $marks (null none): the column of the marks (marks) in the panel wall_side right of the posters, from their top,
    // MEL_K_MARKS_W wide and as high as the rows.
    /**
     * @param int $n
     * @param list<MelGcComp> $kids
     * @param MelGcComp|null $marks
     * @return MelKitItem
     */
    public static function wall_box($n, $kids, $marks = null)
    {
        $l = self::wall_list();
        $r = MEL_K_RING_W;
        $h = $n * $l['step'];
        $in = mel_gc_panel('wall_in', mel_gc_at($l['w'], $h, $r, $r), $kids);
        $defs = array(mel_gc_panel('wall', mel_gc_at($l['w'] + $r + 2 * MEL_K_WALL_GAP, $h + $r, -$r, -$r), array($in), 0));
        if ($marks !== null)
            $defs[] = mel_gc_panel('wall_side', mel_gc_at(MEL_K_MARKS_W, $h, $l['w'], 0), array($marks));
        $out = self::box($defs, 0, 0, $l['w'], $h);
        $out['kind'] = 'list';
        $out['fixed'] = true;
        return $out;
    }

    // The note in the place of the wall when it shows nothing (a text and a button under it): the panel $id at the top
    // left of the wall (a kid of wall_box), as wide as the wall and $h high (the room of the wall on the screen), its
    // $blocks stacked m apart, each centred on the wall, the stack in the middle of $h (what is seen of it: the top of
    // the first block to the bottom of the last, height); no block - the panel empty (a change of its children fills
    // it).
    /**
     * @param string $id
     * @param list<MelKitItem> $blocks
     * @param int $h
     * @return MelGcComp
     */
    public static function wall_note($id, $blocks, $h)
    {
        $l = self::wall_list();
        $s = $blocks ? self::stack_at($blocks, 'm', (int) round(($h - self::height($blocks, 'm')) / 2), 'wall note',
            array('align' => 'center', 'x' => 0, 'w' => $l['w'])) : null;
        return mel_gc_panel($id, mel_gc_at($l['w'], $h, 0, 0), $s !== null ? $s['defs'] : array());
    }

    // The column of the marks of the wall (the letters, the scale of the order of «Коллекция») as the panel $id
    // MEL_K_MARKS_W wide and $h high at 0, 0 (wall_box stands it right of the posters, from their top): the marks
    // $labels from its top a step $h / their count apart, each on the middle of its step and of the column - the column
    // whole whatever their count, no scroll (the probe lib_grid_probe, owner 04.12.2026); mark $hi (the one of the tile
    // in focus; -1 none) in text 1, the others text 3, MEL_K_PX_MARK; mark $on (the focus in the column; -1 none)
    // MEL_K_PX_MARK_ON on_accent on the plate row_on, min(MEL_K_MARKS_ON_H, step + MEL_K_MARKS_ON_OUT) high and
    // max(MEL_K_MARKS_ON_W, the text + 2 * MEL_K_MARKS_ON_PAD) wide. A mark wider than the column starts at its left
    // edge: never over the posters.
    /**
     * @param string $id
     * @param list<string> $labels
     * @param int $h
     * @param int $hi
     * @param int $on
     * @return MelGcComp
     */
    public static function marks($id, $labels, $h, $hi, $on)
    {
        $W = MEL_K_MARKS_W;
        $step = $labels ? $h / count($labels) : 0;
        $defs = array();
        foreach ($labels as $i => $s)
        {
            $cy = $step * ($i + 0.5);
            $px = $i === $on ? MEL_K_PX_MARK_ON : MEL_K_PX_MARK;
            $tw = self::w($s, $px);
            $x = max(0, intval(($W - $tw) / 2));
            if ($i === $on)
            {
                $pw = max(MEL_K_MARKS_ON_W, $tw + 2 * MEL_K_MARKS_ON_PAD);
                $ph = min(MEL_K_MARKS_ON_H, intval($step) + MEL_K_MARKS_ON_OUT);
                $x0 = max(0, intval(($W - $pw) / 2));
                $p = self::plate_at('row_on', $x0, intval(round($cy - $ph / 2)), $pw, $ph);
                $defs = array_merge($defs, $p['defs']);
                $x = $x0 + intval(($pw - $tw) / 2);
            }
            $t = self::text_at($s, $px, $i === $on ? MEL_K_C_ON_ACCENT : ($i === $hi ? MEL_K_C_TEXT1 : MEL_K_C_TEXT3), $x,
                $cy);
            $defs = array_merge($defs, $t['defs']);
        }
        return mel_gc_panel($id, mel_gc_at($W, $h, 0, 0), $defs);
    }

    // The room from the top of a block after $blocks in a place of a page of $kind from its line top ($gaps: those of
    // the place, the last the one before that block) down to the line bottom of its grid: how high the column of the
    // marks right of the wall is (marks; the wall that block). Not in the trace.
    /**
     * @param string $kind
     * @param list<MelKitItem> $blocks
     * @param list<int|string> $gaps
     * @return int
     */
    public static function room_below($kind, $blocks, $gaps)
    {
        $last = array_pop($gaps);
        /** @var MelKitItem $s */
        $s = self::untraced(array(__CLASS__, 'stack'), array($blocks, $gaps));
        return intval(self::grid_line($kind, 'bottom') - self::grid_line($kind, 'top') - ($s['bottom'] - $s['top']) -
            self::gap($last, 0, 'rest', $kind));
    }

    // --- The page of a screen that scrolls down (the own card, C1 of spec/ui-kit-card.md): the panel page that moves up
    // in the clipping panel view - the window of the page, the screen wide. Where both stand at a stop is of scroll_place
    // alone: a step from a stop to another changes those two geometries, the page is not built again. Its stops are its
    // caller's (a table counted once a layout, by the lines of the grid and the bands of its lines, bands); the page
    // $sc (MelKitScroll): h, its height; at each stop stops, how far it is moved up, tops and clips, the top and the
    // bottom of its window on the screen.

    // Stop $p of page $sc within its stops (another: logged once, the nearest).
    /**
     * @param MelKitScroll $sc
     * @param int $p
     * @return int
     */
    private static function scroll_p($sc, $p)
    {
        $p = (int) $p;
        $in = max(0, min(count($sc['stops']) - 1, $p));
        if ($in !== $p)
            self::once('scroll p', "kit: scroll: stop $p not of 0.." . (count($sc['stops']) - 1) . ", $in");
        return $in;
    }

    // The geometry of the window view of page $sc at stop $p (scroll_p) on the screen and of the panel page in it:
    // array(view, page).
    /**
     * @param MelKitScroll $sc
     * @param int $p
     * @return array{MelGcGeom, MelGcGeom}
     */
    public static function scroll_place($sc, $p)
    {
        $p = self::scroll_p($sc, $p);
        $top = $sc['tops'][$p];
        return array(mel_gc_at(1920, $sc['clips'][$p] - $top, 0, $top), mel_gc_at(1920, $sc['h'], 0, -$top -
            $sc['stops'][$p]));
    }

    // Page $sc at stop $p as a component of the window: the clipping panel view at scroll_place, in it the clipping
    // panel page of the components $kids (in the coordinates of the page: those of the screen at stop 0 with no shift).
    /**
     * @param MelKitScroll $sc
     * @param int $p
     * @param list<MelGcComp> $kids
     * @return MelGcComp
     */
    public static function scroll($sc, $p, $kids)
    {
        list($view, $page) = self::scroll_place($sc, $p);
        return mel_gc_panel('view', $view, array(mel_gc_panel('page', $page, $kids, 0)), 0);
    }

    // --- A strip of a screen (the rows of the own card: the episodes of a season, then the posters and the cast; stage 9
    // K3a, C1 of spec/ui-kit-card.md): its cells one after another in the panel <id>st that moves left in the clipping
    // panel <id>cl - the window of the strip - and over them in the clip the ring of the focus <id>rg (the plate ring,
    // MEL_K_RING_W out of the item of a cell). Where the panel and the ring stand is of strip_place and strip_ring_place
    // alone: a step of the cursor changes those two geometries, no cell is built again. Which cells are in the panel (a
    // window round the focus, children_merge_mode) is the caller's; their groups are of strip_cells. The strip $s
    // (MelKitStrip): id; n, its cells; w x h, the item of a cell the ring goes round, from the top left of the cell;
    // ch, the height of a cell (the clip as high); step, a cell to the next; vis, the cells whole in the window; lead,
    // the slots the ring walks before the panel moves; nc and div, none or 0 no line: the line after the first nc cells
    // (the parts of a franchise, the director before the cast; c6), div more between them and the rest.

    // Cell $k of strip $s within 0 .. n - 1 (another: logged once, the nearest; no cells: 0, no line).
    /**
     * @param MelKitStrip $s
     * @param int $k
     * @return int
     */
    private static function strip_k($s, $k)
    {
        $k = (int) $k;
        $in = max(0, min($s['n'] - 1, $k));
        if ($in !== $k && $s['n'] > 0)
            self::once("strip k {$s['id']}", "kit: strip '{$s['id']}': cell $k not of 0.." . ($s['n'] - 1) . ", $in");
        return $in;
    }

    // The first cell at the left slot with cell $k in focus: the ring goes in the first lead + 1 slots, then the panel
    // moves under it in slot lead; at the end the ring again, the last cell at the right slot. $k out of the cells: the
    // nearest (strip_k); a lead not under vis: logged once, vis - 1.
    /**
     * @param MelKitStrip $s
     * @param int $k
     * @return int
     */
    public static function strip_off($s, $k)
    {
        $lead = $s['lead'];
        if ($lead >= $s['vis'] || $lead < 0)
        {
            $lead = max(0, min($lead, $s['vis'] - 1));
            self::once("strip lead {$s['id']}", "kit: strip '{$s['id']}': lead {$s['lead']} not of 0.." . ($s['vis'] - 1)
                . ", $lead");
        }
        return max(0, min(self::strip_k($s, $k) - $lead, $s['n'] - $s['vis']));
    }

    // The id of the group of cell $i of strip $s in its panel <id>st (strip_cells): what the caller's window of the cells
    // merges and removes.
    /**
     * @param MelKitStrip $s
     * @param int $i
     * @return string
     */
    public static function strip_cell_id($s, $i)
    {
        return $s['id'] . 'c' . (int) $i;
    }

    // The id of the panel <id>st of strip $s (strip_place: what a step moves; strip_cells: what it merges into).
    /**
     * @param MelKitStrip $s
     * @return string
     */
    public static function strip_panel_id($s)
    {
        return $s['id'] . 'st';
    }

    // The id of the ring <id>rg of strip $s (strip_ring_place, strip_ring: what a step moves, shows and hides).
    /**
     * @param MelKitStrip $s
     * @return string
     */
    public static function strip_ring_id($s)
    {
        return $s['id'] . 'rg';
    }

    // The cells of strip $s before its line: nc of 1 .. n - 1, else 0 - no line, no room for it (strip_x, strip_groups).
    /**
     * @param MelKitStrip $s
     * @return int
     */
    private static function strip_nc($s)
    {
        return isset($s['nc'], $s['div']) && $s['nc'] > 0 && $s['nc'] < $s['n'] ? $s['nc'] : 0;
    }

    // The x of cell $i of strip $s in its panel <id>st: step apart, div more after the first nc (the line between;
    // strip_nc).
    /**
     * @param MelKitStrip $s
     * @param int $i
     * @return int
     */
    public static function strip_x($s, $i)
    {
        $i = (int) $i;
        $nc = self::strip_nc($s);
        return $i * $s['step'] + ($nc > 0 && $i >= $nc && isset($s['div']) ? $s['div'] : 0);
    }

    // The geometry of the panel <id>st of strip $s in its clip with cell $off at the left slot.
    /**
     * @param MelKitStrip $s
     * @param int $off
     * @return MelGcGeom
     */
    public static function strip_place($s, $off)
    {
        return mel_gc_at(self::strip_x($s, max(1, $s['n'])), $s['h'], MEL_K_RING_W - self::strip_x($s, $off), MEL_K_RING_W);
    }

    // The geometry of the ring <id>rg of strip $s in its clip round cell $k (strip_k) with cell $off at the left slot.
    /**
     * @param MelKitStrip $s
     * @param int $k
     * @param int $off
     * @return MelGcGeom
     */
    public static function strip_ring_place($s, $k, $off)
    {
        return mel_gc_at($s['w'] + 2 * MEL_K_RING_W, $s['h'] + 2 * MEL_K_RING_W, self::strip_x($s, self::strip_k($s, $k))
            - self::strip_x($s, $off), 0);
    }

    // The children of the ring <id>rg of strip $s: the plate ring round the item of a cell when the strip has the focus
    // ($on) and cells, none else - what a step sends as the focus comes to the strip and leaves it.
    /**
     * @param MelKitStrip $s
     * @param bool $on
     * @return list<MelGcComp>
     */
    public static function strip_ring($s, $on)
    {
        if (!$on || $s['n'] < 1)
            return array();
        $ring = self::plate('ring', $s['w'] + 2 * MEL_K_RING_W, $s['h'] + 2 * MEL_K_RING_W);
        return $ring['defs'];
    }

    // The cells $cells of strip $s (index => item, built from (0, 0)) as the children of its panel <id>st: each the
    // group <id>c<index> at its place in the panel (strip_x). The line <id>dv (rule, MEL_K_LIST_RULE wide, h high) in
    // the middle of the room after cell nc - 1 (strip_nc), in its group: it comes and goes with that cell in the window
    // of the caller.
    /**
     * @param MelKitStrip $s
     * @param array<int, MelKitItem> $cells
     * @return list<MelKitItem>
     */
    private static function strip_groups($s, $cells)
    {
        $out = array();
        $nc = self::strip_nc($s);
        foreach ($cells as $i => $it)
        {
            $x = self::strip_x($s, $i);
            $it = self::move($it, $x - $it['x0'], -$it['top']);
            if ($nc > 0 && $i === $nc - 1)
            {
                $gap = self::strip_x($s, $nc) - $x;
                $it = self::join($it['kind'], array($it, self::move(self::rule("{$s['id']}dv", MEL_K_LIST_RULE, $s['h']),
                    $x + $s['w'] + intval(($gap - $s['w'] - MEL_K_LIST_RULE) / 2), 0)));
            }
            $out[] = self::group(self::strip_cell_id($s, $i), $it);
        }
        return $out;
    }

    // The components of strip_groups: what strip puts in the panel <id>st and the caller merges into it as its window
    // moves.
    /**
     * @param MelKitStrip $s
     * @param array<int, MelKitItem> $cells
     * @return list<MelGcComp>
     */
    public static function strip_cells($s, $cells)
    {
        $out = array();
        foreach (self::strip_groups($s, $cells) as $g)
            $out[] = $g['defs'][0];
        return $out;
    }

    // Strip $s as a block of a page with cell $k in focus: the clip <id>cl from MEL_K_RING_W left of and over its left
    // slot, vis + 1 cells wide (the next one cut by the edge of the screen) and ch high (a cell of another height
    // logged once) and the ring; in it the panel <id>st of the cells $cells
    // (strip_cells) at strip_place and the ring <id>rg (strip_ring) round cell $k at strip_ring_place. Its edges: the
    // left slot at 0, the vis cells across (with a line, div more: the line in the window moves the last one right by
    // it), the cells down - a block of a size of its own (fixed): the ring is an
    // outline out of them, as the strokes of a big icon out of a line, and no edge. In the trace the clip, the panel,
    // the cells, the ring and its components.
    /**
     * @param MelKitStrip $s
     * @param array<int, MelKitItem> $cells
     * @param int $k
     * @param bool $on
     * @return MelKitItem
     */
    public static function strip($s, $cells, $k, $on)
    {
        $off = self::strip_off($s, $k);
        $r = MEL_K_RING_W;
        $id = $s['id'];
        $ids = array("{$id}cl", self::strip_panel_id($s));
        $groups = self::strip_groups($s, $cells);
        $kids = array();
        $hs = array();
        $h = $s['ch'];
        foreach ($groups as $g)
        {
            if ($g['bottom'] - $g['top'] !== $h)
                $hs[] = $g['bottom'] - $g['top'];
            $ids = array_merge($ids, $g['ids']);
            $kids[] = $g['defs'][0];
        }
        if ($hs)
            self::once("strip h $id", "kit: strip '$id': cells of " . implode(', ', array_unique($hs)) . " px high, not $h");
        $ring = self::strip_ring($s, $on);
        $rg = self::strip_ring_id($s);
        $ids[] = $rg;
        foreach ($ring as $d)
        {
            if (isset($d[GComponentDef::id]))
                $ids[] = (string) $d[GComponentDef::id];
        }
        $div = self::strip_nc($s) > 0 && isset($s['div']) ? $s['div'] : 0;
        $clip = mel_gc_panel("{$id}cl", mel_gc_at(($s['vis'] + 1) * $s['step'] + $div + 2 * $r, $h + 2 * $r, -$r, -$r),
            array(mel_gc_panel(self::strip_panel_id($s), self::strip_place($s, $off), $kids),
            mel_gc_panel($rg, self::strip_ring_place($s, $k, $off), $ring)), 0);
        $out = self::area(($s['vis'] - 1) * $s['step'] + $s['w'] + $div, $h, array($clip));
        $out['kind'] = 'strip';
        $out['ids'] = $ids;
        $out['fixed'] = true;
        if (self::$trace !== null)
        {
            $out['ring'] = array($rg);
            // What lies over the pictures of its cells (over), as join() lifts it.
            foreach ($groups as $g)
            {
                if (!empty($g['over']))
                    $out['over'] = array_merge(isset($out['over']) ? $out['over'] : array(), $g['over']);
            }
        }
        return $out;
    }

    // --- The line of the seasons of the own card (stage 9 K3a, round c6; the rule of mel_oc_tabs_layout, _shift, _end
    // and mel_oc_chevs of 0.74.0): the word (MEL_K_PX_ROW, text 2) -s- the tabs of the seasons in a window -m- the
    // count of the season open (MEL_K_PX_SECONDARY, text 2), on one baseline. A tab: season_tab (MelKitComp), each the
    // group <id>t<i>, a step changes its children alone. The tabs stand in the panel <id>st that moves in the clip
    // <id>cl, both in the window <id>wn, which stays: the clip ends at the last tab whole in the window ("1" of "16"
    // reads as another season) - its width and the place of the right chevron go by the focus (exception 2 of D.5 of C1
    // of the spec of stage 9, written to the trace). A line that does not fit has a slot of a chevron (seasons_slot) at
    // each side of the window whatever it shows, so the tabs do not move as a chevron comes and goes: the chevron
    // MEL_K_ICON_SEASON at the outer side of its slot while there are seasons past that edge (text 2, text 1 with the
    // focus on the line), the left <id>chl before the window, the right <id>chr right after the last whole tab. The count
    // <id>cn, as wide as the widest of the series, ends where it does whatever the season: the window and its slots take
    // what $w leaves after it. A focus or a season out of the tabs: the nearest (seasons_k).

    // The slot of a chevron of a line that scrolls: the chevron and xs between it and the tabs (round c6: 26 + 8).
    /**
     * @return int
     */
    private static function seasons_slot()
    {
        return MEL_K_ICON_SEASON + MEL_K_GAP_XS;
    }

    // The line $id of the seasons $labels (their counts $counts, one each) with the word $word, $w wide at most from
    // the left of the word: what seasons, seasons_place and seasons_step take. win, the width of the window at most
    // (two tabs or more and no room for them: logged once, 0); all, of all the tabs; cw, of the widest count.
    /**
     * @param string $id
     * @param string $word
     * @param list<string> $labels
     * @param list<string> $counts
     * @param int $w
     * @return MelKitSeasons
     */
    public static function seasons_line($id, $word, $labels, $counts, $w)
    {
        $x = self::w($word, MEL_K_PX_ROW) + MEL_K_GAP_S;
        $tabs = array();
        $at = 0;
        foreach ($labels as $l)
        {
            $tw = max(MEL_K_TAB_H, self::w((string) $l, MEL_K_PX_ROW) + 2 * MEL_K_SEASON_TAB_PAD);
            $tabs[] = array('label' => (string) $l, 'x' => $at, 'w' => $tw);
            $at += $tw + MEL_K_SEASON_TAB_GAP;
        }
        $all = $tabs ? $at - MEL_K_SEASON_TAB_GAP : 0;
        $cw = 0;
        foreach ($counts as $c)
            $cw = max($cw, self::w((string) $c, MEL_K_PX_SECONDARY));
        $room = (int) $w - $cw - MEL_K_GAP_M - $x;
        $scroll = count($tabs) > 1 && $all > $room;
        if ($scroll)
            $room -= 2 * self::seasons_slot();
        $win = max(0, min($all, $room));
        if (count($tabs) > 1 && $win === 0)
            self::once("seasons win $id", "kit: seasons '$id': no room for the tabs in $w, the window 0 wide");
        return array('id' => $id, 'word' => $word, 'tabs' => $tabs, 'counts' => $counts, 'all' => $all, 'win' => $win,
            'scroll' => $scroll, 'cw' => $cw);
    }

    // Tab $k of line $t within 0 .. n - 1 (another: logged once, the nearest; a line of one season or none: 0, no line).
    /**
     * @param MelKitSeasons $t
     * @param int $k
     * @return int
     */
    private static function seasons_k($t, $k)
    {
        $n = count($t['tabs']);
        $k = (int) $k;
        $in = max(0, min($n - 1, $k));
        if ($in !== $k && $n > 1)
            self::once("seasons k {$t['id']}", "kit: seasons '{$t['id']}': tab $k not of 0.." . ($n - 1) . ", $in");
        return $in;
    }

    // The shift of the tabs of line $t with tab $k (seasons_k) in the middle of the window, on to the start of a tab (the
    // first at or after it); 0 when they all fit.
    /**
     * @param MelKitSeasons $t
     * @param int $k
     * @return int
     */
    public static function seasons_off($t, $k)
    {
        $k = self::seasons_k($t, $k);
        if ($t['all'] <= $t['win'] || !isset($t['tabs'][$k]))
            return 0;
        $tab = $t['tabs'][$k];
        $sh = max(0, min($t['all'] - $t['win'], $tab['x'] + intval($tab['w'] / 2) - intval($t['win'] / 2)));
        foreach ($t['tabs'] as $tb)
        {
            if ($tb['x'] >= $sh)
                return $tb['x'];
        }
        return $sh;
    }

    // What the position of the window of line $t changes with tab $k in its middle ($on: the focus on the line), one
    // function for the full view and the step: id => array(geometry or null, children or null) - <id>st, the tabs
    // shifted in the clip; <id>cl, the clip to the end of the last whole tab; of a line that scrolls the chevrons
    // <id>chl (its children) and <id>chr (its slot right after the clip, its children). In the window <id>wn.
    /**
     * @param MelKitSeasons $t
     * @param int $k
     * @param bool $on
     * @return array<string, array{MelGcGeom|null, list<MelGcComp>|null}>
     */
    public static function seasons_place($t, $k, $on)
    {
        $off = self::seasons_off($t, $k);
        $end = $off;
        foreach ($t['tabs'] as $tb)
        {
            if ($tb['x'] >= $off && $tb['x'] + $tb['w'] <= $off + $t['win'])
                $end = $tb['x'] + $tb['w'];
        }
        $id = $t['id'];
        $out = array("{$id}st" => array(mel_gc_at(max(1, $t['all']), MEL_K_TAB_H, -$off, 0), null),
            "{$id}cl" => array(mel_gc_at(max(1, $end - $off), MEL_K_TAB_H, 0, 0), null));
        if ($t['scroll'])
        {
            $out["{$id}chl"] = array(null, self::seasons_chev('k_icon_chevron-left', $off > 0, $on, false));
            $out["{$id}chr"] = array(mel_gc_at(self::seasons_slot(), MEL_K_TAB_H, $end - $off, 0),
                self::seasons_chev('k_icon_chevron-right', $end < $t['all'], $on, true));
        }
        return $out;
    }

    // What a step changes of line $t from season $open0 open and $focus0 in focus to $open1 and $focus1 (null: the focus
    // not on the line), of the kind of seasons_place: of its geometry and chevrons those that differ from the old state
    // (the window not moved, the focus on the line as it was: none), the children of the groups <id>t<i> of the tabs
    // whose state changes and, as the season changes to one of another count (its text), of the count <id>cn. The same
    // state, a line of one season or none:
    // nothing. A step is no screen drawn: the caller builds it out of the trace of a test (MelKit::$trace: its ids of
    // the components would tell two builds of the same apart; mel_oc_changes).
    /**
     * @param MelKitSeasons $t
     * @param int $open0
     * @param int|null $focus0
     * @param int $open1
     * @param int|null $focus1
     * @return array<string, array{MelGcGeom|null, list<MelGcComp>|null}>
     */
    public static function seasons_step($t, $open0, $focus0, $open1, $focus1)
    {
        if (count($t['tabs']) < 2)
            return array();
        // Out of the tabs (40 of 23, '4'): the nearest, for the tabs and the count as for the window.
        $open0 = self::seasons_k($t, $open0);
        $open1 = self::seasons_k($t, $open1);
        $focus0 = $focus0 !== null ? self::seasons_k($t, $focus0) : null;
        $focus1 = $focus1 !== null ? self::seasons_k($t, $focus1) : null;
        $id = $t['id'];
        $was = self::seasons_place($t, $focus0 !== null ? $focus0 : $open0, $focus0 !== null);
        $out = array();
        foreach (self::seasons_place($t, $focus1 !== null ? $focus1 : $open1, $focus1 !== null) as $k => $v)
        {
            if (!isset($was[$k]) || $was[$k] !== $v)
                $out[$k] = $v;
        }
        foreach ($t['tabs'] as $i => $tb)
        {
            if (self::season_state($i, $open0, $focus0) !== self::season_state($i, $open1, $focus1))
                $out["{$id}t$i"] = array(null, self::seasons_tab($t, $i, $open1, $focus1));
        }
        if ($t['counts'][$open0] !== $t['counts'][$open1])
            $out["{$id}cn"] = array(null, self::kids(self::seasons_cn($t, $open1), "{$id}cn"));
        return $out;
    }

    // The children of a slot of a chevron: the icon $name at its outer side - the right one ($right) at the right of
    // the slot, the left one at its left - when $seen, none else.
    /**
     * @param string $name
     * @param bool $seen
     * @param bool $on
     * @param bool $right
     * @return list<MelGcComp>
     */
    private static function seasons_chev($name, $seen, $on, $right)
    {
        if (!$seen)
            return array();
        $it = self::icon_at($name, MEL_K_ICON_SEASON, $on ? MEL_K_C_TEXT1 : MEL_K_C_TEXT2,
            ($right ? self::seasons_slot() - MEL_K_ICON_SEASON : 0) + MEL_K_ICON_SEASON / 2, MEL_K_TAB_H / 2);
        return $it['defs'];
    }

    // The state of tab $i (season_tab) with season $open open and $focus in focus.
    /**
     * @param int $i
     * @param int $open
     * @param int|null $focus
     * @return string
     */
    private static function season_state($i, $open, $focus)
    {
        return $i === $focus ? 'focus' : ($i === $open ? 'open' : '');
    }

    // The children of the group <id>t<i> of tab $i of line $t (season_tab).
    /**
     * @param MelKitSeasons $t
     * @param int $i
     * @param int $open
     * @param int|null $focus
     * @return list<MelGcComp>
     */
    private static function seasons_tab($t, $i, $open, $focus)
    {
        $it = self::season_tab($t['tabs'][$i]['label'], $t['tabs'][$i]['w'], self::season_state($i, $open, $focus));
        return $it['defs'];
    }

    // The group <id>cn of the count of season $i of line $t: as wide as the widest count, one place whatever the season.
    /**
     * @param MelKitSeasons $t
     * @param int $i
     * @return MelKitItem
     */
    private static function seasons_cn($t, $i)
    {
        return self::group("{$t['id']}cn", self::text(isset($t['counts'][$i]) ? $t['counts'][$i] : '', MEL_K_PX_SECONDARY,
            MEL_K_C_TEXT2), array('w' => $t['cw']));
    }

    // Line $t as a block of a page with season $open open and $focus in focus (null: the focus not on the line; the
    // window then keeps the season open in its middle): MEL_K_TAB_H high whatever it shows, its line in the middle
    // (fixed; no last: what stands under it goes by the step as named). One season (or none): no tab and no focus, the
    // word and the label (MEL_K_PX_ROW) and "· the count" (MEL_K_PX_SECONDARY) on one baseline, a space of the
    // smaller apart.
    /**
     * @param MelKitSeasons $t
     * @param int $open
     * @param int|null $focus
     * @return MelKitItem
     */
    public static function seasons($t, $open, $focus)
    {
        $id = $t['id'];
        if (count($t['tabs']) < 2)
        {
            $items = array(self::text(trim($t['word'] . ($t['tabs'] ? ' ' . $t['tabs'][0]['label'] : '')), MEL_K_PX_ROW,
                MEL_K_C_TEXT2));
            if (isset($t['counts'][0]) && $t['counts'][0] !== '')
                $items[] = self::text("\xC2\xB7 " . $t['counts'][0], MEL_K_PX_SECONDARY, MEL_K_C_TEXT2);
            $out = self::row($items, self::w(' ', MEL_K_PX_SECONDARY), 'season one');
        }
        else
        {
            // Out of the tabs (40 of 23, '4'): the nearest, for the tabs and the count as for the window.
            $open = self::seasons_k($t, $open);
            $focus = $focus !== null ? self::seasons_k($t, $focus) : null;
            $place = self::seasons_place($t, $focus !== null ? $focus : $open, $focus !== null);
            $tabs = array();
            foreach ($t['tabs'] as $i => $tb)
                $tabs[] = self::group("{$id}t$i", self::season_tab($tb['label'], $tb['w'], self::season_state($i, $open,
                    $focus)));
            // The tabs from (0, 0): each from the top left of its plate, the first at 0.
            $row = self::row($tabs, MEL_K_SEASON_TAB_GAP, 'season tabs');
            $kids = array(mel_gc_panel("{$id}cl", $place["{$id}cl"][0], array(mel_gc_panel("{$id}st",
                $place["{$id}st"][0], $row['defs'])), 0));
            $ids = array_merge(array("{$id}wn", "{$id}cl", "{$id}st"), $row['ids']);
            $items = array(self::text($t['word'], MEL_K_PX_ROW, MEL_K_C_TEXT2));
            $gaps = array('s');
            $ww = $t['win'];
            if ($t['scroll'])
            {
                $items[] = self::group("{$id}chl", self::area(self::seasons_slot(), MEL_K_TAB_H, $place["{$id}chl"][1]));
                $gaps[] = 0;
                $chr = self::area(self::seasons_slot(), MEL_K_TAB_H, $place["{$id}chr"][1]);
                $kids[] = mel_gc_panel("{$id}chr", $place["{$id}chr"][0], $chr['defs']);
                $ids = array_merge($ids, array("{$id}chr"), $chr['ids']);
                $ww += self::seasons_slot();
            }
            $win = self::group("{$id}wn", self::area($ww, MEL_K_TAB_H, $kids));
            $win['ids'] = $ids;
            $win['fixed'] = true;
            $items[] = $win;
            $gaps[] = 'm';
            $items[] = self::seasons_cn($t, $open);
            $out = self::row($items, $gaps, 'seasons');
            if (self::$trace !== null && $t['scroll'])
                self::$trace[] = array('kind' => 'except', 'name' => "$id seasons", 'token' => 0, 'els' => array(),
                    'ids' => array("{$id}cl", "{$id}chr"), 'why' => 'D.5 exception 2 (C1 of the spec of stage 9): the '
                    . 'window ends at the last whole tab - the width of the clip and the place of the right chevron go '
                    . 'by the focus');
        }
        $top = (int) round($out['mid']) - intval(MEL_K_TAB_H / 2);
        $out['top'] = $top;
        $out['bottom'] = $top + MEL_K_TAB_H;
        unset($out['last']);
        $out['fixed'] = true;
        $out['kind'] = 'seasons';
        return $out;
    }

    // --- The own dialog and the wait window over a screen (stage 6b-1), the window of a list to choose from (pick,
    // stage 9 К5а): the builders. The keys, the state and the ticks: kit_dlg.php (pick: view_card_libwin.php).
    // Coordinates of the screen.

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
    // from the left too, -s- under the first (lead 19.11, in «the buttons in a line on the left» of the owner).
    // $v:
    //   id       the prefix of the ids (default dlg);
    //   icon     k_icon_* ('' or none: no icon, the title from MEL_K_DIALOG_PAD); tone: its colour, '' text 2, warn,
    //            err, ok (another: logged once, '');
    //   title, text  the text '' or none: no block;
    //   tip      set ('' too): the text and its tip, two paragraphs (owner 30.11.2026, frames B) - the text a reason in 2
    //            lines at most, the tip ('' none) on a line of its own, whole: the window wider for it, up to
    //            MEL_K_DIALOG_W_MAX (cut there); none: the text alone, 3 lines;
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
        $px = MEL_K_PX_DESCRIPTION;
        $text = isset($v['text']) ? (string) $v['text'] : '';
        $tip = isset($v['tip']) ? mel_clean(self::utf8((string) $v['tip'])) : null;
        $f = self::frame($v, 2, '', $tip !== null && $tip !== '' ? self::w($tip, $px, MEL_K_FACE_REGULAR) : 0);
        $blocks = array();
        $gaps = array();
        $o = array('w' => $f['tw'], 'ls' => MEL_K_STEP_DIALOG_TEXT - $px);
        if ($tip !== null)
        {
            $text = self::wrap(mel_clean(self::utf8($text)), $px, MEL_K_FACE_REGULAR, $f['tw'], 2);
            if ($tip !== '')
                $text[] = $tip;
        }
        if ($text !== '' && $text !== array())
        {
            $blocks[] = self::group("{$f['p']}_text", self::text($text, $px, MEL_K_C_TEXT2, $o + array('lines' => 3)));
            $gaps[] = self::under($f['head'], 'm');
        }
        return self::framed($f, $blocks, $gaps);
    }

    // The wait window over a screen (owner 19.11: the wait of a screen of ours is a window over it; owner 27.11.2026,
    // frames P1: the bar is the main thing, nothing wraps): the frame of the dialog (see dialog: the shade, the window,
    // the head, the buttons), its title one line, and on its line at the right pad the time {id}_time
    // (MEL_K_PX_SECONDARY, text 3: «прошло 25 с»; the title cut MEL_K_GAP_M before it). Under the head by stack:
    //   -s- the facts {id}_facts (MEL_K_PX_SECONDARY, text 3: «Джентльмены (2019) · 4K · Remux · 24.2 ГБ»; '' or
    //       none: no block);
    //   -m- (with no facts -s-) the stage {id}_stage: the stage on the left («Буфер»), the count at the right pad
    //       («28 из 32 МБ»), both MEL_K_PX_DESCRIPTION, text 2; always there, either may be '';
    //   -xs- the bar {id}_bar (bar wait MEL_K_DIALOG_BAR_H high, done share of it): the empty track at 0; bar false -
    //       no block (a wait with no measure of its own: the fallback links, owner 06.12.2026);
    //   -m- the foot {id}_foot: two facts at the edges (MEL_K_PX_SECONDARY), foot_l on the left in the colour of
    //       foot_tone («Скорость 17 Мбит/с, нужно ~69 Мбит/с» in warn), foot_r at the right pad in text 3 («Пиров 9 из
    //       31, сидов 8»); there by foot (bool: what the wait said at its open - a tick with both '' leaves the
    //       line empty, the window keeps its height); foot not given: there when either fact is;
    //   -m- the buttons (under the bar, with no foot: -l-).
    // Every text is one line: the facts cut with «…» at the width of the content; of two at the edges the right one
    // whole (wider than the content: cut), the left one cut MEL_K_GAP_M before it. $v: id, icon, tone, title, buttons
    // (as dialog), time, facts, stage, count, share (0..1; none: 0), bar (default true), foot, foot_l, foot_r,
    // foot_tone ('' text 3, warn, err, ok). The blocks from the title to the right pad, each a group of its id as wide
    // as the content: a tick changes them by their children, the window whole only when the facts, the foot or a
    // button come or go.
    /**
     * @param array<string, mixed> $v
     * @return MelKitItem
     */
    public static function wait_box($v)
    {
        $f = self::frame($v, 1, isset($v['time']) ? (string) $v['time'] : '');
        $p = $f['p'];
        $blocks = array();
        $gaps = array();
        $facts = isset($v['facts']) ? (string) $v['facts'] : '';
        if ($facts !== '')
        {
            $blocks[] = self::group("{$p}_facts", self::text($facts, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3,
                array('w' => $f['tw'])));
            $gaps[] = self::under($f['head'], 'm');
        }
        // The stage is a part of its own after the facts of the title: a step more than after the head.
        $gaps[] = self::under($blocks ? $blocks[count($blocks) - 1] : $f['head'], $facts !== '' ? 'l' : 'm');
        $blocks[] = self::group("{$p}_stage", self::ends(isset($v['stage']) ? (string) $v['stage'] : '',
            isset($v['count']) ? (string) $v['count'] : '', MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, MEL_K_C_TEXT2,
            $f['tw'], 'wait stage'));
        if (!isset($v['bar']) || $v['bar'])
        {
            $gaps[] = self::under($blocks[count($blocks) - 1], 's');
            $blocks[] = self::group("{$p}_bar", self::bar('wait', $f['tw'], MEL_K_DIALOG_BAR_H,
                isset($v['share']) ? (float) $v['share'] : 0));
        }
        $fl = isset($v['foot_l']) ? (string) $v['foot_l'] : '';
        $fr = isset($v['foot_r']) ? (string) $v['foot_r'] : '';
        $foot = isset($v['foot']) ? (bool) $v['foot'] : $fl !== '' || $fr !== '';
        if ($foot)
        {
            $gaps[] = self::under($blocks[count($blocks) - 1], 'm');
            $blocks[] = self::group("{$p}_foot", self::ends($fl, $fr, MEL_K_PX_SECONDARY, self::tone_color(
                'wait foot tone', isset($v['foot_tone']) ? (string) $v['foot_tone'] : '', MEL_K_C_TEXT3), MEL_K_C_TEXT3,
                $f['tw'], 'wait foot'));
        }
        return self::framed($f, $blocks, $gaps);
    }

    // The window of a list to choose from over a screen (the copies on the disk over the own card, view_card_libwin.php;
    // L1 of round c7, owner 04.12.2026): the frame of the dialog (see dialog: the shade, the window, the head - its title
    // one line), no buttons. Under the head by stack:
    //   -s- the facts {id}_facts (MEL_K_PX_SECONDARY, text 2: «Во все тяжкие · S1 E3 · …и мешок в реке»; '' or none:
    //       no block), one line cut with «…»;
    //   -m- the list {id}_list (list_box of pick_list), vis of its lines shown: the panel {id}_rows of them all from line
    //       top (pick_scroll: a step moves it), in it each line {id}_r<k> at its place (list_line_place: one geometry in
    //       every state, a step changes it by its children) of the items lines (pick_line: the plate of the focus at
    //       the top of a line, so the gap above the list is to it); a block of a size of its
    //       own on the line of the plate of the focus, MEL_K_DIALOG_INSET from the edges of the window (framed) - the
    //       texts of its lines on the line of the text of the window;
    //   -m- the foot {id}_foot (MEL_K_PX_CAPTION, text 3; '' or none: no block), one line - l from the plate of the
    //       focus of the last line (its line ends MEL_K_GAP_XS under it, pick_line).
    // $v: id, dim (see frame), title, facts, lines (list of MelKitItem), top, vis (default all), foot.
    /**
     * @param array<string, mixed> $v
     * @return MelKitItem
     */
    public static function pick($v)
    {
        $f = self::frame($v, 1);
        $p = $f['p'];
        $l = self::pick_list();
        $blocks = array();
        $gaps = array();
        $facts = isset($v['facts']) ? (string) $v['facts'] : '';
        if ($facts !== '')
        {
            $blocks[] = self::group("{$p}_facts", self::text($facts, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
                array('w' => $f['tw'])));
            $gaps[] = self::under($f['head'], 'm');
        }
        /** @var list<MelKitItem> $lines */
        $lines = isset($v['lines']) && is_array($v['lines']) ? array_values($v['lines']) : array();
        $n = count($lines);
        $in = array();
        foreach ($lines as $k => $it)
            $in[] = mel_gc_panel("{$p}_r$k", self::list_line_place($l, $k), $it['defs']);
        $gaps[] = self::under($blocks ? $blocks[0] : $f['head'], 'l');
        $list = self::list_box($l, min($n, isset($v['vis']) ? max(1, (int) $v['vis']) : $n),
            mel_gc_panel("{$p}_rows", self::pick_scroll($n, isset($v['top']) ? (int) $v['top'] : 0), $in), "{$p}_list");
        $list['fixed'] = true;
        $blocks[] = $list;
        $foot = isset($v['foot']) ? (string) $v['foot'] : '';
        if ($foot !== '')
        {
            $gaps[] = self::under($list, 'm');
            $blocks[] = self::group("{$p}_foot", self::text($foot, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, array('w' => $f['tw'])));
        }
        return self::framed($f, $blocks, $gaps);
    }

    // The window of a long text over a screen (T2 of round c7, owner 04.12.2026: the description of the own card whole,
    // by INFO and «Описание …» of «Действия»): the frame of the dialog (see dialog: the shade, the window, the head - its
    // title in 2 lines at most -, the buttons). Under the head by stack:
    //   -s- the facts {id}_facts (MEL_K_PX_SECONDARY, text 2: «S1 E3 · 11 февраля 2008 · 49 мин»; '' or none: no
    //       block), one line cut with «…»;
    //   -m- the text {id}_text (MEL_K_PX_DESCRIPTION, text 2, MEL_K_STEP_DIALOG_TEXT a line; '', none or blanks
    //       alone - no line of the wrap: no block), wrapped MEL_K_GAP_M short of the right pad (the room of the bar,
    //       whatever the length): all of it when it fits MEL_K_DIALOG_TEXT_LINES lines (the window as high as the
    //       text), else a page of that many from line top (pages: kept within them, the last page full) and at the
    //       right pad the scroll bar (bar scroll, MEL_K_PANEL_SCROLL_W wide, as high as the page; both hung from their
    //       tops) with its thumb {id}_thumb at the page - every page as high, so a key changes the page by the children
    //       of the group.
    // $v: id, dim (see frame), title, facts, text, top, buttons (as dialog). -> it, the window (as dialog); top, the
    // first line shown; up, down: the first line of the page before and after (top itself: none).
    /**
     * @param array<string, mixed> $v
     * @return array{it: MelKitItem, top: int, up: int, down: int}
     */
    public static function text_box($v)
    {
        $f = self::frame($v, 2);
        $p = $f['p'];
        $blocks = array();
        $gaps = array();
        $facts = isset($v['facts']) ? (string) $v['facts'] : '';
        if ($facts !== '')
        {
            $blocks[] = self::group("{$p}_facts", self::text($facts, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
                array('w' => $f['tw'])));
            $gaps[] = self::under($f['head'], 'm');
        }
        $text = isset($v['text']) ? mel_clean(self::utf8((string) $v['text'])) : '';
        $out = array('top' => 0, 'up' => 0, 'down' => 0);
        $px = MEL_K_PX_DESCRIPTION;
        $lines = $text !== '' ? self::wrap($text, $px, MEL_K_FACE_REGULAR, $f['tw'] - MEL_K_GAP_M, PHP_INT_MAX) : array();
        if ($lines)
        {
            $step = MEL_K_STEP_DIALOG_TEXT;
            // A line from the top of its capitals to its descenders; the lines a step apart.
            $one = self::text($lines[0], $px, MEL_K_C_TEXT2);
            $lh = $one['bottom'] - $one['top'];
            $pg = self::pages(array_fill(0, count($lines), $lh), $step - $lh, $lh + (MEL_K_DIALOG_TEXT_LINES - 1) * $step,
                isset($v['top']) ? (int) $v['top'] : 0);
            $page = self::text(array_slice($lines, $pg['top'], $pg['end'] - $pg['top']), $px, MEL_K_C_TEXT2,
                array('ls' => $step - $px));
            if ($pg['max'] > 0)
                $page = self::row(array(self::hang($page), self::spring(), self::hang(self::bar('scroll',
                    MEL_K_PANEL_SCROLL_W, $page['bottom'] - $page['top'], $pg['share'], array('part' => $pg['part'],
                    'id' => "{$p}_thumb")))), 0, 'text box', array('w' => $f['tw']));
            $gaps[] = self::under($blocks ? $blocks[0] : $f['head'], 'l');
            $blocks[] = self::group("{$p}_text", $page);
            $out = array('top' => $pg['top'], 'up' => $pg['up'], 'down' => $pg['down']);
        }
        return array('it' => self::framed($f, $blocks, $gaps)) + $out;
    }

    // The list of the window pick: its lines MEL_K_DIALOG_ROW_H high, as wide as the window less MEL_K_DIALOG_INSET a
    // side (the plate of the focus); their texts and the bar from the line of the text of the window (inset:
    // MEL_K_DIALOG_PAD from the edge of the window).
    /**
     * @return MelKitList
     */
    public static function pick_list()
    {
        return array('w' => MEL_K_DIALOG_W - 2 * MEL_K_DIALOG_INSET, 'step' => MEL_K_DIALOG_ROW_H,
            'inset' => MEL_K_DIALOG_PAD - MEL_K_DIALOG_INSET);
    }

    // The width of a text of a line of the window pick: the line less its inset a side (pick_list).
    /**
     * @return int
     */
    public static function pick_text_w()
    {
        $l = self::pick_list();
        return $l['w'] - 2 * $l['inset'];
    }

    // The geometry of the panel {id}_rows of the $n lines of the window pick from line $top up: of a full view and of
    // a step that scrolls.
    /**
     * @param int $n
     * @param int $top
     * @return MelGcGeom
     */
    public static function pick_scroll($n, $top)
    {
        return self::list_place(self::pick_list(), $n, $top);
    }

    // A line of the window pick (pick_list), in its coordinates: the place of the plate of the focus at its top, the line
    // less MEL_K_GAP_XS at its foot (the gap to the next line) - on the focus ($on) the plate row_on there; in the middle
    // of that place $head -s- $under (by stack: a row of a text and the plates on its line, the text under it - as wide as
    // the line less its inset a side), the top of $head that of a plate b2 on its line whatever it shows (a place with no
    // ink, MEL_K_PLATE_H) - one place of the texts in every line; $share > 0 the bar progress (MEL_K_LIST_BAR_H)
    // at the bottom of the place, from the inset to as far from the right end.
    /**
     * @param MelKitItem $head
     * @param MelKitItem $under
     * @param bool $on
     * @param float|int $share
     * @return MelKitItem
     */
    public static function pick_line($head, $under, $on, $share = 0)
    {
        $l = self::pick_list();
        $h = $l['step'] - MEL_K_GAP_XS;
        $items = array();
        if ($on)
            $items[] = self::plate('row_on', $l['w'], $h);
        $head = self::row(array(self::image('', 0, MEL_K_PLATE_H), $head), 0, 'pick top');
        $c = self::stack(array($head, $under), self::under($head, 's'), 'pick line');
        $items[] = self::move($c, $l['inset'] - $c['x0'], (int) round(($h - $c['top'] - $c['bottom']) / 2));
        if ($share > 0)
            $items[] = self::across(self::bar('progress', $l['w'] - 2 * $l['inset'], MEL_K_LIST_BAR_H, $share), 'left',
                $l['inset'], $l['w'] - $l['inset'], $h - MEL_K_LIST_BAR_H);
        return self::join('pick_line', $items);
    }

    // --- The root of a page: the grid (grid, span, grid_line of kit_layout.php) to the coordinates of the screen.

    // A page of $kind (one word: wide or dense, see grid) - blocks in the places of its grid, the only builder that
    // sets a coordinate of the screen: what it takes is laid out by row and stack and stands nowhere yet.
    // $id: the prefix of the ids of its panels. $back: the components of its background (page_back; array() none),
    // the panel {$id}_bg. $places, each a column of blocks set by stack from a line of the page:
    //   id      its blocks are the children of the panel {$id}_{id} (place_id), of the whole screen (its geometry is of
    //           no text, focus or tick: change_gcomps replaces its children, mel_dlg_diff). With no blocks the panel is there,
    //           empty: a place that lost its blocks is a change of its panel;
    //   blocks  the items, from the top down; gap, between them (as of stack: a name of the rhythm, or one a pair;
    //           two blocks and more with none: logged once, s). A block that is no item (null): logged once, not
    //           there, with the gap after it;
    //   cols    array(i, n): n columns from column i (span) - the column of the stack, its x and its width; or
    //   right   px (a size of the kit: the plate of the code): a column that wide, its right on the right margin; or
    //   till    array(i, gap): from the left margin to gap (a name of the rhythm) before column i (till) - a column
    //           that ends where a place from column i starts (the left column of a list);
    //   align   of its blocks in the column, as of stack: left (default), right, center, fill; another: logged once,
    //           left. A group among the blocks is as wide as the column (stack);
    //   line    the line of the page its first block has its top on: top (default), content (a wide page), list (a
    //           dense one); bottom and logo (a wide page: the title with no logo) - its last block has its bottom on
    //           it. No such line of this page: logged, top (grid_line). Or array(line, gap): its first block that gap
    //           (a name of the rhythm) under the line - a head of a page top + l (page_head; no line of the grid
    //           more); of a place set by its bottom: logged once, none;
    //   to      a line of the page under line (row: the first row of the own card none higher), or array(line, gap):
    //           the column is that high from line to it, that gap above it (stack with h) - a spring among its blocks
    //           takes the room they leave, so what stands after it ends there at least, lower if the blocks need the
    //           room. Not under line, or of a place on the line bottom or logo (set by its bottom): logged once, none.
    // A bad place is logged once and not there: no id, the id bg (the panel of the background) or one a place before it
    // has; not one of cols, right and till; right not a number, not above 0 or wider than the page between its margins.
    // In a test the trace gets the entry of the page: kind page, name $id, grid (the kind), els the places and places,
    // of each x0, x1 (its column), align, line and y (gap: the gap under it asked), by (cols, right, till: what it
    // stands by) and cols (i, n), w (px) or till (i, gap) as asked; host, as given, or frame scroll - check_align holds
    // its blocks to the lines of the grid where the panels of the page are on the screen: of a page in a frame of the
    // shell its frame at host, of one in the frame that moves (scroll) where that frame is, of another at 0 0; the
    // showcase draws the grid over the frame. Edges: the screen; origins, the top left of
    // the blocks of each place by its panel and their bottom (page_thumb; where the rows of the own card start under
    // its column, mel_oc_kit_page).
    // $host: array(x, y), the top left on the screen of the frame of the shell the page is drawn in (null: the screen
    // itself) - the info panel of the rows, its info_r. The places and the lines of the grid are of the screen as
    // ever; the components and the origins are of that frame (moved by -x, -y here), the panel of a place the screen
    // from that corner. The trace keeps the coordinates of the screen. The background is of the frame (bg_url of the
    // rows): $back with a host is logged once and not there. $host 'scroll': a page in a frame that moves in the window
    // of a page that scrolls (the rows of the own card in "down", MelKit::scroll), its components of that frame as of
    // the screen; no background either.
    /**
     * @param string $kind
     * @param string $id
     * @param list<MelGcComp> $back
     * @param list<array<string, mixed>> $places
     * @param array{int, int}|'scroll'|null $host
     * @return MelKitItem
     */
    public static function page($kind, $id, $back, $places, $host = null)
    {
        $g = self::grid($kind);
        list($hx, $hy) = is_array($host) ? array((int) $host[0], (int) $host[1]) : array(0, 0);
        $full = mel_gc_at(1920 - $hx, 1080 - $hy, 0, 0);
        $panels = array();
        $items = array();
        $at = array();
        $origin = array();
        $seen = array('bg' => true);
        foreach ($places as $n => $pl)
        {
            $pid = isset($pl['id']) && is_scalar($pl['id']) ? (string) $pl['id'] : '';
            $cols = isset($pl['cols']) && is_array($pl['cols']) && isset($pl['cols'][0]) ? $pl['cols'] : null;
            $right = isset($pl['right']) ? $pl['right'] : null;
            $till = isset($pl['till']) && is_array($pl['till']) && isset($pl['till'][0]) ? $pl['till'] : null;
            $why = '';
            if ($pid === '')
                $why = 'has no id';
            elseif (isset($seen[$pid]))
                $why = "has the id '$pid', taken";
            elseif (($cols !== null) + ($right !== null) + ($till !== null) !== 1)
                $why = 'has not one of cols, right and till';
            elseif ($right !== null && (!is_numeric($right) || (int) $right <= 0 || (int) $right > $g['x1'] - $g['x0']))
                $why = 'has a right that is no width within the margins';
            if ($why !== '')
            {
                self::once("page place $id $n $why", "kit: page '$id': the place $n $why, not there");
                continue;
            }
            $seen[$pid] = true;
            $name = self::place_id($id, $pid);
            if ($cols !== null)
            {
                $more = array('by' => 'cols', 'cols' => array((int) $cols[0], isset($cols[1]) ? (int) $cols[1] : 1));
                list($x, $w) = self::span($g['kind'], $more['cols'][0], $more['cols'][1]);
            }
            elseif ($till !== null)
            {
                $more = array('by' => 'till', 'till' => array((int) $till[0], isset($till[1]) ? (string) $till[1] : 's'));
                list($x, $w) = self::till($g['kind'], $more['till'][0], $more['till'][1]);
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
            $lg = isset($pl['line']) ? (array) $pl['line'] : array('top');
            $line = (string) $lg[0];
            $y = self::grid_line($g['kind'], $line);
            if (!isset($g['lines'][$line]))
                $line = 'top';
            $under = isset($lg[1]) ? (string) $lg[1] : null;
            if ($under !== null && ($line === 'bottom' || $line === 'logo'))
            {
                self::once("page under $name", "kit: page '$id': the place '$name' is set by its bottom ($line), a gap "
                    . 'under the line does nothing');
                $under = null;
            }
            $top = $y + ($under !== null ? self::gap($under, 0, 'page', $id) : 0);
            $gap = isset($pl['gap']) ? $pl['gap'] : 's';
            $blocks = array();
            foreach (isset($pl['blocks']) && is_array($pl['blocks']) ? $pl['blocks'] : array() as $b)
            {
                if (is_array($b) && isset($b['defs'], $b['kind']))
                {
                    /** @var MelKitItem $b */
                    $blocks[] = $b;
                    continue;
                }
                // What is no item (null: a block of a state the screen is not in): not there, and of a list of gaps
                // the one after it neither, as a spring of a stack.
                self::once("page block $name", "kit: page '$id': the place '$name' has a block that is no item, not there");
                if (is_array($gap))
                    array_splice($gap, count($blocks), 1);
            }
            if (!isset($pl['gap']) && count($blocks) > 1)
                self::once("page gap $name", "kit: page '$id': the place '$name' has " . count($blocks) . ' blocks and no gap, s');
            // No block: the place as a point of its line, its panel empty.
            $st = self::box(array(), $x, $top, 0, 0);
            if ($blocks && ($line === 'bottom' || $line === 'logo'))
            {
                if (isset($pl['to']))
                    self::once("page to $line $name", "kit: page '$id': the place '$name' is set by its bottom ($line), a "
                        . 'line to does nothing');
                $st = self::stack_at($blocks, $gap, null, $name, array('align' => $align, 'x' => $x, 'w' => $w));
                $st = self::move($st, 0, $y - $st['bottom']);
            }
            elseif ($blocks)
            {
                $o = array('align' => $align, 'x' => $x, 'w' => $w);
                $t = isset($pl['to']) ? (array) $pl['to'] : array();
                $to = $t ? self::grid_line($g['kind'], (string) $t[0]) - (isset($t[1]) ? self::gap($t[1], 0, 'page', $id) : 0)
                    - $top : 0;
                if ($to > 0)
                    $o['h'] = $to;
                elseif (isset($pl['to']))
                    self::once("page to $name", "kit: page '$id': the place '$name' has a line to not under its line, none");
                $st = self::stack_at($blocks, $gap, $top, $name, $o);
            }
            $items[] = $st;
            $st = self::move($st, -$hx, -$hy);
            $panels[] = mel_gc_panel($name, $full, $st['defs']);
            $origin[$name] = array($st['x0'], $st['top'], $st['bottom']);
            $at[] = array('x0' => $x, 'x1' => $x + $w, 'align' => $align, 'line' => $line, 'y' => $y)
                + ($under !== null ? array('gap' => $under) : array()) + $more;
        }
        if ($back && $host !== null)
        {
            self::once("page back $id", "kit: page '$id': a page in a frame has no background of its own, none");
            $back = array();
        }
        if ($back)
            array_unshift($panels, mel_gc_panel("{$id}_bg", $full, $back));
        if (self::$trace !== null)
            self::trace('page', $items, array(), $id, array('grid' => $g['kind'], 'places' => $at) + (is_array($host)
                ? array('host' => array($hx, $hy)) : ($host === 'scroll' ? array('frame' => 'scroll') : array())));
        $out = self::box($panels, 0, 0, 1920, 1080);
        $out['kind'] = 'page';
        $out['origins'] = $origin;
        return $out;
    }

    // The id of the panel of place $place of the page of id $id (page): what a change of the place replaces the
    // children of.
    /**
     * @param string $id
     * @param string $place
     * @return string
     */
    public static function place_id($id, $place)
    {
        return "{$id}_$place";
    }

    // The geometry of the thumb of scroll bar $bar (bar scroll as the screen builds it: its size, share and part) with
    // the bar the block of place $place (place_id) of page $page, at its top left - what a step of a list moves the
    // thumb to, where a full view of that page sets it, the page built once. No such place: logged once, null; no bar
    // or no scroll bar: null.
    /**
     * @param MelKitItem $page
     * @param string $place
     * @param MelKitItem|null $bar
     * @return MelGcGeom|null
     */
    public static function page_thumb($page, $place, $bar)
    {
        if (!isset($page['origins'][$place]))
        {
            self::once("page thumb $place", "kit: a page has no place '$place' for a thumb, not moved");
            return null;
        }
        if ($bar === null || !isset($bar['scroll']))
            return null;
        list($x0, $top) = $page['origins'][$place];
        return self::thumb_geom($x0, $top, $bar['x1'] - $bar['x0'], $bar['bottom'] - $bar['top'], $bar['scroll'][0],
            $bar['scroll'][1]);
    }

    // The background of a screen with no title, of the whole screen: the picture $pic of mel_k_pic() (its role:
    // [pic.role] page_bg of the tokens; '' none: the shade over the fanart of the window, the list of releases) and
    // over it the shade $shade (#AARRGGBB), its own token, not the one under the windows; with the alpha 00 there is
    // no shade, the picture is dark as it is.
    /**
     * @param string $pic
     * @param string $shade
     * @return list<MelGcComp>
     */
    public static function page_back($pic = MEL_K_PIC_PAGE_BG, $shade = MEL_K_C_PAGE_SHADE)
    {
        $full = mel_gc_at(1920, 1080, 0, 0);
        $d = array();
        if ($pic !== '')
        {
            $c = self::pic($pic);
            $d[] = mel_gc_image($full, $c['url']);
        }
        if (substr($shade, 1, 2) !== '00')
            $d[] = mel_gc_rect($full, $shade);
        return $d;
    }

    // The mask $name (k_mask_*) over a picture of the whole screen: the box of such a picture, where it stands is of
    // its row of the table (at) - the kit has no number for it. A row with no at (an unknown name, a picture that is no
    // mask): logged once, no mask - the text is then on the picture as it is.
    /**
     * @param string $name
     * @return list<MelGcComp>
     */
    public static function mask($name)
    {
        $m = self::pic($name);
        if ($m['url'] === '')
            return array();
        if (!isset($m['at']))
        {
            self::miss('place of the mask', $name);
            return array();
        }
        return array(mel_gc_image(mel_gc_at($m['w'], $m['h'], $m['at'][0], $m['at'][1]), $m['url']));
    }

    // The components of the background of a page - of the screen of an error or a wait (mel_ks_screen, kit_scr.php)
    // and of the settings screen (mel_setup_screen, view_setup.php), the $back of page(): of a title $bg, its card/v1
    // ($nl while it loads and when it fails) under the mask k_mask_page (the logo baked into it, its bottom l above the
    // line content, or the head of the page over it, page_head); none ($bg '') the picture $pic (page_back).
    /**
     * @param string $bg
     * @param string|null $nl
     * @param string $pic
     * @return list<MelGcComp>
     */
    public static function page_bg($bg, $nl, $pic = MEL_K_PIC_PAGE_BG)
    {
        $full = mel_gc_at(1920, 1080, 0, 0);
        if ($bg !== '')
        {
            $img = mel_gc_image($full, $bg);
            $img[GComponentDef::specific_def][GCompImageDef::not_loaded_url] = $nl;
            $img[GComponentDef::specific_def][GCompImageDef::load_failed_url] = $nl;
            $d = array_merge(array($img), self::mask('k_mask_page'));
        }
        else
            $d = self::page_back($pic);
        $back = self::box($d, 0, 0, 1920, 1080);
        return $back['defs'];
    }

    // The head of Melange on a wide page with no logo of a title (the screen of an error or a wait, the settings
    // screen): the place brand of page() ({id}_brand), the columns 1-6 l under the line top, its one block the logo by
    // what is painted of it -m- the name and $sub (MEL_K_PX_CAPTION, text 3, cut to what the logo leaves of those
    // columns; '' none) one block on the centre of that drawing (block: the top of the capitals of the name to the
    // baseline of $sub).
    /**
     * @param string $sub
     * @return array{id: string, cols: array{int, int}, line: array{string, string}, blocks: list<MelKitItem>}
     */
    public static function page_head($sub)
    {
        $cols = array(1, 6);
        list(, $w) = self::span('wide', $cols[0], $cols[1]);
        $mark = self::icon(MEL_K_PIC_LOGO, MEL_K_PAGE_LOGO, '');
        $name = array(self::text('Melange', MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1));
        if ($sub !== '')
            $name[] = self::text($sub, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, array('w' => self::room($w, array($mark), 'm')));
        return array('id' => 'brand', 'cols' => $cols, 'line' => array('top', 'l'),
            'blocks' => array(self::row(array($mark, self::block(self::stack($name, 'xs', 'page brand'))), 'm',
                'page logo')));
    }

    // The colour of tone $tone of an icon ($what: for the log): warn, err, ok; '' $none; another: logged once, $none.
    /**
     * @param string $what
     * @param string $tone
     * @param string $none
     * @return string
     */
    public static function tone_color($what, $tone, $none = MEL_K_C_TEXT2)
    {
        $c = array('warn' => MEL_K_C_WARN, 'err' => MEL_K_C_ERR, 'ok' => MEL_K_C_OK);
        $tone = self::state($what, $tone, array_keys($c));
        return $tone !== '' ? $c[$tone] : $none;
    }

    // The frame of the window of dialog, wait_box and pick, what does not depend on its middle; nothing of it has a
    // coordinate (framed sets it). $v: id, icon, tone, title, buttons (see dialog), dim (dim_strong: the shade
    // MEL_K_C_DIM_STRONG, the window of the copies over the own card; no key or '': MEL_K_C_SCRIM; any other value,
    // the string 'none' too: logged once, MEL_K_C_SCRIM); the title in $lines lines at most; $side: the text at the
    // right of the line of the title (the time of a wait; '' none), the title cut MEL_K_GAP_M before it; $fit: the
    // width a line of the middle is to have whole (0: none asked). ->
    //   p     the prefix of the ids;
    //   dim   the colour of the shade;
    //   W     the width of the window: MEL_K_DIALOG_W, wider by its buttons or for $fit up to MEL_K_DIALOG_W_MAX;
    //   in    the line of the text from the pad of the window: the column of the icon and the gap after it (none: 0) -
    //         the title and the blocks of the middle start there whatever the icon;
    //   tw    the width of those blocks, from that line to the right pad;
    //   head  the block {p}_head: the icon and the title, a row by the title (the rhythm goes by it);
    //   side  the block {p}_time of $side (null none), tw wide, $side at its right: on the line of the title as a text
    //         of its row (beside), not in the stack of the window - set with the head, by its move;
    //   rows  the lines of the buttons {p}_b<n>: as many as fit in the window between its pads, the rest on the next
    //         line.
    /**
     * @param array<string, mixed> $v
     * @param int $lines
     * @param string $side
     * @param int $fit
     * @return array{p: string, dim: string, W: int, in: int, tw: int, head: MelKitItem, side: MelKitItem|null, rows: list<MelKitItem>}
     */
    private static function frame($v, $lines = 2, $side = '', $fit = 0)
    {
        $p = isset($v['id']) ? (string) $v['id'] : 'dlg';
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
        $icon = isset($v['icon']) ? (string) $v['icon'] : '';
        $in = $icon !== '' ? MEL_K_ICON_DIALOG + MEL_K_ICON_GAP_DIALOG : 0;
        if ($fit > 0)
            $need = max($need, $fit + $in);
        $W = max(MEL_K_DIALOG_W, min(MEL_K_DIALOG_W_MAX, $need + 2 * MEL_K_DIALOG_PAD));
        $room = $W - 2 * MEL_K_DIALOG_PAD;
        // The title and the blocks start on one line whatever the icon: after its column, not after its strokes.
        $ic = $icon !== '' ? self::icon_slot($icon, MEL_K_ICON_DIALOG, self::tone_color('dialog tone',
            isset($v['tone']) ? (string) $v['tone'] : '')) : null;
        $tw = $room - $in;
        $time = $side !== '' ? self::text($side, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, array('w' => $tw)) : null;
        $t = self::text(isset($v['title']) ? (string) $v['title'] : '', MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1,
            array('w' => self::rest($tw, $time), 'lines' => $lines,
                'ls' => MEL_K_STEP_DIALOG_TITLE - MEL_K_PX_STATUS_TITLE));
        // The time: on the line of the title as a text of its row is, at the right of a row of its own as wide as the
        // blocks of the middle - the block of the title keeps its edges (the gap under the head is from the title).
        if ($time !== null)
            $time = self::group("{$p}_time", self::row(array(self::spring(), self::beside($time, $t,
                'dialog head side')), 0, 'dialog time', array('w' => $tw)));
        // The row leaves the title where it is (the first text), the icon on its line; the rhythm goes by the title.
        $head = $ic !== null ? self::row(array($ic, $t), MEL_K_ICON_GAP_DIALOG, 'dialog head',
            array('by_text' => true)) : $t;
        $rows = array(array());
        $at = 0;
        foreach ($items as $it)
        {
            $w = $it['x1'] - $it['x0'];
            $j = count($rows) - 1;
            if ($rows[$j] && $at + $w > $room)
            {
                $rows[++$j] = array();
                $at = 0;
            }
            $rows[$j][] = $it;
            $at += $w + MEL_K_DIALOG_BTN_GAP;
        }
        $lined = array();
        foreach ($items ? $rows : array() as $j => $r)
            $lined[] = self::row($r, MEL_K_DIALOG_BTN_GAP, $j ? 'dialog buttons ' . ($j + 1) : 'dialog buttons');
        $dim = self::state('dialog dim', isset($v['dim']) ? (string) $v['dim'] : '', array('dim_strong'));
        return array('p' => $p, 'dim' => $dim === 'dim_strong' ? MEL_K_C_DIM_STRONG : MEL_K_C_SCRIM,
            'W' => $W, 'in' => $in, 'tw' => $tw, 'head' => self::group("{$p}_head", $head),
            'side' => $time, 'rows' => $lined);
    }

    // The room of the left text of a line $w wide whose right text is $rt (null: none): MEL_K_GAP_M before it.
    /**
     * @param int $w
     * @param MelKitItem|null $rt
     * @return int
     */
    private static function rest($w, $rt)
    {
        return $rt === null ? $w : max(0, self::room($w, array($rt), 'm'));
    }

    // Two texts of one line $w wide at its ends, $px: $l from the left in $cl, $r to the right in $cr; $r whole (wider
    // than the line: cut with «…»), $l cut MEL_K_GAP_M before it (rest), not there when $r leaves it no room for «…»;
    // '' no text ($r alone ends at the right all the same), both '' an empty line of its height. A row $name as wide as
    // the line, a spring between the two; its top and bottom those of the text.
    /**
     * @param string $l
     * @param string $r
     * @param int $px
     * @param string $cl
     * @param string $cr
     * @param int $w
     * @param string $name
     * @return MelKitItem
     */
    private static function ends($l, $r, $px, $cl, $cr, $w, $name)
    {
        $rt = $r !== '' ? self::text($r, $px, $cr, array('w' => $w)) : null;
        $left = self::rest($w, $rt);
        $items = array();
        $lt = $rt === null || ($l !== '' && $left) ? self::text($l, $px, $cl, array('w' => $left)) : null;
        // Room for less than «…»: the cut text would be wider than its room and push $r past the end.
        if ($lt !== null && ($rt === null || $lt['x1'] - $lt['x0'] <= $left))
            $items[] = $lt;
        $items[] = self::spring();
        if ($rt !== null)
            $items[] = $rt;
        return self::row($items, 'm', $name, array('by_text' => true, 'w' => $w));
    }

    // The root of a window: the frame $f (frame) and the blocks of its middle $blocks, none with a coordinate, to the
    // coordinates of the screen - the only place of a window that sets one. The window is $f['W'] wide and as high as
    // what is in it, centred on the screen, {p}_win over the shade {p}_dim; in it two lines, of the tokens: the pad
    // MEL_K_DIALOG_PAD from its edges - the head and the lines of the buttons from it - and the line of the text
    // $f['in'] after the pad, the blocks of the middle from it; every block ends at the right pad (a group: its panel
    // that wide, stack fill - its geometry is of no text, focus or tick); a list (pick) from MEL_K_DIALOG_INSET to as
    // far from the right edge, the plate of its focus there. From the top down by stack: -l- the head,
    // the middle ($gaps: the gap before each of its blocks), -l- the lines of the buttons (-s- between two), -l- the
    // bottom; the l before the buttons and the l of the bottom are steps of under: m under a block that ends with a
    // text. The side of the head (see frame) moves as the head does, after the rest; the plate dialog and its outline
    // dialog_line under them.
    /**
     * @param array{p: string, dim: string, W: int, in: int, tw: int, head: MelKitItem, side: MelKitItem|null, rows: list<MelKitItem>} $f
     * @param list<MelKitItem> $blocks
     * @param list<int|string> $gaps
     * @return MelKitItem
     */
    private static function framed($f, $blocks, $gaps)
    {
        $p = $f['p'];
        $W = $f['W'];
        $x0 = MEL_K_DIALOG_PAD;
        $x1 = $W - MEL_K_DIALOG_PAD;
        $tx = $x0 + $f['in'];
        foreach ($blocks as $i => $b)
        {
            // A list (pick): on the line of the plate of its focus; its texts start at the line of the text all the same.
            $e = $b['kind'] === 'list' ? array(MEL_K_DIALOG_INSET, $W - MEL_K_DIALOG_INSET) : array($tx, $x1);
            $blocks[$i] = self::across($b, 'fill', $e[0], $e[1]);
        }
        array_unshift($blocks, self::across($f['head'], 'fill', $x0, $x1));
        foreach ($f['rows'] as $j => $r)
        {
            $gaps[] = self::under($blocks[count($blocks) - 1], $j ? 's' : 'l');
            $blocks[] = self::across($r, 'left', $x0, $x1);
        }
        $top = MEL_K_GAP_L;
        $body = self::stack_at($blocks, $gaps, $top, 'dialog');
        $side = $f['side'] !== null ? self::across($f['side'], 'fill', $tx, $x1, $top - $f['head']['top']) : null;
        $h = $body['bottom'] + self::gap(self::under($body, 'l'), 0, 'stack', 'dialog');
        $bg = self::plate('dialog', $W, $h);
        $line = self::plate('dialog_line', $W, $h);
        $at = array(intval((1920 - $W) / 2), (int) round(540 - $h / 2));
        $win = mel_gc_panel("{$p}_win", mel_gc_at($W, $h, $at[0], $at[1]),
            array_merge($bg['defs'], $line['defs'], $body['defs'], $side !== null ? $side['defs'] : array()));
        // In a test the entry of the window: kind window, name $p, its one element what is in it (the stack dialog),
        // x0, x1 the pads and text the line of the text in the window, w, h and at, where it stands on the screen -
        // check_align holds its blocks to these lines and the window to the centre of the screen.
        if (self::$trace !== null)
            self::trace('window', array($body), array(), $p, array('x0' => $x0, 'x1' => $x1, 'text' => $tx, 'w' => $W,
                'h' => $h, 'at' => $at));
        $out = self::box(array(mel_gc_rect(mel_gc_at(1920, 1080, 0, 0), $f['dim'], "{$p}_dim"), $win), 0, 0, 1920,
            1080);
        $out['kind'] = 'dialog';
        return $out;
    }
}
