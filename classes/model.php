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

namespace local_blueprint;

/**
 * The course model: read a Moodle course as a model (sections by key, activities by idnumber) and write a model into a
 * course, in place. Blueprint copies and pulls use it on their own; local_coursecode (course as code, optional) uses it
 * for its push and pull and adds, through its providers, other plugins' fields and activities built from files.
 *
 * State per course (local\state course/content, table local_blueprint_course): layout (sectionid => key), order,
 * code-only meta, module references and local_coursecode's sync base hashes.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class model {
    /** Activity types read and written as content. */
    const TYPES = ['page', 'lti', 'label', 'book'];

    /** Activity types never copied by backup and restore (shared question banks, subsections: course structure). */
    const NOCOPY = ['qbank', 'subsection'];

    /** Records that belong to an activity's settings (not user data), per type: table => column of the instance id. */
    const CHILDREN = [
        'quiz' => ['quiz_slots' => 'quizid', 'quiz_sections' => 'quizid', 'quiz_feedback' => 'quizid'],
        'feedback' => ['feedback_item' => 'feedback'],
        'choice' => ['choice_options' => 'choiceid'],
        'lesson' => ['lesson_pages' => 'lessonid', 'lesson_answers' => 'lessonid'],
        'data' => ['data_fields' => 'dataid'],
        'assign' => ['assign_plugin_config' => 'assignment'],
    ];

    /** Completion fields of course_modules that a plain blueprint passes to its runs. */
    const COMPLETION = ['completion', 'completionview', 'completiongradeitemnumber', 'completionpassgrade'];

    /** @var hook\extensions|null what other plugins add (hook, once per request) */
    private static ?hook\extensions $extensions = null;

    /**
     * What other plugins add to the course model (hook extensions; none without such plugins).
     *
     * @return hook\extensions
     */
    private static function extensions(): hook\extensions {
        global $CFG;
        if (self::$extensions !== null) {
            return self::$extensions;
        }
        $ext = new hook\extensions();
        \core\di::get(\core\hook\manager::class)->dispatch($ext);
        // During an install or upgrade other plugins may not be in place yet, and PHPUnit swaps hooks between tests:
        // ask again next time.
        if (empty($CFG->upgraderunning) && !during_initial_install() && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            self::$extensions = $ext;
        }
        return $ext;
    }

    /**
     * Extra HTML fields of pages and books.
     *
     * @return string[] field names
     */
    public static function fields(): array {
        return array_keys(self::extensions()->fields());
    }

    /**
     * Field name => the store that keeps it.
     *
     * @return field_store[] field => store
     */
    private static function field_owners(): array {
        return self::extensions()->fields();
    }

    /**
     * Activity types built from a source.
     *
     * @return string[] module names
     */
    public static function built_types(): array {
        return array_keys(self::extensions()->builders());
    }

    /**
     * The builder of a built type.
     *
     * @param string $type module name
     * @return builder
     */
    private static function builder(string $type): builder {
        return self::extensions()->builders()[$type] ?? throw new \moodle_exception(
            'error',
            'error',
            '',
            null,
            "no plugin builds $type"
        );
    }

    /**
     * Tell other plugins that a course's meta and layout were saved.
     *
     * @param int $courseid course id
     * @param array $meta meta
     * @param array $layout sectionid => key
     */
    public static function meta_saved(int $courseid, array $meta, array $layout): void {
        \core\di::get(\core\hook\manager::class)->dispatch(new hook\after_meta_saved($courseid, $meta, $layout));
    }

    // Moodle helpers.

    /**
     * Replace a file area with $files (name => local path) when the content differs.
     *
     * @param int $ctx context id
     * @param string $comp component
     * @param string $area file area
     * @param int $item item id
     * @param array $files relative name => local path
     * @return bool changed
     */
    public static function put_files(int $ctx, string $comp, string $area, int $item, array $files): bool {
        $fs = get_file_storage();
        $have = [];
        foreach ($fs->get_area_files($ctx, $comp, $area, $item, 'id', false) as $f) {
            $have[ltrim($f->get_filepath() . $f->get_filename(), '/')] = $f->get_contenthash();
        }
        $want = array_map('sha1_file', $files);
        ksort($have);
        ksort($want);
        if ($have === $want) {
            return false;
        }
        $fs->delete_area_files($ctx, $comp, $area, $item);
        foreach ($files as $rel => $src) {
            $path = dirname("/$rel");
            $fs->create_file_from_pathname(['contextid' => $ctx, 'component' => $comp, 'filearea' => $area, 'itemid' => $item,
                'filepath' => $path === '/' ? '/' : "$path/", 'filename' => basename($rel)], $src);
        }
        return true;
    }

    /**
     * Completion fields for add_moduleinfo from `completion: view|grade|pass|manual|<other>` (other rules, e.g. a
     * quiz attempt, are set by the plugin that builds the activity).
     *
     * @param array $adef activity definition
     * @return array course_modules fields
     */
    public static function completion(array $adef): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $c = $adef['completion'] ?? '';
        $f = ['completion' => $c === 'manual' ? COMPLETION_TRACKING_MANUAL : ($c ? COMPLETION_TRACKING_AUTOMATIC
            : COMPLETION_TRACKING_NONE),
            'completionview' => 0, 'completionusegrade' => 0, 'completionpassgrade' => 0];
        if ($c === 'view') {
            $f['completionview'] = 1;
        } else if ($c === 'grade' || $c === 'pass') {
            $f['completionusegrade'] = 1;
            $f['completionpassgrade'] = (int) ($c === 'pass');
        }
        return $f;
    }

    /**
     * A date/time (string or timestamp) in the site timezone.
     *
     * @param mixed $v value
     * @return int timestamp
     */
    public static function time($v): int {
        $v = is_int($v) ? gmdate('Y-m-d H:i', $v) : (string) $v;
        return (new \DateTime($v, \core_date::get_server_timezone_object()))->getTimestamp();
    }

    /**
     * `opens:` on a section or activity -> core date restriction ("Available from ...", shown greyed out). `start` /
     * `start 08:00` = the course start date at midnight / that time; anything else is an absolute date/time.
     *
     * @param \stdClass $course course
     * @param mixed $opens value
     * @return array|null availability condition
     */
    public static function opens(\stdClass $course, $opens): ?array {
        if ($opens === null || $opens === '') {
            return null;
        }
        if (preg_match('/^start(?: (\d{1,2}):(\d{2}))?$/', (string) $opens, $m)) {
            $t = (int) $course->startdate + 3600 * (int) ($m[1] ?? 0) + 60 * (int) ($m[2] ?? 0);
        } else {
            $t = self::time($opens);
        }
        return ['type' => 'date', 'd' => '>=', 't' => $t];
    }

    // Activities copied by core backup and restore (any type that is not a content type or built from files).

    /**
     * Whether activities of a type are copied by backup and restore.
     *
     * @param string $modname module name
     * @return bool copyable
     */
    public static function copyable(string $modname): bool {
        return !in_array($modname, self::TYPES, true) && !in_array($modname, self::NOCOPY, true)
            && plugin_supports('mod', $modname, FEATURE_BACKUP_MOODLE2);
    }

    /**
     * Fingerprint of an activity's settings and content (no user data): its instance record, the records of its
     * settings (CHILDREN), its questions, its grade items and its files. Only compared with itself over time.
     *
     * @param \stdClass $cm course module (id, instance, course, modname)
     * @return string sha1
     */
    public static function fingerprint(\stdClass $cm): string {
        global $DB;
        $strip = function (array $rows): array {
            return array_values(array_map(function ($r) {
                $r = (array) $r;
                unset($r['id']);
                return $r;
            }, $rows));
        };
        $parts = [$strip([$DB->get_record($cm->modname, ['id' => $cm->instance])])];
        foreach (self::CHILDREN[$cm->modname] ?? [] as $table => $col) {
            $parts[] = $strip($DB->get_records($table, [$col => $cm->instance], 'id'));
        }
        $ctxid = \context_module::instance($cm->id)->id;
        // Questions of the activity's own bank and those its slots reference (quiz), by version.
        $parts[] = $strip($DB->get_records_sql("SELECT q.id, q.name, q.questiontext, q.timemodified, qv.version
            FROM {question} q JOIN {question_versions} qv ON qv.questionid = q.id
            JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
            JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
            WHERE qc.contextid = ? ORDER BY q.id", [$ctxid]));
        $parts[] = $strip($DB->get_records_sql("SELECT qr.id, qr.questionbankentryid, qr.version, qr.itemid
            FROM {question_references} qr WHERE qr.usingcontextid = ? ORDER BY qr.itemid, qr.id", [$ctxid]));
        $parts[] = $strip($DB->get_records_sql("SELECT gi.id, gi.itemnumber, gi.gradetype, gi.grademax, gi.grademin, gi.gradepass
            FROM {grade_items} gi WHERE gi.courseid = ? AND gi.itemtype = 'mod' AND gi.itemmodule = ? AND gi.iteminstance = ?
            ORDER BY gi.itemnumber", [$cm->course, $cm->modname, $cm->instance]));
        $parts[] = $strip($DB->get_records_sql("SELECT f.id, f.component, f.filearea, f.filepath, f.filename, f.contenthash
            FROM {files} f WHERE f.contextid = ? AND f.filename <> '.' AND f.component <> 'backup'
            ORDER BY f.component, f.filearea, f.filepath, f.filename, f.id", [$ctxid]));
        return sha1(json_encode($parts));
    }

    /**
     * The `copy` value of an activity in the model: for a copy made by a pull that was not edited since, the fingerprint
     * of the blueprint activity it was copied from (so an unchanged pair compares equal); else its own fingerprint.
     *
     * @param \stdClass $cm course module (id, instance, course, modname)
     * @return string hash
     */
    private static function copy_hash(\stdClass $cm): string {
        $own = self::fingerprint($cm);
        $stored = self::copied((int) $cm->id);
        return $stored && ($stored['own'] ?? '') === $own ? (string) $stored['from'] : $own;
    }

    /**
     * Copy state of an activity made by a pull: ['from' => blueprint fingerprint, 'own' => own fingerprint after the
     * copy, 'cmid' => blueprint cmid], null when it is no copy.
     *
     * @param int $cmid course module id
     * @return array|null state
     */
    public static function copied(int $cmid): ?array {
        return json_decode((string) local\state::get('cm', $cmid, 'copy'), true) ?: null;
    }

    /**
     * Copy a blueprint activity into a course section by core backup and restore (MODE_IMPORT: settings and content,
     * no user data), or keep the copy when the blueprint activity is unchanged. A changed one is replaced: the new copy
     * takes the old one's place and idnumber, the old one is deleted with its user data (pulls happen before day 1).
     *
     * @param \stdClass $course target course
     * @param \stdClass $sec target section record
     * @param array $a model activity (type, idnumber, copy, cmid of the blueprint activity)
     * @param callable $say log callback
     * @return int cmid of the copy
     */
    private static function put_copy(\stdClass $course, \stdClass $sec, array $a, callable $say): int {
        global $DB;
        $sql = "SELECT cm.id, cm.instance, cm.course, cm.section, m.name AS modname FROM {course_modules} cm
            JOIN {modules} m ON m.id = cm.module WHERE cm.course = ? AND cm.idnumber = ? AND cm.deletioninprogress = 0";
        $cm = $DB->get_record_sql($sql, [$course->id, $a['idnumber']]);
        if ($cm && $cm->modname !== $a['type']) {
            throw new \moodle_exception('error', 'error', '', null, "{$course->shortname}: {$a['idnumber']} is not a {$a['type']}");
        }
        if ($cm && self::copy_hash($cm) === $a['copy']) {
            return (int) $cm->id;
        }
        $newid = self::restore_copy($course, (int) $a['cmid']);
        $new = $DB->get_record('course_modules', ['id' => $newid], 'id, instance', MUST_EXIST);
        // In the old copy's place, else at the end of the section (apply_positions sets the model's order).
        $cmactions = \core_courseformat\formatactions::cm($course->id);
        $cm ? $cmactions->move_before($newid, (int) $cm->id) : $cmactions->move_end_section($newid, (int) $sec->id);
        if ($cm) {
            $cmactions->delete((int) $cm->id);
            local\state::clear('cm', (int) $cm->id, 'copy');
        }
        // The restore clears an idnumber the course already has (the old copy's); the copy takes the blueprint's.
        $DB->set_field('course_modules', 'idnumber', $a['idnumber'], ['id' => $newid]);
        $DB->set_field('grade_items', 'idnumber', $a['idnumber'], ['courseid' => $course->id, 'itemtype' => 'mod',
            'itemmodule' => $a['type'], 'iteminstance' => $new->instance, 'itemnumber' => 0]);
        \course_modinfo::purge_course_module_cache($course->id, $newid);
        $copy = $DB->get_record_sql("SELECT cm.id, cm.instance, cm.course, m.name AS modname FROM {course_modules} cm
            JOIN {modules} m ON m.id = cm.module WHERE cm.id = ?", [$newid]);
        local\state::set('cm', (int) $newid, 'copy', json_encode(['from' => $a['copy'], 'own' => self::fingerprint($copy),
            'cmid' => (int) $a['cmid']]), 0, (int) $course->id);
        $say($cm ? 'update' : 'create', "{$a['type']} {$a['idnumber']}" . ($cm ? ' replaced by a new copy' : ' copied')
            . " ({$course->shortname})");
        return $newid;
    }

    /**
     * Back up one activity and restore it into a course (as the site administrator: a pull is a system operation).
     *
     * @param \stdClass $course target course
     * @param int $cmid activity to copy
     * @return int cmid of the restored activity
     */
    private static function restore_copy(\stdClass $course, int $cmid): int {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $admin = (int) get_admin()->id;
        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $admin
        );
        $backupid = $bc->get_backupid();
        $basepath = $bc->get_plan()->get_basepath();
        $newid = 0;
        $rc = null;
        try {
            try {
                $bc->execute_plan();
            } finally {
                $bc->destroy();
            }
            $rc = new \restore_controller(
                $backupid,
                $course->id,
                \backup::INTERACTIVE_NO,
                \backup::MODE_IMPORT,
                $admin,
                \backup::TARGET_EXISTING_ADDING
            );
            if ($rc->execute_precheck()) {
                $rc->execute_plan();
                $oldctx = \context_module::instance($cmid)->id;
                foreach ($rc->get_plan()->get_tasks() as $task) {
                    if ($task instanceof \restore_activity_task && (int) $task->get_old_contextid() === (int) $oldctx) {
                        $newid = (int) $task->get_moduleid();
                    }
                }
            }
        } finally {
            $rc?->destroy();
            if (empty($CFG->keeptempdirectoriesonbackup)) {
                fulldelete($basepath);
            }
        }
        $newid || throw new \moodle_exception('error', 'error', '', null, "{$course->shortname}: copy of activity $cmid failed");
        return $newid;
    }

    // Completion and restrictions of a plain blueprint (no file side), carried to its runs.

    /**
     * Code-only meta of a blueprint edited in Moodle only, read from Moodle: `moodle` per section (availability) and
     * per activity (completion fields, availability), only where set; `plain` marks it (runs get these settings with
     * their references remapped, see upstream::carry()).
     *
     * @param \stdClass $course blueprint course
     * @param array $sections key => model section (activities with cmid)
     * @param array $sectionids key => section id
     * @return array meta
     */
    public static function moodle_meta(\stdClass $course, array $sections, array $sectionids): array {
        global $DB;
        $meta = ['plain' => true, 'sections' => [], 'activities' => []];
        foreach ($sections as $key => $s) {
            $av = $DB->get_field('course_sections', 'availability', ['id' => $sectionids[$key]]);
            if ((string) $av !== '') {
                $meta['sections'][$key]['moodle'] = ['availability' => (string) $av];
            }
            foreach ($s['activities'] as $a) {
                $cm = $DB->get_record('course_modules', ['id' => $a['cmid']], implode(',', self::COMPLETION) . ', availability');
                // Completiongradeitemnumber 0 = the activity's grade (null = none); for the others 0 = not set.
                $m = array_filter((array) $cm, fn($v, $k) => $v !== null && $v !== ''
                    && ($k === 'completiongradeitemnumber' || (string) $v !== '0'), ARRAY_FILTER_USE_BOTH);
                if ($m) {
                    $meta['activities'][$a['idnumber']]['moodle'] = array_map(fn($v) => (string) $v, $m);
                }
            }
        }
        return $meta;
    }

    /**
     * An availability tree (JSON) with its references remapped by $resolve (condition => new condition, null when it
     * cannot be resolved). Unresolved conditions are left out and listed in $lost; null when nothing is left.
     *
     * @param string|null $json availability
     * @param callable $resolve condition resolver
     * @param array $lost unresolved conditions (appended)
     * @return string|null availability
     */
    public static function remap_availability(?string $json, callable $resolve, array &$lost): ?string {
        $tree = $json ? json_decode($json, true) : null;
        if (!$tree || empty($tree['c'])) {
            return null;
        }
        $tree = self::remap_tree($tree, $resolve, $lost);
        return $tree['c'] ? json_encode($tree) : null;
    }

    /**
     * One level of an availability tree (see remap_availability()).
     *
     * @param array $tree tree with c (and showc at the root)
     * @param callable $resolve condition resolver
     * @param array $lost unresolved conditions
     * @return array tree
     */
    private static function remap_tree(array $tree, callable $resolve, array &$lost): array {
        $c = [];
        $showc = [];
        foreach ($tree['c'] as $i => $cond) {
            if (isset($cond['c'])) {
                $new = self::remap_tree($cond, $resolve, $lost);
                $new = $new['c'] ? $new : null;
            } else if (($new = $resolve($cond)) === null) {
                $lost[] = $cond;
            }
            if ($new !== null) {
                $c[] = $new;
                if (isset($tree['showc'])) {
                    $showc[] = $tree['showc'][$i] ?? true;
                }
            }
        }
        $tree['c'] = $c;
        if (isset($tree['showc'])) {
            $tree['showc'] = $showc;
        }
        return $tree;
    }

    // Read, state, write.

    /**
     * Moodle's model of a course: sections 1..n (key from $layout sectionid => key; unmapped ones under 'new:<id>'),
     * order, and the section ids per key. Only the TYPES and the providers' built types count; other activities are
     * left alone, except with $copies (blueprints and runs): then every other activity with an idnumber that core backup
     * can copy is in the model as a copy (type, idnumber, name, `copy` = fingerprint of its settings and content). A
     * built type without a build source (made in Moodle, not from files) is a copy too.
     *
     * @param \stdClass $course course
     * @param array $layout sectionid => key
     * @param bool $copies include the activities copied by backup and restore
     * @param array $claimed cmid => idnumber for activities without one (read as if claimed, nothing written)
     * @return array model
     */
    public static function course_model(\stdClass $course, array $layout, bool $copies = false, array $claimed = []): array {
        global $DB;
        $fields = self::fields();
        $built = self::built_types();
        $m = ['sections' => [], 'order' => [], 'sectionids' => []];
        $cms = $DB->get_records_sql("SELECT cm.id, cm.instance, cm.idnumber, cm.course, m.name AS modname FROM {course_modules} cm
            JOIN {modules} m ON m.id = cm.module WHERE cm.course = ? AND cm.deletioninprogress = 0", [$course->id]);
        foreach ($claimed as $cmid => $idn) {
            if (isset($cms[$cmid]) && (string) $cms[$cmid]->idnumber === '') {
                $cms[$cmid]->idnumber = $idn;
            }
        }
        $fs = get_file_storage();
        foreach ($DB->get_records('course_sections', ['course' => $course->id], 'section') as $sec) {
            if ((int) $sec->section === 0 || $sec->component) {
                continue;
            }
            $key = $layout[$sec->id] ?? "new:{$sec->id}";
            $acts = [];
            foreach (array_filter(explode(',', (string) $sec->sequence)) as $cmid) {
                $cm = $cms[$cmid] ?? null;
                if ($cm && in_array($cm->modname, $built, true)) {
                    $state = self::builder($cm->modname)->built_state((int) $cm->id);
                    if (!$copies || !empty($state['src'])) {
                        $acts[] = ['type' => $cm->modname, 'idnumber' => (string) $cm->idnumber] + $state
                            + ['cmid' => (int) $cm->id];
                        continue;
                    }
                }
                if ($copies && $cm && (string) $cm->idnumber !== '' && self::copyable($cm->modname)) {
                    $acts[] = ['type' => $cm->modname, 'idnumber' => (string) $cm->idnumber,
                        'name' => (string) $DB->get_field($cm->modname, 'name', ['id' => $cm->instance]),
                        'copy' => self::copy_hash($cm), 'cmid' => (int) $cm->id];
                    continue;
                }
                if (!$cm || !in_array($cm->modname, self::TYPES, true)) {
                    continue;
                }
                $r = $DB->get_record($cm->modname, ['id' => $cm->instance]);
                $act = ['type' => $cm->modname, 'idnumber' => (string) $cm->idnumber];
                if ($cm->modname !== 'label') {
                    $act['name'] = (string) $r->name;
                    $act['intro'] = trim((string) $r->intro);
                }
                if ($cm->modname === 'lti') {
                    $act['toolurl'] = (string) $r->toolurl;
                } else if ($cm->modname === 'book') {
                    $act['chapters'] = [];
                    $ctxid = \context_module::instance($cm->id)->id;
                    $extra = [];
                    foreach (self::field_owners() as $f => $owner) {
                        $extra[$f] = $owner->get_book($f, (int) $r->id);
                    }
                    foreach ($DB->get_records('book_chapters', ['bookid' => $r->id], 'pagenum') as $ch) {
                        $c = ['title' => (string) $ch->title, 'content' => trim((string) $ch->content), 'files' => [],
                            'filesrc' => []];
                        if ($ch->subchapter) {
                            $c['sub'] = true;
                        }
                        foreach ($extra as $f => $byid) {
                            if (trim((string) ($byid[$ch->id] ?? '')) !== '') {
                                $c[$f] = trim($byid[$ch->id]);
                            }
                        }
                        foreach ($fs->get_area_files($ctxid, 'mod_book', 'chapter', $ch->id, 'filename', false) as $f) {
                            $c['files'][$f->get_filename()] = $f->get_contenthash();
                            $c['filesrc'][$f->get_filename()] = $f;
                        }
                        ksort($c['files']);
                        $act['chapters'][] = $c;
                    }
                    foreach ($extra as $f => $byid) {
                        if (trim((string) ($byid[0] ?? '')) !== '') {
                            $act[$f] = trim($byid[0]);
                        }
                    }
                } else {
                    $act['content'] = trim((string) ($cm->modname === 'page' ? $r->content : $r->intro));
                    foreach ($cm->modname === 'page' ? self::field_owners() : [] as $f => $owner) {
                        if (($n = trim((string) ($owner->get_page($f, (int) $r->id) ?? ''))) !== '') {
                            $act[$f] = $n;
                        }
                    }
                }
                if ($cm->modname === 'page') {
                    $act['files'] = [];
                    $act['filesrc'] = [];
                    foreach (
                        $fs->get_area_files(
                            \context_module::instance($cm->id)->id,
                            'mod_page',
                            'content',
                            0,
                            'filename',
                            false
                        ) as $f
                    ) {
                        $act['files'][$f->get_filename()] = $f->get_contenthash();
                        $act['filesrc'][$f->get_filename()] = $f;
                    }
                    ksort($act['files']);
                }
                $act['cmid'] = (int) $cm->id;
                $acts[] = $act;
            }
            $m['sections'][$key] = ['title' => (string) $sec->name, 'summary' => trim((string) $sec->summary),
                'activities' => $acts];
            $m['order'][] = $key;
            $m['sectionids'][$key] = (int) $sec->id;
        }
        return $m;
    }

    /**
     * Hash of a section's content (what both sides can change).
     *
     * @param array|null $section model section
     * @return string sha1 or 'absent'
     */
    public static function hash(?array $section): string {
        if ($section === null) {
            return 'absent';
        }
        $s = $section;
        foreach ($s['activities'] as &$a) {
            unset($a['filesrc'], $a['cmid'], $a['src']);
            foreach ($a['chapters'] ?? [] as $i => $c) {
                unset($a['chapters'][$i]['filesrc']);
            }
        }
        return sha1(json_encode($s));
    }

    /**
     * Run $fn while holding the course's sync lock: push, pull, record and run pull of one course never
     * run at the same time (web page, CLI, cron). Throws when another one holds it longer than $timeout seconds.
     *
     * @param int $courseid course id
     * @param callable $fn work
     * @param int $timeout seconds to wait for the lock
     * @return mixed what $fn returns
     */
    public static function with_course_lock(int $courseid, callable $fn, int $timeout = 60): mixed {
        $factory = \core\lock\lock_config::get_lock_factory('local_blueprint');
        if (!$lock = $factory->get_lock("course_$courseid", $timeout)) {
            throw new \moodle_exception('courselocked', 'local_blueprint', '', $courseid);
        }
        try {
            return $fn();
        } finally {
            $lock->release();
        }
    }

    /**
     * Sync state of a course: layout (sectionid => key), base hashes, order, meta, references.
     *
     * @param int $courseid course id
     * @return array state
     */
    public static function state(int $courseid): array {
        return (json_decode((string) local\state::get('course', $courseid, 'content'), true) ?: [])
            + ['layout' => [], 'base' => [], 'order' => null, 'meta' => ['sections' => [], 'activities' => []]];
    }

    /**
     * Store the sync state (only when it changed); the providers learn the course's meta and layout.
     *
     * @param int $courseid course id
     * @param array $state state
     */
    public static function save_state(int $courseid, array $state): void {
        $json = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        local\state::set('course', $courseid, 'content', $json);
        self::meta_saved($courseid, $state['meta'] ?? [], $state['layout'] ?? []);
    }

    /**
     * First sync of a course built before section keys existed (run courses): its sections take the keys of the
     * sections with the same title ($titles key => title); the others stay unmapped.
     *
     * @param \stdClass $course
     * @param array $state
     * @param array $titles
     */
    public static function adopt(\stdClass $course, array &$state, array $titles): void {
        global $DB;
        if ($state['layout']) {
            return;
        }
        foreach ($DB->get_records('course_sections', ['course' => $course->id], 'section') as $sec) {
            $key = array_search((string) $sec->name, $titles, true);
            if ((int) $sec->section > 0 && !$sec->component && $key !== false && !in_array($key, $state['layout'], true)) {
                $state['layout'][$sec->id] = $key;
            }
        }
    }

    /**
     * Section keys without the unmapped ones.
     *
     * @param array $order keys
     * @return array keys
     */
    public static function mapped(array $order): array {
        return array_values(array_filter($order, fn($k) => !str_starts_with($k, 'new:')));
    }

    /**
     * Write $sections (key => model) into $course in $order. Only keys in $only get their content written; every key
     * gets its position. $meta: code-only fields (opens per section key) for run courses, [] for templates/modules.
     * $removal: 'delete' (templates, modules) or 'hide' (run courses) for activities of a written section that the
     * model no longer has. Returns idnumber => [cmid, adef, sectionnum] of every activity of the model.
     *
     * @param \stdClass $course
     * @param array $sections
     * @param array $order
     * @param array $meta
     * @param array $only
     * @param array $layout
     * @param callable $say
     * @param string $removal
     * @param array $hideonly
     * @return array
     */
    public static function apply(
        \stdClass $course,
        array $sections,
        array $order,
        array $meta,
        array $only,
        array &$layout,
        callable $say,
        string $removal,
        array $hideonly = []
    ): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/label/lib.php');
        $wantids = [];
        foreach ($sections as $s) {
            foreach ($s['activities'] as $a) {
                $wantids[$a['idnumber']] = true;
            }
        }
        $managed = [];
        foreach ($order as $pos0 => $key) {
            $pos = $pos0 + 1;
            $written = in_array($key, $only, true);
            $sec = self::place_section($course, $key, $pos, $sections[$key], $meta, $written, $layout, $say);
            foreach ($sections[$key]['activities'] as $a) {
                $adef = ($meta['activities'][$a['idnumber']] ?? []) + ['type' => $a['type'], 'idnumber' => $a['idnumber'],
                    'name' => $a['name'] ?? $a['src']['adef']['name'] ?? 'Text'];
                $cmid = $written ? self::put_activity($course, $sec, $a, $adef, $say)
                    : (int) $DB->get_field('course_modules', 'id', ['course' => $course->id, 'idnumber' => $a['idnumber'],
                        'deletioninprogress' => 0]);
                if ($cmid) {
                    $managed[$a['idnumber']] = [$cmid, $adef, $pos];
                }
            }
            if ($written) {
                self::remove_dropped($course, (int) $sec->id, $wantids, $removal, $hideonly, $say);
            }
        }
        self::apply_visibility($course, $managed, $say);
        self::apply_positions($course, $sections, $order, $only, $managed, $say);
        rebuild_course_cache($course->id, true);
        \core\di::get(\core\hook\manager::class)->dispatch(new hook\after_apply($course, $managed, $say));
        return $managed;
    }

    /**
     * Section of a model key at its position: created when missing, moved when elsewhere, name/summary/lock time
     * written when the key is written in this apply.
     *
     * @param \stdClass $course course
     * @param string $key section key
     * @param int $pos section number it belongs at
     * @param array $s model section
     * @param array $meta code-only fields
     * @param bool $written whether the section's content is written
     * @param array $layout sectionid => key (updated)
     * @param callable $say log callback
     * @return \stdClass section record
     */
    private static function place_section(
        \stdClass $course,
        string $key,
        int $pos,
        array $s,
        array $meta,
        bool $written,
        array &$layout,
        callable $say
    ): \stdClass {
        global $DB;
        $sid = array_search($key, $layout, true);
        $sec = $sid ? $DB->get_record('course_sections', ['id' => $sid]) : null;
        if (!$sec) {
            $sec = course_create_section($course, 0);
            $layout[$sec->id] = $key;
            $say('create', "section {$s['title']} ({$course->shortname})");
        }
        if ((int) $sec->section !== $pos) {
            move_section_to($course, (int) $sec->section, $pos, true);
            $sec = $DB->get_record('course_sections', ['id' => $sec->id]);
            $say('update', "section {$s['title']} moved to $pos ({$course->shortname})");
        }
        $opens = self::opens($course, $meta['sections'][$key]['opens'] ?? null);
        // A plain blueprint's restrictions come with their references remapped after the apply (upstream::carry()).
        $availability = !empty($meta['plain']) ? $sec->availability
            : ($opens ? json_encode(['op' => '&', 'c' => [$opens], 'showc' => [true]]) : null);
        if (
            $written && ($sec->name !== $s['title'] || trim((string) $sec->summary) !== $s['summary']
                || (int) $sec->summaryformat !== FORMAT_HTML || $sec->availability !== $availability)
        ) {
            course_update_section($course->id, $sec, ['name' => $s['title'], 'summary' => $s['summary'],
                'summaryformat' => FORMAT_HTML, 'availability' => $availability]);
            $say('update', "section $pos {$s['title']} ({$course->shortname})");
        }
        return $sec;
    }

    /**
     * Activities of a written section that the model no longer has (moved elsewhere in the model = kept): deleted
     * ($removal 'delete') or hidden ('hide', only those in $hideonly).
     *
     * @param \stdClass $course course
     * @param int $sectionid section id
     * @param array $wantids idnumber => true of every activity of the model
     * @param string $removal 'delete' or 'hide'
     * @param array $hideonly idnumbers that may be hidden
     * @param callable $say log callback
     */
    private static function remove_dropped(
        \stdClass $course,
        int $sectionid,
        array $wantids,
        string $removal,
        array $hideonly,
        callable $say
    ): void {
        global $DB;
        $sec = $DB->get_record('course_sections', ['id' => $sectionid]);
        foreach (array_filter(explode(',', (string) $sec->sequence)) as $cmid) {
            $cm = $DB->get_record_sql("SELECT cm.id, cm.idnumber, cm.visible, m.name FROM {course_modules} cm JOIN {modules} m
                ON m.id = cm.module WHERE cm.id = ? AND cm.deletioninprogress = 0", [$cmid]);
            if (
                !$cm || (!in_array($cm->name, array_merge(self::TYPES, self::built_types()), true)
                    && !self::copied((int) $cm->id)) || isset($wantids[$cm->idnumber])
                    || ($removal === 'hide' && !in_array($cm->idnumber, $hideonly, true))
            ) {
                continue;
            }
            if ($removal === 'delete') {
                course_delete_module($cm->id);
                local\state::clear('cm', (int) $cm->id, 'copy');
                $say('delete', "{$cm->name} {$cm->idnumber} ({$course->shortname})");
            } else if ($cm->visible) {
                set_coursemodule_visible($cm->id, 0);
                $say('update', "{$cm->name} {$cm->idnumber} hidden: no longer in the template ({$course->shortname})");
            }
        }
    }

    /**
     * Visibility of the managed activities: `visible: trainers` (code only) hides from participants (trainers and
     * coordinators see hidden activities); `visible: stealth` (e.g. the LTI activity of a lab step) is available by link,
     * not listed (the step's Start lab opens it).
     *
     * @param \stdClass $course course
     * @param array $managed idnumber => [cmid, adef, sectionnum]
     * @param callable $say log callback
     */
    private static function apply_visibility(\stdClass $course, array $managed, callable $say): void {
        global $DB;
        foreach ($managed as $idn => [$cmid, $adef]) {
            $want = (int) (($adef['visible'] ?? '') !== 'trainers');
            $oncp = (int) ($want && ($adef['visible'] ?? '') !== 'stealth');
            $have = $DB->get_record('course_modules', ['id' => $cmid], 'visible, visibleoncoursepage');
            if ((int) $have->visible !== $want || (int) $have->visibleoncoursepage !== $oncp) {
                set_coursemodule_visible($cmid, $want, $oncp);
                $say(
                    'update',
                    "{$adef['type']} $idn " . ($want ? ($oncp ? 'visible' : 'stealth')
                    : 'trainers only') . " ({$course->shortname})"
                );
            }
        }
    }

    /**
     * Activities that moved to another section of the model go there; inside each written section the model's order
     * (other activities keep their slots).
     *
     * @param \stdClass $course course
     * @param array $sections key => model section
     * @param array $order section keys in order
     * @param array $only keys written in this apply
     * @param array $managed idnumber => [cmid, adef, sectionnum]
     * @param callable $say log callback
     */
    private static function apply_positions(
        \stdClass $course,
        array $sections,
        array $order,
        array $only,
        array $managed,
        callable $say
    ): void {
        global $DB;
        foreach ($managed as $idn => [$cmid, $adef, $pos]) {
            $cm = $DB->get_record('course_modules', ['id' => $cmid]);
            $target = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $pos]);
            if ((int) $cm->section !== (int) $target->id) {
                moveto_module($cm, $target);
                $say('update', "{$adef['type']} $idn moved to section $pos ({$course->shortname})");
            }
        }
        foreach ($order as $pos0 => $key) {
            if (!in_array($key, $only, true)) {
                continue;
            }
            $sec = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $pos0 + 1]);
            $seq = (string) $sec->sequence === '' ? [] : explode(',', (string) $sec->sequence);
            $mine = array_values(array_filter(array_map(
                fn($a) => isset($managed[$a['idnumber']]) ? (string) $managed[$a['idnumber']][0] : null,
                $sections[$key]['activities']
            )));
            $slots = array_keys(array_filter($seq, fn($id) => in_array($id, $mine, true)));
            $new = $seq;
            foreach ($slots as $i => $slot) {
                $new[$slot] = $mine[$i];
            }
            if ($new !== $seq) {
                $DB->set_field('course_sections', 'sequence', implode(',', $new), ['id' => $sec->id]);
                $say('update', "section {$sec->section} activity order ({$course->shortname})");
            }
        }
    }

    /**
     * Create or update one activity in place (matched by idnumber in the course); built types go to their provider.
     *
     * @param \stdClass $course course
     * @param \stdClass $sec section record
     * @param array $a model activity
     * @param array $adef code-only fields + type, idnumber, name
     * @param callable $say log callback
     * @return int cmid
     */
    private static function put_activity(\stdClass $course, \stdClass $sec, array $a, array $adef, callable $say): int {
        global $DB;
        $type = $a['type'];
        if (isset($a['copy'])) {
            return self::put_copy($course, $sec, $a, $say);
        }
        if (in_array($type, self::built_types(), true)) {
            // Built from its files by its provider (unchanged fingerprint = nothing happens).
            if (($a['src']['adef']['type'] ?? null) !== $type || !is_string($a['src']['dir'] ?? null)) {
                throw new \moodle_exception(
                    'error',
                    'error',
                    '',
                    null,
                    "{$course->shortname}: {$a['idnumber']} has no build source of type $type"
                );
            }
            return self::builder($type)->build(
                $course,
                (int) $sec->section,
                $a['src']['adef'],
                $a['src']['dir'],
                fn($what, $msg) => $what === 'ok' ? null : $say($what, "$msg ({$course->shortname})")
            );
        }
        $cm = $DB->get_record('course_modules', ['course' => $course->id, 'idnumber' => $a['idnumber'], 'deletioninprogress' => 0]);
        $fields = match ($type) {
            'page' => ['name' => $a['name'], 'intro' => $a['intro'], 'introformat' => FORMAT_HTML, 'content' => $a['content'],
                'contentformat' => FORMAT_HTML],
            'lti' => ['name' => $a['name'], 'intro' => $a['intro'], 'introformat' => FORMAT_HTML, 'toolurl' => $a['toolurl']],
            'label' => ['intro' => $a['content'], 'introformat' => FORMAT_HTML],
            'book' => ['name' => $a['name'], 'intro' => $a['intro'], 'introformat' => FORMAT_HTML],
        };
        if ($type === 'lti') {
            $fields['typeid'] = empty($adef['tooltype']) ? 0
                : (int) $DB->get_field('lti_types', 'id', ['name' => $adef['tooltype'], 'course' => SITEID]);
            $fields['launchcontainer'] = $fields['typeid'] ? 1 : 4;
        }
        if ($cm && $DB->get_field('modules', 'name', ['id' => $cm->module]) !== $type) {
            throw new \moodle_exception('error', 'error', '', null, "{$course->shortname}: {$a['idnumber']} is not a $type");
        }
        $cur = $cm ? $DB->get_record($type, ['id' => $cm->instance], '*', MUST_EXIST) : null;
        if ($cm) {
            $diff = array_filter(array_keys($fields), fn($f) => trim((string) $cur->$f) !== trim((string) $fields[$f]));
            if ($diff) {
                $rec = (object) (['id' => $cur->id, 'timemodified' => time()] + $fields);
                if ($type === 'label') {
                    $rec->name = get_label_name((object) ['name' => '', 'intro' => $fields['intro'], 'introformat' => FORMAT_HTML,
                        'coursemodule' => $cm->id]);
                }
                if ($type === 'page') {
                    $rec->revision = (int) $cur->revision + 1;
                }
                $DB->update_record($type, $rec);
                \course_modinfo::purge_course_module_cache($course->id, $cm->id);
                $say('update', "$type {$a['idnumber']} (" . implode(',', $diff) . ") ({$course->shortname})");
            }
            $cmid = (int) $cm->id;
        } else {
            $info = (object) ([
                'modulename' => $type, 'module' => $DB->get_field('modules', 'id', ['name' => $type]), 'course' => $course->id,
                'section' => (int) $sec->section, 'visible' => 1, 'cmidnumber' => $a['idnumber'], 'name' => $a['name'] ?? '',
                'introeditor' => ['text' => $type === 'label' ? $a['content'] : $a['intro'], 'format' => FORMAT_HTML,
                    'itemid' => 0],
                'showdescription' => 0,
            ] + self::completion($adef));
            if ($type === 'page') {
                $info->page = ['text' => $a['content'], 'format' => FORMAT_HTML, 'itemid' => 0];
                $info->content = $a['content'];
                $info->contentformat = FORMAT_HTML;
                $info->display = 5;
                $info->printintro = 0;
                $info->printlastmodified = 0;
                $info->printheading = 1;
            } else if ($type === 'book') {
                $info->numbering = 1;  // Numbers.
                $info->navstyle = 2;   // Text links "previous/next" with chapter titles.
                $info->customtitles = 0;
            } else if ($type === 'lti') {
                $info->toolurl = $a['toolurl'];
                $info->typeid = $fields['typeid'];
                $info->launchcontainer = $fields['launchcontainer'];
                $info->instructorchoicesendname = 1;
                $info->instructorchoicesendemailaddr = 1;
                $info->instructorchoiceacceptgrades = 0;
            }
            $cmid = (int) add_moduleinfo($info, $course)->coursemodule;
            $say('create', "$type {$a['idnumber']} ({$course->shortname})");
        }
        if ($type === 'page') {
            if (
                self::put_files(
                    \context_module::instance($cmid)->id,
                    'mod_page',
                    'content',
                    0,
                    self::local_files($a['filesrc'] ?? [])
                )
            ) {
                $say('update', "page {$a['idnumber']} files ({$course->shortname})");
            }
            $pageid = (int) $DB->get_field('course_modules', 'instance', ['id' => $cmid]);
            foreach (self::field_owners() as $f => $owner) {
                if ($owner->put_page($f, $pageid, $a[$f] ?? '')) {
                    \course_modinfo::purge_course_module_cache($course->id, $cmid);
                    $say('update', "page {$a['idnumber']} $f ({$course->shortname})");
                }
            }
        }
        // Completion is code only (runs): existing activities follow a changed rule too.
        if ($cm && isset($adef['completion'])) {
            $want = self::completion($adef);
            // Completionusegrade is an add_moduleinfo field; the column is completiongradeitemnumber (0 = use grade).
            $want['completiongradeitemnumber'] = $want['completionusegrade'] ? 0 : null;
            unset($want['completionusegrade']);
            $have = $DB->get_record('course_modules', ['id' => $cmid], implode(',', array_keys($want)));
            if (
                array_filter(
                    array_keys($want),
                    fn($f) => $have->$f !== null ? (int) $have->$f !== $want[$f] : $want[$f] !== null
                )
            ) {
                $DB->update_record('course_modules', (object) (['id' => $cmid] + $want));
                \course_modinfo::purge_course_module_cache($course->id, $cmid);
                $say('update', "$type {$a['idnumber']} completion ({$course->shortname})");
            }
        }
        if ($type === 'book') {
            self::put_chapters($course, $cmid, $a, $say);
        }
        return $cmid;
    }

    /**
     * name => local path of model files (repo paths or stored files of another course).
     *
     * @param array $filesrc
     * @return array
     */
    private static function local_files(array $filesrc): array {
        $files = [];
        foreach ($filesrc as $name => $src) {
            $files[$name] = is_string($src) ? $src : $src->copy_content_to_temp();
        }
        return $files;
    }

    /**
     * Book chapters in model order, updated in place by position (chapter ids and links stay), surplus ones deleted.
     *
     * @param \stdClass $course
     * @param int $cmid
     * @param array $a
     * @param callable $say
     */
    private static function put_chapters(\stdClass $course, int $cmid, array $a, callable $say): void {
        global $DB;
        $bookid = (int) $DB->get_field('course_modules', 'instance', ['id' => $cmid]);
        $ctxid = \context_module::instance($cmid)->id;
        $have = array_values($DB->get_records('book_chapters', ['bookid' => $bookid], 'pagenum, id'));
        $changed = false;
        $extra = [];
        foreach (self::fields() as $f) {
            $extra[$f] = [0 => $a[$f] ?? ''];
        }
        foreach ($a['chapters'] as $i => $c) {
            $want = ['pagenum' => $i + 1, 'subchapter' => (int) !empty($c['sub']), 'title' => $c['title'],
                'content' => $c['content'],
                'contentformat' => FORMAT_HTML, 'hidden' => 0];
            $cur = $have[$i] ?? null;
            if (!$cur) {
                $id = $DB->insert_record('book_chapters', (object) ($want + ['bookid' => $bookid, 'timecreated' => time(),
                    'timemodified' => time(), 'importsrc' => '']));
                $changed = true;
            } else {
                $id = (int) $cur->id;
                if (array_filter(array_keys($want), fn($f) => trim((string) $cur->$f) !== trim((string) $want[$f]))) {
                    $DB->update_record('book_chapters', (object) (['id' => $id, 'timemodified' => time()] + $want));
                    $changed = true;
                }
            }
            $changed = self::put_files($ctxid, 'mod_book', 'chapter', $id, self::local_files($c['filesrc'] ?? [])) || $changed;
            foreach ($extra as $f => $byid) {
                $extra[$f][$id] = $c[$f] ?? '';
            }
        }
        foreach (self::field_owners() as $f => $owner) {
            $changed = $owner->put_book($f, $bookid, $extra[$f]) || $changed;
        }
        $fs = get_file_storage();
        foreach (array_slice($have, count($a['chapters'])) as $old) {
            $fs->delete_area_files($ctxid, 'mod_book', 'chapter', $old->id);
            $DB->delete_records('book_chapters', ['id' => $old->id]);
            $changed = true;
        }
        if ($changed) {
            $DB->set_field('book', 'revision', (int) $DB->get_field('book', 'revision', ['id' => $bookid]) + 1, ['id' => $bookid]);
            \course_modinfo::purge_course_module_cache($course->id, $cmid);
            $say('update', "book {$a['idnumber']} chapters ({$course->shortname})");
        }
    }

    /**
     * Delete a managed section of the course and drop it from the layout.
     *
     * @param \stdClass $course
     * @param string $key
     * @param array $layout
     * @param callable $say
     */
    public static function delete_section(\stdClass $course, string $key, array &$layout, callable $say): void {
        global $DB;
        $sid = array_search($key, $layout, true);
        if ($sid && ($sec = $DB->get_record('course_sections', ['id' => $sid]))) {
            course_delete_section($course, $sec, true);
            $say('delete', "section {$sec->name} ({$course->shortname})");
        }
        if ($sid !== false) {
            unset($layout[$sid]);
        }
    }
}
