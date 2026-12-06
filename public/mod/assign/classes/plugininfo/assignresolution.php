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
}
