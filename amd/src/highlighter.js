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
 * Student highlighter for book pages: select text -> colour / note; "My notes" drawer.
 *
 * @module     local_bookhighlights/highlighter
 * @copyright  2026 misko92
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getStrings} from 'core/str';
import {buildIndex, describeRange, locate, wrap, unwrap} from 'local_bookhighlights/anchor';
import {makeButton as makeListenButton} from 'local_bookhighlights/listen';

const COLOURS = ['yellow', 'green', 'blue', 'pink'];
const STRINGS = ['hint', 'teachersees', 'mynotes', 'allmyhighlights', 'classhighlights', 'addnote', 'savenote',
    'delete', 'close', 'nonote', 'colour_yellow', 'colour_green', 'colour_blue', 'colour_pink', 'notfound',
    'notfoundinfo', 'notelabel', 'deletenoteconfirm', 'nohighlightsyet', 'thissection', 'move', 'print', 'printmine',
    'mynotesprint',
    'listen', 'listenpause', 'listenresume', 'listenstop', 'listenprev', 'listennext', 'listenspeed', 'listenplayer'];

let root;
let cmid;
let str = {};
const items = new Map(); // Id -> {h, els, start}.
let toolbar;
let popover;
let drawer;
let countEl;
let pendingRange = null;
let toolbarBusy = false;
let lastColour = 'yellow';

const rawcall = (methodname, args) => Ajax.call([{methodname, args}])[0];

// ---------- Offline (Home Screen app reading a saved page) ----------
// Highlights are kept on the device per page. Changes made with no connection wait in a queue
// and are sent, in order, the next time the page is opened (or the connection comes back).

const GET = 'local_bookhighlights_get_highlights';
const SAVE = 'local_bookhighlights_save_highlight';
const DEL = 'local_bookhighlights_delete_highlight';
const storeKey = () => 'fbh_offline_' + cmid;
const load = () => {
    try {
        return JSON.parse(localStorage.getItem(storeKey())) || {list: [], queue: [], ids: {}};
    } catch (e) {
        return {list: [], queue: [], ids: {}};
    }
};
const store = (d) => {
    try {
        localStorage.setItem(storeKey(), JSON.stringify(d));
    } catch (e) {
        // Storage full or blocked: offline copies just aren't kept.
    }
};
// No answer at all (offline, server unreachable) as opposed to an error the server sent back.
const isNetwork = (e) => !navigator.onLine || !e || !e.errorcode;
const realId = (d, id) => (id < 0 && d.ids[id] ? d.ids[id] : id);
const applyLocal = (d, m, args, id) => {
    if (m === DEL) {
        d.list = d.list.filter((h) => h.id !== id);
        return;
    }
    const h = d.list.find((x) => x.id === id);
    if (h) {
        Object.assign(h, {colour: args.colour, note: args.note});
    } else {
        d.list.push({id, colour: args.colour, note: args.note || '', quote: args.quote, prefix: args.prefix,
            suffix: args.suffix, pos: args.pos});
    }
};
let flushing = null;
const flush = () => {
    flushing = flushing || (async() => {
        const d = load();
        // A highlight made on a bad connection may have reached the server even though no answer came back:
        // look at what the server has before sending a new one again.
        let server = null;
        if (d.queue.some((op) => op.tmp)) {
            try {
                server = (await rawcall(GET, {cmid})).highlights;
            } catch (e) {
                return;
            }
        }
        const same = (a, b) => a.quote === b.quote && a.prefix === b.prefix && a.suffix === b.suffix && a.pos === b.pos;
        while (d.queue.length) {
            const op = d.queue[0];
            const args = {...op.args, id: realId(d, op.args.id)};
            if (args.id < 0) {
                d.queue.shift(); // Its creation never reached the server.
                continue;
            }
            const there = op.tmp && server && server.find((h) => same(h, op.args) && !Object.values(d.ids).includes(h.id));
            try {
                const res = there ? await rawcall(op.m, {...args, id: there.id}) : await rawcall(op.m, args);
                if (op.tmp) {
                    d.ids[op.tmp] = res.id;
                    const h = d.list.find((x) => x.id === op.tmp);
                    if (h) {
                        h.id = res.id;
                    }
                }
            } catch (e) {
                if (isNetwork(e)) {
                    break;
                }
            }
            d.queue.shift();
            store(d);
        }
        store(d);
    })().finally(() => {
        flushing = null;
    });
    return flushing;
};
const call = async(methodname, args) => {
    if (methodname === GET) {
        // A network that hangs (Wi-Fi with no internet) gets 6 seconds, then the copy kept on the device is used.
        const late = new Promise((resolve, reject) => {
            setTimeout(() => reject(new Error('timeout')), 6000);
        });
        late.catch(() => null); // Losing the race is normal.
        try {
            await Promise.race([flush(), late]);
            const res = await Promise.race([rawcall(methodname, args), late]);
            const d = load();
            if (!d.queue.length) {
                d.list = res.highlights;
                store(d);
            }
            return res;
        } catch (e) {
            if (!isNetwork(e)) {
                throw e;
            }
            return {highlights: load().list};
        }
    }
    if (methodname !== SAVE && methodname !== DEL) {
        return rawcall(methodname, args);
    }
    let d = load();
    const id = realId(d, args.id);
    if (id >= 0 && !d.queue.length) {
        try {
            const res = await rawcall(methodname, {...args, id});
            d = load();
            applyLocal(d, methodname, args, methodname === SAVE ? res.id : id);
            store(d);
            return methodname === SAVE ? {...res, id: id || res.id} : res;
        } catch (e) {
            if (!isNetwork(e)) {
                throw e;
            }
        }
    }
    // Offline (or older changes still waiting): queue it and answer as the server would.
    d = load();
    if (methodname === SAVE && args.id === 0) {
        const tmp = -Date.now();
        d.queue.push({m: SAVE, args: {...args}, tmp});
        applyLocal(d, SAVE, args, tmp);
        store(d);
        return {id: tmp};
    }
    const create = args.id < 0 && d.queue.find((op) => op.tmp === args.id);
    if (create && methodname === SAVE) {
        Object.assign(create.args, {colour: args.colour, note: args.note});
    } else if (create) {
        d.queue = d.queue.filter((op) => op !== create);
    } else {
        d.queue.push({m: methodname, args: {...args}});
    }
    applyLocal(d, methodname, args, args.id);
    store(d);
    return {id: args.id};
};

const el = (tag, cls, text) => {
    const e = document.createElement(tag);
    if (cls) {
        e.className = cls;
    }
    if (text !== undefined) {
        e.textContent = text;
    }
    return e;
};

/**
 * Run fn when a button is activated. On touch screens act on the finger lifting (pointerup)
 * rather than waiting for "click": after dragging the bar, or while iOS is busy with the text
 * selection, the browser sometimes never turns the tap into a click. Mouse and keyboard still
 * use click; a click right after a handled tap is ignored so fn never runs twice.
 *
 * @param {HTMLElement} btn
 * @param {Function} fn
 */
const onTap = (btn, fn) => {
    let down = false;
    let tapped = 0;
    btn.addEventListener('pointerdown', (e) => {
        down = e.pointerType === 'touch' || e.pointerType === 'pen';
    });
    btn.addEventListener('pointerup', (e) => {
        if (down && (e.pointerType === 'touch' || e.pointerType === 'pen')) {
            down = false;
            tapped = Date.now();
            e.preventDefault();
            fn(e);
        }
    });
    btn.addEventListener('pointercancel', () => {
        down = false;
    });
    btn.addEventListener('click', (e) => {
        if (Date.now() - tapped > 800) {
            fn(e);
        }
    });
};

const makeMark = (h) => () => {
    const m = el('mark', 'fbh-hl fbh-' + h.colour);
    m.dataset.id = h.id;
    if (h.note) {
        m.classList.add('fbh-hasnote');
    }
    return m;
};

const render = (h) => {
    const idx = buildIndex(root);
    const loc = locate(idx.text, h);
    if (!loc) {
        items.set(h.id, {h, els: [], start: Infinity});
        return;
    }
    const els = wrap(root, loc.start, loc.end, makeMark(h));
    items.set(h.id, {h, els, start: loc.start});
};

const refreshMarks = (item) => {
    item.els.forEach((m) => {
        COLOURS.forEach((c) => m.classList.remove('fbh-' + c));
        m.classList.add('fbh-' + item.h.colour);
        m.classList.toggle('fbh-hasnote', !!item.h.note);
    });
};

const updateCount = () => {
    countEl.textContent = str.mynotes.replace('{$a}', items.size);
    if (drawer && drawer.classList.contains('fbh-open')) {
        fillDrawer();
    }
};

// ---------- Selection toolbar ----------

const selectionInRoot = () => {
    const sel = window.getSelection();
    if (!sel || sel.rangeCount === 0 || sel.isCollapsed) {
        return null;
    }
    const r = sel.getRangeAt(0);
    if (!root.contains(r.commonAncestorContainer) && !r.intersectsNode(root)) {
        return null;
    }
    const range = r.cloneRange();
    // Clamp to the book text.
    if (!root.contains(range.startContainer)) {
        range.setStart(root, 0);
    }
    if (!root.contains(range.endContainer)) {
        range.setEnd(root, root.childNodes.length);
    }
    return range.toString().trim() ? range : null;
};

// Touch screens (iPad, iPhone): iOS draws its own Copy / Look Up / Translate menu next to the
// selection, above OR below it, so anything placed near the selection gets covered. There we
// dock the toolbar and the note popover at the bottom of the visible screen instead (like
// e-reader apps), and keep them above the on-screen keyboard via visualViewport.
const isTouch = () => navigator.maxTouchPoints > 0 || window.matchMedia('(any-pointer: coarse)').matches;

let safeBottom = null;
const safeAreaBottom = () => {
    if (safeBottom === null) {
        const probe = el('div', 'fbh-ui');
        probe.style.cssText = 'position:fixed;bottom:0;height:env(safe-area-inset-bottom, 0px);visibility:hidden';
        document.body.appendChild(probe);
        safeBottom = probe.offsetHeight || 0;
        probe.remove();
    }
    return safeBottom;
};

// Students can drag the docked box (grip handle); the spot is kept per device, as fractions
// of the visible screen so it survives rotation, zoom and the keyboard.
const POSKEY = 'local_bookhighlights_dockpos';
let dragging = false;

const getPos = () => {
    try {
        const p = JSON.parse(window.localStorage.getItem(POSKEY));
        return p && Number.isFinite(p.x) && Number.isFinite(p.y) ? p : null;
    } catch (e) {
        return null;
    }
};

const setPos = (p) => {
    try {
        if (p) {
            window.localStorage.setItem(POSKEY, JSON.stringify(p));
        } else {
            window.localStorage.removeItem(POSKEY);
        }
    } catch (e) {
        // Private browsing etc.: just don't remember.
    }
};

const viewport = () => {
    const vv = window.visualViewport;
    return {
        top: vv ? vv.offsetTop : 0,
        left: vv ? vv.offsetLeft : 0,
        width: vv ? vv.width : document.documentElement.clientWidth,
        height: vv ? vv.height : window.innerHeight,
    };
};

const dock = (box) => {
    if (dragging) {
        return;
    }
    box.classList.add('fbh-docked');
    box.style.visibility = 'hidden';
    box.hidden = false;
    const v = viewport();
    const w = box.offsetWidth;
    const h = box.offsetHeight;
    const pos = getPos();
    let left = pos ? v.left + pos.x * v.width - w / 2 : v.left + (v.width - w) / 2;
    let top = pos ? v.top + pos.y * v.height : v.top + v.height - h - 16 - safeAreaBottom();
    left = Math.max(v.left + 8, Math.min(left, v.left + v.width - w - 8));
    top = Math.max(v.top + 8, Math.min(top, v.top + v.height - h - 8 - safeAreaBottom()));
    box.style.left = left + 'px';
    box.style.top = top + 'px';
    box.style.visibility = '';
};

const makeGrip = (box) => {
    const grip = el('button', 'fbh-grip', '⠿');
    grip.type = 'button';
    grip.title = str.move;
    grip.setAttribute('aria-label', str.move);
    let sx = 0;
    let sy = 0;
    let bl = 0;
    let bt = 0;
    grip.addEventListener('pointerdown', (e) => {
        e.preventDefault();
        grip.setPointerCapture(e.pointerId);
        dragging = true;
        toolbarBusy = true;
        sx = e.clientX;
        sy = e.clientY;
        bl = parseFloat(box.style.left) || 0;
        bt = parseFloat(box.style.top) || 0;
        box.classList.add('fbh-dragging');
    });
    grip.addEventListener('pointermove', (e) => {
        if (!dragging) {
            return;
        }
        box.style.left = (bl + e.clientX - sx) + 'px';
        box.style.top = (bt + e.clientY - sy) + 'px';
    });
    const end = () => {
        if (!dragging) {
            return;
        }
        dragging = false;
        box.classList.remove('fbh-dragging');
        const v = viewport();
        setPos({
            x: (parseFloat(box.style.left) - v.left + box.offsetWidth / 2) / v.width,
            y: (parseFloat(box.style.top) - v.top) / v.height,
        });
        dock(box); // Clamp back on screen.
        setTimeout(() => {
            toolbarBusy = false;
        }, 600);
    };
    grip.addEventListener('pointerup', end);
    grip.addEventListener('pointercancel', end);
    grip.addEventListener('dblclick', () => {
        setPos(null);
        dock(box);
    });
    return grip;
};

const redock = () => {
    [toolbar, popover].forEach((box) => {
        if (box && !box.hidden && box.classList.contains('fbh-docked')) {
            dock(box);
        }
    });
};

const placeNear = (box, rect) => {
    if (isTouch()) {
        dock(box);
        return;
    }
    box.style.visibility = 'hidden';
    box.hidden = false;
    const w = box.offsetWidth;
    const left = Math.max(8, Math.min(window.scrollX + rect.left + rect.width / 2 - w / 2,
        window.scrollX + document.documentElement.clientWidth - w - 8));
    box.style.left = left + 'px';
    box.style.top = (window.scrollY + rect.bottom + 10) + 'px';
    box.style.visibility = '';
};

const hideToolbar = () => {
    toolbar.hidden = true;
    pendingRange = null;
};

const onSelectionChange = () => {
    clearTimeout(onSelectionChange.t);
    onSelectionChange.t = setTimeout(() => {
        const range = selectionInRoot();
        if (range) {
            pendingRange = range;
            hidePopover();
            placeNear(toolbar, range.getBoundingClientRect());
        } else if (!toolbarBusy) {
            hideToolbar();
        }
    }, 250);
};

const createFromPending = async(colour, withnote) => {
    if (!pendingRange) {
        return;
    }
    const sel = describeRange(root, pendingRange);
    hideToolbar();
    window.getSelection().removeAllRanges();
    if (!sel) {
        return;
    }
    lastColour = colour;
    try {
        const res = await call('local_bookhighlights_save_highlight',
            {cmid, id: 0, colour, note: '', quote: sel.quote, prefix: sel.prefix, suffix: sel.suffix, pos: sel.pos});
        const h = {id: res.id, colour, note: '', ...sel};
        render(h);
        updateCount();
        if (withnote) {
            openPopover(h.id, true);
        }
    } catch (e) {
        Notification.exception(e);
    }
};

const buildToolbar = () => {
    toolbar = el('div', 'fbh-ui fbh-toolbar');
    toolbar.hidden = true;
    toolbar.setAttribute('role', 'toolbar');
    if (isTouch()) {
        toolbar.appendChild(makeGrip(toolbar));
    }
    COLOURS.forEach((c) => {
        const b = el('button', 'fbh-swatch fbh-' + c);
        b.type = 'button';
        b.title = str['colour_' + c];
        b.setAttribute('aria-label', str['colour_' + c]);
        onTap(b, () => createFromPending(c, false));
        toolbar.appendChild(b);
    });
    const n = el('button', 'fbh-notebtn', '📝 ' + str.addnote);
    n.type = 'button';
    onTap(n, () => createFromPending(lastColour, true));
    toolbar.appendChild(n);
    // Keep the text selection alive while a button is pressed (desktop + iPad).
    const busy = (e) => {
        toolbarBusy = true;
        e.preventDefault();
        setTimeout(() => {
            toolbarBusy = false;
        }, 600);
    };
    toolbar.addEventListener('mousedown', busy);
    toolbar.addEventListener('touchstart', () => {
        toolbarBusy = true;
        setTimeout(() => {
            toolbarBusy = false;
        }, 600);
    }, {passive: true});
    document.body.appendChild(toolbar);
};

// ---------- Popover for an existing highlight ----------

const hidePopover = () => {
    if (popover) {
        popover.hidden = true;
        popover.dataset.id = '';
    }
};

const saveItem = async(item, changes) => {
    const old = {...item.h};
    Object.assign(item.h, changes);
    refreshMarks(item);
    try {
        await call('local_bookhighlights_save_highlight', {cmid, id: item.h.id, colour: item.h.colour, note: item.h.note});
        updateCount();
    } catch (e) {
        Object.assign(item.h, old);
        refreshMarks(item);
        Notification.exception(e);
    }
};

const deleteItem = async(item) => {
    if (item.h.note) {
        // The popover sits above Moodle's modals, so close it before asking.
        hidePopover();
        try {
            await Notification.deleteCancelPromise(str.delete, str.deletenoteconfirm, str.delete);
        } catch (e) {
            return; // Cancelled.
        }
    }
    try {
        await call('local_bookhighlights_delete_highlight', {cmid, id: item.h.id});
        unwrap(item.els);
        items.delete(item.h.id);
        hidePopover();
        updateCount();
    } catch (e) {
        Notification.exception(e);
    }
};

const openPopover = (id, focusnote) => {
    const item = items.get(id);
    if (!item || !item.els.length) {
        return;
    }
    hideToolbar();
    if (!popover) {
        popover = el('div', 'fbh-ui fbh-popover');
        document.body.appendChild(popover);
    }
    popover.innerHTML = '';
    popover.dataset.id = id;
    const top = el('div', 'fbh-poprow');
    if (isTouch()) {
        top.appendChild(makeGrip(popover));
    }
    COLOURS.forEach((c) => {
        const b = el('button', 'fbh-swatch fbh-' + c + (item.h.colour === c ? ' fbh-current' : ''));
        b.type = 'button';
        b.title = str['colour_' + c];
        b.setAttribute('aria-label', str['colour_' + c]);
        onTap(b, () => {
            saveItem(item, {colour: c});
            lastColour = c;
            popover.querySelectorAll('.fbh-swatch').forEach((s) => s.classList.toggle('fbh-current', s === b));
        });
        top.appendChild(b);
    });
    const del = el('button', 'fbh-linkbtn fbh-del', str.delete);
    del.type = 'button';
    onTap(del, () => deleteItem(item));
    top.appendChild(del);
    const x = el('button', 'fbh-linkbtn fbh-x', '×');
    x.type = 'button';
    x.setAttribute('aria-label', str.close);
    onTap(x, hidePopover);
    top.appendChild(x);
    popover.appendChild(top);

    const ta = el('textarea', 'fbh-note');
    ta.rows = 3;
    ta.placeholder = str.notelabel;
    ta.setAttribute('aria-label', str.notelabel);
    ta.value = item.h.note || '';
    popover.appendChild(ta);
    const save = el('button', 'btn btn-primary btn-sm fbh-save', str.savenote);
    save.type = 'button';
    onTap(save, async() => {
        await saveItem(item, {note: ta.value.trim()});
        hidePopover();
    });
    popover.appendChild(save);

    const rect = item.els[0].getBoundingClientRect();
    const lastrect = item.els[item.els.length - 1].getBoundingClientRect();
    placeNear(popover, {left: rect.left, width: rect.width, bottom: lastrect.bottom});
    if (focusnote) {
        ta.focus({preventScroll: true});
    }
};

// ---------- Print (with my highlights + notes) ----------

const MARKCSS = '.fbh-hl{color:inherit;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}' +
    '.fbh-hl.fbh-yellow{background:#fff176}.fbh-hl.fbh-green{background:#b9f6ca}' +
    '.fbh-hl.fbh-blue{background:#b3e5fc}.fbh-hl.fbh-pink{background:#f8bbd0}' +
    '.fbh-pn{break-inside:avoid;margin:0 0 .7rem;padding-left:.6rem;border-left:5px solid #ccc}' +
    '.fbh-pn.fbh-c-yellow{border-color:#fdd835}.fbh-pn.fbh-c-green{border-color:#43a047}' +
    '.fbh-pn.fbh-c-blue{border-color:#29b6f6}.fbh-pn.fbh-c-pink{border-color:#ec407a}' +
    '.fbh-pnq{font-style:italic}.fbh-pnn{white-space:pre-wrap;font-family:sans-serif;font-size:.95em;margin-top:.15rem}';

const printBook = () => {
    const book = root.closest('.fhb');
    const clone = book.cloneNode(true);
    clone.querySelectorAll('.fbh-ui, .fhb-pdf, .fhb-pdfmenu').forEach((n) => n.remove());
    clone.querySelectorAll('.fbh-reading').forEach((n) => n.classList.remove('fbh-reading'));
    const withnotes = [...items.values()].filter((i) => i.h.note).sort((a, b) => a.start - b.start);
    if (withnotes.length) {
        const sec = el('section', 'fhb-keyterms');
        sec.appendChild(el('h3', 'fhb-h3', str.mynotesprint));
        withnotes.forEach((i) => {
            const row = el('div', 'fbh-pn fbh-c-' + i.h.colour);
            row.appendChild(el('div', 'fbh-pnq', '“' + i.h.quote + '”'));
            row.appendChild(el('div', 'fbh-pnn', i.h.note));
            sec.appendChild(row);
        });
        clone.querySelector('.fhb-body').appendChild(sec);
    }
    // The book's look comes from the site stylesheets (this plugin's styles.css); older pages also carry a <style> of their own.
    const styles = [...document.querySelectorAll('link[rel="stylesheet"]')]
        .map((l) => '<link rel="stylesheet" href="' + l.href.replace(/"/g, '&quot;') + '">').join('') +
        [...book.parentElement.querySelectorAll('style')].map((st) => st.outerHTML).join('');
    const title = (book.querySelector('.fhb-title') || {}).textContent || document.title;
    const w = window.open('', '_blank');
    if (!w) {
        window.print();
        return;
    }
    const doc = w.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">' +
        '<title></title>' + styles + '<style>@page{margin:.55in}' + MARKCSS + '</style></head>' +
        '<body style="margin:0;font-family:-apple-system,Segoe UI,Roboto,sans-serif"></body></html>');
    doc.close();
    doc.title = title;
    doc.body.appendChild(doc.importNode(clone, true));
    const go = () => {
        w.focus();
        w.print();
    };
    // Print once the pictures and stylesheets have loaded.
    const waiting = [...doc.images].filter((im) => !im.complete)
        .concat([...doc.querySelectorAll('link[rel="stylesheet"]')].filter((l) => !l.sheet));
    if (!waiting.length) {
        setTimeout(go, 200);
    } else {
        let left = waiting.length;
        const done = () => {
            left--;
            if (left === 0) {
                setTimeout(go, 200);
            }
        };
        waiting.forEach((im) => {
            im.addEventListener('load', done);
            im.addEventListener('error', done);
        });
    }
};

// ---------- Drawer ----------

const flash = (item) => {
    if (!item.els.length) {
        return;
    }
    item.els[0].scrollIntoView({behavior: 'smooth', block: 'center'});
    item.els.forEach((m) => {
        m.classList.remove('fbh-flash');
        void m.offsetWidth; // Restart the animation.
        m.classList.add('fbh-flash');
    });
};

const fillDrawer = () => {
    const list = drawer.querySelector('.fbh-list');
    list.innerHTML = '';
    const sorted = [...items.values()].sort((a, b) => a.start - b.start || a.h.id - b.h.id);
    if (!sorted.length) {
        list.appendChild(el('p', 'fbh-empty', str.nohighlightsyet));
    }
    let orphanhead = false;
    sorted.forEach((item) => {
        if (!item.els.length && !orphanhead) {
            orphanhead = true;
            list.appendChild(el('h4', 'fbh-orphanhead', str.notfound));
            list.appendChild(el('p', 'fbh-empty', str.notfoundinfo));
        }
        const card = el('div', 'fbh-card fbh-c-' + item.h.colour);
        const q = item.h.quote.length > 220 ? item.h.quote.slice(0, 220) + '…' : item.h.quote;
        card.appendChild(el('div', 'fbh-quote', q));
        card.appendChild(el('div', item.h.note ? 'fbh-cardnote' : 'fbh-cardnote fbh-muted', item.h.note || str.nonote));
        if (item.els.length) {
            card.tabIndex = 0;
            card.setAttribute('role', 'button');
            const go = () => {
                flash(item);
                if (window.matchMedia('(max-width: 900px)').matches) {
                    drawer.classList.remove('fbh-open');
                }
            };
            card.addEventListener('click', go);
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    go();
                }
            });
        } else {
            const d = el('button', 'fbh-linkbtn fbh-del', str.delete);
            d.type = 'button';
            d.addEventListener('click', () => deleteItem(item));
            card.appendChild(d);
        }
        list.appendChild(card);
    });
};

const buildDrawer = (title) => {
    drawer = el('aside', 'fbh-ui fbh-drawer');
    drawer.setAttribute('aria-label', str.mynotes.replace('{$a}', ''));
    const head = el('div', 'fbh-drawerhead');
    const h = el('div');
    h.appendChild(el('div', 'fbh-drawerkicker', str.thissection));
    h.appendChild(el('div', 'fbh-drawertitle', title));
    head.appendChild(h);
    const x = el('button', 'fbh-linkbtn fbh-x', '×');
    x.type = 'button';
    x.setAttribute('aria-label', str.close);
    x.addEventListener('click', () => drawer.classList.remove('fbh-open'));
    head.appendChild(x);
    drawer.appendChild(head);
    drawer.appendChild(el('div', 'fbh-list'));
    document.body.appendChild(drawer);
};

const buildBar = (courseid, canviewall) => {
    // The page may already hold an empty bar (placed before the first paint): fill that one.
    const slot = document.querySelector('.fbh-barslot');
    const bar = slot || el('div', 'fbh-ui fbh-bar');
    bar.replaceChildren();
    bar.classList.remove('fbh-barslot');
    bar.hidden = false;
    const info = el('div', 'fbh-barinfo');
    info.appendChild(el('span', 'fbh-hint', '🖍 ' + str.hint));
    info.appendChild(el('span', 'fbh-teachersees', str.teachersees));
    bar.appendChild(info);
    const actions = el('div', 'fbh-baractions');
    const open = el('button', 'btn btn-sm btn-outline-secondary fbh-open-drawer');
    open.type = 'button';
    // Holds its place (and the bar its height) until the highlights arrive and give the real count.
    countEl = el('span', '', str.mynotes.replace('{$a}', '…'));
    open.appendChild(countEl);
    open.addEventListener('click', () => {
        fillDrawer();
        drawer.classList.toggle('fbh-open');
    });
    actions.appendChild(open);
    // Printing with my highlights + notes is a choice in the page's PDF menu; pages without that menu keep a Print button.
    const pdfpop = root.closest('.fhb') && root.closest('.fhb').querySelector('.fhb-pdfpop');
    if (pdfpop) {
        const mine = el('a', 'fbh-printmine', str.printmine);
        mine.href = '#';
        mine.setAttribute('role', 'button');
        mine.addEventListener('click', (e) => {
            e.preventDefault();
            printBook();
        });
        pdfpop.appendChild(mine);
    } else {
        const pr = el('button', 'btn btn-sm btn-outline-secondary fbh-printbtn', str.print);
        pr.type = 'button';
        pr.addEventListener('click', printBook);
        actions.appendChild(pr);
    }
    const listen = makeListenButton(root, str);
    if (listen) {
        actions.appendChild(listen);
    }
    const all = el('a', 'btn btn-sm btn-link', str.allmyhighlights);
    all.href = M.cfg.wwwroot + '/local/bookhighlights/mine.php?id=' + courseid;
    actions.appendChild(all);
    if (canviewall) {
        const rep = el('a', 'btn btn-sm btn-link', str.classhighlights);
        rep.href = M.cfg.wwwroot + '/local/bookhighlights/report.php?cmid=' + cmid;
        actions.appendChild(rep);
    }
    bar.appendChild(actions);
    if (!slot) {
        root.closest('.fhb').querySelector('.fhb-head').after(bar);
    }
};

/**
 * Start the highlighter.
 *
 * @param {number} cm course module id
 * @param {number} courseid
 * @param {boolean} canviewall teacher: show the class report link
 */
export const init = async(cm, courseid, canviewall) => {
    root = document.querySelector('.fhb .fhb-body');
    if (!root) {
        return;
    }
    cmid = cm;
    const values = await getStrings(STRINGS.map((key) => ({key, component: 'local_bookhighlights'})));
    STRINGS.forEach((k, i) => {
        str[k] = values[i];
    });
    const titleEl = root.closest('.fhb').querySelector('.fhb-title');
    buildBar(courseid, canviewall);
    buildToolbar();
    buildDrawer(titleEl ? titleEl.textContent : '');

    try {
        const res = await call('local_bookhighlights_get_highlights', {cmid});
        res.highlights.forEach(render);
    } catch (e) {
        Notification.exception(e);
    }
    updateCount();

    window.addEventListener('online', () => flush().catch(() => null));
    document.addEventListener('selectionchange', onSelectionChange);
    if (window.visualViewport) {
        // Keep docked boxes at the bottom of what's visible (zoom, scrolling, on-screen keyboard).
        window.visualViewport.addEventListener('resize', redock);
        window.visualViewport.addEventListener('scroll', redock);
    }
    root.addEventListener('click', (e) => {
        const mark = e.target.closest('.fbh-hl');
        // A tap on a link (e.g. a glossary term) inside a highlight belongs to the link.
        if (mark && !e.target.closest('a') && window.getSelection().isCollapsed) {
            openPopover(parseInt(mark.dataset.id, 10), false);
        }
    });
    document.addEventListener('mousedown', (e) => {
        if (popover && !popover.hidden && !popover.contains(e.target) && !e.target.closest('.fbh-hl')) {
            hidePopover();
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            hidePopover();
            hideToolbar();
            drawer.classList.remove('fbh-open');
        }
    });

    const m = /^#fbh-(\d+)$/.exec(window.location.hash);
    if (m && items.has(parseInt(m[1], 10))) {
        setTimeout(() => flash(items.get(parseInt(m[1], 10))), 300);
    }
};
