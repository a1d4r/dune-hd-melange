<?php
// The core of the UI kit: text, icon, row, stack over the primitives of
// gcomps.php, by the tokens of kit_tokens.php. A component takes its font size
// once: one call measures and draws, by the width model of the shell
// (kit_font.php: the sum of floor(advance * size / upem), no kerning). Every
// builder returns an item, its components and its edges; row and stack lay
// items out by those edges, not by the boxes of the components: down - the
// top of the capitals, the bottom of the descenders, the strokes of an icon,
// the edge of a box; across - the advances of a text, the plate, the size of
// an icon (its place, whatever is drawn in it). The grid of a page (grid,
// span, grid_line): the arithmetic of its tokens, no component.
// The base of the classes of the kit (MelKitComp of kit_comp.php, MelKitBuild of
// kit.php, MelKit of kit_win.php), which the callers name as MelKit::; it calls no component and no
// builder of a screen. Required by kit_comp.php; calls mel_log (main.php), mel_clean
// and mel_utf8 (parse.php), mel_gc_word_end (gcomps.php, bytes only: the
// width is the kit's own, never mel_gc_w and its kin). PHP 5.3.6, firmware
// API only.
// Types in the PHPDoc (MelKitItem): phpstan-types.neon of the repository.
//
// An item (MelKitItem), coordinates of the parent:
//   kind      text, icon, image, box, row, stack, group, or the component (plate,
//             button, chip, badges, b2, badge_text, key, tab, tabs, bar, rating,
//             facts, sources);
//   defs      its components;
//   x0, x1    the left and right of its place, what the gaps of a row and the
//             pads of a plate go by (a text: its advances by the model; a
//             component on a plate: the plate; an icon: its strokes, at the
//             left edge of a column (icon_slot) its size, as a letter has its
//             advance, whatever is drawn in it; an image: its box);
//   ix0, ix1  only of a picture and of what has one at an edge, when they are
//             not x0, x1: the left and right of what is seen of it (the
//             strokes of the picture) - for the trace, nothing is laid out by
//             them but icon_slot();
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
//   base      only of a text and of what stands as one (a stack that starts
//             with a text, a row whose reference is a text, a group of them;
//             not a plate with a text): the baseline of its first line. The
//             texts of a row stand on the baseline of its reference, its
//             icons and plates on its line;
//   last      only of what has a text at its end: the baseline of the last
//             line - of a text, of the last block of a stack, of the
//             reference of a row;
//   caps      it is or starts with a text (a row aligns to the first such:
//             its reference);
//   block     set by block(): a row sets it by the middle of its text, from
//             the top of the capitals to the last baseline;
//   label_base  only of a button: the baseline of its label, for what
//             stands on it beside the button (a row sets a button by its
//             line, as a plate: it has no base);
//   ids       the ids of its components: those given as $o['id'] (at work
//             too); in a test also the mk<n> the others get for the trace.
// A text also has w, px, face, lines, step. The spring of a row (spring) is
// an item of kind spring with no components: only row reads it.
// A builder takes no coordinate: text, icon, blank, image, row, stack, line
// (and plate, bar, button of kit_comp.php) make an item at 0, and row, stack
// and the page set it. Their forms with a coordinate are <name>_at (and box,
// move): of the kit and of the screens not yet on the grid, counted down by
// the test of the kitchen (melange_kitban_test.php), none in a screen that is.

require_once dirname(__FILE__) . '/gcomps.php';

class MelKitLayout
{
    // The trace of a test: null at work. A test sets array() (reset): the
    // builders give their components without an id one (mk<n>) and row and
    // stack add array('kind', 'name', 'token', 'els'): token, the gap as
    // given (a name of the rhythm xs, s, m, l or px; or a list of one per
    // pair); els, of each element its ids and its edges after the layout
    // (x0, x1, top, bottom, mid; base, null of what has none; ix0, ix1 of what
    // has them: what the raster shows of it; label_base of a button; last and block
    // true of a block of block(), hang true of one of hang(), fixed true of
    // a block of a size of its own: a group with w, h, a stack with h; edge
    // place of one whose edges are its place, not its ink: a group with w,
    // a tab of the seasons, a row of tabs, a row as high as a place in it; ring
    // of what has a strip in it, the ids of the panels of its rings of the focus
    // (an outline out of the cells, past its edges); over of the frame of a
    // cell, the ids of what lies over its picture (a part of the picture, not a
    // line of text)), what
    // check_align holds to the token. A stack that sets the x of its blocks
    // also has align and x0, x1 of its column; a row with a spring x0, x1,
    // its edges, and spring, how many of its items stand before the spring;
    // a stack of a height with a spring that too. The root of a page
    // (MelKit::page) adds an entry of kind page: grid, the kind of the page,
    // and places. An exception to D.5 of the spec of the layout (a geometry
    // that goes by the focus: the line of the seasons, MelKit::seasons) an
    // entry of kind except: ids, those panels; why, its reason.
    /** @var list<array{kind: string, name: string, token: int|string|list<int|string>, els: list<array<string, mixed>>, align?: string, x0?: int, x1?: int, spring?: int, grid?: string, places?: list<array<string, mixed>>, ids?: list<string>, why?: string}>|null */
    public static $trace = null;
    /** @var array{wide: string, faces: array<string, array{upem: int, avg: int, w: array<string, int>}>}|null */
    private static $font = null;
    /** @var int */
    private static $n = 0;
    /** @var array<string, bool> */
    private static $missed = array();
    // The gap of the rhythm between "…" and the icon of the full text (text_at's full): the room text_at leaves on the
    // last line and the gap of the row text() sets them in, so the icon stays within w.
    const FULL_GAP = 'xs';
    // The lines a word of wrap() is read for when $n is larger (all the lines: a text that scrolls).
    const WRAP_WORD_LINES = 20;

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

    // What $f gives of $args built out of the trace of a test ($trace: what is no screen drawn - a step, a block
    // measured, a cell built once - is not of it; its ids would tell two builds of the same apart).
    /**
     * @param callable $f
     * @param list<mixed> $args
     * @return mixed
     */
    public static function untraced($f, $args)
    {
        $t = self::$trace;
        self::$trace = null;
        $out = call_user_func_array($f, $args);
        self::$trace = $t;
        return $out;
    }

    // --- The tables of kit_tokens.php.

    // A row of mel_k_pic(); an unknown name: a line in the log (once) and an
    // empty picture 0 x 0.
    /**
     * @param string $name
     * @return array{url: string, w: int, h: int, mid: array{float, float}|null, ink: array{int, int, int, int}|null, at?: array{int, int}}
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

    // $msg in the log, once for $key (of a builder of a screen too: a bad input of its own).
    /**
     * @param string $key
     * @param string $msg
     * @return void
     */
    public static function once($key, $msg)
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
        return preg_replace('/[\s.,;:\x{00B7}_\/-]+$/u', '', implode('', array_slice($c, 0, $n))) . $ell;
    }

    // $s (valid UTF-8, its runs of spaces one) in lines of $w at most, broken
    // after spaces and after the separators of mel_gc_word_end (_ - / , ) ] .,
    // a dot not before a digit: "5.1" stays whole), so the name of a torrent
    // "Show.S01.2160p.WEB-DL" wraps at its dots and dashes (not at a hyphen with
    // 1-2 letters or digits on a side, "2007-м", "из-за", but in a word wider
    // than a line); an address cut to
    // its host or a host alone (mel_short_urls: "(https://host/…):", "url=HTTPS://host")
    // is not broken; a dash " — " does not start a line; a word wider than
    // a line by characters ($whole: a line of its own, cut with "…" - the
    // caption of a poster, owner 14.12.2026: «Неприкасаем…», not «Неприкасаемы /
    // е»). A line has no spaces at its ends. More than $n lines: the last ends
    // with "…".
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @param int $n
     * @param bool $whole
     * @return list<string>
     */
    public static function wrap($s, $px, $face, $w, $n, $whole = false)
    {
        list($lines) = self::wrapped($s, $px, $face, $w, $n, 0, $whole);
        return $lines;
    }

    // The lines of wrap() and whether the text was cut there (more than $n lines: the last ends with "…", $room
    // narrower: the place of what follows "…" on it, text_at's full; $whole: a word wider than a line cut on its line).
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $w
     * @param int $n
     * @param int $room
     * @param bool $whole
     * @return array{list<string>, bool}
     */
    private static function wrapped($s, $px, $face, $w, $n, $room = 0, $whole = false)
    {
        // Lines and what joins each to the next: ' ' after a space, '' after
        // a separator or inside a word.
        $lines = array();
        $join = array();
        $cut = false;
        // The lines of a word cut ($whole): their places.
        $words = array();
        if ($n < 1)
            return array($lines, false);
        // Runs of white space (U+2028, U+3000 too) as one space; a no-break space (U+00A0, «В избранное») stays: no
        // break there.
        $s = trim(preg_replace('/[^\S\x{00A0}]+/u', ' ', self::utf8($s)));
        $len = strlen($s);
        // The line so far as is; cw its width without its trailing spaces, ct
        // the width of them.
        $cur = '';
        $cw = 0;
        $ct = 0;
        // No address in the text: its regex below is not run on every word.
        $url = strpos($s, '://') !== false;
        // A word is read up to $most characters: of 1 px at least each, more than $n + 1 lines hold, so the lines
        // kept are those of the whole word, and the work goes by $n and $w, not by the length of the text (an
        // "about" of one word of 200 000 characters took the memory). $n over WRAP_WORD_LINES counts as that; a word
        // cut there ends with "…". Glyphs of no width (U+202A) are not counted: a run of them past $most is cut.
        $most = (min($n, self::WRAP_WORD_LINES) + 2) * max(1, $w + 1);
        for ($p = 0, $e = 0; $p < $len; $p = $e)
        {
            // Past $n + 1 lines the rest is not read: the last is cut anyway.
            if (count($lines) > $n)
                break;
            $e = mel_gc_word_end($s, $p, ' _-/,)].', $len);
            // No break at a hyphen with 1 or 2 letters or digits on a side of it ("2007-м", "из-за", "sci-fi",
            // "coming-of-age"): the word goes on past it, unless it is then wider than a line (broken as before). The
            // chain is read while it fits a line ($gw, its width so far), not to its end from each of its words. A part
            // of more than $most bytes is wider than a line anyway (1 px a character at least): not measured, the
            // chain stops before it (a word of 300 000 characters after "a-" took the memory).
            $g = $e;
            if ($s[$e - 1] === '-' && $e - $p <= $most)
                for ($gw = self::w(substr($s, $p, $e - $p), $px, $face); $g < $len && $gw <= $w && $s[$g - 1] === '-' &&
                    self::tight($s, $g - 1); $g = $h)
                {
                    $h = mel_gc_word_end($s, $g, ' _-/,)].', $len);
                    if ($h - $g > $most)
                        break;
                    $gw += self::w(substr($s, $g, $h - $g), $px, $face);
                }
            if ($g > $e && self::w(trim(substr($s, $p, $g - $p)), $px, $face) <= $w)
                $e = $g;
            // An address cut to its host, or a host alone (mel_short_urls), is one word with what sticks to it up to
            // the spaces: quotes, brackets, "=".
            if ($url && preg_match('~\G\S*?[a-z][a-z0-9+.\-]*://[^\s/]*+(?:/\xE2\x80\xA6|(?!/))\S* ?~i', $s, $m, 0, $p))
                $e = $p + strlen($m[0]);
            // A dash after a space goes with the word before it (one that ends at a separator too: "(x) —"): it does
            // not start a line.
            $d = $s[$e - 1] === ' ' ? $e : ($e < $len && $s[$e] === ' ' ? $e + 1 : -1);
            if ($d > 0 && substr($s, $d, 3) === "\xE2\x80\x94" && ($d + 3 === $len || $s[$d + 3] === ' '))
                $e = min($len, $d + 4);
            $word = (string) substr($s, $p, $e - $p);
            if ($e - $p > $most && mb_strlen($word, 'UTF-8') > $most)
            {
                $word = mb_substr($word, 0, $most, 'UTF-8') . "\xE2\x80\xA6" . ($s[$e - 1] === ' ' ? ' ' : '');
                $cut = true;
            }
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
            if ($whole && $vw > $w)
            {
                $lines[] = self::ell($vis, $px, $face, $w);
                $join[] = ' ';
                $cut = $words[count($lines) - 1] = true;
                $cw = $ct = 0;
                continue;
            }
            if ($vw > $w && count($lines) <= $n)
            {
                // By characters, measured once (not the rest again for each line).
                $c = self::chars($vis);
                $a = self::advances($c, $px, $face);
                for ($i = 0; $vw > $w && count($lines) <= $n; $i = $k)
                {
                    for ($k = $i, $sum = 0; $k < count($c) && $sum + $a[$k] <= $w; $k++)
                        $sum += $a[$k];
                    $k = max($i + 1, $k);
                    $lines[] = implode('', array_slice($c, $i, $k - $i));
                    $join[] = '';
                    $vw -= array_sum(array_slice($a, $i, $k - $i));
                }
                $vis = implode('', array_slice($c, $i));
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
            return array($lines, $cut);
        // The last line with the start of the next: cut, it ends with "…" (a word cut there: the word alone).
        $last = isset($words[$n - 1]) ? mb_substr($lines[$n - 1], 0, -1, 'UTF-8') :
            $lines[$n - 1] . $join[$n - 1] . $lines[$n];
        $lines = array_slice($lines, 0, $n - 1);
        $lines[] = isset($words[$n - 1]) ? self::ell($last, $px, $face, $w - $room) : self::cut($last, $px, $face, $w - $room);
        return array($lines, true);
    }

    // Whether the hyphen at byte $h of $s (valid UTF-8) has letters or digits on both sides of it, 1 or 2 on one side
    // at least. Looks at 16 bytes around it only (a chain of such hyphens: wrapped reads it while it fits a line).
    /**
     * @param string $s
     * @param int $h
     * @return bool
     */
    private static function tight($s, $h)
    {
        $a = max(0, $h - 16);
        while ($a < $h && (ord($s[$a]) & 0xC0) === 0x80)
            $a++;
        $b = min(strlen($s), $h + 17);
        while ($b < strlen($s) && (ord($s[$b]) & 0xC0) === 0x80)
            $b--;
        $l = preg_match('/[\p{L}\p{N}]{1,3}$/u', (string) substr($s, $a, $h - $a), $m) ? mb_strlen($m[0], 'UTF-8') : 0;
        $r = preg_match('/^[\p{L}\p{N}]{1,3}/u', (string) substr($s, $h + 1, $b - $h - 1), $m) ? mb_strlen($m[0], 'UTF-8') : 0;
        return $l > 0 && $r > 0 && min($l, $r) < 3;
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

    // The lines of a text $s of text(): one, cut to $o['w'], or wrapped in $n; and whether it was cut there. Cut, the
    // last line $room narrower (the place of what follows "…": text_at's full).
    /**
     * @param string $s
     * @param int $px
     * @param string $face
     * @param int $n
     * @param array<string, mixed> $o
     * @param int $room
     * @return array{list<string>, bool}
     */
    private static function lines($s, $px, $face, $n, $o, $room = 0)
    {
        if (isset($o['lines']) && !isset($o['w']))
            mel_log("kit: text '" . mb_substr($s, 0, 40, 'UTF-8') . "': lines without w, one line");
        if (!isset($o['w']))
            return array(array($s), false);
        if ($n > 1)
            return self::wrapped($s, $px, $face, (int) $o['w'], $n, $room, !empty($o['whole']));
        $one = self::cut($s, $px, $face, (int) $o['w']);
        if ($one !== $s && $room)
            $one = self::ell($s, $px, $face, (int) $o['w'] - $room);
        return array(array($one), $one !== $s);
    }

    // A text (valid UTF-8, see utf8) with its line (mid: MEL_K_LINE_MID * $px
    // above its baseline, a little under the centre of its capitals) at $y,
    // to a pixel of the baseline, starting at $x. $o: face (MEL_K_FACE_*, default regular); w, the width
    // it may take (cut with "…"; with lines, wrapped); lines, the most lines
    // (default 1: a label each, the step $px + ls; without w logged, one
    // line); ls, line_spacing (default 0); whole (with lines > 1: a word
    // wider than w cut with "…" on its line, not by characters, wrap's
    // $whole); id (of a line: id_<n> when lines > 1). $s a list: its lines as given (wrapped by the caller's
    // rule: wrap_items, wrap_groups), each cut to w if given; lines unused.
    // The item has cut (true) when the text was cut by w or lines. full (a
    // string $s): array(icon, size, colour) - cut, the last line narrower by
    // FULL_GAP and the strokes of that icon, so that text() sets the icon
    // after "…" within w. more (with full): the icon after the last line even
    // when the text is whole (more of it elsewhere); that line cut for it with
    // "…" when the icon does not fit after it within w.
    /**
     * @param string|list<string> $s
     * @param int $px
     * @param string $color
     * @param int $x
     * @param int|float $y
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function text_at($s, $px, $color, $x = 0, $y = 0, $o = array())
    {
        $face = isset($o['face']) ? (string) $o['face'] : MEL_K_FACE_REGULAR;
        $n = isset($o['lines']) ? max(1, (int) $o['lines']) : 1;
        $ls = isset($o['ls']) ? (int) $o['ls'] : 0;
        $fi = !is_array($s) && isset($o['full']) ? $o['full'] : null;
        $cut = false;
        if (is_array($s))
        {
            $lines = array();
            foreach ($s as $l)
            {
                $l = mel_clean(self::utf8($l));
                $one = isset($o['w']) ? self::cut($l, $px, $face, (int) $o['w']) : $l;
                $lines[] = $one;
                $cut = $cut || $one !== $l;
            }
        }
        else
        {
            $room = $fi ? self::gap(self::FULL_GAP, 0, 'text', 'full') + self::icon_w($fi[0], $fi[1]) : 0;
            list($lines, $cut) = self::lines(mel_clean(self::utf8($s)), $px, $face, $n, $o, $room);
            // more, not cut: the icon follows the last line anyway; no room for it there, the line is cut for it.
            $last = $lines ? $lines[count($lines) - 1] : '';
            if ($fi && !empty($o['more']) && !$cut && isset($o['w']) && $lines &&
                self::w($last, $px, $face) + $room > (int) $o['w'])
            {
                array_pop($lines);
                $lines[] = self::ell($last, $px, $face, (int) $o['w'] - $room);
                $cut = true;
            }
        }
        if (!$lines)
            $lines = array('');
        $h = self::label_h($px);
        $cap = self::cap($px);
        $line = MEL_K_LINE_MID * $px;
        $base = (int) round($y + $line);
        $top = $base - self::label_dy($h, $px);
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
        $out = array('kind' => 'text', 'defs' => $defs, 'x0' => $x, 'x1' => $x + $w,
            'top' => $base - (int) round($cap),
            'bottom' => $base + (count($lines) - 1) * $step + (int) round(MEL_K_LINE_DESC * $px),
            'mid' => $base - $line, 'caps' => true, 'ids' => $ids,
            'w' => $w, 'px' => $px, 'face' => $face, 'lines' => $lines, 'base' => $base, 'step' => $step,
            'last' => $base + (count($lines) - 1) * $step);
        // Cut to its width or its lines (ends with "…" where the text goes on): the screen offers the text whole.
        if ($cut)
            $out['cut'] = true;
        return $out;
    }

    // The height of the capitals of a text of $px (mel_k_cap; a size not in it: by the ratio of 30).
    /**
     * @param int $px
     * @return float
     */
    private static function cap($px)
    {
        $caps = mel_k_cap();
        return isset($caps[$px]) ? $caps[$px] : 0.7135 * $px;
    }

    // The height of the box of a label of $px (text_at): h - px even, so the capitals are centred in it to a pixel.
    /**
     * @param int $px
     * @return int
     */
    private static function label_h($px)
    {
        return $px + 2 * (int) ceil($px / 4);
    }

    // From the top of the box (h) of a label of $px to its baseline, LAYOUT_FIX [device, the probe of the metric]:
    // (h - px) / 2 + round((px + cap) / 2). text_at sets the box by the baseline, bands the baseline by the box.
    /**
     * @param int $h
     * @param int $px
     * @return int
     */
    private static function label_dy($h, $px)
    {
        return intval(($h - $px) / 2) + (int) round(($px + self::cap($px)) / 2);
    }

    // The bands of the lines of item $it, in its coordinates: of each label (a line of text_at) from the top of its box
    // - the marks over the capitals (Й, Ё) are in it, it starts under the descenders of a line of the same text above -
    // to the bottom of its descenders, at any depth of its panels (a group, a strip, a place of a page); an empty line
    // too (a text '' keeps its place). Where an edge of a clip stands over a line and cuts none (the stops of the own
    // card, C1 of spec/ui-kit-card.md, D.5 1). Of a label the baseline by LAYOUT_FIX, as text_at sets its box (from the
    // top left of its parent, as move has it); one set by a sibling (base_id, base_to_prev): logged once, none; a box
    // not of text_at (another h, valign, base_valign: a label not of kit) logged once, its band by the same formula
    // (off). The labels over pictures (the rating, the initials) are bands too: the lines of a screen are of its places
    // (cell_bands of a strip), not of its page whole.
    /**
     * @param MelKitItem $it
     * @return list<array{int, int}>
     */
    public static function bands($it)
    {
        return self::bands_of($it['defs'], 0);
    }

    // The bands of the labels of $defs whose parent is $oy down (bands).
    /**
     * @param list<MelGcComp> $defs
     * @param int $oy
     * @return list<array{int, int}>
     */
    private static function bands_of($defs, $oy)
    {
        $out = array();
        foreach ($defs as $d)
        {
            $g = $d[GComponentDef::geom_def];
            $a = isset($g[GCompGeometryDef::align_def]) ? $g[GCompGeometryDef::align_def] : array();
            if (!empty($a[GCompAlignDef::base_id]) || !empty($a[GCompAlignDef::base_to_prev]))
            {
                $id = isset($d[GComponentDef::id]) ? (string) $d[GComponentDef::id] : '';
                self::once("bands $id", "kit: bands: '$id' set by a sibling, none");
                continue;
            }
            $y = $oy + (isset($a[GCompAlignDef::y]) ? (int) $a[GCompAlignDef::y] : 0);
            if ($d[GComponentDef::kind] === GCOMPONENT_PANEL)
            {
                foreach (self::bands_of($d[GComponentDef::specific_def][GCompPanelDef::children], $y) as $b)
                    $out[] = $b;
                continue;
            }
            if ($d[GComponentDef::kind] !== GCOMPONENT_TTF_LABEL)
                continue;
            $px = (int) $d[GComponentDef::specific_def][GCompTtfLabelDef::font_size];
            $h = (int) $g[GCompGeometryDef::h];
            if ($h !== self::label_h($px) || !empty($a[GCompAlignDef::valign])
                || !empty($a[GCompAlignDef::base_valign]))
            {
                $id = isset($d[GComponentDef::id]) ? (string) $d[GComponentDef::id] : '';
                self::once("bands box $id", "kit: bands: '$id' not in a box of text_at (h $h, px $px), its band off");
            }
            $out[] = array($y, $y + self::label_dy($h, $px) + (int) round(MEL_K_LINE_DESC * $px));
        }
        return $out;
    }

    // The text of text_at() where nothing has set it yet: it starts at 0, its
    // line at 0. What a screen builds its texts with - row, stack and the
    // page (MelKit::page) set them; a coordinate is of text_at alone. full
    // (text_at), cut: the icon set by a row of the text by its last line
    // (tail) and the icon, FULL_GAP apart - on the line of the last line
    // after "…", within w; the item stays the text (its line and baseline of
    // its first line), with the icon in its components and its width. With
    // more, after the last line whole too.
    /**
     * @param string|list<string> $s
     * @param int $px
     * @param string $color
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function text($s, $px, $color, $o = array())
    {
        $t = self::text_at($s, $px, $color, 0, 0, $o);
        if ((empty($t['cut']) && empty($o['more'])) || empty($o['full']) || is_array($s))
            return $t;
        $fi = $o['full'];
        $r = self::row(array(self::tail($t), self::icon($fi[0], $fi[1], $fi[2])), self::FULL_GAP, 'more',
            array('by_text' => true));
        $t['defs'] = $r['defs'];
        $t['ids'] = $r['ids'];
        $t['x1'] = max($t['x1'], $r['x1']);
        return $t;
    }

    // The text $it (text_at) as an item of a row by its last line: its line and baseline those of its last line, its
    // right the end of that line - what follows it in a row stands after the end of its last line, on its line (the
    // icon after "…" of text's full). Its top stays the top of the capitals of its first line. Not a text: as it is.
    /**
     * @param MelKitItem $it
     * @return MelKitItem
     */
    private static function tail($it)
    {
        if (!isset($it['lines'], $it['last'], $it['px'], $it['face']) || !$it['lines'])
            return $it;
        $lines = $it['lines'];
        $it['mid'] = $it['last'] - MEL_K_LINE_MID * $it['px'];
        $it['base'] = $it['last'];
        $it['x1'] = $it['x0'] + self::w($lines[count($lines) - 1], $it['px'], $it['face']);
        $it['tail'] = true;
        return $it;
    }

    // A picture of the table (an icon k_icon_*, a key k_key_*, the logo) $size
    // px wide, the centre of its strokes (mid) at ($cx, $cy), in $color
    // (mix_color; '': as it is painted). It stands by its strokes: its place
    // across, x0 .. x1, is what is drawn of it, as ix0, ix1 (always there).
    // A place as wide as its size is only of the left edge of a column
    // (icon_slot), so that the texts after the icons start on one line. Its
    // top and bottom are its strokes. An unknown name: no component. $o: id.
    /**
     * @param string $name
     * @param int $size
     * @param string $color
     * @param int|float $cx
     * @param int|float $cy
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function icon_at($name, $size, $color, $cx = 0, $cy = 0, $o = array())
    {
        $it = self::glyph($name, $size, $color, $cx, $cy, $o);
        if (isset($it['ix0'], $it['ix1']))
        {
            $it['x0'] = $it['ix0'];
            $it['x1'] = $it['ix1'];
        }
        return $it;
    }

    // The edges of the drawing of the picture $p at $size from the top left of its box: left, top, right, bottom (its
    // ink, or the whole box with none). One calculation for glyph() and icon_w().
    /**
     * @param array{url: string, w: int, h: int, mid: array{float, float}|null, ink: array{int, int, int, int}|null, at?: array{int, int}} $p
     * @param int $size
     * @return array{int, int, int, int}
     */
    private static function icon_edges($p, $size)
    {
        $k = $size / $p['w'];
        $ink = $p['ink'] !== null ? $p['ink'] : array(0, 0, $p['w'], $p['h']);
        return array((int) round($ink[0] * $k), (int) round($ink[1] * $k), (int) round($ink[2] * $k),
            (int) round($ink[3] * $k));
    }

    // The picture of icon_at() in a place as wide as its size, the box of its component: x0 .. x1 that place, what
    // is drawn in it at ix0 .. ix1 - what icon_slot sets at the left edge of a column.
    /**
     * @param string $name
     * @param int $size
     * @param string $color
     * @param int|float $cx
     * @param int|float $cy
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    private static function glyph($name, $size, $color, $cx, $cy, $o)
    {
        $p = self::pic($name);
        if ($p['url'] === '')
        {
            $x = (int) round($cx);
            $y = (int) round($cy);
            return array('kind' => 'icon', 'defs' => array(), 'x0' => $x, 'x1' => $x, 'top' => $y, 'bottom' => $y,
                'mid' => $y, 'caps' => false, 'ids' => array());
        }
        $k = $size / $p['w'];
        $mid = $p['mid'] !== null ? $p['mid'] : array($p['w'] / 2, $p['h'] / 2);
        $e = self::icon_edges($p, $size);
        $ix = (int) round($cx - $mid[0] * $k);
        $iy = (int) round($cy - $mid[1] * $k);
        $img = mel_gc_image(mel_gc_at($size, (int) round($p['h'] * $k), $ix, $iy), $p['url']);
        if ($color !== '')
        {
            $img[GComponentDef::specific_def][GCompImageDef::mix_color] = $color;
            $img[GComponentDef::specific_def][GCompImageDef::mix_alpha] = 255;
        }
        $ids = array();
        $id = self::id($o);
        if ($id !== null)
        {
            $img[GComponentDef::id] = $id;
            $ids[] = $id;
        }
        return array('kind' => 'icon', 'defs' => array($img), 'x0' => $ix, 'x1' => $ix + $size,
            'top' => $iy + $e[1], 'bottom' => $iy + $e[3],
            'mid' => $iy + $mid[1] * $k, 'caps' => false, 'ids' => $ids,
            'ix0' => $ix + $e[0], 'ix1' => $ix + $e[2]);
    }

    // How wide the strokes of the icon $name are at $size: the place of that
    // icon, with no component built. An unknown name: 0.
    /**
     * @param string $name
     * @param int $size
     * @return int
     */
    public static function icon_w($name, $size)
    {
        $p = self::pic($name);
        if ($p['url'] === '')
            return 0;
        $e = self::icon_edges($p, $size);
        return $e[2] - $e[0];
    }

    // The picture of icon_at() where nothing has set it yet: the centre of
    // its strokes at (0, 0).
    /**
     * @param string $name
     * @param int $size
     * @param string $color
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function icon($name, $size, $color, $o = array())
    {
        return self::icon_at($name, $size, $color, 0, 0, $o);
    }

    // The place of an icon of $size with nothing drawn in it, $size x $size
    // from (0, 0), its line through its middle and no component: a line of a
    // screen in the state that has no icon - its text starts where it starts
    // after an icon (a row whose rhythm must not change with the icon goes by
    // its text: $o['by_text'] of row). $h: its height (none: $size; 0 - a place across alone, of no height: a row
    // keeps its edges, those of what is drawn).
    /**
     * @param int $size
     * @param int|null $h
     * @return MelKitItem
     */
    public static function blank($size, $h = null)
    {
        $size = max(0, (int) $size);
        $h = $h === null ? $size : max(0, (int) $h);
        return array('kind' => 'icon', 'defs' => array(), 'x0' => 0, 'x1' => $size, 'top' => 0, 'bottom' => $h,
            'mid' => $h / 2, 'caps' => false, 'ids' => array());
    }

    // A picture that is not of the table (the code of the settings page, a
    // poster) $url, $w x $h from (0, 0): its edges the box, its line through
    // its middle. $o: id; poster, the pictures of the shell while it loads and
    // when it fails (mel_gc_image). No url ('', null, false) or no size: no
    // component, the edges kept.
    /**
     * @param string $url
     * @param int $w
     * @param int $h
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function image($url, $w, $h, $o = array())
    {
        $url = (string) $url;
        $w = max(0, (int) $w);
        $h = max(0, (int) $h);
        $defs = array();
        $ids = array();
        if ($url !== '' && $w && $h)
        {
            $img = mel_gc_image(mel_gc_at($w, $h, 0, 0), $url, !empty($o['poster']));
            $id = self::id($o);
            if ($id !== null)
            {
                $img[GComponentDef::id] = $id;
                $ids[] = $id;
            }
            $defs[] = $img;
        }
        return array('kind' => 'image', 'defs' => $defs, 'x0' => 0, 'x1' => $w, 'top' => 0, 'bottom' => $h,
            'mid' => $h / 2, 'caps' => false, 'ids' => $ids);
    }

    // A plain rectangle $w x $h of $color from (0, 0): the cursor of the search
    // query line and the like. Its edges the box, its line through its middle.
    // $o: id.
    /**
     * @param string $color
     * @param int $w
     * @param int $h
     * @param array<string, mixed> $o
     * @return MelKitItem
     */
    public static function rect($color, $w, $h, $o = array())
    {
        $w = max(0, (int) $w);
        $h = max(0, (int) $h);
        $d = mel_gc_rect(mel_gc_at($w, $h, 0, 0), $color);
        $ids = array();
        $id = self::id($o);
        if ($id !== null)
        {
            $d[GComponentDef::id] = $id;
            $ids[] = $id;
        }
        return array('kind' => 'rect', 'defs' => array($d), 'x0' => 0, 'x1' => $w, 'top' => 0, 'bottom' => $h,
            'mid' => $h / 2, 'cy' => $h / 2, 'caps' => false, 'ids' => $ids);
    }

    // The icon $name of $size at the left edge of a column, in every state of a
    // screen: a place as wide as its size, what is seen of it from the left of
    // that place (the drawing moves left by its empty margin) - the logo, the
    // icon of a head or of a line of a list stand on the line of the column by
    // their strokes, and the texts after the icons of the lines start on one
    // line whatever the icon. With no icon ('') and with a name that is not of
    // the table (logged once, by pic) blank() of that size.
    /**
     * @param string $name
     * @param int $size
     * @param string $color
     * @return MelKitItem
     */
    public static function icon_slot($name, $size, $color)
    {
        $it = $name !== '' ? self::glyph($name, $size, $color, 0, 0, array()) : null;
        if ($it === null || !isset($it['ix0']))
            return self::blank($size);
        $out = self::move($it, $it['x0'] - $it['ix0'], 0);
        $out['x0'] = $it['x0'];
        $out['x1'] = $it['x1'];
        return $out;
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
            'mid' => $m, 'caps' => false, 'ids' => $ids);
    }

    // The box of a block of a root (a page, a panel), $w x $h from (0, 0), its line through its middle: of $fill -
    // '' nothing drawn (a place kept: the page of texts of a panel), a colour (a rect of it: the rule between two
    // groups) or components of the root (those of a line, the panels of a list). One for every root, as box is
    // for components at a place.
    /**
     * @param int $w
     * @param int $h
     * @param string|list<MelGcComp> $fill
     * @return MelKitItem
     */
    protected static function area($w, $h, $fill = '')
    {
        if (!is_array($fill))
            $fill = $fill !== '' ? array(mel_gc_rect(mel_gc_at($w, $h, 0, 0), $fill)) : array();
        return self::box($fill, 0, 0, $w, $h);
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
        // Of every step of a cursor (the lines of a list, its card): the two axes by hand.
        foreach ($it['defs'] as $i => $d)
        {
            $g = $d[GComponentDef::geom_def];
            $a = isset($g[GCompGeometryDef::align_def]) ? $g[GCompGeometryDef::align_def] : array();
            if (!empty($a[GCompAlignDef::base_id]) || !empty($a[GCompAlignDef::base_to_prev]))
                continue;
            // x first, as mel_gc_at has it: one geometry of one place whichever way it was made (the thumb of a list:
            // a step sends that of the helpers of the list, a full view the one the page moved here).
            if ($dx)
            {
                $v = (isset($a[GCompAlignDef::x]) ? (int) $a[GCompAlignDef::x] : 0) + $dx;
                if (!$v)
                    unset($a[GCompAlignDef::x]);
                elseif (isset($a[GCompAlignDef::x]))
                    $a[GCompAlignDef::x] = $v;
                else
                    $a = array(GCompAlignDef::x => $v) + $a;
            }
            if ($dy)
            {
                $v = (isset($a[GCompAlignDef::y]) ? (int) $a[GCompAlignDef::y] : 0) + $dy;
                if ($v)
                    $a[GCompAlignDef::y] = $v;
                else
                    unset($a[GCompAlignDef::y]);
            }
            // At (0, 0) no align_def at all, as mel_gc_geom.
            if ($a)
                $g[GCompGeometryDef::align_def] = $a;
            else
                unset($g[GCompGeometryDef::align_def]);
            $it['defs'][$i][GComponentDef::geom_def] = $g;
        }
        if ($dx)
        {
            $it['x0'] += $dx;
            $it['x1'] += $dx;
            if (isset($it['ix0']))
                $it['ix0'] += $dx;
            if (isset($it['ix1']))
                $it['ix1'] += $dx;
        }
        if ($dy)
        {
            $it['top'] += $dy;
            $it['bottom'] += $dy;
            $it['mid'] += $dy;
            foreach (array('base', 'last', 'label_base') as $k)
            {
                if (isset($it[$k]))
                    $it[$k] += $dy;
            }
        }
        return $it;
    }

    // --- Layout.

    // The gap after element $i of the $kind $name, px: $gap, or its $i-th; a
    // name of the rhythm (xs, s, m, l) its MEL_K_GAP_*. No $i-th or an
    // unknown name: 0, logged once.
    /**
     * @param int|string|list<int|string> $gap
     * @param int $i
     * @param string $kind
     * @param string $name
     * @return int
     */
    protected static function gap($gap, $i, $kind, $name)
    {
        if (is_array($gap))
        {
            if (!isset($gap[$i]))
            {
                self::once("gap $kind $name $i", "kit: $kind '$name': no gap after element $i, " . count($gap) . ' given; 0');
                return 0;
            }
            $gap = $gap[$i];
        }
        if (!is_string($gap))
            return (int) $gap;
        if ($gap === 's')
            return MEL_K_GAP_S;
        $t = array('xs' => MEL_K_GAP_XS, 'm' => MEL_K_GAP_M, 'l' => MEL_K_GAP_L);
        if (isset($t[$gap]))
            return $t[$gap];
        self::miss('gap', $gap);
        return 0;
    }

    // The gap under the block $prev of a column whose step there is $step, a
    // name of the rhythm: under a block that ends with a text a step less -
    // l: m, m: s, s: xs - for the bottom of a text has the descenders of its
    // last line, and what the eye takes for it is its baseline. A block ends
    // with a text when it has last, the baseline of its last line: a text, a
    // row by its texts, a stack whose last block does, a group of one (a row
    // whose plate goes lower than its text is to say so itself: sources).
    // Under any other block (a plate, a bar, a picture) and with none (null),
    // and of xs or a px: $step as it is. A builder names the step of the
    // place, the rule is here alone.
    /**
     * @param MelKitItem|null $prev
     * @param int|string $step
     * @return int|string
     */
    public static function under($prev, $step)
    {
        $less = array('l' => 'm', 'm' => 's', 's' => 'xs');
        return is_array($prev) && isset($prev['last']) && is_string($step) && isset($less[$step]) ? $less[$step] : $step;
    }

    // Whether $defs draw anything: a component that is no panel, or a panel with one.
    /**
     * @param list<MelGcComp> $defs
     * @return bool
     */
    private static function drawn($defs)
    {
        foreach ($defs as $d)
        {
            if ($d[GComponentDef::kind] !== GCOMPONENT_PANEL
                || self::drawn($d[GComponentDef::specific_def][GCompPanelDef::children]))
                return true;
        }
        return false;
    }

    // $more: what the entry has besides (align, x0, x1, spring; grid and places of a page; text, w, h and at of a
    // window). An element that draws
    // nothing (blank, image with no url, a group of one; an empty box) has blank: its edges are of the trace alone,
    // the raster has none of it (check_align: a place with no ink).
    /**
     * @param string $kind
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @param string $name
     * @param array{align?: string, x0?: int, x1?: int, spring?: int, ref?: int, grid?: string, places?: list<array<string, mixed>>, text?: int, icon?: bool, w?: int, h?: int, at?: array{int, int}} $more
     * @return void
     */
    protected static function trace($kind, $items, $gap, $name, $more = array())
    {
        $els = array();
        foreach ($items as $it)
        {
            $el = array('ids' => $it['ids'], 'x0' => $it['x0'], 'x1' => $it['x1'], 'top' => $it['top'],
                'bottom' => $it['bottom'], 'mid' => $it['mid'], 'base' => isset($it['base']) ? $it['base'] : null);
            if (isset($it['ix0'], $it['ix1']))
                $el += array('ix0' => $it['ix0'], 'ix1' => $it['ix1']);
            // A button: the baseline of its label, what the texts of its row stand on when it is their reference.
            if (isset($it['label_base']))
                $el['label_base'] = $it['label_base'];
            // A block ending with a text (a text, a row by its texts, a stack whose last block does, a sources list
            // whose last line is a text): its last baseline - the window puts rhythm.m under it.
            if (isset($it['last']))
                $el['last'] = $it['last'];
            if (!empty($it['block']))
                $el += array('block' => true, 'last' => isset($it['last']) ? $it['last'] : $it['bottom']);
            // A block of a row by its top (hang); a block of a size of its own (fixed: group with $o w or h, a stack
            // with h): its edges are of its panel, not of what it draws - check_align takes them from the trace, with
            // the shift of the record. A text by its last line (tail): its line and baseline are of that line.
            foreach (array('hang', 'fixed', 'tail') as $k)
            {
                if (!empty($it[$k]))
                    $el[$k] = true;
            }
            // Its edges are its place, not its ink (edge place: a tab with no plate, a group with w, a row of tabs, a
            // row as high as a place in it): a text alone in it stands at the middle of that place, as at the centre
            // of a plate.
            if (isset($it['edge']))
                $el['edge'] = $it['edge'];
            // A cell of a column (MelKit::cell): its content stands at this side or in this middle of the cell - what
            // check_align compares with the raster.
            if (isset($it['cell']))
                $el['cell'] = $it['cell'];
            // The rings of the focus in it (ring: the ids of the panels <id>rg of MelKit::strip, of what has a strip in
            // it too): an outline out of the cells, legally past its edges, not a part of it. What lies over a picture
            // (over: the ids of the items over the frame of a cell, MelKit::cell_frame): a part of the picture, not a
            // line of text.
            foreach (array('ring', 'over') as $k)
            {
                if (!empty($it[$k]))
                    $el[$k] = $it[$k];
            }
            if (!self::drawn($it['defs']))
                $el['blank'] = true;
            $els[] = $el;
        }
        self::$trace[] = array('kind' => $kind, 'name' => $name, 'token' => $gap, 'els' => $els) + $more;
    }

    // The spring of a row of a width (row: $o['w'], from its left): it takes
    // the room the items of the row and their gaps leave of that width, so
    // what stands after it ends at the right of the row - a text at the left,
    // another at the right edge. One a row. It is not an item of the row: the
    // gaps go by its items, as with no spring (the gap of the pair it stands
    // in is the least gap of that pair).
    /**
     * @return MelKitItem
     */
    public static function spring()
    {
        return array('kind' => 'spring', 'defs' => array(), 'x0' => 0, 'x1' => 0, 'top' => 0, 'bottom' => 0, 'mid' => 0, 'caps' => false, 'ids' => array());
    }

    // $it on the line of $by as an item of a row with it is set (row: a text
    // on its baseline, an icon or a plate by its mid), across where it is:
    // what stands on the line of a text and is no item of its row - the time
    // by the title of a window, a block of its own over that of the title.
    // $by stays and is not in what comes back. In the trace a row $name of
    // the two, $by first.
    /**
     * @param MelKitItem $it
     * @param MelKitItem $by
     * @param string $name
     * @return MelKitItem
     */
    protected static function beside($it, $by, $name)
    {
        return self::lay(array($it), 0, null, null, $name, $by);
    }

    // $it (a stack of texts, a text of some lines) as one block of a row:
    // its line (mid) the middle from its top - the top of the capitals of
    // its first line - to the baseline of its last line (with no text at its
    // end: to its bottom), and no baseline of its own. A row sets it as it
    // sets a plate, that middle on its line: the name and the version beside
    // a logo stand by the centre of its drawing, row(logo, block(stack(name,
    // version))). The descenders of the last line do not count: the block is
    // what the eye takes for it.
    /**
     * @param MelKitItem $it
     * @return MelKitItem
     */
    public static function block($it)
    {
        $it['mid'] = ($it['top'] + (isset($it['last']) ? $it['last'] : $it['bottom'])) / 2;
        $it['caps'] = false;
        $it['block'] = true;
        unset($it['base']);
        return $it;
    }

    // $it as one block of a row by its top: its line (mid) its top - the top of the capitals of its first line, the
    // edge of a picture - and no baseline of its own. A row of such blocks has their tops on one line: a picture and
    // the column of texts beside it, both from its top (the poster of the list of releases and the facts of the
    // release, view_gcomps.php).
    /**
     * @param MelKitItem $it
     * @return MelKitItem
     */
    public static function hang($it)
    {
        $it['mid'] = $it['top'];
        $it['caps'] = false;
        $it['hang'] = true;
        unset($it['base'], $it['block']);
        return $it;
    }

    // The items one after another, $gap (a token: px or a name of the rhythm
    // xs, s, m, l; or a list of one per pair)
    // between the right of one and the left of the next (x1, x0: of an icon
    // its place, so a gap does not change with the picture). One rule of
    // the vertical for every row: its reference is its first text (what has
    // caps; else its first item) and its line the line of that; its texts
    // (what has a base) stand on the baseline of the reference, its icons
    // and plates have their mid on the line, to a pixel. So a small text
    // beside a large one shares its baseline, and a plate with a text is
    // centred as an icon is. To a row it stands in, a row is what its
    // reference is: its line, its baseline (none when the reference has
    // none: a button - the texts of its row stand on the baseline of its
    // label, label_base), its last baseline. $x: the
    // left of the first (default: where it is); $y: where the line of the
    // first text is set (default: where it is). $o['by_text'] (bool): its
    // top and bottom those of its texts (the top of the capitals of the first,
    // the bottom of the last), not of all its items: a row with a text in a
    // stack, its icon or a smaller text on its line, the rhythm by the text
    // (as check_align takes the edge of such a block). A spring among the
    // items (spring): the row is $o['w'] wide, from its left, and what stands
    // after the spring ends at its right; with no width of the row the
    // spring is logged once and not there. A width with no spring is not
    // used: the row is as wide as its items.
    /**
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @param int|null $x
     * @param int|float|null $y
     * @param string $name
     * @param array{w?: int, by_text?: bool} $o
     * @return MelKitItem
     */
    public static function row_at($items, $gap, $x = null, $y = null, $name = '', $o = array())
    {
        return self::lay($items, $gap, $x, $y, $name, null, $o);
    }

    // The row of row_at() where its first item and the line of its reference
    // are (no $x, no $y): what a screen builds its rows with.
    /**
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @param string $name
     * @param array{w?: int, by_text?: bool} $o
     * @return MelKitItem
     */
    public static function row($items, $gap, $name = '', $o = array())
    {
        return self::lay($items, $gap, null, null, $name, null, $o);
    }

    // The row of row(). $lead: its line and its baseline are those of $lead, an item that is not of the row (line()
    // with a size, beside()) - every item is set by them, $y unused; the edges, the baseline and caps of the row are
    // of its items all the same; a lead is the first element of its entry of the trace. $virtual: $lead is the
    // virtual reference of line_at() (ref()), not an item of the trace (the row stands by its virtual line alone).
    /**
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @param int|null $x
     * @param int|float|null $y
     * @param string $name
     * @param MelKitItem|null $lead
     * @param array{w?: int, by_text?: bool} $o
     * @param bool $virtual
     * @return MelKitItem
     */
    private static function lay($items, $gap, $x, $y, $name, $lead, $o = array(), $virtual = false)
    {
        // The spring: before which item it stands; the width of the row.
        $spring = null;
        $wide = isset($o['w']) ? max(0, (int) $o['w']) : null;
        $real = array();
        foreach ($items as $it)
        {
            if ($it['kind'] !== 'spring')
                $real[] = $it;
            elseif ($wide === null)
                self::once("spring w $name", "kit: row '$name': a spring and no width of the row, not there");
            elseif ($spring === null)
                $spring = count($real);
            else
                self::once("spring $name", "kit: row '$name': a second spring, not there");
        }
        $items = $real;
        $n = count($items);
        $ref = 0;
        foreach ($items as $i => $it)
        {
            if ($it['caps'])
            {
                $ref = $i;
                break;
            }
        }
        if ($lead === null && $y !== null && $items)
            $items[$ref] = self::move($items[$ref], 0, (int) round((int) round($y) - $items[$ref]['mid']));
        $from = $lead !== null ? $lead : ($items ? $items[$ref] : null);
        $line = $from !== null ? $from['mid'] : 0;
        // The baseline of the row: of its reference; of a button that of its label - a text beside a button stands
        // on the baseline of its label, as beside a text (the row itself has no baseline then, as the button).
        $base = null;
        if ($from !== null)
            $base = isset($from['base']) ? $from['base'] : (isset($from['label_base']) ? $from['label_base'] : null);
        $gaps = array();
        $room = (int) $wide;
        foreach ($items as $i => $it)
        {
            $gaps[$i] = $i + 1 < $n ? self::gap($gap, $i, 'row', $name) : 0;
            $room -= $it['x1'] - $it['x0'] + $gaps[$i];
        }
        $left = $x !== null ? $x : ($items ? $items[0]['x0'] : 0);
        $at = $left;
        foreach ($items as $i => $it)
        {
            if ($i === $spring)
                $at += max(0, $room);
            if ($lead === null && $i === $ref)
                $dy = 0;
            elseif ($base !== null && isset($it['base']))
                $dy = $base - $it['base'];
            else
                // floor(x + 0.5), not round(): a half goes up, not away from 0 (round(-0.5) is -1, a px off).
                $dy = (int) floor($line - $it['mid'] + 0.5);
            $items[$i] = self::move($it, $at - $it['x0'], $dy);
            $at = $items[$i]['x1'] + $gaps[$i];
        }
        $out = self::join('row', $items);
        $out['mid'] = $line;
        if ($items)
        {
            if (isset($items[$ref]['base']))
                $out['base'] = $items[$ref]['base'];
            $out['caps'] = $items[$ref]['caps'];
            if (isset($items[$ref]['last']))
                $out['last'] = $items[$ref]['last'];
        }
        $more = array();
        if ($spring !== null)
        {
            $out['x0'] = $left;
            $out['x1'] = max($out['x1'], $left + (int) $wide);
            $more = array('x0' => $out['x0'], 'x1' => $out['x1'], 'spring' => $spring);
        }
        $texts = array();
        foreach (!empty($o['by_text']) ? $items : array() as $it)
        {
            if ($it['caps'])
                $texts[] = $it;
        }
        if ($texts)
        {
            $out['top'] = $texts[0]['top'];
            $out['bottom'] = $texts[count($texts) - 1]['bottom'];
        }
        // An item as high as the row that draws nothing (a picture with no url, a blank) or is a hung block of a size
        // of its own (a strip, MelKit::hang), and no other drawn as high: the edges of the row down are that place, not
        // its ink - edge place (the top of the card of a list: the place of its poster; the hint beside the tile of the
        // retry, as high as the line of the seasons).
        // All the items as high are places, and there is one at least.
        $place = false;
        foreach ($items as $it)
        {
            if ($it['bottom'] - $it['top'] !== $out['bottom'] - $out['top'])
                continue;
            $place = !self::drawn($it['defs']) || (!empty($it['fixed']) && !empty($it['hang']));
            if (!$place)
                break;
        }
        if ($place)
            $out['edge'] = 'place';
        if (self::$trace !== null)
        {
            // The reference of the row (ref): the item whose line and baseline the row takes; with a lead it is the
            // lead, first in the trace; a virtual lead is not in the trace (the row stands by its virtual line alone).
            $real_lead = $lead !== null && !$virtual;
            $ref_at = $lead === null ? $ref : ($real_lead ? 0 : null);
            if ($ref_at !== null)
                $more['ref'] = $ref_at;
            self::trace('row', $real_lead ? array_merge(array($lead), $items) : $items, $gap, $name, $more);
        }
        return $out;
    }

    // The blocks from the top down, $gap (a token, by its name of the rhythm
    // xs, s, m, l for check_align, or px; or a list of one per pair) between
    // the visible bottom of one and the top of the next (the descenders of a
    // text to the top of the capitals, the strokes of an icon, the edge of a
    // box). $y: the top of the first (default: where it is). $o['align']:
    // where the blocks stand across, in the column of the stack - left,
    // their lefts on its left; right; center; fill, as left and each
    // as wide as the column (its edges those of the column). The column: from
    // $o['x'] (default: the leftmost of the blocks as they are) $o['w'] wide
    // (default: as the widest of the blocks). A group (group: a panel with
    // an id, its children replaced at work) is always set as fill, its panel
    // as wide as the column, whatever the align (right, center: logged) - its
    // geometry is that of the column, not of its text; so a column with a
    // group takes $o['w'] (none: logged, the widest block). No align
    // (default): their x stay. $o['h']: the stack is that high from the top
    // of its first block (its blocks higher: as they are; the descenders of
    // a text that ends at its bottom past it), and a spring among
    // its blocks (spring, one) takes the room they and their gaps leave of it,
    // so what stands after the spring ends at its bottom - the baseline of its
    // last line when it ends with a text (as under: what the eye takes for
    // its bottom), else its bottom. The spring is not a block: the gaps go by
    // the blocks (the gap of the pair it stands in is the least gap of that
    // pair). A spring with no height, or a second one: logged, not there,
    // and of a list of gaps the one after it neither; one first or last
    // (nothing before or after it to move): logged, not there.
    /**
     * @param list<MelKitItem> $blocks
     * @param int|string|list<int|string> $gap
     * @param int|null $y
     * @param string $name
     * @param array{align?: string, x?: int, w?: int, h?: int} $o
     * @return MelKitItem
     */
    public static function stack_at($blocks, $gap, $y = null, $name = '', $o = array())
    {
        $align = isset($o['align']) ? $o['align'] : '';
        if (!in_array($align, array('', 'left', 'right', 'center', 'fill'), true))
        {
            self::once("stack align $align", "kit: stack '$name': no align '$align', none");
            $align = '';
        }
        $high = isset($o['h']) ? max(0, (int) $o['h']) : null;
        $spring = null;
        $real = array();
        $group = false;
        foreach ($blocks as $b)
        {
            if ($b['kind'] === 'spring')
            {
                if ($high !== null && $spring === null)
                {
                    $spring = count($real);
                    continue;
                }
                self::once("stack spring $name", "kit: stack '$name': a spring " .
                    ($high === null ? 'and no height of the stack' : 'more') . ', not there');
                // With it goes its gap, the one after it: the gap before it is now that of its neighbours.
                if (is_array($gap))
                    array_splice($gap, count($real), 1);
                continue;
            }
            $real[] = $b;
            $group = $group || $b['kind'] === 'group';
        }
        $blocks = $real;
        $n = count($blocks);
        // The room of the spring: the height less the blocks, their gaps and, of the last, what is under its
        // baseline.
        $room = 0;
        if ($spring !== null && $spring > 0 && $spring < $n)
        {
            $room = $high;
            foreach ($blocks as $i => $b)
                $room -= $i + 1 < $n ? $b['bottom'] - $b['top'] + self::gap($gap, $i, 'stack', $name)
                    : (isset($b['last']) ? $b['last'] : $b['bottom']) - $b['top'];
            $room = max(0, $room);
        }
        elseif ($spring !== null)
        {
            self::once("stack spring end $name", "kit: stack '$name': a spring " . ($spring > 0 ? 'last' : 'first') .
                ', nothing to move, not there');
            $spring = null;
        }
        if ($align !== '' && $group)
        {
            if ($align === 'right' || $align === 'center')
                self::once("stack group $name", "kit: stack '$name': a group in a column $align, set as fill");
            if (!isset($o['w']))
                self::once("stack group w $name", "kit: stack '$name': a group in a column with no width, the widest block");
        }
        // The column: from the leftmost of the blocks, as wide as the widest, unless given.
        $x0 = $x1 = 0;
        if ($align !== '' && $blocks)
        {
            $x0 = $blocks[0]['x0'];
            $w = 0;
            foreach ($blocks as $b)
            {
                $x0 = min($x0, $b['x0']);
                $w = max($w, $b['x1'] - $b['x0']);
            }
            if (isset($o['x']))
                $x0 = (int) $o['x'];
            $x1 = $x0 + (isset($o['w']) ? (int) $o['w'] : $w);
        }
        $at = $y;
        foreach ($blocks as $i => $b)
        {
            if ($i === $spring)
                $at += $room;
            $blocks[$i] = self::across($b, $align, $x0, $x1, $at !== null ? $at - $b['top'] : 0);
            $at = $blocks[$i]['bottom'] + ($i + 1 < $n ? self::gap($gap, $i, 'stack', $name) : 0);
        }
        $out = self::join('stack', $blocks);
        if ($blocks)
        {
            $out['mid'] = $blocks[0]['mid'];
            $out['caps'] = $blocks[0]['caps'];
            if (isset($blocks[0]['base']))
                $out['base'] = $blocks[0]['base'];
            $end = $blocks[$n - 1];
            if (isset($end['last']))
                $out['last'] = $end['last'];
            // That high: to its bottom what ends there (the baseline of a text), its descenders past it; higher
            // blocks as they are.
            if ($high !== null && (isset($end['last']) ? $end['last'] : $end['bottom']) <= $out['top'] + $high)
                $out['bottom'] = $out['top'] + $high;
            if ($high !== null)
                $out['fixed'] = true;
        }
        if (self::$trace !== null)
            self::trace('stack', $blocks, $gap, $name, ($align !== '' && $blocks ? array('align' => $align, 'x0' => $x0,
                'x1' => $x1) : array()) + ($spring !== null ? array('spring' => $spring) : array()));
        return $out;
    }

    // $b in the column $x0..$x1 by $align (of stack_at: left, right, center,
    // fill; '' its x stays), $dy down: what stack_at does to a block, and a
    // root that has more than one column (the window: MelKit::framed) to each
    // of its blocks. A group is set as fill, its panel as wide as the column.
    /**
     * @param MelKitItem $b
     * @param string $align
     * @param int $x0
     * @param int $x1
     * @param int $dy
     * @return MelKitItem
     */
    protected static function across($b, $align, $x0, $x1, $dy = 0)
    {
        $dx = 0;
        $fill = $align === 'fill' || ($align !== '' && $b['kind'] === 'group');
        if ($align === 'left' || $fill)
            $dx = $x0 - $b['x0'];
        elseif ($align === 'right')
            $dx = $x1 - $b['x1'];
        elseif ($align === 'center')
            $dx = (int) round(($x0 + $x1 - $b['x0'] - $b['x1']) / 2);
        $b = self::move($b, $dx, $dy);
        if (!$fill)
            return $b;
        $b['x1'] = $x1;
        // The panel of a group: as wide as the column (its children are set from its left).
        if ($b['kind'] === 'group' && count($b['defs']) === 1)
        {
            $p = $b['defs'][0];
            $g = $p[GComponentDef::geom_def];
            $g[GCompGeometryDef::w] = max(0, $x1 - $x0);
            $p[GComponentDef::geom_def] = $g;
            $b['defs'] = array($p);
            // What is seen of it is its panel, not what its children were.
            unset($b['ix0'], $b['ix1']);
        }
        return $b;
    }

    // The stack of stack_at() from the top of its first block as it is (no
    // $y), its column where its blocks are: $o align and w; an x of the
    // column ($o['x']) is a coordinate, of stack_at and of the page alone -
    // logged once, not taken.
    /**
     * @param list<MelKitItem> $blocks
     * @param int|string|list<int|string> $gap
     * @param string $name
     * @param array{align?: string, x?: int, w?: int, h?: int} $o
     * @return MelKitItem
     */
    public static function stack($blocks, $gap, $name = '', $o = array())
    {
        if (isset($o['x']))
        {
            self::once("stack x $name", "kit: stack '$name': an x of the column, not taken (stack_at)");
            unset($o['x']);
        }
        return self::stack_at($blocks, $gap, null, $name, $o);
    }

    // How high the stack of $blocks $gap apart (as of stack) is: from the top of its first block to what ends it - the
    // baseline of the last line of a text, else its bottom (what the eye takes for it, as stack with $o['h'] has it).
    // Whether one more block fits in a column of a height, the blocks set as stack sets them; not in the trace.
    /**
     * @param list<MelKitItem> $blocks
     * @param int|string|list<int|string> $gap
     * @return int|float
     */
    public static function height($blocks, $gap)
    {
        /** @var MelKitItem $s */
        $s = self::untraced(array(__CLASS__, 'stack'), array($blocks, $gap));
        return (isset($s['last']) ? $s['last'] : $s['bottom']) - $s['top'];
    }

    // What is left of $w for one more item after the row of $items, $gap between them and before it (as of row; a list:
    // one per pair, the last the gap before that item): how wide a text that ends a row $w wide may be. Less than 0:
    // they do not fit. Not in the trace.
    /**
     * @param int $w
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @return int
     */
    public static function room($w, $items, $gap)
    {
        $items[] = self::blank(0);
        /** @var MelKitItem $r */
        $r = self::untraced(array(__CLASS__, 'row'), array($items, $gap));
        return (int) $w - (int) ($r['x1'] - $r['x0']);
    }

    // The items set by their own x as one row (see row): the gaps between
    // them as they are, the line of the first text at $y - a line of a list
    // whose items stand in columns. $px: the reference of the row is a text
    // of $px with its line at $y, whatever the first text - the lines of a
    // list on one baseline and one line, their first texts of any size. That
    // text is not of the row: its edges, its baseline and caps are those of
    // its items (a row of one small icon: its strokes, no baseline).
    /**
     * @param list<MelKitItem> $items
     * @param int|float $y
     * @param string $name
     * @param int $px
     * @return MelKitItem
     */
    public static function line_at($items, $y, $name, $px = 0)
    {
        $gaps = array();
        for ($i = 1; $i < count($items); $i++)
            $gaps[] = $items[$i]['x0'] - $items[$i - 1]['x1'];
        if (!$px || !$items)
            return self::row_at($items, $gaps, $items ? $items[0]['x0'] : 0, $y, $name);
        $x = $items[0]['x0'];
        return self::lay($items, $gaps, $x, null, $name, self::ref($x, $y, $px), array(), true);
    }

    // The reference of a line of a list (line_at, list_line): a text of $px with no component and not of the line,
    // its line at $y, at $x - only its line and its baseline.
    /**
     * @param int $x
     * @param int|float $y
     * @param int $px
     * @return MelKitItem
     */
    private static function ref($x, $y, $px)
    {
        $base = (int) round($y + MEL_K_LINE_MID * $px);
        return array('kind' => 'text', 'defs' => array(), 'x0' => $x, 'x1' => $x, 'top' => $base, 'bottom' => $base,
            'mid' => $base - MEL_K_LINE_MID * $px, 'caps' => true, 'ids' => array(),
            'base' => $base, 'last' => $base);
    }

    // The line of line_at() with its line at 0: a stack or the page sets it.
    /**
     * @param list<MelKitItem> $items
     * @param string $name
     * @param int $px
     * @return MelKitItem
     */
    public static function line($items, $name, $px = 0)
    {
        return self::line_at($items, 0, $name, $px);
    }

    // What a line of a list of a screen (MelKit::list_box: its lines $o['step'] high) has in it, in the coordinates of
    // the line: $items one after another, $gap between them (as of row), the first $o['pad'] from its left (default
    // 0: a plate of the whole line); its line the middle of the line, step / 2 down - with $o['px'] the reference a
    // text of that size on it, whatever the first text (the lines of a list on one baseline: line_at), else as of
    // row. The columns of a list: each item a cell of its column (cell), the plates as wide as it. $o['w']: the row
    // that wide from the pad, a spring among the items (as of row) - what stands after it ends there. $name: of the
    // row in the trace.
    /**
     * @param list<MelKitItem> $items
     * @param int|string|list<int|string> $gap
     * @param string $name
     * @param array{step: int, pad?: int, px?: int, w?: int} $o
     * @return MelKitItem
     */
    public static function list_line($items, $gap, $name, $o)
    {
        $pad = isset($o['pad']) ? (int) $o['pad'] : 0;
        $mid = intval($o['step'] / 2);
        $px = isset($o['px']) ? (int) $o['px'] : 0;
        $w = isset($o['w']) ? array('w' => (int) $o['w']) : array();
        if (!$px)
            return self::lay($items, $gap, $pad, $mid, $name, null, $w);
        return self::lay($items, $gap, $pad, null, $name, self::ref($pad, $mid, $px), $w, true);
    }

    // $it in a cell $w wide from 0 - a column of a list, its value in every line at one x; the place of an icon at the
    // left of a column of texts: at the $align of the cell (left, the default; right; center, the odd px to the right -
    // as of stack). Its edges across those of the cell (a row sets the next cell after it), what is seen of a picture
    // in it ix0, ix1; down those of $it. null: an empty cell (a line with no value in that column), nothing drawn.
    /**
     * @param MelKitItem|null $it
     * @param int $w
     * @param string $align
     * @return MelKitItem
     */
    public static function cell($it, $w, $align = 'left')
    {
        $w = (int) $w;
        if ($it === null)
            return self::image('', $w, 0);
        $at = 0;
        if ($align === 'right')
            $at = $w - ($it['x1'] - $it['x0']);
        elseif ($align === 'center')
            $at = (int) round(($w - ($it['x1'] - $it['x0'])) / 2);
        elseif ($align !== 'left')
        {
            self::once("cell align $align", "kit: cell: no align '$align', left");
            $align = 'left';
        }
        $it = self::move($it, $at - $it['x0'], 0);
        $it['x0'] = 0;
        $it['x1'] = $w;
        $it['cell'] = $align;
        return $it;
    }

    // $it at the place of the columns $i .. $i + $n - 1 of the grid of page
    // $kind (MelKit::span), $up down from the top of the row: the components
    // of a GComps row of a screen of rows (not on the root MelKit::page) laid
    // by the grid and the rhythm. -> $it with its components in the
    // coordinates of the row.
    /**
     * @param MelKitItem $it
     * @param string $kind
     * @param int $i
     * @param int $n
     * @param int $up
     * @return MelKitItem
     */
    public static function in_grid($it, $kind, $i, $n = 1, $up = 0)
    {
        $span = self::span($kind, $i, $n);
        return self::move($it, $span[0], (int) $up);
    }

    // $it as one panel $id (no clip) at its edges, its components the
    // children in the coordinates of the panel: a part of a screen whose
    // children change_gcomps replaces under the same id (the focus of a line,
    // of a button). Its edges and its line those of $it; ids: $id and those
    // of its components (for the trace). $o['w'], $o['h']: the panel that
    // wide and high from the top left of $it, whatever it draws - a part
    // whose children change with the focus and their texts (the card of a
    // release of a list) keeps one geometry; its edges then those of the
    // panel (fixed in the trace; with w, edge place: its edges are its
    // place, not its ink). With $o['h'] it has no last: its bottom
    // is that of its height, not of a text, so what stands under it goes by
    // the step as named (under).
    /**
     * @param string $id
     * @param MelKitItem $it
     * @param array{w?: int, h?: int} $o
     * @return MelKitItem
     */
    public static function group($id, $it, $o = array())
    {
        if (isset($o['w']) || isset($o['h']))
        {
            if (isset($o['w']))
            {
                $it['x1'] = $it['x0'] + max(0, (int) $o['w']);
                $it['edge'] = 'place';
            }
            if (isset($o['h']))
            {
                $it['bottom'] = $it['top'] + max(0, (int) $o['h']);
                unset($it['last']);
            }
            $it['fixed'] = true;
        }
        $in = self::move($it, -$it['x0'], -$it['top']);
        $it['defs'] = array(mel_gc_panel($id, mel_gc_at($it['x1'] - $it['x0'], $it['bottom'] - $it['top'], $it['x0'],
            $it['top']), $in['defs']));
        $it['ids'] = array_merge(array($id), $it['ids']);
        $it['kind'] = 'group';
        return $it;
    }

    // The children of the panel $id among the components of $it at any depth (a group of a row, of a place of a page;
    // an item or a list of components alone: the cells of a strip, strip_cells): what a step replaces in place by
    // change_gcomps of that panel, the item built anew for the new state (the row of the buttons of the own card,
    // mel_oc_kit_btns). No such panel: logged once, none.
    /**
     * @param MelKitItem|list<MelGcComp> $it
     * @param string $id
     * @return list<MelGcComp>
     */
    public static function kids($it, $id)
    {
        $todo = isset($it['defs']) ? $it['defs'] : $it;
        while ($todo)
        {
            $d = array_shift($todo);
            if ($d[GComponentDef::kind] !== GCOMPONENT_PANEL)
                continue;
            $in = $d[GComponentDef::specific_def][GCompPanelDef::children];
            if (isset($d[GComponentDef::id]) && $d[GComponentDef::id] === $id)
                return $in;
            $todo = array_merge($todo, $in);
        }
        self::once("kids $id", "kit: no panel '$id' for its children, none");
        return array();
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
            'mid' => 0, 'caps' => false, 'ids' => array());
        $seen = array(0, 0);
        // Of every line of a list on every step of a cursor: by hand, no call a component.
        $first = true;
        $tr = self::$trace !== null;
        foreach ($items as $it)
        {
            foreach ($it['defs'] as $d)
                $out['defs'][] = $d;
            if ($it['ids'])
                $out['ids'] = array_merge($out['ids'], $it['ids']);
            // The rings of a strip in it and what lies over the picture of a cell in it, for the trace (ring, over).
            foreach ($tr ? array('ring', 'over') : array() as $k)
            {
                if (!empty($it[$k]))
                    $out[$k] = array_merge(isset($out[$k]) ? $out[$k] : array(), $it[$k]);
            }
            // What is seen of them: the strokes of a picture at an edge.
            $l = isset($it['ix0']) ? $it['ix0'] : $it['x0'];
            $r = isset($it['ix1']) ? $it['ix1'] : $it['x1'];
            if ($first)
            {
                $out['x0'] = $it['x0'];
                $out['x1'] = $it['x1'];
                $out['top'] = $it['top'];
                $out['bottom'] = $it['bottom'];
                $seen = array($l, $r);
                $first = false;
                continue;
            }
            if ($it['x0'] < $out['x0'])
                $out['x0'] = $it['x0'];
            if ($it['x1'] > $out['x1'])
                $out['x1'] = $it['x1'];
            if ($it['top'] < $out['top'])
                $out['top'] = $it['top'];
            if ($it['bottom'] > $out['bottom'])
                $out['bottom'] = $it['bottom'];
            if ($l < $seen[0])
                $seen[0] = $l;
            if ($r > $seen[1])
                $seen[1] = $r;
        }
        if ($items && ($seen[0] !== $out['x0'] || $seen[1] !== $out['x1']))
            $out += array('ix0' => $seen[0], 'ix1' => $seen[1]);
        return $out;
    }

    // --- The grid of a page (MEL_K_GRID_*): arithmetic of the tokens. The root that sets blocks by it is
    // MelKit::page(), the only place a coordinate of the screen comes from.

    // The grid of a page of $kind, one word of the screen: wide (the settings, an error, a wait, the card) or dense
    // (the lists). x0, x1: its left and right margins as x of the screen (the right one: where its last column ends); cols
    // columns col wide, gutter apart, from x0 to x1 - a dictionary of widths, no block has to keep to them; lines:
    // its lines down by name, y - top, bottom and, only of a wide page, content (the top of what stands under its
    // head; a dense page has its title on top), logo (the bottom of the logo baked in the background card/v1, and
    // of the title in its place: MelKit::title_display) and row (the first row of the own card none higher: a place to
    // it, page), only of a dense one list (the top of the window of the lines
    // of its list, under the row of its tabs). Another kind: logged once, wide.
    /**
     * @param string $kind
     * @return array{kind: string, x0: int, x1: int, cols: int, col: int, gutter: int, lines: array<string, int>}
     */
    public static function grid($kind)
    {
        $lines = array('top' => MEL_K_GRID_TOP, 'bottom' => MEL_K_GRID_BOTTOM);
        $dense = $kind === 'dense';
        if (!$dense && $kind !== 'wide')
            self::miss('kind of a page', (string) $kind);
        $g = array('kind' => $dense ? 'dense' : 'wide', 'x0' => $dense ? MEL_K_GRID_MARGIN_DENSE : MEL_K_GRID_MARGIN_WIDE,
            'x1' => 0, 'cols' => MEL_K_GRID_COLS, 'col' => MEL_K_GRID_COL,
            'gutter' => $dense ? MEL_K_GRID_GUTTER_DENSE : MEL_K_GRID_GUTTER_WIDE,
            'lines' => $lines + ($dense ? array('list' => MEL_K_GRID_LIST)
                : array('logo' => MEL_K_GRID_LOGO, 'content' => MEL_K_GRID_CONTENT, 'row' => MEL_K_GRID_ROW)));
        $g['x1'] = $g['x0'] + $g['cols'] * $g['col'] + ($g['cols'] - 1) * $g['gutter'];
        return $g;
    }

    // The place of $n columns from column $i (1 .. cols) of the grid of $kind: array(x, w) - its left and its width,
    // the gutters between its columns in it. Both go to a stack ($o['x'], $o['w']) and to the width of a text. Out
    // of 1 .. cols: logged once, the columns of it that are there (none: the nearest one).
    /**
     * @param string $kind
     * @param int $i
     * @param int $n
     * @return array{int, int}
     */
    public static function span($kind, $i, $n = 1)
    {
        $g = self::grid($kind);
        $i = (int) $i;
        $n = (int) $n;
        $a = max(1, min($g['cols'], $i));
        $b = max($a, min($g['cols'], $i + max(1, $n) - 1));
        if ($a !== $i || $n < 1 || $b !== $i + $n - 1)
            self::once("span $kind $i $n", "kit: grid '$kind': no $n columns from $i, of 1.." . $g['cols'] . ": $a..$b");
        $step = $g['col'] + $g['gutter'];
        return array($g['x0'] + ($a - 1) * $step, ($b - $a + 1) * $step - $g['gutter']);
    }

    // The place from the left margin of the grid of $kind to $gap (a name of the rhythm, as of a stack) before column
    // $i (span): array(x, w) - a column that ends where a place from column $i starts, less that gap (the left column
    // of a list, the owner 30.11.2026). Column $i out of 1 .. cols: as of span; no room left: logged once, w 0.
    /**
     * @param string $kind
     * @param int $i
     * @param string $gap
     * @return array{int, int}
     */
    public static function till($kind, $i, $gap)
    {
        $g = self::grid($kind);
        list($x) = self::span($kind, $i);
        $w = $x - self::gap($gap, 0, 'till', $kind) - $g['x0'];
        if ($w <= 0)
            self::once("till $kind $i", "kit: grid '$kind': no room before column $i, w 0");
        return array($g['x0'], max(0, $w));
    }

    // The line $name (top, logo, content, list, bottom) of the grid of $kind, y. A page with no such line (content of a
    // dense one, list of a wide one, another name): logged once, its top.
    /**
     * @param string $kind
     * @param string $name
     * @return int
     */
    public static function grid_line($kind, $name)
    {
        $g = self::grid($kind);
        if (isset($g['lines'][$name]))
            return $g['lines'][$name];
        self::once("line $kind $name", "kit: grid '" . $g['kind'] . "': no line '$name', its top");
        return $g['lines']['top'];
    }
}
