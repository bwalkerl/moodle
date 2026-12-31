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

/**
 * A calculation method with multiple instances identified by arguments.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class multi_instance_calculation_method extends calculation_method {
    /** @var string Separator used between identifiers in instance keys. */
    public const SEPARATOR = ':';

    /** @var array|null Arguments used for the current calculation. */
    private ?array $instancearguments = null;

    #[\Override]
    public static function supports_assignment_selection(): bool {
        return !empty(static::get_base_arguments());
    }

    /**
     * Base arguments identifying the calculation's default instance.
     *
     * @return array
     */
    public static function get_base_arguments(): array {
        return [];
    }

    /**
     * Get the arguments selected for this grade.
     *
     * @param \stdClass $grade Grade record for this attempt.
     * @return array
     */
    final protected function get_instance_arguments(\stdClass $grade): array {
        if (isset($this->instancearguments)) {
            return $this->instancearguments;
        }
        return $this->get_resolution_record($grade->id)?->get_calculation_arguments() ?: static::get_base_arguments();
    }

    #[\Override]
    public function calculate_grade_preview(\stdClass $grade, array $markrecords, ?string $key = null): ?calculation_result {
        $arguments = isset($key) ? static::get_arguments_from_key($key) : static::get_base_arguments();
        if (!isset($arguments)) {
            return null;
        }

        $this->instancearguments = $arguments;
        try {
            return $this->calculate_grade($grade, $markrecords);
        } finally {
            $this->instancearguments = null;
        }
    }

    /**
     * Get arguments identifying the available calculation instances for an assignment grade.
     *
     * @param \assign $assignment Assignment being resolved.
     * @param \stdClass $grade Grade record for this attempt.
     * @return array[] Instance arguments.
     */
    abstract public static function get_available_instance_arguments(\assign $assignment, \stdClass $grade): array;

    /**
     * Get instance arguments from an instance key.
     *
     * @param string $key Instance key.
     * @return array|null Instance arguments.
     */
    abstract public static function get_arguments_from_key(string $key): ?array;

    /**
     * Build a selector key from stored calculation arguments.
     * The key must start with calculation class basename, followed by the instance separator.
     *
     * @param array $arguments Stored calculation arguments.
     * @return string A unique key for this instance.
     */
    abstract public static function get_instance_key(array $arguments): string;

    /**
     * Name displayed in per-grade calculation selectors.
     *
     * @param \assign $assignment Assignment being resolved.
     * @param \stdClass $grade Grade record for this attempt.
     * @param array $arguments Arguments identifying the calculation instance.
     * @return string
     */
    abstract public static function get_instance_name(\assign $assignment, \stdClass $grade, array $arguments): string;
}
