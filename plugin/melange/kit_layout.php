<?php
// The core of the UI kit: text, icon, row, stack over the primitives of
// gcomps.php, by the tokens of kit_tokens.php. A component takes its font size
// once: one call measures and draws, by the width model of the shell
// (kit_font.php: the sum of floor(advance * size / upem), no kerning). Every
// builder returns an item, its components and its visible edges; row and
// stack lay items out by those edges (the top of the capitals, the bottom of
// the descenders, the strokes of an icon, the edge of a box), not by their
// boxes.
// The base of the classes of the kit (MelKitComp of kit_comp.php, MelKit of
// kit.php), which the callers name as MelKit::; it calls no component and no
// builder of a screen. Required by kit_comp.php; calls mel_log (main.php), mel_clean
// and mel_utf8 (parse.php), mel_gc_word_end (gcomps.php, bytes only: the
// width is the kit's own, never mel_gc_w and its kin). PHP 5.3.6, firmware
// API only.
// Types in the PHPDoc (MelKitItem): phpstan-types.neon of the repository.
//
// An item (MelKitItem), coordinates of the parent:
//   kind      text, icon, box, row, stack, group, or the component (plate,
//             button, chip, badges, b2, badge_text, key, tab, tabs, bar, rating,
//             facts, sources);
//   defs      its components;
//   x0, x1    the visible left and right (a text: its advances by the model;
//             a component on a plate: the plate);
//   top, bottom  the visible top and bottom: of a text the top of its
//             capitals and the bottom of the descenders of its (last) line,
//             its baseline + round(MEL_K_LINE_DESC * px) whatever its letters
//             (a line of capitals keeps the room of a "g"); of an icon its
//             strokes;
//   mid       the line a row aligns it by: of a text its line, between the
//             centre of its capitals and that of its small letters -
//             MEL_K_LINE_MID * px above the baseline of its first line, one
//             number for the kit; of an icon the centre of its strokes, of a
//             plate round a text the line of that text (the plate is centred
//             on it), of a row its line, of a stack that of its first block;
//   cy        the point it was asked to be centred at (a text: its line);
//   base      only of a text and of what starts with one bare (a row, a
//             stack, a group of it; not a plate with a text): the baseline of
//             its first line. The texts of a row stand on one baseline, its
//             icons and plates on the line of its first text;
//   caps      it is or starts with a text (a row aligns to the first such);
//   ids       the ids of its components: those given as $o['id'] (at work
//             too); in a test also the mk<n> the others get for the trace.
// A text also has w, px, face, lines, step.

require_once dirname(__FILE__) . '/gcomps.php';

class MelKitLayout
{
    // The trace of a test: null at work. A test sets array() (reset): the
    // builders give their components without an id one (mk<n>) and row and
    // stack add array('kind', 'name', 'token', 'els'): token, the gap as
    // given (a name of the rhythm xs, s, m, l or px; or a list of one per
    // pair); els, of each element its ids and its edges after the layout
    // (x0, x1, top, bottom, mid; base, null of what has none), what
    // check_align holds to the token.
    /** @var list<array{kind: string, name: string, token: int|string|list<int|string>, els: list<array{ids: list<string>, x0: int, x1: int, top: int, bottom: int, mid: int|float, base: int|null}>}>|null */
    public static $trace = null;
    /** @var array{wide: string, faces: array<string, array{upem: int, avg: int, w: array<string, int>}>}|null */
    private static $font = null;
    /** @var int */
    private static $n = 0;
    /** @var array<string, bool> */
    private static $missed = array();

    // A test trace afresh (a test, a sheet of the showcase): $trace array(),
    // the ids from mk1 again, whatever ran before.
    /**
     * @return void
     */
    public static function reset()
    {
        self::$n = 0;
        self::$trace = array();
    }

    // --- The tables of kit_tokens.php.

    // A row of mel_k_pic(); an unknown name: a line in the log (once) and an
    // empty picture 0 x 0.
    /**
     * @param string $name
     * @return array{url: string, w: int, h: int, mid: array{float, float}|null, ink: array{int, int, int, int}|null}
     */
    public static function pic($name)
    {
        $t = mel_k_pic();
        if (isset($t[$name]))
            return $t[$name];
        self::miss('picture', $name);
        return array('url' => '', 'w' => 0, 'h' => 0, 'mid' => null, 'ink' => null);
    }

    // A row of mel_k_corner(); an unknown component: a line in the log
    // (once), r 0 and no corners.
    /**
     * @param string $key
     * @return array{r: int, ring: int, color: string, tl: string, tr: string, bl: string, br: string, o: string, el: string, er: string}
     */
    public static function corner($key)
    {
        $t = mel_k_corner();
        if (isset($t[$key]))
            return $t[$key];
        self::miss('corner', $key);
        return array('r' => 0, 'ring' => 0, 'color' => MEL_K_C_NONE, 'tl' => '', 'tr' => '', 'bl' => '', 'br' => '',
            'o' => '', 'el' => '', 'er' => '');
    }

    /**
     * @param string $what
     * @param string $name
     * @return void
     */
    protected static function miss($what, $name)
    {
        self::once("$what $name", "kit: no $what '$name'");
    }

    // $msg in the log, once for $key.
    /**
     * @param string $key
     * @param string $msg
     * @return void
     */
    protected static function once($key, $msg)
    {
        if (isset(self::$missed[$key]))
            return;
        self::$missed[$key] = true;
        mel_log($msg);
    }

    // --- Width: the model of the shell.

    /**
     * @param string $face
     * @return array{upem: int, avg: int, w: array<string, int>}
     */
    private static function face($face)
    {
        // The table (36 KB) is read on the first measure, not with the plugin.
        if (self::$font === null)
        {
            require_once dirname(__FILE__) . '/kit_font.php';
            self::$font = mel_kit_font();
        }
        $f = self::$font['faces'];
        return isset($f[$face]) ? $f[$face] : $f['regular'];
    }

    // $s as valid UTF-8: invalid bytes dropped (mel_utf8). PHP 5.3.6 splits
    // an invalid string by //u into one piece, the whole of it.
    /**
     * @param string $s
     * @return string
     */
    protected static function utf8($s)
    {
        return preg_match('//u', $s) ? $s : mel_utf8($s);
    }

    // The characters of $s, valid UTF-8 (see utf8).
    /**
     * @param string $s
     * @return list<string>
     */
    private static function chars($s)
    {
        $c = preg_split('//u', self::utf8($s), -1, PREG_SPLIT_NO_EMPTY);
        return $c === false ? array() : $c;
    }

    // The advance of each character of $s at $px, px.
    /**
     * @param list<string> $chars
     * @param int $px
     * @param string $face
     * @return list<int>
     */
    private static function advances($chars, $px, $face)
    {
        $f = self::face($face);
        $out = array();
        foreach ($chars as $c)
        {
            if (isset($f['w'][$c]))
                $u = $f['w'][$c];
            else
                $u = preg_match(self::$font['wide'], $c) ? $f['upem'] : $f['avg'];
            $out[] = (int) floor($u * $px / $f['upem']);
        }
        return $out;
    }

    // Width of $s at $px in $face (MEL_K_FACE_*), px, as the shell sets it.
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @return int
     */
    public static function w($s, $px, $face = '')
    {
        return array_sum(self::advances(self::chars($s), $px, $face));
    }

    // $s (valid UTF-8, see utf8) if it fits $w, else its longest start that
    // fits with "…" (spaces and , . ; : · before it dropped).
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @return string
     */
    public static function cut($s, $px, $face, $w)
    {
        $s = self::utf8($s);
        if (self::w($s, $px, $face) <= $w)
            return $s;
        return self::ell($s, $px, $face, $w);
    }

    // The longest start of $s that fits $w with "…" after it, spaces and , . ; : · before it dropped: "…" even
    // when $s fits (the last line of a text cut by lines).
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @return string
     */
    public static function ell($s, $px, $face, $w)
    {
        $c = self::chars($s);
        $a = self::advances($c, $px, $face);
        $ell = "\xE2\x80\xA6";
        $room = $w - self::w($ell, $px, $face);
        $n = 0;
        for ($sum = 0; $n < count($c) && $sum + $a[$n] <= $room; $n++)
            $sum += $a[$n];
        return preg_replace('/[\s.,;:\x{00B7}]+$/u', '', implode('', array_slice($c, 0, $n))) . $ell;
    }

    // $s (valid UTF-8, its runs of spaces one) in lines of $w at most, broken
    // after spaces and after the separators of mel_gc_word_end (_ - / , ) ] .,
    // a dot not before a digit: "5.1" stays whole), so the name of a torrent
    // "Show.S01.2160p.WEB-DL" wraps at its dots and dashes; a word wider than
    // a line by characters. A line has no spaces at its ends. More than $n
    // lines: the last ends with "…".
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @param int $n
     * @return list<string>
     */
    public static function wrap($s, $px, $face, $w, $n)
    {
        // Lines and what joins each to the next: ' ' after a space, '' after
        // a separator or inside a word.
        $lines = array();
        $join = array();
        if ($n < 1)
            return $lines;
        $s = trim(preg_replace('/\s+/u', ' ', self::utf8($s)));
        $len = strlen($s);
        // The line so far as is; cw its width without its trailing spaces, ct
        // the width of them.
        $cur = '';
        $cw = 0;
        $ct = 0;
        for ($p = 0, $e = 0; $p < $len; $p = $e)
        {
            // Past $n + 1 lines the rest is not read: the last is cut anyway.
            if (count($lines) > $n)
                break;
            $e = mel_gc_word_end($s, $p, ' _-/,)].', $len);
            $word = (string) substr($s, $p, $e - $p);
            if ($cur === '')
                $word = ltrim($word, ' ');
            $vis = rtrim($word, ' ');
            $vw = self::w($vis, $px, $face);
            $tw = self::w((string) substr($word, strlen($vis)), $px, $face);
            if ($cur !== '' && ($vis === '' || $cw + $ct + $vw <= $w))
            {
                $cur .= $word;
                if ($vis !== '')
                {
                    $cw += $ct + $vw;
                    $ct = 0;
                }
                $ct += $tw;
                continue;
            }
            if ($cur !== '')
            {
                $lines[] = rtrim($cur, ' ');
                $join[] = $ct > 0 ? ' ' : '';
                $cur = '';
            }
            while ($vw > $w && count($lines) <= $n)
            {
                $c = self::chars($vis);
                $a = self::advances($c, $px, $face);
                for ($k = 0, $sum = 0; $k < count($c) && $sum + $a[$k] <= $w; $k++)
                    $sum += $a[$k];
                $k = max(1, $k);
                $lines[] = implode('', array_slice($c, 0, $k));
                $join[] = '';
                $vis = implode('', array_slice($c, $k));
                $vw = self::w($vis, $px, $face);
            }
            $cur = $vis !== '' ? $vis . substr($word, strlen(rtrim($word, ' '))) : '';
            $cw = $vw;
            $ct = $vis !== '' ? $tw : 0;
        }
        if ($cur !== '')
        {
            $lines[] = rtrim($cur, ' ');
            $join[] = ' ';
        }
        if (count($lines) <= $n)
            return $lines;
        // The last line with the start of the next: cut, it ends with "…".
        $last = $lines[$n - 1] . $join[$n - 1] . $lines[$n];
        $lines = array_slice($lines, 0, $n - 1);
        $lines[] = self::cut($last, $px, $face, $w);
        return $lines;
    }

    // $s (valid UTF-8, see utf8) in lines of $w at most, filled character by character: a line ends where the next
    // character does not fit, whatever it is (an address under its QR: one plain text, no break by its parts; owner
    // 27.11.2026). Every character of $s is in the lines, in order; a character wider than $w is a line of its own.
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @return list<string>
     */
    public static function fill($s, $px, $face, $w)
    {
        $c = self::chars($s);
        $a = self::advances($c, $px, $face);
        $lines = array();
        $cur = '';
        $cw = 0;
        foreach ($c as $i => $ch)
        {
            if ($cur !== '' && $cw + $a[$i] > $w)
            {
                $lines[] = $cur;
                $cur = '';
                $cw = 0;
            }
            $cur .= $ch;
            $cw += $a[$i];
        }
        if ($cur !== '')
            $lines[] = $cur;
        return $lines;
    }

    // $s, items joined by " · " (the video, the audio of a release: "2160p · DV · HDR10"), in lines of $w at most:
    // an item goes to the next line whole and no line ends with the separator; an item wider than a line is
    // wrapped by itself (wrap). More than $n lines: the last ends with "…".
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @param int $n
     * @return list<string>
     */
    public static function wrap_items($s, $px, $face, $w, $n)
    {
        $lines = array();
        if ($n < 1)
            return $lines;
        $cur = '';
        foreach (explode(" \xC2\xB7 ", self::utf8($s)) as $item)
        {
            if (trim($item) === '')
                continue;
            $try = $cur === '' ? $item : "$cur \xC2\xB7 $item";
            if (self::w($try, $px, $face) <= $w)
            {
                $cur = $try;
                continue;
            }
            if ($cur !== '')
                $lines[] = $cur;
            $sub = self::wrap($item, $px, $face, $w, $n + 1);
            $cur = (string) array_pop($sub);
            $lines = array_merge($lines, $sub);
            if (count($lines) > $n)
                break;
        }
        if ($cur !== '' && count($lines) <= $n)
            $lines[] = $cur;
        if (count($lines) <= $n)
            return $lines;
        $lines = array_slice($lines, 0, $n);
        $lines[] = self::ell((string) array_pop($lines), $px, $face, $w);
        return $lines;
    }

    // $s, groups joined by " · " of units joined by ", " (the voices of a release: "Дубляж: Red Head Sound,
    // LostFilm · оригинал"), in lines of $w at most: broken after " · " or ", " (the comma stays), never inside a
    // unit; a group that fits a line but not the rest of this one starts the next; $alone: the first group has
    // lines of its own. More than $n lines: the last ends with "…"; a unit wider than a line is cut.
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @param int $n
     * @param bool $alone
     * @return list<string>
     */
    public static function wrap_groups($s, $px, $face, $w, $n, $alone = false)
    {
        $lines = array();
        if ($n < 1)
            return $lines;
        $cur = '';
        foreach (explode(" \xC2\xB7 ", self::utf8($s)) as $i => $item)
        {
            if ($i === 1 && $alone && $cur !== '')
            {
                $lines[] = $cur;
                $cur = '';
            }
            if ($cur !== '' && self::w("$cur \xC2\xB7 $item", $px, $face) > $w && self::w($item, $px, $face) <= $w)
            {
                $lines[] = $cur;
                $cur = '';
                if (count($lines) > $n)
                    break;
            }
            $units = explode(', ', $item);
            foreach ($units as $j => $u)
            {
                $sep = $cur === '' ? '' : ($j > 0 ? ', ' : " \xC2\xB7 ");
                // Room for the comma a break after it would leave.
                if (self::w($cur . $sep . $u . ($j < count($units) - 1 ? ',' : ''), $px, $face) <= $w)
                {
                    $cur .= $sep . $u;
                    continue;
                }
                if ($cur !== '')
                    $lines[] = $cur . ($j > 0 ? ',' : '');
                $cur = $u;
                if (count($lines) > $n)
                    break 2;
            }
        }
        if ($cur !== '')
            $lines[] = $cur;
        if (count($lines) > $n)
        {
            $lines = array_slice($lines, 0, $n);
            $lines[] = self::ell((string) array_pop($lines), $px, $face, $w);
        }
        $out = array();
        foreach ($lines as $l)
            $out[] = self::cut($l, $px, $face, $w);
        return $out;
    }

    // --- Components.

    // The id of a component: $o['id'] (with $sfx), else one of its own only
    // in a test.
    /**
     * @param array<string, mixed> $o
     * @param string $sfx
     * @return string|null
     */
    private static function id($o, $sfx = '')
    {
        if (isset($o['id']))
            return $o['id'] . $sfx;
        return self::$trace === null ? null : 'mk' . ++self::$n . $sfx;
    }

    // The lines of a text $s of text(): one, cut to $o['w'], or wrapped in $n.
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $n
     * @param array<string, mixed> $o
     * @return list<string>
     */
    private static function lines($s, $px, $face, $n, $o)
    {
        if (isset($o['lines']) && !isset($o['w']))
            mel_log("kit: text '" . mb_substr($s, 0, 40, 'UTF-8') . "': lines without w, one line");
        if (!isset($o['w']))
            return array($s);
        if ($n > 1)
            return self::wrap($s, $px, $face, (int) $o['w'], $n);
        return array(self::cut($s, $px, $face, (int) $o['w']));
    }

    // A text (valid UTF-8, see utf8) with its line (mid: MEL_K_LINE_MID * $px
    // above its baseline, a little under the centre of its capitals) at $y,
    // to a pixel of the baseline, starting at $x. $o: face (MEL_K_FACE_*, default regular); w, the width
    // it may take (cut with "…"; with lines, wrapped); lines, the most lines
    // (default 1: a label each, the step $px + ls; without w logged, one
    // line); ls, line_spacing (default 0); id (of a line: id_<n> when
    // lines > 1). $s a list: its lines as given (wrapped by the caller's
    // rule: wrap_items, wrap_groups), each cut to w if given; lines unused.
    /**
     * @param string|list<string> $s
     * @param int $px
     * @param string $color
     * @param int $x
     * @param int|float $y
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function text($s, $px, $color, $x = 0, $y = 0, $o = array())
    {
        $face = isset($o['face']) ? (string) $o['face'] : MEL_K_FACE_REGULAR;
        $n = isset($o['lines']) ? max(1, (int) $o['lines']) : 1;
        $ls = isset($o['ls']) ? (int) $o['ls'] : 0;
        if (is_array($s))
        {
            $lines = array();
            foreach ($s as $l)
            {
                $l = mel_clean(self::utf8($l));
                $lines[] = isset($o['w']) ? self::cut($l, $px, $face, (int) $o['w']) : $l;
            }
        }
        else
            $lines = self::lines(mel_clean(self::utf8($s)), $px, $face, $n, $o);
        if (!$lines)
            $lines = array('');
        // The box: h - px even, so the capitals are centred in it to a pixel.
        $h = $px + 2 * (int) ceil($px / 4);
        $caps = mel_k_cap();
        $cap = isset($caps[$px]) ? $caps[$px] : 0.7135 * $px;
        $line = MEL_K_LINE_MID * $px;
        $base = (int) round($y + $line);
        // The box of that baseline, LAYOUT_FIX [device, the probe of the metric]: base = top + (h - px) / 2 +
        // round((px + cap) / 2).
        $top = $base - intval(($h - $px) / 2) - (int) round(($px + $cap) / 2);
        $step = $px + $ls;
        $more = $face !== '' ? array(GCompTtfLabelDef::font_face => $face) : array();
        $defs = array();
        $ids = array();
        $w = 0;
        foreach ($lines as $i => $l)
        {
            $lw = self::w($l, $px, $face);
            $w = max($w, $lw);
            $id = self::id($o, count($lines) > 1 ? "_$i" : '');
            // Room past the width: the text is cut here, not by the shell.
            $defs[] = mel_gc_ttf($id, mel_gc_at($lw + $px, $h, $x, $top + $i * $step), $l, $px, $color, $more);
            if ($id !== null)
                $ids[] = $id;
        }
        return array('kind' => 'text', 'defs' => $defs, 'x0' => $x, 'x1' => $x + $w,
            'top' => $base - (int) round($cap),
            'bottom' => $base + (count($lines) - 1) * $step + (int) round(MEL_K_LINE_DESC * $px),
            'mid' => $base - $line, 'cy' => $base - $line, 'caps' => true, 'ids' => $ids,
            'w' => $w, 'px' => $px, 'face' => $face, 'lines' => $lines, 'base' => $base, 'step' => $step);
    }

    // A picture of the table (an icon k_icon_*, a key k_key_*) $size px wide,
    // the centre of its strokes (mid) at ($cx, $cy), in $color (mix_color).
    // Its edges: the box of its strokes (ink). An unknown name: no component.
    // $o: id; box, its left and right those of its box, not of its strokes
    // (a button: the gap and the pad from the box of the icon, as in r5).
    /**
     * @param string $name
     * @param int $size
     * @param string $color
     * @param int|float $cx
     * @param int|float $cy
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function icon($name, $size, $color, $cx = 0, $cy = 0, $o = array())
    {
        $p = self::pic($name);
        if ($p['url'] === '')
        {
            $x = (int) round($cx);
            $y = (int) round($cy);
            return array('kind' => 'icon', 'defs' => array(), 'x0' => $x, 'x1' => $x, 'top' => $y, 'bottom' => $y,
                'mid' => $y, 'cy' => $y, 'caps' => false, 'ids' => array());
        }
        $k = $size / $p['w'];
        $mid = $p['mid'] !== null ? $p['mid'] : array($p['w'] / 2, $p['h'] / 2);
        $ink = $p['ink'] !== null ? $p['ink'] : array(0, 0, $p['w'], $p['h']);
        $ix = (int) round($cx - $mid[0] * $k);
        $iy = (int) round($cy - $mid[1] * $k);
        $img = mel_gc_image(mel_gc_at($size, (int) round($p['h'] * $k), $ix, $iy), $p['url']);
        $img[GComponentDef::specific_def][GCompImageDef::mix_color] = $color;
        $img[GComponentDef::specific_def][GCompImageDef::mix_alpha] = 255;
        $ids = array();
        $id = self::id($o);
        if ($id !== null)
        {
            $img[GComponentDef::id] = $id;
            $ids[] = $id;
        }
        $box = !empty($o['box']);
        return array('kind' => 'icon', 'defs' => array($img),
            'x0' => $box ? $ix : $ix + (int) round($ink[0] * $k),
            'x1' => $box ? $ix + $size : $ix + (int) round($ink[2] * $k),
            'top' => $iy + (int) round($ink[1] * $k), 'bottom' => $iy + (int) round($ink[3] * $k),
            'mid' => $iy + $mid[1] * $k, 'cy' => $iy + $mid[1] * $k, 'caps' => false, 'ids' => $ids);
    }

    // Components of the caller as an item: their visible box ($x, $y, $w, $h
    // in the parent; mid its centre unless $mid). In a test the components
    // without an id get one.
    /**
     * @param list<MelGcComp> $defs
     * @param int $x
     * @param int $y
     * @param int $w
     * @param int $h
     * @param int|float|null $mid
     * @return MelKitItem
     */
    public static function box($defs, $x, $y, $w, $h, $mid = null)
    {
        $ids = array();
        foreach ($defs as $i => $d)
        {
            if (!isset($d[GComponentDef::id]) && self::$trace !== null)
                $defs[$i][GComponentDef::id] = $d[GComponentDef::id] = self::id(array());
            if (isset($d[GComponentDef::id]))
                $ids[] = (string) $d[GComponentDef::id];
        }
        $m = $mid === null ? $y + $h / 2 : $mid;
        return array('kind' => 'box', 'defs' => $defs, 'x0' => $x, 'x1' => $x + $w, 'top' => $y, 'bottom' => $y + $h,
            'mid' => $m, 'cy' => $m, 'caps' => false, 'ids' => $ids);
    }

    // The item moved by ($dx, $dy): its components but those placed by a
    // sibling (base_id, base_to_prev), which move with it.
    /**
     * @param MelKitItem $it
     * @param int $dx
     * @param int $dy
     * @return MelKitItem
     */
    public static function move($it, $dx, $dy)
    {
        if (!$dx && !$dy)
            return $it;
        foreach ($it['defs'] as $i => $d)
        {
            $g = $d[GComponentDef::geom_def];
            $a = isset($g[GCompGeometryDef::align_def]) ? $g[GCompGeometryDef::align_def] : array();
            if (!empty($a[GCompAlignDef::base_id]) || !empty($a[GCompAlignDef::base_to_prev]))
                continue;
            foreach (array(GCompAlignDef::x => $dx, GCompAlignDef::y => $dy) as $k => $v)
            {
                $v += isset($a[$k]) ? (int) $a[$k] : 0;
                if ($v)
                    $a[$k] = $v;
                else
                    unset($a[$k]);
            }
            // At (0, 0) no align_def at all, as mel_gc_geom.
            if ($a)
                $g[GCompGeometryDef::align_def] = $a;
            else
                unset($g[GCompGeometryDef::align_def]);
            $it['defs'][$i][GComponentDef::geom_def] = $g;
        }
        $it['x0'] += $dx;
        $it['x1'] += $dx;
        foreach (array('top', 'bottom', 'mid', 'cy', 'base') as $k)
        {
            if (isset($it[$k]))
                $it[$k] += $dy;
        }
        return $it;
    }

    // --- Layout.

    // The gap after element $i of the $kind $name, px: $gap, or its $i-th; a
    // name of the rhythm (xs, s, m, l) its MEL_K_GAP_*. No $i-th or an
    // unknown name: 0, logged.
    /**
     * @param int|string|list<int|string> $gap
     * @param int $i
     * @param string $kind
     * @param string $name
     * @return int
     */
    private static function gap($gap, $i, $kind, $name)
    {
        if (is_array($gap))
        {
            if (!isset($gap[$i]))
            {
                mel_log("kit: $kind '$name': no gap after element $i, " . count($gap) . ' given; 0');
                return 0;
            }
            $gap = $gap[$i];
        }
        if (!is_string($gap))
            return (int) $gap;
        $t = array('xs' => MEL_K_GAP_XS, 's' => MEL_K_GAP_S, 'm' => MEL_K_GAP_M, 'l' => MEL_K_GAP_L);
        if (isset($t[$gap]))
            return $t[$gap];
        self::miss('gap', $gap);
        return 0;
    }

    /**
     * @param string $kind
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @param string $name
     * @return void
     */
    protected static function trace($kind, $items, $gap, $name)
    {
        $els = array();
        foreach ($items as $it)
            $els[] = array('ids' => $it['ids'], 'x0' => $it['x0'], 'x1' => $it['x1'], 'top' => $it['top'],
                'bottom' => $it['bottom'], 'mid' => $it['mid'], 'base' => isset($it['base']) ? $it['base'] : null);
        self::$trace[] = array('kind' => $kind, 'name' => $name, 'token' => $gap, 'els' => $els);
    }

    // The items one after another, $gap (a token: px or a name of the rhythm
    // xs, s, m, l; or a list of one per pair)
    // between the visible right of one and the left of the next. One rule of
    // the vertical for every row: its line is that of its first text (else of
    // its first item); its texts (what has a base) stand on one baseline, the
    // first of them on the line; its icons and plates have their mid on the
    // line, to a pixel. So a small text beside a large one shares its
    // baseline, and a plate with a text is centred as an icon is. $x: the
    // left of the first (default: where it is); $y: where the line of the
    // first text is set (default: where it is). $by_text: its
    // top and bottom those of its texts (the top of the capitals of the first,
    // the bottom of the last), not of all its items: a row with a text in a
    // stack, its icon or a smaller text on its line, the rhythm by the text
    // (as check_align takes the edge of such a block).
    /**
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @param int|null $x
     * @param int|float|null $y
     * @param string $name
     * @param bool $by_text
     * @return MelKitItem
     */
    public static function row($items, $gap, $x = null, $y = null, $name = '', $by_text = false)
    {
        $ref = 0;
        foreach ($items as $i => $it)
        {
            if ($it['caps'])
            {
                $ref = $i;
                break;
            }
        }
        if ($y !== null && $items)
            $items[$ref] = self::move($items[$ref], 0, (int) round($y - $items[$ref]['cy']));
        $line = $items ? $items[$ref]['mid'] : 0;
        // The baseline of the row: of its first text, set by the line.
        $base = null;
        $at = $x !== null ? $x : ($items ? $items[0]['x0'] : 0);
        foreach ($items as $i => $it)
        {
            if ($i === $ref)
                $dy = 0;
            elseif ($base !== null && isset($it['base']))
                $dy = $base - $it['base'];
            else
                $dy = (int) round($line - $it['mid']);
            $items[$i] = self::move($it, $at - $it['x0'], $dy);
            if ($base === null && isset($items[$i]['base']))
                $base = $items[$i]['base'];
            $at = $items[$i]['x1'] + ($i + 1 < count($items) ? self::gap($gap, $i, 'row', $name) : 0);
        }
        $out = self::join('row', $items);
        $out['mid'] = $line;
        if ($base !== null)
            $out['base'] = $base;
        if ($items)
        {
            $out['cy'] = $items[$ref]['cy'];
            $out['caps'] = $items[$ref]['caps'];
        }
        $texts = array();
        foreach ($by_text ? $items : array() as $it)
        {
            if ($it['caps'])
                $texts[] = $it;
        }
        if ($texts)
        {
            $out['top'] = $texts[0]['top'];
            $out['bottom'] = $texts[count($texts) - 1]['bottom'];
        }
        if (self::$trace !== null)
            self::trace('row', $items, $gap, $name);
        return $out;
    }

    // The blocks from the top down, $gap (a token, by its name of the rhythm
    // xs, s, m, l for check_align, or px; or a list of one per pair) between
    // the visible bottom of one and the top of the next (the descenders of a
    // text to the top of the capitals, the strokes of an icon, the edge of a
    // box). Under a text the gap is a step of the rhythm less than under a
    // plate for the same look: its bottom has the room of the descenders.
    // $y: the top of the first (default: where it is). Their x stay.
    /**
     * @param list<MelKitItem> $blocks
     * @param int|string|list<int|string> $gap
     * @param int|null $y
     * @param string $name
     * @return MelKitItem
     */
    public static function stack($blocks, $gap, $y = null, $name = '')
    {
        $at = $y;
        foreach ($blocks as $i => $b)
        {
            if ($at !== null)
                $blocks[$i] = self::move($b, 0, $at - $b['top']);
            $at = $blocks[$i]['bottom'] + ($i + 1 < count($blocks) ? self::gap($gap, $i, 'stack', $name) : 0);
        }
        $out = self::join('stack', $blocks);
        if ($blocks)
        {
            $out['mid'] = $blocks[0]['mid'];
            $out['cy'] = $blocks[0]['cy'];
            $out['caps'] = $blocks[0]['caps'];
            if (isset($blocks[0]['base']))
                $out['base'] = $blocks[0]['base'];
        }
        if (self::$trace !== null)
            self::trace('stack', $blocks, $gap, $name);
        return $out;
    }

    // The items set by their own x as one row (see row): the gaps between
    // them as they are, the line of the first text at $y - a line of a list
    // whose items stand in columns.
    /**
     * @param list<MelKitItem> $items
     * @param int|float $y
     * @param string $name
     * @return MelKitItem
     */
    public static function line($items, $y, $name)
    {
        $gaps = array();
        for ($i = 1; $i < count($items); $i++)
            $gaps[] = $items[$i]['x0'] - $items[$i - 1]['x1'];
        return self::row($items, $gaps, $items ? $items[0]['x0'] : 0, $y, $name);
    }

    // $it as one panel $id (no clip) at its edges, its components the
    // children in the coordinates of the panel: a part of a screen whose
    // children change_gcomps replaces under the same id (the focus of a line,
    // of a button). Its edges and its line those of $it; ids: $id and those
    // of its components (for the trace).
    /**
     * @param string $id
     * @param MelKitItem $it
     * @return MelKitItem
     */
    public static function group($id, $it)
    {
        $in = self::move($it, -$it['x0'], -$it['top']);
        $it['defs'] = array(mel_gc_panel($id, mel_gc_at($it['x1'] - $it['x0'], $it['bottom'] - $it['top'], $it['x0'],
            $it['top']), $in['defs']));
        $it['ids'] = array_merge(array($id), $it['ids']);
        $it['kind'] = 'group';
        return $it;
    }

    // The items as one: their components in order, the box of their edges.
    /**
     * @param string $kind
     * @param list<MelKitItem> $items
     * @return MelKitItem
     */
    protected static function join($kind, $items)
    {
        $out = array('kind' => $kind, 'defs' => array(), 'x0' => 0, 'x1' => 0, 'top' => 0, 'bottom' => 0,
            'mid' => 0, 'cy' => 0, 'caps' => false, 'ids' => array());
        foreach ($items as $i => $it)
        {
            $out['defs'] = array_merge($out['defs'], $it['defs']);
            $out['ids'] = array_merge($out['ids'], $it['ids']);
            foreach (array('x0' => 'min', 'x1' => 'max', 'top' => 'min', 'bottom' => 'max') as $k => $f)
                $out[$k] = $i ? $f($out[$k], $it[$k]) : $it[$k];
        }
        return $out;
    }
}
