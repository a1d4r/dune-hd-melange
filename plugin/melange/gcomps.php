<?php
// GComps primitives of the view_gcomps screens (the list, the details): text
// widths by the firmware font, wrapping, the component builders, the key
// action. Required by view_gcomps.php; view_info.php and ts_info.php (the
// window of TorrServer in the player) get it through the require order of
// main.php. Not self-contained: mel_gc_act puts the rid of
// the list and calls mel_input (main.php), mel_gc_ttf calls mel_clean
// (parse.php). PHP 5.3.6, firmware API only.
// Types in the PHPDoc (MelGcComp and others): phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/font_w.php';
require_once dirname(__FILE__) . '/kit_tokens.php';

define('MEL_GC_W_MARGIN', 1.03);   // text widths: the font's advances + 3 %

// --- Text: cleaning, width, wrapping.

// Advance of a glyph of OpenSans of the firmware, thousandths of the size
// (font_w.php); CJK and full-width forms (not
// in the font) as 1 em, other unknowns the average.
/**
 * @param string $c
 * @return int
 */
function mel_gc_glyph($c)
{
    // Kept, not copied on every glyph (684 entries); "=== null": is_null()
    // copies the array again (review 0.4.1).
    static $t = null;
    if ($t === null)
        $t = mel_font_w();
    if (isset($t[$c]))
        return $t[$c];
    return preg_match('/^[\\p{Han}\\p{Hangul}\\p{Hiragana}\\p{Katakana}\\x{FF00}-\\x{FFEF}]$/u', $c) ?
        1000 : MEL_FONT_AVG;
}

// Width of a text at $px before MEL_GC_W_MARGIN: advances rounded to pixels
// glyph by glyph, as FreeType hints them (1.7 % from its layout on test lines).
/**
 * @param string $s
 * @param int $px
 * @return float|int
 */
function mel_gc_sum($s, $px)
{
    $w = 0;
    foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $c)
        $w += round(mel_gc_glyph($c) * $px / 1000);
    return $w;
}

// Width of a text at $px: mel_gc_sum plus MEL_GC_W_MARGIN.
/**
 * @param string $s
 * @param int $px
 * @return int
 */
function mel_gc_w($s, $px)
{
    return intval(ceil(mel_gc_sum($s, $px) * MEL_GC_W_MARGIN));
}

// The longest prefix of $s (in characters) not wider than $width.
/**
 * @param string $s
 * @param int $px
 * @param int $width
 * @return int
 */
function mel_gc_fit($s, $px, $width)
{
    $r = mel_gc_run($s, 0, strlen($s), $px, $width);
    return $r[1];
}

// Bytes of the UTF-8 character of $s at byte $i.
/**
 * @param string $s
 * @param int $i
 * @return int
 */
function mel_gc_clen($s, $i)
{
    $b = ord($s[$i]);
    return $b < 0xC0 ? 1 : ($b < 0xE0 ? 2 : ($b < 0xF0 ? 3 : 4));
}

// The longest run of characters of $s from byte $i (to byte $e at most) not
// wider than $width after a width $w (mel_gc_sum) before it: array(the byte
// after it, its characters, $w with its width). Reads a character past it at
// most, not the whole rest: linear on a long word. $s: valid UTF-8.
/**
 * @param string $s
 * @param int $i
 * @param int $e
 * @param int $px
 * @param int $width
 * @param float|int $w
 * @return array{int, int, float|int}
 */
function mel_gc_run($s, $i, $e, $px, $width, $w = 0)
{
    $n = 0;
    while ($i < $e)
    {
        $l = mel_gc_clen($s, $i);
        $g = round(mel_gc_glyph(substr($s, $i, $l)) * $px / 1000);
        if (($w + $g) * MEL_GC_W_MARGIN > $width)
            break;
        $w += $g;
        $i += $l;
        $n++;
    }
    return array($i, $n, $w);
}

// $s cut to $width with "…".
/**
 * @param string $s
 * @param int $px
 * @param int $width
 * @return string
 */
function mel_gc_cut_w($s, $px, $width)
{
    if (mel_gc_w($s, $px) <= $width)
        return $s;
    $ell = "\xE2\x80\xA6";
    return rtrim(mb_substr($s, 0, mel_gc_fit($s, $px, $width - mel_gc_w($ell, $px)), 'UTF-8'), " \t\n\r\0\x0B.,;:") . $ell;
}

// The byte after the word of $s from byte $p: after one of $brk (a dot not
// before a digit), else the end of $s; looked for up to byte $far, past it
// the byte after a dot inside the word. Resumes from such a byte as well.
/**
 * @param string $s
 * @param int $p
 * @param string $brk
 * @param int $far
 * @return int
 */
function mel_gc_word_end($s, $p, $brk, $far)
{
    $len = strlen($s);
    $e = $p;
    do
        $e += strcspn($s, $brk, $e) + 1;
    while ($e < $far && $e < $len && $s[$e - 1] === '.' && $s[$e] >= '0' && $s[$e] <= '9');
    return min($e, $len);
}

// Lines of at most $width, broken after spaces and separators (a long word
// by characters); more than $max lines: the last one ends with "…". Every
// other line is a piece of $s as is, but the spaces trimmed at its ends:
// mel_info_wrap_tracks finds the rest of $s after the first line by its length.
// Linear: a word is measured once, past $max lines the rest is not read.
/**
 * @param string $s
 * @param int $px
 * @param int $width
 * @param int $max
 * @param bool $spaces
 * @return list<string>
 */
function mel_gc_wrap($s, $px, $width, $max, $spaces = false)
{
    $lines = array();
    // No room or invalid UTF-8: no lines (on purpose; names never come here
    // invalid: json_decode, mb_substr).
    if ($max < 1 || !preg_match('//u', $s))
        return $lines;
    $cur = '';
    $cw = 0;
    $len = strlen($s);
    // Words end after these, a dot not before a digit ("5.1" stays whole);
    // $spaces: only after spaces ("Real-Debrid" whole).
    $brk = $spaces ? ' ' : ' _-/,)].';
    for ($p = 0; $p < $len; $p = $e)
    {
        // A line after the first one starts with no spaces.
        if ($cur === '' && $lines)
        {
            $p += strspn($s, " \t\n\r\0\x0B", $p);
            if ($p >= $len)
                break;
        }
        $e = mel_gc_word_end($s, $p, $brk, $p + 256);
        // Still in a word of "5.1.2...": its end only as far as the lines left
        // reach (each holds a glyph of 2 em or $width at most), so no run
        // below gets to $e; past the reach, $e is after a dot inside it.
        if ($e < $len && $s[$e - 1] === '.' && $s[$e] >= '0' && $s[$e] <= '9')
        {
            list($r) = mel_gc_run($s, $p, $len, $px, 2 * ($max + 1) * ($width + 2 * $px));
            $e = mel_gc_word_end($s, $e, $brk, $r < $len ? $r + mel_gc_clen($s, $r) : $len);
        }
        // The word on the line.
        list($j, , $w) = mel_gc_run($s, $p, $e, $px, $width, $cw);
        if ($j === $e)
        {
            $cur .= substr($s, $p, $e - $p);
            $cw = $w;
            continue;
        }
        if (trim($cur) !== '')
            $lines[] = rtrim($cur);
        // A word wider than a line: lines of characters (one at least).
        while (count($lines) <= $max)
        {
            list($j, $n) = mel_gc_run($s, $p, $e, $px, $width);
            if ($j === $e)
                break;
            if ($n === 0)
                $j = $p + mel_gc_clen($s, $p);
            $lines[] = (string) substr($s, $p, $j - $p);
            $p = $j;
        }
        // Enough to know it is cut: the rest is not wrapped.
        if (count($lines) > $max)
            break;
        $cur = ltrim(substr($s, $p, $e - $p));
        $cw = mel_gc_sum($cur, $px);
    }
    if (trim($cur) !== '' && count($lines) <= $max)
        $lines[] = rtrim($cur);
    if (count($lines) > $max)
    {
        $lines = array_slice($lines, 0, $max);
        $ell = "\xE2\x80\xA6";
        $l = (string) array_pop($lines);
        $lines[] = rtrim(mb_substr($l, 0, mel_gc_fit($l, $px, $width - mel_gc_w($ell, $px)), 'UTF-8'), " \t\n\r\0\x0B.,;:") . $ell;
    }
    return $lines;
}

// Like mel_gc_wrap, but by items of " · ": an item goes to the next line
// whole and no line ends with the separator; an item wider than a line is
// wrapped by itself.
/**
 * @param string $s
 * @param int $px
 * @param int $width
 * @param int $max
 * @return list<string>
 */
function mel_gc_wrap_items($s, $px, $width, $max)
{
    $lines = array();
    $cur = '';
    foreach (explode(' · ', $s) as $item)
    {
        if (trim($item) === '')
            continue;
        $try = $cur === '' ? $item : "$cur · $item";
        if (mel_gc_w($try, $px) <= $width)
        {
            $cur = $try;
            continue;
        }
        if ($cur !== '')
            $lines[] = $cur;
        $sub = mel_gc_wrap($item, $px, $width, $max + 1);
        $cur = (string) array_pop($sub);
        $lines = array_merge($lines, $sub);
        if (count($lines) > $max)
            break;
    }
    if ($cur !== '' && count($lines) <= $max)
        $lines[] = $cur;
    if (count($lines) > $max)
    {
        $lines = array_slice($lines, 0, $max);
        $ell = "\xE2\x80\xA6";
        $l = $lines[$max - 1];
        $l = mb_substr($l, 0, mel_gc_fit($l, $px, $width - mel_gc_w($ell, $px)), 'UTF-8');
        $lines[$max - 1] = preg_replace('/[ \x{00B7}]+$/u', '', $l) . $ell;
    }
    return $lines;
}

// Voices "Дубляж: Red Head Sound · LostFilm, Кубик в Кубе · оригинал" in lines
// of at most $width: broken after " · " or ", " (the comma stays), never
// inside a name; a group that fits a line but not the rest of this one starts
// the next; $alone: the first group ("Дубляж: …") has lines of its own; more
// than $max lines: the last ends with "…".
/**
 * @param string $s
 * @param int $px
 * @param int $width
 * @param int $max
 * @param bool $alone
 * @return list<string>
 */
function mel_gc_wrap_voices($s, $px, $width, $max, $alone = false)
{
    $lines = array();
    $cur = '';
    foreach (explode(' · ', $s) as $i => $item)
    {
        if ($i === 1 && $alone && $cur !== '')
        {
            $lines[] = $cur;
            $cur = '';
        }
        if ($cur !== '' && mel_gc_w("$cur · $item", $px) > $width && mel_gc_w($item, $px) <= $width)
        {
            $lines[] = $cur;
            $cur = '';
            if (count($lines) > $max)
                break;
        }
        $units = explode(', ', $item);
        foreach ($units as $j => $u)
        {
            $sep = $cur === '' ? '' : ($j > 0 ? ', ' : ' · ');
            // Room for the comma a break after it would leave.
            if (mel_gc_w($cur . $sep . $u . ($j < count($units) - 1 ? ',' : ''), $px) <= $width)
            {
                $cur .= $sep . $u;
                continue;
            }
            if ($cur !== '')
                $lines[] = $cur . ($j > 0 ? ',' : '');
            $cur = $u;
            if (count($lines) > $max)
                break 2;
        }
    }
    if ($cur !== '')
        $lines[] = $cur;
    if (count($lines) > $max)
    {
        $ell = "\xE2\x80\xA6";
        $l = $lines[$max - 1];
        $l = mb_substr($l, 0, mel_gc_fit($l, $px, $width - mel_gc_w($ell, $px)), 'UTF-8');
        $lines[$max - 1] = preg_replace('/[ ,\x{00B7}]+$/u', '', $l) . $ell;
        $lines = array_slice($lines, 0, $max);
    }
    // A name wider than a line alone.
    foreach ($lines as $i => $l)
        $lines[$i] = mel_gc_cut_w($l, $px, $width);
    return $lines;
}

// --- Builders: the shapes of vendor GCompGeom / GCompsFactory (non-zero align
// fields only), as proven on the device.

/**
 * @param int $x
 * @param int $y
 * @param bool $ubw
 * @param bool $ubh
 * @param int $ha
 * @param int $va
 * @param int $bha
 * @param int $bva
 * @param string|null $base_id
 * @return MelGcAlign
 */
function mel_gc_align($x, $y, $ubw, $ubh, $ha, $va, $bha, $bva, $base_id)
{
    $a = array();
    foreach (array(GCompAlignDef::x => $x, GCompAlignDef::y => $y,
        GCompAlignDef::use_base_width => $ubw, GCompAlignDef::use_base_height => $ubh,
        GCompAlignDef::halign => $ha, GCompAlignDef::valign => $va,
        GCompAlignDef::base_halign => $bha, GCompAlignDef::base_valign => $bva,
        GCompAlignDef::base_id => $base_id) as $k => $v)
    {
        if ($v)
            $a[$k] = $v;
    }
    return $a;
}

/**
 * @param int $w
 * @param int $h
 * @param MelGcAlign $align
 * @return MelGcGeom
 */
function mel_gc_geom($w, $h, $align)
{
    $g = array(GCompGeometryDef::w => $w, GCompGeometryDef::h => $h);
    if ($align)
        $g[GCompGeometryDef::align_def] = $align;
    return $g;
}

// Top-left corner at (x, y) of the parent.
/**
 * @param int $w
 * @param int $h
 * @param int $x
 * @param int $y
 * @return MelGcGeom
 */
function mel_gc_at($w, $h, $x, $y)
{
    return mel_gc_geom($w, $h, mel_gc_align($x, $y, false, false, 0, 0, 0, 0, null));
}

// Right of the component before it (base_to_prev), $x apart, the tops aligned, $y lower:
// place_next_right_align_top of the vendor; the shell lays it by the real width of the one before.
/**
 * @param int $x
 * @param int $y
 * @return MelGcAlign
 */
function mel_gc_next_right($x, $y = 0)
{
    $a = array(GCompAlignDef::x => $x);
    if ($y)
        $a[GCompAlignDef::y] = $y;
    return $a + array(
        GCompAlignDef::halign => HALIGN_LEFT,
        GCompAlignDef::valign => VALIGN_TOP,
        GCompAlignDef::base_halign => HALIGN_RIGHT,
        GCompAlignDef::base_valign => VALIGN_TOP,
        GCompAlignDef::base_to_prev => true);
}

// Left edge at x, vertically centred in the parent.
/**
 * @param int $w
 * @param int $h
 * @param int $x
 * @return MelGcGeom
 */
function mel_gc_left_center($w, $h, $x)
{
    return mel_gc_geom($w, $h, mel_gc_align($x, 0, false, false,
        HALIGN_LEFT, VALIGN_CENTER, HALIGN_LEFT, VALIGN_CENTER, null));
}

// A text label; the text is cleaned of line breaks and '|' here. The face is
// always set (regular unless $more gives one): without font_face the shell
// draws the UI font of its settings, which may be a custom TTF whose widths
// the width model (font_w.php, kit_font.php) does not know.
/**
 * @param string|null $id
 * @param MelGcGeom $geom
 * @param string $text
 * @param int $size
 * @param string $color
 * @param array<string, mixed> $more
 * @return MelGcComp
 */
function mel_gc_ttf($id, $geom, $text, $size, $color, $more = array())
{
    $spec = array(
        GCompTtfLabelDef::text => mel_clean($text),
        GCompTtfLabelDef::text_color => $color,
        GCompTtfLabelDef::font_size => $size,
        GCompTtfLabelDef::font_face => MEL_K_FACE_REGULAR);
    foreach ($more as $k => $v)
        $spec[$k] = $v;
    return array(
        GComponentDef::id => $id,
        GComponentDef::geom_def => $geom,
        GComponentDef::options => GCOMP_OPT_TTF_LAYOUT_FIX | GCOMP_OPT_TTF_COMPACT_HEIGHT,
        GComponentDef::kind => GCOMPONENT_TTF_LABEL,
        GComponentDef::specific_def => $spec);
}

// One line; the shell cuts it with "..." if our estimate was short.
/**
 * @param string|null $id
 * @param MelGcGeom $geom
 * @param string $text
 * @param int $size
 * @param string $color
 * @param array<string, mixed> $more
 * @return MelGcComp
 */
function mel_gc_cut($id, $geom, $text, $size, $color, $more = array())
{
    $more[GCompTtfLabelDef::fit] = GCOMP_TEXT_FIT_APPEND_ELLIPSIS;
    return mel_gc_ttf($id, $geom, $text, $size, $color, $more);
}

/**
 * @param MelGcGeom $geom
 * @param string $color
 * @param string|null $id
 * @return MelGcComp
 */
function mel_gc_rect($geom, $color, $id = null)
{
    $r = array(
        GComponentDef::geom_def => $geom,
        GComponentDef::kind => GCOMPONENT_RECT,
        GComponentDef::specific_def => array(GCompRectDef::color => $color));
    if ($id !== null)
        $r[GComponentDef::id] = $id;
    return $r;
}

// A picture; a poster gets the shell's own "loading" and "no poster" pictures,
// as the vendor card (plugin_file://%<plugin>% works from our plugin, device 03.10.2026).
/**
 * @param MelGcGeom $geom
 * @param string $url
 * @param bool $poster
 * @return MelGcComp
 */
function mel_gc_image($geom, $url, $poster = false)
{
    return array(
        GComponentDef::geom_def => $geom,
        GComponentDef::margins_def => null,
        GComponentDef::kind => GCOMPONENT_IMAGE,
        GComponentDef::specific_def => array(
            GCompImageDef::url => $url,
            GCompImageDef::keep_aspect_ratio => true,
            GCompImageDef::upscale_enabled => true,
            GCompImageDef::not_loaded_url => $poster ?
                'plugin_file://%shell_ext%/icons/loading_movie_poster.png' : null,
            GCompImageDef::load_failed_url => $poster ?
                'plugin_file://%shell_ext%/icons/no_movie_poster.png' : null,
            GCompImageDef::low_quality_url => null,
            GCompImageDef::alpha => null,
            GCompImageDef::mix_alpha => null,
            GCompImageDef::mix_color => null));
}

// $options 0 = clipping panel, default NO_CLIP (vendor panel()).
/**
 * @param string $id
 * @param MelGcGeom $geom
 * @param list<MelGcComp> $children
 * @param int $options
 * @return MelGcComp
 */
function mel_gc_panel($id, $geom, $children, $options = GCOMP_OPT_NO_CLIP)
{
    $p = array(
        GComponentDef::id => $id,
        GComponentDef::geom_def => $geom,
        GComponentDef::kind => GCOMPONENT_PANEL,
        GComponentDef::specific_def => array(GCompPanelDef::children => $children));
    if ($options)
        $p[GComponentDef::options] = $options;
    return $p;
}

/**
 * @param string $id
 * @param MelGcGeom|null $geom
 * @param string $transition
 * @param list<MelGcComp>|null $children
 * @return MelGcChange
 */
function mel_gc_change($id, $geom, $transition, $children = null)
{
    return array(
        ChangeGCompDef::id => $id,
        ChangeGCompDef::geom_def => $geom,
        ChangeGCompDef::props => null,
        ChangeGCompDef::view_position => null,
        ChangeGCompDef::selected => null,
        ChangeGCompDef::children => $children,
        ChangeGCompDef::transition => $transition);
}

// The rid of the list goes with every key: a screen of a replaced list is
// stale.
/**
 * @param string $control_id
 * @param string $rid
 * @param array<string, string> $params
 * @return MelAction
 */
function mel_gc_act($control_id, $rid, $params = array())
{
    return mel_input($control_id, array_merge(array('rid' => $rid), $params));
}
