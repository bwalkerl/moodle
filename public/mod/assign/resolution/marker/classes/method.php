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
    /** @var int|null Marker user ID. */
    private readonly ?int $marker;

    /** @var int|null Allocated marker position. */
    private ?int $position;

    /**
     * Initialise a marker selection.
     *
     * @param \assign $assignment Assignment being resolved.
     * @param array $arguments Marker identifying the selected mark.
     * @param int|null $position Position known by the option loader.
     */
    public function __construct(
        \assign $assignment,
        array $arguments = [],
        ?int $position = null,
    ) {
        parent::__construct($assignment, $arguments);
        $this->marker = isset($arguments['marker']) ? (int) $arguments['marker'] : null;
        $this->position = $position;
        if (!isset($this->marker)) {
            throw new \invalid_parameter_exception('A marker calculation requires a marker argument.');
        }
    }

    /**
     * {@inheritdoc}
     */
    public static function supports_manual_selection(\context $context): bool {
        return static::is_visible() && has_capability('mod/assign:manageresolutionmarker', $context);
    }

    /**
     * Get the selected marker position, resolving a marker-ID selection if needed.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return int|null Marker position, or null if the marker is not allocated.
     */
    private function get_marker_position(\stdClass $grade): ?int {
        if (isset($this->position)) {
            return $this->position;
        }
        if (!isset($this->marker)) {
            return null;
        }
        foreach ($this->assignment->get_marker_allocations($grade->userid, false) as $position => $allocation) {
            if ((int) $allocation->marker === $this->marker) {
                $this->position = (int) $position;
                return $this->position;
            }
        }
        return null;
    }

    /**
     * {@inheritdoc}
     */
    public static function get_available_instances(\assign $assignment, \stdClass $grade): array {
        $instances = [];
        $marks = $assignment->get_mark_records($grade->id, $grade->userid);
        foreach ($assignment->get_marker_allocations($grade->userid, false) as $position => $allocation) {
            $mark = $marks[$allocation->marker] ?? null;
            if (isset($mark) && $assignment->mark_is_marked($mark)) {
                $instances[] = new static(
                    $assignment,
                    ['marker' => (int) $allocation->marker],
                    (int) $position,
                );
            }
        }
        return $instances;
    }

    /**
     * {@inheritdoc}
     */
    public static function get_instance_key(array $arguments): string {
        if (isset($arguments['marker']) && is_numeric($arguments['marker'])) {
            return static::get_basename() . ':' . (int) $arguments['marker'];
        }
        return static::get_basename();
    }

    /**
     * {@inheritdoc}
     */
    public function get_instance_name(\stdClass $grade): string {
        $marker = \core_user::get_user($this->marker);
        if ($marker) {
            return fullname($marker);
        }

        $position = $this->get_marker_position($grade);
        if (isset($position)) {
            return get_string('markernumber', 'assign', $position);
        }

        return $this->get_basename();
    }

    /**
     * {@inheritdoc}
     */
    public function can_resolve_grade(\stdClass $grade): bool {
        return isset($this->get_completed_mark_records($grade)[$this->marker]);
    }

    /**
     * {@inheritdoc}
     */
    protected function calculate(\stdClass $grade, array $markrecords): ?\mod_assign\resolution\calculation_result {
        if (!isset($markrecords[$this->marker])) {
            return null;
        }
        return new \mod_assign\resolution\calculation_result($markrecords[$this->marker]->mark, [$this->marker]);
    }
}
