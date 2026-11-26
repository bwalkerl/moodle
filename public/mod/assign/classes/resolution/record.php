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

use mod_assign\plugininfo\assignresolution;

/**
 * Persistent calculation selection for one resolved grade.
 *
 * @package    mod_assign
 * @copyright  2026 Catalyst IT Australia Pty Ltd
 * @author     Benjamin Walker <benjaminwalker@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record extends \core\persistent {
    /** @var string Database table. */
    public const TABLE = 'assign_resolution';

    /**
     * Define durable fields.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'gradeid' => ['type' => PARAM_INT],
            'method' => ['type' => PARAM_ALPHANUMEXT],
            'calculation' => ['type' => PARAM_ALPHANUMEXT, 'null' => NULL_ALLOWED, 'default' => null],
            'arguments' => ['type' => PARAM_RAW, 'null' => NULL_ALLOWED, 'default' => null],
            'usermodified' => ['type' => PARAM_INT],
            'timecreated' => ['type' => PARAM_INT],
            'timemodified' => ['type' => PARAM_INT],
        ];
    }

    /**
     * Load a single grade selection, optionally from an already joined row.
     *
     * @param int $gradeid Grade ID.
     * @param \stdClass|null $row Joined row.
     * @return self|null
     */
    public static function for_grade(int $gradeid, ?\stdClass $row = null): ?self {
        if (isset($row)) {
            return new self(0, $row);
        }
        return self::get_record(['gradeid' => $gradeid]) ?: null;
    }

    /**
     * Create or change the stored calculation identity.
     *
     * @param string $resolutionmethod Resolution process identity.
     * @param calculation_method|null $calculation Concrete calculation identity.
     * @return self This stored selection.
     */
    public function update_resolution(string $resolutionmethod, ?calculation_method $calculation): self {
        global $USER;

        $calculationname = isset($calculation) ? $calculation::get_basename() : null;
        $arguments = $calculation instanceof multi_instance_calculation_method
            ? $calculation->get_arguments()
            : [];
        if (
            $this->get('method') === $resolutionmethod &&
            $this->get('calculation') === $calculationname &&
            $this->get_calculation_arguments() == $arguments
        ) {
            return $this;
        }
        $now = \core\di::get(\core\clock::class)->time();
        $this->from_record((object) [
            'method' => $resolutionmethod,
            'calculation' => $calculationname,
            'arguments' => $arguments ? json_encode($arguments) : null,
            'usermodified' => $USER->id,
            'timemodified' => $now,
        ]);
        if ($this->get('id')) {
            $this->update();
        } else {
            $this->set('timecreated', $now);
            $this->create();
        }
        return $this;
    }

    /**
     * Whether this record represents a manual resolution.
     *
     * @return bool
     */
    public function is_manual_resolution(): bool {
        return $this->get('method') === \assignresolution_manual\method::get_basename();
    }

    /**
     * Whether this record represents a directly entered grade.
     *
     * @return bool
     */
    public function is_manual_grade(): bool {
        return $this->is_manual_resolution() && $this->get('calculation') === null;
    }

    /**
     * Get the class implementing the persisted calculation identity.
     *
     * @return string|null
     */
    public function get_calculation_class(): ?string {
        $calculation = $this->get('calculation');
        return isset($calculation) ? assignresolution::get_calculation_methods()[$calculation] ?? null : null;
    }

    /**
     * Get decoded arguments for the persisted calculation identity.
     *
     * @return array
     */
    public function get_calculation_arguments(): array {
        $arguments = json_decode($this->get('arguments') ?? 'null', true);
        return is_array($arguments) ? $arguments : [];
    }

    /**
     * Instantiate the calculation identified by this persisted record.
     *
     * @param \assign $assignment Assignment context.
     * @return calculation_method|null Reconstructed calculation, or null when unavailable or invalid.
     */
    public function get_calculation_method(\assign $assignment): ?calculation_method {
        $class = $this->get_calculation_class();
        if (!isset($class)) {
            return null;
        }
        try {
            return is_subclass_of($class, multi_instance_calculation_method::class)
                ? new $class($assignment, $this->get_calculation_arguments())
                : new $class($assignment);
        } catch (\invalid_parameter_exception) {
            return null;
        }
    }
}
