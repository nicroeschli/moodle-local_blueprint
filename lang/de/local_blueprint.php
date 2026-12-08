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

/**
 * Strings of local_blueprint (de).
 *
 * @package    local_blueprint
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['adminnav'] = 'Kursvorlagen in der Website-Administration';
$string['adminnav_desc'] = 'Die Seite Kursvorlagen unter Website-Administration > Kurse anzeigen. Ausschalten, wenn die Website einen eigenen Einstieg zu den Vorlagen hat; die Seite bleibt über ihren Link erreichbar.';
$string['backtoblueprints'] = 'Alle Vorlagen';
$string['blueprint'] = 'Vorlage';
$string['blueprint:manage'] = 'Kurse mit Vorlagen verknüpfen und alle Vorlagen sehen';
$string['blueprint:pull'] = 'Einen Kurs aus seiner Vorlage aktualisieren und sperren';
$string['blueprints'] = 'Kursvorlagen';
$string['blueprintsintro'] = 'Eine Vorlage ist ein Kurs, aus dem andere Kurse (Durchführungen) ihren Inhalt übernehmen. Eine Durchführung kopiert die Abschnitte und Aktivitäten der Vorlage, wenn sie aktualisiert wird (andere Aktivitätstypen als Textseiten, Textfelder, Bücher und externe Tools per Moodle-Sicherung und -Wiederherstellung, ohne Nutzerdaten), mit ihren Abschlussbedingungen und Voraussetzungen, nach einer Vorschau der Änderungen. Ab ihrem Startdatum ist eine Durchführung gesperrt, damit sich ein laufender Kurs nicht unter den Teilnehmenden ändert.';
$string['changeadded'] = 'neu';
$string['changechanged'] = 'geändert';
$string['changemoved'] = 'verschoben';
$string['changeremoved'] = 'entfernt';
$string['changes'] = 'Was die Aktualisierung ändert';
$string['changesection'] = 'Abschnitt';
$string['changesettings'] = 'Abschluss oder Voraussetzungen';
$string['courselocked'] = 'Ein anderer Abgleich dieses Kurses (Push, Pull oder Aktualisierung) läuft gerade; bitte in einer Minute erneut versuchen.';
$string['coursenav'] = 'Vorlagen-Link im Kurs';
$string['coursenav_desc'] = '«Vorlage» in der Kursnavigation verknüpfter Kurse anzeigen, für Personen, die aktualisieren dürfen.';
$string['link'] = 'Verknüpfen';
$string['linkblueprint'] = 'Vorlagenkurs (Kurzname)';
$string['linkcycle'] = 'Die Vorlage bezieht ihre Inhalte von dieser Durchführung (direkt oder weiter oben in der Kette): die Verknüpfung ergäbe einen Kreis.';
$string['linked'] = '{$a->run} ist mit {$a->blueprint} verknüpft. Prüfen und aktualisieren, um den Inhalt zu kopieren.';
$string['linkhead'] = 'Einen Kurs mit einer Vorlage verknüpfen';
$string['linkrun'] = 'Kurs, der den Inhalt übernimmt (Kurzname)';
$string['linkself'] = 'Ein Kurs kann nicht seine eigene Vorlage sein, und die Startseite kann weder Vorlage noch Durchführung sein.';
$string['lock'] = 'Jetzt sperren';
$string['lockauto'] = 'Zurück zur automatischen Sperre';
$string['lockdone'] = 'Sperrstatus gespeichert.';
$string['lockedauto'] = 'Gesperrt: Der Kurs hat begonnen.';
$string['lockedhand'] = 'Von Hand gesperrt.';
$string['lockhead'] = 'Sperre';
$string['lockopen'] = 'Offen: Aktualisieren ist bis zum Kursbeginn möglich.';
$string['lockunlocked'] = 'Von der Administration entsperrt: Aktualisieren ist möglich, obwohl der Kurs begonnen hat.';
$string['moduleprefix'] = 'Präfix der Modul-idnumber';
$string['moduleprefix_desc'] = 'Kurs-idnumber eines Modulkurses = dieses Präfix + Modulname.';
$string['noblueprint'] = 'Dieser Kurs ist mit keiner Vorlage verknüpft.';
$string['noblueprints'] = 'Noch kein Kurs ist mit einer Vorlage verknüpft.';
$string['nochanges'] = 'Nichts zu aktualisieren: Der Kurs hat den Inhalt der Vorlage.';
$string['nocourse'] = 'Kein Kurs hat diesen Kurznamen.';
$string['pluginname'] = 'Kursvorlagen';
$string['privacy:metadata:state'] = 'Stand von Kursen und Aktivitäten (Pull-Stand einer Durchführung, Sperre, Vorlagen-Verknüpfung, Kopien).';
$string['privacy:metadata:state:courseid'] = 'Kurs der Zeile.';
$string['privacy:metadata:state:entity'] = 'Kurs oder Aktivität der Zeile.';
$string['privacy:metadata:state:name'] = 'Art des Stands.';
$string['privacy:metadata:state:timemodified'] = 'Wann die Zeile zuletzt geändert wurde.';
$string['privacy:metadata:state:userid'] = 'Person, die die Durchführung aktualisiert hat (auch "by" im Pull-Stand).';
$string['privacy:metadata:state:value'] = 'Der Stand (JSON beim Pull: Vorlage, Hash, Zeit, by).';
$string['pull'] = 'Jetzt aktualisieren';
$string['pulled'] = 'Aktualisiert: {$a} Änderung(en) aus der Vorlage übernommen.';
$string['review'] = 'Prüfen und aktualisieren';
$string['runs'] = 'Verknüpfte Kurse';
$string['runstart'] = 'Beginn';
$string['status'] = 'Status';
$string['statusbehind'] = 'Hinter der Vorlage';
$string['statuscurrent'] = 'Aktuell';
$string['statuslocked'] = 'Gesperrt';
$string['statusnone'] = 'Noch nicht aktualisiert';
$string['unlink'] = 'Verknüpfung lösen';
$string['unlinkdone'] = 'Der Kurs ist nicht mehr verknüpft, sein Inhalt bleibt.';
$string['unlock'] = 'Entsperren (Ausnahme)';
$string['unresolved'] = '{$a->kind} «{$a->name}»: Eine Voraussetzung ({$a->type}) verweist auf etwas, das mit der Vorlage nicht kopiert wird. Der Kurs erhält sie ohne diese Voraussetzung.';
$string['unresolvedhead'] = 'Voraussetzungen, die nicht übernommen werden können';
