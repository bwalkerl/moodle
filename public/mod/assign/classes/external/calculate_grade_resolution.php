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

namespace mod_assign\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * Calculate a grade using a resolution method without saving it.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calculate_grade_resolution extends external_api {
    /**
     * Defines parameters for calculating a grade without saving it.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
            'userid' => new external_value(PARAM_INT, 'User ID'),
            'key' => new external_value(PARAM_TEXT, 'Resolution select key'),
            'attemptnumber' => new external_value(PARAM_INT, 'Attempt number', VALUE_DEFAULT, -1),
        ]);
    }

    /**
     * Calculate a grade using a resolution method without saving it.
     *
     * @param int $cmid Course module ID.
     * @param int $userid User ID.
     * @param string $key Resolution select key.
     * @param int $attemptnumber Attempt number.
     * @return string
     */
    public static function execute(int $cmid, int $userid, string $key, int $attemptnumber = -1): string {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'userid' => $userid,
            'key' => $key,
            'attemptnumber' => $attemptnumber,
        ]);
        $cm = get_coursemodule_from_id('assign', $params['cmid'], 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/assign:grade', $context);

        $assignment = new \assign($context, $cm, null);
        $grade = $assignment->get_user_grade($params['userid'], false, $params['attemptnumber']);
        if (!$grade) {
            return '';
        }

        $value = $assignment->get_resolution_method()->resolve_grade_preview($grade, $params['key']);
        if ($value === null || $value < 0) {
            return '';
        }

        return $assignment->get_instance()->grade > 0
            ? format_float($value, $assignment->get_grade_item()->get_decimals())
            : (string) $value;
    }

    /**
     * Defines return values.
     *
     * @return external_value
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_TEXT, 'Formatted calculated grade');
    }
}
