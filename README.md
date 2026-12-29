# Book highlights (local_bookhighlights)

Lets students highlight text and keep notes on "book pages", which are Page activities whose content was
generated as a textbook section (wrapped in `<div class="fhb">`). Teachers get a class heatmap of what
students highlighted.

## Students
- Select any text on a book page and a small toolbar appears: 4 highlight colours plus **Note**.
- Tap a highlight to change its colour, write or edit its note, or delete it.
- **My notes** (in the bar under the section header) opens a side drawer that lists this section's highlights in
  reading order. Tap one to jump to it.
- **All my highlights** lists every highlight and note in the course by page, and you can print it.
- **Print** prints the section with the student's own highlights, followed by a list of their notes
  (or save it as a PDF from the print dialog).
- On phones and tablets the toolbar sits at the bottom of the screen so the system copy/look-up menu
  does not cover it. Students can drag it by its handle to where they like; double-tap the handle to put it back.
- The bar tells students that their teacher can see their highlights and notes.

## Teachers
- **Class highlights** (from the book page bar, or the course's More menu) lists the course's book pages
  with counts of students, highlights and notes.
- Each page opens as a heatmap: the darker the text, the more students highlighted it. A side list
  ranks the most-highlighted passages. Tap a passage to see who highlighted it and their notes.
  You can also filter by group or by a single student.

## Making a book page
The plugin works on Page activities whose content has this shape:

```html
<div class="fhb">
  <header class="fhb-head"> ... <h2 class="fhb-title">Section title</h2> ... </header>
  <div class="fhb-body"> ... the section text ... </div>
</div>
```

The highlight bar goes under `.fhb-head` and only text inside `.fhb-body` can be highlighted.
Pages without `class="fhb"` are left alone. Elements with the class `fhb-video` are skipped when
highlighting.

The book look itself (header, serif text, figures, tables, video boxes, Key terms box, print layout) is in this
plugin's `styles.css`, under `.fhb`. Because it is not inside the page, saving a book page in Moodle's editor
cannot break it.

## Book menu

When a course has two or more book pages, each book page gets a **Contents** list: every
book page the student can open, grouped by course section (the section the student is in starts
open), with the current page marked. On a wide screen it sits beside the page and stays in view;
on an iPad in portrait, a phone, or with the course index open it is behind a **Sections** button
in the page header. Previous / next section links sit at the end of the page. Pages named
"Section 1.2: Title" (or "Book 1.2: Title") show as "1.2  Title". The menu is not printed.

## Listen
A **Listen** button in the bar reads the section aloud with the device's own voice (Web Speech API). It starts at
the first paragraph on screen, marks the paragraph being read and keeps it in view. A small player at the bottom
has back, pause, next, speed (1×, 1.25×, 0.75×) and stop. Tables, video boxes and animations are skipped.
Browsers without speech synthesis do not show the button.

## How highlights survive edits
Each highlight is stored by the text it covers plus up to 64 characters on each side and a position hint,
measured on the page text with whitespace collapsed. After a page is regenerated, highlights re-attach
unless the highlighted words themselves were rewritten. Those show under "Text changed" in the drawer.

## Book links (0.5.0)

A quiz question (or any text) can point at a book page without knowing its id on this site: give the page an
activity ID number such as `bk-chemab-6.4` and link to `/local/bookhighlights/goto.php?b=bk-chemab-6.4`.
Up to three pages can be named (`b`, `b2`, `b3`), e.g. the same idea in two courses' books; each user goes to
the first one they can open (they must be able to enter the course and see the page), a teacher who can open
several gets a choice. With [filter_lecturelinks](https://github.com/misko92/moodle-filter_lecturelinks) 0.2.0
a `<p class="bk-review">` paragraph holding such a link is labelled with the page name, or hidden for users
who cannot open any of the pages.

## Capabilities
- `local/bookhighlights:highlight` (student, teacher, editingteacher, manager)
- `local/bookhighlights:viewall` (teacher, editingteacher, manager), RISK_PERSONAL. Respects separate groups.

## Privacy
Highlights and notes are personal data. The privacy provider exports and deletes them. They are also removed when the
page, the course or the user is deleted.

## Requirements
Moodle 5.2+.

## License
GNU GPL v3 or later.

## Home Screen app (0.4.0, with message_webpush 0.3.0)

- Opening a book page asks the service worker to save the rest of that unit for offline reading.
- Highlights and notes work on a saved page with no connection: they are kept on the device and sent,
  in order, the next time the page is opened online (or when the connection comes back). A highlight that
  did reach the server on a bad connection is not sent twice.
- Listen keeps the screen on while it reads aloud.
