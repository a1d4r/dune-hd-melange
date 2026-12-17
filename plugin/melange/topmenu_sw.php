<?php
// The item MELANGE of the top menu, the switch of the plugin (the menu file: topmenu.php; this needs main.php and
// tv_tab.php too): the key topmenu of settings.json against what is - the line "melange:tv = melange" of epf_mapping.txt
// (mel_tv_tm_mapped) and our item in the menu file; an action needed - the files, then the chain of the answer of the
// place.
// PHP 5.3.6. Types in the PHPDoc: phpstan-types.neon of the repository.

// --- The switch of the plugin: the places are an input of Melange after a save (mel_tm_input, the tick of the settings
// screen with it), the update_action (mel_tv_update: each call, the firmware menu by its hash) and the timer (mel_tv_timer:
// at a change of its state only the flag, mel_tm_need).
// The move out of "TV" once (mel_tm_mig_*, below): Melange the TV application before this version goes to its item.

// The mark of the move in data_dir, one word: no (none), due (the next update_action moves), sent (the action of shell_ext
// went, mel_tm_mig_go), done (its callback came, mel_tm_mig_done), lost (sent found by another php_server: the callback
// did not come; as done, the line of the log once).
define('MEL_TM_MIG', 'topmenu_migrate');

class MelTm
{
    // MelTv::$sig (mel_settings_sig of the operation) of the last input checked (mel_tm_input); null: none since a start
    // of php_server or the opening of the settings screen (its first tick checks).
    /** @var string|null */
    public static $seen = null;
    // The key of the last action (mel_tm_key: the settings, the firmware menu, the plan): none again for it in this
    // php_server - a chain the shell did not do is not sent at every tick. Forgotten when nothing is to do (mel_tm_pending):
    // a new difference (our line cut out by another writer) gets one try.
    /** @var string|null */
    public static $done = null;
    // The key "done already" went to the log for: once a key.
    /** @var string|null */
    public static $told = null;
    // The word of MEL_TM_MIG as known in this php_server (mel_tm_mig_seen); null: not read yet.
    /** @var string|null */
    public static $mig = null;
}

// The settings screen opened: its first tick checks whatever the settings (mel_tm_input).
/**
 * @return void
 */
function mel_tm_recheck()
{
    MelTm::$seen = null;
}

// The item wanted: topmenu of the settings of the operation and no switch topmenu_off in data_dir. The callers pass it to
// mel_tm_need and mel_tm_sync.
/**
 * @return bool
 */
function mel_tm_want()
{
    return Mel::$settings['topmenu'] && !mel_tm_off(mel_data_dir());
}

// Our item can be shown at once: the firmware (mel_tm_fw_ok) and reload_topmenu in the API (none in r22). Else the switch
// does nothing.
/**
 * @return bool
 */
function mel_tm_can()
{
    return mel_tm_fw_ok() && defined('PluginUpdateRowsMenuActionData::reload_topmenu');
}

// Our line in the menu file (ours always has it).
/**
 * @return bool
 */
function mel_tm_has()
{
    $f = mel_tm_path('cfg');
    clearstatcache();
    return is_file($f) && strpos((string) file_get_contents($f), "\n" . MEL_TM_LINE) !== false;
}

// What is wanted ($want, mel_tm_want) against what is, nothing written: null - nothing to do; else want, map (the line
// of epf_mapping.txt to be added, wanted, with our item there or to be put in; to go, not wanted), file (mel_tm_add: our
// item to be put in, our file made anew of another firmware menu or removed when no copy can be made; mel_tm_remove: our
// line in the file, not wanted), state (of mel_tm_state, 'off' not wanted). A file of another writer our item can not go
// into: none.
/**
 * @param bool $want
 * @return array{want: bool, map: bool, file: bool, state: string}|null
 */
function mel_tm_plan($want)
{
    $dir = mel_data_dir();
    $st = 'off';
    $mapped = mel_tv_tm_mapped();
    if ($want)
    {
        $s = mel_tm_state($dir);
        $st = $s['state'];
        $map = !$mapped && $st !== 'failed';
        $file = $st === 'own' || $st === 'foreign' || ($st === 'failed' && mel_tm_own($dir));
    }
    else
    {
        $map = $mapped;
        $file = mel_tm_has();
    }
    return $map || $file ? array('want' => $want, 'map' => $map, 'file' => $file, 'state' => $st) : null;
}

// The plan of $want (mel_tm_plan); nothing to do - the key of the last action forgotten (MelTm::$done).
/**
 * @param bool $want
 * @return array{want: bool, map: bool, file: bool, state: string}|null
 */
function mel_tm_pending($want)
{
    $p = mel_tm_plan($want);
    if ($p === null)
        MelTm::$done = MelTm::$told = null;
    return $p;
}

// The key of an action of the plan $p: the settings, the md5 of the firmware menu, the plan.
/**
 * @param array{want: bool, map: bool, file: bool, state: string} $p
 * @return string
 */
function mel_tm_key($p)
{
    $fw = mel_tm_path('fw');
    return mel_settings_sig() . ' ' . (is_file($fw) ? md5_file($fw) : '') . ' ' . ($p['want'] ? 1 : 0) . ($p['map'] ? 1 : 0) .
        ($p['file'] ? 1 : 0) . ' ' . $p['state'];
}

// An action of $want (mel_tm_want) wanted and not done already (MelTm::$done): the timer sets the flag for the
// update_action then.
/**
 * @param bool $want
 * @return bool
 */
function mel_tm_need($want)
{
    if (!mel_tm_can())
        return false;
    $p = mel_tm_pending($want);
    return $p !== null && mel_tm_key($p) !== MelTm::$done;
}

// $post, the answer of the place $where (for the log), after the action the switch wants (mel_tm_plan): on - the EPF of
// the item when no item is mapped to Melange yet (mel_tv_write in the language of $in, mel_tv_lang: the first show of the
// item is not empty), our item (mel_tm_add), the chain epf_mapping tv -> melange (when the line is not there) ->
// reload_topmenu -> $post; off - our item out (mel_tm_remove), epf_mapping tv -> '' (when the line is there) ->
// reload_topmenu -> $post. Nothing changed (our item not added, nothing removed): $post. $want: mel_tm_want of the caller.
// Once a key (mel_tm_key: the settings, the firmware menu, the plan; MelTm::$done), "done already" to the log once.
/**
 * @param mixed $post
 * @param string $where
 * @param stdClass $in
 * @param bool $want
 * @return mixed
 */
function mel_tm_sync($post, $where, $in, $want)
{
    if (!mel_tm_can())
        return $post;
    $p = mel_tm_pending($want);
    if ($p === null)
        return $post;
    $key = mel_tm_key($p);
    $on = $p['want'] ? 'on' : 'off';
    if (MelTm::$done === $key)
    {
        if (MelTm::$told !== $key)
            mel_log("topmenu: $where: $on, done already for these settings, none");
        MelTm::$told = $key;
        return $post;
    }
    MelTm::$done = $key;
    $epf = '';
    if ($p['want'])
    {
        if ($p['map'] && !mel_tv_mapped())
        {
            $new = null;
            $epf = ', EPF' . mel_tv_write(mel_tv_lang($in), $new, true);
        }
        $file = $p['file'] ? mel_tm_add() : 'same';
        $map = $p['map'] && $file !== 'failed' ? MEL_PLUGIN : null;
    }
    else
    {
        $file = $p['file'] ? mel_tm_remove() : 'same';
        $map = $p['map'] ? '' : null;
    }
    $send = $map !== null || $file === 'new';
    mel_log("topmenu: $where: $on, mapping " . ($map === null ? 'kept' : ($map === '' ? "''" : $map)) . ", file $file$epf" .
        ($send ? '' : ', no chain'));
    return $send ? mel_tm_chain($map, $post) : $post;
}

// plugin_update_epf_mapping tv -> $map (null: no such step) -> plugin_update_rows_menu reload_topmenu -> $post. The order
// of the probe on the device (experiments/topmenu_probe): the mapping first, then the menu read anew.
/**
 * @param string|null $map
 * @param mixed $post
 * @return MelAction
 */
function mel_tm_chain($map, $post)
{
    $a = array(GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_MENU_ACTION_ID, GuiAction::data => array(
        PluginUpdateRowsMenuActionData::post_action => $post,
        strval(constant('PluginUpdateRowsMenuActionData::reload_topmenu')) => true));
    if ($map === null)
        return $a;
    return array(GuiAction::handler_string_id => PLUGIN_UPDATE_EPF_MAPPING_ACTION_ID, GuiAction::data => array(
        PluginUpdateEpfMappingActionData::epf_id => MEL_TV_EPF,
        PluginUpdateEpfMappingActionData::mapped_plugin_name => $map,
        PluginUpdateEpfMappingActionData::sync_epfs => false,
        PluginUpdateEpfMappingActionData::post_action => $a));
}

// The answer $a of the input $in of Melange (handle_user_input) after the action of the switch (mel_tm_sync), when the
// settings are others than at the input checked last (MelTv::$sig of mel_tv_settings_seen: no file read here) - saved
// with the settings screen of the Dune closed, the first input of Melange after it (mel_tm_input_of: ENTER, POP UP; the
// tick of the settings screen too). Not an answer that starts the player (a vod_play in it anywhere): the input after it.
/**
 * @param stdClass $in
 * @param mixed $a
 * @return mixed
 */
function mel_tm_input($in, $a)
{
    $c = isset($in->control_id) && is_string($in->control_id) ? $in->control_id : '';
    if (!isset($in->handler_id) || $in->handler_id !== 'aio' || MelTv::$sig === MelTm::$seen || !mel_tm_input_of($c) ||
        mel_tm_vod($a))
        return $a;
    MelTm::$seen = MelTv::$sig;
    return mel_tm_sync($a, 'input ' . substr((string) preg_replace('/[^0-9A-Za-z_]/', '', $c), 0, 20), $in, mel_tm_want());
}

// An input of Melange the chain may come before (decision 8 of the spec: not under the player nor a window of the shell
// over it - the ticks and buttons of the waits, the end of the player, the next episode and its choice): the settings
// screen (setup*, its tick too), the catalog (cat_*: not the focus move cat_info), "Что посмотреть" (pick_*), the own card
// (card_*: not card_finish, GUI_EVENT_MENU_PLAYBACK_FINISH of mel_oc_acts - back from the player, the only card_* of an
// event of the player), "Подборки" (coll_*), a person (person_*), the own inputs of a list (mel_gc_own) and its screen of
// the seasons (gc_chosen, lp_chosen). No timer of a screen (cat_tick, pick_tick, card_load, coll_load, person_load; the
// others are of none of these): whether it ticks under the player is not seen on the device; only setup_tick, kept off
// under an overlay by kit_ovl. Not the update_action and the timer: their own.
/**
 * @param string $c
 * @return bool
 */
function mel_tm_input_of($c)
{
    if (strpos($c, 'setup') === 0)
        return true;
    if (strpos($c, 'cat_') === 0)
        return $c !== 'cat_info' && $c !== 'cat_tick';
    if (strpos($c, 'pick_') === 0)
        return $c !== 'pick_tick';
    if (strpos($c, 'card_') === 0)
        return $c !== 'card_finish' && $c !== 'card_load';
    if (strpos($c, 'coll_') === 0)
        return $c !== 'coll_load';
    if (strpos($c, 'person_') === 0)
        return $c !== 'person_load';
    return in_array($c, array_merge(mel_gc_own(), array('gc_chosen', 'lp_chosen')), true);
}

/**
 * @param mixed $a
 * @return bool
 */
function mel_tm_vod($a)
{
    if (!is_array($a))
        return false;
    if (isset($a[GuiAction::handler_string_id]) && $a[GuiAction::handler_string_id] === PLUGIN_VOD_PLAY_ACTION_ID)
        return true;
    foreach ($a as $v)
    {
        if (is_array($v) && mel_tm_vod($v))
            return true;
    }
    return false;
}

// --- The move out of "TV" (decision 4 of the spec): Melange the TV application before the update goes to its item MELANGE,
// "TV" left empty ("Press ENTER to choose a TV application"), once. Then never "TV" unset again: chosen there again, the
// rows are in both.

// At the start of an operation (main.php): the mark MEL_TM_MIG read once a php_server; none - the decision by the history,
// the mark written. due: the line "shell_ext:tv = melange" (mel_tv_app) and MEL_TV_TILES_FILE in data_dir (written by
// each update_action of 0.59.0 or newer while Melange is the TV application, so before this version: a new install chose
// "TV" with no such file) and our item can be shown (mel_tm_can). The firmware unknown yet (mel_fw_r 0: the shell may
// write versions.txt after the first operation) and the history for the move: no mark, the next operation decides. Else
// no, the line of the log only for the TV application. Whether the item goes in: mel_tm_mig_go. due: no at any operation
// with "TV" another one (chosen again later, Melange is not unset). sent read from the file: the callback never came,
// the mark lost and a line of the log, once.
/**
 * @return void
 */
function mel_tm_mig_seen()
{
    $dir = mel_data_dir();
    if (MelTm::$mig === null && $dir !== '')
    {
        $f = "$dir/" . MEL_TM_MIG;
        clearstatcache();
        if (is_file($f))
        {
            MelTm::$mig = trim(strval(file_get_contents($f, false, null, 0, 16)));
            if (MelTm::$mig === 'sent')
                mel_tm_mig_put('lost', 'sent, no callback came, none again');
        }
        else if (!mel_tv_app())
            mel_tm_mig_put('no', '');
        else if (!is_file("$dir/" . MEL_TV_TILES_FILE))
            mel_tm_mig_put('no', 'no ' . MEL_TV_TILES_FILE . ': chosen with this version');
        else if (mel_fw_r() !== 0)
            mel_tm_mig_put(mel_tm_can() ? 'due' : 'no', mel_tm_can() ? 'the TV application before the update' :
                'firmware r' . mel_fw_r());
    }
    if (MelTm::$mig === 'due' && !mel_tv_app())
        mel_tm_mig_put('no', 'not the TV application now');
}

// The mark $word, in memory whatever the file; $why: the line of the log ('' none).
/**
 * @param string $word
 * @param string $why
 * @return void
 */
function mel_tm_mig_put($word, $why)
{
    MelTm::$mig = $word;
    $ok = mel_write_file(mel_data_dir() . '/' . MEL_TM_MIG, $word);
    if ($why !== '' || !$ok)
        mel_log("topmenu: move: $word" . ($why !== '' ? ", $why" : '') . ($ok ? '' : ', the mark not written'));
}

/**
 * @return bool
 */
function mel_tm_mig_due()
{
    return MelTm::$mig === 'due';
}

// The update_action when due ("TV" Melange: mel_tm_mig_seen of the operation): our item in (mel_tm_add; the EPF the
// update wrote already), topmenu true in settings.json, the mark sent, then the action of shell_ext (mel_tm_mig_unset).
// null - no move: the firmware unknown yet (the mark due, the next update), or the mark no (topmenu_off, no item: "TV"
// unset with no item would lose Melange of both; the settings or the mark not written: "TV" kept), the answer of the
// switch then.
/**
 * @return MelAction|null
 */
function mel_tm_mig_go()
{
    if (!mel_tm_mig_due() || mel_fw_r() === 0)
        return null;
    $dir = mel_data_dir();
    $why = !mel_tm_can() ? 'firmware r' . mel_fw_r() : (mel_tm_off($dir) ? MEL_TM_OFF : '');
    $file = $why === '' ? mel_tm_add() : '';
    if ($why === '' && ($file === 'failed' || !mel_tm_has()))
        $why = "our item not put in ($file)";
    if ($why === '')
    {
        $s = mel_settings_read($dir, $why);
        $s['topmenu'] = true;
        if ($why === '' && !mel_tv_settings_put($s, 'topmenu', true))
            $why = 'settings.json not written';
    }
    if ($why !== '')
    {
        mel_tm_mig_put('no', $why . ', "TV" kept');
        return null;
    }
    if (!mel_write_file("$dir/" . MEL_TM_MIG, 'sent'))
    {
        MelTm::$mig = 'no';
        mel_log('topmenu: move: no, the mark sent not written, "TV" kept');
        return null;
    }
    MelTm::$mig = 'sent';
    mel_log("topmenu: move: sent, item $file, topmenu saved, apply_tv_configuration _unset of shell_ext");
    return mel_tm_mig_unset();
}

// "TV" unset as by its dialog ("Not set"): the public action apply_tv_configuration of shell_ext, its params strings.
// shell_ext runs next_action as the post_action of its own answer, so in its name (main_entry_handler.php r25
// apply_tv_configuration): a plugin_update_epf_mapping there would be "shell_ext:tv" - only our callback topmenu_done,
// which maps our item (as the probe on the device, experiments/topmenu_probe).
/**
 * @return MelAction
 */
function mel_tm_mig_unset()
{
    $done = array(GuiAction::handler_string_id => PLUGIN_HANDLE_USER_INPUT_ACTION_ID, GuiAction::caption => null,
        GuiAction::data => null, GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::params => array('handler_id' => 'aio', 'control_id' => 'topmenu_done'));
    return array(GuiAction::handler_string_id => PLUGIN_HANDLE_USER_INPUT_ACTION_ID, GuiAction::caption => null,
        GuiAction::data => null, GuiAction::plugin_name => 'shell_ext',
        GuiAction::params => array('handler_id' => 'entry', 'control_id' => 'apply_tv_configuration', 'tv_supplier' => '_unset',
            'next_action' => strval(json_encode($done))));
}

// The callback topmenu_done after "TV" unset: the mark done, then the switch (mel_tm_sync: epf_mapping tv -> melange,
// reload_topmenu, status) - a new try whatever was sent before. Not sent (nor lost: the callback as the first operation
// of another php_server): status.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_tm_mig_done($in)
{
    if (MelTm::$mig !== 'sent' && MelTm::$mig !== 'lost')
    {
        mel_log('topmenu: move: topmenu_done, the mark ' . (MelTm::$mig === null ? 'none' : MelTm::$mig) . ', none');
        return mel_tv_status();
    }
    mel_tm_mig_put('done', '"TV" ' . (mel_tv_app() ? 'still Melange' : 'unset'));
    MelTm::$done = null;
    return mel_tm_sync(mel_tv_status(), 'move', $in, mel_tm_want());
}
