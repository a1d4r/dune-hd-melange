<?php
// The texts for people of a size and a speed (mel_size_str, mel_speed_str), of a word by a number (mel_gc_plural)
// and of the number of an episode (mel_se). Required by main.php after dialogs.php; functions only. PHP 5.3.6.

// --- The texts of a size and a speed.

// "51.6 ГБ" in the shell language ($lang of play_action: ru or another).
/**
 * @param int|float $b
 * @param string $lang
 * @return string
 */
function mel_size_str($b, $lang)
{
    if ($b >= 1073741824.0)
        return number_format($b / 1073741824.0, 1, '.', '') . ' ' . mel_tr($lang, 'size_gb');
    return number_format($b / 1048576.0, 0, '.', '') . ' ' . mel_tr($lang, 'size_mb');
}

// "1.5 МБ/с" of the download speed of TorrServer (B/s): under 1 MB/s in KB/s,
// rounded up (over 50 B/s is never "0", as TorrServe); 50 B/s or less (unless
// $zero: from 0 on), negative, over 10 GB/s (nonsense), not a number (NAN,
// INF, a string) -> "—".
/**
 * @param mixed $bps
 * @param string $lang
 * @param bool $zero
 * @return string
 */
function mel_speed_str($bps, $lang, $zero = false)
{
    $b = is_int($bps) || is_float($bps) ? floatval($bps) : -1.0;
    // PHP 5.3: NAN > 50 is true.
    if (!is_finite($b) || $b < 0 || (!$zero && $b <= 50) || $b > 10737418240.0)
        return '—';
    return $b >= 1048576 ? number_format($b / 1048576, 1, '.', '') . ' ' . mel_tr($lang, 'speed_mbs') :
        number_format(ceil($b / 1024), 0, '.', '') . ' ' . mel_tr($lang, 'speed_kbs');
}

// The word <$key>_one/_few/_many for $n: English 1 / else, Russian by the
// last digit (1, 2-4, else; 11-14 as 5).
/**
 * @param string $lang
 * @param int $n
 * @param string $key
 * @return string
 */
function mel_gc_plural($lang, $n, $key)
{
    if ($lang === 'en')
        $form = $n === 1 ? 'one' : 'many';
    else
    {
        $m = $n % 100 >= 11 && $n % 100 <= 14 ? 5 : $n % 10;
        $form = $m === 1 ? 'one' : ($m >= 2 && $m <= 4 ? 'few' : 'many');
    }
    return mel_tr($lang, "{$key}_$form");
}

// "S2 E4": the number of an episode for people (the log keeps "S02E04").
/**
 * @param int $s
 * @param int $e
 * @return string
 */
function mel_se($s, $e)
{
    return "S$s E$e";
}
