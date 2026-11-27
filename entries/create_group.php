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

/**
 * Fase 16 — records a whole-class ("grupal") tutoring session: pick the class
 * (one of the tutor's assigned cohorts), untick the absentees, fill the same
 * form as an individual tutoría once, and one entry is created per attending
 * student (entry_service::create_group_session()).
 *
 * Security: same 2-layer model as entries/create.php — local/monlaututoria:
 * createentry (or, in simple mode, being a current tutor by assignment) as the
 * page gate, then scope enforced per student inside create_group_session(),
 * which only accepts students the recording tutor is currently the primary
 * tutor or regular co-tutor of (or coordination). The class list and the
 * student checkboxes are built from this tutor's own current primary/co-tutor
 * assignments, so every option already passes scope by construction.
 *
 * @package    local_monlaututoria
 * @copyright  2026 Monlau Tutoria Project
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

$scopeservice = new \local_monlaututoria\service\scope_service();
$cancreate = has_capability('local/monlaututoria:createentry', $context)
    || (\local_monlaututoria\feature::simple_mode()
        && $scopeservice->user_is_current_tutor((int) $USER->id));
if (!$cancreate) {
    require_capability('local/monlaututoria:createentry', $context);
}

$requestedacademicyearid = optional_param('academicyearid', 0, PARAM_INT);
$cohortid = optional_param('cohortid', 0, PARAM_INT);

$academicyearrepository = new \local_monlaututoria\repository\academic_year_repository();
$academicyear = $requestedacademicyearid > 0
    ? $academicyearrepository->find($requestedacademicyearid)
    : $academicyearrepository->get_active();
if ($academicyear === null) {
    throw new \moodle_exception('error_invalidacademicyearid', 'local_monlaututoria');
}

$pageurl = new moodle_url('/local/monlaututoria/entries/create_group.php', ['academicyearid' => (int) $academicyear->id]);
$PAGE->set_context($context);
$PAGE->set_url($pageurl);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('entry_group_title', 'local_monlaututoria'));
$PAGE->set_heading(get_string('entry_group_title', 'local_monlaututoria'));

$dashboardurl = new moodle_url('/local/monlaututoria/dashboard.php', ['academicyearid' => (int) $academicyear->id]);

// The tutor's "classes": each distinct cohort they have current primary or
// regular co-tutor (second_tutor) students in. Manually assigned students
// (cohortid null) are not part of any class here — they are still available
// for an individual tutoría.
$primaryrows = (new \local_monlaututoria\repository\assignment_repository())
    ->find_current_regular_by_tutor((int) $USER->id, (int) $academicyear->id);

$studentsbycohort = [];
foreach ($primaryrows as $row) {
    if (empty($row->cohortid)) {
        continue;
    }
    $studentsbycohort[(int) $row->cohortid][] = (int) $row->studentid;
}

if (empty($studentsbycohort)) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('entry_group_title', 'local_monlaututoria'));
    echo $OUTPUT->notification(
        get_string('entry_group_no_classes', 'local_monlaututoria'),
        \core\output\notification::NOTIFY_INFO
    );
    echo html_writer::link($dashboardurl, get_string('back'));
    echo $OUTPUT->footer();
    exit;
}

$cohortnames = (new \local_monlaututoria\repository\cohort_repository())->get_many(array_keys($studentsbycohort));

// One class only: skip the picker.
if ($cohortid <= 0 && count($studentsbycohort) === 1) {
    $cohortid = (int) array_key_first($studentsbycohort);
}

if ($cohortid <= 0 || !isset($studentsbycohort[$cohortid])) {
    $cohortoptions = [];
    foreach ($studentsbycohort as $cid => $ids) {
        $cohortoptions[$cid] = isset($cohortnames[$cid])
            ? format_string($cohortnames[$cid]->name)
            : ('#' . $cid);
    }
    asort($cohortoptions);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('entry_group_title', 'local_monlaututoria'));
    echo html_writer::tag('p', get_string('entry_group_pick_class_intro', 'local_monlaututoria'), ['class' => 'text-muted']);
    $picker = new single_select($pageurl, 'cohortid', $cohortoptions, '', ['' => get_string('choosedots')], 'groupcohortpicker');
    $picker->set_label(get_string('entry_group_pick_class_label', 'local_monlaututoria'));
    $picker->method = 'get';
    echo $OUTPUT->render($picker);
    echo $OUTPUT->footer();
    exit;
}

$classstudentids = array_values(array_unique($studentsbycohort[$cohortid]));
$studentusers = $DB->get_records_list('user', 'id', $classstudentids, 'lastname, firstname', 'id, firstname, lastname');
$studentoptions = [];
foreach ($studentusers as $studentuser) {
    $studentoptions[(int) $studentuser->id] = fullname($studentuser);
}

$modalityoptions = [];
foreach ((new \local_monlaututoria\repository\modality_repository())->get_all(true) as $modality) {
    $modalityoptions[(int) $modality->id] = format_string($modality->name);
}
$reasonoptions = [];
foreach ((new \local_monlaututoria\repository\reason_repository())->get_all(true) as $reason) {
    $reasonoptions[(int) $reason->id] = format_string($reason->name);
}

$classname = isset($cohortnames[$cohortid]) ? format_string($cohortnames[$cohortid]->name) : ('#' . $cohortid);

$form = new \local_monlaututoria\form\entry_group_form($pageurl, [
    'modalities' => $modalityoptions,
    'reasons'    => $reasonoptions,
    'students'   => $studentoptions,
]);
$form->set_data((object) [
    'academicyearid' => (int) $academicyear->id,
    'cohortid'       => $cohortid,
]);

if ($form->is_cancelled()) {
    redirect($dashboardurl);
} else if ($data = $form->get_data()) {
    $attendingids = [];
    foreach ($studentoptions as $studentid => $unused) {
        if (!empty($data->{'attendee_' . $studentid})) {
            $attendingids[] = (int) $studentid;
        }
    }

    $template = new \local_monlaututoria\domain\entry_create_command(
        0,
        (int) $USER->id,
        (int) $data->academicyearid,
        (int) $data->entrydate,
        !empty($data->modalityid) ? (int) $data->modalityid : null,
        $data->contentvisible !== '' ? $data->contentvisible : null,
        $data->noteinternal !== '' ? $data->noteinternal : null,
        null,
        null,
        !empty($data->reasonid) ? [(int) $data->reasonid] : [],
        [],
        has_capability('local/monlaututoria:overridelock', $context)
    );

    $created = (new \local_monlaututoria\service\entry_service())
        ->create_group_session($attendingids, $template, (int) $USER->id);

    redirect(
        $dashboardurl,
        get_string('entry_group_register_success', 'local_monlaututoria', count($created)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

/** @var \local_monlaututoria\output\renderer $renderer */
$renderer = $PAGE->get_renderer('local_monlaututoria');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('entry_group_title', 'local_monlaututoria'));
echo $renderer->contextual_help(
    get_string('entry_group_title', 'local_monlaututoria'),
    html_writer::tag('p', get_string('entry_group_help', 'local_monlaututoria', $classname))
);
$form->display();
echo $OUTPUT->footer();
