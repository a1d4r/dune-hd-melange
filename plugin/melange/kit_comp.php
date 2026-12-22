<?php
// The components of the UI kit over its layout core (kit_layout.php, MelKitLayout): the plate and what stands on
// one (button, chip, badges, key, hint, tabs, bar), and the blocks of a screen made of ready data (facts, sources).
// A component calls the core and other components only, never a builder of a screen (kit.php). Required by kit.php;
// the callers name every method as MelKit::. PHP 5.3.6, firmware API only.
// Types in the PHPDoc (MelKitItem): phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/kit_layout.php';

class MelKitComp extends MelKitLayout
{
    // The names of the cast of the block C1 at most (facts; round c6, taken by the owner 03.12.2026).
    const CAST_MAX = 3;
    // The alpha of the glyphs of the line of a copy on the disk (copy_line; Q1 of round c6: white 200 on card_surface).
    const COPY_ALPHA = 200;
    // How much lower than its line the texts of the line of a copy on the disk stand (copy_line; the owner 04.12.2026:
    // one line of the letters of the texts and the glyphs - the bottom of their letters on row 29 of their plate, as
    // the capitals of the glyphs, kit_png/badges.py; their line 26; the disk and the glyphs stay where they are).
    const COPY_TEXT_DY = 3;

    // --- Components on a plate.

    // A plate (ring) of mel_k_corner() $key, $w x $h with its top left at
    // ($x, $y): its 4 corners r x r and rects of its colour between them, butt
    // to butt (a ring: only its band). Smaller than 2r: 2r. A circle (o of
    // the table): its one picture, always 2r x 2r (larger: logged once). A
    // plate of one height (el, er of the table: its ends r x h): the left end,
    // a rect of its colour, the right end, butt to butt, always that h
    // (another: logged once). Its edges: the box.
    /**
     * @param string $key
     * @param int $x
     * @param int $y
     * @param int $w
     * @param int $h
     * @return MelKitItem
     */
    public static function plate_at($key, $x, $y, $w, $h)
    {
        $c = self::corner($key);
        $r = $c['r'];
        $t = $c['ring'];
        if ($c['o'] !== '')
        {
            $d = 2 * $r;
            if ($w > $d || $h > $d)
                self::once("circle $key", "kit: plate '$key' is a circle $d x $d, not {$w} x $h");
            $p = self::pic($c['o']);
            $out = self::box($p['url'] !== '' ? array(mel_gc_image(mel_gc_at($d, $d, $x, $y), $p['url'])) : array(),
                $x, $y, $d, $d);
            $out['kind'] = 'plate';
            return $out;
        }
        if ($c['el'] !== '')
        {
            $l = self::pic($c['el']);
            $e = self::pic($c['er']);
            if ($h !== $l['h'])
                self::once("ends $key", "kit: plate '$key' is {$l['h']} high, not $h");
            $h = $l['h'];
            $w = max($w, 2 * $r);
            $defs = $w > 2 * $r ? array(mel_gc_rect(mel_gc_at($w - 2 * $r, $h, $x + $r, $y), $c['color'])) : array();
            foreach (array(array($l, $x), array($e, $x + $w - $r)) as $q)
            {
                if ($q[0]['url'] !== '')
                    $defs[] = mel_gc_image(mel_gc_at($r, $h, $q[1], $y), $q[0]['url']);
            }
            $out = self::box($defs, $x, $y, $w, $h);
            $out['kind'] = 'plate';
            return $out;
        }
        $w = max($w, 2 * $r);
        $h = max($h, 2 * $r);
        $iw = $w - 2 * $r;
        $ih = $h - 2 * $r;
        // x, y, w, h: of a ring the 4 sides of its band, of a fill the middle
        // column and the two sides between the corners.
        if ($t > 0)
            $rects = array(array($x + $r, $y, $iw, $t), array($x + $r, $y + $h - $t, $iw, $t),
                array($x, $y + $r, $t, $ih), array($x + $w - $t, $y + $r, $t, $ih));
        else
            $rects = array(array($x + $r, $y, $iw, $h), array($x, $y + $r, $r, $ih), array($x + $w - $r, $y + $r, $r, $ih));
        $defs = array();
        foreach ($rects as $q)
        {
            if ($q[2] > 0 && $q[3] > 0)
                $defs[] = mel_gc_rect(mel_gc_at($q[2], $q[3], $q[0], $q[1]), $c['color']);
        }
        if ($r > 0)
        {
            $at = array('tl' => array($x, $y), 'tr' => array($x + $w - $r, $y), 'bl' => array($x, $y + $h - $r),
                'br' => array($x + $w - $r, $y + $h - $r));
            foreach ($at as $k => $q)
            {
                $p = self::pic($c[$k]);
                if ($p['url'] !== '')
                    $defs[] = mel_gc_image(mel_gc_at($r, $r, $q[0], $q[1]), $p['url']);
            }
        }
        $out = self::box($defs, $x, $y, $w, $h);
        $out['kind'] = 'plate';
        return $out;
    }

    // The plate of plate_at() with its top left at (0, 0).
    /**
     * @param string $key
     * @param int $w
     * @param int $h
     * @return MelKitItem
     */
    public static function plate($key, $w, $h)
    {
        return self::plate_at($key, 0, 0, $w, $h);
    }

    // $content on $plate: the edges of the plate, the line of the content
    // (mid, caps).
    /**
     * @param string $kind
     * @param MelKitItem $plate
     * @param MelKitItem $content
     * @return MelKitItem
     */
    private static function on($kind, $plate, $content)
    {
        $out = self::join($kind, array($plate, $content));
        $out['mid'] = $content['mid'];
        $out['caps'] = $content['caps'];
        return $out;
    }

    // $state of a component with states ('' and those of $known): as is, else
    // logged once and ''.
    /**
     * @param string $kind
     * @param string $state
     * @param list<string> $known
     * @return string
     */
    protected static function state($kind, $state, $known)
    {
        if ($state === '' || in_array($state, $known, true))
            return $state;
        self::once("$kind state $state", "kit: $kind: no state '$state', none");
        return '';
    }

    // A pill button MEL_K_BTN_H high: the icon $icon (k_icon_*,
    // MEL_K_ICON_BUTTON; '' none) -MEL_K_ICON_GAP_BUTTON- the label
    // (MEL_K_PX_ROW) between the pads MEL_K_BTN_PAD, the pad and the gap
    // from the strokes of the icon (a button is as wide as what is seen
    // in it); the left of the plate at
    // $x, its centre and the line of the label at $y. $state: '' on the surface (btn),
    // focus white on the accent (btn_on), off (disabled) text 3 on the
    // surface, line text 1 in an outline MEL_K_BTN_LINE (btn_line: an outline
    // button, a chip of a filter); one geometry for all four, so a screen changes the state by
    // the children of a panel of the same id (group). $o['size']: 'sm' - the
    // small button, MEL_K_BTN_SM_H high, the label MEL_K_PX_BTN_SM between
    // the pads MEL_K_BTN_SM_PAD (in a row of buttons it stands on their middle
    // by its line, as every plate); another size: logged, the button. $o['card']: a button of
    // the own card, its surface card_surface (btn_card, opaque over the
    // fanart); the buttons of a window stay on theirs. No label (''), $o['card']: a
    // square MEL_K_BTN_H, the icon in its centre (the heart). $o['w']: its least
    // width, the content centred in it (a button whose label changes keeps
    // its width). $o['fit']: the other labels it may show in its place; its
    // least width that of button_w() of them and $label, so the label changes
    // in place («В избранное» / «В избранном») and nothing beside it moves.
    // The label is never cut: wider than $o['w'], logged and set
    // whole. label_base: the baseline of its label. No label, an icon, not on
    // the card: the round button, 2 * MEL_K_R_BTN_ROUND (MEL_K_BTN_H) across on the circle
    // btn_round (focus btn_round_on), the icon in its middle (a magnifier,
    // say); $o['w'] not minded.
    /**
     * @param string $label
     * @param string $icon
     * @param string $state
     * @param int $x
     * @param int|float $y
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function button_at($label, $icon, $state = '', $x = 0, $y = 0, $o = array())
    {
        // Rounded once here: text and row would each round a half pixel again.
        $y = (int) round($y);
        $state = self::state('button', $state, array('focus', 'off', 'line'));
        $size = isset($o['size']) ? (string) $o['size'] : '';
        if ($size !== '' && $size !== 'sm')
            self::once("button size $size", "kit: button: no size '$size', the button");
        $sm = $size === 'sm';
        // No label: the round button, no outline, no small size (logged, the round button); on the card the square.
        $round = $label === '' && $icon !== '' && empty($o['card']);
        if ($round && ($sm || $state === 'line'))
            self::once("button round $size$state", "kit: button: no round button '$size$state', the round button");
        $h = $round ? 2 * MEL_K_R_BTN_ROUND : ($sm ? MEL_K_BTN_SM_H : MEL_K_BTN_H);
        $pad = $sm ? MEL_K_BTN_SM_PAD : MEL_K_BTN_PAD;
        $fg = $state === 'off' ? MEL_K_C_TEXT3 : ($state === 'focus' ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1);
        $c = $label !== '' ? self::text_at($label, $sm ? MEL_K_PX_BTN_SM : MEL_K_PX_ROW, $fg, 0, $y) : null;
        if ($icon !== '')
            $c = self::row_at(array_merge(array(self::icon($icon, MEL_K_ICON_BUTTON, $fg)), $c !== null ? array($c) : array()),
                MEL_K_ICON_GAP_BUTTON, 0, $y, 'button');
        $cw = $c !== null ? $c['x1'] - $c['x0'] : 0;
        $w = $label !== '' ? $cw + 2 * $pad : $h;
        $min = isset($o['w']) && !$round ? (int) $o['w'] : 0;
        if (isset($o['fit']))
        {
            $labels = array($label);
            foreach ((array) $o['fit'] as $l)
                $labels[] = (string) $l;
            $min = max($min, self::button_w($labels, $icon));
        }
        if ($min && $w > $min)
            mel_log("kit: button '$label' is $w px wide, more than $min");
        $w = max($w, $min);
        $key = $round ? ($state === 'focus' ? 'btn_round_on' : 'btn_round') : ($state === 'focus' ? 'btn_on'
            : ($state === 'line' ? 'btn_line' : (empty($o['card']) ? 'btn' : 'btn_card')));
        $p = self::plate_at($key, $x, $y - intval($h / 2), $w, $h);
        if ($c === null)
        {
            // Nothing on it: the plate, its line its centre.
            $p['kind'] = 'button';
            $p['mid'] = $y;
            $p['caps'] = false;
            return $p;
        }
        $c = self::move($c, $x + intval(($w - $cw) / 2) - $c['x0'], 0);
        $out = self::on('button', $p, $c);
        // Not base: a row sets a button by its line, as every plate.
        if (isset($c['base']))
            $out['label_base'] = $c['base'];
        return $out;
    }

    // The button of button_at() where nothing has set it yet: the left of
    // its plate at 0, its centre and the line of its label at 0.
    /**
     * @param string $label
     * @param string $icon
     * @param string $state
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function button($label, $icon, $state = '', $o = array())
    {
        return self::button_at($label, $icon, $state, 0, 0, $o);
    }

    // The least width of a button of button_at() with the icon $icon that
    // holds each of $labels: its plate as wide as the widest of them, with no
    // component built ('': the square MEL_K_BTN_H).
    /**
     * @param list<string> $labels
     * @param string $icon
     * @return int
     */
    public static function button_w($labels, $icon)
    {
        $iw = $icon !== '' ? self::icon_w($icon, MEL_K_ICON_BUTTON) + MEL_K_ICON_GAP_BUTTON : 0;
        $w = 0;
        foreach ($labels as $l)
            $w = max($w, (string) $l === '' ? MEL_K_BTN_H
                : self::w(mel_clean(self::utf8((string) $l)), MEL_K_PX_ROW) + $iw + 2 * MEL_K_BTN_PAD);
        return $w;
    }

    // A square button MEL_K_BTN_H x MEL_K_BTN_H of the card (button with no
    // label, card_surface), the icon $icon (MEL_K_ICON_BUTTON, text 1) in its
    // centre, that on focus ($state 'focus') grows into the button of $label
    // with that icon, white on the accent - the heart of the card, «♡ В
    // избранное». One group $id as wide as the widest of the square, $label
    // and $fit (button_w), the left of the square at the left of the group: on a step of the focus and when
    // the label changes («В избранное» / «В избранном», k_icon_heart /
    // k_icon_heart-filled) only its children change - neither the group nor
    // what stands beside it moves. Its line: the centre of the plate, as of
    // a button (a row of buttons sets it so); the left of the plate at 0.
    /**
     * @param string $id
     * @param string $icon
     * @param string $label
     * @param string $state
     * @param list<string> $fit
     * @return MelKitItem
     */
    public static function icon_button($id, $icon, $label, $state = '', $fit = array())
    {
        $state = self::state('icon_button', $state, array('focus'));
        $focus = $state === 'focus';
        $it = self::button($focus ? $label : '', $icon, $state, $focus ? array('fit' => $fit, 'card' => true)
            : array('card' => true));
        return self::group($id, $it, array('w' => self::button_w(array_merge(array('', $label), $fit), $icon)));
    }

    // The head of a row of a page, $w wide (the span of its place, MelKit::span): the title (MEL_K_PX_ROW_TITLE,
    // text 1) at its left, «· $rest» after it a space apart (the same size, text 2: " · Дюна · 8 фильмов" as
    // the head of a row of the card; '' none), and the hint «$hint ⌄» at its right edge - MEL_K_PX_ROW_HINT text 2 -xs-
    // k_icon_chevron-down (MEL_K_ICON_ROW_HINT, text 2), its strokes at the right - on the baseline of the title. The
    // title is cut («…») to what the hint leaves of $w past l, the rest to what the title leaves; less than «…» left:
    // none of it (with a hint, the title neither); no hint (''): the title alone, the head that wide all the same; no
    // title (''): the hint alone at the right, no label of no text (the own card of a movie with no rows). A hint
    // wider than its place, $w - l - xs - the chevron: logged, cut («…») to it, no title - the head never past $w.
    /**
     * @param string $title
     * @param string $hint
     * @param int $w
     * @param string $rest
     * @return MelKitItem
     */
    public static function row_head($title, $hint, $w, $rest = '')
    {
        $w = max(0, (int) $w);
        $tail = array();
        $room = $w;
        if ($hint !== '')
        {
            $ch = self::icon('k_icon_chevron-down', MEL_K_ICON_ROW_HINT, MEL_K_C_TEXT2);
            $t = self::text($hint, MEL_K_PX_ROW_HINT, MEL_K_C_TEXT2);
            // What the tail -xs- and the gap l before it leave of $w to the title.
            $room = self::room($w, array($t, $ch), array('xs', 'l'));
            if ($room < 0)
            {
                $tw = $t['x1'] - $t['x0'];
                $max = max(0, $room + $tw);
                mel_log("kit: row_head: the hint '$hint' is $tw px wide, more than $max; cut, no title");
                $t = self::text($hint, MEL_K_PX_ROW_HINT, MEL_K_C_TEXT2, array('w' => $max));
                $room = 0;
            }
            $tail = array($t, $ch);
        }
        $ell = self::w("\xE2\x80\xA6", MEL_K_PX_ROW_TITLE);
        $head = array();
        $gaps = array();
        if ($title !== '' && ($room >= $ell || $hint === ''))
        {
            $t = self::text($title, MEL_K_PX_ROW_TITLE, MEL_K_C_TEXT1, array('w' => max(0, $room)));
            $head[] = $t;
            $sp = self::w(' ', MEL_K_PX_ROW_TITLE);
            $left = self::room($room, array($t), $sp);
            if ($rest !== '' && $left >= $ell)
            {
                $head[] = self::text("\xC2\xB7 $rest", MEL_K_PX_ROW_TITLE, MEL_K_C_TEXT2, array('w' => $left));
                $gaps[] = $sp;
            }
        }
        if ($head && $tail)
            $gaps[] = 'l';
        if ($tail)
            $gaps[] = 'xs';
        $row = self::row(array_merge($head, array(self::spring()), $tail), $gaps ? $gaps : 'xs', 'row_head',
            array('w' => $w));
        // Its bottom is that of its descenders, not its baseline: the posters of the row go by it (c6).
        unset($row['last']);
        return $row;
    }

    // A chip MEL_K_CHIP_H high: $text (MEL_K_PX_CAPTION) in the colour of
    // $kind, ok («main») or warn («needs a key»), on its tint (chip_ok,
    // chip_warn), pads MEL_K_CHIP_PAD; the left at $x, the plate and the
    // line of the text centred at $y. Another $kind: the text in text 2 with no plate
    // (its edges kept), logged once.
    /**
     * @param string $text
     * @param string $kind
     * @param int $x
     * @param int|float $y
     * @return MelKitItem
     */
    public static function chip($text, $kind, $x = 0, $y = 0)
    {
        $y = (int) round($y);
        $known = $kind === 'ok' || $kind === 'warn';
        if (!$known)
            self::once("chip $kind", "kit: chip: no kind '$kind', the text without a plate");
        $fg = $kind === 'warn' ? MEL_K_C_WARN : ($kind === 'ok' ? MEL_K_C_OK : MEL_K_C_TEXT2);
        $t = self::text_at($text, MEL_K_PX_CAPTION, $fg, $x + MEL_K_CHIP_PAD, $y);
        $top = $y - intval(MEL_K_CHIP_H / 2);
        $w = $t['x1'] - $t['x0'] + 2 * MEL_K_CHIP_PAD;
        $p = $known ? self::plate_at("chip_$kind", $x, $top, $w, MEL_K_CHIP_H) : self::box(array(), $x, $top, $w, MEL_K_CHIP_H);
        return self::on('chip', $p, $t);
    }

    // The width of the chip of a recent query $text: the pads, the history icon, its gap and the text (cleaned,
    // MEL_K_PX_SECONDARY), as recent_chip and recent_fit count it.
    /**
     * @param string $text
     * @return int
     */
    private static function recent_chip_w($text)
    {
        return 2 * MEL_K_SRCH_RECENT_PAD + MEL_K_ICON_HISTORY + MEL_K_SRCH_RECENT_ICON_GAP +
            self::w(mel_clean(self::utf8((string) $text)), MEL_K_PX_SECONDARY);
    }

    // The places of the chips of the texts $texts in the row of recent queries (recent_row, recent_place): at most $n
    // of them and not wider than $max_w, the gap MEL_K_SRCH_RECENT_GAP between neighbors; a text that does not fit is
    // left out whole (no cut) and the next ones are tried. -> list of array(index of the text in $texts, x in the row,
    // width in px).
    /**
     * @param list<string> $texts
     * @param int $max_w
     * @param int $n
     * @return list<array{int, int, int}>
     */
    public static function recent_fit($texts, $max_w, $n = 3)
    {
        $widths = array();
        foreach ($texts as $t)
            $widths[] = self::recent_chip_w($t);
        return self::recent_place($widths, $max_w, $n);
    }

    // The places of the items of the widths $widths in a row (recent_row, recent_fit): at most $n, the gap
    // MEL_K_SRCH_RECENT_GAP between neighbors, not wider than $max_w; an item that does not fit is left out whole and
    // the next ones are tried. -> list of array(index in $widths, x in the row, width).
    /**
     * @param list<int> $widths
     * @param int $max_w
     * @param int $n
     * @return list<array{int, int, int}>
     */
    private static function recent_place($widths, $max_w, $n)
    {
        $max_w = max(0, (int) $max_w);
        $n = max(0, (int) $n);
        $fit = array();
        $used = 0;
        foreach ($widths as $i => $w)
        {
            if (count($fit) >= $n)
                break;
            $gap = $fit ? MEL_K_SRCH_RECENT_GAP : 0;
            if ($used + $gap + $w > $max_w)
                continue;
            $fit[] = array($i, $used + $gap, $w);
            $used += $gap + $w;
        }
        return $fit;
    }

    // The chip of a recent query of the search screen (view_search.php, spec/search-screen.md section 6): a pill
    // MEL_K_SRCH_RECENT_H high, plate srch_recent (radius MEL_K_R_SRCH_RECENT, card_surface), the history icon
    // (k_icon_history, MEL_K_ICON_HISTORY) in the left pad MEL_K_SRCH_RECENT_PAD, then MEL_K_SRCH_RECENT_ICON_GAP
    // and the query text (MEL_K_PX_SECONDARY, text 1) as given, its width by the text (MelKit::w). The component
    // with the id $id (the text) is focusable, its sel_margins make the focus frame the whole pill. -> the chip
    // (kind chip) at 0, its line and plate centre MEL_K_SRCH_RECENT_H / 2.
    /**
     * @param string $text
     * @param string $id
     * @return MelKitItem
     */
    public static function recent_chip($text, $id)
    {
        $id = (string) $id;
        $raw = (string) $text;
        $text = mel_clean(self::utf8($raw));
        $h = MEL_K_SRCH_RECENT_H;
        $pad = MEL_K_SRCH_RECENT_PAD;
        $icon = MEL_K_ICON_HISTORY;
        $px = MEL_K_PX_SECONDARY;
        $w = self::recent_chip_w($raw);
        $c = self::row(array(
            self::icon_slot('k_icon_history', $icon, MEL_K_C_TEXT2),
            self::text($text, $px, MEL_K_C_TEXT1, array('id' => $id))), MEL_K_SRCH_RECENT_ICON_GAP, 'recent_chip');
        $c = self::move($c, $pad - $c['x0'], $h / 2);
        $out = self::on('chip', self::plate('srch_recent', $w, $h), $c);
        // The label of $id is as wide as the rest of the pill (left margin its own x), so the focus frame with the
        // top and bottom margins is the pill box.
        foreach ($out['defs'] as $i => $d)
        {
            if (!isset($d[GComponentDef::id]) || $d[GComponentDef::id] !== $id)
                continue;
            $g = $d[GComponentDef::geom_def];
            $a = isset($g['align_def']) ? $g['align_def'] : array();
            $x = isset($a['x']) ? (int) $a['x'] : 0;
            $y = isset($a['y']) ? (int) $a['y'] : 0;
            $gh = (int) $g['h'];
            $g['w'] = max(0, $w - $x);
            $out['defs'][$i][GComponentDef::geom_def] = $g;
            $out['defs'][$i][GComponentDef::focusable_def] = array(
                GCompFocusableDef::sel_margins => array(
                    PluginMargins::left => max(0, $x), PluginMargins::top => max(0, $y),
                    PluginMargins::right => 0, PluginMargins::bottom => max(0, $h - $y - $gh)),
                GCompFocusableDef::background_url => null);
        }
        return $out;
    }

    // The row of the recent-query chips $chips (recent_chip), at most $n of them and not wider than $max_w, the gap
    // MEL_K_SRCH_RECENT_GAP between neighbors; a chip that does not fit is left out whole (no cut of its text) and
    // the next ones are tried; the chips keep their ids. $name: of the row in the trace -> the row (kind row).
    /**
     * @param list<MelKitItem> $chips
     * @param int $max_w
     * @param int $n
     * @param string $name
     * @return MelKitItem
     */
    public static function recent_row($chips, $max_w, $n = 3, $name = 'srch_recent')
    {
        $widths = array();
        foreach ($chips as $it)
            $widths[] = $it['x1'] - $it['x0'];
        $fit = array();
        foreach (self::recent_place($widths, $max_w, $n) as $p)
            $fit[] = $chips[$p[0]];
        return self::row($fit, MEL_K_SRCH_RECENT_GAP, $name);
    }

    // The tile of the wall of «Коллекция» (view_coll.php): the poster $d['url'] MEL_K_WALL_POSTER_W x _H and on it the
    // stickers of a poster of the catalog, drawn: top left, on a plate MEL_K_C_BADGE MEL_K_WALL_BADGE_H high
    // MEL_K_WALL_BADGE_INSET in, the rating $d['rate'] ('' none) - of a franchise the icon layers and its parts
    // $d['parts'] (0: none) in its place; top right the badge "on the disk" of $d['disk'] (the wall of «Что посмотреть»:
    // the picture rate_disk of the rows of the catalog, as mel_catv_disk_stickers, MEL_K_WALL_BADGE_INSET in); bottom
    // left the episode $d['ep'] ("S1 E3", '' none) on a plate over the bar, bottom right the tick of $d['watched'] (the
    // picture of the shell with no plate, as mel_pg_stickers: MEL_PG_TICK_W x _H, MEL_PG_TICK_IN in, MEL_PG_TICK_OVER over
    // the bar or the bottom edge; owner 13.12.2026) and the clock of $d['soon'] (the next episode not out yet, as
    // mel_pg_stickers) on a square plate; the bar of the share watched $d['share'] (0..1; below 0 none)
    // MEL_K_WALL_BAR_H high along the bottom; $d['off'] ('' none: a tile not available, «Нет на диске» say) - the poster
    // dimmed under the stickers (MEL_K_C_DIM_STRONG) and that text on a plate of a sticker in its middle, cut to it. Under the
    // poster -s- the title (MEL_K_PX_CAPTION, wrapped in 2 lines of the step MEL_K_STEP_PANEL_NOTE, the second cut with "…",
    // to the width of the poster, a word wider than it cut with "…" on its line, not by characters; text 2, $on text 1; owner 14.12.2026, design-coll-tile-caption.md of the kitchen: a row
    // of the wall, MEL_K_WALL_STEP, has room for 2 lines whatever the title), $on (or $d['facts_all'], any tile: a line
    // under each title) -xs- the facts under its last line
    // $d['facts'] (text 3, cut to the poster and a gap each side). Its top left at 0, 0: a row of the screen sets it, a
    // key changes it by the children of its group.
    /**
     * @param MelKitPoster $d
     * @param bool $on
     * @return MelKitItem
     */
    public static function poster($d, $on)
    {
        $W = MEL_K_WALL_POSTER_W;
        $H = MEL_K_WALL_POSTER_H;
        $in = MEL_K_WALL_BADGE_INSET;
        $bh = MEL_K_WALL_BADGE_H;
        $px = MEL_K_PX_CAPTION;
        $img = self::image($d['url'], $W, $H, array('poster' => true));
        $defs = $img['defs'];
        // The shade under the stickers: the rating stays as bright as on the other tiles.
        if ($d['off'] !== '')
            $defs[] = mel_gc_rect(mel_gc_at($W, $H, 0, 0), MEL_K_C_DIM_STRONG);
        $tag = array();
        if ($d['parts'] > 0)
            $tag = array(self::icon('k_icon_layers', MEL_K_WALL_BADGE_ICON, MEL_K_C_TEXT1),
                self::text((string) $d['parts'], $px, MEL_K_C_TEXT1));
        elseif ($d['rate'] !== '')
            $tag = array(self::text($d['rate'], $px, MEL_K_C_TEXT1));
        if ($tag)
            $defs = array_merge($defs, self::sticker(self::row_at($tag, 'xs', $in + MEL_K_WALL_BADGE_PAD, $in + $bh / 2), $in));
        if (!empty($d['disk']))
        {
            $p = self::pic('rate_disk');
            $defs[] = mel_gc_image(mel_gc_at($p['w'], $p['h'], $W - $in - $p['w'], $in), $p['url']);
        }
        if ($d['off'] !== '')
        {
            $s = self::cut($d['off'], $px, MEL_K_FACE_REGULAR, $W - 2 * MEL_K_WALL_BADGE_PAD);
            $x = intval(($W - self::w($s, $px)) / 2) - MEL_K_WALL_BADGE_PAD;
            $defs = array_merge($defs, self::sticker(self::text_at($s, $px, MEL_K_C_TEXT1, $x + MEL_K_WALL_BADGE_PAD,
                $H / 2), ($H - $bh) / 2, $x));
        }
        $defs = array_merge($defs, self::poster_marks($d, $W, $H));
        $blocks = array(self::box($defs, 0, 0, $W, $H), self::text($d['title'], $px, $on ? MEL_K_C_TEXT1 : MEL_K_C_TEXT2,
            array('w' => $W, 'lines' => 2, 'ls' => MEL_K_STEP_PANEL_NOTE - $px, 'whole' => true)));
        if (($on || !empty($d['facts_all'])) && $d['facts'] !== '')
            $blocks[] = self::text($d['facts'], $px, MEL_K_C_TEXT3, array('w' => $W + 2 * MEL_K_WALL_GAP));
        return self::stack($blocks, array('s', 'xs'), 'wall tile');
    }

    // The marks of the history at the bottom of a poster $W x $H (poster, poster_cell), $d of mel_pg_marks, in one size
    // whatever the poster -> the components.
    /**
     * @param MelPgMarks $d
     * @param int $W
     * @param int $H
     * @return list<MelGcComp>
     */
    private static function poster_marks($d, $W, $H)
    {
        $bh = MEL_K_WALL_BADGE_H;
        $bottom = $d['share'] >= 0 ? $H - MEL_K_WALL_BAR_H : $H;
        $defs = array();
        if ($d['watched'])
            $defs[] = mel_gc_image(mel_gc_at(MEL_PG_TICK_W, MEL_PG_TICK_H, $W - MEL_PG_TICK_IN - MEL_PG_TICK_W,
                $bottom - MEL_PG_TICK_OVER - MEL_PG_TICK_H), mel_pg_tick_url());
        if ($d['ep'] !== '')
            $defs = array_merge($defs, self::sticker(self::text_at($d['ep'], MEL_K_PX_CAPTION, MEL_K_C_TEXT1,
                MEL_K_WALL_BADGE_PAD, $bottom - $bh / 2), $bottom - $bh, 0));
        if ($d['soon'])
            $defs = array_merge($defs, self::badge_square('k_icon_clock', $W - $bh, $bottom - $bh));
        if ($d['share'] >= 0)
        {
            $x1 = (int) round($W * min(1, $d['share']));
            $defs[] = mel_gc_rect(mel_gc_at($x1, MEL_K_WALL_BAR_H, 0, $bottom), MEL_K_C_BAR_DONE);
            $defs[] = mel_gc_rect(mel_gc_at($W - $x1, MEL_K_WALL_BAR_H, $x1, $bottom), MEL_K_C_BAR_REST);
        }
        return $defs;
    }

    // The square plate MEL_K_C_BADGE MEL_K_WALL_BADGE_H wide of a poster (poster) at $x, $y and on its middle icon $name
    // (MEL_K_WALL_BADGE_ICON, text 1) -> the components, the plate first.
    /**
     * @param string $name
     * @param int $x
     * @param int $y
     * @return list<MelGcComp>
     */
    private static function badge_square($name, $x, $y)
    {
        $bh = MEL_K_WALL_BADGE_H;
        $i = self::icon_at($name, MEL_K_WALL_BADGE_ICON, MEL_K_C_TEXT1, $x + $bh / 2, $y + $bh / 2);
        return array_merge(array(mel_gc_rect(mel_gc_at($bh, $bh, $x, $y), MEL_K_C_BADGE)), $i['defs']);
    }

    // The plate MEL_K_C_BADGE of a sticker of a poster (poster) under its content $c: MEL_K_WALL_BADGE_H high from $y,
    // from $x to MEL_K_WALL_BADGE_PAD past the right of $c -> the components, the plate first.
    /**
     * @param MelKitItem $c
     * @param int|float $y
     * @param int $x
     * @return list<MelGcComp>
     */
    private static function sticker($c, $y, $x = MEL_K_WALL_BADGE_INSET)
    {
        $y = (int) round($y);
        return array_merge(array(mel_gc_rect(mel_gc_at($c['x1'] + MEL_K_WALL_BADGE_PAD - $x, MEL_K_WALL_BADGE_H, $x, $y),
            MEL_K_C_BADGE)), $c['defs']);
    }

    // The plates b2 k_badge_<id> of $ids (which ids: the caller; the plates
    // of one picture, the subtitles of the language column) in a row
    // MEL_K_PLATE_GAP apart, each as wide as its picture (mel_k_pic()); the
    // left at 0, the top at 0 - a row sets them by their middle. An unknown id:
    // logged, left out; none: nothing, 0 wide. $name: of its row in the trace.
    /**
     * @param list<string> $ids
     * @param string $name
     * @return MelKitItem
     */
    public static function badges($ids, $name = 'badges')
    {
        $items = array();
        foreach ($ids as $id)
        {
            $p = self::pic("k_badge_$id");
            if ($p['url'] !== '')
                $items[] = self::image($p['url'], $p['w'], $p['h']);
        }
        $out = $items ? self::row($items, MEL_K_PLATE_GAP, $name) : self::blank(0);
        $out['kind'] = 'badges';
        return $out;
    }

    // The width of the plates b2 of $ids side by side as badges() sets them (each as wide as its picture,
    // MEL_K_PLATE_GAP between): a column of a list by its widest row. An unknown id: logged, no width.
    /**
     * @param list<string> $ids
     * @return int
     */
    public static function badges_w($ids)
    {
        $w = 0;
        $n = 0;
        foreach ($ids as $id)
        {
            $p = self::pic("k_badge_$id");
            if ($p['url'] === '')
                continue;
            $w += $p['w'];
            $n++;
        }
        return $n ? $w + MEL_K_PLATE_GAP * ($n - 1) : 0;
    }

    // The plate b2 of video or sound $id of a row of a list (the owner
    // 20.11.2026, variant C): the plate badge $w wide (narrower than the
    // picture k_glyph_<id>: as wide as it) MEL_K_PLATE_H high, the glyph
    // k_glyph_<id> on it in its middle (whole px, the odd one to the right);
    // the left at 0, the top at 0, its line its middle - a row sets it there.
    // An unknown id: logged, nothing, 0 wide. $plate: the plate of
    // mel_k_corner() under it (rating: card_surface, the line of a copy on
    // the disk of the own card). $alpha: of the glyph (255 as painted; the
    // line of a copy on the disk COPY_ALPHA). One of an id, a width, a plate
    // and an alpha is built once (the lines of a list on every step of a
    // cursor; with a test trace afresh, its ids its own).
    /**
     * @param string $id
     * @param int $w
     * @param string $plate
     * @param int $alpha
     * @return MelKitItem
     */
    public static function b2($id, $w = 0, $plate = 'badge', $alpha = 255)
    {
        /** @var array<string, MelKitItem> $made */
        static $made = array();
        $key = "$id $w $plate $alpha";
        if (self::$trace === null && isset($made[$key]))
            return $made[$key];
        $g = self::pic("k_glyph_$id");
        if ($g['url'] === '')
            return self::blank(0);
        $w = max($w, $g['w']);
        $gx = intval(($w - $g['w']) / 2);
        $gy = intval(MEL_K_PLATE_H / 2) - intval($g['h'] / 2);
        $img = mel_gc_image(mel_gc_at($g['w'], $g['h'], $gx, $gy), $g['url']);
        if ($alpha !== 255)
            $img[GComponentDef::specific_def][GCompImageDef::alpha] = $alpha;
        $out = self::join('b2', array(self::plate($plate, $w, MEL_K_PLATE_H),
            self::box(array($img), $gx, $gy, $g['w'], $g['h'])));
        $out['mid'] = intval(MEL_K_PLATE_H / 2);
        if (self::$trace === null)
            $made[$key] = $out;
        return $out;
    }

    // The plate of b2() with its left at $x, its centre at $y - of the screens not yet on the root of a page.
    /**
     * @param string $id
     * @param int $x
     * @param int|float $y
     * @param int $w
     * @return MelKitItem
     */
    public static function b2_at($id, $x = 0, $y = 0, $w = 0)
    {
        $b = self::b2($id, $w);
        return self::move($b, $x, (int) round($y) - ($b['defs'] ? intval(MEL_K_PLATE_H / 2) : 0));
    }

    // The least width of the plate b2 of $id (b2()): that of its glyph's
    // picture k_glyph_<id>; a column of a list by its widest row. An unknown
    // id: logged, 0.
    /**
     * @param string $id
     * @return int
     */
    public static function b2_w($id)
    {
        $p = self::pic("k_glyph_$id");
        return $p['url'] !== '' ? $p['w'] : 0;
    }

    // A text plate b2 (IMAX, an edition: what no picture k_glyph_* is) as
    // high as they, MEL_K_PLATE_H: $text (MEL_K_PX_BADGE, condensed, text 1)
    // between the pads MEL_K_PLATE_PAD on their plate (badge); the left at
    // $x, the plate and the line of the text at $y. The height of capitals
    // of MEL_K_PX_BADGE is a guess (mel_k_cap()), not measured on the device.
    /**
     * @param string $text
     * @param int $x
     * @param int|float $y
     * @return MelKitItem
     */
    public static function badge_text($text, $x = 0, $y = 0)
    {
        $y = (int) round($y);
        $t = self::text_at($text, MEL_K_PX_BADGE, MEL_K_C_TEXT1, $x + MEL_K_PLATE_PAD, $y,
            array('face' => MEL_K_FACE_CONDENSED));
        $p = self::plate_at('badge', $x, $y - intval(MEL_K_PLATE_H / 2), $t['x1'] - $t['x0'] + 2 * MEL_K_PLATE_PAD,
            MEL_K_PLATE_H);
        return self::on('badge_text', $p, $t);
    }

    // The line of a copy on the disk (the line of the own card, Q1 of F1 of spec/ui-kit-card.md, and of the info panel of
    // the catalog; the owner 04.12 and 11.12.2026, B2b): every plate a plate rating (card_surface, MEL_K_PLATE_H high)
    // MEL_K_PLATE_GAP apart, so the line has one top and one bottom whatever it shows - $plates in their order, each a
    // list of its parts (parts_plate: 'disk' the disk k_icon_hard-drive, else the id of a glyph b2, alpha COPY_ALPHA;
    // one glyph alone: its plate b2 on that plate; an unknown id out, a plate with nothing left none), then $tail (text
    // 2, MEL_K_PX_COPY) on its plate ('' none). The bottom of the letters of the texts and of the capitals of the glyphs
    // on row 29 of their plates (copy_text, kit_png/badges.py), the disk centred on its plate. Nothing: no plate. Its
    // left at 0, its line the middle of the plates at 0.
    /**
     * @param list<list<string>> $plates
     * @param string $tail
     * @return MelKitItem
     */
    public static function copy_line($plates, $tail)
    {
        $items = array();
        foreach ($plates as $parts)
        {
            if (count($parts) === 1 && $parts[0] !== 'disk')
            {
                $b = self::b2($parts[0], 0, 'rating', self::COPY_ALPHA);
                if ($b['defs'])
                    $items[] = $b;
                continue;
            }
            $b = self::parts_plate($parts);
            if ($b)
                $items[] = $b;
        }
        if ($tail !== '')
            $items[] = self::rating_plate('copy', self::copy_text($tail, MEL_K_C_TEXT2));
        return $items ? self::row($items, MEL_K_PLATE_GAP, 'copy') : self::blank(0);
    }

    // A plate of parts of copy_line (B2b of the owner 11.12.2026: «[диск 4K]», «[Atmos 7.1]»): the parts $parts xs
    // apart on one plate rating, MEL_K_PLATE_PAD from its edges to what is seen of them - 'disk' the disk
    // k_icon_hard-drive (MEL_K_ICON_COPY, text 1), else the glyph k_glyph_<id> (alpha COPY_ALPHA, its picture as tall as
    // the plate and MEL_K_PLATE_PAD wider than the glyph a side, kit_png/badges.py: those pads under the gaps and the
    // pads of the plate). An unknown id: out (pic logs it); nothing left: null.
    /**
     * @param list<string> $parts
     * @return MelKitItem|null
     */
    private static function parts_plate($parts)
    {
        $items = array();
        foreach ($parts as $p)
        {
            if ($p === 'disk')
            {
                $items[] = self::icon('k_icon_hard-drive', MEL_K_ICON_COPY, MEL_K_C_TEXT1);
                continue;
            }
            $g = self::pic("k_glyph_$p");
            if ($g['url'] === '')
                continue;
            $img = self::image($g['url'], $g['w'], $g['h']);
            $defs = array();
            foreach ($img['defs'] as $c)
            {
                $c[GComponentDef::specific_def][GCompImageDef::alpha] = self::COPY_ALPHA;
                $defs[] = $c;
            }
            $img['defs'] = $defs;
            // Seen: the glyph, its pads out (the row sets an item by its x0).
            $img['x0'] = MEL_K_PLATE_PAD;
            $img['x1'] = $g['w'] - MEL_K_PLATE_PAD;
            $items[] = $img;
        }
        return $items ? self::rating_plate('copy', self::row($items, 'xs', 'copy_parts')) : null;
    }

    // A text of copy_line, MEL_K_PX_COPY in $color, COPY_TEXT_DY under its line - its line (mid) where it was, so the
    // disk beside it in the row and rating_plate set it as any text and the letters alone come lower.
    /**
     * @param string $s
     * @param string $color
     * @return MelKitItem
     */
    private static function copy_text($s, $color)
    {
        $t = self::text($s, MEL_K_PX_COPY, $color);
        $line = $t['mid'];
        $t = self::move($t, 0, self::COPY_TEXT_DY);
        $t['mid'] = $line;
        return $t;
    }

    // $c (a text, a row of texts, of icons and glyphs) on the plate rating (card_surface, MEL_K_PLATE_H high) as
    // wide as what is seen of it and MEL_K_PLATE_PAD a side, the plate from 0 and centred on the line of $c at 0, $c
    // from MEL_K_PLATE_PAD (rating, copy_line): an item $kind, its line the middle of the plate (as b2: the plates of a
    // row of one top). The line of $c at that middle to a pixel (round): the bottom of the letters of MEL_K_PX_RATING
    // on row 27 of the plate, as round c6 (the texts of copy_line come lower, on row 29: copy_text). $plate: another of
    // mel_k_corner() (badge: the rating over a poster).
    /**
     * @param string $kind
     * @param MelKitItem $c
     * @param string $plate
     * @return MelKitItem
     */
    private static function rating_plate($kind, $c, $plate = 'rating')
    {
        $l = isset($c['ix0']) ? $c['ix0'] : $c['x0'];
        $r = isset($c['ix1']) ? $c['ix1'] : $c['x1'];
        $p = self::plate_at($plate, 0, -intval(MEL_K_PLATE_H / 2), $r - $l + 2 * MEL_K_PLATE_PAD, MEL_K_PLATE_H);
        $out = self::on($kind, $p, self::move($c, MEL_K_PLATE_PAD - $l, (int) round(-$c['mid'])));
        $out['mid'] = ($p['top'] + $p['bottom']) / 2;
        return $out;
    }

    // The cell of an episode in the row of the own card (stage 9 K3a, round c6), from the top down by stack: the frame
    // MEL_K_STILL_W x MEL_K_STILL_H -s- the title (MEL_K_PX_SECONDARY, text 1; not out yet text 2) -xs- the line under it
    // (MEL_K_PX_CAPTION, text 2), both cut with "…" to the frame. The frame: MEL_K_C_NO_PHOTO and the picture over it;
    // watched, the check (MEL_K_ICON_MARK, text 1) on the circle mark MEL_K_MARK_INSET from its top and right; begun,
    // the bar progress MEL_K_STILL_BAR_H at its foot. A copy on the disk: k_icon_hard-drive (MEL_K_ICON_STILL_DISK,
    // text 2) at the left of the frame (icon_slot) -xs- before the line. One height whatever it shows (the texts '' keep their places), so the cells of a
    // row stand alike. The ring of the focus is not the cell's: the strip draws it round the frame (strip). $d:
    //   img      the url of the picture ('' or none: the empty frame);
    //   soon     not out yet: the empty frame whatever img, the title text 2;
    //   watched  the mark (no bar);
    //   share    begun: the done part of the bar, 0..1 (0 or none: no bar);
    //   disk     a copy on the disk;
    //   icon     a k_icon_* in the middle of the frame (MEL_K_ICON_PAGE, text 2; '' or none: none) - the tile of the
    //            retry of a series with no meta (mel_oc_series_blocks);
    //   title, line  the two texts.
    // A column as wide as the frame, the visible lefts of its blocks on one line (stack, align left), its top at 0.
    /**
     * @param array{img?: string, soon?: bool, watched?: bool, share?: int|float, disk?: bool, icon?: string, title?: string, line?: string} $d
     * @return MelKitItem
     */
    public static function still($d)
    {
        $w = MEL_K_STILL_W;
        $h = MEL_K_STILL_H;
        $soon = !empty($d['soon']);
        $img = $soon || !isset($d['img']) ? '' : (string) $d['img'];
        $over = array();
        $share = isset($d['share']) ? (float) $d['share'] : 0;
        if (!empty($d['watched']))
        {
            $r = MEL_K_R_MARK;
            $over[] = self::in_corner(self::on('mark', self::plate('mark', 2 * $r, 2 * $r),
                self::in_middle(self::icon('k_icon_check', MEL_K_ICON_MARK, MEL_K_C_TEXT1), 2 * $r, 2 * $r)), 'tr', $w,
                MEL_K_MARK_INSET);
        }
        elseif ($share > 0)
            $over[] = self::bar_at('progress', 0, $h - MEL_K_STILL_BAR_H, $w, MEL_K_STILL_BAR_H, $share);
        if (isset($d['icon']) && $d['icon'] !== '')
            $over[] = self::icon_at((string) $d['icon'], MEL_K_ICON_PAGE, MEL_K_C_TEXT2, intval($w / 2), intval($h / 2));
        $frame = self::cell_frame('still_frame', $img, $w, $h, $over);
        $title = self::text(isset($d['title']) ? (string) $d['title'] : '', MEL_K_PX_SECONDARY,
            $soon ? MEL_K_C_TEXT2 : MEL_K_C_TEXT1, array('w' => $w));
        $s = isset($d['line']) ? (string) $d['line'] : '';
        if (!empty($d['disk']))
        {
            $disk = self::icon_slot('k_icon_hard-drive', MEL_K_ICON_STILL_DISK, MEL_K_C_TEXT2);
            $line = self::row(array($disk, self::text($s, MEL_K_PX_CAPTION, MEL_K_C_TEXT2,
                array('w' => max(0, self::room($w, array($disk), 'xs'))))), 'xs', 'still line');
        }
        else
            $line = self::text($s, MEL_K_PX_CAPTION, MEL_K_C_TEXT2, array('w' => $w));
        $out = self::stack(array($frame, $title, $line), array('s', 'xs'), 'still', array('align' => 'left', 'w' => $w));
        $out['kind'] = 'still';
        return $out;
    }

    // The frame of a cell of a row (a still, a poster, a photo): MEL_K_C_NO_PHOTO $w x $h from (0, 0), the picture $img
    // over it ('' none: the empty frame) and the items $over over them (marks in_corner, a bar, the initials); an item
    // $kind, its edges the box. In the trace over: the ids of $over, what a clip cuts with the picture.
    /**
     * @param string $kind
     * @param string $img
     * @param int $w
     * @param int $h
     * @param list<MelKitItem> $over
     * @return MelKitItem
     */
    public static function cell_frame($kind, $img, $w, $h, $over = array())
    {
        $out = self::join($kind, array_merge(array(self::area($w, $h, MEL_K_C_NO_PHOTO), self::image($img, $w, $h)), $over));
        $ids = array();
        foreach (self::$trace !== null ? $over : array() as $it)
            $ids = array_merge($ids, $it['ids']);
        if ($ids)
            $out['over'] = $ids;
        return $out;
    }

    // Mark $m (a plate with what is on it, built from its top left) in corner $at of a frame $w wide: 'tl' or 'tr',
    // its box $inset in from the top and that side.
    /**
     * @param MelKitItem $m
     * @param string $at
     * @param int $w
     * @param int $inset
     * @return MelKitItem
     */
    public static function in_corner($m, $at, $w, $inset)
    {
        $x = $at === 'tr' ? $w - $inset - ($m['x1'] - $m['x0']) : $inset;
        return self::move($m, $x - $m['x0'], $inset - $m['top']);
    }

    // Mark $m in the middle of a frame $w x $h: its box across, its line (mid) down - the initials of a person with no
    // photo, an icon on its plate.
    /**
     * @param MelKitItem $m
     * @param int $w
     * @param int $h
     * @return MelKitItem
     */
    public static function in_middle($m, $w, $h)
    {
        return self::move($m, intval(($w - $m['x1'] - $m['x0']) / 2), (int) round($h / 2 - $m['mid']));
    }

    // The cell of a poster in a row of the own card (stage 9 K4a, c6 below_posters), from the top down by stack: the
    // frame MEL_K_POSTER_W x MEL_K_POSTER_H (cell_frame) -s- the title (MEL_K_PX_CAPTION, text 1) -xs- the year (the
    // same, text 3), each one line cut with "…" to the frame. Over the frame in_corner MEL_K_MARK_INSET in: the rating
    // (MEL_K_PX_RATING, text 1, on the plate badge) top left, a copy on the disk (k_icon_hard-drive MEL_K_ICON_POSTER_DISK,
    // text 1, on a square plate badge) top right; mark, the frame shaded (MEL_K_C_SHADE_CURRENT) with the text in its
    // middle (MEL_K_PX_ROW, text 1: «Этот фильм»); marks (mel_pg_marks; none: none), over the shade too, those of a tile of
    // the wall (poster_marks). One height whatever it shows (the texts '' keep their places); the
    // ring is the strip's. $d: img ('' none: the empty frame), rating ('' none), disk, mark ('' none), title (text 2,
    // lit - the cell in focus - text 1; c6), year.
    /**
     * @param array{img?: string, rating?: string, disk?: bool, mark?: string, title?: string, year?: string, lit?: bool,
     *     marks?: MelPgMarks} $d
     * @return MelKitItem
     */
    public static function poster_cell($d)
    {
        $w = MEL_K_POSTER_W;
        $over = array();
        if (isset($d['rating']) && $d['rating'] !== '')
            $over[] = self::in_corner(self::rating_plate('poster_rating', self::text((string) $d['rating'],
                MEL_K_PX_RATING, MEL_K_C_TEXT1), 'badge'), 'tl', $w, MEL_K_MARK_INSET);
        if (!empty($d['disk']))
        {
            $p = MEL_K_PLATE_H;
            $over[] = self::in_corner(self::on('poster_disk', self::plate('badge', $p, $p),
                self::in_middle(self::icon('k_icon_hard-drive', MEL_K_ICON_POSTER_DISK, MEL_K_C_TEXT1), $p, $p)), 'tr', $w,
                MEL_K_MARK_INSET);
        }
        if (isset($d['mark']) && $d['mark'] !== '')
            $over[] = self::on('poster_mark', self::area($w, MEL_K_POSTER_H, MEL_K_C_SHADE_CURRENT),
                self::in_middle(self::text((string) $d['mark'], MEL_K_PX_ROW, MEL_K_C_TEXT1, array('w' => $w)), $w,
                MEL_K_POSTER_H));
        $marks = isset($d['marks']) ? self::poster_marks($d['marks'], $w, MEL_K_POSTER_H) : array();
        if ($marks)
            $over[] = self::area($w, MEL_K_POSTER_H, $marks);
        $frame = self::cell_frame('poster_frame', isset($d['img']) ? (string) $d['img'] : '', $w, MEL_K_POSTER_H, $over);
        $title = self::text(isset($d['title']) ? (string) $d['title'] : '', MEL_K_PX_CAPTION,
            empty($d['lit']) ? MEL_K_C_TEXT2 : MEL_K_C_TEXT1, array('w' => $w));
        $year = self::text(isset($d['year']) ? (string) $d['year'] : '', MEL_K_PX_CAPTION, MEL_K_C_TEXT3, array('w' => $w));
        $out = self::stack(array($frame, $title, $year), array('s', 'xs'), 'poster',
            array('align' => 'left', 'w' => $w));
        $out['kind'] = 'poster';
        return $out;
    }

    // The cell of a person in the row «В ролях» of the own card (stage 9 K4a, c6 below_cast), from the top down by stack:
    // the frame MEL_K_PERSON_W x MEL_K_PERSON_H (portrait: the photo or the initials) -s- the name (MEL_K_PX_CAPTION,
    // text 1, 2 lines) -xs- the role (the same, text 3, 2 lines), MEL_K_STEP_CELL_CAPTION a line, cut with "…" to the
    // frame. The cell is one height (a stack that high, c6 330): that of a name and a role of 2 lines each, built once;
    // its texts as many lines as they have. $d: img ('' none), name, role.
    /**
     * @param array{img?: string, name?: string, role?: string} $d
     * @return MelKitItem
     */
    public static function person($d)
    {
        $w = MEL_K_PERSON_W;
        $h = MEL_K_PERSON_H;
        $px = MEL_K_PX_CAPTION;
        $o = array('w' => $w, 'ls' => MEL_K_STEP_CELL_CAPTION - $px);
        $frame = self::portrait('person_frame', isset($d['img']) ? (string) $d['img'] : '',
            isset($d['name']) ? (string) $d['name'] : '', $w, $h);
        static $ch = null;
        if ($ch === null)
        {
            /** @var MelKitItem $c */
            $c = self::untraced(array(__CLASS__, 'person_full'), array($frame, $px, $o));
            $ch = $c['bottom'] - $c['top'];
        }
        // A word wider than the cell cut with "…" on its line, as the caption of a poster (owner 14.12.2026).
        $name = self::wrap(mel_clean(isset($d['name']) ? (string) $d['name'] : ''), $px, '', $w, 2, true);
        $role = self::wrap(mel_clean(isset($d['role']) ? (string) $d['role'] : ''), $px, '', $w, 2, true);
        $out = self::stack(array($frame, self::text($name ? $name : array(''), $px, MEL_K_C_TEXT1, $o),
            self::text($role ? $role : array(''), $px, MEL_K_C_TEXT3, $o)), array('s', 'xs'), 'person',
            array('align' => 'left', 'w' => $w, 'h' => $ch));
        $out['kind'] = 'person';
        return $out;
    }

    // The photo $img of a person $name in a frame $w x $h (cell_frame $kind: a cell of «В ролях», the page of a person);
    // no photo - the initials of the name (initials: $px, text 3) in_middle of the empty frame.
    /**
     * @param string $kind
     * @param string $img
     * @param string $name
     * @param int $w
     * @param int $h
     * @param int $px
     * @return MelKitItem
     */
    public static function portrait($kind, $img, $name, $w, $h, $px = MEL_K_PX_INITIALS)
    {
        $over = $img === '' ? array(self::in_middle(self::text(self::initials($name), $px, MEL_K_C_TEXT3), $w, $h)) :
            array();
        return self::cell_frame($kind, $img, $w, $h, $over);
    }

    // The initials of name $name (mel_clean): the first letters of its first two words.
    /**
     * @param string $name
     * @return string
     */
    public static function initials($name)
    {
        $ini = '';
        foreach (array_slice(explode(' ', mel_clean($name)), 0, 2) as $w)
            $ini .= mb_substr($w, 0, 1, 'UTF-8');
        return $ini;
    }

    // A person of frame $frame with a name and a role of 2 lines each (person): as high as every person is.
    /**
     * @param MelKitItem $frame
     * @param int $px
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    protected static function person_full($frame, $px, $o)
    {
        $two = array('', '');
        return self::stack(array($frame, self::text($two, $px, MEL_K_C_TEXT1, $o), self::text($two, $px, MEL_K_C_TEXT3,
            $o)), array('s', 'xs'), 'person');
    }

    // The cell of $kind (built out of the trace once, the texts '' keep their places), the height of its frame and the
    // bands of its lines under the frame from its top, by the one table of the kinds (the kind => its builder, its
    // frame and what it is built of: a person with a name and a role of 2 lines each, and with a name of 1 line - its
    // role 1 px lower than a second line of a name; the bands of both, overlapping ones as one): every cell of a kind
    // is as high and has its lines within those bands. A text by default in a cell (of the language) would stay of the
    // first language here. Another kind: logged once, null.
    /**
     * @param string $kind
     * @return array{MelKitItem, int, list<array{int, int}>}|null
     */
    private static function cell0($kind)
    {
        /** @var array<string, array{MelKitItem, int, list<array{int, int}>}> $c */
        static $c = array();
        $two = str_repeat('Й ', 30);
        $kinds = array('still' => array('still', MEL_K_STILL_H, array(array())),
            'poster' => array('poster_cell', MEL_K_POSTER_H, array(array())),
            'person' => array('person', MEL_K_PERSON_H, array(array('name' => $two, 'role' => $two),
                array('name' => 'Й', 'role' => $two))));
        if (!isset($kinds[$kind]))
        {
            self::once("cell $kind", "kit: cell: no kind '$kind'");
            return null;
        }
        if (!isset($c[$kind]))
        {
            $cells = array();
            $bs = array();
            list($fn, $frame, $of) = $kinds[$kind];
            foreach ($of as $d)
            {
                /** @var MelKitItem $it */
                $it = self::untraced(array(__CLASS__, $fn), array($d));
                $cells[] = $it;
                foreach (self::bands($it) as $x)
                {
                    if ($x[0] - $it['top'] >= $frame)
                        $bs[] = array($x[0] - $it['top'], $x[1] - $it['top']);
                }
            }
            sort($bs);
            $out = array();
            foreach ($bs as $x)
            {
                $n = count($out);
                if ($n && $x[0] <= $out[$n - 1][1])
                    $out[$n - 1][1] = max($out[$n - 1][1], $x[1]);
                else
                    $out[] = $x;
            }
            $c[$kind] = array($cells[0], $frame, $out);
        }
        return $c[$kind];
    }

    // The height of a cell of $kind (cell0): the ch of a strip of them. Another kind: logged once, 0.
    /**
     * @param 'still'|'poster'|'person' $kind
     * @return int
     */
    public static function cell_h($kind)
    {
        $c = self::cell0($kind);
        return $c ? $c[0]['bottom'] - $c[0]['top'] : 0;
    }

    // The bands of the lines under the frame of a cell of $kind (cell0) from its top: where they are in a strip, its
    // cells with their tops at the top of the strip, whatever they show. What is over the frame (the rating, the
    // initials) is of the picture: an edge of the screen cuts it with it. The bands from the tops of the boxes of the
    // labels (bands). Another kind: logged once, none.
    /**
     * @param string $kind
     * @return list<array{int, int}>
     */
    public static function cell_bands($kind)
    {
        $c = self::cell0($kind);
        return $c ? $c[2] : array();
    }

    // The line of a group of a list (the tier "Не подтверждены" of the list of releases): $label (MEL_K_PX_ROW,
    // text 1) -s- $count (MEL_K_PX_SECONDARY, text 2) -s- the chevron MEL_K_ICON_GROUP in text 2, down when the group
    // is folded, up when $open; the left at 0, the line of the label at 0, the count on its baseline; nothing at the
    // right. $on: on the plate of the focus (the caller's, as of a row), white and on_accent2.
    /**
     * @param string $label
     * @param string $count
     * @param bool $open
     * @param bool $on
     * @return MelKitItem
     */
    public static function group_line($label, $count, $open, $on)
    {
        $c2 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2;
        return self::row(array(self::text($label, MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1),
            self::text($count, MEL_K_PX_SECONDARY, $c2),
            self::icon($open ? 'k_icon_chevron-up' : 'k_icon_chevron-down', MEL_K_ICON_GROUP, $c2)), 's', 'group');
    }

    // The place of an icon and the stack of texts beside it, as the head of a screen on the page (the screen of an
    // error or a wait, mel_ks_screen; the status of the settings screen, mel_setup_screen) or the state of a list (the
    // balancers all off, mel_lpv_state_box): the place of the icon $icon (icon_slot) of $size in $color, in its group
    // $gid ('' none: the place itself) -MEL_K_ICON_GAP_PAGE- the stack of $texts ($gap between them, $sname) $w wide,
    // $name the row; the row goes by its texts (by_text): its line is that of the first text, the icon on it. No
    // coordinate: the column, the page or the place of the list sets it.
    /**
     * @param string $icon
     * @param int $size
     * @param string $color
     * @param string $gid
     * @param list<MelKitItem> $texts
     * @param int|string|list<int|string> $gap
     * @param int $w
     * @param string $name
     * @param string $sname
     * @return MelKitItem
     */
    public static function icon_texts($icon, $size, $color, $gid, $texts, $gap, $w, $name, $sname)
    {
        $it = self::icon_slot($icon, $size, $color);
        if ($gid !== '')
            $it = self::group($gid, $it);
        return self::row(array($it, self::stack($texts, $gap, $sname, array('align' => 'fill', 'w' => $w))),
            MEL_K_ICON_GAP_PAGE, $name, array('by_text' => true));
    }

    // The place of a poster with no picture, $w x $h from (0, 0), as a tile of the section "На TorrServer" with none
    // (2E of the kitchen): the colour of the tiles with no picture (MEL_K_C_NO_PHOTO), the picture $icon (a URL; ''
    // none) 82 px square 11 px in from the top left corner, under it the title $title (MEL_K_PX_ROW, text 1) 20 px in,
    // its first line at 125, wrapped in 8 lines at most, 10 px apart. Its edges the box.
    /**
     * @param string $title
     * @param string $icon
     * @param int $w
     * @param int $h
     * @return MelKitItem
     */
    public static function no_poster($title, $icon, $w, $h)
    {
        $d = array(mel_gc_rect(mel_gc_at($w, $h, 0, 0), MEL_K_C_NO_PHOTO));
        if ($icon !== '')
            $d[] = mel_gc_image(mel_gc_at(82, 82, 11, 11), $icon);
        $lines = self::wrap($title, MEL_K_PX_ROW, '', $w - 40, 8);
        $t = self::text_at($lines ? $lines : array(''), MEL_K_PX_ROW, MEL_K_C_TEXT1, 20, 125, array('ls' => 10));
        $out = self::box(array_merge($d, $t['defs']), 0, 0, $w, $h);
        $out['kind'] = 'image';
        return $out;
    }

    // A key of the remote on its plate (key) MEL_K_KEY_H high: 'pp' the two
    // runs «P+» -MEL_K_KEY_GAP- «P−» (MEL_K_PX_KEY) between the pads
    // MEL_K_KEY_PAD; 'lr' the chevrons left and right (MEL_K_ICON_PANEL_CHEVRON)
    // as far apart, between the same pads; else the picture $key (k_icon_menu
    // MEL_K_ICON_MENU, k_key_info MEL_K_ICON_INFO) by the centre of its strokes
    // on a plate MEL_K_KEY_W wide. The left at $x, the centre at $y.
    /**
     * @param string $key
     * @param int $x
     * @param int|float $y
     * @return MelKitItem
     */
    public static function key($key, $x = 0, $y = 0)
    {
        $y = (int) round($y);
        $top = $y - intval(MEL_K_KEY_H / 2);
        if ($key === 'pp')
        {
            $c = self::row_at(array(self::text('P+', MEL_K_PX_KEY, MEL_K_C_TEXT1),
                self::text("P\xE2\x88\x92", MEL_K_PX_KEY, MEL_K_C_TEXT1)), MEL_K_KEY_GAP, $x + MEL_K_KEY_PAD, $y, 'key');
            $w = $c['x1'] - $c['x0'] + 2 * MEL_K_KEY_PAD;
        }
        elseif ($key === 'lr')
        {
            $c = self::row_at(array(self::icon('k_icon_chevron-left', MEL_K_ICON_PANEL_CHEVRON, MEL_K_C_TEXT1),
                self::icon('k_icon_chevron-right', MEL_K_ICON_PANEL_CHEVRON, MEL_K_C_TEXT1)), MEL_K_KEY_GAP,
                $x + MEL_K_KEY_PAD, $y, 'key');
            $w = $c['x1'] - $c['x0'] + 2 * MEL_K_KEY_PAD;
        }
        else
        {
            $size = $key === 'k_key_info' ? MEL_K_ICON_INFO : MEL_K_ICON_MENU;
            $c = self::icon_at($key, $size, MEL_K_C_TEXT1, $x + MEL_K_KEY_W / 2, $top + MEL_K_KEY_H / 2);
            $w = MEL_K_KEY_W;
        }
        return self::on('key', self::plate_at('key', $x, $top, $w, MEL_K_KEY_H), $c);
    }

    // A key of the search keyboard (view_search.php): a plate of corner
    // srch_key $w x $h (the width of mel_srch_key_w, the height
    // MEL_K_SRCH_KEY), in it the letter $label (of
    // $px and $color) or the icon $icon (k_icon_*, MEL_K_ICON_BUTTON, measured
    // by its place width so the picture stays inside the key), centred on the
    // key; the component with $o['id'] (the letter or the picture) is
    // focusable, its sel_margins make the focus frame the whole key. $o: id,
    // for the trace. -> the key (kind key).
    /**
     * @param string $label
     * @param string $icon
     * @param int $px
     * @param string $color
     * @param int $w
     * @param int $h
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function key_cap($label, $icon, $px, $color, $w, $h, $o = array())
    {
        $p = self::plate('srch_key', $w, $h);
        if ($icon !== '')
        {
            $pic = self::pic($icon);
            $size = MEL_K_ICON_BUTTON;
            $top = intval(($h - $size) / 2);
            $d = mel_gc_image(mel_gc_at($w, $size, 0, $top), $pic['url']);
            $d[GComponentDef::specific_def][GCompImageDef::mix_color] = $color;
            $d[GComponentDef::specific_def][GCompImageDef::mix_alpha] = 255;
            $ids = array();
            if (isset($o['id']))
            {
                $id = (string) $o['id'];
                $d[GComponentDef::id] = $id;
                $ids[] = $id;
            }
            $c = array('kind' => 'icon', 'defs' => array($d), 'x0' => 0, 'x1' => $w, 'top' => $top,
                'bottom' => $top + $size, 'mid' => $h / 2, 'cy' => $h / 2, 'caps' => false, 'ids' => $ids);
        }
        else
        {
            $c = self::text($label, $px, $color, $o);
            foreach ($c['defs'] as $i => $d)
            {
                $g = $d[GComponentDef::geom_def];
                $g['w'] = $w;
                $c['defs'][$i][GComponentDef::geom_def] = $g;
                $c['defs'][$i][GComponentDef::specific_def][GCompTtfLabelDef::halign] = HALIGN_CENTER;
            }
            $c['x0'] = 0;
            $c['x1'] = $w;
            $c = self::move($c, 0, intval(round($h / 2 - $c['mid'])));
        }
        if (isset($o['id']))
        {
            foreach ($c['defs'] as $i => $d)
            {
                if (!isset($d[GComponentDef::id]) || $d[GComponentDef::id] !== $o['id'])
                    continue;
                $g = $d[GComponentDef::geom_def];
                $a = isset($g['align_def']) ? $g['align_def'] : array();
                $gx = isset($a['x']) ? (int) $a['x'] : 0;
                $gy = isset($a['y']) ? (int) $a['y'] : 0;
                $gw = (int) $g['w'];
                $gh = (int) $g['h'];
                $c['defs'][$i][GComponentDef::focusable_def] = array(
                    GCompFocusableDef::sel_margins => array(
                        PluginMargins::left => max(0, $gx), PluginMargins::top => max(0, $gy),
                        PluginMargins::right => max(0, $w - $gx - $gw), PluginMargins::bottom => max(0, $h - $gy - $gh)),
                    GCompFocusableDef::background_url => null);
            }
        }
        return self::on('key', $p, $c);
    }

    // An invisible focusable key $w x $h (the guards at the edges of the search keyboard, view_search.php): a label
    // with no text and no plate, focusable as a key with the focus frame on the whole box, the id $id. -> the key
    // (kind key), nothing drawn.
    /**
     * @param int $w
     * @param int $h
     * @param string $id
     * @return MelKitItem
     */
    public static function key_guard($w, $h, $id)
    {
        $d = mel_gc_ttf($id, mel_gc_at($w, $h, 0, 0), '', MEL_K_PX_ROW, MEL_K_C_TEXT1, array(
            GCompTtfLabelDef::halign => HALIGN_CENTER, GCompTtfLabelDef::valign => VALIGN_CENTER));
        $d[GComponentDef::focusable_def] = array(
            GCompFocusableDef::sel_margins => array(PluginMargins::left => 0, PluginMargins::top => 0,
                PluginMargins::right => 0, PluginMargins::bottom => 0),
            GCompFocusableDef::background_url => null);
        return array('kind' => 'key', 'defs' => array($d), 'x0' => 0, 'x1' => $w, 'top' => 0, 'bottom' => $h,
            'mid' => $h / 2, 'cy' => $h / 2, 'caps' => false, 'ids' => array($id));
    }

    // The row of search keys $items (key_cap $w x $h, gap $gap) with the invisible guards at its edges: guard $l_id
    // of the size of the edge key shifted 1 px outward (left x = first key x - 1, right x = last key x + 1), so the
    // focus frame barely moves from the edge key to the guard. The keys are a row of $gap from its left. $name: of the
    // row in the trace -> the row (kind row) of $n + 2 items.
    /**
     * @param list<MelKitItem> $items
     * @param int $gap
     * @param int $w
     * @param int $h
     * @param string $l_id
     * @param string $r_id
     * @param string $name
     * @return MelKitItem
     */
    public static function key_guarded_row($items, $gap, $w, $h, $l_id, $r_id, $name)
    {
        $l = self::key_guard($w, $h, $l_id);
        $r = self::key_guard($w, $h, $r_id);
        $n = count($items);
        $gaps = array();
        for ($i = 0; $i <= $n; $i++)
            $gaps[] = $i === 0 || $i === $n ? -($w - 1) : $gap;
        return self::row_at(array_merge(array($l), $items, array($r)), $gaps, -1, null, $name);
    }

    // The hint line: for each array(key, label) of $items the key (see key)
    // -MEL_K_KEY_LABEL- its label (MEL_K_PX_HINT, text 2) -MEL_K_HINT_GAP-
    // the next; the left at 0, the line at 0 - a row, a stack or the root
    // sets it. No item: the place of a key, MEL_K_KEY_W x MEL_K_KEY_H, with
    // nothing drawn, its line through its middle (a text beside it stands
    // where it would beside the keys: the counter of a list with no hint).
    // $name: of its row in the trace.
    /**
     * @param list<array{string, string}> $items
     * @param string $name
     * @return MelKitItem
     */
    public static function hint($items, $name = 'hint')
    {
        if (!$items)
            return self::box(array(), 0, -intval(MEL_K_KEY_H / 2), MEL_K_KEY_W, MEL_K_KEY_H);
        list($parts, $gaps) = self::hint_parts($items);
        return self::row($parts, $gaps, $name);
    }

    // The items of a hint line (hint) and the gaps between them.
    /**
     * @param list<array{string, string}> $items
     * @return array{list<MelKitItem>, list<int>}
     */
    private static function hint_parts($items)
    {
        $parts = array();
        $gaps = array();
        foreach ($items as $it)
        {
            $parts[] = self::key($it[0]);
            $parts[] = self::text($it[1], MEL_K_PX_HINT, MEL_K_C_TEXT2);
            $gaps[] = MEL_K_KEY_LABEL;
            $gaps[] = MEL_K_HINT_GAP;
        }
        return array($parts, $gaps);
    }

    // The sort tabs (the colour keys of the remote), MEL_K_TAB_GAP from plate
    // to plate; the left of the first plate at $x, the centre at $y. A tab of
    // $tabs: key, its colour key (red, green, yellow, blue; '' or another: no
    // dot, another logged), a dot MEL_K_KEY_DOT -MEL_K_KEY_DOT_GAP- label as
    // given (MEL_K_PX_ROW) -MEL_K_ICON_GAP_SORT- the arrow MEL_K_ICON_SORT
    // (down; up: up true) between the pads MEL_K_TAB_PAD; state: '' text 2,
    // no plate, no arrow; on (the sort of the list) text 1 on the plate sort;
    // focus white on the accent (tab_on). The gap and the pad from the
    // strokes of the arrow. Only the selected has the arrow, but
    // every tab keeps its room (MEL_K_ICON_GAP_SORT + the strokes of the
    // arrow after the label, then MEL_K_TAB_PAD: the arrows up and down are
    // as wide), so the tabs stay where they are when the
    // selection moves (as Melange 0.65.0, the owner 19.11.2026; r5 sort_bar
    // moved them by the arrow). icon: a tab that sorts nothing (a filter, an
    // order with no direction) - the picture after its label in every state
    // ('' none), no arrow and no room kept for one.
    /**
     * @param list<array{key: string, label: string, state?: string, up?: bool, icon?: string}> $tabs
     * @param int|null $x
     * @param int|float|null $y
     * @param string $name
     * @return MelKitItem
     */
    public static function tabs($tabs, $x = null, $y = null, $name = 'tabs')
    {
        if ($y !== null)
            $y = (int) round($y);
        $items = array();
        $lb = null;
        foreach ($tabs as $t)
        {
            // The row sets each tab by its line, no baseline of its label of its own (a tab with no plate has no
            // centre of a plate to stand by): only that of the first, before the row.
            $it = self::tab($t);
            if ($lb === null && isset($it['label_base']))
                $lb = array($it['label_base'], $it['mid']);
            unset($it['label_base']);
            $items[] = $it;
        }
        // No tab: the place of the row of tabs with nothing drawn, MEL_K_TAB_H square, its line through its middle (a
        // row of tabs with none: a text after it stands where the labels would).
        $out = $items ? self::row_at($items, MEL_K_TAB_GAP, $x, $y, $name) : self::box(array(), $x !== null ? $x : 0,
            ($y !== null ? $y : 0) - intval(MEL_K_TAB_H / 2), MEL_K_TAB_H, MEL_K_TAB_H);
        // label_base: the baseline of the labels (one size, on the line of the row, that of the first tab: its
        // reference), as of a button - a text in a row with the tabs stands on it, not by the line.
        if ($lb !== null)
            $out['label_base'] = $lb[0] + (int) round($out['mid'] - $lb[1]);
        // Its edges are those of its tabs, not their ink (edge place in the trace: a tab with no plate has only its dot,
        // a pad in from its edge).
        if ($items)
            $out['edge'] = 'place';
        $out['kind'] = 'tabs';
        return $out;
    }

    // A tab of tabs at x 0, its plate centred at 0.
    /**
     * @param array{key: string, label: string, state?: string, up?: bool, icon?: string} $t
     * @return MelKitItem
     */
    private static function tab($t)
    {
        $state = self::state('tab', isset($t['state']) ? $t['state'] : '', array('on', 'focus'));
        $fg = $state === 'focus' ? MEL_K_C_ON_ACCENT : ($state === 'on' ? MEL_K_C_TEXT1 : MEL_K_C_TEXT2);
        $parts = array();
        $gaps = array();
        if ($t['key'] !== '' && in_array($t['key'], array('red', 'green', 'yellow', 'blue'), true))
        {
            $parts[] = self::plate_at("key_{$t['key']}", 0, -intval(MEL_K_KEY_DOT / 2), MEL_K_KEY_DOT, MEL_K_KEY_DOT);
            $gaps[] = MEL_K_KEY_DOT_GAP;
        }
        elseif ($t['key'] !== '')
            self::once("tab key {$t['key']}", "kit: tab: no colour key '{$t['key']}', no dot");
        $parts[] = self::text($t['label'], MEL_K_PX_ROW, $fg);
        $gaps[] = MEL_K_ICON_GAP_SORT;
        $own = isset($t['icon']);
        $icon = $state !== '' ? (empty($t['up']) ? 'k_icon_arrow-down' : 'k_icon_arrow-up') : '';
        if ($own)
            $icon = (string) $t['icon'];
        if ($icon !== '')
            $parts[] = self::icon($icon, MEL_K_ICON_SORT, $fg);
        $c = self::row_at($parts, $gaps, MEL_K_TAB_PAD, 0, 'tab');
        $top = -intval(MEL_K_TAB_H / 2);
        $w = $c['x1'] + MEL_K_TAB_PAD;
        if ($state === '' && !$own)
            // No arrow: its room (that of its strokes) stays, the tabs do not move.
            $w += MEL_K_ICON_GAP_SORT + self::icon_w('k_icon_arrow-down', MEL_K_ICON_SORT);
        $p = $state === '' ? self::box(array(), 0, $top, $w, MEL_K_TAB_H)
            : self::plate_at($state === 'focus' ? 'tab_on' : 'sort', 0, $top, $w, MEL_K_TAB_H);
        $out = self::on('tab', $p, $c);
        // Not base, as of a button: a row sets a tab by its line.
        if (isset($c['base']))
            $out['label_base'] = $c['base'];
        return $out;
    }

    // A tab of the line of the seasons of the own card (MelKit::seasons; round c6) at (0, 0): $label (MEL_K_PX_ROW) in
    // the middle of its place $w x MEL_K_TAB_H; $state open - on the plate tab (card_surface_on) in text 1, focus - on
    // tab_on in on_accent, '' - text 2 with no plate (another: logged once, ''). Its edges are its place whatever it
    // draws (edge place in the trace: a tab with no plate has no ink at them).
    /**
     * @param string $label
     * @param int $w
     * @param string $state
     * @return MelKitItem
     */
    protected static function season_tab($label, $w, $state)
    {
        $state = self::state('season_tab', $state, array('open', 'focus'));
        $c = self::text($label, MEL_K_PX_ROW, $state === 'focus' ? MEL_K_C_ON_ACCENT
            : ($state === 'open' ? MEL_K_C_TEXT1 : MEL_K_C_TEXT2));
        $p = $state === '' ? self::area($w, MEL_K_TAB_H) : self::plate($state === 'focus' ? 'tab_on' : 'tab', $w, MEL_K_TAB_H);
        $out = self::on('season_tab', $p, self::move($c, intval(($w - $c['x1'] + $c['x0']) / 2), intval(MEL_K_TAB_H / 2)));
        $out['edge'] = 'place';
        return $out;
    }

    // A bar of $role, $w x $h at ($x, $y); its edges the box:
    //   progress, info: done $share of the width (at least MEL_K_BAR_MIN when
    //     $share > 0) in MEL_K_C_BAR_DONE (info: MEL_K_C_BAR_INFO), the rest
    //     MEL_K_C_BAR_REST; $o['edge']: a line MEL_K_C_BAR_EDGE 1 px over it;
    //   scroll: the track MEL_K_C_SCROLL_TRACK and the thumb
    //     MEL_K_C_SCROLL_THUMB, $o['part'] of the height (default all), at
    //     $share of the way down (thumb);
    //   ring: no bar but the outline of the focus (the plate ring) round the
    //     box, MEL_K_RING_W outside it; its edges the outline;
    //   wait: of the own wait window and wait screen (r6 bar_line), plates
    //     rounded MEL_K_R_BAR: the track bar_wait whole, over it the done
    //     part bar_wait_on (text 1), $share of the width when $share > 0.
    // $o['id']: the id of the thumb or of the done part (not of wait: its
    // done part is a plate of several). Width or height 0, or an unknown role
    // (logged): nothing.
    /**
     * @param string $role
     * @param int $x
     * @param int $y
     * @param int $w
     * @param int $h
     * @param int|float $share
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function bar_at($role, $x, $y, $w, $h, $share = 0, $o = array())
    {
        $roles = array('progress' => MEL_K_C_BAR_DONE, 'info' => MEL_K_C_BAR_INFO, 'scroll' => '', 'ring' => '',
            'wait' => '');
        if (!isset($roles[$role]))
            self::miss('bar', $role);
        if ($w <= 0 || $h <= 0 || !isset($roles[$role]))
            return self::box(array(), $x, $y, 0, 0);
        if ($role === 'ring')
        {
            $out = self::plate_at('ring', $x - MEL_K_RING_W, $y - MEL_K_RING_W, $w + 2 * MEL_K_RING_W, $h + 2 * MEL_K_RING_W);
            $out['kind'] = 'bar';
            return $out;
        }
        $id = isset($o['id']) ? (string) $o['id'] : null;
        $s = max(0, min(1, (float) $share));
        if ($role === 'wait')
        {
            $parts = array(self::plate_at('bar_wait', $x, $y, $w, $h));
            if ($s > 0)
                $parts[] = self::plate_at('bar_wait_on', $x, $y, (int) round($w * $s), $h);
            $out = self::join('bar', $parts);
            $out['mid'] = $y + $h / 2;
            return $out;
        }
        $d = array();
        $top = $y;
        $scroll = null;
        if ($role === 'scroll')
        {
            $scroll = array($s, isset($o['part']) ? (float) $o['part'] : 1.0);
            $d[] = mel_gc_rect(mel_gc_at($w, $h, $x, $y), MEL_K_C_SCROLL_TRACK);
            $d[] = mel_gc_rect(self::thumb_geom($x, $y, $w, $h, $scroll[0], $scroll[1]), MEL_K_C_SCROLL_THUMB, $id);
        }
        else
        {
            $fw = $s > 0 ? min($w, max(MEL_K_BAR_MIN, (int) round($w * $s))) : 0;
            if ($fw < $w)
                $d[] = mel_gc_rect(mel_gc_at($w - $fw, $h, $x + $fw, $y), MEL_K_C_BAR_REST);
            if ($fw > 0)
                $d[] = mel_gc_rect(mel_gc_at($fw, $h, $x, $y), $roles[$role], $id);
            if (!empty($o['edge']))
            {
                $d[] = mel_gc_rect(mel_gc_at($w, 1, $x, $y - 1), MEL_K_C_BAR_EDGE);
                $top--;
            }
        }
        $out = self::box($d, $x, $top, $w, $y + $h - $top);
        $out['kind'] = 'bar';
        if ($scroll !== null)
            $out['scroll'] = $scroll;
        return $out;
    }

    // The thumb of a scroll bar $h high (bar scroll), the one place of its numbers: array(its height, its top in the
    // track) - $part of the track (0..1), MEL_K_THUMB_MIN at least, the track at most; at $share (0..1) of the way
    // down. A step of a list moves the thumb of its bar by it too (page_thumb), where a full view sets it.
    /**
     * @param int $h
     * @param int|float $share
     * @param int|float $part
     * @return array{int, int}
     */
    public static function thumb($h, $share, $part)
    {
        $th = min($h, max(MEL_K_THUMB_MIN, (int) round($h * max(0, min(1, (float) $part)))));
        return array($th, (int) round(($h - $th) * max(0, min(1, (float) $share))));
    }

    // The geometry of the thumb of a scroll bar $w wide, $h high, its top left at ($x, $y) (thumb): of bar_at and of
    // that bar at its place on a page (page_thumb).
    /**
     * @param int $x
     * @param int $y
     * @param int $w
     * @param int $h
     * @param int|float $share
     * @param int|float $part
     * @return MelGcGeom
     */
    protected static function thumb_geom($x, $y, $w, $h, $share, $part)
    {
        list($th, $ty) = self::thumb($h, $share, $part);
        return mel_gc_at($w, $th, $x, $y + $ty);
    }

    // The bar of bar_at() with its top left at (0, 0).
    /**
     * @param string $role
     * @param int $w
     * @param int $h
     * @param int|float $share
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function bar($role, $w, $h, $share = 0, $o = array())
    {
        return self::bar_at($role, 0, 0, $w, $h, $share, $o);
    }

    // --- Blocks of a screen: the data ready (the screen takes them from the tile, the card, the settings), the
    // block lays them out by the rhythm.

    // The one line of the bottom of block C1 (facts) in the data $d: the line of TorrServer (foot, foot_icon) of a tile
    // of its row, even of a title on the disk (the owner 11.12.2026: the panel as it was), or the line of the disk
    // (disk: the plates of a copy on the disk, mel_lib_disk_line); never both. The line of TorrServer takes the place
    // of the line of the disk; without it the line of the disk leaves out the line of TorrServer. -> $d with the keys
    // of the chosen line alone ('' or null: no line).
    /**
     * @param array<string, mixed> $d
     * @return array<string, mixed>
     */
    public static function c1_line($d)
    {
        if (isset($d['foot']) || isset($d['foot_icon']))
        {
            unset($d['disk']);
            return $d;
        }
        if (!empty($d['disk']))
            unset($d['foot'], $d['foot_icon']);
        return $d;
    }

    // The block C1 of the info panel, the own card and the head of a poster (stage 9, round c6), from the top down by
    // stack, the gaps between visible edges: the line of plates (ratings) -s- the line of facts (MEL_K_PX_SECONDARY,
    // text 2) -s- the line of the cast (its label text 3 -MEL_K_CAST_GAP- the names text 2) -m- the description
    // (MEL_K_PX_CARD_DESC, text 2, MEL_K_STEP_CARD_DESC a line). What has no data is not there and what follows goes up
    // (before the description always m, else s). All of it in the column MEL_K_CARD_TEXT_W, and the block is the group
    // $id that wide and always as high as its fullest content (c1_h: the cast and three lines of description, or two
    // and the line of the disk under them): what stands under it
    // (the line of the history, the buttons) has one place whatever the tile - there is no jump on the way from the
    // info panel to the card, and change_gcomps replaces the children of $id alone. The strings are taken after
    // mel_clean, the empty ones dropped. $d (the parts of mel_catv_fact_parts and the tile, the words of the screen):
    //   ratings   of ratings();
    //   age       the age mark ('' or none: no plate);
    //   facts     the parts of the line (year, length or seasons: list of strings), " · " between, then the genres and
    //   genres, countries  (lists, ", " between) - wider than the column, whole parts go: the countries but the
    //             first, then all of them, then the genres but the first, then all of them (as the line of 0.74.0); what
    //             is still wider is cut with "…";
    //   people_label, people  the label («В ролях»; '' or none: the names alone) and the names: the first three, the
    //             last ones dropped whole while they do not fit, one at least - too long, cut with "…"; none: no line;
    //   lines     more lines of text 2 under the line of facts, s apart, each cut with "…" to the column (the panel 2C
    //             of a torrent: «Добавлено 3 октября» under «3 файла · 61.3 ГБ»);
    //   desc      the description (card_desc): 3 lines with the cast, 4 without (the owner), "…" on the last; a line
    //             less with a foot or the line of the disk;
    //   full      true: the screen offers the description whole by INFO (the own card, not the info panel) - cut,
    //             the icon of card_desc after "…";
    //   disk      the line of the plates of the copy on the disk of the tile (mel_lib_disk_line: copy_line, the owner
    //             04.12 and 11.12.2026, B2b), the last line of the block: its bottom the bottom of the group, xs at least
    //             under the description (c1_h holds two lines of it, xs and a plate); none - null or not there. One of
    //             the two with foot (c1_line);
    //   foot, foot_icon  the last line of the block, its bottom xs under where the bottom of the group was before
    //             the line of the disk (c1_three: under the third line of the description; within the group now, which
    //             is 12 px higher - the line keeps its place under the description): the picture foot_icon (MEL_K_ICON_HISTORY a side, as the clock of the line
    //             of the history under it; '' none) -s- the text foot (text 2, cut with "…" to the column) - the line
    //             of TorrServer of a known torrent (owner 26.11.2026, decision 11: over the line of the history, the
    //             description a line shorter; owner 04.12.2026: xs lower, so it does not read as the description
    //             going on - about 17 under the description, 16 over the line of the history); '' none.
    //   more      px the group is higher than c1_h (0 or none: c1_h): the place of the line of the history under
    //             it with no such line (owner 11.12.2026) - the description the lines of MEL_K_STEP_CARD_DESC that fit in
    //             it more, the line of the disk and the foot that much lower.
    // Edges: the group, its top the top of its first block (the plates; else the capitals of the first line). Blocks
    // higher than the group (c1_h) - more lines than its places (lines) -
    // are logged once an id: what is under the group goes over what stands under it. cut (true): the description ends
    // with "…" (the own card offers it whole: INFO, «Описание …» of «Действия»).
    /**
     * @param string $id
     * @param MelKitFacts $d
     * @return MelKitItem
     */
    public static function facts($id, $d)
    {
        $w = MEL_K_CARD_TEXT_W;
        $px = MEL_K_PX_SECONDARY;
        $blocks = array();
        $plates = self::ratings(isset($d['ratings']) ? $d['ratings'] : array(), isset($d['age']) ? (string) $d['age'] : '');
        if ($plates !== null)
            $blocks[] = $plates;
        $line = self::facts_text($d);
        if ($line !== '')
            $blocks[] = self::text($line, $px, MEL_K_C_TEXT2, array('w' => $w));
        foreach (self::strings($d, 'lines') as $l)
            $blocks[] = self::text($l, $px, MEL_K_C_TEXT2, array('w' => $w));
        $names = array_slice(self::strings($d, 'people'), 0, self::CAST_MAX);
        if ($names)
        {
            $parts = array();
            $room = $w;
            $label = isset($d['people_label']) ? mel_clean(self::utf8((string) $d['people_label'])) : '';
            if ($label !== '')
            {
                $parts[] = self::text($label, $px, MEL_K_C_TEXT3);
                $room -= $parts[0]['x1'] - $parts[0]['x0'] + MEL_K_CAST_GAP;
            }
            while (count($names) > 1 && self::w(implode(', ', $names), $px) > $room)
                array_pop($names);
            $parts[] = self::text(implode(', ', $names), $px, MEL_K_C_TEXT2, array('w' => max(0, $room)));
            $blocks[] = self::row($parts, MEL_K_CAST_GAP, 'people');
        }
        $desc = isset($d['desc']) ? trim((string) $d['desc']) : '';
        $more = isset($d['more']) ? max(0, (int) $d['more']) : 0;
        $full = !empty($d['full']);
        $line = self::c1_line($d);
        /** @var MelKitItem|null $disk */
        $disk = isset($line['disk']) ? $line['disk'] : null;
        $foot = self::foot($line);
        $gaps = array();
        for ($i = 1; $i < count($blocks); $i++)
            $gaps[] = 's';
        $cut = false;
        if ($desc !== '')
        {
            if ($blocks)
                $gaps[] = 'm';
            $blocks[] = self::card_desc($desc, ($names ? 3 : 4) - ($foot || $disk ? 1 : 0) +
                (int) floor($more / MEL_K_STEP_CARD_DESC), $w, $full);
            $cut = !empty($blocks[count($blocks) - 1]['cut']);
        }
        $o = array();
        // The line of the disk at the bottom of the group, the foot xs under the third line of the description: a
        // spring before it in a stack that high (xs at least before it: the description a line shorter leaves a step
        // of it, 36, and c1_h 12 more for the plate, 40; for the foot, 27 high, the step).
        $last = $disk ? $disk : $foot;
        if ($last)
        {
            if (!$blocks)
                $blocks[] = self::image('', $w, 0);
            $gaps[] = 'xs';
            $blocks[] = self::spring();
            $blocks[] = $last;
            $o['h'] = ($disk ? self::c1_h() : self::c1_three() + MEL_K_GAP_XS) + $more;
        }
        $st = $blocks ? self::stack($blocks, $gaps, 'facts', $o) : self::image('', $w, 0);
        $room = self::c1_h() + $more;
        if ($st['bottom'] - $st['top'] > $room)
            self::once("facts high $id", "kit: facts '$id': the blocks " . ($st['bottom'] - $st['top']) .
                " px high, more than $room, under the group");
        $out = self::group($id, $st, array('w' => $w, 'h' => $room));
        $out['kind'] = 'facts';
        if ($cut)
            $out['cut'] = true;
        return $out;
    }

    // The description of a block C1 (facts, the head of an episode): $desc in $lines lines of MEL_K_PX_CARD_DESC, text
    // 2, MEL_K_STEP_CARD_DESC a line, $w wide, "…" on the last. $full (a screen that offers it whole by INFO): cut, the
    // icon info (MEL_K_ICON_DESC_MORE, text 3) xs after "…" (text's full; H2 of round c7b).
    /**
     * @param string $desc
     * @param int $lines
     * @param int $w
     * @param bool $full
     * @return MelKitItem
     */
    public static function card_desc($desc, $lines, $w, $full = false)
    {
        $o = array('lines' => $lines, 'w' => $w, 'ls' => MEL_K_STEP_CARD_DESC - MEL_K_PX_CARD_DESC);
        if ($full)
            $o['full'] = array('k_icon_info', MEL_K_ICON_DESC_MORE, MEL_K_C_TEXT3);
        return self::text($desc, MEL_K_PX_CARD_DESC, MEL_K_C_TEXT2, $o);
    }

    // The foot of the block C1 (facts) of $d: the row of foot_icon and foot, its bottom what ends it - the descenders of
    // the text or the picture, whichever is lower (no baseline of its own: the spring of facts sets that bottom xs
    // under c1_three, where the bottom of the group was before the line of the disk). No text: null.
    /**
     * @param array<string, mixed> $d
     * @return MelKitItem|null
     */
    private static function foot($d)
    {
        $text = isset($d['foot']) ? mel_clean(self::utf8((string) $d['foot'])) : '';
        if ($text === '')
            return null;
        $icon = isset($d['foot_icon']) ? (string) $d['foot_icon'] : '';
        $wh = MEL_K_ICON_HISTORY;
        $items = $icon !== '' ? array(self::image($icon, $wh, $wh)) : array();
        $items[] = self::text($text, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
            array('w' => MEL_K_CARD_TEXT_W - ($icon !== '' ? $wh + MEL_K_GAP_S : 0)));
        $row = self::row($items, 's', 'foot');
        unset($row['last']);
        return $row;
    }

    // How high the block C1 is (facts), by its fullest content (owner 04.12.2026, B2: the line of the disk under two
    // lines of the description): c1_three, or the same with two lines of description -xs- a plate (MEL_K_PLATE_H) in
    // place of the third line - the higher of the two (the second: 12 px more).
    /**
     * @return int
     */
    public static function c1_h()
    {
        $three = self::c1_three();
        return max($three, $three - MEL_K_STEP_CARD_DESC + MEL_K_GAP_XS + MEL_K_PLATE_H);
    }

    // The plates -s- a line of facts -s- the line of the cast -m- three lines of description, by the edges a text has
    // (text_at: the top of its capitals rounded, its descenders): how high the block C1 was before the line of the
    // disk, where the foot of facts still ends (xs under it).
    /**
     * @return int
     */
    private static function c1_three()
    {
        $cap = mel_k_cap();
        $px = MEL_K_PX_SECONDARY;
        $dp = MEL_K_PX_CARD_DESC;
        $line = (int) round($cap[$px]) + (int) round(MEL_K_LINE_DESC * $px);
        return MEL_K_PLATE_H + MEL_K_GAP_S + $line + MEL_K_GAP_S + $line + MEL_K_GAP_M
            + (int) round($cap[$dp]) + 2 * MEL_K_STEP_CARD_DESC + (int) round(MEL_K_LINE_DESC * $dp);
    }

    // The strings of the list $d[$key] after mel_clean, the empty ones dropped (see facts).
    /**
     * @param array<string, mixed> $d
     * @param string $key
     * @return list<string>
     */
    private static function strings($d, $key)
    {
        $out = array();
        foreach (isset($d[$key]) ? (array) $d[$key] : array() as $v)
        {
            $v = mel_clean(self::utf8((string) $v));
            if ($v !== '')
                $out[] = $v;
        }
        return $out;
    }

    // The line of plates of the block C1 (facts): the plates of the ratings of $ratings, IMDb first and КП after it
    // whatever their order there (the owner 03.12.2026: IMDb stands on the posters), then the plate of the age $age
    // (a Russian mark or one of the US, «TV-14»: the same plate), MEL_K_PLATE_GAP apart; its left at 0, its line at 0.
    // $ratings: array(kind, name, value) of mel_catv_fact_parts - kind imdb or kp (another kind, the entries text and
    // age of the old line of facts too, logged once and left out: the age is $age; a kind twice: the first), name the word of
    // the source, value the number; no value: no plate (no КП, no plate of it). None at all: null.
    /**
     * @param list<array{string, string, string}> $ratings
     * @param string $age
     * @return MelKitItem|null
     */
    public static function ratings($ratings, $age)
    {
        $by = array();
        foreach ($ratings as $r)
        {
            $kind = $r[0];
            if ($kind !== 'imdb' && $kind !== 'kp')
            {
                self::once("rating $kind", "kit: ratings: no kind '$kind', left out");
                continue;
            }
            $value = mel_clean(self::utf8($r[2]));
            if ($value !== '' && !isset($by[$kind]))
                $by[$kind] = self::rating($r[1], $value);
        }
        $items = array();
        foreach (array('imdb', 'kp') as $kind)
        {
            if (isset($by[$kind]))
                $items[] = $by[$kind];
        }
        $age = mel_clean(self::utf8($age));
        if ($age !== '')
            $items[] = self::rating($age);
        return $items ? self::row($items, MEL_K_PLATE_GAP, 'ratings') : null;
    }

    // A plate of a rating of the block C1 (ratings; the look of b2 of the line «С диска», round c5-c6): the plate
    // rating (card_surface, MEL_K_PLATE_H high) round the word of the source $name (MEL_K_PX_RATING, text 2) and the
    // number $value (text 1) on one baseline, a space apart - «IMDb 8.4»; with no $value $name alone in text 2 - the
    // age, «18+». MEL_K_PLATE_PAD a side: as wide as its text (rating_plate). The plate from 0 and centred on the line of
    // its text at 0 (as a button), the text from MEL_K_PLATE_PAD - a row sets it by its edges.
    /**
     * @param string $name
     * @param string $value
     * @return MelKitItem
     */
    public static function rating($name, $value = '')
    {
        $px = MEL_K_PX_RATING;
        $t = self::text($name, $px, MEL_K_C_TEXT2);
        if ($value !== '')
            $t = self::row(array($t, self::text($value, $px, MEL_K_C_TEXT1)), self::w(' ', $px), 'rating');
        return self::rating_plate('rating', $t);
    }

    // The line of facts of facts of $d (its facts, genres and countries; the window of the full text of the own card
    // has the same line).
    /**
     * @param array<string, mixed> $d
     * @return string
     */
    public static function facts_text($d)
    {
        return self::facts_line(self::strings($d, 'facts'), self::strings($d, 'genres'), self::strings($d, 'countries'));
    }

    // The line of facts of facts: $parts, the genres and the countries, " · " between, fitted to the column by whole
    // parts (see facts); the last try as is (text cuts it).
    /**
     * @param list<string> $parts
     * @param list<string> $genres
     * @param list<string> $countries
     * @return string
     */
    private static function facts_line($parts, $genres, $countries)
    {
        $line = '';
        foreach (array(array($genres, $countries), array($genres, array_slice($countries, 0, 1)), array($genres, array()),
            array(array_slice($genres, 0, 1), array()), array(array(), array())) as $v)
        {
            $line = implode(' · ', array_filter(array_merge($parts, array(implode(', ', $v[0]), implode(', ', $v[1]))),
                'strlen'));
            if (self::w($line, MEL_K_PX_SECONDARY) <= MEL_K_CARD_TEXT_W)
                break;
        }
        return $line;
    }

    // The title in the place of the logo baked in the background card/v1, when there is none (stage 9, round c6:
    // the info panel and the own card alike, as mel_catv_title_label of 0.74.0): text 1, one line in
    // MEL_K_CARD_TEXT_W as large as fits from MEL_K_TITLE_DISPLAY_MAX px down to MEL_K_TITLE_DISPLAY_MIN; too long even
    // so, two lines of MEL_K_TITLE_DISPLAY_TWO MEL_K_TITLE_DISPLAY_STEP apart, "…" on the second. Where nothing has set
    // it yet; the page sets it by its bottom on the line logo of its grid. $o: id (of a line: id_<n> in two).
    /**
     * @param string $s
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function title_display($s, $o = array())
    {
        $w = MEL_K_CARD_TEXT_W;
        $s = mel_clean(self::utf8($s));
        $min = MEL_K_TITLE_DISPLAY_MIN;
        $more = isset($o['id']) ? array('id' => $o['id']) : array();
        if (self::w($s, $min) > $w)
        {
            $two = MEL_K_TITLE_DISPLAY_TWO;
            return self::text($s, $two, MEL_K_C_TEXT1, array('w' => $w, 'lines' => 2,
                'ls' => MEL_K_TITLE_DISPLAY_STEP - $two) + $more);
        }
        // As the title of 0.74.0: the size the width at 100 px gives, then down to what fits.
        $at = self::w($s, 100);
        $px = max($min, min(MEL_K_TITLE_DISPLAY_MAX, $at > 0 ? intval($w * 100 / $at) + 1 : MEL_K_TITLE_DISPLAY_MAX));
        while ($px > $min && self::w($s, $px) > $w)
            $px--;
        return self::text($s, $px, MEL_K_C_TEXT1, $more);
    }

    // The code of the settings page (r5 qr_block; MEL_K_SETUP_QR): the white plate qr that wide and high and the
    // picture $url of the code with no quiet zone, $side px a side (more than the plate: the plate), in its middle -
    // the plate is its quiet zone, its corners round. Its edges and its width: the plate, whatever the picture (the
    // block of the phone is as wide: a place of MelKit::page by 'right'). No url, or no side (not above 0; logged
    // once): no component and no size - a white plate alone says nothing.
    /**
     * @param string $url
     * @param int $side
     * @return MelKitItem
     */
    public static function code($url, $side)
    {
        $w = MEL_K_SETUP_QR;
        $side = min($w, (int) $side);
        if ($url !== '' && $side < 1)
            self::once('code side', 'kit: code: a picture with no side, not there');
        if ($url === '' || $side < 1)
            return self::box(array(), 0, 0, 0, 0);
        $in = intval(($w - $side) / 2);
        $plate = self::plate('qr', $w, $w);
        $out = self::box(array_merge($plate['defs'], array(mel_gc_image(mel_gc_at($side, $side, $in, $in), $url))), 0, 0,
            $w, $w);
        $out['kind'] = 'code';
        return $out;
    }

    // The list of sources of the settings on the TV (r5 sources_list), by stack: the caption $o['title']
    // (MEL_K_PX_CAPTION, text 3; '' or none: no caption) -xs- the lines of $items one under another, MEL_K_STEP_SETUP
    // apart (a chip MEL_K_CHIP_H and the gap s), the last one $o['more'] («и ещё 2»; '' or none: none) with the
    // icon k_icon_ellipsis. Which sources, in which order (the main one first, up to three) and the words: the
    // screen's; the list draws them. A line of $items (its keys do not matter, the lines go in its order): icon,
    // the kind (k_icon_*, MEL_K_ICON_SETUP_SOURCE, text 2, its strokes from the left of the line, its place
    // MEL_K_ICON_SETUP_SOURCE wide (icon_slot): the names start on one line) -MEL_K_ICON_GAP_SETUP_SOURCE- name
    // (MEL_K_PX_SECONDARY, text 1) and detail (« · » before it, text 2; optional: «Debrid · Real-Debrid», as the
    // lines of the page) -MEL_K_CHIP_BEFORE- the chips, array(text, kind) of chip, MEL_K_CHIP_GAP apart
    // (optional); the icon and the chips on the line of the name, the detail on its baseline. $w: the width of a line (0: not cut), the detail
    // cut with "…" first, then the name with no detail. $o: x, the left of the caption and of the icons (default
    // 0); y, the top of the block (default 0); title, more. The edges: the top of the capitals of the caption
    // (else the visible top of the first line: of the main one its chip, as r5), the visible bottom of the last
    // line. It ends with a text (last, see under) when its last line has no chip - the line of more has none.
    /**
     * @param array<int, array{icon: string, name: string, detail?: string, chips?: list<array{string, string}>}> $items
     * @param int $w
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function sources($items, $w, $o = array())
    {
        $x = isset($o['x']) ? (int) $o['x'] : 0;
        $w = (int) $w;
        $more = isset($o['more']) ? (string) $o['more'] : '';
        $px = MEL_K_PX_SECONDARY;
        $ic = MEL_K_ICON_SETUP_SOURCE + MEL_K_ICON_GAP_SETUP_SOURCE;
        $blocks = array();
        if (isset($o['title']) && $o['title'] !== '')
            $blocks[] = self::text_at((string) $o['title'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $x);
        $lines = array();
        $chips = array();
        // The step goes by the place in the list, not by the key (holes after array_filter).
        foreach (array_values($items) as $i => $s)
        {
            $chips = array();
            $cw = 0;
            foreach (isset($s['chips']) ? $s['chips'] : array() as $c)
            {
                $chip = self::chip($c[0], $c[1]);
                $cw += ($chips ? MEL_K_CHIP_GAP : MEL_K_CHIP_BEFORE) + $chip['x1'] - $chip['x0'];
                $chips[] = $chip;
            }
            // The room of the name and the detail: the line but the icon and the chips.
            $room = $w - $ic - $cw;
            $name = self::text($s['name'], $px, MEL_K_C_TEXT1, $w > 0 ? array('w' => max(0, $room)) : array());
            $parts = array(self::icon_slot($s['icon'], MEL_K_ICON_SETUP_SOURCE, MEL_K_C_TEXT2), $name);
            $gaps = array(MEL_K_ICON_GAP_SETUP_SOURCE);
            // « · » before the detail: a space as the gap (a label loses its spaces at the ends, mel_clean).
            $sp = self::w(' ', $px);
            $det = isset($s['detail']) && $s['detail'] !== '' ? "\xC2\xB7 " . $s['detail'] : '';
            if ($det !== '' && $w > 0)
                $det = $room > $name['x1'] + $sp ? self::cut($det, $px, MEL_K_FACE_REGULAR, $room - $name['x1'] - $sp) : '';
            // Nothing of the detail but "…": no detail.
            if ($det !== '' && $det !== "\xE2\x80\xA6")
            {
                $parts[] = self::text($det, $px, MEL_K_C_TEXT2);
                $gaps[] = $sp;
            }
            foreach ($chips as $k => $c)
            {
                $parts[] = $c;
                $gaps[] = $k ? MEL_K_CHIP_GAP : MEL_K_CHIP_BEFORE;
            }
            $lines[] = self::row_at($parts, $gaps, $x, $i * MEL_K_STEP_SETUP, "source $i");
        }
        if ($more !== '')
            $lines[] = self::row_at(array(self::icon_slot('k_icon_ellipsis', MEL_K_ICON_SETUP_SOURCE, MEL_K_C_TEXT3),
                self::text($more, $px, MEL_K_C_TEXT2)), MEL_K_ICON_GAP_SETUP_SOURCE, $x,
                count($lines) * MEL_K_STEP_SETUP, 'more');
        if ($lines)
        {
            $ln = self::join('lines', $lines);
            // The last line: the plate of a chip goes lower than its text. The lines block carries the last baseline, so
            // stack_at shifts it with the block to the y of the list.
            $end = $lines[count($lines) - 1];
            if (isset($end['last']) && ($more !== '' || !$chips))
                $ln['last'] = $end['last'];
            $blocks[] = $ln;
        }
        $out = $blocks ? self::stack_at($blocks, 'xs', isset($o['y']) ? (int) $o['y'] : 0, 'sources')
            : self::box(array(), $x, isset($o['y']) ? (int) $o['y'] : 0, 0, 0);
        $out['kind'] = 'sources';
        return $out;
    }
}
