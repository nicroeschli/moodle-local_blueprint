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
 * Templates, shared modules and runs (course upstream): a run course is linked to a template course and pulls it by hand
 * (with a diff, until its first day; then locked), a template includes module courses by reference ({module: <name>},
 * the template holds a copy that follows the module). Reading and writing the courses is the course model (model);
 * other plugins may keep the templates and modules as files too (e.g. local_coursecode).
 *
 * State per run course (local\state, table local_blueprint_course): run (template idnumber and id, hash, layout, meta,
 * activities of the last pull; userid = who pulled), runlock ('locked' or 'unlocked' override; else locked from the
 * course start on), link (blueprint course id of a run linked on the Course blueprints page; runs pulled by other
 * plugins are linked by their run state). Per copied activity (local_blueprint_cm): copy.
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upstream {
    /** Category of the template courses. */
    const TEMPLATES = 'Templates';
    /** Category of the module courses. */
    const MODULES = 'Modules';
    /** Folder of the module units in the repo. */
    const MODULEDIR = '_modules';

    /**
     * Course idnumber of a module (setting moduleprefix + name).
     *
     * @param string $name module name
     * @return string idnumber
     */
    public static function module_idnumber(string $name): string {
        return (string) (get_config('local_blueprint', 'moduleprefix') ?: 'module-') . $name;
    }

    /**
     * Module name of a module course idnumber ('' when it is not one).
     *
     * @param string $idnumber course idnumber
     * @return string name
     */
    public static function module_name(string $idnumber): string {
        $prefix = self::module_idnumber('');
        return str_starts_with($idnumber, $prefix) ? substr($idnumber, strlen($prefix)) : '';
    }

    /**
     * Template course idnumber of a base idnumber and version.
     *
     * @param string $base base idnumber
     * @param string $version version
     * @return string idnumber
     */
    public static function template_idnumber(string $base, string $version): string {
        return "$base-template-$version";
    }

    /**
     * Whether a version (taken from a course idnumber, i.e. Moodle data) is safe as one folder name: no separators, no
     * leading dot, so no '..'.
     *
     * @param string $version version
     * @return bool safe
     */
    public static function version_ok(string $version): bool {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\z/', $version) && !str_contains($version, '..');
    }

    /**
     * $parent/$segment for a segment from Moodle data, or null: the segment must pass version_ok() and, when the path
     * exists, resolve (symlinks included) inside $parent.
     *
     * @param string $parent existing folder
     * @param string $segment one folder name
     * @return string|null path
     */
    public static function subpath(string $parent, string $segment): ?string {
        $root = realpath($parent);
        if ($root === false || !self::version_ok($segment)) {
            return null;
        }
        $path = "$parent/$segment";
        if (!is_link($path) && !file_exists($path)) {
            return $path;
        }
        $real = realpath($path);  // False for a dangling symlink: refused, it could point anywhere later.
        return $real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) ? $path : null;
    }

    // Modules.

    /**
     * Section + code-only fields of a module from its Moodle course (null when not built).
     *
     * @param string $name
     * @return array|null
     */
    public static function module_ref(string $name): ?array {
        global $DB;
        $id = $DB->get_field('course', 'id', ['idnumber' => self::module_idnumber($name)]);
        $section = $id ? self::module_section($name) : null;
        return $section ? ['section' => $section, 'meta' => model::state((int) $id)['meta']] : null;
    }

    /**
     * Module course's section (Moodle model) by module name, null when the module has no course.
     *
     * @param string $name
     * @return array|null
     */
    public static function module_section(string $name): ?array {
        global $DB;
        $course = $DB->get_record('course', ['idnumber' => self::module_idnumber($name)]);
        if (!$course) {
            return null;
        }
        $m = model::course_model($course, model::state($course->id)['layout']);
        return $m['sections']["module:$name"] ?? null;
    }

    // Runs.

    /**
     * Template course of a product version (null when not built).
     *
     * @param string $baseidnumber
     * @param string $version
     * @return \stdClass|null
     */
    public static function template_course(string $baseidnumber, string $version): ?\stdClass {
        global $DB;
        return $DB->get_record('course', ['idnumber' => self::template_idnumber($baseidnumber, $version)]) ?: null;
    }

    /**
     * The template as runs see it: sections (module copies included, other activities as copies), order, meta, hash.
     * A blueprint edited in Moodle only (no file side) gives its completion and restrictions as meta (model::moodle_meta()).
     *
     * Read-only unless $claim: GET pages see unkeyed sections under the keys claim() would give them; only a
     * pull, under the blueprint's lock, writes keys and idnumbers.
     *
     * @param \stdClass $tpl
     * @param bool $fresh
     * @param bool $claim claim() first (caller holds the blueprint's course lock)
     * @return array
     */
    public static function template_model(\stdClass $tpl, bool $fresh = false, bool $claim = false): array {
        static $cache = [];
        if (isset($cache[$tpl->id]) && !$fresh && !$claim) {
            return $cache[$tpl->id];
        }
        if ($claim) {
            self::claim($tpl);
        }
        $state = model::state($tpl->id);
        $state['layout'] = self::claimed_layout($tpl, $state);
        $m = model::course_model($tpl, $state['layout'], true, self::claimable_cms($tpl, $state));
        $order = model::mapped($m['order']);
        $sections = array_intersect_key($m['sections'], array_flip($order));
        $meta = empty($state['base']) ? model::moodle_meta($tpl, $sections, $m['sectionids']) : $state['meta'];
        $hash = sha1(json_encode([$order, array_map([model::class, 'hash'], $sections), $meta]));
        return $cache[$tpl->id] = ['sections' => $sections, 'order' => $order, 'meta' => $meta, 'hash' => $hash,
            'modules' => $state['modules'] ?? []];
    }

    /**
     * Run lock: pulls only before the first day. 'locked' (coordinator, earlier) or 'unlocked' (site admin
     * override) in runlock_<courseid>; otherwise locked from the course start (first run day 00:00) on.
     *
     * @param \stdClass $course
     * @return string
     */
    public static function lock_state(\stdClass $course): string {
        return (string) local\state::get('course', (int) $course->id, 'runlock');
    }

    /**
     * Whether pulls into the run are blocked: locked by hand, or from the course start on unless unlocked.
     *
     * @param \stdClass $course
     * @return bool
     */
    public static function locked(\stdClass $course): bool {
        $s = self::lock_state($course);
        return $s === 'locked' || ($s !== 'unlocked' && $course->startdate && time() >= (int) $course->startdate);
    }

    /**
     * Set the lock of a run: lock (anyone who may pull), unlock (override) and auto (back to the lock from the course
     * start on) only for site administrators.
     *
     * @param \stdClass $course run course
     * @param string $action lock, unlock or auto
     */
    public static function set_lock(\stdClass $course, string $action): void {
        global $USER;
        $allowed = ['lock' => 'locked', 'unlock' => 'unlocked', 'auto' => ''];
        if (!isset($allowed[$action]) || !self::may_set_lock((int) $course->id, $allowed[$action], (int) $USER->id)) {
            [$ctx, $cap] = $action === 'lock' ? [\context_course::instance((int) $course->id), 'local/blueprint:pull']
                : [\context_system::instance(), 'moodle/site:config'];
            throw new \required_capability_exception($ctx, $cap, 'nopermissions', '');
        }
        $allowed[$action] === '' ? local\state::clear('course', (int) $course->id, 'runlock')
            : local\state::set('course', (int) $course->id, 'runlock', $allowed[$action]);
    }

    /**
     * Whether a user may set a run's lock to a value: 'locked' needs local/blueprint:pull on the run, 'unlocked' and ''
     * (auto) a site admin. The one rule for the pull pages and restore.
     *
     * @param int $courseid run course id
     * @param string $value locked, unlocked or '' (auto)
     * @param int $userid user (0 = nobody: never falls back to the session user)
     * @return bool allowed
     */
    public static function may_set_lock(int $courseid, string $value, int $userid): bool {
        if ($userid <= 0) {
            return false;
        }
        if ($value === 'locked') {
            return has_capability('local/blueprint:pull', \context_course::instance($courseid), $userid);
        }
        return ($value === 'unlocked' || $value === '') && is_siteadmin($userid);
    }

    /**
     * Stored upstream state of a run course (template, pulled hash, pull time).
     *
     * @param int $courseid
     * @return array
     */
    public static function run_state(int $courseid): array {
        return json_decode((string) local\state::get('course', $courseid, 'run'), true) ?: [];
    }

    /**
     * What a pull would change in the run course: list of ['what' => added|changed|moved|removed, 'kind' =>
     * section|<type>, 'name' => ..., 'detail' => 'settings' when only completion or restrictions changed]. Empty = the
     * run has the template's content.
     *
     * @param \stdClass $course
     * @param array $tpl
     * @return array
     */
    public static function preview(\stdClass $course, array $tpl): array {
        $state = self::run_state($course->id);
        $layout = $state['layout'] ?? self::title_layout($course, $tpl);
        $run = model::course_model($course, $layout, true);
        $out = [];
        $settings = fn(string $what, string $id) => ($tpl['meta'][$what][$id]['moodle'] ?? [])
            !== ($state['meta'][$what][$id]['moodle'] ?? []);
        $plain = !empty($tpl['meta']['plain']);
        $runacts = [];
        foreach ($run['sections'] as $s) {
            foreach ($s['activities'] as $a) {
                $runacts[$a['idnumber']] = $a;
            }
        }
        $tplacts = [];
        foreach ($tpl['order'] as $i => $key) {
            $s = $tpl['sections'][$key];
            $r = $run['sections'][$key] ?? null;
            if (!$r) {
                $out[] = ['what' => 'added', 'kind' => 'section', 'name' => $s['title']];
            } else if ($r['title'] !== $s['title'] || $r['summary'] !== $s['summary']) {
                $out[] = ['what' => 'changed', 'kind' => 'section', 'name' => $s['title']];
            } else if (array_search($key, model::mapped($run['order']), true) !== $i) {
                $out[] = ['what' => 'moved', 'kind' => 'section', 'name' => $s['title']];
            } else if ($plain && $settings('sections', $key)) {
                $out[] = ['what' => 'changed', 'kind' => 'section', 'name' => $s['title'], 'detail' => 'settings'];
            }
            foreach ($s['activities'] as $a) {
                $tplacts[$a['idnumber']] = true;
                $ra = $runacts[$a['idnumber']] ?? null;
                if (!$ra) {
                    $out[] = ['what' => 'added', 'kind' => $a['type'],
                        'name' => $a['name'] ?? $a['src']['adef']['name'] ?? $a['idnumber']];
                } else if (model::hash(['activities' => [$ra]]) !== model::hash(['activities' => [$a]])) {
                    $out[] = ['what' => 'changed', 'kind' => $a['type'],
                        'name' => $a['name'] ?? $a['src']['adef']['name'] ?? $a['idnumber']];
                } else if ($plain && $settings('activities', $a['idnumber'])) {
                    $out[] = ['what' => 'changed', 'kind' => $a['type'], 'name' => $a['name'] ?? $a['idnumber'],
                        'detail' => 'settings'];
                }
            }
        }
        foreach ($state['activities'] ?? array_keys($runacts) as $idn) {
            if (!isset($tplacts[$idn]) && isset($runacts[$idn])) {
                $out[] = ['what' => 'removed', 'kind' => $runacts[$idn]['type'], 'name' => $runacts[$idn]['name'] ?? $idn];
            }
        }
        return $out;
    }

    /**
     * Run sections mapped to the template's keys by title (runs built before the run lock).
     *
     * @param \stdClass $course
     * @param array $tpl
     * @return array
     */
    private static function title_layout(\stdClass $course, array $tpl): array {
        $layout = ['layout' => []];
        model::adopt($course, $layout, array_map(fn($s) => $s['title'], $tpl['sections']));
        return $layout['layout'];
    }

    /**
     * Pull the template into a run course; records the run state. Returns the managed activities.
     *
     * @param \stdClass $course
     * @param \stdClass $tplcourse
     * @param callable $say
     * @param int $userid
     * @return array
     */
    public static function pull_run(\stdClass $course, \stdClass $tplcourse, callable $say, int $userid = 0): array {
        // One lock order everywhere: the blueprint's, then the run's, both held for the whole pull, so two pulls of one
        // run apply blueprint versions in order and the blueprint's copy activities stay as snapshotted. Nothing takes
        // a run's lock and then a blueprint's (push, pull and record take one course lock each).
        (int) $course->id !== (int) $tplcourse->id || throw new \coding_exception('a course cannot be its own blueprint');
        // A cycle (the blueprint pulls from this run, directly or further up) would take the two locks in both orders.
        !self::leads_to($tplcourse, (int) $course->id) || throw new \coding_exception('blueprint cycle: course '
            . $tplcourse->id . ' pulls from course ' . $course->id);
        return model::with_course_lock((int) $tplcourse->id, function () use ($course, $tplcourse, $say, $userid) {
            $tpl = self::template_model($tplcourse, true, true);
            $pull = fn() => self::pull_run_locked($course, $tplcourse, $tpl, $say, $userid);
            return model::with_course_lock((int) $course->id, $pull);
        });
    }

    /**
     * pull_run() under the run course's sync lock.
     *
     * @param \stdClass $course run course
     * @param \stdClass $tplcourse template course
     * @param array $tpl template model (fresh snapshot)
     * @param callable $say log callback
     * @param int $userid user who pulls (0 = system)
     * @return array managed activities
     */
    private static function pull_run_locked(\stdClass $course, \stdClass $tplcourse, array $tpl, callable $say, int $userid): array {
        global $DB;
        // The caller checked the lock before waiting for ours; it may have been locked meanwhile.
        $now = $DB->get_record('course', ['id' => $course->id], '*', MUST_EXIST);
        !self::locked($now) || throw new \moodle_exception('statuslocked', 'local_blueprint');
        $state = self::run_state($course->id);
        $layout = $state['layout'] ?? self::title_layout($course, $tpl);
        // Activities to hide when the template dropped them: those of the last pull (first pull: all with an idnumber).
        $hideonly = $state['activities'] ?? array_keys(self::idnumbers_of($course));
        $managed = model::apply(
            $course,
            $tpl['sections'],
            $tpl['order'],
            $tpl['meta'],
            $tpl['order'],
            $layout,
            $say,
            'hide',
            $hideonly
        );
        if (!empty($tpl['meta']['plain'])) {
            self::carry($course, $tplcourse, $tpl, $managed, $layout, $say);
        }
        // Sections the template no longer has: hidden, moved behind the template's.
        foreach ($layout as $sid => $key) {
            if (
                !in_array($key, $tpl['order'], true) && ($sec = $DB->get_record(
                    'course_sections',
                    ['id' => $sid]
                )) && $sec->visible
            ) {
                set_section_visible($course->id, $sec->section, 0);
                $say('update', "section {$sec->name} hidden: no longer in the template ({$course->shortname})");
            }
        }
        $acts = [];
        foreach ($tpl['sections'] as $s) {
            foreach ($s['activities'] as $a) {
                $acts[] = $a['idnumber'];
            }
        }
        local\state::set('course', (int) $course->id, 'run', json_encode(['template' => $tplcourse->idnumber, 'templateid' => (int) $tplcourse->id,
            'hash' => $tpl['hash'], 'time' => time(),
            'by' => $userid, 'layout' => $layout, 'meta' => $tpl['meta'], 'order' => $tpl['order'], 'activities' => $acts,
            'adefs' => self::adefs($tpl)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), (int) $userid);
        model::meta_saved((int) $course->id, $tpl['meta'], $layout);
        self::reset_completion_cache((int) $course->id);
        // Plugins that own run data (e.g. lock times and lab windows of the run's dates) follow at once.
        \core\di::get(\core\hook\manager::class)->dispatch(new hook\after_run_pull(
            $course,
            $managed,
            $say,
            !empty($tpl['meta']['plain'])
        ));
        return $managed;
    }

    /**
     * Completion and restrictions of a plain blueprint's sections and activities into the run, with their references
     * (activities, grade items, groups, groupings) remapped to the run's matching items; a condition that cannot be
     * remapped is left out (unresolved() lists them on the pull page before the pull).
     *
     * @param \stdClass $course run course
     * @param \stdClass $bp blueprint course
     * @param array $tpl template model
     * @param array $managed idnumber => [cmid, adef, sectionnum] of the run
     * @param array $layout run sectionid => key
     * @param callable $say log callback
     */
    private static function carry(
        \stdClass $course,
        \stdClass $bp,
        array $tpl,
        array $managed,
        array $layout,
        callable $say
    ): void {
        global $DB;
        $resolve = self::resolver($bp, $course, $tpl, array_map(fn($m) => $m[0], $managed));
        $same = fn(?string $a, ?string $b) => json_decode((string) $a, true) == json_decode((string) $b, true);
        foreach ($tpl['order'] as $key) {
            $sid = array_search($key, $layout, true);
            $sec = $sid ? $DB->get_record('course_sections', ['id' => $sid]) : null;
            if (!$sec) {
                continue;
            }
            $lost = [];
            $want = model::remap_availability($tpl['meta']['sections'][$key]['moodle']['availability'] ?? null, $resolve, $lost);
            if (!$same($sec->availability, $want)) {
                course_update_section($course->id, $sec, ['availability' => $want]);
                $say('update', "section {$sec->section} {$sec->name} restrictions ({$course->shortname})");
            }
            foreach ($lost as $c) {
                $say('warning', "section {$sec->name}: {$c['type']} restriction not carried ({$course->shortname})");
            }
        }
        foreach ($managed as $idn => [$cmid, $adef]) {
            $m = $tpl['meta']['activities'][$idn]['moodle'] ?? [];
            $lost = [];
            $want = ['completion' => (int) ($m['completion'] ?? 0), 'completionview' => (int) ($m['completionview'] ?? 0),
                'completiongradeitemnumber' => isset($m['completiongradeitemnumber']) ? (int) $m['completiongradeitemnumber']
                    : null, 'completionpassgrade' => (int) ($m['completionpassgrade'] ?? 0),
                'availability' => model::remap_availability($m['availability'] ?? null, $resolve, $lost)];
            $have = $DB->get_record('course_modules', ['id' => $cmid], implode(',', array_keys($want)));
            $diff = array_filter(array_keys($want), fn($f) => $f === 'availability' ? !$same($have->$f, $want[$f])
                : ($have->$f === null ? $want[$f] !== null : $want[$f] === null || (int) $have->$f !== $want[$f]));
            if ($diff) {
                $DB->update_record('course_modules', (object) (['id' => $cmid] + $want));
                \course_modinfo::purge_course_module_cache($course->id, $cmid);
                $say('update', "{$adef['type']} $idn " . implode(',', $diff) . " ({$course->shortname})");
            }
            foreach ($lost as $c) {
                $say('warning', "{$adef['type']} $idn: {$c['type']} restriction not carried ({$course->shortname})");
            }
        }
    }

    /**
     * Drop the cached completion state of a course for its enrolled users after a pull: the pull writes completion
     * settings of activities straight to course_modules, and the completion caches (keys <userid>_<courseid>) would
     * otherwise show the old rules for up to an hour.
     *
     * @param int $courseid
     */
    public static function reset_completion_cache(int $courseid): void {
        $users = array_keys(get_enrolled_users(\context_course::instance($courseid), '', 0, 'u.id'));
        $keys = array_map(fn($u) => "{$u}_{$courseid}", $users);
        if ($keys) {
            \cache::make('core', 'completion')->delete_many($keys);
            \cache::make('core', 'coursecompletion')->delete_many($keys);
        }
        \cache::make_from_params(\cache_store::MODE_REQUEST, 'core', 'course_progress')->purge();
    }

    /**
     * Restrictions of a plain blueprint that a pull cannot carry to the run (they refer to something that is not
     * copied: an activity without an idnumber or in section 0, a grade category, a group the run does not have):
     * rows ['kind' => section|<type>, 'name', 'type' => condition type].
     *
     * @param \stdClass $run run course
     * @param \stdClass $bp blueprint course
     * @param array $tpl template model
     * @return array rows
     */
    public static function unresolved(\stdClass $run, \stdClass $bp, array $tpl): array {
        if (empty($tpl['meta']['plain'])) {
            return [];
        }
        $resolve = self::resolver($bp, $run, $tpl, null);
        $out = [];
        foreach ($tpl['order'] as $key) {
            $s = $tpl['sections'][$key];
            $lost = [];
            model::remap_availability($tpl['meta']['sections'][$key]['moodle']['availability'] ?? null, $resolve, $lost);
            foreach ($lost as $c) {
                $out[] = ['kind' => 'section', 'name' => $s['title'], 'type' => (string) ($c['type'] ?? '')];
            }
            foreach ($s['activities'] as $a) {
                $lost = [];
                $av = $tpl['meta']['activities'][$a['idnumber']]['moodle']['availability'] ?? null;
                model::remap_availability($av, $resolve, $lost);
                foreach ($lost as $c) {
                    $out[] = ['kind' => $a['type'], 'name' => $a['name'] ?? $a['idnumber'], 'type' => (string) ($c['type'] ?? '')];
                }
            }
        }
        return $out;
    }

    /**
     * Condition resolver from a blueprint to a run: activity completion and grade conditions follow the activity by
     * idnumber (the course total to the run's), group and grouping conditions go by name; other conditions (dates,
     * profile fields, ...) stay as they are. $runcms null: whether the reference can be carried at all (preview).
     *
     * @param \stdClass $bp blueprint course
     * @param \stdClass $run run course
     * @param array $tpl template model
     * @param array|null $runcms idnumber => run cmid, null for the preview
     * @return callable condition => condition|null
     */
    private static function resolver(\stdClass $bp, \stdClass $run, array $tpl, ?array $runcms): callable {
        global $DB, $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $idn = [];
        foreach ($tpl['sections'] as $s) {
            foreach ($s['activities'] as $a) {
                if (!empty($a['cmid'])) {
                    $idn[(int) $a['cmid']] = $a['idnumber'];
                }
            }
        }
        $cmof = fn(int $bpcmid) => isset($idn[$bpcmid]) ? ($runcms === null ? $bpcmid : ($runcms[$idn[$bpcmid]] ?? null)) : null;
        return function (array $c) use ($bp, $run, $runcms, $cmof, $DB): ?array {
            $type = $c['type'] ?? '';
            if ($type === 'completion') {
                if ((int) $c['cm'] < 0) {
                    return $c;  // The previous activity: relative, holds in the run too.
                }
                $id = $cmof((int) $c['cm']);
                return $id ? ['cm' => (int) $id] + $c : null;
            }
            if ($type === 'grade') {
                $gi = $DB->get_record('grade_items', ['id' => $c['id'] ?? 0, 'courseid' => $bp->id]);
                if ($gi && $gi->itemtype === 'course') {
                    return $runcms === null ? $c : ['id' => (int) \grade_item::fetch_course_item($run->id)->id] + $c;
                }
                $bpcm = $gi && $gi->itemtype === 'mod' ? get_coursemodule_from_instance($gi->itemmodule, $gi->iteminstance, $bp->id)
                    : null;
                $id = $bpcm ? $cmof((int) $bpcm->id) : null;
                if (!$id || $runcms === null) {
                    return $id ? $c : null;
                }
                $inst = $DB->get_field('course_modules', 'instance', ['id' => $id]);
                $rgi = $DB->get_field('grade_items', 'id', ['courseid' => $run->id, 'itemtype' => 'mod',
                    'itemmodule' => $gi->itemmodule, 'iteminstance' => $inst, 'itemnumber' => $gi->itemnumber]);
                return $rgi ? ['id' => (int) $rgi] + $c : null;
            }
            if ($type === 'group' || $type === 'grouping') {
                if (empty($c['id'])) {
                    return $c;  // Any group.
                }
                $table = $type === 'group' ? 'groups' : 'groupings';
                $name = $DB->get_field($table, 'name', ['id' => $c['id'], 'courseid' => $bp->id]);
                $rid = $name !== false ? $DB->get_field($table, 'id', ['courseid' => $run->id, 'name' => $name], IGNORE_MULTIPLE)
                    : false;
                return $rid ? ['id' => (int) $rid] + $c : null;
            }
            return $c;
        };
    }

    /**
     * Module copies of a template that differ from their module course: key => module name ("module update available").
     *
     * @param \stdClass $tpl
     * @return array
     */
    public static function module_updates(\stdClass $tpl): array {
        $state = model::state($tpl->id);
        $m = model::course_model($tpl, $state['layout']);
        $out = [];
        foreach ($state['modules'] ?? [] as $key => $name) {
            $src = self::module_section($name);
            if ($src && model::hash($src) !== model::hash($m['sections'][$key] ?? null)) {
                $out[$key] = $name;
            }
        }
        return $out;
    }

    /**
     * Copy the module courses' current content into the template (what the sync does; from the Templates page).
     *
     * @param \stdClass $tpl
     * @param callable $say
     * @return int
     */
    public static function refresh_modules(\stdClass $tpl, callable $say): int {
        $updates = self::module_updates($tpl);
        if (!$updates) {
            return 0;
        }
        $state = model::state($tpl->id);
        $sections = [];
        foreach ($updates as $key => $name) {
            $sections[$key] = self::module_section($name);
        }
        $order = $state['order'] ?? model::mapped(model::course_model($tpl, $state['layout'])['order']);
        $m = model::course_model($tpl, $state['layout']);
        $sections += array_intersect_key($m['sections'], array_flip($order));
        model::apply($tpl, $sections, $order, [], array_keys($updates), $state['layout'], $say, 'delete');
        model::save_state($tpl->id, $state);
        return count($updates);
    }

    /**
     * idnumber => type of the course's page/lti/label activities.
     *
     * @param \stdClass $course
     * @return array
     */
    private static function idnumbers_of(\stdClass $course): array {
        global $DB;
        return $DB->get_records_sql_menu("SELECT cm.idnumber, m.name FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
            WHERE cm.course = ? AND cm.idnumber <> '' AND cm.deletioninprogress = 0", [$course->id]);
    }

    /**
     * idnumber => adef (type, name + code-only fields) of a template model, for the sync's availability pass.
     *
     * @param array $tpl
     * @return array
     */
    private static function adefs(array $tpl): array {
        $out = [];
        foreach ($tpl['order'] as $i => $key) {
            foreach ($tpl['sections'][$key]['activities'] as $a) {
                $out[$a['idnumber']] = [($tpl['meta']['activities'][$a['idnumber']] ?? []) + ['type' => $a['type'],
                    'idnumber' => $a['idnumber'], 'name' => $a['name'] ?? $a['src']['adef']['name'] ?? 'Text'], $i + 1];
            }
        }
        return $out;
    }

    /**
     * Sync step of a run course: a run without a pull gets its template once (unless locked); then
     * the code-only parts that follow the run's dates (section `opens`). Returns managed activities for the post pass.
     *
     * @param \stdClass $course
     * @param \stdClass|null $tplcourse
     * @param bool $locked
     * @param callable $say
     * @return array
     */
    public static function sync_run(\stdClass $course, ?\stdClass $tplcourse, bool $locked, callable $say): array {
        global $DB;
        $state = self::run_state($course->id);
        if (!$state && $tplcourse && !$locked) {
            $say('update', "run {$course->shortname}: first content from template {$tplcourse->shortname}");
            self::pull_run($course, $tplcourse, $say);
            $state = self::run_state($course->id);
        }
        if (!$state) {
            return [];
        }
        $managed = [];
        foreach ($state['adefs'] as $idn => [$adef, $pos]) {
            if (
                $cmid = $DB->get_field('course_modules', 'id', ['course' => $course->id, 'idnumber' => $idn,
                'deletioninprogress' => 0])
            ) {
                $sec = $DB->get_field_sql('SELECT s.section FROM {course_sections} s JOIN {course_modules} cm ON cm.section = s.id
                    WHERE cm.id = ?', [$cmid]);
                $managed[$idn] = [(int) $cmid, $adef, (int) $sec];
            }
        }
        foreach (empty($state['meta']['plain']) ? $state['layout'] : [] as $sid => $key) {
            $sec = $DB->get_record('course_sections', ['id' => $sid]);
            if (!$sec || !in_array($key, $state['order'], true)) {
                continue;
            }
            $opens = model::opens($course, $state['meta']['sections'][$key]['opens'] ?? null);
            $availability = $opens ? json_encode(['op' => '&', 'c' => [$opens], 'showc' => [true]]) : null;
            if ($sec->availability !== $availability) {
                course_update_section($course->id, $sec, ['availability' => $availability]);
                $say('update', "section {$sec->section} {$sec->name} lock time");
            }
        }
        return $managed;
    }

    /**
     * Was the run's last pull from a plain blueprint (completion and restrictions carried from it, not from YAML)?
     *
     * @param int $courseid run course
     * @return bool
     */
    public static function plain_run(int $courseid): bool {
        return !empty(self::run_state($courseid)['meta']['plain']);
    }

    // Blueprints edited in Moodle only, links and status (the Course blueprints pages).

    /**
     * A blueprint edited in Moodle only (no local_coursecode sync base in its state): sections without a key get one
     * (s<sectionid>), content activities and activities copied by backup and restore (outside section 0) without an
     * idnumber get one (bp<cmid>), so runs can follow them. Courses synced from files are left alone (their keys and
     * idnumbers come from the files).
     *
     * @param \stdClass $course blueprint course
     */
    public static function claim(\stdClass $course): void {
        global $DB;
        $state = model::state($course->id);
        if (!empty($state['base'])) {
            return;
        }
        $layout = self::claimed_layout($course, $state);
        $changed = $layout !== $state['layout'];
        $state['layout'] = $layout;
        $cms = self::claimable_cms($course, $state);
        foreach ($cms as $cmid => $idn) {
            $DB->set_field('course_modules', 'idnumber', $idn, ['id' => $cmid]);
        }
        if ($cms) {
            rebuild_course_cache($course->id, true);
        }
        if ($changed) {
            model::save_state($course->id, $state);
        }
    }

    /**
     * Layout of a course with claim()'s keys for its unkeyed sections (s<sectionid>); synced courses keep theirs.
     *
     * @param \stdClass $course course
     * @param array $state sync state
     * @return array sectionid => key
     */
    private static function claimed_layout(\stdClass $course, array $state): array {
        global $DB;
        $layout = $state['layout'];
        if (!empty($state['base'])) {
            return $layout;
        }
        foreach ($DB->get_records('course_sections', ['course' => $course->id], 'section') as $sec) {
            if ((int) $sec->section > 0 && !$sec->component && !isset($layout[$sec->id])) {
                $layout[$sec->id] = "s{$sec->id}";
            }
        }
        return $layout;
    }

    /**
     * Activities claim() gives an idnumber: cmid => bp<cmid> (none for courses synced from files).
     *
     * @param \stdClass $course course
     * @param array $state sync state
     * @return array cmid => idnumber
     */
    private static function claimable_cms(\stdClass $course, array $state): array {
        global $DB;
        if (!empty($state['base'])) {
            return [];
        }
        $sql = "SELECT cm.id, m.name, s.section, s.component FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
            JOIN {course_sections} s ON s.id = cm.section
            WHERE cm.course = ? AND (cm.idnumber IS NULL OR cm.idnumber = '') AND cm.deletioninprogress = 0";
        $out = [];
        foreach ($DB->get_records_sql($sql, [$course->id]) as $cm) {
            if (in_array($cm->name, model::TYPES, true) || ((int) $cm->section > 0 && !$cm->component && model::copyable($cm->name))) {
                $out[(int) $cm->id] = "bp{$cm->id}";
            }
        }
        return $out;
    }

    /**
     * Link a run course to a blueprint (it pulls from there on the Course blueprints pages).
     *
     * @param \stdClass $run run course
     * @param \stdClass $blueprint blueprint course
     */
    public static function link(\stdClass $run, \stdClass $blueprint): void {
        if ((int) $run->id === (int) $blueprint->id || (int) $run->id === SITEID || (int) $blueprint->id === SITEID) {
            throw new \moodle_exception('linkself', 'local_blueprint');
        }
        !self::leads_to($blueprint, (int) $run->id) || throw new \moodle_exception('linkcycle', 'local_blueprint');
        local\state::set('course', (int) $run->id, 'link', (string) (int) $blueprint->id);
    }

    /**
     * Whether following blueprint_of() from a course reaches another course (that course is up its blueprint chain).
     *
     * @param \stdClass $from course to start at
     * @param int $target course id looked for
     * @return bool reached
     */
    public static function leads_to(\stdClass $from, int $target): bool {
        $seen = [];
        for ($c = $from; $c && !isset($seen[(int) $c->id]); $c = self::blueprint_of($c)) {
            if ((int) $c->id === $target) {
                return true;
            }
            $seen[(int) $c->id] = true;
        }
        return false;
    }

    /**
     * Remove a link made with link() and the run's pull state; the run keeps its content.
     *
     * @param \stdClass $run run course
     */
    public static function unlink(\stdClass $run): void {
        foreach (['link', 'run', 'runlock'] as $n) {
            local\state::clear('course', (int) $run->id, $n);
        }
    }

    /**
     * Whether a run was linked with link() (other plugins link their runs by the run state).
     *
     * @param \stdClass $run run course
     * @return bool linked here
     */
    public static function linked_here(\stdClass $run): bool {
        return (bool) local\state::get('course', (int) $run->id, 'link');
    }

    /**
     * The blueprint of a run: its link, else the template of its last pull (null when none).
     *
     * @param \stdClass $run run course
     * @return \stdClass|null blueprint course
     */
    public static function blueprint_of(\stdClass $run): ?\stdClass {
        global $DB;
        if ($id = (int) local\state::get('course', (int) $run->id, 'link')) {
            return $DB->get_record('course', ['id' => $id]) ?: null;
        }
        $state = self::run_state((int) $run->id);
        if (!empty($state['templateid']) && ($c = $DB->get_record('course', ['id' => $state['templateid']]))) {
            return $c;
        }
        return ($state['template'] ?? '') !== '' ? ($DB->get_record('course', ['idnumber' => $state['template']]) ?: null) : null;
    }

    /**
     * Runs and their blueprint: run course id => blueprint course id, of every linked or pulled run.
     *
     * @return array run id => blueprint id
     */
    public static function links(): array {
        global $DB;
        $out = [];
        $byidn = [];
        foreach (local\state::all('course', 'link') as $runid => $value) {
            $out[(int) $runid] = (int) $value;
        }
        foreach (local\state::all('course', 'run') as $runid => $value) {
            if (isset($out[(int) $runid])) {
                continue;
            }
            $state = json_decode($value, true) ?: [];
            $id = (int) ($state['templateid'] ?? 0);
            if (!$id && ($state['template'] ?? '') !== '') {
                $byidn[$state['template']] ??= (int) $DB->get_field('course', 'id', ['idnumber' => $state['template']]);
                $id = $byidn[$state['template']];
            }
            if ($id) {
                $out[(int) $runid] = $id;
            }
        }
        return $out;
    }

    /**
     * Status of a run against its blueprint: 'none' (never pulled), 'current' or 'behind'.
     *
     * @param \stdClass $run run course
     * @param \stdClass $blueprint blueprint course
     * @return string status
     */
    public static function status(\stdClass $run, \stdClass $blueprint): string {
        $state = self::run_state((int) $run->id);
        if (!$state || (int) ($state['templateid'] ?? $blueprint->id) !== (int) $blueprint->id) {
            return 'none';
        }
        return ($state['hash'] ?? '') === self::template_model($blueprint)['hash'] ? 'current' : 'behind';
    }
}
