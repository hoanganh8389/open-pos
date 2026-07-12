<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Permission
{
    public static function current_user_can_use_pos()
    {
        if (!is_user_logged_in()) {
            return false;
        }

        if (current_user_can('manage_options') || current_user_can('edit_posts') || current_user_can('read')) {
            return true;
        }

        $user = wp_get_current_user();
        if (!$user instanceof WP_User) {
            return false;
        }

        $roles = is_array($user->roles) ? $user->roles : [];

        return in_array('tmd_pos_user', $roles, true);
    }
}
