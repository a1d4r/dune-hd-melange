<?php
// The item MELANGE of the top menu, the switch of the plugin (the menu file: topmenu.php; this needs main.php and
// tv_tab.php too): the key topmenu of settings.json against what is - the line "melange:tv = melange" of epf_mapping.txt
// (mel_tv_tm_mapped) and our item in the menu file; an action needed - the files, then the chain of the answer of the
// place.
// PHP 5.3.6. Types in the PHPDoc: phpstan-types.neon of the repository.

// --- The switch of the plugin: the places are an input of Melange after a save (mel_tm_input, the tick of the settings
// screen with it), the update_action (mel_tv_update: each call, the firmware menu by its hash) and the timer (mel_tv_timer:
// at a change of its state only the flag, mel_tm_need).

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
