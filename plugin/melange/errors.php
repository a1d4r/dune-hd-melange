<?php
// Reasons of a reply kept, at most: the memory of the Dune; the others only counted.
define('MEL_ERRORS_MAX', 30);
// Reasons in a dialog of a lazy episode, at most (mel_errors_labels).
define('MEL_ERRORS_LABELS', 5);
// Characters of a reason in a label of a dialog of the usual width (mel_errors_labels), its own
// ellipsis included (a row of the window: MEL_ROW_LINE): the shell replaces the middle of a
// longer one with "...".
define('MEL_ERROR_LABEL', 48);

// No reasons (MelErrors): 'lines' - different reasons, up to MEL_ERRORS_MAX;
// 'more' - different ones past them.
/**
 * @return MelErrors
 */
function mel_no_errors()
{
    return array('lines' => array(), 'more' => 0);
}

// Reason $line added to $errors: a line there already (or counted past MEL_ERRORS_MAX, in 'past') not again; else in
// 'lines', past MEL_ERRORS_MAX counted in 'more' (and noted in 'past').
/**
 * @param MelErrors $errors
 * @param string $line
 * @return void
 */
function mel_errors_add(&$errors, $line)
{
    if (in_array($line, $errors['lines'], true) || isset($errors['past'][$line]))
        return;
    if (count($errors['lines']) < MEL_ERRORS_MAX)
        $errors['lines'][] = $line;
    else
    {
        $errors['more']++;
        $errors['past'][$line] = true;
    }
}

// How many different reasons.
/**
 * @param MelErrors $errors
 * @return int
 */
function mel_errors_total($errors)
{
    return count($errors['lines']) + $errors['more'];
}

// The error key of a reply of a list: err_no_streams with the reasons of the error streams ->
// err_sources_failed; any other key as it is.
/**
 * @param array{error: string, errors?: MelErrors} $res
 * @return string
 */
function mel_reply_key($res)
{
    return $res['error'] === 'err_no_streams' && isset($res['errors']) && $res['errors']['lines'] ?
        'err_sources_failed' : $res['error'];
}

// The reasons as a submenu of the side panel «$title» (the item "Ошибки аддонов" of the list of releases, "Ошибки
// балансеров" of the online list): its texts with no cursor (kit_panel.php, a text), the first MEL_ERRORS_MAX and
// "and N more" as the window (mel_errors_dialog: that one is of a screen with no panel, mel_errors_only_dialog).
/**
 * @param string $title
 * @param string $lang
 * @param MelErrors $errors
 * @return MelKpSubDesc
 */
function mel_errors_panel($title, $lang, $errors)
{
    return array('title' => $title, 'text' => mel_errors_rows($lang, $errors, MEL_ERRORS_MAX));
}

// A reply of error streams only -> the window of its reasons
// instead of err_no_streams; else null. $res: the error of mel_fetch, or another
// one without 'errors'.
/**
 * @param string $lang
 * @param array{error: string, detail: string, errors?: MelErrors} $res
 * @return MelAction|null
 */
function mel_errors_only_dialog($lang, $res)
{
    return isset($res['errors']) && $res['errors']['lines'] && mel_reply_key($res) === 'err_sources_failed' ?
        mel_errors_dialog(mel_tr($lang, 'errors_title'), $lang, $res['errors']) : null;
}

// The first $max reasons, then "and N more" of the others (lines of plain text).
/**
 * @param string $lang
 * @param MelErrors $errors
 * @param int $max
 * @return list<string>
 */
function mel_errors_rows($lang, $errors, $max)
{
    $rows = array_slice($errors['lines'], 0, $max);
    $rest = mel_errors_total($errors) - count($rows);
    if ($rest > 0)
        $rows[] = str_replace('{n}', strval($rest), mel_tr($lang, 'errors_more'));
    return $rows;
}

// The reasons as labels of a dialog of a lazy episode: its
// buttons stay in view. Equal ones by the whole reason, not by the cut label.
/**
 * @param string $lang
 * @param MelErrors $errors
 * @return list<string>
 */
function mel_errors_labels($lang, $errors)
{
    $cut = array();
    foreach (array_unique($errors['lines']) as $line)
        $cut[] = mel_error_cut($line, MEL_ERROR_LABEL);
    return mel_errors_rows($lang, array('lines' => $cut, 'more' => $errors['more']), MEL_ERRORS_LABELS);
}

// The reason of error stream $st (its streamData $sd), one line: "name: reason",
// no icon in the name, masked before the cut (a URL or a UUID across it stays
// hidden). No text at all is a reason too: "?".
/**
 * @param array<mixed> $st
 * @param array<mixed> $sd
 * @return string
 */
function mel_error_line($st, $sd)
{
    $e = mel_arr($sd, 'error');
    $name = mel_str($e, 'title');
    if ($name === '')
        $name = mel_str($st, 'name');
    $why = mel_str($e, 'description');
    if ($why === '')
        $why = mel_str($st, 'description');
    // Only the icon: "[RD]" and "[TB]" tell two add-ons apart.
    // A name of "%" only - the reason alone.
    $name = mel_no_tr_key(trim(strval(preg_replace('/\\[\\s*[' . MEL_EMOJI . ']+\\s*\\]|[' . MEL_EMOJI . ']+/u', '', $name))));
    $line = $name !== '' && $why !== '' && $name !== $why ? "$name: $why" : ($name !== '' ? $name : $why);
    // Runs of control bytes and spaces, C1 controls too -> one space. Two passes:
    // a repeated group recurses in PCRE 8.11, a long run kills php_server.
    $line = preg_replace('/[\x00-\x20\x7F]+/', ' ', strval(preg_replace('/\xC2[\x80-\x9F]/', ' ', $line)));
    $line = mel_no_tr_key(trim(strval(mel_mask(strval($line)))));
    // Not UTF-8 would break the JSON of the whole dialog.
    if ($line === '' || !preg_match('//u', $line))
        return '?';
    return mel_error_cut($line, MEL_ROW_LINE);
}

// Error streams of the reply (streamData.type "error": a failed add-on, a bad
// config): the text of the first 3 and the count in the log, masked before the
// cut. -> the reasons, no equal ones, in the order of the reply.
/**
 * @param array<mixed> $streams
 * @return MelErrors
 */
function mel_error_streams($streams)
{
    $n = 0;
    $errors = mel_no_errors();
    foreach ($streams as $st)
    {
        $sd = mel_arr($st, 'streamData');
        if (mel_str($sd, 'type') !== 'error')
            continue;
        mel_errors_add($errors, mel_error_line($st, $sd));
        if (++$n > 3)
            continue;
        $e = mel_arr($sd, 'error');
        $parts = array();
        foreach (array(mel_str($st, 'name'), mel_str($st, 'description'), mel_str($e, 'title'),
            mel_str($e, 'description')) as $p)
        {
            $p = mel_cut(mel_mask(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $p)), 200);
            if ($p !== '' && !in_array($p, $parts, true))
                $parts[] = $p;
        }
        mel_log("error stream $n: " . implode(' | ', $parts));
    }
    if ($n > 0)
        mel_log("error streams: $n");
    // The lines past the limit are of this reply alone: not kept (thousands of add-ons failed: the memory of the Dune).
    unset($errors['past']);
    return $errors;
}
