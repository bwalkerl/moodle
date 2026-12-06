<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_assign\plugininfo;

use core\plugininfo\base;

/**
 * Assignment resolution subplugin information.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignresolution extends base {
    /** Initial sort order placement for plugins not listed in the initial order. */
    private const OTHER_PLUGINS = '__plugins__';

    /** @var string[] Initial sort order. */
    private const INITIAL_SORT_ORDER = [
        'manual',
        'maximum',
        'average',
        self::OTHER_PLUGINS,
    ];

    /**
     * Whether a plugin supplies a valid resolution method.
     *
     * @param string $pluginname Plugin shortname.
     * @return bool
     */
    public static function is_valid_method(string $pluginname): bool {
        $method = 'assignresolution_' . $pluginname . '\\method';
        return is_subclass_of($method, \mod_assign\resolution\method::class)
            && (new \ReflectionClass($method))->isInstantiable();
    }

    /**
     * Get the resolution method class supplied by this plugin.
     *
     * @return string
     */
    public function get_method_class(): string {
        return $this->component . '\\method';
    }

    /**
     * Get the initial order for resolution plugins before administrators set an order.
     *
     * @param string[] $pluginnames Plugin shortnames.
     * @return string[] Plugin shortnames in initial display order.
     */
    public static function get_initial_sort_order(array $pluginnames): array {
        $specifiedplugins = array_diff(self::INITIAL_SORT_ORDER, [self::OTHER_PLUGINS]);
        $unspecifiedplugins = array_diff($pluginnames, $specifiedplugins);

        $order = [];
        foreach (self::INITIAL_SORT_ORDER as $pluginname) {
            if ($pluginname === self::OTHER_PLUGINS) {
                $order = array_merge($order, $unspecifiedplugins);
            } else if (in_array($pluginname, $pluginnames, true)) {
                $order[] = $pluginname;
            }
        }
        return $order;
    }

    /**
     * Get the class registered for a resolution shortname.
     *
     * @param string $shortname Resolution plugin shortname.
     * @return string Resolution method class, falling back to Manual when not registered.
     */
    public static function get_resolution_class(string $shortname): string {
        $methods = self::get_resolution_method_classes();
        return $methods[$shortname] ?? \assignresolution_manual\method::class;
    }

    /**
     * Get valid resolution method classes in assignment plugin order.
     *
     * @param bool $enabledonly Whether to include only enabled plugins.
     * @return string[] Resolution method classes keyed by shortname.
     */
    public static function get_resolution_method_classes(bool $enabledonly = false): array {
        $sorted = [];
        foreach (self::get_sorted_plugins($enabledonly) ?? [] as $name => $plugin) {
            if (isset($plugin->rootdir) && self::is_valid_method($name)) {
                $class = $plugin->get_method_class();
                $sorted[$class::get_basename()] = $class;
            }
        }
        return $sorted;
    }

    /**
     * Get available assignment resolution method classes, retaining the current class regardless of availability.
     *
     * @param \assign $assign Assignment being configured.
     * @return string[] Resolution method classes keyed by stored identifier, with manual used for a missing class.
     */
    public static function get_available_resolution_method_classes(\assign $assign): array {
        $current = $assign->has_instance() ? ($assign->get_instance()->multimarkmethod ?? '') : '';
        $classes = [];
        foreach (self::get_resolution_method_classes(true) as $identifier => $class) {
            if ($identifier !== $current && !$class::supports_assignment_selection()) {
                continue;
            }
            $classes[$identifier] = $class;
        }
        if ($current && !isset($classes[$current])) {
            $classes[$current] = self::get_resolution_class($current);
        }
        return $classes;
    }

    /**
     * Get calculation method classes in assignment plugin order.
     *
     * @param bool $enabledonly Whether to include only enabled plugins.
     * @return string[] Calculation method classes keyed by shortname.
     */
    public static function get_calculation_method_classes(bool $enabledonly = false): array {
        return array_filter(
            self::get_resolution_method_classes($enabledonly),
            fn($class) => is_subclass_of($class, \mod_assign\resolution\calculation_method::class),
        );
    }

    #[\Override]
    public static function plugintype_supports_disabling(): bool {
        return true;
    }

    #[\Override]
    public static function get_enabled_plugins(): array {
        $enabled = [];
        foreach (\core_plugin_manager::instance()->get_installed_plugins('assignresolution') as $name => $version) {
            if (!get_config('assignresolution_' . $name, 'disabled')) {
                $enabled[$name] = $name;
            }
        }
        return $enabled;
    }

    #[\Override]
    public static function enable_plugin(string $pluginname, int $enabled): bool {
        $component = 'assignresolution_' . $pluginname;
        $oldvalue = get_config($component, 'disabled');
        $disabled = !$enabled;
        if ($oldvalue !== false && (bool) $oldvalue === $disabled) {
            return false;
        }
        set_config('disabled', $disabled, $component);
        add_to_config_log('disabled', $oldvalue, $disabled, $component);
        \core_plugin_manager::reset_caches();
        return true;
    }

    #[\Override]
    public static function get_manage_url(): \moodle_url {
        return new \moodle_url('/mod/assign/adminmanageplugins.php', ['subtype' => 'assignresolution']);
    }

    #[\Override]
    public function get_settings_section_name(): string {
        return $this->type . '_' . $this->name;
    }

    #[\Override]
    public function load_settings(\part_of_admin_tree $adminroot, $parentnodename, $hassiteconfig) {
        global $CFG, $USER, $DB, $OUTPUT, $PAGE;

        if (!$this->is_installed_and_upgraded() || !$hassiteconfig || !file_exists($this->full_path('settings.php'))) {
            return;
        }
        $ADMIN = $adminroot;
        $plugininfo = $this;
        $settings = new \admin_settingpage(
            $this->get_settings_section_name(),
            $this->displayname,
            'moodle/site:config',
            $this->is_enabled() === false,
        );
        if ($adminroot->fulltree) {
            $shortsubtype = 'resolution';
            include($this->full_path('settings.php'));
        }
        $adminroot->add($parentnodename, $settings);
    }

    #[\Override]
    public function is_uninstall_allowed(): bool {
        return !$this->is_standard();
    }

    #[\Override]
    public static function plugintype_supports_ordering(): bool {
        return true;
    }

    #[\Override]
    public static function get_sorted_plugins(bool $enabledonly = false): ?array {
        $plugins = \core_plugin_manager::instance()->get_plugins_of_type('assignresolution');
        $configured = false;
        $ordered = [];
        foreach ($plugins as $name => $plugin) {
            $sortorder = get_config('assignresolution_' . $name, 'sortorder');
            if ($sortorder !== false) {
                $configured = true;
            }

            $sortorder = $sortorder ?: 0;
            while (array_key_exists($sortorder, $ordered)) {
                $sortorder++;
            }
            $ordered[$sortorder] = $name;
        }

        if ($configured) {
            ksort($ordered);
        } else {
            $ordered = self::get_initial_sort_order(array_keys($plugins));
        }

        $sorted = [];
        foreach ($ordered as $name) {
            $plugin = $plugins[$name];
            if (!$enabledonly || $plugin->is_enabled()) {
                $sorted[$name] = $plugin;
            }
        }
        return $sorted;
    }

    #[\Override]
    public static function change_plugin_order(string $pluginname, int $direction): bool {
        $plugins = array_keys(self::get_sorted_plugins() ?? []);
        $currentindex = array_search($pluginname, $plugins, true);
        if ($currentindex === false) {
            return false;
        }

        $newindex = $currentindex + $direction;
        if ($newindex < 0 || $newindex >= count($plugins)) {
            return false;
        }

        [$plugins[$currentindex], $plugins[$newindex]] = [$plugins[$newindex], $plugins[$currentindex]];
        foreach ($plugins as $sortorder => $name) {
            set_config('sortorder', $sortorder, 'assignresolution_' . $name);
        }
        \core_plugin_manager::reset_caches();
        return true;
    }
}
