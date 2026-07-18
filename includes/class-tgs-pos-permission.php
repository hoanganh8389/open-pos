<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Permission
{
    private static function get_current_blog_capabilities($user_id)
    {
        global $wpdb;

        $meta_key = $wpdb->get_blog_prefix(get_current_blog_id()) . 'capabilities';
        $caps = get_user_meta($user_id, $meta_key, true);

        return is_array($caps) ? $caps : [];
    }

    private static function get_current_blog_roles($user_id)
    {
        $caps = self::get_current_blog_capabilities($user_id);
        $roles = [];

        foreach ($caps as $key => $granted) {
            if (!$granted) {
                continue;
            }

            if (in_array($key, ['tmd_pos_user', 'administrator', 'editor', 'author', 'shop_manager', 'contributor', 'subscriber'], true)) {
                $roles[] = $key;
            }
        }

        return array_values(array_unique($roles));
    }

    public static function current_user_can_use_pos()
    {
        if (!is_user_logged_in()) {
            return false;
        }

        $user = wp_get_current_user();
        if (!$user instanceof WP_User) {
            return false;
        }

        $user_id = (int) $user->ID;
        if ($user_id <= 0) {
            return false;
        }

        $roles = array_values(array_unique(array_merge(
            is_array($user->roles) ? $user->roles : [],
            self::get_current_blog_roles($user_id)
        )));

        if (in_array('tmd_pos_user', $roles, true)) {
            return true;
        }

        $caps = self::get_current_blog_capabilities($user_id);
        if (!empty($caps['manage_options']) || !empty($caps['edit_posts']) || !empty($caps['read'])) {
            return true;
        }

        if (current_user_can('manage_options') || current_user_can('edit_posts') || current_user_can('read')) {
            return true;
        }

        return false;
    }
}
