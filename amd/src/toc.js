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
 * Book menu: puts the server-built contents list beside the book page (wide screens) or
 * behind a "Sections" button (iPad portrait, phones), and the previous / next links at the end.
 *
 * The book element itself is never moved, so a running animation frame does not reload.
 *
 * @module     local_bookhighlights/toc
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export const init = () => {
    const book = document.querySelector('.fhb');
    const toc = document.getElementById('fbh-toc');
    if (!book || !toc || !book.parentElement) {
        return;
    }
    const wrap = book.parentElement;
    wrap.classList.add('fbh-bookwrap');
    wrap.insertBefore(toc, book);
    toc.hidden = false;

    // Side-by-side only when there is room for the list and a full-width page.
    const WIDE = 1000;
    const fit = () => {
        const wide = wrap.clientWidth >= WIDE;
        wrap.classList.toggle('fbh-wide', wide);
        if (wide && toc.classList.contains('fbh-tocopen')) {
            close();
        }
    };

    const btn = document.querySelector('.fbh-tocbtn');
    const head = book.querySelector('.fhb-head');
    let backdrop = null;
    const close = () => {
        toc.classList.remove('fbh-tocopen');
        if (backdrop) {
            backdrop.remove();
            backdrop = null;
        }
        if (btn) {
            btn.setAttribute('aria-expanded', 'false');
            btn.focus({preventScroll: true});
        }
    };
    const open = () => {
        toc.classList.add('fbh-tocopen');
        backdrop = document.createElement('div');
        backdrop.className = 'fbh-ui fbh-tocbackdrop';
        backdrop.addEventListener('click', close);
        document.body.appendChild(backdrop);
        btn.setAttribute('aria-expanded', 'true');
        const cur = toc.querySelector('[aria-current="page"]');
        (cur || toc.querySelector('a')).focus({preventScroll: true});
    };
    if (btn && head) {
        // Sits beside the PDF link at the top right of the header.
        const row = document.createElement('div');
        row.className = 'fbh-ui fbh-headbtns';
        const pdf = head.querySelector('.fhb-pdfmenu, .fhb-pdf');
        row.appendChild(btn);
        if (pdf) {
            row.appendChild(pdf);
        }
        head.appendChild(row);
        btn.hidden = false;
        btn.addEventListener('click', () => (toc.classList.contains('fbh-tocopen') ? close() : open()));
    }
    // PDF menu: close it on a tap elsewhere, on Escape, or once a choice opens.
    const pdfmenu = book.querySelector('.fhb-pdfmenu');
    if (pdfmenu) {
        document.addEventListener('click', (e) => {
            if (pdfmenu.open && (!pdfmenu.contains(e.target) || e.target.closest('.fhb-pdfpop a'))) {
                pdfmenu.open = false;
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && pdfmenu.open) {
                pdfmenu.open = false;
            }
        });
    }
    toc.querySelector('.fbh-tocclose').addEventListener('click', close);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && toc.classList.contains('fbh-tocopen')) {
            close();
        }
    });

    const pager = document.querySelector('.fbh-pager');
    const body = book.querySelector('.fhb-body');
    if (pager && body) {
        body.after(pager);
        pager.hidden = false;
    }

    fit();
    if (window.ResizeObserver) {
        new ResizeObserver(fit).observe(wrap);
    }

    // Keep the current page in view inside a long list.
    const cur = toc.querySelector('[aria-current="page"]');
    if (cur && toc.scrollHeight > toc.clientHeight) {
        toc.scrollTop = Math.max(0, cur.offsetTop - toc.clientHeight / 3);
    }

    // Offline reading (Home Screen app): ask the service worker to save the rest of this unit too.
    const group = cur && cur.closest('.fbh-tocgroup');
    const sw = navigator.serviceWorker && navigator.serviceWorker.controller;
    if (group && sw && navigator.onLine) {
        const urls = [...group.querySelectorAll('a[href]')].map((a) => a.href).filter((u) => u !== cur.href);
        if (urls.length) {
            sw.postMessage({type: 'message_webpush_save', urls});
        }
    }
};
