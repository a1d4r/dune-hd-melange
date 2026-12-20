<?php
// The UI kit, the class its callers name (MelKit::): the windows over a screen - the own dialog, the wait window, the
// window of a list to choose from (pick) and of a long text (text_box) - over the rest of the builders (kit.php,
// MelKitBuild: the side panel, the lists, the wall, the strip, the seasons, the root of a page), the components
// (kit_comp.php, MelKitComp) and the layout core (kit_layout.php, MelKitLayout) it inherits: MelKit <- MelKitBuild <-
// MelKitComp <- MelKitLayout, one static state, that of the core. The core calls no component and no builder, a
// component no builder.
// Required by main.php after kit.php. PHP 5.3.6, firmware API only.
// Types in the PHPDoc (MelKitItem): phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/kit.php';

class MelKit extends MelKitBuild
{
    // --- The own dialog and the wait window over a screen (stage 6b-1), the window of a list to choose from (pick,
    // stage 9 К5а): the builders. The keys, the state and the ticks: kit_dlg.php (pick: view_card_libwin.php).
    // Coordinates of the screen.

    // The own dialog (r6 D1-D3; owner 19.11: the buttons in a line on the left, under the text): the shade {id}_dim
    // (MEL_K_C_SCRIM, one for all the screens) over the screen and the window {id}_win, MEL_K_DIALOG_W wide, centred on
    // the screen: the plate dialog and over it its outline dialog_line. In it from the top down by stack, -l- from its
    // top: the head {id}_head, the title (MEL_K_PX_STATUS_TITLE, text 1, 2 lines a step MEL_K_STEP_DIALOG_TITLE) after
    // the icon (MEL_K_ICON_DIALOG, in a column that wide, its strokes from MEL_K_DIALOG_PAD -MEL_K_ICON_GAP_DIALOG- the
    // title, on the centre of the
    // capitals of its first line; the rhythm goes by the title, the icon stands over it, as r6) -m- the text {id}_text
    // (MEL_K_PX_DESCRIPTION, text 2, 3 lines a step MEL_K_STEP_DIALOG_TEXT; with a tip 4 lines at most: the text 2,
    // the tip 2) -l- the buttons {id}_b0, {id}_b1, …
    // (button, MEL_K_DIALOG_BTN_GAP apart, from MEL_K_DIALOG_PAD) -l- the bottom of the window (no buttons: -l-; the steps
    // as named to MelKit::under: a step less under a text). The text and what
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
    //            MEL_K_DIALOG_W_MAX; wider than that, the tip in 2 lines at that width (a list of non-empty parts
    //            between commas, each with its comma in the line, breaks between its parts; any other text wraps by
    //            words; cut with «…» on the second when 2 lines are not enough); none: the text alone, 3 lines;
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
            {
                if (self::w($tip, $px, MEL_K_FACE_REGULAR) <= $f['tw'])
                    $text[] = $tip;
                else
                {
                    // A list of non-empty names between commas (the add-ons that gave no video) breaks between its
                    // parts, each whole, and only when it is that list (no empty part, no " · ") and every part
                    // fits the line with the comma wrap_groups reserves after it (the last without); any other
                    // text wraps by words.
                    $parts = explode(', ', $tip);
                    $whole = strpos($tip, " \xC2\xB7 ") === false;
                    foreach ($parts as $i => $part)
                        $whole = $whole && $part !== '' && self::w($part . ($i < count($parts) - 1 ? ',' : ''), $px,
                            MEL_K_FACE_REGULAR) <= $f['tw'];
                    $text = array_merge($text, $whole ?
                        self::wrap_groups($tip, $px, MEL_K_FACE_REGULAR, $f['tw'], 2) :
                        self::wrap($tip, $px, MEL_K_FACE_REGULAR, $f['tw'], 2));
                }
            }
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
    //   -m- the facts {id}_facts (MEL_K_PX_SECONDARY, text 3: «Джентльмены (2019) · 4K · Remux · 24.2 ГБ»; '' or
    //       none: no block);
    //   -l- (with no facts -m-) the stage {id}_stage: the stage on the left («Буфер»), the count at the right pad
    //       («28 из 32 МБ»), both MEL_K_PX_DESCRIPTION, text 2; always there, either may be '';
    //   -s- the bar {id}_bar (bar wait MEL_K_DIALOG_BAR_H high, done share of it): the empty track at 0; bar false -
    //       no block (a wait with no measure of its own: the fallback links, owner 06.12.2026);
    //   -m- the foot {id}_foot: two facts at the edges (MEL_K_PX_SECONDARY), foot_l on the left in the colour of
    //       foot_tone («Скорость 17 Мбит/с, нужно ~69 Мбит/с» in warn), foot_r at the right pad in text 3 («Пиров 9 из
    //       31, сидов 8»); there by foot (bool: what the wait said at its open - a tick with both '' leaves the
    //       line empty, the window keeps its height); foot not given: there when either fact is;
    //   -l- the buttons (the steps as named to MelKit::under: a step less under a text).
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
    //       no block), one line cut with «…»; with facts_icon (the name of an icon; '' or none: no icon) a row of that
    //       icon (MEL_K_ICON_GROUP, text 2) -s- the facts, cut at pick_head_w (the folder of the window «Файлы на
    //       диске»);
    //   -m- the list {id}_list (list_box of pick_list), vis of its lines shown: the panel {id}_rows of them all from line
    //       top (pick_scroll: a step moves it), in it the lines of the window of lines round the top (pick_span: not
    //       all of a long list), each line {id}_r<k> at its place (pick_row: one geometry in every state, a step
    //       changes it by its children) of the item line(k) gives (pick_line: the plate of the focus at the top of a
    //       line, so the gap above the list is to it); a block of a size of its
    //       own on the line of the plate of the focus, MEL_K_DIALOG_INSET from the edges of the window (framed) - the
    //       texts of its lines on the line of the text of the window;
    //   -m- the foot {id}_foot (MEL_K_PX_CAPTION, text 3; '' or none: no block), one line - l from the plate of the
    //       focus of the last line (its line ends MEL_K_GAP_XS under it, pick_line).
    // $v: id, dim (see frame), title, facts, facts_icon, n (the lines; default none), line (callable: k -> MelKitItem,
    // line k: pick_line, pick_head), top, vis (default all), foot; list, the list
    // of the window (pick_list of its width - pick_w: as wide as a line needs, up to MEL_K_PICK_W_MAX - and of the
    // height of a line), the one the lines are built by (pick_line); bar (bool): more lines than vis - the scroll bar
    // (pick_bar) at the right of the list, its thumb {id}_thumb at top.
    /**
     * @param array<string, mixed> $v
     * @return MelKitItem
     */
    public static function pick($v)
    {
        /** @var array{w: int, W: int, step: int, inset: int} $l */
        $l = $v['list'];
        $f = self::frame($v, 1, '', self::pick_text_w($l), MEL_K_PICK_W_MAX);
        $p = $f['p'];
        $blocks = array();
        $gaps = array();
        $facts = isset($v['facts']) ? (string) $v['facts'] : '';
        if ($facts !== '')
        {
            $icon = isset($v['facts_icon']) ? (string) $v['facts_icon'] : '';
            $blocks[] = self::group("{$p}_facts", $icon === '' ? self::text($facts, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
                array('w' => $f['tw'])) : self::row(array(self::icon($icon, MEL_K_ICON_GROUP, MEL_K_C_TEXT2),
                self::text($facts, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => self::pick_head_w($l)))), 's',
                'pick facts'));
            $gaps[] = self::under($f['head'], 'm');
        }
        $n = isset($v['n']) ? (int) $v['n'] : 0;
        $vis = min($n, isset($v['vis']) ? max(1, (int) $v['vis']) : $n);
        $top = isset($v['top']) ? (int) $v['top'] : 0;
        $in = array();
        list($lo, $hi) = self::pick_span($top, $n, $vis);
        for ($k = $lo; $k < $hi; $k++)
            $in[] = self::pick_row($p, $l, $k, call_user_func($v['line'], $k));
        $gaps[] = self::under($blocks ? $blocks[0] : $f['head'], 'l');
        $bar = !empty($v['bar']) && $n > $vis ? self::pick_bar($l, $n, $vis, $top, "{$p}_thumb") : null;
        $list = self::list_box($l, $vis, mel_gc_panel("{$p}_rows", self::pick_scroll($n, $top, $l), $in), "{$p}_list",
            $bar ? $bar[0]['defs'] : array(), $bar ? $bar[0]['x1'] - $l['w'] : 0);
        $list['fixed'] = true;
        $blocks[] = $list;
        $foot = isset($v['foot']) ? (string) $v['foot'] : '';
        if ($foot !== '')
        {
            $gaps[] = self::under($list, 'm');
            $blocks[] = self::pick_foot($p, $foot, $f['tw']);
        }
        return self::framed($f, $blocks, $gaps);
    }

    // The foot of the window pick: the group {id}_foot of the text $foot (MEL_K_PX_CAPTION, text 3), $w wide, «N из M»
    // under the lines; the partial build of mel_ovl_pick_moved changes its children alone, building no line and no
    // window.
    /**
     * @param string $id
     * @param string $foot
     * @param int $w
     * @return MelKitItem
     */
    public static function pick_foot($id, $foot, $w)
    {
        return self::group("{$id}_foot", self::text($foot, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, array('w' => $w)));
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
    // With pars (the biography of a person, owner 19.12.2026, knowledge/melange/design-person-page-row-head.md) the
    // text is of paragraphs instead (text_pars), text unused; the bar of either as high as MEL_K_DIALOG_TEXT_LINES lines.
    // $v: id, dim (see frame), title, facts, text, pars, top, buttons (as dialog). -> it, the window (as dialog); top,
    // the first line shown; up, down: the first line of the page before and after (top itself: none). A line: of the
    // wrap of text, or with pars a row of text_pars (a line of a title or of a text, from the first of the first
    // paragraph).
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
        $out = array('top' => 0, 'up' => 0, 'down' => 0);
        $top = isset($v['top']) ? (int) $v['top'] : 0;
        $px = MEL_K_PX_DESCRIPTION;
        $o = array('ls' => MEL_K_STEP_DIALOG_TEXT - $px);
        if (isset($v['pars']) && is_array($v['pars']))
            $pg = self::text_pars($v['pars'], $f['tw'], $top);
        else
        {
            $pg = null;
            $text = isset($v['text']) ? mel_clean(self::utf8((string) $v['text'])) : '';
            $lines = $text !== '' ? self::wrap($text, $px, MEL_K_FACE_REGULAR, $f['tw'] - MEL_K_GAP_M, PHP_INT_MAX)
                : array();
            if ($lines)
            {
                $step = MEL_K_STEP_DIALOG_TEXT;
                // A line from the top of its capitals to its descenders; the lines a step apart.
                $one = self::text($lines[0], $px, MEL_K_C_TEXT2);
                $lh = $one['bottom'] - $one['top'];
                $at = self::pages(array_fill(0, count($lines), $lh), $step - $lh,
                    $lh + (MEL_K_DIALOG_TEXT_LINES - 1) * $step, $top);
                $pg = array('it' => self::text(array_slice($lines, $at['top'], $at['end'] - $at['top']), $px,
                    MEL_K_C_TEXT2, $o), 'more' => $at['max'] > 0, 'share' => $at['share'], 'part' => $at['part'],
                    'top' => $at['top'], 'up' => $at['up'], 'down' => $at['down']);
            }
        }
        if ($pg !== null)
        {
            $page = $pg['it'];
            // The bar as high as MEL_K_DIALOG_TEXT_LINES lines of the text, a full page.
            if ($pg['more'])
            {
                $full = self::untraced(array(__CLASS__, 'text'), array(array_fill(0, MEL_K_DIALOG_TEXT_LINES, 'Ая'),
                    $px, MEL_K_C_TEXT2, $o));
                $page = self::row(array(self::hang($page), self::spring(), self::hang(self::bar('scroll',
                    MEL_K_PANEL_SCROLL_W, $full['bottom'] - $full['top'], $pg['share'], array('part' => $pg['part'],
                    'id' => "{$p}_thumb")))), 0, 'text box', array('w' => $f['tw']));
            }
            $gaps[] = self::under($blocks ? $blocks[0] : $f['head'], 'l');
            $blocks[] = self::group("{$p}_text", $page);
            $out = array('top' => $pg['top'], 'up' => $pg['up'], 'down' => $pg['down']);
        }
        return array('it' => self::framed($f, $blocks, $gaps)) + $out;
    }

    // The list of the window pick $W wide (pick_w): its lines $step high, as wide as the window less MEL_K_DIALOG_INSET
    // a side (the plate of the focus); their texts and the bar from the line of the text of the window (inset:
    // MEL_K_DIALOG_PAD from the edge of the window); W, the width of the window (MelKitList).
    /**
     * @param int $W
     * @param int $step
     * @return MelKitList
     */
    public static function pick_list($W, $step)
    {
        return array('w' => $W - 2 * MEL_K_DIALOG_INSET, 'W' => $W, 'step' => $step,
            'inset' => MEL_K_DIALOG_PAD - MEL_K_DIALOG_INSET);
    }

    // The width of the window pick whose lines are to have a text $fit wide whole (between the pads of the window, as
    // the line of the text and the right pad): MEL_K_DIALOG_W at least, MEL_K_PICK_W_MAX at most.
    /**
     * @param int $fit
     * @return int
     */
    public static function pick_w($fit)
    {
        return max(MEL_K_DIALOG_W, min(MEL_K_PICK_W_MAX, $fit + 2 * MEL_K_DIALOG_PAD));
    }

    // The width of a text of a line of list $l of the window pick (pick_list): the line less its inset a side.
    /**
     * @param MelKitList $l
     * @return int
     */
    public static function pick_text_w($l)
    {
        return $l['w'] - 2 * $l['inset'];
    }

    // The window of lines of the window pick of $n lines, $vis shown from line $top, that it holds: array(first, past the
    // last). A step costs the shell by all the components of the screen and a long list (the files of an anime, 1000) is
    // long to build, so not all the lines (as mel_gc_rows_span): those shown and a page above and below them, so that a
    // line that scrolls out is still there while it slides; the window moves by $vis lines, 3 pages in all. Of the top
    // alone.
    /**
     * @param int $top
     * @param int $n
     * @param int $vis
     * @return array{int, int}
     */
    public static function pick_span($top, $n, $vis)
    {
        $vis = max(1, $vis);
        $b = $top - $top % $vis;
        return array(max(0, $b - $vis), min($n, $b + 2 * $vis));
    }

    // Line $k of list $l of the window pick of prefix $p, the item $it (pick_line): the panel {p}_r<k> at its place among
    // the lines (list_line_place: one geometry in every state, a step changes it by its children).
    /**
     * @param string $p
     * @param MelKitList $l
     * @param int $k
     * @param MelKitItem $it
     * @return MelGcComp
     */
    public static function pick_row($p, $l, $k, $it)
    {
        return mel_gc_panel("{$p}_r$k", self::list_line_place($l, $k), $it['defs']);
    }

    // The geometry of the panel {id}_rows of the $n lines of list $l of the window pick from line $top up: of a full
    // view and of a step that scrolls.
    /**
     * @param int $n
     * @param int $top
     * @param MelKitList $l
     * @return MelGcGeom
     */
    public static function pick_scroll($n, $top, $l)
    {
        return self::list_place($l, $n, $top);
    }

    // The scroll bar of the list $l of the window pick, $n lines, $vis of them shown from line $top (bar scroll, its
    // thumb $id, as panel_scroll): MEL_K_PANEL_SCROLL_W wide, MEL_K_GAP_XS from the right edge of the window (in the
    // inset at the right of the plate of the focus, as the bar of a side panel), from the top of the plate of the focus
    // of the first line shown to the bottom of that of the last - in the coordinates of the clip of the list (list_box).
    // -> array(the bar, the geometry of its thumb $id: what a step that scrolls moves it to).
    /**
     * @param MelKitList $l
     * @param int $n
     * @param int $vis
     * @param int $top
     * @param string $id
     * @return array{MelKitItem, MelGcGeom}
     */
    public static function pick_bar($l, $n, $vis, $top, $id)
    {
        list($share, $part) = self::scroll_share($top, $n, $vis);
        $x = $l['w'] + MEL_K_DIALOG_INSET - MEL_K_GAP_XS - MEL_K_PANEL_SCROLL_W;
        $h = $vis * $l['step'] - MEL_K_GAP_XS;
        $b = self::bar_at('scroll', $x, 0, MEL_K_PANEL_SCROLL_W, $h, $share, array('part' => $part, 'id' => $id));
        return array($b, self::thumb_geom($x, 0, MEL_K_PANEL_SCROLL_W, $h, $share, $part));
    }

    // A line of the window pick (pick_list), in its coordinates: the place of the plate of the focus at its top, the line
    // less MEL_K_GAP_XS at its foot (the gap to the next line) - on the focus ($on) the plate row_on there; in the middle
    // of that place $head -s- $under (by stack: a row of a text and the plates on its line, the text under it - as wide as
    // the line less its inset a side), the top of $head that of a plate b2 on its line whatever it shows (a place with no
    // ink, MEL_K_PLATE_H) - one place of the texts in every line; $share > 0 the bar progress (MEL_K_LIST_BAR_H)
    // at the bottom of the place, from the inset to as far from the right end. $under null: $head alone, one line (the
    // window «Трейлеры»). $l: the list of the window (pick_list).
    /**
     * @param MelKitItem $head
     * @param MelKitItem|null $under
     * @param bool $on
     * @param float|int $share
     * @param MelKitList $l
     * @return MelKitItem
     */
    public static function pick_line($head, $under, $on, $share, $l)
    {
        $h = $l['step'] - MEL_K_GAP_XS;
        $items = array();
        if ($on)
            $items[] = self::plate('row_on', $l['w'], $h);
        $head = self::row(array(self::image('', 0, MEL_K_PLATE_H), $head), 0, 'pick top');
        $c = $under !== null ? self::stack(array($head, $under), self::under($head, 's'), 'pick line') : $head;
        $items[] = self::move($c, $l['inset'] - $c['x0'], (int) round(($h - $c['top'] - $c['bottom']) / 2));
        if ($share > 0)
            $items[] = self::across(self::bar('progress', $l['w'] - 2 * $l['inset'], MEL_K_LIST_BAR_H, $share), 'left',
                $l['inset'], $l['w'] - $l['inset'], $h - MEL_K_LIST_BAR_H);
        return self::join('pick_line', $items);
    }

    // A head of a group of lines of the window pick (pick_list), a line the cursor does not stand on (the skip of
    // mel_ovl_pick_step): the icon $icon (MEL_K_ICON_GROUP, text 3) -s- $label (MEL_K_PX_SECONDARY, text 2, as given:
    // the caller cuts it to pick_head_w, past it cut with «…») at the place of the texts of a line (pick_line, never in
    // focus); $rule (an id; '': none) the rule list_rule on the top edge of the line - a head after other lines, not the
    // first of the list. The folders of the window «Файлы на диске» (owner 18.12.2026, D). $l: the list of the window
    // (pick_list).
    /**
     * @param string $icon
     * @param string $label
     * @param string $rule
     * @param MelKitList $l
     * @return MelKitItem
     */
    public static function pick_head($icon, $label, $rule, $l)
    {
        $it = self::pick_line(self::row(array(self::icon($icon, MEL_K_ICON_GROUP, MEL_K_C_TEXT3),
            self::text($label, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => self::pick_head_w($l)))), 's',
            'pick head'), null, false, 0, $l);
        return $rule === '' ? $it : self::join('pick_line', array(self::list_rule($l, $rule, 0), $it));
    }

    // The width of the label of a row of an icon of a group (MEL_K_ICON_GROUP) -s- a label in the window pick of list $l
    // (pick_list): the text of a line (pick_text_w) less the icon and the gap - a head (pick_head) and the facts with
    // facts_icon (the text of the window is as wide as that of a line, pick_w), the label cut to it by the caller.
    /**
     * @param MelKitList $l
     * @return int
     */
    public static function pick_head_w($l)
    {
        return self::pick_text_w($l) - MEL_K_ICON_GROUP - MEL_K_GAP_S;
    }

    // The frame of the window of dialog, wait_box and pick, what does not depend on its middle; nothing of it has a
    // coordinate (framed sets it). $v: id, icon, tone, title, buttons (see dialog), dim (dim_strong: the shade
    // MEL_K_C_DIM_STRONG, the window of the copies over the own card; no key or '': MEL_K_C_SCRIM; any other value,
    // the string 'none' too: logged once, MEL_K_C_SCRIM); the title in $lines lines at most; $side: the text at the
    // right of the line of the title (the time of a wait; '' none), the title cut MEL_K_GAP_M before it; $fit: the
    // width a line of the middle is to have whole (0: none asked); $max: the widest the window may be. ->
    //   p     the prefix of the ids;
    //   dim   the colour of the shade;
    //   W     the width of the window: MEL_K_DIALOG_W, wider by its buttons or for $fit up to $max;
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
     * @param int $max
     * @return array{p: string, dim: string, W: int, in: int, tw: int, head: MelKitItem, side: MelKitItem|null, rows: list<MelKitItem>}
     */
    private static function frame($v, $lines = 2, $side = '', $fit = 0, $max = MEL_K_DIALOG_W_MAX)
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
        $W = max(MEL_K_DIALOG_W, min($max, $need + 2 * MEL_K_DIALOG_PAD));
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

    // The text of paragraphs of the window text_box: $pars, list of array(the title of a section or '', its text)
    // (mel_cm_bio_pars; a title with no text there is a paragraph of the title alone), each title and text one line
    // of its own (mel_clean), wrapped as the text of text_box (MEL_K_GAP_M short of the right of $tw, the room of the
    // bar): the rows - the lines of the title (text 1) and of the text (text 2), both MEL_K_PX_DESCRIPTION a step
    // MEL_K_STEP_DIALOG_TEXT; a paragraph the title -xs- its text, -m- between two (with no titles too). A page: from
    // a row as many as fit the height of MEL_K_DIALOG_TEXT_LINES lines of the window (from the top of the capitals of
    // the first to the baseline of the last), a line of a title never the last of a page (it goes to the next with its
    // text); the pages one after another from the first row, the last one what is left. $top: a row, the page it is on
    // (before the first: the first, past the last: the last). -> it, the page (no bar; a single page as high as it
    // is); more, more than a page (text_box draws the scroll bar then, as high whatever the page - the window keeps its
    // height); share, part: the place and the size of the thumb at the page (as of pages); top, its first row; up,
    // down: the first row of the page before and after (top itself: none); null when no paragraph has a line.
    /**
     * @param array<mixed> $pars
     * @param int $tw
     * @param int $top
     * @return array{it: MelKitItem, more: bool, share: int|float, part: int|float, top: int, up: int, down: int}|null
     */
    private static function text_pars($pars, $tw, $top)
    {
        $px = MEL_K_PX_DESCRIPTION;
        $o = array('ls' => MEL_K_STEP_DIALOG_TEXT - $px);
        // The gaps of a paragraph: from its title to its text, from one paragraph to the next.
        $gap_head = 'xs';
        $gap_par = 'm';
        // The rows: array(h a line of a title | l of a text, the line, the paragraph).
        $rows = array();
        foreach (array_values($pars) as $i => $par)
            foreach (array('h' => $par[0], 'l' => $par[1]) as $kind => $s)
            {
                $s = mel_clean(self::utf8((string) $s));
                foreach ($s !== '' ? self::wrap($s, $px, MEL_K_FACE_REGULAR, $tw - MEL_K_GAP_M, PHP_INT_MAX) : array()
                    as $wl)
                    $rows[] = array($kind, $wl, $i);
            }
        $n = count($rows);
        if (!$n)
            return null;
        // Where each row stands: $y the top of its capitals from that of the first, as the stacks of a page set them -
        // from the line of a row to that of the next a step in a text, more after a title (gap_head) and after a
        // paragraph (gap_par); a row from the top of its capitals to its baseline $one high. Measured, not drawn.
        $mk = array(__CLASS__, 'text');
        $probe = self::untraced($mk, array('Ая', $px, MEL_K_C_TEXT2, $o));
        $one = self::height(array($probe), 0);
        $step = array('line' => self::height(array(self::untraced($mk, array(array('Ая', 'Ая'), $px, MEL_K_C_TEXT2,
            $o))), 0), 'head' => self::height(array($probe, $probe), $gap_head),
            'par' => self::height(array($probe, $probe), $gap_par));
        $y = array(0);
        for ($r = 1; $r < $n; $r++)
            $y[$r] = $y[$r - 1] + $step[$rows[$r][2] !== $rows[$r - 1][2] ? 'par' : ($rows[$r][0] !== $rows[$r - 1][0] ?
                'head' : 'line')] - $one;
        $H = $one + (MEL_K_DIALOG_TEXT_LINES - 1) * ($step['line'] - $one);
        $starts = array();
        for ($a = 0; $a < $n; $a = $b)
        {
            $starts[] = $a;
            for ($b = $a + 1; $b < $n && $y[$b] - $y[$a] + $one <= $H; $b++);
            while ($b < $n && $b - 1 > $a && $rows[$b - 1][0] === 'h')
                $b--;
        }
        $last = count($starts) - 1;
        for ($pi = $last; $pi > 0 && $starts[$pi] > $top; $pi--);
        $a = $starts[$pi];
        $b = $pi < $last ? $starts[$pi + 1] : $n;
        $parts = array();
        for ($r = $a; $r < $b; $r = $e)
        {
            $by_kind = array('h' => array(), 'l' => array());
            for ($e = $r; $e < $b && $rows[$e][2] === $rows[$r][2]; $e++)
                $by_kind[$rows[$e][0]][] = $rows[$e][1];
            $t = $by_kind['l'] ? self::text($by_kind['l'], $px, MEL_K_C_TEXT2, $o) : null;
            if ($by_kind['h'])
            {
                $head = self::text($by_kind['h'], $px, MEL_K_C_TEXT1, $o);
                $parts[] = $t !== null ? self::stack(array($head, $t), $gap_head, 'text par') : $head;
            }
            elseif ($t !== null)
                $parts[] = $t;
        }
        return array('it' => self::stack($parts, $gap_par, 'text pars'), 'more' => $last > 0,
            'share' => $last > 0 ? $y[$a] / $y[$starts[$last]] : 0.0,
            'part' => $last > 0 ? ($y[$b - 1] - $y[$a] + $one) / ($y[$n - 1] + $one) : 1.0,
            'top' => $a, 'up' => $starts[max(0, $pi - 1)], 'down' => $starts[min($last, $pi + 1)]);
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
            self::trace('window', array($body), array(), $p, array('x0' => $x0, 'x1' => $x1, 'text' => $tx,
                'icon' => $f['in'] > 0, 'w' => $W, 'h' => $h, 'at' => $at));
        $out = self::box(array(mel_gc_rect(mel_gc_at(1920, 1080, 0, 0), $f['dim'], "{$p}_dim"), $win), 0, 0, 1920,
            1080);
        $out['kind'] = 'dialog';
        return $out;
    }
}
