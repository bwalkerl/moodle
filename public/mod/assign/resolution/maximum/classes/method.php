<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace assignresolution_maximum;

/**
 * Resolve the grade using the highest mark.
 *
 * @package    assignresolution_maximum
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class method extends \mod_assign\resolution\calculation_method {
    /**
     * {@inheritdoc}
     */
    protected function calculate(\stdClass $grade, array $markrecords): ?\mod_assign\resolution\calculation_result {
        $values = array_column($markrecords, 'mark', 'marker');
        if (!$values) {
            return null;
        }
        $maximum = max($values);
        $contributing = array_keys(array_filter($values, fn($mark) => grade_floatval($mark) == grade_floatval($maximum)));
        return new \mod_assign\resolution\calculation_result($maximum, $contributing);
    }
}
