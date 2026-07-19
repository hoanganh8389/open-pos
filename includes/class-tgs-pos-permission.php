<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Permission
{
    private static function capability_role_keys()
    {
        return ['tmd_pos_user', 'administrator', 'editor', 'author', 'shop_manager', 'contributor', 'subscriber'];
    }

    private static function get_blog_capabilities($user_id, $blog_id)
    {
        global $wpdb;

        $meta_key = $wpdb->get_blog_prefix($blog_id) . 'capabilities';
        $caps = get_user_meta($user_id, $meta_key, true);

        return is_array($caps) ? $caps : [];
    }

    private static function get_current_blog_capabilities($user_id)
    {
        return self::get_blog_capabilities($user_id, get_current_blog_id());
    }

    private static function get_roles_from_capabilities(array $caps)
    {
        $roles = [];

        foreach ($caps as $key => $granted) {
            if (!$granted) {
                continue;
            }

            if (in_array($key, self::capability_role_keys(), true)) {
                $roles[] = $key;
            }
        }

        return array_values(array_unique($roles));
    }

    private static function get_current_blog_roles($user_id)
    {
        return self::get_roles_from_capabilities(self::get_current_blog_capabilities($user_id));
    }

    private static function get_all_blog_capability_sets($user_id)
    {
        global $wpdb;

        $sets = [];

        if (is_multisite()) {
            $blogs = get_blogs_of_user($user_id);
            if (is_array($blogs)) {
                foreach ($blogs as $blog_id => $blog) {
                    $blog_id = (int) $blog_id;
                    if ($blog_id <= 0) {
                        continue;
                    }

                    $caps = self::get_blog_capabilities($user_id, $blog_id);
                    $sets[$blog_id] = [
                        'meta_key' => $wpdb->get_blog_prefix($blog_id) . 'capabilities',
                        'caps' => $caps,
                        'roles' => self::get_roles_from_capabilities($caps),
                    ];
                }
            }
        }

        $base_blog_id = 1;
        if (!isset($sets[$base_blog_id])) {
            $base_caps = self::get_blog_capabilities($user_id, $base_blog_id);
            if (!empty($base_caps)) {
                $sets[$base_blog_id] = [
                    'meta_key' => $wpdb->get_blog_prefix($base_blog_id) . 'capabilities',
                    'caps' => $base_caps,
                    'roles' => self::get_roles_from_capabilities($base_caps),
                ];
            }
        }

        return $sets;
    }

    private static function has_pos_access_from_caps(array $caps, array $roles)
    {
        if (in_array('tmd_pos_user', $roles, true)) {
            return true;
        }

        return !empty($caps['manage_options']) || !empty($caps['edit_posts']) || !empty($caps['read']);
    }

    private static function has_pos_site_permission($user_id, $blog_id = null)
    {
        $user_id = (int) $user_id;
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();

        if ($user_id <= 0 || $blog_id <= 0) {
            return false;
        }

        if (class_exists('TGS_POS_Site_Permission')) {
            $manager = TGS_POS_Site_Permission::get_instance();
            if ($manager && method_exists($manager, 'is_permission_enabled') && method_exists($manager, 'user_can_access_pos_site')) {
                if ($manager->is_permission_enabled($blog_id)) {
                    return (bool) $manager->user_can_access_pos_site($user_id, $blog_id);
                }
            }
        }

        return false;
    }

    private static function is_pos_site_permission_enabled($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        if ($blog_id <= 0) {
            return false;
        }

        if (class_exists('TGS_POS_Site_Permission')) {
            $manager = TGS_POS_Site_Permission::get_instance();
            if ($manager && method_exists($manager, 'is_permission_enabled')) {
                return (bool) $manager->is_permission_enabled($blog_id);
            }
        }

        return false;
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

        if (!self::is_pos_site_permission_enabled(get_current_blog_id())) {
            return true;
        }

        if (self::has_pos_site_permission($user_id, get_current_blog_id())) {
            return true;
        }

        $roles = array_values(array_unique(array_merge(
            is_array($user->roles) ? $user->roles : [],
            self::get_current_blog_roles($user_id)
        )));

        if (in_array('tmd_pos_user', $roles, true)) {
            return true;
        }

        $caps = self::get_current_blog_capabilities($user_id);
        if (self::has_pos_access_from_caps($caps, $roles)) {
            return true;
        }

        foreach (self::get_all_blog_capability_sets($user_id) as $set) {
            $set_caps = (array) ($set['caps'] ?? []);
            $set_roles = (array) ($set['roles'] ?? []);
            if (self::has_pos_access_from_caps($set_caps, $set_roles)) {
                return true;
            }
        }

        if (current_user_can('manage_options') || current_user_can('edit_posts') || current_user_can('read')) {
            return true;
        }

        return false;
    }
}
