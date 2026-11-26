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

namespace mod_assign\resolution;

use assignresolution_marker\method as marker;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * Tests for calculation methods with selectable persisted instances.
 *
 * @package    mod_assign
 * @category   test
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(multi_instance_calculation_method::class)]
final class multi_instance_calculation_method_test extends \advanced_testcase {
    use helper;

    /**
     * Multi-instance calculation methods define all per-instance behavior.
     */
    public function test_instance_methods_are_abstract(): void {
        foreach (['get_available_instances', 'get_instance_key', 'get_instance_name'] as $methodname) {
            $this->assertTrue((new \ReflectionMethod(
                multi_instance_calculation_method::class,
                $methodname,
            ))->isAbstract(), $methodname . ' must be abstract');
        }
    }

    /**
     * Constructed instances retain the calculation arguments used to identify them.
     */
    public function test_get_arguments(): void {
        $this->setup_resolution_requirements([40, 80]);
        $markerid = $this->get_marker_ids()[1];
        $method = new marker($this->assignment, ['marker' => $markerid]);

        $this->assertSame(['marker' => $markerid], $method->get_arguments());
    }
}
