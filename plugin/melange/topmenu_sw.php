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
    // mel_settings_sig and the md5 of the firmware menu of the last action (mel_tm_sync): none again for them in this
    // php_server - a chain the shell did not do is not sent at every tick.
    /** @var string|null */
    public static $done = null;
}

// Our item can be shown at once: r24 or newer (MEL_TV_SUB_MIN_R, as the sub-items) and reload_topmenu in the API (none in
// r22). Else the switch does nothing.
/**
 * @return bool
 */
function mel_tm_can()
{
    return mel_fw_r() >= MEL_TV_SUB_MIN_R && defined('PluginUpdateRowsMenuActionData::reload_topmenu');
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

// What is wanted against what is, nothing written: null - nothing to do; else want (topmenu of the settings, no
// topmenu_off), map (the line of epf_mapping.txt to be added, wanted, with our item there or to be put in; to go, not
// wanted), file (mel_tm_add: our item to be put in, our file made anew of another firmware menu or removed when no copy
// can be made; mel_tm_remove: our line in the file, not wanted). A file of another writer our item can not go into: none.
/**
 * @return array{want: bool, map: bool, file: bool}|null
 */
function mel_tm_plan()
{
    $dir = mel_data_dir();
    $want = Mel::$settings['topmenu'] && !mel_tm_off($dir);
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
    return $map || $file ? array('want' => $want, 'map' => $map, 'file' => $file) : null;
}

// An action wanted (the timer sets the flag for the update_action then).
/**
 * @return bool
 */
function mel_tm_need()
{
    return mel_tm_can() && mel_tm_plan() !== null;
}

// $post, the answer of the place $where (for the log), after the action the switch wants (mel_tm_plan): on - the EPF of
// the item when no item is mapped to Melange yet (mel_tv_write in the language of $in, mel_tv_lang: the first show of the
// item is not empty), our item (mel_tm_add), the chain epf_mapping tv -> melange (when the line is not there) ->
// reload_topmenu -> $post; off - our item out (mel_tm_remove), epf_mapping tv -> '' (when the line is there) ->
// reload_topmenu -> $post. Nothing changed (our item not added, nothing removed): $post. Once for the settings and the
// firmware menu (MelTm::$done).
/**
 * @param mixed $post
 * @param string $where
 * @param stdClass $in
 * @return mixed
 */
function mel_tm_sync($post, $where, $in)
{
    if (!mel_tm_can())
        return $post;
    $p = mel_tm_plan();
    if ($p === null)
        return $post;
    $fw = mel_tm_path('fw');
    $key = mel_settings_sig() . ' ' . (is_file($fw) ? md5_file($fw) : '');
    $on = $p['want'] ? 'on' : 'off';
    if (MelTm::$done === $key)
    {
        mel_log("topmenu: $where: $on, done already for these settings, none");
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
// with the settings screen of the Dune closed, the first input after it (ENTER, POP UP; the tick of the settings screen
// too). Not the update_action and the timer (their own), a focus move (cat_info), the next episode, the end of the player
// nor an answer that starts the player (a vod_play in it anywhere): the input after them.
/**
 * @param stdClass $in
 * @param mixed $a
 * @return mixed
 */
function mel_tm_input($in, $a)
{
    $c = isset($in->control_id) && is_string($in->control_id) ? $in->control_id : '';
    if (!isset($in->handler_id) || $in->handler_id !== 'aio' || MelTv::$sig === MelTm::$seen || in_array($c,
        array('tv_update', 'tv_timer', 'cat_info', 'next', 'lp_next', 'lib_next', 'lazy_reply', 'finish'), true) ||
        mel_tm_vod($a))
        return $a;
    MelTm::$seen = MelTv::$sig;
    return mel_tm_sync($a, 'input ' . substr((string) preg_replace('/[^0-9A-Za-z_]/', '', $c), 0, 20), $in);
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
