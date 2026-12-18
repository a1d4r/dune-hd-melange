<?php
// The key map of the player shared by the features of the player: their actions and timer of vod_info, the
// change_behaviour that replaces the whole map, update_osd, and run_default that hands a key back to the player (its
// INFO window). The shell's change_behaviour replaces the whole map: every feature of the player puts its keys in the
// one map it returns. No firmware API but the actions. Functions are global; the require order is in main.php.

// operation_timeout of the actions of the player, ms: a "get" of TorrServer takes 2 s at most.
define('MEL_PLK_TIMEOUT', 5000);

// The action of our handler (aio) in the player for control $control of params $p (no empty values: the shell may drop
// them), the key $key of a close ('' none); no show_dialog_delay.
/**
 * @param string $control
 * @param array<string, string> $p
 * @param string $key
 * @return MelAction
 */
function mel_plk_input($control, $p, $key = '')
{
    return array(
        GuiAction::handler_string_id => PLUGIN_HANDLE_USER_INPUT_ACTION_ID,
        GuiAction::caption => null,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(PluginHandleUserInputActionData::operation_timeout => MEL_PLK_TIMEOUT),
        GuiAction::params => array_merge(array('handler_id' => 'aio', 'control_id' => $control), array_diff($p, array('')),
            $key !== '' ? array('k' => $key) : array()));
}

// update_osd of $comps, then $post.
/**
 * @param list<array<string, int|string|bool>> $comps
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_plk_osd($comps, $post)
{
    return array(
        GuiAction::handler_string_id => PLUGIN_UPDATE_OSD_ACTION_ID,
        GuiAction::data => array(
            PluginUpdateOsdActionData::components => $comps,
            PluginUpdateOsdActionData::post_action => $post));
}

// The actions $acts of the key map and the timer ($tick ms, 0 none), change_behaviour.
/**
 * @param array<string, MelAction>|stdClass $acts
 * @param int $tick
 * @return MelAction
 */
function mel_plk_behave($acts, $tick)
{
    return array(
        GuiAction::handler_string_id => CHANGE_BEHAVIOUR_ACTION_ID,
        GuiAction::data => array(
            ChangeBehaviourActionData::actions => $acts,
            ChangeBehaviourActionData::timer => $tick > 0 ? array(GuiTimerDef::delay_ms => $tick) : null,
            ChangeBehaviourActionData::post_action => null));
}

// What the player does with key $key itself (its INFO window), then $post, run_default.
/**
 * @param string $key
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_plk_default($key, $post)
{
    return array(
        GuiAction::handler_string_id => RUN_DEFAULT_ACTION_ID,
        GuiAction::data => array(
            RunDefaultActionData::event => $key,
            RunDefaultActionData::post_action => $post));
}
