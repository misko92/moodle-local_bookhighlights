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

namespace local_bookhighlights\local;

use cm_info;
use html_writer;

/**
 * The book menu: every book page in the course, grouped by course section, plus
 * previous / next links. Only pages the viewer can open are listed.
 *
 * @package    local_bookhighlights
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class contents {
    /**
     * The book pages of the course in course order, grouped by section.
     *
     * @param cm_info $current the page being viewed
     * @return array list of ['name' => section name, 'current' => bool, 'items' => [cm_info, ...]]
     */
    public static function groups(cm_info $current): array {
        $modinfo = $current->get_modinfo();
        $instances = book::book_page_instances($current->course);
        $coursectx = $current->context->get_course_context();
        // A subsection (e.g. "Lecture 9.1" inside "Unit 9") is listed under its parent section, so a unit
        // shows all its book pages together instead of one group per lecture.
        $groupof = function ($section) {
            $delegate = $section->get_component_instance();
            $parent = $delegate ? $delegate->get_parent_section() : null;
            return $parent ?: $section;
        };
        $groups = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $items = [];
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if ($cm->modname === 'page' && isset($instances[$cm->instance]) && $cm->uservisible) {
                    $items[] = $cm;
                }
            }
            if (!$items) {
                continue;
            }
            $group = $groupof($section);
            $groups[$group->section] ??= [
                'name' => format_string(get_section_name($current->course, $group), true, ['context' => $coursectx]),
                'current' => false,
                'items' => [],
            ];
            $groups[$group->section]['items'] = array_merge($groups[$group->section]['items'], $items);
            if ($section->section == $current->sectionnum) {
                $groups[$group->section]['current'] = true;
            }
        }
        ksort($groups);
        return array_values($groups);
    }

    /**
     * Short label for a page in the menu: "Section 1.2: Properties" becomes number "1.2" + "Properties".
     *
     * @param cm_info $cm
     * @return array [number or '', title]
     */
    public static function label(cm_info $cm): array {
        $name = format_string($cm->name, true, ['context' => $cm->context]);
        if (preg_match('/^\s*(?:Section|Book)\s+(\d+(?:\.\d+)*)\s*[:.\-–]?\s*(.+)$/u', $name, $m)) {
            return [$m[1], $m[2]];
        }
        return ['', $name];
    }

    /**
     * HTML for the menu, its open button and the previous / next links (placed by the toc AMD module).
     *
     * @param cm_info $current
     * @return string '' when the page is the only book page
     */
    public static function html(cm_info $current): string {
        $groups = self::groups($current);
        $flat = array_merge(...array_column($groups, 'items')) ?: [];
        if (count($flat) < 2) {
            return '';
        }
        $str = fn($k) => get_string($k, 'local_bookhighlights');

        $out = html_writer::start_tag('nav', ['class' => 'fbh-ui fbh-toc', 'id' => 'fbh-toc',
            'aria-label' => $str('toctitle'), 'hidden' => 'hidden']);
        $out .= html_writer::start_div('fbh-tochead');
        $out .= html_writer::tag('span', $str('toctitle'), ['class' => 'fbh-toctitle']);
        $out .= html_writer::tag('button', '×', ['type' => 'button', 'class' => 'fbh-tocclose',
            'aria-label' => $str('tocclose'), 'title' => $str('tocclose')]);
        $out .= html_writer::end_div();
        $link = function (cm_info $cm) use ($current): string {
            [$num, $title] = self::label($cm);
            $inner = ($num !== '' ? html_writer::tag('span', s($num), ['class' => 'fbh-tocnum']) : '')
                . html_writer::tag('span', $title, ['class' => 'fbh-toclabel']);
            // Class nav-link: the theme's dark mode underlines every other link.
            $attrs = ['href' => $cm->url->out(false), 'class' => 'nav-link'];
            if ($cm->id == $current->id) {
                $attrs['aria-current'] = 'page';
            }
            return html_writer::tag('li', html_writer::tag('a', $inner, $attrs));
        };
        foreach ($groups as $g) {
            if (count($g['items']) == 1) {
                // One page only: a plain link, no group to open.
                $out .= html_writer::tag('ul', $link($g['items'][0]), ['class' => 'fbh-tocsingle']);
                continue;
            }
            // Same name on every topic: opening one closes the others (accordion).
            $attrs = ['class' => 'fbh-tocgroup', 'name' => 'fbh-tocgroup'] + ($g['current'] ? ['open' => 'open'] : []);
            $out .= html_writer::start_tag('details', $attrs);
            $out .= html_writer::tag('summary', $g['name']);
            $out .= html_writer::start_tag('ul');
            foreach ($g['items'] as $cm) {
                $out .= $link($cm);
            }
            $out .= html_writer::end_tag('ul') . html_writer::end_tag('details');
        }
        $out .= html_writer::end_tag('nav');

        $out .= html_writer::tag('button', '☰ ' . $str('tocopen'), ['type' => 'button',
            'class' => 'fbh-ui fbh-tocbtn', 'aria-controls' => 'fbh-toc', 'aria-expanded' => 'false', 'hidden' => 'hidden']);

        $pos = array_search($current->id, array_map(fn($c) => $c->id, $flat));
        $neighbours = [
            'prevsection' => $pos === false ? null : ($flat[$pos - 1] ?? null),
            'nextsection' => $pos === false ? null : ($flat[$pos + 1] ?? null),
        ];
        $pager = '';
        foreach ($neighbours as $k => $cm) {
            if (!$cm) {
                $pager .= html_writer::span('', 'fbh-pagergap');
                continue;
            }
            [$num, $title] = self::label($cm);
            $pager .= html_writer::link(
                $cm->url,
                html_writer::span($str($k), 'fbh-pagerdir')
                . html_writer::span(($num !== '' ? s($num) . ' ' : '') . $title, 'fbh-pagertitle'),
                ['class' => 'nav-link fbh-pager-' . $k, 'rel' => $k === 'prevsection' ? 'prev' : 'next']
            );
        }
        $out .= html_writer::tag('nav', $pager, ['class' => 'fbh-ui fbh-pager', 'hidden' => 'hidden',
            'aria-label' => $str('pagerlabel')]);
        return $out;
    }

    /**
     * Empty highlighter bar with its two lines of text, so the page keeps the bar's space
     * while the highlighter loads (the highlighter fills it in).
     *
     * @return string
     */
    public static function bar_slot(): string {
        $info = html_writer::span('🖍 ' . get_string('hint', 'local_bookhighlights'), 'fbh-hint')
            . html_writer::span(get_string('teachersees', 'local_bookhighlights'), 'fbh-teachersees');
        return html_writer::div(
            html_writer::div($info, 'fbh-barinfo') . html_writer::div('', 'fbh-baractions'),
            'fbh-ui fbh-bar fbh-barslot',
            ['hidden' => 'hidden']
        );
    }

    /**
     * Inline script, run as soon as the browser reads it: puts the menu, the previous / next links
     * and the bar slot in place before the page is first drawn. toc.js and the highlighter take over.
     *
     * @return string
     */
    public static function early_script(): string {
        return html_writer::script(
            '(function(){var b=document.querySelector(".fhb");if(!b||!b.parentElement){return;}' .
            'var w=b.parentElement,t=document.getElementById("fbh-toc"),h=b.querySelector(".fhb-head"),' .
            's=document.querySelector(".fbh-barslot"),p=document.querySelector(".fbh-pager"),' .
            'd=b.querySelector(".fhb-body");' .
            'if(s&&h){h.after(s);s.hidden=false;}' .
            'if(t){w.classList.add("fbh-bookwrap");w.insertBefore(t,b);t.hidden=false;' .
            'if(w.clientWidth>=1000){w.classList.add("fbh-wide");}}' .
            'if(p&&d){d.after(p);p.hidden=false;}})();'
        );
    }
}
