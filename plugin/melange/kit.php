<?php
// The core of the UI kit: text, icon, row, stack over the primitives of
// gcomps.php, by the tokens of kit_tokens.php. A component takes its font size
// once: one call measures and draws, by the width model of the shell
// (kit_font.php: the sum of floor(advance * size / upem), no kerning). Every
// builder returns an item, its components and its visible edges; row and
// stack lay items out by those edges (the top of the capitals, the baseline,
// the strokes of an icon, the edge of a box), not by their boxes.
// Required by main.php after gcomps.php; calls mel_log (main.php), mel_clean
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
//             capitals and its (last) baseline, of an icon its strokes;
//   mid       the line a row aligns it by: of a text the centre of its
//             capitals (first line), of an icon of its strokes, of a row its
//             line, of a stack that of its first block;
//   cy        the point it was asked to be centred at (a text: its box top +
//             h / 2, the centre of the capitals +-0.8 px [device]);
//   caps      it is or starts with a text (a row aligns to the first such);
//   ids       the ids of its components: those given as $o['id'] (at work
//             too); in a test also the mk<n> the others get for the trace.
// A text also has w, px, face, lines, base (of its first line), step.

require_once dirname(__FILE__) . '/gcomps.php';

class MelKit
{
    // The trace of a test: null at work. A test sets array() (reset): the
    // builders give their components without an id one (mk<n>) and row and
    // stack add array('kind', 'name', 'token', 'els'): token, the gap as
    // given (a name of the rhythm xs, s, m, l or px; or a list of one per
    // pair); els, of each element its ids and its edges after the layout
    // (x0, x1, top, bottom, mid), what check_align holds to the token.
    /** @var list<array{kind: string, name: string, token: int|string|list<int|string>, els: list<array{ids: list<string>, x0: int, x1: int, top: int, bottom: int, mid: int|float}>}>|null */
    public static $trace = null;
    /** @var array{wide: string, faces: array<string, array{upem: int, avg: int, w: array<string, int>}>}|null */
    private static $font = null;
    // The logo of Melange (the icon of the plugin) in the head of a screen with no logo of a title (error_screen).
    const LOGO = 'plugin_file://icons/logo.png';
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
    private static function miss($what, $name)
    {
        self::once("$what $name", "kit: no $what '$name'");
    }

    // $msg in the log, once for $key.
    /**
     * @param string $key
     * @param string $msg
     * @return void
     */
    private static function once($key, $msg)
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
    private static function utf8($s)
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

    // A text (valid UTF-8, see utf8) with the centre of its capitals at $y,
    // starting at $x. $o: face (MEL_K_FACE_*, default regular); w, the width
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
        $top = (int) round($y - $h / 2);
        // The baseline in a box of LAYOUT_FIX [device, the probe of the metric].
        $base = $top + intval(($h - $px) / 2) + (int) round(($px + $cap) / 2);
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
            'top' => $base - (int) round($cap), 'bottom' => $base + (count($lines) - 1) * $step,
            'mid' => $base - $cap / 2, 'cy' => $top + $h / 2, 'caps' => true, 'ids' => $ids,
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
    private static function trace($kind, $items, $gap, $name)
    {
        $els = array();
        foreach ($items as $it)
            $els[] = array('ids' => $it['ids'], 'x0' => $it['x0'], 'x1' => $it['x1'], 'top' => $it['top'],
                'bottom' => $it['bottom'], 'mid' => $it['mid']);
        self::$trace[] = array('kind' => $kind, 'name' => $name, 'token' => $gap, 'els' => $els);
    }

    // The items one after another, $gap (a token: px or a name of the rhythm
    // xs, s, m, l; or a list of one per pair)
    // between the visible right of one and the left of the next, their mid on
    // the centre of the capitals of the first text (else of the first item),
    // to a pixel. $x: the left of the first (default: where it is); $y: the
    // centre the first text is set at (default: where it is). $by_text: its
    // top and bottom those of its texts (the top of the capitals of the first,
    // the baseline of the last), not of all its items: a row with a text in a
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
        $at = $x !== null ? $x : ($items ? $items[0]['x0'] : 0);
        foreach ($items as $i => $it)
        {
            $items[$i] = self::move($it, $at - $it['x0'], $i === $ref ? 0 : (int) round($line - $it['mid']));
            $at = $items[$i]['x1'] + ($i + 1 < count($items) ? self::gap($gap, $i, 'row', $name) : 0);
        }
        $out = self::join('row', $items);
        $out['mid'] = $line;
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
    // the visible bottom of one and the top of the next (a baseline to the
    // top of the capitals, the strokes of an icon, the edge of a box).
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
        }
        if (self::$trace !== null)
            self::trace('stack', $blocks, $gap, $name);
        return $out;
    }

    // The items set by their own x as one row (see row): the gaps between
    // them as they are, their lines on the centre of the capitals of the
    // first text at $y - a line of a list whose items stand in columns.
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
    private static function join($kind, $items)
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
    public static function plate($key, $x, $y, $w, $h)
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

    // $content on $plate: the edges of the plate, the line of the content
    // (mid, caps); cy the centre of the plate.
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
        $out['cy'] = ($plate['top'] + $plate['bottom']) / 2;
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
    private static function state($kind, $state, $known)
    {
        if ($state === '' || in_array($state, $known, true))
            return $state;
        self::once("$kind state $state", "kit: $kind: no state '$state', none");
        return '';
    }

    // A pill button MEL_K_BTN_H high: the icon $icon (k_icon_*,
    // MEL_K_ICON_BUTTON; '' none) -MEL_K_ICON_GAP_BUTTON- the label
    // (MEL_K_PX_ROW) between the pads MEL_K_BTN_PAD, the pad and the gap
    // from the box of the icon, not its strokes (r5); the left of the plate at
    // $x, its centre and the capitals at $y. $state: '' on the surface (btn),
    // focus white on the accent (btn_on), off (disabled) text 3 on the
    // surface; one geometry for all three, so a screen changes the state by
    // the children of a panel of the same id (group). $o['w']: its least
    // width, the content centred in it (a button whose label changes keeps
    // its width). The label is never cut: wider than $o['w'], logged and set
    // whole.
    /**
     * @param string $label
     * @param string $icon
     * @param string $state
     * @param int $x
     * @param int|float $y
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function button($label, $icon, $state = '', $x = 0, $y = 0, $o = array())
    {
        // Rounded once here: text and row would each round a half pixel again.
        $y = (int) round($y);
        $state = self::state('button', $state, array('focus', 'off'));
        $fg = $state === 'off' ? MEL_K_C_TEXT3 : ($state === 'focus' ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1);
        $c = self::text($label, MEL_K_PX_ROW, $fg, 0, $y);
        if ($icon !== '')
            $c = self::row(array(self::icon($icon, MEL_K_ICON_BUTTON, $fg, 0, 0, array('box' => true)), $c),
                MEL_K_ICON_GAP_BUTTON, 0, $y, 'button');
        $cw = $c['x1'] - $c['x0'];
        $w = $cw + 2 * MEL_K_BTN_PAD;
        $min = isset($o['w']) ? (int) $o['w'] : 0;
        if ($min && $w > $min)
            mel_log("kit: button '$label' is $w px wide, more than $min");
        $w = max($w, $min);
        $c = self::move($c, $x + intval(($w - $cw) / 2) - $c['x0'], 0);
        $p = self::plate($state === 'focus' ? 'btn_on' : 'btn', $x, $y - intval(MEL_K_BTN_H / 2), $w, MEL_K_BTN_H);
        return self::on('button', $p, $c);
    }

    // A chip MEL_K_CHIP_H high: $text (MEL_K_PX_CAPTION) in the colour of
    // $kind, ok («main») or warn («needs a key»), on its tint (chip_ok,
    // chip_warn), pads MEL_K_CHIP_PAD; the left at $x, the plate and the
    // capitals centred at $y. Another $kind: the text in text 2 with no plate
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
        $t = self::text($text, MEL_K_PX_CAPTION, $fg, $x + MEL_K_CHIP_PAD, $y);
        $top = $y - intval(MEL_K_CHIP_H / 2);
        $w = $t['x1'] - $t['x0'] + 2 * MEL_K_CHIP_PAD;
        $p = $known ? self::plate("chip_$kind", $x, $top, $w, MEL_K_CHIP_H) : self::box(array(), $x, $top, $w, MEL_K_CHIP_H);
        return self::on('chip', $p, $t);
    }

    // The plates b2 k_badge_<id> of $ids (which ids: the caller; the plates
    // of one picture, the subtitles of the language column) in a row
    // MEL_K_PLATE_GAP apart, each as wide as its picture (mel_k_pic()); the
    // left at $x, their centre at $y. An unknown id: logged, left out.
    /**
     * @param list<string> $ids
     * @param int $x
     * @param int|float $y
     * @param string $name
     * @return MelKitItem
     */
    public static function badges($ids, $x = 0, $y = 0, $name = 'badges')
    {
        $y = (int) round($y);
        $items = array();
        foreach ($ids as $id)
        {
            $p = self::pic("k_badge_$id");
            if ($p['url'] !== '')
                $items[] = self::box(array(mel_gc_image(mel_gc_at($p['w'], $p['h'], 0, 0), $p['url'])), 0, 0, $p['w'], $p['h']);
        }
        $out = $items ? self::row($items, MEL_K_PLATE_GAP, $x, $y, $name) : self::box(array(), $x, $y, 0, 0);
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
    // the left at $x, the centre at $y. An unknown id: logged, nothing, 0 wide
    // at $x.
    /**
     * @param string $id
     * @param int $x
     * @param int|float $y
     * @param int $w
     * @return MelKitItem
     */
    public static function b2($id, $x = 0, $y = 0, $w = 0)
    {
        $y = (int) round($y);
        $g = self::pic("k_glyph_$id");
        if ($g['url'] === '')
            return self::box(array(), $x, $y, 0, 0);
        $w = max($w, $g['w']);
        $top = $y - intval(MEL_K_PLATE_H / 2);
        $gx = $x + intval(($w - $g['w']) / 2);
        $gy = $y - intval($g['h'] / 2);
        $out = self::join('b2', array(self::plate('badge', $x, $top, $w, MEL_K_PLATE_H),
            self::box(array(mel_gc_image(mel_gc_at($g['w'], $g['h'], $gx, $gy), $g['url'])), $gx, $gy, $g['w'], $g['h'])));
        $out['mid'] = $out['cy'] = $y;
        return $out;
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
    // $x, the plate and the capitals centred at $y. The height of capitals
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
        $t = self::text($text, MEL_K_PX_BADGE, MEL_K_C_TEXT1, $x + MEL_K_PLATE_PAD, $y,
            array('face' => MEL_K_FACE_CONDENSED));
        $p = self::plate('badge', $x, $y - intval(MEL_K_PLATE_H / 2), $t['x1'] - $t['x0'] + 2 * MEL_K_PLATE_PAD,
            MEL_K_PLATE_H);
        return self::on('badge_text', $p, $t);
    }

    // The line of a group of a list (the tier "Не подтверждены" of the list of releases): $label (MEL_K_PX_ROW,
    // text 1) -s- $count (MEL_K_PX_SECONDARY, text 2) -s- the chevron MEL_K_ICON_GROUP in text 2, down when the group
    // is folded, up when $open; the left at $x, the centre of the capitals of the label at $y; nothing at the right.
    // $on: on the plate of the focus (the caller's, as of a row), white and on_accent2.
    /**
     * @param string $label
     * @param string $count
     * @param bool $open
     * @param bool $on
     * @param int $x
     * @param int|float $y
     * @return MelKitItem
     */
    public static function group_line($label, $count, $open, $on, $x = 0, $y = 0)
    {
        $c2 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2;
        return self::row(array(self::text($label, MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1),
            self::text($count, MEL_K_PX_SECONDARY, $c2),
            self::icon($open ? 'k_icon_chevron-up' : 'k_icon_chevron-down', MEL_K_ICON_GROUP, $c2)), 's', $x,
            (int) round($y), 'group');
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
            $c = self::row(array(self::text('P+', MEL_K_PX_KEY, MEL_K_C_TEXT1),
                self::text("P\xE2\x88\x92", MEL_K_PX_KEY, MEL_K_C_TEXT1)), MEL_K_KEY_GAP, $x + MEL_K_KEY_PAD, $y, 'key');
            $w = $c['x1'] - $c['x0'] + 2 * MEL_K_KEY_PAD;
        }
        elseif ($key === 'lr')
        {
            $c = self::row(array(self::icon('k_icon_chevron-left', MEL_K_ICON_PANEL_CHEVRON, MEL_K_C_TEXT1),
                self::icon('k_icon_chevron-right', MEL_K_ICON_PANEL_CHEVRON, MEL_K_C_TEXT1)), MEL_K_KEY_GAP,
                $x + MEL_K_KEY_PAD, $y, 'key');
            $w = $c['x1'] - $c['x0'] + 2 * MEL_K_KEY_PAD;
        }
        else
        {
            $size = $key === 'k_key_info' ? MEL_K_ICON_INFO : MEL_K_ICON_MENU;
            $c = self::icon($key, $size, MEL_K_C_TEXT1, $x + MEL_K_KEY_W / 2, $top + MEL_K_KEY_H / 2);
            $w = MEL_K_KEY_W;
        }
        return self::on('key', self::plate('key', $x, $top, $w, MEL_K_KEY_H), $c);
    }

    // The hint line: for each array(key, label) of $items the key (see key)
    // -MEL_K_KEY_LABEL- its label (MEL_K_PX_HINT, text 2) -MEL_K_HINT_GAP-
    // the next; the left at $x, the line at $y.
    /**
     * @param list<array{string, string}> $items
     * @param int|null $x
     * @param int|float|null $y
     * @param string $name
     * @return MelKitItem
     */
    public static function hint($items, $x = null, $y = null, $name = 'hint')
    {
        if ($y !== null)
            $y = (int) round($y);
        $parts = array();
        $gaps = array();
        foreach ($items as $it)
        {
            $parts[] = self::key($it[0]);
            $parts[] = self::text($it[1], MEL_K_PX_HINT, MEL_K_C_TEXT2);
            $gaps[] = MEL_K_KEY_LABEL;
            $gaps[] = MEL_K_HINT_GAP;
        }
        return self::row($parts, $gaps, $x, $y, $name);
    }

    // The sort tabs (the colour keys of the remote), MEL_K_TAB_GAP from plate
    // to plate; the left of the first plate at $x, the centre at $y. A tab of
    // $tabs: key, its colour key (red, green, yellow, blue; '' or another: no
    // dot, another logged), a dot MEL_K_KEY_DOT -MEL_K_KEY_DOT_GAP- label as
    // given (MEL_K_PX_ROW) -MEL_K_ICON_GAP_SORT- the arrow MEL_K_ICON_SORT
    // (down; up: up true) between the pads MEL_K_TAB_PAD; state: '' text 2,
    // no plate, no arrow; on (the sort of the list) text 1 on the plate sort;
    // focus white on the accent (tab_on). Only the selected has the arrow, but
    // every tab keeps its room (MEL_K_ICON_GAP_SORT + MEL_K_ICON_SORT after the
    // label, then MEL_K_TAB_PAD), so the tabs stay where they are when the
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
        foreach ($tabs as $t)
            $items[] = self::tab($t);
        $out = $items ? self::row($items, MEL_K_TAB_GAP, $x, $y, $name)
            : self::box(array(), $x !== null ? $x : 0, $y !== null ? $y : 0, 0, 0);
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
            $parts[] = self::plate("key_{$t['key']}", 0, -intval(MEL_K_KEY_DOT / 2), MEL_K_KEY_DOT, MEL_K_KEY_DOT);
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
            $parts[] = self::icon($icon, MEL_K_ICON_SORT, $fg, 0, 0, array('box' => true));
        $c = self::row($parts, $gaps, MEL_K_TAB_PAD, 0, 'tab');
        $top = -intval(MEL_K_TAB_H / 2);
        // No arrow: its room stays, the tabs do not move.
        $w = $c['x1'] + ($state !== '' || $own ? 0 : MEL_K_ICON_GAP_SORT + MEL_K_ICON_SORT) + MEL_K_TAB_PAD;
        $p = $state === '' ? self::box(array(), 0, $top, $w, MEL_K_TAB_H)
            : self::plate($state === 'focus' ? 'tab_on' : 'sort', 0, $top, $w, MEL_K_TAB_H);
        return self::on('tab', $p, $c);
    }

    // A bar of $role, $w x $h at ($x, $y); its edges the box:
    //   progress, info: done $share of the width (at least MEL_K_BAR_MIN when
    //     $share > 0) in MEL_K_C_BAR_DONE (info: MEL_K_C_BAR_INFO), the rest
    //     MEL_K_C_BAR_REST; $o['edge']: a line MEL_K_C_BAR_EDGE 1 px over it;
    //   scroll: the track MEL_K_C_SCROLL_TRACK and the thumb
    //     MEL_K_C_SCROLL_THUMB, $o['part'] of the height (default all, at
    //     least MEL_K_THUMB_MIN), at $share of the way down;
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
    public static function bar($role, $x, $y, $w, $h, $share = 0, $o = array())
    {
        $roles = array('progress' => MEL_K_C_BAR_DONE, 'info' => MEL_K_C_BAR_INFO, 'scroll' => '', 'ring' => '',
            'wait' => '');
        if (!isset($roles[$role]))
            self::miss('bar', $role);
        if ($w <= 0 || $h <= 0 || !isset($roles[$role]))
            return self::box(array(), $x, $y, 0, 0);
        if ($role === 'ring')
        {
            $out = self::plate('ring', $x - MEL_K_RING_W, $y - MEL_K_RING_W, $w + 2 * MEL_K_RING_W, $h + 2 * MEL_K_RING_W);
            $out['kind'] = 'bar';
            return $out;
        }
        $id = isset($o['id']) ? (string) $o['id'] : null;
        $s = max(0, min(1, (float) $share));
        if ($role === 'wait')
        {
            $parts = array(self::plate('bar_wait', $x, $y, $w, $h));
            if ($s > 0)
                $parts[] = self::plate('bar_wait_on', $x, $y, (int) round($w * $s), $h);
            $out = self::join('bar', $parts);
            $out['mid'] = $out['cy'] = $y + $h / 2;
            return $out;
        }
        $d = array();
        $top = $y;
        if ($role === 'scroll')
        {
            $part = isset($o['part']) ? max(0, min(1, (float) $o['part'])) : 1;
            $th = min($h, max(MEL_K_THUMB_MIN, (int) round($h * $part)));
            $d[] = mel_gc_rect(mel_gc_at($w, $h, $x, $y), MEL_K_C_SCROLL_TRACK);
            $d[] = mel_gc_rect(mel_gc_at($w, $th, $x, $y + (int) round(($h - $th) * $s)), MEL_K_C_SCROLL_THUMB, $id);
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
        return $out;
    }

    // --- Blocks of a screen: the data ready (the screen takes them from the tile, the card, the settings), the
    // block lays them out by the rhythm.

    // The block of facts of the info panel and the own card (r5 facts), from the top down by stack: the plates of
    // the ratings (MEL_K_RATING_H) -s- the line of facts (MEL_K_PX_SECONDARY, text 2) -s- the line of the people
    // (its label text 3 -MEL_K_CAST_GAP- the names text 2) -m- the description (MEL_K_PX_DESCRIPTION, text 1).
    // No ratings and no age: no line of plates; no line of facts, of the people or no description: no such block,
    // the gaps of the others stay. The strings of the lists are taken after mel_clean, the empty ones dropped. $d:
    //   ratings   list of array(kind, name, value), the rates of mel_catv_fact_parts (not the output of
    //             mel_catv_facts: its entries text and age are skipped here): kind kp (MEL_K_RATING_KP_W wide), imdb
    //             (MEL_K_RATING_IMDB_W), another (by its text); the name text 2 MEL_K_RATING_PAD from the left,
    //             the value text 1 as far from the right, a plate wider when they do not fit so;
    //   age       the age mark ('' none), centred on a plate MEL_K_RATING_AGE_W, MEL_K_RATING_AGE_GAP after
    //             the ratings (MEL_K_RATING_GAP between them);
    //   facts     the parts of the line (year, length, …: list of strings), " · " between them, then the
    //   genres, countries  (lists, ", " between). Wider than $w: the countries but the first go, then all of
    //             them, then the genres but the first (mel_catv_genre_line), then the end is cut with "…";
    //   people_label, people  the label (the directors of a film «Режиссёр», the cast of a series «В ролях»; ''
    //             or none: the names alone, from the left) and the names: those after the first that do not fit
    //             $w go whole, the first is cut; no names: no line;
    //   desc      the description.
    // $w: the width of the lines of facts and people. $o: x, the left (default 0); y, the top of the block (default
    // 0); desc_w, the width of the description (default $w); desc_lines, its most lines (default 3; the info
    // panel passes 4 without people: owner), the last cut with "…"; desc_step, its step (default
    // MEL_K_STEP_INFO_DESC, the card MEL_K_STEP_CARD_DESC). The edges: the top of the plates (else of the
    // capitals of the first line), the baseline of the last line.
    /**
     * @param array{ratings?: list<array{string, string, string}>, age?: string, facts?: list<string>, genres?: list<string>, countries?: list<string>, people_label?: string, people?: list<string>, desc?: string} $d
     * @param int $w
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function facts($d, $w, $o = array())
    {
        $x = isset($o['x']) ? (int) $o['x'] : 0;
        $px = MEL_K_PX_SECONDARY;
        $blocks = array();
        $gaps = array();
        $plates = self::ratings(isset($d['ratings']) ? $d['ratings'] : array(), isset($d['age']) ? (string) $d['age'] : '',
            $x);
        if ($plates !== null)
            $blocks[] = $plates;
        $line = self::facts_line(self::strings($d, 'facts'), self::strings($d, 'genres'), self::strings($d, 'countries'),
            $w);
        if ($line !== '')
            $blocks[] = self::text($line, $px, MEL_K_C_TEXT2, $x, 0, array('w' => $w));
        $names = self::strings($d, 'people');
        if ($names)
        {
            $parts = array();
            $room = $w;
            $label = isset($d['people_label']) ? mel_clean(self::utf8((string) $d['people_label'])) : '';
            if ($label !== '')
            {
                $parts[] = self::text($label, $px, MEL_K_C_TEXT3, $x);
                $room -= $parts[0]['x1'] - $parts[0]['x0'] + MEL_K_CAST_GAP;
            }
            // The names that fit whole, one at least (the widths add up: no kerning).
            $sep = self::w(', ', $px);
            $sum = -$sep;
            $keep = 0;
            foreach ($names as $k => $nm)
            {
                $sum += $sep + self::w($nm, $px);
                if ($k && $sum > $room)
                    break;
                $keep = $k + 1;
            }
            $parts[] = self::text(implode(', ', array_slice($names, 0, $keep)), $px, MEL_K_C_TEXT2, 0, 0,
                array('w' => max(0, $room)));
            $blocks[] = self::row($parts, MEL_K_CAST_GAP, $x, null, 'people');
        }
        foreach ($blocks as $i => $b)
        {
            if ($i)
                $gaps[] = 's';
        }
        $n = isset($o['desc_lines']) ? (int) $o['desc_lines'] : 3;
        $desc = isset($d['desc']) ? trim((string) $d['desc']) : '';
        if ($desc !== '' && $n > 0)
        {
            $step = isset($o['desc_step']) ? (int) $o['desc_step'] : MEL_K_STEP_INFO_DESC;
            $blocks[] = self::text($desc, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT1, $x, 0, array('lines' => $n,
                'w' => isset($o['desc_w']) ? (int) $o['desc_w'] : $w, 'ls' => $step - MEL_K_PX_DESCRIPTION));
            if (count($blocks) > 1)
                $gaps[] = 'm';
        }
        $y = isset($o['y']) ? (int) $o['y'] : 0;
        $out = $blocks ? self::stack($blocks, $gaps, $y, 'facts') : self::box(array(), $x, $y, 0, 0);
        $out['kind'] = 'facts';
        return $out;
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

    // The line of plates of facts at $x (see facts); null without ratings and age.
    /**
     * @param list<array{string, string, string}> $ratings
     * @param string $age
     * @param int $x
     * @return MelKitItem|null
     */
    private static function ratings($ratings, $age, $x)
    {
        $min = array('kp' => MEL_K_RATING_KP_W, 'imdb' => MEL_K_RATING_IMDB_W);
        $items = array();
        $gaps = array();
        foreach ($ratings as $r)
        {
            // The entries text and age of mel_catv_facts are not ratings: «Сериал · 2008» is no plate.
            if ($r[0] === 'text' || $r[0] === 'age')
                continue;
            $items[] = self::rating($r[1], $r[2], isset($min[$r[0]]) ? $min[$r[0]] : 0);
            $gaps[] = MEL_K_RATING_GAP;
        }
        if ($age !== '')
        {
            if ($gaps)
                $gaps[count($gaps) - 1] = MEL_K_RATING_AGE_GAP;
            $items[] = self::rating($age, '', MEL_K_RATING_AGE_W);
        }
        if (!$items)
            return null;
        return self::row($items, $gaps, $x, null, 'ratings');
    }

    // A plate of a rating MEL_K_RATING_H high (the ring rating), at x 0 centred at 0, at least $min wide: $name
    // text 2 MEL_K_RATING_PAD from the left and $value text 1 as far from the right (MEL_K_PX_RATING); no
    // $value: $name centred (the age), MEL_K_RATING_AGE_PAD a side at least.
    /**
     * @param string $name
     * @param string $value
     * @param int $min
     * @return MelKitItem
     */
    private static function rating($name, $value, $min)
    {
        $px = MEL_K_PX_RATING;
        $n = self::text($name, $px, MEL_K_C_TEXT2);
        $c = array($n);
        if ($value !== '')
        {
            $v = self::text($value, $px, MEL_K_C_TEXT1);
            $w = max($min, self::w("$name $value", $px) + 2 * MEL_K_RATING_PAD);
            $c[] = self::move($v, $w - MEL_K_RATING_PAD - $v['x1'], 0);
            $c[0] = self::move($n, MEL_K_RATING_PAD, 0);
        }
        else
        {
            $w = max($min, $n['x1'] + 2 * MEL_K_RATING_AGE_PAD);
            $c[0] = self::move($n, intval(($w - $n['x1']) / 2), 0);
        }
        $t = self::join('rating', $c);
        $t['mid'] = $n['mid'];
        $t['caps'] = true;
        return self::on('rating', self::plate('rating', 0, -intval(MEL_K_RATING_H / 2), $w, MEL_K_RATING_H), $t);
    }

    // The line of facts of facts: $parts, the genres and the countries, " · " between, fitted to $w by what goes
    // (see facts); the last try as is (text cuts it).
    /**
     * @param list<string> $parts
     * @param list<string> $genres
     * @param list<string> $countries
     * @param int $w
     * @return string
     */
    private static function facts_line($parts, $genres, $countries, $w)
    {
        $line = '';
        foreach (array(array($genres, $countries), array($genres, array_slice($countries, 0, 1)), array($genres, array()),
            array(array_slice($genres, 0, 1), array())) as $v)
        {
            $line = implode(' · ', array_filter(array_merge($parts, array(implode(', ', $v[0]), implode(', ', $v[1]))),
                'strlen'));
            if (self::w($line, MEL_K_PX_SECONDARY) <= $w)
                break;
        }
        return $line;
    }

    // The list of sources of the settings on the TV (r5 sources_list), by stack: the caption $o['title']
    // (MEL_K_PX_CAPTION, text 3; '' or none: no caption) -s- the lines of $items one under another, MEL_K_STEP_SETUP
    // apart (a chip MEL_K_CHIP_H and the gap s), the last one $o['more'] («и ещё 2»; '' or none: none) with the
    // icon k_icon_ellipsis. Which sources, in which order (the main one first, up to three) and the words: the
    // screen's; the list draws them. A line of $items (its keys do not matter, the lines go in its order): icon,
    // the kind (k_icon_*, MEL_K_ICON_SETUP_SOURCE, text 2, its box) -MEL_K_ICON_GAP_SETUP_SOURCE- name
    // (MEL_K_PX_SECONDARY, text 1) and detail (« · » before it, text 2; optional: «Debrid · Real-Debrid», as the
    // lines of the page) -MEL_K_CHIP_BEFORE- the chips, array(text, kind) of chip, MEL_K_CHIP_GAP apart
    // (optional); all on the centre of the capitals of the name. $w: the width of a line (0: not cut), the detail
    // cut with "…" first, then the name with no detail. $o: x, the left of the caption and of the icons (default
    // 0); y, the top of the block (default 0); title, more. The edges: the top of the capitals of the caption
    // (else the visible top of the first line: of the main one its chip, as r5), the visible bottom of the last
    // line.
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
            $blocks[] = self::text((string) $o['title'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $x);
        $lines = array();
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
            $name = self::text($s['name'], $px, MEL_K_C_TEXT1, 0, 0, $w > 0 ? array('w' => max(0, $room)) : array());
            $parts = array(self::icon($s['icon'], MEL_K_ICON_SETUP_SOURCE, MEL_K_C_TEXT2, 0, 0, array('box' => true)), $name);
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
            $lines[] = self::row($parts, $gaps, $x, $i * MEL_K_STEP_SETUP, "source $i");
        }
        if ($more !== '')
            $lines[] = self::row(array(self::icon('k_icon_ellipsis', MEL_K_ICON_SETUP_SOURCE, MEL_K_C_TEXT3, 0, 0,
                array('box' => true)), self::text($more, $px, MEL_K_C_TEXT2)), MEL_K_ICON_GAP_SETUP_SOURCE, $x,
                count($lines) * MEL_K_STEP_SETUP, 'more');
        if ($lines)
            $blocks[] = self::join('lines', $lines);
        $out = $blocks ? self::stack($blocks, 's', isset($o['y']) ? (int) $o['y'] : 0, 'sources')
            : self::box(array(), $x, isset($o['y']) ? (int) $o['y'] : 0, 0, 0);
        $out['kind'] = 'sources';
        return $out;
    }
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
    //             unchecked square text 3 off focus), MEL_K_ICON_PANEL by its box -MEL_K_ICON_GAP_PANEL- the label;
    //   detail    after the label « · detail» in text 2 («Debrid · Real-Debrid»), cut first;
    // on the right, as far from the right edge, one of: value (text 2) -xs- the chevron › MEL_K_ICON_PANEL_CHEVRON
    // when chevron (a submenu); count (MEL_K_PX_CAPTION, text 3: «6» balancers of a voice); picked, the chosen one
    // (k_icon_check MEL_K_ICON_PANEL), before it -s- the direction way (an icon, MEL_K_ICON_SORT). The label and its
    // detail are cut with "…" MEL_K_GAP_M before the right part. Edges: the box of the line.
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
            $parts[] = self::plate('panel_row_on', MEL_K_PANEL_INSET, $y, MEL_K_PANEL_W - 2 * MEL_K_PANEL_INSET, $h);
        // The right part, set from the right edge of the content.
        $right = array();
        $rgap = array();
        if ($state === 'move')
            $right[] = self::icon('k_icon_arrow-up-down', MEL_K_ICON_PANEL_MOVE, $fg2, 0, 0, array('box' => true));
        elseif (!empty($r['picked']))
        {
            if (isset($r['way']) && $r['way'] !== '')
            {
                $right[] = self::icon($r['way'], MEL_K_ICON_SORT, $fg2, 0, 0, array('box' => true));
                $rgap[] = MEL_K_GAP_S;
            }
            $right[] = self::icon('k_icon_check', MEL_K_ICON_PANEL, $fg, 0, 0, array('box' => true));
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
                $right[] = self::icon('k_icon_chevron-right', MEL_K_ICON_PANEL_CHEVRON, $fg2, 0, 0, array('box' => true));
            else
                $rgap = array();
        }
        $edge = $cx1;
        if ($right)
        {
            // Its width first: row sets it from its left, and the trace has it where it stands.
            $rw = array_sum($rgap);
            foreach ($right as $it)
                $rw += $it['x1'] - $it['x0'];
            $parts[] = self::row($right, $rgap, $cx1 - $rw, $cy, 'panel row right');
            $edge = $cx1 - $rw - MEL_K_GAP_M;
        }
        $left = array();
        if (isset($r['check']))
            $left[] = self::icon($r['check'] ? 'k_icon_square-check' : 'k_icon_square', MEL_K_ICON_PANEL,
                $r['check'] ? $fg : $fg3, 0, 0, array('box' => true));
        elseif (isset($r['icon']) && $r['icon'] !== '')
            $left[] = self::icon($r['icon'], MEL_K_ICON_PANEL, $fg, 0, 0, array('box' => true));
        $gaps = $left ? array(MEL_K_ICON_GAP_PANEL) : array();
        $lx = $cx0 + ($left ? MEL_K_ICON_PANEL + MEL_K_ICON_GAP_PANEL : 0);
        $room = max(0, $edge - $lx);
        $label = self::text($r['label'], MEL_K_PX_ROW, $fg, 0, 0, array('w' => $room));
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
        $parts[] = self::row($left, $gaps, $cx0, $cy, 'panel row');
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

    // The head of a panel: the title (MEL_K_PX_PANEL_HEAD, text 1) with the centre of its capitals at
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
            return self::text($title, MEL_K_PX_PANEL_HEAD, MEL_K_C_TEXT1, $cx0, $y, array('w' => $w));
        $b = self::icon('k_icon_chevron-left', MEL_K_ICON_PANEL_BACK, MEL_K_C_TEXT2);
        $t = self::text($title, MEL_K_PX_PANEL_HEAD, MEL_K_C_TEXT1, 0, 0,
            array('w' => max(0, $w - ($b['x1'] - $b['x0']) - MEL_K_GAP_S)));
        return self::row(array($b, $t), 's', $cx0, $y, 'panel head');
    }

    // The line «Готово» of a check list as the group $id: the button $label (k_icon_check; $state '' or focus, see
    // button) MEL_K_GAP_XS left of the content (r5), its centre at $cy; on the same line $count (MEL_K_PX_CAPTION, text
    // 3: «Выбрано: 2 из 9»; '' none) to the right edge of the content. Edges: those of the button and the count.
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
        $b = self::button($label, 'k_icon_check', $state, $cx0 - MEL_K_GAP_XS, $cy);
        $parts = array($b);
        if ($count !== '')
        {
            $c = self::text($count, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, 0, $cy);
            $parts[] = self::move($c, MEL_K_PANEL_W - $cx0 - $c['x1'], 0);
        }
        $it = self::join('panel_done', $parts);
        $it['mid'] = $b['mid'];
        $it['cy'] = $b['cy'];
        $it['caps'] = true;
        return self::group($id, $it);
    }

    // The side panel V2 over a screen (r5 panel, r6 sub_panel) from the top down by stack: the head (panel_head)
    // [-s- sub] -l- (after sub -m-) the groups of lines, -s- a rule (MEL_K_C_LINE, 1 px) -s- between them; the last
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
    //   text    a panel of texts, no groups: the texts with no cursor (panel_text) -l- under the head;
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
            $blocks[] = self::text($sub, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, $cx0, 0, array('w' => $W - 2 * $cx0));
            $gaps[] = 's';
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
                $gaps[] = $sub !== '' ? 'm' : 'l';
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
            $gaps[] = 'l';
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
            $blocks[] = self::text((string) $v['note'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $cx0, 0, array('w' => $W - 2 * $cx0,
                'lines' => 2, 'ls' => MEL_K_STEP_PANEL_NOTE - MEL_K_PX_CAPTION));
            $gaps[] = 'm';
        }
        // The first block stays: the head is set by its line.
        $body = self::stack($blocks, array_slice($gaps, 0, max(0, count($blocks) - 1)), null, 'panel');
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
            $bar = self::bar('scroll', $W - MEL_K_GAP_XS - MEL_K_PANEL_SCROLL_W, 0, MEL_K_PANEL_SCROLL_W,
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
    // wrapped in 2 lines a step MEL_K_STEP_PANEL_TEXT (more: the second ends with "…"), -m- between them; as many whole
    // ones as fit MEL_K_PANEL_TEXT_H from the top of the capitals of the first to the last baseline (one at least),
    // what does not fit whole is of the next page. The last page is full: it ends with the last text. More than a
    // page: the scroll bar (bar scroll, as that of the list, MEL_K_PANEL_TEXT_H high) with its thumb at the page.
    // -> it, the group {$p}_text (the panel wide, MEL_K_PANEL_TEXT_H high whatever the page: a key changes the page by
    // its children; its top the top of the capitals of the first text, its bottom of a single page the last baseline);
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
            $its[] = self::text($s, MEL_K_PX_SECONDARY, MEL_K_C_TEXT1, $cx0, 0, array('w' => $W - 2 * $cx0, 'lines' => 2,
                'ls' => MEL_K_STEP_PANEL_TEXT - MEL_K_PX_SECONDARY));
            $at[] = $at[$i] + $its[$i]['bottom'] - $its[$i]['top'] + MEL_K_GAP_M;
        }
        // The first text of the last page: the rest fits from it.
        for ($max = 0; $max < $n - 1 && $at[$n] - MEL_K_GAP_M - $at[$max] > $H; $max++);
        $top = max(0, min($top, $max));
        for ($end = $top + 1; $end < $n && $at[$end + 1] - MEL_K_GAP_M - $at[$top] <= $H; $end++);
        for ($up = $top; $up > 0 && $at[$top] - MEL_K_GAP_M - $at[$up - 1] <= $H; $up--);
        $parts = array(self::box(array(), 0, 0, $W, $H));
        if ($n)
            $parts[] = self::stack(array_slice($its, $top, $end - $top), 'm', 0, 'panel text');
        if ($max > 0)
            $parts[] = self::bar('scroll', $W - MEL_K_GAP_XS - MEL_K_PANEL_SCROLL_W, 0, MEL_K_PANEL_SCROLL_W, $H,
                $at[$top] / $at[$max], array('part' => ($at[$end] - $at[$top]) / $at[$n], 'id' => "{$p}_thumb"));
        $it = self::group("{$p}_text", self::join('panel_text', $parts));
        // Its visible bottom: that of the last text of a single page (no bar down to the end of the page).
        if (!$max && $n)
            $it['bottom'] = $it['top'] + $at[$n] - MEL_K_GAP_M;
        return array('it' => $it, 'top' => $top, 'up' => $top > 0 ? min($up, $top - 1) : 0,
            'down' => min($end, $max));
    }

    // --- The own dialog and the wait window over a screen (stage 6b-1): the builders. The keys, the state and the
    // ticks: kit_dlg.php. Coordinates of the screen.

    // The own dialog (r6 D1-D3; owner 19.11: the buttons in a line on the left, under the text): the shade {id}_dim
    // (MEL_K_C_SCRIM, one for all the screens) over the screen and the window {id}_win, MEL_K_DIALOG_W wide, centred on
    // the screen: the plate dialog and over it its outline dialog_line. In it from the top down by stack, -l- from its
    // top: the head {id}_head, the title (MEL_K_PX_STATUS_TITLE, text 1, 2 lines a step MEL_K_STEP_DIALOG_TITLE) after
    // the icon (MEL_K_ICON_DIALOG, its box at MEL_K_DIALOG_PAD -MEL_K_ICON_GAP_DIALOG- the title, on the centre of the
    // capitals of its first line; the rhythm goes by the title, the icon stands over it, as r6) -m- the text {id}_text
    // (MEL_K_PX_DESCRIPTION, text 2, 3 lines a step MEL_K_STEP_DIALOG_TEXT) -l- the buttons {id}_b0, {id}_b1, …
    // (button, MEL_K_DIALOG_BTN_GAP apart, from MEL_K_DIALOG_PAD) -l- the bottom of the window. The text and what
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
            $blocks[] = self::wide("{$f['p']}_text", self::text($text, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, $f['tx'], 0,
                array('w' => $f['tw'], 'lines' => 3, 'ls' => MEL_K_STEP_DIALOG_TEXT - MEL_K_PX_DESCRIPTION)), $f['tx'],
                $f['W'] - MEL_K_DIALOG_PAD);
            $gaps[] = 'm';
        }
        return self::framed($f, $blocks, $gaps);
    }

    // The wait window over a screen (owner 19.11: the wait of a screen of ours is a window over it; owner 27.11.2026,
    // frames P1: the bar is the main thing, nothing wraps): the frame of the dialog (see dialog: the shade, the window,
    // the head, the buttons), its title one line, and on its line at the right pad the time {id}_time
    // (MEL_K_PX_SECONDARY, text 3: «прошло 25 с»; the title cut MEL_K_GAP_M before it). Under the head by stack:
    //   -m- the facts {id}_facts (MEL_K_PX_SECONDARY, text 3: «Джентльмены (2019) · 4K · Remux · 24.2 ГБ»; '' or
    //       none: no block);
    //   -l- (with no facts -m-) the stage {id}_stage: the stage on the left («Буфер»), the count at the right pad
    //       («28 из 32 МБ»), both MEL_K_PX_DESCRIPTION, text 2; always there, either may be '';
    //   -s- the bar {id}_bar (bar wait MEL_K_DIALOG_BAR_H high, done share of it), always there: the empty track at 0;
    //   -m- the foot {id}_foot: two facts at the edges (MEL_K_PX_SECONDARY), foot_l on the left in the colour of
    //       foot_tone («Скорость 17 Мбит/с, нужно ~69 Мбит/с» in warn), foot_r at the right pad in text 3 («Пиров 9 из
    //       31, сидов 8»); there by foot (bool: what the wait said at its open - a tick with both '' leaves the
    //       line empty, the window keeps its height); foot not given: there when either fact is;
    //   -l- the buttons.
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
            $blocks[] = self::wide("{$p}_facts", self::text($facts, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, $x0, 0,
                array('w' => $f['tw'])), $x0, $x1);
            $gaps[] = 'm';
        }
        $blocks[] = self::wide("{$p}_stage", self::sides(isset($v['stage']) ? (string) $v['stage'] : '',
            isset($v['count']) ? (string) $v['count'] : '', MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, MEL_K_C_TEXT2, $x0, $x1,
            'wait stage'), $x0, $x1);
        $gaps[] = $facts !== '' ? 'l' : 'm';
        $blocks[] = self::group("{$p}_bar", self::bar('wait', $x0, 0, $f['tw'], MEL_K_DIALOG_BAR_H,
            isset($v['share']) ? (float) $v['share'] : 0));
        $gaps[] = 's';
        $fl = isset($v['foot_l']) ? (string) $v['foot_l'] : '';
        $fr = isset($v['foot_r']) ? (string) $v['foot_r'] : '';
        if (isset($v['foot']) ? $v['foot'] : $fl !== '' || $fr !== '')
        {
            $blocks[] = self::wide("{$p}_foot", self::sides($fl, $fr, MEL_K_PX_SECONDARY, self::tone_color(
                'wait foot tone', isset($v['foot_tone']) ? (string) $v['foot_tone'] : '', MEL_K_C_TEXT3), MEL_K_C_TEXT3,
                $x0, $x1, 'wait foot'), $x0, $x1);
            $gaps[] = 'm';
        }
        return self::framed($f, $blocks, $gaps);
    }

    // --- The screen of an error or a wait of the whole screen (stage 6b-2): the builder. Its folder, keys and ticks:
    // kit_scr.php. Coordinates of the screen.

    // The screen of an error, of «no releases» or of a wait (r6 E1-E3, N1-N3, W1; owner 19.11: the whole screen, a
    // column on the left as the settings and the card), two components:
    //   {id}_bg   the background: of a title (bg, its card/v1 with the logo baked in; nl while it loads and when it
    //             fails) under the mask k_mask_page; none (bg '') the background of the screens with no
    //             title (page_back). With no logo (bg '' or logo false) the head of Melange: its logo MEL_K_PAGE_LOGO
    //             at (MEL_K_PAGE_X, MEL_K_PAGE_LOGO_Y) -m- «Melange» (MEL_K_PX_PAGE_TITLE, text 1, the top of its
    //             capitals at MEL_K_PAGE_NAME_Y) -s- sub (MEL_K_PX_CAPTION, text 3: «Каталог», the name of the title;
    //             '' none);
    //   {id}_col  the column, from the top down by stack: the bottom of the logo of card/v1 (MEL_K_PAGE_LOGO_BOTTOM) -l-
    //             (no logo: from MEL_K_PAGE_TOP) the head {id}_head, the icon (MEL_K_ICON_PAGE, its box at
    //             MEL_K_PAGE_X -MEL_K_ICON_GAP_PAGE- the title, on the centre of its capitals; the rhythm goes by the
    //             title) and the title (MEL_K_PX_PAGE_TITLE, text 1, one line cut with «…» at MEL_K_PAGE_TEXT_W) -s- the
    //             text {id}_text (MEL_K_PX_DESCRIPTION, text 2, 3 lines a step MEL_K_STEP_DIALOG_TEXT) -m- the bar
    //             {id}_bar (bar wait MEL_K_DIALOG_BAR_H high, MEL_K_PAGE_BAR_W wide, done share of it) -s- the live
    //             line {id}_live (MEL_K_PX_SECONDARY, text 3: «прошло 25 с») -l- the buttons {id}_b0, {id}_b1, …
    //             (button, MEL_K_DIALOG_BTN_GAP apart, from MEL_K_PAGE_X) -l- the detail {id}_detail
    //             (MEL_K_PX_CAPTION, text 3, from MEL_K_PAGE_X: «Код ошибки плеера: 99»). The text, the bar and the
    //             live line start where the title does; a block '' or none (share null) is not there.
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
        $t = self::text(isset($v['title']) ? (string) $v['title'] : '', MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, $tx, 0,
            array('w' => MEL_K_PAGE_TEXT_W));
        $head = $t;
        $icon = isset($v['icon']) ? (string) $v['icon'] : '';
        if ($icon !== '')
        {
            $fg = self::tone_color('page tone', isset($v['tone']) ? (string) $v['tone'] : '');
            // The row sets the title where it is (the first text), the icon on its line; the rhythm goes by the title.
            $head = self::row(array(self::icon($icon, MEL_K_ICON_PAGE, $fg, 0, 0, array('box' => true)), $t),
                MEL_K_ICON_GAP_PAGE, $x, null, 'page head', true);
        }
        $blocks[] = self::wide("{$p}_head", $head, $x, $x1);
        $text = isset($v['text']) ? (string) $v['text'] : '';
        if ($text !== '')
        {
            $blocks[] = self::wide("{$p}_text", self::text($text, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, $tx, 0,
                array('w' => MEL_K_PAGE_TEXT_W, 'lines' => 3, 'ls' => MEL_K_STEP_DIALOG_TEXT - MEL_K_PX_DESCRIPTION)),
                $tx, $x1);
            $gaps[] = 's';
        }
        if (isset($v['share']))
        {
            $blocks[] = self::group("{$p}_bar", self::bar('wait', $tx, 0, MEL_K_PAGE_BAR_W, MEL_K_DIALOG_BAR_H,
                (float) $v['share']));
            $gaps[] = 'm';
        }
        $live = isset($v['live']) ? (string) $v['live'] : '';
        if ($live !== '')
        {
            $blocks[] = self::wide("{$p}_live", self::text($live, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, $tx, 0,
                array('w' => MEL_K_PAGE_TEXT_W)), $tx, $x1);
            $gaps[] = 's';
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
            $blocks[] = self::row($items, MEL_K_DIALOG_BTN_GAP, $x, null, 'page buttons');
            $gaps[] = 'l';
        }
        $detail = isset($v['detail']) ? (string) $v['detail'] : '';
        if ($detail !== '')
        {
            $blocks[] = self::group("{$p}_detail", self::text($detail, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $x, 0,
                array('w' => $x1 - $x)));
            $gaps[] = 'l';
        }
        $body = self::stack($blocks, $gaps, $logo ? MEL_K_PAGE_LOGO_BOTTOM : MEL_K_PAGE_TOP, 'page');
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
    //               the status {id}_status, the icon (MEL_K_ICON_SETUP_STATUS, its box at MEL_K_PAGE_X
    //               -MEL_K_ICON_GAP_PAGE- the title, on the centre of its capitals; the rhythm goes by the title) and
    //               the title (MEL_K_PX_STATUS_TITLE, text 1);
    //               -s- its lines {id}_l0, {id}_l1 (MEL_K_PX_SECONDARY, text 2; two at most);
    //               -l- the sources {id}_src (sources: the caption sources_title, the lines MEL_K_SETUP_SOURCES_W wide,
    //               more; the caption and more cut with «…» at that width too), none with no source;
    //               -s- the note under the list {id}_note (MEL_K_PX_CAPTION, text 2, cut with «…» at
    //               MEL_K_SETUP_NOTE_W: «Ключ для «TorBox» — на телефоне…»);
    //               -l- the buttons one under another, {id}_b0 -s- {id}_b1 … (button, from MEL_K_PAGE_X), under a button
    //               -s- its caption {id}_c<n> (MEL_K_PX_CAPTION, text 2, from MEL_K_PAGE_X).
    //               The status, its lines and the note start where the title does and are one line each, the status
    //               and its lines cut with «…» at MEL_K_PAGE_TEXT_W;
    //   {id}_phone  the block of the phone, from MEL_K_PAGE_TOP down by stack, from MEL_K_SETUP_PHONE_X: the title
    //               {id}_ph_title (MEL_K_PX_STATUS_TITLE, text 1) -s- the caption {id}_ph_sub (MEL_K_PX_CAPTION, text 2)
    //               -m- the code {id}_qr: the white plate qr MEL_K_SETUP_QR a side and the picture in its middle -m- the
    //               address {id}_url whole (MEL_K_PX_CAPTION, text 1, as wide as the plate: fill, a label a line, the
    //               step MEL_K_STEP_SETUP_URL) -m- the mark {id}_ph_mark (MEL_K_PX_CAPTION, text 3). With no picture:
    //               the title -s- the reason {id}_ph_reason (MEL_K_PX_SECONDARY, text 1, 3 lines a step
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
        $tx = $x + MEL_K_ICON_SETUP_STATUS + MEL_K_ICON_GAP_PAGE;
        $tw = MEL_K_PAGE_TEXT_W;
        $x1 = $tx + $tw;
        $str = array();
        foreach (array('sub', 'icon', 'tone', 'title', 'sources_title', 'more', 'note') as $k)
            $str[$k] = isset($v[$k]) ? (string) $v[$k] : '';
        $head = self::text($str['title'], MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1, $tx, 0, array('w' => $tw));
        if ($str['icon'] !== '')
            // The row sets the title where it is (the first text), the icon on its line; the rhythm goes by the title.
            $head = self::row(array(self::icon($str['icon'], MEL_K_ICON_SETUP_STATUS, self::tone_color('setup tone',
                $str['tone']), 0, 0, array('box' => true)), $head), MEL_K_ICON_GAP_PAGE, $x, null, 'setup status', true);
        $blocks = array(self::wide("{$p}_status", $head, $x, $x1));
        $gaps = array();
        $lines = isset($v['lines']) && is_array($v['lines']) ? array_values($v['lines']) : array();
        if (count($lines) > 2)
            self::once('setup lines', 'kit: setup screen: ' . count($lines) . ' lines of the status, the first 2');
        foreach (array_slice($lines, 0, 2) as $i => $l)
        {
            $blocks[] = self::wide("{$p}_l$i", self::text((string) $l, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, $tx, 0,
                array('w' => $tw)), $tx, $x1);
            $gaps[] = 's';
        }
        $items = isset($v['sources']) && is_array($v['sources']) ? $v['sources'] : array();
        if ($items)
        {
            // sources cuts its lines, not its caption and «и ещё N»: here, at the width of a line.
            $sw = MEL_K_SETUP_SOURCES_W;
            $blocks[] = self::wide("{$p}_src", self::sources($items, $sw, array('x' => $tx,
                'title' => self::cut(mel_clean($str['sources_title']), MEL_K_PX_CAPTION, MEL_K_FACE_REGULAR, $sw),
                'more' => self::cut(mel_clean($str['more']), MEL_K_PX_SECONDARY, MEL_K_FACE_REGULAR, $sw -
                MEL_K_ICON_SETUP_SOURCE - MEL_K_ICON_GAP_SETUP_SOURCE))), $tx, $tx + $sw);
            $gaps[] = 'l';
        }
        if ($str['note'] !== '')
        {
            $blocks[] = self::wide("{$p}_note", self::text($str['note'], MEL_K_PX_CAPTION, MEL_K_C_TEXT2, $tx, 0,
                array('w' => MEL_K_SETUP_NOTE_W)), $tx, $x1);
            $gaps[] = 's';
        }
        $bs = isset($v['buttons']) && is_array($v['buttons']) ? array_values($v['buttons']) : array();
        foreach ($bs as $i => $b)
        {
            $blocks[] = self::group("{$p}_b$i", self::button((string) $b['label'], isset($b['icon']) ? (string) $b['icon']
                : '', isset($b['state']) ? (string) $b['state'] : '', $x));
            $gaps[] = $i ? 's' : 'l';
            $cap = isset($b['caption']) ? (string) $b['caption'] : '';
            if ($cap !== '')
            {
                $blocks[] = self::wide("{$p}_c$i", self::text($cap, MEL_K_PX_CAPTION, MEL_K_C_TEXT2, $x, 0,
                    array('w' => $x1 - $x)), $x, $x1);
                $gaps[] = 's';
            }
        }
        $col = self::stack($blocks, $gaps, MEL_K_PAGE_TOP, 'setup');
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
        $blocks = array(self::wide("{$p}_ph_title", self::text($str['title'], MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1, $x, 0,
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
                $blocks[] = self::wide("{$p}_ph_reason", self::text($str['reason'], MEL_K_PX_SECONDARY, MEL_K_C_TEXT1, $x, 0,
                    array('w' => $w, 'lines' => 3, 'ls' => MEL_K_STEP_SETUP_REASON - MEL_K_PX_SECONDARY)), $x, $x + $w);
                $gaps[] = 's';
            }
            return self::stack($blocks, $gaps, MEL_K_PAGE_TOP, 'setup phone');
        }
        if ($str['sub'] !== '')
        {
            $blocks[] = self::wide("{$p}_ph_sub", self::text($str['sub'], MEL_K_PX_CAPTION, MEL_K_C_TEXT2, $x, 0,
                array('w' => $w)), $x, $x + $w);
            $gaps[] = 's';
        }
        // The picture in the middle of the plate: its white quiet zone is the plate, whose corners are round.
        $qs = min($side, $qs);
        $in = intval(($side - $qs) / 2);
        $plate = self::plate('qr', $x, 0, $side, $side);
        $blocks[] = self::group("{$p}_qr", self::box(array_merge($plate['defs'], array(mel_gc_image(mel_gc_at($qs, $qs,
            $x + $in, $in), $str['qr']))), $x, 0, $side, $side));
        $gaps[] = 'm';
        if ($str['url'] !== '')
        {
            $blocks[] = self::wide("{$p}_url", self::text(self::fill($str['url'], MEL_K_PX_CAPTION, MEL_K_FACE_REGULAR,
                $side), MEL_K_PX_CAPTION, MEL_K_C_TEXT1, $x, 0, array('ls' => MEL_K_STEP_SETUP_URL - MEL_K_PX_CAPTION)),
                $x, $x + $side);
            $gaps[] = 'm';
        }
        if ($str['mark'] !== '')
        {
            $blocks[] = self::wide("{$p}_ph_mark", self::text($str['mark'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $x, 0,
                array('w' => $w)), $x, $x + $w);
            $gaps[] = 'm';
        }
        return self::stack($blocks, $gaps, MEL_K_PAGE_TOP, 'setup phone');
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
        $lx = MEL_K_PAGE_X + MEL_K_PAGE_LOGO;
        $mark = self::box(array(mel_gc_image(mel_gc_at(MEL_K_PAGE_LOGO, MEL_K_PAGE_LOGO, MEL_K_PAGE_X, MEL_K_PAGE_LOGO_Y),
            self::LOGO)), MEL_K_PAGE_X, MEL_K_PAGE_LOGO_Y, MEL_K_PAGE_LOGO, MEL_K_PAGE_LOGO);
        $name = array(self::text('Melange', MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, $lx + MEL_K_GAP_M));
        if ($sub !== '')
            $name[] = self::text($sub, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, $lx + MEL_K_GAP_M, 0,
                array('w' => MEL_K_PAGE_TEXT_W));
        $name = self::stack($name, 's', MEL_K_PAGE_NAME_Y, 'page brand');
        return array_merge($back['defs'], $mark['defs'], $name['defs']);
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
        $tx = $pad + ($icon !== '' ? MEL_K_ICON_DIALOG + MEL_K_ICON_GAP_DIALOG : 0);
        $tw = $W - $pad - $tx;
        $time = $side !== '' ? self::text($side, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, 0, 0, array('w' => $tw)) : null;
        $t = self::text(isset($v['title']) ? (string) $v['title'] : '', MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1, $tx, 0,
            array('w' => max(0, $tw - ($time !== null ? $time['x1'] - $time['x0'] + MEL_K_GAP_M : 0)), 'lines' => $lines,
                'ls' => MEL_K_STEP_DIALOG_TITLE - MEL_K_PX_STATUS_TITLE));
        $head = $t;
        if ($icon !== '')
        {
            $fg = self::tone_color('dialog tone', isset($v['tone']) ? (string) $v['tone'] : '');
            // The row sets the title where it is (the first text), the icon on its line; the rhythm goes by the title.
            $head = self::row(array(self::icon($icon, MEL_K_ICON_DIALOG, $fg, 0, 0, array('box' => true)), $t),
                MEL_K_ICON_GAP_DIALOG, $pad, null, 'dialog head', true);
        }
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
            $lined[] = self::row($r, MEL_K_DIALOG_BTN_GAP, $pad, null, $j ? 'dialog buttons ' . ($j + 1) : 'dialog buttons');
        $head = self::move($head, 0, MEL_K_GAP_L - $head['top']);
        if ($time !== null)
        {
            // By hand, not by row: the block of the title keeps its edges (the gap under the head is from the title).
            $time = self::move($time, $W - $pad - $time['x1'], (int) round($head['mid'] - $time['mid']));
            if (self::$trace !== null)
                self::trace('row', array(array_merge($head, array('ids' => $t['ids'])), $time), 0, 'dialog head side');
            $time = self::wide("{$p}_time", $time, $tx, $W - $pad);
        }
        return array('p' => $p, 'W' => $W, 'tx' => $tx, 'tw' => $tw, 'head' => self::wide("{$p}_head", $head, $pad,
            $W - $pad), 'side' => $time, 'rows' => $lined);
    }

    // Two texts of one line at the edges $x0 and $x1, $px: $l from the left in $cl, $r to the right in $cr; $r whole
    // (wider than the line: cut with «…»), $l cut MEL_K_GAP_M before it, not there when $r leaves it no room; '' no
    // text ($r alone stands at $x1 all the same), both '' an empty line of its height. A row $name, its edges those of
    // the text.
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
        $rt = $r !== '' ? self::text($r, $px, $cr, 0, 0, array('w' => $room)) : null;
        if ($rt === null)
            return self::row(array(self::text($l, $px, $cl, 0, 0, array('w' => $room))), 0, $x0, null, $name, true);
        $rw = $rt['x1'] - $rt['x0'];
        $room = max(0, $room - $rw - MEL_K_GAP_M);
        if ($l === '' || !$room)
            return self::row(array($rt), 0, $x1 - $rw, null, $name, true);
        $lt = self::text($l, $px, $cl, 0, 0, array('w' => $room));
        return self::row(array($lt, $rt), $x1 - $x0 - ($lt['x1'] - $lt['x0']) - $rw, $x0, null, $name, true);
    }

    // The window of frame $f with the middle $blocks, from the top down by stack: -l- from its top the head, the
    // middle ($gaps: the gap before each of its blocks), -l- the lines of the buttons (-s- between two), -l- the
    // bottom; after them the side of the head (see frame); the plate dialog and its outline dialog_line under them,
    // the window {p}_win centred on the screen over the shade {p}_dim.
    /**
     * @param array{p: string, W: int, tx: int, tw: int, head: MelKitItem, side: MelKitItem|null, rows: list<MelKitItem>} $f
     * @param list<MelKitItem> $blocks
     * @param list<string> $gaps
     * @return MelKitItem
     */
    private static function framed($f, $blocks, $gaps)
    {
        $p = $f['p'];
        $W = $f['W'];
        array_unshift($blocks, $f['head']);
        foreach ($f['rows'] as $j => $r)
        {
            $blocks[] = $r;
            $gaps[] = $j ? 's' : 'l';
        }
        $body = self::stack($blocks, $gaps, MEL_K_GAP_L, 'dialog');
        $h = $body['bottom'] + MEL_K_GAP_L;
        $bg = self::plate('dialog', 0, 0, $W, $h);
        $line = self::plate('dialog_line', 0, 0, $W, $h);
        $win = mel_gc_panel("{$p}_win", mel_gc_at($W, $h, intval((1920 - $W) / 2), (int) round(540 - $h / 2)),
            array_merge($bg['defs'], $line['defs'], $body['defs'], $f['side'] !== null ? $f['side']['defs'] : array()));
        $out = self::box(array(mel_gc_rect(mel_gc_at(1920, 1080, 0, 0), MEL_K_C_SCRIM, "{$p}_dim"), $win), 0, 0, 1920,
            1080);
        $out['kind'] = 'dialog';
        return $out;
    }
}

