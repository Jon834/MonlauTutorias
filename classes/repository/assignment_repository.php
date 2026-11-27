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

namespace local_monlaututoria\repository;

use local_monlaututoria\domain\assignment;
use local_monlaututoria\domain\assignment_type;
use local_monlaututoria\domain\assignment_status;

/**
 * Data access for local_tut_assignment. No business rules here, only DML.
 *
 * Distinguishes "active" (status=active, regardless of dates) from "current"
 * a.k.a. "vigente" (status=active AND now falls inside [timestart, timeend)):
 * duplicate checks must use the former, access checks (scope_service) the
 * latter. See docs/modelo-datos.md.
 *
 * @package    local_monlaututoria
 * @copyright  2026 Monlau Tutoria Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignment_repository {

    /** @var string */
    private const TABLE = 'local_tut_assignment';

    /**
     * Inserts a new assignment and returns its id.
     *
     * @param \stdClass $data must contain studentid, tutorid, academicyearid, createdby;
     *                        may contain cohortid, assignmenttype, isprimary, status, timestart,
     *                        timeend, source, externalid, reassignreason (only set by
     *                        reassign_primary_tutor(), see assignment_reassign_reason)
     * @return int
     */
    public function create(\stdClass $data): int {
        global $DB;

        $record = new \stdClass();
        $record->studentid = (int) $data->studentid;
        $record->tutorid = (int) $data->tutorid;
        $record->cohortid = isset($data->cohortid) ? (int) $data->cohortid : null;
        $record->academicyearid = (int) $data->academicyearid;
        $record->assignmenttype = $data->assignmenttype ?? assignment_type::PRIMARY;
        $record->isprimary = !empty($data->isprimary) ? 1 : 0;
        $record->status = $data->status ?? assignment_status::ACTIVE;
        $record->timestart = isset($data->timestart) ? (int) $data->timestart : time();
        $record->timeend = isset($data->timeend) ? (int) $data->timeend : null;
        $record->source = $data->source ?? \local_monlaututoria\domain\assignment_source::MANUAL;
        $record->externalid = $data->externalid ?? null;
        $record->note = $data->note ?? null;
        $record->closereason = null;
        $record->reassignreason = $data->reassignreason ?? null;
        $record->createdby = (int) $data->createdby;
        $record->modifiedby = (int) $data->createdby;
        $record->timecreated = time();
        $record->timemodified = $record->timecreated;

        return $DB->insert_record(self::TABLE, $record);
    }

    /**
     * Returns the raw record for an assignment, or throws if missing.
     *
     * @param int $id
     * @return \stdClass
     */
    public function get(int $id): \stdClass {
        global $DB;

        return $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Every distinct cohortid referenced by at least one assignment row,
     * regardless of status/type. Used by assignments/index.php to keep a
     * cohort filterable there even after an admin later disables it in
     * cohort_visibility.php — hiding a cohort from creation flows should
     * never make existing data harder to find.
     *
     * @return int[]
     */
    public function get_distinct_cohort_ids(): array {
        global $DB;

        return array_map('intval', $DB->get_fieldset_select(
            self::TABLE,
            'DISTINCT cohortid',
            'cohortid IS NOT NULL'
        ));
    }

    /**
     * Returns a typed DTO for an assignment.
     *
     * @param int $id
     * @return assignment
     */
    public function get_dto(int $id): assignment {
        return assignment::from_record($this->get($id));
    }

    /**
     * Closes an assignment (status=closed, timeend set). Callers are
     * responsible for enforcing business guards before calling this.
     *
     * $closereason and $note are only written when explicitly passed
     * (non-null): internal callers such as reassign() and remove_cotutor()
     * close a row without either, leaving those fields untouched.
     *
     * @param int $id
     * @param int $modifiedby
     * @param int $timeend
     * @param string|null $closereason one of assignment_close_reason::values()
     * @param string|null $note replaces the administrative note when provided
     * @return bool
     */
    public function close(
        int $id,
        int $modifiedby,
        int $timeend,
        ?string $closereason = null,
        ?string $note = null
    ): bool {
        global $DB;

        $record = $this->get($id);
        $record->status = assignment_status::CLOSED;
        $record->timeend = $timeend;
        if ($closereason !== null) {
            $record->closereason = $closereason;
        }
        if ($note !== null) {
            $record->note = $note !== '' ? $note : null;
        }
        $record->modifiedby = $modifiedby;
        $record->timemodified = time();

        return $DB->update_record(self::TABLE, $record);
    }

    /**
     * Updates only the editable fields of an assignment: cohortid, timestart,
     * timeend, note. Deliberately never reads or touches studentid, tutorid,
     * assignmenttype, isprimary or status from $data, even if present —
     * changing tutor is a reassignment (a separate flow) and changing status
     * is a close/cancel action (a separate flow), not a generic edit.
     *
     * @param int $id
     * @param \stdClass $data may contain cohortid, timestart, timeend, note
     * @param int $modifiedby
     * @return bool
     */
    public function update_editable_fields(int $id, \stdClass $data, int $modifiedby): bool {
        global $DB;

        $record = $this->get($id);

        if (property_exists($data, 'cohortid')) {
            $record->cohortid = !empty($data->cohortid) ? (int) $data->cohortid : null;
        }
        if (property_exists($data, 'timestart')) {
            $record->timestart = (int) $data->timestart;
        }
        if (property_exists($data, 'timeend')) {
            $record->timeend = !empty($data->timeend) ? (int) $data->timeend : null;
        }
        if (property_exists($data, 'note')) {
            $record->note = $data->note !== '' ? $data->note : null;
        }
        $record->modifiedby = $modifiedby;
        $record->timemodified = time();

        return $DB->update_record(self::TABLE, $record);
    }

    /**
     * @param int $id
     * @param bool $isprimary
     * @param int $modifiedby
     */
    public function set_primary_flag(int $id, bool $isprimary, int $modifiedby): void {
        global $DB;

        $DB->set_field(self::TABLE, 'isprimary', $isprimary ? 1 : 0, ['id' => $id]);
        $DB->set_field(self::TABLE, 'modifiedby', $modifiedby, ['id' => $id]);
        $DB->set_field(self::TABLE, 'timemodified', time(), ['id' => $id]);
    }

    /**
     * @param int $studentid
     * @param int|null $academicyearid
     * @return \stdClass[]
     */
    public function find_by_student(int $studentid, ?int $academicyearid = null): array {
        global $DB;

        $conditions = ['studentid' => $studentid];
        if ($academicyearid !== null) {
            $conditions['academicyearid'] = $academicyearid;
        }

        return $DB->get_records(self::TABLE, $conditions, 'timestart ASC');
    }

    /**
     * @param int $tutorid
     * @param int|null $academicyearid
     * @return \stdClass[]
     */
    public function find_by_tutor(int $tutorid, ?int $academicyearid = null): array {
        global $DB;

        $conditions = ['tutorid' => $tutorid];
        if ($academicyearid !== null) {
            $conditions['academicyearid'] = $academicyearid;
        }

        return $DB->get_records(self::TABLE, $conditions, 'timestart ASC');
    }

    /**
     * @param int $cohortid
     * @return \stdClass[]
     */
    public function find_by_cohort(int $cohortid): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['cohortid' => $cohortid], 'timestart ASC');
    }

    /**
     * Assignments with status=active, regardless of the timestart/timeend window.
     *
     * @param int $studentid
     * @param int|null $academicyearid
     * @return \stdClass[]
     */
    public function find_active(int $studentid, ?int $academicyearid = null): array {
        global $DB;

        $conditions = ['studentid' => $studentid, 'status' => assignment_status::ACTIVE];
        if ($academicyearid !== null) {
            $conditions['academicyearid'] = $academicyearid;
        }

        return $DB->get_records(self::TABLE, $conditions, 'timestart ASC');
    }

    /**
     * Assignments that are "vigente": status=active AND now falls inside
     * [timestart, timeend). This is what grants access, not find_active().
     *
     * @param int $studentid
     * @param int|null $academicyearid
     * @param int|null $now defaults to time(), injectable for tests
     * @return \stdClass[]
     */
    public function find_current(int $studentid, ?int $academicyearid = null, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $params = ['studentid' => $studentid, 'status' => assignment_status::ACTIVE, 'now1' => $now, 'now2' => $now];
        $sql = 'studentid = :studentid AND status = :status AND timestart <= :now1 '
            . 'AND (timeend IS NULL OR timeend > :now2)';

        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->get_records_select(self::TABLE, $sql, $params, 'timestart ASC');
    }

    /**
     * Assignments that are not currently active: closed, cancelled, pending,
     * or active but outside their time window.
     *
     * @param int $studentid
     * @param int|null $academicyearid
     * @return \stdClass[]
     */
    public function find_historical(int $studentid, ?int $academicyearid = null): array {
        global $DB;

        $conditions = ['studentid' => $studentid];
        if ($academicyearid !== null) {
            $conditions['academicyearid'] = $academicyearid;
        }

        return $DB->get_records(self::TABLE, $conditions, 'timestart ASC');
    }

    /**
     * Whether $tutorid is currently ("vigente") the primary tutor or co-tutor
     * (co_tutor or second_tutor) of $studentid. Other assignment types
     * (support/orientation/other) do not count, by design (see
     * docs/seguridad-permisos.md).
     *
     * @param int $tutorid
     * @param int $studentid
     * @param int|null $academicyearid
     * @param int|null $now
     * @return bool
     */
    public function is_current_tutor_of_student(
        int $tutorid,
        int $studentid,
        ?int $academicyearid = null,
        ?int $now = null
    ): bool {
        global $DB;

        $now = $now ?? time();
        [$typesql, $typeparams] = $DB->get_in_or_equal(
            assignment_type::ACCESS_TYPES,
            SQL_PARAMS_NAMED,
            'type'
        );

        $params = array_merge(
            ['tutorid' => $tutorid, 'studentid' => $studentid, 'status' => assignment_status::ACTIVE, 'now1' => $now, 'now2' => $now],
            $typeparams
        );
        $sql = 'tutorid = :tutorid AND studentid = :studentid AND status = :status '
            . "AND assignmenttype $typesql AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)";

        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->record_exists_select(self::TABLE, $sql, $params);
    }

    /**
     * Whether $tutorid is currently ("vigente") the primary tutor or co-tutor
     * of ANY student — fase 13, used in simple mode to treat "has students
     * assigned" as equivalent to the viewownstudents capability, so a teacher
     * becomes a working tutor the moment coordination assigns students to
     * them, with no role setup.
     *
     * @param int $tutorid
     * @param int|null $academicyearid restrict to one academic year, or null for any
     * @param int|null $now injectable for tests
     * @return bool
     */
    public function has_any_current_tutoring(int $tutorid, ?int $academicyearid = null, ?int $now = null): bool {
        global $DB;

        $now = $now ?? time();
        [$typesql, $typeparams] = $DB->get_in_or_equal(
            assignment_type::ACCESS_TYPES,
            SQL_PARAMS_NAMED,
            'type'
        );

        $params = array_merge(
            ['tutorid' => $tutorid, 'status' => assignment_status::ACTIVE, 'now1' => $now, 'now2' => $now],
            $typeparams
        );
        $sql = 'tutorid = :tutorid AND status = :status '
            . "AND assignmenttype $typesql AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)";

        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->record_exists_select(self::TABLE, $sql, $params);
    }

    /**
     * Fase 14 — every user who is currently a primary tutor or SOP orientador
     * (co_tutor) of at least one student in the academic year. For the
     * coordination "ver el panel de este tutor" selector.
     *
     * @param int $academicyearid
     * @param int|null $now
     * @return int[] distinct tutor user ids
     */
    public function find_current_tutor_ids(int $academicyearid, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        [$typesql, $typeparams] = $DB->get_in_or_equal(
            assignment_type::ACCESS_TYPES, SQL_PARAMS_NAMED, 'type'
        );
        $params = array_merge(
            ['academicyearid' => $academicyearid, 'status' => assignment_status::ACTIVE, 'now1' => $now, 'now2' => $now],
            $typeparams
        );

        return array_values(array_map('intval', $DB->get_fieldset_select(
            self::TABLE,
            'DISTINCT tutorid',
            "academicyearid = :academicyearid AND status = :status AND assignmenttype $typesql "
                . 'AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)',
            $params
        )));
    }

    /**
     * Fase 14 — of the given students, which currently have a SOP orientation
     * tutor (an active co_tutor) in the academic year. For the panel's "N
     * alumnos con orientador SOP" card and the per-row badge.
     *
     * @param int[] $studentids
     * @param int $academicyearid
     * @param int|null $now
     * @return int[] the subset with a current co_tutor
     */
    public function student_ids_with_cotutor(array $studentids, int $academicyearid, ?int $now = null): array {
        global $DB;

        if (empty($studentids)) {
            return [];
        }

        $now = $now ?? time();
        [$insql, $params] = $DB->get_in_or_equal(array_unique(array_map('intval', $studentids)), SQL_PARAMS_NAMED);
        $params += [
            'academicyearid' => $academicyearid, 'status' => assignment_status::ACTIVE,
            'type' => assignment_type::CO_TUTOR, 'now1' => $now, 'now2' => $now,
        ];

        return array_values(array_map('intval', $DB->get_fieldset_select(
            self::TABLE,
            'DISTINCT studentid',
            "studentid $insql AND academicyearid = :academicyearid AND status = :status "
                . 'AND assignmenttype = :type AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)',
            $params
        )));
    }

    /**
     * Whether $tutorid is currently ("vigente") the PRIMARY tutor of
     * $studentid — fase 14, to tell a primary tutor from the SOP tutor on
     * the student ficha.
     *
     * @param int $tutorid
     * @param int $studentid
     * @param int|null $academicyearid
     * @param int|null $now
     * @return bool
     */
    public function is_current_primary_of_student(
        int $tutorid,
        int $studentid,
        ?int $academicyearid = null,
        ?int $now = null
    ): bool {
        global $DB;

        $now = $now ?? time();
        $params = [
            'tutorid' => $tutorid, 'studentid' => $studentid,
            'status' => assignment_status::ACTIVE, 'type' => assignment_type::PRIMARY,
            'now1' => $now, 'now2' => $now,
        ];
        $sql = 'tutorid = :tutorid AND studentid = :studentid AND status = :status '
            . 'AND assignmenttype = :type AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)';
        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->record_exists_select(self::TABLE, $sql, $params);
    }

    /**
     * Whether $tutorid currently ("vigente") records regular tutorías for
     * $studentid: the primary tutor or a regular co-tutor (second_tutor).
     * Not the SOP tutor (co_tutor), who uses the SOP form instead.
     *
     * @param int $tutorid
     * @param int $studentid
     * @param int|null $academicyearid
     * @param int|null $now
     * @return bool
     */
    public function is_current_regular_tutor_of_student(
        int $tutorid,
        int $studentid,
        ?int $academicyearid = null,
        ?int $now = null
    ): bool {
        global $DB;

        $now = $now ?? time();
        [$typesql, $typeparams] = $DB->get_in_or_equal(
            [assignment_type::PRIMARY, assignment_type::SECOND_TUTOR], SQL_PARAMS_NAMED, 'type'
        );
        $params = array_merge(
            ['tutorid' => $tutorid, 'studentid' => $studentid, 'status' => assignment_status::ACTIVE, 'now1' => $now, 'now2' => $now],
            $typeparams
        );
        $sql = 'tutorid = :tutorid AND studentid = :studentid AND status = :status '
            . "AND assignmenttype $typesql AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)";
        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->record_exists_select(self::TABLE, $sql, $params);
    }

    /**
     * Whether $tutorid is currently ("vigente") a CO-TUTOR of $studentid —
     * fase 14, the check behind "is this user the student's SOP tutor".
     *
     * @param int $tutorid
     * @param int $studentid
     * @param int|null $academicyearid
     * @param int|null $now
     * @return bool
     */
    public function is_current_cotutor_of_student(
        int $tutorid,
        int $studentid,
        ?int $academicyearid = null,
        ?int $now = null
    ): bool {
        global $DB;

        $now = $now ?? time();
        $params = [
            'tutorid' => $tutorid, 'studentid' => $studentid,
            'status' => assignment_status::ACTIVE, 'type' => assignment_type::CO_TUTOR,
            'now1' => $now, 'now2' => $now,
        ];
        $sql = 'tutorid = :tutorid AND studentid = :studentid AND status = :status '
            . 'AND assignmenttype = :type AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)';
        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->record_exists_select(self::TABLE, $sql, $params);
    }

    /**
     * Student ids $tutorid is currently a CO-TUTOR of (fase 14: the SOP
     * tutor's students, for the panel's "Mis alumnos SOP" section).
     *
     * @param int $tutorid
     * @param int|null $academicyearid
     * @param int|null $now
     * @return int[]
     */
    public function find_current_cotutor_student_ids(int $tutorid, ?int $academicyearid = null, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $params = [
            'tutorid' => $tutorid, 'status' => assignment_status::ACTIVE,
            'type' => assignment_type::CO_TUTOR, 'now1' => $now, 'now2' => $now,
        ];
        $sql = 'tutorid = :tutorid AND status = :status AND assignmenttype = :type '
            . 'AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)';
        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return array_values(array_map('intval', $DB->get_fieldset_select(
            self::TABLE, 'DISTINCT studentid', $sql, $params
        )));
    }

    /**
     * Whether $tutorid has EVER been the primary tutor or co-tutor of any
     * student (any status, any time) — fase 13, lets a former tutor reach the
     * panel in simple mode even after all their assignments ended.
     *
     * @param int $tutorid
     * @return bool
     */
    public function has_any_tutoring_ever(int $tutorid): bool {
        global $DB;

        [$typesql, $typeparams] = $DB->get_in_or_equal(
            assignment_type::ACCESS_TYPES,
            SQL_PARAMS_NAMED,
            'type'
        );

        return $DB->record_exists_select(
            self::TABLE,
            "tutorid = :tutorid AND assignmenttype $typesql",
            array_merge(['tutorid' => $tutorid], $typeparams)
        );
    }

    /**
     * Student ids $tutorid was EVER the primary tutor or co-tutor of, but is
     * NOT currently — fase 13, "alumnos que tutoricé antes" section of the
     * panel, so a former tutor can still reach the tutorías they recorded.
     *
     * @param int $tutorid
     * @param int|null $now injectable for tests
     * @return int[] distinct student ids
     */
    public function find_historical_student_ids_by_tutor(int $tutorid, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        [$typesql, $typeparams] = $DB->get_in_or_equal(
            assignment_type::ACCESS_TYPES,
            SQL_PARAMS_NAMED,
            'type'
        );

        // Every student this tutor ever had...
        $everparams = array_merge(['tutorid' => $tutorid], $typeparams);
        $ever = $DB->get_fieldset_select(
            self::TABLE,
            'DISTINCT studentid',
            "tutorid = :tutorid AND assignmenttype $typesql",
            $everparams
        );
        if (empty($ever)) {
            return [];
        }

        // ...minus the ones they still currently have.
        [$typesql2, $typeparams2] = $DB->get_in_or_equal(
            assignment_type::ACCESS_TYPES,
            SQL_PARAMS_NAMED,
            'ctype'
        );
        $currentparams = array_merge(
            ['tutorid' => $tutorid, 'status' => assignment_status::ACTIVE, 'now1' => $now, 'now2' => $now],
            $typeparams2
        );
        $current = $DB->get_fieldset_select(
            self::TABLE,
            'DISTINCT studentid',
            "tutorid = :tutorid AND status = :status AND assignmenttype $typesql2 "
                . 'AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)',
            $currentparams
        );

        return array_values(array_diff(
            array_map('intval', $ever),
            array_map('intval', $current)
        ));
    }

    /**
     * Whether $tutorid has EVER been the primary tutor or co-tutor of
     * $studentid (any status, any time window) — the check behind
     * local/monlaututoria:viewhistoricalassignments.
     *
     * @param int $tutorid
     * @param int $studentid
     * @param int|null $academicyearid
     * @return bool
     */
    public function has_historical_relationship(int $tutorid, int $studentid, ?int $academicyearid = null): bool {
        global $DB;

        [$typesql, $typeparams] = $DB->get_in_or_equal(
            assignment_type::ACCESS_TYPES,
            SQL_PARAMS_NAMED,
            'type'
        );

        $params = array_merge(['tutorid' => $tutorid, 'studentid' => $studentid], $typeparams);
        $sql = "tutorid = :tutorid AND studentid = :studentid AND assignmenttype $typesql";

        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->record_exists_select(self::TABLE, $sql, $params);
    }

    /**
     * Whether an active row with the exact same (studentid, tutorid,
     * academicyearid, assignmenttype) already exists.
     *
     * @param int $studentid
     * @param int $tutorid
     * @param int $academicyearid
     * @param string $assignmenttype
     * @return bool
     */
    public function has_active_duplicate(int $studentid, int $tutorid, int $academicyearid, string $assignmenttype): bool {
        global $DB;

        return $DB->record_exists(self::TABLE, [
            'studentid'      => $studentid,
            'tutorid'        => $tutorid,
            'academicyearid' => $academicyearid,
            'assignmenttype' => $assignmenttype,
            'status'         => assignment_status::ACTIVE,
        ]);
    }

    /**
     * @param int $studentid
     * @param int $academicyearid
     * @param int|null $excludeid
     * @return int
     */
    public function count_active_primary(int $studentid, int $academicyearid, ?int $excludeid = null): int {
        global $DB;

        $params = [
            'studentid'      => $studentid,
            'academicyearid' => $academicyearid,
            'status'         => assignment_status::ACTIVE,
            'isprimary'      => 1,
        ];
        $sql = 'studentid = :studentid AND academicyearid = :academicyearid '
            . 'AND status = :status AND isprimary = :isprimary';

        if ($excludeid !== null) {
            $sql .= ' AND id <> :excludeid';
            $params['excludeid'] = $excludeid;
        }

        return $DB->count_records_select(self::TABLE, $sql, $params);
    }

    /**
     * @param int $studentid
     * @param int $academicyearid
     * @return \stdClass|null
     */
    public function find_active_primary(int $studentid, int $academicyearid): ?\stdClass {
        global $DB;

        $record = $DB->get_record(self::TABLE, [
            'studentid'      => $studentid,
            'academicyearid' => $academicyearid,
            'status'         => assignment_status::ACTIVE,
            'isprimary'      => 1,
        ]);

        return $record !== false ? $record : null;
    }

    /**
     * @param int $studentid
     * @param int $academicyearid
     * @return \stdClass[]
     */
    public function find_active_cotutors(int $studentid, int $academicyearid): array {
        global $DB;

        return $DB->get_records(self::TABLE, [
            'studentid'      => $studentid,
            'academicyearid' => $academicyearid,
            'status'         => assignment_status::ACTIVE,
            'assignmenttype' => assignment_type::CO_TUTOR,
        ]);
    }

    /**
     * Active regular co-tutor (second_tutor) rows of a student.
     *
     * @param int $studentid
     * @param int $academicyearid
     * @return \stdClass[]
     */
    public function find_active_second_tutors(int $studentid, int $academicyearid): array {
        global $DB;

        return $DB->get_records(self::TABLE, [
            'studentid'      => $studentid,
            'academicyearid' => $academicyearid,
            'status'         => assignment_status::ACTIVE,
            'assignmenttype' => assignment_type::SECOND_TUTOR,
        ]);
    }

    /**
     * All primary-type rows (any status) for a batch of students within one
     * academic year, in a single query — used by unassigned_students_service
     * to classify primary-tutor coverage without querying per student.
     *
     * @param int[] $studentids
     * @param int $academicyearid
     * @return \stdClass[] ordered by studentid, timestart DESC
     */
    /**
     * Current (vigente) primary assignments owned by one tutor in one academic year.
     * Used by the tutor dashboard (phase 7.1) to list only the tutor's own
     * students, never future or expired rows.
     *
     * @param int $tutorid
     * @param int $academicyearid
     * @param int|null $now defaults to time(), injectable for tests
     * @return \stdClass[]
     */
    public function find_current_primary_by_tutor(int $tutorid, int $academicyearid, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $params = [
            'tutorid' => $tutorid,
            'academicyearid' => $academicyearid,
            'assignmenttype' => assignment_type::PRIMARY,
            'status' => assignment_status::ACTIVE,
            'now1' => $now,
            'now2' => $now,
        ];
        $sql = 'tutorid = :tutorid AND academicyearid = :academicyearid AND assignmenttype = :assignmenttype '
            . 'AND isprimary = 1 AND status = :status AND timestart <= :now1 '
            . 'AND (timeend IS NULL OR timeend > :now2)';

        return $DB->get_records_select(self::TABLE, $sql, $params, 'studentid ASC, id ASC');
    }

    /**
     * Current (vigente) rows that make $tutorid one of a student's regular
     * tutors in the academic year: primary (isprimary=1) or second_tutor.
     * One row per student (a primary row wins over a second_tutor one). For
     * the tutor's own panel roster and the "Registrar tutoría" student picker.
     *
     * @param int $tutorid
     * @param int $academicyearid
     * @param int|null $now defaults to time(), injectable for tests
     * @return \stdClass[] ordered by studentid
     */
    public function find_current_regular_by_tutor(int $tutorid, int $academicyearid, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $params = [
            'tutorid' => $tutorid,
            'academicyearid' => $academicyearid,
            'primarytype' => assignment_type::PRIMARY,
            'secondtype' => assignment_type::SECOND_TUTOR,
            'status' => assignment_status::ACTIVE,
            'now1' => $now,
            'now2' => $now,
        ];
        $sql = 'tutorid = :tutorid AND academicyearid = :academicyearid '
            . 'AND ((assignmenttype = :primarytype AND isprimary = 1) OR assignmenttype = :secondtype) '
            . 'AND status = :status AND timestart <= :now1 AND (timeend IS NULL OR timeend > :now2)';

        $bystudent = [];
        foreach ($DB->get_records_select(self::TABLE, $sql, $params, 'studentid ASC, id ASC') as $row) {
            $studentid = (int) $row->studentid;
            if (!isset($bystudent[$studentid]) || $row->assignmenttype === assignment_type::PRIMARY) {
                $bystudent[$studentid] = $row;
            }
        }

        return $bystudent;
    }

    public function find_primary_rows_for_students(array $studentids, int $academicyearid): array {
        global $DB;

        if (empty($studentids)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED, 'student');
        $params['academicyearid'] = $academicyearid;
        $params['assignmenttype'] = assignment_type::PRIMARY;
        $sql = "studentid $insql AND academicyearid = :academicyearid AND assignmenttype = :assignmenttype";

        return $DB->get_records_select(self::TABLE, $sql, $params, 'studentid ASC, timestart DESC');
    }

    /** @var string[] columns callers may sort search() results by */
    private const SORTABLE_COLUMNS = [
        'timestart', 'timeend', 'status', 'assignmenttype', 'source',
        // Fase 14 — sort the listing by the joined names too.
        'studentname', 'tutorname', 'cohortname', 'academicyear',
    ];

    /** @var array<string, string> sort key => ORDER BY expression (joined-query aliases) */
    private const SORT_EXPRESSIONS = [
        'timestart'      => 'a.timestart',
        'timeend'        => 'a.timeend',
        'status'         => 'a.status',
        'assignmenttype' => 'a.assignmenttype',
        'source'         => 'a.source',
        'studentname'    => 'su.lastname, su.firstname',
        'tutorname'      => 'tu.lastname, tu.firstname',
        'cohortname'     => 'c.name',
        'academicyear'   => 'ay.startdate',
    ];

    /**
     * Exposes the same whitelist search() itself validates against, so a
     * page building a sortable column header (assignments/index.php) has one
     * place to validate the "sort" URL param instead of duplicating this
     * literal list.
     *
     * @return string[]
     */
    public static function sortable_columns(): array {
        return self::SORTABLE_COLUMNS;
    }

    /**
     * Paginated, filterable listing of assignments for the administration
     * pages. Never joins against `user`/`cohort`: callers must batch-fetch
     * display data for the returned rows themselves (see
     * assignments/index.php) to avoid loading full user profiles here.
     *
     * @param array $filters optional keys: academicyearid, tutorid, studentid, cohortid,
     *                        assignmenttype, status, source, timestartfrom, timestartto,
     *                        timeendfrom, timeendto
     * @param int $limitfrom
     * @param int $limitnum
     * @param string $sort must be one of self::SORTABLE_COLUMNS, silently falls back to
     *                     'timestart' otherwise (never interpolates an arbitrary value into SQL)
     * @param string $direction 'ASC' or 'DESC'
     * @return \stdClass[]
     */
    public function search(
        array $filters,
        int $limitfrom = 0,
        int $limitnum = 0,
        string $sort = 'timestart',
        string $direction = 'DESC'
    ): array {
        global $DB;

        [$where, $params] = $this->build_search_where($filters, 'a');

        if (!isset(self::SORT_EXPRESSIONS[$sort])) {
            $sort = 'timestart';
        }
        $direction = strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';
        $orderby = implode(', ', array_map(
            static fn (string $col): string => trim($col) . ' ' . $direction,
            explode(',', self::SORT_EXPRESSIONS[$sort])
        )) . ', a.id DESC';

        // Fase 14 — LEFT JOINs only to make "order by student/tutor/cohort/
        // year name" possible; SELECT stays a.* so no profile data is loaded.
        $sql = "SELECT a.*
                  FROM {" . self::TABLE . "} a
             LEFT JOIN {user} su ON su.id = a.studentid
             LEFT JOIN {user} tu ON tu.id = a.tutorid
             LEFT JOIN {cohort} c ON c.id = a.cohortid
             LEFT JOIN {local_tut_academicyear} ay ON ay.id = a.academicyearid
                 WHERE $where
              ORDER BY $orderby";

        return $DB->get_records_sql($sql, $params, $limitfrom, $limitnum);
    }

    /**
     * Paginated history for one student's longitudinal file (phase 4.2):
     * every assignment of any type/status, always ordered as a timeline —
     * most recent academic year first, then most recent start date within
     * it — never the caller-chosen $sort/$direction of search(), since this
     * is meant to read as a chronology, not a sortable admin table.
     *
     * @param int $studentid
     * @param array $filters optional keys: academicyearid, status, assignmenttype
     *                        (studentid is always forced to $studentid, even if present)
     * @param int $limitfrom
     * @param int $limitnum
     * @return \stdClass[]
     */
    public function search_history_for_student(int $studentid, array $filters, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;

        $filters['studentid'] = $studentid;
        [$sql, $params] = $this->build_search_where($filters);

        return $DB->get_records_select(
            self::TABLE, $sql, $params, 'academicyearid DESC, timestart DESC, id DESC', '*', $limitfrom, $limitnum
        );
    }

    /**
     * Total count of rows matching $filters, for pagination.
     *
     * @param array $filters see search()
     * @return int
     */
    public function count_search(array $filters): int {
        global $DB;

        [$sql, $params] = $this->build_search_where($filters);

        return $DB->count_records_select(self::TABLE, $sql, $params);
    }

    /**
     * Active co-tutor rows for a batch of students, in a single query. Callers
     * group the result by studentid themselves (see assignments/index.php) —
     * this avoids one query per row when rendering a page of results.
     *
     * @param int[] $studentids
     * @param int|null $academicyearid
     * @return \stdClass[]
     */
    public function get_cotutors_for_students(
        array $studentids,
        ?int $academicyearid = null,
        string $assignmenttype = assignment_type::CO_TUTOR
    ): array {
        global $DB;

        if (empty($studentids)) {
            return [];
        }

        [$insql, $inparams] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED, 'student');
        $params = array_merge(
            $inparams,
            ['status' => assignment_status::ACTIVE, 'assignmenttype' => $assignmenttype]
        );
        $sql = "studentid $insql AND status = :status AND assignmenttype = :assignmenttype";

        if ($academicyearid !== null) {
            $sql .= ' AND academicyearid = :academicyearid';
            $params['academicyearid'] = $academicyearid;
        }

        return $DB->get_records_select(self::TABLE, $sql, $params);
    }

    /**
     * Builds the shared WHERE clause + params for search()/count_search(),
     * so both stay in sync without duplicating the filter logic.
     *
     * @param array $filters see search()
     * @return array{0: string, 1: array}
     */
    private function build_search_where(array $filters, string $alias = ''): array {
        $p = $alias !== '' ? $alias . '.' : '';
        $conditions = ['1 = 1'];
        $params = [];

        $equalityfilters = ['academicyearid', 'tutorid', 'studentid', 'cohortid', 'assignmenttype', 'status', 'source'];
        foreach ($equalityfilters as $key) {
            if (isset($filters[$key]) && $filters[$key] !== '') {
                $conditions[] = "{$p}$key = :$key";
                $params[$key] = $filters[$key];
            }
        }

        if (!empty($filters['timestartfrom'])) {
            $conditions[] = "{$p}timestart >= :timestartfrom";
            $params['timestartfrom'] = (int) $filters['timestartfrom'];
        }
        if (!empty($filters['timestartto'])) {
            $conditions[] = "{$p}timestart <= :timestartto";
            $params['timestartto'] = (int) $filters['timestartto'];
        }
        if (!empty($filters['timeendfrom'])) {
            $conditions[] = "{$p}timeend >= :timeendfrom";
            $params['timeendfrom'] = (int) $filters['timeendfrom'];
        }
        if (!empty($filters['timeendto'])) {
            $conditions[] = "{$p}timeend <= :timeendto";
            $params['timeendto'] = (int) $filters['timeendto'];
        }

        return [implode(' AND ', $conditions), $params];
    }
}
