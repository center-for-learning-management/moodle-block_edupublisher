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
 * @package    block_edupublisher
 * @copyright  2022 Center for Learning Management (http://www.lernmanagement.at)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/blocks/edupublisher/block_edupublisher.php');

$id = required_param('id', PARAM_INT);
$package = new \block_edupublisher\package($id, true);
$context = \context_course::instance($package->courseid);
// Must pass login
$PAGE->set_url(new \moodle_url('/blocks/edupublisher/pages/groups.php', ['id' => $id]));
\block_edupublisher\permissions::require_login($package->courseid);

if (!empty(optional_param('switchaccount', 0, PARAM_INT))) {
    require_logout();
    redirect("$CFG->wwwroot/login/index.php");
}

$PAGE->set_context($context);
$PAGE->set_title(get_string('groups:create', 'block_edupublisher'));
$PAGE->set_heading(get_string('groups:create', 'block_edupublisher'));
$PAGE->set_pagelayout('incourse');
$PAGE->requires->css('/blocks/edupublisher/style/main.css');
$PAGE->requires->css('/blocks/edupublisher/style/ui.css');

//$PAGE->navbar->add(get_string('groups:create', 'block_edupublisher'), new moodle_url('/blocks/edupublisher/pages/package.php', array('id' => $package->id)));
$PAGE->navbar->add(get_string('groups:create', 'block_edupublisher'), $PAGE->url);

echo $OUTPUT->header();

if (!\block_edupublisher\lib::can_create_groups()) {
    $params = (object)[
        'id' => $id,
        'maildomains' => explode("\n", get_config('block_edupublisher', 'groupsdomains')),
    ];
    $params->hasmaildomains = (count($params->maildomains) > 0) ? 1 : 0;
    echo $OUTPUT->render_from_template('block_edupublisher/groups_nopermission', $params);
} else {
    $rolestudent = (int)get_config('block_edupublisher', 'groupsrolestudent');
    $roleteacher = (int)get_config('block_edupublisher', 'groupsroleteacher');

    if (!empty(optional_param('edupublisher_group_name', '', PARAM_TEXT))) {
        // Set group mode of course
        $DB->set_field('course', 'groupmode', 1, ['id' => $package->courseid]);
        $DB->set_field('course', 'groupmodeforce', 1, ['id' => $package->courseid]);

        $data = (object)[
            'courseid' => $package->courseid,
            'name' => optional_param('edupublisher_group_name', '', PARAM_TEXT),
        ];
        $newgroup = \groups_create_group($data, false, null);

        if (!empty($newgroup)) {
            echo $OUTPUT->render_from_template('block_edupublisher/alert', [
                'content' => get_string('groups:create:success', 'block_edupublisher', ['name' => $data->name]),
                'type' => 'success',
            ]);
            if (!\block_edupublisher\permissions::has_role($context, $roleteacher, $USER)) {
                \block_edupublisher\lib::course_manual_enrolments([$package->courseid], $USER->id, $roleteacher);
            }
            \groups_add_member($newgroup, $USER->id);

            $expiration = strtotime("2099-12-31");
            \block_enrolcode\api::create_code($package->courseid, $rolestudent, $newgroup, $expiration);
            \block_enrolcode\api::create_code($package->courseid, $roleteacher, $newgroup, $expiration);
        } else {
            echo $OUTPUT->render_from_template('block_edupublisher/alert', [
                'content' => get_string('groups:create:error', 'block_edupublisher', ['name' => $data->name]),
                'type' => 'danger',
            ]);
        }
    }

    echo $OUTPUT->render_from_template('block_edupublisher/groups_create', []);
    $groups = \groups_get_all_groups($package->courseid, $USER->id);
    if (!empty(optional_param('deletegroup', 0, PARAM_INT))) {
        foreach ($groups as $group) {
            if ($group->id == optional_param('deletegroup', 0, PARAM_INT)) {
                \groups_delete_group($group);
                $groups = \groups_get_all_groups($package->courseid, $USER->id);
                break;
            }
        }
    }

    foreach ($groups as &$group) {
        $codestudent = \block_enrolcode\api::get_code($package->courseid, $rolestudent, $group->id);
        $codeteacher = \block_enrolcode\api::get_code($package->courseid, $roleteacher, $group->id);
        if ($codestudent) {
            $group->codestudent = $codestudent;
            $group->urlstudent = \block_enrolcode\api::get_enrol_url($codestudent)->out(false);
            $group->qrstudent = \block_enrolcode\api::get_qr_url($codestudent)->out(false);
        }
        if ($codeteacher) {
            $group->codeteacher = $codeteacher;
            $group->urlteacher = \block_enrolcode\api::get_enrol_url($codeteacher)->out(false);
            $group->qrteacher = \block_enrolcode\api::get_qr_url($codeteacher)->out(false);
        }
        $group->urldelete = "$CFG->wwwroot/blocks/edupublisher/pages/groups.php?id=$id&deletegroup=$group->id";
    }

    echo $OUTPUT->render_from_template('block_edupublisher/groups_list', [
        'groups' => array_values($groups),
    ]);
}

echo $OUTPUT->footer();
