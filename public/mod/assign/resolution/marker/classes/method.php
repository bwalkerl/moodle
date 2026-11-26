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

namespace assignresolution_marker;

/**
 * Resolve an agreed grade from one allocated marker.
 *
 * @package    assignresolution_marker
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class method extends \mod_assign\resolution\multi_instance_calculation_method {
    #[\Override]
    public static function supports_manual_selection(\context $context): bool {
        return has_capability('mod/assign:manageresolutionmarker', $context);
    }

    /**
     * Get the selected marker position, resolving a marker-ID selection if needed.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return int|null Marker position, or null if the marker is not allocated.
     */
    private static function get_marker_position(\assign $assignment, \stdClass $grade, array $arguments): ?int {
        $marker = $arguments['marker'] ?? null;
        if (!isset($marker)) {
            return null;
        }
        foreach ($assignment->get_marker_allocations($grade->userid, false) as $position => $allocation) {
            if ((int) $allocation->marker === $marker) {
                return (int) $position;
            }
        }
        return null;
    }

    #[\Override]
    public static function get_available_instance_arguments(\assign $assignment, \stdClass $grade): array {
        $instances = [];
        $marks = $assignment->get_mark_records($grade->id, $grade->userid);
        foreach ($assignment->get_marker_allocations($grade->userid, false) as $allocation) {
            $mark = $marks[$allocation->marker] ?? null;
            if (isset($mark) && $assignment->mark_is_marked($mark)) {
                $arguments = ['marker' => (int) $allocation->marker];
                $instances[static::get_instance_key($arguments)] = $arguments;
            }
        }
        return $instances;
    }

    #[\Override]
    public static function get_instance_key(array $arguments): string {
        if (isset($arguments['marker']) && is_numeric($arguments['marker'])) {
            return static::get_basename() . self::SEPARATOR . (int) $arguments['marker'];
        }
        return static::get_basename();
    }

    #[\Override]
    public static function get_arguments_from_key(string $key): ?array {
        $prefix = static::get_basename() . self::SEPARATOR;
        if (!str_starts_with($key, $prefix)) {
            return null;
        }
        $marker = substr($key, strlen($prefix));
        if (!ctype_digit($marker)) {
            return null;
        }
        return ['marker' => (int) $marker];
    }

    #[\Override]
    public static function get_instance_name(\assign $assignment, \stdClass $grade, array $arguments): string {
        $marker = \core_user::get_user($arguments['marker'] ?? 0);
        if ($marker) {
            return fullname($marker);
        }

        $position = self::get_marker_position($assignment, $grade, $arguments);
        if (isset($position)) {
            return get_string('markernumber', 'assign', $position);
        }

        return static::get_basename();
    }

    #[\Override]
    public function can_resolve_grade(\stdClass $grade): bool {
        $arguments = $this->get_instance_arguments($grade);
        $marker = $arguments['marker'] ?? null;
        return isset($marker) && isset($this->get_completed_mark_records($grade)[$marker]);
    }

    #[\Override]
    protected function calculate(\stdClass $grade, array $markrecords): ?\mod_assign\resolution\calculation_result {
        $arguments = $this->get_instance_arguments($grade);
        $marker = $arguments['marker'] ?? null;
        if (!isset($marker) || !isset($markrecords[$marker])) {
            return null;
        }
        return new \mod_assign\resolution\calculation_result($markrecords[$marker]->mark, [$marker]);
    }
}
